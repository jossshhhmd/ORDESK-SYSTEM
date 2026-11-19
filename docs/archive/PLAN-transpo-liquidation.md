# Plan: Transpo Liquidation (V2.863)

Spec: `SPEC-transpo-liquidation.md` (APPROVED by John 2026-11-13, see its "## Decisions").
Scope = MVP + Better idea 1 (printable Weekly Release Sheet). Later items stay out.
Checks: one `php -l` batch, `node --check assets/audit_calendar.js`, one `php tasks/transpo-liquidation/check.php`.

## Resolved "not checked" items (Grep evidence)
a. **view=mine -> audit_directory id**: `af_identity($conn)` (`helpers/audit_field_operations.php:40-44`) = `audit_personnel_links` user_id -> `audit_directory.id` (ACTIVE, same employee_code). Returns null when unlinked (view shows "not yet linked", `helpers/audit_field_view.php:14`). Reuse it; no new mapping.
   Prefill visit -> employee: `acal_load_rows($conn,$year)` (`helpers/audit_calendar.php:1061`) already gives `auditor_ids` (directory ids from `personnel_links` physical+reporting, `:1072`). Use `personnel_links['physical']` only (the person who travels), not the free-text `physical_by`. This resolves spec heads-up 3 (name mismatch).
   H.O activities live in `audit_cal_daily_activities` (`helpers/audit_calendar_daily.php:167`), never in `audit_cal_inventories` -> prefill reads inventories only; builder confirms no H.O row type sits in inventories (`inventory_type`/`outlet_type`) and skips any that does.
b. **Excel**: native ZipArchive writer `acal_monitor_xlsx()` (`helpers/audit_calendar_xlsx.php:4-64`, styles `:65`), only caller `audit_calendar.php:275`; GET download pattern `audit_calendar.php:242-283`. No PhpSpreadsheet. Reuse it (see T4).
c. **Year filter block 701-735**: yes, must not show on transpo; also hero (666-700), KPI summary (737+) and coverage block (`:760`, condition `$workspace !== 'records'` would render on transpo). Fix = render transpo as its own branch that skips the whole dashboard block (T6), not per-block edits.
d. **Upload**: `ordesk_validate_uploaded_file($tmp,$name,$size,$err,$label,$maxBytes=ORDESK_UPLOAD_MAX_BYTES)` (`helpers/upload.php:133`), limit `ORDESK_UPLOAD_MAX_BYTES` = 10 MB (`:10-11`), `ordesk_ensure_upload_dir($dir)` (`:231`, writes deny .htaccess `:217`). Pattern to copy: `acal_save_import_upload()` (`helpers/audit_calendar.php:606-618`, random stored name). Folder: `uploads/audit_transpo/` (private). Accept extension jpg/jpeg/png/pdf only (check `$info['extension']`). Serve like `af_report_attachment()` (`helpers/audit_field_reports.php:84-98`: permission check, then headers + nosniff) using `readfile` on the stored path.

## Contract (agreed first so build and ui run in parallel)
File `helpers/audit_transpo.php`, prefix `atr_`. All money = int centavos; DB DECIMAL.
- `atr_ready($conn)` (copy `ash_ready` shape, `helpers/audit_schedule_history.php:5-18`), `atr_notice()`.
- `atr_cents($input)` -> int, throws "Enter an amount from 0 to 99,999.99 with up to 2 decimals." on `-1`, `12.345`, `1e3`, `''` (regex `^\d{1,5}(\.\d{1,2})?$`, then string math, no float). `atr_money($cents)` -> "1,234.50".
- `atr_totals(array $lines)` -> `['advance','actual','balance','kind'=>'RETURN'|'ADDITIONAL'|'EVEN']` (Absent / Cancelled before trip = actual 0).
- `atr_prefill_lines(array $invRows, int $employeeId, string $weekStart, array $ratesByBranch)` PURE (testable): Onsite rows in Mon-Sun week, ACTIVE/OPEN status, employee in `personnel_links['physical']`, one line per date per row; rate snapshot fare/meal, missing rate -> 0 + flag.
- `atr_week_start($date)` Monday; `atr_rates($conn,$activeOnly)`, `atr_save_rate($conn,$post,$userName)`;
  `atr_week($conn,$weekStart)` (releases + totals), `atr_release($conn,$id)` (lines, files, totals);
  `atr_prepare($conn,$weekStart,$employeeId,$actor)`, `atr_save_line`, `atr_remove_line`, `atr_mark_released`, `atr_save_actuals`, `atr_mark_liquidated` (needs >=1 RECEIPT and >=1 DTR), `atr_mark_settled`, `atr_reopen($conn,$id,$reason,$actor)` (admin only, reason required);
  `atr_save_file($conn,$releaseId,$lineId,$kind,$fileField,$actor)`, `atr_send_file($conn,$fileId,$canManage,$employeeId)`;
  `atr_staff_weeks($conn,$employeeId)`, `atr_export_rows($conn,$from,$to)`.
- Every status/money change: `aper_tx` + row lock + status check (DRAFT edits advance, RELEASED edits actuals, SETTLED read-only) + `acal_log($conn,'TRANSPO',...)` (`helpers/audit_calendar.php:216`) for who/when.

## Tasks (in order)

### T1 - Migration (build) - SCHEMA, needs John approval (approved in spec 2026-11-13; John imports)
Files: NEW `migrations/V2_863_audit_transpo_liquidation.sql`.
Change: 4 tables exactly as spec "Data model" (InnoDB utf8mb4_unicode_ci, `CREATE TABLE IF NOT EXISTS`, rerun safe). Money DECIMAL(10,2) NOT NULL DEFAULT 0 (act_* NULL). UNIQUE(route_type,branch_code), UNIQUE(week_start,employee_id), KEY(release_id) on lines/files. status VARCHAR(12) DEFAULT 'DRAFT'. Add `reopen_reason VARCHAR(255)` NULL? -> NO: reopen reason goes to `audit_cal_logs` (spec suggestion), keeps schema as approved.
Check: check.php applies it twice on the fixture DB without error.

### T2 - Helper core (build) - MONEY, needs John approval (approved in spec)
Files: NEW `helpers/audit_transpo.php` (contract above). Requires `audit_personnel.php`, `upload.php`.
Check: check.php scenarios 1 + 3.

### T3 - POST + GET routes (build) - PERMISSION (reuses approved gate)
Files: `audit_calendar.php`
- line 16: add `require_once __DIR__ . '/helpers/audit_transpo.php';`
- after line 138 (end of `save_master_item`): ONE branch `elseif (str_starts_with($action, 'transpo_')) { if (!$canManage || !acal_can_reset_import()) throw new RuntimeException('Only the Audit Team Coordinator or System Admin can change transpo.', 403); if (!atr_ready($conn)) throw ...503; switch actions: transpo_save_rate (redirect view=import), transpo_prepare, transpo_save_line, transpo_remove_line, transpo_release, transpo_actuals, transpo_upload, transpo_liquidated, transpo_settle, transpo_reopen (extra `ordesk_is_admin()` check) -> redirect view=dashboard&workspace=transpo&week=..&open=id }`. CSRF already enforced by `require_csrf_for_post()` line 22.
- after line 283: GET `action=transpo_file` (TC/admin any file; else only files of the signed-in staff's own release via `af_identity`; 404 otherwise) and GET `action=transpo_export` (same gate as POST; period picker params; XLSX like `:277-282`). `action=transpo_print` (gate, renders T8 view, no layout).
Check: check.php scenario 2 (source assertion: every `transpo_` action sits inside the one gated branch; export/print gated).

### T4 - Excel export (build)
Files: `helpers/audit_calendar_xlsx.php:4-64` - add optional trailing params (e.g. `$activityName = 'Staff activity', $activityHeaders = null`) with defaults so the only caller `audit_calendar.php:275` is unchanged. Transpo export: sheet 1 = per week block "DATE COVERED", rows employees (code, name), one column per company, TOTAL; sheet 2 = line detail (date, employee, branch, route, advance, actual, return/additional). Values from `atr_export_rows` (same centavo totals as the tab).
Check: check.php asserts export totals == `atr_totals` for the fixture week; existing Schedule Monitoring export call signature unchanged.

### Checkpoint A: T1-T4 - `php -l` the 3 PHP files, check.php green for money/prefill/permission.

### T5 - Audit Settings P2P rates panel (ui)
Files: NEW `helpers/audit_transpo_rates_view.php`; hook in `audit_calendar.php` after line 511 (`<?php endforeach; endif; ?>` of master lists): `<?php require __DIR__ . '/helpers/audit_transpo_rates_view.php'; ?>`.
Change: same `acmi-*` details/summary pattern as `audit_calendar.php:484-510`; read for all on the page, edit only when `$canManage && acal_can_reset_import()`. Fields: branch (from branch list -> auto Company/Area), route label, vehicle/notes, fare, meal, total (read-only, live), Active (deactivate, never delete). Not-ready -> migration notice. Empty -> "No P2P rates yet. Add a rate below."
Check: php -l; body >= 16px, 44px taps.

### T6 - Transpo tab + routing (ui) - PERMISSION visibility
Files: `audit_calendar.php`
- line 621: add `'transpo' => 'Transpo Liquidation'` only when `$canManage && acal_can_reset_import()`; if `$_GET['workspace']==='transpo'` and not allowed -> `ordesk_forbidden(...)` (403, no silent redirect).
- line 655: treat transpo as `$hasData` true.
- line 659-660 / 1205-1206: wrap so `workspace=transpo` renders `require __DIR__.'/helpers/audit_transpo_view.php'` inside `.mk` and skips hero, filters 701-735, KPI 737+, coverage 760+, content 847-1203.
NEW `helpers/audit_transpo_view.php`: header "Audit Calendar > Transpo Liquidation" + [Download Excel]; week picker (Mon-Sun) + week list; dashboard period picker Monthly/Quarterly/Yearly checkboxes All/Clear default Monthly/All + From-To feeding the export; employee table (Employee, Status, Advance, Actual, Return/Additional, Open); inline panel per release (lines, inputs, status select, files, totals, buttons per status: Prepare / Mark released (date+receiver) / Save liquidation / Upload receipt-DTR-signed sheet / Mark liquidated / Mark settled / Admin reopen with reason / Print release sheet). Loading/empty/error/not-set-up states per spec. Mobile stacked cards, no horizontal scroll. Inline panels only (no drawers). "Schedule changed" flag when the source inventory date/status differs from the line (spec heads-up 4).
Check: php -l; manual: non-TC coordinator gets 403 on `?workspace=transpo`.

### T7 - My Transpo (ui)
Files: `helpers/audit_field_view.php` (append a read-only section at the end of the mine view; required at `audit_calendar.php:398`).
Change: if `atr_ready` and `af_identity` person -> `atr_staff_weeks($conn,$person['id'])`: Week, Advance, Liquidated, To return / Additional, Status; file links via `action=transpo_file`. Not ready -> "Not available yet". Unlinked -> nothing extra (existing notice).
Check: php -l; check.php staff read returns only own release.

### T8 - Printable Weekly Release Sheet (ui)
Files: NEW `helpers/audit_transpo_print.php` (served by T3 `action=transpo_print&week=`), print CSS inline `@media print`.
Change: one block per employee: itemized visits (date, branch, route, advance), total, "Received by / Signature / Date" line. Scan of it = SIGNED_RELEASE upload.

### T9 - Sidebar + assets + cache bump (ui)
Files: `sidebar.php:2530-2538` - add `<a href="audit_calendar.php?workspace=transpo">Transpo Liquidation</a>` inside the TC dropdown, gated by `ordesk_is_admin() || (ordesk_current_department()==='AUDIT' && ordesk_raw_role()==='TC')` (dropdown itself shows for MANAGER too, `sidebar.php:246`). Admin-only users get the plain link (`:2541-2545`) and reach the tab from the page.
`assets/audit_calendar.css`, `assets/audit_calendar.js` (live total next to inputs, display only; server totals win).
`audit_calendar.php:378` and `:1210` -> `?v=2.863`; `tasks/schedule-kpi-dashboard/check.php:105` -> `v=2.863` (update, do not delete).
Check: `node --check assets/audit_calendar.js`; schedule-kpi check line 105 passes.

### T10 - Task check (build)
Files: NEW `tasks/transpo-liquidation/check.php` (copy fixture shape of `tasks/schedule-kpi-dashboard/check.php:1-30`: own `ordesk_test_atr_<hex>` DB, applies V2_863 twice, DROP DATABASE in `finally`).
1. Money: 3 lines 272.00 adv; actual 250.00 / 300.00 / Absent -> Advance 816.00, Actual 550.00, Return 266.00; shortage -> Additional; `12.345` and `-1` throw.
2. Permission: source assertions on audit_calendar.php (all `transpo_` actions inside the one `$canManage && acal_can_reset_import()` branch; reopen has `ordesk_is_admin()`; GET file/export/print gated); `atr_staff_weeks` for employee A returns no rows of employee B. (MANAGER-alias / STAFF 403 follows from `acal_can_reset_import()` = admin || raw TC, `audit_calendar.php:41`, `helpers/audit_field_reports.php:5`.)
3. Prefill + lock: fixture inventory rows Onsite / cancelled + a daily H.O row -> only Onsite lines; edit rate after release -> line unchanged; edit on SETTLED -> throws; liquidated without DTR -> throws.

### Checkpoint B (end): one `php -l` batch (audit_calendar.php, sidebar.php, helpers/audit_transpo*.php, helpers/audit_calendar_xlsx.php, helpers/audit_field_view.php, both check.php), `node --check`, run both check.php once.

## Parallel groups
- G1 (parallel): build T1 + T2 + T4 | ui T5 view file, T6 `audit_transpo_view.php`, T7, T8 (new files / audit_field_view.php only, coded against the contract).
- G2 (sequential, same file `audit_calendar.php`): build T3 first, then ui hooks of T5/T6 + T9 cache bump.
- G3: build T10 after G2; then Checkpoint B.
Never let build and ui edit `audit_calendar.php` at the same time.

## Impact / Heads-up
1. `audit_calendar.php:20` POST gate = `af_coordinator()` (MANAGER alias passes) -> transpo branch must gate itself -> covered by T3 single gate + check.php.
2. Sidebar `sidebar.php:246,2526-2545` dropdown is TC+MANAGER -> new link needs raw-TC/admin gate, and admin sees only the plain link -> T9; check collapsed/mobile sidebar renders the extra item.
3. Dashboard block `audit_calendar.php:666-1203` (hero, year filter, KPI, coverage at `:760`) would render on transpo -> T6 skips the whole block; check calendar/schedule/records/branches/report still render (no change to their branches).
4. `acal_monitor_xlsx` signature (`helpers/audit_calendar_xlsx.php:4`) shared with Schedule Monitoring export `audit_calendar.php:275` -> optional params only; check that export still downloads.
5. Cache bump -> `tasks/schedule-kpi-dashboard/check.php:105` asserts 2.862 -> update to 2.863 (T9).
6. `helpers/audit_field_view.php` is also seen by coordinators on view=mine -> My Transpo must use `af_identity` (own data only), never the TC list.

## Approvals
- T1 schema, T2/T3 money + permission gate: approved via spec 2026-11-13 (John). Still "needs John": importing the migration on live; no other new approval needed.
- Any change beyond this (rate history table, reopen column, TC Dashboard card) = ask first.

## Risks
| Risk | Mitigation |
|---|---|
| Visit with no linked directory id is missed | Prefill is Draft only, TC reviews + adds manual lines |
| Float rounding | `atr_cents` string parse, ints only, DB DECIMAL |
| File exposure | private folder + deny .htaccess + gated `transpo_file`, nosniff, attachment for PDF |
