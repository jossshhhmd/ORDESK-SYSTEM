# PATCH V2.687 — TABLE TOTAL RULE

Kailangan muna: V2.683 (huling kumpirmadong live baseline sa NEXT.md).
Walang SQL. Walang pagbabago sa database/query, stored figures o bagong chart type. Hindi awtomatikong dine-deploy sa live.

## Naayos
Iisang shared helper ang signed totals at footer ng lahat ng 10 Adjustment Table chart card; selected periods/years lang ang sum at hiwalay ang Qty/SKU/Records. Negative values ay kasama. May Total bawat metric, existing year subtotals/change ay hindi dinodoble. % Total ay formula ng Charges: signed row total / sum ng absolute row totals × 100.
May footer na rin ang Monthly/Quarterly Calculation (Records at Positive/Negative/Net, bawat column hiwalay). Charges annual Table path lang ang may bagong Total/footer; existing period pivot computations ay hindi binago. Saved Adjustment sort at uppercase header measurement ay tugma na sa report copy/capture.
Ang XLSX ay kumukuha ng parehong table columns, values, shares, order at grand total. Ang Preview/PPTX/PDF/JPG/PNG ay gumagamit ng existing shared 16:9 layout/capture; min font/gate ay pinanatili. Hatiin lamang kung hindi kasya. Detalyadong bago/pagkatapos: AUDIT_V2_687.md.

## Mga file at eksaktong patutunguhan
Project root ang folder na kinaroroonan ng `adjustment_report.php` sa live, hindi ang parent ng web root.

| File sa package | Ilalagay sa live | Dahilan |
|---|---|---|
| `AGENTS.md` | `AGENTS.md` (parehong relative path mula project root) | Isang linyang TABLE TOTAL rule; project instructions |
| `CLAUDE.md` | `CLAUDE.md` (parehong relative path mula project root) | Isang linyang TABLE TOTAL rule; project instructions |
| `adjustment_report.php` | `adjustment_report.php` (parehong relative path mula project root) | Helper load, asset ?v=2.687, sentinel; compatible sa V2.683 access helper |
| `audit_dashboard.php` | `audit_dashboard.php` (parehong relative path mula project root) | Charges helper load/cache/sentinel; compatible sa V2.683 access helper |
| `audit_calendar.php` | `audit_calendar.php` (parehong relative path mula project root) | Shared exporter cache/sentinel |
| `dorm.php` | `dorm.php` (parehong relative path mula project root) | Shared Adjustment helper/cache/sentinel |
| `assets/dashboard_table_totals.js` | `assets/dashboard_table_totals.js` (parehong relative path mula project root) | BAGONG shared signed sum/share/footer/snapshot helper |
| `assets/adjustment_overview.js` | `assets/adjustment_overview.js` (parehong relative path mula project root) | Lahat ng Table card, 12 monthly columns at saved sort |
| `assets/adjustment_overview.css` | `assets/adjustment_overview.css` (parehong relative path mula project root) | Charges Total/footer palette, bold/right/nowrap |
| `assets/charges_overview.js` | `assets/charges_overview.js` (parehong relative path mula project root) | Annual Table gap lang: Total/footer; hindi period pivot |
| `assets/charges_overview.css` | `assets/charges_overview.css` (parehong relative path mula project root) | Annual Total/footer palette |
| `assets/dashboard_report_export.js` | `assets/dashboard_report_export.js` (parehong relative path mula project root) | Table/XLSX parity, footer, uppercase heading capture |
| `helpers/adjustment_dashboard_view.php` | `helpers/adjustment_dashboard_view.php` (parehong relative path mula project root) | Calculation table footer |
| `assets/dashboard_report_export.css` | `assets/dashboard_report_export.css` (parehong relative path mula project root) | UNCHANGED dependency: existing shared 16:9/table layout |
| `helpers/adjustment_overview.php` | `helpers/adjustment_overview.php` (parehong relative path mula project root) | UNCHANGED dependency: panel/period payload at Graph Options |
| `helpers/adjustment_download_report.php` | `helpers/adjustment_download_report.php` (parehong relative path mula project root) | UNCHANGED dependency: Adjustment report context |
| `helpers/dashboard_report_export.php` | `helpers/dashboard_report_export.php` (parehong relative path mula project root) | UNCHANGED dependency: shared manifest/context/preferences integration |

Huwag i-flatten ang `helpers/` o `assets/`. Kasama ang apat na UNCHANGED dependency sa itaas para kumpleto ang table/report integration; hindi ito cumulative bundle ng buong system. Existing V2.683 core/role/security helpers, module data helpers, dashboard prefs at report vendor libraries ay prerequisite. Walang bagong library dependency. Ang V2.686 effective-role helper ay optional sa dalawang PHP caller: gamitin kapag installed, kung wala ay existing effective session role; hindi kailangang isama o baguhin ang access.php/TC modules.

May hiwalay nang lumang `PATCH_V2_687_Sentry_Monitoring` sa Desktop; hindi ito bahagi ng TABLE TOTAL package at hindi ito pinalitan. Parehong version ang hiniling ni John; magkaibang package ang mga ito.

## Backup, upload at rollback
1. Bago mag-upload, i-backup ang bawat existing source file sa itaas, pareho ang folder paths. I-record ang bagong `assets/dashboard_table_totals.js` para sa rollback. Local originals: `_codex_backups/V2.687_table_totals_20261020/`.
2. I-upload ang sources sa talahanayan nang magkakasama; helper at assets muna, PHP callers sa huli. `README`, `AUDIT`, `VAULT_NOTE`, `PATCH_MANIFEST`, `ZIP_CONTENTS` at `EVIDENCE/` ay dokumentasyon/evidence; huwag ilagay bilang public application pages.
3. Sa rollback, ibalik ang backed-up source files at lumang asset versions; alisin lang ang bagong helper kung wala nang page na tumatawag dito. Walang SQL rollback.

## Paano i-verify sa live
- Tingnan ang Last Modified ng lahat ng uploaded source file at ikumpara ang SHA256/bytes sa PATCH_MANIFEST.json. Hindi sapat na version comment lang.
- Buksan ang Adjustment Dashboard at Charges Dashboard bilang parehong Audit user at parehong applied filters. Sa View Page Source, hanapin `<!-- patch-v2.687 -->`, `assets/dashboard_table_totals.js?v=2.687`, at binagong JS/CSS `?v=2.687`. Dorm/Calendar ay may parehong sentinel/shared exporter cache version.
- Mag-hard refresh matapos mapatunayang uploaded na ang tamang files. Quarterly Company Qty 2026: Total = sum ng nakikitang Q1/Q2/Q3; isama ang Q4 kapag pinili, hindi kapag nakatago. Ihambing ang 3 row at footer sa manual sum.
- Monthly 2 taon at single year: tingnan ang Total bawat metric/year at footer; sa %/Total + %, huwag pagsamahin ang period percentages. Gamitin ang existing Sort at ikumpara ang Preview at Downloads. Sa malapad na card, tingnan lahat ng continuation at ang huling Total column.

## Verification at hindi na-test
PHP lint: 8 PHP file; node --check: 4 JS file, pasado. Source audit: lahat ng 10 Adjustment Table card + Calculation; Charges annual/pivot paths. Browser data scenarios LANG: (a) Company Quarterly side-by-side Qty, 2026/Q1-Q3; (b) Locations monthly side-by-side 2026+2025, 12 buwan; (c) Type single-year, Total + %. Tig-3 manual row sums, footer at sort passed. A=1 slide, B=3 balanced column continuations, C=1 slide. Lahat ng 5 final slide ay visually reviewed; walang natirang clipped header/number/overlap sa mga screenshot. Hindi binago ang gate o stage size. Parehong 3 scenario lang ang inulit para sa nakitang fixture/layout at percentage-conversion fixes.
Scenario A: aktuwal na PDF, PPTX, JPG, PNG, XLSX downloads; B/C: XLSX at PNG. XLSX values/footer/order/share at finite-number checks ay nasa EVIDENCE/artifact-verification.json. PDF at PPTX embedded image ay exact match ng cached JPG; PNG ay may tunay na PNG signature. Walang hiwalay na PDF rasterization o native PowerPoint/Excel app opening. Bawat ibang format sa B/C ay shared capture path/source-reviewed, hindi hiwalay na na-download.
Synthetic read-only fixture ito, hindi tunay na authenticated Audit session; authorization response ay stubbed at empty-workspace polling lang ng fixture ang pinaikli. Walang account/database write. Hindi nasubukan ang tunay na data/live hosting, Charges annual runtime, Dorm runtime, 3+ taon at lahat ng null/hidden/empty cases. Hindi deployment proof ang syntax/fixture checks.

## Vault
Walang write access ang session sa ORDESK-Vault. Kasama ang `VAULT_NOTE_V2_687.md` para sa dashboard-standard, report-design-checklist, master/universal pointers, patch-history, 00_INDEX, NEXT at Adjustment module changelog. AGENTS.md at CLAUDE.md ng project ay na-update. Huling na-deploy sa live ay V2.683 pa rin, hindi V2.687.

Eksaktong archive entries: `ZIP_CONTENTS.txt`; bytes at SHA256 ng bawat entry maliban sa manifest mismo: `PATCH_MANIFEST.json`. Walang backups, credentials, test routes o fixture source sa package.
