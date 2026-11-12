# ORDESK V2.517 — Selected visual reports and compact dashboard header

Apply over the installed V2.516 report-download patch. This package contains only changed/new files; it retains V2.516's existing helpers, PDF-lib and JSZip dependencies.

## Upload

Back up the files listed in PATCH_V2_517_MANIFEST.json. Extract the patch ZIP and upload its contents into your system root, preserving assets/vendor/report/. Upload the new html2canvas bundle/license and both report assets first, then adjustment_report.php last. Upload the updated five system guides too. Refresh the browser. No database update, npm install, server setup or CDN configuration is required. No localhost/application installation or deployment was performed.

## Use

Download Report → Include sections → Clear → check the desired cards → PNG, PDF or Excel. Select all restores all visible sections in that workspace. Each workspace keeps its own selection for the current page session. Hidden customization widgets are excluded. Selecting no sections gives a useful validation message.

- PNG/PDF now clone the actual selected dashboard cards, preserving vertical charts, ranking bars, KPI cards, titles, values, Qty/SKU rows, percentages and current colors. They do not replace visual cards with generic data tables.
- Interactive controls, sidebar, admin banner, navigation, color pickers and filter forms are excluded. Current settings appear as report metadata.
- Visual output uses a normalized desktop card width and 2× render scale (3200-pixel report width). PNG height follows its content; long multi-card reports download as numbered PNG pages in a ZIP.
- PDF uses sharp PNG images, preserves aspect ratios and keeps chart cards intact. Long lists continue as complete groups of rows with repeated card headings. PDF text is image-based; Excel supplies editable numeric data.
- Excel keeps the V2.516 structured workbook and exports only the checked sections plus provenance in Summary.
- Header title and actions use two aligned columns. Feedback sits inside the actions column instead of becoming a third flex item. Mobile actions wrap naturally and the dropdown stays within the viewport.

## Files

Changed adjustment_report.php, assets/adjustment_download_report.js and assets/adjustment_download_report.css.
New assets/vendor/report/html2canvas-1.4.1.min.js and its MIT license.
Updated RULES.md, PRD.md, ARCHITECTURE.md, SCHEMA.md and DESIGN.md with the replacement visual-export contract.

No database queries, aggregation logic, imports, record permissions, authentication or filter calculations were changed. Downloads reuse already-authorized current DOM values and V2.516's normalized report context. Visual dependencies load only after a visual download request; rendering yields between cards. No new backend endpoint, mutation or polling worker.

## Validation

PHP lint and JS syntax check passed. Isolated synthetic-browser checks passed for Adjustment Summary only in PNG/PDF/Excel, a three-selected-card PDF, and PDF rendering across all five workspaces. The single-section XLSX contained only Summary and Adjustment Summary sheets. Both + Total + % visual output and KPI-only card output were generated. Empty selection feedback and desktop/tablet/mobile dropdown bounds were checked. Export PNG/PDF previews were visually inspected, including colors, complete monthly bars and Qty/SKU rows. No JavaScript runtime errors occurred.

Live database values, actual role sessions and production asset loading remain your upload checks. Test custom colors, month/quarter choices and company/location filters with your real data. The latest source was the installed V2.516 patch lineage; no older layout or cache experiment was restored.

Rollback: restore the backed-up changed files. No database rollback is needed.
