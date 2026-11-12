# PATCH V2.648 - Charges Report: Preview & Download Report follows the dashboard

Only the download (report) code changed. The Charges dashboard (charges_overview.js, charges_dashboard.css, helpers, SQL, totals) is NOT touched.

Changed files
- assets/dashboard_report_export.js (Charges "Audit Report" renderer + dialog)
- assets/dashboard_report_export.css (KPI cards of the report)
- audit_dashboard.php (only the ?v=2.648 on the two report asset links)
- Backups: _codex_backups/charges_download_2026-10-15/assets/

What changed in the downloaded report (PPTX / PDF / JPG, Audit Report layout)
- Bar style is read from the dashboard card (Extruded 3D, Deep block 3D, Floor grid 3D, Flat) with the dashboard depths (8 / 16 / 9), the floor grid and the Deep contact shadow.
- Donut style is read from the dashboard card (Tilted 3D, Face-on 3D, Deep block + floor 3D, Flat): tilted ring, darker extruded copies, light top edge, floor shadow.
- Chart Type lists and defaults match the dashboard: Bar, Horizontal Bar, Line, Table (Semi-donut also on Category); every card except Category starts as Bar.
- Show (Top N) is applied to Bar, Horizontal Bar and Table.
- KPI Summary slide shows the six dashboard KPI cards (icon tile, colors, records, one block per selected year).
- Dialog "Report pages": Chart Type, Bar style, Donut style, Highlight highest, Side axis, Display, Value labels, Show (Top N), Peso sign, Order, Colors, Reset graph, Done. The dialog only changes the report, never the dashboard's saved settings.

Not done (needs the larger refactor)
- The report still draws bars with its own canvas code, not the dashboard engine itself, so spacing and label placement can differ slightly. The Company KPI Cards slide keeps its own renderer.

Upload: ZIP to site root, Extract/Overwrite, Ctrl+F5 on the Charges Report, then Download Report.

Step 0 (from PLAN section 0): the header "Download Report" button now shows on the Overview tab only (audit_dashboard.php line ~1204). Trends, Branch & Company, Audit Matrix and Management no longer show it. The Overview report already contains the Trend, Summary, Area, Branch and Company pages.
