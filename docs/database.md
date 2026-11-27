# Database

MySQL (MariaDB 10.4 locally), utf8mb4. Dev DB `biu-mergepoint-sync`; tests use `biu-mergepoint-sync_test` (see `testing.md`). Updated when: any migration, table, column, status value or seeder changes.

## Tables

| Table | Purpose | Notes |
|---|---|---|
| `users` | people who can sign in | `name`, `email` (unique **including deleted rows**), `email_verified_at`, `password` (hashed), `remember_token`, `deleted_at` (soft delete: every read filters `deleted_at IS NULL`) |
| `password_reset_tokens` | password reset links | keyed by `email` |
| `sessions` | web sessions (`SESSION_DRIVER=database`) | `user_id` indexed |
| `cache` | cache store (`CACHE_STORE=database`) | |
| `cache_locks` | cache atomic locks | |
| `jobs` | queue (`QUEUE_CONNECTION=database`) | |
| `job_batches` | queue batches | |
| `failed_jobs` | failed queue jobs | |
| `permissions` | Spatie: one row per permission | unique (`name`, `guard_name`) |
| `roles` | Spatie: one row per role | unique (`name`, `guard_name`) |
| `model_has_permissions` | Spatie: direct user→permission | unused by the app (permissions go through roles) |
| `model_has_roles` | Spatie: user→role | `model_type` is `App\Models\User` |
| `role_has_permissions` | Spatie: role→permission | |

The `migrations` table is Laravel's own bookkeeping.

## Migrations

Applied migrations are never edited. Current set: `0001_01_01_000000_create_users_table`, `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table`, `2026_11_27_032057_create_permission_tables`, `2026_11_27_100000_add_soft_deletes_to_users_table` (adds `users.deleted_at`), `2026_11_27_100100_rename_permissions_to_action_resource` (a **data** migration: renames the first-version permissions `users.view`, `users.update`, ... to `view users`, `edit users`, ... and the role `super-admin` to `Super Admin`, in place, and drops the retired `users.assign-roles`; it changes nothing on a fresh database).

## Seeding

`php artisan db:seed` runs `DatabaseSeeder`, which:

1. calls `PermissionSeeder`: writes every name in `Role::PERMISSIONS` to `permissions` (`insertOrIgnore`), creates the `Super Admin` row in `roles` if missing, and **syncs `Super Admin` to hold every permission**. Idempotent, so it is safe to run on every deploy, and it is the only way a newly added permission reaches the DB and `Super Admin`. It clears Spatie's permission cache. It gives no account a role.
2. calls `UserSeeder`: creates the owner from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` / `SEED_OWNER_NAME` (`config/seed.php`) and, only when `APP_ENV` is `local` or `testing`, `test@example.com` / `password`; both become `Super Admin`, and only if the email had no account (deleted ones included). See `security.md`.

To seed only the catalogue (for example in production): `php artisan db:seed --class=PermissionSeeder`.

## Role and permission data

- `roles.name` and `permissions.name` are unique per `guard_name` (always `web`). The unique index is case-insensitive on MySQL, so `super admin` cannot be created beside `Super Admin`.
- Permissions reach users only through `role_has_permissions` and `model_has_roles`; `model_has_permissions` is not written by the app (tests write to it to build users with exact permissions, and `AccessGuard` still counts anything found there).
- The app writes the two pivots with the query builder (`Role::syncRolePermissions`, `User::syncUserRoles`), replacing a whole set at once, then drops Spatie's permission cache.
- Deleting a role is refused while a **live** user still holds it (`model_has_roles` joined to non-deleted users). Soft-deleting a user removes their `model_has_roles` rows.
