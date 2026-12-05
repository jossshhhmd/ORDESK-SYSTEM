# PLAN: lgt-treasury-flow (from APPROVED SPEC, John "approve" 2026-12-04 incl. schema + Treasury permission)

Source: tasks/lgt-treasury-flow/SPEC-lgt-treasury-flow.md. "John's answers" (SPEC :143-152) win over older SPEC lines.
Mockup (build AS IS): canvas page "LGT payment flow + Treasury", frames LT-0..LT-7,
https://claude.ai/artifact/Ts2p8Lk78nUmariUiy7tzu#page-lgt-pay . Karen opens it before any UI task. If it cannot be opened, STOP and ask John for an export (no guessing).
Slices ship in order S1 Priority -> S2 Payee -> S3 Treasury -> S4 Company. Line numbers checked 2026-12-04; re-Grep before editing.

## Verified facts
- `acc_payment_tickets.status` = VARCHAR(20) (migrations/V2_949_accounting_payment_tickets.sql:5), logs old/new_status VARCHAR(20) (:51-52). NOT ENUM: no status ALTER. "PARTIALLY_PAID" = 14 chars, fits.
- `ceo_approvals.status` VARCHAR(12) (V2_970:15), unchanged.
- users INSERT columns: full_name, email, password_hash, role, department, branch, sc_tag, status (users.php:472-474). No company / Account ID column (SPEC OQ10: email only).
- 50k branch today: `ORDESK_PAYMENT_LGT_LIMIT` helpers/accounting_payments.php:6-7, `ap_needs_lgt` :353-356, used in `ap_transition` :248 and accounting_payments.php:225/239/312/317. LGT link: `ap_send_lgt` :375-405 inserts a ceo_approvals row via `ca_insert_request` (helpers/ceo_approvals.php:279) and sets `ceo_approval_id`; `ca_decide` :294-313 calls `ap_lgt_sync` :408-427 (APPROVED -> ticket APPROVED).
- Migrations: latest V2_1010 in migrations/; latest patch V2.1011 -> this patch uses **V2_1012**.
- Treasury = existing section "CASH MANAGEMENT" (helpers/access.php:107 and :121). No new section; DB value stays "CASH MANAGEMENT", screen label "Treasury" inside this feature only.
- PHP is the generator runtime (C:\xampp\php\php.exe, ZipArchive). The `python` on PATH is the WindowsApps stub: do not use it.

## Decisions taken in this plan (tell John in the Session B report)
- D1 All payment tickets need LGT: delete the limit constant + `ap_needs_lgt`. Accounting APPROVE always throws "This request needs LGT approval first." Path stays SUBMITTED -> IN_REVIEW (Start review) -> Send to LGT -> LGT Approve -> APPROVED. If the mockup shows submit going straight to LGT, STOP and ask.
- D2 Priority is set by LGT inside the Approve form (`ca_decide`), not with a separate `ca_set_priority` action. The separate action goes to Later (John: "at Approve").
- D3 Partials = entries in `acc_payment_ticket_payments` with their own status PENDING -> RELEASED (Treasury, NetSuite ref) or REVERSED (Accounting, reason). Max 5 active (non-reversed) entries. A full send = one entry for the whole balance (one code path).
- D4 Return stays SUBMITTED/IN_REVIEW only (Q5 + Q7 amount locked): no APPROVED added. Cancel (Accounting, remark required once entries exist) is added for FOR_TREASURY/PARTIALLY_PAID. Never FULLY_PAID/PAID.
- D5 Treasury UI = a "Treasury" tab/filter on accounting_payments.php (SPEC better idea 2), not a new page.

## Ticket flow after this patch
```
SUBMITTED -Start review-> IN_REVIEW -Send to LGT-> FOR_LGT -LGT Approve(+Normal/Urgent)-> APPROVED     Accounting / LGT
SUBMITTED/IN_REVIEW -Return(remark)-> RETURNED -Resubmit-> SUBMITTED                                   Accounting / requester
APPROVED/FOR_TREASURY/PARTIALLY_PAID -Send to Treasury | Partial n (<=5 active)-> FOR_TREASURY          Accounting (entry PENDING)
FOR_TREASURY/PARTIALLY_PAID -Release entry (NetSuite ref)-> PARTIALLY_PAID                             Treasury (entry RELEASED)
FOR_TREASURY/PARTIALLY_PAID -Reverse entry (reason)-> status recomputed                                Accounting (entry REVERSED, struck through)
FOR_TREASURY/PARTIALLY_PAID -Mark Fully Paid (released = total, no PENDING)-> FULLY_PAID               Treasury
FULLY_PAID -Complete (MARK_PAID: NetSuite ref + paid date + notice)-> PAID                              Accounting (not own ticket)
LGT request, Receiving=ACCOUNTING, budget -Send to Treasury-> new linked ticket APPROVED -> same path   Accounting
```

## Tasks

### T0 Migration SQL (veronica) - needs John approval (given 2026-12-04, schema)
- New `migrations/V2_1012_lgt_treasury.sql`, plain DDL only (no information_schema, no SELECT/verification), same style as V2_1007:
  - `ALTER TABLE ceo_approvals ADD COLUMN payee VARCHAR(190) NULL;`
  - `ALTER TABLE users ADD COLUMN company VARCHAR(120) NULL;`
  - `CREATE TABLE IF NOT EXISTS acc_payment_ticket_payments (id INT AUTO_INCREMENT PK, ticket_id INT NOT NULL, seq_no TINYINT NOT NULL, amount DECIMAL(14,2) NOT NULL, paid_on DATE NOT NULL, note VARCHAR(500) NULL, status VARCHAR(10) NOT NULL DEFAULT 'PENDING', netsuite_ref VARCHAR(80) NULL, released_by INT NULL, released_at DATETIME NULL, reversed_by INT NULL, reversed_at DATETIME NULL, reverse_reason VARCHAR(500) NULL, created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uq_ticket_seq (ticket_id, seq_no), KEY idx_ticket (ticket_id))` (engine/charset copied from V2_949).
  - Match the `amount` type to acc_payment_tickets.amount in V2_949 (Read that line).
- Guards in PHP (pattern `ap_lgt_ready` :359-364, `ca_has_budget`): `ca_has_payee($conn)`, `ap_pay_ready($conn)`, `ordesk_users_has_company($conn)`, all SHOW COLUMNS/TABLES, no static cache. Every new feature hides itself when its guard is false.
- Check: php -l of guards; the SQL imports on an empty local copy (John imports live).

### S1 Priority
**T1 (veronica)** helpers/ceo_approvals.php:218-253 `ca_clean_input`: ignore posted priority. `$priority = $legacyPriority !== null && isset(ca_priorities()[$legacyPriority]) ? $legacyPriority : 'NORMAL'`. Delete the urgent-date rule :232 and :237-239 (keep date format + not-in-past checks :233-236). `ca_resubmit` :355 already passes the stored priority (keeps LGT's choice + legacy LOW/HIGH). Remove `'priority' => 'NORMAL'` from `ap_send_lgt` :389 (now ignored).
- Check: blank Date Needed accepted; posted priority=URGENT on create stores NORMAL.

**T2 (veronica)** helpers/ceo_approvals.php:294-313 `ca_decide($conn,$a,$id,$action,$comment,$priority = null)`: for APPROVE only, `$priority` must be NORMAL or URGENT (default NORMAL), else "Choose Normal or Urgent." Add `priority=?` to the UPDATE :308; ca_log details gain "Priority: Urgent." Caller ceo_approvals.php:130 passes `$_POST["priority"] ?? null`. Permission stays `ca_can_decide` :158 + CSRF (page already checks).
- Check: non-LGT decide POST rejected; APPROVE with URGENT stores URGENT and logs it.

**T3 (karen)** ceo_approvals.php: remove Priority pills + note :239 and :271-277 (Date Needed :278 stays, optional); drop `priority`, `priority_reason` from `$keep` :153. Decide form :449: Normal/Urgent segmented radio buttons (real buttons, default Normal) per mockup. List/filter/KPI/needs list :524/553/593/622/668/733 unchanged (values unchanged).
- Check: render New Request + LGT view (desktop + mobile).

**T4 (veronica)** tasks/ceo-approval-tickets/check.php lines 137, 200, 218, 234, 310, 349, 364: replace "Urgent requests need a Date Needed" asserts with: create ignores posted URGENT (stores NORMAL), blank date accepted for any request, LGT APPROVE sets URGENT, resubmit keeps URGENT/LOW/HIGH. Requirement change, not weakening: same number of asserts or more.

### S2 Payee
**T5 (veronica)** helpers/ceo_approvals.php: `ca_clean_input` :219-253 returns `payee` (trim, control chars stripped, 1-190 chars, "Enter the payee (up to 190 characters).") when `ca_has_payee`; `ca_insert_request` :279-292 and `ca_resubmit` :359-363 add the payee column only when the guard is true (same pattern as budget_amount). helpers/accounting_payments.php `ap_send_lgt` :387-392 passes `'payee' => $t['payee']`.
- Check: blank / 191-char payee rejected; ticket sent to LGT carries payee.

**T6 (karen)** ceo_approvals.php: Payee input on New Request + Resubmit (near :278, add `payee` to `$keep` :153); view dd near :423; list columns :668/:733; needs card :625. Output with `h()`. Empty = "Not set".

### Checkpoint S1+S2: php -l batch + ceo-approval-tickets/check.php + accounting-payment-lgt/check.php pass.

### S3 Treasury flow
**T7 (veronica) - needs John approval (given 2026-12-04, permission)** helpers/access.php: add `ordesk_is_treasury_team()` after :294-299 = `ordesk_is_staff_department(["CASH MANAGEMENT"])`. In `ordesk_module_access_level` :654-657 add `if (ordesk_is_treasury_team()) return "MANAGE";` after the Accounting line. No change to :107/:121 maps.

**T8 (veronica)** helpers/accounting_payments.php:
- :6-7 delete `ORDESK_PAYMENT_LGT_LIMIT`; :353-356 delete `ap_needs_lgt` (Grep all callers first: accounting_payments.php:225/239/312/317, tasks/*/check*.php).
- :9-11 `ap_statuses` add `FOR_TREASURY => 'At Treasury'`, `PARTIALLY_PAID => 'Partially Paid'`, `FULLY_PAID => 'Fully Paid'` (between APPROVED and PAID). `ap_is_final` :13 unchanged.
- :43-64 `ap_actor` add `'is_treasury' => ordesk_is_treasury_team()`. NOT in `is_staff`.
- :71-75 `ap_can_view` + :530-533 `ap_scope`: Treasury also sees tickets with `EXISTS (SELECT 1 FROM acc_payment_ticket_payments p WHERE p.ticket_id=acc_payment_tickets.id)` (own department as before). `ap_summary` :553 follows via ap_scope.
- :227-289 `ap_transition`: APPROVE -> always throw "This request needs LGT approval first."; `MARK_PAID` from `['FULLY_PAID']`; `CANCEL` from adds FOR_TREASURY, PARTIALLY_PAID (staff only; requester branch :244 unchanged); CANCEL remark required when entries exist.
- Check: Treasury POST of APPROVE/RETURN/CANCEL/MARK_PAID rejected ("Only Accounting can do this.").

**T9 (veronica)** helpers/accounting_payments.php new functions after `ap_remark` :344 (reuse `ap_tx`, `ap_exec`, `ap_log`, `ap_amount` :131; money compared in centavos; balance from SUM on server; every UPDATE has `WHERE status IN (...)`):
- `ap_payments($conn,$id)`, `ap_pay_totals(array $rows,$total)` -> total/allocated/released/balance in cents + active count.
- `ap_add_payment($conn,$a,$id,$in)` Accounting (is_staff, not own ticket); from APPROVED/FOR_TREASURY/PARTIALLY_PAID; `full=1` = one entry for the unallocated balance; else amount > 0 and <= unallocated; date valid; note <= 500; 6th active entry -> "A request can have at most 5 payments."; seq_no = MAX+1; status -> FOR_TREASURY if no RELEASED entry else PARTIALLY_PAID; log `PAY_ADD` "2nd payment PHP x sent to Treasury".
- `ap_release_payment($conn,$a,$paymentId,$ref)` Treasury only; NetSuite ref 1-80 required; entry PENDING -> RELEASED; ticket -> PARTIALLY_PAID; log `PAY_RELEASE`.
- `ap_reverse_payment($conn,$a,$paymentId,$reason)` Accounting; reason 3-500; entry not REVERSED; ticket in FOR_TREASURY/PARTIALLY_PAID; recompute status (PARTIALLY_PAID if any RELEASED, else FOR_TREASURY); log `PAY_REVERSE`. Never DELETE.
- `ap_mark_fully_paid($conn,$a,$id)` Treasury; released cents == total cents and no PENDING, else "Balance must be 0.00 first."; -> FULLY_PAID; log `FULLY_PAID`.
- Check: tasks/lgt-treasury-flow/check.php (T15).

**T10 (veronica handler, karen view)** accounting_payments.php:
- POST :61-80: add `ADD_PAYMENT`, `RELEASE_PAYMENT`, `REVERSE_PAYMENT`, `FULLY_PAID` next to SEND_LGT :61 (same CSRF + form token pattern).
- View :223-320 (karen, per mockup): remove Approve :312-314 and the 50k text/title :239, :317; next-step texts :239-241 retext (APPROVED -> "Next step: Accounting sends the payment to Treasury."); replace "Mark as paid" form :296-300 with Payments card (Total / Paid / Balance + progress, entries 1st..5th, reversed struck through) + "Send to Treasury" + "Partial" inline panel (no drawer) + per-entry Reverse (reason) for Accounting; per-entry Release (NetSuite ref) + "Mark Fully Paid" for Treasury; the existing MARK_PAID form becomes "Complete" shown at FULLY_PAID (prefill NetSuite ref with the last released ref). `data-once` on submit buttons. Treasury tab/filter (D5) on the list.
- Check: render Accounting APPROVED, Treasury PARTIALLY_PAID, FULLY_PAID (desktop + mobile).

**T11 (veronica + karen)** LGT request -> ticket. helpers/ceo_approvals.php new `ca_send_treasury($conn,$a,$id,$payee)` next to `ca_mark_done` :408: allowed when `ca_can_act` :162, receiving dept = ACCOUNTING, budget > 0, no `ap_lgt_link`. In one `ca_tx`: involved row OPEN -> DONE (same guarded UPDATE as :414), INSERT acc_payment_tickets (columns from `ap_create` :206-224, `ap_next_no` :122; status APPROVED, created_by = requester_id, department = requester_department, payee = row payee or posted payee when the old row has none, amount = budget, purpose = description, ceo_approval_id), ca_log + ap_log `FROM_LGT`. Page: ceo_approvals.php:139 handler; buttons :465 and :741 show "Send to Treasury" instead of "Mark as done" for that case, then redirect to the ticket.
- Check: double click creates one ticket; non-Accounting POST rejected.

**T12 (karen)** ceo_approvals.php near :374 (`$pay`): merge `ap_logs($conn,$pay['id'])` (helpers/accounting_payments.php:86) into the LGT timeline, sorted by time. Read only, no duplicate writes. Show payment progress chip on the LGT view per mockup.

**T13 (veronica)** Bells + badges: helpers/live_notifications.php:940-961: :956 ACC_APPROVE retext "ready to send to LGT"; new Treasury items (CASH MANAGEMENT: tickets with PENDING entries, and CANCELLED with entries); Accounting item for FULLY_PAID ("ready to complete"); requester list :960 add FOR_TREASURY/PARTIALLY_PAID/FULLY_PAID; LGT feed near :994 gets linked FULLY_PAID/PAID/CANCELLED. sidebar.php:2953-2993 Treasury badge (count = same query as the Treasury tab), :2053-2059 LGT badge unchanged. Hide Treasury tab/badge for non-Treasury in sidebar AND page tabs (collapsed + mobile).

**T14 (karen)** dashboard.php:1434/:1514 "Approved, ready to mark as paid" -> "Approved, ready to send to Treasury". :592/:1442 PAID logic unchanged.

**T15 (veronica)** checks: new tasks/lgt-treasury-flow/check.php (own fixture DB, dropped at end; ordesk_ro=1 style, no real user rows touched): 6th active entry, over balance, 0/negative, Fully Paid with balance > 0, Release without ref, Reverse without reason, Treasury APPROVE/RETURN/CANCEL rejected, Complete -> PAID + supplier notice fires, LGT approve sets URGENT, LGT->ticket single create. Update (not weaken): tasks/accounting-payment-lgt/check.php :75-187 (limit asserts :77/:113/:145-158/:175 become "any amount needs LGT"; drop only the boundary-only assert :158 by replacing it with a 1.00-peso ticket that also needs LGT), tasks/accounting-payment-tickets/check.php :132-137/:170/:181 (APPROVE rejected, MARK_PAID from FULLY_PAID), tasks/accounting-phase2/check_b.php + check_c.php (notice on PAID: reach PAID through payments). Grep tasks/stock-transfer/check.php hits first (likely unrelated 'APPROVE').

### Checkpoint S3: php -l batch + all check scripts above pass.

### S4 Company
**T16 (veronica)** helpers/access.php next to `ordesk_department_sections` :104: `ordesk_company_options()` = the 29 Subsidiary values printed by the generator (T19, distinct list only). users.php: create form :1337 + INSERT :472, bulk insert :651, `update_user` :687-798 + edit form :1556: "Company" select ("Not set" = NULL), validated against the list, only when `ordesk_users_has_company`.
**T17 (karen)** ticket view/list: requester Company by LEFT JOIN users (ap_list :549, ca_list :420, views). No snapshot column.
**T18 (karen)** users.php Company select styling per mockup LT frame; render user edit desktop + mobile.
**T19 (veronica)** Backfill generator in scratchpad (NOT in repo): PHP script reads the xlsx via ZipArchive (sharedStrings + sheet1), finds the Email and Subsidiary headers, writes `migrations/V2_1012_users_company_backfill.sql` = one `UPDATE users SET company='X' WHERE LOWER(email)=LOWER('y') AND company IS NULL;` per row (values escaped, idempotent, no verification queries), plus `tasks/lgt-treasury-flow/company_unmatched.txt` = local users with no Excel match, name + user ID only. The script prints counts and the distinct Subsidiary list only, never emails. Delete the script after.

### Checkpoint S4 / Complete: php -l batch + all checks pass, renders seen, mockup frames matched.

## Impact / Heads-up
- Priority values unchanged -> filters/KPI/sort (ceo_approvals.php:231/524/593/622) keep working; check.php urgent asserts updated (T4).
- PAID now only after FULLY_PAID -> supplier notice `ap_send_notice` :450, `ap_summary` :557, dashboard.php:592/1434/1442/1514 -> check via check_b/check_c + T14 text.
- `ca_bulk_delete` helpers/ceo_approvals.php:337-339 unlinks tickets: FOR_TREASURY+ tickets keep their status but lose the LGT link -> check in T15 that status is untouched.
- Treasury = CASH MANAGEMENT STAFF/MANAGER: they may also be requesters (`can_request` :62) -> own-ticket rule must still block Release on a ticket they created? Not required by spec; T9 blocks Treasury actions on own tickets (same as Accounting :240).
- Sidebar/tabs: Treasury tab + badge must hide for others (collapsed/mobile, admin banner) -> T13 + render.

## Later (not now)
- Separate `ca_set_priority` after Approve: John said "at Approve".
- Global "Treasury" display alias for CASH MANAGEMENT in all dept pickers: needs a rename decision.
- Partial edit/delete: Reverse covers corrections. More than 5 partials: John said 5.
- Company in reports/Download Report filters: needs the dashboard period-picker standard.

## Session B instructions
1. Read only this PLAN + the SPEC "John's answers". Open the mockup (LT-0..LT-7) first; Karen builds it exactly.
2. veronica: T0, T1, T2, T4, T5, T7, T8, T9, T10 handler, T11 helper, T13, T15, T16, T19. karen: T3, T6, T10 view, T11 buttons, T12, T14, T17, T18. Max 2 agents at once; S1 -> S2 -> S3 -> S4.
3. Before CSS: vault rules/ui-global-overrides.md, prefix page class; tabs wrap, no drawers, real buttons.
4. Checks: ONE `php -l` batch on all changed PHP files + the check scripts in T4/T15 (one rerun on failure). Render changed screens via vault tools/ui-render (desktop + mobile), delete shots + scratch DB.
5. No commit/deploy. Then `dume`, STOP, tell John: "/clear, tapos `finish lgt-treasury-flow`".
