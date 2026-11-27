# Security

Updated when: auth, permissions, roles, validation, uploads, config or secrets change.

## Authentication

- Laravel session auth (guard `web`, provider `users`) via Breeze. Passwords use the `hashed` cast (bcrypt, 12 rounds; 4 in tests).
- Login is rate limited in `LoginRequest` (5 failed attempts per email+IP). Verification-link routes throttle at 6/min.
- CSRF is on for every non-GET route (Laravel default).
- Users are soft deleted (`users.deleted_at`). `User` uses `SoftDeletes`, so Laravel's login lookup skips a deleted account: it cannot sign in.
- Email verification is not enforced: see `known-issues.md` KI-002.

## Permissions

Model: users get **roles**, roles get **permissions**, controllers require a permission per action. A permission is named `<action> <resource>`. The catalogue is the list `Role::PERMISSIONS` in `app/Models/Role.php`, written to the DB by `PermissionSeeder` (idempotent; run it on every deploy so a new permission reaches the DB and `Super Admin`). Admins choose which permissions a role holds; they cannot invent new ones (`permissions[]` must be ids that exist, and `Role::PERMISSIONS` is the only source the seeder writes).

| Permission | Grants |
|---|---|
| `view users` | `GET /users` |
| `create users` | `GET /users/create`, `POST /users` |
| `edit users` | `GET /users/{id}/edit`, `PUT /users/{id}` (name, email, password, roles) |
| `delete users` | `DELETE /users/{id}` |
| `view roles` | `GET /roles` |
| `create roles` | `GET /roles/create`, `POST /roles` |
| `edit roles` | `GET /roles/{id}/edit`, `PUT /roles/{id}` (name and permissions) |
| `delete roles` | `DELETE /roles/{id}` |

Enforcement: each controller lists `new Middleware('permission:<name>', only: [...])` in `middleware()` (Spatie's `permission` alias is registered in `bootstrap/app.php`). Blade hides links and buttons with `@can`, which is cosmetic only.

Giving a role to a user has **no permission of its own**: whoever may create or edit users may pick roles, but only roles whose access they hold themselves (next section). Permissions are granted to roles only; `model_has_permissions` is not written by the app.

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

- The owner comes from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` / `SEED_OWNER_NAME` (`config/seed.php`). No email = no owner is created; no password = a random one is printed once. No real address or password is in the code. The seeder reads `config()`, not `env()`, so cached config cannot silently drop them (run `config:cache` again after changing `.env`).
- `test@example.com` / `password` (`Super Admin`) is created **only** when `APP_ENV` is `local` or `testing`. A server must run with `APP_ENV=production`.
- `Super Admin` is given only to an account `UserSeeder` has just created. An address that already has an account (deleted ones included) is left untouched: registration does not prove who owns an email. `PermissionSeeder` gives no account any role.

## Input handling

Validation is inline in controllers (`$request->validate()`), and Blade escapes output with `{{ }}`. Writes go through the models' query-builder methods with a field list, never `$request->all()`. Emails must already be lowercase (the Breeze `lowercase` rule rejects, it does not convert) and are unique including deleted accounts, so a deleted account's address cannot be re-registered or hijacked. Role ids and permission ids posted from forms are checked with `exists:` and by `AccessGuard`, so a forged checkbox value is rejected. Deletes are `DELETE` requests that carry the CSRF token (a `fetch` with `_method`), never links, and always sit behind a confirmation modal. Buttons built into the table feed (`action` column) are escaped (`e()`) and only the ones the server would accept are drawn. The password is hashed by `User::createUser()` and `User::updateUser()`, because the query builder bypasses the model's `hashed` cast. No file uploads exist.

## Secrets and config

- `.env` is git-ignored; only `.env.example` is committed and it holds no secrets.
- `APP_KEY` must be generated per environment (`php artisan key:generate`).

## Known weaknesses

See `known-issues.md`: KI-002 (no email verification), KI-003 (open registration, new accounts have no role), KI-004 (root DB user, empty password, shared server), KI-007 (no audit log of role and permission changes), KI-012 (no caching of users, roles and permissions).
