# Database

MySQL (MariaDB 10.4 locally), utf8mb4. Dev DB `biu-mergepoint-sync`; tests use `biu-mergepoint-sync_test` (see `testing.md`). Updated when: any migration, table, column, status value or seeder changes.

## Tables

| Table | Purpose | Notes |
|---|---|---|
| `users` | people who can sign in | `first_name`, `last_name` (both empty strings for an invited user until the first Google sign-in or a profile save; the full name is computed by `User::fullName()`, never stored), `email` (unique **including deleted rows**; inviting a deleted one restores that row), `email_verified_at`, `password` (hashed), `remember_token`, `deleted_at` (soft delete: every read filters `deleted_at IS NULL`) |
| `password_reset_tokens` | password reset links | keyed by `email` |
| `sessions` | web sessions, only with `SESSION_DRIVER=database` (the default here is `file`) | `user_id` indexed |
| `cache` | cache store, only with `CACHE_STORE=database` | |
| `cache_locks` | cache atomic locks | |
| `jobs` | queue (`QUEUE_CONNECTION=database`) | |
| `job_batches` | queue batches | |
| `failed_jobs` | failed queue jobs | |
| `permissions` | Spatie: one row per permission | unique (`name`, `guard_name`) |
| `roles` | Spatie: one row per role | unique (`name`, `guard_name`) |
| `model_has_permissions` | Spatie: direct user→permission | unused by the app (permissions go through roles) |
| `model_has_roles` | Spatie: user→role | `model_type` is `App\Models\User` |
| `role_has_permissions` | Spatie: role→permission | |
| `settings` | system-wide settings, one row per key | `key` (primary), `value` (nullable), timestamps; keys in use: `name`, `logo` (path on the public disk), `scheduled_syncs` (`1` / `0`, absent = off), `test_mode` (`1` / `0`, absent = follow `MERGEPOINT_TEST_MODE`). Created by `2026_11_27_110000_create_settings_table` |
| `sync_runs` | one row per requested sync (the history) | `item` (for example `mplf-white`, `refresh-summaries`), `user_id` (who asked), `year`, `month` (period, fixed when queued), `sync_date` (the day, only for `dtr-sts`; else null), `status`: `queued`, then `running`, then `success` / `failed` / `test`, or `cancelled` (from `queued`, or from `running` through `stopping`); `rows_inserted`, `rows_deleted`, `message`, `log` (one timestamped line per step), `started_at`, `finished_at`. Rows are never deleted. Created by `2026_11_27_130000_create_sync_runs_table` |
| `audit_logs` | the audit log, one row per action, append only | `user_id` (null for a failed sign in; no foreign key), `actor` (name and email copied at the time), `action` (a sentence), `subject`, `changes` (JSON: `field: [old, new]`, or `{added, removed}` for roles and permissions), `ip`, `created_at`. Never pruned. Created by `2026_12_01_100000_create_audit_logs_table` |
| `sync_schedules` | when a sync item runs by itself, at most one row per item | `item` (unique), `days` (ISO weekdays, comma separated), `time` (`H:i` in `MERGEPOINT_TIMEZONE`), `enabled`, `user_id` (who set it; scheduled runs are theirs), `last_slot` (the `Y-m-d H:i` it last fired for). Created by `2026_11_27_150000_create_sync_schedules_table` |

The `migrations` table is Laravel's own bookkeeping.

## Migrations

Applied migrations are never edited. Current set: `0001_01_01_000000_create_users_table`, `0001_01_01_000001_create_cache_table`, `0001_01_01_000002_create_jobs_table`, `2026_11_27_032057_create_permission_tables`, `2026_11_27_100000_add_soft_deletes_to_users_table` (adds `users.deleted_at`), `2026_11_27_100100_rename_permissions_to_action_resource` (a **data** migration: renames the first-version permissions `users.view`, `users.update`, ... to `view users`, `edit users`, ... and the role `super-admin` to `Super Admin`, in place, and drops the retired `users.assign-roles`; it changes nothing on a fresh database), `2026_11_27_120000_split_users_name_into_first_and_last_name` (replaces `users.name` with `first_name` and `last_name`: the last word becomes the last name; a one-word name gets an empty last name; reversible), `2026_11_27_130000_create_sync_runs_table`, `2026_11_27_140000_add_log_to_sync_runs_table` (adds `sync_runs.log`), `2026_11_27_150000_create_sync_schedules_table` (also adds `sync_runs.scheduled`), `2026_11_27_160000_add_sync_date_to_sync_runs_table` (adds `sync_runs.sync_date`). Then `2026_12_01_100000_create_audit_logs_table`.

## Seeding

`php artisan db:seed` runs `DatabaseSeeder`, which:

1. calls `PermissionSeeder`: writes every name in `Role::PERMISSIONS` to `permissions` (`insertOrIgnore`), creates the `Super Admin` row in `roles` if missing, and **syncs `Super Admin` to hold every permission**. Idempotent, so it is safe to run on every deploy, and it is the only way a newly added permission reaches the DB and `Super Admin`. It clears Spatie's permission cache. It gives no account a role.
2. calls `SyncRoleSeeder`: creates the roles `EPP Sync`, `Farm Planning` and `Daily Farm` if missing, each with `view syncs` and that page's section of `Role::PERMISSION_SECTIONS` (EPP includes `run egg purchase`). An existing role of that name is not changed, so a permission added later has to be ticked by hand. It gives no account a role. Alone: `php artisan db:seed --class=SyncRoleSeeder`.
3. calls `UserSeeder`: creates the owner from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` / `SEED_OWNER_FIRST_NAME` / `SEED_OWNER_LAST_NAME` (`config/seed.php`) and, only when `APP_ENV` is `local` or `testing`, `test@example.com` / `password`; both become `Super Admin`, and only if the email had no account (deleted ones included). See `security.md`.

To seed only the catalogue (for example in production): `php artisan db:seed --class=PermissionSeeder`.

## Role and permission data

- `roles.name` and `permissions.name` are unique per `guard_name` (always `web`). The unique index is case-insensitive on MySQL, so `super admin` cannot be created beside `Super Admin`.
- Permissions reach users only through `role_has_permissions` and `model_has_roles`; `model_has_permissions` is not written by the app (tests write to it to build users with exact permissions, and `AccessGuard` still counts anything found there).
- The app writes the two pivots with the query builder (`Role::syncRolePermissions`, `User::syncUserRoles`), replacing a whole set at once, then drops Spatie's permission cache.
- Deleting a role is refused while a **live** user still holds it (`model_has_roles` joined to non-deleted users). Soft-deleting a user removes their `model_has_roles` rows.
