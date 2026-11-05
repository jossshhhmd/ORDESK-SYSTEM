---
tags: [reference, patches]
---
# Patch history index (V2.4xx - V2.6xx)

## V2.784 - Calendar activity actions (5 November 2026, Codex)
Local/Desktop packaged, not deployed; TC corrections, H.O drawer, additive history SQL; native source date reservation and live acceptance pending. [[plans/V2.784-calendar-activity-actions]].

## V2.783 - Head Office and Audit RD/Leave (5 November 2026, Codex)
Local/Desktop packaged, not deployed. 10 runtime/SQL files + README/manifest, exact baseline required. H.O/manual daily; own staff request -> exact Audit TC approve/reject; isolated checks PASS, browser/live/real-role unverified. [[plans/V2.783-head-office-rd-leave]].

## V2.709 - Audit Directory Headcount (umalis sa period lang) + chart 300px (26 October 2026)
Local, live pending. Files: audit_directory.css/.php, audit_directory_insights.js, helpers/audit_directory_history.php + _dashboard.php. [[plans/V2.709-audit-directory-chart-size-resign-check]]

## V2.708 - Pouch Branch Receive fix (24 October 2026)
Local tested, live pending. Root cause: V2.698 `helpers/barcode_requests.php` was never uploaded live, and the V2.697 caller's bool `$requireFeedback` hit `$requestId!==null`, so every Branch Receive failed with "This request needs receipt review by Stock Control." Desktop PATCH_V2_708_Pouch_Branch_Receive_Fix (+.zip, 6 entries; includes V2.701 helpers). [[plans/V2.708-pouch-branch-receive-fix]]

## V2.703 - Audit Calendar event-label hotfix (23 October 2026)
Four related runtime paths, diff-only delivery in Desktop/Codex; exact-ID full names, compact team count, shared labels/details/mobile fix. Three focused groups PASS (1485 PHP + 105 headed-browser harness checks); real October/full surnames/Glaiza/hosting remain unverified. Actual-live baseline dry-run and manual upload required. Single full checkpoint and rollback/application guidance: [[NEXT]] V2.703; adjacent hotfix README/manifest. No SQL, no data write, no production deployment.

## V2.702 - Audit Calendar assigned staff display (23 October 2026)
Localhost applied; LIVE DEPLOYMENT PENDING. Root cause: Month/Week chips and Agenda/day-list lead text rendered branch_code although saved physical/reporting names were already available. Staff-first labels now use explicit assignment snapshots, exact ACTIVE employee-ID fallback for blank snapshots, and preserved historical imported names; no guessed employee/account links. Click details show Branch name/code, all Assigned staff, Physical count and Reporting. Full branch names come only from the established optional Audit master-table sources; absent/conflicting names read Not available. Month names wrap; Year density behavior and status/type/multi-day/+N more/ID filters remain.
Runtime: audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css; scoped ARCHITECTURE.md and DESIGN.md updated. Sentinel patch-v2.702; JS/CSS ?v=2.702. No SQL/schema/business-data/permission/save/import/report change, only additional display reads. Prerequisite: V2.689 Calendar/personnel runtime + V2.688 schema marker 2688 and installed shared helpers. Four current dependencies present/clean, hashed in manifest and omitted; no missing hosting dependency proven or cumulative resend.
PASS: 2 PHP lint, JS node check; three focused groups: real read-only payload and 8 table hashes (723 schedules, 261 with names), isolated synthetic assignment/history/master/fallback/filter fixtures (scratch removed), actual Calendar closure in Node synthetic DOM (28 assertions: text/click/details/escaping/mobile default/multi-day/filters + static cache/guards/wrapping). PHP groups 2191 assertions. JS harness corrected selected week and full click-listener dispatch before final pass; passed DB groups not repeated. No browser geometry/screenshots, real Glaiza login/account/live permissions, actual hosting names/assignments/upload, interactive save/import or report/download runtime validation. Local has no exact Glaiza Francisco AUDIT account, no assignment links and no full branch-name source; not evidence of missing hosting data. Existing snapshots remain authoritative; missing names are not fabricated.
Delivery: Desktop/PATCH_V2_702_Audit_Calendar_Assigned_Staff folder + .zip; exactly audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css, ARCHITECTURE.md, DESIGN.md, PATCH_V2_702_README.md, PATCH_MANIFEST.json. ZIP CRC/forward-slash paths/hash/bytes/final-local equality verified. Before-files: _codex_backups/V2.702_20261023/. Owner applies backup-first assets/helper then caller, follows Filipino README live checks and confirms deployment separately; rollback restores six files, no DB down migration. Last confirmed-live state is unchanged (V2.700 confirmation concerns Barcode Feedback). Next: owner verifies hosting prerequisite and real Glaiza staff/branch data and browser view; exact continuation files are the four Calendar runtime files above. Do not equate local/Node passes with real browser or live acceptance.


## V2.700 - Feedback setup/photos corrected locally (22 October 2026)
Verified full private DB export, then applied original V2.697 additive SQL: all five missing feedback tables/activation are now present locally (InnoDB, floor 13). Existing private photo storage prepared. Scoped existing recovery for BAR-20261022-1078 created one Awaiting Feedback task; repeat 0, original receipt/pouch/Branch Attachment unchanged. No historical backfill, new Receive or fabricated progress/evidence. One setup notice with no futile Retry; ready-only Open Feedback, cumulative label, effective limits, selected-photo previews and actionable errors reuse existing form/storage/security/review flow. Caller assets ?v=2.700.
Desktop [[plans/2026-10-22-barcode-installation-feedback]] records exact 10-entry PATCH_V2_700_Barcode_Feedback_Setup_Photos.zip, original prerequisite SQL/hosting setup and backup/rollback. Requires V2.699 application baseline; latest-task-only, no unchanged runtime dependency resend. Syntax/schema/backup/recovery/static/package checks pass; actual upload/application/browser/review/FPM access/hosting/restore checks UNRUN. Owner installs/tests hosting; live confirmation unchanged.


## V2.698 correction - local complete, owner verification pending
V2.698 (22 October 2026), local correction only, LIVE/OWNER ACCEPTANCE PENDING: valid Branch Receive commits receipt/receiver/branch, pouch COMPLETED, checked linked Stock/Barcode delivery/history and durable feedback-required receipt note independently of feedback storage/setup. Post-commit feedback initialization uses its own transaction. Barcode Requests shows eligible missing tasks as Awaiting Feedback with effective-rights/CSRF-protected Retry Feedback; unavailable/ambiguous receipt states never imply approval/Legacy. Recovery verifies original unique destination receipt, canonical requests/quantity and inserts only missing tasks; original times, existing quantities/evidence/reviews and notification identities are retained. Receipt note eligibility survives late MAX(receipt id) activation; existing activation and genuine legacy exemptions are untouched, no blanket historical backfill. Archived completed pouches support recovery; unresolved obligations block permanent deletion. V2.696 reference search/filters/tabs/automatic state and unchanged V2.697 assets are preserved. No new SQL; existing V2.697 feedback setup is needed only for feedback actions.

Desktop: `C:\Users\John Joshua\Desktop\PATCH_V2_698_Pouch_Receive_Feedback_Recovery.zip` (12 entries: 5 changed runtime PHP, 5 changed root guides, Filipino README and SHA-256 manifest). Requires V2.697 application/V2.696 prerequisites; no unchanged dependency or full/cumulative resend. Local backup: `_codex_backups/V2.698_20261022/`. PHP lint and static/package checks only; no local application/browser/database/migration/upload/concurrency tests, no business-data mutation or hosting deployment. Actual readiness cause and runtime/visual behavior remain unverified. Owner-run groups: (1) barcode-only/mixed/no-barcode receipt; (2) missing/failed setup, late activation and recovery without Receive; (3) existing partial/full feedback, retries/permissions/notifications/responsive appearance. Exact backup-first upload/SQL setup/rollback steps are in the packaged README. Last confirmed-live status remains unchanged.

The V2.697 mandatory receipt/task atomicity wording below is historical and superseded by this correction. No deployment or runtime acceptance is claimed.


Isang linya kada patch na may nakasulat sa mga docs. Para sa buong teksto: `grep -n "V2.xxx" RULES.md ARCHITECTURE.md DESIGN.md SCHEMA.md PRD.md` tapos `sed -n a,bp`. Mga patch README: `PATCH_V2_405/407/517/648-652_README`, `README_PATCH_V2_523.md`. Mas lumang history (V2.378-V2.478 Adjustment) ay nasa `/* PATCH V2 xxx */` comments sa taas ng `adjustment_report.php`.

| Version | Ano | Saan nakasulat |
|---|---|---|
| V2.707 | Audit Directory Dashboard: Headcount (period-end) / Movement (events) mula sa iisang PHP model, Charges KPI + chart engine (walang Stacked/Area), status ledger + Backfill Dates, isang slide ang status card; local tested, live pending (Claude Code, 23 Okt) | [[plans/V2.707-audit-directory-dashboard-history]]; Desktop/PATCH_V2_707_Audit_Directory_Dashboard |
| V2.706 | Audit Directory complete UI/UX (6 KPI, Employee Status Report, tenure, Graph Options, Directory grid/profile) + additive SQL awol/termination date; local only, live pending (Codex, 23 Okt) | NEXT, [[plans/V2.695-audit-directory-ui]], [[system design]]; Desktop/PATCH_V2_706_Audit_Directory_LIVE_UPLOAD |
| V2.705 | Audit account linking hotfix (Employee Code links, My Audit Team, acting staff schedule, mobile menu); local only (Codex, 23 Okt) | NEXT, [[modules/audit-calendar]]; Codex/PATCH_V2_705_..._LIVE_UPLOAD |
| V2.704 | Audit Field Operations: mobile staff status Scheduled→Count Completed, coordinator monitor + additive SQL; local only (Codex, 23 Okt) | NEXT, [[modules/audit-calendar]]; Codex/PATCH_V2_704_..._LIVE_UPLOAD |
| V2.701 | Installation Feedback: System Admin (direct/acting) review override; 2 helpers; local only (Codex, 23 Okt) | NEXT, [[plans/2026-10-23-admin-approval-impersonation-hotfix]] |
| V2.687 TABLE TOTAL | Total/footer sa 10 Adjustment table card + Calculation, Charges annual table; Dorm/Calendar cache lang. HIWALAY sa V2.687 Sentry (parehong numero). Codex/PATCH_V2_687 (Codex, 20 Okt) | Codex/PATCH_V2_687/VAULT_NOTE_V2_687.md, AUDIT_V2_687.md; [[plans/2026-10-23-catch-up]] |
| V2.698 | Independent pouch Receive, durable late-activation eligibility and scoped feedback recovery; local/static only, live pending | RULES, PRD, ARCHITECTURE, SCHEMA, DESIGN; barcode feedback plan/bug |
| V2.407 | Removable Split-Payment Rows | DESIGN |
| V2.411 | / V2 412 Schema Impact | SCHEMA |
| V2.413 | Schema Impact | SCHEMA |
| V2.415 | Employee Branch / Section Rule | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.416 | Time-Aware Home Greetings | DESIGN, PRD, RULES |
| V2.417 | All Records Rules | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.418 | Schema Impact | SCHEMA |
| V2.421 | Audit Records Filter Contract | DESIGN, PRD, RULES |
| V2.422 | UI/UX regression rule for filters | DESIGN, RULES |
| V2.423 | Multi-Select UI verification rule | DESIGN, RULES |
| V2.425 | Audit Branch / Section Naming Rule | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.426 | Area / H.O canonical value | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.427 | Audit Trend Naming Rule | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.428 | Audit Company Breakdown Rule | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.429 | Audit Company Breakdown Rule | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.430 | Donut Legend Formatting Rule | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.432 | Adjustment Dashboard Quarter Filter | DESIGN, PRD |
| V2.433 | Adjustment Report Dashboard Pattern Alignment | DESIGN, PRD |
| V2.516 | Contextual Adjustment dashboard downloads | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.517 | Selected visual dashboard exports (supersedes V2.516 rendering) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.518 | Current dashboard Preview & Download contract (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.519 | Dashboard presentation and independent sorting (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.520 | Shared Overview KPI sizing (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.521 | Charges KPI color correction and single desktop row (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.522 | Hide Adjustment dashboard diagnostic/help/type panels (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.523 | Adjustment Analysis Records (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.524 | Adjustment Summary Records (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.525 | Location Records and independent Analysis periods (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.526 | Adjustment graph button handling (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.527 | Analysis period identifiers (7 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.528 | Charges Report module name (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.529 | Employee Charges whole-peso display (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.530 | Hide rounding annotation (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.531 | Unified Charges Details (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.532 | Directory mapping and type categories (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.533 | Charges Details controls correction (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.534 | Restored and unified Charges Categories (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.535 | Multiple Charges Details items (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.536 | Charges Overview period comparison (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.537 | Charges Overview UI/UX polish (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.538 | Audit-approved Charges Overview (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.539 | Overview chart proportions and Display controls (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.540 | Compact trend period-value tables (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.541 | Overview spacing cleanup (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.542 | Respect selected years in Overview (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.543 | Explicit selected-year comparisons (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.544 | Compact Overview KPI breakdown (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.545 | Full-width Company Performance (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.546 | Compact Company chart sizing (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.547 | Audit Report download layout (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.548 | Report activation fix (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.549 | Report gauge preview repair (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.550 | Overview settings and report customization (8 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.551 | Audit report page grouping (8 October 2026) | ARCHITECTURE, DESIGN, PRD |
| V2.552 | Grouped detail page (8 October 2026) | ARCHITECTURE, DESIGN, PRD |
| V2.553 | Presentation graph options (9 October 2026) | ARCHITECTURE, DESIGN, PRD |
| V2.554 | Year indicators and compact Summary (9 October 2026) | ARCHITECTURE, DESIGN |
| V2.555 | Overview composition (9 October 2026) | ARCHITECTURE, DESIGN, PRD |
| V2.556 | Overview spacing (9 October 2026) | ARCHITECTURE, DESIGN |
| V2.557 | Simplified Audit Overview (9 October 2026) | ARCHITECTURE, DESIGN, PRD |
| V2.558 | Report-style Overview grid (9 October 2026) | ARCHITECTURE, DESIGN |
| V2.559 | Canonical SOUTH Area filters (9 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.560 | Branch Performance in Trends (9 October 2026) | ARCHITECTURE, DESIGN, PRD |
| V2.561 | Rank label spacing (9 October 2026) | ARCHITECTURE, DESIGN |
| V2.562 | Three-page presentation download (9 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES, SCHEMA |
| V2.564 | Audit slide fit correction | ARCHITECTURE, DESIGN |
| V2.565 | Company and line controls | ARCHITECTURE, DESIGN, PRD |
| V2.566 | Company Values and Bar default | ARCHITECTURE, DESIGN |
| V2.567 | Shared Charges Values activation | ARCHITECTURE, DESIGN |
| V2.568 | Charges expandable values and shared Graph Options | ARCHITECTURE, DESIGN |
| V2.569 | Screenshot-approved shared Graph Options | DESIGN |
| V2.570 | Functional graph Period and dataset controls | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.571 | Remove Trend Data controls | DESIGN |
| V2.572 | Category table labels on one line | DESIGN |
| V2.573 | Graph Data / Display click routing | ARCHITECTURE |
| V2.574 | Multi-period dashboard comparisons | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.575 | Final Company comparison cleanup | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.576 | Compact Category Breakdown | ARCHITECTURE, DESIGN, PRD |
| V2.577 | Overall Category gauges, period comparison below | ARCHITECTURE, DESIGN, PRD |
| V2.578 | Category Breakdown content-height card | DESIGN |
| V2.579 | Independent Overview columns and selectable comparison periods | ARCHITECTURE, DESIGN, PRD |
| V2.580 | Category period selection and SW/Ocampos vertical Bar | ARCHITECTURE, DESIGN, PRD |
| V2.581 | Visible values on every Charges vertical bar | ARCHITECTURE, DESIGN, PRD |
| V2.582 | Company KPI Scorecards (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.583 | Inline Company KPI Cards in Branch & Company (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.584 | Company KPI Cards Graph Options (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.585 | Overview without Company Performance, Download Report page 4 (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.586 | Page-first report options (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.587 | Adjustment Overview KPI cleanup (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.588 | Total Records bar on the Adjustment Overview (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.589 | Ready for Release counts as Completed in Stock Control Jobs Reports (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.590 | Cleaner Goldsmith Workspace and Actual Goldsmith panels (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.591 | Adjustment Summary rows and Graph Options (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.592 | Period picker for the Adjustment Summary (12 October 2026) | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.593 | Inventory Worksheet (IW) rows are no longer imported. They are opening-balance loads (Begbal) with no Alliance Reference Code and made up almost all UNMAPPED rows in the | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.594 | Adjustment Report load management. Prepared period summaries are now built automatically. When the dashboard needs a year whose verified summary is missing or stale (for | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.595 | Import progress counts every scanned workbook row in BOTH phases (reading and saving), because the estimate is the workbook row count. Skipped Inventory Worksheet rows pr | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.596 | Dashboard filter options show the plain value (Q1, 2026, SW, RING) instead of appending a record percentage (Q1 - 36.58%). Audit reads shares from the dashboard panels, a | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.597 | Adjustment dashboard matches the Charges dashboard layout. Every chart panel header now holds only the title, the sub line, the live state chips and one Graph Options but | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.598 | Adjustment Overview uses the same chart design as the Charges Report. Overview now shows only the KPI Cards, the Adjustment Summary and SW/Ocampos; Type of Adjustment, In | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.601 | Overview charts keep the aligned value rows under the plot, as in the Adjustment Summary and Company Performance panels: one row per metric (Qty, SKU, Records; Both shows | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.602 | Overview chart polish. The row-name column under the plot is at least 88px so RECORDS is never clipped, the checklist in Graph Options uses real equal-size 15px checkboxe | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.603 | Adjustment Summary shows the numbers and percentages above the bars. When two series share a column (Graph Data Both), every bar carries its own number and its own percen | ARCHITECTURE, DESIGN, PRD, RULES |
| V2.604 | SW/Ocampos on the Adjustment Overview now has Period (Monthly / Quarterly) and a Months / Quarters checklist, so its numbers can be limited to chosen months or quarters, | ARCHITECTURE, DESIGN, PRD |
| V2.605 | period axes show the covered months (quarters) or the year(s) (months) as a second line under the label. | ARCHITECTURE, DESIGN, PRD |
| V2.607 | The Analysis and Location & Company chart panels use the Adjustment chart engine and the Dashboard Panel Standard: Company Performance, Type of Adjustment, Reason of Adju | ARCHITECTURE, DESIGN, PRD |
| V2.608 | with three or more bars per group (Quarterly side by side) no numbers are drawn above the bars, because the bars are too narrow and the labels piled up; every value is in | ARCHITECTURE, DESIGN, PRD |
| V2.609 | names on the x axis are no longer cut to ORVIETO TRA... . Long names wrap onto up to four lines inside their own column (9px text when any name needs it, a word wider tha | ARCHITECTURE, DESIGN, PRD |
| V2.610 | a partial or flattened upload can no longer turn the Adjustment page into HTTP 500. adjustment_report.php loads helpers/adjustment_auto_prepare.php and helpers/adjustment | ARCHITECTURE, DESIGN, PRD |
| V2.611 | (1) Charts are drawn after a tab switch without a reload: the chart engine watches for the dashboard root that adjustment_tabs.js swaps in and draws the new panels, then | ARCHITECTURE, DESIGN, PRD |
| V2.612 | numbers for three or more bars per group (Quarterly side by side) are written flat, not rotated. The numbers of one group sit on staggered levels (one level per series) w | ARCHITECTURE, DESIGN, PRD |
| V2.613 | numbers over three or more bars per group no longer collide. They are placed one by one from left to right; each starts beside its own bar and is pushed outward one line | ARCHITECTURE, DESIGN, PRD |
| V2.614 | All Transacting Locations, SW/Ocampos Breakdown (Location & Company tab) and Warehouse Summary, Source Summary (Management tab) use the shared chart engine and Graph Opti | ARCHITECTURE, DESIGN, PRD |
| V2.615 | when there are too many groups for a Bar or Line chart to stay readable (under about 40px per group, for example every transacting location), the panel shows the same dat | ARCHITECTURE, DESIGN, PRD |
| V2.616 | a Bar or Line chart keeps the type the user chose. With many groups (for example 79 transacting locations) every group keeps a minimum slot (52px, or 13px per bar plus 10 | ARCHITECTURE, DESIGN, PRD |
| V2.617 | bars of the Bar chart type are 3D in the Adjustment Report and the Charges Report. A new Bar style choice in Graph Options (Extruded 3D by default, Deep block 3D, Floor g | ARCHITECTURE, DESIGN, PRD |
| V2.618 | Semi-donut charts are 3D in the Adjustment Report and the Charges Report. A separate Donut style choice in Graph Options (Tilted 3D by default, Face-on 3D, Deep block + f | ARCHITECTURE, DESIGN, PRD |
| V2.619 | every Charges Report chart panel has a Peso sign (₱) ON/OFF choice in Graph Options. OFF removes only the ₱ glyph from that panel (axis, bar/line labels, value rows, tool | ARCHITECTURE, DESIGN, PRD |
| V2.620 | Dorm module. dorm.php (views list, dashboard, records, import), helpers/dorm.php (schema, native XLSX reader, import batches, aggregations), helpers/dorm_overview.php (do | ARCHITECTURE, DESIGN, PRD, SCHEMA |
| V2.621 | Download Report for the Charges Report is a slide deck. Every panel is its own full 16:9 slide (1920x1080 stage rendered at 1.5x, JPEG q92 inside PowerPoint/PDF/JPEG so a | ARCHITECTURE, DESIGN, PRD |
| V2.622 | report slides are checked for layout before capture. The KPI slide is a 3 x 2 grid of large cards (amounts no longer run into the next column). Every slide is measured at | ARCHITECTURE, DESIGN, PRD |
| V2.623 | bar value labels in Download Report charts are drawn after all bars (never hidden behind a bar), with a white halo; total and share stack above the bar (below a negative | ARCHITECTURE, DESIGN, PRD |
| V2.624 | Adjustment Report colours work in Quarterly/Monthly side-by-side charts: Graph Options > Colors shows one picker per displayed period (Q1..Q4 or the ticked months) instea | ARCHITECTURE, DESIGN, PRD |
| V2.625 | Charges group panels have both a standing Bar and a lying Horizontal Bar (plus Line and Table). Branch / Section and Area panels open as standing Bar. In a Monthly/Quarte | ARCHITECTURE, DESIGN, PRD |
| V2.626 | Branch / Section Performance and Area / H.O show ALL branches in the panel by default: the ranking wraps into rows of 10 standing bars (fewer per row when each branch has | ARCHITECTURE, DESIGN, PRD |
| V2.627 | (1) Value Labels OFF hides only the AMOUNT written on top of bars and points; the numbers on the side axis stay, and the percent (Display % or Total + %) still shows on t | ARCHITECTURE, DESIGN, PRD |
| V2.628 | Charges bar and line charts have a Side axis choice (Amount / %) under Display. Display and Value Labels only change what is written on the bars, points and tables; the s | ARCHITECTURE, DESIGN, PRD |
| V2.629 | (1) Every dashboard panel (Charges and Adjustment) has a Year row in Graph Options: chips for every year with data, the current selection pre-selected, Apply reloads the | ARCHITECTURE, DESIGN, PRD |
| V2.630 | Branch / Section style tables (pivot) in a Monthly/Quarterly comparison: the Sort setting now works (the sort value is the first year total of the ticked periods, and Def | ARCHITECTURE, DESIGN, PRD |
| V2.631 | (1) Category Breakdown draws one card per category: a single 3D gauge (first-year share, amount in the middle, records under it) and, below it, one row per year with its | ARCHITECTURE, DESIGN, PRD |
| V2.632 | SW / Ocampos Breakdown (Bar) with ONE year selected colours the bars by group (SW and OCAMPOS each have their own colour, changeable in Graph Options > Colors); with two | ARCHITECTURE, DESIGN, PRD |
| V2.633 | Category Breakdown has one colour picker per year in Graph Options > Colors (next to its category pickers); the gauge rows, the legend chips and the mini bars follow it, | ARCHITECTURE, DESIGN, PRD |
| V2.634 | with the peso sign OFF, Charges amounts on bars, points, category cards, gauge centres and the side axis are written in full (239,035) instead of compact (239K); with it | ARCHITECTURE, DESIGN, PRD |
| V2.635 | Year row shows an order number on each chosen year, a Swap button and a Shown as 2025 -> 2026 note. | DESIGN |
| V2.637 | .aov-year-block (year title, tint, thick divider between years), Year layout control, Year colors pickers. | DESIGN |
| V2.638 | Year view control (Compare / Separate); compare series colour = year colour. | DESIGN |
| V2.640 | .opt-sec fold-away sections in Graph Options. | DESIGN |
| V2.643 | Audit Calendar uses the Dorm / Charges page grammar (hero, workspace tabs, filter shell, KPI strip, shared chart panels with Graph Options, schedule table with status pil | DESIGN, SCHEMA |
| V2.644 | Audit Calendar - Calendar tab | ARCHITECTURE, DESIGN |
| V2.645 | the Calendar design rules are now inside assets/audit_calendar.css (one file, v=2.645); the separate audit_calendar_mock.css is no longer used, so a missing or cached sec | PRD |
| V2.646 | Audit Calendar - Report tab and importer | ARCHITECTURE, SCHEMA |
| V2.647 | Audit Calendar - Report chart engine | ARCHITECTURE, SCHEMA |

## Mula sa patch README files (pinakabagong gawa)
- V2.668 (16 Okt 2026): Category slide 4 inner overflow root: guessed min-height. New measured budgets and readable category continuations; shared table/year partitions; retained pivot header labels; Adjustment KPI and company density fixes; SVG viewBox font coordinates; aggregate all-slide layout failures. JS/CSS 2.669 in four callers, DESIGN/ARCHITECTURE updated. Node/PHP syntax passed, code-only/no browser/runtime tests and no backup. ZIP: `PATCH_V2_668_Measured_Report_Content_Fit.zip`; live unverified.
- V2.667 (16 Okt 2026): universal bounded report frame for live/fallback/company/custom pages; common image/font readiness, nested-card minimum-height and single-table stretching fixes; resolution-independent 16:9 PDF pages. Five changed files: shared report JS plus four PHP cache callers (2.668). Local applied without backup; Node/PHP syntax checks passed. No runtime/browser/format tests. ZIP: `PATCH_V2_667_Universal_Report_Frame_Fix.zip`.
- V2.666 (16 Okt 2026): Charges live KPI copied dashboard ancestor boxes removed from report-stage layout (`display:contents`) so the panel starts at the content origin while preserving descendant CSS. Border-box panel height bounded. Five changed files: shared report JS and four PHP callers (`?v=2.667`). Local applied without backup/tests; live unverified. ZIP: `PATCH_V2_666_Charges_KPI_Origin_Fix.zip`.
- V2.652 (15 Okt 2026): Charges Download Report full fix (V2.648-V2.652) - slides copy ng live cards; Report pages dialog; Company KPI Cards report drawing ay hindi pa nakokopya. Files: assets/dashboard_report_export.js/.css, audit_dashboard.php. Backup: `_codex_backups/charges_settings_parity_2026-10-15/`.
- Delivery rule (16 Okt 2026): hindi na cumulative; V2.661 at susunod ay mga file lang ng patch. V2.661 delivery: Desktop PATCH_V2_661_Slide_Overflow(.zip), Kailangan muna V2.653-660.
- V2.661 (16 Okt 2026, cumulative V2.653-661): overflow guard sa report slides (contentBox/containWidth/guardOverflow), splitYears/collapseLegend para sa Charges period tables (Area/H.O, Branch/Section, Summary). File: assets/dashboard_report_export.js (?v=2.662 sa 4 pages). Code-only + jsdom mock tests. Delivery: Desktop PATCH_V2_661_No_Overflow_V2_657_to_661(.zip).
- V2.660 r2 (16 Okt 2026): SQL/README ng dashboard_user_prefs naayos (piliin muna ang DB, additive, verify steps); dpref_ensure_table ay hindi na nag-re-retry 10 min kapag walang CREATE permission; endpoint ay `{ok:false, unavailable:true}` (200) at titigil ang JS sa pag-save; dashboard_prefs.js ?v=2.661.
- V2.660 (16 Okt 2026, cumulative V2.653-660 = V2.657+658+659+660 sa iisang delivery): V2.659 auto-fit ng report slide (widenCard/refitCard sa hidden iframe para sa Charges Trend/SW-Ocampos, stretchRows lahat, parallel frames); V2.660 server-side na kulay/Graph Options (table dashboard_user_prefs runtime-created, dashboard_prefs.php, helpers/dashboard_prefs.php, assets/dashboard_prefs.js = ORDESKPrefs, data-dash-prefs sa report root, ?ordesk_ro=1 para sa hidden copy). Files: tingnan PATCH_V2_660_README. Code-only + jsdom; walang browser run. Delivery: Desktop PATCH_V2_661_No_Overflow_V2_657_to_661(.zip), pamalit sa 657/658 folders.
- V2.658 (16 Okt 2026, cumulative V2.653-658 kasama ang V2.657): universal dashboard standard - Download Report Overview lang (data-report-entry + event ordesk:workspace + syncReportEntry), tinanggal ang "Not everything is shown" para sa quarter/period filter (adjustment_overview.js). Files: assets/dashboard_report_export.js/.css, assets/adjustment_overview.js, assets/adjustment_tabs.js, adjustment_report.php, audit_dashboard.php, dorm.php (?v), helpers/dashboard_report_export.php. Dorm at Audit Calendar download ay hindi ginalaw (walang multi-tab deck). Delivery: Desktop PATCH_V2_658_Dashboard_Universal_With_V2_657(.zip).
- V2.657 (16 Okt 2026, cumulative V2.653-657): Adjustment slides fix - SVG style freeze (itim na 3D floor/overlap ay galing sa nawawalang CSS sa SVG-as-image), 79 locations hinati sa 6 slide (engine hook aov:report-view + sliceChart), plot height fit, subtitle = metric na ipinapakita, stretchRows. Files: assets/dashboard_report_export.js, assets/adjustment_overview.js, helpers/dashboard_report_export.php, adjustment_report.php (?v=2.657), audit_dashboard.php (?v=2.654). Code-only + jsdom tests; walang browser run. Delivery: Desktop PATCH_V2_657_Adjustment_Slide_Fixes(.zip).
- V2.656 (15 Okt 2026, cumulative V2.653-656): Adjustment Download Report same as Charges (Audit layout, Report pages editor, overrides). Files: assets/dashboard_report_export.js, helpers/dashboard_report_export.php, adjustment_report.php (?v=2.656), audit_dashboard.php (?v=2.654). Code-only, walang browser run. Delivery: Desktop PATCH_V2_656_Adjustment_Report_Same_As_Charges(.zip). V2.655 = PPTX/JPG allow-list para sa Adjustment.
- V2.654 (15 Okt 2026, cumulative V2.653+654): Charges Download Report - Category Breakdown slide fill (columns x card width x text zoom search, inline-style zoom). Files: assets/dashboard_report_export.js, audit_dashboard.php (?v=2.654). Code-reading + node --check lang; walang browser run. Delivery: Desktop PATCH_V2_654_Charges_Category_Slide_Fill(.zip).
- V2.648-V2.651: KPI Peso, chart Peso, Bar/Donut style, Top N, Highlight highest ay sumusunod sa dashboard; (tingnan ang PATCH_V2_64x/65x README).

- V2.662 (16 Okt 2026): shared report stage reflow sa assets/dashboard_report_export.js/.css; asset version bump sa audit_dashboard.php at adjustment_report.php. Changed-file patch `PATCH_V2_662_Reflow_To_Stage`; kailangan muna V2.653-V2.661. Offline mock gate bago ang stop-testing request; live at PNG/PDF/Excel hindi pa na-verify.
- V2.665 (16 Okt 2026): Charges KPI slide reserves heading space and fits a 3x2 grid/cards within the shared 1840x1000 stage; fallback KPI cards and shared ancestor sizing updated. Files: assets/dashboard_report_export.js plus audit_dashboard.php, adjustment_report.php, dorm.php, audit_calendar.php for JS cache 2.666. Applied directly to localhost without backup at John's request; no tests or live deployment. ZIP: PATCH_V2_665_Charges_KPI_Stage_Fit.zip. Live last confirmed V2.652.
- V2.663 (16 Okt 2026): PATCH_V2_663_Full_Page_Inner_Content.zip; six changed files: assets/dashboard_report_export.js/.css, audit_dashboard.php, adjustment_report.php, dorm.php, audit_calendar.php. Shared fit measures inner plot/table/gauge/KPI content, splits independent plots and repeated rows, and uses cached 16:9 visual pages. Cache URL 2.664. Applied to local checkout with backup; no application tests or live deployment. Live last confirmed V2.652.

- V2.664 (16 Okt 2026): report-copy font reflow resolves V2.663 slide-1 `Year · 2026` 12px failure; shared DOM/SVG label floor runs before unchanged audit. Files: assets/dashboard_report_export.js/.css and four PHP callers (JS/CSS cache 2.665). Applied to localhost; no tests, actual preview/download unverified, no live deployment. Changed-file ZIP: PATCH_V2_664_Report_Font_Reflow.zip. Live last confirmed V2.652.

- V2.677 (19 Oct 2026): Charges Branch/Area report customization and quarterly colors. Four changed files: `assets/charges_overview.js/.css`, `assets/dashboard_report_export.js`, `audit_dashboard.php`. Stable group/year identities, quarter labels/legend, selected period/group report snapshot, quarter-specific Excel/preview values. Focused Node fixture and JS/PHP syntax passed; authenticated browser and actual downloads unavailable. ZIP: `Desktop/Codex/ORDESK_PATCH_V2_677_CHARGES_REPORT_CUSTOMIZATION_FIX.zip`. Local completed baseline V2.675; live last confirmed V2.652.

<!-- CODEX_V2_679_CHARGES_EXPORT_START -->
## V2.679 - Charges Report export fix
19 Oct 2026: native applied-settings/data snapshot replay, Excel ordering/pivot/percentage fixes, Both plot/ranking/table pagination, font/space fit, empty/error/stale handling, applied-filter summaries and cached format parity. Five installed source/guide files; no SQL/live deploy. Six controlled scenarios downloaded in PDF/JPEG/PPTX/XLSX; all 102 representative PDF pages inspected, largest 43. Real Audit login/database-filter verification pending. ZIP: `C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip`. Requires current V2.678 baseline. See [[bug-log/2026-10-19-charges-export-v2679]].
<!-- CODEX_V2_679_CHARGES_EXPORT_END -->

<!-- CODEX_V2_680_CHARGES_DEPLOYMENT_START -->
## V2.680 - Complete Charges deployment bundle (19 Oct 2026)
- John confirms Charges Report/downloads work on localhost. Working source unchanged. V2.679's five source/guide files still hash-match; it omitted eight runtime dependencies changed since documented V2.652: charges_dashboard.js, charges_overview.css, dashboard_prefs.js, dashboard_report_export.css, kpi_peso.js, dashboard_prefs.php, helpers/dashboard_prefs.php and helpers/dashboard_report_export.php (asset files under assets/).
- Complete 45-file component bundle includes required Charges helpers/assets/endpoints, four export libraries and licenses; preserves current PHP asset references (2.679 JS / 2.678 Charges CSS / 2.675 shared CSS/preferences). No credentials/config/SQL or application source changes. 45 exact source hash matches, 24 localhost HTTP asset matches, 28 syntax checks, ZIP integrity/path-case checks passed. Exports not rerun for packaging only; prior V2.679 evidence retained.
- Desktop ZIP: C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_680_CHARGES_REPORT_DEPLOYMENT_COMPLETE.zip (839397 bytes; SHA256 bb6d8f9d402da6d5f3312f63bb43346cc0108e74b78843bf3423da137efae7ea). README has exhaustive upload paths, backup/rollback, cache purge and post-upload SHA256 checks. Manually upload relative to live folder containing audit_dashboard.php; do not flatten folders.
- Packaging gap VERIFIED; live root cause UNCONFIRMED. No live URL/session/server logs available; connected browser inventory empty. No live writes. Historical live V2.652 remains unverified today; do not claim current deployment version. Next: manual upload + deployed hash comparison; if still different, inspect evidence from live Console/Network/logs before any code changes. See [[bug-log/2026-10-19-charges-deployment-v2680]].
<!-- CODEX_V2_680_CHARGES_DEPLOYMENT_END -->


<!-- CODEX_V2_681_CHARGES_CUMULATIVE_START -->
## V2.681 - Verified cumulative Charges deployment (19 Oct 2026)
- Continued directly from V2.680 checkpoint. V2.679 5/5 and V2.680 45/45 packaged sources hash-match current localhost. No additional missing component dependency or new application-code defect was confirmed; working source remains unchanged.
- Supported component baseline: V2.652 application core, git a6dbae52a4b6b213c5c39300e0b9581b2d428531; unknown/custom live versions are not certified. Reconstructed 45 component files + ten unchanged core prerequisites from baseline and applied current component files in isolated .work/charges_deployment_v2681/baseline. Core comparisons allow CRLF/LF only; deployment source hashes are exact.
- Reproduced V2.652 + incremental V2.679 hazard: dashboard_prefs.js HTTP 404, charges_overview.css and dashboard_report_export.css return older bytes. This is local evidence of an incomplete deployment, not proof of hosting's installed state. The eight changed dependencies missing from V2.679 are already included by V2.680 and retained by V2.681.
- Passed this run: 48 HTTP asset byte matches (24 active + 24 isolated overlay), 28 syntax checks, exact-case/dependency/ZIP checks; actual PDF/JPEG/PPTX/XLSX downloads on patched-baseline localhost with synthetic data and stubbed authorization. All nine PDF pages rendered/visually inspected; PDF/JPEG/PPTX bytes match preview and XLSX values match snapshot; zero console/network/layout errors. Native 2/16-entity quarterly/color/no-record/numeric-zero regression rerun passes. Full earlier 102-page matrix not repeated.
- Desktop ZIP: C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_681_CHARGES_CUMULATIVE_VERIFIED.zip. Includes 45 source/guide files + seven metadata files, exact upload mapping, strict baseline, backups/rollback, read-only VERIFY_DEPLOYMENT.ps1 and evidence. No source/config/DB/role changes, SQL, test data, backups or credentials in delivery. Preserves 2.679 JS, 2.678 Charges CSS, 2.675 shared CSS/preferences URLs; no confirmed cache contributor warrants a code/version bump.
- No screenshot attachments/live URL/read session/logs supplied in this turn; browser inventory empty; actual Audit URLs redirect to login. Exact screenshot identity and real Audit role/data/settings parity remain unverified. Current hosting version unknown; do not mark deployed or resolved. User manually uploads and checks deployed hashes plus same-role Overview/Branch dashboards and all four formats. See [[bug-log/2026-10-19-charges-deployment-v2681]].
<!-- CODEX_V2_681_CHARGES_CUMULATIVE_END -->
- 19 Okt 2026 V2.680 Live Fix (Claude Code): sanhi ng "walang nagbago sa live" = V2.676 zip gawa sa Compress-Archive (backslash paths) kaya sa Linux naging file na `assets\x.js` sa root at hindi napalitan ang assets/. Desktop `PATCH_V2_680_Live_Fix` + .zip (Python zipfile, 0 backslash, unzip walang babala, 8/8 sha OK): audit_dashboard.php, adjustment_report.php, audit_calendar.php, dorm.php (?v=2.680 lang), assets/charges_overview.js/.css, dashboard_report_export.js, adjustment_overview.js. Bago: `console.info("ORDESK report build 2.680 · <file>")` sa 3 JS. Kailangan muna V2.675; walang SQL. Headless (ordesk_ro=1): SW/Ocampos quarterly+monthly saved []/luma -> 2 of 2, Clear -> save null; Adjustment 2y Qty Locations 7 slides strict OK, rows<note. Hindi na-test: live, formats, Calendar/Dorm runtime. Backup _codex_backups/V2.680_before_20261019. Pinapalitan ang V2.676/V2.679 All Pending/Codex V2.677-681 packages.
- V2.683 (19 Okt 2026): Charges Report rename cleanup ("Employee Charges" label/heading, Import error text). helpers/charges_monitoring.php, audit_dashboard.php. Kailangan muna V2.682.
- V2.686 (20 Okt 2026, Claude Code): Team Coordinator (TC) role + Audit Directory + My Audit Team. Hiningi bilang V2.685 (may V2.685 Live Fix na). 15 palit + 3 bago (audit_directory.php, audit_team.php, helpers/audit_directory.php); walang SQL (on-demand table `audit_directory`). Kailangan muna: Wala. Desktop `Claude code/PATCH_V2_686_Team_Coordinator_Audit_Directory` + .zip. [[plans/V2.686-team-coordinator-audit-directory]]

- V2.687 (20 Okt 2026): Sentry PHP monitoring sa shared bootstrap, isolated SDK 4.34.0 + dependencies, public DSN config, release/environment, request/message scrubbing at sampled request transactions. MCP-confirmed localhost error ORDESK-1, readable login.php line/source; test trigger/debug logger removed. Desktop PATCH_V2_687_Sentry_Monitoring + .zip (346 files; 339 SDK files; Kailangan muna: Wala; walang SQL). PHP/platform/ZIP checks passed. Live hosting, authenticated flows, AJAX/downloads at browser JS capture hindi na-test; transaction ingest 200 pero MCP spans wala pang result. Walang live deploy. See [[plans/V2.687-sentry-monitoring]].

- V2.688 (21 Okt 2026): local Audit Directory manpower/Remarks/Position/Assignment, Employee Code account links, profile JD, status/session revocation, ACTIVE-ID Calendar roster; 723 local historical schedules preserved. 3 isolated synthetic HTTP scenarios PASS; real-user UI/screenshots/personnel Excel/download visuals/live not verified. Desktop PATCH_V2_688_Audit_Personnel; prerequisite V2.686 over V2.683; required backed-up additive CLI migration. Huling deployed remains V2.683. See [[plans/V2.688-audit-personnel]].

- V2.689 (21 Okt 2026): English Audit personnel UI; Charges shared manpower graphs/export root + snapshot totals corrected; rerunnable canonical phpMyAdmin V2.688 SQL (same marker 2688), partial-schema guards. 3 isolated workflow scenarios + synthetic XLSX, DOM/export/prefs and SQL initial/rerun/partial/duplicate-preservation checks PASS; real personnel file, browser/mobile/slides/downloads/live not verified. Desktop `PATCH_V2_689_Audit_Personnel_Complete` + ZIP. Prerequisite V2.686 over V2.683; includes required V2.688 runtime. No production action; last confirmed deployed V2.683. See [[plans/V2.689-audit-personnel-consolidation]].

- V2.690 (21 Okt 2026): Four exact Positions from updated #04_DIRECTORY (1).xlsx; full automatic profile JD by Position; separate Job Assignment removed; compatible legacy import warning and preserved old values/obsolete Positions. Six-file latest-only Desktop PATCH_V2_690_Audit_Position_Auto_JD + ZIP; prerequisite V2.689 personnel runtime/2688 schema; no new SQL. Mapping/import/profile tests and PHP syntax PASS; actual Glaiza account match absent locally, linking/profile/count PENDING exact identity. No production change; last confirmed live V2.683. See [[plans/V2.690-audit-position-auto-jd]].

- 21 Okt 2026 V2.691: ipinatupad ang existing clean-copy rule (design-and-report-standard section I). Tinanggal ang Position helper/orphan aria reference, unnecessary technical paragraphs sa My Audit Team/profile at profile-mapping suffix sa import warning; essential guidance/validation retained, English copy. Apat na changed complete PHP files lamang: audit_directory.php, audit_team.php, helpers/audit_directory.php, helpers/audit_personnel.php. Walang logic, SQL, migration o asset changes. Kailangan muna V2.690 personnel runtime (V2.689/V2.686 prerequisites; existing schema 2688); 35 baseline hashes matched, walang proven missing dependency o resend. Desktop PATCH_V2_691_Audit_Personnel_Clean_Copy folder + forward-slash ZIP (4 PHP + Filipino README + SHA-256 manifest). Four PHP lint + three isolated synthetic render scenarios PASS; authenticated save/link/import/profile update, manpower/Calendar runtime at production NOT verified. Local completion only; no production action; huling confirmed live V2.683 unchanged. See [[plans/V2.691-audit-personnel-clean-copy]].

- V2.692 (21 Okt 2026): Audit Directory import now reads PERSONAL INFORMATION only from the supplied workbook, ignoring JOB DESCRIPTION and BRANCH INVENTORY CHECKLIST. Verified row-1 A?K headers and 14 populated rows; ACTIVE text in Resignation Date is treated as no supplied date only when Status is ACTIVE. Employee Code matching, Preview ? Confirm, blank/absent-field preservation, Position/account links, missing employees, status-disable rules and Edit preserved; no automatic accounts. Two changed complete PHP files only (audit_directory.php, helpers/audit_directory.php), no SQL/migrations/assets. Three isolated actual-parser/classifier/Confirm/Edit/repeat/blank/status scenarios PASS; two PHP lint and ZIP/manifest PASS. Local complete only; authenticated browser/upload/redirect/production and actual live existing-record integration not verified. Desktop PATCH_V2_692_Audit_Directory_Personal_Information_Import folder + forward-slash ZIP; requires installed V2.690 personnel runtime with V2.689/V2.686 prerequisites/schema 2688. No unchanged dependency resend; 35 baseline hashes matched. No original-DB personnel import or live action; scratch test DB removed. Last confirmed live remains V2.683. See [[plans/V2.692-audit-directory-personal-information-import]].

- V2.693 (21 Okt 2026): local System Admin User Control → explicit AUDIT TC/Manager Directory link review/confirm; genuine active Admin workspace only, acting sessions rejected; shared one-to-one/Employee Code conflicts + idempotency + transaction/CSRF/minimal logs; explicit Position correction, no activation, non-ACTIVE disable preserved. Three isolated actual-endpoint/profile/Staff/conflict/race scenarios + 3 PHP lint/inline JS syntax PASS. Three changed complete app files only; no SQL/assets/unchanged dependency resend; requires installed V2.692 personnel baseline/schema 2688. Desktop PATCH_V2_693_Admin_Audit_Account_Link + ZIP. Original data unchanged; scratch DB removed. Browser/live/Glaiza identity/Position/link/profile pending. User confirms account exists on live; no production action; confirmed-live V2.683 unchanged. See [[plans/V2.693-admin-audit-account-link]].

- V2.694 (21 Okt 2026): local Audit Directory inclusive Date Hired/Position/status/search filters, effective-user server preferences/reset, filtered CSV and 50-row pagination; Edit/Save returns validated original list context without injecting Employee Code, with validation drafts. Nullable Transfer Date + Manila calendar durations and valid-population averages (included n), four clickable status counts; shared report collector retained. Required rerunnable phpMyAdmin migrations/V2_694_audit_directory_transfer_date.sql; existing dashboard_user_prefs reused, no preference schema change. Three isolated HTTP/calculation/import/export scenario groups + 4 PHP lint + DOM/shared collector/signed export + SQL initial/rerun + ZIP/manifest PASS; existing records/history/preferences unchanged, scratch DB removed. No browser surface: desktop/mobile visuals and downloaded visual formats/live not verified. Desktop PATCH_V2_694_Audit_Directory_Filters_Tenure + ZIP (6 task files + 4 documents); prerequisite installed V2.693/personnel schema 2688, 26 baseline hashes matched, no missing dependency/resend. Local schema applied after private recovery export only; no production deploy/import, confirmed-live V2.683 unchanged. See [[plans/audit-directory-filters-tenure]].

## V2.695 — Audit Directory UI implementation (21 October 2026)

- Implemented locally, visual acceptance/live pending: Compact English header/actions/tabs; actual independent dashboard Position/hire scope; five responsive cross-status KPI links; ACTIVE Position chart default Horizontal with saved chart preferences retained, Not Assigned/zero positions and two-column totals; five duration metrics with exact included/excluded details and sorts; readable seven-column Directory plus full View Details; numeric-aware allowlisted ordering before pagination, saved context/CSV/page clamp. Shared exporter keeps whole Audit Directory cards first and uses unchanged stage measurement for balanced row continuations; strict Audit Directory overflow/font checks remain active. Existing unrelated-module export partitioning stays unchanged.
- Three isolated functional verification groups PASS, 3 PHP lint + 2 JS syntax PASS; actual installed chart/table/collector/workbook and signed PDF/PNG/XLSX authorization PASS. Shared measured-planner orchestration tested with a synthetic capacity callback; real stage geometry is NOT verified. Detached-table duplicate-column defect repaired and rechecked; final summary/details HTML refreshed.
- No browser surfaces; iab explicitly unavailable. Desktop/tablet/mobile appearance, keyboard interactions in a real browser, every report continuation and actual downloaded files remain UNVERIFIED. No bug-free/live-complete claim.
- No SQL/schema change/migration rerun. Requires installed V2.694 personnel runtime, existing Transfer Date, schema 2688 and prior prerequisites. 38 baseline comparisons matched; no proven missing dependency or unchanged resend. Six task files only: audit_directory.php; helpers/audit_directory_context.php; helpers/audit_directory_dashboard.php; assets/audit_directory.css; assets/audit_directory_dashboard.js (new); assets/dashboard_report_export.js (scoped report planning).
- Desktop PATCH_V2_695_Audit_Directory_UI folder + forward-slash ZIP, Filipino README, SHA-256 manifest, BASELINE.json and VERIFICATION.json. Original personnel/users/links/Calendar/log/preferences fingerprints unchanged; isolated scratch DB removed and server stopped. No production action. Last owner-confirmed live stays V2.683.
- Owner verifies V2.694 prerequisites, backs up/replaces the six exact paths, checks sentinel patch-v2.695 and asset ?v=2.695, then reviews actual desktop/mobile and report pages. Approved design, JD/checklist exclusions and unrelated history retained. See [[plans/V2.695-audit-directory-ui]].


## V2.696 — Stock Control pouch reference live search (22 October 2026)

V2.696 (22 October 2026): applied locally with affected-file backups; Stock Control-only visible reference/pouch live search below Filters & Status Overview, ~300 ms/one-character/literal matching, optional REF prefix, Additional Item references, batched read-only canonical snapshot precedence, deduped rows, complete details, counts/empty states and search/tab/branch continuity through existing automatic page updates. Three runtime files only: `pouch_delivery.php`, `helpers/pouch_contents.php`, `assets/pouch_reference_search.js`; no SQL or dependency resend. Desktop ZIP: `C:\Users\John Joshua\Desktop\PATCH_V2_696_Stock_Control_Pouch_Reference_Search.zip`. Static review, 2 PHP lint, asset/extracted-inline JS syntax and ZIP paths/CRC/bytes/SHA-256/final-local equality verified. Local application/browser/functional/visual/live checks NOT RUN by instruction; owner uploads/tests. LIVE PENDING; last owner-confirmed live remains V2.683. Reference: [[rules/live-search-standard]].


## V2.697 ? Barcode Installation Feedback (22 October 2026)

V2.697 (22 October 2026): applied locally with affected-file backups; Barcode installation feedback after verified destination Branch Receive, per actual included request/canonical sent quantity. Separate delivery RECEIVED/pouch COMPLETED; independent Awaiting Feedback/For Review/Needs Update/Partially Installed/Completed states, cumulative reported versus verified quantities, immutable submissions/photos/reviews, required update reason, effective-branch submit and existing Stock Control/Admin manage review with self-review protection. Atomic receipt/sync/task initialization and strict canonical-read errors, idempotency/row locks/version checks, legacy activation watermark, protected outside-web-root photos, independent feedback filter/live server search, revisions/notifications/counts and responsive source CSS. Mark Ready/Add to Draft Pouch, original attachment, mixed-pouch inventory rules and V2.696 reference search preserved. Archived completed pouches retain feedback; permanent deletion of feedback pouches is blocked.

Desktop ZIP: `C:\Users\John Joshua\Desktop\PATCH_V2_697_Barcode_Installation_Feedback.zip` (19 entries: 11 runtime + 1 required SQL + 5 changed root guides + Filipino README + manifest). Required additive `migrations/V2_697_barcode_installation_feedback.sql` creates five InnoDB tables and freezes a receipt-ID activation watermark; not executed. Requires installed V2.696/current approved shared runtime; local baseline hashes matched, no missing dependency proven and no unchanged/cumulative resend. New photos use an outside-web-root directory, optionally configured by ORDESK_BARCODE_FEEDBACK_STORAGE; hosting PHP permissions/limits and InnoDB engine compatibility must be verified by owner. Back up DB and each file; pause receipt/submission during SQL/file upload; dependencies/assets first, controllers last. File rollback restores exact before-files; DB/evidence must be retained and reconciled separately, no destructive down SQL.

Static code review, 9 PHP syntax checks, new JS syntax, SQL literal-bind/additive-structure checks, V2.696 baseline/reference helper/asset preservation and ZIP paths/CRC/bytes/SHA-256/final-local equality PASS. No local database connection/migration, application/HTTP/browser/login/upload/concurrency tests, real business data, responsive/photo visual checks or hosting/deployment action. Owner-run verification remains pending, maximum three groups in Filipino README. Last confirmed live stays V2.683; do not mark this live without John confirmation.

ZIP SHA-256: `a4eeb6272c1733365f0b472998a931c1534f42e4e4205084dc41b28021060998`; 330759 bytes. Local backup: `_codex_backups/V2.697_20261022/` (excluded from ZIP).

## V2.699 - confirmed feedback SQL regression corrected locally; owner verification pending
22 October 2026: V2.698 original shared Pouch retention and Barcode list SQL both fail PREPARE on installed MariaDB 10.4.32 with **1267 / HY000, Illegal mix of collations**. Exact conflicting comparison: `pouch_dispatch_items.linked_request_no` (utf8mb4_general_ci) = `barcode_requests.request_no` (utf8mb4_unicode_ci). Existing Apache traces, independent read-only metadata and PREPARE-only reproduction establish this; it is not an assumed unsupported SQL/missing-column/permission cause. The five feedback tables are separately absent in the inspected LOCAL schema. Hosting schema/state is not inspected.
Correction applied locally at `C:\xampp\htdocs\monitoring_system`: shared explicit utf8mb4/unicode_ci comparisons, safe optional read projections, distinguishable internal prepare/bind/execute/result diagnostics with errno/SQLSTATE/query fingerprint/caller and redacted quoted values; no raw SQL or stack trace in normal UI. Known quantities/submissions/photos/reviews remain independently readable through partial setup. Unknown feedback/results/counts stay unavailable, not zero/approval/Legacy. Complete-readiness and fresh locked deletion guards retain evidence/obligations, including orphan submissions/reviews. Recovery refuses to recreate a zero-progress task over existing evidence. Receipt still commits receiver/original receipt, completion, checked Stock/Barcode delivery and durable eligibility marker before independent feedback initialization; no feedback/photos/storage gate on Receive. Marker/floor/legacy boundaries, effective permissions, CSRF, ownership, idempotency/version checks, mixed inventory and original attachments remain protected by source review. Shared missing-task attention/revisions, custom access snapshot hash and automatic badges preserve unavailable states. V2.696 search/tab/branch/filter/dirty-state flow retained; JS caller cache is ?v=2.699.
Desktop: `C:\Users\John Joshua\Desktop\PATCH_V2_699_Barcode_Feedback_SQL_Recovery.zip`, 17 entries: 9 changed PHP, 1 changed JS, 5 changed root guides, Filipino README and SHA-256 manifest. Requires V2.698 application baseline (with V2.697 feature / V2.696 reference search). No new SQL or unchanged/cumulative resend; original V2.697 migration remains needed only for feedback actions and was not executed. All 10 previous V2.698 packaged source files matched installed code before editing; 8 unchanged dependencies verified and omitted. Exact backup-first per-file upload/order, original SQL prerequisite, rollback and three owner-run groups are in README. Local before-files: `_codex_backups/V2.699_20261022/`.
PASSED: source/caller/security/SQL-binding review; 9 PHP lint, 1 JS node check and 7 static inline-script extracts; 46 literal binding contracts; 22 PREPARE/parameter analyses across absent, typed task/evidence projection and unknown contexts (NO business EXECUTE); ZIP CRC/forward paths/bytes/SHA-256/final-local equality/cache/sentinels/dependencies. UNRUN/PENDING: local application/HTTP/browser/login/database functional/Receive/upload/review/concurrency/visual tests, migrations, business queries/mutations, hosting upload or live acceptance. Static/metadata/PREPARE checks are not runtime/visual verification. Owner-run groups: (1) lists/filter/count/pagination/actions with normal/missing/partial setup; (2) barcode-only/mixed/no-barcode Receive, sync, init failure and later recovery; (3) progress/retries/permissions/evidence/deletion/notifications/responsive UI. No claim of error-free/fully tested/verified live-ready. Last confirmed-live status unchanged.
ZIP SHA-256: `8575551a7b7a2c17fb56c27e7eee5e40b8c640aa1bf2e33e68e269b35f8e4103`; 338730 bytes. See [[bug-log/2026-10-22-v2698-feedback-sql-regression]].
- V2.710 (2026-10-26): Audit Directory status chart taas 400px (audit_directory.css).
- V2.711 (2026-10-26): Audit Directory Employee Status Report Position filter + chips (audit_directory_history.php, audit_directory_insights.js, audit_directory.css, dashboard_report_export.js, audit_directory.php).
- V2.714 (2026-10-26): Audit Directory Employment Duration chart types + TC insights (audit_directory.php, audit_directory.css, audit_directory_insights.js, dashboard_report_export.js). [[plans/V2.714-audit-employment-duration-chart-types]]


## V2.718 - Audit Directory period picker (27 October 2026)
<!-- V2.718-period-picker-20261027 -->
[[plans/V2.718-audit-directory-period-picker]]: Monthly/Quarterly/Yearly + Charges-style All/Clear checkbox picker for Status, Duration and Position; preference migration; period/as-of settings in Download Report. Six changed runtime files, no SQL, requires V2.714 plus its chain. Syntax/static verification only; browser, rendered formats, real data and live acceptance unverified. Changed-file package PATCH_V2_718_Audit_Directory_Period_Picker; never deployed automatically.


## V2.715-V2.717, V2.719 catch-up (27 October 2026)
- V2.715 Barcode feedback approved-status fix (kailangan muna V2.708): [[plans/V2.715-barcode-feedback-approved-status-fix]].
- V2.716 Photos needed + photo limit 50/32 MiB (kailangan muna V2.715; napalitan ng V2.717): [[plans/V2.716-barcode-feedback-photos-needed]].
- V2.717 isang photo + locked qty, 4 file (kailangan muna V2.708): [[plans/V2.717-barcode-feedback-one-photo-locked-qty]].
- V2.719 Audit Directory UI readability (kailangan muna V2.718): [[plans/V2.719-audit-directory-ui-readability]].
- V2.723 Audit Directory = Charges Summary match (na-deploy na ni John): [[plans/V2.723-audit-directory-charges-summary-match]].
- V2.724 Audit Directory kulay bawat series + Status 3D, 4 file, files lang (kailangan muna V2.723): [[plans/V2.724-audit-directory-colors-status-3d]].
Lahat local, live pending maliban sa V2.723 (live); walang browser test sa karamihan.


- V2.739: Audit Calendar tab rename + English strings (audit_calendar.php, assets/audit_calendar.js). No SQL.

- V2.741: Branch Inventory Monitoring table UI polish (header color, columns, View / Edit, Activity cell).
- V2.742: Branch Inventory Monitoring "View report" summary dialog (report + staff picture + progress updates) separate from Edit.


## V2.751 - Stock Control to Manager notifications
30 October 2026: local checked; NOT DEPLOYED. Separate configured Gmail recipient, existing pending bell plus stable own-approval confirmation, shared post-commit create/full-partial approval mail (including Telegram), safe SMTP failure, one attempt/no retry. Login/permissions/schema unchanged. Seven runtime lint and three isolated database-mock/loopback-STARTTLS groups passed; actual Gmail/DB/browser/Telegram/hosting unverified. Desktop PATCH_V2_751_Stock_Manager_Notifications folder + ZIP (11 entries); no SQL/secrets. Compare before hashes with live before upload; last confirmed-live status unchanged. Requirements, exact files, backup, evidence, rollback and owner next step: [[plans/V2.751-stock-manager-notifications]].

## V2.751 live email checkpoint - 30 October 2026
John reports live upload. Screenshot confirms REP-20261030-4828 (Stock Control 1, GAS 1 Liter) email from ordesksystem@gmail.com delivered to temporary test recipient johnjoshuaperena30@gmail.com in Spam. Sender config uses Vhost FastCGI parameters. Gmail not-spam/filter guidance given; filter completion/inbox behavior, intended Manager recipient restoration/delivery, approval confirmations and full hosting hashes remain unverified. Exposed DB/Telegram credentials require rotation; completion unconfirmed, no values stored. No agent deployment, code change or resend. Current evidence/limits/next action: [[plans/V2.751-stock-manager-notifications]].
