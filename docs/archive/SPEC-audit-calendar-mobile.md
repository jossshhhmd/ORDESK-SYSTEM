# Draft spec: Audit Calendar responsive UI

Status: APPROVED by John, 5 November 2026. Approval covers this spec; the technical plan and application changes require the next workflow gates.

## Objective
Make the pictured Audit Calendar practical for staff on phones and adaptable across phone, tablet and desktop widths, retaining ORDESK styling. Staff can navigate dates, find their activities and open the existing details without cramped text or controls.

## Assumptions and open decisions
- This is the existing web application, not a native app. Scope is the pictured Calendar and the controls needed to use it; choose the most suitable responsive arrangement within that scope.
- John wants the user's entire calendar visible on phone. Show the full month and all dates, with a readable way to access every activity, including busy days; do not replace the full month with a selected-day-only list. Detailed visual arrangement remains for the later plan.
- Desktop layout and existing data, filters, access rules and V2.778 destination-display privacy remain intact. V2.778 is local/package only; hosting baseline is unverified.

## Success criteria
- At 320, 375/390 and 768 CSS pixels and desktop widths, navigation, filters, dates, activities, details and relevant actions remain readable, reachable and usable without page-level horizontal scrolling, clipping or overlapping. Long names and empty/busy days remain understandable.
- On phone the full month and all its dates remain visible together; all of the user's activities for the month can be reached without silently hiding entries. A date may expose its complete activities in an accessible detail area when entries cannot fit in the grid.
- Touch controls have accessible names, clear focus and adequate target size; keyboard access and visible selected/today states remain available. Content and status are not communicated by color alone.
- Month navigation, Today, Month/Week/Agenda/Year, existing filters and date/detail opening keep their intended behavior as the viewport changes. Existing role restrictions and privacy remain enforced as before.
- Existing desktop presentation is retained, with no unrelated redesign. Mobile content order makes the calendar and selected activity clear; secondary rail content remains accessible.
- At most three focused verification scenarios: phone with empty and populated days, tablet/desktop navigation and details, and privacy/filter regression. Actual browser or device testing requires separate authorization under current project rules; static checks alone do not establish visual acceptance.

## Stack and structure
Existing PHP 8.2/MySQLi with vanilla JavaScript and CSS. Candidate sources to inspect during planning: `audit_calendar.php`, `assets/audit_calendar.js`, `assets/audit_calendar.css`; shared navigation only if necessary and separately scoped. Existing test location: `tasks/calendar-privacy/`; this draft does not prescribe changes to tests or source files.

## Commands and verification
- PHP syntax, if changed: `C:\xampp\php\php.exe -l audit_calendar.php`
- JavaScript syntax, if changed: `node --check assets/audit_calendar.js`
- Review scope and line endings: `git diff --stat -- audit_calendar.php assets/audit_calendar.js assets/audit_calendar.css` and inspect the relevant diff.
- Run applicable existing focused privacy checks if touched: `node tasks/calendar-privacy/privacy.test.cjs` and `C:\xampp\php\php.exe tasks/calendar-privacy/count.test.php`.
- No build command or coverage target established for this scoped draft. Browser/device acceptance remains pending authorization and execution.

## Code style and boundaries
Follow existing targeted edits and CRLF where present; reuse existing ORDESK components and avoid new dependencies. Existing style example from `assets/audit_calendar.js`: `const pad = n => String(n).padStart(2, '0');`.
- Always: preserve accessibility, existing server-side authorization, validation, CSRF and escaping; inspect affected source and diff; back up before an approved patch; produce project-required latest-only package and honest checks.
- Ask first: scope expansion, schema/data/permission changes, dependencies, deployment and browser testing.
- Never: silently change privacy or role behavior, deploy, commit, delete files or overwrite unrelated work.

## Approval gate
John approved the spec and requested the technical plan. Review and approval of that plan precede task execution; no code patch is approved yet.
