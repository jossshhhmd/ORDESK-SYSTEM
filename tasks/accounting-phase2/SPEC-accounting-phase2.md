# SPEC: Accounting - Phase 2 umbrella (all remaining proposal items)

Status: DRAFT 2026-11-23 (Vision). Needs John "approve" before Homer plans. Every table, column, module key
and env setting below is PROPOSED and needs John's explicit schema + permission approval.
Source: vault `plans/2026-10-28-accounting-module-proposal.md` sections 2-4, Phase 1 SPEC/PLAN in
`tasks/accounting-payment-tickets/`, NEXT.md Accounting entries (V2.949-952).

## Goal
Finish Accounting's approved proposal inside ORDESK, one independently testable phase at a time, reusing
the Phase 1 Payment Tickets pattern (helpers/accounting_payments.php) instead of inventing new systems.
Success = each phase ships alone, passes its own check.php, and does not change any other module's behaviour.

## Users (same identity model as Phase 1, no new role)
- Accounting staff = STAFF/MANAGER in dept `ACCOUNTING` -> `ordesk_is_accounting_team()` (helpers/access.php:239-241).
- Accounting approver = raw role MANAGER in ACCOUNTING (`ap_actor()['is_acc_manager']`, helpers/accounting_payments.php:54).
- Requesters = whoever has `ACCOUNTING_PAYMENTS` MANAGE (STOCK_CONTROL, Admin Office, STAFF/MANAGER/TC); CEO read-only;
  System Admin full (break-glass). Effective role = `$_SESSION` (Admin Access acting mode, V2.684 rule).
- Suppliers (Phase B) = external email recipients only, never ORDESK users, never get a login or link.

## Capability map
| Id | Module | Responsibility | Depends on | Size (files) |
|---|---|---|---|---|
| A | acc-hardening (V2.953) | Phase 1 LOW fixes + stricter check.php | Phase 1 | 3 (helper, page, check.php) |
| B | acc-supplier-notice | Disbursement ref + 2307 + supplier email on Paid | A, shared mailer | 5-6 (SQL, mail helper, stock mail, ap helper, page, check) |
| C | acc-cash-advance | CA request -> release -> liquidation -> close, aging | A (pattern) | 8 (SQL, helper, page, file endpoint, css, access, sidebar, notif) + check |
| E | acc-contracts | Contract files + per-contract dept access + expiry reminder | A | 7 + check |
| F | acc-calendar | Recurring Accounting tasks, checklist + month view | A | 7 + check |
| D | acc-smart-billing | BLOCKED: needs Admin's Excel format | - | 0 now |

Recommended build order: **A -> B -> C -> F -> E -> (D when unblocked)**. Why: A is small and fixes live
risk; B extends a live flow; C is the next biggest Accounting pain (aging/overdue); F needs no file handling;
E needs a per-record access list (highest security weight, build after the pattern is settled).
One phase per session chain (spec section -> Homer plan -> build -> test -> security).

---

## Phase A - V2.953 hardening (no schema, no permission change)
Scope (all in `ap_transition()` helpers/accounting_payments.php:215-273, `ap_create()` :195-211, page form):
1. Own-ticket block: if `created_by === actor` then START_REVIEW, RETURN, APPROVE, MARK_PAID and assign are
   rejected for Accounting staff too ("You cannot process a request you submitted."). Today only APPROVE checks
   this (:235). Admin break-glass: also blocked on own ticket (default, OQ2).
2. Cancel by requester = the creator only: line :230 checks department, so any same-dept colleague can cancel.
   Change to `(int)$t['created_by'] === $a['user_id']`. Accounting (`is_staff`) keeps cancel on any open ticket.
3. Double-submit guard on create (and resubmit): one-time form token in `$_SESSION` (issued with the form,
   consumed on POST; reused token -> "This request was already submitted." + redirect to the existing ticket) +
   submit button disabled on submit (JS, progressive). No schema.
4. check.php (`tasks/accounting-payment-tickets/check.php`): every negative test asserts the exact
   `InvalidArgumentException` message (or a stable code), not "any exception". Add cases for 1-3.
5. Reports/History in the Accounting sidebar: open question OQ1 (default keep as-is, no sidebar edit).
Statuses/tables/notifications: unchanged.
Edge cases: Accounting staff who is also the requester (blocked from processing, a colleague must act);
Admin acting as an Accounting user (session identity decides); double click across two tabs (token is per form render).
Tests: (1) Accounting STAFF who created ticket -> Start Review rejected with exact message; (2) HR colleague
(same dept, not creator) -> Cancel rejected, creator -> Cancel OK; (3) same form token posted twice -> one ticket only.
Heads-up:
- `ap_transition` callers -> accounting_payments.php action handler only -> Grep `ap_transition(` before edit.
- Accounting staff who file their own requests lose self-processing -> tell Accounting (behaviour change by design).
- Session token must not break the Resubmit form or the CSRF token (security.php:21,35) -> separate key.

## Phase B - Supplier payment notification (+ BIR 2307)
Reality check: ORDESK already sends email. `helpers/stock_request_mail.php:3-81` uses bundled PHPMailer
(helpers/phpmailer/) with env `ORDESK_SMTP_HOST/USER/PASS/FROM/SECURITY/PORT`, gated by
`ORDESK_STOCK_MAIL_ENABLED`, one attempt, safe error_log (:73-79). No new SMTP is invented.
NetSuite / Treasury disbursement file linking: BLOCKED (no access info, Phase 1 OQ17). Shortcut below.

MVP:
1. Ticket gets `supplier_email` (optional at create/resubmit, required before a notice can send) and a
   `BIR 2307 applicable` checkbox.
2. Mark Paid adds optional `disbursement_ref` (Treasury/check/bank ref) next to the existing NetSuite ref.
3. 2307 file = existing `acc_payment_ticket_files` with `doc_type='BIR_2307'` (VARCHAR(30) already, no schema);
   uploaded by Accounting on the detail page. If 2307 applicable and no 2307 file -> Mark Paid still allowed,
   notice is held with "2307 missing" until the file is added (default, OQ6).
4. After the PAID commit, ORDESK emails the supplier: plain text (ticket no, payee, amount, paid date,
   disbursement ref, "Please find BIR Form 2307 attached" when applicable) + 2307 attachment only (never the
   invoice or internal files). Sent only if `ORDESK_ACC_MAIL_ENABLED=1`. Failure never rolls back PAID.
5. Every attempt logged in `acc_supplier_notices`; detail page shows "Supplier notice: Sent Nov 23 10:02 /
   Failed / Not sent (no email)" + [Resend] for Accounting (max 1 resend per 10 min).
6. Shared mailer: extract the SMTP block of stock_request_mail.php:8-21,53-74 into `helpers/mail.php`
   `ordesk_smtp_send($to, $subject, $body, array $files)`; stock mail calls it (no duplicate helper).
   Stock mail keeps its own enable flag, recipient and base-URL check.

Later (not now): NetSuite push / Treasury file auto-link (blocked on access); CSV import of disbursement refs
(ticket_no, disbursement_ref, paid_date) - only if Accounting pays in big batches (OQ7); supplier master list
(dedupe emails) - nobody asked; HTML email template - plain text is enough.

Schema (approval): `acc_payment_tickets` ADD `supplier_email VARCHAR(190) NULL`, `needs_2307 TINYINT(1) NOT NULL
DEFAULT 0`, `disbursement_ref VARCHAR(80) NULL`. NEW `acc_supplier_notices`: id, ticket_id INDEX, to_email,
status ('SENT','FAILED','HELD'), reason VARCHAR(60) NULL, attachment_file_id INT NULL, sent_by INT, created_at.
Config (approval): env `ORDESK_ACC_MAIL_ENABLED` (default 0) - reuses the existing SMTP env values.
Roles: Accounting staff upload 2307 / resend; requester sees notice status read-only.
Notifications: Accounting feed "Supplier notice failed for ACC-2026-0041" (existing ACCOUNTING block).
Edge cases: invalid email (validate FILTER_VALIDATE_EMAIL, max 190); header injection (PHPMailer addAddress only,
no raw headers); 2307 > 20 MB (reject at upload, same 20 MB cap as stock mail :42); SMTP down (FAILED + resend);
mail disabled on localhost (status "Not sent - email is turned off").
Tests: (1) Paid with supplier email + 2307 file + mail enabled (test double) -> one SENT row, only 2307 attached;
(2) no supplier email -> PAID OK, no send, status "Not sent"; (3) mailer throws -> PAID stays, FAILED row, Resend works.
Heads-up:
- helpers/stock_request_mail.php -> Stock Request manager emails share the extracted sender -> stock check
  script / Grep `stockreq_notify_manager_email` callers (helpers/stock_requests.php:2) and re-run its test.
- `ap_transition` MARK_PAID (:253-261) -> mail must run after `ap_tx` commits, never inside it.
- Live `.env` -> SMTP account (Gmail, :9) may block external recipients or hit daily limits -> OQ5.
- Phase 1 migration rule "no ALTER on existing tables" -> this phase needs an ALTER; John imports manually.

## Phase C - Cash Advance (CA) + Liquidation (CAL)
MVP: one reference `CA-YYYY-NNNN` carries the whole life.
```
SUBMITTED -approve-> APPROVED -release-> RELEASED -submit liq-> LIQ_SUBMITTED -approve liq-> CLOSED
  |  ^ return/resubmit (RETURNED)             ^                    | return liq (remarks)
  +- cancel (creator / Accounting, before RELEASED) -> CANCELLED     +-> LIQ_RETURNED -resubmit liq-+
```
1. Request: amount, purpose, needed date, department (session), 0-5 files.
2. Approve: Accounting MANAGER (not own) - single step like Phase 1 (OQ8: dept head first?).
3. Release: Accounting staff enters released amount (<= approved), release date, release ref. Sets
   `liquidation_due = release date + 15 days` (OQ9).
4. Liquidation: requester enters total spent + receipts (1-20 files, `stage='LIQUIDATION'`). Variance shown:
   excess (return to Accounting) / shortage (reimburse) / exact. Settlement note required when variance != 0.
5. Approve liquidation -> CLOSED (Accounting MANAGER, not own). Return liquidation needs remarks.
6. Aging/overdue: computed, not a status. Overdue = RELEASED or LIQ_RETURNED and today > liquidation_due.
   Queue chips: Overdue, 0-7 / 8-15 / 16-30 / 30+ days since release. Red "Overdue N days" badge.
7. Block a new CA when the requester has an overdue CA (default, OQ10) - message names the CA number.
Later: line-item liquidation (per receipt amount/category) - totals first; GL coding; partial releases;
Dashboard/Download Report (Monthly/Quarterly/Yearly picker per dashboard standard) - not asked yet.
Schema (approval): `acc_cash_advances` (id, ca_no UNIQUE, status, department, created_by, created_by_email,
requested_by_name, amount DECIMAL(14,2), purpose TEXT, needed_date DATE NULL, approved_by, approved_at,
released_amount DECIMAL(14,2) NULL, released_at DATE NULL, release_ref VARCHAR(80) NULL, released_by,
liquidation_due DATE NULL INDEX, liquidated_amount DECIMAL(14,2) NULL, settlement_note TEXT NULL,
liq_submitted_at, closed_by, closed_at, last_remarks, created_at, updated_at; INDEX status, department, created_by);
`acc_cash_advance_files` (Phase 1 files shape + `stage` 'REQUEST'/'LIQUIDATION'); `acc_cash_advance_logs`
(same shape as acc_payment_ticket_logs); `acc_cash_advance_seq` (year PK, last_no).
Module key (approval): `ACCOUNTING_CASH_ADVANCE` (same access rule as ACCOUNTING_PAYMENTS by default, OQ11),
catalog entry access.php:~307, notification map `"ACCOUNTING_CA" => "ACCOUNTING_CASH_ADVANCE"` beside :657.
Files: NEW helpers/accounting_cash_advances.php (copies ap_ shape: ready/rows/exec/tx/log/next_no/guarded UPDATE),
accounting_cash_advances.php, accounting_cash_advance_file.php, assets/accounting_cash_advances.css (or reuse
accounting_payments.css classes - preferred, OQ12); edits access.php, sidebar.php (Accounting dropdown), live_notifications.php.
Notifications: Accounting - new CA, liquidation submitted; requester - approved, released (with due date),
liquidation returned, closed, "CA-2026-0007 liquidation is overdue" (computed at read time, no cron).
Edge cases: released < requested; liquidated 0 (full return); requester leaves company (Accounting can close
with note); amount DECIMAL never float; two Accounting users releasing at once (guarded UPDATE).
Tests: (1) full happy path with excess PHP 500 -> CLOSED + settlement note + 7-step history; (2) release date
20 days ago, no liquidation -> Overdue badge + requester blocked from new CA; (3) requester posts action=release
or another dept opens CA by id/file id -> rejected/403.
Heads-up:
- sidebar.php Accounting dropdown (added V2.950, PLAN verified :2791 area) -> new item under same gate; check
  custom-access duplicate rule (`!$sb_has_custom_access`), collapsed 105px, mobile, admin banner.
- access.php catalog (:303-307) -> new key shows in users.php Custom Access checkboxes automatically (:316, :498).
- live_notifications.php -> shared bell; guard with `ordesk_live_table_exists`, LIMIT 30.
- Do not reuse acc_payment_ticket_seq (year PK only) - a shared counter would mix ACC and CA numbers.

## Phase F - Accounting checklist + calendar
Reuse check: `helpers/support_calendar.php` = MIS support scheduling (stages PLANNED..COMPLETED :34, locked
config :168); `helpers/audit_calendar*.php` = audit schedules/daily activities. Neither has recurrence
(Grep "recurr" = 0 hits). Reuse only the month-grid markup/CSS pattern and `sc_window()`-style date range idea
(:41) - not their tables. No new generic calendar framework.
MVP:
1. Task templates: title, category (Tax filing / Payroll / Remittance / Closing / Daily / Other), frequency
   DAILY (weekdays) / WEEKLY (weekday) / MONTHLY (day 1-31, clamps to month end) / QUARTERLY / YEARLY / ONCE,
   assignee (Accounting user), active. Managed by Accounting MANAGER.
2. Occurrences generated lazily when the page opens for the viewed range (no cron); UNIQUE(task_id, due_date)
   makes regeneration idempotent.
3. Checklist view (default): Today / This week / Overdue, tick Done (optional remark), Skip (remark required).
4. Month calendar view: due items per day, colour by status, click opens the item inline.
5. Live feed: "3 Accounting tasks due today", "BIR 1601-C remittance overdue" for the assignee + manager.
Later: holiday/weekend shifting (BIR moves deadlines) - needs a holiday list (OQ15); evidence file per task;
seeding the PH BIR deadline set - Accounting should give their list.
Schema (approval): `acc_tasks` (id, title VARCHAR(160), category VARCHAR(40), frequency VARCHAR(12),
rule_day TINYINT NULL, rule_month TINYINT NULL, start_date DATE, end_date DATE NULL, assignee_id INT NULL,
active TINYINT(1), created_by, created_at, updated_at); `acc_task_runs` (id, task_id, due_date, status
'OPEN'/'DONE'/'SKIPPED', done_by, done_at, remarks, UNIQUE(task_id,due_date), INDEX due_date).
Module key (approval): `ACCOUNTING_CALENDAR` - Accounting team MANAGE, CEO/Admin read; nobody else.
Edge cases: day 31 in February -> last day; editing a template does not rewrite DONE runs; deactivated
task keeps history; timezone Asia/Manila.
Tests: (1) MONTHLY day 31 -> Feb 28/29 occurrence once, page reload makes no duplicate; (2) assignee ticks Done
-> manager sees it done + who/when; (3) non-Accounting STAFF opens page -> 403, no menu item.
Heads-up: sidebar Accounting dropdown (same checks as C); live_notifications.php (same guard); keep the calendar
CSS in its own file so audit/support calendars are not restyled.

## Phase E - Accounting contracts
Reuse check: `helpers/lease_contracts.php` = Admin Office branch lease contracts (private_storage/lease_of_contract
:25, `lc_resolve_attachment()` :90) tied to branch records; different owner and data. Reuse its private-storage +
gated download pattern (and Phase 1 accounting_payment_file.php), not its tables.
MVP:
1. Accounting uploads a contract: title, counterparty, type, start/end date, reminder days (default 30),
   1-5 files, and an access list of departments (checkboxes from the users.php department list).
2. Viewers: Accounting team + CEO + Admin see all; a user sees a contract only if their department is on its
   list (server-side on list, detail and file endpoint).
3. Status computed: Active / Expiring (<= reminder days) / Expired. List filter + search.
4. Expiry reminder in the live feed for Accounting (and listed departments, OQ17) - read-time, no cron.
5. Log CREATE / EDIT / ACCESS_CHANGE / FILE_ADD / DOWNLOAD (who downloaded what, for audit).
Later: renewal workflow / versions chain; email reminders (after B's mailer proves stable); per-user (not dept) access.
Schema (approval): `acc_contracts` (id, title, counterparty, contract_type, start_date, end_date INDEX,
reminder_days SMALLINT DEFAULT 30, archived TINYINT(1), created_by, created_at, updated_at);
`acc_contract_access` (contract_id, department, PRIMARY KEY(contract_id, department));
`acc_contract_files` (Phase 1 files shape); `acc_contract_logs` (Phase 1 logs shape).
Module key (approval): `ACCOUNTING_CONTRACTS` - menu for Accounting/CEO/Admin + users whose dept is on >=1 contract.
Edge cases: department renamed in users.php -> access row orphaned (store exact dept string, show "unknown dept"
warning); removing a dept from the list must cut file access immediately; IDOR on file id.
Tests: (1) contract shared with HR -> HR user sees + downloads, log row written; (2) ADMIN OFFICE user opens the
same id / file id by URL -> 403; (3) end date in 20 days -> "Expiring" + Accounting bell item.
Heads-up: access.php module rule must not grant other modules; sidebar per-dept visibility (dept list query
on every page load -> cache in session or cheap EXISTS); private_storage .htaccess already present (Phase 1 PLAN).

## Phase D - Smart billing (BLOCKED, no build)
Overlap check: `billing_ticketing.php` = Branch -> Billing dispatch (paused, access.php:760-765, page :24-31);
Jobs Billing (jobs_ticketing.php) and BSR (bsr_ticketing.php) belong to the Billing department. None is Admin's
billing. Nothing to reuse as-is. Push-back: proposal says "based on Admin's existing format" - without that
Excel there is no spec. Recommended: Admin shares the Excel (columns, sample rows, who approves); then a mini
SPEC reusing the Phase 1 ticket shape (or CSV import into a read-only register). Module key, if built:
`ACCOUNTING_BILLING` (not requested now).

---

## Acceptance criteria (umbrella)
- Each phase has its own check.php that creates and drops its own fixture DB and asserts exact rejection messages.
- No phase changes behaviour of Stock Requests, MIS, Audit, Billing or Phase 1 except as listed in its Heads-up.
- Every action is server-side checked, CSRF-protected (`require_csrf_for_post()`), logged, and English-only.
- Pages show "tables are not installed yet" (like `ap_ready()` :14) instead of fatal errors before SQL import.
- All new pages: context header + back link, empty/loading/error states, sidebar offset 293/105/0 + admin banner
  (assets/accounting_payments.css pattern), inline panels only, real buttons.

## Impact / Heads-up (umbrella, top 5)
1. helpers/access.php catalog + legacy rules + notification map -> 3 new keys can silently grant/deny -> Grep
   `ordesk_module_catalog`, test custom-access user + CEO + acting mode per phase.
2. sidebar.php Accounting dropdown -> more items, duplicate for custom-access users -> collapsed/mobile/banner check.
3. helpers/live_notifications.php -> one slow query breaks every bell -> table-exists guard, LIMIT, date window.
4. helpers/stock_request_mail.php (Phase B extraction) -> Stock manager emails -> re-run its scenario.
5. helpers/accounting_payments.php -> Phase A + B edit a LIVE flow -> Phase 1 check.php must stay green.

## Suggestions (bug-preventing, optional)
- Put the shared `*_next_no` / guarded-transition code in one tiny helper only if a 2nd copy appears (C); else copy-free.
- Money: DECIMAL + string math (`bcadd` if available, else integer centavos) for variance in C.
- A "dry run" mail mode (`ORDESK_ACC_MAIL_ENABLED=log`) writes the email to error_log for localhost testing.

## UI preview + Better idea
CA queue (desktop)
```
| Cash Advances                                         [ + New Cash Advance ] |
| [Submitted 3] [Released 6] [Overdue 2 !] [For liquidation review 1]          |
| CA no        Requester   Dept   Released    Due      Status       Aging      |
| CA-2026-0007 Ana Cruz    HR     5,000.00    Nov 10   RELEASED     Overdue 13d|
| CA-2026-0008 Ben Lim     ADMIN  2,000.00    Dec 01   LIQ SUBMITTED   8d      |
```
Accounting calendar (desktop, checklist left, month right; mobile = checklist only + "Month" button)
```
| Today (3)            [Checklist] [Month] | Nov 2026  < >                     |
| [ ] Bank recon - Ana          Daily      | Mo Tu We Th Fr                    |
| [!] 1601-C remittance  Overdue 2d        | 10 o  11    12 oo  13   14        |
| [x] AP aging review - Ben  done 09:12    | ...                               |
```
Better ideas:
1. (Recommended) One "Accounting Home" tab strip (Payments | Cash Advances | Calendar | Contracts) with a
   "Needs my action" count per tab, instead of four separate sidebar links.
2. Paid ticket detail: one-click "Copy supplier notice" text when email is off, so B is useful before SMTP is ready.
3. CA request form shows the requester's open/overdue CAs inline before they submit.

## Open questions (default in brackets; "defaults" accepts all)
1. Keep Reports/History in the Accounting sidebar? [Keep as-is; no sidebar change in A.]
2. Admin (break-glass) also blocked from processing own ticket? [Yes, same as Accounting staff.]
3. Double-submit: also warn on same payee+amount+dept in 30 days? [No, token only in A; warning = Later.]
4. Supplier email: automatic on Paid or Accounting clicks "Send"? [Automatic when email present; Resend button.]
5. Which mailbox sends to suppliers (current SMTP is the stock Gmail account)? [Reuse current SMTP env; Accounting
   confirms a sender address; B ships with ORDESK_ACC_MAIL_ENABLED=0 until confirmed.]
6. 2307 applicable but file missing at Paid? [Allow Paid, hold the notice until the 2307 is uploaded.]
7. Disbursement refs: manual per ticket or CSV import? [Manual only; CSV import Later.]
8. CA approval: Accounting manager only, or requester's dept manager first? [Accounting manager only.]
9. Liquidation deadline? [15 calendar days after release.]
10. Block new CA while one is overdue? [Yes.]
11. Who may request a CA? [Same people as payment requests.]
12. New CSS file per page or reuse accounting_payments.css? [Reuse + extend accounting_payments.css.]
13. CA excess/shortage handling: record-only settlement note, or a separate "Settled" step? [Note required, no extra step.]
14. Calendar: who creates tasks? [Accounting MANAGER; staff tick done.]
15. Holiday/weekend shifting of deadlines? [No in MVP; show the raw date.]
16. Contracts: who can upload/edit? [Accounting team only.]
17. Contract expiry reminder to listed departments too? [Accounting only.]
18. Should lease contracts (Admin Office) appear in Accounting contracts? [No, separate modules.]
19. Smart billing: can Admin share its Excel template + approver? [D stays blocked until shared.]
20. Build order A -> B -> C -> F -> E OK, each its own V2.9xx patch? [Yes.]
