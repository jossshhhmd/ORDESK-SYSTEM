# Draft spec: Audit Calendar phone layout follow-up

Status: APPROVED by John, 5 November 2026, including global mobile sidebar scope and the future mobile/desktop UI requirement. Technical plan requires separate review.

## Objective and assumptions

- Fix the Audit Calendar month view shown in John’s phone screenshot: seven narrow columns currently break activity labels into unreadable fragments.
- This is the existing web application. Retain the previously approved full-month view on phones, with every date visible and access to the complete activities for each date.
- Across the application on phones, show the current page content first and keep shared navigation collapsed behind a clearly labelled Menu button. Opening Menu reveals the existing sidebar for the effective user; closing it returns to the same page and context. Preserve each role's existing menu entries and server access rules.
- For future authorized UI/UX work, consider and check mobile as well as desktop; this is a standing design requirement, not authorization to redesign every existing page in this patch.
- John requests advanced, polished UI/UX: clear hierarchy, consistent spacing and typography, accessible touch and keyboard controls, and a cohesive mobile/desktop experience within existing ORDESK styling.
- Local V2.779 already proposes compact counts and a day drawer; the screenshot alone does not establish which version or assets are installed on the phone. Hosting and cache state are unknown.

## Success criteria

- On a phone, the full month fits without horizontal page scrolling, clipped controls, overlapping content, or fragmented activity labels. Each populated date clearly indicates activity and opens its complete, readable list; empty dates remain visible.
- Month navigation and the day details work on touch and keyboard, with understandable accessible names and visible focus. Busy days do not silently lose activities.
- On application pages using the shared sidebar, the mobile sidebar does not occupy the initial screen for any role. Its Menu and Close controls are reachable, have accessible names and state, and support keyboard operation. Opening it makes permitted navigation readable; closing it restores access to the current page without losing context. Desktop navigation remains as before.
- Preserve desktop layout, existing Calendar views and filters, role restrictions and destination privacy. No database, permission or unrelated navigation changes.
- Confirm the actual installed asset version and prerequisite before treating a new package as the solution. John’s real phone acceptance remains necessary.

## Stack and structure

Existing PHP 8.2/MySQLi, vanilla JavaScript and CSS. Relevant current sources: `audit_calendar.php`, `assets/audit_calendar.js`, `assets/audit_calendar.css`; shared sidebar sources and page integrations require inspection during planning. Existing spec `SPEC-audit-calendar-mobile.md` and focused checks in `tasks/calendar-mobile/` and `tasks/calendar-privacy/`. Exact implementation scope is for the subsequent approved plan.

## Commands and testing

- PHP syntax if changed: `C:\xampp\php\php.exe -l audit_calendar.php`.
- JavaScript syntax if changed: `node --check assets/audit_calendar.js`.
- Review scope: `git diff --stat -- audit_calendar.php assets/audit_calendar.js assets/audit_calendar.css` and inspect the diff.
- Use existing focused tests as applicable; at most three scenarios: empty/populated and busy phone month, navigation/day details and desktop regression, privacy/filter regression. Browser testing is prohibited by current project rules; static or synthetic checks cannot prove phone appearance.

## Code style and boundaries

Reuse current components and targeted edits, preserving existing line endings. Existing style example: `const pad = n => String(n).padStart(2, '0');`.
- Always: preserve accessibility, server authorization, validation, CSRF and escaping; back up changed files and follow the project patch/package workflow.
- Ask first: changes to data, schema, permissions, deployment, browser testing or expanded scope.
- Never: change privacy silently, deploy, commit, delete files or overwrite unrelated work.

## Open question

Actual shared-sidebar coverage and real-device appearance are not yet verified.
