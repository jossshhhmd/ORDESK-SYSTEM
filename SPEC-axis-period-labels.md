# Spec v2: Audit Dashboard charts use the Charges layout, period on the x-axis (V2.776)

Root `SPEC.md` is the V2.766 period-picker spec, so this one is saved separately. One capability, no capability map.

## Objective
John (4 Nov 2026, Charges Summary screenshots): every Audit Dashboard chart must look like Charges Summary. Period names are the x-axis labels under the bars (Quarterly `Q1 Q2 Q3 Q4`, Monthly `JAN ... DEC`, Yearly `2025 2026`), and the legend on top is a dot + the year (`● 2026`). No "2026 · Q1 + Q2" text chip and no single label under the chart (V2.775 is wrong and gets removed).

## Design
- Panels: Area Coverage, Auditor Workload, Report Timeliness, QTR. Inventory Trend already does this and is not touched.
- x-axis = the selected periods (Period picker, Graph Options), bold, uppercase months (`JAN`) like Charges; full-width plot (same `drawPlot` as Trend).
- Bars inside each period = the entities: Auditor Workload one bar per auditor, Area Coverage one bar per area (Top 5/10/All still applies). Metric stays the Compare option (Physical count / Reporting, Counted / Planned).
- Legend on top = the entities (auditor/area colours) plus year dot `● 2026` first, as in Charges. Only one year -> one dot.
- Timeliness (Group = Period) and QTR already have periods as groups: only add the year dot and the uppercase axis style.
- This replaces the old "Periods: Combined / Side by side" switch for Area and Auditor. The old per-entity view stays available as a Graph Options choice "Group by: Period | Auditor/Area" (default Period, like Charges).
- Table, gauge and Download Report: unchanged; Period lines stay.

## Assumptions (correct me now)
1. Default = Group by Period for Area and Auditor Workload (changes what John sees today).
2. With 10 auditors x 12 months the bars get narrow; Top 5 default for Monthly, Top 10 for Quarterly/Yearly. Value labels follow the existing label engine.
3. Colours per entity as today; English-only text.

## Commands
- `php -l audit_calendar.php`
- `node --check assets/audit_calendar.js`
- `cd .work/audit_period_v2766 && node period.test.js && node smoke.js`

## Project structure
`assets/audit_calendar.js` (`model`, `seriesOf`, `legend`, `drawPlot`, `renderW`, W/OPT defs), `assets/audit_calendar.css`, `audit_calendar.php` (asset `?v=` only). Patch folder: Desktop `PATCH_V2_776_AUDIT_CHARGES_LAYOUT`.

## Testing strategy
Extend `smoke.js` fake DOM: Quarterly -> labels Q1..Q4; Monthly -> JAN..DEC; Q1+Q3 only -> 2 labels; year dot present; Group by Auditor still works; Trend, table, gauge unchanged. No browser testing (project rule); John tests on localhost.

## Boundaries
- Always: follow Period picker, English text, reuse Trend/Charges plot code, bump `?v=`.
- Ask first: Download Report layout, saved option keys (`acal_rep_*`).
- Never: touch other modules, commit, deploy.

## Success criteria
1. Quarterly all: Auditor Workload shows Q1..Q4 under grouped bars, `● 2026` on top, like Charges.
2. Monthly shows JAN..DEC the same way. Yearly shows years.
3. Same for Area; Timeliness and QTR get year dot + axis style.
4. No period text chip above, none stray below; Trend unchanged; checks pass.

## Open questions
1. Is "bars per auditor inside each Q1..Q4" what you want for Auditor Workload (Q1: all auditors, Q2: all auditors ...)?
2. OK to keep the old view (auditors on x-axis) as an option "Group by"?
