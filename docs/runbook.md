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
| `SESSION_DRIVER`, `CACHE_STORE` | `file` | `file` on one machine; keep `database` if several machines share the database. The web server and the scheduler / worker users must both be able to write `storage/framework` |
| `QUEUE_CONNECTION` | `database` | **a queue worker must be running**, or syncs stay `Queued` |
| `DB_PERSISTENT`, `DB_EMULATE_PREPARES` | `true` only when the database is on another machine | same advice: with the database on the same host they gain little |
| `AUTH_CACHE_TTL` | unset (300) | `0` if several machines share the database |
| `SERVER_TIMING` | `true` while looking into speed | `false` (default), `true` only while diagnosing |
| `MERGEPOINT_CLIENT_ID`, `MERGEPOINT_CLIENT_SECRET`, `EPP_<FARM>_GOOGLE_SHEET_ID` (six), `FARM_PLANNING_<FARM>_GOOGLE_SHEET_ID` (six), `DAILY_FARM_GOOGLE_SHEET_ID`, `MPLF_H1_10_GOOGLE_SHEET_ID`, `MPLF_H11_20_GOOGLE_SHEET_ID` | from the Apps Script properties | the same |
| `MERGEPOINT_TEST_MODE` | `true` (nothing is sent) | only the starting value: use the **Test mode** switch in System Configuration |
| `MERGEPOINT_TIMEZONE` | `Asia/Manila` (decides which month is synced) | the same |
| `MAIL_MAILER` | `log` | a real mailer, needed for invitations (`POST /users`) and password resets (`POST /forgot-password`); `log` locally sends nothing |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | empty = Google sign-in off | from a Google Cloud OAuth client (Web application) whose redirect URI is `<APP_URL>/auth/google/callback` |
| `APP_URL` | the exact address you open, for example `http://localhost:8000` | the public `https` address. Google sign-in builds its callback from it and fails if it differs |

## Deploy checklist

Run in this order. Take a database backup first (below).

1. `composer install --no-dev --optimize-autoloader`
2. `npm ci && npm run build` (the `public/build` folder is git-ignored, so it must be built on the server or in CI)
3. `php artisan migrate --force`
4. **`php artisan db:seed --class=PermissionSeeder --force`**. This is the step people forget: a new permission in `Role::PERMISSIONS` does nothing until it is in the DB, and `Super Admin` does not hold it until this runs (it re-syncs that role). It is idempotent and creates no accounts.
5. `php artisan storage:link` (once per server; without it the uploaded logo is a broken image). `storage/app/public` must be writable and must survive deploys.
6. `php artisan config:cache && php artisan route:cache && php artisan view:cache` (`route:cache` was tried locally and works)
7. Keep **one** queue worker running under a process manager: `php artisan queue:work --tries=1`. One worker runs syncs one at a time, which is what spaces the calls to MergePoint. Run `php artisan queue:restart` after each deploy and after any `.env` change (a worker keeps the old config).

Smoke test after deploying: sign in, open `GET /users` and `GET /roles`, and confirm a user with no role gets `403` on both.

## Slow pages

- **Where the time goes:** with `SERVER_TIMING=true`, DevTools (Network, the request, Timing, **Server Timing**) shows `boot`, `total` and `db` in ms, the query count, and how PHP is served. "Waiting for server response" minus `total` is time before PHP started: the request waited in line or the web server is slow. Only people with `view audit logs` get the header.

- Time is mostly database round trips. Check the `.env` keys above, then restart the web server **and** the queue worker; changing `SESSION_DRIVER` signs everyone out once.
- The first request after a restart or a long idle opens a new connection and takes about a second longer.
- `php artisan serve` on Windows answers **one request at a time** (`PHP_CLI_SERVER_WORKERS` does nothing there), so DevTools shows waiting time for requests queued behind others. Apache or PHP-FPM does not.
- To serve requests side by side on Windows, stop `artisan serve` and run, in PowerShell from the project folder, `C:\xampp\apache\bin\httpd.exe -C "Define APP $($PWD.Path.Replace('\','/'))" -f "$PWD\scripts\apache-dev.conf"` (a separate Apache on port 8000 with PHP 8.4; XAMPP's own setup is not touched; Ctrl+C stops it; errors go to `storage/logs/apache-dev.log`). Run `queue:work`, `schedule:work` and `npm run dev` as before, **not** `composer dev`, which starts `artisan serve` on the same port. For local development only.

## Syncs

- **A run stays `Queued`**: no worker is running (`composer dev` starts one, or `php artisan queue:work`).
- **A run stays `Running` or `Stopping`** after the worker was killed: after 11 silent minutes it is closed as `cancelled` the next time a sync page or the dashboard is opened, or the item is run again. Check the data in MergePoint before running it again.
- **Stop did not stop it**: the request had already been sent. MergePoint finishes it regardless.
- **First live use**: fill `.env`, `php artisan config:clear`, restart the worker, switch **Test mode** off in System Configuration (no restart needed for that), then run one farm and colour and compare with an Apps Script run.
- While the weekly Tuesday schedule is still in Apps Script, the app cannot see those runs: do not run by hand while they are going (about 12:00 to 13:00).

## Scheduled syncs

**For now Apps Script does the scheduling** (`decisions.md` D-022): keep **Allow scheduled syncs** off. The scheduler cron and the steps below are for when scheduling moves into the app.

- Three things must be running: the web server, a queue worker and the scheduler (`php artisan schedule:work` locally; `composer dev` starts all three).
- On cPanel add two cron jobs, using the same PHP 8.4 path for both:

```
* * * * * cd /home/USER/app && flock -n storage/framework/queue.lock php artisan queue:work --tries=1 --max-time=55 >/dev/null 2>&1
* * * * * cd /home/USER/app && php artisan schedule:run >/dev/null 2>&1
```

- Nothing runs until **System Configuration → Allow scheduled syncs** is on and the item is switched on under `/schedules`.
- Delete the matching Apps Script trigger (`prepareEPP`; for farm planning the weekly `prepareFarmPlanning` and any pending `runFarmPlanning<FARM>`) first, or the sync runs twice.
- The farm planning script ran every Tuesday around 12:00, one farm every 3 minutes: on `/schedules` that is Tue 12:03 (MPLF), 12:06 (CLF), 12:09 (RMF), 12:12 (MRLF), 12:15 (SPLF), 12:18 (VLF).
- To enter either set at once, use **Schedule several** on `/schedules`: tick the farms and give the first time (12:03, or 09:03 for daily farm).
- Daily farm: also delete the weekly `prepareWeeklyTrigger` and any pending `runDailyFarm...` triggers. The script says 09:00, one job every 3 minutes: 09:03 (RMF), 09:06 (MRLF), 09:09 (VLF), 09:12 (CLF), 09:15 (SPLF), 09:18 (CEBU), 09:21 (MPLF H1-10), 09:24 (MPLF H11-20). The weekday is not in the script; read it from the Apps Script trigger.
- A run more than 10 minutes late (server down) is skipped, not caught up.

### Moving a schedule off Apps Script

Do it one set at a time (EPP, farm planning, daily farm, ...), away from that set's run time, and only once the app runs on a server that is always on.

1. Turn **Allow scheduled syncs** on (`/schedules` does not exist while it is off) and save the set with the same day and time, each schedule left **off**.
2. In the Apps Script editor run `listTriggers` below. It only shows the signed-in Google account's triggers, so every person who created one must do steps 2 and 3. The editor's **Triggers** page also shows who owns each.
3. Put the handler names of the set you moved (and no others) in `moved`, then run `deleteMovedTriggers`. Run `listTriggers` again to confirm.
4. Turn those schedules on, and after the first run check the **Scheduler log** and history.

```js
function listTriggers() {
  ScriptApp.getProjectTriggers().forEach(t => console.log(t.getHandlerFunction()));
}

function deleteMovedTriggers() {
  const moved = /^(prepareEPP)/; // farm planning: prepareFarmPlanning|runFarmPlanning  daily: prepareWeeklyTrigger|runDailyFarm
  ScriptApp.getProjectTriggers()
    .filter(t => moved.test(t.getHandlerFunction()))
    .forEach(t => { ScriptApp.deleteTrigger(t); console.log('Deleted ' + t.getHandlerFunction()); });
}
```

Afterwards nobody should run the old `prepare...` functions by hand: they may create the triggers again, and the app cannot see Apps Script runs.
- **Nothing ran?** Read the **Scheduler log** on `/schedules`: it says when the scheduler last checked in, and why a due schedule did not fire (it is off, or the master switch is).

## First super-admin in production

Set the owner in `.env` before seeding (see `config/seed.php`):

```
SEED_OWNER_EMAIL=owner@yourcompany.com
SEED_OWNER_PASSWORD=choose-a-long-one     # leave empty to get a random one printed once
SEED_OWNER_FIRST_NAME="Your"
SEED_OWNER_LAST_NAME="Name"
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

The database does not hold the uploaded logo: copy `storage/app/public` too.

Never run the test suite against the production database: `RefreshDatabase` drops every table. Tests use `biu-mergepoint-sync_test` through `phpunit.xml`.

## Recovery: local XAMPP MySQL will not start (InnoDB corruption)

The sign is `log sequence number ... is in the future` or `Data structure corruption` in `C:\xampp\mysql\data\mysql_error.log`.

1. With MySQL stopped, copy `C:\xampp\mysql\data` somewhere safe. Delete nothing.
2. On a **second copy**, start `mysqld` with its data and InnoDB directories pointed there, on another port, with `--innodb-force-recovery=1`, raising the level only until it stays up (5 and 6 can lose recent writes).
3. `mysqldump --databases <name>` each database and check each file ends with `Dump completed`.
4. Rename `data`, copy `C:\xampp\mysql\backup` to `data`, start MySQL normally and import the dumps. This resets MySQL accounts and passwords to XAMPP's defaults.

## Logs

`storage/logs/laravel.log` (daily rotation depends on `LOG_STACK`). Locally `php artisan pail` tails it live.
