# Spec: support-calendar-interact
Status: DRAFT (9 Nov 2026, Claude). Inherits Shared sections from CAPABILITY-MAP-support-ui-upgrade.md. Fixes findings F1, F2, F3, F4, F5, F8.

## Objective
Make the Support Calendar feel like a modern app calendar: see status at a glance, pick dates (including ranges) fast, and never lose your place.

## Scope
1. **Grid**: today marker ("Today" badge + ring); cells show colored stage chips (ui-kit map) with "+N more"; weekends lightly shaded; past days muted.
2. **Day panel in drawer**: clicking a day opens the selected-day list in the drawer (no jump to top). Without JS: current anchor/section behavior stays.
3. **Date range request**: drag across days, or click one then Shift+click another (keyboard: Shift+arrows) to select a range; a floating bar shows "Request schedule: 12-15 Nov" leading to existing intake with start/end (existing allowlisted return context and validation unchanged). Past dates not selectable for new requests (same rule as today).
4. **Keyboard**: arrow keys move day focus (roving tabindex), Enter opens day, PageUp/PageDown = prev/next month, T = today, N = new request, Esc closes drawer. Shortcuts disabled while typing in inputs. A "Keyboard shortcuts" help button lists them.
5. **Filter chip bar** (always visible, replaces hidden `<details>`): Department = dropdown from distinct published departments (no free text), Stage chips, "Clear all". Active filters shown as removable chips. Filters live in the URL only (no localStorage).
6. **In-place navigation**: prev/next/today, Month/Week, Calendar/Gantt, filters and pagination fetch the same server page and swap the main region (skeleton while loading, URL updated with history.pushState, back button works). Any fetch failure falls back to normal navigation. No new JSON endpoint.
7. **Gantt**: Day/Week/Month zoom toggle (Frappe view modes), today line kept, list below collapsed into "Show as list" toggle on desktop (open by default on phone / no JS).

## Files (expected)
`support_calendar.php`, `helpers/support_calendar.php` (distinct departments query, read-only), `assets/support_calendar.js`, `assets/support_calendar.css`.

## Success criteria
- Fixture: today cell has marker; chips use map classes; "+N more" count correct; department dropdown = distinct PUBLISHED departments only (draft/private never leak).
- Node tests: range selection helper (forward/backward drag, past-day rejection, same-day), keyboard focus movement across month edges, URL builder keeps existing params.
- Range request lands on intake with exact start/end and existing validation (fixture through existing intake handler).
- No-JS render: every action is still a working link/form (assert hrefs).
- In-place swap keeps the same server HTML (assert the swapped region selector exists in server output).
- Privacy: no private ticket text in any new markup (existing privacy assertions extended).

## Out of scope
Drag-to-move published entries (owner editing stays in editor); new endpoints.
