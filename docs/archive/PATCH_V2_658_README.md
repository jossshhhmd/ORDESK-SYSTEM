# PATCH V2.658 - Universal dashboard standard (+ V2.657 Adjustment slide fixes) - cumulative V2.653 ... V2.658

Standard applied: `ORDESK-Vault/rules/dashboard-standard-universal.md` (1. Download Report on Overview only, 2. no "Not everything is shown" notice for a quarter / period filter). The V2.657 slide fixes are included; see `PATCH_V2_657_README.md` (inside this folder) for them.

Files (replace on live, same relative path):
- assets/dashboard_report_export.js (V2.653-V2.658; shared report engine)
- assets/dashboard_report_export.css (V2.658: one rule keeping a hidden Download Report button hidden)
- assets/adjustment_overview.js (V2.657 report hook; V2.658 notice rule; shared chart engine of Adjustment and Dorm)
- assets/adjustment_tabs.js (V2.658: tells the page which tab is open)
- adjustment_report.php (Download Report button only visible on Overview; `?v=2.658` on dashboard_report_export.js/.css, adjustment_overview.js, adjustment_tabs.js)
- audit_dashboard.php (button marked as Overview entry; `?v=2.658` on dashboard_report_export.js/.css)
- dorm.php (only `?v=2.658` on adjustment_overview.js so Dorm gets the notice rule)
- helpers/dashboard_report_export.php (V2.655, PowerPoint / JPEG allowed for Adjustment)

Not changed: queries, totals, filter logic, permissions, access checks, schema, Charges dashboard code, dashboard_report_authorize.php. No SQL. No live data change.
Backups: `_codex_backups/dashboard_universal_2026-10-16/` (state before V2.658), `adjustment_slide_fixes_2026-10-16/` (before V2.657), older ones from V2.656 README. Live = V2.652.

## What changed in V2.658
1. **Download Report on Overview only (shared).** A button marked `data-report-entry="overview"` is shown only on that tab. Adjustment: it was on every tab (the button sits in the header, which is not replaced when tabs switch), so it now starts hidden on other tabs and `adjustment_tabs.js` fires `ordesk:workspace` after each tab swap; the shared `syncReportEntry()` in dashboard_report_export.js shows / hides it (CSS rule keeps `.btn` from overriding `hidden`). Charges already rendered it on Overview only (it reloads per tab); it is only marked now, so a future tab swap follows the same rule. The Audit Report deck still covers every tab (other tabs are read from hidden copies of the page), so no export is lost.
2. **"Not everything is shown" notice.** In the shared chart engine the notice (and its "Show all" button) is no longer made for a chosen quarter / period (the chips, axis and legend already show it). It still appears when groups were switched off in Graph Options ("3 of 79 locations shown" + Show all). This covers every panel of Adjustment and Dorm (same engine). Charges has no equivalent notice (searched), so nothing to change there. Checked with jsdom: quarter filter only = no notice; hidden groups = notice.
3. Versions raised to `?v=2.658`.

## Left as is, on purpose (please confirm)
- **Dorm** (tabs Overview / Occupancy / Collections / Report) and **Audit Calendar** (only a Report tab, no Overview) have a Download Report that exports the tab you are on; there is no multi-tab deck for them yet. Hiding the button off Overview would remove their export of Occupancy / Collections / Report, so they were not changed. To apply the standard there, a deck covering all tabs has to be built first (next patch, if wanted).

## Checked in code (no browser)
node --check (3 JS), php -l (all PHP files above), jsdom tests of the chart engine (default drawing identical to the old file in 360 combinations, slice numbers equal to the full chart, notice rule). NOT seen in a browser.

## Test on localhost, then live
1. Ctrl+F5. Adjustment Report: Download Report visible on Overview; click Trends / Location & Company / Analysis / Management: button disappears; back to Overview: it returns. Open a tab directly by URL (workspace=trends): no button. Charges: Overview has it, other tabs not.
2. Pick Q1-Q3 in a panel's Graph Options: no yellow notice. Untick a location / group: notice with "x of N shown" and Show all.
3. Download Report from Overview: all slides (all five tabs), see V2.657 README checklist. Then download test slides to Desktop\test-slides.
4. Dorm and Audit Calendar still open their report.

## Upload to live (CloudPanel File Manager / SFTP)
Back up the 8 current live files, overwrite at the same paths, hard refresh.

## Rollback
Put the 8 backed-up files back, hard refresh.
