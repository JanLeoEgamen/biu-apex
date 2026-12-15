# Changelog

Updated when: every feature, fix, error resolved, or schema or permission change.

## [Unreleased]

- feature: **The reporting summaries refresh takes a year and month.** The Refresh card on Data Updates has a month box (blank = current month); `POST /syncs` `period` now also applies to `refresh-summaries`, and the job calls `POST /refresh_reporting_summaries?year=YYYY&month=MM` (it sent no period before). The history shows the month; scheduled refreshes use the current one. Deploy: `npm run build`, then `php artisan queue:restart` on every worker machine.

- feature: **Month to sync** on EPP Sync (farm colours and egg purchase) and Farm Planning: pick a past month, or leave it blank for the current one. `POST /syncs` takes `period` (`Y-m`); the confirmation names the month and warns when it is not the current one (D-026). Deploy: `npm run build`.

- error: SPLF **White** failed with `Requested entity was not found` and VLF **Brown** with `Unknown sync: vlf-brown`, while the Apps Script worked. This machine's code and sheet IDs were correct; the runs are taken from the shared database by a worker on another machine (their errors are not in this `storage/logs/laravel.log`), which has stale code or config. No code change. On that machine: deploy the current code, copy the 44-character `EPP_SPLF_GOOGLE_SHEET_ID`, run `php artisan config:cache`, then `php artisan queue:restart`.

- change: better layout on phones. Wide tables scroll inside their card and start in card view below 640px (until a view is picked); the long system name no longer pushes the top bar apart; the sign-in and error pages keep a margin and clear the theme button; the Users and Roles headings wrap their button; the schedule modal lists syncs in one column; page padding is tighter and matches the headings. Deploy: `npm run build`.

- fix: on production every table showed "DataTables warning: table id=users-table - Ajax error" and stayed empty. Root cause: the host (Apache, probably ModSecurity) answered `GET /users` with status `406 Not Acceptable` although Laravel had built the feed correctly (the body and Laravel's `Set-Cookie` / `Server-Timing` headers were intact), and DataTables discards the body of any 4xx. `ui/table.js` now loads the feed itself (`feed()`): a body that parses and carries `data` is used whatever the status, a `401` reloads, our own abort is silent, anything else shows one warning. Works for every `makeTable` page, including the server side **Audit Log**: its first version of `feed()` dropped DataTables' request parameters (`draw`, `start`, `length`, `order`, `search`), so `/audit-logs` loaded forever; `feed()` now sends them (`flatten()`). The host rule is still to be whitelisted (`known-issues.md` KI-027). Deploy: `npm run build`.

- fix: long labels were cut with "…" (sidebar links such as **MergePoint Data Updates** and **System Configuration**, the system name beside the logo, the email in the account menu). Sidebar links now wrap to a second line, the name beside the logo shows up to two lines, and the account menu name and email have more room. A collapsed sidebar is unchanged (icons only). Deploy: `npm run build`.

- change: the sidebar link and page title **Data Updates** now read **MergePoint Data Updates**, and the card **DTR STS** reads **MergePoint DTR STS** (`layouts/sidebar`, `syncs/index`). The role form's section name stays `Data Updates` (`Role::PERMISSION_SECTIONS`). Deploy: `npm run build`.

- change: the landing page (`welcome`) headline now reads **Your data, exchanged in one click** (was "Your sheets, merged in one click") to fit the system name (**BIU APEX - Centralized API Exchange Platform**). The name itself was already read from `config('app.name')`. Deploy: `npm run build`.

- change: VLF has EPP **Brown** again (with **Both** and its Brown schedule); **Run all** on `/syncs` is 11 syncs. Only SPLF Brown stays in `missing_tabs`. Deploy: `php artisan config:clear` (or `config:cache`), `php artisan queue:restart`.

- change: the login page leads with Google: **Continue with Google** (was **Sign in with Google**, also in the invitation email) is the primary button, at the bottom; email and password above it are hidden behind a **Use email and password** button (open already after an error or a status message). Without Google set up, the page is as before. Deploy: `npm run build`, `php artisan queue:restart`.

- change: SPLF and VLF have no Brown for now, so their **Brown** (and **Both**) buttons, and their Brown schedules, are gone; **Run all** on `/syncs` is 10 syncs. Set by `missing_tabs` in `config/mergepoint.php`. Past Brown runs stay in `sync_runs` but are no longer listed on `/syncs`; saved schedules and the `run-brown splf` / `run-brown vlf` permissions are kept for when it returns. Deploy: `php artisan config:clear` (or `config:cache`), `php artisan queue:restart`.

- error: SPLF **White** / **Brown** failed with `HTTP 500 ... Google Sheets API read failed ... Requested entity was not found` while the Apps Script worked. Root cause: `EPP_SPLF_GOOGLE_SHEET_ID` in `.env` was cut off (35 of 44 characters). Restored the full ID; no code change. Check the same key on any other machine, then `php artisan queue:restart`.

- fix: a "DataTables warning: ... Invalid JSON response" popup while a sync changed status. Two history reloads overlapped (the 5 s timer and the live log poll), the newer one aborted the older, and DataTables 3 reports an abort as invalid JSON. `ui/table.js` now ignores status `0` for every table. Deploy: `npm run build`.

- feature: opt-in `Server-Timing` header (`SERVER_TIMING=true`, ported from Cucina), in ms, for people with `view audit logs`; slow after-response work is logged.

- fix: page loads of 1 to 2 s on a Windows machine although each page takes less: `php artisan serve` answers one request at a time there, so a click waited behind the previous page's table or log request. Added `scripts/apache-dev.conf`, an optional separate Apache (PHP 8.4) for local use (`runbook.md`, "Slow pages").
- change: **requests answer in milliseconds against a remote database** (D-025, ported from Cucina). Root cause of 8 s page loads: every query was a network round trip (about 195 ms each way here) and a page made 7 to 12 of them, two trips each, on a new connection every time. Now: sessions and cache in files, the signed-in user with roles and permissions cached, settings cached, optional kept-open connection (`DB_PERSISTENT`) and one trip per query (`DB_EMULATE_PREPARES`), `AccessGuard` asks nothing extra for a Super Admin, one read fewer in the sync status check, and Apache compression and asset caching in `public/.htaccess`. Measured against the remote database, inside the app: sync pages 7 queries to 1 (about 220 ms), live log 9 to 3 (540 ms), dashboard 12 to 4 (780 ms), users and roles pages about 400 ms; add about 175 ms per request for the kept connection's check. Deploy: set the four `.env` keys (`runbook.md`), restart the web server and queue worker; everyone signs in once more.
- security: a session now ends when its account's password changes (`AuthenticateSession`), which keeps a restored account's old sessions out now that sessions are files.

- feature: error pages in the app's theme (light and dark, saved name and logo) with **Go back** and **Go home**, for every 4xx and 5xx status. Deploy: `npm run build`.

- change: the default logo is a merge-point emblem (three nodes flowing into one core) instead of the app name's first letter. An uploaded logo still wins. Deploy: `npm run build`.

- fix: in dark mode, hovering **Log out** or **Profile** in the account menu no longer turns the row white with unreadable text, and the menu casts a dark shadow instead of a bright glow.

- change: the History **View** switch (Table / Cards) sits on the title row, leaving the filters and search on one line.
- fix: a stray vertical scrollbar on the History table.

- change: on signed-out pages the card's layers are even rings on all sides instead of stepping out top-left, with more room under the logo. Deploy: `npm run build`.

- change: sync history has tighter cells, status, period and time on one line, and a search box that fills its row. Deploy: `npm run build`.

- change: sync pages are two columns on wide screens (1280px up): compact run rows on the left (global actions, then farms), Live log and History on the right. Deploy: `npm run build`.
- fix: dialogs open in the middle of the screen instead of at the top.

- change: cards on signed-in pages lose the stacked layers, which collided in grids, and keep a thin edge and glow; the sync pages have tighter, even spacing. Deploy: `npm run build`.

- change: sync pages are better balanced: single-run cards and **All farms** put the name on the left and the button on the right, with more room around the stacked card layers. Deploy: `npm run build`.
- change: new colour theme across the app: electric blue to cyan in place of indigo to violet, soft background glows in light and dark, and visible edges on cards and the layers behind them (D-024). Deploy: `npm run build`.

- feature: **Audit Log** (`GET /audit-logs`): who changed users, roles, permissions, system configuration, schedules and profiles, who queued or stopped syncs, and sign ins, outs and failures. New table `audit_logs`, new permission `view audit logs` (KI-007, D-023). Deploy: `php artisan migrate --force`, `php artisan db:seed --class=PermissionSeeder --force`, `npm run build`, `php artisan queue:restart`.
- change: new welcome page (`GET /`) in place of Laravel's starter page: logo with animated data streams merging into it (CSS only, still for reduced motion), headline, **Log in** or **Go to dashboard**, three feature tiles and the theme toggle. Deploy: `npm run build`.
- change: the signed-out pages (login, password reset and the rest of the guest layout) show the same data streams (`x-merge-streams`) flowing in behind the card. Deploy: `npm run build`.
- fix: on those pages the theme toggle sat above the logo instead of top right; the component's `relative` beat the `absolute` passed to it.
- feature: more table filters: sync history (Sync, Status, Started), Schedules (Type, Schedule, Day) and Users (Status). Deploy: `npm run build`.
- fix: a run whose worker died is closed by itself after 11 silent minutes (KI-018).
- fix: an expired session goes to the sign-in page instead of a browser alert and a stalled log (KI-019).
- feature: a toast when a sync run ends, while its page is open (KI-020).
- fix: the two MPLF daily jobs start 3 minutes apart like the other daily jobs (KI-025). Deploy: `npm run build`, `php artisan queue:restart`.
- feature: `SyncRoleSeeder` creates one role each for EPP Sync, Farm Planning and Daily Farm. Deploy: `php artisan db:seed --class=SyncRoleSeeder --force`.
- change (access): while **Allow scheduled syncs** is off, Schedules is gone from the sidebar and dashboard and its routes answer `404`. Saved schedules are kept.
- decision: Apps Script stays the only scheduler for now; the app's schedules are kept but left switched off (D-022).
- docs: runbook steps and a script for removing the Apps Script triggers when a schedule moves into the app (KI-017).
- feature: **Run all** on EPP Sync, and **Schedule several** on `/schedules` to give many syncs one set of days and a time. Syncs of more than one farm start 3 minutes apart (including the existing Run all on Farm Planning and Daily Farm). `PUT /schedules` takes `items[]` instead of `item`. Deploy: `npm run build`, `php artisan queue:restart`.
- change (auth): users are now **invited**. Public registration (`GET /register`, `POST /register`) is removed; `POST /users` takes only email and roles and emails a sign-in link; the name is filled in on the first Google sign-in. Deploy: a working mailer.
- feature: inviting a deleted user's email restores that account with the new roles; its old password, sessions and reset tokens are dropped and its schedules switched off.
- feature: **Resend invite** on invited users (`POST /users/{id}/invite`, `create users`, 6 a minute).

- change: the role form's permission picker is grouped like the sidebar (EPP Sync, Farm Planning, Daily Farm, Data Updates, replacing the single Farms section), wider and aligned, with "select all" per section and per row, a selected count, pinned section headings and a visible note about locked boxes. Each section is a card with its rows nested under it and its own count, and the list fits the screen height.

- error: local XAMPP MySQL would not start (InnoDB corruption, `log sequence number ... is in the future`). Recovered at `innodb_force_recovery=6`, exported and rebuilt the data folder. Steps are in `runbook.md`. No code change.
- feature: **Sign in with Google** for existing accounts (`GET /auth/google`, `GET /auth/google/callback`, package `laravel/socialite`). It never creates an account, and Google always asks which account to use. `APP_URL` must be the address the app is opened on (the callback is built from it). Deploy: `composer install`, add `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` to `.env`, `php artisan config:cache`.
- feature: sync cards show each item's last run and lock while it is queued or running; the confirmation on EPP Sync and Farm Planning names the month being replaced; `GET /syncs/log` also returns `period`, `busy` and `last`.

- fix: the sync history no longer replays its fade on every refresh, and now picks up a teammate's or scheduled run. The delete-account text no longer claims data is permanently deleted. Each page has its own browser tab title.

- feature: the **Dashboard** shows runs queued or running, succeeded and failed today, schedules on, and the 8 newest runs, each only to those with `view syncs` / `view schedules`.

- feature: **Daily Farm** page (`/syncs/daily-farm`): eight daily farm operations jobs (`GET .../ingest/dailyFarmOperations`), **Run all** and `/schedules` (which now shows 50 rows per page). Seven `run-daily <farm>` permissions, new farm row CEBU on the roles page. Deploy: add `DAILY_FARM_GOOGLE_SHEET_ID`, `MPLF_H1_10_GOOGLE_SHEET_ID`, `MPLF_H11_20_GOOGLE_SHEET_ID` to `.env`, `php artisan db:seed --class=PermissionSeeder`, `php artisan queue:restart`.

- feature: new **Data Updates** page (`/syncs/data-updates`) with the **DTR STS** update (`POST .../mergepoint/dtr_sts/update?date=`) and **Refresh reporting summaries**, moved from EPP Sync. New permission `run dtr sts`, column `sync_runs.sync_date`. `GET /syncs/log` now takes `?page=` instead of `?planning=1`. Deploy: `php artisan migrate`, `php artisan db:seed --class=PermissionSeeder`, `php artisan queue:restart`.

- change: farm planning has its own page, **Farm Planning** (`/syncs/farm-planning`), and the Syncs page is now **EPP Sync**. Each shows only its own live log and history.

- feature: **Farm planning** sync per farm (`GET .../ingest/farm_planning`, tab `FARM_DATASHEET`) on its page (a card per farm, plus **Run all**) and `/schedules`. Six `run-planning <farm>` permissions; the roles page section **EPP farms** is now **Farms**. Deploy: add the six `FARM_PLANNING_<FARM>_GOOGLE_SHEET_ID` keys to `.env`, `php artisan db:seed --class=PermissionSeeder`, `php artisan queue:restart`.

- feature: **Egg purchase** sync (`GET .../ingest/egg_purchase` for the current month) on `/syncs` and `/schedules`, with the permission `run egg purchase`. Deploy: `php artisan db:seed --class=PermissionSeeder`, `php artisan queue:restart`.

- feature: in the Live log table, successful runs are green, failed runs red, and a running run shows a spinner.

- feature: the **Live log** has a **Text / Table** view switch; `GET /syncs/log` also returns `rows`.

- feature: a **Scheduler log** on the Schedules page: last check-in, what was queued or skipped, and why a due schedule did not fire (`GET /schedules/log`).
- fix: a saved schedule could look set up and never run, because "Run on this schedule" was easy to miss. The label now says what unticked means, a new schedule opens ticked, the toast says when it was saved OFF, and the not-running warning updates by itself.
- change: the history's **Log** button opens that run's log in its own modal instead of narrowing the Live log box.

- feature: **Test mode** is a switch in System Configuration. It wins over `MERGEPOINT_TEST_MODE` once saved, and the queue worker follows it without a restart.
- error: saving a schedule always failed in the browser: `form.elements.item` is the collection's own `item()` method, so the field named `item` stayed empty. Fix: look the input up by selector. Found by the browser check.
- feature: **Schedules** page (`/schedules`): weekdays and a time per sync item, plus **Allow scheduled syncs** in System Configuration (off by default). New table `sync_schedules`, column `sync_runs.scheduled`, permissions `view schedules` / `edit schedules`. Deploy: `php artisan migrate`, `php artisan db:seed --class=PermissionSeeder`, add the `schedule:run` cron, restart the queue worker.
- fix: tests could have sent real MergePoint requests, because they read the live `.env`; `tests/TestCase.php` now blocks every outgoing request that is not faked.
- error: syncs stayed in test mode after `MERGEPOINT_TEST_MODE=false`. Cause: `.vscode/settings.json` had `python.terminal.useEnvFile: true`, so the worker's terminal held the old `.env` values, which override the file. Fix: set to `false`. Because the same thing could point tests at the dev database, `tests/TestCase.php` now refuses any database whose name does not end in `_test`.
- feature: **Stop** a sync (`POST /syncs/{id}/cancel`): a waiting run is cancelled; a running one stops only if its request has not been sent yet. Each history row also has a **Log** button for that run alone. New statuses `stopping`, `cancelled`.
- feature: a **Live log** on the Syncs page shows each step of a run as it happens (like the Apps Script execution log). New column `sync_runs.log` and `GET /syncs/log`. Deploy: `php artisan migrate`, restart the queue worker.
- feature: **Syncs** page (`/syncs`): run the MergePoint EPP syncs (per farm and colour) and the reporting summary refresh, with a run history. New `sync_runs` table, 14 permissions, `config/mergepoint.php`, queued job. The token is cached for 23 hours, with `401` and `429` handling. Test mode is on until `MERGEPOINT_TEST_MODE=false`. Deploy: `php artisan migrate`, `php artisan db:seed --class=PermissionSeeder`, fill the new `.env` keys, run a queue worker.
- fix: `composer dev`'s queue listener would have killed any job after 60 s (now `--timeout=0`), and `retry_after` (now 660 s) would have handed a long job out twice.
- feature: every table (Users, Roles) has a **View** control to switch between table and cards. The choice is remembered in the browser.
- feature: the table filters (users **Role**; roles **Type** and **Usage**) are dropdowns instead of rows of pills. "Show" (rows per page) is unchanged.
- feature: saving an edit now asks first. The Edit user and Edit role modals ask inline (`<x-confirm-bar>`); the system configuration, profile and password forms ask in a modal (`data-confirm`, `resources/js/ui/confirm.js`). Deletes already asked.
- fix: Tab in a modal no longer gets stuck on a hidden button.
- feature: System Configuration page (`/system-configuration`) to change the system's name and logo. New `settings` table and permissions `view system configuration` / `edit system configuration`. The welcome page title now follows the name. Deploy: `php artisan migrate`, `php artisan db:seed --class=PermissionSeeder`, `php artisan storage:link`.
- schema: `users.name` is split into `first_name` and `last_name`; the users modal, register and profile forms ask for both. `SEED_OWNER_NAME` is replaced by `SEED_OWNER_FIRST_NAME` / `SEED_OWNER_LAST_NAME`. Deploy: `php artisan migrate`.
- fix: the sidebar's expand button no longer drops under the brand and pushes the links down: one button on the sidebar's edge now collapses and expands it. Collapsed link icons are centred in their highlight.
- feature: switching pages from the sidebar, brand or Profile link is AJAX (`resources/js/ui/navigate.js`): the browser no longer reloads. `users.js`, `roles.js` and `ui/table.js` now cope with being left and revisited (`decisions.md` D-013).
- error: this file held only the character `1` (as committed in `e407b71`); the header was restored. Entries from before this change are not in git.
