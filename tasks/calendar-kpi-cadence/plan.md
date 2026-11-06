# Plan: Accurate Calendar KPIs by company/group cadence
Codex, 6 November 2026. SPEC APPROVED; TECHNICAL PLAN FOR REVIEW. No runtime patch, hosting read or data change.
Spec: `SPEC-calendar-kpi-cadence.md`; vault `plans/audit-calendar-kpi-cadence-spec.md`.
Evidence: vault `plans/audit-calendar-kpi-cadence-reconciliation.md`; `.work/calendar_kpi_cadence_spec/RECONCILIATION.md` and source/summary JSON.

## Goal and scope
Correct ONLY the existing four shared KPI cards in Calendar, Schedule Monitoring and Records. All companies/subsidiaries and branches use Ocampos monthly or SW quarterly, including respective Stock Control. Retain layout, four labels, colors, current staff access and legacy slot metrics.
Hosting is the actual system: `https://ordesk.ocamposfinejewellery.com/audit_calendar.php`. Local data is a separate diagnostic source, never hosting acceptance. Latest actual local patch stays V2.786; installed hosting hashes/version remain unknown. V2.785's broader Calendar edit plan remains incomplete.
This scoped plan does not overwrite root `tasks/plan.md`, `tasks/todo.md` (different unfinished work), or `tasks/calendar-tc-kpis/plan.md` (V2.786 historical record). New execution checklist `tasks/calendar-kpi-cadence/todo.md` is deferred until this plan is reviewed, per SDD phase gates.

## Dependency order and review checkpoints
Approved spec -> exact source/baseline + data/mapping ledger -> pure cadence computation and fixture -> shared-page integration -> static/package checks -> owner manual upload and hosting reconciliation/acceptance.
Hosting-export acquisition can proceed independently of isolated development; final hosting claims depend on it. Source reconciliation may flag mapping decisions before coding; unresolved cases must not become guessed counts. Main agent handles this scope, no child agents or automatic relay.
Checkpoint A: review metadata resolution and source exceptions before implementing their policy. Checkpoint B: cadence fixture + shared-card scope pass before packaging. Checkpoint C: actual hosting rows/event evidence reconciled before calling live computation accurate.

## Exact source findings
- `helpers/audit_calendar.php:1136`, `acal_kpis($rows, $today = null)`: legacy slot counters and tc_* globally distinct-branch counters share one helper. New work replaces only tc_* branch-only logic; preserve every legacy key/value.
- `audit_calendar.php:505-512`: loads selected year(s), filters rows, calls helper; same strip at 600-610. Progress/rails/charts and export depend on current slot filtering.
- `acal_apply_filters()` at 1091 is also used by XLSX export (page 219). A global change would affect other consumers; plan a KPI-only period scope, not a blanket filter rewrite.
- `acal_effective_months()` computes intersection of month and quarter selections. Its empty result must be distinguished from no period filter; explicit disjoint selections cannot become All.
- `acal_load_rows()` already supplies initial-submission fallback and enriched active/personnel/status fields; reuse it, do not infer report submission from closure.
- Existing group/branch helpers: `abc_load_branch_catalog()`, `abc_normalize_branch_code()`, operational/master ownership precedence in `abc_finalize_catalog()`, and `acd_entry_catalog()` for entry metadata including Stock Control split. `acm_normalize_company()` supplies established spelling aliases only.

## Files and frontend/backend split
| File | Planned responsibility |
|---|---|
| `helpers/audit_calendar.php` | Pure metadata/obligation resolution, KPI-only cadence scope and tc_* aggregation; backward-callable helper with unchanged legacy slot outputs. No schema/import/write path. |
| `audit_calendar.php` | Resolve mapping once per request, pass authorized KPI context and selected periods, retain four-card markup; minimally clarify cadence/exclusion supporting text and update sentinel. |
| `tasks/calendar-kpi-cadence/cadence.test.php` | Planned deterministic pure-PHP fixture with legacy comparator, mapping, aggregation, filter and evidence cases. |
| `tasks/calendar-kpi-cadence/scope.test.php` | Planned source/synthetic-template scope check for three workspaces and untouched legacy consumers/security boundaries. |
| `tasks/calendar-tc-kpis/kpis.test.php` | Inspect; revise obsolete branch-only tc_* expectations only if retained as an active regression command. Preserve its legacy assertions; never leave knowingly failing active tests. |
| `helpers/audit_branch_catalog.php`, `helpers/charges_entry_catalog.php`, `helpers/charges_monitoring.php` | Read-only reuse/dependency sources; do not edit company ownership, masters or Charges transactions. Verify installed hashes if new includes are required. |
| `assets/audit_calendar.js`, `.css`, export/import helpers | Inspection only. No JS, CSS, XLSX exporter/importer rewrite planned. |
Expected application package: two PHP runtime files only. Final manifest follows actual authorized changes; tests/docs are not hosting runtime uploads. A new runtime file/dependency or scope expansion must be explained before expanding this plan.

## Technical design for review
### 1. Metadata resolution, no fixed company list
Load existing catalog metadata once into a request-scoped map outside the row loop; keep the pure aggregation free of DB access. No schema setup or mutating synchronization helper may run as part of mapping resolution.
Use existing operational/master authority via abc_* first, then explicit compatible entry metadata (including SM-OCAMPOS/SM-SW), then a single exact Charges-history group where no stronger source exists. Multiple unresolved/conflicting groups are review cases, not a default SW classification. Source_sheet MONTHLY/QUARTERLY alone is not group authority: current local inventory sheets conflict with the requested cadence.
Normalize aliases using established helpers only. Retain company/group context in identity; do not equate ARTCHIC OPC to INC or change SMLU ownership silently. Resolve stable company identity from available approved master evidence; unresolved true ownership conflicts must be mapped or have an explicitly accepted exclusion before final accuracy acceptance. Raw display values remain unchanged.
Do not confuse SW retail branch SMOC (ORVIETO/NORTH in inspected local Charges history) with Stock Control SM-OCAMPOS. Treat historical branch aliases only through established normalization, never fuzzy matching.

### 2. KPI-only period scope
Preserve existing `$rows = acal_apply_filters($allRows, $f)` for inventory list, slot metrics, progress, rails, chart/export consumers. Build the KPI candidate set from the same selected-year `$allRows`, same effective-user authorization and same inactive/company/area/type/status/auditor/text predicates, with ONLY period selection deferred to the obligation scope helper.
Compute requested effective months from explicit selected months/quarters, distinguishing All, empty selection as currently defined by UI, and disjoint month/quarter intersection. A disjoint explicit intersection returns zero KPI obligations.
Ocampos obligation intersects only its scheduled month. SW obligation intersects any selected month in its scheduled quarter; include that quarter's candidate evidence once even when several selected months hit it. Example: selecting February includes SW Q1 evidence dated in January, because the counting unit is the quarter; Ocampos February does not inherit January evidence. This is a plan-level filter decision for review.
Apply every nonperiod predicate before obligation aggregation, preserving current filtered-input semantics. No auditor broadening, status relaxation, inactive-row reinstatement or unrelated list/export filter change. No new period picker or changes to Calendar's visible month controls.

### 3. Stable obligation identity and aggregation
Identity: resolved company/group + normalized branch + schedule_year + month (Ocampos) or quarter (SW). Validate year/month/quarter with no zero/invalid synthetic bucket. Prefer valid stored scheduled fields; use actual inventory dates only as visit evidence, not silent period reassignment. Date/scheduled-period conflicts are disclosed for reconciliation.
Source has 13 monthless rows: do not fabricate their periods. Monthly month=0 unresolved; quarterly month=0 with valid stored quarter can be represented. Do not expand absent branch months/quarters or create missing SM-SW schedules.
Within one obligation OR valid flags: visited if last inventory day strictly before the injected server-local today; otherwise planned if any valid end day is today/future, otherwise unscheduled. Today/multi-day inventory is not yet visited; passed evidence takes precedence only within that same obligation.
Initial = actual `report_submitted_at` or existing load fallback, even after close. Final = actual `closed_report_date`; late subtotal once per obligation. No inference of initial/visit from close alone. Events can come from different selected duplicate rows of the same obligation, as already approved coverage semantics.
Keep tc_* key names for template consumers. Replace old global branch-only tc_* algorithm once; do not leave a competing live calculation. Preserve the existing one-/two-argument `acal_kpis()` call contract using optional trailing KPI context (resolved map, candidates, period scope); old legacy slot values remain identical for the supplied `$rows`. Missing essential metadata produces disclosed tc exclusion, not guessed totals. Fixture callers provide explicit metadata.
Keep exclusions separate from Remaining; identity/period failures are not evidence of an unscheduled valid obligation. Reconcile `Visited + Remaining = eligible`, `Remaining = Planned + Not scheduled`. Report excluded row/identity reasons without leaking private daily reasons or personnel data.

### 4. Shared rendering
Keep the exact four cards, classes, order, colors and responsive CSS. Compute once before pagination and staff display subpanels. Equal KPI inputs agree across Calendar/Schedule Monitoring/Records; Records All years keeps years separate. Dashboard/report workspace retains legacy behavior.
Use existing escaped footnote/disclosure area and concise support text to explain monthly Ocampos/quarterly SW and any exclusions. Change the late footnote's misleading globally unique-branch wording if needed; no additional card, chart, filter or redesign. New HTML patch sentinel identifies the authorized patch. No asset ?v bump unless an asset actually changes.

## Implementation work packages after plan review (not started)
1. Freeze exact application/dependency hashes and line endings; back up each planned runtime file under `_codex_backups/<assigned-patch>_<date>/`. Prepare a mapping/period exception ledger using existing read-only evidence. Acceptance: recoverable baseline, resolved policy, local vs hosting explicitly separated. Dependencies: approved plan; scope 2 runtime sources plus metadata references, no mutation.
2. Implement one full cadence slice: pure helper + explicit metadata fixture + page integration in the existing strip. Acceptance: monthly/quarterly identity, duplicates, dates and all four flags correct; old slot counters equal baseline; same scope across three workspaces. Dependencies: package 1; scope helper/page plus focused fixture (three files).
3. Complete scope/error disclosure and focused regression/sweep. Acceptance: quarter/month overlap and disjoint filters, unresolved metadata and legacy consumers handled without auth/data changes; tests retained with correct tc_* expectations. Dependencies: package 2; scope <=5 files, counting/scope fixtures and any affected old test.
4. Review targeted diff and deliver the authorized patch, with actual hosting reconciliation tracked independently until complete. Acceptance: lint/static/tests and backup/package checks pass; final counts backed by matching hosting evidence, or explicitly pending. Dependencies: package 3; no automatic upload/SQL/commit.
No Phase 3 execution todo checklist is created or marked complete now. Plan review comes first; then record the discrete execution checklist at this scoped path before implementation.

## Source reconciliation and final accuracy gate
Use exact owner workbook SHA `2ed6b2111242203d8c5dd6c741b8e5ad2fda0be9a4d145d20b537009a5ab8bcd`, not an arbitrary similarly named file. Acquire owner-provided authenticated hosting Records 2026 export at the same selected scope; route found locally: `audit_calendar.php?action=export_xlsx&workspace=records&year=2026`. Installed hosting route/export fidelity still needs verification by the owner. No password requested.
Compare common inventory fields row by row as a multiset: branch/company/group/scheduled period, inventory start/end/text/status/type and close evidence. Classify exact match, spelling alias, ownership conflict, missing/extra source row, legitimate later system update, and missing/invalid period. Never erase reports or close dates to force equality.
Raw source: 742 inventory rows; parser 729; 35 inactive ->694 active versus hosting screenshot699. This is not proof of exactly five independent wrong records: detailed rows can differ on both sides. Resolve or explicitly accept each exclusion/difference.
Current XLSX export header has no initial-submission field and maps legacy undated quarterly Month cells to Qn. Export alone may not reproduce all metadata needed by the new key or initial KPI. Use existing authorized hosting report/event evidence in addition; if essential data is absent, document the exact gap and agree an authorized read-only method before adding a new export/endpoint. No new endpoint is pre-approved here.
Do not reuse local723-row diagnostics as hosting expected values or treat provisional265/41/91 source counts as accepted hosting targets. Match cutoff/date/filter semantics; subsequent valid hosting updates may change its result and must be explained, not overwritten.

## Verification: three groups, once per changed revision
1. Deterministic pure-PHP cadence/legacy fixture: all mapped groups including Stock Control and multiple companies, same-period duplicates/staff, different periods/years, monthless quarterly vs invalid monthly, cutoff/multi-day/CHECK, real initial/final evidence and unknown/conflicting metadata. Assert legacy equality, four flags and conservation; include the Ocampos Jan+Feb=2 and SW Jan+Feb=1 examples.
2. Scope/source fixture: same inputs across three workspaces before pagination; quarter intersections, disjoint selection, auditor/status/company filter retention; no daily activities or broader access; unchanged raw-row list/export/report consumers. Reconcile exact Excel + available hosting evidence with independent source counts and issue ledger. This group can remain hosting-pending without falsely failing completed isolated assertions.
3. Static/delivery: PHP syntax, changed JS only if any, targeted diff/stat/line endings/security review, same-pattern grep, noncumulative ZIP paths/hash/CRC, prerequisite hashes, sentinel/README/rollback. No browser automation, live DB writes or restore/deploy test.
Planned commands, from project root:
```powershell
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l tasks/calendar-kpi-cadence/cadence.test.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-kpi-cadence/cadence.test.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-kpi-cadence/scope.test.php
git diff --stat
git diff --check
rg -n 'acal_kpis\(|tc_visited|tc_remaining|tc_submitted|tc_closed|acal_apply_filters\(' audit_calendar.php helpers assets tasks/calendar-tc-kpis tasks/calendar-kpi-cadence -g '*.php' -g '*.js'
```
No application build; no test fixture is created/run in this planning turn. Owner may later perform at most three live acceptance groups after manual deployment, preserving deployment control.

## Risks, boundaries and rollback
| Risk | Mitigation |
|---|---|
| Company-only classification misgroups shared 2LOG or SMOC | Authoritative branch metadata, exact Stock Control keys, explicit conflict ledger; no guessed group |
| Monthly/year filtering reintroduces global deduplication or loses Q-only rows | Separate KPI obligation scope; selected-quarter intersection, year in key, disjoint-selection fixture |
| Fix changes charts/rails/export or other tasks | Preserve legacy rows/counters; target tc_* path; inspect consumers and narrow diff |
| Excel/import/source conflicts mistaken for arithmetic error | Separate read-only reconciliation; no backfill, remap, reimport, undo, status repair or stored-period rewrite |
| UI hides errors behind apparently valid totals | Existing-footnote exclusions + unresolved reason ledger; no final acceptance until resolved/approved |
| Hosting baseline differs from local or included catalog dependencies | Exact owner before/dependency hash verification, file backup, no deployment assumption |
Always preserve effective-role guards (including acting-as), own-staff routing, CSRF/validation/escaping/prepared-query conventions. No permission/auth rules, payments, deletion, schema/data writes, new dependency, commit or deployment authorized.
Future delivery: new noncumulative Desktop PATCH_V2_xxx folder + forward-slash ZIP, only actual changed runtime files + Filipino README/manifest; no release number reserved. README names exact prerequisites and says no SQL if unchanged. Record hosting baseline/backup and owner View Source sentinel/Last Modified/hard refresh checks.
Rollback: owner restores actual before-files and matching references. No DB rollback because this patch plans no DB write. Data corrections, export extension or broader filter changes require separate scoped approval if later necessary.

## Review items and current status
Approve/revise the proposed KPI-only quarter-overlap scope, optional trailing helper context, metadata authority/conflict handling and package scope. Source ownership/period exceptions need evidence or accepted exclusion, not guesses.
Application code, CSS/JS, fixtures and data unchanged this turn; only spec/plan/checkpoint documents. No PHP/JS tests, browser, live/hosting comparison, package or deployment performed for this plan. Earlier read-only diagnostics remain accurately labeled in the evidence note.
Next: John reviews this technical plan. After approval, record the scoped task checklist, then implement only when the subsequent instruction authorizes it under the SDD workflow.
