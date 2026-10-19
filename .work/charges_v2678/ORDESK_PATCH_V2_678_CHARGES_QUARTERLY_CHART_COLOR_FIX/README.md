# ORDESK V2.678 — Charges quarterly chart and color fix

## Scope

This patch updates the Audit Charges Dashboard's All Branch / Section Performance and Area / H.O Performance charts. Quarterly Bar now retains a separate bar for each selected year-quarter within each entity, even for large selections. The visible legend, bar controls, tooltips, values, and report renderer use the same stable `year__quarter` series identity. Quarter colors also apply to Horizontal Bar when **Every period** is selected. The default Q1–Q4 palette is shared between these two sections; different years receive stable shade variations. Year and metric colors remain available in modes where they control the rendered series. A dash marks a quarter with no records.

The source aggregates already provide entity-and-quarter values, so there is no SQL or calculation change. No access-control code or production data is changed.

## Files to install

- `audit_dashboard.php` — cache version `2.678` for the changed assets.
- `assets/charges_overview.js` — grouped quarterly bars, identity-based color controls and legend, sorting, and empty-quarter labels.
- `assets/charges_overview.css` — responsive quarter color controls and correct hiding of inactive controls.
- `assets/dashboard_report_export.js` — saved quarter colors, preview/report legend and bars, and quarter-specific spreadsheet columns and values.

## Installation on live hosting

1. Confirm the live installation has the preceding ORDESK patches through V2.677, or update it to that baseline first. The last confirmed live version in the Obsidian notes is V2.652; **do not apply this four-file patch alone to V2.652**. The four files in this ZIP match the completed V2.678 localhost files and include the current shared exporter edits.
2. Back up the four existing files at the same relative paths in the ORDESK web root.
3. Extract the ZIP and upload only the four source files to their matching paths. Keep `README.md` and `PATCH_MANIFEST.json` for your records.
4. Clear any web or CDN asset cache, hard refresh the Audit Charges Dashboard, and confirm its HTML requests `charges_overview.js?v=2.678`, `charges_overview.css?v=2.678`, and `dashboard_report_export.js?v=2.678`.
5. As an Audit user, test Q1 only, Q1+Q2, all quarters, distinct custom colors, entity filters, metrics, sorting, switching chart types and back, Reset, and Download Report preview and supported formats.

## Rollback

Restore the four backed-up files to their original paths, then clear the same asset caches and reload the page. The localhost prepatch backup is at `C:\xampp\htdocs\monitoring_system\_codex_backups\V2.678_charges_before_20261019_123821` and is **not** included in this ZIP.

## Verification performed

- Applied directly to active localhost `C:\xampp\htdocs\monitoring_system`; URL `http://localhost/monitoring_system/audit_dashboard.php?workspace=branch_company`.
- The three dashboard files in the earlier V2.677 ZIP matched the localhost prepatch copies; the shared exporter had newer local edits and was preserved as the baseline for this patch.
- `node --check` passed on both changed JavaScript files, `php -l` passed on `audit_dashboard.php`, and targeted diff checks found no whitespace errors.
- A Node fixture checked single and multiple quarter values, chronological labels, stable custom colors after sorting/filtering/type changes, preview color mapping, and export block quarter columns and values.
- Installed Edge rendered synthetic Q1-only, Q1+Q2, and Q1–Q4 charts in both sections. It showed separate bars, quarter/year legends, matching custom colors, no uncaught errors, and 64 bars per section for 16 entities × 4 quarters. Its automated fixture exercised all four chart types, custom color input, sorting, returning to Bar, and both color and graph reset controls.
- Apache served the three changed assets at `?v=2.678` with SHA-256 bytes matching the installed source files.

## Verification limits

The actual Audit page redirected to `login.php`, and no authenticated browser session or credentials were available. Thus the real Audit data, the production page layout and console, saved settings across an authenticated refresh, and actual PPTX/PDF/JPEG/XLSX downloads were **not** tested. The browser screenshots were produced from a synthetic fixture using the installed chart code, not from a signed-in Audit session. The Excel block test checked numeric quarter columns and values; spreadsheet visual styling was not validated.
