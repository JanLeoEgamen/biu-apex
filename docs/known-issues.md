# Known issues and roadmap

Open gaps, each with an ID. Updated when: a gap is found or fixed. Move fixed items to the bottom with the date.

## Open

| ID | Gap | Why it matters / next step |
|---|---|---|
| KI-001 | Only part of the team's Apps Scripts is here: EPP, farm planning, daily farm and egg purchase syncs, the summary refresh and per-item schedules. A past month can be picked on EPP Sync and Farm Planning, but nothing checks that the sheet holds that month, and the sync replaces the month it names (`decisions.md` D-026). | Ask the owner before porting anything else. |
| KI-017 | The app and the Apps Script schedule cannot see each other, so the same sync can run twice. | Apps Script does the scheduling for now (`decisions.md` D-022): keep **Allow scheduled syncs** off, and do not run by hand while its run is going. |
| KI-018 | A request already sent to MergePoint cannot be stopped (its API has no cancel call that this app knows of). | Ask MergePoint about cancelling. |
| KI-002 | Email verification is not enforced. `App\Models\User` does not implement `MustVerifyEmail`, so the `verified` middleware on `GET /dashboard` lets everyone through. | A user can change their profile email to an address they do not own. Implement `MustVerifyEmail` and configure mail when verification matters. |
| KI-004 | Local MySQL (MariaDB 10.4) is shared with other projects and `.env` uses `root` with an empty password. | Acceptable for a laptop only. Use a dedicated DB user with a password anywhere else. |
| KI-005 | No CI. The harness and tests only run locally. | Add a pipeline that runs `php scripts/harness.php`. |
| KI-011 | No automated backups, and no deploy has happened, so `runbook.md` is a derived checklist, not a tested one. | Correct the runbook after the first real deploy; schedule `mysqldump` or the host's backups. |
| KI-026 | The audit log is never pruned or exported, does not record refused requests, refused Google sign-ins or console changes, and is append-only by code, not by the database. Failed sign ins with made-up addresses can grow it. | Add a retention command when a period is agreed; the rest when someone needs it (`security.md`, "Audit log"). |
| KI-027 | On production Apache (probably ModSecurity) stamps `406 Not Acceptable` on table feed responses such as `GET /users` (the JSON body is intact). `ui/table.js` `feed()` hides it by trusting the body. | Find the rule (cPanel, Metrics, Errors, or Imunify incidents) and have the host exclude it for the domain; then `feed()` could go back to `ajax: element.dataset.endpoint`. Writes (`POST`, `PUT`, `DELETE`) have not been checked for the same 406. |
| KI-008 | Users cannot be searched or filtered, and `GET /users` only paginates. | Add a `?search=` filter when the user count makes scrolling painful. |
| KI-012 | Only the signed-in user and settings are cached (D-025); Cucina's `TableCache` for other reads is not ported. A write request such as **Run all** makes many queries and still takes seconds against a remote database. | Port `TableCache`, or batch the inserts in `SyncRun::queue()`. Putting the app next to the database fixes both. |
| KI-013 | Compared with Cucina, the AJAX pages have no right-hand drawer (centered modals are used), no read-only "View" modal and no "are you sure" step before saving. | Deliberate to keep the pages lean. Add them per page if the owner wants the exact Cucina feel (`decisions.md` D-010, D-011). |
| KI-016 | AJAX page switching shows no loading indicator, and Back does not restore the scroll position. | Add either if pages get slow or long (`decisions.md` D-013). |
| KI-015 | No browser tests in the repo. The AJAX pages were checked once in a real Chrome (21 checks, 2026-11-27) with a throwaway Playwright script. | Add a `tests/Browser` suite (Cucina has one: `npm run test:browser`) and run it before releases. |
| KI-014 | Nothing warns when `PermissionSeeder` was not run after a deploy that added a permission: `Super Admin` then gets `403` on the new page. | The deploy checklist in `runbook.md` has the step. Add a check (for example in a health route or `AppServiceProvider`) comparing `Role::PERMISSIONS` with the `permissions` table if it is ever missed. |
| KI-021 | Accessibility: modals have no `role="dialog"` / `aria-modal`, the user, role and schedule modals do not take focus; `text-slate-400` on white and `text-slate-500` on dark cards are below 4.5:1 contrast. | Fix in `<x-modal>` and the few text classes. |
| KI-022 | Profile and form inputs still use Breeze's styling. | Restyle the shared input component and the profile page. |
| KI-024 | `view syncs` opens all four sync pages and everyone's history, so the seeded `EPP Sync`, `Farm Planning` and `Daily Farm` roles see each other's pages (they cannot run them). | Add a view permission per page if the owner wants them separate. |
| KI-027 | `phpunit.xml` pins the test database name but not the server, so with a remote `DB_HOST` in `.env` the tests connect there, and would wipe a `biu-mergepoint-sync_test` database on it. | Run with `DB_HOST=127.0.0.1` set, or pin `DB_HOST` in `phpunit.xml`. |

## Fixed

| ID | Fixed | Note |
|---|---|---|
| KI-007 | 2026-12-01 | Audit log at `/audit-logs` (D-023). |
| KI-010 | 2026-12-01 | The welcome page is themed and uses `layer-tile`. |
| KI-019 | 2026-12-01 | An expired session reloads to the sign-in page instead of alerting. |
| KI-020 | 2026-12-01 | A toast says when a run ends, while its sync page is open. |
| KI-025 | 2026-12-01 | Daily jobs are each spaced, the two MPLF ones included. |
| KI-023 | 2026-12-01 | Inviting a deleted user's email restores the account (`decisions.md` D-020). |
| KI-003 | 2026-12-01 | Public registration is removed: accounts are invitations from `/users` (`decisions.md` D-019). |
| KI-006 | 2026-11-27 | The first Super Admin no longer needs tinker: `UserSeeder` creates the owner from `SEED_OWNER_EMAIL` / `SEED_OWNER_PASSWORD` (`config/seed.php`), and promoting an existing account is `php artisan permission:assign-role "Super Admin" <user id>` (`runbook.md`). |
| KI-009 | 2026-11-27 | `AccessGuard` now stops anyone giving a role or permission they do not hold themselves, so `edit roles` can no longer be used to promote yourself (`security.md`, "Privilege rules"). |
