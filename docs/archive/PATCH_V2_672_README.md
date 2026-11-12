# PATCH V2.672 - Charges Download Report: pare-parehong layout, punô ang page, walang putol/nagpapatong na label (18 Okt 2026)

**Kailangan muna ang: V2.653 hanggang V2.671** (lahat ay nasa local; ayon sa NEXT.md ang live ay V2.652 pa). Walang SQL at walang database change.
Ang mga file ay buo (hindi diff) at kasama ang mga pagbabago ng naunang patch sa parehong file.

## Mga file (7)
- `assets/dashboard_report_export.js` (engine, ang karamihan ng pagbabago)
- `assets/dashboard_report_export.css`
- `assets/charges_overview.js` (maliit na report-only hook; walang binago sa itsura ng dashboard)
- `audit_dashboard.php`, `adjustment_report.php`, `dorm.php`, `audit_calendar.php` (`?v=` lang: 2.672; sa `audit_dashboard.php` din ang `charges_overview.js?v=2.672`)

## Ano ang binago (ayon sa mga problema mo)
1. **KPI (slide 1):** ang value, label, records line at icon ay lumalaki ayon sa sinukat na laki ng cell (dati 18px/9px na text sa malaking card). Charges lang; hindi ginalaw ang KPI ng Adjustment/Calendar.
2. **Charges Trend:** Amount at Records ay **magkatabi sa iisang slide** (dati hinahati sa "1 of 2 / 2 of 2").
3. **SW / Ocampos, Charges Summary, Area / H.O, All Branch / Section:** ang chart ay iginuguhit ng mismong chart engine sa laki na ×2.05 ang magiging scale sa slide, kaya ang text ay ≥20px **nang hindi nagpapatong at hindi pinuputol ang axis** (dati itinataas ang font sa source, kaya naputol ang "₱75,000" at nagpatong ang values). Ang taas ng plot ay sinusukat sa pixel para umabot sa footnote.
4. **Area / H.O at Branch / Section (ranking):** pantay na hati ng mga group sa mga slide (hal. 13 = 2,2,2,2,2,2,1, hindi 10+3), isang row kada slide, at **iisang axis scale sa lahat ng slide**. Kapag "Both", Amount | Records ay magkatabi.
5. **Siksik na SW/Ocampos (higit 16 na tick, hal. buwanan):** hindi kasya nang magkatabi nang hindi nagpapatong, kaya isang slide kada metric na buong lapad ("1 of 2 / 2 of 2").
6. **Category Breakdown:** isang slide ang 12 buwan sa 2x2 na gauge (gauge sa kaliwa, buwan sa kanan, parehong laki at column sa lahat ng card). Dalawang taon = isang slide kada taon ("2025 · 1 of 2", "2026 · 2 of 2"), na ang gauge ay iginuhit para sa taong iyon.
7. **Title at "x of y":** iisang function na ang sumusulat nito; "x of y" ay nasa title mismo, pareho ang laki (44px).
8. **Company KPI Cards:** pantay na lumalaki ang mga hanay hanggang punô ang page.
9. **Bagong gate:** hinahambing na ang nakikitang bahagi ng bawat chart sa totoong text ng slide. Nahuli nito ang totoong overlap ng mga label sa footnote (sa Area/Summary), at inayos.

## Hindi binago
Data, totals, filters, permissions, schema, chart type, bar/donut style, kulay, order, highlight, value labels, Graph Options. Ang dashboard mismo: **48 sa 48 panel ay may magkaparehong DOM** bago at pagkatapos (1 at 2 taon, Quarterly/Monthly/Both/Peso OFF/Table; Overview, Branch & Company, Trends). Ang tanging dagdag ay ang hindi nakikitang `data-cov-rank` attribute.
Hindi ginalaw ang `createPdf`, `createPowerPoint`, `createExcel`, at ang PHP logic.

## Backup
`_codex_backups/V2.672_before_20261018/` (7 file ng patch na ito bago ang pagbabago).

## Na-verify (headless, lokal na kopya ng Charges Overview, totoong preview/download dialog)
- 6 na scenario, **130 slides**: 1 taon at 2 taon (Quarterly), 1 at 2 taon na Monthly + Both, Peso OFF (buong numero), 2 taon na may Area/H.O filter. **Zero gate error** (overlap, overflow, text <20px, chart-vs-text).
- Lahat ng slide ay tiningnan sa contact sheets; pareho ang title band (44px), pinakamababang text 20px, ang taas ng mga chart slide ay 84-93% (isang slide ang 84%, ang iba ≥85%).
- Mga format mula sa totoong dialog: **PPTX 22 slides, PDF 22 pages (960x540, 16:9), JPG ZIP 22 larawan, Excel 9 sheets**. Iisang preview image ang pinagmumulan ng PPTX/PDF/JPG (hindi hiwalay ang layout).
- Ibang module: **Adjustment 15/15 slide at Audit Calendar 3/3 slide ay byte-identical** sa V2.671.

## Hindi pa maayos / hindi na-verify (tapat na listahan)
- **Fallback renderer** (`cardFor`/`reportPlot`): ginagamit lang kapag binago mo ang chart setting sa "Report pages" ng dialog at iba na sa dashboard. Sumusunod ito sa parehong frame, title builder at min font (nasubukan: Trend na ginawang Both), pero hiwalay pa rin ang drawing code kaya iba ang itsura ng labels (walang ₱ sa value label, ibang axis ticks). Hindi ko ito ginalaw para hindi lumaki ang patch; dapat itong gawing kapareho ng live copy sa susunod.
- **Dorm** ay hindi ko nabuksan sa test harness (walang lumabas na Download button), kaya hindi nasubukan. Ang shared engine lang ang nagbago at walang Dorm-specific na code; subukan sa localhost bago i-upload.
- Ang Audit Calendar ay may 2 gate error (Inventory Trend, Area Coverage) na **pareho sa V2.671**; hindi ito sakop ng patch na ito.
- Ang KPI slide ay walang "title" (ang heading ay "Year · 2026", kapareho ng dashboard).
- Dahil iisa ang axis scale sa lahat ng bahagi ng Branch/Area, ang mga mababang-ranggo na branch ay may maliliit o walang bar. Ito ang hiling mo (pare-parehong scale).
- Hindi pa nakikita ng mata mo; kailangan pa ang sight check mo sa localhost bago i-upload. Live ay V2.652 pa.

## Paano i-upload sa live
CloudPanel File Manager/SFTP: **mag-backup muna ng kasalukuyang live files**, tapos i-overwrite ang 7 file sa parehong path. Hard refresh (Ctrl+F5) dahil bago ang `?v=2.672`.

## Paano i-test sa live
Charges Dashboard > Overview > Download Report > PowerPoint > Update Preview. I-check ang Trend (magkatabi ang Amount/Records), Category (isang slide, 12 buwan kapag Monthly), Area/Branch (pantay ang hati, pareho ang axis) at ang Download ng PPTX/PDF/JPG.

## Rollback
Ibalik ang 7 file mula sa live backup mo (o `_codex_backups/V2.672_before_20261018/`).
