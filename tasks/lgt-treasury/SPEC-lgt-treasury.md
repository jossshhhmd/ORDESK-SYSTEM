# SPEC: LGT approvals revision + Accounting -> Treasury (Cash Management)

Status: DRAFT (Vision, 2026-12-09). Not approved. No plan, no code.
Suggested version: **V2.1017** (V2.1016 Admin Tickets ZIP is built but not deployed; no V2_1017 migration exists. Confirm the number before naming the ZIP.)

## Goal
1. LGT (CEO) decides Priority when approving; the requester no longer picks it.
2. A Payee is recorded on LGT requests and shown to LGT, Accounting and Cash Management.
3. One LGT request can have several receiving sections; each one marks its own "Done". The "Involved" tab/labels become "Received".
4. Accounting sends approved payments to Treasury (Cash Management). Treasury records partial releases (1st to 5th) and marks "Full Paid"; Accounting then sees the payment as "Complete".

## Users
- Requester: any logged-in non-CEO user filing an LGT request (unchanged access, `helpers/access.php:660-663`).
- LGT: raw CEO role, plus System Admin for testing (`ca_can_decide`, `helpers/ceo_approvals.php:158`).
- Receiving sections: departments chosen as receivers on the request.
- Accounting team: `ordesk_is_accounting_team()` (`helpers/access.php:296`); TC/Manager approve (`ap_actor`, `helpers/accounting_payments.php:43-63`).
- Cash Management (Treasury): users whose department is `CASH MANAGEMENT`. This department already exists in the FINANCE group (`helpers/access.php:107,121`) and in test fixtures (`tasks/charges-billing-flow/check.php:74`). **No new role value is needed** (pushback on "new role"; see Open question 1).

## Capability map (one SPEC, three slices; build order a -> b -> c)
| Module | Responsibility | Depends on |
|---|---|---|
| a. lgt-priority-payee | Priority set on approval; Payee field | - |
| b. lgt-receivers | Multi-receiver chips, per-receiver Done, Involved -> Received | a (same form/files) |
| c. acc-treasury | Send to Treasury, partial releases, Full Paid -> Complete | a (payee passthrough) |

## Status flow
```
LGT request (ceo_approvals.status unchanged: PENDING/APPROVED/RETURNED/DECLINED/CANCELLED)
 Requester --submit--> PENDING --LGT Approve + set Priority--> APPROVED
                          |--Return--> RETURNED --resubmit--> PENDING
                          '--Decline--> DECLINED
 APPROVED: receiver rows (sort_no >= 2) each OPEN --Done--> DONE ; all DONE = Completed

Accounting payment (acc_payment_tickets.status, VARCHAR(20))
 SUBMITTED -> IN_REVIEW -> APPROVED (or FOR_LGT -> APPROVED when >= PHP 50,000)
 APPROVED --Accounting "Send to Treasury" (release #1 amount)--> FOR_TREASURY
 FOR_TREASURY: Treasury "Released" release #n (n = 1..5); Accounting may add release #n+1
 FOR_TREASURY --Treasury "Full Paid"--> PAID (label "Complete")
 FOR_TREASURY --Treasury "Return" (remark)--> APPROVED (back to Accounting)
 IN_REVIEW/SUBMITTED --Accounting "Return"--> RETURNED (exists today)
```

## MVP (build now)
### a. lgt-priority-payee
- New form (`ceo_approvals.php:269-278`): remove the Priority pills and the "Urgent requests need a Date Needed" note. Keep the date field; label stays "Date Needed" until Open question 5 is answered. Add a **Payee** text field (2-180 chars, same rule as `ap_clean_input`, `helpers/accounting_payments.php:139-140`).
- `ca_clean_input` (`helpers/ceo_approvals.php:219-254`): stop reading `priority`; always store NORMAL on create and resubmit; drop the urgent-needs-date check; add `payee`.
- Approve form (view mode, CEO): a required Priority radio (Low / Normal / High / Urgent, `ca_priorities()`) next to Approve. `ca_decide` (`:294-315`) writes `priority` only on APPROVE and logs "Priority set to X".
- Priority chip is shown only when status is not PENDING (all PENDING rows are NORMAL by default and would mislead).
- `ap_send_lgt` (`helpers/accounting_payments.php:385-391`) passes `$t['payee']` into the new column.
- Payee shown in the view details (`ceo_approvals.php:~420`), the queue card/table and the Accounting view.
### b. lgt-receivers
- Rule (no schema change): `sort_no = 1` = requesting section; `sort_no >= 2` = receivers. The UNIQUE(approval_id, department) key (`migrations/V2_970_ceo_approvals.sql:38`) already blocks duplicates.
- Form: the receiving `<select>` (`ceo_approvals.php:267-268`) becomes a chip picker (select + Add, chips with remove buttons, real buttons). POST `involved_2[]` array, max 5 receivers.
- `ca_can_act`/`ca_receiving`/`ca_completed`/`ca_to_act`/`ca_counts` TO_ACT (`helpers/ceo_approvals.php:162-176,451-470`): "receiver" = any row with sort_no >= 2; Completed = every receiver DONE; `ca_mark_done` marks only my row.
- View: each receiver chip shows Open/Done, who, when, note.
- Rename visible text only: tab "Involved" -> "Received" (`ceo_approvals.php:332`), "Back to Involved" (`:378`), detail label (`:422`), table data-label (`:736`), CEO_ACT text (`helpers/live_notifications.php:1008`). Keep `mode=involved` and the `involved_*` keys (URLs/keys never change).
### c. acc-treasury
- New table `acc_payment_releases` (see Data model). Release numbers 1-5 per ticket.
- Accounting (staff, not the submitter) on an APPROVED ticket: "Send to Treasury" with release #1 amount (default = full amount) -> FOR_TREASURY. While FOR_TREASURY: "Add release" (#2..#5). Sum of releases can never exceed the ticket amount.
- Cash Management on a FOR_TREASURY ticket: per release "Mark released" (date + reference), "Full Paid" (only when every release is released and the sum equals the amount), "Return to Accounting" (remark required).
- Full Paid writes `status='PAID'`, `paid_at`, `paid_by`; the UI label for PAID becomes "Complete". Keeping the PAID code keeps `ap_is_final`, `ap_summary` PAID_MONTH, supplier email (`ap_send_notice`, `:452`) and `dashboard.php:1513-1514` working.
- New "Treasury" tab on `accounting_payments.php` (next to `:160-161`) visible to Accounting + Cash Management; Cash Management sees only FOR_TREASURY and PAID tickets that went through Treasury.
- Notifications (live, existing `ordesk_live_add` pattern, `helpers/live_notifications.php:943`): Cash Management "Payment sent to Treasury"; Accounting "Release #n marked released", "Returned by Treasury", "Complete".

## Later (not now)
- Separate Treasury page/sidebar item: the tab is enough until volume says otherwise.
- More than 5 releases, scheduled release dates, release reminders: not asked.
- Dashboard charts for Treasury: no dashboard is touched, so the period-picker rules do not apply.
- NetSuite REST sync: parked (NEXT-archive).
- Payee master list / autocomplete from past payees: nice, not needed for the core job.

## Data model (ALL NEED JOHN APPROVAL: schema)
Migration `migrations/V2_1017_lgt_treasury.sql`, safe to re-run, no information_schema:
```sql
ALTER TABLE ceo_approvals ADD COLUMN IF NOT EXISTS payee VARCHAR(180) NULL AFTER description;
CREATE TABLE IF NOT EXISTS acc_payment_releases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  release_no TINYINT NOT NULL,            -- 1..5
  amount DECIMAL(12,2) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'SENT', -- SENT | RELEASED
  sent_by INT NULL, sent_at DATETIME NULL,
  released_by INT NULL, released_at DATE NULL, release_ref VARCHAR(80) NULL,
  UNIQUE KEY uq_apr_ticket_no (ticket_id, release_no),
  INDEX idx_apr_ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```
- `ADD COLUMN IF NOT EXISTS` needs MariaDB (XAMPP is MariaDB). If live is MySQL, ship it as a one-shot import like V2_1005 (Open question 9).
- No new column for priority (existing `priority` NOT NULL DEFAULT 'NORMAL' is reused). No new status column (`acc_payment_tickets.status` is VARCHAR(20); `FOR_TREASURY` fits).
- Code guards: `ca_has_payee($conn)` / `ap_releases_ready($conn)` with SHOW COLUMNS / SHOW TABLES, same as `ca_has_type` (`:54`) and `ap_lgt_ready` (`:359`), so the page works before the SQL is imported.

## Role / permission matrix (NEEDS JOHN APPROVAL: permission)
| Action | Requester | LGT (CEO) | Receiver section | Accounting staff | Acc TC/Manager | Cash Management | System Admin |
|---|---|---|---|---|---|---|---|
| File LGT request + Payee + date | yes | no | - | yes | yes | yes | no |
| Set Priority (on approve) | no | yes | no | no | no | no | yes (testing) |
| Mark own receiver row Done | - | no | yes | - | - | yes if receiver | no (admin mode) |
| Send to Treasury / add release | no | no | - | yes (not own ticket) | yes | no | yes |
| Mark released / Full Paid / Return to Accounting | no | no | - | no | no | yes | yes |
| View Treasury tab | no | view | - | yes | yes | yes | yes |
- New helper `ordesk_is_cash_management_team()` next to `ordesk_is_accounting_team()` (`helpers/access.php:296`): department = CASH MANAGEMENT (STAFF/MANAGER/TC).
- `ordesk_module_access_level` ACCOUNTING_PAYMENTS (`helpers/access.php:654-657`): Cash Management = MANAGE even under Custom Access (same carve-out as Accounting) so the menu never dead-ends.
- `ap_actor` gets `is_cash`; `ap_can_view` (`:71-74`) lets Cash Management see FOR_TREASURY/Treasury-paid tickets; `can_request` stays as today (Cash Management may still file their own payment requests).
- All POST actions: existing `csrf_field()` + server-side checks in the helper; `WHERE status=?` guards on every move (pattern `:283`).

## Files to touch
- `helpers/ceo_approvals.php` (clean_input, insert, decide, resubmit, receiver rules, list/to_act/counts, payee guard)
- `ceo_approvals.php` (form, approve form, view, tabs/labels, queue sort `:231`, priority filter `:553`, dashboard count `:593`)
- `helpers/accounting_payments.php` (statuses, transitions, releases, send_lgt payee, actor/view)
- `accounting_payments.php` (Treasury tab, actions, release table, labels)
- `helpers/live_notifications.php` (CEO_ACT receiver query `:1007`, text `:1008`, Treasury items)
- `sidebar.php` (`:2058` badge query MAX(sort_no) -> sort_no>=2; `:2947` menu gate for Cash Management)
- `helpers/access.php` (cash team helper + access carve-out)
- `dashboard.php:1514` (wording "Approved, Ready to Pay" -> send to Treasury)
- CSS file used by the two pages (`ceo_approvals` / `accounting_payments` styles, page-prefixed, read `rules/ui-global-overrides.md` first)
- `migrations/V2_1017_lgt_treasury.sql` (new)
- Checks: `tasks/ceo-approval-tickets/check.php`, `tasks/accounting-payment-lgt/check.php`, `tasks/accounting-payment-tickets/check.php`, `tasks/lgt-bulk-delete/check.php` (update to new rules, never weaken)

## Acceptance criteria
- New LGT form has no Priority control and has a Payee field; submit stores priority NORMAL + payee.
- CEO cannot approve without choosing a priority; the chosen value is saved and logged; Return/Decline do not need it.
- Requester cannot change priority by posting `priority=URGENT` (server ignores it).
- A request with 3 receivers shows 3 chips; each receiver sees it under "Received" and can mark only its own row Done; it shows Completed only when all 3 are Done.
- No visible "Involved" text remains on the LGT page or LGT notifications; Admin Tickets text is unchanged; old `?mode=involved` links still work.
- Accounting can send an APPROVED ticket to Treasury with 1-5 releases whose total never exceeds the amount (server-checked).
- Cash Management sees the ticket in the Treasury tab and in the sidebar (also with Custom Access), marks releases, and Full Paid moves it to PAID shown as "Complete"; supplier email still fires.
- Treasury Return puts the ticket back to APPROVED with the remark, visible to Accounting.
- All four check scripts pass; `php -l` clean.

## Edge cases
- Legacy rows: existing LOW/HIGH/URGENT priorities stay as stored and still display (after approval). PENDING legacy rows with a requester-picked priority: LGT's choice on approve overwrites it; the approve radio preselects the stored value.
- In-flight PENDING/RETURNED requests: resubmit no longer sends priority; `ca_resubmit` stops passing `$legacyPriority` (`:355`).
- Old 2-row requests (requesting + 1 receiver) behave exactly as today under the sort_no >= 2 rule.
- `ca_revise` (`:386-400`) and `ca_can_revise` (`:402-406`): revision is blocked once any receiver is Done (unchanged rule, now across many receivers).
- In-flight APPROVED payment tickets: still payable the old way? (Open question 7, default: keep "Mark paid" for tickets approved before the patch? No, default: they also go through Treasury.)
- `ca_bulk_delete` (`:338`) rewrites FOR_LGT tickets only; FOR_TREASURY tickets are not linked to LGT deletion. Releases of a cancelled ticket are kept for history.
- Cash Management as LGT receiver AND as Treasury on the same payment (double work): see Open question 8.
- Payee shown in notifications/email must be escaped (`h()`); plain text in mail body.

## Test scenarios (3, named)
1. **Priority on approve**: requester files with Payee, no priority -> CEO approves with Urgent -> chip + log show Urgent; forged `priority` POST from requester ignored.
2. **Three receivers**: request to Accounting + MIS + Admin Office -> each marks Done in turn -> Completed only after the third; notifications show "Received".
3. **Two releases to Complete**: PHP 80,000 ticket -> LGT approve -> Accounting sends release #1 50,000 -> Cash Management (custom-access user) marks released -> Accounting adds #2 30,000 -> released -> Full Paid -> Complete; a third release of 1 peso is rejected.

## Impact / Heads-up
- Sidebar LGT badge + live notifications -> both hardcode "receiver = MAX(sort_no)" (`sidebar.php:2058`, `helpers/live_notifications.php:1007`) -> must switch to sort_no >= 2 or multi-receiver badges stay wrong -> not checked in browser.
- Accounting sidebar for Cash Management -> `sidebar.php:2947` hides the menu when `$sb_has_custom_access` -> needs the same carve-out as `access.php:654-657` or Treasury dead-ends -> checked by Grep.
- PAID consumers -> `ap_is_final`, `ap_summary` PAID_MONTH, `ap_send_notice`/`ap_notice_status` (`:452,494`), `dashboard.php:1513-1514` -> kept by reusing PAID code -> checked by Grep.
- LGT queue/dashboard -> sort by `cax_rank(priority)` (`ceo_approvals.php:231`), Priority filter (`:553`), urgent/high count (`:593`) become meaningless for PENDING -> sort PENDING by date then created_at; keep filter for decided rows -> not checked.
- Admin Tickets "Involved" (`admin_tickets.php:117,170,335`) -> its own feature (V2.1016), not LGT -> left alone.

## Suggestions (bug-preventing, optional)
- Put the "release total <= amount" check in SQL (`SELECT SUM(amount) ... FOR UPDATE` inside `ap_tx`) so two clicks cannot overpay.
- One shared `ca_is_receiver($row,$dept)` helper so the page, sidebar and notifications cannot drift again.
- Add a check.php assert that no LGT page string contains "Involved".

## UI preview
```
Desktop: LGT request view (CEO)
+------------------------------------------------------------------+
| <- Back to Approval Queue   LGT-014  [Pending]                    |
| Payee: ABC Trading      Date Needed: Dec 20, 2026   Type: P.O     |
| Received by: [Accounting - Open] [MIS - Done] [Admin Office - Open]|
| Priority (required): ( ) Low (o) Normal ( ) High ( ) Urgent       |
| Comment [..........................]  [Approve] [Return] [Decline]|
+------------------------------------------------------------------+
Accounting PAY-031 > Treasury
| # | Amount     | Sent    | Released | Ref     |                   |
| 1 | 50,000.00  | Dec 09  | Dec 10   | CHK-88  |                   |
| 2 | 30,000.00  | Dec 11  | [Mark released]    | [Full Paid]       |
Mobile: same blocks stacked; chips wrap; table rows become cards.
```

## Better idea
1. **(Recommended)** Treasury as a tab inside Accounting Payments using the existing CASH MANAGEMENT department, no new role: zero dead ends, one page to maintain.
2. Let LGT also see the Payee and amount on the approve card in bold, so Priority is chosen with the money in view.
3. Auto "Full Paid" when the last release brings the total to the full amount (one click less, still logged).

## Open questions (default in brackets)
1. Who is Cash Management? [Users whose department is CASH MANAGEMENT; no new role. Grant = set department in User Control.]
2. Visibility: what does Cash Management see? [Only tickets sent to Treasury (FOR_TREASURY + completed via Treasury), all departments.]
3. Partial releases: who sets amounts and is there a cutoff? [Accounting sets each release amount; max 5; total must equal the ticket amount before Full Paid; no date cutoff.]
4. Is Payee required for every LGT type? [Required for P.O Approval and Cash Advance; optional for Flight Ticket, Department Budget, Other.]
5. What does the requester's date mean? [Needed-by date, label stays "Date Needed"; LGT never edits it; Urgent no longer requires a date.]
6. "Return" behavior: Accounting Return = back to requester (exists, SUBMITTED/IN_REVIEW only). Treasury Return = back to Accounting as APPROVED, releases already marked stay. [As stated.]
7. Payment tickets already APPROVED before the patch: Treasury flow or old "Mark paid"? [Treasury flow; remove Accounting "Mark paid".] Who enters the NetSuite reference now? [Accounting, on Send to Treasury; Treasury enters the release reference.]
8. Payments sent to LGT currently make CASH MANAGEMENT the LGT receiver (`ap_send_lgt`, `:391`), so Cash Management would act twice. [Make ACCOUNTING the only receiver for payment requests sent to LGT.]
9. Live DB is MariaDB (supports `ADD COLUMN IF NOT EXISTS`)? [Yes; otherwise ship as one-shot import.]
10. Max receivers per LGT request? [5.]


## JOHN DECISIONS 2026-12-09 (override any conflicting text above)
- Cash Management = Treasury = a SECTION under FINANCE (no new role/department). Flow order: LGT approve -> Accounting first -> Cash Management.
- Cash Management has ONE action only: input that a release was paid (NetSuite control number). NO Return, no other actions. ONLY Accounting can Return.
- Release amounts: Accounting sets them (max 5, sum = total).
- Payee required (requester, visible to LGT + Accounting + Cash Management). Requester sets needed-by DATE instead of Normal/Urgent; LGT sets Priority on approve.
- ap_send_lgt: ACCOUNTING is the LGT receiver (not Cash Management).
- Legacy: John DELETED old test tickets; no legacy/in-flight handling needed (drop OQ7 and old-APPROVED edge case).
- MariaDB yes; max 5 receivers yes.
- OPEN (1 left): when all releases are paid and sum = total, auto-Complete (default) vs a manual Full Paid click by Accounting.

- APPROVED by John 2026-12-09 ("Approve A"): SPEC approved incl. schema (payee col + acc_payment_releases) and permission carve-outs for Cash Management section. Auto-Complete (A): last paid release that makes sum = total -> Complete automatically; no manual Full Paid.

---
## ADDENDUM A (2026-12-09): LGT-form requests with Accounting as receiver -> Cash Management
Status: DRAFT, awaiting John "approve". No code. Reason: the approved SPEC wired Send-to-Treasury / Releases / Cash Management paid only on `acc_payment_tickets` (Payment Queue). A request filed on the LGT form (no linked ticket) ends at Accounting "Mark done". John's rule stands: LGT approve -> Accounting first -> Cash Management; only Accounting can Return; Cash Management only records "paid" + NetSuite control no.; Accounting sets release amounts (max 5, sum = total); auto-Complete.

### Flow (LGT-form request, receiver includes ACCOUNTING)
```
PENDING --LGT approve--> APPROVED
APPROVED, Accounting row OPEN:
   Accounting [Return] (remark required) --> RETURNED -> requester resubmits -> PENDING (LGT approves again)
   Accounting [Send to Cash Management] (total amount + release #1 amount) -> release rows SENT
SENT releases: Cash Management [Mark paid] + NetSuite control no. each
Accounting [Add release] #2..#5 while sum < total
all releases paid AND sum = total -> Accounting receiver row auto-DONE ("Paid via Cash Management") -> request Completed
```
Other receivers (MIS, Admin...) keep plain Mark done and are independent. Return is allowed only while no release has been sent (once money is moving, no Return).

### Where it shows
- LGT page, Accounting receiver panel (replaces plain "Your department's part"): Return + Send to Cash Management form (Total amount, Release #1 amount default = total) and, after sending, a releases table (#, amount, Sent, Paid date, control no.) with [Add release].
- LGT page, everyone who can view (requester, LGT, Mam Lou): a read-only **Progress strip**: Approved -> Accounting -> Cash Management (n of m releases paid, PHP paid / total) -> Complete.
- Cash Management: existing "Cash Management" tab on Payment Queue also lists these LGT requests (payee, LGT no., amount, releases) with the same [Mark paid] + control no.; no Return.
- Payment-ticket LGTs (acc_payment_tickets linked): unchanged; their Accounting step stays in Payment Queue.

### Data model (NEEDS JOHN APPROVAL: schema), idempotent
```sql
ALTER TABLE ceo_approvals ADD COLUMN IF NOT EXISTS pay_amount DECIMAL(12,2) NULL AFTER payee;
ALTER TABLE acc_payment_releases ADD COLUMN IF NOT EXISTS ceo_approval_id INT NULL AFTER ticket_id;
ALTER TABLE acc_payment_releases MODIFY ticket_id INT NULL;
ALTER TABLE acc_payment_releases ADD UNIQUE KEY IF NOT EXISTS uq_apr_ca_no (ceo_approval_id, release_no);
```
Rule: a release row has ticket_id XOR ceo_approval_id. Existing paths unchanged. Guard `ap_releases_ca_ready()` (SHOW COLUMNS) so pages work before import. Suggested file `migrations/V2_1018_lgt_direct_treasury.sql`, version V2.1018.

### Permissions (NEEDS JOHN APPROVAL)
Accounting staff/TC/Manager receivers act (not the requester); Cash Management marks paid; System Admin for testing; all POST = csrf + server check + `WHERE status` guards; releases row-locked in `ap_tx` (same pattern as `ap_add_release`).

### Files (est.)
`helpers/ceo_approvals.php`, `helpers/accounting_payments.php` (release fns accept LGT id), `ceo_approvals.php` (panel + strip), `accounting_payments.php` (CM tab rows), `helpers/live_notifications.php` (CM / Accounting items), `assets/*.css`, migration, the 4 check.php files (+ scenario: LGT 80,000 -> approve -> Accounting sends 50,000 -> CM paid -> add 30,000 -> paid -> auto-Complete; 1-peso overpay rejected; Return before send works, after send blocked).

### Open questions (default)
A1. Who enters the total amount? [Accounting, on Send to Cash Management; LGT form has no amount.]
A2. After Accounting Return, does LGT re-approve? [Yes, back to PENDING.]
A3. Accounting Return after a release is sent? [Blocked.]
A4. Cash Management as an LGT receiver on the same request? [Plain Mark done only; no double Treasury step.]

### ADDENDUM A - JOHN ANSWERS 2026-12-09 (override Addendum A text above)
- A1: NO amount entry by Accounting. Total = the request's existing `budget_amount` (LGT form "This request involves a budget"). Drop `ceo_approvals.pay_amount` (no new column there). "Send to Cash Management" shows only when the request has a budget amount; no budget = plain Mark done. Accounting only splits it into releases (max 5, sum = budget_amount, default release #1 = full amount) = it is simply "handed over".
- A2: Accounting Return does NOT go back to LGT. The LGT approval stays. Accounting row status 'RETURN' (fits varchar(6), no schema) + remark; requester fixes (edit) and resubmits -> row back to OPEN, request returns to Accounting. Request stays APPROVED, no LGT re-approve.
- A3: No Return once any release is sent (blocked). Requester cannot edit the budget after a release is sent.
- A4: Cash Management = Treasury = same people (one section). Their ONLY action on a handed-over release: Mark paid + enter the NetSuite control number (stored in `acc_payment_releases.release_ref`, max 80 chars). If CM is also picked as a receiver of the same LGT, they see only this Treasury step, no separate Mark done.
- Schema now: only `acc_payment_releases.ceo_approval_id INT NULL`, `ticket_id` -> NULL, UNIQUE(ceo_approval_id, release_no). (V2.1018)
- OPEN (1): is the NetSuite control number required to mark paid, or optional ("kung meron")? [default: required, same as the payment-ticket path]
- APPROVED by John 2026-12-09: ADDENDUM A incl. schema (V2.1018: acc_payment_releases.ceo_approval_id, ticket_id NULL, UNIQUE) and permissions. NetSuite control number REQUIRED to mark a release paid.
