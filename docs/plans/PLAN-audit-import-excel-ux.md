# PLAN: Audit Calendar > Import Excel UX + Delete data (V2.867)

Source: SPEC-audit-import-excel-ux.md Rev 3, approved by John ("okay goo", 13 Nov). John's final decisions override the spec text:
- The tool is called "Delete data" (not "test data"). History event `DATA_DELETE` (11 chars). Typed confirm `DELETE DATA`. Drawer button: "Delete permanently".
- Uploaded workbook files and history rows of deleted records are KEPT.
- Rows backed by an RD/Leave request (`audit_cal_native_daily.request_id`) are blocked. Directory, accounts, settings, master lists, Transpo and time-off are never deleted.

Patch number: V2.867. NEXT.md newest is V2.866 (css `?v=2.866`, js still `?v=2.863`). Bump both to `?v=2.867` and overwrite the same files.
Schema change: NONE. All columns used already exist. Flag it if a builder finds one is needed.
DELETE CHANGE: approved by John on 13 Nov for scope (d) and the per-record delete only. Anything wider **needs John's approval**.

## Facts confirmed by grep (13 Nov)
- Daily report key (`audit_cal_daily_reports.activity_key`):
  - NATIVE: `daily:native:<id>`
  - IMPORTED: `daily:<id>`
  - Sources: helpers/audit_calendar_corrections.php:45, helpers/audit_calendar_daily.php:235. Validation regex at helpers/audit_field_reports.php:114.
- `audit_cal_assignment_instructions.source_kind` only takes `INVENTORY` and `NATIVE` (helpers/audit_calendar_instructions.php:101,112). An IMPORTED row never has instructions.
- Corrections `source_kind`: `IMPORTED` or `NATIVE` (corrections.php:57).
- `ash_record` whitelist: helpers/audit_schedule_history.php:64-65. `audit_cal_schedule_history.event` is VARCHAR(12); source_kind fits in 9.
- The KPI only counts EDIT/CANCEL (helpers/audit_schedule_kpi.php:57), so new events do not skew it. The JS label map is at assets/audit_calendar.js:460.
- `acx_rows()` (corrections.php:22-38) already returns the effective rows (correction applied) with kind_code, employee_id, request_id and instruction. Reuse it for the delete list. Do not add new SELECT SQL.
- Transpo: `audit_transpo_lines.inventory_id` points to audit_cal_inventories (helpers/audit_transpo.php:122,164). Transpo has no daily key.
- Permission: `acal_can_reset_import()` (audit_calendar.php:42; tasks/transpo-liquidation/check.php:59 pins this exact line, so do not edit it) and `acn_require_tc()` (helpers/audit_calendar_requests.php:78).

## Agent split (max 2 parallel, no file overlap)
- **ordesk-build (backend)**: tasks B1-B5. Files:
  - helpers/audit_schedule_history.php
  - helpers/audit_personnel.php
  - helpers/audit_calendar.php
  - helpers/audit_calendar_daily.php
  - helpers/audit_calendar_corrections.php
  - audit_calendar.php lines 44-285 (POST block) + ~952 (payload)
  - tasks/audit-import-excel-ux/check.php (new)
- **ordesk-ui (view/CSS/JS)**: tasks U1-U4, in parallel with build. Files:
  - assets/audit_calendar.js
  - assets/audit_calendar.css
  - helpers/audit_calendar_daily_view.php
  - helpers/audit_calendar_data_delete_view.php (new)
- **ordesk-ui, AFTER build returns**: task U5. It edits audit_calendar.php lines 457, 474-607 and 1295. Running it after build avoids a same-file conflict.
- **Contract, fixed now so both agents can start:**
  - Key format: `NATIVE:<id>` / `IMPORTED:<id>`.
  - `acx_delete_candidates($conn, array $staffIds, string $from, string $to, string $kind): array` returns `['rows' => [...], 'total' => int]`.
    - Each row: `key, date, staff_name, text, has_report, has_instruction, blocked` (blocked = '' or a reason).
    - `$kind` is one of `NATIVE|IMPORTED|BOTH`.
  - `acx_delete_permanent($conn, array $keys, array $filter = null): array` returns counts `{activities, reports, instructions, corrections}`.
  - POST actions:
    - `delete_activity_permanent` (fields `source_kind`, `source_id`, `delete_confirmation`).
    - `delete_data` (fields `keys[]`, `del_staff[]`, `del_from`, `del_to`, `del_kind`, `delete_confirmation`).
  - Payload flag: `data.canDataDelete`.
  - GET: `view=import&seg=daily|inventory|settings`, plus `del_staff[]`, `del_from`, `del_to`, `del_kind`.

## Tasks

### B1. Banner root cause: RESET_IMPORT, length guard, errno log (build, XS)
- helpers/audit_calendar.php:850: change `'DELETE_IMPORT'` to `'RESET_IMPORT'`.
- helpers/audit_schedule_history.php:65: whitelist becomes `CREATE, EDIT, CANCEL, IMPORT, UNDO_IMPORT, RESET_IMPORT, DATA_DELETE`. No reader renders BATCH events, so dropping DELETE_IMPORT from the write list is safe.
- Same file, after :65: add a one-line guard that throws LogicException when `strlen(event) > 12 || strlen(source_kind) > 9`.
- helpers/audit_personnel.php:6 and :8: before throwing, `error_log('aper_query errno ' . <errno> . ': ' . <error>)`. Use mysqli_errno/error($conn) at :6 and mysqli_stmt_errno/error($s) at :8. The user text stays the same.
- Check: php -l. check.php asserts every whitelist literal is <= 12 characters.

### B2. Clear-all orphan fix and Transpo block (build, S). Delete code: within the already approved clear-all
- helpers/audit_calendar.php:824-843 (step list of `acal_delete_imported_data`):
  - After :835, add `DELETE FROM audit_cal_assignment_instructions WHERE source_kind='INVENTORY'`, guarded by acal_table_exists. Every inventory row is deleted at :836, so these instructions would be left behind.
  - Before the transaction at :844: if `audit_transpo_lines` exists and has any row `WHERE inventory_id IS NOT NULL`, throw RuntimeException with code 409: "Transpo Liquidation lines still point to these schedules. Clear-all was stopped; nothing was deleted." Do not touch Transpo.
- audit_calendar.php:53: add `delete_activity_permanent`, `delete_data` to the ash_require_ready list.
- Check: check.php fixture (scenario 3) confirms no orphan instruction rows and that a Transpo line blocks the run.

### B3. Daily preview size pre-check and friendly errors (build, S)
- helpers/audit_calendar_daily.php:124-128 (`acd_create_batch`):
  - Encode the payload once.
  - Compare `strlen` against `@@max_allowed_packet - 65536`.
  - When too big, throw RuntimeException code 422: "This workbook is too large for this server. Split it into two halves and import each."
- audit_calendar.php:249: when the message is `Personnel database operation failed.` and the code is not one of 403/404/409/422/503, use "The database rejected the change. Nothing was saved. Please retry or contact the System Admin." Also add the two new delete actions to the friendly-text list.
- audit_calendar.php redirects: add `seg`.
  - Settings actions: :118, :125, :133, :139, :149 and :279 get `'seg' => 'settings'`.
  - Inventory actions: :108 and :112 get `'seg' => 'inventory'`.
  - The redirects at :81 and :278 already carry `daily_batch`, which forces the daily segment.
- Check: php -l. check.php asserts the oversize branch with a mocked packet value.

### B4. Shared permanent-delete helper (build, M). DELETE, approved 13 Nov
- helpers/audit_calendar_corrections.php: append after acx_save (~:110). Three functions:
  - `acx_delete_candidates()`: calls `acx_rows($conn, $from, $to + 1 day)` and filters by employee_id and kind.
    - Adds has_report: one `SELECT DISTINCT activity_key ... WHERE activity_key IN (...)`.
    - Adds has_instruction: reuse `aci_load('NATIVE', ids)`.
    - Sets `blocked = 'This came from a request. Cancel it from TC Review instead.'` when NATIVE and request_id is set.
    - Range must be 1-366 days and the date format valid. Results capped at 500.
  - `acx_delete_permanent($conn, array $keys, ?array $filter)`:
    - Calls `acn_require_tc()`. Parses `KIND:id`; 1-500 keys.
    - If `$filter` is given, every key must be in `acx_delete_candidates(filter)` and not blocked. Otherwise throw 422 "Some records are outside the filter."
    - Runs inside `aper_tx`. Per key:
      - Lock the row with `SELECT * ... FOR UPDATE`. Missing = 404. Blocked request = 409.
      - Delete `audit_cal_daily_reports WHERE activity_key=?`.
      - If NATIVE: delete `audit_cal_assignment_instructions WHERE source_kind='NATIVE' AND source_id=?`.
      - Delete `audit_cal_activity_corrections WHERE source_kind=? AND source_id=?`.
      - Delete the row itself.
      - `ash_record(source_kind => kind, source_id => id, event => 'DATA_DELETE', date_old, employee_old, place_old => text (190 chars), snapshot => row + counts)`.
    - Returns the counts. Do not touch uploads/ or history rows.
- Check: check.php scenario 1 (per-record: delete, request block, wrong confirm deletes nothing) and scenario 2 (bulk: key outside the filter rejected, forced failure rolls back, Directory/Transpo/time-off/history counts unchanged, one DATA_DELETE row per key).

### B5. POST handlers and payload flag (build, S). Permission: server-side, uses existing gates only
- audit_calendar.php: add two `elseif` branches after :118. For both:
  - Require `$canManage && acal_can_reset_import()`, else throw RuntimeException 403.
  - Typed confirm `strtoupper(trim(...)) === 'DELETE DATA'`, else 422.
  - `delete_activity_permanent` calls the helper with one key, flashes "Activity permanently deleted.", then redirects to the dashboard calendar month (same as :85-87).
  - `delete_data` passes the filter from POST, flashes "Deleted N activities, R reports, I instructions, C corrections.", then redirects to `view=import&seg=settings` with the same filter.
- CSRF is already global (`require_csrf_for_post`). Confirm the page still calls it.
- audit_calendar.php ~952: `$calPayload['canDataDelete'] = $canManage && acal_can_reset_import();`.
- Check: php -l. check.php asserts both branches contain the 403 gate (source string).

### U1. Drawer: Edit / Remove opens the Daily tab, plus "Delete permanently" (ui, S)
- assets/audit_calendar.js:767: change to `editDaily(n.dataset.dailyEdit, true)`. :419 is kept for the Branch inventory tab button (:763).
- assets/audit_calendar.js:442 (`dailyCorrection` footer): when `data.canDataDelete`, add `<button type="button" class="btn danger sm" data-daily-purge>Delete permanently</button>` after Remove.
  - Clicking it reveals an inline panel inside the form, not an overlay. The panel shows staff, date, activity, "Report: yes/no" (from the loaded report state if known, else "unknown"), a "Type DELETE DATA" input and "Delete for good" / "Keep" buttons.
  - "Delete for good" submits a separate small form built in JS: action `delete_activity_permanent`, csrf, source_kind/source_id from the `match` at :417, delete_confirmation. Pattern: the existing `acalDelForm` at :872.
- assets/audit_calendar.js:460: add `DATA_DELETE: 'Deleted permanently'` to HIST_EVENTS.
- Check: node --check assets/audit_calendar.js. Grep shows `editDaily(n.dataset.dailyEdit, true)`, and the :895 retry still passes `true`.

### U2. Daily 4-step stepper (ui, M)
- helpers/audit_calendar_daily_view.php:4-53 (whole renderer). Keep every form action and field name: `daily_upload`, `daily_file`, `daily_commit`, `mappings[...]`, `ack_unresolved`, `daily_discard`, `daily_undo`, `undo_confirmation`. Keep the gates at :5-8.
  - Step 1, File: a drop zone `<label class="acal-drop">` wrapping the real `#acd-file` input. Keep `data-busy-submit`.
  - Step 2, Review: tiles (activities, months, errors, warnings, staff labels). Errors and warnings in `<details>`. The first 40 rows go in `<details>`.
  - Step 3, Match staff: rows use `ordesk-select`. Add "Accept all suggestions" (fills only empty selects), a filter input and an "x of N matched" counter. Show the ack checkbox only when unresolved > 0.
  - Step 4, Confirm: Commit and Discard. When committed, show a result card with the existing Undo.
  - Mobile: show "Step x of 4".
- Also fix: mojibake `â€”` / `Â·` at :14, :38, :44 → `·` / `—` (UTF-8).
- JS for accept-all, filter, counter and drag-drop goes in assets/audit_calendar.js, scoped to `[data-acd-import]`. Drag-drop sets `input.files` from `DataTransfer`.
- Check: php -l. Grep shows every field name above still present.

### U3. Settings > Delete data view (ui, S)
- New helpers/audit_calendar_data_delete_view.php, function `acx_render_delete_data($conn)`.
  - Renders only when the caller passes `$canManage && acal_can_reset_import()`.
  - Filter form, GET: Staff (`ordesk-select` multiple from audit_directory), From, To (required), Kind (Both / Head Office or manual / Imported). Button: "Show matches".
  - Results from `acx_delete_candidates`: a count line and a table (first 50) with checkboxes `keys[]`, all ticked. Blocked rows show a disabled checkbox and the reason.
  - Then the "Type DELETE DATA" input and the button "Delete N records".
  - States: empty filter, no matches, helper exception shown inline as `role="alert"`.
  - Warning copy: "Deletes the activity, its staff reports with pictures, instructions and corrections. History is kept. Cannot be undone."
- Check: php -l.

### U4. CSS (ui, S)
- assets/audit_calendar.css: append the blocks below. Inline panels only; no fixed overlays.
  - `.acal-seg` segment links (horizontal scroll at <= 720px)
  - `.acal-steps`
  - `.acal-drop` (focus-visible ring, dragover state)
  - `.acal-tiles` (2 columns at <= 720px)
  - match rows as cards at <= 720px
  - `.acal-purge` inline confirm panel
- Check: no fixed positioning added.

### U5. Import page shell and segments (ui, after build) (S)
- audit_calendar.php:457 and :1295: `?v=2.867`.
- audit_calendar.php:474-475: on `view=import`, render the error flash under the new context header as `role="alert"`. Other views stay as they are.
- audit_calendar.php:478-607:
  - Context header with a "Back to Schedule" link.
  - `$seg` comes from GET (whitelist `daily|inventory|settings`). `daily_batch` forces daily; `batch` forces inventory.
  - Segment nav as real links with `aria-current`. Only one segment renders.
  - Daily segment: :482.
  - Inventory segment: :502-541 plus import history :593-607. Use the same drop zone class; shorten the copy.
  - Settings segment: :543-591 (due days, aliases, master lists, transpo rates), then `acx_render_delete_data()`, then the existing clear-all panel :484-500 inside `<details>` "Clear all imported data". It is kept unchanged apart from moving.
  - :600: add `&seg=inventory` to the "Open preview" link.
- Check: php -l. Grep shows `view=import` links still resolve and `seg=` is only read from the whitelist.

## Checkpoint (main, once)
- ONE `php -l` batch over:
  - audit_calendar.php
  - helpers/audit_schedule_history.php
  - helpers/audit_personnel.php
  - helpers/audit_calendar.php
  - helpers/audit_calendar_daily.php
  - helpers/audit_calendar_corrections.php
  - helpers/audit_calendar_daily_view.php
  - helpers/audit_calendar_data_delete_view.php
  - tasks/audit-import-excel-ux/check.php
- Plus `node --check assets/audit_calendar.js`.
- ONE run of tasks/audit-import-excel-ux/check.php:
  - It creates fixture DB `ordesk_chk_<rand>` and drops it in `finally`.
  - It runs at most 3 scenarios: (1) per-record delete + request block + bad confirm; (2) bulk filter + tamper + rollback + untouched tables; (3) clear-all RESET_IMPORT + instruction orphan + Transpo block.
  - It also asserts the history whitelist widths.
- No browser test. Staff matching is verified by John on LIVE.

## Impact / Heads-up
1. Calendar drawer convert flow (js:419, 763, 895). The default tab changes, so the Branch inventory tab button and the correction retry must still work. Check: :763 still calls `editDaily(id)` without `true`, and :895 is unchanged. Status: checked by plan.
2. KPI, My Audit Schedule, XLSX and Report tab read native/imported daily rows and reports. Counts drop by design. Missing reports and instructions are already handled as optional, because acx_rows and aci_load use LEFT/lookup logic. Check: grep `audit_cal_daily_reports` and `aci_load` callers after the build. Status: not checked deeply.
3. tasks/schedule-kpi-dashboard/check.php:105 pins `audit_calendar.css?v=2.863` and is already stale (css is at 2.866). It fails before and after this patch. Do not weaken it. Report to John that it needs a pin update; this patch leaves it alone.
4. tasks/transpo-liquidation/check.php:59 pins audit_calendar.php:42 verbatim. Do not edit that line. Status: checked.
5. Transpo rates redirects (:149, :279) and links into view=import (:600, :754, :781, :963) must keep working with segments. The default segment is daily; the redirects get `seg`. The sidebar has no view=import link (grep), so there is nothing to change there. Status: checked by plan.

## Later (not in V2.867)
- Optional scopes (a) imported schedule rows, (b) manual rows, (c) all imported daily rows, (e) one import batch. Each needs its own step builder, count UI and Transpo block, so each is bigger than one small task.
- Clear-all leaves orphaned `audit_cal_daily_reports` rows for imported daily rows (`daily:<id>`). The pre-existing gap is noted; fixing it widens an approved delete, so it **needs John's approval**.
- Fuzzy staff suggestions from aliases; field-report delete for branch inventories; chunked preview payload; activity classifier.

## Open questions
None blocking. One for John: approve the clear-all daily-report orphan cleanup in a later patch?
