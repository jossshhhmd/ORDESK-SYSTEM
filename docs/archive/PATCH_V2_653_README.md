# PATCH V2.653 - Charges Download Report: Category Breakdown slide fills the slide

Files: assets/dashboard_report_export.js, audit_dashboard.php (only ?v=2.653 on the two report asset links).
Backup of the previous files: _codex_backups/charges_category_slide_2026-10-15/ (assets/dashboard_report_export.js, audit_dashboard.php).
The dashboard code (charges_overview.js, charges_overview.css, helpers, SQL, totals) is NOT touched. No schema, filter, permission or data change.

Cause
The Category Breakdown card on the dashboard is a narrow card with a 2-column grid of category gauge cards, so it is tall and narrow. The report copies the card and scales it to fit the 16:9 slide height, so with many categories the scale fell to about 0.3-0.8 and the slide looked tiny.

Change
- fitLive(): for a card that has the category gauge grid, reflowCategory() tries 2..8 columns (262px per column, text sizes unchanged) and keeps the layout with the largest slide scale. The card is made wider, so it is shorter and fills the slide. Only the grid columns and the card width change; the same SVG, colors, labels, 3D gauge, peso setting and numbers are used.
- splitLive(): more than 12 category cards continue on the next slide ("1 of N", "2 of N"), the same rule as long tables, never smaller text.
- Each slide now writes its scale and fill to the browser console (F12 > Console, filter "ORDESK report") and to data-ar-scale / data-ar-fill, so a slide that is still small can be found at once.

Checked (headless Chromium, real dashboard CSS, synthetic category cards at the dashboard width 560px; scale before -> after)
3 cards 1.29 -> 2.11 | 4 cards 1.32 -> 1.62 | 6 cards 0.78 -> 1.13 | 8 cards 0.70 -> 1.32 | 10 cards 0.57 -> 1.32 | 12 cards 0.48 -> 1.11.
15 cards 0.36 -> 0.91 before the 12-per-slide split; with the split each slide is a 12 or fewer card slide. node --check passes.
Not tested against live data in this environment: open Charges > Overview > Download Report > Update Preview and look at the Category Breakdown slide.

Other slides
KPI, Charges Trend (Amount and Records side by side), SW / Ocampos, Charges Summary, Area / H.O and Branch / Section use the existing rules (card scaled to the slide, up to 2.6x, long lists 13 rows per slide). They are unchanged; the console line per slide shows which one, if any, is still small.
