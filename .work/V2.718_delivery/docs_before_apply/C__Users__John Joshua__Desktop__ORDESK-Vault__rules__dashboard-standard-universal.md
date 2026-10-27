---
tags: [rules, dashboard, universal, design]
---
> **Nananaig ang [[rules/design-and-report-standard]] (19 Okt 2026)** kapag may salungat; detalye/kasaysayan ang note na ito.
# UNIVERSAL DASHBOARD STANDARD
**Kapag sinabi ni John na "dashboard" (bago, inaayos o ina-patch), awtomatikong ilapat ang lahat ng ito sa LAHAT ng dashboard (Charges, Adjustment, at susunod pa) nang hindi na kailangang sabihin.** Isama sa [[rules/dashboard-panel-standard]], [[rules/report-design-checklist]] at [[rules/standing-rules]]. Reference na screenshot: [[reference/screenshots/dashboard-standard-marked-adjustment-location.png]] (ang mga markang pula ni John).

## 1. Download Report: sa **Overview tab lang**
- Ang button na **Download Report** ay lumalabas lang sa Overview. **Tanggalin** ito sa lahat ng ibang tab (hal. Trends, Location & Company, Analysis, Management, Branch/Company, atbp.).
- Ang download ay sakop pa rin ang lahat ng workspace (Audit Report deck), kaya hindi nawawala ang function; sa Overview lang ang entry point.
- Panatilihin ang access check at ang shared engine; walang bagong permission.

## 2. "Not everything is shown" na abiso: itago kapag may quarter/period filter
- Ang dilaw na notice na "Not everything is shown: Q1-Q3 only" (na may "Show all" button) ay dapat **nakatago kapag may naka-apply na quarter (o period) filter**, kasi tugma na ang ipinapakita sa filter at walang dapat ipaliwanag.
- Lumalabas lang ito kapag talagang may nakatagong period na hindi dahil sa filter ng user, at ayon sa dating asal ng dashboard.
- Ilapat sa **lahat ng panel ng lahat ng dashboard** na may ganitong notice (Adjustment at Charges). I-check ang Charges kung mayroon ding katumbas at gawing pareho.

## Implementasyon (V2.658)
- #1: button na may `data-report-entry="overview"` (+ hidden sa PHP kapag ibang tab); `ordesk:workspace` event mula sa tabs JS; `syncReportEntry()` sa dashboard_report_export.js. Bagong dashboard: ilagay lang ang attribute. Dorm at Audit Calendar: hindi pa (walang deck na sumasaklaw sa lahat ng tab); gawin muna ang deck.
- #2: sa shared engine `assets/adjustment_overview.js` (Adjustment + Dorm); Charges ay walang ganitong notice.

## 3. Pagpapatupad (ni Claude Code)
- Gawin itong **universal/shared**, hindi hiwalay na code kada module kung maaari (parehong helper/JS/CSS), para sa susunod na dashboard ay kusa nang kasama.
- Kapag gumawa o nag-patch ng anumang dashboard, i-check ang buong standard na ito kasama ng [[rules/report-design-checklist]] at isulat sa README ang resulta.
- Huwag baguhin ang queries, totals, filters logic, permissions o schema.
- Kapag may bago pang universal na gusto si John, idagdag dito.
