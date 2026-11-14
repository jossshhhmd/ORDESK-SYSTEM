# PLAN: Audit Calendar legend placement (2026-11-14)
Source: `SPEC.md` in this folder. 2 files, 1 slice, no backend/schema/permission change.

## Dependency graph
`audit_calendar.php` markup move -> `audit_calendar.css` spacing/wrap -> `?v=` bump (`audit_calendar.php:547`, currently `2.887`).
The CSS depends on the new markup position, so both ship in one patch.

## Task 1: Move the legend above the grid (one vertical slice)
Files:
- `audit_calendar.php:988-1001`: move the status `.legend` and the Daily activity `.acal-label-legend` above `<div id="calBody"></div>`. Move the coordinator-only `<details class="acal-label-colors">` (same `if`, CSRF and form) to the last item inside `.acal-label-legend`.
- `assets/audit_calendar.css`:
  - Add `#acalCal .legend{margin:0 0 10px}` near line 840. Scoped to `#acalCal` so other `.mk .legend` users (line 256, mock page) keep `margin-top`.
  - Line 843: `.acal-label-colors` margin-top -> `0`, add `margin-left:auto`, and add `.mk .acal-label-colors[open]{flex-basis:100%;margin-left:0}` so the open form takes its own line.
- `audit_calendar.php:547`: `?v=2.887` -> `?v=2.888` (same filename).

Acceptance:
- The legend sits between the toolbar and the grid in Month/Week/Agenda/Year views. Nothing is left below the grid.
- Coordinators see "Label colors ▸" at the end of the Daily row, and Save still posts `save_label_colors`. Other roles do not see it.
- At phone width the rows wrap with no horizontal scroll.

Verification (single batch): `php -l audit_calendar.php`. No check.php covers the legend (Grep: no `.legend` assert in `tasks/audit-calendar-*/check.php`). John tests on localhost.

## Checkpoint
After Task 1: the lint passes, then update `NEXT.md` + `patch-history.md`, build one patch ZIP on the Desktop (forward-slash paths), and STOP for John's localhost test.

## Heads up (checked)
- `assets/audit_calendar_mock.css:58` uses `.legend` on a separate mock page. Not touched (new rule is scoped to `#acalCal`).
- `assets/audit_calendar.js`: no `.legend` selector, so rendering is safe.
- `assets/dashboard_report_export.js:220`: a different legend (`.cov-year-chip`), so Download Report is unaffected.
- `$createPage`: `#acalCal` is hidden there, same markup, so no extra work.

## Not doing
- Changing label colors or names, any permission change, or a collapsible legend button (John picked an always-visible top strip).
