# PATCH V2.650 - Charges Download Report: KPI, Charges Trend, Category Breakdown and SW / Ocampos slides are the dashboard cards

Cumulative with V2.648 and V2.649. Only the download code changed (assets/dashboard_report_export.js, .css). The dashboard code (charges_overview.js etc.) is untouched.

What changed
- On the Overview report, slide 1 (KPI strip), Charges Trend, Category Breakdown and SW / Ocampos are now copies of the live dashboard cards: same SVG, 3D bars, leader lines, value labels, colors, semi-donut, sparklines, peso setting and Monthly / Quarterly view. Nothing is re-drawn.
- Before copying, each card is scrolled into view and the report waits until the dashboard has fitted and decorated it (3D faces).
- Chart SVGs are turned into images first (html2canvas misplaces the 3D semi-donut); the dashboard CSS paint settings are written on the image so icons and charts keep their colors.
- If the dialog changes a card's settings (e.g. Chart Type), that card falls back to the report renderer so the override still works. Without overrides the slide is the dashboard card.
- Charges Summary, Area / H.O, Branch / Section and Company KPI Cards are not on the Overview page, so they still use the report renderer (with the V2.648 / V2.649 fixes).
- audit_dashboard.php: only the ?v=2.650 on the two report asset links.

Tested here (local copy of the Charges Overview, headless browser): slides 1-4 compared with the dashboard cards, 13 slides render without errors, override fallback works. Not tested: PPTX / PDF / JPG file output, Adjustment and Dorm downloads (their code path is unchanged).
