# SPEC: P2P rate workbook import (H.O -> Branch)

Status: DRAFT 2026-11-25, awaiting John's approval. No code yet.

## Goal
Load the official P2P workbook (sheet "092926 P2P (H.O - BRANCH)") into `audit_transpo_rates` in one go, instead of typing ~100 rates by hand. Preview first, write only after the user confirms. Staff keep editing single rates in-system afterwards.

## Users
- Audit Team Coordinator (raw TC) and System Admin: see the import panel and can run it (`$atrEdit = $canManage && acal_can_reset_import()`, helpers/audit_transpo_rates_view.php:2).
- Everyone else on Audit Settings: read-only card, no import panel.

## MVP (build now)
1. Panel "Import rates from Excel" inside the existing `#transpo-rates` card (helpers/audit_transpo_rates_view.php, between the list and "+ Add rate", only if `$atrEdit`). Inline, no drawer. Context header line, one real file input (.xlsx, max 5 MB), button "Preview import".
2. Step 1 (preview, writes nothing): POST `transpo_import_preview` (new `elseif` in the existing `transpo_` block, audit_calendar.php:170-199, so it inherits the TC/admin check, `atr_require_ready`, and `require_csrf_for_post()`).
   - Validate with `ordesk_validate_uploaded_file()` (same as helpers/audit_calendar.php:621) + extension xlsx + size cap. Read straight from `$_FILES[...]['tmp_name']` with ZipArchive; never `move_uploaded_file`, so no copy stays on disk (differs from `acal_save_import_upload`, which keeps the file at :623-627).
   - Reader: reuse `acal_xlsx_sheet_map` / `acal_xlsx_shared_strings` / `acal_xlsx_read_sheet` (helpers/audit_calendar.php:261-333). They are native ZipArchive + SimpleXML, no PhpSpreadsheet. Same guard as :565 (`class_exists('ZipArchive')`, `simplexml_load_string`), friendly error if missing. Nothing to install.
   - Sheet: pick key `092926 P2P (H.O - BRANCH)` from the sheet map (names are upper-cased, so match case-insensitive); if absent, error that lists the sheet names found. Header row found by scanning for cells AREA / BRANCH / COMPANY. Because the sheet has two columns named VEHICLE and two named AMOUNT, map them by position: those left of "BRANCH TO H.O" = outbound, right of it = return.
3. Row rules (all pure, in a new `atr_import_parse(array $sheetRows, array $branches)` in helpers/audit_transpo.php, next to the other `atr_*` rate functions at :63-90):
   - Branch match: BRANCH cell, trimmed + upper-cased, must be a key of `acal_branch_suggestions($conn)['branches']` (same list `atr_save_rate` uses at :72). JOHN 25 NOV (closed branches, red rows in the sheet, e.g. NAGA, CEBU, LIM2, SBAC: meal 450 only, no legs): they MUST be imported too. So a branch NOT in the list is no longer skipped: it is imported with Company/Area taken from the workbook cells and shown with a "Closed / not in branch list" badge. Rate stays active (no Onsite visit will ever use it). Only a blank BRANCH cell is skipped. In matched branches Company and Area are filled from the list, as `atr_save_rate` does.
   - Meal: `meal_amount` = MEAL ALLOWANCE cell (blank / N/A = 0).
   - Fare: `fare_amount` = TOTAL - MEAL ALLOWANCE (TOTAL is fare + meal, e.g. JOSE total 318). If TOTAL is blank, fall back to the sum of every number in the two AMOUNT cells (multi-line cells: take each number on each line). Cross-check: if sum of AMOUNT legs + meal differs from TOTAL, keep the TOTAL-derived figure and mark the row WARN "legs do not add up to TOTAL" (still importable, visible in preview).
   - Money goes through `atr_cents()` (string math, 0 to 99,999.99, 2 decimals). Out of range or non-numeric = SKIPPED "Amount not readable". TOTAL < MEAL = SKIPPED.
   - Route text: `route_label` (varchar 120) = the "H.O TO BRANCH" cell with line breaks collapsed to " / " (use `acal_text`-style whitespace collapse, helpers/audit_calendar.php:339), cut at 120. Blank route = generated "H.O - <BRANCH>" (same example text the manual form uses, :75).
   - Vehicle: `vehicle_notes` (varchar 255) = outbound VEHICLE cell collapsed; if the return VEHICLE cell differs, append " | Return: <return vehicle>". JOHN 25 NOV: the return route text (BRANCH TO H.O) MUST be kept so staff can see both ways, and the UI must be tidy. Storage depends on John's answer to open question 7 (A: no schema, "Return: ..." appended to vehicle_notes, cut at 255; B recommended: one additive nullable column `route_back` TEXT, shown in an inline "Show route" panel per rate and in the preview).
   - Blank / "N/A" / 0: a row whose TOTAL is blank, N/A or 0 AND meal is 0 AND no leg amounts = SKIPPED "No amount (blank, N/A or 0)". It creates nothing and touches nothing existing (e.g. GALE 0 stays whatever the system has). SST column ignored (not a field in the table).
   - Branch listed twice in the file: first row used, later rows SKIPPED "Duplicate branch in file".
4. Preview screen (inline, same card): summary chips (New n / Updated n / Unchanged n / Skipped n / Warnings n) and one table, each row with a status badge, branch, route, fare, meal, total, and for Updated rows the old -> new amounts. Skipped rows show the reason and the Excel row number. Buttons: "Confirm import (n changes)" and "Cancel". Zero changes = Confirm button disabled with the text "Nothing to import".
   - New = no row for (HO_BRANCH, branch). Updated = row exists and fare, meal, route_label or vehicle_notes differ. Unchanged = all four equal. The `active` flag, `sort` and `area/company` are not part of "differs".
5. Preview storage without a schema change: the parsed rows (a few KB, about 100 rows) are kept in `$_SESSION['atr_import']` with a random token, the user id and a 30 minute expiry. The uploaded file itself is not kept.
6. Step 2 (commit): POST `transpo_import_confirm` with the token + CSRF. Same permission block. Re-reads the session rows (never trusts posted values), re-checks token / user / expiry, then inside one `aper_tx` (used at :79) re-runs the diff against the live table with `FOR UPDATE` and writes only New and Updated rows:
   - New: INSERT like :85, `active=1`, `sort` = file row order (x10 so staff can insert between).
   - Updated: UPDATE only branch/company/area/route_label/vehicle_notes/fare/meal/updated_by. Existing `active` and `sort` are left as they are.
   - Overwrite = latest file wins for those fields. No DELETE anywhere. Rates not in the file are not touched. Old releases keep their snapshot (rates are copied into lines at prepare time, see `atr_prefill_lines`/`atr_prepare`), so nothing historical changes.
   - One `atr_log()` entry (helpers/audit_transpo.php:61) for the whole run: "P2P rate import from <original filename>: n new, n updated, n unchanged, n skipped" and one short log line per New/Updated branch with old -> new fare/meal (same style as :87). Session entry cleared afterwards. Flash success message with the counts, redirect back to `view=import&seg=settings`.
7. Empty / error states: wrong file type, too large, sheet not found, no header row, no rows, ZipArchive missing, table not set up (existing `atr_notice()`), expired preview ("The preview expired. Upload the file again.").
8. English-only labels. Real buttons, no `<details>` link-style toggle for the panel itself; keyboard and screen reader friendly (`role="status"` on summaries, table with captions and scoped headers).

## Later (not now)
- Import of Branch -> H.O return routes as separate rates: the table is H.O -> Branch only and there is no return route_type; John limited scope to H.O -> Branch.
- Storing the full multi-leg route / vehicle breakdown as structured data: needs a schema change; text in `route_label`/`vehicle_notes` is enough for the prefill.
- Download an "import result" or "skipped rows" file: the on-screen list is enough for about 100 rows.
- Import-batch undo: John chose overwrite + in-system edits; the per-branch log lines already show old values for a manual fix.
- Auto-deactivating rates missing from the file: John said leave them alone.
- Other sheets / other years in the workbook: only the one official sheet now.

## Acceptance criteria
1. Panel is visible only for raw TC or System Admin; a MANAGER-alias user and anyone else do not see it and a hand-made POST gets 403 from the server.
2. Posting without a valid CSRF token is rejected (existing `require_csrf_for_post()`).
3. Uploading a non-xlsx, an empty/oversized file, or a workbook without the official sheet shows a clear English error and writes nothing.
4. Preview of the real p2p.xlsx lists every sheet row exactly once with a status; counts add up to the number of data rows; the DB is byte-identical after the preview (no INSERT/UPDATE/log row).
5. JOSE: total 318 with its meal allowance gives fare = 318 - meal, meal = MEAL ALLOWANCE, and fare + meal displayed in the card equals 318.
6. GALE (0) and any blank / N/A row show as Skipped and change nothing.
7. Confirm writes exactly the New + Updated rows; Unchanged and Skipped rows and all rates not in the file are untouched; no row is deleted; `active` and `sort` of existing rates are unchanged.
8. Running the same file twice: second preview shows 0 New, 0 Updated, all Unchanged; Confirm is disabled.
9. A changed file amount for an existing branch shows as Updated with old -> new, and after confirm the card shows the new amount.
10. An existing release / line keeps its saved advance amounts after an import (no line or release table is written).
11. The workbook file is not present anywhere on disk after the request (no copy under uploads/).
12. Replaying the confirm POST (old token, other user, after expiry, after success) writes nothing.
13. `atr_log` has the summary entry; the existing Audit log view shows it.

## Impact / Heads-up
- audit_transpo_rates readers -> `atr_rates()` (:64), `atr_prefill_lines()` (:95), P2P prefill when preparing a release -> a changed rate changes the NEXT release suggestion only -> check Grep `atr_rates|atr_prefill_lines` and one prepared draft after import. Not yet checked.
- Draft (unreleased) releases -> if prefill copies the rate at prepare time, a DRAFT prepared before the import keeps old amounts; staff may expect the new ones -> confirm how `atr_prepare` snapshots (helpers/audit_transpo.php:169) and mention in the success message. Not yet checked.
- Audit Settings page `view=import&seg=settings` (audit_calendar.php:155-179) -> new POST actions and a redirect; the existing "Import" tab upload form (:644) uses the same page and `data-busy-submit`; its action names must not collide (`upload_import`, `commit_import`) -> use `transpo_import_*` only.
- PHP limits -> `upload_max_filesize` / `post_max_size` / `max_execution_time` on live (CloudPanel PHP-FPM) may be below the file size; SimpleXML loads the whole sheet in memory (about 100 rows, fine). Check the p2p.xlsx size and `ini_get` in the check script.
- Session usage -> preview rows in `$_SESSION`; confirm session is not written by a parallel page with a stale copy (audit_calendar.php may call `session_write_close`); Grep `session_write_close` in audit_calendar.php before building. Not yet checked.

## Suggestions (bug-preventing, optional)
- Warn in the preview when the file's COMPANY / AREA differs from the branch list's company/area, since the system uses its own values.
- Show the file-level "Not in file" count (active rates absent from the workbook) as information only, never an action.
- Trim non-breaking spaces and Excel formulas stored as text when reading cells; reject any cell starting with `=` in route/vehicle text copy? Not needed: the values are escaped on output with `acal_h`.
- Small find, left for the same patch: the manual form says `maxlength="190"` for Vehicle / notes (rates view :18) but the column and `atr_text` allow 255; align to 255.

## UI preview (desktop)
```
+- P2P transpo rates ------------------------------------------------+
| Fare and meal per branch trip from Head Office. ...                |
| [ Import rates from Excel ]  (TC / Admin only)                     |
|  Official sheet: 092926 P2P (H.O - BRANCH)   [Choose .xlsx] [Preview import] |
|                                                                    |
|  Preview: p2p.xlsx    New 12 | Updated 31 | Unchanged 54 | Skipped 3 |
|  Status    Branch  Route            Fare   Meal  Total             |
|  NEW       JOSE    H.O - JOSE       218.00 100.00 318.00           |
|  UPDATED   ABC     H.O - ABC        90 -> 110  Meal 50 -> 50       |
|  SKIPPED   GALE    row 41: No amount (blank, N/A or 0)             |
|  [ Confirm import (43 changes) ]  [ Cancel ]                       |
| ------------------------------------------------------------------ |
|  (existing rate list)  + Add rate                                  |
+--------------------------------------------------------------------+
```
Mobile: chips wrap, table becomes stacked cards (one per branch) with the badge on top; buttons full width.

## Better idea (pick one, max 3)
1. (Recommended) Keep the preview table filterable by status chips (click "Skipped" to show only skipped rows): about 10 lines of JS, makes review of 100 rows quick.
2. Show a "Download skipped rows (CSV)" link after preview: easy for staff to fix the workbook; costs a new endpoint, so Later.
3. Add a one-line "Last import: <file>, <date>, <name>, counts" under the card header, read from the audit log; helps staff know the rates came from the file.

## Open questions
**APPROVED by John 25 Nov 2026 ("B, approve na"): option B + schema OK (one additive nullable column `route_back` TEXT on audit_transpo_rates). Spec is final.**
7. (ANSWERED = B) Return route storage: A = no schema, append to vehicle_notes (long routes get cut at 255 chars); B = one additive nullable column `route_back` TEXT in audit_transpo_rates (schema OK needed), full text shown, tidy "Show route" panel. Recommended B.
(Answered by John 25 Nov: 1 skip blank/N-A/0 = yes; 2 keep deactivated inactive = ok; 3 TOTAL includes meal = yes (verified); 4 codes: closed/unlisted branches ARE imported; 5 return route = keep (see 7); 6 file size = "kaya ng excel", 5 MB cap stands.)
1. Rows with total 0 / blank / N/A (e.g. GALE): skip and leave the existing rate (this spec) or create an active rate of 0.00 so the prefill shows a line? Default = skip.
2. Existing rates that staff had deactivated: keep inactive on overwrite (this spec) or reactivate when the file has them?
3. Meal allowance vs TOTAL: confirm that TOTAL always includes the meal, so fare = TOTAL - MEAL. If TOTAL is sometimes fare only, the derivation changes.
4. Branch names in the sheet (e.g. JOSE): do they match the system branch codes exactly, or is there a naming list I should map (e.g. "SM JOSE" vs "JOSE")? Unmatched names are skipped and shown, not guessed.
5. Return route text (BRANCH TO H.O) and the return vehicle: fine to drop the return route text (only fare, meal and outbound route/vehicle are stored), or append it to `vehicle_notes`?
6. Max upload size 5 MB OK?

## Schema
No schema change. All columns used exist (V2_863 migration, audit_transpo_rates, UNIQUE route_type + branch_code). Preview state is in the PHP session, not a table.

## Task outline (for the plan step)
1. `atr_import_parse()` + `atr_import_diff()` pure functions in helpers/audit_transpo.php.
2. `atr_import_commit()` (aper_tx, FOR UPDATE, atr_log) in the same file.
3. Upload / validate / sheet read wrapper reusing the `acal_xlsx_*` readers (no disk copy).
4. Two new actions `transpo_import_preview` / `transpo_import_confirm` in audit_calendar.php `transpo_` block; session token handling.
5. Panel + preview markup in helpers/audit_transpo_rates_view.php; small CSS in the existing audit calendar stylesheet (bump `?v=`, overwrite same filename).
6. tasks/p2p-import/check.php (builds a small xlsx fixture with ZipArchive, own fixture DB dropped at end).

## Check plan
- One `php -l` batch over every touched PHP file.
- One `tasks/p2p-import/check.php` run, 3 scenarios: (a) preview on fixture workbook = correct New/Updated/Unchanged/Skipped counts and DB unchanged; (b) confirm writes only New + Updated, keeps active/sort, no deletes, one log entry, replay of the token writes nothing; (c) permission/CSRF + bad file (non-TC rejected, non-xlsx rejected, missing sheet rejected).
- No browser or screenshot unless John asks. Auto layout check (sidebar offset, collapsed, mobile) done by reading CSS only.
