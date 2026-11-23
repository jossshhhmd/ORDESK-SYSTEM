# SPEC: Accounting - Phase 1: Payment Ticketing and Approval

Status: DRAFT (2026-11-23). Needs John "approve" before Homer plans. Schema = needs John approval.
Source: vault `plans/2026-10-28-accounting-module-proposal.md` section 1 + Accounting's approved wording
(John pasted 2026-11-23): requests today live in Excel, mainly from Stock Management and Admin; they want
the approved status reflected in NetSuite "if possible". They gave no routing/access details, so every
such detail below is a DEFAULT ASSUMPTION (see Open questions).

## Goal
Departments file payment requests with supporting documents in ORDESK instead of email/paper. Accounting
works one queue: status, assigned handler, remarks, approval history, return-for-correction. Success =
every payment request has one ticket number, one current status, one owner and a full history.

## Users
- Requester: primary = Stock Management (role `STOCK_CONTROL`, department STOCK MANAGEMENT, users.php:168)
  and Admin Office users; also any STAFF / MANAGER / TC of any other department (ASSUMPTION, OQ1).
  NOTE: Stock Management users are NOT STAFF/MANAGER, so the requester check must accept `STOCK_CONTROL`
  explicitly. `STOCK_CONTROL_VIEWER` (reports only) cannot submit. Plan must also check the sidebar
  gate for STOCK_CONTROL users (they see a restricted menu) so they actually get the menu item.
- Accounting Reviewer: STAFF or MANAGER whose department = `ACCOUNTING` (dept already exists, users.php:326).
- Accounting Approver: MANAGER in `ACCOUNTING` (raw role, not TC - TC is a MANAGER alias for team checks only).
- System Admin: full view + can act as approver (break-glass). CEO: read-only view (ASSUMPTION, OQ7).

Decision vs. packet default: NO new `ACCOUNTING` role. users.php:268/314 role list stays as is; Accounting
staff are identified by department, the same way Billing/Audit/MIS are (helpers/access.php:214-246,
`ordesk_is_staff_department`). This avoids a permission/role change. (OQ2 confirms.)

## MVP (build now)
1. Submit request: payee, amount (PHP), purpose, due date, department (auto from session), cost reference
   (optional), 1-5 files (invoice/quotation required + any supporting). PDF/JPG/PNG only.
2. My Requests: requester sees own department's tickets (list + detail + history), can Cancel while
   Submitted/Returned, can Resubmit after Returned (edit fields, add files; old files kept).
3. Accounting Queue: all tickets, filter by status / department / handler / search ticket no or payee.
4. Detail actions (Accounting): Assign to me / assign handler, Start Review, Return (remarks required),
   Approve (approver only), Mark Paid (NetSuite ref no + paid date required), add remark.
5. History: every action logged (who, role, old -> new status, remarks, time), shown as a timeline.
6. Notifications via the existing live notification feed (helpers/live_notifications.php).
7. Ticket number `ACC-YYYY-NNNN`, per-year sequence (OQ9).

## Later (not now)
- Phase 2 Supplier payment notifications + BIR 2307 - needs Accounting/Treasury process answers.
- Phase 3 Cash advance and liquidation - different lifecycle, own spec.
- Phase 4 Smart Billing / Contracts / Accounting Checklist and Calendar - Admin integration, own spec.
- Phase 1b NetSuite status push (approved in ORDESK -> reflected in NetSuite) - Accounting wants it "if
  possible"; needs API/integration access info from Accounting/IT (OQ17). MVP = manual reference field,
  designed so a later push can read the APPROVED/PAID events from the log table. Treasury disbursement
  file = Phase 2.
- 2nd approval step by amount threshold - off by default; add when Accounting gives a threshold (OQ4).
- Dashboard (Monthly/Quarterly/Yearly + Charges picker) and Download Report - not asked for Phase 1.
- Email notifications, bulk actions - nobody asked. Import of the current Excel tickets - undecided (OQ16).

## Status flow and approval routing
```
SUBMITTED --start review--> IN_REVIEW --approve--> APPROVED --mark paid--> PAID
   |  ^                        |
   |  +------resubmit------ RETURNED <--return--+  (also allowed from SUBMITTED)
   +--cancel (requester, from SUBMITTED/RETURNED) / cancel (Accounting, any open) --> CANCELLED
```
- Single approval step (ASSUMPTION, OQ3). Approver cannot approve a ticket they themselves submitted.
- Every transition = guarded UPDATE `... WHERE id=? AND status=?` (pattern helpers/mis_ticketing.php:136)
  so two users clicking at once cannot double-move a ticket.
- PAID and CANCELLED are final (no reopen in MVP, OQ6).

## Role / access matrix (all checks server-side, in the helper, not only hidden buttons)
| Action                     | Requester (own dept) | Acct STAFF | Acct MANAGER | ADMIN | CEO |
|----------------------------|:---:|:---:|:---:|:---:|:---:|
| Submit / My Requests       | Y | Y | Y | Y | - |
| View ticket + files        | own dept only | all | all | all | all (read) |
| Cancel                     | own, SUBMITTED/RETURNED | any open | any open | any open | - |
| Assign / Start review / Return / Remark | - | Y | Y | Y | - |
| Approve                    | - | - | Y (not own) | Y | - |
| Mark Paid (+NetSuite ref)  | - | Y | Y | Y | - |
Effective role = `$_SESSION` role/department (Admin Access acting mode), per V2.684 rule.
Custom-access users: register module `ACCOUNTING_PAYMENTS` in helpers/access.php:295-305 list (OQ8).

## Screens (one page `accounting_payments.php`, modes like mis_ticketing.php:53-58)
Desktop - Accounting Queue (`?mode=queue`)
```
+ Sidebar + Accounting > Payment Requests ------------------------------------+
| Payment Requests                         [ + New Request ]                   |
| [Submitted 12] [In Review 5] [Returned 3] [Approved 4] [Paid this month 20]  |
| Status[All v] Dept[All v] Handler[All v] Search[ACC-2026-... / payee] [Go]  |
| Ticket        Payee          Dept    Amount      Due     Status    Handler   |
| ACC-2026-0041 ABC Supplies   HR      12,500.00   Nov 30  IN REVIEW Ana       |
| ACC-2026-0040 XYZ Printing   ADMIN    3,200.00   Dec 02  RETURNED  Ben       |
| (empty state: "No payment requests match these filters.")                    |
+------------------------------------------------------------------------------+
```
Desktop - Detail (`?mode=view&id=`), inline panels, no drawer/overlay
```
| < Back to queue   ACC-2026-0041   [IN REVIEW]   Handler: Ana  [Assign v]     |
| Payee / Amount / Due / Dept / Purpose / Requested by    | Files (3)          |
|                                                         | invoice.pdf  [Open]|
| Action panel: Remarks [...............]                 | quote.jpg    [Open]|
| [Approve] [Return for correction] [Mark paid] [Cancel]  |                    |
| History: Nov 23 10:02 Ana  SUBMITTED -> IN REVIEW "checking"                 |
```
Mobile (<=720px): stat chips wrap 2 per row; table becomes stacked cards
```
| ACC-2026-0041   [IN REVIEW] |
| ABC Supplies  - HR          |
| PHP 12,500.00   Due Nov 30  |
| Handler: Ana        [Open]  |
```
New Request / Resubmit = one form card: Payee, Amount, Due date, Purpose, Cost ref, Files, [Submit].
UI rules (DESIGN.md:110-132, 216, 284-301): shared ordesk-ui.css buttons, real buttons not link toggles,
one primary action per group, English labels, disabled buttons explain why, read-only users see no
enabled actions. Return button is secondary-danger; Approve is primary.

## Data model (PROPOSED - schema change needs John approval)
`acc_payment_tickets`: id PK, ticket_no VARCHAR(20) UNIQUE, status VARCHAR(20) DEFAULT 'SUBMITTED',
payee VARCHAR(180), amount DECIMAL(14,2), currency CHAR(3) DEFAULT 'PHP', purpose TEXT, due_date DATE NULL,
cost_ref VARCHAR(120) NULL, department VARCHAR(80), created_by INT, created_by_email VARCHAR(150),
requested_by_name VARCHAR(160), handler_id INT NULL, handler_email VARCHAR(150) NULL,
approved_by INT NULL, approved_at DATETIME NULL, netsuite_ref VARCHAR(80) NULL, paid_at DATE NULL,
paid_by INT NULL, last_remarks TEXT NULL, created_at, updated_at; INDEX status, department, handler_id, created_at.
`acc_payment_ticket_files`: id, ticket_id INDEX, stored_path VARCHAR(500), original_name VARCHAR(255),
mime VARCHAR(120), size INT, doc_type VARCHAR(30) ('INVOICE','QUOTATION','SUPPORTING'),
uploaded_by INT, created_at. (Multi-file table, unlike mis_tickets' single attachment column.)
`acc_payment_ticket_logs`: same shape as mis_ticket_logs (migrations/V2_858_mis_ticketing.sql:30-45):
ticket_id, ticket_no, action, details, old_status, new_status, updated_by, updated_by_email, role,
department, created_at.
`acc_payment_ticket_seq`: year INT PK, last_no INT - ticket no via `INSERT ... ON DUPLICATE KEY UPDATE
last_no=LAST_INSERT_ID(last_no+1)` inside the create transaction (no MAX()+1 race).
Amount stored as DECIMAL, never float; validated > 0 and <= 999,999,999,999.99.

## Migration plan
- File `migrations/V2_9xx_accounting_payment_tickets.sql` (latest seen V2.948 in NEXT.md; Homer picks the
  number). Plain `CREATE TABLE IF NOT EXISTS ... ENGINE=InnoDB DEFAULT CHARSET=utf8mb4`, safe to re-run,
  NO information_schema (live DB user lacks access). No ALTER on existing tables.
- Page shows "Accounting tables are not installed yet" when tables are missing (pattern `mt_ready`,
  helpers/mis_ticketing.php:55) instead of fatal errors. John imports SQL manually; not resent later.

## File uploads / security
- POST: `require_csrf_for_post()` + `csrf_field()` (helpers/security.php:12-21), as mis_ticketing.php:27,225.
- Validate with `ordesk_validate_uploaded_file()` (helpers/upload.php:133) + whitelist pdf/jpg/jpeg/png,
  max 5 files, existing ORDESK_UPLOAD_MAX_BYTES per file. Random stored name (mis_ticketing.php:47).
- Store under `private_storage/accounting_payments/YYYY/MM/` (pattern helpers/stock_reimbursements.php:183),
  NOT web-reachable `uploads/`. Serve via `accounting_payment_file.php?id=` copying system_support_file.php:39-55
  (realpath inside storage root, nosniff, Content-Disposition sanitized).
- IDOR: file endpoint and every action load the ticket by id, then re-check the access matrix
  (dept match for requesters) before any read/write. Never trust posted department/status/handler.
- Approve checks raw MANAGER + department ACCOUNTING server-side, and approver != created_by.
- Escape all output with `h()`. Generic error to user, detail to error log (mis_ticketing.php:77-79).
- On DB failure after upload: unlink saved files (mis_ticketing.php:78).

## Notifications (existing live feed, no new system)
Add an `ACCOUNTING` block in helpers/live_notifications.php (like mis_tickets at :829) + map entry
`"ACCOUNTING" => "ACCOUNTING_PAYMENTS"` in helpers/access.php:622-639.
- Accounting dept: new SUBMITTED / resubmitted tickets ("ACC-2026-0041 from HR is waiting for review").
- Accounting MANAGER: tickets IN_REVIEW marked ready for approval (OQ3).
- Requester: RETURNED (with remark), APPROVED, PAID, CANCELLED-by-Accounting, last 7 days.

## Audit / history log
One `acc_payment_ticket_logs` row per action: CREATE, ASSIGN, START_REVIEW, RETURN, RESUBMIT, APPROVE,
MARK_PAID, CANCEL, REMARK, FILE_ADD. Written in the same transaction as the status update. Logs are
never edited or deleted from the UI.

## Acceptance criteria (3 scenarios)
1. Happy path: Stock Management user (STOCK_CONTROL) submits PHP 12,500 with invoice.pdf -> gets ACC-2026-0001 SUBMITTED; Accounting
   staff sees it in queue + notification, assigns self, Start Review; Accounting manager Approves; staff
   Marks Paid with NetSuite ref -> Stock Management user sees PAID + full 5-step history.
2. Return loop: Accounting returns with remark "Missing quotation" -> HR gets notification, sees remark,
   adds quote.jpg, Resubmits -> status SUBMITTED, both files listed, history shows RETURN + RESUBMIT.
   Return without remark is rejected.
3. Security: ADMIN-dept user opens HR's ticket id or file id by URL -> 403; Accounting STAFF posts
   action=approve -> rejected; manager approving own ticket -> rejected; .exe/.php upload -> rejected;
   POST without CSRF token -> rejected.

## Impact / Heads-up
1. sidebar.php -> new "Accounting > Payment Requests" dropdown + "My Payment Requests" link for every
   department block (pattern sidebar.php:2169-2178, 2283-2292); role-hidden/collapsed/mobile and the
   Admin Access acting mode can hide/duplicate items -> Grep each dept block + check collapsed (105px).
2. helpers/access.php module list (:295-305) + notification map (:622-639) -> custom-access users lose or
   gain the module silently -> check admin_user_control.php module checkboxes list the new key.
3. helpers/live_notifications.php -> shared feed for all modules; a slow/broken query breaks every bell
   -> guard with `ordesk_live_table_exists`, LIMIT 30, 7-day window like :829-830.
4. users.php department list (:326) -> no change planned; if Accounting wants a new role instead,
   users.php:268/314 + every role check changes -> permission change, ask John.
5. Shared helpers (upload.php, security.php, access.php `ordesk_is_staff_department`) -> reuse only, no
   duplicates; adding `ordesk_is_accounting_team()` beside :214 must not change existing team helpers.

## Suggestions (bug-preventing, optional)
- Duplicate guard: warn (not block) when same payee + amount + department exists in last 30 days.
- Lock amount/payee once APPROVED; edits only via Return.
- check.php in tasks/accounting-payment-tickets/ covering transitions + access matrix with a fixture DB
  that drops itself.

## UI preview + Better idea
Preview: see Screens. Ideas beyond the request:
1. (Recommended) "Needs my action" default tab per role (Accounting: unassigned + mine; manager: awaiting
   approval; requester: returned) - fewer clicks than filtering.
2. Overdue badge when due date passed and status not PAID.
3. Printable request summary (browser print CSS) for wet-signature backup.

## Open questions (default in brackets; Accounting to confirm)
1. Who can request? [Stock Management (STOCK_CONTROL) + Admin Office first, per Accounting; plus any STAFF/MANAGER/TC of other departments; RETAIL branch accounts and STOCK_CONTROL_VIEWER NOT included.]
2. Accounting staff = department `ACCOUNTING` with STAFF/MANAGER role, no new role? [Yes, no new role.]
3. Approval steps? [One step: Accounting MANAGER approves; reviewer only reviews/returns.]
4. Amount threshold for a 2nd approver (e.g. CEO)? [Off; no threshold in MVP.]
5. Statuses OK? [Submitted > In Review > Returned > Approved > Paid, + Cancelled.]
6. Can PAID/CANCELLED be reopened? [No.]
7. CEO / Admin visibility? [CEO read-only all; System Admin full incl. approve.]
8. Show in Admin custom-access module list as "Accounting Payments"? [Yes.]
9. Ticket number format and reset? [ACC-YYYY-NNNN, resets each January.]
10. Required documents? [Invoice or quotation required; any supporting optional; PDF/JPG/PNG; max 5 files.]
11. Who sees what? [Requester: own department's tickets; Accounting: all.] Own dept or own tickets only?
12. NetSuite? [Manual reference number field at Mark Paid; no integration.]
13. Who marks Paid? [Any Accounting staff/manager; Treasury not involved in Phase 1.]
14. Required fields: payee, amount, purpose, due date? Cost center/GL code needed? [Cost ref optional text.]
15. Currency other than PHP? [PHP only.]
16. Can Accounting share the CURRENT Excel payment-request template (columns, status names, a sample)? [Fields/statuses above are guesses until then; no import of old tickets in Phase 1.] Do old Excel tickets need importing?
17. NetSuite: what access exists (API/SuiteTalk, saved-search/CSV import, none), who owns it, and what must be sent on approval (status only, or also amount/payee/ref)? [Phase 1b, not started until answered.]
