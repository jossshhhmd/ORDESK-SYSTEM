# Technical plan: KPI coverage, team repeat visits and UI/UX

Codex, 6 November 2026. FOR JOHN'S REVIEW. Computation spec approved; UI/UX redesign requested afterward and proposed here. Planning only: no runtime patch, implementation checklist, deployment or Claude launch. John will give the approved handoff to Claude Code.

Canonical requirement: SPEC-calendar-kpi-coverage-repeat-visits.md. Preserve earlier task history. Latest recorded actual app is V2.793 local/Desktop packaged; exact hosting baseline and branch roster remain unverified. Recheck current vault and working files before patching, especially after provider switch; do not assume this plan reserves V2.794.

## Goal / scope
Coverage measures unique target branch-period obligations. Visit frequency counts distinct completed team visit dates separately. Include targets without schedule rows. Ocampos plus respective Stock Control monthly; SW plus respective Stock Control quarterly. Redesign the shared coverage/KPI/detail presentation, keeping the existing four card functions, personal Records count and server permissions.

## Verified source / key risk
- audit_calendar.php:513-514 currently builds acal_tc_summary(acal_kpi_rows($allRows, $f)) and passes that summary into acal_kpis(). Same summary feeds card details and pagination.
- helpers/audit_calendar.php:acal_tc_summary() only creates obligations represented by rows. acal_kpi_rows() currently applies status/auditor/text predicates before grouping; these can erase targets if reused blindly.
- acal_recorded_visits() counts personal physical assignments by distinct branch/start date with end before today. It must remain personal; reuse its verified date rules, not its identity restriction for team totals.
- abc_load_branch_catalog() is a mapping/filter catalog, NOT a verified active historical target roster: master discovery selects code/name/group/area but no active/effective-date columns; user branches deliberately include inactive accounts, and historical Audit sources expand codes. Do not treat every catalog entry as a live target.
- acd_entry_catalog() provides group/company/area from a 2026 directory and includes H.O. departments such as ACCTG/ADMIN/AUDIT. It is not sufficient authority for all eligible historical inventory targets.

## Frontend / backend and exact planned files
| File | Responsibility |
|---|---|
| helpers/audit_calendar.php | Read-only target-source adapter, pure target-period aggregation, bounded team evidence and missing-row details; preserve legacy slot metrics and report evidence rules. |
| audit_calendar.php | Authorized input/scope wiring; shared redesigned coverage header, four cards, team frequency and branch disclosures; Unavailable states, sentinel and asset version. |
| tools/calendar-kpi-ui/input.css | Authored responsive styling scoped to coverage/KPI/detail wrappers; existing project design tokens/components. |
| assets/audit_calendar_kpi_ui.css | Rebuilt hosting CSS using installed toolchain; no unrelated stylesheet changes. |
| tasks/calendar-kpi-coverage-repeat-visits/coverage.test.php | Proposed pure assertions grouped into the three approved scenarios, plus unknown-target and scope variants within those groups. |
| tasks/calendar-kpi-ui/ui.test.cjs | Adapt existing template/compiled-style contracts for new hierarchy, team/personal labels, states and version. |
| tasks/calendar-kpi-details/details.test.php | Update only summary/detail assumptions changed by missing-row targets; preserve source provenance and paging assertions. |
| tasks/calendar-kpi-cadence/cadence.test.php; tasks/calendar-tc-kpis/kpis.test.php; tasks/calendar-branch-visits/visits.test.php | Reuse as regressions; adapt affected assertions only when approved semantics require it, keeping legacy/personal invariants. |
| helpers/audit_branch_catalog.php; helpers/charges_entry_catalog.php | Read-only mapping dependencies. No shared ownership/master behavior edit. |
Expected upload scope: two PHP files + compiled KPI CSS. Existing assets/audit_calendar.js is inspection-only: retain link/focus and native disclosure/bulk handlers; if a verified selector dependency requires a small edit, identify it before expanding upload scope. No new runtime file, endpoint, package, schema or dependency planned.

## 1. Establish the authoritative target roster before changing the formula
Inspect the actual available branch master and inventory roster read-only, including active/inactive rules, respective Stock Control, area/company/group, start/end effective dates and historical period membership. Record chosen source and precedence with evidence. Catalog aliases/group mapping can normalize a confirmed target, but cannot prove eligibility by themselves.

Required adapter output: authorized target entries with normalized code, group, company/area and eligible periods plus provenance; an explicit availability/completeness result separate from an empty valid roster. Do not require a new abstraction layer or schema. Read once per request, bounded by selected years/periods and existing authorized branch scope; prepared queries for values, allowlisted/discovered identifiers, no sync/setup/write helpers. Preserve read failures instead of treating failed catalog reads as empty success.

If no authoritative current/historical target source exists, report this exact blocker to John. A metadata/catalog-only fallback cannot produce a trustworthy denominator. Show coverage Unavailable with a reason; retain independently valid evidence information. Do not invent historical activation dates, use schedule-only denominator, hardcode seven, or change schema/data without separate approval. This discovery gate is a prerequisite to verified coverage implementation/acceptance, not a reason to fabricate numbers.

## 2. Separate target scope, evidence scope and display filters
- Construct targets from the authorized roster for selected branch/group/area/company and required periods. Preserve the existing monthly/quarterly intersection behavior, including explicit disjoint selection and Records All years. Never map an empty intersection to All.
- For each selected month include Ocampos monthly obligations; for SW include each intersected quarter once. All-year scope expands ONLY roster-eligible periods, not twelve/four for every code in a broad catalog.
- Status, report state and free text may narrow displayed records/details but cannot shrink the headline target denominator. Keep coverage header clearly labelled as target-scope coverage; disclose when row filters affect the visible list rather than coverage. Keep detail totals and pagination explicitly tied to their advertised scope.
- An auditor filter must not infer assigned targets from visited rows. Use verified assignment/authorization data where available. If the selected auditor's target scope cannot be established, show its coverage Unavailable; do not silently clear the filter or show team-wide coverage labelled personal. Team evidence stays within the effective user's authorized scope, and applicable auditor selection matches physical visitor evidence, not a reporting-only assignment.
- Preserve non-coordinator access restrictions. Missing schedule targets appear only where the current role is already authorized to view those branches. Do not add Records/team access to My Schedule-only users.

## 3. One shared server computation
Build a complete in-memory target-obligation map keyed group|normalized branch|year|month-or-quarter, with empty source rows allowed. Merge eligible source evidence; no synthetic DB records. Keep separate input for legacy row-based slot metrics so charts/lists/reports are not rewritten accidentally.

Coverage: any completed qualifying visit => visited once. No visit => remaining; valid future/in-progress inventory => planned, otherwise not yet scheduled. Keep Visited + Remaining = Target and Remaining = Planned + Not yet scheduled. Coverage = 100 * Visited / Target with normal display rounding; zero target N/A, unresolved/partial roster Unavailable. Never display a precise percentage from an incomplete denominator.

Team frequency: distinct normalized branch/start dates, valid end >= start and end strictly before server today. One continuous range once; duplicate records or several physical auditors on one start date once. Count visits from authorized physical-inventory evidence, not report-only staff. Keep IDs/dates for disclosure and bounded server reads; avoid per-card/per-branch queries. A source failure is Unavailable, not zero.

Use actual start date for visit period. Before attaching visit evidence to an obligation, detect disagreement with stored schedule period/year; disclose unresolved conflicts without silently moving data. Do not allow the same conflicting evidence to make one period covered while its frequency appears in another. Preserve initial/final report evidence against their existing scheduled obligation identity and disclose any resulting reconciliation issue. No inventory, branch or identity write is part of this patch.

Per obligation: total visits n; repeat visits max(n-1,0); x2 means two total, one repeat. Sum coverage obligations and visits across selected periods; percentage is weighted by summed targets. Report submitted/closed counts remain independent and deduplicated per obligation, with unchanged valid evidence/late semantics. Update the existing shared summary/detail contract once; preserve compatibility for existing consumers and null-vs-zero states explicitly.

## 4. UI/UX design contract - proposed for approval
Use the installed Tailwind/daisyUI/Alpine stack and existing ORDESK panel language. Current screen source is the design reference; no external visual/browser inspection performed. This is a focused redesign of the shared coverage/KPI strip and details on Calendar, Schedule Monitoring and Records. Keep the Dashboard/report workspace, other screens, charts and Download Report unchanged; if exported surfaces consume these changed metrics, identify that dependency and include consistency before completion rather than silently diverging.

Desktop hierarchy:
```text
Inventory coverage                  October 2026
Ocampos: Monthly | SW: Quarterly (Q4)
100%   7 of 7 target branch-periods visited
[coverage progress]                 Remaining 0
Team visits 8   |   Repeat visits 1

[Visited 7] [Remaining 0] [Initial reports ...] [Closed reports ...]

Branch details
OBIC   Ocampos / October 2026   [Visited] [Team visits x2]
2 total visits | 1 repeat      [View dates and source records]
My recorded visits: ...        (Records only, distinct personal label)
```
Values above are the approved example, not live totals. In a mixed group/multi-period selection label units as branch-periods, show cadence clearly and keep team totals separate from coverage percentage. Preserve four interactive card categories; no fifth card/chart framework. Coverage header is the focal summary, secondary frequency totals are compact text/chips. Source counts must not be labelled visit counts.

Branch detail redesign: code/name and cycle first; concise coverage status and team xN badge; team date/source disclosure underneath. No-row target says Not yet scheduled / No schedule record, with no invented ID/date/action. No report/source submission control for an absent row. Retain existing source expanders, bulk expand/collapse, 20-group pagination and filter-preserving links. Personal Recorded visits remains clearly separate and uses its existing 16px/600 sizing; do not restore the oversized value John already rejected.

Responsive rules: coverage header stacks on narrow screens; four cards reflow to 2 columns then 1 when labels cannot fit. Branch details are cards rather than a wide table; long branch names and date/source labels wrap naturally. No routine horizontal scrolling, clipped badges, huge numbers or essential tooltip-only text. Use consistent spacing and readable muted text.

Accessibility/states: real links/buttons and native details/summary, visible focus, minimum 44px touch controls, labelled progress with textual numerator/denominator, adequate contrast, status words/icons alongside color, aria-expanded and existing focus return preserved. Distinguish complete, incomplete, zero targets, no results, source error and unknown roster. Unavailable must not render as 0/0 or an empty green progress bar. Server-rendered content remains usable without Alpine; no new animations required.

Period picker: reuse existing approved controls and persistence; do not add a second competing picker. Explain that SW uses its full quarter when a month intersects it. No new chart types or general dashboard refactor.

## 5. Sweep / risks / boundaries
Inspect all callers of acal_tc_summary/acal_kpis/acal_tc_detail_page and source payload rendering; check empty rows, null totals, query/anchor persistence, count labels, overflow, badge wrapping, touch/focus and source-vs-visit labels across all three shared workspaces. Fix small direct counterparts only. Leave broader ownership/permission changes, legacy catalog default-SW behavior, schema/data repair and export/dashboard redesign listed as outside scope.

Main risks: incomplete historical roster; H.O./closed branches accidentally counted; status/auditor filters shrinking target scope; dates landing in a different cadence period; team/personal confusion; missing-row detail rendering assuming a source ID; unrelated working-tree changes; unknown hosting baseline. No code correction may silently resolve these by changing stored data or authorization.

## 6. Verification (implementation stage; maximum three scenario groups once)
1. Ocampos seven targets all visited + OBIC another date/different auditor: 7/7, 100%, eight team visits, one repeat, x2. Include duplicate/same-day/continuous-range variants and unchanged personal/report regressions.
2. Ocampos one target without schedule and OBIC revisit among six visited: 6/7, 85.71%, remaining one unscheduled; seven team visits. Include target-preserving display filters, no-source card safety and Unavailable roster/source variants.
3. SW October+November revisit in Q4: one covered obligation, x2; Q1/new year distinct. Include weighted multi-period totals, scoped rendered desktop/mobile template contracts, focus/labels and zero-target states.

Commands after implementation, adapted only to actual changed files:
```powershell
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-kpi-coverage-repeat-visits/coverage.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-cadence/cadence.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-tc-kpis/kpis.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-details/details.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-branch-visits/visits.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
node tasks/calendar-kpi-details/details.test.cjs
git diff --stat -- helpers/audit_calendar.php audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
```
Verify the installed CSS build command from tools/calendar-kpi-ui/package.json before rebuilding; no dependency install/upgrade. Run node --check for JS only if changed. Read the complete scoped diff and inspect original newlines. Browser/device testing remains prohibited unless John explicitly requests it; static/template checks are not visual acceptance. Real DB/hosting target reconciliation and actual desktop/mobile design acceptance remain owner checks.

## 7. Claude handoff / delivery
After John approves this plan, Claude reads its own instructions plus the canonical approved spec, this plan and current vault checkpoint; it must not read Codex private settings/memory. Create the separate scoped implementation checklist for John's review under the established gate unless John explicitly authorizes proceeding through that gate. Do not interpret this Codex planning request as GO PATCH.

Before patch: verify current files/version/working tree, establish target-source authority, back up exact touched files and retain other work. Select next unused version after current checkpoint verification. Package only actual changed runtime files in a new Desktop folder and forward-slash ZIP with Filipino README, exact prerequisites, before/after hashes, no SQL declaration, sentinel/cache verification and manual upload steps. No deploy/commit/delete. Update shared notes/checkpoint and perform truthful scoped Graphify extraction/refresh/export.

No runtime or UI implementation, test execution, browser/DB/live inspection or new upload package was performed while writing this plan. Next action: John reviews the technical plan and UI contract, then hands the approved scope to Claude Code.
