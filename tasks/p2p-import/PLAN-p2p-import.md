# PLAN: P2P rate workbook import (H.O -> Branch), V2.962

Source: tasks/p2p-import/SPEC-p2p-import.md (APPROVED by John 25 Nov 2026, option B). MVP only.
Version: V2.962. The last migration is V2_958. V2.959 to V2.961 had no SQL, and assets are at `?v=2.961` (audit_calendar.php:588, :1472).
Migration: `migrations/V2_962_audit_transpo_route_back.sql`. **Schema: approved by John 25 Nov ("B, approve na").** He imports it once on live BEFORE uploading the PHP files.

## Decisions (from code read)
- Rates are read with `SELECT *` (helpers/audit_transpo.php:65), so `route_back` reaches the list and the form with no change to the reader.
- Column guard: add a new `atr_has_route_back($conn)` (static cache, one information_schema.COLUMNS query) next to `atr_ready` (:10-17). `atr_save_rate` writes `route_back` only when the column exists. Both import actions throw a 503 that names the V2_962 file when it is missing. We do NOT add the guard to `atr_ready`, because that would hide the whole Transpo workspace if the SQL is late.
- Closed or unlisted branches: `atr_save_rate` (:72-73) rejects any code that is not in the branch list. That would make an imported closed-branch rate impossible to edit. Fix: when `$id>0` and the stored row has the same branch_code, keep the stored company/area instead of throwing. The view adds that code as its own `<option>` labelled "(closed / not in branch list)".
- Redirect: the catch block sends only `transpo_save_rate` back to Settings (audit_calendar.php:364). Every other `transpo_*` action goes to the Transpo workspace (:367-370). Add `transpo_import_preview` and `transpo_import_confirm` to the :364 condition. Throw import errors with codes (422/503/410) so the generic `$safeError` at :333 does not hide them.
- No `session_write_close` in audit_calendar.php (checked with Grep), so the session preview is safe.
- Migration syntax: the existing migrations use a plain `ALTER TABLE ... ADD COLUMN` (V2_842:4-6). We do not use `IF NOT EXISTS`, because MySQL 8 on live would reject it (only MariaDB supports it). The file runs once, and its header says so.

## Tasks

### T1 Migration (veronica) - schema, approved
- New: `migrations/V2_962_audit_transpo_route_back.sql`. Header comment: V2.962, import once before the upload. Body: `ALTER TABLE audit_transpo_rates ADD COLUMN route_back TEXT NULL AFTER vehicle_notes;`
- Check: import it into a local copy, then `SHOW COLUMNS FROM audit_transpo_rates LIKE 'route_back'` returns one row, nullable. Existing rows show NULL.

### T2 Rate save round-trips route_back + closed-branch edit (veronica)
- helpers/audit_transpo.php:10-19. Add `atr_has_route_back()` after `atr_require_ready`.
- helpers/audit_transpo.php:69-90 (`atr_save_rate`):
  - read `route_back` with `atr_text($post,'route_back',4000)`, keeping line breaks
  - add it to the UPDATE (:83) and INSERT (:85) only when `atr_has_route_back`
  - allow an existing unlisted branch on edit, as in Decisions
- Check: in check.php, a manual save with route_back keeps the text after a re-read through `atr_rates`. Editing a closed-branch rate saves and keeps its company/area. A NEW rate for an unlisted code is still rejected with 422.

### T3 Pure parse + diff (veronica)
- helpers/audit_transpo.php, new block after :90:
  - `atr_import_parse(array $sheetRows, array $branches)` follows SPEC rules 3a-3f. It finds the header, maps by position around "BRANCH TO H.O", and handles fare = TOTAL - MEAL, the legs fallback, WARN, skip blank/N/A/0, duplicate branches and closed branches. Each row gets `route_back` = the return-route cell collapsed with " / ".
  - `atr_import_diff(array $parsed, array $existingByBranch)` returns NEW / UPDATED / UNCHANGED / SKIPPED. The compared fields are fare, meal, route_label, vehicle_notes and route_back. active and sort are not compared.
- Reuse `atr_cents` (:26), `atr_dec` and `acal_text` (helpers/audit_calendar.php:339). Write no new money or whitespace helpers.
- Check: in check.php, the JOSE fixture (total 318) gives fare 318-meal. GALE 0 is skipped. A blank BRANCH cell is skipped. NAGA (unlisted) is NEW with the workbook's company/area and `closed=true`.

### T4 Read workbook + commit (veronica)
- helpers/audit_transpo.php, same new block:
  - `atr_import_read(array $file)`. It calls `ordesk_validate_uploaded_file` (pattern at helpers/audit_calendar.php:621) and checks the .xlsx extension and the 5 MB cap. It uses the ZipArchive/SimpleXML guard at helpers/audit_calendar.php:565. It opens `tmp_name` directly, with no `move_uploaded_file`, then reads with `acal_xlsx_sheet_map` / `acal_xlsx_shared_strings` / `acal_xlsx_read_sheet` (:261-333). The sheet match is case-insensitive, and a missing sheet gives an error that lists the sheet names found.
  - `atr_import_commit($conn, array $parsed, $filename, array $actor)`. It runs inside `aper_tx`, re-runs the diff with `SELECT ... FOR UPDATE`, and does INSERT for NEW (active=1, sort = row order x10) and UPDATE for UPDATED (company/area/route_label/vehicle_notes/route_back/fare/meal/updated_by, never active or sort). It does no DELETE. It writes one summary `atr_log` and one line per changed branch with old -> new values (style of :87).
- Check: in check.php, confirm leaves active/sort unchanged, deletes nothing and adds one summary log row. Running it twice gives 0 changes.

### T5 Actions in audit_calendar.php (veronica)
- audit_calendar.php:176-179. Add the two `elseif` branches inside the existing `transpo_` block (:170-175 already does the TC/admin 403, `atr_require_ready` and CSRF):
  - `transpo_import_preview`: read + parse + diff, then store `$_SESSION['atr_import']` = {token (random_bytes), user id, expires +30 min, filename, rows}. Then redirect to `view=import&seg=settings#transpo-rates`.
  - `transpo_import_confirm`: check token, user and expiry against `hash_equals`, otherwise 410 "The preview expired. Upload the file again.". Commit, unset the session entry, flash the counts and redirect.
  - `transpo_import_cancel`: unset the session entry and redirect. This needs no DB.
- audit_calendar.php:364. Extend the condition to the import actions.
- Check: `php -l`. A POST from a non-TC session gets 403. A replayed token writes nothing.

### T6 Panel, preview and "Show route" (karen)
- helpers/audit_transpo_rates_view.php:
  - :5. Also load branches for the read-only view? No: keep the list as it is and compute the "Closed / not in branch list" badge only when `$atrEdit`. Read-only users see no badge. This is an MVP limit, listed under Later.
  - :6-24 (`$atrRateFields`): add a `route_back` textarea "Return route (optional)", fix `maxlength="190"` to 255 (:18), and add an option for an unlisted current code.
  - :34-42: add the closed badge to the summary. Under each rate, add a real button "Show route" with `aria-expanded` and `aria-controls` that opens an inline panel showing the outbound route, the return route and the vehicle. Read-only users get it too.
  - Between :44 and :45 (`$atrEdit` only): the import panel, a `multipart/form-data` form with `data-busy-submit`, CSRF, a file input (accept .xlsx) and the button "Preview import". When `$_SESSION['atr_import']` belongs to this user and has not expired, show:
    - status chips with `role="status"`
    - a table with caption and scoped headers: status badge, branch, route, a "Show route" button, fare, meal, total, old -> new values, and the Excel row plus the reason for skipped rows
    - the button "Confirm import (n changes)", disabled with the text "Nothing to import" when there are 0 changes
    - a Cancel button
  - English only. Escape every value with `acal_h`.
- assets/audit_calendar.css. Add the rules after the atr block (:1073-1075): chips, badges, the route panel and the table. At <=760px the table stacks into cards and the buttons go full width.
- assets/audit_calendar.js. Add about 10 lines after the atr total/period handlers (:1521-1544): a delegated click on `[data-atr-route-toggle]` that toggles `hidden` and `aria-expanded`.
- audit_calendar.php:588 and :1472: bump `?v=2.961` to `2.962`. Overwrite the same filenames.
- Check: `php -l`. Read the CSS to confirm the layout (sidebar offset, collapsed, mobile <=760). No browser.

### T7 check.php (dume)
- New: tasks/p2p-import/check.php. Copy the fixture pattern of tasks/transpo-liquidation/check.php:13-25 (own DB, `register_shutdown_function` DROP DATABASE). Apply V2_863 + V2_962. Build a small .xlsx with ZipArchive in the scratch temp dir and delete it at the end. Run 3 scenarios:
  - (a) Preview counts are correct and the DB checksum is identical before and after. This covers JOSE 318, GALE skipped and NAGA closed as NEW.
  - (b) Confirm writes only NEW + UPDATED, keeps active/sort, deletes nothing, adds one summary log row and round-trips route_back. A replay of the old token writes 0 rows.
  - (c) A non-xlsx file, a missing sheet and a non-TC actor (permission helper) are all rejected and write nothing.

## Checks (one batch)
`php -l audit_calendar.php helpers/audit_transpo.php helpers/audit_transpo_rates_view.php tasks/p2p-import/check.php`, then one `php tasks/p2p-import/check.php`. If it fails: one fix, one rerun, then report.

## Impact / Heads-up
1. `atr_save_rate` callers (audit_calendar.php:177, manual add/edit forms) -> the new column and the closed-branch rule change the save path -> check: T2 scenario plus `php -l`.
2. `atr_rates` / `atr_prefill_lines` (:64, :95, :213) and `atr_prepare` (:169) -> new import amounts change only NEXT prepares, and drafts keep their snapshot. route_back is not copied into lines -> check: no line or release table is written (T7b).
3. Catch-block redirect (audit_calendar.php:333, :364, :367) -> without the :364 edit, import errors land on the Transpo workspace and uncoded errors show the generic text -> check: T5.
4. Upload forms on the same page (`upload_import` / `commit_import`, the Import tab, `data-busy-submit`) -> action names must not collide, and `post_max_size` on live may be below 5 MB -> check: use the `transpo_import_*` names, and check.php prints `ini_get('upload_max_filesize')`.
5. Role and sidebar -> no new page or menu item. The panel sits inside the existing Settings card, gated by `$atrEdit` (:2), and the server repeats the check at :172 -> nothing to change in sidebar.php. Check: Grep confirms there is no new menu entry.

## Later
- Closed badge for read-only users: it needs the branch list for everyone, and that is not core.
- Status-chip filter in the preview ("Better idea 1"): nice to have, not MVP.
- Skipped-rows CSV, batch undo, other sheets: see SPEC Later.
