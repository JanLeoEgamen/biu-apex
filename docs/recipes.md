# Recipes

Step-by-step checklists for the changes you will make most often, taken from how the user/role feature was built (following Cucina's architecture, see `decisions.md` D-010). Follow the loop in `harness.md` around each one. Updated when: a convention in `architecture.md` changes, or a recipe step turns out wrong or missing.

## Add a permission

1. Add `'view reports'` (`<action> <resource>`, lower case) to `Role::PERMISSIONS` in `app/Models/Role.php`. No apostrophes inside the list: the harness reads every quoted word in it. A new resource (or a new `run-<job>` action) also needs a section in `Role::PERMISSION_SECTIONS` (until then it shows under "Other" on the role form).
2. Guard the action: `new Middleware('permission:view reports', only: ['index'])` in the controller's `middleware()`. Hide links with `@can('view reports')`.
3. Run `php artisan db:seed --class=PermissionSeeder` (locally, and on every deploy). It writes the permission **and gives it to `Super Admin`**; without it no role can hold it and `Super Admin` gets `403`.
4. Document it: a row in the catalogue in `security.md`, and the endpoint in `api.md`.
5. Test: a user without it gets `403`, with it gets through. `userWith('view reports')` builds the user.
6. Existing roles do not get it automatically. Tick it in `/roles` for the roles that should have it. (`Super Admin` is re-synced by the seeder.)

The harness fails until step 4 is done: it reads the list and looks for each name in `security.md`.

## Add a resource page (list, create, edit, delete)

Copy `UserController`, `app/Models/User.php`'s static methods, `resources/views/users/index.blade.php` and `resources/js/pages/users.js` (or the roles equivalents) and rename. Then:

1. A new migration for the table (never edit an applied one). Update `database.md`. Soft delete if the rows have history (`$table->softDeletes()`), and filter `deleted_at IS NULL` in every read.
2. A model with static query-builder methods (`page`/`getAll`, `findById`, `existsById`, `create…`, `update…`, `delete…`). Hash nothing in the model unless it is a password.
3. Four permissions: `view`, `create`, `edit`, `delete` of the resource (recipe above).
4. Five routes in `routes/web.php` (`GET` page and feed, `POST`, `GET {id}/edit` for the modal's record, `PUT {id}`, `DELETE {id}`) with `{id}` and `->whereNumber('id')`, **no permission on the route**. The permissions go in the controller's `middleware()`.
5. Controller (copy `UserController`): `implements HasMiddleware`; `index` returns the view, or `DataTables::collection(Model::getAll())` when `$request->ajax()` (add an `action` column with only the buttons the server would accept, escaped with `e()`); `edit` returns the record as JSON; `store` / `update` / `destroy` validate inline and answer `successResponse()` / `errorResponse()` (404 missing, 403 beyond your access, 422 a rule). Ids are cast with `(int) $id`.
6. If the action hands out access or touches an account, ask `AccessGuard` before writing (see `security.md`).
7. **One view only**: `resources/views/<resource>/index.blade.php` with the table (`data-endpoint`), one `<x-modal name="<resource>-modal">` holding the form (`data-store-url`, a disabled `_method` input, a `form-errors` box) and `<x-delete-confirmation-modal>`, then `@vite('resources/js/pages/<resource>.js')`.
8. A page module `resources/js/pages/<resource>.js` copied from `users.js` (table columns, which fields to fill, the modal's name; keep the early return, the listeners on the page's own elements and the `page-load` lines at the end, see `frontend.md`), added to `input` in `vite.config.js`. Run `npm run build`.
9. A `<x-side-link>` in `layouts/sidebar.blade.php`, wrapped in `@can` (the component already marks it for AJAX page switching).
After each successful write, call `AuditLog::record('Edited a report', $name, AuditLog::diff($before, $after))`; nothing is logged automatically.

10. List the view and the modules in `frontend.md`, every route in `api.md`, and add tests (copy `UserManagementTest` and `PrivilegeRulesTest`: JSON assertions, `feedRows()` for the table). Check the page once in a real browser.
## Add a column or table

1. `php artisan make:migration add_x_to_users_table`. Never edit an applied migration.
2. Add the column to the model's `createX` / `updateX` and to the validation. A field set by code, such as a status, stays out of the form.
3. Update `database.md`. A new table must be named in backticks there or the harness fails.
4. Run `php artisan migrate` for dev; the tests migrate `biu-mergepoint-sync_test` themselves.

## Rename a permission or a role

Never edit the old migration or the rows by hand. Add a **data migration** that renames in place (copy `2026_11_27_100100_rename_permissions_to_action_resource`): rows keep their ids, so every role keeps its grants. Rename only when the target name is free, so a second run is harmless, and end with `forgetCachedPermissions()`. Test it by inserting the old rows and calling `up()`.

## Add a new check to the harness

When a new pairing of "thing in code" and "doc that must list it" appears (for example console commands in a `commands.md`):

1. Add the check in `scripts/harness.php`, with a problem line that names the doc and the missing item.
2. Add a row to the checks table in `harness.md`.
3. Add the doc to `REQUIRED_DOCS` in the script and to `docs/README.md`.
4. Prove it fails: remove the mention, run `php scripts/harness.php --docs`, confirm the problem line, then restore it.

## Add a doc

Put it in `docs/`, give it an "Updated when" line, add it to `docs/README.md`, add it to `REQUIRED_DOCS` in `scripts/harness.php`, add a trigger row in `harness.md` if a code change should force an update, and log it in `changelog.md` as `docs`. Write real content; an empty stub is worse than no file.

## Fix a bug

Find the root cause before editing, and fix it where every caller passes (one guard in the shared function beats a patch in each caller). Add a test that fails without the fix. Record the cause and the fix in `changelog.md` (type `error` or `fix`). If the trap can recur, add one line to Gotchas in `CLAUDE.md`.
