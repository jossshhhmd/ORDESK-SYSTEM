# Spec: Staff Calendar (V2.765) - follow-up fixes after John's localhost test (draft v3, not approved)

Builds on the V2.765 staff-calendar work already in the working tree (audit_calendar.php, assets/audit_calendar.css, assets/audit_calendar.js). John tested on 4 Nov 2026 as Admin acting as Glaiza Francisco (TC), staff = ANNIE MARTINEZ (0 assignments in Nov 2026). Screenshots: `Screenshot 2026-11-04 103437.png`, `103530.png`.

## Objective
Schedule Monitoring > "View assignments" must open a **usable staff Calendar**: a proper context banner, the month grid always visible (so the TC can click a date and deploy the staff), and a sidebar that does not confuse the TC about where they are.
Users: TC / Admin acting as TC (`$canManage`).

## Findings (verified in code)
1. **Banner unstyled** - the banner markup is in `audit_calendar.php:473-482` and the `.acal-focus*` rules exist in `assets/audit_calendar.css:751+`, but the page links `assets/audit_calendar.css?v=2.749` (`audit_calendar.php:273`) and `audit_calendar.js?v=2.739` (`:738`). The browser serves the cached old CSS/JS, so the avatar "A", name and text render as plain stacked text. Cache-bust version was not bumped. The same stale JS also explains why the staff pre-select / `keep_auditors` code may not run.
2. **Calendar grid missing** - `assets/audit_calendar.js:261-262`: `render()` replaces the whole calendar body with `emptyView()` ("No schedule for November 2026") whenever the month has 0 rows. A staff with no assignment therefore shows no grid, no clickable dates, so the TC cannot deploy them. This contradicts the approved behaviour "Staff with 0 assignments still open an empty calendar".
3. **Sidebar** (`sidebar.php:2497-2500`) - Calendar, Schedule Monitoring, Records and Dashboard are separate `?workspace=` pages. "View assignments" intentionally lands on `workspace=calendar`, so the sidebar highlights **Calendar**, not Schedule Monitoring. John's screenshot (arrow from Schedule Monitoring to Calendar) suggests he expected to stay under Schedule Monitoring. Needs his decision (Open Question 1).

## Proposed changes
- **A. Banner** - bump the CSS/JS `?v=` query to the patch number (e.g. `2.765`). No CSS rewrite needed unless the banner still looks wrong after a hard refresh (check `.acal-focus` is not overridden by `.mk` rules).
- **B. Grid always shown** - in `render()`, skip `emptyView()` when `canManage` and an auditor filter (`st.aud.size`) is set, so the month grid (and week/agenda views) render with empty days. For non-staff-filtered, empty month keep the current empty state (no change for other users).
- **C. Sidebar** - per Open Question 1.

## Tech Stack
PHP (XAMPP), MySQL via existing helpers, vanilla JS/CSS. No new dependency or schema.

## Commands
- Lint: `php -l audit_calendar.php` and `php -l sidebar.php` (if touched); `node --check assets/audit_calendar.js` if Node is available
- Test by John: `http://localhost/monitoring_system/audit_calendar.php?workspace=schedule` -> View assignments (hard refresh Ctrl+F5 once)
- Harness (read-only, `ordesk_ro=1`): `.work/staff_calendar_v2765/harness.php`

## Project Structure
- `audit_calendar.php` - asset `?v=` (273, 738), banner (473-482), staff filter / links
- `assets/audit_calendar.js` - `render()` empty-state gate (261-262), `staffFilter` preset (351+)
- `assets/audit_calendar.css` - `.acal-focus*` (751+)
- `sidebar.php` - Audit Calendar group (2494-2500), only if Open Question 1 needs it
- Patch: Desktop folder + ZIP; vault `plans/` note; NEXT.md checkpoint

## Code Style
Existing: `acal_h()` on all output, `http_build_query($queryBase...)`, short procedural PHP, JS template strings with `esc()`.
```js
const empty = st.view !== 'week' && st.view !== 'year' && !(canManage && st.aud.size) && monthRowsCount(st.m) === 0;
```

## Testing Strategy
`php -l` on changed PHP. Harness assertions: staff with 0 rows still returns the calendar payload; banner HTML present for `workspace=calendar&auditors[]=ID`; asset `?v=` changed. JS behaviour (grid visible, date click opens Add with staff pre-selected) is verified by John on localhost - no browser test by the agent.

## Boundaries
- Always: keep `$canManage` + CSRF; escape output; English-only UI; modern look (context header, back link, empty/loading states).
- Ask first: reordering/renaming sidebar items, any schema or permission change.
- Never: commit/push/deploy; touch imported data; change who may add schedules; weaken checks.

## Success Criteria
1. After hard refresh, the banner shows avatar circle, bold name, helper text on its own line, and the "All staff" button on the right.
2. Opening a staff with 0 assignments shows the full November grid with clickable dates.
3. Clicking a date opens Add schedule with that staff already in Physical and Reporting.
4. Without a staff filter, empty-month behaviour is unchanged for all other users.
5. Sidebar highlight matches Open Question 1's decision.

## Open Questions
1. **Sidebar:** after "View assignments", what should the sidebar show?
   - (a) Keep Schedule Monitoring highlighted (staff calendar is a sub-view of it) - recommended; or
   - (b) Leave Calendar highlighted (current behaviour); or
   - (c) "View assignments" should not leave Schedule Monitoring at all (go back to the filtered table, which was the old behaviour).
2. Should the sidebar "Calendar" link, when clicked directly, keep clearing the staff filter (shows everyone)? Assumed yes.
