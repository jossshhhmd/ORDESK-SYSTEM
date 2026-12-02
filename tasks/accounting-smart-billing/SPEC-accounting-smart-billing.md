# SPEC: Accounting Phase D - Smart Billing (telco bills)

Status: DRAFT 2026-12-01 (Vision). Unblocks umbrella Phase D / OQ19 (tasks/accounting-phase2/SPEC-accounting-phase2.md:202).
Needs John "approve" before Homer plans. Every table, column, module key and constant below is PROPOSED and
needs John's explicit schema + permission approval. No code, no SQL applied.
Source: John answers 2026-12-01 (main session packet). Billing dept has NOT confirmed its role yet;
the Billing step below is the suggested default, behind one switch.

## Goal
Admin Office records each telco bill (Smart mobile plans, internet, etc.) once in ORDESK, gets CEO approval,
hands it to Accounting for payment, and charges employee-owned lines to the employee through the EXISTING
Charges flow. Success = one bill goes Encode -> CEO approve -> Accounting Paid, its EMPLOYEE lines appear in
Billing's Charges queue, and everyone sees the same status without retyping anything.

## Users / roles (no new role)
| Actor | Who (existing check) | Can |
|---|---|---|
| Admin Office | dept ADMIN OFFICE STAFF/MANAGER/TC, `ordesk_is_admin_office_team()` (helpers/access.php:284, gate pattern of DORM :575-577) | encode, edit draft, submit, resubmit, send to Accounting, cancel |
| CEO | raw role CEO, `ca_can_decide()` (helpers/ceo_approvals.php:131) | approve / return / decline in CEO Approvals; view bills |
| Billing | Charges actor kind BILLING, `acm_actor_can()` (helpers/charges_monitoring.php:1035-1038) | check EMPLOYEE lines in charges_monitoring.php (approve/return); view-only on the bill |
| Accounting | `ordesk_is_accounting_team()` + Phase 1 rules (`ap_transition`, helpers/accounting_payments.php:223) | review / approve / mark paid the payment ticket; view bills |
| System Admin | break-glass view; cannot decide as CEO (ca_can_decide excludes admin mode) | view |
Effective role = `$_SESSION` (Admin Access acting mode, V2.684 rule).

## Capability map
| Id | Responsibility | Depends on |
|---|---|---|
| sb-register | Bill + lines encode, totals check, list/detail, logs | Phase 1 helpers (ap_exec/ap_tx/ap_store_files) |
| sb-ceo | Create/resubmit the CEO Approvals request from a bill; read its status | CEO Approvals (ca_create/ca_resubmit) |
| sb-pay | Create the Phase 1 payment ticket after CEO approval; read Paid back | Phase 1 tickets |
| sb-charges | Push EMPLOYEE lines into Charges as SUBMITTED; read their billing_status | Charges billing flow |
| sb-notify | Bell items for Admin Office | live_notifications |
Build order: sb-register -> sb-ceo -> sb-pay -> sb-charges -> sb-notify. All five = MVP (one patch, one check.php).

## Flow (statuses + who acts)
Bill row stores only DRAFT / SUBMITTED / CANCELLED. Everything after is READ from the linked records
(no sync job, no hooks in other modules = nothing to drift).
1. DRAFT - Admin Office encodes: provider, account no, billing period (from-to), due date, bill total,
   bill file (PDF/JPG/PNG, 1 file, required), lines: line/account no, holder name, employee code + name (only if
   EMPLOYEE), plan/description, amount (> 0), type EMPLOYEE|COMPANY. Save as draft any time.
2. Submit (Admin Office) - blocks unless sum(lines) == total (integer centavos), every EMPLOYEE line has an employee
   name, and no other non-CANCELLED bill has the same provider + account no + period_from (app check, not a
   UNIQUE key, so a cancelled/declined bill can be re-encoded). Calls `ca_create()` with: generated description
   ("Smart bill SB-2026-0004 (open in Smart Billing), Smart Postpaid acct 0917..., Nov 2026, due Dec 15,
   PHP 12,340.00: company 8,200.00, employee 4,140.00"), priority NORMAL, date_needed BLANK (ca_clean_input
   rejects past dates, :184-187; due date stays in the description), involved_1 = ACCOUNTING (must be in
   `ca_picker_groups()` :160 - Homer confirms), budget = total, NO attachment (upload = none; CEO opens the bill
   file from the bill page). Stores `ceo_approval_id`. Shown status = "Waiting for CEO".
3. CEO decides in ceo_approvals.php (unchanged page):
   - APPROVED -> shown "Approved - send to Accounting".
   - RETURNED -> shown "Returned by CEO" + CEO comment; Admin edits lines/total, then Resubmit -> `ca_resubmit()`
     (:258) on the SAME request with a regenerated description. Homer confirms its guards/inputs.
   - DECLINED -> shown "Declined"; read-only, Admin may Cancel the bill.
4. Send to Accounting (Admin Office, only when CEO = APPROVED, once; guarded `WHERE payment_ticket_id IS NULL`):
   a) creates the Phase 1 ticket (payee = provider, amount = total, purpose = bill summary, due_date = bill due,
      cost_ref = bill_no, main doc INVOICE = the already-stored bill file) and stores `payment_ticket_id`;
   b) if `ORDESK_SB_BILLING_CHARGES` is true: inserts one Charges row per EMPLOYEE line (column defaults below)
      and stores `charge_id` per line.
   Both in one transaction; any failure rolls back both.
5. Accounting works the ticket in accounting_payments.php (unchanged): SUBMITTED -> IN_REVIEW -> APPROVED -> PAID
   (or RETURNED/CANCELLED). Bill shows the ticket status; PAID shows NetSuite ref + paid date.
6. Billing works EMPLOYEE lines in charges_monitoring.php Billing tab (unchanged): approve (AR generated) or return.
   Bill detail shows each line's charge status (Submitted / Returned / Approved + AR no). COMPANY lines never touch
   Billing. Payment does NOT wait for Billing (company pays the telco the full total; the employee part is
   recovered through the charge).
7. Cancel (Admin Office): DRAFT always; after submit only where `ca_cancel()` (:280) allows it (Homer confirms its
   status guard - likely PENDING/RETURNED only); a DECLINED bill is cancelled locally without touching CEO data.
   Never after Send to Accounting (cancel the ticket in Accounting instead).
Shown status order: Draft -> Waiting for CEO -> Returned by CEO / Declined -> Approved -> For payment -> Paid.

## Charges row defaults (EMPLOYEE lines, step 4b)
category EMPLOYEE, status DRAFT, billing_status SUBMITTED, submitter_department ADMIN OFFICE,
branch_section ADMIN OFFICE, area_ho / location = H.O (V2.984 H.O/Retail picker value), business_group = the
value Charges uses for H.O entries, company = OQ8 default, control_no = bill_no-L#, employee_code/name from the line,
particular = provider + plan, charge_amount = line amount, report_year/month/quarter = period_to,
remarks = "Telco bill SB-...". Homer copies the exact value set from a real H.O EMPLOYEE entry in
charges_monitoring.php:~467-500 so dashboard buckets (2026 Charges Summary) stay correct.

## Reuse map (exact, confirm lines before editing)
- Gate + menu: `ordesk_can_access_module()` branch like DORM (helpers/access.php:575-577) and the
  `ORDESK_CONTRACTS_SHARE` switch pattern (:606-611); sidebar Admin Office link next to dorm.php (sidebar.php:2748).
- DB + files: `ap_exec`, `ap_rows`, `ap_tx`, `ap_store_files` (helpers/accounting_payments.php; same reuse as
  `ca_store_file` helpers/ceo_approvals.php:208-211), `ap_next_no` pattern for SB-YYYY-NNNN.
- Two actor shapes: `ca_actor()` (helpers/ceo_approvals.php:76) for ca_* calls, `ap_actor()` (accounting_payments.php)
  for ap_* calls; build each from the session, never pass one into the other.
- CEO: `ca_create()` :218 (file optional - pass no upload), `ca_resubmit()` :258, `ca_cancel()` :280, `ca_get()` :112.
  `ca_create` needs `can_request` = CEO_APPROVALS MANAGE (:92) for the Admin Office user.
- Payment: `ap_create()` helpers/accounting_payments.php:202 stores `$_FILES` itself (:207). Smallest seam: split into
  `ap_create()` + `ap_create_saved($conn,$a,$in,$saved)` (same body, behaviour-identical) so the stored bill file is
  attached without a second upload. No copy of ap_create.
- Charges: transitions `acm_billing_transition()` helpers/charges_monitoring.php:1084 (unchanged; AR at approve
  :1108-1131). The SUBMITTED insert is inline in charges_monitoring.php:~467-500 (no helper). Homer: extract the
  minimum insert into one helper used by both, or insert with the same columns + `acd_log()`
  (helpers/charges_details.php:44). No second Charges flow.
- Bell: helpers/live_notifications.php module map :174 + table map :256-259 + CEO block :898-909 pattern.

## Schema (ADD only, needs John approval)
- `acc_sb_bills`: id, bill_no VARCHAR(20) UNIQUE, provider VARCHAR(60), account_no VARCHAR(60),
  period_from DATE, period_to DATE, due_date DATE INDEX, total DECIMAL(12,2), status VARCHAR(20) DEFAULT 'DRAFT',
  ceo_approval_id INT NULL INDEX, payment_ticket_id INT NULL INDEX, file_path, file_name, file_mime, file_size,
  created_by INT, created_at, updated_at; INDEX(provider, account_no, period_from) for the duplicate check.
- `acc_sb_lines`: id, bill_id INT INDEX, sort_no SMALLINT, line_ref VARCHAR(60), holder_name VARCHAR(120),
  employee_code VARCHAR(30) NULL, employee_name VARCHAR(120) NULL, description VARCHAR(255),
  amount DECIMAL(12,2), line_type VARCHAR(10) ('EMPLOYEE'|'COMPANY'), charge_id INT NULL INDEX.
- `acc_sb_logs`: Phase 1 logs shape (bill_id, bill_no, action, details, old_status, new_status, actor...).
- Number sequence: same mechanism ap_next_no uses (Homer reads it).
- No change to ceo_approvals, acc_payment_tickets or audit_charge_monitoring tables.
- Page shows "Smart Billing tables are not installed yet." before import (`ap_ready()` pattern).

## Permissions (needs John approval)
- New module key `ACCOUNTING_SMART_BILLING` in `ordesk_module_catalog` (label "Smart Billing", route
  smart_billing.php). Default: MANAGE = Admin Office team; VIEW = CEO, Accounting team, Billing team; System Admin view.
- Server-side on every POST: CSRF (`require_csrf_for_post()`), actor re-check, bill re-read with status guard
  (`WHERE id=? AND status=?`). Billing/Accounting/CEO never edit the bill; they act in their own modules.
- Bill file endpoint gated by the same view rule (IDOR check on bill id).
- Constant `ORDESK_SB_BILLING_CHARGES` (default true) beside ORDESK_CONTRACTS_SHARE: false = EMPLOYEE lines are
  recorded but not pushed to Charges, Billing sees nothing, no rework needed later.

## Notifications (bell, read-time, no cron; module key `ACCOUNTING_SB`)
- Admin Office: CEO decided (Approved = "Send to Accounting", Returned, Declined) - 7-day window; ticket PAID or
  RETURNED by Accounting; bill due in <= 3 days and not yet sent to Accounting.
- Billing: nothing new - SUBMITTED charges already ring (live_notifications.php:755). Paid info on the bill detail.
- Accounting + CEO: nothing new (existing ticket and CEO feeds cover them).
- All queries: table-exists guard, LIMIT 30, date window (umbrella heads-up 3).

## MVP (build now)
New page smart_billing.php (list + encode/edit + detail + file endpoint), helper helpers/accounting_smart_billing.php,
SQL file, access/sidebar/notification entries, ap_create seam, Charges insert seam, check.php. Steps 1-7 above.

## Later (not now)
- CSV/Excel import of lines: Admin's Excel format not available yet; form first.
- "Copy last month" template: Better idea 1, small, after MVP proves the shape.
- Per-line partial CEO approval: whole bill only; disputes = Return.
- Payroll deduction handoff: out of scope unless asked; Charges AR ends the employee path.
- Proration / mid-period plan change: type the billed amount as-is.
- Employee self-view; email due reminders; auto-close of the CEO "involved" item.

## Acceptance criteria
1. Submit blocked with "Line amounts must add up to the bill total." when sum != total (centavo exact).
2. Submit blocked when an EMPLOYEE line has no employee name; COMPANY lines need none.
3. Same provider + account no + period_from on a non-cancelled bill -> "This bill is already encoded (SB-....)."
   A cancelled one does not block.
4. Submit creates exactly one CEO request (requester ADMIN OFFICE, involved ACCOUNTING, budget = total, no file);
   double-click = one request (status guard).
5. CEO Return -> Admin edits -> Resubmit keeps the SAME ceo_approval_id (per ca_resubmit guards).
6. Send to Accounting only when CEO = APPROVED; creates one ticket (payee, amount, due, cost_ref = bill_no, bill file
   attached once) and, with the switch on, one SUBMITTED Charges row per EMPLOYEE line with the defaults above;
   second click -> "Already sent to Accounting."
7. Switch off -> no Charges rows; bill still pays normally.
8. Accounting marks PAID -> bill shows Paid + NetSuite ref; Admin Office bell shows "Bill paid".
9. Billing approves a line in Charges -> AR generated as today; bill detail shows the AR no.
10. A user without the module (e.g. HR STAFF) gets 403 on list, detail, file and POST by URL; Billing cannot POST edits.
11. Phase 1, CEO Approvals and charges-billing-flow check.php files stay green (ap_create split = no behaviour change).
12. English-only text, context header + back link, empty/loading/error states, sidebar 293/105/0 + admin banner.

## Impact / Heads-up (area -> why -> how to check)
1. Charges dashboards/reports (2026 Charges Summary, Download Report) -> telco EMPLOYEE charges now count, and wrong
   branch_section/location/company values land in odd buckets -> copy a real H.O entry's values; check.php asserts them.
2. ap_create seam (helpers/accounting_payments.php:202) -> LIVE flow -> split must be behaviour-identical;
   Phase 1 check.php green.
3. CEO Approvals list/bell -> bills appear as ordinary ADMIN OFFICE requests with an OPEN ACCOUNTING involved row
   nobody closes -> Accounting "approved, act" bell noise (live_notifications.php:908-909) -> OQ4.
4. helpers/access.php catalog + sidebar Admin Office block -> new key can leak to custom-access users ->
   test Admin Office, Billing, HR, CEO, acting mode; collapsed/mobile/banner.
5. ca_create `can_request` (helpers/ceo_approvals.php:92) -> Admin Office user without CEO_APPROVALS MANAGE cannot
   submit -> show "Your account cannot submit CEO approval requests." and test both cases.

## Suggestions (bug-preventing, optional)
- Money as integer centavos for the sum check (same as charges_monitoring.php:1123).
- Bill detail shows one "Next step / who" line computed from the links, so no stored status can drift.
- Log every link write (CEO id, ticket id, charge ids) in acc_sb_logs.

## UI preview
List (desktop; mobile = rows become cards, status chips wrap)
```
| Smart Billing                                           [ + New Bill ]       |
| [Draft 1] [Waiting for CEO 2] [Approved 1] [For payment 3] [Paid 12]  (wrap) |
| Bill no      Provider  Account    Period    Due     Total      Status       |
| SB-2026-0004 Smart     0917-xxx   Nov 2026  Dec 15  12,340.00  Waiting CEO  |
| SB-2026-0003 PLDT      0288-xxx   Nov 2026  Dec 10   8,999.00  Paid         |
```
Encode / detail (desktop; mobile = fields stack, lines become cards)
```
| < Back  SB-2026-0004  Smart Postpaid  Waiting for CEO (CEO-0112)            |
| Account 0917-xxx  Period Nov 1-30  Due Dec 15  Total 12,340.00  [Bill.pdf]  |
| # Line/acct  Holder      Employee     Plan        Amount   Type     Charge  |
| 1 0917111..  Ana Cruz    Ana Cruz     Plan 999    999.00   EMPLOYEE Submitted|
| 2 Fiber 1G   Admin Off.  -            Internet  8,200.00   COMPANY  -       |
| Lines 12,340.00 = Total 12,340.00 ok    [Save draft] [Submit to CEO]       |
```
Better ideas:
1. (Recommended) "Copy last month" button: same provider/account/lines, new period, amounts editable - telco bills
   repeat monthly, so encoding becomes a few edits.
2. Line type + employee pre-fill from the last bill with the same line_ref.
3. "Employee part / Company part" chips on each list row so CEO and Accounting see the split at a glance.

## Open questions (default in brackets; "defaults" accepts all)
1. Must Billing clear EMPLOYEE lines BEFORE the CEO sees the bill? [No: Billing runs after CEO approval, in parallel
   with payment; payment never waits for Billing.]
2. Billing step on at launch? [Yes, `ORDESK_SB_BILLING_CHARGES=true`; flip to false if Billing dept declines.]
3. CEO partial approval per line? [No; whole bill. Disputed line = CEO Return with comment.]
4. Who closes the ACCOUNTING "involved" item in CEO Approvals? [Accounting marks it done after Paid; auto-close Later.]
5. Telco disputes / credits? [Encode the billed amount; notes in line description; amounts > 0 only, no negative lines.]
6. Telco employee charges counted in Charges dashboards/reports like other EMPLOYEE charges? [Yes, no filter.]
7. Who sees employee amounts? [Admin Office, Billing, Accounting, CEO, System Admin; not the employee.]
8. Charges `company` for telco lines? [Employee's company typed per line, default 2 L.O.G., INC. (AR issuer,
   helpers/charges_monitoring.php:1158).]
9. Employee picked from users list or typed (code + name)? [Typed, same as Charges EMPLOYEE entry.]
10. Payroll deduction handoff? [Out of scope; Charges AR ends the employee path.]
11. Proration / mid-period plan change? [Not modeled; type the billed amount.]
12. Due-date reminder? [Bell to Admin Office at <= 3 days if not yet sent to Accounting; no email.]
13. Page location: Admin Office sidebar (next to Dorm) or Accounting dropdown? [Admin Office; Accounting reaches it
    via the ticket cost_ref.]
14. Bill file required at encode? [Yes, 1 file, reused for the payment ticket; CEO views it on the bill page.]
