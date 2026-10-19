# ORDESK V2.677 — Charges Report customization and quarterly colors

## Baseline and prerequisites

The Obsidian handoff identifies V2.675 as the latest completed local patch and V2.652 as the last confirmed live version. The current local shared export script also contains V2.676 work in progress, so V2.677 avoids reusing that number. This ZIP contains complete replacement files copied from the current local checkout; it includes its existing shared export work. Before uploading, bring the live system through the V2.675 cumulative baseline and compare the shared export file with any newer work on your server.

## Changed files

- `assets/charges_overview.js` — stable group and year series identities; clear quarter captions and legends; group colors for line charts; readable default of three groups in dense Branch / Area line views; selected periods and groups exposed to the report snapshot.
- `assets/charges_overview.css` — readable legend explanation that wraps on narrow screens.
- `assets/dashboard_report_export.js` — report preview/fallback and Excel use selected quarter series and visible groups; quarter values, sorting, shares, and year/group colors agree with the dashboard. The report editor shows group color pickers when an Area/Branch line chart is selected.
- `audit_dashboard.php` — cache version 2.677 for the three changed assets.

No SQL or database change is required. Financial calculations, source queries, and access checks are unchanged.

## Install

1. Confirm the required baseline above is already installed. The last confirmed live version in Obsidian is V2.652.
2. Back up the four current live files listed above, preserving their relative paths. Keep the backup outside the upload folder.
3. Upload the four files from this ZIP to the same paths under the ORDESK project root, replacing the existing files.
4. Reload the Audit Charges Dashboard with a hard refresh so the 2.677 asset URLs load.

To roll back, restore the four backed-up files together and hard refresh. Do not run a database rollback.

## Verification

- `node --check` passed for both changed JavaScript files; `php -l` passed for `audit_dashboard.php`.
- A focused Node fixture passed single-quarter, multiple-quarter, empty-quarter, stable series identity after reordering, quarter values, configured year/group colors, share denominators, sort order, and quarter-specific report/Excel snapshot columns.
- The existing localhost route responded but showed a login page. No authenticated Audit session or usable browser automation surface was available. The four chart types in each panel, responsive appearance, browser console, real data, and actual PPTX/PDF/PNG/JPEG/XLSX downloads remain untested. Validate these after installation before considering the visual/export work complete.

Suggested live check: as Audit, test Bar, Horizontal Bar, Line, and Table for both panels; Q1 only and Q1+Q3; Amount, Records, and Both; custom year/group colors; changed filters and sort; reset and reload; empty and dense results; Preview and each enabled download format. Confirm each visible quarter value against the table and Excel column, and check the browser console for errors.
