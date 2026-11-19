# SPEC: audit-daily-activity-summary (APPROVED by John 2026-11-13)

Date: 2026-11-13. Module: Audit Calendar (`audit_calendar.php`, `helpers/audit_calendar*.php`, `assets/audit_calendar.js/.css`).
No plan, no code in this file. No schema, permission, payment, delete, commit or deploy change.

## Goal
1. (A) The Dashboard must not say "No schedule yet" when daily activities exist but the branch inventory schedule was never imported. It must say what is loaded and what is missing, with a one-click way to fix it.
2. (3) Coordinators get a "Daily Activities" summary chart on the **Schedule Monitoring** workspace: how many staff-days of each activity type per period. The chart must look like the Charges "2026 Charges Summary" card and have the standard period picker.

## Users
- Audit Team Coordinator / System Admin / audit-personnel managers (the gate already used for daily data: `ordesk_is_admin() || ordesk_can_manage_audit_personnel()`, see `audit_calendar.php:1263`, `helpers/audit_calendar_daily.php:245,264`).
- Other Audit Calendar viewers: they only see the new empty-state wording (no daily counts, because daily data is coordinator-only).

## Facts found (verified)
- There is **no activity type column**. `audit_cal_daily_activities` columns: id, activity_date, source_staff_key, source_staff_name, employee_id, employee_name, activity_text (free text), source_sheet, source_cell, workbook_sha256, batch_id, created_at (`helpers/audit_calendar_daily.php:23-28`). Native rows live in `audit_cal_native_daily`; edits in `audit_cal_activity_corrections`.
- The type already exists as a **derived kind**: `ask_kind($text)` in `helpers/audit_schedule_kpi.php:7-14` returns `HO`, `ACT`, `RD`, `ABS`, `LV`, `LWP`, `LWOP`. `ask_kpi_data($conn, $years)` (`:37-68`) already returns `days[] = {dt, y, m, e, n, k}` from `acx_rows()` (imported + native + corrections applied), coordinators only.
- The Dashboard already has V2.862 "Schedule KPI" panels (`ons`, `ho`, `chg`, `per`) built on the same data (`audit_calendar.php:1299-1304`). `per` = days per staff by kind. So the new chart is a **per-period view of data the Dashboard already shows per staff**, not new data.
- Chart engine = Charges Monitoring engine ported into the Report IIFE of `assets/audit_calendar.js` (drawPlot, bars3d, drawRows, drawTable; bar styles `extruded/deep/floor/flat` at `:1050`; per-panel period picker `perHtml` at `:1091`; panel defaults `DEF` at `:986`; period keys `PKEYS` at `:995`). It binds to `#acalReportContent` / `#acalRepData` (`:952-953`), which exist only on the Dashboard (`audit_calendar.php:1270`).
- Download Report: `helpers/dashboard_report_export.php` (`odr_workspaces`: audit_calendar -> `report` only), `dashboard_report_authorize.php`, `assets/dashboard_report_export.js` (loaded only when `workspace === 'report'`, `audit_calendar.php:1331`).
- `$hasData` (`audit_calendar.php:769`) is always true for schedule / records / branches, so the empty state at `:811-812` only ever shows on the Dashboard (`report`).
- Schedule Monitoring already reads daily data per staff (`$dailyCounts`, `audit_calendar.php:1043-1056`, try/catch, only when no staff is focused).

## MVP (build now)
A. Dashboard empty state (`audit_calendar.php:811-812`), `$hasData` itself unchanged:
- Coordinator AND daily activities exist for any year: panel text "Daily activities loaded (N activities, M staff). Branch inventory schedule not imported yet." + primary button "Import branch inventory" -> `audit_calendar.php?view=import&seg=inventory` + link "View Audit Schedule" -> `audit_calendar.php?view=dashboard&workspace=calendar`.
- N = count of daily rows after corrections (same source as `acx_rows`), M = distinct staff (employee_id, else source staff name). Read in a try/catch; on error fall back to the old text.
- Everyone else, or no daily rows: keep "No schedule yet." + the existing Import / Add schedule links for managers.

B. Schedule Monitoring "Daily Activities" card (coordinators only, hidden when one staff is focused via `?staff=`):
- Data: `ask_kpi_data($conn, [$f['year']])['days']` reused as-is (no new query helper). Year = the Schedule Monitoring year.
- Chart: Charges Summary card AS IS. X axis = periods (Monthly January..December / Quarterly Q1-Q4 / Yearly year). Series = every kind that has at least one row in the year, labels: Head Office, Other activity, Rest day, Absent, Leave, Leave with pay, Leave without pay. Value = staff-days.
- Card anatomy: header (title "Daily Activities", sub "Staff-days by activity type from the Daily Schedule import and Calendar entries"), Graph Options (first item = Period: Monthly/Quarterly/Yearly + checklist + All/Clear, default Monthly/All; Bar style Extruded 3D default / Deep / Floor / Flat; Colors per series + Reset), legend, chart with value label above each bar (series color + white halo, shared label engine), "Period values (n)" table.
- Reuse the Report IIFE engine functions; no second copy of drawPlot/bars3d/label code. New panel key `act` (must not collide with existing keys/prefs).
- Empty state inside the card: "No daily activities for {year}." + link to Import Excel (Daily schedule segment).
- Download Report mirror: see Open question 1 (MVP default = the same `act` card is also added to the Dashboard Schedule KPI group, so Download Report covers it with zero export changes).

## Later (not now)
- Click a bar -> Calendar filtered to that month and kind.
- Per-staff filter inside the card; Area/Company split (daily rows have no branch).
- Better kind detection for free-text imported rows (most will land in "Other activity").
- Download Report entry on Schedule Monitoring itself.

## Acceptance criteria
1. Only daily data imported (no inventory rows), coordinator opens Dashboard: sees the "Daily activities loaded (N activities, M staff)..." text with correct N/M, the Import branch inventory button opens the inventory import segment, View Audit Schedule opens the Calendar.
2. Same state, non-coordinator: sees "No schedule yet." and no counts; no PHP error/403.
3. Both tables empty: "No schedule yet." exactly as today.
4. After inventory import: Dashboard renders normally (no change to existing panels).
5. Schedule Monitoring, coordinator: "Daily Activities" card shows; default Monthly/All; switching Quarterly shows Q1-Q4, Yearly shows the year; All/Clear work; bars are extruded 3D with labels above; Bar style option switches styles; legend lists only kinds present.
6. Card totals per kind equal the Dashboard `per` panel column totals for the same year and periods.
7. Schedule Monitoring, non-coordinator or `?staff=` focus: no card, page unchanged, no error.
8. Dashboard panels, prefs and Download Report (PNG/PDF/Excel) still work; if the `act` card is on the Dashboard, it appears in all three formats with the same periods/colors/bar style.
9. All new UI text English. `php -l` clean on touched PHP; one `tasks/audit-daily-activity-summary/check.php` run passes.

## Impact / Heads-up
- `$hasData` / empty state -> changing `$hasData` would unhide Records/Branch/Dashboard panels with no inventory rows -> MVP edits only the empty-state markup at `:811-812`; check `hasData` hits are only `:769, :811, :1321`.
- Daily data permission -> `acd_calendar_rows`/`ask_kpi_data` throw 403 for non-coordinators; calling them ungated would break Schedule Monitoring for normal viewers -> gate with the `:1263` rule + try/catch like `:1043-1056`.
- Report IIFE root binding (`assets/audit_calendar.js:952`) -> mounting the engine outside `#acalReportContent` can break Dashboard charts, saved prefs (`PKEYS`/`PERS`, `dashboard_prefs.js`) and export tables -> test Dashboard + Download Report after the change.
- Download Report scope -> export JS loads only on `report`; `odr_workspaces` knows only `report`; vault rule "Download Report on Overview only" -> do not add a Schedule Monitoring download in MVP.
- Shared assets in flight -> `assets/audit_calendar.css` (?v=2.868, `:478`) and `assets/audit_calendar.js` (?v=2.867, `:1327`) already have uncommitted edits from audit-import-excel-ux / transpo-liquidation -> overwrite same filename, bump to the next ?v=, never revert those edits.
- Layout -> new card on Schedule Monitoring above the staff list: check collapsed sidebar (105px) and mobile (<= 640px) widths, horizontal scroll of 12 months x up to 7 series.

## Suggestions (bug-preventing, optional)
- Add an assert in check.php that card kind totals == `per` panel totals for a fixture (catches classifier drift).
- Show a small note when "Other activity" is > 80% of rows: "Most imported rows have no recognized type." so John knows the chart is not wrong.

## UI preview
Desktop (Schedule Monitoring, coordinator):
```
| Audit Calendar  [Calendar][Schedule Monitoring*][Branch Overview][Records][Dashboard] |
| Filters . 2026 . All months . All areas ...                                         |
| +- Daily Activities ------------------------------ [Graph Options v] -------------+ |
| | Staff-days by activity type  .  2026 . Monthly . All                          | |
| | o Head Office  o Other activity  o Rest day  o Leave with pay ...             | |
| |  42                                                                            | |
| |  ##  31          38                                                            | |
| |  ##  ##  9  ...  ##  ##                                                        | |
| |  January         February        ...                     December              | |
| | > Period values (12)                                                           | |
| +--------------------------------------------------------------------------------+ |
| Staff list / schedule table (unchanged)                                           |
```
Mobile: same card full width, chart scrolls sideways, legend wraps to 2 lines, Graph Options opens inline below the header.
Dashboard empty state:
```
| Daily activities loaded (412 activities, 9 staff).                       |
| Branch inventory schedule not imported yet.                              |
| [Import branch inventory]   View Audit Schedule                         |
```

## Better idea (max 3)
1. (Recommended) Put the `act` card in the Dashboard "Schedule KPI" group (engine, prefs and Download Report already work there) and show it on Schedule Monitoring as well, or only a one-line strip "Daily activities 2026: 412 staff-days -> open chart" linking to the Dashboard.
2. Make the Dashboard render the Schedule KPI group for coordinators even with no inventory rows (daily-only state), with (A) as a notice above it instead of replacing the page.
3. Add a "Top unrecognized activity texts" mini table so free-text Excel types can be mapped later.

## Open questions
1. Download Report mirror: OK to satisfy it by adding the same card to the Dashboard (Better idea 1), or must Schedule Monitoring get its own Download Report (touches `helpers/dashboard_report_export.php` workspace list + export JS loading, and goes against the "Download Report on Overview only" rule)?
2. Bars: grouped side by side per type (Charges Summary AS IS, up to 7 x 12 bars) or stacked per period?
3. Series are the 7 derived kinds from `ask_kind()`; imported Excel free text mostly becomes "Other activity". Acceptable for now?
4. Non-coordinators in the daily-only state: plain "No schedule yet." or "Branch inventory schedule not imported yet." without counts?

## Decisions (approved 2026-11-13)
1. Card + Download Report live on the Dashboard (Schedule KPI group, key `act`), not on Schedule Monitoring.
2. Grouped bars (Charges style), 7 series from `ask_kind()`: HO, ACT, RD, ABS, LV, LWP, LWOP.
3. "Other activity" bucket is acceptable as long as it stays low.
4. Daily-only state, non-coordinators: "Schedule not imported yet. Please contact the Audit team." with NO counts and NO daily data call (403-safe via the `:1263` check + try/catch). Coordinators/admins: counts message + Import branch inventory button + View Audit Schedule link. "No schedule yet." only when both inventory and daily are empty.
Also: English-only UI, no schema change, keep the uncommitted edits in assets/audit_calendar.css/js, bump ?v= on the same filenames, impact heads-up list in the plan.
