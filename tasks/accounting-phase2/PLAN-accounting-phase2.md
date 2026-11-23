# PLAN: Accounting Phase 2 (A, B, C, F, E) - V2.953 .. V2.957

Spec: `tasks/accounting-phase2/SPEC-accounting-phase2.md`. John APPROVED 2026-11-23 ("approve, defaults"): all schema,
module keys ACCOUNTING_CASH_ADVANCE / ACCOUNTING_CALENDAR / ACCOUNTING_CONTRACTS, env `ORDESK_ACC_MAIL_ENABLED` (default 0),
OQ1-20 = SPEC defaults. Phase D BLOCKED (nothing planned). NetSuite/Treasury = Later. No commit/deploy.
Line numbers verified 2026-11-23 on the dirty working tree. Builders Grep the anchor text before each edit; every phase
shifts the lines of the shared files for the next one.

## Verified facts (pre-plan Grep)
1. Patch numbers: vault NEXT.md latest = V2.952 (zipped, not live); migrations/ latest = V2_949. V2.953-957 are free.
2. `ap_transition` (helpers/accounting_payments.php:215-273) is called only from accounting_payments.php:57.
   `ap_create` :195-211 <- page :44; `ap_resubmit` :276-290 <- :48; `ap_assign` :293-312 <- :51. Own-ticket check today
   only at :235 (APPROVE). Requester cancel = department match at :230.
3. check.php helpers already exist: `rejected(callable)` returns the exact InvalidArgumentException message
   (tasks/accounting-payment-tickets/check.php:48-51), `t()` :43, `actor()` :53, `cgi_call()` :72 (for CSRF/HTTP cases).
4. Mail: helpers/stock_request_mail.php:3-81 (config :7-21, PHPMailer send :53-74, safe error_log :76-79). Callers:
   helpers/stock_requests.php:1152 and :1275 only. No stock mail check script exists.
5. access.php: catalog `ordesk_module_catalog()` :284, ACCOUNTING_PAYMENTS entry :307 (before REPORTS :308);
   legacy rule `ACCOUNTING_PAYMENTS` :532-535, `return false;` :536; access-level override :556-560 (before admin :563);
   notification map `"ACCOUNTING" => "ACCOUNTING_PAYMENTS"` :657; `ordesk_can_access_module` :608.
6. sidebar.php: Accounting-team role branch :2692-2696 (Home only, V2.950); shared Accounting dropdown :2798-2823 gated by
   `empty($sb_has_custom_access) && ordesk_can_access_module("ACCOUNTING_PAYMENTS")`, submenu :2813-2821.
   Custom-access loop renders catalog entries itself (`$sb_has_custom_access` :263).
7. live_notifications.php: context `is_accounting` :104; module allow-list :170-174 ("ACCOUNTING" :174); revisions map
   "ACCOUNTING" :254; ACCOUNTING block :839-853.
8. Departments for contract checkboxes: users.php:315 is a page-local array -> use `SELECT DISTINCT department FROM users`
   instead (no users.php edit, matches real stored strings).
9. Uploads: `ap_store_files()` :151 (pdf/jpg/png, `ordesk_validate_uploaded_file`, 10 MB cap). 2307 reuses it -> 10 MB cap
   (stricter than SPEC's 20 MB; no new limit).

## Shared files (rebase rule)
| File | A | B | C | F | E |
|---|---|---|---|---|---|
| helpers/accounting_payments.php | x | x | | | |
| accounting_payments.php | x | x | | | |
| helpers/access.php | | | x | x | x |
| sidebar.php | | | x | x | x |
| helpers/live_notifications.php | | x | x | x | x |
| assets/accounting_payments.css | (?v) | x | x | | x |
Each later phase starts from the previous phase's LOCAL files (not live). ZIP of a later phase carries the latest copy of
a shared file, so it includes the earlier phase's edits: John must upload phases IN ORDER (or the later ZIP silently
ships the earlier code). Each ZIP is still self-contained once earlier ZIPs are live.

---

## Phase A - V2.953 hardening (no schema, no permission) - Session B1
### A1 own-ticket + cancel rules - veronica
File helpers/accounting_payments.php.
- `ap_transition` :228-236: before the `if (!$a['is_staff'])` block add: if `$action !== 'CANCEL' && (int)$t['created_by'] === $a['user_id']`
  -> throw `'You cannot process a request you submitted.'` (applies to staff + admin; replaces message at :235 for APPROVE).
- :230 replace department check with `(int)$t['created_by'] !== $a['user_id']` (creator-only cancel; message unchanged
  'Only Accounting can do this.').
- `ap_assign` :295-297: same own-ticket throw after the not-found check.
Check: php -l; scenario A1, A2.
### A2 one-time form token - veronica (helper) + karen (page)
- helper: `ap_form_token()` (issue `bin2hex(random_bytes(16))` into `$_SESSION['acc_pay_form'][token]=0`, keep last 20) and
  `ap_form_token_use($token)` (missing/used -> false; marks used and stores resulting ticket id). Key `acc_pay_form`,
  never the CSRF key (helpers/security.php:21,35).
- page accounting_payments.php:43-49: create/resubmit call `ap_form_token_use($_POST['form_token'])` first; reused token ->
  flash 'This request was already submitted.' + redirect to the stored ticket id (`?mode=view&id=`). Form :154-155 add hidden
  `form_token`. Button :176 gets `data-once`; inline `<script>` (no new JS file) disables it on submit.
- page :262 Cancel button: show only to the creator (mirror A1), so no dead button.
- `?v` bump: accounting_payments.css stays 20261123c (no CSS change).
### A3 check.php strict - dume
`tasks/accounting-payment-tickets/check.php`: every negative assert compares `rejected(...)` to the exact string.
Scenarios: (1) ACCOUNTING STAFF who created a ticket -> START_REVIEW === 'You cannot process a request you submitted.';
(2) same-dept non-creator CANCEL === 'Only Accounting can do this.', creator CANCEL -> CANCELLED;
(3) same form_token used twice via `cgi_call` -> 1 ticket row + flash 'This request was already submitted.'.
ZIP `ORDESK_V2.953_acc_hardening.zip`: helpers/accounting_payments.php, accounting_payments.php (2 files). SQL: none.
Heads-up A:
- ap_transition callers -> only page :57 -> checked.
- Accounting staff lose self-processing of own requests -> tell Accounting (by design, OQ2).
- Resubmit form shares the token -> resubmit must issue its own token per render -> covered by scenario 3 variant.
- Admin break-glass also blocked on own ticket -> a colleague must act.

## Phase B - V2.954 supplier notice + BIR 2307 - Session B1 (after A)
### B1 migration - veronica - needs John approval (schema; APPROVED)
NEW `migrations/V2_954_accounting_supplier_notice.sql`: `ALTER TABLE acc_payment_tickets ADD COLUMN supplier_email
VARCHAR(190) NULL, ADD COLUMN needs_2307 TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN disbursement_ref VARCHAR(80) NULL;`
+ `CREATE TABLE IF NOT EXISTS acc_supplier_notices` (SPEC :87-88, INDEX ticket_id). Not re-runnable (ALTER) -> import ONCE.
### B2 shared mailer - veronica
NEW `helpers/mail.php` `ordesk_smtp_send($to, $subject, $body, array $files = [])`: moves the SMTP env validation
(stock_request_mail.php:8-13,15-17 minus recipient/base URL) and send block :53-74; throws RuntimeException on failure.
stock_request_mail.php keeps its flag :5, recipient :7, base-URL check :14,18-19, body, and calls `ordesk_smtp_send`
inside its existing try/catch (error_log :78 unchanged). Test double: `$GLOBALS['ordesk_mail_double']` callable used when
set (CLI check only).
### B3 helper - veronica
helpers/accounting_payments.php: `ap_notice_ready($conn)` (SHOW COLUMNS supplier_email + table acc_supplier_notices);
`ap_clean_input` :134 adds supplier_email (FILTER_VALIDATE_EMAIL, <=190, 'Enter a valid supplier email.') + needs_2307, only
written in create/resubmit INSERT/UPDATE when ready; MARK_PAID :253-261 adds optional disbursement_ref (<=80,
'Disbursement reference is too long (max 80 characters).'); `ap_add_2307($conn,$a,$id,$upload)` (staff only, `ap_store_files`
with mainType 'BIR_2307', log FILE_ADD; triggers held notice); `ap_send_notice($conn,$a,$id)` called by the page AFTER
ap_transition returns (never inside `ap_tx` :98): no email -> no row; `ORDESK_ACC_MAIL_ENABLED`!=='1' -> no send, status text
'Not sent - email is turned off'; needs_2307 && no BIR_2307 file -> HELD '2307 missing'; else send with ONLY the
BIR_2307 file -> SENT/FAILED row. `ap_resend_notice` (staff, last row >= 10 min old else 'Please wait 10 minutes before
resending.'). `ap_notice_status($conn,$id)`.
### B4 page + CSS - karen
accounting_payments.php: create/resubmit form :154-176 add Supplier email + "BIR 2307 applicable" checkbox; Mark paid form
:239-243 add "Disbursement reference (optional)"; detail: 2307 upload (staff), "Supplier notice: Sent ... / Failed / Held - 2307
missing / Not sent (no email)" + [Resend] button (staff). POST handler :56-58 calls `ap_send_notice` after MARK_PAID;
new actions `add_2307`, `resend_notice`. Fields hidden when `!ap_notice_ready` (page works before SQL). CSS: notice row
style in assets/accounting_payments.css, bump `?v=20261124` (page :122).
### B5 notification - veronica
live_notifications.php ACCOUNTING block (:839-853): staff/admin item 'Supplier notice failed for ACC-...' from
acc_supplier_notices status='FAILED', 7-day window, LIMIT 30, guarded by `ordesk_live_table_exists`. Same module "ACCOUNTING".
### B6 check.php - dume
NEW `tasks/accounting-phase2/check_b.php` (copies Phase 1 check.php fixture/finally pattern, imports V2_949 then V2_954):
(1) PAID + email + 2307 file + flag=1 (double) -> 1 SENT row, attachments === [the 2307 file] only;
(2) no email -> PAID, 0 notice rows; invalid email === 'Enter a valid supplier email.';
(3) double throws -> status PAID, FAILED row; immediate resend === 'Please wait 10 minutes before resending.'.
ZIP `ORDESK_V2.954_acc_supplier_notice.zip`: migrations/V2_954_..., helpers/mail.php, helpers/stock_request_mail.php,
helpers/accounting_payments.php, accounting_payments.php, helpers/live_notifications.php, assets/accounting_payments.css (7).
Heads-up B:
- stock_request_mail.php -> Stock manager emails (stock_requests.php:1152, :1275) -> no check script exists; check_b
  asserts `stockreq_notify_manager_email` returns false with flag 0 and still calls the shared sender with the double.
- Mail after commit only -> PAID never rolls back -> scenario 3.
- PHP uploaded before SQL -> `ap_notice_ready` hides new fields -> Phase 1 keeps working.
- Live SMTP is the stock Gmail (OQ5) -> ship with ORDESK_ACC_MAIL_ENABLED=0.
- live_notifications.php shared bell -> guard + LIMIT.

## Phase C - V2.955 Cash Advance - Session B2
### C1 migration - veronica - needs John approval (schema; APPROVED)
NEW `migrations/V2_955_accounting_cash_advances.sql`: 4 x CREATE TABLE IF NOT EXISTS (SPEC :123-129): acc_cash_advances,
acc_cash_advance_files (+stage), acc_cash_advance_logs, acc_cash_advance_seq. Re-runnable.
### C2 access - veronica - needs John approval (permission; APPROVED)
helpers/access.php: catalog after :307 `"ACCOUNTING_CASH_ADVANCE" => ["label"=>"Cash Advances","route"=>"accounting_cash_advances.php","icon"=>"billing"]`;
legacy rule after :535 same as ACCOUNTING_PAYMENTS (OQ11); level override :556-560 extended to the new key (CEO VIEW,
Accounting MANAGE); map after :657 `"ACCOUNTING_CA" => "ACCOUNTING_CASH_ADVANCE"`.
### C3 helper - veronica
NEW helpers/accounting_cash_advances.php, prefix `ca_`, same shape as ap_ (ready/rows/exec/tx/log/next_no 'CA-YYYY-NNNN'/
guarded UPDATE). Reuse `ap_actor()`, `ap_amount()`, `ap_store_files()` (require_once accounting_payments.php; no copies).
Matrix per SPEC :107-117; own-CA block (A1 message); release <= approved ('Released amount cannot be more than the approved
amount.'), liquidation_due = released_at + 15 days; settlement note required when variance != 0 ('Add a settlement note
for the difference.'); variance in integer centavos; new CA blocked when overdue exists ('You have an overdue cash advance
(CA-....). Liquidate it first.'); `ca_aging_bucket()` computed.
### C4 page + file endpoint + CSS - karen (page/CSS), veronica (file endpoint)
NEW accounting_cash_advances.php (skeleton = accounting_payments.php, modes new/my/queue/view, chips Overdue/0-7/8-15/16-30/30+,
red 'Overdue N days' badge); NEW accounting_cash_advance_file.php (copy accounting_payment_file.php, root
private_storage/accounting_cash_advances); CSS appended to assets/accounting_payments.css (OQ12), `?v` bump on BOTH pages.
### C5 sidebar - karen - needs John approval (menu)
sidebar.php submenu :2813-2821: add "Cash Advances" link gated by `ordesk_can_access_module("ACCOUNTING_CASH_ADVANCE")`,
sb_is_page active, badge for staff (SUBMITTED + LIQ_SUBMITTED). Dropdown `open` condition :2808 adds the new page.
### C6 notifications - veronica
live_notifications.php: allow-list :174 add "ACCOUNTING_CA"; revisions :254 add acc_cash_advances; new block after :853
(guard, LIMIT 30, 7-day): staff -> SUBMITTED / LIQ_SUBMITTED; requester -> APPROVED/RELEASED (due date)/LIQ_RETURNED/CLOSED;
overdue item computed at read time (status IN RELEASED,LIQ_RETURNED AND liquidation_due < CURDATE()).
### C7 check - dume - NEW tasks/accounting-phase2/check_c.php
(1) happy path excess 500.00 -> CLOSED, settlement note, 7 log rows; (2) released 20 days ago -> overdue bucket + new CA
=== 'You have an overdue cash advance (CA-<y>-0001). Liquidate it first.'; (3) requester release === 'Only Accounting can do
this.', other dept `ca_can_view` false, access level RETAIL/VIEWER NONE, CEO VIEW.
ZIP `ORDESK_V2.955_acc_cash_advance.zip` (8): migration, helpers/access.php, helpers/accounting_cash_advances.php,
accounting_cash_advances.php, accounting_cash_advance_file.php, assets/accounting_payments.css, sidebar.php, helpers/live_notifications.php.
Heads-up C: sidebar custom-access duplicate (keep inside `empty($sb_has_custom_access)` block) + collapsed 105 / mobile /
admin banner; catalog -> users.php:316/:498 new checkbox; Accounting-team branch :2692 still shows only Home + dropdown;
separate seq table (never acc_payment_ticket_seq); payments page `?v` must bump too (shared CSS).

## Phase F - V2.956 Accounting calendar - Session B3
F1 migration `migrations/V2_956_accounting_calendar.sql` (acc_tasks, acc_task_runs UNIQUE(task_id,due_date)) - needs John approval (APPROVED).
F2 access (APPROVED): catalog `ACCOUNTING_CALENDAR` (route accounting_calendar.php); fixed boundary in access level BEFORE
admin :563 (like PERMIT_FILES :552): Accounting -> MANAGE, CEO/Admin -> VIEW, else NONE (custom grants cannot widen it);
map `"ACCOUNTING_CAL" => "ACCOUNTING_CALENDAR"`. Manager-only template edit checked in helper (raw MANAGER).
F3 helper NEW helpers/accounting_calendar.php `acal_`: `acal_generate($conn,$from,$to)` = INSERT IGNORE runs for the viewed
range (Asia/Manila; MONTHLY day>last -> last day; DAILY weekdays); Done (optional remark) / Skip ('Add a remark to skip this
task.'); template edit never touches DONE/SKIPPED runs.
F4 page NEW accounting_calendar.php (karen): checklist Today/This week/Overdue + month grid (pattern only from support
calendar markup); NEW assets/accounting_calendar.css?v=20261124 (own file so audit/support calendars are untouched).
F5 sidebar (karen, APPROVED): "Calendar" link in the Accounting submenu gated by ACCOUNTING_CALENDAR. CEO also sees the
dropdown already (payments VIEW).
F6 notifications (veronica): allow-list "ACCOUNTING_CAL", block: assignee + Accounting manager -> due today / overdue OPEN runs, LIMIT 30.
F7 check_f.php: (1) MONTHLY day 31 -> one Feb 28/29 run, 2nd generate = same count; (2) assignee Done -> run DONE, done_by,
done_at; (3) non-Accounting STAFF level NONE (even with custom grant row), staff template edit === 'Only the Accounting manager can manage tasks.'.
ZIP `ORDESK_V2.956_acc_calendar.zip` (7): migration, helpers/access.php, helpers/accounting_calendar.php, accounting_calendar.php,
assets/accounting_calendar.css, sidebar.php, helpers/live_notifications.php.
Heads-up F: fixed boundary placed before admin line -> System Admin becomes VIEW only here (SPEC "Admin read") -> confirm OK;
lazy generation on every open -> bound range to the viewed month only; sidebar checks as C.

## Phase E - V2.957 Accounting contracts - Session B4
E1 migration `migrations/V2_957_accounting_contracts.sql` (acc_contracts, acc_contract_access PK(contract_id,department),
acc_contract_files, acc_contract_logs) - needs John approval (APPROVED).
E2 access (APPROVED): catalog `ACCOUNTING_CONTRACTS`; legacy rule = Accounting team || any STAFF/MANAGER (page lists only
contracts shared with their dept; nothing else granted); level override: CEO VIEW, Accounting MANAGE, others VIEW max
(never upload/edit); map `"ACCOUNTING_CON" => "ACCOUNTING_CONTRACTS"`.
E3 helper NEW helpers/accounting_contracts.php `acon_`: `acon_can_view($conn,$c,$a)` (acc/ceo/admin, else EXISTS access row
for session dept) used by list, detail AND file endpoint; status computed Active/Expiring/Expired; logs CREATE/EDIT/
ACCESS_CHANGE/FILE_ADD/DOWNLOAD; dept list = DISTINCT users.department + 'unknown dept' warning for orphan rows.
E4 page NEW accounting_contracts.php + NEW accounting_contract_file.php (DOWNLOAD log row) + CSS appended to
accounting_payments.css (?v bump on all 3 Accounting pages using it).
E5 sidebar: "Contracts" link; for non-Accounting show only if `sb_table_exists` + one EXISTS on acc_contract_access for the
session dept (single cheap query). Outside the payments-gated dropdown is not needed (all STAFF/MANAGER pass that gate).
E6 notifications: allow-list "ACCOUNTING_CON"; Accounting only: end_date within reminder_days (OQ17), LIMIT 30.
E7 check_e.php: (1) shared with HR -> HR user can view + file endpoint check passes + DOWNLOAD log; (2) ADMIN OFFICE user,
same id / file id === 'Contract not found.' (page -> 403); remove HR from list -> HR denied immediately; (3) end in 20 days
-> 'Expiring' + Accounting bell item.
ZIP `ORDESK_V2.957_acc_contracts.zip` (8): migration, helpers/access.php, helpers/accounting_contracts.php, accounting_contracts.php,
accounting_contract_file.php, assets/accounting_payments.css, sidebar.php, helpers/live_notifications.php.
Heads-up E: IDOR on file id (endpoint must load contract via file row then acon_can_view); every STAFF/MANAGER passes the
module gate -> rows must be filtered server-side (check 2); sidebar EXISTS on every page load -> one indexed query.

## Sessions
- B1 = A + B (veronica + karen, dume) -> finish. B2 = C -> finish. B3 = F -> finish. B4 = E -> finish.
- Per finish: one `php -l` batch on changed PHP + that phase's check script once. Assets `?v=YYYYMMDD` of the build day.

## SQL import order for John (phpMyAdmin, once each, before uploading that ZIP's PHP)
1. V2.953: none. 2. V2.954: `V2_954_accounting_supplier_notice.sql` (ALTER - import ONCE only; V2_949 must already be live).
3. V2.955: `V2_955_accounting_cash_advances.sql`. 4. V2.956: `V2_956_accounting_calendar.sql`. 5. V2.957: `V2_957_accounting_contracts.sql`.
Do not resend an imported SQL in later ZIPs. Purge Varnish after every upload. V2.954 live: keep ORDESK_ACC_MAIL_ENABLED=0
until Accounting confirms the sender mailbox.

## Impact / Heads-up (umbrella)
1. helpers/access.php (C/F/E) -> 3 keys may grant too much -> each check asserts RETAIL/VIEWER NONE, CEO VIEW, custom user.
2. sidebar.php Accounting dropdown -> duplicates for custom-access users, 105px collapsed, mobile, admin banner -> per phase.
3. live_notifications.php -> one bad query breaks every bell -> table guard, LIMIT 30, date window per block.
4. stock_request_mail.php (B) -> Stock manager emails -> check_b assertion; John sends one Stock request on localhost if SMTP set.
5. accounting_payments.php live flow (A, B) -> Phase 1 check.php must stay green after each.
Also: git tree has uncommitted sidebar.php/access.php/live_notifications.php edits (V2.949-952) -> confirm live state before each ZIP.

## Later (one line why)
- Duplicate payee warning (OQ3), CSV disbursement import (OQ7), HTML mail: not asked.
- CA line items, GL coding, partial release, CA dashboard: totals first.
- Holiday shifting, BIR seed list, task evidence files: need Accounting's list.
- Contract renewal chain, email reminders, per-user access: after B's mailer is proven.
- "Accounting Home" tab strip (SPEC better idea 1): UI suggestion, not approved.
