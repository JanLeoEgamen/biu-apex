# Frontend

Server-rendered Blade shell with Alpine.js for small interactions (sidebar, modals) and Tailwind for styling. The Users and Roles pages are **AJAX**: one Blade view each, a JSON table feed, modals for create / edit / delete, and a JS module per page. Moving between pages is also AJAX (`ui/navigate.js`), with the pages still rendered by the server. No SPA framework. Updated when: any view, component, nav link, JS module or build config changes.

## Build

- `npm run dev` (Vite dev server) or `npm run build` (writes `public/build`, git-ignored). After editing a view, a class or a JS module without `npm run dev` running, rebuild.
- `vite.config.js` lists the entry points: `resources/css/app.css`, `resources/js/app.js`, and one module per AJAX page (`resources/js/pages/users.js`, `roles.js`, `syncs.js`, `schedules.js`, `audit-logs.js`). A new page module must be added there, and loaded by its view with `@vite('resources/js/pages/<name>.js')`, so the table library is only downloaded on pages that show a table.
- `tailwind.config.js` scans `resources/views/**/*.blade.php`, **`app/Http/Controllers/**/*.php` and `resources/js/**/*.js`**. The last two matter: the table's Edit/Delete buttons and role chips are built in the controllers, and the toast in JS. A class used only there is purged from the build if those paths are not scanned.
- Libraries: `datatables.net` + `datatables.net-dt` (browser table), Alpine 3, Tailwind 3. The server side of the table is `yajra/laravel-datatables-oracle` (Composer).

## JS modules

| File | Purpose |
|---|---|
| `resources/js/app.js` | starts Alpine on `window.Alpine` and loads `ui/navigate.js` |
| `resources/js/ui/navigate.js` | AJAX page switching (below) |
| `resources/js/bootstrap.js` | configures axios (CSRF header) |
| `resources/js/ui/ajax.js` | shared by the AJAX pages: `send(form)` (POST with `_method`), `load(url)`, `messages()` (reads a 422 `errors` or a `{message}`), `showErrors()`, `busy()` (disables a button and shows its loading label), `coolingDown()` (ignores a click for 600 ms), `emit()` (opens or closes an Alpine modal by name), `confirmInline()` (swaps a modal form's buttons for its confirm bar) |
| `resources/js/ui/confirm.js` | asks before a plain form marked `data-confirm="question"` is submitted, in the layout's `confirm-modal` (loaded once by `app.js`) |
| `resources/js/ui/toast.js` | `showToast(message, 'success' \| 'error')`: a card in `#toast-stack` that slides in, counts down (pausing under the pointer), never stacks the same message twice and shows at most three |
| `resources/js/ui/table.js` | `makeTable(element, options)`: the one DataTable setup (AJAX endpoint from `data-endpoint`, loaded by its own `feed()` with `fetch`, search, paging, the staggered row animation) the **filter bar** (`filters` argument: `{ id, label, options, test(row, value) }`, each a themed dropdown, applied in the browser through DataTables' fixed searches, so filters combine with each other and with the search box) above the table, and the **"Show 10 · 25 · 50 · 100" pill group** below it next to the entry count and paging. It replaces DataTables' native page-length `<select>`. A feed answering `401` reloads to the sign-in page; a request aborted by a newer reload (or by leaving the page) raises no alert and keeps the rows; a body that parses and has a `data` array is used **whatever the status** (production's host answers `406` on a good feed, `known-issues.md` KI-027); anything else shows one "Could not load the table" warning |
| `resources/js/pages/users.js` | the Users page: table, a **Role** filter (a dropdown listing every role, from `data-filter-roles`) and a **Status** (Active / Invited) filter, one Add/Edit modal, delete confirmation, save over `fetch`, reload the table in place |
| `resources/js/pages/syncs.js` | the Syncs page: history filters **Sync** (the page's items, from `data-filter-syncs`), **Status** and **Started** (by hand / by schedule), applied to the newest 200 runs the feed holds. A run button fills the confirmation modal, posts `scripts[]`, and the history table reloads every 5 s while a run is queued or running. The **Live log** panel (`#sync-log`) polls `GET /syncs/log` and follows the newest line unless you scrolled up. A **Text / Table** switch (`#log-view`, remembered in `localStorage` key `log-view`) shows the same lines as a plain table: a successful run's rows are green, a failed run's red, and a started, unfinished run has a spinner on its newest line. A row's **Log** button opens that run's log in a modal (`log-modal`), updated every 1.5 s while the run is unfinished; **Stop** posts the hidden `#stop-form` at once, with no confirmation. Both timers stop on `page-leave`. A toast says when a run ends (finished, failed or cancelled) while the page is open. A `401` from a table feed or a `load()` poll reloads to the sign-in page (`ui/table.js`, `ui/ajax.js`). The log poll also writes each card's last run (`[data-last]`), disables run buttons holding a busy item, keeps the month in the confirmation current and reloads the history when any item's state changes. Rows fade in on the first draw only (`is-refreshing`) |
| `resources/js/pages/schedules.js` | the Schedules page: the table with **Type**, **Schedule** (on / off) and **Day** filters, and the modal, filled from a row button's data attributes (that row only) or opened blank by **Schedule several** (`#schedule-many`, with a checklist of syncs), saved with the inline confirmation. Polls `GET /schedules/log` every 10 s for the **Scheduler log** box, the last-checked time and the not-running warning. A never-saved item opens with the on switch ticked |
| `resources/js/pages/audit-logs.js` | the Audit Log page: a read-only table with `serverSide: true` (the log only grows, so the server pages, sorts and searches it) and no filter dropdowns |
| `resources/js/pages/roles.js` | the same for Roles, with **Type** (Protected / Custom) and **Usage** (In use / Unused) filters, plus the permission picker |

A page module follows Cucina's `pages/users.js`: delegated clicks on `[data-row-action]` buttons (the rows are injected by DataTables), a `busy()` button while a request runs, the modal stays open with the server's errors on a failure, and on success it closes, toasts the server's `message` and reloads the table.

## AJAX page switching

A link marked `data-nav` (every `<x-side-link>`, the brand and the account menu's Profile) is fetched with `fetch`, and only the elements marked `data-nav-swap` are replaced, matched by `id`: `#page` (header and content), `#sidebar-nav` and `#account-profile-link`. The sidebar, top bar, toasts and theme stay; the address bar, title and Back / Forward follow. A response that is not an app page (signed out, `403`, `500`, no network) falls back to a normal page load. Form submits (profile, log out) are still normal browser requests.

Rules for anything new on a page:
- The browser never reloads, so a module runs **once** and stays loaded. It must call `start` now and on `page-load`, and return early when its page is not on screen.
- Bind delegated listeners to an element inside the page, never to `document` or `window`, or they pile up on every visit. Anything that must be torn down listens for `page-leave` (`makeTable` destroys its table there).
- An inline `<script>` inside page content does **not** run after a switch. Use a module or Alpine.

## Layout: the collapsible sidebar

`resources/views/layouts/app.blade.php` wraps every signed-in page: a fixed sidebar (`layouts/sidebar.blade.php`) and the page area. Alpine state on the wrapper: `collapsed` (desktop: icons only, width animates 256px to 76px over 300ms, remembered in `localStorage` key `sidebar-collapsed`) and `mobile` (below `lg` the sidebar is a slide-in drawer opened from the top bar, with a blurred backdrop, closed by the backdrop or Escape). One round button on the sidebar's right edge collapses and expands it (desktop only), in the same place in both states. Each link is `<x-side-link>` and shows only to people who may open it (`@can('view users')`). The **top bar** (sticky, every screen size) carries, on the right, the **dark-mode button** and the **account menu**: an avatar and name that open an animated dropdown with Profile and Log out (Escape or a click outside closes it). On phones the left of the top bar holds the menu button and the brand. A new page = one more `<x-side-link>` in `sidebar.blade.php`, wrapped in `@can`. A page names its browser tab with `<x-app-layout :title="...">`.

`resources/views/layouts/guest.blade.php` is the signed-out shell (login, password reset), with `<x-merge-streams>` behind its card.

## Small screens

Check a new page at 360px wide: the page itself must never scroll sideways.

- Page content uses the heading's side padding, `px-4 sm:px-6 lg:px-8`.
- A wide DataTable scrolls inside its card (`.dt-container .dt-layout-table` in `app.css`); do not add a scroll wrapper per page. Cells are tighter below `sm`.
- Below 640px tables start in **card view** until the person picks a view (`table-view` in `localStorage`).
- A heading row with a button uses `flex-wrap`; text that can be long (the system name) gets `min-w-0` or `line-clamp-2`.

## Page modules (views)

The Users and Roles features are **one view each, nothing else**: the table, the Add/Edit modal and the delete confirmation all live in `index.blade.php`. There are no create, edit or form partial views.

| File | Page |
|---|---|
| `resources/views/welcome.blade.php` | public landing page at `GET /`, its own full-page markup: logo with `merge-pulse` data streams, **Log in** or **Go to dashboard**, three `layer-tile` features |
| `resources/views/dashboard.blade.php` | `GET /dashboard`: stat tiles (queued or running, succeeded and failed today, schedules on) and a Recent runs table, each shown only with `view syncs` or `view schedules`. No module: it updates on the next visit |
| `resources/views/auth/login.blade.php` | login; when `services.google.client_id` is set, **Continue with Google** is the primary button, at the bottom, and the email form above it is hidden behind **Use email and password** (Alpine; open after an error or status message) |
| `resources/views/auth/forgot-password.blade.php` | request reset link |
| `resources/views/auth/reset-password.blade.php` | choose new password |
| `resources/views/auth/verify-email.blade.php` | verification notice |
| `resources/views/auth/confirm-password.blade.php` | confirm password |
| `resources/views/profile/edit.blade.php` | profile page, composed of the three partials below |
| `resources/views/profile/partials/update-profile-information-form.blade.php` | name and email form |
| `resources/views/profile/partials/update-password-form.blade.php` | change password form |
| `resources/views/profile/partials/delete-user-form.blade.php` | delete account form with confirmation modal |
| `resources/views/users/index.blade.php` | `GET /users`: the table (name with an **Invited** tag while there is none, email, role chips, **Resend invite** on invited rows, Edit and Delete only on accounts you cover), the user modal (**Invite user**: email and role boxes; **Edit** adds first name, last name and password; role boxes limited to roles you may give; your own roles show locked) and the delete confirmation |
| `resources/views/roles/index.blade.php` | `GET /roles`: the table (a protected role is tagged and has no buttons), the role modal with the grouped permission picker from `Role::permissionGroups()` (section, a row per resource, a box per action, boxes you may not give disabled; the sync sections match the sidebar pages, each section is a card with its rows nested under it and its own count, sections and rows with more than one box have a "select all" box, and a total shows what is ticked) and the delete confirmation |
| `resources/views/syncs/index.blade.php` | four pages, each with its own live log and history, a test-mode notice and the run confirmation modal, drawing only what you may run. `GET /syncs` (**EPP Sync**): a card per farm with White / Brown / Both, an Egg purchase card. `GET /syncs/daily-farm` (**Daily Farm**): the same cards, one per job. `GET /syncs/data-updates` (**Data Updates**): the DTR STS card (date box, default yesterday, `data-date-from` tells the module to send it) and the Refresh reporting summaries card (its own month box `#refresh-month`, blank = current; `data-month-from` tells the module to send it as `period`, so a DTR STS run never carries a month). `GET /syncs/farm-planning` (**Farm Planning**): a card per farm with Run, and an All farms card with Run all. All four sidebar links under `view syncs`. EPP Sync has the All farms card too (every farm and colour, not egg purchase). When Run all covers more than one farm its confirmation says the syncs start 3 minutes apart. Each card shows its items' last run; on EPP and Farm Planning the confirmation names the month being replaced. EPP Sync and Farm Planning have a **Month to sync** box (`#run-month`, native month input, blank = current) that applies to every run button on the page; the confirmation warns when it is not the current month. Layout: from `xl` up, run rows in a 22rem left column (All farms, egg purchase, DTR STS and refresh in one panel; farms or jobs in another, one compact row each; where "card" is said above, read row) with the log and history on the right; stacked below that. The History view switch is drawn into `#syncs-table-view` beside the title (`data-view-slot`, read by `ui/table.js`) |
| `resources/views/schedules/index.blade.php` | `GET /schedules` (only while **Allow scheduled syncs** is on): warnings (scheduler not running, test mode), one row per sync item, the modal (on, days, time, and a sync checklist for **Schedule several**). Sidebar link under `view schedules` while the switch is on |
| `resources/views/audit-logs/index.blade.php` | `GET /audit-logs` (sidebar **Audit Log**, `view audit logs`): when, who, action, on what, changes, IP. Read only |
| `resources/views/system-configuration/index.blade.php` | system name, logo and the **Test mode** and **Allow scheduled syncs** switches (`<x-toggle>`; plain full-page form, not AJAX), at `GET /system-configuration` |
| `resources/views/errors/minimal.blade.php` | the layout of every error page. It overrides Laravel's `errors::minimal`, so the built-in 401, 402, 403, 404, 419, 429, 500 and 503 pages use it. Standalone: no session, `auth()` or `csrf_token()`, and it works with the database down |
| `resources/views/errors/4xx.blade.php` | any other 4xx status |
| `resources/views/errors/5xx.blade.php` | any other 5xx status; never shows the exception message |

## Shared components (`resources/views/components/`)

- `modal` (Breeze's, restyled): Alpine, opened and closed by the window events `open-modal` / `close-modal` with the modal's `name`. It sits above the sidebar (`z-[60]`), centred on the screen.
- `delete-confirmation-modal`: the shared "are you sure" for the AJAX pages, with fixed ids (`delete-modal-form`, `-button`, `-errors`, `-subject`) that the page modules fill in.
- `confirm-bar`: the inline "Save these changes?" of an edit inside a modal. `confirm-modal`: the same question for plain forms, once in the app layout.
- `toggle`: an on/off switch (a real checkbox drawn as a pill).
- `merge-streams`: the animated data streams (`merge-pulse` in `app.css`) merging at the centre of a `relative`, `isolate` parent; used by the welcome page and the guest layout.
- `side-link`, `brand-mark` (the uploaded logo, else a gradient tile with the merge-point emblem as inline SVG), `theme-toggle` (the light/dark button: a sun and a moon that swap with a rotate-and-scale animation; pass placement classes).
- Buttons: `primary-button`, `secondary-button`, `danger-button` (they apply `btn-primary`, `btn-ghost`, `btn-danger`), plus `text-input`, `input-label`, `input-error`, `auth-session-status`, `dropdown`, `dropdown-link`, `nav-link`, `responsive-nav-link`, `application-logo` (Breeze's; the last four are no longer used by a layout). Reuse them; do not hand-write input or button markup.

## Theme: Dimensional Layering, softened

Source: uistyleguide.com/style/dimensional-layering. Depth comes from stacked surfaces, not blur. Defined once in `resources/css/app.css` under `@layer components`:

| Class | Use |
|---|---|
| `app-canvas` | the page background: a faint lavender-to-sky-to-mint wash (`#f8f7ff` → `#f0f4ff` → `#eefaf9`), fixed |
| `layer-card` | the main white surface: `rounded-3xl` with a 1px blue edge (cyan in dark mode), **two** outlined rings evenly around it, and a soft cyan glow. Signed-in pages (inside `#page`) drop the two rings and keep the edge and glow. Wrap every page's content in one |
| `layer-tile` | a bordered inner tile with a hard offset edge, lifts 2px on hover (welcome page) |
| `layer-tag` | small cyan pill, used for role names |
| `btn-primary` / `btn-ghost` / `btn-danger` | blue-to-cyan gradient, plain outline, rose gradient; they lift on hover and press in on click |
| `row-btn`, `row-btn-edit`, `row-btn-delete` | the small pill buttons the controllers put in table rows |
| `side-link`, `is-active` | sidebar link and its current-page state (a gradient tint and a gradient bar) |
| `form-errors` | the soft rose box for a modal's errors |
| `pill-group` | a row of pills where one is active (the "Show" rows-per-page control and the "View" table / cards control) |
| `is-cards` | set on the table's container by `ui/table.js`: the same rows laid out as cards (header row becomes the sort buttons, cells are labelled from `data-label`, first column is the title, last holds the buttons). Remembered in `localStorage` key `table-view`, one choice for every table |
| `filter-bar`, `filter-dropdown`, `filter-toggle`, `filter-menu` | the table filters: themed Alpine dropdowns, wrapped in a bar above the table |

Colour: electric blue to cyan for the one call to action and the logo (classes still say `indigo` and `violet`; `tailwind.config.js` sets what they look like, D-024), slate for text, emerald for success toasts, rose for errors and delete. **Font:** Poppins (400 to 700), loaded from `fonts.bunny.net` in both layouts' `<head>` and set as Tailwind's `sans` family, so offline it falls back to the system sans.

**Dark mode is class based:** `tailwind.config.js` has `darkMode: 'class'`, so `dark:` classes and every `.dark …` rule in `app.css` follow the `.dark` class on `<html>`, set by the toggle and remembered in `localStorage` under `theme` (with no saved choice, the operating system's setting is used). A small script in each layout's `<head>` applies it before the first paint so a dark page never flashes light.

**Motion** (all of it short and eased with `cubic-bezier(.22,1,.36,1)`, in `tailwind.config.js` and `app.css`): the page content fades up on load (`animate-fade-up`), the sign-in card pops in, table rows fade up one after another each time the table draws, modals scale and fade, the sidebar width and its labels animate, buttons lift on hover and shrink slightly on press, toasts slide in from the right with a countdown bar. `@media (prefers-reduced-motion: reduce)` switches all of it off.

Traps:
- Write dark styles as `.dark .thing { … }` (or `dark:` in markup), never as `@media (prefers-color-scheme: dark)`: a media query follows the operating system and ignores the toggle. Markup built in a controller or in JS needs its own `dark:` text colour too, or it is unreadable in dark mode (the users table's name cell was invisible until it got `dark:text-slate-100`).
- A native `<select>` opens a browser-drawn list that no CSS can theme, so the table's rows-per-page control is a pill group (`.page-size`, built in `ui/table.js`). Do not bring the `<select>` back.
- DataTables' own stylesheet is bundled with the page module and loads **after** `app.css`, so a theme rule of equal specificity loses. Every DataTables rule in `app.css` starts from `.dt-container` (and the current page's `!text-white`, the numeric-column alignment and the last-row border need the extra weight) for that reason.
- Tailwind only emits a `@layer components` class if it finds it in a scanned file (see Build). Use it in a Blade view, a controller or a JS module, then `npm run build`.
- An entrance animation that ends with `both` leaves a `transform` on the element, which creates a stacking context and traps a modal *under* the sidebar. The animations here use `backwards` for that reason.

## UI conventions

Tables live directly inside a `layer-card` with padding; DataTables is restyled in `app.css`. Destructive actions always go through the delete confirmation modal. Saving an edit asks first too: inline (`<x-confirm-bar>` plus `data-form-actions` on the button row) when the form is already in a modal, so modals never stack; `data-confirm="question"` on a plain form otherwise. Creating does not ask. A refusal from the server is shown inside the open modal (`form-errors`); a success is a toast. Forms are not submitted by the browser: the page module sends them with `fetch`, so a form has `novalidate` and the server is the only judge of what is valid.
