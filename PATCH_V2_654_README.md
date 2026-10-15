# PATCH V2.654 - Charges Download Report: Category Breakdown slide covers the whole slide (cumulative from V2.653)

Files (replace on live, same relative path):
- assets/dashboard_report_export.js
- audit_dashboard.php (only `?v=2.654` on the two report asset links)

Not changed: dashboard code (charges_overview.js/.css), helpers, queries, totals, filters, permissions, schema, dashboard_report_export.css. No SQL.
Backup of the files before V2.653 (= what is on live if V2.652 is deployed): `_codex_backups/charges_category_slide_2026-10-15/` (assets/dashboard_report_export.js, audit_dashboard.php).
This patch contains V2.653 + V2.654, so uploading it replaces V2.653 (it is not needed separately).

## Cause (from code reading, not from a browser run)
V2.653 `reflowCategory()` used fixed 262px columns and took the layout with the best scale. With 3-4 categories the choice is between a nearly square 2x2 card (~560 x 550) and a 4-column strip about 3:1; neither is 16:9, so the card is limited by height (2x2) or width (4 columns) and leaves about half of the 1840 x 1000 stage empty.

## Change
- `fillGauges()` (new, replaces the body of `reflowCategory()`): for the category gauge grid it tries columns (1..8) x card width (cell 1x..3.2x of the dashboard cell) x text zoom (1x..2.3x), measures the real card box for each, and keeps the layout that covers the most of the 1840 x 1000 stage. Small penalties avoid unnecessarily wide cells and empty grid cells; text may not end up much smaller than before (>= 75% of the starting text scale, slide scale >= 0.7). The top layouts are checked with the existing `collisions()` test and the starting layout is kept if no layout is safe or better.
- `zoomGauges()` (new): the zoom is applied with inline styles (font sizes, margins, paddings, gaps, gauge image size, month bar size, year-tag column) - no CSS `zoom` / `transform` inside the card, which html2canvas draws unreliably. Data, colors, labels, SVG/3D gauge, peso setting are unchanged.
- Works for both slide paths: the live-card copy (`fitLive` -> `reflowCategory`) and the fallback renderer (`fitSlide`, `cardFor` `.ar-gauges` grids, used when the dialog changes a chart setting). Works for 1-12+ categories (12 per slide still split by `splitLive`).
- The per-slide console line now also shows width / height share of the stage and, for category slides, the chosen columns and zoom: `[ORDESK report] slide 3 category: scale 1.31, fill 98% (w 100%, h 99%), columns 2, zoom 1.2`. Same values are in `data-ar-width`, `data-ar-height`, `data-ar-columns`, `data-ar-zoom`.

## Other slides (code reading only)
KPI (980px, 3x2), Charges Trend (Amount | Records side by side), SW/Ocampos, Charges Summary, Area/H.O and Branch/Section are charts or tables cut from the dashboard at fixed pixel heights (SVG 250-320px, converted to fixed-size images), so widening them would only add white space inside the card. They are unchanged; the new console line (w % / h %) shows which of them, if any, is still under 85% so it can be fixed with real numbers.

## Not verified
node --check and php -l pass. No browser run was done for this patch (not requested), so the new layout has NOT been seen on real data. Please test on localhost before uploading (below).

## Test on localhost
1. Hard refresh (Ctrl+F5) on Charges > Overview; confirm the page loads `dashboard_report_export.js?v=2.654` (F12 > Network).
2. Download Report > Update Preview. In the console (filter "ORDESK report") the category slide should show `fill` near 100% in one direction and 85%+ in the other, with `columns` / `zoom` values. Look at the slide: no overlapping or cut text.
3. Try 1-2 years, Monthly and Quarterly, 3 / 4 / 8 / 13+ categories, Peso ON/OFF, Gauge and Bar styles. Paste the console lines if any slide is still small.

## Upload to live (CloudPanel File Manager / SFTP)
1. Back up the current live `assets/dashboard_report_export.js` and `audit_dashboard.php`.
2. Overwrite both files at the same paths from this folder.
3. Hard refresh the browser (the `?v=2.654` forces the new JS/CSS).

## Rollback
Put the two backed-up live files back (or the files in `_codex_backups/charges_category_slide_2026-10-15/`) and hard refresh.
