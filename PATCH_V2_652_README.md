# PATCH V2.652 - Charges Download Report, full fix (cumulative V2.648 - V2.652)

Files: assets/dashboard_report_export.js, assets/dashboard_report_export.css, audit_dashboard.php (Download Report button on Overview only, ?v=2.652 on the report assets).
The dashboard code (charges_overview.js etc.) is untouched. Backup of the files before V2.648: _codex_backups/charges_settings_parity_2026-10-15/.

Audit Report slides
- KPI Summary (3 x 2), Charges Trend, Category Breakdown, SW / Ocampos, Charges Summary, Area / H.O and All Branch / Section Performance are copies of the live dashboard cards (3D bars, semi-donut, labels, colors, peso, Table with Highlight highest and Total, ranking charts).
- Cards on the Trends and Branch & Company tabs are read through an off-screen frame with the same filters and saved Graph Options.
- Amount and Records plots are side by side (Trend); long tables continue on the next slide (13 rows per slide); ranking charts show 3 sections per slide; cards scale up to 2.6x.
- KPI Peso, chart Peso, Bar style, Donut style, Top N, Highlight highest follow the dashboard (V2.648 / V2.649). Excel number format has no peso sign when everything is Peso OFF.
- Dialog "Report pages": Chart Type, Bar style, Donut style, Highlight highest, Side axis, Display, Value labels, Show (Top N), Peso sign, Order, Colors, Reset graph, Done. Changing a card in the dialog makes only that card use the report drawing; the dashboard settings are never changed.
- Download Report shows on the Charges Overview only.

Not copied yet: Company KPI Cards (report drawing). Making the report takes about 10 to 30 seconds (two tabs are loaded in the background).
