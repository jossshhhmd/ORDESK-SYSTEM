# PLAN: Accounting Phase 1 - Payment Ticketing and Approval (V2.949)

Spec: `tasks/accounting-payment-tickets/SPEC-accounting-payment-tickets.md` (John "approve" 2026-11-23, incl. 4 tables +
module key `ACCOUNTING_PAYMENTS`; 17 OQs stay as ASSUMPTIONS). MVP only. No commit/deploy. Line numbers verified
2026-11-23 against the working tree; builders Grep the anchor text before editing (sidebar.php/access.php are dirty in git).

## Verified answers (pre-plan Grep)

1. Sidebar gate. sidebar.php is one role `if/elseif` chain (admin :1993, custom access :2046, CEO :2088,
   STOCK_CONTROL_VIEWER :2093, manager oversight :2098, billing :2155, HR :2194, SW Asia :2216, branch :2236,
   STOCK team `$sb_is_sm` :2368 (= `ordesk_is_stock_team()`, :237), creatives :2467, audit :2507, PMMD :2595,
   Admin Office/ADL :2612, everyone else `else` :2692). After the chain closes, SHARED items render for every role
   (card approver :2734, charges :2740, MIS Ticketing :2769-2790, Administrative Documents :2793 gated by
   `ordesk_can_access_module()`). So a new "Accounting" dropdown placed at :2791 (after MIS, before Admin Documents)
   and gated by `ordesk_can_access_module("ACCOUNTING_PAYMENTS")` reaches STOCK_CONTROL, Admin Office, every
   STAFF/MANAGER/TC and CEO with ONE block, no per-department edits. Access comes from
   `ordesk_legacy_can_access_module()` (helpers/access.php:437-525): today it returns false for unknown modules
   (:524), false for CEO (:444), true for ADMIN (:442) -> we add an `ACCOUNTING_PAYMENTS` rule (Task 2).
   STOCK_CONTROL_VIEWER / RETAIL get false -> no menu, page 403s, no submit. TC = MANAGER via
   `ordesk_current_role()` (:25-48) so TC requesters pass; Approve uses `ordesk_raw_role()==="MANAGER"` (:31).
   Custom-access users: sidebar :2050-2075 loops `ordesk_user_allowed_modules()` and renders catalog entries itself
   -> the shared block must add `!$sb_has_custom_access` or they get the item twice.
2. Custom-access list. There is no `admin_user_control.php`. The Custom Access checkboxes are `users.php:316-317`
   and `:498`, saved by `ordesk_save_user_module_access()` (access.php:394-406); all read `ordesk_module_catalog()`
   (access.php:277-306) and skip only `always_on`/`tc_only`. Adding ONE catalog entry (no `always_on`) makes
   "Accounting Payments" appear and be enforced by `ordesk_module_access_level()` :577-581. No users.php edit.
   Notification filter for custom users needs map entry `"ACCOUNTING" => "ACCOUNTING_PAYMENTS"` (access.php:622-639),
   otherwise `ordesk_filter_notification_snapshot_for_access()` :652 drops the events.
3. Patch number. migrations/ latest = V2_948; NEXT.md latest = V2.948 (live); V2.949 not used anywhere in the vault.
   -> Patch V2.949, migration `migrations/V2_949_accounting_payment_tickets.sql`.
4. Reuse (no duplicates): `mt_ready/mt_rows/mt_exec/mt_get/mt_log/mt_update` shape (helpers/mis_ticketing.php:54-141,
   guarded UPDATE :121-141); page skeleton + modes + CSRF + rollback unlink (mis_ticketing.php:3-12, 27, 29 `h()`,
   52-58, 77-79, 225); `require_csrf_for_post()` / `csrf_field()` (helpers/security.php:35, :21);
   `ordesk_validate_uploaded_file()` + `ORDESK_UPLOAD_MAX_BYTES` 10 MB (helpers/upload.php:133, :10-11);
   private storage dir pattern `stockreim_store_receipt()` (helpers/stock_reimbursements.php:177-189, root
   `private_storage/` already has `.htaccess`); gated download (system_support_file.php:10, 27, 39-55);
   live feed `ordesk_live_table_exists/ordesk_live_rows/ordesk_live_add/ordesk_live_context`
   (helpers/live_notifications.php:21, 47, 119, 80-108), module allow-list `ordesk_live_normalize_modules` :169-182,
   poll revisions `ordesk_live_module_revisions` :232+; access `ordesk_is_staff_department` (access.php:155),
   `ordesk_is_stock_team` :192, `ordesk_is_admin` :137, `ordesk_is_ceo` :143, `ordesk_forbidden` :699.
5. Assets: `?v=YYYYMMDD` (mis_ticketing.php:116-123, 407) -> `?v=20261123`; overwrite same filename on later patches.
   DESIGN.md: workflow detail anatomy :236-250, file UX :264-276, a11y :280-290, ORDESK rules :293-302
   (English only, read-only users see no enabled actions, explain disabled buttons), anti-patterns :320-332,
   DoD :336-347 (desktop/collapsed/tablet/mobile). Breakpoint: use existing 760px (:313), not the spec's 720px.
   Vault rules: inline panels only (no drawers/overlays), real buttons (no link toggles), context header + back link
   + empty/loading/error states.

## Tasks (in order)

### T1 Migration SQL - veronica - needs John approval (schema; approved 2026-11-23)
File: NEW `migrations/V2_949_accounting_payment_tickets.sql`.
Change: 4 x `CREATE TABLE IF NOT EXISTS ... ENGINE=InnoDB DEFAULT CHARSET=utf8mb4` exactly as SPEC "Data model"
(lines 110-125): `acc_payment_tickets`, `acc_payment_ticket_files`, `acc_payment_ticket_logs` (shape of
migrations/V2_858_mis_ticketing.sql:30-45), `acc_payment_ticket_seq` (year PK, last_no). No ALTER, no
information_schema, no DROP, no seed data.
Check: file imports twice in local phpMyAdmin/mysql without error; `SHOW TABLES LIKE 'acc_payment%'` = 4.

### T2 Access wiring - veronica - needs John approval (permission; key approved 2026-11-23)
File: `helpers/access.php`.
- After :235 (ADL helper) add `ordesk_is_accounting_team()` = `ordesk_is_staff_department(["ACCOUNTING"])`.
  Existing team helpers untouched.
- Catalog :277-306: add `"ACCOUNTING_PAYMENTS" => ["label" => "Accounting Payments", "route" =>
  "accounting_payments.php", "icon" => "billing"]` (before `REPORTS`, no `always_on`).
- `ordesk_legacy_can_access_module()` before `return false;` :524: `if ($module === "ACCOUNTING_PAYMENTS") return
  ordesk_is_stock_team() || in_array($role, ["STAFF","MANAGER"], true);` (CEO already false at :444).
- `ordesk_module_access_level()` before :545 (admin line): `ACCOUNTING_PAYMENTS` + own user -> CEO = "VIEW";
  Accounting team = "MANAGE" (keeps queue under Custom Access, same idea as CARD_TICKETING :573).
- Map :622-639: add `"ACCOUNTING" => "ACCOUNTING_PAYMENTS",`.
Check: `php -l`; check.php scenario 3 asserts access levels for STOCK_CONTROL / STOCK_CONTROL_VIEWER / CEO / RETAIL.

### T3 Domain helper - veronica
File: NEW `helpers/accounting_payments.php` (copy mis_ticketing.php helper shape, prefix `ap_`).
Functions: `ap_ready($conn)` (4 tables via SHOW TABLES, like mt_ready :54), `ap_actor()` (user_id, email, name,
role=current, raw_role, department, is_acc, is_acc_manager = raw MANAGER + ACCOUNTING, is_admin, is_ceo,
can_request = access level MANAGE and not CEO), `ap_get`, `ap_can_view($t,$actor)` (acc/admin/ceo all; else
department match), `ap_next_no($conn)` (seq upsert `LAST_INSERT_ID(last_no+1)` -> `ACC-YYYY-NNNN`),
`ap_store_files($files, $required)` (max 5, pdf/jpg/jpeg/png whitelist + `ordesk_validate_uploaded_file`, random
name, `private_storage/accounting_payments/YYYY/MM/`), `ap_create`, `ap_transition($conn,$actor,$id,$action,
$remarks,$extra)` (single matrix: action -> allowed from-statuses + who; guarded `UPDATE ... WHERE id=? AND
status=?`, affected_rows=1 else "already changed"; log row in same transaction; RETURN needs remarks; APPROVE needs
is_acc_manager or admin and created_by != actor; MARK_PAID needs netsuite_ref + paid_at; requester CANCEL only own
dept + SUBMITTED/RETURNED), `ap_resubmit` (edit fields + add files, RETURNED -> SUBMITTED), `ap_assign`, `ap_remark`,
`ap_list($conn,$actor,$filters)` (non-acc forced to own department), `ap_files`, `ap_logs`, `ap_summary`.
Amount: validate string with regex, `> 0` and `<= 999999999999.99`, bind as string (DECIMAL, never float).
DB failure after upload -> unlink saved files; generic message to user, `error_log` detail.
Check: `php -l`; check.php scenarios 1-3.

### Checkpoint A (after T1-T3): `php -l` + check.php green before any UI.

### T4 Page - karen (UI) with veronica's helper - `accounting_payments.php` NEW
Skeleton copied from mis_ticketing.php:3-12, 27, 29, 52-58, 116-123, 201, 407. `ordesk_require_module_access(
"ACCOUNTING_PAYMENTS")`; POST requires MANAGE level + CSRF. Modes: `new` (requesters), `my` (own dept),
`queue` (acc/admin/ceo), `view&id=` (ap_can_view else `ordesk_forbidden()`), `resubmit&id=`. Default mode: acc/admin/ceo
-> queue, else my. Not-ready state: "Accounting tables are not installed yet." Context header + "Back to queue"/"Back
to my requests" link; stat chips; filters (status/department/handler/search); empty state "No payment requests match
these filters."; detail = facts card + files card (Open via file endpoint) + action panel + history timeline, inline
panels only. Buttons are real `<button>`; Approve primary, Return secondary-danger; CEO and requesters see no
Accounting actions; disabled Approve on own ticket shows "You cannot approve a request you submitted." Accepted
formats + "Max 5 files, 10 MB each" next to the file input. All output via `h()`. English only.
Check: `php -l`; manual localhost walk by John (no browser run by agents).

### T5 File endpoint - veronica - NEW `accounting_payment_file.php`
Copy system_support_file.php:1-55: login, load file row -> ticket -> `ap_can_view` (else 403 via `ordesk_forbidden`),
realpath must stay inside `realpath(private_storage/accounting_payments)`, nosniff, sanitized Content-Disposition,
inline only for pdf/jpg/png. Missing -> `ordesk_not_found()`.
Check: `php -l`; check.php scenario 3 covers `ap_can_view` cross-department deny.

### T6 Sidebar - karen - needs John approval (menu visibility = permission surface)
File: `sidebar.php`, insert after :2790 (end of MIS Ticketing block), before :2792 comment.
Gate: `!$sb_has_custom_access && function_exists("ordesk_can_access_module") && ordesk_can_access_module(
"ACCOUNTING_PAYMENTS")`. `<details class="side-dropdown">` "Accounting" (copy :2778-2789) with links: "New Payment
Request" (`?mode=new`, hidden for CEO), "My Payment Requests" (`?mode=my`, hidden for CEO), "Payment Queue"
(`?mode=queue`, acc/admin/CEO). Badge for acc/admin = COUNT SUBMITTED via `sb_table_exists` + `sb_count_prepared`
(as :2773-2775). Custom-access users get the catalog link from :2050 loop (lands on default mode).
Check: `php -l`; John checks collapsed (105px) + mobile + Admin Access acting mode.

### T7 Notifications - veronica
File: `helpers/live_notifications.php`.
- `ordesk_live_context()` :80-108: add `"is_accounting" => function_exists("ordesk_is_accounting_team") ?
  ordesk_is_accounting_team() : false`.
- After MIS block :828-835 add ACCOUNTING block guarded by `ordesk_live_table_exists($conn,"acc_payment_tickets")`,
  LIMIT 30, 7-day window: acc/admin -> SUBMITTED (actionable "Review Request"); raw MANAGER in ACCOUNTING ->
  IN_REVIEW ("Approval needed"); requester dept -> RETURNED/APPROVED/PAID/CANCELLED (not actionable). Module "ACCOUNTING".
- `ordesk_live_normalize_modules` :170-174 add "ACCOUNTING"; `ordesk_live_module_revisions` map (:233+) add
  `"ACCOUNTING" => ["acc_payment_tickets" => ["id","status","updated_at","department","handler_id"]]`.
Check: `php -l`; check.php asserts the snapshot contains the SUBMITTED event for an Accounting actor (scenario 1).

### T8 CSS - karen - NEW `assets/accounting_payments.css?v=20261123`
Only page-specific layout (stat chips, detail 2-column grid, timeline, <=760px stacked cards). Buttons/forms/tables
come from `ordesk-ui.css`; no new palette. No JS file in MVP (forms are plain POST).
Check: no horizontal overflow at 760/480 (John, localhost).

### Checkpoint B: one `php -l` batch on all changed PHP + one check.php run.

## Impact / Heads-up (max 5)
1. sidebar.php shared block -> custom-access duplicate item, CEO sees requester links, collapsed 105px label
   overflow -> gate `!$sb_has_custom_access`, hide New/My for CEO, long label rule DESIGN.md:393 -> check per item.
2. access.php legacy rule -> every STAFF/MANAGER of every department gains a menu item (intended, OQ1); RETAIL,
   STOCK_CONTROL_VIEWER, SW Asia must not -> check.php asserts NONE for viewer/RETAIL.
3. access.php catalog -> users.php:316-317/:498 Custom Access lists a new checkbox; existing custom users get NONE
   until System Admin ticks it (Accounting team keeps MANAGE via T2 override) -> check.
4. live_notifications.php shared feed -> a failing query breaks every bell -> table guard + LIMIT 30 + 7-day window,
   prepared statements only -> check.
5. `ordesk_is_accounting_team()` beside existing team helpers -> wrapped in `function_exists`, no change to other
   helpers -> check `php -l` + grep no name clash.

## Check script (dume) - `tasks/accounting-payment-tickets/check.php`, CLI only
Creates fixture DB `ordesk_chk_acc_<random>`, imports T1 SQL, sets `$_SESSION` per actor, calls helper directly
(no HTTP, no browser, no screenshots, temp files in sys temp dir), `DROP DATABASE` + delete temp files in
`finally`. Must not touch the real DB or any user's settings. Scenarios = SPEC acceptance 1-3:
1. STOCK_CONTROL creates PHP 12,500 + invoice.pdf -> `ACC-<year>-0001` SUBMITTED; acc staff assign + start review;
   acc MANAGER approve; staff mark paid with ref -> PAID, 5 log rows; notification event present.
2. Return without remark rejected; return with "Missing quotation" -> RETURNED; resubmit + 2nd file -> SUBMITTED,
   2 files, logs include RETURN + RESUBMIT; stale guarded update (wrong from-status) changes 0 rows.
3. Other-dept `ap_can_view` false; acc STAFF approve rejected; manager approving own ticket rejected; `.php`/`.exe`
   rejected; access levels: STOCK_CONTROL_VIEWER/RETAIL NONE, CEO VIEW, ACCOUNTING STAFF MANAGE. CSRF: assert
   `require_csrf_for_post` rejects a POST with no token (call in a subprocess or check its token compare helper).

## John runs manually
1. Before uploading files: import `migrations/V2_949_accounting_payment_tickets.sql` in phpMyAdmin (live user has
   no information_schema; page shows "not installed yet" until done). Do not resend in later ZIPs.
2. Make sure Accounting staff accounts have department `ACCOUNTING` and role STAFF/MANAGER (users.php).
3. Purge CloudPanel Varnish after upload.

## ZIP (only on "go patch"): one `.zip` on Desktop, built with .NET ZipFile (forward-slash paths)
`ORDESK_V2.949_accounting_payment_tickets.zip`: migrations/V2_949_accounting_payment_tickets.sql,
helpers/access.php, helpers/accounting_payments.php, helpers/live_notifications.php, accounting_payments.php,
accounting_payment_file.php, sidebar.php, assets/accounting_payments.css. Not included: tasks/ check.php.
WARNING: sidebar.php (plus permit_files.php, helpers/branch_*.php, assets/branch_*) already carry uncommitted
changes in git -> confirm with John that those pending edits are live/OK before shipping sidebar.php.

## Later (one line why)
- JS (file count/preview): plain POST + server validation covers MVP.
- Duplicate payee+amount warning, amount lock after approval, "Needs my action" tab, overdue badge, print CSS: suggestions, not asked.
- Dashboard / Download Report, email, bulk, Excel import, NetSuite push, 2nd approver: SPEC "Later".

## Approvals (John, 2026-11-23)
- Schema (4 tables), ACCOUNTING_PAYMENTS key, and sidebar.php edit (T6) all APPROVED. Defaults/OQ1-17 stay assumptions.
