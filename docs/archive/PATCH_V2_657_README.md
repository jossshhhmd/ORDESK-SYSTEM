# PATCH V2.657 - Adjustment Download Report: slides fixed (cumulative V2.653 + V2.654 + V2.655 + V2.656 + V2.657)

Files (replace on live, same relative path):
- assets/dashboard_report_export.js (V2.653-V2.657; the shared report engine)
- assets/adjustment_overview.js (V2.657; the shared chart engine, only an opt-in "report view" hook - the dashboard draws exactly as before)
- helpers/dashboard_report_export.php (V2.655: PowerPoint / JPEG allowed for the Adjustment report)
- adjustment_report.php (only `?v=2.657` on dashboard_report_export.js and adjustment_overview.js, `?v=2.656` on dashboard_report_export.css)
- audit_dashboard.php (only `?v=2.654` on the two Charges report asset links)

Not changed: dashboard look and code paths (charges_overview.*, adjustment_overview.css), queries, totals, filters, permissions, access checks, schema, dashboard_report_authorize.php, Dorm / Audit Calendar pages (they load adjustment_overview.js with their old `?v=`; the new hook is never called there). No SQL. No live data change.
Backup of the files before V2.657: `_codex_backups/adjustment_slide_fixes_2026-10-16/`. Older backups: `charges_category_slide_2026-10-15/` (= V2.652 = what is on live), `adjustment_slides_2026-10-15/`, `adjustment_audit_layout_2026-10-15/`.

## What was wrong (root causes, from code)
1. **Black 3D floor, missing grid lines, overlapping labels (all Adjustment chart slides).** The Adjustment charts style their SVG with dashboard CSS classes (`.aov-bar-shadow`, `.aov-tick` ...). The report turns each chart SVG into a plain image, and an SVG image has no access to the page CSS: the floor ellipse lost its 12% opacity (solid black), grid / axis lines lost their stroke, and all text fell back to 16px (so 9-11px axis names overlapped). Charges draws its SVG with presentation attributes, so it was not affected.
2. **Slide 8 (79 groups).** The dashboard draws one 4,200px wide chart that scrolls sideways; the slide clipped it to about 22 groups. The value row wrapped numbers because cells were 52px.
3. **Slide 3 (SW/Ocampos).** Few groups = thin bars in the middle of a wide card; the dashboard subtitle is fixed text ("Qty and SKU by ...") while the chart showed Records.
4. **Fill.** The chart height is fixed (320px, max 340px) so a wide card was short and left the bottom of the 1840 x 1000 stage empty.

## What changed
- `liveSlide()` (shared, opt-in `freeze`, Adjustment deck only): before an SVG becomes an image, the final computed look of every node (fill, stroke, opacity, font size / weight / anchor, paint order) is written on the copy. Floor is the dashboard's light 12% grey, grid / axis lines are back, text keeps its real size. Charges is not passed the flag, so its output is byte-for-byte the same path as before.
- `assets/adjustment_overview.js`: a new `aov:report-view` event (only Download Report's hidden copy of the page sends it) makes the chart draw groups `from..to` of the whole list, optionally with a taller plot. The axis and every percent still use the whole list, so slices read like the full chart. Wider bars when few groups share the width (report copy only, up to 120px). `{detail: null}` restores. Without the event nothing changes (checked: 360 render combinations of type x display x metric x rows x periods are identical to the old file).
- `sliceChart()` (report engine): for Adjustment Bar / Line charts, up to 16 groups stay on one slide; more are split into equal slides of at most 14 groups with "x of N" in the title (79 locations = 6 slides: 14, 13, 13, 13, 13, 13). Every group is on exactly one slide. The plot height is raised by what the card is short of a 16:9 slide, so the card reaches the bottom. The Excel numbers are still read from the whole chart before slicing.
- Chart panels of the Adjustment deck are always read from the hidden copy of the page (so the visible dashboard is never redrawn while the report is made); this adds one hidden page load for the current tab (done in parallel with the other tabs).
- `adjustCopy()`: the subtitle names the metric that is really drawn (Qty / SKU / Records / Qty and SKU); "signed inventory quantity" is dropped when the chart is not Qty. Legend chips already came from the chart, so they now agree with title and numbers.
- `stretchRows()` (Adjustment deck only): a wide, short card made of table rows / list rows gets more row padding (never text size, max 26px a row) until it reaches the bottom of the slide.
- Charges: not touched by any of this. `resolveLive()` is the same logic (the wait loop was only moved into `settle()`), the new options (`fit`, `freeze`, `stretch`) are set only by the Adjustment deck.

## Checklist per Adjustment slide (code review + node tests; NOT seen in a browser)
Deck order (the slide count is now higher than 17 because long charts continue on "x of N" slides): KPI, Adjustment Summary, SW/Ocampos, Monthly/Quarterly Calculation, Company Performance (1-3), Company Summary (1-N), All Transacting Locations (1-6), SW/Ocampos Breakdown, Type, Reason, Inventory Category, Management Summary, Warehouse Summary, Source Summary.
| Slide | Fill | No overlap | All data | 3D floor | Numbers | Legend / title | Notes |
|---|---|---|---|---|---|---|---|
| Summary, SW/Ocampos, Company, Locations, SW/Ocampos Breakdown, Type, Reason, Category, Warehouse, Source (Bar / Line) | plot height + wider bars | real font sizes back; 11-14 groups per slide | split "x of N" | light | compact only where the dashboard does | subtitle = metric drawn | engine-drawn slices |
| Same panels as Horizontal Bar / Table | row padding (stretchRows) | unchanged | split 10 / 13 rows per slide (as before) | n/a | unchanged | subtitle fixed | |
| Semi-donut | unchanged | CSS now frozen on the image | n/a | light floor | unchanged | subtitle fixed | |
| KPI, Calculation, Company Summary, Management Summary | rows padded if short | unchanged (HTML) | split by rows as before | n/a | unchanged | unchanged | not changed otherwise |
Not verified: real output. Possible leftovers to look at in the test slides: KPI slide fill, Company Summary row fill, years "Separate" mode (charts drawn once per year are not sliced).

## Test on localhost, then live
1. Ctrl+F5 on Adjustment Report. Download Report > Update Preview (hidden tabs load in parallel, 10-60 s).
2. Slides "All Transacting Locations 1 of 6 ... 6 of 6": every location appears once (check first / last name and the Qty / SKU / Records rows against the dashboard). Axis the same on every slide, no overlapping names, no wrapped numbers.
3. SW/Ocampos: light floor (not black), labels below the bars, subtitle says what the legend and rows say, slide filled.
4. Look at every other slide with the checklist (fill, overlap, floor, numbers, legend). Console filter "ORDESK report" shows scale and fill per slide.
5. Charges Overview > Download Report: still 15 slides, unchanged. Dorm and Audit Calendar reports still open.
6. Download PPTX / JPEG / PDF / Excel and compare with the preview. Excel has all rows (not per slide).

## Upload to live (CloudPanel File Manager / SFTP)
1. Back up the 5 current live files first.
2. Overwrite them at the same paths from this folder.
3. Hard refresh (the new `?v=` forces the new JS on Adjustment and Charges).

## Rollback
Put the 5 backed-up live files back and hard refresh.
