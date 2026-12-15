# API / routes

Server-rendered Blade app. The sign-in and profile pages return HTML and redirects. **Users and roles are AJAX:** each has one HTML page, a table feed (the same URL with the AJAX header) and write endpoints that answer JSON. Updated when: any route, middleware, request field or response changes.

Auth column: **guest** = signed-out only, **auth** = signed in, **verified** = signed in and passes `verified` (see `known-issues.md` KI-002), **perm** = needs that permission (see `security.md`). All `POST/PUT/PATCH/DELETE` need a CSRF token and return `419` without it; the page's forms carry it, and `fetch` sends them as `FormData` with `_method` for `PUT` / `DELETE`.

## Public and auth (Breeze)

| Endpoint | Access | Behaviour |
|---|---|---|
| `GET /` | public | welcome page |
| `GET /login` | guest | login form |
| `POST /login` | guest | `email`, `password`, optional `remember`; rate limited by `LoginRequest` (5 attempts). A deleted user cannot sign in |
| `GET /auth/google` | guest | redirects to Google's sign-in; `404` when `services.google.client_id` is not set |
| `GET /auth/google/callback` | guest | signs in the existing account with the same verified email, never creates one, and fills in a blank name from Google; otherwise back to `/login` with the reason under `email`. `404` when not set up |
| `GET /forgot-password` | guest | request reset link form |
| `POST /forgot-password` | guest | `email`; sends reset link |
| `GET /reset-password/{token}` | guest | new password form |
| `POST /reset-password` | guest | `token`, `email`, `password` + `password_confirmation` |
| `GET /verify-email` | auth | verification notice |
| `GET /verify-email/{id}/{hash}` | auth, signed, throttle 6/min | marks email verified |
| `POST /email/verification-notification` | auth, throttle 6/min | resend verification email |
| `GET /confirm-password` | auth | confirm-password form |
| `POST /confirm-password` | auth | `password` |
| `PUT /password` | auth | `current_password`, `password` + `password_confirmation` |
| `POST /logout` | auth | ends session |

## Application

| Endpoint | Access | Behaviour |
|---|---|---|
| `GET /dashboard` | verified | landing page after login. With `view syncs`: today's run counts and the 8 newest runs. With `view schedules`: how many schedules are on |
| `GET /profile` | auth | edit own profile |
| `PATCH /profile` | auth | `first_name`, `last_name`, `email`; changing email clears verification |
| `DELETE /profile` | auth | `password` required; soft deletes your own account and drops its roles. Refused (error on bag `userDeletion`) if you hold the `Super Admin` role |

## Audit log

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /audit-logs` | `view audit logs` | the page (HTML). With the AJAX header it is a **server-side** DataTables feed (paged, sorted and searched in SQL): `created_at` (`MERGEPOINT_TIMEZONE`), `actor`, `action`, `subject`, `details` (HTML, one line per changed field), `ip`. Searchable and sortable columns are limited to `id`, `actor`, `action`, `subject`, `ip`. Read only: no route changes or deletes an entry |

## System configuration

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /system-configuration` | `view system configuration` | the system name and logo form (HTML) |
| `PUT /system-configuration` | `edit system configuration` | a normal form post, not JSON: `name` (required, max 60), `logo` (optional png, jpg, jpeg or webp, max 1024 KB), `remove_logo` (boolean), `scheduled_syncs` (boolean; absent = off), `test_mode` (boolean; **absent = unchanged**). Redirects back with status `system-configuration-updated` |

## Syncs

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /syncs` | `view syncs` | the page (HTML), showing a button only for the items you may run. With the AJAX header it is the **history feed**: the newest 200 runs of everyone, each `sync`, `state` (status chip HTML), `period`, `by`, `queued` (time in `MERGEPOINT_TIMEZONE`), `details` (rows or error), `status` and `scheduled` (not columns: the history filters test them), `action` (Log button, and Stop when the run is unfinished and you may run the item) and `unfinished` (the page reloads the feed every 5 s while one is true) |
| `GET /syncs/farm-planning` | `view syncs` | the Farm Planning page and its history feed: the same shape as `GET /syncs`, with only `<farm>-planning` runs |
| `GET /syncs/daily-farm` | `view syncs` | the Daily Farm page and its history feed, with only `-daily` runs (`period` empty) |
| `GET /syncs/data-updates` | `view syncs` | the Data Updates page and its history feed, with only `dtr-sts` and `refresh-summaries` runs (`period` is the DTR date) |
| `GET /syncs/log` | `view syncs` | `?page=` `epp` (default), `planning`, `daily` or `updates` gives that page's runs. JSON `{ text, rows, unfinished }`: the log of the newest 10 runs, oldest first, as plain text and as `rows` (`run` id, `time`, `sync`, `by`, `status`, `message`, one per line); `?run=<id>` gives that run only. The page polls it every 1.5 s while a run is unfinished, else every 10 s. Without `?run=` it also returns `period` (the month a run replaces, or null), `busy` (items that cannot be queued now) and `last` (item => `id`, `label`, `status`, `when`, `by` of its newest run). It first closes any run whose worker has been silent 11 minutes |
| `POST /syncs/{id}/cancel` | `view syncs` **and** the item's permission | cancels a `queued` run; asks a `running` one to stop (`stopping`), which works only before the request has been sent to MergePoint; closes a run whose worker has been silent 11 minutes. `404` unknown run, `403` not your item, `422` already finished |
| `POST /syncs` | `view syncs` **and** the permission of every item | `scripts[]`: item keys, `<farm>-white`, `<farm>-brown` (farms `mplf`, `clf`, `rmf`, `mrlf`, `splf`, `vlf`), `<farm>-planning`, `<job>-daily` (`rmf`, `mrlf`, `vlf`, `clf`, `splf`, `cebu`, `mplf-h1-10`, `mplf-h11-20`), `egg-purchase`, `dtr-sts` or `refresh-summaries`; `date` (`Y-m-d`, not in the future by `MERGEPOINT_TIMEZONE`) is required with `dtr-sts`; `period` (`Y-m`, optional, from `2000-01` to the current month) is the month the EPP page's items (and Farm Planning's) replace, or the month `refresh-summaries` refreshes; ignored for other items, and the current month when absent. Queues one run each; when the items cover more than one farm, each starts 3 minutes after the one before it (in the order sent). All or nothing: `403` if you may not run one of them; `422` for an unknown key, or if one is already queued or running |

The answer only says the run was queued; the result appears in the history.

### Calls to MergePoint (outbound, `App\Support\MergePoint`)

| Call | When |
|---|---|
| `POST {MERGEPOINT_BASE_URL}/token` (form: `client_id`, `client_secret`) | no cached token. The token is kept 23 hours; MergePoint allows only a few requests a minute |
| `GET .../ingest/epp?googlesheet_id&sheetname&farm&year&month&mode=sync&connection` | a farm run. Year and month are the current ones |
| `GET .../ingest/farm_planning` (same fields; `sheetname=FARM_DATASHEET`) | `<farm>-planning` |
| `GET .../ingest/dailyFarmOperations?googlesheet_id&sheetname&mode=sync` | `<job>-daily`. No farm, period or `connection` |
| `GET .../ingest/egg_purchase?year&month&mode=sync` | `egg-purchase`. Current year and month; no farm, sheet or `connection` |
| `POST .../mergepoint/dtr_sts/update?date` | `dtr-sts`. The chosen day; a scheduled run sends yesterday |
| `POST .../refresh_reporting_summaries?year&month` | `refresh-summaries`. The picked month (`sync_runs.year`, `month`), else the current one; a scheduled run sends the current month |

A `401` drops the cached token and sends the call once more. A `429` waits (`Retry-After`, else 20 s) up to 4 attempts. Any other non-2xx, or `status: error` in the body, fails the run. A lost connection is not retried for a sync.

## Schedules

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /schedules` | `view schedules` | every `/schedules` route answers `404` while **Allow scheduled syncs** is off. The page (HTML) warns when the scheduler has not checked in. With the AJAX header it is the table feed: one row per sync item with `sync`, `state` (On / Off HTML), `days`, `time`, `by`, `page` and `on` (not columns: the Type and Schedule filters test them) and `action` (Edit, only for `edit schedules` on an item you may run) |
| `GET /schedules/log` | `view schedules` | JSON `{ text, checked, alive }`: what the scheduler did (last 200 lines), when it last checked in, and whether that was within 3 minutes. The page polls it every 10 s |
| `PUT /schedules` | `edit schedules` **and** every item's permission | `items[]` (same keys as `POST /syncs`), `enabled` (boolean), `days[]` (1 = Monday .. 7, at least one), `time` (`H:i`, `MERGEPOINT_TIMEZONE`). Replaces those items' schedules; you become their owner. When they cover more than one farm, each gets a time 3 minutes after the one before it, in catalogue order. All or nothing: `403` if one is not yours, `422` invalid or the times would pass midnight |

The master switch is the `scheduled_syncs` field of `PUT /system-configuration`.

## The JSON contract (users, roles, syncs and schedules)

Every write answers one of these (`Controller::successResponse` / `errorResponse`):

- success: `200` `{ "status": "success", "message": "User created successfully." }`
- a refusal: `{ "status": "failed", "message": "..." }` with `404` (missing record), `403` (the account or role has access you lack) or `422` (a rule, such as "cannot delete yourself")
- invalid input: Laravel's `422` `{ "message": "...", "errors": { "field": ["..."] } }` (the page script sends `Accept: application/json`)
- no permission: `403`; signed out: `401` for JSON, a redirect to `/login` for a page

`{id}` must be a number (`whereNumber`), otherwise `404`. The permission for each action is declared in the controller's `middleware()`, not on the route. The "beyond your access" rules come from `AccessGuard` (`security.md`, "Privilege rules").

## User management

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /users` | `view users` | the page (HTML). With `X-Requested-With: XMLHttpRequest` it is the **table feed**: DataTables JSON `{ data: [...] }`, one row per live user with `id`, `first_name`, `last_name`, `name` (computed full name, or the email while there is none), `invited` (no name yet), `email`, `role_names`, `roles` (chips HTML) and `action` (Edit / Delete buttons HTML, only those the server would accept) |
| `POST /users` | `create users` | an **invitation**: `email` (lowercase, not used by a live user; a **deleted** user's email restores that account) and `roles[]` (**role ids**, at least one, each a role you may give). Any posted name or password is ignored. Emails the person a sign-in link; if sending fails the account is still created and `message` says so |
| `POST /users/{id}/invite` | `create users` | sends the invitation email again. `403` if the account has access you lack, `422` if it already has a name, `502` if the email could not be sent; 6 a minute |
| `GET /users/{id}/edit` | `edit users` | the record for the modal as JSON: `id`, `first_name`, `last_name`, `email`, `roles` (ids), `is_own` (true on your own account); never the password |
| `PUT /users/{id}` | `edit users` | same fields as create; a blank `password` keeps the current one; `roles[]` replaces the roles. `403` if the account has access you lack. A `422` on `roles` if you send a role you may not give, or change your own roles |
| `DELETE /users/{id}` | `delete users` | soft delete. `403` if the account has access you lack. `422` if it is your own account or a `Super Admin` |

## Role management

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /roles` | `view roles` | the page (HTML, with the grouped permission picker). With the AJAX header it is the **table feed**: one row per role with `id`, `name`, `permissions_count`, `users_count`, `is_protected`, `role` (name plus a "protected" tag, HTML) and `action` (buttons HTML; none on a protected role or one that holds a permission you lack) |
| `POST /roles` | `create roles` | `name` (unique), `permissions[]` (**permission ids**, each one you hold; may be empty) |
| `GET /roles/{id}/edit` | `edit roles` | the record for the modal as JSON: `id`, `name`, `permissions` (ids), `is_protected` |
| `PUT /roles/{id}` | `edit roles` | same fields as create; `permissions[]` replaces the role's permissions, so unticking everything clears them. `422` for a protected role, `403` for a role that holds a permission you lack |
| `DELETE /roles/{id}` | `delete roles` | `422` for a protected role, or while a live user still has the role; `403` for a role that holds a permission you lack |

Assigning permissions to a role happens in `POST /roles` and `PUT /roles/{id}`; assigning roles to a user happens in `POST /users` and `PUT /users/{id}`. There is no separate "assign" endpoint and no separate permission for it. There is no "create form" route: the modal is part of the page.
