# Docs index

One file per concern. Each says when it must be updated. The harness (`php scripts/harness.php`) proves the docs *mention* what the code contains; it cannot prove they are accurate.

| Doc | Holds | Updated when |
|---|---|---|
| [harness.md](harness.md) | the change loop, the doc-sync trigger table, the harness checks | the process changes |
| [architecture.md](architecture.md) | stack, request flow, numbered conventions, domain rules, directory map | a convention or domain concept changes |
| [api.md](api.md) | every endpoint, its permission, request/response | any route or payload change |
| [security.md](security.md) | auth, permissions catalogue, input handling, known weaknesses | auth, permission, upload, config or secret change |
| [database.md](database.md) | tables, columns, relations, seeding | any migration or seeder |
| [frontend.md](frontend.md) | page modules, components, UI conventions, build | any UI change |
| [testing.md](testing.md) | commands, helpers, coverage, baseline test count | tests change |
| [known-issues.md](known-issues.md) | open gaps and roadmap, each with an ID | a gap is found or fixed |
| [decisions.md](decisions.md) | why we chose X over Y, and what it costs | a significant choice is made or reversed |
| [runbook.md](runbook.md) | environment, deploy checklist, first super-admin, recovery, backups | a deploy step, env variable or ops procedure changes |
| [recipes.md](recipes.md) | checklists for the common changes (add a permission, a resource page, a column) | a convention changes or a recipe proves wrong |
| [changelog.md](changelog.md) | every feature, fix and error under `[Unreleased]` | **every change** |

Updated when: a doc is added or removed.
