# PLAN: lgt-treasury (V2.1017)

Source: `tasks/lgt-treasury/SPEC-lgt-treasury.md`, APPROVED by John 2026-12-09 ("Approve A"). The "JOHN DECISIONS 2026-12-09" section wins over spec body text.
Author: Homer (plan), 2026-12-09. No code edited.

## Version
- Suggest **V2.1017**: patch-history's last block is V2.1014-1016, NEXT.md says V2_1017 does not exist yet.
- **Deploy order blocker:** `helpers/ceo_approvals.php` and `helpers/live_notifications.php` are uncommitted and inside the undeployed V2.1016 ZIP (git status M). V2.1017 builds on that code, so its ZIP carries V2.1016 changes. V2.1016 (+ V2_1015/V2_1016 SQL) must go live first, or V2.1017 ships as a superset. Main tells John at ZIP time.

## Overrides of the spec body (do NOT build these)
- Cash Management (CM) has ONE action: mark a release **paid** + NetSuite control number (stored in `acc_payment_releases.release_ref`). No CM "Full Paid", no CM "Return", no `FOR_TREASURY -> APPROVED` edge, no "Returned by Treasury" notification.
- **Auto-Complete (A):** inside the same `ap_tx` as the paid action, when `SUM(amount WHERE status='RELEASED') = ticket amount`, set ticket `status='PAID'`, `paid_at=CURDATE()`, `paid_by`, `netsuite_ref` (= that last release ref; max 80). Then call `ap_send_notice` (today it only fires from the page after `ap_transition` returns PAID, `accounting_payments.php:79`).
- Accounting `MARK_PAID` (APPROVED -> PAID) is **removed**; one path only (no legacy: John deleted old test tickets).
- Only Accounting can Return (existing RETURN on SUBMITTED/IN_REVIEW, `helpers/accounting_payments.php:230`, unchanged).
- Release status code stays `SENT|RELEASED` (approved schema); UI label for RELEASED = "Paid". Ticket PAID label = "Complete".
- Payee **required** on every LGT request. Needed-by date **required** (replaces Normal/Urgent); label "Date Needed". `ap_send_lgt` passes `max(ticket due_date, today)`.

## Ownership (one agent per file, never split)
- **Veronica (backend):** `migrations/V2_1017_lgt_treasury.sql`, `helpers/ceo_approvals.php`, `helpers/accounting_payments.php`, `helpers/access.php`, `helpers/live_notifications.php`, `sidebar.php`, `dashboard.php` (1 line), 4 check.php files.
- **Karen (UI):** `ceo_approvals.php`, `accounting_payments.php` (incl. its POST branches), `assets/accounting_payments.css` (+ the ceo_approvals CSS file, confirm name via `<link>` grep), `?v=` bump on the same filenames. Read vault `rules/ui-global-overrides.md` first; prefix `.ap-page` / `.cea-*`; tabs wrap, no drawers, real buttons.
- Order: Veronica T0-T9 first (Karen needs the helper signatures), Karen T10-T13, then T14 checks. Karen may start once T2/T5/T7 signatures are fixed.

## Approval status
- T0 schema, T6 permission, T7/T8 payment: **John-approved 2026-12-09 (Approve A)**, spec "Data model" + "Role / permission matrix". No further stop needed unless the build deviates.

---
## Slice 0: Migration
### T0 (Veronica) Migration file + local import. [schema: John-approved]
- New `migrations/V2_1017_lgt_treasury.sql`, exactly the spec SQL (spec lines 74-87): `ALTER TABLE ceo_approvals ADD COLUMN IF NOT EXISTS payee VARCHAR(180) NULL AFTER description;` + `CREATE TABLE IF NOT EXISTS acc_payment_releases (...)`. No information_schema, no verification SELECTs, no comments needing copy-paste.
- Import into localhost DB (`C:\xampp\mysql\bin\mysql.exe`, monitoring DB) per patch rule; run twice to prove re-runnable.
- Guards: `ca_has_payee($conn)` next to `ca_has_type` (`helpers/ceo_approvals.php:54`), `ap_releases_ready($conn)` next to `ap_lgt_ready` (`helpers/accounting_payments.php:359`), same SHOW COLUMNS / SHOW TABLES pattern.
- Check: second import gives no error; `SHOW COLUMNS FROM ceo_approvals LIKE 'payee'` = 1 row.
- If a check.php builds its fixture DB from migration files, add V2_1017 to that list (confirm in build).

## Slice a: Priority on approve + Payee + Date Needed
### T1 (Veronica) `ca_clean_input` (`helpers/ceo_approvals.php:219-254`)
- Drop reading `priority` and the `$legacyPriority` param (`:219,229-232`); always `'priority' => 'NORMAL'`, `priority_reason => null`.
- Add `payee` (trim, 2-180 chars, message "Enter the payee (2 to 180 characters).", same as `ap_clean_input` `helpers/accounting_payments.php:139-140`).
- `date_needed` required, Y-m-d, not in the past ("Choose the date needed.").
- Check: forged `priority=URGENT` -> stored NORMAL; empty payee / empty date rejected.
### T2 (Veronica) Insert / resubmit / decide (`:279-290`, `:294-315`, `:351-372`)
- `ca_insert_request` + `ca_resubmit` write `payee` when `ca_has_payee`; `ca_resubmit` stops passing `(string)$row['priority']` (`:355`) and stops setting `priority` in `$set` (`:359-361`). CREATE log text drops the priority label (`:290`).
- `ca_decide($conn,$a,$id,$action,$comment,$priority='')`: on APPROVE require `isset(ca_priorities()[$priority])` ("Choose the priority before approving."), write `priority=?` in the same UPDATE, log "Priority set to X". RETURN/DECLINE ignore it.
- Callers to update: `ceo_approvals.php:130` (Karen passes `$_POST["priority"] ?? ""`), `ap_lgt_sync` chain unaffected; Grep `ca_decide(` in `tasks/` and fix every check call.
- Check: APPROVE without priority rejected; APPROVE with HIGH stores HIGH + log row.
### T3 (Veronica) `ap_send_lgt` (`helpers/accounting_payments.php:375-405`)
- Pass `payee => $t['payee']`, `date_needed => max(due_date, today)`.
- Receiver swap (John: ACCOUNTING is the LGT receiver): `involved_1 => ticket department` (if valid and not ACCOUNTING, else `FINANCE`-group fallback, confirm a valid non-ACCOUNTING value from `ca_picker_groups()` in build), `involved_2 => ['ACCOUNTING']` (array, matches T4).
- Check: accounting-payment-lgt check send_lgt creates LGT row with payee + receiver ACCOUNTING; no "receiving must differ" error.

## Slice b: Multi-receiver + per-receiver Done
### T4 (Veronica) Receiver rules (`helpers/ceo_approvals.php:162-177, 219-254 involved part, 262-264, 408-418, 451-470`)
- `ca_clean_input`: `involved_2` = array (also accept a single string), unique, 1-5 entries, each valid, none equal to `involved_1`; messages: "Choose at least one receiving department / section.", "Choose up to 5 receiving sections.". `ca_insert_involved` already numbers sort_no 1..n (`:263`).
- New `ca_receivers($row)` = rows with sort_no >= 2; replace `ca_receiving` uses: `ca_can_act` = my dept has an OPEN receiver row; `ca_completed` = all receivers DONE (receivers non-empty); `ca_mark_done` marks only `department=? AND sort_no>=2 AND status='OPEN'` (read `:408-418` in build).
- `ca_to_act` `:453`, `ca_counts` TO_ACT `:469`: replace `i.sort_no=(SELECT MAX(...))` with `i.sort_no>=2`.
- `ca_revise`/`ca_can_revise` (`:386-406`): blocked once ANY receiver is DONE.
- `ca_resubmit` rewrites involved rows: confirm in build it deletes + reinserts with the new array.
- Check: 3 receivers -> 3 rows; each marks own Done; `ca_completed` false until third.
### T5 (Veronica) Sidebar badge + live notifications receiver query
- `sidebar.php:2058`, `helpers/live_notifications.php:997` and `:1007`: `i.sort_no=(SELECT MAX...)` -> `i.sort_no>=2`.
- Text `live_notifications.php:1008`: "...Your section is a receiving section; mark it done when finished." (no "Involved" anywhere in LGT strings; grep `Involved` in the LGT block `:966-1011`).
- Check: php -l; grep `MAX(x.sort_no)` returns 0 hits repo-wide.

## Slice c: Accounting releases -> Cash Management pays -> auto-Complete
### T6 (Veronica) CM identity + access carve-outs [permission: John-approved]
- `helpers/access.php` after `:299`: `ordesk_is_cash_management_team()` = `ordesk_is_staff_department(["CASH MANAGEMENT"])` (STAFF/MANAGER/TC per that helper; confirm it accepts TC in build).
- `access.php:654-657`: add `if ($module === "ACCOUNTING_PAYMENTS" && ordesk_is_cash_management_team()) return "MANAGE";` (PAYMENTS only, NOT CASH_ADVANCE).
- `sidebar.php:2947-2994`: CM keeps the original dropdown (`:2956` branch). Add "Treasury" link `accounting_payments.php?mode=treasury` when `ordesk_is_cash_management_team() || $sb_ap_staff`, with CM badge `COUNT(*) FROM acc_payment_releases WHERE status='SENT'` (guard `sb_table_exists`). Add the same link in the flat Accounting block (`:2985+`). Custom-access CM: `:2947` skips this block and relies on the catalog loop; verify the loop shows the module link via the carve-out (no dead end, no duplicate) and that the page default mode for CM lands on `treasury` (T9).
- Check: as_user STAFF/CASH MANAGEMENT -> `ordesk_module_access_level('ACCOUNTING_PAYMENTS')` = MANAGE even with custom access; CASH_ADVANCE unchanged.
### T7 (Veronica) Actor/view/scope (`helpers/accounting_payments.php:43-75, 530-560`)
- `ap_actor`: add `'is_cash' => ordesk_is_cash_management_team()`. Do NOT add CM to `is_staff`. `can_request` unchanged (CM may still file own requests).
- `ap_can_view`: CM sees tickets that have release rows (`EXISTS acc_payment_releases`) or its own department.
- New `ap_treasury_list($conn,$a)`: tickets in FOR_TREASURY + PAID-with-releases, newest first, LIMIT 500, + releases attached. Staff/admin/CEO see all; CM sees all departments (spec OQ2 default).
- `ap_statuses()` `:10`: add `'FOR_TREASURY' => 'For Cash Management'`, PAID label -> `'Complete'`. `ap_is_final` unchanged.
- Check: CM can view a FOR_TREASURY ticket of another dept; cannot view a SUBMITTED one.
### T8 (Veronica) Release actions [payment: John-approved] (`helpers/accounting_payments.php:225-289` + new functions after `:289`)
- Remove `MARK_PAID` from `ap_transition` map/branch (`:232, 266-277`); docblock `:225` updated.
- `ap_add_release($conn,$a,$id,$amount)`: Accounting staff/admin only (not `is_cash`), not the submitter (mirror `:240`); ticket APPROVED (first release -> FOR_TREASURY) or FOR_TREASURY; inside `ap_tx`: `SELECT ... FOR UPDATE` count + SUM; release_no = count+1 <= 5; amount > 0 and SUM+amount <= ticket amount ("Releases cannot exceed the request amount."); insert SENT row; status move uses `WHERE status=?`; log `SEND_TREASURY` (first) / `ADD_RELEASE`.
- `ap_release_paid($conn,$a,$releaseId,$ctrlNo)`: CM (or admin) only ("Only Cash Management can do this."); CM cannot pay a ticket it created (mirror `:240`); ctrlNo trim 1-80 ("Enter the NetSuite control number (max 80 characters)."); in `ap_tx`: `UPDATE ... SET status='RELEASED', released_by, released_at=CURDATE(), release_ref WHERE id=? AND status='SENT'` (<1 = "changed by someone else"); log `RELEASE_PAID`; then SUM RELEASED = amount -> `UPDATE acc_payment_tickets SET status='PAID', paid_at=CURDATE(), paid_by=?, netsuite_ref=? WHERE id=? AND status='FOR_TREASURY'` + log `COMPLETE`. Return `'PAID'` or `'FOR_TREASURY'`; caller fires `ap_send_notice` on PAID.
- Check: 80k ticket: release 50k + 30k -> paid both -> PAID; 6th release / over-amount / CM add-release / Accounting pay rejected.
### T9 (Veronica) Notifications (`helpers/live_notifications.php:942-964`)
- `$ctx` (`:126`): add `is_cash`.
- CM: SENT releases (`acc_payment_releases r JOIN acc_payment_tickets t`, status SENT, 7 days) -> "Payment sent to Cash Management": "PAY-xxx release #n (PHP x) is ready to pay.", url `?mode=view&id=`, important.
- Accounting/admin: RELEASED in last 7 days -> "Release #n paid"; PAID via releases -> "Payment complete".
- `:953` text "is ready to pay" -> "is ready to send to Cash Management". `dashboard.php:1514` wording same idea (Veronica, 1 line; confirm line in build).
- Guard all with `ordesk_live_table_exists($conn,"acc_payment_releases")`.
- Check: php -l; live check run if a notifications check exists (confirm).

### Checkpoint B1 (after T0-T9): `php -l` batch on Veronica files + 4 check scripts (T14 asserts may be written here).

## UI (Karen)
### T10 `ceo_approvals.php` form (`:239-278`) + POST keep list (`:153`)
- Remove priority pills (`:270-275`) and `.cea-urgent-note` (`:276`); Date Needed `required`. Add Payee text input (required, maxlength 180).
- Receiving `<select>` (`:267-268`) -> chip picker: select + "Add" button + chips with "Remove" buttons (real `<button type="button">`, aria-label), hidden `involved_2[]`, max 5, no-JS fallback = multi-select or repeat rows (keep simple). `$inv2` (`:243`) becomes array; `:153` keep list keeps `payee` and `involved_2` array.
- Check: form posts, server errors shown inline.
### T11 `ceo_approvals.php` view/approve/tabs (`:332, 378-470, 520-560, 593-625, 660-745`)
- Approve form (`:449-453`): required Priority radio group (fieldset/legend "Priority", Low/Normal/High/Urgent from `ca_priorities()`), posted as `priority`; Return/Decline buttons unaffected (radio not `required` in HTML when Return/Decline clicked: use server rule only + `aria-describedby` hint).
- Show `cax_prio` only when status != PENDING (`:380, 625, 668, 733`). Payee in details (`:~420`), queue card + table.
- Receivers: each chip Open/Done + who/when/note (`cax_involved`, `:422, 736`).
- Text: tab "Involved" -> "Received" (`:332`), "Back to Involved" -> "Back to Received" (`:378`), dt "Involved" -> "Received by" (`:422`), data-label (`:736`); comment `:71` optional. Keep `mode=involved` + `involved_*` keys.
- Queue sort `:231`: PENDING by date_needed then created_at (drop `cax_rank` for PENDING). Priority filter `:553` and KPI "Urgent / High" `:593,612`: count decided rows only.
- Check: grep `>Involved<|"Involved"` in ceo_approvals.php = 0 visible strings.
### T12 `accounting_payments.php` (`:16, 24-27, 34-39, 61-90, 158-162, 294-302` + release block)
- `$isQueueUser` stays staff/CEO; add `$isTreasury = $actor["is_staff"] || $actor["is_ceo"] || $actor["is_cash"]`. Mode whitelist `:36` adds `treasury`; CM default mode = `treasury` (no dead end for a CM user without own requests).
- Tab "Cash Management" (`?mode=treasury`) after Payment Queue (`:161`), shown when `$isTreasury`; list from `ap_treasury_list`.
- Remove MARK_PAID form (`:294-302`) and `MARK_PAID` from `:76`. Add on APPROVED/FOR_TREASURY (Accounting, not own): "Send to Cash Management" / "Add release" form (amount, default = remaining, `max` = remaining) -> POST `add_release`.
- Release table (all viewers with access): # | Amount | Sent | Paid | NetSuite control no. ; CM sees per SENT row a form "NetSuite control number" + "Mark paid" -> POST `release_paid` (release_id). On PAID result call `ap_send_notice` (same flash pattern as `:79-90`).
- `apx_chip` `:26`: FOR_TREASURY => "orange". Head text `:156` mention Cash Management.
- Check: CM sees only the Treasury tab + My Requests; no Accounting-only buttons render for CM.
### T13 CSS
- `assets/accounting_payments.css` (`?v=` bump at `:148`) + ceo_approvals CSS: chip picker, release table -> stacked cards on mobile, `overflow-wrap:anywhere` on payee/ctrl no., last column inside card. Same filenames, no copies.
- Check: render desktop + mobile (vault `tools/ui-render/`, max 2 shots per page), delete shots after.

## T14 (Veronica) Checks, update without weakening
- `tasks/ceo-approval-tickets/check.php`: `:130-131` form gets `payee`, `involved_2` array, drop priority; `:175` "new HIGH/LOW rejected" -> "forged priority ignored, stored NORMAL"; `:184-187` legacy-priority resubmit asserts -> "resubmit ignores priority"; `:173-174` messages updated to new texts; add: APPROVE without priority rejected, APPROVE HIGH saved + logged, 3-receiver all-Done completed, 6 receivers rejected, missing payee/date rejected.
- `tasks/accounting-payment-lgt/check.php`: `:67` form array + payee; `:107-108, :208` MARK_PAID -> add_release + release_paid -> PAID; assert LGT receiver = ACCOUNTING, requesting = ticket dept.
- `tasks/accounting-payment-tickets/check.php`: `:134` -> "release paid without NetSuite control no. rejected"; `:135` -> last release -> PAID; `:137` log sequence `CREATE,ASSIGN,START_REVIEW,APPROVE,SEND_TREASURY,RELEASE_PAID,COMPLETE`; add over-amount, 6th release, CM-cannot-add, Accounting-cannot-pay, CM custom-access MANAGE.
- `tasks/lgt-bulk-delete/check.php:27`: raw insert still valid (payee NULL); confirm delete still removes involved rows for multi-receivers; add a 3-receiver fixture row.
- Each check drops its own fixture DB (no storage footprint).

### Checkpoint B2 (end of Session B): one `php -l` batch on all changed PHP + the 4 check scripts once; then `dume`.

## Impact / Heads-up
1. Sidebar LGT badge + live CEO_ACT/notAct -> hardcoded MAX(sort_no) (`sidebar.php:2058`, `live_notifications.php:997,1007`, helper `:453,469`) -> T4/T5 replace all 5 -> check: grep 0 hits.
2. Cash Management with Custom Access -> `sidebar.php:2947` skips the Accounting block, `access.php:654` only carves Accounting -> T6 carve-out + catalog loop check + CM default mode treasury -> check in T6/T12.
3. PAID consumers (`ap_is_final :13`, `ap_summary :557` PAID_MONTH, `ap_send_notice :452`, `ap_notice_status :494`, `dashboard.php:1513-1514`, ACC_UPDATE `live :961`) -> auto-Complete reuses PAID code; notice must be called from the release_paid path -> check T8/T14.
4. `ca_decide` signature change -> page `:130`, check scripts, `ap_lgt_sync` (`:408`) -> Grep `ca_decide(` in build -> check php -l + checks.
5. `ap_send_lgt` receiver swap + required payee/date -> would hit "receiving must differ" and payee validation -> T3 -> check accounting-payment-lgt.
- Left alone: Admin Tickets "Involved" (`admin_tickets.php:117,170,335`), own feature. CASH_ADVANCE module access unchanged for CM.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| Two clicks overpay / double-pay | High | `FOR UPDATE` SUM in `ap_tx`, `WHERE status=?` on every move |
| V2.1016 not live before V2.1017 | High | deploy-order note in ZIP report |
| CM folded into `is_staff` by mistake | High | separate `is_cash`; checks assert CM cannot add release/approve/return |
| Supplier email skipped on auto-Complete | Med | call `ap_send_notice` on PAID from release_paid POST |
| Required date breaks `ap_send_lgt` with past due_date | Med | pass max(due_date, today) |

## Later (not now)
- Accounting cancel/edit of an unpaid SENT release: not asked; Accounting can still add releases up to the total.
- Separate Treasury page / more than 5 releases / release schedule: tab is enough.
- Payee autocomplete: not needed for the core job.

## Open questions (defaults used, none blocking)
- Needed-by date required? [Yes, per John "requester sets needed-by DATE".]
- Requesting-section fallback in `ap_send_lgt` when the ticket department is ACCOUNTING or not in the picker list? [Use the first valid non-ACCOUNTING FINANCE section; confirm in build.]
