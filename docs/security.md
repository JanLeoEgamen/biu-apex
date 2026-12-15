# Security

Updated when: auth, permissions, roles, validation, uploads, config or secrets change.

## Authentication

- Laravel session auth (guard `web`, provider `users`) via Breeze. Passwords use the `hashed` cast (bcrypt, 12 rounds; 4 in tests).
- Login is rate limited in `LoginRequest` (5 failed attempts per email+IP). Verification-link routes throttle at 6/min.
- CSRF is on for every non-GET route (Laravel default).
- Users are soft deleted (`users.deleted_at`). `User` uses `SoftDeletes`, so Laravel's login lookup skips a deleted account: it cannot sign in.
- **A session ends when the account's password changes** (`authenticateSessions()` in `bootstrap/app.php`), including a password set by someone else on `/users` and the random one a restored account gets. File sessions cannot be deleted by user, so this is what keeps old ones out. Changing your own password keeps you signed in.
- **The signed-in user, roles and permissions are cached** (`App\Auth\CachedUserProvider`, `AUTH_CACHE_TTL`, default 300 s, 0 = off). Any write this app makes to `users`, `roles`, `permissions` or the pivots drops it at once. A row edited by hand, or by another machine sharing the database, is seen only after the TTL: with more than one machine set `AUTH_CACHE_TTL=0`. The cache files hold password hashes, so `storage/framework/cache` must stay unreadable from the web.
- **`Server-Timing` header** (`SERVER_TIMING`, off by default): PHP and database time, query count, PHP type and OPcache state, sent only to people with `view audit logs`. No SQL, values or paths are included.
- `DB_EMULATE_PREPARES=true` escapes bound values in PHP instead of on the server; stacked statements are switched off with it. Keep the database charset `utf8mb4`.
- **Seeded sync roles.** `SyncRoleSeeder` creates `EPP Sync`, `Farm Planning` and `Daily Farm`. They are ordinary roles (editable, not protected) and each can see every sync page and everyone's history through `view syncs`, but run only its own page's items.
- **Restoring a deleted account.** Inviting its email (`create users`) brings the same row back with only the posted roles: random password, blank name, no remember token, sessions, password reset tokens or direct permissions, and the schedules it set are switched off (`User::createUser`).
- **No public registration.** An account exists only when someone with `create users` invites it on `/users` (or `db:seed` creates the owner). The invited account gets a random password nobody knows; the invitation email (`Notifications\UserInvited`) holds only a link to `/login`, no token. The person signs in with Google, or sets a password through `POST /forgot-password`.
- Email verification is not enforced: see `known-issues.md` KI-002.
- **Continue with Google** (`Auth\GoogleController`, Laravel Socialite) is on only when `GOOGLE_CLIENT_ID` is set. It signs in an **existing, not deleted** account whose email equals the Google one, only if Google says the email is verified. It never creates an account or gives a role. Socialite checks the OAuth `state`; the session is regenerated. `GOOGLE_CLIENT_SECRET` lives in `.env` only. Whoever controls a Google account with a user's email can sign in as them, so keep user emails on addresses the team controls.

## Permissions

Model: users get **roles**, roles get **permissions**, controllers require a permission per action. A permission is named `<action> <resource>`. The catalogue is the list `Role::PERMISSIONS` in `app/Models/Role.php`, written to the DB by `PermissionSeeder` (idempotent; run it on every deploy so a new permission reaches the DB and `Super Admin`). Admins choose which permissions a role holds; they cannot invent new ones (`permissions[]` must be ids that exist, and `Role::PERMISSIONS` is the only source the seeder writes).

| Permission | Grants |
|---|---|
| `view users` | `GET /users` |
| `create users` | `POST /users`, `POST /users/{id}/invite` (throttled 6/min, `AccessGuard` applies) |
| `edit users` | `GET /users/{id}/edit`, `PUT /users/{id}` (name, email, password, roles) |
| `delete users` | `DELETE /users/{id}` |
| `view roles` | `GET /roles` |
| `create roles` | `GET /roles/create`, `POST /roles` |
| `edit roles` | `GET /roles/{id}/edit`, `PUT /roles/{id}` (name and permissions) |
| `delete roles` | `DELETE /roles/{id}` |
| `view audit logs` | `GET /audit-logs`: everyone's actions, email addresses and IPs. Only `Super Admin` has it until a role is given it |
| `view system configuration` | `GET /system-configuration` |
| `edit system configuration` | `PUT /system-configuration` (system name and logo shown to everyone, **test mode** and the scheduled-syncs switch) |
| `view syncs` | `GET /syncs`, `GET /syncs/farm-planning`, `GET /syncs/daily-farm`, `GET /syncs/data-updates`, and is required (with the item's own) for `POST /syncs`. Shows everyone's run history, also the recent runs on `GET /dashboard` |
| `run reporting summaries` | `POST /syncs` with `refresh-summaries`; may also name a past month (`period`), which is the month refreshed |
| `run egg purchase` | `POST /syncs` with `egg-purchase` |
| `run dtr sts` | `POST /syncs` with `dtr-sts` and a `date` |
| (any EPP or planning run permission) | may also name a past month (`period`), which replaces that month's rows (`decisions.md` D-026) |
| `view schedules` | `GET /schedules` and `GET /schedules/log` (names the owners of schedules); the schedule count on `GET /dashboard` |
| `edit schedules` | `PUT /schedules`, only for items you may also run |
| `run-white mplf`, `run-brown mplf` | `POST /syncs` with `mplf-white`, `mplf-brown` |
| `run-white clf`, `run-brown clf` | `POST /syncs` with `clf-white`, `clf-brown` |
| `run-white rmf`, `run-brown rmf` | `POST /syncs` with `rmf-white`, `rmf-brown` |
| `run-white mrlf`, `run-brown mrlf` | `POST /syncs` with `mrlf-white`, `mrlf-brown` |
| `run-white splf`, `run-brown splf` | `POST /syncs` with `splf-white`, `splf-brown` |
| `run-white vlf`, `run-brown vlf` | `POST /syncs` with `vlf-white`, `vlf-brown` |
| `run-planning mplf`, `run-planning clf`, `run-planning rmf`, `run-planning mrlf`, `run-planning splf`, `run-planning vlf` | `POST /syncs` with that farm's `<farm>-planning` (farm planning) |
| `run-daily mplf`, `run-daily clf`, `run-daily rmf`, `run-daily mrlf`, `run-daily splf`, `run-daily vlf`, `run-daily cebu` | `POST /syncs` with that farm's `<job>-daily`; `run-daily mplf` covers both `mplf-h1-10-daily` and `mplf-h11-20-daily` |

Stopping (`POST /syncs/{id}/cancel`) needs the same item permission as running it, so a teammate with it can stop your run; the log says who did.

**One exception to "permission in `middleware()`":** which item permission applies depends on the posted `scripts[]` or on the run being stopped, so `SyncController::store()` and `cancel()` check it themselves. A new write on a sync must do the same.

Enforcement: each controller lists `new Middleware('permission:<name>', only: [...])` in `middleware()` (Spatie's `permission` alias is registered in `bootstrap/app.php`). Blade hides links and buttons with `@can`, which is cosmetic only.

Giving a role to a user has **no permission of its own**: whoever may create or edit users may pick roles, but only roles whose access they hold themselves (next section). Permissions are granted to roles only; `model_has_permissions` is not written by the app.

The logo upload accepts png, jpg, jpeg and webp up to 1024 KB and is stored on the `public` disk under `logos/`. SVG is refused on purpose: it can carry scripts and would be served from the app's own origin.

### Privilege rules (`App\Support\AccessGuard`)

**Nobody gives, changes or takes away more access than they have.** A `Super Admin` is exempt, except for their own roles. **Why:** without it, a user who may edit roles could add any permission to a role they hold and promote themselves, and a user who may edit users could set the password of a stronger account and sign in as it. Ported from Cucina's `AccessGuard`.

| Action | Rule | Refusal |
|---|---|---|
| Give a role (create / edit user) | You hold every permission in it. `Super Admin` only by a Super Admin, even if you hold every permission | error on `roles` |
| Edit or delete a user (name, **email, password**, roles) | The account has no permission you lack, by role or directly. A Super Admin account: only a Super Admin edits it, nobody deletes it | `403`; error on `delete` for a Super Admin |
| Your own account | Your roles never change, `Super Admin` included. Other details can | error on `roles` |
| Create or edit a role | You hold every permission you put in it | error on `permissions` |
| Edit or delete a role | You hold every permission it has **now**, so you cannot strip a stronger one | `403` |
| A protected role (`Role::PROTECTED`) | Nobody edits, renames or deletes it | `403` |
| Delete a role | Refused while a live user holds it | error on `delete` |

- Through the app there is always a `Super Admin` left: only a Super Admin changes another one, nobody changes their own roles, and a Super Admin cannot be deleted, from `/users` or from `DELETE /profile`. The console and the database are not bound by this.
- By design, someone with `edit users` can still change the password of any account with **equal or less** access.
- Hidden buttons, the role list on the user form and the disabled permission boxes are hints; the checks above run on the server (`tests/Feature/PrivilegeRulesTest.php`). A new way to write users, roles or their pivots must ask `AccessGuard`.
- Direct permissions on an account (outside any role) count as access the account has, so they are read too (`User::directPermissionMap()`).

### The `Super Admin` role

`Super Admin` (`Role::SUPER_ADMIN`) is a normal role that holds **every** permission: `PermissionSeeder` gives it each new one when it runs. There is deliberately no `Gate::before` shortcut, so there is exactly one way to be allowed. It is protected: it cannot be edited, renamed or deleted, no role can be created with that name (names are unique), and it is created only by the seeder.

**After adding a permission, run `php artisan db:seed --class=PermissionSeeder`**, or `Super Admin` will not hold it and its holders get `403`.

### Seeded accounts

- The owner comes from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` / `SEED_OWNER_FIRST_NAME` / `SEED_OWNER_LAST_NAME` (`config/seed.php`). No email = no owner is created; no password = a random one is printed once. No real address or password is in the code. The seeder reads `config()`, not `env()`, so cached config cannot silently drop them (run `config:cache` again after changing `.env`).
- `test@example.com` / `password` (`Super Admin`) is created **only** when `APP_ENV` is `local` or `testing`. A server must run with `APP_ENV=production`.
- `Super Admin` is given only to an account `UserSeeder` has just created. An address that already has an account (deleted ones included) is left untouched: an existing account may belong to someone else. `PermissionSeeder` gives no account any role.

## Input handling

Validation is inline in controllers (`$request->validate()`), and Blade escapes output with `{{ }}`. Writes go through the models' query-builder methods with a field list, never `$request->all()`. Emails must already be lowercase (the Breeze `lowercase` rule rejects, it does not convert) and are unique including deleted accounts: an edit cannot take a deleted account's address. Role ids and permission ids posted from forms are checked with `exists:` and by `AccessGuard`, so a forged checkbox value is rejected. Deletes are `DELETE` requests that carry the CSRF token (a `fetch` with `_method`), never links, and always sit behind a confirmation modal. Buttons built into the table feed (`action` column) are escaped (`e()`) and only the ones the server would accept are drawn. The password is hashed by `User::createUser()` and `User::updateUser()`, because the query builder bypasses the model's `hashed` cast.

**The one file upload** is the system logo (`PUT /system-configuration`, `edit system configuration`): `image` with `mimes:png,jpg,jpeg,webp`, at most 1024 KB. SVG is refused because it can carry scripts and would run on this origin. The file gets a random name with an extension taken from its content, is stored on the `public` disk under `logos/`, and is **readable by anyone** with the URL (the sign-in page shows it). The replaced file is deleted. The system name is escaped wherever it is shown.

## Secrets and config

- MergePoint: `MERGEPOINT_CLIENT_ID`, `MERGEPOINT_CLIENT_SECRET` and the `EPP_*_GOOGLE_SHEET_ID` and `FARM_PLANNING_*_GOOGLE_SHEET_ID` keys (six each), `DAILY_FARM_GOOGLE_SHEET_ID` and the two `MPLF_H*_GOOGLE_SHEET_ID` live in `.env` only (`config/mergepoint.php`) and are never sent to the browser. The access token is cached **encrypted** in the `cache` table for 23 hours.
- Run history is visible to everyone with `view syncs`. A token failure records only the HTTP status, and a lost connection a fixed sentence, because the URL holds the sheet id. Other API errors are shown as MergePoint words them (cut at 500 characters).
- The live log (`GET /syncs/log`) is also open to everyone with `view syncs`. It never holds the token, the secret or a sheet id (a test checks this); anything new passed to `SyncRun::addLog()` must keep it so.
- **Scheduled syncs** need the System Configuration switch (`edit system configuration`, off by default). While it is off, `/schedules`, `/schedules/log` and `PUT /schedules` answer `404` to everyone and the sidebar link and dashboard tile are hidden; saved schedules are kept. Setting a schedule needs `edit schedules` **and** the permission of every item in the request (one refusal saves nothing), and both are checked again each time it fires, so removing someone's role or account stops their schedules.
- **Test mode** is a System Configuration switch (`edit system configuration`): whoever holds that permission can turn live runs on for everyone. Until it is saved, `MERGEPOINT_TEST_MODE` decides, and that defaults to `true`, so a machine nobody configured cannot change live farm data. The mode is read when a run starts, not when it is queued.
- `.env` is git-ignored; only `.env.example` is committed and it holds no secrets.
- `APP_KEY` must be generated per environment (`php artisan key:generate`).

## Audit log

`App\Models\AuditLog::record()` writes one row to `audit_logs`; the page is `/audit-logs`.

- **Recorded:** users (invite, resend, edit, delete), roles (create, edit, delete, with the permissions added and removed), system configuration (test mode included), schedules, syncs queued, cancelled or stopped, own profile and password changes, own account deletion, and sign in, sign out, failed sign in, lockout and password reset (from Laravel's auth events, so password and Google sign-in alike).
- **Not recorded:** page views, refused requests (`403`, validation), scheduled runs (they are in the sync history), a refused Google sign-in, and anything done from the console, a seeder or the database.
- **Never stored:** passwords (a change says only that it changed) and tokens. A failed sign in keeps the address typed and no account name.
- **Append only** in the app: there is no route or method that updates or deletes a row. The database itself does not enforce it.
- **A failed write is reported to the log and never blocks the action.**
- **Personal data:** names, emails and IP addresses. Give `view audit logs` to few people. Text people typed is escaped in the feed.
- **A new write must record itself**; nothing does it automatically (`recipes.md`).

## Known weaknesses

See `known-issues.md`: KI-002 (no email verification), KI-004 (root DB user, empty password, shared server), KI-012 (no caching of users, roles and permissions).
