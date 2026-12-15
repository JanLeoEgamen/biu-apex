# Architecture

Updated when: a convention or domain concept changes, a directory is added, or the stack changes.

The users, roles and permissions part follows the architecture of the owner's other project, **Cucina Ordering Management System** (`C:\Users\jbegamen\Projects\cucina-ordering-management-system`, its `docs/architecture.md` and `docs/security.md`). What was adopted, and what was left out on purpose, is in `decisions.md` D-010.

## Stack

- PHP 8.2+ (dev machine runs 8.4), Laravel 12, Blade views, Alpine.js, Tailwind CSS 3 (via Vite 6), Laravel Breeze (Blade flavour) for auth.
- MySQL (MariaDB 10.4 locally). Dev DB `biu-mergepoint-sync`, test DB `biu-mergepoint-sync_test`.
- `spatie/laravel-permission` 8 for roles and permissions (`HasRoles` on `User`, guard `web`, teams off). Its `Role` model is replaced by `App\Models\Role` (`config/permission.php`).
- `laravel/socialite` for **Continue with Google**, existing accounts only (`decisions.md` D-018).
- Pest 4 for tests. Pint for formatting.
- Sessions and cache use the `file` driver (no database round trip); the queue uses `database` (table `jobs`).
- `yajra/laravel-datatables-oracle` (the server side of the AJAX tables) and `datatables.net` + `datatables.net-dt` (the browser side). Users and roles are AJAX pages with modals; see `decisions.md` D-011.

## Request flow

Against a database on another machine, **each query is a network round trip**, so count queries, not PHP time. Settings are read from the cache (`Setting::values()`; `Setting::fresh()` only where stale would be wrong, such as test mode), and the signed-in user costs no query (`decisions.md` D-025).

```
Route (routes/web.php, group: auth)
  → Controller::middleware()  permission:<name>        (authorisation, one entry per action)
  → Controller action         $request->validate()     (validation) + AccessGuard (who may hand out what)
  → Model static method       DB query builder         (data access)
  → HTML page (the one index view) | DataTables JSON (the table feed, same URL with the AJAX header) | JSON {status, message} (writes)
```

Validation is inline in the controller (Breeze's pattern); only `ProfileUpdateRequest` and `LoginRequest` are Form Requests because Breeze shipped them.

## Conventions

1. **Query-builder models.** `app/Models/*` expose `public static` methods (`page`, `findById`, `existsById`, `createUser`, `updateUser`, `deleteUser`, `getAll`, `findOneById`, ...) over `DB::table()`. Eloquent is kept only where a package needs it (`User` for login and Spatie, `Role` extends Spatie's). Table names are constants at the top of the model.
2. **IDs in routes are raw ints**: `{id}` plus `whereNumber('id')`; controllers cast with `(int) $id`. No route-model binding.
3. **Authorisation lives in the controller's `middleware()`**, one `permission:<name>` entry per action, never on the route. **Handing out access** is also judged by `App\Support\AccessGuard`: nobody gives, changes or removes more than they have (`security.md`, "Privilege rules"). Any new write to users or roles must ask it.
4. **Permissions are named `<action> <resource>`** (`view users`, `edit roles`) and listed once, in `Role::PERMISSIONS`. Never type a permission string anywhere else except `middleware()` and `@can`. Adding one needs `php artisan db:seed --class=PermissionSeeder` (it also gives it to `Super Admin`).
5. **Soft delete for users**: `users.deleted_at`; every read filters `deleted_at IS NULL`. A deleted account keeps its email (unique including deleted rows) and loses its roles; inviting that email again restores it (`decisions.md` D-020).
6. **Business rules live in the controller and model, not the view.** The view only hides what the server would refuse. Examples: protected roles, "no delete while it has users", "your own roles never change".
7. **Never edit an applied migration.** Add a new one. Renaming permission or role rows is a data migration that renames **in place** (so every role keeps its grants); see `2026_11_27_100100_rename_permissions_to_action_resource`.
8. **Users and roles are AJAX, and so is page switching** (`resources/js/ui/navigate.js`; the rules for page modules are in `frontend.md`). One `index.blade.php` per resource holds the table, the Add/Edit modal and the delete confirmation; there are no create, edit or partial views. A module in `resources/js/pages/` sends the forms with `fetch` (CSRF token in the `FormData`, `_method` for `PUT`/`DELETE`). Writes answer through `Controller::successResponse()` / `errorResponse()`; never invent another JSON shape (`api.md`).
9. **Writes behind Spatie's back drop its cache.** The query-builder writes to the role and permission pivots end with `app(PermissionRegistrar::class)->forgetCachedPermissions()`. Forget it and a changed role keeps its old permissions until the cache expires.
10. **Pages are wrapped in the theme's `layer-card`** (see `frontend.md`); do not invent new card styles per page.
11. **Comments explain *why*, in plain sentences.**
12. **Docs and code change together**; see `harness.md`.

## Domain

- **User**: someone who can sign in (`name`, `email`, `password`). Has one or more roles, required on every create and edit form. Created only under `/users`, as an invitation by email (no public registration); the name is blank until the first Google sign-in. Managed under `/users`. Soft deleted.
- **Role**: a named bundle of permissions (Spatie `roles` table, guard `web`). Managed under `/roles`. Deleted for real (it has no history), but only while no live user holds it.
- **Permission**: one capability such as `view users`. The catalogue is fixed in code; admins assign permissions to roles, they do not invent new ones. Grouped for the role form by `Role::PERMISSION_SECTIONS` (Administration, Syncs, then one section per sync page of the sidebar; a row per resource or farm, a box per action).
- **`Super Admin`**: the one protected role. It holds every permission (the seeder re-syncs it), cannot be edited or deleted, and its accounts can only be touched by another Super Admin. No `Gate::before`: there is one way to be allowed, not two.
- **System configuration**: the system's name and logo, rows in `settings` (`App\Models\Setting`), edited under `/system-configuration`. `ApplySystemConfiguration` (web middleware) puts them into `config('app.name')` and `config('app.logo')`, so read those and never the table. Outside a web request (console, queue) the name is still `APP_NAME`.
- **Audit log**: who did what (`audit_logs`, `App\Models\AuditLog`, `/audit-logs`). Written by an explicit `AuditLog::record()` after each successful write, with a before / after `diff()`; sign-in entries come from auth events in `AppServiceProvider`. What is and is not recorded: `security.md`, "Audit log".
- **Sync**: pushing one farm's WHITE or BROWN Google Sheet tab into MergePoint for a month, the current one unless another is picked (it **replaces** that period's rows), pushing a farm's planning tab (its own sheet) the same way, pushing a daily farm operations tab (no period; `daily_jobs` in `config/mergepoint.php`), syncing the month's egg purchases (no farm or sheet), updating DTR STS for one day (`sync_runs.sync_date`), or refreshing the reporting summaries for a month (the current one unless picked). Ported from the team's Apps Script. A colour a farm does not have is listed in `missing_tabs` in `config/mergepoint.php` (now SPLF Brown) and is left out of `SyncRun::items()`; delete the entry to bring it back. A **run** (`sync_runs`) goes `queued`, `running`, then `success` / `failed` / `test`; it can be `cancelled` while queued, or while running (`stopping`) if the request has not left yet. An item cannot be queued while it is unfinished, and a run is never retried by the queue. Syncs queued together for more than one farm or daily job start 3 minutes apart (`SyncRun::gapMinutes()`). A run silent for 11 minutes is closed (`SyncRun::unfinishedAmong()`). A past month can be picked on EPP Sync (farm colours and egg purchase) and Farm Planning (`SyncRun::MONTHLY_PAGES`), and for the summaries refresh on Data Updates (`SyncRun::MONTHLY_ITEMS`); scheduled runs are always the current month.
- **Schedule**: an item's weekdays and time (`sync_schedules`). With the master switch off the whole feature is hidden and its routes are `404`. `routes/console.php` calls `ScheduledSyncs::run()` every minute; it needs the master switch in System Configuration, a due time (up to 10 minutes late, never later), and an owner who may still run the item. Queueing goes through `SyncRun::queue()`, the same as a click. It keeps its own short log in the cache (what was queued or skipped, and why a due schedule did not fire).
- **Test mode** (`MergePoint::testMode()`): the `test_mode` setting, else `MERGEPOINT_TEST_MODE`. Never read the config value directly.
- The farm list is `config/mergepoint.php`; each farm also has its permissions (and CEBU its `run-daily`) written out in `Role::PERMISSIONS`.

## Directory map

| Path | What lives there |
|---|---|
| `app/Http/Controllers` | resource controllers (`Auth/` is Breeze's), each with `middleware()` |
| `app/Http/Middleware` | `ApplySystemConfiguration` (saved name and logo into config), `ServerTiming` (opt-in timing header) |
| `app/Auth` | `CachedUserProvider`: the signed-in user, roles and permissions served from the cache until a write changes them |
| `app/Http/Requests` | Form Requests (Breeze's only) |
| `app/Models` | `User` (Eloquent for login + static query-builder methods), `Role` (the permission catalogue and role queries), `Setting` (key => value system settings), `SyncRun` (run history, queueing and the catalogue of runnable items), `SyncSchedule` |
| `app/Notifications` | `UserInvited`, the invitation email |
| `app/Support/AccessGuard.php` | the one rule about handing out access |
| `app/Support/MergePoint.php` | the outbound MergePoint API calls (token, ingest, refresh); `SyncStopped.php` is how a Stop interrupts one before it is sent |
| `app/Support/ScheduledSyncs.php` | the every-minute scheduler pass and the master switch |
| `app/Jobs` | `RunSync`, the queued job that performs one run |
| `app/View/Components` | Blade class components from Breeze |
| `bootstrap/app.php` | registers the `permission` / `role` / `role_or_permission` middleware aliases |
| `config/seed.php` | the owner account `db:seed` creates (from `.env`) |
| `config/mergepoint.php` | MergePoint API address, credentials, test mode, tabs and farm sheet ids (from `.env`) |
| `database/migrations`, `database/seeders` | schema and seed data (`PermissionSeeder`, `UserSeeder`) |
| `resources/views` | Blade pages (`users/index`, `roles/index` are the whole of their features); `components/` and `layouts/` (app shell with the collapsible sidebar, guest shell) are shared pieces |
| `resources/js` | `app.js` (Alpine), `pages/` (one module per AJAX page), `ui/` (shared: `ajax`, `toast`, `table`) |
| `routes/web.php`, `routes/auth.php` | all HTTP routes |
| `tests/Feature`, `tests/Unit` | Pest tests |
| `scripts/harness.php` | docs drift check |
| `docs/` | these docs |
