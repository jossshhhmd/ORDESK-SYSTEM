# PATCH V2.661 - Walang lumalagpas sa slide (overflow guard + period table hinati kada taon)

**Kailangan muna ang: V2.653, V2.654, V2.655, V2.656, V2.657, V2.658, V2.659, V2.660** (wala pang na-deploy sa mga ito ayon sa NEXT.md; live = V2.652).
- Ang kumpletong set ng V2.653-V2.660 na mga file (kasama ang 3 bagong file ng V2.660 at ang optional na SQL) ay nasa Desktop folder `PATCH_V2_661_No_Overflow_V2_657_to_661` (lumang cumulative na format, ginawa bago ang bagong rule).
- Ang mga page sa patch na ito ay nagloload ng `assets/dashboard_prefs.js`, `dashboard_prefs.php` at `helpers/dashboard_prefs.php` (bagong file ng V2.660); kung wala ang mga iyon sa live, 404 ang script.
- Ang V2.661 lang ang nagbago sa 5 file sa ibaba; i-upload ito pagkatapos (o kasabay, mas bago ang mga file dito).

## Mga binagong file ng patch na ito lang (buo ang bawat file; palitan sa parehong path)
- `assets/dashboard_report_export.js` (V2.661 code: contentBox / containWidth / guardOverflow / splitYears / collapseLegend; buo rin ang laman nito mula V2.653-V2.660)
- `adjustment_report.php`, `audit_dashboard.php`, `dorm.php`, `audit_calendar.php` (isang pagbabago lang ng patch na ito: `dashboard_report_export.js?v=2.662`; buo ang file dahil binago rin ito ng V2.658-V2.660)

Walang bagong file, walang SQL, walang pagbabago sa queries, totals, filters, permissions, schema o dashboard code.
Backup (sa project) ng mga file bago ang patch na ito: `_codex_backups/slide_overflow_2026-10-16/`. Sa live: **i-backup muna ang 5 live file bago i-overwrite.**

## V2.661 - ugat at ayos
**Slide "Area / H.O Performance":** ang period table (`.cov-pivot-table`) ay `white-space:nowrap` at may 12 buwan + Total kada taon (2026 at 2025 magkatabi, ~29 column), sa scroll container na sa dashboard ay nag-i-scroll sa gilid. Sa slide pinatag ang scroll container, kaya lumabas ang table sa kanang gilid ng card at ng slide. Ang `fitLive` ay card lang ang sinusukat (hindi ang laman). Ang 24 legend chip ay galing sa 24 series ng period table.
**Ayos (shared, Charges at Adjustment):**
1. `splitYears()`: ang period table na may 2+ taon ay isang slide kada taon (nauulit ang # at Area/H.O), title `... · 2026`; ang mga row ay hinahati pa rin ng `splitRows` ("x of N"). Kapag may kakaiba sa table, hindi hinahati (guard na ang bahala). Sakop: Area/H.O, Branch/Section, Charges Summary.
2. `collapseLegend()`: isang legend chip kada taon, hindi kada buwan.
3. `contentBox()` + `containWidth()`: ang card ay kasinlapad ng laman nito; ang scale ng slide ay hango sa tunay na laman.
4. `guardOverflow()` (bawat slide, live at fallback): sinusukat ang lahat ng nakikitang element laban sa 1840x1000 stage; kapag may lumalagpas, nagsisikip at nagre-recentre. Console: `[ORDESK report] slide N: overflow none` o `fixed (Npx)`; `data-ar-overflow` din.
5. Hindi sakop ng guard: napakaliit na font kapag sobrang lapad (pero hinahati ang pivot kaya ~1.1-1.3x), at text na lumalabas sa loob ng cell.

## Resulta ng bawat slide (code review + node/jsdom test; WALANG larawan pa, hindi pa na-verify sa browser)
Mga test: `splitYears` sa synthetic na period table (2 taon x 12 buwan, 2 x 4, 1 taon, 3 taon): tama ang bilang ng column, isang taon lang bawat slide, 1 chip sa legend, walang gap column. `guardOverflow` sa mock na layout (nasa loob, sobrang lapad, sobrang taas, nakalabas sa kanan, putol sa kaliwa, napakalaki): lahat ay napunta sa loob ng stage; walang binago kapag nasa loob na. Pasado pa rin ang mga naunang test (360 render combos, slices, kulay, prefs, notice).
| Slide | Overflow check | Resulta |
|---|---|---|
| Charges KPI | guard | OK sa code |
| Charges Trend | guard + refit (V2.659) | OK sa code |
| Charges Category Breakdown | guard | OK sa code |
| Charges SW/Ocampos | guard + refit | OK sa code |
| Charges Summary (period table) | hati kada taon, containWidth, guard | inayos (parehong ugat) |
| Charges Area/H.O Performance | hati kada taon, 1 legend chip/taon, containWidth, guard | inayos (halimbawa ni John) |
| Charges Branch/Section | hati kada taon + rows "x of N", guard | inayos |
| Charges Company KPI cards (fallback) | guard | OK sa code |
| Adjustment: Summary, SW/Ocampos, Company, Locations (6 slides / 79), SW/Ocampos Breakdown, Type, Reason, Category, Warehouse, Source | slices <= 14 groups, guard | OK sa code |
| Adjustment: Calculation, Company Summary, Management Summary | containWidth + guard | OK sa code; walang hati ng column dito (guard ang magsisikip) |
| Adjustment KPI | guard | OK sa code |
Lahat ng "OK" ay "OK sa code" lang; hindi pa nakikita sa larawan. Dapat tingnan: ang mga hating Area/H.O, Branch/Section slide (nauulit ang # at pangalan, tamang taon bawat isa), ang laki ng font ng malapad na table, at ang console `overflow none` sa bawat slide.

## Test sa localhost, pagkatapos sa live
1. Ctrl+F5. Charges > Overview > Download Report, piliin ang 2026 + 2025, Monthly: "Area / H.O Performance" ay dalawang slide (2026, 2025), kita ang lahat ng buwan at Total, 1 chip sa legend. Ganoon din ang Branch/Section at Charges Summary.
2. Console (filter "ORDESK report"): bawat slide `overflow none` (o `fixed (Npx)`; ipadala ang mga iyon).
3. Subukan ang 1 taon, Quarterly, kaunti at maraming area/branch.
4. Adjustment Download Report: lahat ng slide, walang lumalagpas.

## Upload sa live (CloudPanel File Manager / SFTP)
1. I-backup ang 5 live file. 2. I-overwrite ang 5 file sa parehong path. 3. Hard refresh (Ctrl+F5; ang `?v=2.662` ang nag-uutos ng bagong JS).

## Rollback
Ibalik ang 5 na-backup na file at mag-hard refresh.
