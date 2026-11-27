# API / routes

Server-rendered Blade app. The sign-in and profile pages return HTML and redirects. **Users and roles are AJAX:** each has one HTML page, a table feed (the same URL with the AJAX header) and write endpoints that answer JSON. Updated when: any route, middleware, request field or response changes.

Auth column: **guest** = signed-out only, **auth** = signed in, **verified** = signed in and passes `verified` (see `known-issues.md` KI-002), **perm** = needs that permission (see `security.md`). All `POST/PUT/PATCH/DELETE` need a CSRF token and return `419` without it; the page's forms carry it, and `fetch` sends them as `FormData` with `_method` for `PUT` / `DELETE`.

## Public and auth (Breeze)

| Endpoint | Access | Behaviour |
|---|---|---|
| `GET /` | public | welcome page |
| `GET /register` | guest | registration form |
| `POST /register` | guest | `name`, `email` (unique), `password` + `password_confirmation`; signs in, redirects to `/dashboard`. The new account has no role |
| `GET /login` | guest | login form |
| `POST /login` | guest | `email`, `password`, optional `remember`; rate limited by `LoginRequest` (5 attempts). A deleted user cannot sign in |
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
| `GET /dashboard` | verified | landing page after login |
| `GET /profile` | auth | edit own profile |
| `PATCH /profile` | auth | `name`, `email`; changing email clears verification |
| `DELETE /profile` | auth | `password` required; soft deletes your own account and drops its roles. Refused (error on bag `userDeletion`) if you hold the `Super Admin` role |

## The JSON contract (users and roles)

Every write answers one of these (`Controller::successResponse` / `errorResponse`):

- success: `200` `{ "status": "success", "message": "User created successfully." }`
- a refusal: `{ "status": "failed", "message": "..." }` with `404` (missing record), `403` (the account or role has access you lack) or `422` (a rule, such as "cannot delete yourself")
- invalid input: Laravel's `422` `{ "message": "...", "errors": { "field": ["..."] } }` (the page script sends `Accept: application/json`)
- no permission: `403`; signed out: `401` for JSON, a redirect to `/login` for a page

`{id}` must be a number (`whereNumber`), otherwise `404`. The permission for each action is declared in the controller's `middleware()`, not on the route. The "beyond your access" rules come from `AccessGuard` (`security.md`, "Privilege rules").

## User management

| Endpoint | Permission | Behaviour |
|---|---|---|
| `GET /users` | `view users` | the page (HTML). With `X-Requested-With: XMLHttpRequest` it is the **table feed**: DataTables JSON `{ data: [...] }`, one row per live user with `id`, `name`, `email`, `role_names`, `roles` (chips HTML) and `action` (Edit / Delete buttons HTML, only those the server would accept) |
| `POST /users` | `create users` | `name`, `email` (lowercase, unique including deleted users), `password` + `password_confirmation`, `roles[]` (**role ids**, at least one, each a role you may give) |
| `GET /users/{id}/edit` | `edit users` | the record for the modal as JSON: `id`, `name`, `email`, `roles` (ids), `is_own` (true on your own account); never the password |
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
