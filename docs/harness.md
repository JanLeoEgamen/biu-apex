# Harness: the change loop

Every task, however small, follows these six steps. Updated when: the process changes.

1. **Understand.** Read `architecture.md`, then the doc for your area. Read the neighbouring code and copy its pattern. Check `known-issues.md` so you do not rebuild or re-break a known gap.
2. **Plan.** State what changes and which docs it touches. If it touches auth, permissions, money, stock or schema, say so explicitly before coding.
3. **Implement.** Follow `architecture.md`. A new endpoint means: a route in `routes/web.php` (`{id}` + `whereNumber`), a controller action, a `permission:` entry in the controller's `middleware()`, a permission in `Role::PERMISSIONS` if new (then run `PermissionSeeder`), an `AccessGuard` check if it hands out access, and a test. Never edit an applied migration; add a new one.
4. **Verify.** Run `php scripts/harness.php --docs` (fast drift check), then `php scripts/harness.php` (drift plus tests). Run `npm run build` after frontend changes. If a check fails, fix the cause, not the check. Never report success while anything is red. If something could not be run, say so.
5. **Sync docs (automatic).** Update every doc whose trigger fired, using the table below. Do not wait to be asked.
6. **Report.** Say what changed, what was verified and how, which docs were updated, and what is left open (also recorded in `known-issues.md`).

## Trigger table

| Trigger | Update |
|---|---|
| Route added/changed/removed, request or response shape changed | `api.md` |
| Permission, role, auth, upload, validation, config or secret touched | `security.md` |
| Migration, table, column, status value, seeder | `database.md` |
| New/changed page module, view, component, nav link, build config | `frontend.md` |
| New convention, domain concept, directory, stack change | `architecture.md` |
| New tests, helper, changed test command or baseline count | `testing.md` |
| A gap found but not fixed, or a listed one fixed | `known-issues.md` |
| A real choice between options was made, or an earlier one reversed | `decisions.md` |
| Deploy step, environment variable, scheduled job, backup or recovery procedure changed | `runbook.md` |
| A convention in `architecture.md` changed, or a recipe step proved wrong | `recipes.md` |
| **Always** (every feature, fix, error resolved, schema or permission change) | `changelog.md` under `[Unreleased]` |
| Setup/run commands changed | `CLAUDE.md` Commands plus root `README.md` |

**Errors.** When you diagnose a bug, record the root cause and the fix in `changelog.md` (type `error` or `fix`). If it reveals a trap future work could hit, add one line to the Gotchas list in `CLAUDE.md`.

## What `scripts/harness.php` checks

Modes: no flag = drift checks then `php artisan test`; `--docs` = drift only; `--hook` = Stop-hook mode (docs only, prints what to fix to stderr and exits 2; exits 0 if the payload has `stop_hook_active`, so it cannot loop). The hook is installed in `.claude/settings.json`.

| # | Check | Looks in |
|---|---|---|
| 1 | every route `METHOD /uri` from `php artisan route:list --json` (skipping `HEAD`, `/up`, `/storage/{path}`) | `api.md` |
| 2 | every quoted word in `Role::PERMISSIONS` (`app/Models/Role.php`) plus `Role::SUPER_ADMIN` | `security.md` |
| 3 | every table created by `database/migrations/*.php` (Spatie table names resolved from `config/permission.php`) | `database.md` |
| 4 | every view file outside `components/` and `layouts/`, plus every `.js` file under `resources/js/` (`pages/`, `ui/`) | `frontend.md` |
| 5 | files changed in `app/ routes/ database/ resources/ config/ bootstrap/` (per `git status`) while `docs/changelog.md` is untouched | `changelog.md` |
| 6 | all thirteen doc files exist (the list is `REQUIRED_DOCS` in the script) | `docs/` |

Add a new check, and a row here, whenever a new code-to-doc pairing appears.

Known limit of check 5: it compares against the last commit. Right after a commit, a doc-only change passes; a code change with no changelog edit fails until the changelog is edited.
