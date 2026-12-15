# Testing

Pest 4 on top of PHPUnit. Updated when: tests, helpers, the test command or the baseline count change.

## Commands

| Need | Command |
|---|---|
| All tests | `php artisan test` |
| One file | `php artisan test tests/Feature/ProfileTest.php` |
| Filter by name | `php artisan test --filter="profile"` |
| Drift check + tests | `php scripts/harness.php` |

## Environment

`phpunit.xml` sets `DB_CONNECTION=mysql` and `DB_DATABASE=biu-mergepoint-sync_test`. `RefreshDatabase` (bound to `tests/Feature` in `tests/Pest.php`) rebuilds every table before each test, so that DB must be a throwaway one on the same MySQL server. `phpunit.xml` does **not** override a `DB_DATABASE` already set in the terminal, so `tests/TestCase.php` refuses to run on a database whose name does not end in `_test`. Create it once: `CREATE DATABASE `biu-mergepoint-sync_test` CHARACTER SET utf8mb4;`. Session is `array`, cache `array`, queue `sync`, mail `array`.

## Coverage

- Breeze's auth, password and profile flows (`tests/Feature/Auth/*`, `tests/Feature/ProfileTest.php`) plus two example tests.
- `tests/Feature/Auth/GoogleSignInTest.php`: Google sign-in with a faked Socialite (existing account, never creates one, unverified email, deleted account, forged state, account chooser and callback address, off without a client id, first sign-in fills the name, no `/register`).
- `tests/Feature/UserManagementTest.php`: access control per permission, invite (email and a role only, the email sent, a failed send keeps the account, resending it, restoring a deleted email, lowercase unique email), update (blank password, role replacement), soft delete (row stays, roles go, sign in stops, email stays taken), self and Super Admin deletion refused, button visibility, `404` for a missing or non-numeric id, `DELETE /profile` for a Super Admin.
- `tests/Feature/PrivilegeRulesTest.php`: the `AccessGuard` rules, one test per row of the table in `security.md`: giving a role, editing or re-passwording a stronger account, direct permissions, own roles, putting permissions into a role, editing or stripping a stronger role.
- `tests/Feature/RoleManagementTest.php`: access control, create/rename/clear/delete, id validation, protected role, role-in-use refusal, the grouped permission picker, `PermissionSeeder` (idempotent, `Super Admin` holds everything, picks up a later permission), `UserSeeder` (owner, dev account, never promotes an existing account) and the in-place rename migration.
- `tests/Feature/SystemConfigurationTest.php`: view and edit permissions, name and logo shown on the sign-in page, logo replace / keep / remove (old file deleted), refusal of a blank name, SVG, PHP and oversized files.
- `tests/Feature/ConfirmationTest.php`: the edit forms keep the hooks that make saving ask first (the clicks themselves are JavaScript, not covered by Pest).
- `tests/Feature/SyncTest.php`: per-item permissions, all-or-nothing requests, duplicate refusal, the exact ingest query and period, a picked past month (future and malformed refused, ignored outside EPP, planning and the summaries refresh), one token for several runs, `401` and `429` handling, failures in the history (no sheet id), test mode sending nothing, the refresh call (current and picked month), the live log (no secrets, one run), cancel and stop (before and after sending, permission, dead worker). Uses `Http::preventStrayRequests()`, so no test reaches MergePoint. Laravel calls **every** matching fake, so URL patterns must not overlap.
- `tests/Feature/ScheduleTest.php`: schedule permissions and validation, the master switch, due / not due / late, one run per slot, owner losing permission, skipping an unfinished item, the scheduler warning. Every test blocks real outgoing requests (`tests/TestCase.php`).
- `tests/Feature/AuditLogTest.php`: `view audit logs`, no write route, the role and user diffs (never the password), nothing for a refused request, sign in / out / failed, the feed escaping and a forged column name, and a failing log not blocking the change.
- `tests/Feature/DashboardTest.php`: each dashboard block shows only with its permission.
- `tests/Feature/ErrorPageTest.php`: the themed error page for an unmatched URL (saved name, no session) and for each 4xx / 5xx status; a server error never shows its message.
- `tests/Feature/ProfileTest.php`: Breeze's, with account deletion now asserted as a **soft** delete.

## Helpers (in `tests/Pest.php`)

- `seedPermissions()`: the permissions and `Super Admin`, as `db:seed` writes them.
- `userWith(string ...$permissions)`: a user holding exactly those permissions, granted to the account itself.
- `roleWith($name, ...$permissions)` (returns the role id) and `userInRole($name, ...$permissions)`: a role, and a user whose only access is that role.
- `feedRows($actor, $url)` and `rowOf($rows, $id)`: the rows of a table feed (the AJAX request the browser makes), and one of them.
- `superAdmin()`, `roleId($name)`, `permissionIds(...$names)` (ids come back in database order, **not** argument order) and `userPayload($roleIds, $overrides)`.

Users and roles are tested through their JSON endpoints (`postJson`, `putJson`, `deleteJson`, and the table feed with the `X-Requested-With` header), so every test is also a check of the contract in `api.md`.

## Browser check

The JavaScript is not covered by the PHP tests. It was exercised end to end in a real Chrome with Playwright against a server pointed at the throwaway test database (create, edit and delete a user and a role; validation errors inside the modal; the toast; the table refreshing in place; sidebar collapse and its memory after reload; the phone drawer; no console errors): **21 of 21 checks passed on 2026-11-27**, and a second run covering the later work (the Role, Type and Usage filters and how they combine with the search box, "Show" below the table, the account menu and dark-mode button in the upper right, dark mode switching, persisting across pages and reloads, and the Poppins font loading) **22 of 22**. The script was not kept in the repo, so there is no browser suite yet (`known-issues.md` KI-015).

`resources/js/ui/navigate.js` was checked the same way in headless Edge over the DevTools protocol (switching and returning to pages without a reload, one request per Edit or Save, Back / Forward, no console errors, the signed-out fallback): **23 of 23 passed on 2026-11-27**. `tests/Feature/NavigationTest.php` only checks that the markup keeps the hooks the script needs.

`/syncs` was checked in headless Edge against the test database with a real queue worker, in test mode (arrive by sidebar link and return, only permitted buttons, confirmation, queued, duplicate refused, history refreshing itself to Test, no script errors): **12 of 12 passed on 2026-11-27**. No live MergePoint call has ever been made from this app.

The live log, the per-run **Log** button and **Stop** were checked the same way: **13 of 13 passed on 2026-11-27**.

Schedules, both System Configuration switches and a real `schedule:run` were checked the same way, with `MERGEPOINT_BASE_URL` pointed at a dead local port: **14 of 14 passed on 2026-11-27**.

## Baseline

**179 tests, 852 assertions**, all passing. Update this number whenever tests are added or removed.
