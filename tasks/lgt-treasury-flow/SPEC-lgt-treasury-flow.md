# SPEC: lgt-treasury-flow (DRAFT, awaiting John "approve")

Source: John meeting 2026-12-04 (vault NEXT.md top entry "LGT + ACCOUNTING + TREASURY FLOW REVISION"). No plan, no code here.
Bundles 4 slices that can ship and be tested apart. Build order: S1 Priority -> S2 Payee -> S3 Treasury flow -> S4 Company.

## Goal
- LGT, not the requester, decides how urgent a request is.
- Every payment states who receives the money (Payee).
- Payment moves Accounting -> Treasury (full or up to 5 partials) -> back to Accounting for Complete. LGT can follow every step on the LGT Approval view.
- Every ORDESK user is tagged to a Company (subsidiary), and tickets show it.

## Users
- Requester (any department with LGT New Request / Payment Request access).
- LGT (raw role CEO; System Admin may test through `ca_can_decide`, helpers/ceo_approvals.php:158).
- Accounting team, STAFF/TC/MANAGER (`ordesk_is_accounting_team`, helpers/access.php:294).
- Treasury: new section TREASURY under FINANCE. John assigns the users.
- System Admin (user control: Company field and backfill).

## MVP (build now)
S1 Priority
- Remove the Priority picker and the "Urgent requests need a Date Needed" note from New Request and Resubmit (ceo_approvals.php:271-278). Date Needed stays, optional for all.
- `ca_clean_input` (helpers/ceo_approvals.php:219-253): new rows get NORMAL. Drop the urgent-date rule (:231-240). Resubmit keeps the stored priority, including legacy LOW/HIGH (:218). Remove `priority`/`priority_reason` from the `$keep` list (ceo_approvals.php:153).
- New LGT-only action `ca_set_priority` (Normal/Urgent) on the request view, checked with `ca_can_decide`, logged with `ca_log` ("Priority set to Urgent by LGT"). Allowed while PENDING or APPROVED (OQ3).
- Payment-linked rows (`ap_send_lgt`, helpers/accounting_payments.php:389) already send NORMAL. No change.

S2 Payee
- New required free-text "Payee" (max 190) on LGT New Request and Resubmit. Shown on the view, the list and the dashboard card.
- `acc_payment_tickets.payee` already exists (helpers/accounting_payments.php:300). `ap_send_lgt` fills the new `ceo_approvals.payee` from the ticket's payee.
- Old rows: Payee shows "Not set".

S3 Treasury flow (acc_payment_tickets)
- Treasury identity: add `TREASURY` to FINANCE in both maps (helpers/access.php:107 and :121; users.php reads `ordesk_department_groups()` :325). Add `ordesk_is_treasury_team()` modeled on :294.
- Treasury is NOT added to `is_staff` (helpers/accounting_payments.php:61). That would give Treasury Approve/Return/Cancel through `ap_transition`. Instead `ap_actor` gets `is_treasury`, `ap_can_view`/`ap_scope` get a Treasury branch (sees FOR_TREASURY..PAID only), and the Treasury actions check `is_treasury` themselves.
- Statuses: insert between APPROVED and PAID, and keep PAID as the final status (supplier notice `ap_send_notice` :452, `ap_notice_status` :494, `ap_summary` :557, dashboard.php:592/1434/1442/1514 and `ap_is_final` :13 all depend on PAID).
- The "Mark as paid" button (accounting_payments.php:296-300) is replaced by "Send to Treasury". The Accounting "Complete" button reuses MARK_PAID (NetSuite ref + paid date + notice), with its from-state moved from APPROVED to FULLY_PAID.
- LGT requests (non-payment `ceo_approvals`) whose Receiving section is ACCOUNTING and that have a budget: the "Mark as done" (`ca_mark_done`, helpers/ceo_approvals.php:408) is replaced by "Send to Treasury". It creates a linked `acc_payment_tickets` row (payee, amount = budget, `ceo_approval_id`, created_by = LGT requester, status FOR_TREASURY) and marks the involved row DONE. OQ1 asks John to confirm.
- Partial: Accounting clicks "Partial" -> inline panel (no drawer) with "1st payment".."5th payment" (amount, date, note). It shows Total / Paid / Balance. The 6th is blocked, and a partial cannot be more than the balance.
- "Send to Treasury" with no partial records one row for the full amount, so there is one code path.
- Treasury: "Mark Fully Paid" works only when Balance = 0, then goes back to Accounting.
- Return: reuse the existing RETURN (all Accounting users, remark required, helpers/accounting_payments.php:230/:254, page :320) and `ap_resubmit` (:292). Add APPROVED to its from-states (OQ5). It is not allowed once any payment row exists.
- Timeline: the LGT view (ceo_approvals.php:177) also reads `ap_logs` of the linked ticket. This is a read-side merge, with no duplicate log writes. It covers only tickets with `ceo_approval_id` (sent to LGT or created by S3). Under-50k direct tickets never reach LGT (OQ8).
- Bell + badge: Treasury gets a bell entry and a sidebar count for FOR_TREASURY/PARTIALLY_PAID. Accounting gets one for FULLY_PAID and returned resubmits. Requester and LGT get FULLY_PAID/PAID. Uses helpers/live_notifications.php:277 (ACCOUNTING source) and sidebar.php:2953-2993 (Accounting menu) / :2053-2059 (LGT badge, V2.1011).

```
Payment ticket (acc_payment_tickets)            who
SUBMITTED --Start review--> IN_REVIEW           Accounting (any)
IN_REVIEW --Approve--> APPROVED                 Acc TC/Manager (<50k)
IN_REVIEW --Send to LGT--> FOR_LGT --LGT Approve--> APPROVED   (>=50k)
SUBMITTED/IN_REVIEW/APPROVED --Return(remark)--> RETURNED --Resubmit--> SUBMITTED   Accounting / requester
APPROVED --Send to Treasury (full)----------> FOR_TREASURY        Accounting (any)
APPROVED/PARTIALLY_PAID --Partial n (<=5)--> PARTIALLY_PAID       Accounting (any)
FOR_TREASURY/PARTIALLY_PAID --Mark Fully Paid (bal=0)--> FULLY_PAID   Treasury
FULLY_PAID --Complete (NetSuite ref, date)--> PAID                Accounting (any, not own ticket)
LGT request (Receiving=ACCOUNTING, budget) --Send to Treasury--> new ticket FOR_TREASURY
CANCEL: unchanged (before any payment row)
```

S4 Company
- `users.company` (nullable). The user control create form (users.php:1339 / insert :472), edit (:1558) and the bulk insert (:651) get a "Company" dropdown of the 29 Subsidiary values. These come from a PHP list helper (one function next to `ordesk_department_sections`), not a table. Optional, "Not set" allowed.
- LGT and payment ticket views/lists show the requester's Company by JOIN on `users` (no snapshot), so the backfill covers old tickets too.
- One-time backfill `.sql` (John imports; no verification queries, no information_schema): UPDATE by Email.

## Later (not now)
- More than 5 partials: John said 5 max for now.
- Treasury bank/account selection or reference per partial: not requested.
- Per-request Company pick: John said per user only.
- Company on reports/Download Report filters: not requested. It needs the dashboard period-picker standard.
- Partial edit/delete UI: use Return + a new ticket instead (OQ4).
- Supplier list for Payee: John said free text.

## Acceptance criteria
- S1: New Request has no Priority control. Every new row is NORMAL. A blank Date Needed is accepted for any request. LGT sets Urgent on a request view and the log shows it. A non-LGT POST to set priority is rejected with CSRF + a server-side check. Resubmitting keeps LGT's choice and legacy LOW/HIGH.
- S2: Payee is required (1-190 chars, escaped on output). A payment ticket sent to LGT shows its payee on the LGT view.
- S3: Only Accounting sees "Send to Treasury"/"Partial"/"Complete". Only Treasury sees "Mark Fully Paid". A Treasury user cannot Approve/Return/Cancel (POST rejected).
- S3 limits: the 6th partial, a partial over the balance, a zero/negative amount and Fully Paid with a balance above 0 are all rejected. Complete sets PAID and the supplier notice still fires. Return with no remark is rejected.
- S3 visibility: LGT view timeline lists Sent to Treasury, each partial, Fully Paid, Complete and Return. The Treasury badge counts match its queue.
- S4: Company saves on create/edit. The ticket view shows the requester's Company. The backfill .sql is idempotent (`WHERE company IS NULL`).

## Schema (NEEDS JOHN APPROVAL, all additive/nullable)
- `ceo_approvals.payee VARCHAR(190) NULL`
- `acc_payment_tickets.status`: confirm the column type in the plan. If it is ENUM, add FOR_TREASURY, PARTIALLY_PAID, FULLY_PAID (an ALTER is needed).
- New `acc_payment_ticket_payments` (id, ticket_id, seq_no 1-5, amount DECIMAL(14,2), paid_on DATE, note VARCHAR(500) NULL, created_by, created_at; UNIQUE(ticket_id, seq_no)).
- Optional `acc_payment_tickets.treasury_at/full_paid_by/full_paid_at` NULL (or logs only, OQ9).
- `users.company VARCHAR(120) NULL`
- Migration .sql files + `*_ensure_schema` guards, as in V2_1007.

## Permission changes (NEEDS JOHN APPROVAL)
- New section TREASURY (FINANCE). `ordesk_is_treasury_team()`. ACCOUNTING_PAYMENTS access for Treasury (helpers/access.php:599/:654 boundary). LGT-only `ca_set_priority`. ACCOUNTING Receiving section loses "Mark as done" for budget requests.

## Impact / Heads-up
- Priority: callers are ca_priorities, cax_rank (ceo_approvals.php:33/86/231), the filter (:524/:553), the KPI "Urgent / High" (:593/612) and the needs list (:622). They stay valid because values are unchanged. Check: tasks/ceo-approval-tickets/check.php urgent->date rule will fail. Update the test (requirement change, not weakening).
- PAID semantics: dashboard.php:1434/1514 "Approved, ready to mark as paid" text goes stale. Retext to "Send to Treasury". Check: tasks/accounting-payment-tickets/check.php MARK_PAID from APPROVED, tasks/accounting-phase2/check_b.php notice on PAID.
- LGT sync: `ap_lgt_sync` (:408-427) sets APPROVED. Treasury starts from there, so no change. `ca_bulk_delete` (helpers/ceo_approvals.php:338) resets FOR_LGT only. Check that it never touches FOR_TREASURY+ tickets.
- Badges: live_notifications.php:277/:281 source columns and sidebar.php:2055 LGT badge query. A new Treasury menu must hide for non-Treasury users in the sidebar AND page tabs (collapsed/mobile too).
- Section list: CASH MANAGEMENT already exists under FINANCE (access.php:107) and is the ap_send_lgt fallback (:391). Adding TREASURY changes dept pickers in users.php and `ca_picker_groups`.

## Suggestions (optional, bug-preventing)
- Use the label "Mark Fully Paid" (English-only UI), not "Full Paid".
- Wrap each partial INSERT and the status UPDATE in `ap_tx` with `WHERE status IN (...)`. This blocks a double-click double partial (also `data-once`).
- Compute the balance on the server from SUM(payments), never from a posted value.
- Store money as DECIMAL, and compare in cents to avoid float balance errors.

## UI preview + Better idea
```
Desktop - Payment ticket view (Accounting)
+--------------------------------------------------------------+
| < Payment Queue   PAY-0123  [Partially Paid]                 |
| Payee: ABC Construction   Company: CORTONA   Dept: PMMD      |
| Total 300,000.00 | Paid 120,000.00 | Balance 180,000.00      |
| Payments                                                     |
|  1st  100,000.00  Dec 05  Downpayment                        |
|  2nd   20,000.00  Dec 12  Materials                          |
| [Partial]  [Send to Treasury]  [Return]                      |
|  (Partial opens inline: 3rd payment  Amount | Date | Note [Save]) |
| Timeline: Sent to LGT > LGT approved > 1st > 2nd ...         |
+--------------------------------------------------------------+
Mobile: same blocks stacked; buttons full-width, wrap.
LGT view: Priority [Normal|Urgent] segmented buttons top-right.
```
Better ideas:
1. (Recommended) One "Payments" card with a progress bar (Paid / Total). It is shared by the Accounting, Treasury and LGT views.
2. Treasury gets its own "Treasury Queue" tab under Accounting Payments, instead of a new page.
3. LGT list shows a small stage chip ("At Treasury 2/5") so LGT doesn't open each ticket.
Mockups needed (Figma-style canvas later): New Request (no priority, + Payee); LGT view priority control + merged timeline; Payment ticket view (Accounting + Treasury states, partial panel); Treasury queue; User control Company dropdown.

## Files (expected)
helpers/ceo_approvals.php, ceo_approvals.php, helpers/accounting_payments.php, accounting_payments.php, helpers/access.php, users.php, helpers/live_notifications.php, sidebar.php, dashboard.php (text), migrations/V2_xxxx_lgt_treasury.sql, migrations/V2_xxxx_users_company_backfill.sql.
Checks: one `php -l` batch, plus these updated scripts: tasks/ceo-approval-tickets/check.php, tasks/accounting-payment-tickets/check.php, tasks/accounting-payment-lgt/check.php, tasks/accounting-phase2/check_b.php. New tasks/lgt-treasury-flow/check.php covers partial limits, Treasury permission and Complete->notice.

## Open questions (recommended default in brackets)
1. "Mark as done" means the LGT Receiving=Accounting button (`ca_mark_done`) or the payment page "Mark as paid"? [Both: payment page Mark as paid -> Send to Treasury; LGT budget request Mark as done -> Send to Treasury, creating a linked ticket]
2. Is Treasury the existing CASH MANAGEMENT section? [No, a new TREASURY section; John assigns users]
3. When can LGT change priority? [While PENDING or APPROVED; locked after PAID]
4. Who enters partials, and can they be edited/deleted after Treasury receives? [Accounting enters; no edit/delete; to fix, Return before any payment or Cancel + new ticket]
5. Return after Treasury stage? [No. Return is allowed from SUBMITTED/IN_REVIEW/APPROVED only, never once a payment row exists]
6. Complete allowed only when balance = 0? [Yes: Fully Paid needs balance 0, and Complete needs FULLY_PAID]
7. Total changes on resubmit after LGT approval? [An amount increase goes back to LGT (stale approval). A decrease or same amount stays with Accounting]
8. Under-50k direct tickets never reach LGT. Should they still show in LGT monitoring? [No; LGT sees only linked tickets]
9. Treasury stage timestamps as columns or logs only? [Logs only (`ap_logs`); fewer columns]
10. Backfill "else Account ID": users has no Alliance/Account ID column (grep users.php, SCHEMA). [Email only. Unmatched list goes to John as a file without emails (name + ID only)]
11. Cancel after Send to Treasury? [Not allowed once any payment row exists]

## John's answers (2026-12-04, supersede defaults above)
- Q1: Accounting "Mark as done" -> "Send to Treasury". Treasury marks Paid after the real NetSuite payment (NetSuite ref required).
- Q2: Treasury = existing CASH MANAGEMENT section, label "Treasury" on screen.
- Q3: LGT reviews and sets Normal/Urgent BEFORE the ticket enters Accounting (at Approve). ALL payment tickets need LGT approval, even with no amount. The 50,000 limit from V2.1007 is dropped.
- Q4: Accounting corrects a wrong partial by "Reverse" (reason required, row struck through, never deleted). John rejected the word "Void".
- Q5: No Return after Treasury stage (release only). Q6: Complete needs balance 0. Q7: amount locked after LGT approval.
- Q8: all tickets visible in LGT. Q9: timestamps in logs only. Q10: backfill Company only (by email), email untouched.
- Q11: Cancel allowed with reason; paid entries stay in history; LGT + Treasury notified.
- Partials: each entry is released by Treasury (NetSuite ref per entry); Full Paid only at balance 0; then Accounting Complete. John confirmed.
- Mockup: canvas page "LGT payment flow + Treasury" (LT-0..LT-7).
