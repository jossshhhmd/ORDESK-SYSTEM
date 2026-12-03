# PLAN: Accounting Payment Ticketing -> LGT escalation (MVP)

Source: SPEC-accounting-payment-lgt.md (APPROVED by John 2026-12-03, incl. schema ADD `ceo_approval_id` + `ca_create` split).
The "JOHN ANSWERS" + "JOHN FINAL" sections supersede the SPEC defaults. Where this plan differs from the SPEC body, the plan wins.
Patch number: V2.1007 (V2.1006 = sidebar, no SQL; latest SQL = migrations/V2_1005_ceo_request_type.sql; "1007" not in NEXT.md 2026-12-03). Re-check before zipping.
Line numbers are from the CURRENT DIRTY tree (uncommitted edits in ceo_approvals.php, helpers/ceo_approvals.php, helpers/live_notifications.php,
helpers/accounting_payments.php is clean). Builder re-Greps each anchor before editing; if another patch lands first, ranges shift.

## Binding flow (after John's answers)
| Action (who) | From | To |
|---|---|---|
| APPROVE (approver, not submitter) | IN_REVIEW | APPROVED, only when amount < limit (HARD BLOCK at >= limit: "This request needs LGT approval first.") |
| SEND_LGT (Accounting STAFF/TC/MANAGER + Admin, not submitter) - NEW | IN_REVIEW | FOR_LGT, any amount (manual below limit allowed); creates the LGT row |
| LGT Approve (ceo_approvals.php) | FOR_LGT | APPROVED (straight; next step Mark Paid). Linked involved rows -> DONE |
| LGT Decline (comment required) | FOR_LGT | RETURNED, last_remarks "LGT: <comment>" |
| LGT Return on a linked row | - | rejected ("Use Approve or Decline for payment requests.") |
| CANCEL / ca_cancel | FOR_LGT / linked ca row | blocked (FOR_LGT not in CANCEL from-list; ca_cancel rejects linked rows) |
| Resubmit -> SUBMITTED -> IN_REVIEW -> SEND_LGT again | | NEW ca row; old DECLINED row stays as history |

Because LGT Approve lands on APPROVED (never back on IN_REVIEW), APPROVE at >= limit is ALWAYS rejected; no budget-vs-amount compare
is needed (SPEC acceptance 6 holds automatically). Limit `ORDESK_PAYMENT_LGT_LIMIT` = 50000 pesos;
`ap_needs_lgt($t)` = `(int)round((float)$t['amount']*100) >= ORDESK_PAYMENT_LGT_LIMIT*100` (amount is a 2-decimal DECIMAL string).

## Role answer (VERIFIED in code)
- TC is stored as raw role `TC` (helpers/access.php:21-33; `ordesk_is_team_coordinator()` :51). `ordesk_current_role()` (:45-47) returns
  `ordesk_effective_role()` (:37-41, TC -> MANAGER alias), and `ordesk_is_accounting_team()` (:296) -> `ordesk_is_staff_department` (:211-216)
  uses that effective role -> an ACCOUNTING TC IS `is_acc` / `is_staff` today.
- Today `ap_actor()['is_acc_manager']` = `$isAcc && raw === 'MANAGER'` (helpers/accounting_payments.php:54) -> an Accounting TC CANNOT approve;
  live bell :923 also checks raw MANAGER. `ap_handlers()` :88 already lists TC.
- Finance Dept Manager (department FINANCE, raw MANAGER) is NOT Accounting: `ordesk_is_accounting_team` false; module access :599-601 gives
  MANAGE -> today a plain *requester*, cannot see other departments' tickets (`ap_can_view` :67-71).
  `ordesk_parent_manager_covers(['ACCOUNTING'])` (:131-137; FINANCE -> ACCOUNTING in `ordesk_department_sections` :107) identifies them.
- Proposed (needs John approval, permission):
  | Action | Acc STAFF | Acc TC | Acc raw MANAGER | Finance Dept Manager | Admin |
  |---|---|---|---|---|---|
  | Start review / Return / Assign / Remark / Mark Paid | yes | yes | yes | Q1 | yes |
  | Send to LGT | yes (Q4) | yes | yes | Q1 | yes |
  | Approve (< limit) | no | YES (new) | yes (kept, Q2) | Q1 | yes |
  Submitter can never process own ticket (:236).

## Verified facts used
- Requesting dept on LGT row: `ACCOUNTING` exists in group `FINANCE` (`ordesk_department_groups` helpers/access.php:121) and is NOT unset by
  `ca_picker_groups()` (helpers/ceo_approvals.php:187-192). `ca_group_of('ACCOUNTING')` (:95-100) = FINANCE -> row shows Finance > Accounting. No fallback needed for involved_1.
- involved_2 = ticket department; valid only if in `ca_picker_groups()` values and != ACCOUNTING. `ADMIN`, `EXECUTIVE`, parent keys
  (`FINANCE`, `MANPOWER PLANNING`) fail validation -> fallback (Q3, default `CASH MANAGEMENT`).
- Nested transaction trap: `ca_create` -> `ca_tx` -> `ap_tx` -> `mysqli_begin_transaction` (helpers/accounting_payments.php:98-111). Starting it
  inside another ap_tx implicitly COMMITS the outer one. So `ca_insert_request` must contain NO transaction.
- CEO gets VIEW on ACCOUNTING_PAYMENTS (helpers/access.php:654-655) and `ap_can_view` passes is_ceo (:69) -> LGT can open
  `accounting_payment_file.php?id=<file id>` (gates :10, :16). Non-viewers still 403. No file copy.
- helpers/ceo_approvals.php:30 already `require_once`s accounting_payments.php. accounting_payments.php must `require_once` ceo_approvals.php
  lazily INSIDE `ap_send_lgt` only (live_notifications.php:937 notes a ca_* clash; no top-level require).
- Ticket numbers are `ACC-YYYY-NNNN` (:118-124); LGT display `LGT-001` via `ca_display_no`. SPEC "PR-..." text -> use real numbers.
- acc_payment_tickets readers: accounting_payments.php, helpers/accounting_payments.php, helpers/live_notifications.php, sidebar.php:2932-2933
  (badge counts SUBMITTED only -> no change), tasks/accounting-payment-tickets/check.php. No dashboard caller.
- `ap_notice_ready` (:342-346) has NO static cache -> `ap_lgt_ready` copies that (no cache), so check scenario C on a second DB is honest.

## Impact / Heads-up (area -> why it can break -> check)
1. `ca_create(` callers: ceo_approvals.php:101 + tasks/ceo-approval-tickets/check.php:29,134-235 -> split must be behaviour-identical (same
   validation order, same tx, same file cleanup) -> ceo-approval-tickets check.php stays green + Grep `ca_create(`.
2. `ca_decide` hook (helpers/ceo_approvals.php:276-292) runs for EVERY LGT decision -> must no-op for unlinked rows and before the column
   exists -> scenario C + ceo check stays green.
3. Hardcoded status lists: helpers/accounting_payments.php:7, :225-229, :243; accounting_payments.php:25 (chip), :72 (action whitelist),
   :218-219, :228-231 (Next step), :301-305 (buttons), :348 (stat chips); ceo_approvals.php:379-384 (Return), :417-421 (cancel) -> Grep before edit.
4. helpers/live_notifications.php:923-925 (approver bell raw MANAGER -> add TC), :928 (requester APPROVED/RETURNED, unchanged), :948 (Accounting
   would get a second "LGT decision" bell for the linked ca row -> skip linked rows), new LGT-approved query -> one bell per event.
5. TO_ACT / involved: `ca_can_act` :162, `ca_counts` TO_ACT :387-389, live :950-952 -> phantom "mark done" for ACCOUNTING + ticket dept ->
   hook closes involved rows; check TO_ACT = 0 after LGT approve.
6. `ca_is_requester_section` (:168) is TRUE for every ACCOUNTING user on a linked row (requester_department=ACCOUNTING) -> could cancel in
   ceo_approvals.php -> server block in `ca_cancel` + hide button. Resubmit cannot happen (linked rows never reach RETURNED).
7. Role change :54 / :243 / live :923 -> existing raw MANAGER approvers must keep working -> tasks/accounting-payment-tickets/check.php:100,131-132 stays green (amount 12,500 < limit, unaffected by hard block).

## Migration (needs John approval - schema; approved in SPEC)
File: `migrations/V2_1007_accounting_payment_lgt.sql` (clean, ADD only, no information_schema, no verification queries):
```sql
ALTER TABLE acc_payment_tickets
  ADD COLUMN ceo_approval_id INT NULL,
  ADD INDEX idx_acc_ceo (ceo_approval_id);
```
status is VARCHAR(20) -> FOR_LGT needs no ALTER. No ceo_approvals change.

## Tasks

### T1 (veronica) Limit, status, readiness, role flags - helpers/accounting_payments.php:1-60 - NEEDS JOHN APPROVAL (permission)
- Before :6: `if (!defined('ORDESK_PAYMENT_LGT_LIMIT')) define('ORDESK_PAYMENT_LGT_LIMIT', 50000);`
- :7 `ap_statuses()` add `'FOR_LGT' => 'For LGT Approval'` after IN_REVIEW.
- Add `ap_needs_lgt(array $t)` (integer centavos) and `ap_lgt_ready($conn)` (SHOW COLUMNS ... LIKE 'ceo_approval_id', no static cache, like :342).
- :54 add `'is_acc_approver' => $isAcc && in_array($raw, ['TC','MANAGER'], true)`; keep `is_acc_manager` (Grep its readers first). Q1 decides whether `ordesk_parent_manager_covers(['ACCOUNTING'])` joins `is_staff` + `is_acc_approver`.
- Check: `php -l`.

### T2 (veronica) APPROVE hard block + SEND_LGT + sync - helpers/accounting_payments.php:221-284 (+ new functions after :284)
- :243 gate -> `is_acc_approver || is_admin`, message "Only the Accounting TC or manager can approve."; then `if (ap_needs_lgt($t))` throw "This request needs LGT approval first.".
- New `ap_send_lgt($conn, array $a, $id)`: require_once ceo_approvals.php; `ca_ready` + `ap_lgt_ready` else "LGT link is not installed yet.";
  ticket viewable, `is_staff`, not submitter, status IN_REVIEW. Ca input: description "Payment request ACC-… from Accounting: payee X, PHP 75,000.00,
  due …, requested by <dept>. Purpose: …" (cut purpose so total <= 5000), request_type OTHER + other "Payment request", priority NORMAL, date_needed '',
  has_budget 1 + budget = amount, involved_1 ACCOUNTING, involved_2 = ticket dept or Q3 fallback. `$c = ca_clean_input($in)` BEFORE the tx
  (amount > 999,999,999.99 fails its 9-digit budget rule with a clear message - acceptable). Actor = `ca_actor()` with department forced 'ACCOUNTING', group 'FINANCE'.
  One `ap_tx`: `$caId = ca_insert_request($conn, $ca, $c, null)`; `UPDATE acc_payment_tickets SET status='FOR_LGT', ceo_approval_id=? WHERE id=? AND status='IN_REVIEW'`
  (<1 -> "changed by someone else"); `ap_log(... 'SEND_LGT', 'Sent to LGT as LGT-00N', 'IN_REVIEW', 'FOR_LGT')`.
- New `ap_lgt_link($conn, $caId)` -> ticket row or null (null when !ap_lgt_ready).
- New `ap_lgt_sync($conn, array $caRow, $newStatus, $comment, array $caActor)` (runs inside ca_tx, NO own tx): ticket = ap_lgt_link; none -> return.
  APPROVED -> `UPDATE … SET status='APPROVED', approved_by=?, approved_at=NOW(), last_remarks=? WHERE id=? AND status='FOR_LGT'`; close involved:
  `UPDATE ceo_approval_involved SET status='DONE', done_by=?, done_note=?, done_at=NOW() WHERE approval_id=? AND status='OPEN'`; ap_log LGT_APPROVED.
  DECLINED -> status RETURNED, last_remarks "LGT: <comment>", ap_log LGT_DECLINED. Ticket update 0 rows -> throw InvalidArgumentException(CA_STALE) (rolls back the LGT decision).
  ap_log only reads user_id/email/raw_role/department -> ca actor fits.
- Check: `php -l`; scenarios A, B.

### T3 (veronica) ca_create split + ca_decide hook + linked guards - helpers/ceo_approvals.php:253-326 - NEEDS JOHN APPROVAL (permission seam; approved in SPEC)
- :254-274 split: `ca_insert_request($conn, array $a, array $c, $file)` = lines 261-272 verbatim (no tx, no permission check, returns id).
  `ca_create` keeps :255-259, then `return ca_tx($conn, function () use (...) { return ca_insert_request($conn, $a, $c, $file); }, $paths);`.
- :284-291 `ca_decide`: after the PENDING check `$link = ap_lgt_link($conn, (int)$row['id']);` if `$link && $action === 'RETURN'` throw
  "Use Approve or Decline for payment requests."; inside the ca_tx after ca_log: `if ($link) ap_lgt_sync($conn, $row, $new, $comment, $a);`.
- :318-321 `ca_cancel`: linked -> throw "This LGT request belongs to a payment request and cannot be cancelled here."
- Check: `php -l`; ceo-approval-tickets check.php green; scenario C.

### Checkpoint 1: `php -l` both helpers + tasks/ceo-approval-tickets/check.php + tasks/accounting-payment-tickets/check.php green.

### T4 (veronica) Bell - helpers/live_notifications.php:915-952
- :923 approver gate -> raw role in ['MANAGER','TC'] (matches T1).
- After :921 inside the Accounting block, guarded by `ordesk_live_column_exists($conn,'acc_payment_tickets','ceo_approval_id')`: APPROVED tickets with
  ceo_approval_id IS NOT NULL, 7-day window, LIMIT 30 -> kind `ACC_LGT_APPROVED`, title "LGT approved", text "<ACC-…> was approved by LGT and is ready to pay.", action "Open Request".
- :948 add (same guard) `AND id NOT IN (SELECT ceo_approval_id FROM acc_payment_tickets WHERE ceo_approval_id IS NOT NULL)`.
- Requester: no change (:928 already rings APPROVED/RETURNED, remark carries "LGT: …"). sidebar.php:2932-2933: no change (SUBMITTED only).
- Check: `php -l`; scenario A bell counts.

### T5 (karen) Ticket detail UI - accounting_payments.php:23-25, :72, :212-313, :348
- :25 chip: `"FOR_LGT" => "orange"` (all 6 classes are used; no new color; label "For LGT Approval" tells it apart from In Review).
- :72 whitelist add `SEND_LGT` -> `ap_send_lgt`, flash "Sent to LGT as LGT-00N.".
- :219 `$canApproveRole = $actor["is_acc_approver"] || $actor["is_admin"]`; add `$needsLgt = ap_needs_lgt($ticket)`, `$link = ap_lgt_link(...)` by ticket id (or read `$ticket["ceo_approval_id"] ?? null`, no extra query).
- :230 IN_REVIEW Next step: needsLgt -> "Next step: the amount is PHP 50,000.00 or more, so Accounting sends this request to LGT." else "Next step: the Accounting TC approves, or Accounting sends it to LGT or returns it."
  FOR_LGT: "Next step: waiting for LGT approval (LGT-00N)." APPROVED + linked: "Approved by LGT. Next step: Accounting pays and records the NetSuite reference."
- :301-304: IN_REVIEW && !needsLgt && approver -> Approve (own-ticket disabled note kept). IN_REVIEW && is_staff && !own -> "Send to LGT"
  (btn-primary + title "Amount is PHP 50,000 or more" when needsLgt, btn-light otherwise). Column missing -> disabled + "LGT link is not installed yet.".
- Facts list (:238-247): linked -> "LGT request" = link `ceo_approvals.php?mode=view&id=<caId>` text `LGT-00N`.
- :348 stat chips add "FOR_LGT". Cancel (:308) unchanged (server rejects FOR_LGT).
- Check: `php -l`; render desktop + mobile (vault tools/ui-render): IN_REVIEW >= limit, FOR_LGT.

### T6 (karen) LGT detail block - ceo_approvals.php:342-421
- `$pay = ap_lgt_link($conn, $rid)`; files `ap_files($conn, $pay["id"])` (helpers loaded via helpers/ceo_approvals.php:30).
- New card above "Request" when `$pay`: "Payment request from Accounting" - ticket no (link to accounting_payments.php?mode=view&id=), payee, amount,
  due date, requesting department, purpose, files -> `accounting_payment_file.php?id=<file id>` "Open file" (target _blank rel noopener).
- :379-384 linked: label "Comment (required to decline)", Return button hidden. :417-421 cancel form hidden for linked. :342 linked PENDING:
  "Next step: LGT approves or declines this payment request."
- Check: `php -l`; render desktop + mobile linked PENDING row.

### T7 (veronica) migrations/V2_1007_accounting_payment_lgt.sql - NEEDS JOHN APPROVAL (schema; approved in SPEC). SQL above, nothing else.

### T8 (veronica) tasks/accounting-payment-lgt/check.php (harness from tasks/ceo-approval-tickets/check.php:43-103, :241-251; own fixture DB, DROP at end)
- A "Above limit via LGT": 50,000.00 ticket -> APPROVE rejected; Accounting TC SEND_LGT -> one PENDING ca row (budget 50000.00, OTHER/"Payment request",
  dept ACCOUNTING group FINANCE, involved ACCOUNTING + ticket dept), ticket FOR_LGT, logs both sides; CANCEL, ca RETURN, ca_cancel rejected;
  LGT APPROVE -> ticket APPROVED, involved DONE, TO_ACT ACCOUNTING = 0; exactly one ACC_LGT_APPROVED bell, no CEO_UPDATE bell for that row; MARK_PAID -> PAID.
- B "Decline and resend": DECLINE "Need quotation" -> RETURNED, last_remarks "LGT: Need quotation"; resubmit -> review -> SEND_LGT = NEW ca id;
  submitter cannot SEND_LGT own; Admin can; 49,999.99: TC approves, STAFF approve rejected; forced failure (seq row removed) rolls back both tables.
- C "Unlinked + pre-column": unlinked ca row approve/return unchanged; second DB without the column: SEND_LGT -> "LGT link is not installed yet.", ca_decide works, live feed builds.
- Run also tasks/ceo-approval-tickets/check.php + tasks/accounting-payment-tickets/check.php (no assert edits).

### Checkpoint final (one batch): `php -l` helpers/accounting_payments.php helpers/ceo_approvals.php helpers/live_notifications.php accounting_payments.php ceo_approvals.php tasks/accounting-payment-lgt/check.php + the 3 checks.

## UI preview (English only)
```
Desktop - accounting_payments.php?mode=view
< Back to Payment Requests        ACC-2026-0012  [For LGT Approval]  Handler: ana@...
Next step: waiting for LGT approval (LGT-004).
| Payee ACME Supplies | Amount PHP 75,000.00 | Due Dec 20, 2026 | LGT request LGT-004 |
IN_REVIEW >= limit:  [Send to LGT] [Return for correction] [Add remark]   (no Approve)
IN_REVIEW <  limit:  [Approve] [Send to LGT] [Return for correction] [Add remark]
Desktop - ceo_approvals.php?mode=view (linked)
| Payment request from Accounting  ACC-2026-0012                  |
| ACME Supplies - PHP 75,000.00 - Due Dec 20, 2026 - Stock Mgmt   |
| Files: invoice.pdf [Open file]  quotation.pdf [Open file]       |
| Comment (required to decline) [............] [Approve] [Decline] |
Mobile: same cards stacked, buttons full width (existing .ap-actions).
```

## Later (not now)
- ACC_APPROVE bell (:924) still rings approvers for >= limit IN_REVIEW tickets ("ready for approval") - refine once used.
- "Needs LGT" tag on list rows - nice, not core.
- Amounts > PHP 999,999,999.99 cannot go to LGT (ca budget 9 digits) - no such tickets expected.
- Cancel while FOR_LGT, LGT reminders, per-type limits, limit in UI, NetSuite, Smart Billing link - per SPEC Later.

## Questions for John
1. Finance Department Manager (dept FINANCE, raw MANAGER): today a plain requester with no view of Accounting's queue. Give full Accounting powers in Payment Requests (view all, Approve < limit, Send to LGT, Mark Paid)? [Recommended: YES via `ordesk_parent_manager_covers(['ACCOUNTING'])` in ap_actor is_staff + is_acc_approver; permission change.]
2. Keep raw MANAGER inside ACCOUNTING as approver next to TC? [Recommended: YES - existing users + existing check rely on it.]
3. involved_2 fallback when the ticket department is not a valid LGT picker value (ADMIN, EXECUTIVE, FINANCE parent)? [Recommended: CASH MANAGEMENT; auto-closed on LGT approve anyway.]
4. Accounting STAFF (not only TC) may Send to LGT? [Recommended: YES - John answer 2 "an Accounting user clicks Send to LGT".]
