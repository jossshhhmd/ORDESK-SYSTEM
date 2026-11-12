# PATCH V2.674 - Adjustment Download Report: kapareho ng Charges (malaki, fit sa page, iisang layout code) (18-19 Okt 2026)

**Kailangan muna ang: V2.653, V2.654, V2.655, V2.656, V2.657, V2.658, V2.659, V2.660, V2.661, V2.662, V2.663, V2.664, V2.665, V2.666, V2.667, V2.668, V2.669, V2.670, V2.671, V2.672, V2.673 - sa pagkakasunod na iyan** (ang `dashboard_report_export.js` ay buo at kasama na ang lahat ng pagbabago ng Charges hanggang V2.673; ang pinakabagong lokal na bersyon ang pinagbasehan, kasama ang V2.673 na gate-never-blocks).
Ayon sa NEXT.md ang "Huling na-deploy" ay V2.652, pero hindi ko ito ma-verify sa live. Kung may mas bagong na-upload na, laktawan ang mga nauna rito. Walang SQL. Walang database change.

## Mga file (4) - i-upload sa parehong path
- `assets/dashboard_report_export.js` (shared engine; Adjustment-lang ang mga bagong sangay)
- `assets/adjustment_overview.js` (report-copy hook lang; walang epekto sa dashboard)
- `adjustment_report.php` (`?v=2.674` ng `dashboard_report_export.js/.css` at `adjustment_overview.js`; at ang signing-key fix)
- `helpers/dashboard_report_export.php` (bagong `odr_ensure_signing_key()`)

Hindi ginalaw: Charges, Audit Calendar, Dorm, `charges_overview.js`, `dashboard_report_export.css`, data/filters/query at ang itsura ng dashboard. Ang `audit_dashboard.php`, `dorm.php`, `audit_calendar.php` ay may lumang `?v=` pa; gumagana pa rin sila (byte-identical ang slides nila, tingnan sa ibaba). I-bump ang `?v=` nila kung gusto mong makuha agad ang bagong engine.

## Mga problema (Step 1) at ang ugat
1. Plot ay 75-85% lang ng lapad habang buong lapad ang value row -> hindi nakahanay ang numero sa bar; 12-20% blangko sa ilalim.
2. Nagpapatong na axis labels (SW BRANCH.., COMPANY.., CATEGORY.., "JAN/2026").
3. Monthly Calculation: 9 + 3 rows (hindi pantay).
4. Management Summary: 4 maliit na tile lang (22% ng taas).
5. KPI slide: malalaking card, maliliit na text.
6. Company Summary: 10 + 2 (hindi pantay), strip.
7. Footnote na "use the scrolling Horizontal Bar list" sa report.
8. **Mga nahanap habang nag-test (hindi nakalista sa plano):** (a) 2 taon na **Separate** view: ang preview ay namamatay ("Attempting to parse an unsupported color function color", html2canvas vs `color-mix()` ng kulay ng taon) - ito ay sira na sa V2.673; (b) gauge/table/horizontal type: sobra ang laman ng iisang slide (79 legend chips, 12-row table).

Ugat: sa Adjustment path ay itinataas ang SVG text sa >=20px **sa maliit na drawing** (`freeze`), kaya hindi na kasya sa label lanes ng engine (overlap), at ang plot-image ay hindi kinukuha ng `fit()` (walang `.ar-plot-image` class) kaya hindi napupuno ang lapad at hindi nakahanay sa HTML value rows. Parehong aral ng Charges V2.672.

## Ano ang binago
**`assets/dashboard_report_export.js`**
1. `sliceChart()` (Adjustment Bar/Line) ay isinulat ulit sa paraan ng Charges: iguguhit ng engine ang plot sa maliit na laki (1/scale) at ie-enlarge ng `fit()`; ang scale ay ang pinakamaliit na nagbibigay ng >=20px sa pinakamaliit na text ng BUONG listahan (1.9...2.6, sinusukat, hindi hinuhulaan). Ang bilang ng groups kada slide ay ayon sa lapad na hindi nag-i-scroll ang engine; pantay ang hati (79 locations = 7 slides, 12/11/...). Ang taas ng plot = ang natitira sa slide pagkatapos ng title/legend/value rows/note, **sinukat sa pixel** (`paintedBottom`, isang pagguhit na may frozen styles) at ang larawan ay crop sa ilalim ng nakapintura. Hindi na lumalampas ang drawing sa room.
2. `fit()`: `alignAovRows()` - ang label column at kanang margin ng value rows ay pinalalaki sa parehong factor ng larawan, kaya ang bawat numero ay nasa ilalim ng sarili nitong bar.
3. Mga multi-year: compare (2-3+ taon) ay gumagana na; ang **Separate** view ay isang slide (o set ng slides) kada taon, isang scale para sa lahat ng taon (`reportView.year`); 3+ serye na may maraming value-lane ay hinahati sa mas maraming slide hanggang kasya.
4. `flattenColors()` (Adjustment slides lang): ang `color-mix()/color()` na kulay ay isinusulat bilang `rgba()` bago ang capture -> hindi na namamatay ang preview sa Separate years.
5. Mga table/row: Monthly Calculation ay isang slide (12 rows); kapag hinati ay PANTAY (`splitRows(…, adj)`); bawat piraso ay sinusukat sa probe slide (`fitPieces`) at hinahati sa dalawa hanggang kasya (rows, legend chips ng donut). Iisang "x of y" para sa lahat ng piraso. `stretchAdjRows()` para hindi strip ang maiikling listahan (at pare-pareho ang taas ng row sa continuations).
6. KPI slide at Management Summary: lumalaki ang text ayon sa sukat ng cell (parang Charges KPI). Ang Audit Calendar KPI ay hindi nagbago (nakatali sa `data-ar-adj`).
7. Semi-donut: malaki ang drawing ayon sa natitirang taas.
8. Tinanggal sa report copy ang footnote na "use the scrolling Horizontal Bar list".
9. Tab na walang naibigay na panel (hal. "preparing" pa, o lahat ng widget ay nakatago): nasa preview line ang **"Note: no slides from the Trends tab (still being prepared, or all its widgets are hidden)"** - hindi na tahimik na nawawala. Ang preview/Download ay hindi nasisira.
10. Ang gate ay hindi humaharang (V2.673 `fitSoft`, parehong auto-retry -> hati -> scale -> ilalagay pa rin ang slide na may maliit na babala).

**`assets/adjustment_overview.js`** (reportView lang; hindi tumatakbo sa dashboard): puwedeng mas mababa sa 320 ang plot height, `scale` para sa compact-number threshold at digit width, at `year` para sa Separate view.
**`adjustment_report.php` + `helpers/dashboard_report_export.php`**: ang `ordesk_report_signing_key` ay ginagawa (parehong mekanismo ng Charges/Dorm/Calendar: random 32-byte per session, walang bagong permission o bypass) BAGO isara ang session sa dashboard GET. Dati: kapag Adjustment ang unang binuksan pagkatapos mag-login, nawawala ang key at lumalabas ang "Reload the dashboard to refresh report access".

## Pag-verify (local, headless, totoong dialog; ordesk_ro=1 palagi; walang sinulat sa DB)
Walang Adjustment data sa lokal na DB (isang taon lang, puro zero), kaya ang harness ay pumupuno ng sample data sa response lang (79 locations, 12 company, negatives, mahabang pangalan, zero rows) at nagre-rewrite ng 2025/2024 sa 2026 na data; hindi ito sinulat sa database.
- **Signing key (bagong login):** Adjustment ang unang binuksan -> Download Report: `authorize` OK, "Ready"; Charges muna tapos Adjustment: OK, hindi nagbago ang key. (Bago ang patch: "Reload the dashboard to refresh report access".)
- **Stress test (strict gate, walang nilulunok na error)** - 13 scenario, **zero layout warning/gate failure sa lahat**:
  1 taon (22 slides) / mahahabang pangalan + zero rows (22) / 40 company + 150 location + 30 category (36) / 2 taon compare (22) / 3 taon (22) / 2 taon Separate (39) / Q1-Q2 (22) / Jan-Mar (22) / Horizontal Bar (29) / Line (22) / Table (23) / Semi-donut (18) / walang data (14).
- **Mga format (totoong dialog):** PPTX 22 slides, PDF 22 pages (960x540, 16:9), JPG at PNG ZIP 22 larawan, XLSX 15 sheets - iisang preview images kaya pareho ang layout. 2 taon: PPTX 22, XLSX 15.
- **Dashboard hindi nagbago:** DOM ng 5 Adjustment tab (1 taon), 2 tab (2 taon) at 3 Charges tab, lumang assets vs bago: 10/10 pareho (ang natitirang diff ay ang oras na "generatedAt" at `issued/expires`).
- **Charges hindi nagbago:** 23/23 (1 taon) at 30/30 (2 taon) slides **byte-identical** sa V2.673. **Audit Calendar:** 3/3 byte-identical.
- **Paghahambing sa dashboard:** ang bawat panel (14) ay inihambing sa slide nito (`V2.674_verification_sheets/pair_*.png`): parehong chart type (Bar 3D), kulay, order, value labels, numero at filters.
- **Tab na "preparing":** na-simulate ang Trends tab na sumasagot ng preparing page: 21 slides, may note sa preview, tuloy ang Download.

## Mga slide (1 taon, default; fill = lapad x taas ng gate)
| Slide | Resulta |
|---|---|
| KPI | text lumaki; fill 96% x 84% (isang punto sa ilalim ng 85% na threshold; babala lang) |
| Adjustment Summary / SW-Ocampos / Company Performance / Locations (7) / SW-Ocampos Breakdown / Type / Reason / Category (2) / Warehouse / Source | 92% x 88%; walang overlap; nakahanay ang value rows; walang overflow |
| Monthly Calculation | isang slide, 12 rows, 95% x 93% |
| Company Summary | 6 + 6, 96% x 93% |
| Management Summary | 2 x 2, 96% x 93% |

## Hindi pa maayos / dapat malaman (tapat)
- **Dorm** ay hindi na-runtime-check (walang data ang lokal na DB, kaya walang Download Report button). Walang Dorm code path na ginalaw: lahat ng bago ay nasa likod ng `data-ar-adj`/`freeze`/`.aov*`/`probe`.
- **KPI slide** ay 96% x 84% (isang punto sa ilalim ng 85% na threshold; babala lang). Ang **Semi-donut** na chart type (bihirang gamitin): 14 sa 18 slides ay babala ng underfill (46-81% ng taas) dahil 2:1 ang hugis ng drawing at ang legend chips ang kasama; walang overlap/overflow. Ang mga listahan na 2 row lang (SW/Ocampos sa Horizontal Bar) at ang mga slide na walang data ("Choose at least one group", "No companies match") ay may blangko dahil wala talagang laman.
- Mas dumami ang slide sa dense charts (hal. 79 locations: 7 slides kumpara sa 6) dahil sa 20px minimum; sa mataas na density ang engine mismo ang pumipili ng mas maikling value label (K/M) gaya ng dashboard.
- Ang totoong "preparing" page ng hindi pa handang taon ay hindi lumalabas bilang Download Report (walang button doon); ang na-test ay ang tab-level na simulation sa itaas.
- Hindi ko na-verify ang live (V2.652 pa rin ang huling kumpirmadong na-deploy).

## Backup
`_codex_backups/V2.674_before_20261018/` (`assets/dashboard_report_export.js`, `assets/dashboard_report_export.css`, `assets/adjustment_overview.js`, `assets/charges_overview.js`, `adjustment_report.php`, `helpers/dashboard_report_export.php` bago ang patch).
