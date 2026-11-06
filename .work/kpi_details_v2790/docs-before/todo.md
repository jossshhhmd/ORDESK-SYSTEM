# Tasks: Audit Calendar clickable KPI details

Author: Codex, 6 November 2026. CHECKLIST FOR REVIEW; NOT IMPLEMENTATION AUTHORIZATION.
Approved: `SPEC-calendar-kpi-details.md` and `tasks/calendar-kpi-details/plan.md`.
All tasks pending. Main agent only; sequential. Preserve unrelated work and existing root checklists.

## Task 1: Shared branch-period membership and pagination
- [ ] Inspect all `acal_kpis` callers, capture actual file hashes/newlines and back up the helper before editing. Allocate next patch version from current checkpoint; do not assume V2.790 is available.
- [ ] Extract `acal_tc_summary` with exact current flags, exclusions and source membership; keep the first three `acal_kpis` arguments/legacy slot metrics compatible, allowing the approved optional server-only summary argument.
- [ ] Add category selection and stable 20-group paging in `acal_tc_detail_page`, including scalar validation, safe invalid-page handling and honest empty results.

Acceptance: counts match the pre-edit behavior; every counted group retains all contributing source rows; no cadence, role, schema or data changes. Category totals equal full selected membership, with stable year/period/branch/group order.
Files: `helpers/audit_calendar.php`, `tasks/calendar-kpi-details/details.test.php` (2).
Verification: scenario group 1 in the plan—new isolated PHP membership assertions and the two existing KPI regression suites. Include duplicates, months/quarters, past/future precedence, initial then closed, closed late and exclusions. Compare all legacy metrics; do not change expected values to hide a regression.
Depends on: none. Scope: small.

## Task 2: Complete four-card-to-panel flow
- [ ] Back up the template/CSS; compute the KPI summary once and feed both cards and details from it. Convert the shared four-card block to native links; validate category/page and preserve validated filter/workspace/list state.
- [ ] Render title/count/scope/range/Close, selected card, zero state and independent KPI pagination. Display 20 branch-period summaries/page, with all source records in native expandable sections; resolve visible assignment names through existing `pn`/`rn` behavior.
- [ ] Scope responsive styles to the shared cards/panel, preserve the 4/2/1 grid, wrap long values and avoid a wide duplicate Records table. Add patch sentinel and changed CSS asset version.

Acceptance: Calendar, Schedule Monitoring and Records use the same component; report workspace remains excluded. SW month scope, All years and company filtering match the cards. Schedule staff-list selection never silently changes the KPI scope. Each source record keeps its actual date/staff/submission/closure relationship. Existing list page and KPI page remain independent.
Files: `audit_calendar.php`, `assets/audit_calendar.css`, `tasks/calendar-kpi-details/details.test.php` (3).
Verification: scenario group 2—focused PHP scope/paging/URL assertions for >20 groups, final/invalid pages, zero counts, disjoint periods, All years, all existing filters and multiple company/staff/date records. Inspect escaped output and all nested source-record coverage.
Depends on: Task 1. Scope: medium.

## Task 3: Accessible navigation, security and scoped sweep
- [ ] Back up JS; add minimal page-wide focus handling for the known panel fragment and Close-to-card fragment outside Calendar-only initialization. Add JS asset version; ordinary page loads and unrelated fragments retain their focus.
- [ ] Add a dependency-free isolated DOM harness for panel heading/Close target focus across the three workspace cases; verify native links work without JS and no focus trap is introduced.
- [ ] Review fixed category/page validation, escaping, absence of daily private data/new actions and unchanged effective-role guards. Sweep `acal_kpis` callers, shared card instances and filter/focus hooks; fix only small approved equivalents, list larger auth/schema/data/payment/delete findings.

Acceptance: keyboard navigation, selected/expanded labels and visible focus are implemented; no AJAX/client-side regrouping/new endpoint or permission expansion. Panel/card counts derive from one in-request summary. No hidden full-dataset JSON or silent cap on nested member records.
Files: `assets/audit_calendar.js`, `tasks/calendar-kpi-details/details.test.cjs`, `audit_calendar.php` if the script-version bump is not already present (3).
Verification: scenario group 3—isolated JS harness plus PHP-template/security assertions, PHP lint, JS syntax and actual targeted diff/newline review. Browser/visual/device/real-role HTTP/DB/hosting tests remain unverified under current restrictions.
Depends on: Task 2. Scope: medium.

## Checkpoint before delivery
- [ ] All three scenario groups pass; syntax passes; scope/diff/newlines are reviewed. Repeat only a failing check after fixing its cause or when a new change justifies it.
- [ ] Confirm card total versus detail membership for all four categories; label synthetic evidence honestly. Any unresolved failure blocks a completion claim.
- [ ] Confirm exactly four runtime files are changed by this feature, with no unrelated edits included in its diff. Full-file delivery preserves the compatible pre-existing baseline; do not revert others' work.

## Task 4: Scoped package and shared handoff
- [ ] Build latest-task-only Desktop/Codex `PATCH_V2_<allocated>_Calendar_KPI_Details` folder and ZIP with forward-slash paths. Include exactly the four runtime files, Filipino README and manifest; tests/docs stay in the workspace/vault.
- [ ] Verify source/folder/archive hashes, before/dependency hashes, sentinel, changed asset versions and README file placement/prerequisites/no SQL/manual live verification/rollback. Hosting compatibility must be checked by the owner, not inferred from the overall V2.789 photo patch.
- [ ] Update feature spec/plan/checklist, vault task note, NEXT/INDEX and selected-note Graphify extraction/refresh/export with actual results. Report local package status separately from hosting/deployment; no automatic upload, commit or deletion.

Acceptance: complete uploadable package and documented baseline/backups/limits; latest actual application version changes only when an application patch actually exists. Honest concise handoff includes exact ZIP contents and unverified checks.
Files/responsibility: delivery artifacts and shared documentation only; no additional runtime source paths. Documentation backups retained before updates.
Verification: compare exact archive entries and file hashes; verify README prerequisites/sentinel/version details; inspect shared checkpoint and graph receipt. Package/static checks are not a fourth behavior scenario group.
Depends on: Tasks 1–3 and checkpoint. Scope: delivery/docs.

## Verification commands (after implementation, not run for this checklist)
```powershell
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-details/details.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-tc-kpis/kpis.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-cadence/cadence.test.php
node tasks/calendar-kpi-details/details.test.cjs
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_calendar.php
node --check assets/audit_calendar.js
git diff --stat -- audit_calendar.php helpers/audit_calendar.php assets/audit_calendar.css assets/audit_calendar.js
```

## Current gate and status
John approved the plan on 6 November 2026. This checklist is for review only; implementation not started. Latest actual recorded patch remains V2.789 local/Desktop packaged, hosting unknown. No new app package, runtime tests, browser run, DB/schema/data/permission/payment change, commit or deployment. Next: approve this checklist and explicitly authorize implementation (for example, "approved tasks, go patch").
