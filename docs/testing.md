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

`phpunit.xml` sets `DB_CONNECTION=mysql` and `DB_DATABASE=biu-mergepoint-sync_test`. `RefreshDatabase` (bound to `tests/Feature` in `tests/Pest.php`) rebuilds every table before each test, so that DB must be a throwaway one on the same MySQL server. Create it once: `CREATE DATABASE `biu-mergepoint-sync_test` CHARACTER SET utf8mb4;`. Session is `array`, cache `array`, queue `sync`, mail `array`.

## Coverage

- Breeze's auth, password and profile flows (`tests/Feature/Auth/*`, `tests/Feature/ProfileTest.php`) plus two example tests.
- `tests/Feature/UserManagementTest.php`: access control per permission, create (at least one role, hashed password, lowercase unique email), update (blank password, role replacement), soft delete (row stays, roles go, sign in stops, email stays taken), self and Super Admin deletion refused, button visibility, `404` for a missing or non-numeric id, `DELETE /profile` for a Super Admin.
- `tests/Feature/PrivilegeRulesTest.php`: the `AccessGuard` rules, one test per row of the table in `security.md`: giving a role, editing or re-passwording a stronger account, direct permissions, own roles, putting permissions into a role, editing or stripping a stronger role.
- `tests/Feature/RoleManagementTest.php`: access control, create/rename/clear/delete, id validation, protected role, role-in-use refusal, the grouped permission picker, `PermissionSeeder` (idempotent, `Super Admin` holds everything, picks up a later permission), `UserSeeder` (owner, dev account, never promotes an existing account) and the in-place rename migration.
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

## Baseline

**77 tests, 277 assertions**, all passing. Update this number whenever tests are added or removed.
