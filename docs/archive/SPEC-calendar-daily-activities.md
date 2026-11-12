# Spec: Audit Calendar daily activities from the imported workbook

Status: APPROVED by John, 5 November 2026. Author: Codex.
Phase: John approved specification, technical plan and implementation. Implemented locally as V2.777 and packaged; no production schema/data/recovery execution or deployment.
Latest actual application patch: V2.777 (Codex, 5 November 2026), local/packaged, NOT deployed. Prior local baseline V2.776; hosting baseline unverified.

## Objective
Show the staff's DAILY SCHEDULE activities on their actual dates in the existing Calendar. John confirmed that both branch visits/reporting and all other nonblank activities are needed: H.O, leave, RD, holiday and other recorded text. Keep daily activities separate from branch inventory records and inventory metrics.

## Evidence and diagnosis
- Input: C:/Users/John Joshua/Downloads/#02_CALENDAR  (1).xlsx; SHA256 2ed6b2111242203d8c5dd6c741b8e5ad2fda0be9a4d145d20b537009a5ab8bcd.
- Screenshot: November 2026, System Admin acting as Glaiza Francisco, LIVE SYSTEM; empty month grid. John reports that the workbook was imported. The hosting version, committed batch and live DB contents were not inspected.
- helpers/audit_calendar.php:508-550, acal_parse_workbook(): when BRANCH INVENTORY SCHEDULE exists, it returns that sheet's rows; DAILY SCHEDULE is never read. audit_calendar.php:312 explicitly says Daily Schedule is not read yet.
- Read-only execution of the actual parser, with year 2026: 729 branch inventory rows; 320 dated January-October; 409 undated. All 56 November branch rows are undated. There are also 13 skipped no-Month rows; their correctness is outside this request.
- DAILY SCHEDULE has 12 month blocks and 115 nonempty rows. A99 is Excel serial 46327 = 2026-11-01; row 100 gives day numbers. Staff names are in column A; B onwards contain daily activity text.
- November 5 examples: F101 GLAIZA FRANCISCO = H.O 8-5; F103 HAYDEN GAYE ALMARIO = LZRO; F104 ANNE MARTINEZ = MANI; F105 JANELLE CRISPINO = MANI; F106 MARJORE POMIDA = LZRO. B101 = RD on November 1.
- acal_calendar_payload(): ds/de come only from inventory_date/inventory_end_date. assets/audit_calendar.js:112-138 expands only ds/de into days. Month alone does not create a dated event.
- Existing acal_commit_batch() replaces a year's imported inventory rows and guards linked history. Reusing that operation to recover daily activities could change existing inventories; do not do so automatically.

## Confirmed requirements and explicit assumptions
- Include every nonblank daily activity, including unknown text; retain the original text, staff label, exact date and source cell. Do not infer a branch visit, completion, arrival or report submission from descriptive text.
- One cell represents one staff/date activity, even when text contains slashes, multiple branches or times. Do not invent multiple inventory visits from a mixed cell.
- Use each block's real month/year and its day-number row; do not use today's month or overwrite years with a selected import year. Reject invalid dates and expose malformed blocks in preview.
- Blank cells produce no event. RD/leave/holiday remain visible activity text with no inventory status or count contribution.
- Existing personnel links use immutable Directory IDs. Use only verified unambiguous identity links or coordinator-confirmed mappings. Excel has spelling differences (ANNE vs screenshot ANNIE, MARJORE vs MARJORIE) and historical personnel: never guess an account/employee ID from a similar first name.
- Unresolved names/text remain visible to the authorized coordinator in preview for review; no silent drops or guessed access to another staff member's calendar.

## Calendar behavior and data contract
- Reuse existing calendar navigation, staff selection, compact events, +N more and event details. Display assigned staff plus readable activity text; details show the original activity and DAILY SCHEDULE provenance.
- Retain separate source identities for daily activities and inventory events. Same staff/date can legitimately contain both; distinguish their source. Do not merge/delete either record automatically.
- Feed daily events through the shared Calendar date/selection flow so Month, Week, Agenda and Year summaries agree. A staff filter must select that verified person's activities. Preserve current effective-role guards for coordinator versus own-staff views; authorize on the server.
- Calendar year/month and verified staff filters apply to daily activities. Inventory-only status/type/branch filters must not silently remove H.O/RD/leave. Their exact presentation will be specified in the later technical plan.
- Daily activities must not increase inventory KPIs, planned/visited branch counts, late-report counts or dashboard/report totals. A reporting activity is not proof that a report was submitted.
- Existing inventory data and its assigned staff/history remain intact. The separately pending TC KPI/chip-removal spec is not approved by this request.

## Import, persistence and safe recovery
- Preview must explicitly distinguish branch inventories from daily activities and list source months, dated/nonblank cells and unresolved identities/invalid cells before any commit.
- Persist daily activity data durably with source provenance and repeat-import duplicate protection, separate from inventory records. Exact storage/schema and duplicate/change handling belong to PLAN, with explicit schema approval before implementation if required.
- Support a deliberate preview/recovery path for the already imported workbook that adds daily data without replacing imported inventories, manual edits, assignment history or field/report updates. No automatic live backfill or delete-and-reimport advice.
- Repeated identical daily recovery must not duplicate activities. Changed/conflicting staff/date text must be shown for review, with no silent overwriting of later work. Existing inventory import/undo behavior stays protected; the daily recovery rollback contract must be concrete in the later plan.
- Schema/data execution needs a verified backup, explicit approved plan and owner-controlled deployment. This spec authorizes none of those writes.

## Tech stack and exact continuation sources
PHP/MySQLi, native ZipArchive + SimpleXML XLSX reader, vanilla JS/CSS; no new dependencies proposed.
- helpers/audit_calendar.php: acal_xlsx_read_sheet, acal_parse_workbook, acal_create_batch, acal_commit_batch, acal_calendar_payload, acal_apply_filters.
- audit_calendar.php: upload_import/commit_import guards, import preview, Calendar payload and asset cache versions.
- assets/audit_calendar.js: rows/days, vis/onDay, Month/Week/Agenda/Year, staff chips and event details.
- assets/audit_calendar.css: only if existing event styles cannot fit readable daily activity labels.
- helpers/audit_personnel.php: aper_roster and current ID-link conventions, read for reuse; no permission/account changes authorized.
- .work/calendar_daily_spec_20261105/inspect.php and inspection.json: read-only diagnosis and actual parser evidence; no DB/bootstrap/commit calls.
- SPEC-calendar-daily-activities.md: this spec; shared copy in vault plans/audit-calendar-daily-activities-spec.md. tasks/plan.md currently concerns a different dashboard task: do not overwrite it without checking status and agreeing a plan location.

## Code style
Targeted edits; preserve existing line endings and house helpers. Reuse the native reader and escaped output, prepared queries and CSRF/effective-role checks. Existing style example:
```php
[$start, $end, $invText] = acal_parse_dates($f['inv_date'] ?? null);
```
For daily parsing, the source is a month block + day column, not an inventory-date column. Do not feed H.O/RD into inventory fields to avoid introducing a separate record type.

## Commands and verification (maximum three focused scenarios)
Current diagnostic command, read-only on the workbook and writing local evidence only:
`& 'C:\xampp\php\php.exe' '.work/calendar_daily_spec_20261105/inspect.php'`
Diagnostic lint performed: `& 'C:\xampp\php\php.exe' -l '.work/calendar_daily_spec_20261105/inspect.php'` (PASS).
Future patch lint: `& 'C:\xampp\php\php.exe' -l 'helpers/audit_calendar.php'`; `& 'C:\xampp\php\php.exe' -l 'audit_calendar.php'`; `node --check assets/audit_calendar.js`.
Future focused fixture harness/commands will be defined during PLAN, using the existing native parser and a synthetic Calendar payload (no browser):
1. Workbook contract: all month blocks, exact November staff/day/text examples, blank exclusion, invalid date and unresolved-name reporting.
2. Calendar contract: November events and staff/date scope across existing views; RD/H.O/leave included; escaped text; no inventory-total changes and no extra access from name matching.
3. Persistence/recovery in isolated fixtures: initial/repeated/changed daily imports, protected existing inventories/manual/history, clear preview, transaction failure/rollback. Real DB/hosting acceptance remains owner-controlled.
No browser testing, live import, DB migration or production verification has been performed. No build pipeline applies to this PHP/vanilla JS task.

## Boundaries and risks
- Always: preserve source text/provenance, validate dates, enforce server permissions/CSRF, escape output, prepare writes, disclose unresolved mappings and test the approved change.
- Approved: spec, separate plan location, technical design and local implementation/package. Owner still confirms real staff mappings, verified hosting backups and deliberate live SQL/import/undo; none executed by Codex.
- Never: change permissions/payments, reset/delete existing data, auto-fill inventory dates from daily text, automatically re-import, deploy/commit, add unrelated dashboard/KPI changes or edit the supplied workbook.
- Risks: crowded all-staff days (reuse existing +N more/details); historical/spelling-mismatched personnel; duplicate activities versus genuine inventory events; existing import/undo scope. Plan must address these without a redesign.

## Success criteria and remaining approval
1. The exact November daily assignments above and all other nonblank activities appear on the correct date for the correct reviewed staff, with original text; blank cells do not appear.
2. Inventory KPIs and existing inventory/manual/history records do not change just because daily activities become visible; repeated daily recovery does not duplicate data.
3. Preview explicitly reports daily coverage/errors/mappings; field access remains bound to verified identities; coordinator can inspect unresolved items without guessing.
John approved all nonblank activity coverage, separate plan location and implementation. V2.777 is implemented locally and packaged on Desktop as PATCH_V2_777_Audit_Calendar_Daily_Activities.zip (9 runtime/SQL files + Filipino README + manifest). Actual checks: native workbook2542/12months, isolated MariaDB replay/conflict/schema/concurrency/security, synthetic Calendar and actual own-scope PHP/fallback, syntax and five-axis review. Browser/hosting/production SQL/import/undo/restore and real Directory mapping acceptance remain unverified. Existing tasks/plan.md retained. See shared plans/V2.777-audit-calendar-daily-activities.md and package receipt for exact evidence/dependencies; no deploy/commit.
