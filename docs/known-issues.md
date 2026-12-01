# Known issues and roadmap

Open gaps, each with an ID. Updated when: a gap is found or fixed. Move fixed items to the bottom with the date.

## Open

| ID | Gap | Why it matters / next step |
|---|---|---|
| KI-001 | Only part of the team's Apps Scripts is here: EPP, farm planning, daily farm and egg purchase syncs, the summary refresh and per-item schedules. There is no way to pick a past month, run all EPP farms at once (farm planning and daily farm have **Run all**), or set one schedule for many items together. The scripts' 3 minute gap between farms (farm planning, daily farm) is not built in: set each time on `/schedules`. | Ask the owner before adding any of them. |
| KI-017 | The app and the Apps Script schedule cannot see each other, so the same sync can run twice. | After moving a schedule into the app, delete the Apps Script trigger. |
| KI-018 | A run left `running` by a killed worker is only closed when someone presses **Stop** (after 11 silent minutes); otherwise it just stops blocking its item after 2 hours. A request already sent to MergePoint cannot be stopped at all (its API has no cancel call that this app knows of). | Add a cleanup command if dead runs pile up; ask MergePoint about cancelling. |
| KI-002 | Email verification is not enforced. `App\Models\User` does not implement `MustVerifyEmail`, so the `verified` middleware on `GET /dashboard` lets everyone through. | A user can change their profile email to an address they do not own. Implement `MustVerifyEmail` and configure mail when verification matters. |
| KI-004 | Local MySQL (MariaDB 10.4) is shared with other projects and `.env` uses `root` with an empty password. | Acceptable for a laptop only. Use a dedicated DB user with a password anywhere else. |
| KI-005 | No CI. The harness and tests only run locally. | Add a pipeline that runs `php scripts/harness.php`. |
| KI-011 | No automated backups, and no deploy has happened, so `runbook.md` is a derived checklist, not a tested one. | Correct the runbook after the first real deploy; schedule `mysqldump` or the host's backups. |
| KI-007 | No audit log of who changed which role, permission or user. | Role and permission changes are security-relevant; add an activity log before real data. |
| KI-008 | Users cannot be searched or filtered, and `GET /users` only paginates. | Add a `?search=` filter when the user count makes scrolling painful. |
| KI-010 | The login page and layouts are themed, but `welcome.blade.php` still uses Breeze's original styling, and the `layer-tile` class is defined but unused. | Restyle the welcome page or remove it when the real landing page exists. |
| KI-012 | No read caching. Cucina's `TableCache` / `AuthCache` / cached user provider are not ported: each request asks the database for the signed-in user's roles and permissions (Spatie caches the permission map in the `database` cache driver), and `AccessGuard` reads three small lookups once per request. | Cucina built that layer for a **remote** database (each query a network round trip). Not needed against a local MySQL; port it if the database moves off the machine and pages feel slow (`decisions.md` D-010). |
| KI-013 | Compared with Cucina, the AJAX pages have no right-hand drawer (centered modals are used), no read-only "View" modal and no "are you sure" step before saving. | Deliberate to keep the pages lean. Add them per page if the owner wants the exact Cucina feel (`decisions.md` D-010, D-011). |
| KI-016 | AJAX page switching shows no loading indicator, and Back does not restore the scroll position. | Add either if pages get slow or long (`decisions.md` D-013). |
| KI-015 | No browser tests in the repo. The AJAX pages were checked once in a real Chrome (21 checks, 2026-11-27) with a throwaway Playwright script. | Add a `tests/Browser` suite (Cucina has one: `npm run test:browser`) and run it before releases. |
| KI-014 | Nothing warns when `PermissionSeeder` was not run after a deploy that added a permission: `Super Admin` then gets `403` on the new page. | The deploy checklist in `runbook.md` has the step. Add a check (for example in a health route or `AppServiceProvider`) comparing `Role::PERMISSIONS` with the `permissions` table if it is ever missed. |
| KI-019 | Sync history: an expired session raises DataTables' browser `alert`, and the live log just stops updating. | Handle the table's error event and tell the person to sign in again. |
| KI-020 | There is no notice when a sync run finishes. | Toast when an item leaves `busy` in `resources/js/pages/syncs.js`. |
| KI-021 | Accessibility: modals have no `role="dialog"` / `aria-modal`, the user, role and schedule modals do not take focus; `text-slate-400` on white and `text-slate-500` on dark cards are below 4.5:1 contrast. | Fix in `<x-modal>` and the few text classes. |
| KI-022 | Profile and form inputs still use Breeze's styling. | Restyle the shared input component and the profile page. |
| KI-023 | An invitation cannot be sent again, and a deleted user cannot be invited again (their email stays taken). | Add a **Resend invitation** row button, and decide whether inviting a deleted email should restore the account. |

## Fixed

| ID | Fixed | Note |
|---|---|---|
| KI-003 | 2026-12-01 | Public registration is removed: accounts are invitations from `/users` (`decisions.md` D-019). |
| KI-006 | 2026-11-27 | The first Super Admin no longer needs tinker: `UserSeeder` creates the owner from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` (`config/seed.php`), and promoting an existing account is `php artisan permission:assign-role "Super Admin" <user id>` (`runbook.md`). |
| KI-009 | 2026-11-27 | `AccessGuard` now stops anyone giving a role or permission they do not hold themselves, so `edit roles` can no longer be used to promote yourself (`security.md`, "Privilege rules"). |
