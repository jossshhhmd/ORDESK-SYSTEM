# SPEC: Audit Calendar Download Report fix (audit-calendar-download-report)

Status: APPROVED by John (2026-11-13). Open-question answers recorded below (all = recommended).
Date: 2026-11-13

## Goal
Make the Audit Calendar Dashboard "Preview & Download Report" as clean as the Charges one:
every selected section lands on its own readable slide(s) with no overlap, no internal
code text shown to the user, a correct KPI Summary slide, and a left panel whose last
sections are never hidden by the Update Preview button. Reuse the shared export engine
(`assets/dashboard_report_export.js` / `.css`); no new report engine.

## Users
- Audit coordinators / admins who download the Audit Calendar Dashboard as PDF / PNG / Excel
  (Schedule KPI sections only for coordinators: `audit_calendar.php:1231`, keep as is).
- Indirect: every other module using the same dialog (Charges, Adjustment, Dorm, Audit Directory).

## Root causes (from the screenshot, confirmed in code)
| # | Problem | Root cause |
|---|---------|-----------|
| 1a | Note shows raw text: `DIV 1818,1147`, `cov-export-values`, `cov-plot-section cov-rank-section`, `HAYDEN ... <> ASIA ...` | `layoutNote()` `dashboard_report_export.js:4154-4161` prints the layout-check `offenders`, which are CSS class names, pixel coordinates and text-pair dumps built at `:601`, `:614`, `:625`, `:632-634`. That is a debug message (added on purpose in V2.675) shown in the user status line. |
| 1b | 9 of 12 slides flagged as tight | Custom path `renderReportPages` `:3768-3790`: only `audit_directory` gets the measured split (`partitionMeasuredRows` + strict `fit`, `:3769-3777`, `:3788`). Every other module goes through `fitSoft`, which keeps an overflowing slide as is. Audit Calendar cards are too tall for one 1080px slide, because each card holds: (a) the chart, (b) the "values" table, which the export always unfolds (`details.cov-period-values` -> `.cov-export-values`, `:3596-3606`; built for every panel in `assets/audit_calendar.js:1186-1188`), (c) for ranked panels, several stacked `.cov-rank-section` plots (`audit_calendar.js:1172-1176`), and (d) for Cancelled / Changed, a change list of up to 300 rows (`audit_calendar.js:1181-1183`). |
| 2a | Title "SummaryQuarterly · all 4 quarters" | `audit_calendar.php:1249` puts `<strong>Summary</strong><span id="acalPerCap">` side by side with no separator. They only stack because of `.mk .kpi-cap{flex-direction:column}` (`assets/audit_calendar.css:758`). The export staging is appended to `<body>` (`dashboard_report_export.js:3742-3748`), outside `.mk`, so that rule is lost and the two words run together. |
| 2b | 6th KPI card orphaned on row 2, large empty area | `fitKpi()` `:517` hard-codes 5 columns for every `.adjustment-kpi-panel`. The Audit Calendar has 6 cards, so the grid is 5 + 1 with two stretched rows. |
| 2c | Tiny "Display: Total" footer | `:3626` adds a "Display: ..." settings caption even to the KPI block, which has no display option. It is noise on a KPI slide. |
| 3 | Sticky Update Preview button covers Personnel / Daily Activities | `dashboard_report_export.css:401` makes the button `position:sticky;bottom:0` inside the scrolling `.report-options` (`css:6`, padding 20px), with no reserved space under the list. The Audit Calendar has 11 sections (the most of any module), so the last rows sit under the button. |

## What Charges does differently
- Charges cards are short (a chart plus a short period table), so `fitSoft` rarely fires.
- The Charges Audit Report layout splits with `splitRows` (`:2338-2359`): at most 9 table rows per slide, 1 rank section per slide, with " · 1 of N" added to the title.
- The Charges KPI uses `.approved-kpi-grid` at 3 columns (3 x 2), with no orphan.
- The Charges header text does not depend on page-scoped CSS.

## MVP (build now)
1. **Measured split for Audit Calendar.** In `renderReportPages` (`:3768-3790`), treat `audit_calendar` like `audit_directory`: use strict `fit` and `partitionMeasuredRows`. For each Audit Calendar card, split in this order and stop as soon as each piece fits:
   (a) chart part and values part on separate slides (chart slide keeps the title, legend and caption; the values slide is titled "<Section> · values");
   (b) ranked plots, one `.cov-rank-section` group per slide (selector `.cov-rank-section`);
   (c) values / change tables split by rows (`table tbody tr`, the default selector).
   Each slide title gets " · n of N", like Charges. Gate this on the module, so other modules keep their current path.
2. **Plain-English note** (shared `layoutNote`): drop the offender text from the status line. New text:
   " · Note: slide 9 may look crowded. Use fewer periods, or use Excel for the full list."
   (list slide numbers only, max 3, then "and N more"). The full technical detail stays in `console.warn` (`:3795`).
   The "missing Adjustment tabs" note stays as is.
3. **KPI title.** Add a visible separator so the caption reads "Summary · Quarterly · all 4 quarters" on screen and in the export. Either add an export rule in `dashboard_report_export.css` scoped to `[data-report-module="audit_calendar"] .kpi-cap` (column stack), or render the period as its own line in `audit_calendar.php:1249`. Prefer the CSS-only scoped rule.
4. **KPI grid.** In `fitKpi` `:517`, use balanced columns for `.adjustment-kpi-panel`: `rows = ceil(count/5)`, `columns = ceil(count/rows)`. Counts 1-5 and 10 are unchanged; 6 becomes 3 x 2, 7-8 become 4 + 3/4, 9 becomes 5 + 4. No orphan card.
5. **No "Display:" caption on KPI slides** (`:3626`), only when the block has no chart. Other slides keep their caption at the existing caption size.
6. **Sticky button.** Shared CSS: reserve space so the last section is reachable and never covered. Give `.report-options` a bottom padding of at least the button height plus 12px (or `scroll-padding-bottom`), and give the button a solid white band behind it (`box-shadow` / background on a wrapper) so rows do not show through. Mobile (`<=700px`, `css:10`, where `.report-options` does not scroll) keeps the button in flow.
7. **Period / section parity** (check, then fix only gaps): the dialog sections must equal the visible dashboard panels (KPI + trend/area/aud/tim/qtr + the 5 Schedule KPI panels only when `$repKpi`). Each slide caption shows the panel's own Monthly / Quarterly / Yearly period (already written into filters by `syncContext`, `audit_calendar.js:1058`). Excel sheets follow the same selection.
8. Any small non-English or label issue found in the touched lines gets fixed in the same patch (list it as "Also fixed").

## Later (not now)
- A period picker inside the dialog (the dashboard stays the source of truth, per `rules/dashboard-standard-universal.md`).
- Extending the measured split to Charges / Adjustment / Dorm (they pass today; separate topic).
- Redesigning the Cancelled / Changed slide as a summary chart only.
- PowerPoint format for Audit Calendar (the menu offers PNG / PDF / Excel only, `audit_calendar.php:1244-1246`).

## Acceptance criteria
- AC1: Quarterly, all 4 quarters, all 11 sections, PDF: the status line contains no CSS class, no coordinates and no "<>" text. In the normal case it shows no "tight spacing" note at all.
- AC2: No Audit Calendar slide overflows the 1920x1080 stage. A dense card becomes 2+ slides titled "· 1 of N".
- AC3: Slide 1 title reads "KPI Summary" / "Summary · Quarterly · all 4 quarters" with spaces. The 6 cards show as 3 x 2 with no orphan and no large empty band. There is no "Display: Total" line.
- AC4: With the dialog at 1366x768, all 11 section checkboxes can be seen and clicked. Update Preview never covers a checkbox, and still sticks while scrolling.
- AC5: Charges, Adjustment, Dorm and Audit Directory produce the same slide count as before for their default selection (except Adjustment / Dorm KPI slides with 6-9 cards, which become balanced).
- AC6: The Excel export is unchanged except the section list follows the selection. `php -l` passes on the touched PHP, and the task `check.php` (if added) passes.
- AC7: All new text is English.

## Impact / Heads-up (rules/impact-heads-up.md)
| Area | Why it can break | How to check |
|------|------------------|--------------|
| Adjustment + Dorm KPI slides (`adjustment_report.php`, `dorm.php`, `helpers/adjustment_dashboard_view.php` use `.adjustment-kpi-panel`) | The `fitKpi` column change affects 6-9 card grids | Grep each module's KPI card count; preview Adjustment + Dorm KPI slides once (not checked) |
| Charges / Adjustment / Dorm / Audit Directory status note | `layoutNote` is shared; V2.675 named offenders on purpose for debugging | Details stay in `console.warn`; check whether PowerPoint notes reuse `layoutWarnings` text (Grep `layoutWarnings` in `createPowerPoint`) (not checked) |
| Every module's dialog left panel | Sticky / padding CSS is shared (`css:6`, `css:401`, mobile `css:10`) | Short lists (Dorm) must not show a big empty gap; check the mobile stacked layout |
| Audit Directory export path | Its `:3769-3777` branch becomes a module list | Keep its comparison partition first; same slide count before and after |
| Audit Calendar screen | The KPI caption change must not alter the on-screen `.mk` layout | Prefer the export-scoped CSS; check the dashboard header once |

## Suggestions (bug-preventing, optional)
- Add `tasks/audit-calendar-download-report/check.php` (static grep-asserts): no `className` / `offenders` in `layoutNote`, `audit_calendar` in the measured-split module list, and the `fitKpi` formula.
- Make `layoutNote` take a `{slides}` object only, so future debug text cannot leak into user copy again.
- Bump `?v=` on `dashboard_report_export.js` / `.css` in `audit_calendar.php:539/1287` **and** in every other module page that loads them (same filename overwrite rule; purge Varnish).
- `dashboard_report_export.css:403` / `.js:4198` showed `Â·` / `â€¹` when read in PowerShell. This is probably only a display encoding issue (UTF-8 without BOM), but confirm the file is saved as UTF-8 (not verified).

## UI preview
Desktop (dialog):
```
+ Preview & Download Report ------------------------------------- [x] +
| Report content            | Output preview  Ready · 15 slides       |
| > View active filters     | Slide 1 of 15   < Previous  Next >      |
| [All] [Clear]             | +-----------------------------------+   |
| [x] KPI Summary           | | KPI Summary                       |   |
| [x] Inventory Trend       | | Summary · Quarterly · all 4 qtrs  |   |
| ...                       | | [Planned][Counted][Closed]        |   |
| [x] Personnel             | | [On time][Late  ][Not yet sched.] |   |
| [x] Daily Activities      | +-----------------------------------+   |
| (space)                   |                                         |
| [   Update Preview   ]    |                                         |
+-------------------------------------------- Reset  Cancel [Download] +
```
Mobile (<=700px): options stack above the preview; Update Preview sits in the flow after
"File format"; preview below; footer buttons wrap.

### Better idea (pick max 1)
1. **(Recommended)** Put "Values" tables on their own slide after each chart (MVP 1a) and cap Cancelled / Changed to 2 slides with "Full list in Excel". This keeps the PDF short and readable.
2. Add an "Include value tables" checkbox in the dialog (default on), so managers can get a charts-only deck.
3. Show a small slide-count estimate next to each section ("~2 slides") so users see the cost before Update Preview.

## Open questions
1. Cancelled / Changed can have up to 300 change rows (= about 30 slides). Should the PDF show the full list, or cap it at the newest ~20 rows with "Full list in Excel"? (Recommended: cap.)
2. Should every chart's values table stay in the PDF (on its own slide), or appear only in Excel? (Recommended: keep it, on its own slide.)
3. Is it OK that the balanced KPI grid also changes Adjustment / Dorm KPI slides that have 6-9 cards (no more orphan card there either)?
4. Is it OK that the status line for ALL modules stops naming technical elements (details only in the browser console)?

## Decisions (John, 2026-11-13, all = recommended)
1. Cancelled / Changed in PDF: cap newest ~20 rows + "Full list in Excel" note.
2. Every chart's values table stays in the PDF, on its own slide.
3. Balanced KPI grid also applies to Adjustment / Dorm KPI slides (6-9 cards).
4. Status-line layout note drops technical details for ALL modules (details stay in browser console).