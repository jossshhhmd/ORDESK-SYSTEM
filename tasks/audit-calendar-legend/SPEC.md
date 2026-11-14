# SPEC: Audit Calendar legend placement (2026-11-14, DRAFT, waiting for John's approval)

## Objective
In the Audit Calendar (Audit Schedule and Schedule Creation, all views: Month/Week/Agenda/Year), the color key sits below the grid, so users have to scroll past the whole month to read it. Move it to the top, between the toolbar and the grid.
Users: all Audit roles. The "Label colors" editor stays coordinator-only (`$canManage && acal_can_reset_import()`, unchanged).

## Decisions (John, 2026-11-14)
1. The legend goes at the top, under the toolbar (`‹ Month ›` + view switch) and above `#calBody`.
2. "Label colors ▸" goes at the end of the Daily activity row. When opened, the form expands inline on a new line (no overlay or drawer).

## Preview
```
DESKTOP
‹ November 2026 › [Today]          [Month|Week|Agenda|Year]
Planned Today Reporting Late Closed  Plain  Striped  Outline
Daily activity: ● On-site ● H.O ● Rest Day ● Leave ● Absent  Label colors ▸
┌──────────── grid ────────────┐
MOBILE: same order, rows wrap; no horizontal scroll.
```

## Scope / files
- `audit_calendar.php:989-1001`: move the two `.legend` divs and the `<details class="acal-label-colors">` block above `<div id="calBody">` (line 988). Put `<details>` inside `.acal-label-legend`. Markup, PHP conditions, CSRF and the form action stay the same.
- `assets/audit_calendar.css:256,843`: the legend gets a bottom gap instead of `margin-top`; `.acal-label-colors[open]{flex-basis:100%}` so the form wraps to its own line. Bump `?v=` on the CSS link (same filename).

## Acceptance criteria
- The legend shows above the grid in Month, Week, Agenda and Year views, and in Schedule Creation (`$createPage`), where the section is hidden but the markup is the same.
- Non-coordinators see no "Label colors" toggle; for coordinators, saving colors still works (POST `save_label_colors`).
- At phone width the rows wrap and there is no horizontal page scroll.
- Nothing is left below the grid.

## Heads up
- `assets/audit_calendar_mock.css:58`: a separate mock page uses `.legend`. Not touched.
- JS: no `.legend` selector in `audit_calendar.js` (Grep), so the move does not break rendering.
- Download Report / print: not checked whether the export captures the legend; check during build.

## Testing
- One `php -l audit_calendar.php`. Run the existing `tasks/audit-calendar-*/check.php` only if one of them asserts the legend position (Grep during build). No browser test; John tests on localhost.

## Boundaries
- Always: English-only labels, same filename + `?v=` bump.
- Ask first: changing the colors/labels themselves, or who can see Label colors.
- Never: schema or permission changes, commit or deploy.

## Open questions
None. Both placement questions are answered.
