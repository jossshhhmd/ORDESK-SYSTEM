# Spec: support-editor-ux
Status: DRAFT (9 Nov 2026, Claude). Inherits Shared sections from CAPABILITY-MAP-support-ui-upgrade.md. Fixes F6, F7. Owner-only screen.

## Objective
The owner can create/update calendar work fast without scrolling through 15 fields or losing edits.

## Scope
1. **Action-first**: action chosen as segmented buttons (Save allocation / Progress update / Release evidence / Correct note / Cancel). Only that action's fields show (others hidden, not removed, so server validation and no-JS still get the full form).
2. **Sections**: Basics (title, type, department, dates, publication, stage) - Public update - Private reason - Linked tickets; collapsible with completion dots.
3. **Live preview card** updates as you type (client side). The server Preview -> Confirm two-step stays mandatory (no weakening).
4. **Inline ticket search**: search box filters tickets in place by fetching the existing editor page fragment (no reload, form state kept); selected tickets shown as removable chips that write to the existing `request_ids[]`.
5. Date range: start/end inputs linked (end >= start hint); overlap warning shown from server result as before.
6. Unsaved-change guard, CSRF, expected_version, submission_token unchanged.

## Files (expected)
`support_calendar.php`, `assets/support_calendar.js`, `assets/support_calendar.css`.

## Success criteria
- Fixture: posting the full form with hidden-action fields still saves exactly as today (existing assertions stay green).
- Node: field-visibility map per action; chip add/remove keeps `request_ids[]` in sync; preview text escapes HTML.
- Ticket search fragment returns only owner-visible tickets (existing picker query).
- Draft edits survive a ticket search (assert no navigation; form values unchanged).

## Out of scope
Changing the actions themselves, permissions, history rules.
