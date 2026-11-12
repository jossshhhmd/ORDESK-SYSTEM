# Draft spec: My Schedule mobile calendar readability

Status: Approved by John, 5 November 2026: use the recommended numeric badge. Technical plan and implementation remain pending.

## Objective and assumptions

Make the Audit Field / My Schedule month calendar comfortable to scan on a phone. The screenshot shows activity labels breaking across lines and tall, crowded day cells. Assume the user wants the existing seven-day month grid, activity counts and complete day details retained. The screenshot does not establish the installed patch, asset version or cache state.

## Success criteria

- On narrow phones the full month fits without horizontal page scrolling, truncated dates, overlapping controls or words split inside cells. Populated dates show the numeric activity count in a compact, understandable badge; a short legend explains the count. Empty dates remain visible and distinct.
- The selected date is visually clear; selecting a populated date displays its complete inventory assignments and daily activities in a readable day panel. Counts include both types and do not silently omit busy-day items. The panel identifies the date in a human-readable format.
- Previous/Next and day selection remain usable with touch and keyboard, with visible focus and an accessible date and full activity count for screen readers. Avoid relying on color alone for selection.
- Preserve desktop calendar behavior, month navigation, existing information, privacy and effective-user access. No data, schema, permission or server workflow changes.
- Before packaging, compare the installed baseline and asset versions where evidence is available; do not infer deployment from the screenshot. Owner phone acceptance is needed to establish the actual visual result.

## Stack and structure

Existing PHP/MySQLi, vanilla JavaScript and CSS. Relevant sources: `assets/audit_field_operations.js` (monthView and day selection), `assets/audit_field_operations.css` (calendar/mobile rules), `helpers/audit_field_view.php` and `audit_calendar.php` (view and asset loading). Existing related spec: `SPEC-audit-calendar-mobile-followup.md`; local V2.780 is packaged and hosting state is unverified. Exact files and dependencies require the later plan.

## Commands and checks

- JavaScript syntax if changed: `node --check assets/audit_field_operations.js`.
- PHP syntax if changed: `C:\xampp\php\php.exe -l audit_calendar.php` and/or `C:\xampp\php\php.exe -l helpers\audit_field_view.php`.
- Review changed files with `git diff --stat -- <files>` and `git diff -- <files>`; use existing focused checks where relevant.
- At most three focused scenarios: empty/populated/busy month; date selection and complete details including mixed activities; desktop and accessible-label regression. Browser testing is prohibited by current project rules; synthetic/static checks cannot establish real phone appearance.

## Style and boundaries

Reuse existing calendar components and targeted edits, preserving line endings. Existing style example: `const dayButton=event.target.closest('[data-af-day]');`.

- Always: preserve escaping, accessibility, authorization and existing behavior; back up changed files and follow patch/package requirements.
- Ask first: data, schema, permission, deployment, browser testing or expanded scope.
- Never: deploy, commit, delete files or overwrite unrelated work.

## Decision

John approved a compact numeric badge with a small legend. It shows the count immediately while keeping the month grid readable.
