# Technical plan: Records personal branch visit counts

6 November 2026 — Codex. SPEC-calendar-branch-visit-counts.md approved by John.
Status: APPROVED and IMPLEMENTED LOCAL as V2.792, 6 November 2026. Checklist approved and completed; hosting unverified.
Scoped location preserves the unrelated existing tasks/plan.md.

## Goal and scope
Add immediately readable personal recorded-visit counts to the existing Records branch-card panel. Primary count follows the card period, secondary count provides month/quarter context, then latest date and a native date disclosure. Keep branch coverage KPIs and report states unchanged.
Apply this first scope only to workspace=records; the shared panel in Calendar and Schedule Monitoring retains its existing behavior. No new screen, write action, endpoint, SQL migration or permission change.

## Verified source evidence
- audit_calendar.php loads helpers/audit_field_operations.php and gates dashboard access through af_coordinator(). Non-coordinator Audit users currently use view=mine. This plan does not grant Records access to additional roles.
- audit_calendar.php loads $allRows by schedule_year, applies status/auditor/month filters and uses acal_tc_summary(acal_kpi_rows(...)); acal_tc_detail_page then limits to 20 groups. Counting only $g['rows'] would undercount when these filters hide personal inventory rows.
- helpers/audit_calendar.php::acal_tc_summary treats a passed inventory end date as visited and groups by imported cadence. Personal counts need actual inventory start-date periods without changing this shared KPI helper.
- helpers/audit_field_operations.php::af_identity resolves the session's effective user through an active Directory/account link and exact Employee Code. Reuse it; client staff/auditors filters are not personal identity.
- helpers/audit_personnel.php::aper_query supports prepared reads. Existing assignment kind physical identifies physical staff; reporting-only must not qualify.
- tools/calendar-kpi-ui/input.css is the authored scoped style source; build.cjs creates assets/audit_calendar_kpi_ui.css and rewrites the pinned Alpine asset. Existing Alpine handlers expand/collapse details.tc-inventory; extend the selector only if the new disclosure uses a separate class.

## Backend design
1. Resolve af_identity($conn) once only when a Records KPI panel is open. A null result or read exception gives personal counts Unavailable; retain the existing team panel. Do not change af_identity or any access guard.
2. Derive allowed branch codes and month/quarter date windows from the server-generated visible card groups. Monthly cards need their containing quarter for the secondary total. Limit the source read to these at-most-20 visible groups, but count all matching rows before any source-row paging or status selection.
3. Add a prepared read helper in helpers/audit_calendar.php. Fetch only required inventory id, normalized branch, start/end dates and eligibility data for those branch/date windows and the resolved physical employee id. Parameterize employee, branch variants and date bounds; no HTTP-supplied identifiers. Use the established branch normalization and explicitly check normalized membership after reading. Preserve branch inactive exclusions. Do not filter by current status, company, inventory type, imported schedule_year or another auditor selection: those filters choose displayed branch cards, while the personal count describes the whole labelled period. State that scope in the UI.
4. Use an assignment EXISTS/subquery rather than a join that multiplies inventory rows. Include a bounded ambiguity check for nonblank legacy physical_by rows without physical links in the relevant branch/period: mark affected period totals Unavailable rather than silently matching names or presenting a complete zero. Do not expose those legacy names in the visit disclosure.
5. Add one pure aggregation helper accepting candidate rows, verified employee identity and a captured today value. Validate dates with existing date helpers, reject reversed ranges, require end < today, allocate by start date and deduplicate by normalized branch/start date. Retain unique contributing inventory ids per visit. Do not infer attendance or expand each day of a range. Last recorded visit is the latest eligible start in the card's primary period.
6. Return explicit available/unavailable state, period totals, latest date and deduplicated dates/source ids. Unavailability must never look like zero. No per-card SQL loop and no full dataset embedded in HTML/JSON. Read failures get a generic UI explanation and existing server logging practice, without SQL/private error details.

The read follows actual date windows across imported years so mismatched imported period labels cannot silently change totals. Wide All-years pages remain bounded by visible cards; if query volume proves excessive, stop and report an indexing/schema proposal separately.

## Frontend design contract
Reference: John's accepted screenshot plus the existing V2.791 scoped branch-card tokens and native inventory details. This is an addition to that design, not a redesign.

    ANGO   SW   2026 Q4
    Recorded visits: 3 in Q4 2026
    November 2026: 1 visit
    Last recorded visit: Nov 4, 2026
    View visit dates

- Tailwind: reuse the existing tw: prefix for compact flex/grid, wrapping and responsive alignment.
- daisyUI: reuse the scoped kpi-card/kpi-badge/kpi-btn treatment and existing semantic colour tokens. Keep count prominent without badge clutter or oversized spacing.
- Alpine.js: retain existing panel x-data and bulk controls; include visit disclosures in Expand page/Collapse page. No additional state store, request or library. Native details/summary remains usable with JS disabled.
- Frontend UI Engineering skill: use the current hierarchy, spacing scale and ORDESK blue; explicit text states, 44px disclosure targets, visible keyboard focus, appropriate headings and escaped source text. Do not depend on colour or hover.
- Monthly cards lead with month and show containing-quarter total. Quarterly cards show the current month only when it belongs to the card period; otherwise show all three months, including zero months, as a short labelled breakdown.
- Add a compact scope note: Your physical inventory dates for the labelled period; independent of card status filters. Also retain: Based on past inventory schedules; not attendance confirmation.
- Native visit disclosure shows date, optional end-date range and source record ids. Deduplicated dates may reference multiple records. Keep existing full inventory records and report statuses in their current separate disclosure. Do not create links to records absent an existing authorized route.
- At 320px, lines and source ids wrap; at wider sizes retain the existing two-column overview where it fits. No fixed minimum width that forces horizontal scrolling. Preserve existing focus/navigation and bulk control behavior.
- Missing identity/source: Recorded visits: Unavailable with a short reason. Complete zero: 0 recorded visits and No recorded visit; omit a redundant empty date disclosure. Server-rendered panel needs no loading spinner or skeleton.
- Coordinator without a personal identity sees Unavailable / Personal account link required; no My visits claim or substituted team count. Acting-as uses the effective user, never the original admin.

## Exact proposed files and sweep
Expected three runtime upload files and one local build-source edit:
- helpers/audit_calendar.php — new read-only source helper and pure personal aggregation, separate from existing KPI logic.
- audit_calendar.php — Records-only orchestration, scoped count/disclosure markup, bulk selector, CSS version bump and patch sentinel.
- assets/audit_calendar_kpi_ui.css — rebuilt compiled CSS.
- tools/calendar-kpi-ui/input.css — authored styles; local build source, not a hosting upload file.

Local checks/support:
- tasks/calendar-branch-visits/visits.test.php — new focused pure aggregation/prepared-read contract tests with synthetic inputs or a small DB stub; no real DB writes.
- tasks/calendar-kpi-ui/ui.test.php and ui.test.cjs — adapt existing rendered-panel fixtures/contracts to the new state and bulk selector; retain prior assertions.
- SPEC-calendar-branch-visit-counts.md, this plan, later scoped todo.md and vault plan/checkpoint notes — approval/delivery evidence.

Sweep once: all acal_tc_summary/acal_tc_detail_page callers, details.tc-inventory handlers, scoped card styles/build source, PHP template fixtures, asset references, normalization/physical-link reads. Fix only small directly related issues. List unrelated auth/schema/data/deletion issues without edits. assets/audit_calendar.js, global CSS, Alpine build asset/license and lockfile should remain byte-identical unless a verified dependency requires a revised plan.

## Order and verification gates
Source read and identity -> pure aggregation -> Records-only markup/style and bulk selector -> focused checks -> backup/hash package and handoff. Main agent handles this bounded work; no delegation requested.
Before patch: read each target, preserve actual line endings, back up existing targets under _codex_backups/<approved-version>_<date> and record before hashes. Existing working-tree edits belong to prior tasks and must not be reverted.

At most three scenario groups, once:
1. Counts: same date/multiple companies/record ids, repeated dates and a continuous multi-day visit; source ids retained once, old KPIs unchanged.
2. Periods and scope: month/quarter/year boundaries, historical/current month display, import-year mismatch, ongoing/future/invalid/reversed dates, filter/page independence and complete zero.
3. Identity and rendering: physical versus reporting/other staff, effective acting user, ambiguous legacy assignment, missing identity/query failure, escaping and native details/bulk/focus compatibility. Include existing cadence/detail regressions under this group without adding a browser matrix.

Planned commands after implementation, from project root:

```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l tasks/calendar-branch-visits/visits.test.php
node tools/calendar-kpi-ui/build.cjs
& 'C:\xampp\php\php.exe' tasks/calendar-branch-visits/visits.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-details/details.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-ui/ui.test.php
node --check tasks/calendar-kpi-ui/ui.test.cjs
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check -- audit_calendar.php helpers/audit_calendar.php tools/calendar-kpi-ui/input.css
git diff --stat -- audit_calendar.php helpers/audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
```

Build before final rendered/style checks; compare unchanged Alpine asset hash after build. No npm install/new dependency is planned. Syntax-check any additional changed JS; no reason to edit application JS currently identified.
No browser tests under project rules. Breakpoint, keyboard, screen-reader, DevTools/axe, real DB, HTTP and hosting acceptance therefore remain explicitly unverified; static markup/CSS evidence is not visual proof.

## Delivery, risks and approval
Assign a free patch version at implementation time; do not reserve one now. Expect three runtime upload files plus Filipino README/manifest, latest-task-only Desktop folder and forward-slash ZIP, prerequisite V2.791-compatible exact before/dependency hashes. No SQL. Stop on owner baseline mismatch; no automatic deployment/commit/deletion.
Risks: imported schedules are not attendance evidence; historical unlinked physical assignments may produce Unavailable; personal counts can differ from team Visited; current access guards mean some Audit users cannot open Records. These are explicit limits, not authorization to change identity or permissions.
After authorized work, update shared checkpoint/index and selected-note semantic extraction, scoped Graphify refresh/export, preserving latest actual app/live evidence.
Completed locally as V2.792 after checklist approval and GO PATCH. Next: owner baseline comparison, backups/manual upload and visual/live-data acceptance. No deployment by Codex.

## Completion evidence
V2.792 (6 Nov 2026, Codex): IMPLEMENTED LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. John approved spec, plan, checklist and GO PATCH for readable Records personal recorded visits using Frontend UI Engineering plus existing Tailwind/daisyUI/Alpine. Visible month/quarter count, latest start date and native visit-date/source-id disclosure; one start date/continuous range once, effective physical auditor only. Prepared bounded source independent of card filters/import labels; ambiguous history/missing identity/read failure yields Unavailable. Three runtime files; no SQL/data/permission/payment changes. 43 personal assertions, 169 cadence/detail assertions, 3 rendered panel groups, 21 focus cases, CSS/bulk/syntax/diff/newline/dependency and ZIP checks PASS. Initial lazy normalizer dependency fixed and failed checks rerun PASS. Browser/phone/keyboard/screen-reader/axe/HTTP/real DB/query performance/hosting/restore unverified. Desktop/Codex/PATCH_V2_792_Records_Branch_Visits folder/ZIP; exact local V2.791 before baseline verified, hosting hashes unknown. Next: owner hash comparison/backup/manual upload/visual and live-data acceptance.
