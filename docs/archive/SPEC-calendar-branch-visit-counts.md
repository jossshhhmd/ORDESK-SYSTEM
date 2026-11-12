# Spec: Readable branch visit counts in Records

Status: APPROVED by John, 6 November 2026. Author: Codex.
Phase: Spec, plan and checklist approved; GO PATCH authorized. Implemented locally as V2.792 on 6 November 2026; hosting acceptance unverified.
UI instruction: John requests frontend-ui-engineering and all existing panel UI frameworks: Tailwind, daisyUI and Alpine.js. Reuse installed dependencies; no additional framework installation inferred.

## Approved assumptions
- This is the shared branch-card panel in Audit Calendar Records, shown in John's screenshot.
- John delegates the readable presentation recommendation to Codex.
- Default perspective is the effective Audit user's own physical inventory assignments, including Admin acting as that user. Reporting-only assignments are not personal branch visits.
- Counts initially describe recorded inventory visits using the existing past-schedule rule. They do not certify actual attendance. Confirmed field attendance is a separate possible requirement, not silently substituted.

## Objective
Let an auditor identify repeat visits to a branch without opening every inventory row. Make the number, applicable period and latest visit visible immediately on desktop and phone.

## Recommended presentation
English UI, consistent with the current page. Example numbers are illustrative:

    ANGO   SW   2026 Q4
    Recorded visits: 3 in Q4 2026
    November 2026: 1 visit
    Last recorded visit: Nov 4, 2026
    View visit dates

- For monthly branch cards, lead with the card's month; show its containing quarter second. For quarterly cards, lead with that quarter; show the current month only if it belongs to the card's quarter, otherwise show a compact month breakdown within that quarter.
- Use explicit month, quarter and year, including historical cards. Never label an old card's count as this month/quarter.
- Keep report statuses and inventory records available. A clearly labelled visit-date disclosure shows counted dates and their source inventory records; future schedules remain separate.
- On mobile, stack the count and date lines without horizontal scrolling. Meaning must remain readable without colour or hover.
- Explain inline beside the disclosure: Based on past inventory schedules; not attendance confirmation.

## Counting contract
- One visit = one distinct inventory start date for the same normalized branch and effective physical auditor. Multiple records/companies on that same date count once; preserve source references.
- A continuous multi-day inventory is one visit, dated by its start, and becomes eligible only after its end date passes, consistent with current Records eligibility. Do not count every day in its range.
- Allocate month/quarter by the actual inventory start date, not the imported period label. A cross-period visit belongs to its start period only.
- Use all authorized qualifying source rows for that branch/period before pagination. A status-card category or page limit must not reduce the personal total. Explain the personal count's scope separately from team branch coverage.
- Upcoming, ongoing, missing/invalid dates and reporting-only assignments do not count. A missing identity link or failed source yields Unavailable, not a guessed identity or false zero.
- A resolved user with complete source data and no qualifying visits sees 0 recorded visits / No recorded visit.
- Existing branch coverage KPI totals, grouping, permissions and report submission/closure definitions remain unchanged. Daily activities and field events are not merged into this inventory-based count.
- Coordinator-only views without an effective personal auditor must not claim My visits. Team counting is outside this first scope.

## Tech stack and source structure
Existing PHP/MySQLi application and scoped Tailwind/daisyUI/Alpine card UI from V2.791; reuse dependencies. No new library or SQL proposed.
- audit_calendar.php: shared Records branch card, source-date disclosure and effective-user context.
- helpers/audit_calendar.php: existing acal_tc_summary and branch-period aggregation; current visited rule uses end date before today.
- helpers/audit_field_operations.php: separate ARRIVED/COUNTING/COMPLETED activity evidence, inspected to distinguish schedule counts from attendance.
- assets/audit_calendar_kpi_ui.css and tools/calendar-kpi-ui/: existing scoped presentation/build sources; exact edit set reserved for the approved plan.
- tasks/calendar-kpi-details/ and tasks/calendar-kpi-cadence/: existing regression coverage to preserve.
- SPEC-calendar-branch-visit-counts.md: canonical spec; shared vault plans/audit-calendar-branch-visit-counts-spec.md mirrors it.

## Commands for a later authorized implementation
Syntax, from C:\xampp\htdocs\monitoring_system, only for files actually changed:

    & 'C:\xampp\php\php.exe' -l audit_calendar.php
    & 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
    node --check assets/audit_calendar.js
    git diff --stat -- audit_calendar.php helpers/audit_calendar.php assets/audit_calendar_kpi_ui.css

Exact new focused test/build commands belong in the technical plan after source inspection. No build is needed for this Markdown draft.

## Code style
Targeted edits; retain each file's actual line endings, existing helpers and escaped output. Example from the current card:

```php
<h3><?php echo acal_h($g['code']); ?></h3>
```

## Testing strategy and success criteria
At most three focused scenario groups in implementation, no browser testing:
1. Repeated dates/companies plus a multi-day inventory: count unique visits once; disclose all contributing source rows.
2. Month/quarter/year boundaries, historical cards, future/ongoing/invalid dates: correct explicit periods and exclusions; totals independent of pagination.
3. Own physical staff versus reporting-only/other staff, Admin acting as auditor, unavailable identity/source: preserve effective-user scope and distinguish unavailable from zero.
Success: each applicable card shows a primary count, secondary period context, latest qualifying date and inspectable dates. Existing branch KPIs/report statuses remain unchanged. Static rendering can verify markup; real desktop/phone appearance and hosting data remain owner acceptance items.

## Boundaries
- Always: source inspection, effective-user server scope, prepared reads, escaped output, backup before runtime edits, syntax checks, scoped sweep/diff review, required package and shared checkpoint.
- Ask first: approve this spec, then technical plan, then tasks; schema/data/permission changes, additional dependencies or confirmed-attendance scope.
- Never: infer attendance from elapsed schedules, broaden personal access, remap identities, modify records, deploy/commit/delete, or run browser tests without authorization.

## Approved review decision
John approved readable personal recorded-inventory visit counts as above and requested the technical plan. Confirmed physical attendance remains outside this contract; existing past inventory rows alone cannot prove that.

## Current evidence and next step
V2.792 (6 Nov 2026, Codex): IMPLEMENTED LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. John approved spec, plan, checklist and GO PATCH for readable Records personal recorded visits using Frontend UI Engineering plus existing Tailwind/daisyUI/Alpine. Visible month/quarter count, latest start date and native visit-date/source-id disclosure; one start date/continuous range once, effective physical auditor only. Prepared bounded source independent of card filters/import labels; ambiguous history/missing identity/read failure yields Unavailable. Three runtime files; no SQL/data/permission/payment changes. 43 personal assertions, 169 cadence/detail assertions, 3 rendered panel groups, 21 focus cases, CSS/bulk/syntax/diff/newline/dependency and ZIP checks PASS. Initial lazy normalizer dependency fixed and failed checks rerun PASS. Browser/phone/keyboard/screen-reader/axe/HTTP/real DB/query performance/hosting/restore unverified. Desktop/Codex/PATCH_V2_792_Records_Branch_Visits folder/ZIP; exact local V2.791 before baseline verified, hosting hashes unknown. Next: owner hash comparison/backup/manual upload/visual and live-data acceptance.
