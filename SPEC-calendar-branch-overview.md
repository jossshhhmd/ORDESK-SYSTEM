# Spec: Audit Calendar Branch Overview

Status: ACCEPTED AS BASIS FOR TECHNICAL PLAN by John, 6 November 2026. John requested a Claude Code handoff plan after reviewing mockups. No implementation approval. Visual requirement: preserve actual ORDESK styling exactly; generated images convey content layout only and contain inaccurate branding/navigation details.

## Assumptions surfaced before drafting
1. New Branch Overview submenu under Audit Calendar, separate from Records.
2. One canonical branch = one row and one unit in branch KPIs, even across multiple months, quarters or years.
3. All / SW / Ocampos filter includes the respective eligible Stock Control targets. Existing access scope remains authoritative.
4. Monthly Ocampos and quarterly SW obligations remain visible inside branch history, rather than duplicating top-level rows.
5. Proposed migration removes the coverage/KPI/drilldown block from Records; Records retains inventory/report records and personal Recorded visits. Other workspaces are outside this move.

## Objective
Provide an overall branch directory with inventory and report progress. The screenshot shows V2.794 coverage above the existing branch-period details: 254 means visited branch-periods, not 254 unique branches. Moving that layout alone would preserve the mismatch. This feature changes the new page's aggregation unit to unique branches and separates it from Records.

## Baseline and evidence
- NEXT records V2.794 by Claude, local/Desktop packaged, not deployed; screenshot's hosting version is unverified.
- audit_calendar.php: coverage labels explicitly say target branch-periods; detail rows and pagination also use branch-periods.
- helpers/audit_calendar.php: acal_tc_summary and acal_tc_roster supply current period metrics. Existing roster infers eligibility from imported ACTIVE/CLOSED/NOT OPEN rows; earliest scheduled period is not proof of opening date, and wholly absent branches cannot be recovered from schedule rows alone.
- sidebar.php: Audit Calendar contains Dashboard, Schedule Monitoring, Records and Calendar for coordinator access; other Audit access follows separate routing.
- Current working tree contains prior changes; future implementation must preserve them and verify exact baseline before backup/patch.

## User experience / success criteria
- Sidebar: Audit Calendar > Branch Overview, with correct active state. Direct URL and AJAX must enforce existing effective-user scope, including acting-as. No new role grants.
- Page order: title, compact filters, four branch KPIs, readable paginated branch table. No automatically opened large card stack.
- Filters: Group All/SW/Ocampos; year All years or a selected year; applicable month/quarter; branch code/name search. Default All groups, All years, All periods. Label the selection prominently. Preserve filters through pagination, KPI drilldown and returning from branch details.
- Default list contains every authorized eligible branch in the selected scope, including targets without schedule rows. Deduplicate by verified canonical identity; never merge ambiguous codes or silently assign unknown groups. Show unresolved counts separately.
- Table: Branch Code, Branch Name/Company, Group, Latest Visit, Team Visits, Inventory Progress, Report Progress, Details. Sort by branch code initially; 20 unique branches per page. Desktop stays readable without routine horizontal scrolling; phone uses a deliberate stacked layout and accessible disclosure controls.
- Details expand only for the chosen branch: Ocampos month or SW quarter, inventory dates, visit count, initial/final report evidence and source provenance. No invented schedule/source IDs for unscheduled targets.

## Counting contract (proposed)
- Total branches = distinct eligible authorized branches matching group/time scope. Search narrows the list, not the KPI denominator; label filtered results separately.
- Four cards: Total Branches, Visited Branches, Remaining Branches, Repeat-visited Branches. Clicking a card filters the same unique-branch list; it does not alter the KPI denominator.
- Visited = branch with at least one eligible completed team inventory visit in the selected scope. Remaining = total minus visited. Repeat-visited = branch with at least two distinct completed visit start dates in scope; subset of Visited, never added to the denominator. Team Visits is a separate frequency value.
- Preserve existing completed-range/date validation and same-day deduplication across auditors. A continuous multi-day inventory counts once. Counts describe recorded inventory schedules, not attendance.
- All years: a branch visited in several years still counts once. A revisit in another period can qualify as repeat-visited within the selected overall scope; details show the exact dates and periods.
- Overall visited percentage = visited unique branches / total unique branches. Label it 'Branches visited at least once'; it does not certify every monthly/quarterly obligation was completed.
- Inventory Progress in each row separately shows completed/eligible monthly or quarterly obligations. Initial/final report progress remains evidence-based inside the row/details; do not reduce mixed period statuses to a misleading single Closed badge.
- Example: seven targets, all visited, one branch visited twice => 7 total, 7 visited, 0 remaining, 1 repeat-visited; 8 team visits. Six visited with a revisit => 7 total, 6 visited, 1 remaining, 1 repeat-visited; 85.71%.
- Failure/ambiguous roster or identity => Unavailable with reason, never zero or a guessed complete denominator. Roster completeness must be established before claiming an overall list of all targets. No schema/data repair is authorized by this spec.

## Scope / boundaries
- Always: reuse current helpers and installed Tailwind/daisyUI/Alpine where suitable; prepared queries, allowlisted filters, escaped output, server authorization, keyboard/focus labels, backups, targeted edits preserving existing newline style, source diff and scoped package checks.
- Proposed move: remove coverage header, four shared KPI cards and associated drilldown from Records only once Branch Overview is available; retain records, personal visits and existing actions. Do not silently change Calendar/Schedule Monitoring calculations in this feature.
- Ask first: permission expansion, schema/data migration, dependencies, roster policy changes or wider dashboard redesign. If a verified complete roster requires any of these, stop and present the blocker.
- Never: deploy, commit, delete files, alter payments or expose branches outside current authorized scope. No new export/chart feature requested. This is a branch list, not a Dashboard redesign.

## Tech stack / project structure
Existing PHP/mysqli application; audit_calendar.php owns workspace routing/rendering, helpers/audit_calendar.php owns existing aggregation, sidebar.php owns navigation, assets/audit_calendar_kpi_ui.css and tools/calendar-kpi-ui/input.css own existing compiled/authored UI styles. Existing interactions are in assets/audit_calendar.js and assets/calendar_kpi_alpine.min.js. Correction from source inspection: assets/audit_calendar_kpi_ui.js does not exist. Scoped future checks belong under tasks/calendar-branch-overview/. Exact implementation scope is in tasks/calendar-branch-overview/plan.md.

## Code style
Reuse existing acal_ names, array shapes and escaping, for example:
```php
<span><?php echo acal_h($branch['branch_code']); ?></span>
```
Do not invent fallback identity mappings or rewrite entire source files. Preserve existing newline conventions per file.

## Commands (after authorized implementation)
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l sidebar.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-coverage-repeat-visits/coverage.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-details/details.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-branch-visits/visits.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --stat -- audit_calendar.php helpers/audit_calendar.php sidebar.php assets/audit_calendar_kpi_ui.css tools/calendar-kpi-ui/input.css
```
Run node --check against each actually changed JS file. Read tools/calendar-kpi-ui/package.json for the exact existing CSS build command before selecting it. No test/build was run during specification.

## Testing strategy: maximum three scenario groups
1. Unique counting: seven targets, repeat/different-auditor/same-day/continuous-range cases; one row across years; KPI/detail reconciliation.
2. Scope/filtering: SW quarterly versus Ocampos monthly, unscheduled targets, inactive/unknown/missing roster, search/card/pagination persistence and honest Unavailable states.
3. Access/migration: effective-user direct URL/AJAX limits and acting-as, Records actions/personal visits preserved, other workspaces unchanged; rendered template/focus/mobile structure checks. Browser/device/live testing only if separately requested.

## Open decisions for John
Approve the proposed four unique-branch cards and at-least-once meaning; monthly/quarterly completion remains separate row detail. Approve moving the Records coverage/KPI block into the new sidebar page while leaving other workspaces alone. Confirm new page name Branch Overview and proposed All years default.

## Gate
Stop after Specify. John reviews this spec; approval permits a technical Plan in a later turn, then a separately reviewed Tasks checklist, then implementation. No runtime patch, upload package, database inspection or deployment in this turn.
