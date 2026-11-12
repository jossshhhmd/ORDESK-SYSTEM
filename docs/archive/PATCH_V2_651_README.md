# PATCH V2.651 - Charges Download Report: every Audit Report slide is the dashboard card (cumulative V2.648 - V2.651)

Files: assets/dashboard_report_export.js, assets/dashboard_report_export.css, audit_dashboard.php (only ?v=2.651). The dashboard code is untouched. Backup of the previous export files: _codex_backups/charges_settings_parity_2026-10-15/.

- KPI Summary, Charges Trend, Category Breakdown, SW / Ocampos (Overview) are copies of the live dashboard cards.
- Charges Summary (Trends tab), Area / H.O Performance and All Branch / Section Performance (Branch & Company tab) are now copied too: the report loads those tabs off-screen (same filters, same saved Graph Options) and copies the finished card, so a Table stays a Table (with Highlight highest and Total row), Bar keeps the dashboard #1-10 ranking, etc.
- Bigger: the KPI strip is a 3 x 2 grid that fills the slide; cards scale up to 2.6x; long tables continue on the next slide ("2 of 7", 13 rows per slide), ranking charts show 3 sections per slide.
- A card falls back to the old report drawing only if the dialog changed that card's settings, or if its tab could not be loaded.
- Company KPI Cards still use the report renderer.
- Making the report takes longer (about 10-30 seconds) because the two other tabs are loaded in the background.
