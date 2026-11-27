# Runbook

How to run, deploy and recover the app. Updated when: a deploy step, environment variable, scheduled job, backup or recovery procedure changes. Local setup is in `CLAUDE.md` and the root `README.md`; this file covers operating it.

Nothing has been deployed yet, so the deploy section is a checklist derived from how the app is built, not a record of a real release. Correct it the first time you deploy.

## Environment

| Variable | Local | Production |
|---|---|---|
| `APP_ENV` | `local` | `production` (this also stops the seeder creating the known-password user) |
| `APP_DEBUG` | `true` | **`false`**, or error pages leak config and stack traces |
| `APP_KEY` | `php artisan key:generate` | generate once, keep stable; changing it logs everyone out and breaks encrypted data |
| `DB_*` | root, empty password on a shared local server | a dedicated DB user with a password and only this database (KI-004) |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | `database` | `database` works; a queue worker must be running if jobs are ever dispatched |
| `MAIL_MAILER` | `log` | a real mailer, needed for password resets (`POST /forgot-password`) |

## Deploy checklist

Run in this order. Take a database backup first (below).

1. `composer install --no-dev --optimize-autoloader`
2. `npm ci && npm run build` (the `public/build` folder is git-ignored, so it must be built on the server or in CI)
3. `php artisan migrate --force`
4. **`php artisan db:seed --class=PermissionSeeder --force`**. This is the step people forget: a new permission in `Role::PERMISSIONS` does nothing until it is in the DB, and `Super Admin` does not hold it until this runs (it re-syncs that role). It is idempotent and creates no accounts.
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache` (`route:cache` was tried locally and works)
6. If a queue worker is running, `php artisan queue:restart`.

Smoke test after deploying: sign in, open `GET /users` and `GET /roles`, and confirm a user with no role gets `403` on both.

## First super-admin in production

Set the owner in `.env` before seeding (see `config/seed.php`):

```
SEED_OWNER_EMAIL=owner@yourcompany.com
SEED_OWNER_PASSWORD=choose-a-long-one     # leave empty to get a random one printed once
SEED_OWNER_NAME="Your Name"
```

then `php artisan db:seed --force` (after `config:cache`, run `config:cache` again whenever these change). The seeder creates the owner as `Super Admin` **only if that email has no account yet**, and creates `test@example.com` only when `APP_ENV` is `local` or `testing`. Once in, manage everyone from `/users`.

To promote an account that already exists (the seeder never promotes one), use the console:

```
php artisan permission:assign-role "Super Admin" <user id>
```

`<user id>` is the number in the `users` table. The `Super Admin` role exists after step 4 above. (Tracked as KI-006.)

## Recovery: locked out of role management

The app never removes the last Super Admin (nobody changes their own roles and a Super Admin cannot be deleted), but the database can be edited by hand. Fix from the command line:

```
php artisan permission:assign-role "Super Admin" <user id>
php artisan db:seed --class=PermissionSeeder     # makes sure Super Admin holds every permission
php artisan permission:cache-reset
```

## Permissions look stale

If a role change in the database does not take effect, Spatie's permission cache is stale: `php artisan permission:cache-reset`. Changes made through the UI clear it automatically. To inspect what is stored: `php artisan permission:show`.

## Backups

Not automated (see `known-issues.md`). Minimum before any deploy that runs a migration:

```
mysqldump -u <user> -p biu-mergepoint-sync > backup-YYYYMMDD.sql
```

Never run the test suite against the production database: `RefreshDatabase` drops every table. Tests use `biu-mergepoint-sync_test` through `phpunit.xml`.

## Logs

`storage/logs/laravel.log` (daily rotation depends on `LOG_STACK`). Locally `php artisan pail` tails it live.
