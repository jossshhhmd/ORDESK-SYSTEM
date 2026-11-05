# Implementation plan: Audit Calendar daily activities

Author: Codex, 5 November 2026. Status: approved by John and IMPLEMENTED locally as V2.777; packaged, not live.
John subsequently approved the technical plan and implementation, including additive SQL and scoped daily rollback code. Only isolated fixture SQL/data were exercised. Real hosting schema/import/undo and deployment remain owner-controlled and unexecuted.
Task checklist: tasks/calendar-daily-activities/todo.md. Shared copies: ORDESK-Vault/plans/audit-calendar-daily-activities-plan.md and audit-calendar-daily-activities-tasks.md.
Latest actual application patch is V2.777 (Codex), local/packaged not live; baseline V2.776 remains a dependency, hosting compatibility unverified. Existing tasks/plan.md and other pending specs are retained.

## Goal and scope
Import every nonblank DAILY SCHEDULE cell as one dated staff activity, including branch/reporting, H.O, RD, leave and holiday. Show it in the existing coordinator Calendar and the verified staff's own schedule without changing inventory records, report status or inventory metrics. Preserve cell text, original staff label and provenance.

## Source inspection and evidence reused
- Exact workbook/native-parser diagnosis and SHA256: approved spec and .work/calendar_daily_spec_20261105/inspection.json. November branch rows have no dates; DAILY SCHEDULE contains the actual dated activities.
- helpers/audit_calendar.php: native XLSX reader, acal_save_import_upload, acal_create_batch, acal_commit_batch, acal_calendar_payload, acal_apply_filters. Existing inventory commit replaces a year's IMPORT rows; leave this behavior separate.
- audit_calendar.php: shared role/module/CSRF POST guards; import page/preview; coordinator Calendar payload; view=mine routes to a separate field view; Calendar and field asset cache versions.
- assets/audit_calendar.js: rows/days, vis/onDay, Month/Week/Agenda/Year, byId, openRow/openDay/openForm; numeric inventory-ID lookup and inventory-only labels/status/action assumptions require a bounded sweep.
- helpers/audit_field_operations.php: af_identity, af_list and af_month use immutable linked personnel identity. The API already calls these functions; no new API route or access rule is needed.
- helpers/audit_field_view.php and assets/audit_field_operations.js: initial server fallback and AJAX month rendering are separate paths. Both must show daily text; refresh must retain it.
- Source inspection only this turn; no DB, browser, migration or live batch checks. No existing runtime tests rerun during planning.

## Proposed backend design
1. Add helpers/audit_calendar_daily.php. Reuse native ZipArchive/SimpleXML reading and upload validation. Keep daily data out of acal_parse_workbook()'s inventory row array and out of existing inventory batch payloads.
2. Add an explicit daily-only import/recovery form on the existing Import page: Read daily activities -> preview -> Commit daily activities. Clearly label the original path as Branch inventories. Users can upload the same workbook deliberately; do not automatically scan/replay stored files or invoke the inventory replacement operation.
3. Parse month header in A, the following day-number row and staff rows beneath it. Validate Gregorian dates using block year/month + day, report invalid/missing/stale cached formula values, ignore blank cells, retain cell line breaks and text apart from the existing reader's outer-whitespace cleanup. Use actual block years; selected-year mismatch is reported, never rewritten. No activity-type classifier or branch-code inference.
4. Preview shows activity totals/months, duplicate/conflict/invalid counts, original staff labels, mapping status and source coordinates. Each nonblank cell is accounted for. Structural/date/text validation errors block commit; explicitly acknowledged unresolved historical staff may remain coordinator-visible with employee_id NULL.
5. Identity: offer exact unique Directory full-name candidates, including historical records; require coordinator confirmation of mappings. No fuzzy first-name aliases, account creation or account relinking. Unresolved labels are stored verbatim and never shown in a staff-owned response. Every mapped ID is revalidated on commit. Changing an existing activity's mapping is a conflict, not an implicit reassignment.

## Proposed additive storage (requires plan/schema approval; no execution now)
Two new InnoDB tables; no ALTER/UPDATE/DELETE of existing inventory/personnel tables:

| Table | Contents and constraints |
|---|---|
| audit_cal_daily_batches | PREVIEW/COMMITTED/DISCARDED/UNDONE status; original filename and workbook SHA256; validated preview payload/summary including confirmed mappings; actor/effective-user audit metadata, timestamps and insertion receipt for rollback. |
| audit_cal_daily_activities | ID, real activity_date, source_staff_key (SHA256 of narrowly normalized original full staff label), original staff label, nullable immutable employee_id, original activity text, sheet/cell, workbook SHA256, originating batch and created-at. Unique (activity_date, source_staff_key); unique (activity_date, employee_id) for non-NULL mappings. |

- The source key is independent of row/column position and filename, so moving the same staff/day cell or renaming the file does not create a duplicate. Normalize case/outer or repeated whitespace only for identity comparison; preserve the original label/text separately. Ambiguous same-label people must be rejected for review.
- The employee/date uniqueness prevents two differently spelled labels from silently creating two entries for the same confirmed person/day. If the original label or mapping changes, preview flags the existing source/identity collision; do not auto-merge or upgrade NULL mappings.
- Text exceeding actual storage limits is rejected with a source-cell error, never truncated. Native reader formula cells use saved values; missing/error values receive explicit diagnostics, with no Excel recalculation claim.
- SQL file: migrations/audit_calendar_daily_activities.sql. Additive, rerunnable, select-database warning, table/index verification instructions. If an existing partial table is found, fail readiness and report it rather than silently repairing an unknown schema.
- Page/API reads perform readiness checks only. Missing daily schema displays an actionable availability notice; existing inventory views keep working. No automatic schema creation on normal page load.

## Commit, conflicts and rollback
- Commit only a server-stored PREVIEW batch under existing coordinator/module-manage/CSRF guards. Revalidate payload, mappings and current database conflicts inside one transaction; lock batch and relevant existing daily rows. Unique constraints also protect concurrent absent-row inserts. A concurrent collision rolls back and asks for a fresh preview.
- Identical source/date/text/mapping = skip existing activity; absent = insert; changed text/mapping or conflicting aliases = block the whole batch with an explained conflict. No automatic updates, partial success, inventory replacement or disappearance of older activities missing from a later file.
- A repeated identical upload is a no-op. Record only IDs/snapshots actually inserted by this batch in its receipt; skipped earlier rows never become owned by the new batch.
- Proposed scoped Undo daily import: explicit coordinator confirmation, transaction and batch lock; remove only receipt-matching daily rows created by that batch, and mark it UNDONE. Never remove skipped rows or inventory/assignment/field/report records. If any inserted row changed or acquired an unexpected dependency, block rollback. No bulk reset or filesystem deletion.
- This rollback is a narrowly defined future data-delete operation; approval of this plan must explicitly cover implementing it. Running recovery/undo on live still needs the owner's deliberate action and verified backup. No recovery, undo or SQL executes during this planning task.
- Existing inventory undo/discard/reset paths do not operate on daily batches. Daily discard changes only its own preview state. No persistent cross-import alias table or inline daily editor in this scope.

## Proposed frontend integration
- Add daily data as a separate activities property to the coordinator Calendar JSON at its page caller. Leave the existing acal_calendar_payload()['rows'], reports, exports and inventory aggregations unchanged.
- Merge only for Calendar display. Use explicit source kind plus a namespaced daily key, e.g. daily:123, while retaining inventory IDs for existing actions. Sweep all byId/Number(id), day-detail handlers, empty states, count labels and event buttons; daily IDs can never reach inventory edit/report/field POST actions.
- Daily cards show the assigned staff and activity text with a Daily activity source label; reuse +N more, keyboard navigation, escaped text and existing drawer/focus handling. Details show date, original label/text, mapping and sheet/cell. Read-only activity cards have no inventory Set date/Close report actions.
- Year/month, staff selection and text search apply to daily entries. Inventory-only area/company/type/status filters continue to filter inventories; a short Calendar note explains they do not filter daily activities. Text search includes the raw daily staff label/activity. Do not infer a branch or inventory status to satisfy a filter.
- Keep inventory-specific Today/late-report/Not yet scheduled rail calculations and dashboard KPIs based solely on inventory rows. Calendar counts/accessible day labels distinguish activities and inventories; do not call RD an inventory. Existing staff rail counts can include displayed events but must label their meaning clearly.
- Own staff view: extend af_list/af_month with a separate daily array scoped server-side to af_identity()['id']; reuse date grouping/month bounds. Never accept a different employee_id from the client as authority. Add read-only daily text to the server fallback and existing AJAX month rendering. Keep original inventory groups, totals and action URLs unchanged.
- CSS only if a small activity/source style is necessary; preserve desktop readability and responsive behavior. Bump all changed asset callers in audit_calendar.php and add a patch sentinel once a real runtime patch/version is allocated.

## Dependency order and task index
1. Read/preview daily cells with additive storage readiness (high-risk dates and identity first).
2. Commit/repeat/rollback the daily-only import safely.
3. Show daily activities across the coordinator Calendar views.
4. Show the same verified person's daily text in My Audit Schedule, including refresh/fallback.
5. Complete the bounded regression sweep and prepare the upload package after approval.

Each task's three-or-fewer acceptance criteria, exact files and verification command are in todo.md. Checkpoints follow tasks 2 and 4, then delivery. Work stays with the main agent; no automatic delegation is required.

## Verification: three focused scenarios, once as each approved slice becomes complete
1. Workbook/preview: exact November examples plus all 12 blocks; blank exclusion; mixed text/RD/H.O/leave retention; invalid dates and unresolved/mismatched identity diagnostics.
2. Persistence/security: isolated disposable fixtures exercise first/repeated/conflicting/concurrent imports and scoped rollback; rejected mutation without CSRF/role; own-scope request spoofing; compare pre/post inventory/manual/assignment/field/report fingerprints. No production DB and no unapproved reset.
3. Calendar contract: synthetic coordinator payload and own-staff response through the actual rendering helpers/DOM harness, all existing views/empty states/+N more/details/refresh/fallback, safe HTML escaping and source IDs; inventory KPI/export payloads unchanged. No browser automation.

Planned commands (harness files do not exist yet):
- `& 'C:\xampp\php\php.exe' '.work/calendar_daily_activities/verify.php' --scenario workbook` (scenario 1).
- `& 'C:\xampp\php\php.exe' '.work/calendar_daily_activities/verify.php' --scenario recovery` (scenario 2, explicit disposable fixture connection only).
- `node .work/calendar_daily_activities/calendar.test.cjs` (scenario 3, synthetic DOM/renderer; no browser).
- `& 'C:\xampp\php\php.exe' -l 'helpers/audit_calendar_daily.php'`; same command per changed PHP caller; `node --check assets/audit_calendar.js`; `node --check assets/audit_field_operations.js`.
- `git diff --stat -- audit_calendar.php helpers/audit_calendar.php helpers/audit_calendar_daily.php helpers/audit_field_operations.php helpers/audit_field_view.php assets/audit_calendar.js assets/audit_calendar.css assets/audit_field_operations.js migrations/audit_calendar_daily_activities.sql` plus focused diff review. No build command applies.

Scenario 3 includes the server-side own-staff scope responses and JS rendering as one contract; finish both UI tasks before running it. At delivery, use the recorded outcomes rather than rerunning unchanged checks. Repeat only if a new change/failure warrants it. If an isolated DB fixture is unavailable, report scenario 2 as unverified; do not weaken checks or claim completion. Owner manually checks actual rendering/hosting after installation.

## Exact anticipated runtime change list
New: helpers/audit_calendar_daily.php; migrations/audit_calendar_daily_activities.sql.
Modified: audit_calendar.php; assets/audit_calendar.js; helpers/audit_field_operations.php; helpers/audit_field_view.php; assets/audit_field_operations.js.
Conditional: assets/audit_calendar.css (only small event/source presentation).
Read/reuse only unless a demonstrated caller issue needs a reviewed plan amendment: helpers/audit_calendar.php, helpers/audit_personnel.php, audit_field_api.php, assets/audit_field_operations.css. No permissions, account links, dashboard charts or payment changes.

## Release, risks and approval boundary
- Before implementation: verify the current checkout/baseline and file/patch-version collisions; back up every changed file. No patch number reserved by this plan. Confirm hosting prerequisites from actual baseline evidence; local V2.776 and package names are not proof of hosting state.
- Prepare a latest-task-only Desktop folder and forward-slash ZIP, Filipino README, exact manifest/hashes, additive SQL, prerequisite/baseline limitations, asset cache/sentinel verification and backup-first installation/recovery/undo instructions. Include only this patch's changed full files; no deploy/commit or automatic migration.
- Main risks: new schema compatibility, historical name mapping, changed-text conflicts, crowded all-staff days, and inadvertently routing a daily ID to an inventory action. The slices/checkpoints explicitly cover these; unresolved live baseline stays recorded.
- Keep the supplied workbook unchanged. No dependencies added. TC KPI/chip cleanup remains a separate unapproved spec.
- Technical plan and implementation were approved and completed. A separate manual live SQL/import/undo remains the owner's decision after verified baseline/backups; no production execution by Codex.

## Planning-task completion evidence
Implementation completed: five slices, 9 runtime/SQL files, 3 focused RED/GREEN scenario groups, PHP/JS lint, targeted diff and independent five-axis recheck. Import UI was extracted into helpers/audit_calendar_daily_view.php to keep the existing page small; no extra feature. Native workbook2542 activities/12months; fixture-only DB/schema/real concurrent commits under MYSQLI_REPORT_OFF; actual own-scope/fallback and synthetic four-view/refresh checks. Package and exact limits: shared plans/V2.777-audit-calendar-daily-activities.md and .work/calendar_daily_activities/package_receipt.json. Main did not access application DB or execute hosting operations; fixture server stopped, data retained. No browser/commit/deploy. Legacy inventory-only disjoint-period behavior remains a separate follow-up.
