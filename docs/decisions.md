# Decision log

Why the project is the way it is. Short entries, newest last. A decision is recorded when it was a real choice between options and reversing it later would cost something. Updated when: a significant technical or product choice is made, or an old one is reversed (add a new entry; never rewrite history, mark the old one **Superseded by D-nnn**).

Format: **what we chose**, **why**, **what it costs us**.

## D-001 MySQL, not SQLite (2026-11-27)

- **Chose:** MySQL (MariaDB 10.4 locally). Dev DB `biu-mergepoint-sync`, tests on `biu-mergepoint-sync_test`.
- **Why:** the owner asked for MySQL, and it is what production will most likely run. Testing on the same engine catches collation, index-length and case-sensitivity differences that SQLite hides.
- **Cost:** tests need a running MySQL and a second database, and `RefreshDatabase` drops every table in whatever DB it points at. That nearly wiped the dev DB once, hence the pinned test DB (see the first Gotcha in `CLAUDE.md`).

## D-002 Spatie `laravel-permission`, not hand-rolled roles (2026-11-27)

- **Chose:** `spatie/laravel-permission` 8, guard `web`, teams off.
- **Why:** it was already in `composer.json`; role/permission storage, caching and the `can()` integration are solved problems with a maintained migration.
- **Cost:** a dependency, and its cache must be cleared when permissions change outside the app (`php artisan permission:cache-reset`).

## D-003 Permissions go to roles only, never directly to users (2026-11-27)

- **Chose:** the UI assigns permissions to roles and roles to users. `model_has_permissions` is unused by the app.
- **Why:** one place to answer "who can do X": look at the roles. Direct grants make audits and offboarding error-prone.
- **Cost:** a one-off exception needs its own role. Tests use direct grants only as a shortcut (`userWith()`).

## D-004 The permission catalogue is code, not data (2026-11-27)

- **Chose:** the permission names are one list, `Role::PERMISSIONS` in `app/Models/Role.php`, written to the DB by `PermissionSeeder`; admins pick from them, they cannot create new ones. *(First version: constants in `app/Support/Permissions.php` with dotted names like `users.view`. Changed by D-010 to follow Cucina; the old names were renamed in place by a data migration.)*
- **Why:** every permission must be checked by some controller to mean anything. A permission invented in the UI would guard nothing, and a mistyped string denies everyone silently.
- **Cost:** adding a permission needs a code change plus running `PermissionSeeder` on deploy (see `recipes.md`). The harness reads the quoted words in the list, so no apostrophes inside it.

## D-005 `Super Admin` is a protected role that simply holds every permission (2026-11-27)

- **Chose:** one role, named `Super Admin`, immutable in the UI, that the seeder gives every permission. *(First version used a `super-admin` role plus `Gate::before` and hand-written guards. **Superseded by D-010**: the `Gate::before` was removed and `AccessGuard` replaced the guards.)*
- **Why:** an all-powerful role that is also editable is a privilege-escalation path (`edit users` can set passwords). Holding real permissions means there is one way to be allowed, not two, and `AccessGuard` can compare permission sets with no special case for the shortcut.
- **Cost:** a new permission does nothing for `Super Admin` until `PermissionSeeder` runs again (documented in `security.md` and `runbook.md`).

## D-006 Authorisation in each controller's `middleware()`, not on the route (2026-11-27)

- **Chose:** `HasMiddleware` with one `permission:<name>` entry per action; routes carry only the URL, the name and `whereNumber`. *(First version used `->can()` on each route. **Superseded by D-010.**)*
- **Why:** it is Cucina's convention, so the same pattern reads the same in both projects, and the permission sits next to the action it protects. `scripts/harness.php` still verifies each `METHOD /uri` is documented.
- **Cost:** the permission is no longer visible in `routes/web.php`, so `api.md` lists it per endpoint. Spatie's middleware aliases must be registered in `bootstrap/app.php` or every guarded page fails with "Target class [permission] does not exist". **Revisit** when the first record-level rule appears (for example "only edit your own team's items"); that is the point to introduce policies.

## D-007 Server-rendered Blade with Alpine, no SPA (2026-11-27)

- **Chose:** Breeze's Blade stack.
- **Why:** it is what the project started with, the screens are forms and tables, and there is no API consumer yet.
- **Cost:** no JSON API. If a mobile or external client appears, add one deliberately (new routes, new `api.md` section).

## D-008 Dimensional Layering theme as three CSS classes (2026-11-27)

- **Chose:** `layer-card`, `layer-tile`, `layer-tag` in `resources/css/app.css`, applied to every page.
- **Why:** the owner picked this style (uistyleguide.com/style/dimensional-layering). Putting it in classes keeps pages consistent and makes a restyle a one-file change.
- **Cost:** Tailwind purges unused component classes, so a class must appear in a Blade view to survive the build.

## D-009 The docs harness proves presence, not accuracy (2026-11-27)

- **Chose:** `scripts/harness.php` checks that names (routes, permissions, tables, views) appear in the docs, and a Stop hook enforces it.
- **Why:** it is dependency-free, fast, and catches the most common drift: code added and docs forgotten.
- **Cost:** a doc can mention a route and still describe it wrongly. Accuracy remains a review duty (step 5 of `harness.md`).

## D-010 Follow Cucina's architecture for users, roles and permissions (2026-11-27)

- **Chose:** the owner asked to follow `cucina-ordering-management-system`. Adopted: AJAX pages with a Yajra DataTables feed, JSON responses and a JS module per page (D-011); query-builder models with static methods; raw-int `{id}` routes with `whereNumber`; `permission:` middleware per action in each controller; permissions named `<action> <resource>` in `Role::PERMISSIONS`; `AccessGuard` ("nobody gives, changes or removes more than they have"); soft-deleted users; a protected `Super Admin` role that holds every permission; `PermissionSeeder` + `UserSeeder` with an owner from `SEED_OWNER_*`; required roles on the user form; own roles never change; a grouped permission picker with locked boxes; and the tests that prove each rule.
- **Why:** one architecture across the owner's projects, and it closes this project's own gap (KI-009: `roles.update` could grant any permission). `AccessGuard` also replaced the `Super Admin`-only special cases with one rule.
- **Left out on purpose** (each is in `known-issues.md`): Cucina's **right-hand drawers** (this app uses centered modals) and its **save-confirmation step** (KI-013); **`TableCache` / `AuthCache` / cached user provider** (a performance layer for a remote database, KI-012); **soft navigation** (later added without Cucina's code, D-013); **`is_active` flags**; the **Customer role** and sign-up role (this project has no customer concept yet); company and employee-id fields (Cucina's domain).
- **Cost:** two renames (permissions and the role) done in place by a data migration, and a rewrite of the first version of the feature and its tests. Cucina's UI is not matched pixel for pixel.

## D-011 AJAX modals, one view per resource, a collapsible sidebar, a softer palette (2026-11-27)

- **Chose:** users and roles are AJAX pages (D-010's architecture, now with its UI). Each resource is exactly one view, `index.blade.php`, holding the table, one Add/Edit modal and the delete confirmation. A shared `ui/ajax.js`, `ui/toast.js` and `ui/table.js` serve a small page module per resource. The shell is a collapsible sidebar (icons only when collapsed, a drawer on phones). The palette moved to indigo-to-violet on a lavender-to-sky canvas, with short eased motion everywhere (switched off for reduced motion).
- **Why:** the owner asked for AJAX, modals, no other Blade than `index.blade.php`, a collapsible sidebar, smooth animation and more pleasing colours. Modals (not Cucina's drawers) because the owner asked for modals; Breeze's `x-modal` already had the same `open-modal` / `close-modal` event contract as Cucina's.
- **Cost:** two new dependencies (`yajra/laravel-datatables-oracle`, `datatables.net`), and the table's buttons and chips are built in PHP (controllers) and JS, so `tailwind.config.js` must scan those paths. The JavaScript needs a real browser to test (KI-015). The per-page helper code is shared in `ui/ajax.js` rather than copied into each page as Cucina does.

## D-012 Class-based dark mode with a toggle, and Poppins (2026-11-27)

- **Chose:** a light/dark button in the top bar, with dark mode driven by a `.dark` class on `<html>` (`darkMode: 'class'`), remembered in `localStorage` and applied before first paint. The font is Poppins. The account menu moved from the sidebar's bottom to the top bar's right, beside the toggle.
- **Why:** the owner asked for the button, the font and the account menu in the upper right. The first version of the theme followed the operating system through `prefers-color-scheme`, which a button cannot override, so every dark rule was rewritten as `.dark …`.
- **Cost:** dark styles must be written the class way everywhere, including markup built in controllers and JS (a missing `dark:` variant gives unreadable text). Poppins is loaded from the `fonts.bunny.net` CDN (the same source Breeze used), so it needs a network; offline the system sans is used.
## D-013 AJAX page switching, written by hand (2026-11-27)

- **Chose:** the owner asked that switching pages not reload the browser. A small module, `resources/js/ui/navigate.js`, fetches the server-rendered page and swaps the content and the menu; Alpine initialises the new markup by itself.
- **Over:** Turbo Drive or Livewire's `wire:navigate` (a new dependency for a handful of in-app links, and the page modules would still need the same changes), and a SPA (D-007 still holds).
- **Cost:** page modules must cope with running once per browser session (`frontend.md`, "AJAX page switching"). Only links marked `data-nav` are covered; form submits still reload. There is no loading indicator and Back does not restore the scroll position.

## D-014 First and last name in two columns (2026-11-27)

- **Chose:** the owner asked to normalize `users`. `name` became `first_name` and `last_name`, both required on every form. `$user->name` and the feed's `name` are computed, so the screens read as before.
- **Migrating:** existing names split at the **last** space, which fits "Jan Leo Egamen" (a two-word first name). A two-word surname such as "Dela Cruz" comes out wrong and is corrected by hand.
- **Cost:** a person with a single name must still fill in a last name the next time their record is saved.

## D-015 System name and logo in a `settings` table, applied through config (2026-11-27)

- **Chose:** a key => value `settings` table, a web middleware that copies the values into config, and a plain full-page form. The logo is a file on the `public` disk.
- **Why:** every view already reads `config('app.name')`, so none had to change. A full reload redraws the sidebar, top bar and title, which AJAX page switching leaves in place. A middleware, not a provider, so artisan works before the table exists.
- **Cost:** one query per web request (no caching, KI-012), a `php artisan storage:link` on every machine, and console or queued mail would still use `APP_NAME` (none exists today).

## D-016 MergePoint syncs run from the app, queued, one permission per farm and colour (2026-11-27)

- **Chose:** the owner asked that teammates run their own syncs instead of asking for an Apps Script run. The app calls MergePoint itself from a queued job; each farm and colour has its own permission and the summary refresh another; the weekly schedule stays in Apps Script.
- **Over:** calling the Apps Script as a web app (a second place to secure, and no per-item history), or running inside the web request (a sync can take minutes).
- **Token:** cached for 23 hours instead of requested per call as the script did, because MergePoint allows only a few requests a minute and the token lasts 24 hours.
- **Cost:** a queue worker must be running; the farm list is written twice (`config/mergepoint.php` and the permissions, tied together by a test); item permissions are checked in the action, not in `middleware()`.

## D-017 Schedules in the app, behind a master switch (2026-11-27)

- **Chose:** the owner asked for a scheduler per item with an on/off switch in System Configuration. This replaces the part of D-016 that kept the schedule in Apps Script (the Apps Script trigger stays until someone deletes it).
- **How:** weekdays and one time per item; off by default at both levels; a run belongs to whoever set the schedule and needs their permission each time; late by more than 10 minutes means skipped.
- **Cost:** a third process (or cron) must run, and the app must be on an always-on server before the schedule can be trusted.

## D-018 Google sign-in only for existing accounts (2026-12-01)

- **Chose:** Laravel Socialite; the Google email (verified) must match an account an admin already has under `/users`. Password sign-in stays.
- **Over:** creating an account on first Google sign-in (anyone with a Google account would get in, and a domain allow-list would be a second access rule), or a `google_id` column (not needed while email is the match).
- **Cost:** an admin still creates each user, with a password. If an email address moves to another person, so does the access.

## D-019 Accounts are invitations (2026-12-01)

- **Chose:** the owner asked that users be created only on `/users`, as an invitation. Public registration is removed. An invite takes an email and roles, sends a sign-in link, and the name comes from the first Google sign-in. Password sign-in stays as a fallback. This replaces the cost noted in D-018 and "names required on every form" (names are now optional on the user edit form, still required on the profile).
- **Over:** an expiring invitation token (the sign-in itself proves who owns the address), an `invited_at` column (a blank name already says it), Google only (nobody could get in if Google sign-in broke).
- **Cost:** "Invited" means "no name yet", so someone who signed in with a password shows it until they save their profile. The email is sent during the request, so a slow mail server makes **Send invitation** slow.

## D-020 Inviting a deleted email restores the account (2026-12-01)

- **Chose:** the owner asked that a deleted user can be invited again. The same row comes back as a fresh invitation (`security.md`, "Restoring a deleted account").
- **Over:** a second row for the same email (needs a schema change and splits the run history), or restoring the old name, password and schedules (access that was removed would return unnoticed).
- **Cost:** old runs by that person show the email until the next Google sign-in, and their schedules must be switched on again by hand.

## D-021 Syncs of several farms start 3 minutes apart; no past months (2026-12-01)

- **Chose:** the owner asked for Run all on EPP Sync, one schedule for many items and the scripts' 3 minute gap. When a request covers more than one farm, each sync starts 3 minutes after the one before: **Run all** delays the queued jobs, **Schedule several** saves staggered times. Applies to EPP too, not only the two scripts that had it. One farm's **Both** stays immediate; each daily job counts on its own, so the two MPLF ones are spaced too.
- **No past month** (reversed for EPP Sync and Farm Planning by D-026): the owner said the sheet tabs hold only the current month, so syncing an earlier one would overwrite good data.
- **Over:** a gap setting (nobody asked), or the scheduler delaying jobs itself (staggered times show in the table and can be edited one by one).
- **Cost:** all 12 EPP syncs take 33 minutes to start, and their buttons stay locked until then.

## D-022 Apps Script does the scheduling for now (2026-12-01)

- **Chose:** the owner asked that scheduling stay in Apps Script, without removing it from the app. **Allow scheduled syncs** stays off; manual runs and **Run all** are used as before. While it is off the Schedules feature is not shown and its routes answer `404`.
- **Over:** moving the triggers into the app (it is not on an always-on server yet), or removing `/schedules`.
- **Cost:** scheduled runs do not appear in the app's history, and a manual run can still overlap one (KI-017).

## D-023 Audit log by explicit calls, not middleware (2026-12-01)

- **Chose:** `AuditLog::record()` in each controller write, plus auth events. Role and permission names are compared before and after.
- **Over:** Cucina's `AuditTrail` middleware, which covers every route by itself but does not diff pivot tables, so it would miss which permissions or roles changed (the gap KI-007 named). Also over a package (`spatie/laravel-activitylog`): it hooks Eloquent events, and these models write with the query builder.
- **Cost:** a new write is not logged until someone adds the call. No export, no pruning, no record of refused requests.

## D-024 Retheme by redefining the accent colours (2026-12-01)

The owner asked for a cooler, more futuristic colour theme. `indigo` and `violet` are redefined in `tailwind.config.js` (blue and cyan, one shade darker from 500 up for contrast) instead of renaming the classes in every view, controller and module. Cost: the class names no longer match the colours seen.

## D-025 Cut database round trips, as Cucina does (2026-12-01)

The owner tests against a remote database to see real latency: pages took seconds. Ported from Cucina: file sessions and cache, the cached signed-in user, cached settings, persistent connections with the connection setup sent once, and `.htaccess` compression. Added beyond Cucina: emulated prepares (one trip per query instead of two), because the owner wants milliseconds.

- **Over:** porting Cucina's whole `TableCache`. The sync log and history are written by the worker and watched live, and the other pages already answer under a second.
- **Cost:** the caches are per machine (a write elsewhere is seen after at most 5 minutes for access, 10 for settings; test mode is always read fresh), and a password change now signs out that account's sessions.

## D-026 A past month can be picked on EPP Sync, Farm Planning and the summaries refresh (2026-12-09)

- **Chose:** the owner asked to enter a specific month and year. An optional month box on EPP Sync, then also on Farm Planning; blank keeps the current month. Future months are refused. On 2026-12-15 the same choice was added to the reporting summaries refresh on Data Updates, which now sends `year` and `month` to MergePoint (it sent none before).
- **Over:** staying current-month only (D-021). Schedules stay on the current month: a stored past month would keep overwriting it.
- **Cost:** the app cannot tell which month a sheet holds, so picking a month the sheet does not hold overwrites that month with wrong data. Only the warning in the confirmation guards it.
