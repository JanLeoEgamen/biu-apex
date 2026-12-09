# biu-mergepoint-sync

Laravel 12 web app (Blade + Alpine + Tailwind, Breeze auth, Spatie roles/permissions, MySQL, Pest tests).
The team runs the MergePoint EPP syncs from it (`/syncs`), ported from their Apps Script.
Architecture: @docs/architecture.md

## Working loop (mandatory)

@docs/harness.md

*understand → plan → implement → verify → sync docs → report.* A task is not done until `php scripts/harness.php` is green and every doc whose trigger fired is updated. On every new feature, fix, error resolved, or schema/permission change, update the docs automatically in the same change and add a line to `docs/changelog.md`. Do not wait to be asked.

## Commands

| Need | Command |
|---|---|
| Install | `composer install` · `npm install` · copy `.env.example` to `.env` · `php artisan key:generate` · `php artisan storage:link` |
| Database | create MySQL DBs `biu-mergepoint-sync` and `biu-mergepoint-sync_test`, optionally set `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` in `.env`, then `php artisan migrate --seed` (local also gets `test@example.com` / `password`, a Super Admin) |
| Run | `composer dev` (server, queue, logs, vite) or `php artisan serve` + `npm run dev` |
| Test | `php artisan test` |
| Harness (drift + tests) | `php scripts/harness.php` |
| Harness (drift only, fast) | `php scripts/harness.php --docs` |
| Build frontend | `npm run build` |
| Format | `vendor/bin/pint` |

## Docs map

Index and ownership of every doc: `docs/README.md`. Beyond the core set it holds `decisions.md` (why), `runbook.md` (deploy and recovery) and `recipes.md` (how to extend).

Standing permission from the owner: add any other doc under `docs/` that would help future work (for example an onboarding guide, glossary, or an ops doc for a new integration), without asking first. Follow "Add a doc" in `docs/recipes.md`: real content, an "Updated when" line, listed in `docs/README.md` and in `REQUIRED_DOCS` in `scripts/harness.php`.

## Rules that are easy to get wrong

- Never edit an applied migration. Add a new one.
- Follow the Cucina architecture for users, roles and permissions (`docs/architecture.md`, `docs/decisions.md` D-010): query-builder models with static methods, `{id}` + `whereNumber` routes, soft-deleted users.
- Permissions are named `<action> <resource>` and listed only in `Role::PERMISSIONS` (`app/Models/Role.php`). Guard an action with `permission:<name>` in the controller's `middleware()`, never on the route, and hide UI with `@can`. Hiding a button is not security.
- Users and roles are AJAX (`docs/decisions.md` D-011): exactly one `index.blade.php` per resource (table + modal + delete confirmation), JSON answers through `successResponse()` / `errorResponse()`, a module in `resources/js/pages/` registered in `vite.config.js`. No create / edit / partial views.
- Anything that gives out access (roles on a user, permissions on a role) or edits an account must ask `AccessGuard`: nobody gives more than they have.
- After adding a permission run `php artisan db:seed --class=PermissionSeeder`, or `Super Admin` does not hold it.
- Tests run on the separate DB `biu-mergepoint-sync_test`. Never point `phpunit.xml` at the dev DB.
- Quote real names (routes, permissions, tables, view files) in backticks in docs. The harness looks for them.
- Do not commit unless asked. Never commit `.env` or secrets.

## Gotchas

- **`composer require` fails with `Permission denied` on another user's folder**: a Windows environment variable named `composer` (read as `COMPOSER`, the composer.json path) points at someone else's profile. Run `env -u composer -u COMPOSER composer ...` in Git Bash, or clear it.
- **Dark mode ignores the toggle, or text vanishes in it**: dark styles are class based (`.dark` on `<html>`). Use `dark:` in markup or `.dark .x {}` in `app.css`, never `@media (prefers-color-scheme: dark)`, and give markup built in PHP or JS its `dark:` text colour.
- **A button or chip styled in PHP or JS has no style**: Tailwind only keeps classes it finds in a scanned file. `tailwind.config.js` scans the views, `app/Http/Controllers` and `resources/js`; build markup elsewhere and it is purged.
- **A page works on first load but not after switching from the sidebar (or fires twice)**: navigation is AJAX (`resources/js/ui/navigate.js`), so modules run once and inline scripts never run. Follow "AJAX page switching" in `docs/frontend.md`.
- **A modal opens *under* the sidebar**: an entrance animation that ends with `both` leaves a `transform` and a stacking context on `main`. Use `backwards` (`tailwind.config.js`) and keep the modal at `z-[60]`.
- **A changed `.env` value is ignored in one terminal** (for example syncs stay in test mode): VS Code's `python.terminal.useEnvFile` copies `.env` into a terminal when it opens, and a real environment variable beats the file. Keep it `false` in `.vscode/settings.json`, and open a new terminal.
- **A run fails with `Unknown sync`, or with a setting that is right in your `.env`**: with a shared remote database, another machine's worker takes the job. Fix its code and `.env`, then `config:cache` and `queue:restart` there.
- **A sync fails with Google `Requested entity was not found` but the Apps Script works**: the `*_GOOGLE_SHEET_ID` in `.env` is wrong. Compare it with the script's property; an ID is 44 characters.
- **"DataTables warning: Invalid JSON response" with nothing in the log**: DataTables 3 says this for an aborted request too (`ajax.reload()` aborts the one in flight). `ui/table.js` swallows status `0`; build tables with `makeTable`.
- **Every table shows "DataTables warning ... Ajax error" in production only (status `406` in DevTools, valid JSON in the Response tab)**: the host's web server rewrote the status, not Laravel. `ui/table.js` `feed()` uses the body whatever the status; the real fix is a host-side rule exclusion (`docs/known-issues.md` KI-027). Build tables with `makeTable`.
- **A form field named `item` (or `namedItem`, `length`) stays empty**: `form.elements.item` is the collection's own method. Use `form.querySelector('input[name="item"]')`.
- **A schedule never fires**: it needs the System Configuration switch, the item switched on in `/schedules`, **and** a running scheduler (`schedule:work` or the `schedule:run` cron) besides the queue worker.
- **A sync stays `Queued`, or runs old code**: syncs are queued jobs. A worker must be running, and `queue:work` keeps the code and `.env` it started with (`php artisan queue:restart`). Keep the job's `$timeout` below `retry_after` in `config/queue.php`; `queue:listen` needs `--timeout=0`.
- **`Target class [permission] does not exist`**: Spatie's `permission` middleware alias is not registered by the package. It is registered in `bootstrap/app.php`; keep it there.
- **A role or user write that skips Spatie's cache**: the query-builder writes to the pivots must end with `forgetCachedPermissions()` (`Role::syncRolePermissions`, `User::syncUserRoles`), or the old permissions stay for the whole cache lifetime.
- **Form validation fails and a checkbox group resets**: unchecked boxes send nothing, so `old('roles')` is empty and falls back to the saved values. Use `session()->hasOldInput()` first (see `users/partials/form.blade.php`).
- **Uppercase email rejected on `POST /users`**: Breeze's `lowercase` rule validates, it does not convert. Send lowercase.
- **Custom class (`layer-card`) missing from the build**: Tailwind purges `@layer components` classes not found in a scanned Blade file. Use it in a view, then `npm run build`.
- **Editing a stronger account**: `edit users` can set a password, so it would equal the stronger account's access. Every action that takes a user `{id}` must call `AccessGuard::coversUser()` before it validates or writes.
- **`DELETE /users/{id}` matched `/users/{id}/edit` in a test**: a URL is a prefix of its edit URL. Assert the form's `action="..."` instead of the bare URL.
- **`RefreshDatabase` wiped the dev DB**: `phpunit.xml` had no `DB_DATABASE`, so tests used `.env`. Fixed by pinning `biu-mergepoint-sync_test` in `phpunit.xml`.
- **Tests try to reach a remote database**: `phpunit.xml` pins only `DB_DATABASE`, so host and login come from `.env`. When `.env` points at a remote server, run tests with `DB_HOST=127.0.0.1 DB_USERNAME=root DB_PASSWORD=` (your local values) set in the terminal.
- **Pages take seconds / tests hit the remote server**: with a remote `DB_HOST` every query is a round trip (see "Slow pages" in `docs/runbook.md`), and tests use that host too. Run them with `DB_HOST=127.0.0.1 DB_USERNAME=root DB_PASSWORD=` set.
- **A session or setting looks stale**: the signed-in user and settings are cached; a row edited by hand shows after the TTL or `php artisan cache:clear`.
