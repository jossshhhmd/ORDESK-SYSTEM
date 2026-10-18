# PATCH V2.673 - Charges Download Report: ang gate ay hindi na humaharang sa preview/Download (18 Okt 2026)

**Kailangan muna ang: V2.653 hanggang V2.672** (ayon sa NEXT.md, ang live ay V2.652 pa). Walang SQL at walang database change.
Ang `dashboard_report_export.js` ay buo at kasama ang mga pagbabago ng naunang patch.

## Mga file (2)
- `assets/dashboard_report_export.js`
- `audit_dashboard.php` (`?v=2.672` -> `?v=2.673` ng `dashboard_report_export.js` lang, para hindi magamit ang naka-cache na lumang JS)

Hindi ginalaw: Adjustment Report, Dorm, Audit Calendar pages (kaya ang `?v=` nila ay 2.672 pa; kapag gusto mong makuha rin nila ang bagong engine nang walang hard refresh, i-bump din ang `?v=` doon).

## Ang bug
"Report layout failed on 1 slide(s): 31 ... overlap 2": ang Company KPI Cards slide (15 company, may 3-line na pangalan, hal. "MONTEPULCIANO AGRICULTURAL VENTURES CORPORATION" at 0 records / 0 branches) ay nagpatong ang pangalan sa "₱0.00 New" at "0 records · 0 branches". Pinipigil ng gate ang buong report (walang preview, naka-disable ang Download).
Ang mga linyang gumagawa nito (bago ang patch): `finishLayoutReview()` (throw sa dulo ng audit deck) at ang `failures` throw sa `renderReportPages`; ang `updatePreview` catch ang nag-iiwan ng pulang mensahe at `disabled` ang Download.

## Ano ang binago
1. **Overlap:** ang pangalan ng company ay hanggang 2 linya na lang (may "…", buong pangalan sa tooltip); isang page = hanggang 15 card (3 hanay x 5), ang higit doon ay hinahati nang pantay sa mga page ("1 of 2"); dati ay hanggang 20 sa isang page kaya nagpapatong ang lahat kapag 16+.
2. **Gate na hindi nakamamatay:** kapag may failure ang slide -> auto-retry (paliit ng text hanggang sa floor, pangalan sa 2 linya, 1 linya + itago ang walang-lamang "No activity" row) -> kung may natitira pa at may mga card/row, hinahati ang slide -> kung hindi pa rin, scale-to-fit kung lumalagpas sa slide -> ilalagay pa rin ang slide. Walang throw na humaharang sa buong report.
3. **Maliit na babala:** sa linya ng status ng preview ("· Note: slide 31 may have tight spacing.") at sa PowerPoint notes ng slide. Walang idinagdag na text sa mismong slide.

## Hindi binago
Itsura ng chart, data, filters, dashboard, Adjustment Report, createPdf/createPowerPoint/createExcel. Kapag walang failure ang slide, pareho ang output.

## Backup
`_codex_backups/V2.673_before_20261018/`

## Pag-verify (local, headless, totoong dialog)
Tingnan ang NEXT.md / bug-log para sa matrix. Para i-verify: buksan ang Charges Overview, piliin ang 2025 + 2026, Download Report -> dapat may preview at gumagana ang Download (PPTX/PDF/Excel).
