# Technical plan: Branch Overview, unique branch list

Codex, 6 November 2026. FOR JOHN'S REVIEW / CLAUDE CODE HANDOFF.
Requirements accepted as planning basis; no runtime implementation or GO PATCH. Canonical spec: SPEC-calendar-branch-overview.md. John requests the chosen mockup's layout using actual existing ORDESK UI/UX, not a newly interpreted design. Next gate after plan approval: separate Tasks checklist for review, unless John explicitly authorizes bypassing that gate.

## 1. Baseline and authoritative visual contract

Latest recorded actual application patch: V2.794, Claude, local/Desktop packaged; live upload/version/hash not verified. Read current NEXT/checkpoint and exact sources before starting; preserve dirty working tree and choose the next unused patch number then. Do not assume V2.795 is reserved.

Visual priority:
1. Actual ORDESK source/components and John's original application screenshot determine branding, logo, sidebar order/width, red acting-as banner, notification control, typography, blue shades, spacing, borders and buttons.
2. Accepted mockup determines content hierarchy: compact filters, four compact cards, slim percentage summary, unique-branch table and per-row expandable history.
3. Generated images are illustrative only. Their invented logo, reordered sidebar, font differences, sample names/numbers and selected 2026 year are not requirements. Default remains All groups / All years / All periods from the spec.

Do not redraw the shell or replace it with static HTML, a new framework, global theme or copied image. Reuse sidebar.php and the existing page shell. Implement responsive behavior inside the new workspace only. No redesign elsewhere.

## 2. Exact source map / intended edit scope

| File | Planned responsibility |
|---|---|
| audit_calendar.php | New workspace=branches routing, normalized scope/query, All-years read path, group filter, compact header/filter/KPI/table/details, Records-only removal of old shared coverage/KPI/drilldown, sentinel/cache version. |
| helpers/audit_calendar.php | Separate read-only unique-branch projection and pagination, reusing existing canonical normalization, group, visit validity, period and report evidence. Preserve existing shared KPI function semantics. |
| sidebar.php | Add Branch Overview between Schedule Monitoring and Records, using same coordinator/menu predicates and active-state conventions. Do not reorder other navigation. |
| tools/calendar-kpi-ui/input.css | Minimal new rules scoped to the new Branch Overview root; reuse actual shell tokens and controls. No global preflight/theme change. |
| assets/audit_calendar_kpi_ui.css | Compile existing authored stylesheet; include changed full asset in upload. |
| assets/audit_calendar.js | Conditional only if source inspection proves existing handlers interfere or focus needs a small hook. Prefer native details and server GET navigation, requiring no new JS. |
| tasks/calendar-branch-overview/ | Later scoped aggregation/template checks, checklist, local evidence and packaging manifest. Not hosting files. |

Verified: assets/audit_calendar_kpi_ui.js does not exist; do not create one on the basis of the initial spec typo. Existing Alpine bundle is assets/calendar_kpi_alpine.min.js. Existing build writes both compiled CSS and that bundle: compare bundle bytes after build and omit unchanged output from ZIP. Existing tools/calendar-kpi-ui/package.json build script is node build.cjs.

Read-only dependencies to inspect as needed: helpers/audit_branch_catalog.php for identity/group metadata; helpers/audit_field_operations.php and helpers/access.php for actual effective-user gates; assets/audit_calendar.css for house styles. Schema/auth/catalog policy changes are outside this patch.

## 3. Backend flow and counting contract

Normalize/allowlist workspace before selecting years and data. Current audit_calendar.php selects All years only for Records before workspace normalization, and its workspace allowlist lacks branches; both paths must reach the new page without changing existing workspace defaults.

Use a separate acal_-prefixed branch projection, not a global rewrite of acal_tc_summary or acal_tc_detail_page. Existing period aggregates remain providers for nested history and legacy workspaces. All totals, list categories and row details must derive from the same authorized branch projection.

Processing order:
- Enforce current module/coordinator/effective-user access before loading team data. Current non-coordinators are restricted to view=mine; no new access grant implied. Same predicate must control new sidebar item and direct URL. Avoid introducing an AJAX endpoint; if necessary later, enforce the same authorization there.
- Read eligible roster and team visit/report evidence through existing read-only loaders. Use a complete year scope for eligibility even when display is a month/quarter. Reuse authoritative metadata, never infer group from a UI label or assign ambiguous IDs.
- Select eligible obligations by group/year/period, then collapse them by verified canonical branch identity across periods/years. If the same code has conflicting identities/groups, disclose unresolved data rather than merging silently.
- Distinct completed inventory start dates per branch = Team Visits; continuous range once; duplicate same-date rows/different auditors once; future or incomplete/invalid ranges excluded under existing helper rules. Reuse existing source/date validation, do not count attendance.
- Unique Total = target branches; Visited = branches with >=1 eligible completed visit; Remaining = Total minus Visited; Repeat-visited = branches with >=2 distinct visit dates. Team visits are separate and never added to branch totals.
- Percentage = Visited / Total, labeled 'Branches visited at least once'. Zero eligible targets => 'No target branches', not a misleading 100%. Unknown/incomplete source => Unavailable.
- Nested Inventory Progress = completed eligible monthly Ocampos / quarterly SW obligations, with an explicit selected-scope denominator. Never hardcode 12 or 4 for a partial-year/multi-year selection. A branch can be visited once yet have outstanding obligations.
- Report progress uses existing linked initial/final evidence, represented per obligation or explicit count; do not collapse mixed history into a global Closed badge.
- Search filters visible rows only; group/time scope changes totals. KPI category filters rows only. Preserve current selection through URLs and pagination; reset page when filters change. Apply search/category before slicing 20 branches/page; stable branch-code ordering.

### Roster evidence / material risk

acal_tc_roster currently derives targets from imported schedule rows by branch/year and ACTIVE/CLOSED/NOT OPEN status; it starts from first represented period. This can fill missing schedule periods for known branches, but cannot discover a branch absent from imports or prove opening/closing dates. The previous V2.794 decision was no new table/SQL; it does not prove catalog completeness for the new overall-list promise.

Claude must reconcile the available read-only target source with eligible branch/Stock Control metadata. Do not silently switch to every catalog code, alter first-period/closure policy, or backfill data. If completeness cannot be verified without a policy/schema/data change, surface the exact blocker; the page may display verified evidence with honest Unavailable overall counts, but must not be called complete acceptance. Do not fabricate targets or conceal this risk to match sample data.

## 4. Frontend contract

Use new workspace=branches inside the existing Audit Calendar shell. Sidebar and any in-page workspace selector must agree; preserve legacy coverage->report alias. The page is a branch list, not Dashboard work; no new chart/export feature.

Order:
1. Existing-style page heading Branch Overview and short scope subtitle.
2. Compact Group All/SW/Ocampos, Year including All years, Period and branch-code/name search; existing Apply/Reset controls. For SW, month selection maps to its quarter once; Ocampos stays monthly. All group scope explicitly describes this mapping. Changing groups resets incompatible period selections. Reject malformed array/scalar inputs safely; do not inherit hidden auditor/status filters from Records links.
3. Four compact cards Total / Visited / Remaining / Repeat-visited; cards are accessible links to this same list. Small number typography consistent with actual ORDESK, not oversized count hero.
4. Slim progress bar with accessible values, text percentage, unique numerator/denominator, and separate team visit total.
5. Unique branch list: Branch Code, Branch Name/Company, Group, Latest Visit, Team Visits, Inventory Progress, compact Report Progress, Details. Mockup two omitted report columns do not remove the report requirement; allow two-line progress text and flexible Name column. Avoid cramped columns and routine horizontal scroll at supported desktop widths. Phone uses labeled stacked rows with the same data.
6. Only selected branch expands; native details/summary is preferred, keyboard-operable with visible focus. History includes period, dates, linked initial/final statuses and source provenance. No global Expand page/Collapse page controls or automatically opened giant branch-card stack.
7. Result count 'Showing X–Y of N branches' and pagination, 20 unique branches/page. Empty/search-no-match, unknown roster and no-target states differ clearly.

Links must preserve allowlisted scope; escape output with acal_h and prepared-query parameters if new queries are unavoidable. GET-only page has no writes; existing POST validation/CSRF/manage gates remain intact. Do not add a new role permission or widen module visibility.

## 5. Move out of Records / regression reach

Existing coverage/KPI/detail block renders for every non-report workspace. Gate it out of Records and new branches workspace; keep Calendar/Schedule Monitoring behavior intact. New branch page gets its own unique-branch block.

Records retains its inventory/report table, filters, actions and personal Recorded visits. Current personal count display is embedded in the old KPI detail rendering, so extract/reuse that display in its corresponding Records context before removing the block; do not accidentally delete the only entry point to personal counts. Keep 16px/600 personal value styling and personal identity scope. If restoring those personal details requires a larger unapproved Records redesign, report it before extending scope.

New workspace must not fall through to the dashboard/report or calendar rendering/export paths. Check empty-year rendering and $hasData so unscheduled targets and source failures can be shown. Native disclosure avoids relying on the current Alpine script condition tied to $tcPage; if Alpine is needed, explicitly wire only this page rather than leaving nonfunctional controls.

Fix sweep once: workspace allowlists/defaults, All-year/year labels, filter/reset/query builders, sidebar active state, coverage/KPI inclusion, 20-item pagination units, focus targets, asset version/sentinel, no-data and asset-load conditions. Fix only small related omissions. List schema, auth policy, destructive/data operations and unrelated findings without editing them.

## 6. Verification (three scenario groups, no browser)

1. Unique count/date evidence: 7 targets/6 visited/one revisit => Total7, Visited6, Remaining1, Repeat1, team7, 85.71%; all visited with revisit => 7/7 and team8. Include same-day duplicate auditors, multi-day range, future/invalid dates and cross-year deduplication; reconcile cards/list/details.
2. Group/time/roster: SW monthly selections deduplicate the quarter; Ocampos monthly progress; All years, partial scope, unscheduled known target, wholly absent/incomplete roster, inactive/unknown identity; zero versus Unavailable; search/category/pagination preserve stable totals and selection.
3. Render/access/regressions: authorized coordinator and acting-as versus denied non-coordinator/direct URL; Records personal-count/actions retained; legacy workspaces unchanged; template structure/mobile labels/native focus contracts and no-data states. Static/template checks cannot prove visual equivalence or HTTP authorization behavior.

Implementation commands after authorization:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l sidebar.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-coverage-repeat-visits/coverage.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-details/details.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-branch-visits/visits.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
npm.cmd --prefix tools/calendar-kpi-ui run build
git diff --stat -- audit_calendar.php helpers/audit_calendar.php sidebar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css assets/audit_calendar.js
```
Add the new scoped aggregation/template test command when the separately reviewed checklist defines its actual filename. Run node --check if any JS changes. Review every changed hunk/newline and existing test failure rather than weakening old assertions. Update only intentionally changed template/version contracts. No browser testing authorized in this request; actual desktop/phone visual acceptance is an explicit owner check. Real DB tests only if separately available/authorized, read-only and labeled honestly.

## 7. Claude continuation and delivery

Claude uses its own instructions plus shared canonical spec/plan/checkpoint, never Codex private config/memory. This document is the technical plan, not a task checklist or GO PATCH. Get John's plan approval, then prepare the separate scoped checklist for review; implement only when authorized.

Before implementation: recheck actual patch baseline and current source, target-source feasibility, exact scope and backups. Back up every changed file under _codex_backups/<patch>_<date>/. Targeted edits only, preserve per-file line endings. No commit/deploy/deletion/schema/data/permission/payment changes.

Expected hosting package: audit_calendar.php, helpers/audit_calendar.php, sidebar.php, assets/audit_calendar_kpi_ui.css; assets/audit_calendar.js only if actually changed. Full files, latest-task-only Desktop folder and forward-slash ZIP, Filipino README, exact dependency/before/after hashes, cache bump and sentinel, no-SQL declaration, manual backup/upload/verification instructions. Include no unchanged Alpine bundle or unrelated existing modifications. Final package depends on exact changed-file inspection, not this predicted list.

Update shared vault/checkpoint/index with actual author/version, approval status, checks/limitations and local-versus-live evidence. Perform genuine scoped Graphify note extraction/refresh/export per project rules; stale/pending is not success. At planning time the graph remains stale/pending; no runtime tests, browser, DB or deployment was performed.
