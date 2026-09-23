# ORDESK SYSTEM — ARCHITECTURE.md

> **Document role:** Technical architecture source of truth for future ORDESK development.
> **Reviewed against:** `ORDESK SYSTEM.zip` codebase on 2026-09-22.
> **Stack observed:** PHP 8.2+, MySQL/MariaDB, MySQLi, HTML/CSS/JavaScript, Apache/XAMPP-compatible deployment.

## 1. Purpose

ORDESK is an internal operations, request, dispatch, monitoring, approval, inventory, audit, and support system. The application is intentionally a server-rendered PHP/MySQL system. Future development must extend the existing architecture instead of creating isolated mini-apps, duplicate authentication, duplicate CSS systems, or parallel database models.

These five root documents work together:

1. `RULES.md` — mandatory implementation and change-control rules.
2. `PRD.md` — product scope, users, capabilities, and workflow requirements.
3. `ARCHITECTURE.md` — application structure and technical boundaries.
4. `SCHEMA.md` — database domains, tables, relationships, and workflow status rules.
5. `DESIGN.md` — UI/UX design system and responsive behavior.

If a future change intentionally changes an architecture, workflow, schema, or design rule, the applicable Markdown file must be updated in the same patch.

---

## 2. Current Architectural Style

ORDESK is a **modular monolith**:

- Each major workspace is primarily exposed by a PHP page/controller such as `jobs_ticketing.php`, `pouch_delivery.php`, or `stock_requests.php`.
- Shared business logic and cross-cutting services live under `helpers/`.
- Database access uses MySQLi.
- Pages are server-rendered; JavaScript adds dynamic interactions, previews, live notifications, modal behavior, and lightweight client-side UX.
- Shared navigation is centralized in `sidebar.php`.
- Shared visual normalization is centralized in `assets/ordesk-ui.css`.
- Security and access are centralized through `helpers/bootstrap.php`, `helpers/security.php`, and `helpers/access.php`.
- Several modules use defensive runtime schema initialization (`CREATE TABLE IF NOT EXISTS` plus additive `ALTER TABLE`) so deployed databases can be upgraded without replacing all data.

This architecture should remain the default until a deliberate migration plan is approved.

---

## 3. High-Level Request Lifecycle

```text
Browser Request
   |
   v
PHP entry page
   |
   +--> helpers/bootstrap.php
   |      - Asia/Manila timezone
   |      - runtime/error mode
   |      - security headers
   |      - safe session configuration
   |
   +--> config/database.php
   |      - environment-based DB connection
   |      - utf8mb4
   |      - MySQL +08:00 timezone
   |      - session registry hook
   |
   +--> helpers/security.php
   |      - CSRF
   |      - login rate limiting
   |      - security event logging
   |
   +--> helpers/access.php
   |      - login requirement
   |      - role/department/branch normalization
   |      - legacy module access
   |      - custom VIEW/MANAGE permissions
   |
   +--> module helper(s)
   |      - schema ensure
   |      - domain validation
   |      - status transition/business logic
   |      - audit/history log
   |
   +--> module PHP rendering
   |      - sidebar.php
   |      - forms/tables/cards/modals
   |      - assets/ordesk-ui.css
   |
   +--> MySQL + protected file storage + notification/Telegram services
```

---

## 4. Repository Structure

### 4.1 Core platform files

| Path | Responsibility |
|---|---|
| `config/database.php` | MySQL connection, utf8mb4, DB timezone, session registration. |
| `helpers/bootstrap.php` | Environment helpers, production/local behavior, security headers, session cookie configuration, Asia/Manila timezone. |
| `helpers/security.php` | CSRF, client IP handling, login throttling/rate limiting, security events. |
| `helpers/access.php` | Central authorization, branch normalization, module catalog, VIEW/MANAGE custom permissions, 403/404 helpers. |
| `helpers/upload.php` | File extension/MIME validation, 10 MB platform hard limit, dangerous file blocking, upload-folder `.htaccess`. |
| `sidebar.php` | Role/department-aware navigation, badges, notification counts, workspace links. |
| `assets/ordesk-ui.css` | Shared page/card/table/form/button/status presentation layer. |
| `assets/ordesk-live-notifications.*` | Live notification UI behavior. |
| `login.php` / `logout.php` | Authentication lifecycle. |
| `profile.php` | User profile functionality. |
| `notifications.php` / `live_notifications.php` | Notification center and notification feed. |

### 4.2 Main business workspaces

| Domain | Primary files | Shared helpers |
|---|---|---|
| Jobs / Quotations / BackJobs | `jobs_ticketing.php` | `helpers/goldsmith.php`, `helpers/live_notifications.php` |
| Goldsmith processing | `goldsmith_accomplishments.php` | `helpers/goldsmith.php` |
| Pouch Delivery / PMMD | `pouch_delivery.php` | `helpers/pouch_contents.php`, `helpers/pmmd_delivery.php`, `helpers/telegram_pmmd.php` |
| Stock Requests / Inventory | `stock_requests.php` | `helpers/stock_requests.php`, `helpers/barcode_requests.php` |
| Stock Reimbursements | `stock_reimbursements.php` | `helpers/stock_reimbursements.php` |
| Display Assets | `display_assets.php` | module-local schema/logging |
| Billing Requests / BSR | `billing_ticketing.php`, `bsr_ticketing.php` | module-local helpers/history |
| Booklet | `booklet_ticketing.php` | module-local tables/history |
| Card Approval | `card_ticketing.php` | `billing_card_tickets`, `billing_card_ticket_comments`, `billing_card_ticket_logs`, `helpers/live_notifications.php` |
| HR Requests | `hr_ticketing.php` | module-local history |
| HR Inventory | `hr_inventory_request.php` | department inventory tables |
| Creatives / Marketing | `creatives.php` | `helpers/creative_materials.php` |
| Audit findings | `audit.php`, `audit_import.php` | audit helpers |
| Charges dashboard/monitoring | `audit_dashboard.php`, `charges_monitoring.php` | `helpers/charges_monitoring.php` |
| Adjustment reporting | `adjustment_report.php`, `audit_adjustments.php` | `helpers/adjustment_report.php` |
| Admin Office Supplies | `admin_supplies.php` | `helpers/admin_supplies.php` |
| Secure Storage | `secure_storage.php`, `secure_file.php` | upload/access logging |
| System Support / Feedback | `system_support.php` | `helpers/system_support.php` |
| System Admin | `admin_*`, `users.php` | `helpers/admin_control.php`, `helpers/admin_user_control.php` |
| Reports | `reports.php` | domain helpers/datasets |
| Telegram integrations | `telegram_*` endpoints | `helpers/telegram_adl.php`, `helpers/telegram_manager.php`, `helpers/telegram_pmmd.php` |

### 4.3 Runtime and protected data directories

| Directory | Rule |
|---|---|
| `uploads/` | Runtime attachments. Must remain executable-code blocked. Do not commit uploaded content. |
| `private_storage/` | Private files; must not be directly browsable. Serve through controlled PHP endpoints. |
| `storage/` | Runtime module storage such as System Support attachments. Do not commit user data. |
| `deployment_exports/` | Generated deployment archives/DB exports. Runtime export artifacts are not source code. |
| `_codex_backups/` | Local patch backups only; not part of production application logic. |

---

## 5. Authentication and Authorization Architecture

### 5.1 Identity model

The canonical account record is `users`. Important identity dimensions are:

- `role`
- `department`
- `branch`
- `sc_tag`
- `status`

Observed roles include `ADMIN`, `RETAIL`, `STOCK_CONTROL`, `STOCK_CONTROL_VIEWER`, `STAFF`, `MANAGER`, and `CEO`. Department-aware access is used for Billing, Audit, HR, Admin Office, ADL, PMMD, MIS, Creatives/Marketing, and Stock Management/Stock Control.

### 5.2 Authorization layers

Authorization must use `helpers/access.php` rather than page-specific ad-hoc role checks whenever a module is represented in the module catalog.

The access model is:

```text
System Admin                -> MANAGE
Always-on module rule       -> VIEW/MANAGE according to central logic
Custom user permissions     -> NONE | VIEW | MANAGE
Legacy role/department rule -> MANAGE when no custom permission row overrides it
Otherwise                   -> NONE
```

Key functions:

- `ordesk_require_login()`
- `ordesk_require_module_access($module)`
- `ordesk_require_module_manage_on_post($module)`
- `ordesk_can_access_module($module)`
- `ordesk_can_manage_module($module)`
- `ordesk_module_access_level($module)`

`SYSTEM_SUPPORT` is visible to every authenticated user; System Admin and MIS support staff receive support-operator management actions. `CHARGES_DASHBOARD` is shared read-only for ADL, HR, MIS, and Billing, while Audit/System Admin retain management capability.

### 5.3 Module registry

Current central module keys include:

`INVENTORY`, `POUCH_DELIVERY`, `DISPLAY_ASSETS`, `ADMIN_SUPPLIES`, `STOCK_REQUESTS`, `HR_REQUESTS`, `HR_INVENTORY`, `JOBS_TICKETING`, `GOLDSMITH_ACCOMPLISHMENTS`, `CREATIVES`, `AUDIT`, `CHARGES_DASHBOARD`, `CHARGES_MONITORING`, `ADJUSTMENT_REPORT`, `BILLING`, `CARD_TICKETING`, `SECURE_STORAGE`, `REPORTS`, `USER_CONTROL`, `SYSTEM_SUPPORT`.

**Architecture rule:** when adding a new assignable module, register it in `ordesk_module_catalog()` and add central legacy/default access behavior. Do not make System Admin maintain access through hard-coded scattered page logic.

---

## 6. Security Architecture

### 6.1 Session and HTTP security

`helpers/bootstrap.php` is the platform bootstrap and should remain the single place for global runtime security defaults:

- session name `ORDESKSESSID`
- HttpOnly cookie
- SameSite=Lax
- Secure cookie on HTTPS/forced production mode
- strict session mode
- security headers (`nosniff`, `SAMEORIGIN`, referrer policy, permissions policy)
- HSTS on HTTPS production
- CSP currently deployed as **Report-Only** in production
- PHP error display disabled on production
- Asia/Manila application timezone

### 6.2 CSRF

All state-changing POST operations must use:

- `csrf_field()` in the form
- `require_csrf_for_post()` or equivalent centralized verification before processing

GET must remain read-only.

### 6.3 Authentication protection

`helpers/security.php` contains login-rate-limiting infrastructure (`login_attempts`) and security-event logging (`ordesk_security_events`). Password verification uses PHP password hashing APIs. Successful login regenerates the session ID.

### 6.4 File upload security

Use `helpers/upload.php`. It currently enforces:

- default platform hard limit: **10 MB**
- extension allowlist: images, PDF, Word, Excel
- MIME/content matching
- image validity checks
- PDF header validation
- DOCX/XLSX ZIP structure validation when available
- dangerous extension and MIME blocking
- per-directory `.htaccess` execution protection

A module may intentionally set a lower business limit (for example 5 MB), but must never bypass the common validation layer.

---

## 7. Data Architecture

### 7.1 Database

- MySQL/MariaDB via MySQLi.
- Character set: `utf8mb4`.
- Application timezone: `Asia/Manila`.
- MySQL session timezone: `+08:00`.
- Monetary values use `DECIMAL`, not floating point.
- Operational tables generally include `created_at` and `updated_at`.
- Workflow tables generally have a separate append-only history/log table.

### 7.2 Runtime schema evolution

ORDESK currently uses a mixed model:

1. A deployment SQL export can bootstrap a database.
2. Modules defensively call `CREATE TABLE IF NOT EXISTS`.
3. New columns are often introduced with `SHOW COLUMNS` + additive `ALTER TABLE`.
4. Data normalization/backfill updates may run after schema ensure.

This pattern is acceptable for the current monolith, but future patches must obey these constraints:

- schema changes are additive unless a migration explicitly handles existing data;
- never silently drop a column/table or rewrite historical records;
- add indexes for new high-frequency filters/joins;
- use stable keys and dedupe keys for idempotent operations;
- preserve workflow history;
- update `SCHEMA.md` with every intentional schema change.

### 7.3 Transaction boundaries

Use a database transaction when one business action updates multiple dependent records, for example:

- parent status + items + audit log;
- inventory reservation + movement + request status;
- pouch linkage + stock/barcode status synchronization;
- approval + payment verification + job workflow transition.

A user-visible success message must not be emitted until the transaction commits.

---

## 8. Workflow Architecture

### 8.1 Jobs family

`job_tickets` is the central record for `JOB`, `QUOTATION`, and `BACKJOB`. The same domain also uses:

- `job_ticket_logs`
- `job_payment_updates`
- `job_billing_approval_actions`
- `goldsmith_accomplishments`
- `job_goldsmith_transfers`
- `job_goldsmith_support_sessions`

Quotation conversion must preserve both records and cross-links; a quotation is not overwritten into a job.

Goldsmith routing is normalized centrally. Observed processing targets include OFAR, OMOA, OBIC/Outsource, OFJI/Stock Control, and SWASIA. OGAL-originating Goldsmith work routes to OFJI/Stock Control rather than OGAL owning the processing action.

### 8.2 Pouch Delivery

Core tables:

- `pouches`
- `pouch_items`
- `pouch_receipts`
- `pouch_dispatch_items`
- `pouch_item_save_batches`

The courier-aware status flow includes `FOR_PMMD_PICKUP`, `IN_TRANSIT`, `HANDED_OVER`, with a 72-hour transit timer beginning at `IN_TRANSIT`. Final destination receipt closes the delivery. New receive actions use Receiver Name + Receiver ID Number; legacy signature columns remain for historical compatibility.

Pouch item linkage is also used by stock and barcode requests, so pouch changes must be checked against those modules.

### 8.3 Stock Requests and Inventory

`stock_requests` is the request header; `stock_request_items` contains lines; `stock_request_logs` is the audit trail. Inventory truth is in `stock_inventory`; every stock change should be explainable through `stock_inventory_movements`. Manual corrections are separately auditable in `stock_inventory_adjustments`.

A request may link to a pouch using `pouch_id`/`pouch_code`. Request quantity is a historical fact and must not be silently replaced by the fulfilled quantity.

### 8.4 Stock Reimbursements

The approval chain is Stock user → Manager → Admin Office. Correction/decline actions require traceable status/history. Items and receipt metadata are subordinate to the reimbursement header.

### 8.5 Admin Office Supplies

Supply requests have request header/items plus movement and item-change tables. Approval and release must preserve quantities requested, approved, reserved, released, and received as separate fields.

### 8.6 System Support

All authenticated users can create requests/feedback. System Admin and MIS operate the support queue. Requests, messages, attachments, history, ratings, feedback conversion, and notification events are stored separately for traceability.

---

## 9. Notification Architecture

ORDESK uses multiple notification layers:

- sidebar badge counts;
- `notifications.php` notification center;
- live notification feed and client JS/CSS;
- persistent read-state tracking in `ordesk_notification_reads`;
- module-specific events/status-derived alerts;
- Telegram integrations for approved external notification/action flows.

**Rule:** a new notification must have a deterministic event identity or stable source condition so it does not continuously reappear after being read. It must respect module access and branch/department scope.

---

## 10. Integration Architecture

Telegram integrations are separated by responsibility:

- PMMD courier link/webhook flow
- ADL link/webhook/review flow
- Manager approval link/webhook flow

Secrets/tokens belong in environment variables or hosting configuration, never source control. External callbacks must validate their configured secrets and map every external action back to an authenticated/authorized internal business action.

---

## 11. Reporting Architecture

`reports.php` is a multi-domain reporting surface. Reports must query operational source tables without changing operational state. Management grouping may differ from stored source values (example: SW Asia may roll into OMOA for specified management totals), but original source records must remain unchanged and visible where required.

New report metrics must define:

- source table(s);
- exact status/date field used;
- branch/grouping rule;
- whether archived/cancelled records are included;
- timezone/date range semantics;
- export parity with on-screen totals.

---

## 12. Deployment Architecture

Production assumptions already documented in `DEPLOYMENT_GUIDE.md`:

- PHP 8.2+
- MySQL/MariaDB
- Apache `.htaccess`
- HTTPS
- writable runtime upload/storage directories
- secrets provided through environment variables

`ORDESK_ENV=production` and secure cookies must be enabled on live hosting. Runtime uploads, DB exports, `.env` values, and backups are intentionally excluded from Git.

Before every live deployment:

1. create DB backup;
2. review schema changes;
3. run PHP syntax checks on changed PHP files;
4. run `system_check.php` as System Admin;
5. test affected role/branch workflows;
6. test mobile/responsive layout for affected pages;
7. verify notification scoping;
8. verify uploads/private-file access if touched;
9. deploy code without local-only paths or credentials.

---

## 13. Architecture Rules for New Modules

A new module should follow this pattern:

```text
<module>.php
  -> require bootstrap/database/security/access
  -> ordesk_require_module_access("MODULE_KEY")
  -> ordesk_require_module_manage_on_post("MODULE_KEY")
  -> require_csrf_for_post()
  -> helpers/<module>.php
       - ensure schema
       - validation
       - state transitions
       - queries
       - logging
  -> render using sidebar + shared ORDESK UI tokens
```

Minimum tables for a workflow module:

- parent/header table;
- item/detail table when one-to-many data exists;
- append-only history/log table;
- optional attachment table if multiple files are allowed.

Do not store a changing workflow history only in one `remarks` field.

---

## 14. Dependency/Change Impact Checklist

When editing these core files, regression scope is system-wide:

| File | Required regression check |
|---|---|
| `helpers/bootstrap.php` | all pages, login, sessions, production headers |
| `config/database.php` | all DB-backed pages |
| `helpers/security.php` | login and every POST form |
| `helpers/access.php` | all roles, custom access, notifications |
| `helpers/upload.php` | every attachment module |
| `sidebar.php` | all workspaces, badges, mobile navigation |
| `assets/ordesk-ui.css` | all pages and responsive breakpoints |
| `jobs_ticketing.php` | Branch + Stock + Billing + Audit + Goldsmith + Reports |
| `pouch_delivery.php` | Branch + Stock + PMMD + linked Stock/Barcode requests + Reports |
| `helpers/stock_requests.php` | stock requests, inventory, pouches, reports |

For a domain-specific change, test both the **actor who performs the action** and the **recipient who should see the result/notification**.

---

## 15. Architectural Definition of Done

A future patch is architecturally complete only when:

- it uses central auth/access/security helpers;
- it preserves existing data and workflow history;
- it has no hard-coded localhost/live secrets;
- it keeps module permissions and read-only behavior intact;
- it uses a transaction for multi-record business actions where needed;
- new schema is additive and documented;
- status changes are logged;
- notifications are scoped and non-duplicating;
- UI uses shared design rules;
- affected reports remain reconcilable with source data;
- the five guide documents are updated when the change alters their contracts.


## 16. Card Approval Architecture (Patch V2 403, revised V2 404)

New Card Approval requests use a three-party workflow:

`Branch submission -> ADL decision -> Branch/Billing visibility`, while Billing has visibility from the moment of submission and may add shared comments at any stage.

- Branch identity comes from the authenticated session and is never trusted from form input.
- Submission date/time comes from the PHP/MySQL server in `Asia/Manila`; `created_at` is the source of truth.
- New Card Approval payment modes are normalized to `BANK TRANSFER`, `CASH`, or `OTHER`; custom text for `OTHER` is stored separately in `mode_of_payment_other`.
- Every new Card Approval submission requires a validated attachment. The server rejects a create request with no attachment even if client-side validation is bypassed.
- ADL (`STAFF`/`MANAGER`, department `ADL`) is the only normal role allowed to approve or decline new `ADL_APPROVAL` records.
- Billing and System Admin may view all records and create Billing comments. Billing cannot change the ADL decision on new records.
- Legacy records keep `approval_flow='LEGACY_BILLING'` and retain their historical first/final Billing approval controls so existing unfinished records are not stranded.
- `billing_card_ticket_comments` is append-only discussion history for Billing comments visible to Branch, ADL, and Billing.
- `billing_card_ticket_logs` remains the audit trail for submission, comments, decisions, and legacy transitions.
- Live notifications must route new submissions to ADL and Billing, ADL decisions to Branch and Billing, and Billing comments to Branch and ADL. For Billing, the new-submission event is actionable while the record is `PENDING_ADL_APPROVAL`; this feeds both the notification bell and the live `Card Approvals` module badge. Notification read-state and workflow queue-state remain separate: reading the alert does not clear the pending sidebar count.

## Card Approval amount calculation — V2 406

For all new `ADL_APPROVAL` submissions, the Branch enters the **Original Price / Amount** and **Discount Percentage**. The UI calculates the discount and final amount live for usability, but PHP recomputes the values server-side before insert.

- `original_amount` stores the pre-discount price.
- `discount_percentage` stores the submitted 0-100 percentage.
- `discount_amount` stores the server-calculated monetary discount rounded to two decimals.
- Existing `amount` stores the **final amount after discount** to preserve compatibility with current summary/report queries.
- Never trust a posted final amount from the browser. ADL and Billing must see the server-calculated final amount on monitoring and details views.
- Pre-V2 406 rows with `original_amount IS NULL` remain historical and are not retroactively recalculated.

## Card Approval page separation — V2 405

The Card Approval module now separates monitoring from focused review:

- `card_ticketing.php` — module bootstrap/actions, Branch submission, role tabs, summary/report/history views, and list-only ADL/Billing monitoring.
- `card_ticket_view.php` — dedicated focused ticket review page. It reuses the Card Approval access/query/action layer from `card_ticketing.php` in view-only include mode, then renders the ticket details UI.
- `assets/card_ticketing.css` — shared styling for both Card Approval pages.

This keeps workflow/business logic centralized while allowing the monitoring and details experiences to have independent layouts.
