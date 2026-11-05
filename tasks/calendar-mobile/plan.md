# Plan: Audit Calendar mobile UI

Status: Proposed for John’s review, 5 November 2026. Spec: `SPEC-audit-calendar-mobile.md` (approved). No runtime changes in this phase.

## Goal and design contract
Staff can see the whole month on a phone, navigate it and open every date’s activities. Keep the current ORDESK visual language, desktop layout, existing filters, detail drawer and V2.778 privacy. Month is the initial phone view; user can still choose Week, Agenda or Year. The phone month is a seven-column date grid sized to the screen, with readable dates and non-color-only activity counts/indicators; selecting a date opens the existing complete detail drawer. Do not try to squeeze full staff names into seven narrow phone columns. Keep empty months visible and give an understandable empty state. Phone controls wrap and rail panels follow the calendar; all functions remain accessible.

## Evidence and dependencies
- `assets/audit_calendar.js:128` defaults to Agenda under 700px. `monthView` at 177 creates dates, up to three chips and a more count; `render` at 278 can substitute an empty view. Reuse `openDay` and existing date delegation after inspecting keyboard and focus paths before edits.
- `assets/audit_calendar.css:368` has a seven-column grid, but 371 enforces a 700px minimum inside the scroll container. Existing Week and rail breakpoints need cascade review; CSS rules below earlier container rules can override them.
- `audit_calendar.php:600` owns toolbar, calendar, rail and drawer; assets currently use `?v=2.778`. Only alter markup/version/sentinel if necessary; check shared sidebar and filters for actual scoped overflow before proposing changes there.
- V2.778 is local/package only, based on V2.777-compatible runtime; real hosting baseline is unverified. Preserve pre-existing working-tree edits; verify exact baseline before a later package. No backend, SQL, data, permissions, deployment or dependencies are planned.

## Order
1. Read exact callers, date/drawer handlers, sidebar and affected CSS cascade; back up candidate runtime files before authorized edits. Define focused behavioral RED tests, including empty month, busy date and privacy, using the existing Node harness where practical.
2. Make the smallest complete mobile Month slice: default Month on initial phone load, all dates shown including empty month, accessible date activation/count and existing full day details. Keep desktop card rendering and V2.778 privacy. Test RED to GREEN.
3. Adjust phone/tablet toolbar, view selector, rail and drawer within this page for wrapping, readable text, touch and keyboard; preserve Week/Agenda/Year and filters. Inspect and fix only small directly related instances of the same issue.
4. Run focused tests, syntax checks, scoped diff and five-axis review; use simplification only on changed code when behavior is preserved, with no unrelated refactor. If authorized later, visually verify real rendered widths and keyboard/focus; project instructions currently prohibit browser testing. Package only after implementation is authorized, per project backup/sentinel/version/README requirements.

## Verification and risks
Use no more than three focused scenarios: (1) 320/375/390px month, empty and busy dates and complete day detail; (2) 768px and desktop, navigation and all four views; (3) filter, role and privacy regression. TDD covers new behavior where feasible; run `node --check assets/audit_calendar.js`, `C:\xampp\php\php.exe -l audit_calendar.php` if touched, `node tasks/calendar-privacy/privacy.test.cjs`, and inspect changed diff. Verify actual test setup before execution. Static tests cannot prove visual layout, touch, screen-reader or live behavior. Runtime/browser and real-device testing remain pending separate authorization.

Risks: narrow seven-column cells cannot contain full event labels; use date counts and complete details, never hide entries silently. Existing nested interactive controls/focus and empty-month logic may require targeted correction. A shared sidebar change could affect other modules: inspect first and seek scope approval if needed. Existing privacy is display behavior, not a replacement for server authorization.

## Task list
See `tasks/calendar-mobile/todo.md`. Plan and tasks await John’s review; no implementation has been approved at this gate.
