# PLAN: audit-calendar-download-report
Spec: SPEC-audit-calendar-download-report.md (APPROVED 2026-11-13, decisions 1-4 = recommended). MVP only.
No schema / permission / payment change. No "needs John approval" tasks.
Line numbers are from the spec/Grep; re-confirm with Grep before editing (files are modified in the working tree).

## Tasks (in order)
| # | Agent | File + lines | Change | Check |
|---|-------|--------------|--------|-------|
| 1 | ordesk-build | `assets/dashboard_report_export.js` `layoutNote` ~4154-4161 | Print only plain text: " · Note: slide N may look crowded. Use fewer periods, or use Excel for the full list." Max 3 slide numbers, then "and N more". No offenders/className. Keep `console.warn` (~3795). | node --check; check.php assert 1 |
| 2 | ordesk-build | same file, `fitKpi` ~506-520 (5-col hard-code ~517) | For `.adjustment-kpi-panel`: `rows=ceil(n/5)`, `cols=ceil(n/rows)`. | check.php assert 2 |
| 3 | ordesk-build | same file, `:3626` caption | Skip "Display: ..." when block has no chart (KPI). Other slides unchanged. | check.php assert 3 |
| 4 | ordesk-build | same file, `renderReportPages` ~3768-3790 (+ `:3585`, `:3596-3606`, `:3666`) | Add `audit_calendar` to the measured-split path (`fit` + `partitionMeasuredRows`) beside `audit_directory`, keep Directory's comparison partition first. Split order: chart / values on separate slides (values titled "<Section> · values"), then `.cov-rank-section` one per slide, then `table tbody tr` rows. Titles get " · n of N". Cancelled/Changed: newest ~20 rows + "Full list in Excel" note. Gate on module. | node --check; check.php assert 4 |
| 5 | ordesk-ui | `assets/dashboard_report_export.css` ~1-10, ~401-403 | `.report-options` bottom padding >= button height + 12px (or scroll-padding-bottom); solid white band behind sticky Update Preview. Mobile `<=700px` (~10) stays in flow. Add `[data-report-module="audit_calendar"] .kpi-cap{flex-direction:column}` (or a " · " separator) for the KPI title. | Visual only by John; no browser test run |
| 6 | ordesk-ui | `assets/audit_calendar.css` ~758 (`.mk .kpi-cap`) and `audit_calendar.php` ~1249 (caption) | Only if task 5 scoped rule is not enough. Prefer no change (on-screen header must stay the same). | Grep only |
| 7 | ordesk-build | `assets/audit_calendar.js` ~1058 (`syncContext`), ~1172-1188 (rank/values/change list build) | Parity check only: sections = visible panels; period per panel; add the ~20-row cap marker/attribute for the change list if task 4 needs it. Fix gaps only. | check.php assert 5 |
| 8 | ordesk-build | cache-bust `?v=` bumps: `audit_calendar.php` 539 (css) + 1287 (js), `adjustment_report.php` 1665/2974, `audit_dashboard.php` 1158/1160, `audit_directory.php` 213/385, `dorm.php` 155/533; plus `assets/audit_calendar.css/.js` refs in `audit_calendar.php` if changed | Bump `?v=` only; same filenames (no copies). | php -l |
| 9 | ordesk-test | new `tasks/audit-calendar-download-report/check.php` (max 3 scenarios, static asserts, no DB) | S1: `layoutNote` has no `className`/`offenders`, has "may look crowded". S2: `fitKpi` balanced formula + KPI slide has no "Display:" caption. S3: `audit_calendar` in measured-split module list, `audit_directory` branch still present, `?v=` bumped in all 5 pages. | one run |

Parallel: tasks 1-4, 7, 8 (build) and 5-6 (ui) touch different files, so build + ui may run together. Tasks 1-4 are in the same JS file: one agent, sequential.

## Final checks (ONE batch)
`php -l audit_calendar.php adjustment_report.php audit_dashboard.php audit_directory.php dorm.php helpers/audit_calendar*.php` + `node --check assets/dashboard_report_export.js assets/audit_calendar.js` + `php tasks/audit-calendar-download-report/check.php`. No browser test, no screenshot.

## Impact / Heads-up
- Charges (uses shared export): `layoutNote`, caption and fitKpi are shared; check Charges is not on the new `audit_calendar` branch (module gate) and the status note reads plain. Check by Grep + check.php; slide count unchanged (not browser-checked).
- Adjustment (`adjustment_report.php`, `helpers/adjustment_dashboard_view.php`): KPI slides with 6-9 cards change to balanced columns (decision 3). Grep the card count; 1-5 and 10 unchanged.
- Dorm (`dorm.php`): same KPI change; short option lists must not gain a big empty gap from the new `.report-options` padding; check mobile stacked layout in CSS.
- Audit Directory (`audit_directory.php`, `:3769-3777` branch): keep its comparison partition first; same slide count before and after.
- `audit_dashboard.php` also loads the export JS/CSS (not in the spec): needs the `?v=` bump and the same shared-CSS check.
- PowerPoint: Grep `layoutWarnings` (`:2213`, `:3754`) in `createPowerPoint` to confirm notes do not reuse the old offender text.
- Role: Schedule KPI sections stay coordinator-only (`$repKpi`, `audit_calendar.php` ~1231): do not touch.
- Excel (`:3194` and sheet builders): must stay unchanged except selection; the row cap applies to PDF/PNG only.
- Encoding: confirm `dashboard_report_export.css/.js` stay UTF-8 (the `Â·` seen in PowerShell is probably display only).
- Varnish purge after upload (same filename overwrite rule).
