# SPEC: Audit Calendar > Import Excel redesign + clean daily import + test-data delete (DRAFT, waiting for John's approval)

Date: 2026-11-13. Patch number: next after V2.866 (likely V2.867). Check NEXT.md first; patch-history.md's newest heading is still V2.786.
Status: spec only. No plan or code yet. Do not start until John says "approve".
Rev 3:
- John's real need is to permanently remove the TEST daily activities and reports he entered on the Calendar (for example HAYDEN GAYE ALMARIO 2026-11-11, "TEST1" / report "test1"; ROSELLA CAMPOS 11 and 13 Nov).
- Scope (d) is promoted to MVP, and a per-record "Delete permanently" is added.
- Scopes (a), (b), (c), (e) are now optional.
- **All permanent-delete parts are DELETE changes and need John's explicit approval.**

## Goal
1. Make `audit_calendar.php?view=import` a short, guided page. Daily import becomes a 4-step flow. Branch inventories and Settings each get their own segment.
2. Fix the root cause of the red "Personnel database operation failed." banner.
3. Make John's workbook `#02_CALENDAR  (5).xlsx` import cleanly.
4. Fix "Edit / Remove" in the Calendar drawer, which shows no Remove button.
5. Let TC/Admin permanently delete test daily activities, their reports and their instructions: one record at a time from the drawer, or in bulk by staff and date range in Settings.

## Users
- TC and System Admin: everything, including both delete tools (`acal_can_reset_import()` plus `acn_require_tc()`, both checked on the server).
- Audit coordinators with Calendar manage access: import and soft Remove, the same as today. They never see delete markup.
- Read-only Audit users: no change.

## Root cause 1: "Personnel database operation failed." (confirmed in code, not reproduced live)
- `acal_delete_imported_data()` (helpers/audit_calendar.php:850) writes event `DELETE_IMPORT`. That is 13 characters, but `audit_cal_schedule_history.event` is `VARCHAR(12)` (migrations/V2_856_audit_schedule_history.sql:11).
- On a strict-mode database, `aper_query()` (helpers/audit_personnel.php:8) throws the generic text. It is flashed at audit_calendar.php:247-250 and printed above the hero at :475. Everything rolls back, which matches the screenshot.
- The same class is waiting in `acd_create_batch()` (helpers/audit_calendar_daily.php:127): one JSON packet against a 1 MiB `max_allowed_packet`. John's file is 665 KB, so it is fine for now.
- **Fix, with no schema change. John approved `RESET_IMPORT`.**
  - Rename the event at :850 and in the whitelist at helpers/audit_schedule_history.php:65. Readers still accept the old `DELETE_IMPORT` / `DELETE_IMPOR`.
  - `ash_record` rejects an event longer than 12 or a source_kind longer than 9.
  - `acd_create_batch` checks the payload size against `@@max_allowed_packet` and refuses with: "This workbook is too large for this server. Split it into two halves and import each."
  - `aper_query` writes the errno and error to `error_log` (the user text stays the same).
  - Flash errors render under the context header as `role="alert"`, with friendly text for generic database failures (the same pattern as line 249).

## Root cause 2: "Edit / Remove" shows no Remove (confirmed in code)
- The drawer button `data-daily-edit` (assets/audit_calendar.js:512) runs `editDaily(id)` without `fieldsOnly` (:767). At :419 that opens `openForm({activity})`.
- `openForm` opens the **"Branch inventory" tab** ("replace this daily activity with an inventory", :637), which has only Save.
- The Remove button exists only on the second tab, "Daily / Head Office activity" (`data-daily-fields`, :762 -> `editDaily(id, true)` -> :442).
- So John landed on the wrong tab. This is not a database error. The REMOVE server path (`acx_save`, helpers/audit_calendar_corrections.php:52-110) uses `acn_require_tc()`, and its history events are `CANCEL`/`EDIT`, which fit the column.
- **Fix:** `data-daily-edit` opens `editDaily(id, true)` (the Daily tab first). The Branch inventory tab is still one click away.
- **Important:** Remove is a **soft remove**. It inserts an `audit_cal_activity_corrections` row (action REMOVE) plus history (CANCEL) and keeps the original row. It does **not** clear the database, which is why the permanent delete below is needed.

## Workbook check: John's file, parsed read-only with the current parser
- Only `DAILY SCHEDULE` is read. The hidden `TRANSPO MATRIX` and `TRANSPO MATRIX (1)` sheets are ignored.
- **2,784 activities, 12 months (2026-01 to 2026-12), 0 errors, 0 warnings, 16 staff labels.** 365 weekday-name cells are skipped by design.
- Decided: RESIGN, LAST DAY, AWOL, HOLIDAY, RD and the rest import as activity text.
- Decided: the Directory and accounts exist on LIVE only. John verifies staff matching in the live preview (nothing is written until Commit), and check.php uses a fixture DB.

## MVP (build now)
1. **Import page:**
   - A context header with a back link.
   - Segments `?view=import&seg=daily|inventory|settings`, as real links, one visible at a time, default `daily`. `daily_batch` forces daily and `batch` forces inventory.
   - Settings holds due days, aliases, master lists, Transpo rates (unchanged) and **Delete test data**.
2. **Daily 4-step stepper:**
   - Steps: File (a drop zone around the real `<input type=file>`, keyboard focusable, `data-busy-submit`) -> Review (tiles; errors and warnings collapsible; first 40 rows in `<details>`) -> Match staff (`ordesk-select` with search, "Accept all suggestions" that fills only empty selects, a filter, an "x of 16 matched" counter) -> Confirm (ack checkbox only if unresolved staff remain, Commit, Discard).
   - After commit: a result card with the existing Undo.
3. **Branch inventories segment:** the same drop zone and the existing preview, commit, discard, history and Undo, with shorter copy.
4. **Drawer fix:** "Edit / Remove" opens the Daily tab, so Remove is visible.
5. **Per-record "Delete permanently (test data)"** in the same `dailyCorrection` form footer, TC/Admin only. See the delete section.
6. **Settings > Delete test data, scope (d) by staff and date range.** See the delete section.
7. **States and mobile:** not-ready, empty, not-found, busy and inline errors. At <= 720px: "Step x of 4", 2-column tiles, match rows as cards, segments scroll horizontally.
8. English only. Bump `assets/audit_calendar.css`/`.js` `?v=`, overwriting the same files.

## Delete test data (DELETE CHANGE, NEEDS JOHN'S EXPLICIT APPROVAL)
**Shared rules:**
- Server-side `acal_can_reset_import()` plus `acn_require_tc()`. CSRF through `require_csrf_for_post()`.
- One `aper_tx` transaction with the row(s) locked `FOR UPDATE`.
- `ash_record(source_kind 'BATCH' or the row's kind, event 'TEST_DELETE')` (11 characters), with a snapshot of date, staff, text and counts.
- Friendly inline error, and nothing deleted on any failure.
- One shared PHP helper (`acx_delete_permanent($conn, array $keys)`) is used by both tools below and by clear-all. No duplicated SQL.

**What one daily record removes (per record key `kind:id`):**
1. `audit_cal_daily_reports WHERE activity_key = <the record's key>`: the staff report, including its picture, which is a DB blob, not a file. The plan must confirm the exact `activity_key` format by grep (for example `daily:native:12` / `daily:12`).
2. `audit_cal_assignment_instructions WHERE source_kind=? AND source_id=?`: the work instructions ("TEST1").
3. `audit_cal_activity_corrections WHERE source_kind=? AND source_id=?`: earlier edits and soft removes.
4. The row itself: `audit_cal_native_daily` (NATIVE: Head Office / manual) or `audit_cal_daily_activities` (IMPORTED).
- **Blocked:** a NATIVE row with `request_id` (it came from an approved RD/Leave request). Message: "This came from a request. Cancel it from TC Review instead." Without the block, the request would stay approved with no calendar row.
- **Kept:** `audit_cal_schedule_history` (append-only audit trail; old rows still render with "deleted" context). Also kept: Directory, account links, settings, aliases, master items, all `audit_transpo_*`, `audit_cal_logs`, `audit_cal_time_off_requests`.

**A. Per-record button (MVP):**
- Placement: in the `dailyCorrection` footer (js:442), a `btn danger sm` "Delete permanently". It is rendered only when `data.canTestDelete`, which is a new flag set from `acal_can_reset_import()`; the server re-checks.
- Two-step confirm, inline in the same form (no overlay): the click reveals a small panel with the record summary (staff, date, activity, "has report: yes/no") and an input "Type DELETE to confirm", plus a final button.
- New POST `action=delete_activity_permanent` (fields `source_kind`, `source_id`, `delete_confirmation`). It redirects back to the same Calendar month with the flash "Test activity permanently deleted."

**B. Settings > Delete test data, scope (d) (MVP):**
- Filters (GET, no JS needed): Staff (`ordesk-select`, one or more), From / To dates (max 366 days, required), Kind (Head Office/manual, Imported, or both).
- "Show matches" lists the live count plus the first 50 matching records (date, staff, activity, report yes/no, instructions yes/no). Each row has a checkbox, all ticked by default, so John can untick real data.
- A POST with the ticked keys (re-validated on the server against the same filter, max 500 per run) and the typed confirm `DELETE TEST DATA` calls the shared helper. The flash shows the counts removed.
- Branch-inventory field reports (`audit_cal_field_events` + pictures, `audit_cal_staff_updates`) are **not** in (d) for MVP. Inventory rows and assignments are never touched by (d).

**C. Optional (build only if cheap, else Later):**
- (a) imported schedule rows, (b) manual schedule rows, (c) all imported daily activities, (e) one import batch.
- If built, these reuse the step builder from `acal_delete_imported_data()` (helpers/audit_calendar.php:819-857), add the missing `audit_cal_assignment_instructions` cleanup, and block schedule rows referenced by `audit_transpo_lines.inventory_id`.
- The existing clear-all is kept unchanged except for the `RESET_IMPORT` fix.
- **Heads-up:** clear-all does NOT delete `audit_cal_native_daily` or `audit_cal_daily_reports`, so it would not have removed John's Head Office test data either.

**Irreversible:**
- Deleted daily rows, reports (including their pictures), instructions and corrections have no in-app restore, only a database backup.
- Daily Undo cannot bring them back.
- History keeps a counts and text snapshot only.

## Later (not now)
- Fuzzy staff suggestions from the alias list (**recommended next**).
- Branch-inventory field-report test delete.
- Optional scopes (a), (b), (c), (e) if not built.
- Chunked preview payload.
- An activity classifier.

## Acceptance criteria
- On a strict DB, clear-all works and writes `RESET_IMPORT`. No raw error appears above the header.
- John's workbook previews 2,784 / 12 months / 0 errors. On LIVE, John confirms the 16 mappings before Commit.
- Segments: one visible at a time, and deep links open the right one. The file input works by click, keyboard and drag-drop.
- "Edit / Remove" opens the Daily tab, Remove is visible, and soft remove behaves as before.
- Per-record delete:
  - A non-TC user gets 403 on POST and sees no button.
  - A wrong or missing confirm deletes nothing.
  - On success, the row, its report(s), instructions and corrections are gone, and one `TEST_DELETE` history row exists.
  - A request-origin native row is blocked.
  - The Calendar no longer shows the record.
- Bulk (d):
  - Counts shown equal the rows removed.
  - Only ticked keys inside the filter are removed; tampered keys outside the filter are rejected.
  - A forced mid-way failure rolls back everything.
  - Directory, accounts, settings, master items, Transpo, time-off requests and history counts are unchanged.
- `php -l` passes, plus `tasks/<new>/check.php` on a **fixture DB** (created and dropped by the check). It covers:
  - the column-width assert for every `ash_record` literal;
  - both delete paths, including rollback and the request block;
  - parsing a sample of John's sheet shape.

## Impact / Heads-up
- **Calendar JS** (assets/audit_calendar.js:414-443, 512, 762-767, 870-871): changing the default tab affects the convert-to-inventory flow (`data-daily-branch`, `activityDrafts`, `correctionRetry` at :895). Check: the convert flow still opens from the tab, and a retry after an error still reopens the right form.
- **Dashboards and KPI counts** reading `audit_cal_native_daily`, `audit_cal_daily_activities` and `audit_cal_daily_reports`: My Audit Schedule (`audit_field_view.php`, `daily_status`), `audit_schedule_kpi.php`, Calendar, Head Office, Report tab and the XLSX export (`audit_calendar_xlsx.php`). Counts drop by design. Check: grep readers, and confirm none break on a missing report or instruction row.
- **History table:** labels for `RESET_IMPORT`, `TEST_DELETE` and the old `DELETE_IMPORT`/`DELETE_IMPOR`. History for deleted rows must still render. Check: grep the event label map and `historyHtml`.
- **Transpo (V2.863):** `audit_transpo_rates_view.php` moves to the Settings segment and its redirect needs `seg=settings`. `audit_transpo_lines` may reference inventory or daily days, so it is never deleted (and optional scopes block on references). Check: grep `view=import` and `inventory_id|activity` in audit_transpo*.
- **Links and params:** `sidebar.php` and `audit_directory.php` link to view=import. Redirect params `daily_batch` and `batch` keep their names. Existing `tasks/*/check.php` may assert this page's markup. Uploads: only the optional scopes would touch `uploads/audit_calendar_imports/`. Check: grep each.

## Suggestions (bug-preventing, optional)
- The check.php assert that every `ash_record` event and source_kind literal fits its VARCHAR.
- `aper_query` errno logging.
- Mark test entries in future: a "TEST" prefix convention makes the bulk (d) filter even safer (search box later).

## UI preview
Drawer (desktop; mobile is the same, stacked):
```
Edit schedule                                   [Close ✕]
[Branch inventory] [Daily / Head Office activity*]
Date 2026-11-11   Staff HAYDEN GAYE ALMARIO   Activity: TEST1
Reason of change [Choose reason ▾]
[Remove] [Delete permanently]          [Cancel] [Save]
 ┌ Delete permanently: Hayden G. Almario · 11 Nov · report: yes ┐
 │ Removes activity, report, instructions. Cannot be undone.    │
 │ Type DELETE [________]   [Delete for good]  [Keep]           │
 └──────────────────────────────────────────────────────────────┘
```
Settings > Delete test data (desktop / mobile stacks filters):
```
Staff [Hayden, Rosella ▾]  From [2026-11-01] To [2026-11-30]  [Show matches]
3 records found
 [x] 11 Nov  HAYDEN GAYE ALMARIO  TEST1   report ✓ instr ✓
 [x] 11 Nov  ROSELLA CAMPOS       test    report ✓
 [x] 13 Nov  ROSELLA CAMPOS       test    report –
Type DELETE TEST DATA [__________]   [Delete 3 records]
> More (optional): imported rows · manual rows · import batch · clear everything
```
Import segments: see Rev 1 layout (header, segments, stepper, tiles, match table), unchanged.

## Better idea
1. **(Recommended)** Make the Settings bulk tool (B) the main path, with the drawer button as a shortcut. One list with checkboxes lets John see all of his test rows at once before anything is deleted.
2. Default the bulk filter to "created by me in the last 30 days" (using `actor_user_id`), so test data is found without remembering names or dates.
3. Show a "Test data" badge on Calendar records whose text or report starts with TEST, so leftovers stand out.

## What John does after the patch
1. Localhost: run the check (fixture DB) and click through the segments. Staff matching and the real test rows exist only on LIVE.
2. LIVE, after a DB backup: Settings > Delete test data, pick Hayden and Rosella, Nov 2026, then Show matches. Confirm the 3-4 rows, type `DELETE TEST DATA`, and Delete. Or use the drawer button for one record.
3. LIVE: Import Excel > Daily > drop the workbook > Read. Expect 2,784 / 12 months / 0 errors. Match staff and Commit.

## Open questions (still unanswered)
1. **APPROVAL NEEDED (DELETE):** do you approve the permanent delete (per-record drawer button plus the Settings bulk tool (d)) of daily activities with their reports, instructions and corrections, with history kept?
2. Is `TEST_DELETE` OK as the history event name?
3. If the optional scopes (a), (c), (e) are built: should the uploaded workbook files in `uploads/audit_calendar_imports/` for deleted batches also be removed?
4. Should the history entries of deleted test rows also be removed (default: kept as the audit trail, showing "TEST1" text)?
