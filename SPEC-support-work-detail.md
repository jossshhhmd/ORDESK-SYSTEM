# Spec: support-work-detail
Status: DRAFT (9 Nov 2026, Claude). Inherits Shared sections from CAPABILITY-MAP-support-ui-upgrade.md. Fixes F3, F9.

## Objective
Clicking a work item shows its details right where you are, with progress you can read in two seconds.

## Scope
1. Work detail opens in the ui-kit drawer from calendar cells, day list and Gantt bars/list (no scroll to page bottom). Without JS: existing `#work-detail` section.
2. **Stage stepper**: linked ticket stage counts shown as a horizontal segmented bar + legend (real counts only, no invented percentages).
3. **Release evidence timeline**: Local prepared -> Owner-reported uploaded -> Live accepted as 3-step stepper; unknown steps shown as "Unknown" (grey), never as done.
4. **Public updates timeline**: vertical timeline with icon per event type, blocker/next step highlighted; existing 15-per-page pagination kept (in-place).
5. Owner sees "Edit / update work" button in drawer header; non-owners never see it.
6. "Your accessible tickets" chips link to ticket detail (existing access check unchanged).

## Files (expected)
`support_calendar.php`, `assets/support_calendar.js`, `assets/support_calendar.css`.

## Success criteria
- Fixture: stepper segment counts equal helper progress counts; empty -> "No linked tickets"; evidence unknown -> "Unknown" text present, no done class.
- Non-owner render has no edit link; owner render has it.
- Drawer content and no-JS section are produced by the same PHP fragment (assert identical text).
- Escaping test with `<script>` in title/note/update text.

## Out of scope
New evidence types; editing inside the drawer.
