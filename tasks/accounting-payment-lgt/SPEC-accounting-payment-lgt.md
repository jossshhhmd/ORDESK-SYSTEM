# SPEC: Accounting Payment Ticketing -> LGT escalation (DRAFT, not approved)

Status: DRAFT 2026-12-03 (Vision). Needs John "approve" (schema + permission seam) before Homer.
Source decisions: vault NEXT.md 2026-12-03 (limit PHP 50,000, one setting; no dept-head step; LGT decline = back
to requester, no final Rejected). Reuses the LGT seam described in tasks/accounting-smart-billing/SPEC-accounting-smart-billing.md
("Reuse map" + "Flow" step 2-3); does not copy it.

## Goal
Payment requests at or above a single peso limit get LGT approval inside the existing Payment Ticketing flow,
with no copy-paste between modules. Below the limit nothing changes. NetSuite stays manual (Mark Paid keeps the
typed NetSuite ref). Accounting has not confirmed its real process; this is our simple flow, refined later.

## Users (no new role)
- Requester: Stock Management / Admin Office (any dept with ACCOUNTING_PAYMENTS MANAGE, `ap_actor()['can_request']`
  helpers/accounting_payments.php:58).
- Accounting staff (`is_acc`, :43) - review, return, send to LGT, mark paid.
- Accounting Manager / System Admin (`is_acc_manager` raw MANAGER :54, `is_admin`) - approve.
- LGT (raw role CEO, `ca_can_decide()` helpers/ceo_approvals.php:158) - approve / decline in ceo_approvals.php.

## Flow + statuses
New status `FOR_LGT` (label "For LGT Approval"). Everything else unchanged.

| Action (who) | From | To | Notes |
|---|---|---|---|
| Submit (requester) | - | SUBMITTED | ap_create :202, unchanged |
| START_REVIEW (Accounting, not submitter) | SUBMITTED | IN_REVIEW | unchanged :225 |
| RETURN (Accounting, remark required) | SUBMITTED, IN_REVIEW | RETURNED | unchanged :226 |
| APPROVE (Acc Manager/Admin, not submitter) | IN_REVIEW | APPROVED | amount < LIMIT, or amount >= LIMIT AND linked LGT row APPROVED with budget = current amount |
| SEND_LGT (Accounting staff/Manager/Admin, not submitter) - NEW | IN_REVIEW | FOR_LGT | only when amount >= LIMIT and no APPROVED LGT link for the current amount; creates the LGT request |
| LGT Approve (in ceo_approvals.php) | FOR_LGT | IN_REVIEW | hook; ticket waits for Manager APPROVE (default, see Q1) |
| LGT Decline (in ceo_approvals.php, comment required) | FOR_LGT | RETURNED | hook; `last_remarks` = "LGT: <comment>" |
| Resubmit (requester) | RETURNED | SUBMITTED | ap_resubmit :287 unchanged; amount may change; limit re-checked at next IN_REVIEW |
| MARK_PAID (Accounting) | APPROVED | PAID | unchanged :228 |
| CANCEL | SUBMITTED, IN_REVIEW, RETURNED, APPROVED | CANCELLED | FOR_LGT NOT cancellable (default, Q3) |

"Automatic": on an IN_REVIEW ticket with amount >= LIMIT the detail page shows "Send to LGT" instead of "Approve"
(server enforces the same rule in ap_transition; a direct APPROVE POST is rejected with
"This request needs LGT approval first."). No department-head step anywhere.

Limit: `ORDESK_PAYMENT_LGT_LIMIT` = 50000 (pesos), `if (!defined(...)) define(...)` at the top of
helpers/accounting_payments.php (same switch style as ORDESK_CONTRACTS_SHARE, helpers/access.php:606-611 per Smart
Billing spec, unverified line). Boundary: needs LGT when amount >= limit (PHP 50,000.00 needs LGT; 49,999.99 does
not). Compare in integer centavos (`(int)round($amount*100) >= LIMIT*100`), never float `>=`.

## Role matrix
| Action | Requester | Acc staff | Acc Manager | System Admin | LGT (CEO) |
|---|---|---|---|---|---|
| Submit / Resubmit / Cancel own (SUBMITTED, RETURNED) | yes | - | - | resubmit yes (:290) | - |
| Start Review / Return | - | yes | yes | yes | - |
| Send to LGT | - | yes | yes | yes | - |
| Approve | - | - | yes | yes | - |
| LGT Approve / Decline | - | - | - | no (`ca_can_decide` raw CEO only) | yes |
| Mark Paid | - | yes | yes | yes | - |
| View ticket + files | own dept | yes | yes | yes | yes (`ap_can_view` :69 is_ceo) |
Submitter can never process own ticket (:236), including SEND_LGT.

## Link to the LGT request (no duplicate helper)
- New column `acc_payment_tickets.ceo_approval_id INT NULL` (latest link). History of earlier links = ticket log rows.
- SEND_LGT, inside one `ap_tx`: create the ceo_approvals row, set ticket FOR_LGT + ceo_approval_id
  (`WHERE id=? AND status='IN_REVIEW'`), ap_log. Any failure rolls back both.
- Seam (permission change, needs approval): `ca_create()` :254 gates on `ca_actor()['can_request']` (:119 =
  CEO_APPROVALS MANAGE, excludes Admin + acting mode) and reads requester fields from the session. Accounting staff
  may not have CEO_APPROVALS MANAGE (unverified) and System Admin never does. Split `ca_create` into the gated
  wrapper + inner `ca_insert_request($conn,$a,$c,$file)` (same body, behaviour-identical, same pattern as the
  Smart Billing `ap_create`/`ap_create_saved` split). The payment helper calls the inner function after its own
  ap_transition permission check, with a ca-shaped actor built from the session (`ca_actor()`; never pass ap_actor).
  Requester on the LGT row = the Accounting user who sent it (department ACCOUNTING; Admin's department may be
  blank -> fall back to 'ACCOUNTING', unverified).
- Input passed through `ca_clean_input()` :204 (no bypass): description "Payment request PR-2026-0012 (open in
  Payment Requests): payee X, PHP 75,000.00, purpose ..., requested by STOCK MANAGEMENT, due 2026-12-20"
  (>= 10 chars), request_type OTHER + other "Payment request" (Q4), priority NORMAL, date_needed BLANK (past due
  dates are rejected :222; due date stays in the description), has_budget + budget = ticket amount,
  involved_1 = ACCOUNTING, involved_2 = ticket department. Both must be in `ca_picker_groups()` :187, which unsets
  the ADMIN group (:189): if Admin Office lives in that group, validation fails (UNVERIFIED - Homer checks
  `ordesk_department_groups`; fallback involved_2 = a valid group value). No file upload (LGT opens ticket files).
- Sync = one hook in `ca_decide()` :276 inside its existing ca_tx: if a ticket has ceo_approval_id = this row
  (column-exists guard), move it with `WHERE id=? AND status='FOR_LGT'`; 0 rows -> throw CA_STALE so the LGT
  decision also rolls back. APPROVE -> IN_REVIEW; DECLINE -> RETURNED. Log on both sides.
- RETURN on linked rows: ca_decide offers APPROVE/DECLINE/RETURN (:278). A ca RETURNED row would wait for a
  ca_resubmit nobody does. For linked rows the LGT page hides Return and the server rejects it
  ("Use Approve or Decline for payment requests."). Re-escalation after resubmit = a NEW ca row; the old DECLINED
  row stays as history.
- Ticket edited while FOR_LGT: impossible (only RETURNED is editable, :291). Amount changed on resubmit: APPROVE
  guard compares link budget to current amount, so an old LGT approval never covers a bigger amount.
- Ticket cancelled while FOR_LGT: blocked (default). LGT-row cancel by requester (`ca_cancel` :318) on a linked
  row: block for linked rows, otherwise the ticket is stuck in FOR_LGT.
- Involved-department tasks: after LGT approves, `ca_can_act` :162 / TO_ACT :389 show the linked row as an OPEN
  "mark done" item for ACCOUNTING and the requesting dept. Hook also sets the linked row's involved rows DONE
  (default, Q5) so no phantom task appears.

## Files to LGT
LGT view (ceo_approvals.php detail) shows a "Payment request PR-..." block for linked rows: payee, amount, due date,
purpose, and the ticket file list linking to accounting_payment_file.php. That endpoint gates on
`ordesk_require_module_access('ACCOUNTING_PAYMENTS')` (:10) + `ap_can_view` (:16); CEO = VIEW per
helpers/access.php:655 (owner-check branch, unverified for CEO in general). No file copy.

## Bell / notifications (helpers/live_notifications.php)
- LGT: no new query - the PENDING ceo_approvals row already rings (:944).
- Requester: RETURNED already rings (:928); remark text shows the LGT reason.
- Accounting: add one query for tickets moved FOR_LGT -> IN_REVIEW (LGT approved, "ready for manager approval"),
  7-day window, LIMIT 30, beside :924. Heads-up: :948 also rings ACCOUNTING for the ca row (requester_department
  ACCOUNTING) -> possible double bell; dedupe by skipping linked rows in :948 (default) or accept.

## Chips / filters / counts
- `ap_statuses()` :7 add FOR_LGT -> picked up by filter select (:360), ap_summary (:473), log labels (:324).
- Manual: `apx_chip` :25 add FOR_LGT (reuse orange or cyan; CSS :34-36 has no purple - no new color),
  stat chip list :348 add FOR_LGT, CANCEL from-lists :229/:240 stay without FOR_LGT, "Next step" line near :231
  ("Waiting for LGT approval (LGT-0012).").
- Dashboard callers of acc_payment_tickets outside accounting_payments.php: none found in dashboard.php (unverified
  for accounting_dashboard / reports; Homer greps `acc_payment_tickets` + `'APPROVED'`).

## Activity log
acc_payment_ticket_logs (VARCHAR(20) old/new_status, migration :51-52): SEND_LGT ("Sent to LGT as LGT-0012"),
LGT_APPROVED, LGT_DECLINED (comment). ceo_approval_logs: CREATE via existing ca_log, decision via existing ca_decide log.

## Schema (ADD only, needs approval)
- `ALTER TABLE acc_payment_tickets ADD COLUMN ceo_approval_id INT NULL, ADD INDEX idx_acc_ceo (ceo_approval_id);`
- status is VARCHAR(20) (migration V2_949 :5) -> FOR_LGT needs no ALTER. No ceo_approvals change.
- Readiness guard `ap_lgt_ready($conn)` (SHOW COLUMNS, same style as `ap_notice_ready` :342): before import the
  page works as today and SEND_LGT shows "LGT link is not installed yet."; APPROVE above limit is then blocked.

## MVP (build now)
FOR_LGT status, limit constant, SEND_LGT action, ca_create split, ca_decide hook, linked-row Return/Cancel block,
LGT detail block with ticket files, chip/filter/stat entries, 1 bell query, migration file, checks.

## Later (not now)
- NetSuite integration - parked by John.
- Department-head approval - John: not needed.
- Smart Billing link - its own spec; its tickets go through this same rule automatically.
- Cancel while FOR_LGT / LGT timeout reminders - no evidence of need yet.
- Per-department or per-type limits, limit editable in UI - one constant is enough until Accounting confirms.

## Acceptance criteria
1. 49,999.99 ticket: IN_REVIEW shows Approve, no Send to LGT; flow identical to today.
2. 50,000.00 ticket: IN_REVIEW shows Send to LGT only; direct APPROVE POST rejected.
3. Send to LGT creates one PENDING LGT row (budget = amount, links ticket), ticket FOR_LGT, both logged; failure rolls back both.
4. LGT Approve -> ticket IN_REVIEW -> Manager Approve -> APPROVED -> Mark Paid with NetSuite ref.
5. LGT Decline (comment) -> ticket RETURNED with "LGT: <comment>"; resubmit -> SUBMITTED; if still >= limit, Send to LGT makes a NEW LGT row.
6. Resubmit with higher amount: old LGT approval does not allow APPROVE.
7. Linked LGT row: Return hidden + rejected server-side; requester ca_cancel rejected; ticket FOR_LGT not cancellable.
8. Submitter cannot SEND_LGT own ticket; Admin can SEND_LGT; TC cannot APPROVE (raw role rule :39).
9. LGT sees ticket summary + opens ticket files; non-viewers get 403 on the file endpoint.
10. CSRF on every POST; status guards `WHERE status=?` on both tables; English-only text; page works before SQL import.

## Impact / Heads-up (area -> why -> how to check)
1. ca_create callers (ceo_approvals.php create POST; Smart Billing plan) -> split must be behaviour-identical ->
   ceo-approval-tickets check.php stays 63/0 + Grep `ca_create(`.
2. ca_decide (ceo_approvals.php:111) -> new hook runs inside LGT decisions for every row -> must no-op for unlinked
   rows and before the column exists -> check.php scenario on unlinked approve.
3. Hardcoded status lists (accounting_payments.php :25, :72 action whitelist, :348; ap_transition :224-240) ->
   FOR_LGT missing = gray chip / action rejected -> Grep `'APPROVED'` in accounting_payments.php + helpers.
4. live_notifications.php :924-948 -> new query + double bell to Accounting -> one bell per event in check.
5. ceo_approvals TO_ACT / involved tasks (:162, :389) + LGT counts -> phantom "mark done" for linked rows ->
   hook closes involved rows; check counts.

## Suggestions (bug-preventing, optional)
- One `ap_needs_lgt($ticket)` helper used by page buttons and ap_transition so UI and server never disagree.
- Show "LGT-0012" as a link on the ticket and "PR-..." on the LGT row both ways.
- Put the limit value in the Send to LGT button title ("Amount is PHP 50,000 or more").

## UI preview (ticket detail, desktop; mobile = same blocks stacked, buttons full width)
```
< Back to Payment Requests                      PR-2026-0012   [For LGT Approval]
+---------------------------------------------------------------+
| Payee ACME Supplies   Amount PHP 75,000.00   Due 2026-12-20   |
| Next step: Waiting for LGT approval (LGT-0012)                |
+---------------------------------------------------------------+
IN_REVIEW, >= limit:   [Return]  [Send to LGT]   (Approve hidden)
After LGT approve:     [Return]  [Approve]       "LGT approved on Dec 4"

LGT page (ceo_approvals.php detail, linked row):
| Payment request PR-2026-0012 - ACME Supplies - PHP 75,000.00 |
| Files: invoice.pdf  quotation.pdf                            |
| [Approve]  [Decline]    (no Return)                          |
```
Better idea:
1. (Recommended) LGT Approve goes straight to APPROVED (skip the second Manager click) - fewer steps; LGT is the
   higher authority. Trade-off: manager never sees it after LGT.
2. Auto Send to LGT on Start Review when amount >= limit - zero clicks, but Accounting cannot review before LGT sees it.
3. Small "Needs LGT" tag on list rows >= limit so Accounting sees them before opening.

## Open questions (defaults in brackets)
1. LGT Approve -> IN_REVIEW for Manager Approve, or straight to APPROVED? [IN_REVIEW, per "goes to Accounting
   Manager"; Better idea 1 is the alternative]
2. Who may Send to LGT: any Accounting staff, or Manager only? [any non-submitter Accounting staff + Admin]
3. Allow Cancel while FOR_LGT (would also cancel the PENDING LGT row)? [No]
4. LGT request type: OTHER + "Payment request", or add code-only type PAYMENT to `ca_request_types()` :78? [OTHER]
5. Close the linked row's involved "mark done" tasks automatically on LGT approve? [Yes]
6. Requester dept on the LGT row = ACCOUNTING (sender) or the ticket's department? [ACCOUNTING; ticket dept named in description]
7. Bell dedupe for Accounting (:948 vs new query)? [skip linked rows in :948]

## JOHN ANSWERS to Open questions (2026-12-03) - these SUPERSEDE the defaults above
1. LGT Approve = ticket is good: goes straight to APPROVED (NOT back to IN_REVIEW for the Manager). Accounting and the requester both see it (status + bell). Next step is Mark Paid. (Main's reading of "good na"; confirm at approve.)
2. Accounting decides: when the amount is large or money is involved, an Accounting user clicks "Send to LGT" ON the payment ticket itself. The requester files NO second LGT ticket. (Open: is 50,000 limit still a hard block on Manager Approve, or only a hint? Main recommends: hard block at >= limit, manual send also allowed below limit.)
3. No cancel while FOR_LGT.
4. LGT request type = Other + text "Payment request"; the LGT view must show that it came from Accounting.
5. Yes: auto-close involved "mark done" tasks on LGT approve.
6. LGT row requesting Department = Finance, Section = Accounting (UNVERIFIED that Finance/Accounting exist in ca_picker_groups; Homer must check).
7. Yes: dedupe Accounting bell.
Decline (earlier): back to requester as RETURNED "LGT: reason", requester fixes + resubmits.

## JOHN FINAL (2026-12-03)
- Limit = A: HARD BLOCK. Ticket amount >= ORDESK_PAYMENT_LGT_LIMIT (50000) cannot be Approved without LGT approval; Accounting may also Send to LGT manually below the limit.
- ROLE CORRECTION: Accounting is a SECTION (under Finance). The section lead is the Accounting TC (Team Coordinator), NOT a Manager; the Manager handles the whole Department. So "Approve below limit" = Accounting TC (not "Accounting MANAGER" as in helpers/accounting_payments.php:243 and ap_actor is_acc_manager :54). Homer MUST verify how the Accounting TC is represented (raw role TC vs MANAGER, see memory team-coordinator-role: TC = MANAGER alias for team checks only, raw role for approvals) and decide who may Approve / Send to LGT / Mark Paid: TC, Accounting staff, Dept Manager, Admin. UNVERIFIED; ask John if unclear.
- NOT yet an explicit "approve" at time of writing.
