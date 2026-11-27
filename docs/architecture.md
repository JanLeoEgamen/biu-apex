# Architecture

Updated when: a convention or domain concept changes, a directory is added, or the stack changes.

The users, roles and permissions part follows the architecture of the owner's other project, **Cucina Ordering Management System** (`C:\Users\jbegamen\Projects\cucina-ordering-management-system`, its `docs/architecture.md` and `docs/security.md`). What was adopted, and what was left out on purpose, is in `decisions.md` D-010.

## Stack

- PHP 8.2+ (dev machine runs 8.4), Laravel 12, Blade views, Alpine.js, Tailwind CSS 3 (via Vite 6), Laravel Breeze (Blade flavour) for auth.
- MySQL (MariaDB 10.4 locally). Dev DB `biu-mergepoint-sync`, test DB `biu-mergepoint-sync_test`.
- `spatie/laravel-permission` 8 for roles and permissions (`HasRoles` on `User`, guard `web`, teams off). Its `Role` model is replaced by `App\Models\Role` (`config/permission.php`).
- Pest 4 for tests. Pint for formatting.
- Session, cache and queue all use the `database` driver (tables `sessions`, `cache`, `jobs`).
- `yajra/laravel-datatables-oracle` (the server side of the AJAX tables) and `datatables.net` + `datatables.net-dt` (the browser side). Users and roles are AJAX pages with modals; see `decisions.md` D-011.

## Request flow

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
5. **Soft delete for users**: `users.deleted_at`; every read filters `deleted_at IS NULL`. A deleted account keeps its email (unique including deleted rows) and loses its roles.
6. **Business rules live in the controller and model, not the view.** The view only hides what the server would refuse. Examples: protected roles, "no delete while it has users", "your own roles never change".
7. **Never edit an applied migration.** Add a new one. Renaming permission or role rows is a data migration that renames **in place** (so every role keeps its grants); see `2026_11_27_100100_rename_permissions_to_action_resource`.
8. **Users and roles are AJAX.** One `index.blade.php` per resource holds the table, the Add/Edit modal and the delete confirmation; there are no create, edit or partial views. A module in `resources/js/pages/` sends the forms with `fetch` (CSRF token in the `FormData`, `_method` for `PUT`/`DELETE`). Writes answer through `Controller::successResponse()` / `errorResponse()`; never invent another JSON shape (`api.md`).
9. **Writes behind Spatie's back drop its cache.** The query-builder writes to the role and permission pivots end with `app(PermissionRegistrar::class)->forgetCachedPermissions()`. Forget it and a changed role keeps its old permissions until the cache expires.
10. **Pages are wrapped in the theme's `layer-card`** (see `frontend.md`); do not invent new card styles per page.
11. **Comments explain *why*, in plain sentences.**
12. **Docs and code change together**; see `harness.md`.

## Domain

- **User**: someone who can sign in (`name`, `email`, `password`). Has one or more roles, required on every create and edit form. Managed under `/users`. Soft deleted.
- **Role**: a named bundle of permissions (Spatie `roles` table, guard `web`). Managed under `/roles`. Deleted for real (it has no history), but only while no live user holds it.
- **Permission**: one capability such as `view users`. The catalogue is fixed in code; admins assign permissions to roles, they do not invent new ones. Grouped for the role form by `Role::PERMISSION_SECTIONS` (section, then a row per resource, then a box per action).
- **`Super Admin`**: the one protected role. It holds every permission (the seeder re-syncs it), cannot be edited or deleted, and its accounts can only be touched by another Super Admin. No `Gate::before`: there is one way to be allowed, not two.
- No state machines exist yet; the domain beyond user management is not built (`known-issues.md` KI-001).

## Directory map

| Path | What lives there |
|---|---|
| `app/Http/Controllers` | resource controllers (`Auth/` is Breeze's), each with `middleware()` |
| `app/Http/Requests` | Form Requests (Breeze's only) |
| `app/Models` | `User` (Eloquent for login + static query-builder methods), `Role` (the permission catalogue and role queries) |
| `app/Support/AccessGuard.php` | the one rule about handing out access |
| `app/View/Components` | Blade class components from Breeze |
| `bootstrap/app.php` | registers the `permission` / `role` / `role_or_permission` middleware aliases |
| `config/seed.php` | the owner account `db:seed` creates (from `.env`) |
| `database/migrations`, `database/seeders` | schema and seed data (`PermissionSeeder`, `UserSeeder`) |
| `resources/views` | Blade pages (`users/index`, `roles/index` are the whole of their features); `components/` and `layouts/` (app shell with the collapsible sidebar, guest shell) are shared pieces |
| `resources/js` | `app.js` (Alpine), `pages/` (one module per AJAX page), `ui/` (shared: `ajax`, `toast`, `table`) |
| `routes/web.php`, `routes/auth.php` | all HTTP routes |
| `tests/Feature`, `tests/Unit` | Pest tests |
| `scripts/harness.php` | docs drift check |
| `docs/` | these docs |
