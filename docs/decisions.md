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
- **Left out on purpose** (each is in `known-issues.md`): Cucina's **right-hand drawers** (this app uses centered modals) and its **save-confirmation step** (KI-013); **`TableCache` / `AuthCache` / cached user provider** (a performance layer for a remote database, KI-012); **soft navigation** (every page is a normal page load, KI-013); **`is_active` flags**; the **Customer role** and sign-up role (this project has no customer concept yet); company and employee-id fields (Cucina's domain).
- **Cost:** two renames (permissions and the role) done in place by a data migration, and a rewrite of the first version of the feature and its tests. Cucina's UI is not matched pixel for pixel.

## D-011 AJAX modals, one view per resource, a collapsible sidebar, a softer palette (2026-11-27)

- **Chose:** users and roles are AJAX pages (D-010's architecture, now with its UI). Each resource is exactly one view, `index.blade.php`, holding the table, one Add/Edit modal and the delete confirmation. A shared `ui/ajax.js`, `ui/toast.js` and `ui/table.js` serve a small page module per resource. The shell is a collapsible sidebar (icons only when collapsed, a drawer on phones). The palette moved to indigo-to-violet on a lavender-to-sky canvas, with short eased motion everywhere (switched off for reduced motion).
- **Why:** the owner asked for AJAX, modals, no other Blade than `index.blade.php`, a collapsible sidebar, smooth animation and more pleasing colours. Modals (not Cucina's drawers) because the owner asked for modals; Breeze's `x-modal` already had the same `open-modal` / `close-modal` event contract as Cucina's.
- **Cost:** two new dependencies (`yajra/laravel-datatables-oracle`, `datatables.net`), and the table's buttons and chips are built in PHP (controllers) and JS, so `tailwind.config.js` must scan those paths. The JavaScript needs a real browser to test (KI-015). The per-page helper code is shared in `ui/ajax.js` rather than copied into each page as Cucina does.

## D-012 Class-based dark mode with a toggle, and Poppins (2026-11-27)

- **Chose:** a light/dark button in the top bar, with dark mode driven by a `.dark` class on `<html>` (`darkMode: 'class'`), remembered in `localStorage` and applied before first paint. The font is Poppins. The account menu moved from the sidebar's bottom to the top bar's right, beside the toggle.
- **Why:** the owner asked for the button, the font and the account menu in the upper right. The first version of the theme followed the operating system through `prefers-color-scheme`, which a button cannot override, so every dark rule was rewritten as `.dark …`.
- **Cost:** dark styles must be written the class way everywhere, including markup built in controllers and JS (a missing `dark:` variant gives unreadable text). Poppins is loaded from the `fonts.bunny.net` CDN (the same source Breeze used), so it needs a network; offline the system sans is used.