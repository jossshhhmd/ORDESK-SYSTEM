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
| Sales Payment Approval | `card_ticketing.php`, `card_ticket_view.php`, `helpers/card_approvals.php` | `billing_card_tickets`, `billing_card_ticket_payments`, `billing_card_approval_approvers`, `billing_card_ticket_comments`, `billing_card_ticket_logs`, `helpers/live_notifications.php` |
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


## 16. Sales Payment Approval Architecture (Patch V2 405)

Patch V2 405 supersedes the V2 403/V2 404 new-request workflow while preserving those records as legacy-compatible history. New Sales Payment Approval requests use a payment-component architecture:

`Branch submission -> one or more payment components -> assigned approver group(s) -> overall Sales Payment Approval status`, while Billing has visibility from submission onward and may add shared comments.

- `card_ticketing.php` is the list/monitoring and Branch submission surface. It no longer uses a split list-and-detail pane.
- `card_ticket_view.php` is the dedicated details/action page opened when a ticket is selected.
- `helpers/card_approvals.php` owns Sales Payment Approval schema upgrades, routing helpers, permission checks, amount helpers, overall-status recalculation, and legacy detection.
- Branch identity comes from the authenticated session and is never trusted from posted form data. Submission time is server generated in `Asia/Manila`; `created_at` is the audit source of truth.
- Amount computation is server authoritative: `discount_amount = original_amount * discount_percentage / 100`; `final_amount = original_amount - discount_amount`. Payment component totals must equal `final_amount` within centavo precision.
- Payment Type may be `SINGLE` or `SPLIT`. Components use normalized methods `CASH`, `CARD`, `BANK TRANSFER`, or `OTHER`. `CARD` requires a term (`STRAIGHT`, `3 MONTHS`, `6 MONTHS`, `9 MONTHS`, or `12 MONTHS`); `OTHER` requires a custom description.
- Every payment component has its own required supporting attachment, amount, routing group, decision status, decision metadata, and remarks.
- `CASH` routes to `CASH_APPROVER` (initially Mam Angel / Mam Alice; either active group member may decide). `CARD`, `BANK TRANSFER`, and `OTHER` route to `ADL_APPROVER` (initially Mam Cherry / configured ADL approver).
- Approver membership is stored in `billing_card_approval_approvers`. Once a group has explicit active mappings, those mappings are authoritative. For `ADL_APPROVER`, if no explicit mapping exists, active STAFF/MANAGER users in department `ADL` receive temporary fallback decision authority so the workflow cannot dead-end; saving an explicit mapping disables that fallback for non-selected ADL users. Name-based detection remains only a bootstrap convenience. System Admin can maintain routing from the Sales Payment Approval `Approval Routing` view.
- New request overall states are `PENDING_APPROVAL`, `PARTIALLY_APPROVED`, `APPROVED`, and `DECLINED`. A request becomes `APPROVED` only after every payment component is approved. Any component decline makes the overall request `DECLINED`; already-recorded component decisions remain in history.
- Billing and System Admin can view all records. Billing cannot approve V2 405 payment components; Billing can append comments visible to Branch and relevant approvers.
- V2 403/V2 404 `ADL_APPROVAL` rows and earlier `LEGACY_BILLING` rows remain readable/actionable through compatibility branches and must never be silently rewritten into V2 405 payment rows.
- `billing_card_ticket_logs` remains the append-only workflow audit trail. Live notifications and sidebar badges must follow the payment-component assignment rather than assuming every new request belongs to ADL.

### Sales Payment Approval notification synchronization - V2 408

Sales Payment Approval attention state is derived from `billing_card_ticket_payments` and `billing_card_tickets` in both `sidebar.php` and `helpers/live_notifications.php`. ADL attention is based on pending `ADL_APPROVER` components, while Billing attention is based on unresolved Sales Payment Approval ticket statuses. The details route remains the final authorization gate for component decisions.


### Sales Payment Approval terminology compatibility - V2 409

The user-facing product name is **Sales Payment Approval**. Existing internal identifiers intentionally remain unchanged for backward compatibility: module key `CARD_TICKETING`, routes `card_ticketing.php` / `card_ticket_view.php`, helper `helpers/card_approvals.php`, `billing_card_*` tables, and existing `CARD-*` ticket numbers. Future code must not rename these internal contracts merely to match the UI label unless a separately planned migration is approved and tested.

## Audit Charges Trend Architecture (V2 411 / V2 412)
`audit_dashboard.php` keeps the original **Quarterly Trend** and adds **Monthly Charges Trend** as a switch inside the same Charges Trend widget. Quarterly values come from `ada_quarter_totals()` and monthly values from `ada_month_totals()` in `helpers/audit_dashboard_dataset.php`; both use the same canonical normalized/filter pipeline as the KPI cards. The visible year label is derived from the active Year filter and is never hard-coded to 2026.


## Audit Charges Monitoring workspace architecture (V2 413)
`audit_dashboard.php` now separates the existing dashboard widgets into five presentation workspaces: **Overview**, **Trends**, **Branch & Company**, **Audit Matrix**, and **Management**. The workspaces are GET-view states only (`workspace`) and do not create new controllers, tables, queries, or permission paths. Existing canonical Audit datasets, filter contracts, export flow, CSRF protection, sidebar routes, and dashboard preference storage remain authoritative.

The Charges Trend also has a presentation-only `trend_data` selector. `total` uses the existing non-Employee Total Charges dataset (`LOST_PRODUCT`, `SR`, `ACCOUNTABILITY`, `OTHER_CHARGES`); `employee` uses the existing filtered Employee Charges dataset. Monthly/Quarterly period selection continues to use `ada_month_totals()` / `ada_quarter_totals()` on the selected existing dataset.

## Patch V2 415 — Audit Employee Location Aggregation
`helpers/audit_dashboard_dataset.php` now aggregates distinct Branch / Section values into each Employee Charges summary record. Direct Employee-row location is authoritative and existing verified source metadata is fallback-only. `audit_dashboard.php` renders this location set in the Management workspace without changing the underlying Audit query or financial calculations.


## Patch V2 417 — Audit Records “All” View
- `charges_monitoring.php?view=records&type=ALL` is a read-only aggregate record workspace across all six Charges Monitoring categories.
- `ALL` is a view mode only; it is not a persisted charge category and must never be written to `audit_charge_monitoring.category`.
- New Entry and Bulk Entry remain category-specific.
- The aggregate view reuses the canonical Records filtering, pagination, record drawer, settlement/outstanding computation, and Excel export pipeline.

## Audit Branch & Company Complete Breakdown (V2 418)

The Audit `Branch & Company` workspace uses the existing canonical filtered Audit dataset for activity totals, then merges those totals with the authoritative Branch catalog and Company masterlist. This prevents the workspace from silently hiding zero-activity branches/companies and removes the old Top-10 cap. Branch parent filters (SW/Ocampos and Area/H.O.) constrain the authoritative branch universe; an explicit Branch or Company selection constrains that list to the selected values. No additional transaction query or duplicate calculation path is introduced.


## Audit Reconciliation Presentation Layer (V2 424)

Audit rounding tolerance is implemented in the Charges Monitoring presentation/comparison layer only. The canonical database values and import/export payloads remain unchanged. The dashboard converts the absolute difference to centavos and treats only 1-4 centavos as an accepted rounding variance; 5 centavos or more is not normalized.

## Patch V2 425 — Audit Location Label Contract
`audit_charge_monitoring.branch_section` remains the internal source-of-truth column and `branch` remains the compatible request/filter key. The presentation layer now exposes that field as **Branch / Section**. `area_ho` stays independent. This is a presentation-contract change only; no schema or query-key migration is required.



### V2 426 — Area / H.O canonical value
Audit treats `H.O` and `H.O.` as the same Area / H.O value. The canonical user-facing/system reporting value is `H.O`. Filters, dashboard aggregation, Branch / Section dependency metadata, records display, manual/bulk entry, import normalization, and Excel exports must not split these punctuation variants into separate Head Office groups. Historical raw rows that still contain either spelling remain filter-compatible; no destructive database rewrite is required.

## V2 427 — Dynamic Charges Trend Context Title

The Audit Charges Monitoring trend title is presentation context derived from the active dashboard filters. The title must use the selected year context and the selected Main Category context without changing the underlying trend dataset/query rules. One selected category shows its canonical UI label; two selected categories show both labels joined with `+`; three or more selected categories use a compact `N Categories` suffix. No category suffix is shown when Main Category is effectively All Categories.


## V2 428 — Audit Company Breakdown Source Scope
The dedicated Audit `All Company Breakdown` panel uses the latest successfully completed Charges Monitoring Excel import batch as its company visibility source. Companies absent from that latest workbook are not shown in this panel even if they still exist in historical data or the global Company masterlist. This is presentation scoping only; master data and historical records are preserved.

## V2 429 — Audit Company Breakdown Display Exclusions
- `All Company Breakdown` continues to use the complete Company catalog so zero-activity companies remain visible.
- Display-only exclusions are limited to `Ocampo's Fine Jewellery` and `SilverWorks` in the Company Breakdown panel.
- The exclusions do not delete/deactivate companies and do not alter the Company filter, masterlist, imports, exports, historical records, or database values.

## V2 430 — Audit Trend Presentation

`audit_dashboard.php` derives donut legend percentage shares from the already computed `$trendSelectedTotal` and each period's existing trend total. This is a view-layer calculation only; no additional database query, table, persisted value, or accounting mutation is introduced.

## Audit donut display preference (V2 431)
Audit Charges Trend donut values are presentation-configurable per user. The saved preference controls only the right-side period values (`Total`, `%`, or `Total + %`) and never changes charge calculations, filters, reconciliation, or source data. The preference is stored in `audit_dashboard_preferences.donut_value_display` and defaults to `both`.

## V2.516 — Client-side summary report rendering

`helpers/adjustment_download_report.php` produces report context from normalized dashboard filter state after existing controller authorization. The shared view exposes it as HTML-escaped JSON attributes, including authenticated display identity. `assets/adjustment_download_report.js` snapshots authorized rendered summaries, current graph data/display/color choices and local Company period totals. It draws a dedicated paginated report on Canvas, independent of application chrome. Local, lazily loaded PDF-lib 1.17.1 creates PDF; JSZip 3.10.1 creates genuine multi-sheet OOXML workbooks and long-report PNG ZIPs. No CDN, report query, server-side job, session payload cache, background polling or report POST is added. Large summary generation is bounded at 20,000 rows and yields between sections/pages. The normal dashboard tab asset URL matches the asset path in the uploaded source (`assets/adjustment_tabs.js`).

## V2.517 — Selected visual dashboard exports (supersedes V2.516 rendering)

PNG/PDF preserve selected live dashboard components: KPI cards, vertical charts, ranking bars, complete labels and Qty/SKU summary rows. Export-safe DOM clones remove interactive controls and application chrome; report metadata records current selections. Excel remains structured numeric data and uses the same section selection. One contextual Download Report dropdown offers Select all/Clear and per-section checkboxes. No selection produces a useful validation message.

The header uses two aligned columns; export status stays within the actions column and does not displace the title/buttons. Local html2canvas 1.4.1 is loaded only for visual downloads. PDF uses PNG images with aspect-ratio-preserving placement and intact chart cards; long ranking lists paginate by complete rows. No analytical recalculation, database query, schema migration, permission change or deployment. All export files use existing authorized dashboard state. V2.516 prerequisites remain installed.

## V2.518 — Reusable dashboard report components (7 October 2026)

- `helpers/dashboard_report_export.php`: register the sections already rendered by an authorized dashboard; create a session-HMAC-signed manifest containing account, module, workspace, normalized filter metadata, section IDs and a one-hour expiry. IDs derive from section identity rather than display position.
- `dashboard_report_authorize.php`: small POST authorization endpoint using existing access/security helpers and CSRF. It validates the manifest and request allowlists. It does not load dashboard controllers or analytical datasets.
- `assets/dashboard_report_export.js`: shared modal, account/module/workspace session selection store, dashboard adapters, immutable preview snapshot, shared page renderer, cached PNG/PDF output, true OOXML Excel renderer, toast and cleanup. Adjustment keeps its existing quantity/SKU meanings; Charges has monetary/count adapters and preserves existing financial totals. SVG drawing styles and existing donut color stops are preserved in export clones.
- `assets/dashboard_report_export.css`: shared header/tools, responsive native dialog and normalized export-card layout. Adjustment customization selectors also match only the Adjustment export staging container, avoiding duplicate DOM IDs.
- Local html2canvas 1.4.1, JSZip 3.10.1 and PDF-lib 1.17.1 plus licenses are supplied under `assets/vendor/report/`; dependencies load when needed, with bounded failure handling.

Section/format changes do not fetch analytics. Update Preview and Download each perform a small authorization request; rendering uses already-loaded values. The client bounds summary extraction at 20,000 rows and visual output at 100 pages, yields between cards, frees canvas surfaces and revokes preview object URLs on invalidation/close. No new background job, polling loop, cache rebuild, import change or full-table export path. Existing raw Charges Excel remains a separate Tools action.

## V2.519 — Charges view adapter and stable client sorting (7 October 2026)

`audit_dashboard.php` keeps its existing controller/query path and adds `helpers/charges_dashboard_view.php` for safe rendering of already-authorized aggregates. The helper emits escaped labels, numeric JSON presentation models, server fallback rows, independent controls and calculation notes. `assets/charges_dashboard.js` renders continuous Bar/Line/Donut/Table views, grouped performance bars, per-panel colors/display settings and stable signed sorting. `assets/charges_dashboard.css` scopes typography, responsive layouts, bounded lists and normalized export staging to Charges.

`assets/dashboard_sort.js` adds local Sort controls to comparable `section.panel` content inside registered report roots. Charges panels dispatch a local sort event and redraw from their original model; other panels reorder complete existing groups and refresh when the Adjustment renderer updates. A WeakMap retains original node order for Default and stable ties. It sorts selected raw metric values, excludes blank/share columns when choosing table values and puts unavailable values last. `assets/dashboard_sort.css` styles controls and small-screen ranking layouts. Both dashboard pages load these assets; Adjustment calls the optional refresh hook after its existing render operation.

Charges preference storage is `ordesk.charges.visual.v519:<account>:<panel>` in localStorage. Other panel order preferences use `ordesk.dashboard.sort.v519:<account>:<module>:<section>`. Validate enum/color values and tolerate unavailable storage. These preferences are browser-local, not shared server preferences. Existing dashboard customization persistence is unchanged.

The shared `assets/dashboard_report_export.js` adds a Charges aggregate adapter and records sort provenance. It exports the already-rendered row order; Shares use the same panel basis as the live view. Interactive sorting/chart controls are removed from visual clones. PNG/PDF still consume cached approved preview images; Excel keeps numeric cells. Report signing, CSRF, authorization endpoint, dependencies and raw export paths are unchanged. No added analytics request, polling loop, background job or database query is introduced.

## V2.520 — Shared KPI presentation component (7 October 2026)

`assets/dashboard_kpi.css` extracts the current Adjustment KPI card rules into a reusable component: `ordesk-kpi-grid`, `ordesk-kpi-card` and `ordesk-kpi-panel`. Both `audit_dashboard.php` and `adjustment_report.php` load it after existing styles. Charges markup in `audit_dashboard.php` and Adjustment markup in `helpers/adjustment_dashboard_view.php` retain existing semantic classes and gain the shared classes. This includes both Adjustment Qty and SKU grids, including AJAX workspace fragments.

The old common Adjustment card declarations and superseded Charges KPI size/typography declarations are removed from their existing styles. Module-specific colors and grid-column behavior remain local. `assets/charges_dashboard.css` retains the three/two/one layout and equal-height grid rows. The legacy Charges text-fit routine skips shared cards, preserving the component's readable 15px minimum instead of shrinking to 8.5px. It does not change formatted amounts or source aggregates.

No controller query, authorization, import/export algorithm, report adapter, graph logic or saved preference is changed. Existing Preview & Download clones retain the shared card classes and use the loaded stylesheet; the engine and its dependencies are unchanged. New CSS is presentation-only and requires no backend service or schema update.

## V2.521 — Charges KPI color correction and single desktop row (7 October 2026)

The Charges semantic presets now live in assets/dashboard_kpi.css as card/icon tint and icon-color custom properties, selected by each existing Charges KPI semantic class. Shared component rules consume these properties on .kpi.ordesk-kpi-card only, preserving Adjustment styles. audit_dashboard.php removes the malformed inline color-selector chain and loads version 2.521 CSS; assets/charges_dashboard.css uses six desktop columns with existing tablet/phone fallbacks. No JavaScript, query, view-helper expression, report adapter or schema change is introduced.

## V2.522 — Hide Adjustment dashboard diagnostic/help/type panels (7 October 2026)

adjustment_report.php removes only the rendered first-open details block and retires type_summary from the client dashboard widget allowlist/title mapping. helpers/adjustment_dashboard_view.php omits the percentage-help disclosure and Type Summary panel, renders the tools wrapper only where List Display exists, and removes the obsolete customizer checkbox. The shared report engine discovers only rendered panels, so the removed Type Summary has no sort/export entry. Backend profiling, aggregations, authorization and report implementation are unchanged.

## V2.523 — Adjustment Analysis Records (7 October 2026)

The shared Adjustment view exposes existing records aggregates as raw/availability/formatted/share plot attributes and an aligned count row. The current client renderer accepts Records only for marked Analysis panels, retains per-domain selections, scales by the largest count, and adds a per-panel Records color. Old saved palettes gain the default Records color without losing existing choices. Shared sorting orders Records by raw count. Shared report extraction adds numeric Records and fractional Records % columns for marked panels; visual reports clone the current Records layout. No analytical query, cache rebuild or controller/security path is added.

## V2.524 — Adjustment Summary Records (7 October 2026)

The Summary view exposes existing trendSeries records aggregates as the same raw, availability, formatted and share attributes used by V2.523 Analysis. Monthly uses existing per-month counts; Quarterly uses the existing summed quarter bucket records. The existing Records renderer, palette, sort and shared report adapter are reused without new queries or dependencies. The period description falls back to period, and Summary retains its compact heading height.

## V2.525 — Location Records and independent Analysis periods (7 October 2026)

arm_mix_collect exposes monthly reason/category aggregates from already-authorized prepared/live dimension facts. New helpers/adjustment_analysis_periods.php reuses them where available and reads bounded, revision-cached monthly group aggregates otherwise; Alliance always uses a cached month/prefix aggregate. The authorized controller provides these models only in Analysis. arm_alliance_prefix_sql centralizes the unchanged BSR/RCC/SM/A→BCS-W/ES→SCA prefix expression. Client state and original values are isolated per panel; selected periods update raw counts/Qty/SKU, availability and shares before existing rendering/sort/colors. Period shares use the selected monthly global record/SKU bases; Alliance Qty uses selected gross movement. Default All restores original totals. Shared report extraction includes local period provenance, current values and record shares.

## V2.526 — Adjustment graph button handling (7 October 2026)

Move the existing Adjustment browser controller from inline PHP markup into versioned deferred assets/adjustment_dashboard_controls.js, without copying it into AJAX fragments. A once-only guard prevents duplicate initialization. Capturing delegation handles only known dashboard controls. render accepts a local panel and redraws that graph; full initialization still processes all panels. Normalize list/object month payloads, guard missing horizontal series/value nodes, and isolate per-graph render failures. Period failures do not block Graph Data/Display updates. Existing root-replacement observer, colors, customizer and shared Sort refresh remain. No backend query/schema or authorization changes.

## V2.527 — Analysis period identifiers (7 October 2026)

The Adjustment controller stylesheet and versioned client add a scoped Analysis comparison presentation. Existing monthly payloads supply each bucket; quarterly buckets sum their constituent months. Original plot aggregates continue to drive existing sorting; comparison markup travels inside the same category element. Shared report extraction branches only for active Analysis comparison panels and emits period + metric columns. No backend or query changes.

## V2.528 — Charges Report module name (8 October 2026)

V2.528 replaces presentation strings in sidebar.php, audit_dashboard.php, charges_monitoring.php, dashboard.php, helpers/access.php, helpers/admin_user_control.php and helpers/dashboard_report_export.php. Existing file paths, authorization identifiers and execution logic remain unchanged. No CSS, JS or query changes.

## V2.529 — Employee Charges whole-peso display (8 October 2026)

audit_dashboard.php updates the existing ad_reconciled_display_amount helper to round candidate Employee aggregates with PHP_ROUND_HALF_UP at precision zero. Existing KPI and period reconciliation call sites reuse it. The ignored flag only indicates when the rounded Employee amount equals the actual financial reference. No new query, dependency, year-specific branch or source mutation.

## V2.530 — Hide rounding annotation (8 October 2026)

audit_dashboard.php removes only the conditional rounding matched text from the Employee Charges record-count line. Existing reconciliation helpers, values, filters and reporting remain unchanged.

## V2.531 — Unified Charges Details (8 October 2026)

charges_monitoring.php retains centralized access/security/CSRF and existing financial validation. It loads helpers/charges_details.php, which creates an additive link table, resolves linked identity, obtains row locks, synchronizes employee copies and writes checked history using the existing audit_charge_monitoring_logs table. helpers/charges_details_form.php reuses authoritative masterlists and existing field contracts; assets/charges_details.js switches fieldsets without navigation and disables inactive fields; assets/charges_details.css is scoped to this form. Manual saves and linked actions use a single transaction with rollback on required-step failure. Settlements are mirrored per charge so both record balances stay equal; financial dashboard settlement totals continue selecting only financial IDs. No dashboard aggregation, Excel contract, bulk/import or unrelated module code changes. Validation failures retain scalar form inputs in the session for the immediate retry; CSRF tokens and file contents are excluded.

## V2.532 — Directory mapping and type categories (8 October 2026)

helpers/charges_entry_catalog.php contains a compact prepared catalog from the two supplied workbooks; there is no runtime Excel parsing or additional mapping query. charges_details_form.php renders Directory branches and per-type categories; charges_details.js filters branches, updates mapped fields and refreshes categories while retaining valid per-type unsaved values. charges_monitoring.php enforces the same mapping and category lists before its existing save transaction. Its historical first-nonblank branch listener is skipped only for the unified form so it cannot race the Directory mapping. helpers/charges_monitoring.php extends the existing canonical Company lookup with trusted Directory company names, ensuring mapped companies are accepted and available consistently in reports. This is an authoritative configuration extension, not a query/calculation or persisted-data rewrite.

## V2.533 — Charges Details controls correction (8 October 2026)

V2.532 emitted two id attributes on the SW/Ocampos select: acd_business_group followed by businessGroup. HTML parsers retain the first, so getElementById(businessGroup) returned null and reading group.addEventListener stopped initialization. V2.533 emits only businessGroup, aligns its label, and scopes mapping selectors to chargeForm using business_group, branch_section, area_ho and company names. The asset version is 533. No server validation, queries, calculations or linked actions change.

## V2.534 — Restored and unified Charges Categories (8 October 2026)

Only helpers/charges_entry_catalog.php changes at runtime. Its prepared categories drive the existing server-rendered form, client-side Charges Type switching and server validation. Accountability values are recovered from acm_master_catalog in the uploaded V2.527 source; product values retain the supplied Lost Product list with the approved spelling consolidations and are reused on both SR sides. No new query, JavaScript loading change or action/controller change. Retain V2.533 control initialization correction.

## V2.535 — Multiple Charges Details items (8 October 2026)

charges_monitoring.php loads the new helpers/charges_items.php and initializes additive item storage alongside existing schemas. aci_prepare validates each row using the shared category catalog, calculates non-SR subtotals with integer hundredths/cents and half-up rounding, and sums amounts. SR amounts are manually supplied. Both client and server use the same per-item cent rounding; client uses BigInt to avoid binary currency rounding. Item count is checked to reject truncated submissions. aci_save stores the item JSON and a history snapshot inside the existing locked save transaction before acd_sync/commit. Drafts resolve to the financial identity; the linked employee copy retains quantity 1 and the aggregate amount. Parent quantity sums each item quantity (SR: sum of max of the two quantities per item). Multi-item parents use MULTIPLE category summaries and item-count descriptions rather than attributing the full amount to the first item. Existing dashboard queries and workbook export remain parent-aggregate contracts; item detail is available in the record drawer. Existing single-item bulk/import workflows and calculations are unchanged.

## V2.536 — Charges Overview period comparison (8 October 2026)

audit_dashboard.php uses the existing distinct-year result to choose the latest actual year. An explicit overview_compare query flag distinguishes Apply Filters from generated navigation links that already carry filters_submitted. Only active Overview comparisons expand the existing single canonical scope query to the union of selected years and their year-minus-one counterparts. Current and prior rows are partitioned before ada_prepare_dataset so prior-year employee/source associations cannot change current-year classification. Both universes use the same normalization/filtering and aggregation helpers. The prior dataset never enters current KPIs, settlements, details or raw exports. helpers/charges_overview.php receives authorized aggregates only; assets/charges_overview.js/css render paired responsive bars and exact differences. Comparison Summary shares the existing visual preference key with the normal Summary, retaining metric/display/colors/sort. Branch/Category overview previews have independent controls and top-five current-value sorting for Branch. Other workspaces retain their original renderer and default preference behavior. Overview Summary comparison uses paired horizontal bars; its normal unfiltered chart still respects the existing selected chart type.

## V2.537 — Charges Overview UI/UX polish (8 October 2026)

V2.537 modifies audit_dashboard.php asset ordering/version links plus assets/charges_overview.css/js only. The Overview stylesheet loads after shared KPI CSS, avoiding global shared-component changes and ensuring scoped typography/layout rules take effect. Existing generated data models, comparison helper, queries and controls are untouched. JavaScript adds full KPI-value tooltips and branch-position/category-share annotations using the existing model/denominators; it does not classify or mutate source rows. Container queries adapt to actual dashboard content width; viewport media queries provide fallbacks. Comparison rendering and preferences retain the V2.536 flow.

## V2.538 — Audit-approved Charges Overview (8 October 2026)

V2.538 stages five runtime files: audit_dashboard.php, helpers/charges_overview.php, assets/charges_overview.js, assets/charges_overview.css and assets/dashboard_report_export.js. The PHP page adds presentation projections for company and employee trends over existing filtered datasets, with no new SQL. The helper emits graph options, models and a bounded matrix preview. Overview JS owns its data-cov-chart nodes; shared Charges renderer safely skips nodes without data-charges-model, avoiding duplicate control handlers. Existing dashboard-sort dispatches per-panel sort events into the Overview renderer. Graph types, colors, metric/display/sort are local account-keyed preferences, not schema changes. Overview report extraction reuses complete-panel denominators and current displayed ordering, exports raw numeric amount/count and previous-period columns to Excel, and existing visual cloning retains selected SVG graphs for PNG/PDF. Other workspace extraction paths are unchanged. All new markup lives under the original report root and participates in existing section selection/authorization.

## V2.539 — Overview chart proportions and Display controls (8 October 2026)

V2.539 changes audit_dashboard.php asset versions and assets/charges_overview.js/css only. Root cause: closest([data-charges-metric]) reached the panel carrying persisted state when a Display button was clicked, incorrectly selecting the metric branch before the display branch. Restrict both event selectors to actual buttons. The same drawPlot function now sizes both main and employee plots against a stable 640x350 viewBox instead of growing width with the month count, avoiding tiny graph height on twelve-month views. Existing numeric formatting, signed geometry, separate metric scales, sorting, local preferences and export data attributes remain intact. No shared Charges renderer, helper, query or database changes.

## V2.540 — Compact trend period-value tables (8 October 2026)

V2.540 changes audit_dashboard.php asset versions and assets/charges_overview.js/css plus the narrowly scoped visualCards handling in assets/dashboard_report_export.js. drawPlot now appends a shared drawPeriodValues disclosure after all enabled metric plots. Rows derive from the existing sorted/selected model and formatted share/value functions; no new aggregation/query. Native details provides mouse/keyboard disclosure; its state is retained in the local chart DOM across renders. Before generic interactive-details removal, export clones unwrap only details.cov-period-values, remove its summary control, expand its scroll region and unstick table headings. Numeric snapshot extraction and authorization are unchanged.

## V2.541 — Overview spacing cleanup (8 October 2026)

V2.541 changes only audit_dashboard.php and assets/charges_overview.js/css at runtime. CSS stretches paired Overview panels and gives trend SVGs a flexible plot region. A frame-coalesced ResizeObserver on each chart root projects cached original SVG vertical coordinates into the measured viewport; text is not stretched, repeated resizes do not accumulate error, and horizontal positions, numeric values, sort/share functions and model data stay unchanged. Control redraws schedule the same projection; window resize is the fallback. Existing visual export clones the resulting SVG geometry. No query or helper changes.

## V2.542 — Respect selected years in Overview (8 October 2026)

V2.542 gates overviewCompare on exactly one effective year and sets overviewPreviousYears to an empty array otherwise. The existing scopeFilters query therefore loads only the selected years for multi-year Overview requests; no prior-year universe is constructed. Existing KPI/panel/render/export comparison branches all consume the same false comparison flag. JS uses Selected Period/Selected scope and an Amount or Records heading when no comparison is active. Runtime files changed: audit_dashboard.php and assets/charges_overview.js only. Existing CSS/export/helper code stays unchanged.

## V2.543 — Explicit selected-year comparisons (8 October 2026)

V2.543 changes six runtime files: audit_dashboard.php, helpers/charges_overview.php, new helpers/charges_overview_years.php, assets/charges_overview.js/css, assets/dashboard_report_export.js. The existing query loads exactly effectiveYears. Overview projections reuse authorised/filtered financial, total, employee and analytics arrays; financial/total/analytics are partitioned by report_year, and per-year Employee trend data reuses ad_filter_employee_rows with the same filters and one year to preserve its source/monitoring fallback contract. Existing ada_* aggregation and reconciliation helpers produce per-year data without SQL. Model rows gain years[year]={amount,records}; model.series identifies each year/scope. cov_panel/cov_chart accept an optional series argument, preserving old callers. The JS renderer caches per-year denominators and renders dynamic series/legends, values, colours and year-based tables over the same model. Excel reads numeric year fields, KPI year fields and year-identified matrix rows; PNG/PDF clones retain the selected-year DOM/SVG and full period tables. Permissions, notifications/history, imports/entry flows and other workspaces are unchanged.


## V2.544 — Compact Overview KPI breakdown (8 October 2026)

cov_kpi_breakdown renders existing covKpiPayload without queries or new aggregation. Native details requires no JS state. Visual report cloning unwraps this disclosure to retain all year detail; numeric KPI extraction is unchanged.


## V2.545 — Full-width Company Performance (8 October 2026)

Overview no longer renders the employee-trend panel or its paired grid. The companies-only helper option enables the existing continuous line renderer. No SQL, preparation, filter, permission or aggregation changes.


## V2.546 — Compact Company chart sizing (8 October 2026)

The existing resize fit maps Company SVG coordinates to rendered width/height while retaining text and stroke sizes. Cached original coordinates prevent accumulating resize transforms; other charts retain their existing 640-unit geometry.


## V2.547 — Audit Report download layout (8 October 2026)

charges_audit_report.php prepares report-only signed sections from authorised filtered canonical rows without SQL/writes. charges_audit_report.js builds the standard template and numeric snapshot; shared export authorisation remains unchanged before preview and download. New options apply only to Charges Overview; all other modules use Custom Sections. Fixed 1280px offscreen landscape rendering is independent of UI viewport; measured table pagination repeats headers.


## V2.548 — Report activation fix (8 October 2026)

Audit template module is bundled at the start of dashboard_report_export.js; the separate charges_audit_report.js script tag is removed. Eligibility uses module/workspace context. Snapshot validates eight unique required parts and their signed-manifest IDs before authorisation; data/canvas rendering is unchanged.


## V2.549 — Report gauge preview repair (8 October 2026)

Small report semi-gauges use an explicit high-resolution PNG generated by the native Canvas API, with independent HTML percentage text, avoiding SVG capture sizing ambiguity. Existing share formula and cached-image PDF/PNG export remain unchanged.


## V2.550 — Overview settings and report customization (8 October 2026)

Settings are copied from Overview panel datasets/color inputs into ephemeral modal state. Audit snapshot copies this state, selects prepared canonical monthly/quarterly Total/Employee models, and renders metric-aware charts without SQL. Native Canvas plots avoid SVG export sizing issues. Exact chart values include signed values and independent per-year/metric shares; sort uses combined selected-year aggregates. Other modules and custom extraction remain unchanged.


## V2.551 — Audit report page grouping (8 October 2026)

The Audit renderer captures one grouped executive page, then paginates detailed tables using the existing measured row splitting. Both metrics use adjacent columns inside each chart. Unusual large selections fit the executive group proportionally as one page. Data preparation, signed section authorization, preview-image download and numeric Excel contracts are unchanged.


## V2.552 — Grouped detail page (8 October 2026)

The grouped detail page is captured before continuation pagination. Each branch/area source is partitioned into first five and remaining rows without sorting or recomputing source values. Canonical totals include all rows and appear once at the end. Existing signed authorization, Excel and preview-image export paths remain unchanged.


## V2.553 — Presentation graph options (9 October 2026)

Reuses cov_panel/cov year projections and chart renderer across Trends and Branch/Company. Areas project already-filtered analytics rows without SQL. Report-only settings remain ephemeral; missing detail panels may read validated saved dashboard preferences. PDF Audit page dimensions follow captured presentation images. Page 2 retains all groups and full per-year share denominators when split into three table/bar columns.


## V2.554 — Year indicators and compact Summary (9 October 2026)

Presentation-only change: legend samples derive from current chart type, year index and color settings. Detail Summary joins the existing pixel-coordinate plot fitting path. Financial calculations, source rows, persistence, filters, and two-page export are unchanged.


## V2.555 — Overview composition (9 October 2026)

SW/Ocampos year models reuse already-filtered analytics rows without SQL. New Overview panels reuse cov_panel, existing state/controls and full canonical models; limit 10 applies only to Branch presentation. Report business settings now read the visible Overview panel; report data, all-rows export and authorization are preserved.


## V2.556 — Overview spacing (9 October 2026)

Scoped Overview wrapper flattens existing layout wrappers via display:contents. A ResizeObserver schedules one animation-frame measurement of intrinsic panel heights and sets explicit one-pixel grid-track spans/positions. No source data, preference, filter, financial, authorization or report export changes. Layout adds no SQL and does not mutate chart models.


## V2.557 — Simplified Audit Overview (9 October 2026)

Visible Overview is reduced to its four cov_panel calls after KPI. The hidden cov_audit_report_sources invocation is retained unchanged for all eight signed report models, including Summary, Branch and Area. Removed visible preview settings continue using the existing export preference fallback. V2.556's pixel-track positioning observer is removed. Existing chart model, financial calculations, selected-year filters, chart controls, report layout and other workspace markup are unchanged. Scoped CSS controls compact plot sizes; Trend SVG coordinates are fitted to CSS pixels only in the simplified Overview to retain legible typography.


## V2.558 — Report-style Overview grid (9 October 2026)

V2.558 changes Overview CSS layout and its cache URL only. The four cov_panel calls, widget visibility, hidden signed report sources, chart renderer/preferences, selected-year data, dedicated workspaces and download report remain identical to V2.557. Container queries select two columns at 900px content width; older browsers fall back to a viewport breakpoint. Grid rows use intrinsic content size rather than JavaScript pixel positions.


## V2.559 — Canonical SOUTH Area filters (9 October 2026)

acm_normalize_area_ho canonicalizes only the approved SOUTH M/P spelling aliases (including whitespace around the parenthetical letter) and preserves existing H.O handling. acm_area_ho_query_values expands canonical SOUTH (M/P) to spaced/unspaced historical query values. abc_branch_is_compatible normalizes selected areas, entry areas and group/area pair metadata through the same helper. Existing dashboard options, GET parsing, financial/employee filtering and year/period chart models already consume this normalizer; no parallel trend filtering pipeline is added.


## V2.560 — Branch Performance in Trends (9 October 2026)

Trends reuses the already prepared covBranchRows and covSeries through cov_panel with id branches, top-ten presentation limit and horizontal default. Existing helper supplies Bar/Line/Table controls, shared renderer supplies colors/year markers/sort/metric/display/reset, and pixel-coordinate fitting already supports branches. Detail-summary and branches have separate preference keys; Branch settings continue to share the established branch identity with Branch & Company/report fallback. No extra SQL, data model, authorization or export implementation is introduced. Overview and Branch & Company markup are unchanged.


## V2.561 — Rank label spacing (9 October 2026)

The shared charges_overview drawRows renderer gives ranked Branch/Company names explicit cov-ranked-name and cov-rank-label elements. CSS applies rank spacing across Overview, Trends and Branch & Company rather than only Overview. Only presentation markup and dashboard asset cache URLs change; chart labels/models, rank order, sorting, financial values, year/filter scope, preferences, authorization and report data remain unchanged. Native chart captures inherit the shared presentation styling.


## V2.562 — Three-page presentation download (9 October 2026)

Bundled dashboard_report_export Audit renderer produces three fixed 1920x1080 pages using existing signed eight-part models, sorted rows, per-year denominators and report overrides. Plot rasters match final card dimensions to keep labels readable. Page 3 divides all branch rows into column chunks while retaining the full-panel scale/share base. Saved graph metadata now includes Period/Trend Data for Summary/Trend; current DOM takes precedence, validated localStorage is fallback. PPTX uses locally packaged MIT PptxGenJS 4.0.1 and existing JSZip, reads cached PNG blobs and produces one widescreen slide per page. Server format allowlist adds pptx only for Charges Overview without weakening signature/role/CSRF/section checks. Adjustment and custom-section renderers remain intact.


## V2.564 - Audit slide fit correction

V2.564 corrects Audit preview page fitting: compact Page 1 row spacing, image/font readiness before measurement, computed padding/header/footer budget, and a bounded compact reflow before existing minimum-scale validation. Scaled content is absolutely positioned in its measured-height holder so unscaled layout cannot inflate scroll bounds. All three page groups, graph choices, selected rows, values, formats and authorization remain unchanged. Unusually dense selections retain an explicit readability error rather than crop data.


## V2.565 - Company and line controls

Company Performance includes every company already present in the existing filtered aggregate, including applicable zero-activity rows; existing business exclusions remain. No new query or financial change. Independent Line Value Labels ON/OFF defaults ON, persists with graph options, and follows dashboard settings into report customization. Collision-free labels use bounded free lanes; values too crowded for a lane remain accessible through exact point tooltips and complete value tables. Axis ticks use abbreviated names with full-name tooltips rather than unexplained ordinal labels. Company horizontal list uses compact rows and sticky header/vertical scrolling. Reports remove Top 5 truncation, retain all company rows and share denominators, and chunk dense horizontal/table companies. Existing three-page readability limits still apply to exceptionally dense exports; Excel retains complete rows. Adjustment is unchanged.


## V2.566 - Company Values and Bar default

Company charts migrate once to Horizontal Bar, retaining sort, metric, display, value labels and colors; later explicit Bar/Line/Table choices persist. Company Values appears in Bar and Line as a sibling after the scroll viewport, with explicit summary click/Enter/Space state transitions, synchronous open-state retention, aria-expanded and rotating chevron. Values tables use complete filtered company rows and current exact totals/share formatting. Company X-axis ticks adapt to actual pixel width and avoid intersecting labels; full names remain in tooltips and values tables. Custom report clones uncap the company-row viewport before pagination. No database, calculation, permissions or Adjustment changes.


## V2.567 - Shared Charges Values activation

All disclosures generated by charges_overview drawPeriodValues now share the explicit full-summary click/Enter/Space transition, synchronous expanded state, aria-controls/aria-expanded, rotating chevron, and bounded hit-area styling previously limited to Company Values. This covers Charges Trend and other shared chart value disclosures in Charges workspaces. Per-chart open state and exact-value table formatting remain unchanged. No financial/filter/export data, query, permission or Adjustment changes.


## V2.568 - Charges expandable values and shared Graph Options

Shared Company/Period Values tables expand to their full natural height and use the page scrollbar. Plot/list viewport limits remain separate. Every cov_panel Graph Options uses the same Charges-scoped controls, select spacing, focus/hover states and inline Colors editor. Sort is a compact non-growing control. Desktop menus clamp horizontally and choose available space above/below the trigger with one bounded menu viewport; at 900px and below they expand inline without an internal height limit. Existing outside-click/Escape, supported options, renderer handlers, stored selections and export stripping are retained. No data, queries, financial/filter rules, permissions or Adjustment changes.


## V2.570 - Functional graph Period and dataset controls

All Charges cov_panel menus now share eight working control groups, including independent Monthly/Quarterly and Total/Employee dataset switches. Trends plot the selected period bins from existing reconciled covReportPeriods. Group charts retain their category/company/location identity; their Period row adds a month/quarter scope selector. Initial All filtered periods preserves existing totals; choosing Monthly/Quarterly selects the first available filtered bin, and All filtered periods remains available. The period scope and data mode are shown above the chart and in tooltips; percentages and scales are recomputed over the selected full model. Group projections reuse canonical ada helpers over already-filtered rows; Employee selections use existing source/monitoring dimension matching, while grouped amounts keep their existing raw aggregate rules. Company catalog zeros and approved exclusions remain. Saved controls are independent; Reset restores the applied default dataset/period and full scope. Download Report shares prepared graph choices and scope, supports report-only overrides, and preserves signed export contracts. No SQL, records, permissions, imports or Adjustment changes. This supersedes earlier guidance limiting Period/Trend Data to temporal charts.


## V2.573 - Graph Data / Display click routing

The shared Charges panel stores data-cov-value-labels as state metadata. Its delegated click handler must match button[data-cov-value-labels], never any ancestor carrying that attribute. The broad ancestor selector previously captured Graph Data and Display clicks before their branches ran. Restricting the selector restores Amount/Records/Both, Total/percent/both, graph reset and color reset while retaining ON/OFF handling. No renderer, calculation, payload or export change.


## V2.574 - Multi-period dashboard comparisons

Charges group graphs project every applied monthly/quarterly bin into year-period cells, using existing prepared group aggregates. Monthly/Quarterly no longer selects the first period; stale single-scope preferences migrate to all comparisons. Applied month/quarter filters still constrain bins. Horizontal bars retain group identities and show each period with exact values; line graphs transpose the same cells onto a period X-axis with group/year series. Full-name checkbox/color legends permit one/multiple/all groups; deselection affects only the visual plot, not underlying data or complete company value tables. Percentages use full filtered group denominators per year/period. Separate Amount/Records scales, signed values, catalog zeros and company exclusions persist. Trend Data returns under the latest explicit user requirement. Category gains compatible Line mode. Annual keys remain on rows for the existing three-page audit report summary, while dashboard/custom table exports retain actual period-series cells. No SQL or accounting/filter/permission/Adjustment changes. This supersedes V2.570 single-period scope behavior and V2.571 removal of Trend Data.


## V2.575 - Final Company comparison cleanup

Trend Data is exposed only in Charges Trend Graph Options and its report editor. Hidden chart dataset state remains intact; removing a control does not switch stored/applied datasets. Category projection, renderer, layout and interactions remain unchanged. Company Bar now means Charges Trend-style vertical bars (the user's latest clarification), with all filtered companies in continuous compact period plots on a common metric scale. Horizontal Bar remains an alternative. JAN-DEC/Q1-Q4 use the existing prepared filtered cells; Line uses real period axes and defaults to the first three companies in the current order. One searchable full-name selector supports any, multiple, all or no companies; selection affects only Bar/Line visual visibility, never complete Company Values, financial sums or percentage denominators. Bar defaults to all companies, Horizontal/Table always retain all companies. A one-time presentation migration chooses Bar and resets plot-only selection; other settings and datasets persist. Company legend no longer duplicates a year marker for every period. Company names, tooltips, Amount/Records/Both, Total/percent/both and the existing full-height accessible Company Values disclosure remain. Company horizontal comparisons grow with the page; no new nested scroll viewport. Report accepts the new Bar setting through its existing renderer; the approved annual three-page Audit layout is retained. No database, query, filter, permission, import or Adjustment changes. This supersedes the V2.574 universal Trend Data control and the previous Company Horizontal default only.


## V2.576 - Compact Category Breakdown

Category Breakdown removes the verbose repeated period/gauge legend, dataset caption and comparison-bar prose from the main display. The main gauge grid keeps its existing first filtered year-period cells and signed shares, with one explicit year-period legend. All prepared monthly/quarterly values remain accessible through a collapsed Monthly/Quarterly comparison disclosure with full-label rows, exact values and metric-specific bars on full-data scales. This disclosure preserves state and supports full-summary click, Enter and Space without a nested scroll area. Category selection moves into its existing Graph Options; Colors remains the single color editor. Category Line legends now identify the actual category/year series, while Bar/Table use compact year identification. Existing type, period, metric, display, color, sort, reset and value-label handlers and selected dataset remain intact. Percent shows the signed share once; Total uses a compact actual value in the gauge and exact value below; Both uses share inside and exact value below. Gauge fill remains the existing capped absolute signed share. Company Performance and Charges Trend are unchanged. Prepared financial projections, denominators, filters, authorization, database, imports and Adjustment are unchanged. The existing Audit Report remains unchanged; complete numeric period cells remain in the chart model even when the comparison disclosure is collapsed.


## V2.577 - Overall Category gauges, period comparison below

Category's compact main gauge grid now shows each selected year's overall category totals over all applied filters, using the existing prepared annual year cells. Its legend identifies year/Overall, never JAN/Q1. Main shares use that year's full filtered category base, independently of plot-only category selection; amount share remains signed amount / sum of absolute category amounts and records share uses all category records. Do not sum monthly or quarterly cells to reconstruct annual values. Temporary overall presentation series, bases and tooltip caption are restored before rendering the existing Monthly/Quarterly comparison disclosure, which retains its true period cells, metrics, formatting, scales and expanded state. Multiple selected years have separately labeled gauges and denominators. Total prints its value only inside the gauge; exact precision stays in tooltips and period data. Both keeps an amount/count below a percent center; percent-only remains non-duplicated. Company Line's long separate legend is replaced by selected-year identification and a company count, with complete names and actual colored/dashed per-year keys inside the existing searchable Compare companies selector. User-selected visible companies, including an explicit All selection, are not changed. Graph Options, financial values, chart transformations, Company plots, Charges Trend and report export models remain unchanged. No query, financial source, filter, permission, import, database or Adjustment change. This supersedes V2.576's first-period main gauge only.


## V2.579 - Independent Overview columns and selectable comparison periods

Overview uses two independent content-height desktop columns: Charges Trend/Company on the left and Category/SW-Ocampos on the right. Opening or closing a comparison never reserves a matching row height in the opposite column. Smaller screens stack the columns in DOM reading order (Trend, Company, Category, SW), keeping keyboard/screen-reader navigation consistent with the visual sequence without duplicated views or resize scripts. One remaining column fills the available width. Cards, typography, graph identities, settings keys and hidden audit sources remain intact. This supersedes V2.578's Category-only alignment exception, which could still leave exterior grid-row gaps.

Every shared Charges Graph Options menu except Category Breakdown includes a compact Compare periods disclosure inside its existing Period group. Monthly lists JAN-DEC; Quarterly lists Q1-Q4. Native checkbox selections permit any nonadjacent subset, with All/Clear, a concise selected summary, complete labels, visible focus and disabled periods outside the applied dashboard filters. Monthly and Quarterly selections persist independently per graph/account in existing localStorage; Reset restores all applied periods. An empty selection prompts for a period rather than inventing values. Existing prepared temporal rows/group year-period cells are selected in memory; no new SQL or aggregation. All groups/companies and annual cells remain in the model. Trend percentage bases keep the complete applied-period denominator; group shares retain full filtered group denominators per selected year/period. All existing metric, display, color, sort, dataset, type and value-label settings remain active. Category's overall gauges, full lower comparison and controls are unchanged and receive no new selector. Standard three-page Audit Report retains its approved annual layout and export implementation; dashboard numeric models contain selected period cells. No financial record, database, filter, permission, import or Adjustment changes.


## V2.580 - Category period selection and SW/Ocampos vertical Bar

Category Breakdown now includes the shared Compare periods checklist, independent Monthly/Quarterly saved subsets and All/Clear/Reset behavior. Main Semi-donut gauges continue using each year's complete applied-filter annual category cells and denominators. Only the lower comparison uses the selected real period cells. Its disclosure remains present for a single selected period, as well as zero selections (with a selection prompt); overall gauges remain visible on Clear. Alternative Category Line/Bar/Table modes use the selected periods normally. This supersedes V2.579's Category exception only.

SW/Ocampos Bar is now the same vertical plot component as Charges Trend: selected months/quarters on the X-axis, side-by-side group/year bars on one shared scale per metric, exact scope/value/share tooltips and complete expandable Period values. It reuses the existing groupPeriodLines transformation without changing values or share bases; temporary transformed rows/series are restored after rendering. Line, Horizontal Bar and Table remain available. A one-time migration moves the old horizontal Bar default to vertical Bar, preserving other preferences and existing Line/Table choices; later explicit Horizontal selections persist. A concise group/year legend matches the actual group colors and Line patterns. SW group colors live once in Colors; visualization-specific unused color inputs are hidden, while saved colors are retained. Report inheritance and report-only SW chart type choices accept Bar through the existing annual Audit renderer; the approved three-page annual report layout remains unchanged. Independent Overview columns, Company, Charges Trend, calculations, applied filters, aggregates, permissions, imports, database and Adjustment are unchanged. No new SQL or dependency.


## V2.581 - Visible values on every Charges vertical bar

The shared Charges vertical Bar renderer now shows compact peso values above every bar, or exact integer counts for Records. Percentage and Total + % display modes retain the existing share calculation; Both uses two compact lines. The year/group remains in the existing legend, while bar and value hover titles retain the exact scope, amount/count and share. Zero bars keep visible zero labels; negative labels sit beneath their bar endpoint. The previous four-period/two-series label limit and width-based omission are removed. This applies to Charges Trend, Company comparison, SW/Ocampos and other Charges workspaces using this shared renderer. Line Value Labels ON/OFF, horizontal exact-value rows, gauges and tables remain unchanged.

Responsive Bar fitting keeps text in CSS pixels. Deterministic label lanes avoid neighboring text and filled bars, adding a small leader only when displaced. The SVG grows vertically only for necessary label space; months remain accessible without horizontal sliding. Crowded period ticks rotate instead of overlapping. Cached canonical coordinates and a stable CSS base height prevent repeated resizes from compounding geometry or chart height. No financial aggregation, shares, sorting, period/group selection, colors, queries, records, permissions, imports or Adjustment code changes. Download Report code and its approved annual layout are unchanged; dashboard SVG labels remain serializable.


## V2.582 - Company KPI Scorecards (12 October 2026)

Company Performance "View All" (Overview and Branch & Company) opens an interactive Company KPI Scorecards dialog instead of navigating away; Ctrl/Cmd+click still opens the Branch & Company workspace, and `#company-scorecards` deep-links the dialog. Every company in the existing Company Performance universe gets a card: rank, amount, records, branch count, share (signed amount / sum of absolute company amounts), share bar, Monthly/Quarterly sparkline, peak period, category mix and, for multiple selected years, per-year amounts with change (first vs second selected year). Summary tiles show active companies, combined amount/records, top company and year change or average. Users can search, show All/With activity/No activity, sort (amount, records, A–Z, change), switch Cards/Table and Monthly/Quarterly; choices persist per browser. A card opens a detail panel with KPIs, a period chart plus exact period-values table, category breakdown, Branch / Section ranking, previous/next navigation (arrow keys) and, for Audit/System Admin, Open Records filtered by company, year, month, quarter and branch. Export CSV downloads the visible list; Print / PDF prints the cards in A4 landscape.

Data comes from `helpers/company_scorecards.php` (`ccs_payload`), a projection of the same filtered `$analyticsRows` and `$companyTotals` already used by Company Performance using `ada_is_active_charge()`; company, year, period and category sums reconcile to the panel totals. No new SQL, schema, permission, import, export or financial rule changes. Assets: `assets/company_scorecards.js`, `assets/company_scorecards.css` (loaded only when the dialog is rendered).


## V2.583 - Inline Company KPI Cards in Branch & Company (12 October 2026)

Supersedes V2.582's dialog. Company Performance "View All" (Overview) and All Company Breakdown "View All" now navigate to `workspace=branch_company#company-kpis` with the current filters. The Branch & Company workspace starts with a full-width Company KPI Cards panel above the existing Branch / Section, Company and Area panels, which are unchanged. Cards (4 per row desktop, 3 at 1400px, 2 at 1024px, 1 at 600px) show rank, share, company, amount, records, branches, share bar, Monthly/Quarterly sparkline, peak period and, for two or more selected years, a change chip. Search, sort, All/With activity/No activity and Monthly/Quarterly persist per browser. Clicking a card opens an in-page detail panel below the grid (KPIs, per-year values, period chart with exact period values, category breakdown, Branch / Section ranking, previous/next, Open Records for Audit/System Admin); Escape or the close button collapses it. Export CSV downloads the visible list. The print/dialog mode is removed.

Typography and density follow the V2.520 shared KPI rules: Segoe UI Variable stack, 9px/900 uppercase labels, clamp(15px, 1.05vw, 18px) values with 1.15 line-height, 10px/750 supporting text, 12px card padding, 1px #e0e9f6 border, 14px radius, 10px grid gap and no shadow. The panel is a `div.panel` so the shared dashboard sort and report-section scans ignore it. Data, reconciliation and the `ccs_payload` projection are unchanged from V2.582; no new SQL, schema, permission or export changes.


## V2.584 - Company KPI Cards Graph Options (12 October 2026)

The company detail panel gains an interactive graph. Quick controls above the chart: Group by (Month/Quarter, Category, Branch, and Year when two or more years are selected), Chart (Bar, Line, Area, Table) and Metric (Amount, Records). Graph Options holds Display (Total, %, Total + %), a Months/Quarters checklist with All/Clear/Reset, Compare with (selected years, or up to four other companies with selected years combined), Stack by category (single bar chart, selected years combined), Value labels, Sort and Top 5/10/All for Category and Branch grouping, series colors and Reset graph. Choices persist per browser and apply to every company. Line and Area apply to period grouping; Category, Branch and Year grouping render as bars, or ranked bars when there are more than eight rows. The popover stays open while options change, closes with Escape or Done, and opens inline under its button on small screens. Export graph downloads the plotted data as CSV; labels hide when crowded and exact values stay in tooltips. The category and branch lists beside the graph follow the chosen Metric and periods; the KPI tiles keep the full filtered scope.

`ccs_payload` now carries amount and record arrays per period and selected year for each company, category and branch, built from the same filtered rows with no new SQL. Company, category and branch sums reconcile to the card totals. No schema, permission, import, export or financial rule changes. Typography stays on the V2.520 KPI scale (9px labels, 10px supporting text, 1px borders, no card shadow).


## V2.585 - Overview without Company Performance, Download Report page 4 (12 October 2026)

The Charges Overview shows three panels: Charges Trend, Category Breakdown and SW / Ocampos Breakdown. Charges Trend fills the left column beside Category and SW / Ocampos stacked on the right; a small Company KPI Cards link under the KPI row opens Branch & Company. Company Performance is removed from the Overview, from the Audit report and from Customize report charts. All Company Breakdown (Branch & Company) and Company KPI Cards are unchanged.

Audit Download Report page 1 shows KPI Summary, Charges Trend and a full-width SW / Ocampos Breakdown. Pages 2 and 3 are unchanged. Page 4 (and following pages, 15 companies per page, 5 cards per row) shows Company KPI Cards: a summary strip (combined amount, active companies, top company, year change or average per active company) and a card per company with rank, share, name, amount, records, branches, share bar, mini trend with peak, category mix stripe and, for two or more selected years, per-year amounts with change. One category legend sits under the grid. Footers show Page X of N for the actual page count. PNG, PDF, PowerPoint and Excel include the added pages; Excel replaces the Company Performance sheet with a Company KPI Cards sheet using the same amount, records and per-year columns.

Report options (Customize report charts > Company KPI Cards): Show (all or with activity), Sort (including biggest increase or decrease for 2+ years) and Mini trend (Monthly, Quarterly, Off). By default the page follows the choices last made on the Company KPI Cards page in the same browser. The existing fit check still stops an unreadable layout. The data comes from `ccs_payload` through `ccs_report_model`; no new SQL, schema, permission or financial rule changes.


## V2.586 - Page-first report options (12 October 2026)

The Audit Download Report options panel is organized by report page instead of one long list of chart settings. Four page cards (1 Executive Overview, 2 Category & Summary, 3 Area & Branch, 4 Company KPI Cards) each state what the page contains. Only one card is open at a time; opening it shows just that page's controls and moves the preview to that page when a current preview exists. Pages with two charts use a Chart selector inside the card.

Everyday controls are always visible: Chart style, Show (Amount, Records, Both) and Values (Total, %, Total + %). Compare by (Monthly or Quarterly), Data (Charges Trend only), Value labels, Order and Colors sit under More options. Page 4 offers Show, Sort and Mini trend. Pages that differ from the dashboard settings show an Edited badge, the panel says how many pages are customized, each page has Reset this page, and the footer Reset restores everything. The old Included sections list is removed because the page cards replace it. Update Preview is pinned to the bottom of the options and shows changes pending when the preview is out of date.

Presentation and interaction only: the same settings objects, report data, rendering, formats, permissions and downloads. No new SQL.


## V2.587 - Adjustment Overview KPI cleanup (12 October 2026)

At Audit's request the Adjustment Report Overview replaces the Records KPI card with Total Quantity as the first card of the Quantity row, mirroring Total SKUs at the start of the SKU row. Quantity row: Total Quantity, Item Qty, Positive Qty, Negative Qty, Total Sum. SKU row is unchanged. Total Quantity equals positive Qty plus absolute negative Qty and supports the existing Total, % and Total + % display switch; its supporting text reads All quantity in current filters. The card keeps the same size, color tint and one-line value fit as its neighbours. Records is no longer listed in the Overview KPI block or in the KPI Summary of Download Report; record counts remain in the other dashboard and report sections. No query, filter, calculation, permission, import or schema change.

V2.587 follow-up: in the SKU row the second card is renamed from Item Qty to Item SKU (Positive + negative SKUs, excludes zero/blank) because it counts SKUs, not quantity; its value is Total SKUs minus zero/blank Quantity SKUs. The note under the KPI rows explains the difference. The SKU row names use SKU wording only because quantity is already shown in the row above. Values and calculations are unchanged.

V2.587 follow-up 2: on the Adjustment Overview the Total SKUs KPI now equals Item SKU (positive SKUs plus absolute negative SKUs) so both cards match, mirroring Total Quantity and Item Qty. Both exclude SKUs whose Quantity is zero or blank; the note under the cards shows how many are not counted. Verified against the 2026 workbook: 178,896 positive plus 174,424 negative SKUs gives 353,320. Only the Overview KPI card and its note changed. SKU columns elsewhere (Adjustment Summary periods, Location, Company, Analysis and percentage bases) still count every encoded SKU row and are unchanged pending a decision on one SKU basis for the whole dashboard.


## V2.588 - Total Records bar on the Adjustment Overview (12 October 2026)

The Adjustment Overview KPI block starts with a slim full-width Total Records bar (icon, label, count and the text Posted records in current filters) above the Quantity and SKU rows. A bar was chosen instead of an extra card so both KPI rows keep five equal cards and the Total Quantity and Total SKUs pairing stays intact. The bar uses the existing KPI tint, border and typography, sits on one line on desktop and wraps on small screens. The count is the existing posted-record total for the current filters. Download Report KPI Summary lists Total Records first; Quantity and SKU row labels are now chosen by grid class instead of grid position. No query, filter, calculation, permission or schema change.


## V2.589 - Ready for Release counts as Completed in Stock Control Jobs Reports (12 October 2026)

In the Stock Control Jobs Reports, a job in Ready for Release (FOR_BRANCH_RELEASE or FOR_BRANCH_RECEIVE) has finished Goldsmith work and is counted as Completed. The Completed KPI, the Completed stage of Workflow Overview, the Completed Job Status filter group and the exported summary rows include these jobs; the Completed KPI note shows how many of them are waiting for release. Ready for Release remains its own KPI and stage, and the operational total in Workflow Overview does not double count it. Goldsmith Workspace and Actual Goldsmith rows show a completed count beside the job count, using the same rule. This is report counting only: Job status, the Branch release step, Billing and Audit gates, the Goldsmith Accomplishments queue and every workflow transition are unchanged, so a Ready for Release job still shows Ready for Release in its own record and list.


## V2.590 - Cleaner Goldsmith Workspace and Actual Goldsmith panels (12 October 2026)

In Stock Control Jobs Reports the Goldsmith Workspace and Actual Goldsmith panels are laid out as compact tables with a header row (Workspace or Goldsmith, Jobs, Share, Completed): name, share bar, bold job count, muted share percentage and a green check chip with the completed count. Numbers are right-aligned with tabular figures and no longer wrap; long names clamp to two lines with the full name in a tooltip. Share hides below 900px and the bar hides below 560px. The Workflow Overview and Job Aging count pills stay on one line. Counts and the Ready for Release completed rule from V2.589 are unchanged; presentation only.


## V2.591 - Adjustment Summary rows and Graph Options (12 October 2026)

The Adjustment Summary graph (Overview and Trends) now shows only the data rows of the selected Graph Data under the graph: Qty shows the Qty row, SKU the SKU row, Records the Records row, and Both shows Qty, SKU and Records together while the graph itself still plots Qty and SKU on separate scales. Hidden rows release their grid space so the label column and period columns stay aligned. All controls (Trend Period, Graph Data, Display, Sort and Colors) sit inside one Graph Options button; beside it a live summary such as Monthly · Qty · Total shows the current choice. The popover stays open while options change and closes on Escape, outside click or the button; on small screens it opens inline full width. The same toolbar element is reused, so Sort and Colors injection, saved choices and Download Report behave as before. Other Adjustment graphs (Analysis, Location, Company) are unchanged. No data, filter, calculation or permission change.


## V2.592 - Period picker for the Adjustment Summary (12 October 2026)

Inside Graph Options the Adjustment Summary adds a Periods checklist under Trend Period, like the Charges dashboard: All, Clear and one checkbox per period (JAN to DEC, or Q1 to Q4). Only the checked periods appear in the graph and in the rows below it, so a single month such as January can be shown on its own. Selections are kept per browser session separately for Monthly and Quarterly, the summary beside the button shows the state (for example Monthly (3 of 12) · Qty · Total) and an empty selection shows a hint. With four periods or fewer the graph keeps a readable width. Qty percentage keeps its documented basis (signed period Qty divided by absolute net Qty across the displayed periods) and is recalculated for the displayed periods; SKU and Records percentages keep their filtered bases. The period data, Dashboard filters, Trend Period links and the other Adjustment graphs are unchanged. Download Report previews and Excel include only the displayed periods of this graph.

V2.592 follow-up: the Adjustment Summary keeps the full panel width when only a few periods are shown (for example four quarters or one month); the earlier narrower width was removed. Bars keep their own maximum width.


V2.593: Inventory Worksheet (IW) rows are no longer imported. They are opening-balance loads (Begbal) with no Alliance Reference Code and made up almost all UNMAPPED rows in the Reason of Adjustment graph. The Inventory importer now skips rows whose Type is Inventory Worksheet; they are counted as skipped rows, not as records. Inventory Adjustment (IA) rows are unchanged. Records already stored stay until Adjustment data is cleared and the workbook is imported again. Define ORDESK_IMPORT_INVENTORY_WORKSHEET as true to import them again.


V2.594: Adjustment Report load management. Prepared period summaries are now built automatically. When the dashboard needs a year whose verified summary is missing or stale (for example after an import), it shows a short "being prepared" state and calls adjustment_prepare_worker.php, which prepares ONE year per call through the existing arm_dims_prepare path (single-flight lock, no overlap with an import that is committing, 60 second cooldown, at most 3 attempts per data revision, then the previous live report is used). Live reports (unprepared or search/status filters) are limited to two at a time database-wide and the filtered live summary has a 90 second statement limit; extra users see a "report is busy" state that retries by itself. Stale totals are never shown and no Adjustment record is changed. System Admin sees a small "Load: source, milliseconds" line on the dashboard and the Server-Timing header carries the source. The manual Prepare button in Dashboard Setup remains. Optional cron: php adjustment_prepare_worker.php.


V2.593 follow-up: while the Inventory workbook is being read, the import progress counts every scanned row (skipped Inventory Worksheet rows included). Before this, the counter only counted imported rows and appeared frozen while the skipped rows were read.


V2.594 follow-up: waiting for the prepared summary can never block Audit. Every waiting card carries "Open the report anyway" (prepare=skip), the page falls back to the previous report by itself after 90 seconds, waiting for a committing import is limited to 90 seconds per data change, and defining ORDESK_DISABLE_AUTO_PREPARE as true turns the whole automatic preparation off. The waiting card names the import batch it is waiting for, and System Admin can press "prepare now" to skip the wait.


V2.595: Import progress counts every scanned workbook row in BOTH phases (reading and saving), because the estimate is the workbook row count. Skipped Inventory Worksheet rows previously left the bar frozen at the number of imported rows (for example 7,832 of 942,258) even though the import was running normally. A commit that started before this patch continues from its saved record count instead of restarting the figure at zero. No import behaviour, record count or total is changed by this; only the progress figure.


V2.596: Dashboard filter options show the plain value (Q1, 2026, SW, RING) instead of appending a record percentage (Q1 - 36.58%). Audit reads shares from the dashboard panels, and the percentages made the long Company, Location, Warehouse and Reason lists hard to scan. The collapsed filter summary follows the same labels. The note under the filters no longer explains percentages. Record shares are still computed by the prepared summary; only the label text changed, and no filtering, total or report value is affected.


V2.597: Adjustment dashboard matches the Charges dashboard layout. Every chart panel header now holds only the title, the sub line, the live state chips and one Graph Options button, exactly like the Charges panels: Company Performance, All Transacting Locations, Type of Adjustment, Reason of Adjustment, Inventory Category Breakdown and SW/Ocampos Breakdown join the Adjustment Summary in using details.adjustment-graph-options, and each panel period checklist moved inside its own popover. The breakdown panels (Reason, Type, Inventory Category, Company) keep ONE row that fits the panel: the columns share the available width, the Prefix/Qty/SKU/Records label column stays pinned on the left while scrolling, and when there are too many groups to stay readable the panel scrolls sideways instead of wrapping into a second band under the value rows. The earlier auto-fit rules that produced the wrapped band were removed. The System Admin load line is no longer printed on the page; the same source and timing stay in the Server-Timing response header. No filter, total, record count or Download Report behaviour changes; every data-summary attribute the export and sort scripts read is unchanged.


V2.598: Adjustment Overview uses the same chart design as the Charges Report. Overview now shows only the KPI Cards, the Adjustment Summary and SW/Ocampos; Type of Adjustment, Inventory Category, Reason of Adjustment, Transacting Location Performance and Company Performance were removed from Overview only and are unchanged in Analysis and in Location & Company. The two Overview charts are drawn by a new Adjustment chart engine (helpers/adjustment_overview.php, assets/adjustment_overview.js, assets/adjustment_overview.css) that offers Bar (default), Horizontal Bar, Line, Semi-donut and Table inside one Graph Options popover together with Trend Period, the period checklist, Graph Data (Qty / SKU / Records / Both), Display (Total / % / Total + %), Colors, Sort and Reset graph. The engine takes its metrics from the payload instead of hard-coding them, draws only values the server authorised, and keeps a metric the server marked unavailable blank instead of showing zero. Each panel publishes what is on screen in data-adj-shown, and Download Report reads that, so the exported rows, metrics and order match the screen. Per-panel choices are remembered per browser. No Charges file, filter, total or record count changes.


V2.598 follow-up: the Adjustment chart plot is now drawn 1:1 in real pixels (view box = measured panel width, fixed 320px height) instead of a scaled box, so it no longer grows taller as the panel gets wider. The axis uses the real low and high of the data so a small negative value next to a large positive one stays visible, the left margin is sized from the widest tick label so a number such as 887,195.32 is never cut off, overlapping ticks are dropped, x labels thin out when there are many groups, and the plot redraws (width-only, debounced) when the panel width changes.


V2.601: Overview charts keep the aligned value rows under the plot, as in the Adjustment Summary and Company Performance panels: one row per metric (Qty, SKU, Records; Both shows all three) with one cell under every column, honouring Display (Total, %, Total + %). When two series share a slot the value labels above the bars are removed so they cannot run into the neighbouring bar; the rows carry the values. The label column is at least 64px so the row names always fit.


V2.602: Overview chart polish. The row-name column under the plot is at least 88px so RECORDS is never clipped, the checklist in Graph Options uses real equal-size 15px checkboxes (a global input rule was enlarging some of them) with wider chips so OCAMPOS is not cut off, and the checklist is titled Groups for group charts and Periods for period charts.


V2.603: Adjustment Summary shows the numbers and percentages above the bars. When two series share a column (Graph Data Both), every bar carries its own number and its own percentage in its series colour (blue Qty, purple SKU, red for negative Qty), so the reader always knows which bar is which. Each line is drawn only if it fits under its own bar (full number, then compact such as 85.1K, then none), so neighbouring labels never touch; exact values stay in the tooltip and in the aligned Qty / SKU / Records rows. The Adjustment Summary now opens with Display set to Total + % (other panels keep Total), and the per-panel browser setting key was renewed so the new default applies once. Extra room is reserved above and below the plot for the second text line.


V2.604: SW/Ocampos on the Adjustment Overview now has Period (Monthly / Quarterly) and a Months / Quarters checklist, so its numbers can be limited to chosen months or quarters, the same way the Charges group panels work. The prepared summary supplies SW/Ocampos by month (group_periods, built in arm_mix_collect and reconciled against the group totals: the months add up to the panel total). Download Report adds the chosen period to the panel subtitle. The Dashboard Panel Standard in DESIGN.md fixes the panel layout for all future dashboard patches.


V2.605: period axes show the covered months (quarters) or the year(s) (months) as a second line under the label.


V2.607: The Analysis and Location & Company chart panels use the Adjustment chart engine and the Dashboard Panel Standard: Company Performance, Type of Adjustment, Reason of Adjustment (Alliance prefixes) and Inventory Category Breakdown. Choosing Quarterly no longer turns every group into its own card: all groups stay in ONE chart and Q1-Q4 are drawn side by side inside each group (one colour per period, a legend, one aligned value row per period), horizontal by default when there are more than eight groups. A new Show periods switch (Side by side / Combined) in Graph Options lets Monthly be compared the same way (up to six periods; more stays combined). Company Summary follows the chart periods and Graph Data through the aov:rows event. Download Report writes one column per period (for example Q1 Qty). The month rows come from the existing prepared summaries (company_periods, analysis_periods), so no total changes.


V2.608: with three or more bars per group (Quarterly side by side) no numbers are drawn above the bars, because the bars are too narrow and the labels piled up; every value is in the aligned rows below (and the tooltip, Table view and Download Report).


V2.609: names on the x axis are no longer cut to ORVIETO TRA... . Long names wrap onto up to four lines inside their own column (9px text when any name needs it, a word wider than the column is broken with a hyphen), neighbouring names never touch, the room under the plot grows with the longest name, and the full name stays in the tooltip. Only text that still does not fit in four lines (very narrow screens) ends with an ellipsis; Horizontal Bar is the better view there.


V2.610: a partial or flattened upload can no longer turn the Adjustment page into HTTP 500. adjustment_report.php loads helpers/adjustment_auto_prepare.php and helpers/adjustment_overview.php only when they exist, the dashboard view loads its own chart helper and shows a short notice in place of a chart if that file is missing, and the automatic-preparation calls are skipped when their helper is missing. cPanel drag and drop of a folder can place files flat in the current directory instead of inside helpers/ and assets/, so patches are now also delivered as a ZIP to be extracted in the site root.


V2.611: (1) Charts are drawn after a tab switch without a reload: the chart engine watches for the dashboard root that adjustment_tabs.js swaps in and draws the new panels, then asks the shared sort script to add its Sort control. (2) Every bar shows its number. Three or more bars per group (Quarterly side by side) write the value vertically above their own bar (below for negative bars), in the series colour, with room reserved above and below the plot so nothing leaves the chart or touches an axis name; with Display = % the number is the percentage. (3) Bar width is now computed so the bars of one group plus their gaps always fit inside the group slot, so groups can no longer overlap.


V2.612: numbers for three or more bars per group (Quarterly side by side) are written flat, not rotated. The numbers of one group sit on staggered levels (one level per series) with a thin line joining each raised number to its own bar, a white halo keeps them readable where they cross a neighbouring bar, long numbers are shortened to fit the group (85.1K) or left to the rows below, and room is reserved above and below the plot. This replaces the vertical text of V2.611.


V2.613: numbers over three or more bars per group no longer collide. They are placed one by one from left to right; each starts beside its own bar and is pushed outward one line at a time until it touches no number already placed (in its group or in a neighbour), a thin line joins a pushed number to its bar, and the room above and below the plot is computed from the final positions. The previous fixed staggering broke when neighbouring bars had different lengths. Checked on the Type of Adjustment numbers from the dashboard: 34 numbers, 0 overlaps, all inside the chart, at 760 to 1180 px, for Qty, Qty + SKU and %.


V2.614: All Transacting Locations, SW/Ocampos Breakdown (Location & Company tab) and Warehouse Summary, Source Summary (Management tab) use the shared chart engine and Graph Options, so every chart panel in Overview, Analysis, Location & Company and Management follows the Dashboard Panel Standard (Chart Type, Period, Months/Quarters, Show periods, Groups, Graph Data, Display, Colors, Sort, Reset graph, aligned value rows). The collector now supplies those groups by month (breakdown_periods; the months add up exactly to each panel total), long lists such as every location scroll inside the panel, and Quarterly draws Q1-Q4 side by side. Only Trends (a table, not a chart) and the KPI cards keep their own layout.


V2.615: when there are too many groups for a Bar or Line chart to stay readable (under about 40px per group, for example every transacting location), the panel shows the same data as the scrolling Horizontal Bar list, says so in a short note and in the chips (Horizontal Bar (many groups)), and the user chooses fewer groups in the Groups checklist to get the bars back. Before, 60 locations produced an unreadable smear of one-letter-per-line numbers and crowded names.


V2.616: a Bar or Line chart keeps the type the user chose. With many groups (for example 79 transacting locations) every group keeps a minimum slot (52px, or 13px per bar plus 10px when several bars share a group), the chart is drawn at the width it needs and scrolls sideways inside its panel, the value rows under it are as wide and scroll with it, and the Qty / SKU / Records names stay pinned on the left. The automatic switch to the Horizontal Bar list of V2.615 is removed; a quiet hint says to scroll or pick Horizontal Bar. Charts that fit the panel are drawn exactly as before.


V2.617: bars of the Bar chart type are 3D in the Adjustment Report and the Charges Report. A new Bar style choice in Graph Options (Extruded 3D by default, Deep block 3D, Floor grid 3D, Flat) is shown while Chart Type is Bar. A bar is a front face, a darker right face and a lighter top face in flat fills (no gradients); the depth is never more than half the bar width, the room for it is added above and to the right of the plot so numbers, names and the value rows keep their positions, and the collision-free number placement counts the depth. Adjustment: assets/adjustment_overview.js (bar3d). Charges: assets/charges_overview.js draws the faces after every fit from the final rect geometry (decorateBars3d), so they match after resizes. Download Report pictures are built from the live panels, so they show the same 3D; the audit report plots use the same faces. Horizontal Bar lists and the mini bars of Company KPI Cards stay flat. Flat reproduces the previous geometry exactly (checked).


V2.618: Semi-donut charts are 3D in the Adjustment Report and the Charges Report. A separate Donut style choice in Graph Options (Tilted 3D by default, Face-on 3D, Deep block + floor 3D, Flat) appears only while Chart Type is Semi-donut; Bar style appears only for Bar. The ring is tilted, extruded with darker flat-colour copies, lit by a thin light edge and, for Deep, set on a floor shadow. Percentages, dash lengths, centre labels and legends are unchanged; Flat reproduces the previous drawing. The choice is remembered per panel, Reset graph restores Tilted 3D, and Download Report shows the same 3D from the live SVG.


V2.620: Dorm module. dorm.php (views list, dashboard, records, import), helpers/dorm.php (schema, native XLSX reader, import batches, aggregations), helpers/dorm_overview.php (dorm_panel on the shared Adjustment chart engine), assets/dorm.css and assets/dorm.js. Registered as DORM in ordesk_module_catalog(); the sidebar link sits in the Admin Office menu. Download Report accepts module "dorm" (workspaces overview, occupancy, collections) via helpers/dashboard_report_export.php and dashboard_report_authorize.php.


V2.619: every Charges Report chart panel has a Peso sign (₱) ON/OFF choice in Graph Options. OFF removes only the ₱ glyph from that panel (axis, bar/line labels, value rows, tooltips, table view, semi-donut centre label) and from its Download Report picture; digits, K/M/B, decimals, minus signs and % are unchanged. Default ON reproduces the previous output exactly (checked). The choice is remembered per panel and Reset graph restores ON. The top KPI cards and the Audit Matrix Summary are not panels and keep the sign.


V2.620: the Overview KPI strip and the Company KPI Cards page also have a Peso sign (₱) ON/OFF switch. One browser preference (ordesk.kpiPeso.v1) is shared by both, so the choice made in one place applies in the other and is remembered. OFF hides only the glyph (cards, compact figures, detail panel, comparisons); amounts, records and percentages are unchanged. Company KPI Card pictures in Download Report follow the same preference. Default ON is unchanged. The chart panels keep their own per-panel Peso sign switch (V2.619).


V2.621: Download Report for the Charges Report is a slide deck. Every panel is its own full 16:9 slide (1920x1080 stage rendered at 1.5x, JPEG q92 inside PowerPoint/PDF/JPEG so a deck stays a sensible size); the slide has no header, filter line, footer or page number - the panel title and chart fill it. Filters, generated-by and time go to the PowerPoint notes. PowerPoint is the preselected format for Charges, with PDF, JPEG and Excel still available; long Branch / Area / Summary lists continue on the next slide (up to three columns per slide). Other Charges tabs export their selected sections one per slide when PowerPoint or JPEG is chosen. The server accepts jpg and allows pptx for any Charges workspace.


V2.622: report slides are checked for layout before capture. The KPI slide is a 3 x 2 grid of large cards (amounts no longer run into the next column). Every slide is measured at natural size; if any text overlaps or is cut by its column, the layout is widened until clean, and sparse slides are enlarged to fill the stage. A slide that is still too dense is split in two instead of shrinking the text. Company KPI Cards show 8 per slide; slide tables, bars and gauges have their own large typography. Verified in a real browser layout engine with 12 data variants (1-2 years, long names, 79 groups, negatives, peso OFF, both metrics, horizontal and table types): 0 overlaps, 0 clipped values.


V2.623: bar value labels in Download Report charts are drawn after all bars (never hidden behind a bar), with a white halo; total and share stack above the bar (below a negative bar), and neighbouring labels that would touch are staggered. Checked in a real browser with 12 months, two metrics, Total + % and negative values.


V2.624: Adjustment Report colours work in Quarterly/Monthly side-by-side charts: Graph Options > Colors shows one picker per displayed period (Q1..Q4 or the ticked months) instead of the four metric pickers, which stay for combined charts. Colours apply live while dragging, are remembered per panel (Monthly and Quarterly keep their own sets), Reset colors clears both, and Download Report receives them. The Adjustment Trends tab now draws its summary with the same universal chart engine as Overview (Chart Type, 3D Bar/Donut style, Colors, Sort, Reset); the old period-card summary was removed from the page.


V2.625: Charges group panels have both a standing Bar and a lying Horizontal Bar (plus Line and Table). Branch / Section and Area panels open as standing Bar. In a Monthly/Quarterly comparison with more than six periods each branch is ONE bar (total of the ticked periods); with six or fewer periods the branch becomes a small group of bars. Many branches scroll sideways inside the panel (56px per slot) with the axis numbers kept at the axis, and names under every bar. New Graph Options: Show (Panel default / Top 10 / Top 20 / All) and, for Horizontal Bar, Total per branch / Every period. Value Labels ON/OFF now also controls the amounts above bars; zero bars carry no label in ranking plots. The option labels no longer ignore the hidden attribute (Bar style / Donut style showed on other chart types).


V2.626: Branch / Section Performance and Area / H.O show ALL branches in the panel by default: the ranking wraps into rows of 10 standing bars (fewer per row when each branch has several period bars) on one shared scale, with a row caption (#1-10, #11-20 ...), amounts on top, no sideways scrolling. With many branches the bars are always the total of the ticked periods; with 12 or fewer branches and 6 or fewer periods each branch is a group of period bars. Show: All / Top 10 / Top 20 / Top 50. The Trends panel no longer cuts at Top 10. The Period values table is drawn once and still lists every period.


V2.627: (1) Value Labels OFF hides only the AMOUNT written on top of bars and points; the numbers on the side axis stay, and the percent (Display % or Total + %) still shows on the bars. The export follows the same rule. (2) The Table chart type of group panels in a Monthly/Quarterly comparison is a pivot: Group | Q1 | Q2 | Q3 | Q4 (or JAN-DEC) | Total | Share, with rank, sticky header, sticky Group column and Total row; two years give a column group per year; the Show choice (All / Top N) also applies to the table; Amount and Records stay separate tables; the Period values table uses the same pivot.


V2.628: Charges bar and line charts have a Side axis choice (Amount | %) under Display. Display and Value Labels only change what is written on the bars, points and tables; the side axis and the bar heights follow Side axis. Default Amount: with Display % and Value Labels OFF the bars show the percent while the numbers on the side stay in amounts (or records). Side axis % draws the bars by share and shows % on the side. Saved per panel, Reset graph restores Amount, and Download Report follows the same choices.


V2.629: (1) Every dashboard panel (Charges and Adjustment) has a Year row in Graph Options: chips for every year with data, the current selection pre-selected, Apply reloads the dashboard with the chosen year(s) (two or more years compare) and keeps every other filter, the tab and the panel position. It is a page-wide filter, written by assets/dashboard_year_switch.js from data-year-switch on the dashboard root. (2) Tables highlight the highest value: in each row the highest of the comparable columns (period or year columns of one metric), or the highest of each column when every column is a different metric (Adjustment Qty | SKU | Records); zeros and rows where every value is equal are never highlighted. Highlight highest ON/OFF in Graph Options (default ON, saved per panel, Reset graph restores ON). Download Report tables follow the same rule.


V2.630: Branch / Section style tables (pivot) in a Monthly/Quarterly comparison: the Sort setting now works (the sort value is the first year total of the ticked periods, and Default order means Highest to Lowest in these group panels); click a column header to sort by it (descending, ascending, clear) with an arrow; a funnel in every column header filters by Only with activity, Above amount, or Top 10/20 of that column, with a counter (x of N shown) and Clear filters and sort; two years are separated by a spacer column with a blue (first year) and grey (second year) header tint; with Total + % the percent sits under the amount in a smaller line. Sort and filters are saved per panel and Reset graph clears them.


V2.631: (1) Category Breakdown draws one card per category: a single 3D gauge (first-year share, amount in the middle, records under it) and, below it, one row per year with its quarters or months as small bars and amounts in the year colour (the highest period highlighted); the separate gauge per year is gone. (2) Year colours are universal: 2026 blue, 2025 orange, then teal, purple, brown, pink (editable in Colors; saved choices are kept), also in Download Report. (3) SW / Ocampos Breakdown (Bar, comparison) puts the groups side by side with a divider and the group name under each cluster, the periods inside each group and the older year first inside each period, coloured by year; many bars hide the amount labels (axis and tooltips stay); Colors shows year pickers for Bar and group pickers for Line.


V2.632: SW / Ocampos Breakdown (Bar) with ONE year selected colours the bars by group (SW and OCAMPOS each have their own colour, changeable in Graph Options > Colors); with two or more years the bars are coloured by year and the groups are named under their cluster.


V2.633: Category Breakdown has one colour picker per year in Graph Options > Colors (next to its category pickers); the gauge rows, the legend chips and the mini bars follow it, it is saved per panel and Reset colors restores the defaults.


V2.634: with the peso sign OFF, Charges amounts on bars, points, category cards, gauge centres and the side axis are written in full (239,035) instead of compact (239K); with it ON they stay compact. Download Report follows the same rule.


## V2.644 Audit Calendar - Calendar tab
audit_calendar.php renders the Calendar workspace from the same rows as the Schedule tab (acal_load_rows then acal_apply_filters) and embeds them as JSON (acal_calendar_payload) for assets/audit_calendar.js, which draws Month / Week / Agenda / Year and the drawers on the client. Saving uses the existing save_entry / delete_entry handlers (acal_save_entry, acal_delete_entry); the new close_report action (acal_close_report) only sets the Closed Report Date. acal_row_status uses acal_add_working_days for the report due date. No schema change.

## V2.702 Audit Calendar assigned staff display
Calendar event labels use the distinct assigned physical/reporting staff names. acal_calendar_payload prefers explicit employee-ID assignment name_snapshot values (including former staff); blank snapshots may resolve only through the exact ACTIVE Directory ID, otherwise saved historical schedule names are retained. No automatic identity matching or assignment writes. Optional full branch names are read from the existing Audit branch catalog master-table candidates; missing/conflicting names stay unavailable. Click details show Branch name, Branch code, Assigned staff, Physical count and Reporting. Month/Week/Agenda/day lists share assignment labels; Year remains a density overview with the same day details. Schema, filters, permissions, Schedule/Report and save/import flows are unchanged.

## V2.646 Audit Calendar - Report tab and importer

- `helpers/audit_calendar.php`: `acal_parse_branch_sheet` reads BRANCH INVENTORY SCHEDULE (dates as Excel serials, dotted text or two dates in one cell; Status; rows without Month are ignored); `acal_parse_workbook` falls back to the older MONTHLY / QUARTERLY sheets; `acal_create_batch` takes the year from the dates when 0 is passed. `acal_branch_inactive` and `acal_apply_filters` drop CLOSED / CL / NOT OPEN rows. `acal_working_days_between` and `acal_add_working_days` skip Saturday and Sunday (`acal_holidays()` is the place to add holidays). `acal_report_data` returns the KPIs, trend months, areas, workload, timeliness buckets and QTR pivot for the filtered rows.
- `audit_calendar.php`: workspace `report` (the old key `coverage` opens it) renders the panels inside `div.adjustment-dashboard#acalReportContent` and passes them through `odr_register_html` with module `audit_calendar`, so the shared Download Report dialog signs and lists the sections.
- Download Report: `helpers/dashboard_report_export.php` (`odr_workspaces` knows `audit_calendar` -> `report`), `dashboard_report_authorize.php` (module `AUDIT_CALENDAR`), `assets/dashboard_report_export.js` (module whitelist; KPI labels without the Quantity prefix when the grid has `data-label-plain`). Excel and PDF read each panel's table; the Inventory Trend keeps its calculation table in the page for that reason.
- `assets/audit_calendar.js`: Trend IIFE draws the stacked bars with DOM elements (so PNG capture works) and rebuilds the calculation table for Monthly / Quarterly.

## V2.647 Audit Calendar - Report chart engine

- `audit_calendar.php`: Report workspace renders only the shell (Download menu, filter shell, KPI panel, five `section.panel[data-w]` cards with Graph Options markup) and a JSON block `#acalRepData` produced by `acal_report_rows()` (one compact row per active slot: month, area, company, state C / R / P / N, working days to close, physical and reporting names). The Calendar filters do not apply to the Report.
- `assets/audit_calendar.js`: the Report IIFE is the Charges Monitoring chart engine ported from the approved mockup (drawPlot, bars3d, drawRows, drawTable, gauge3d); KPIs, options and charts are drawn in the browser from the JSON. Each card also keeps a hidden `table.acal-export[data-export-only]` with the numbers behind the chart; the shared Download Report reads it (Excel, PDF) and `visualCards` removes it from PNG cards. The export context filters are refreshed whenever a Report filter changes.
- `helpers/audit_calendar.php`: `acal_auditor_aliases()` = built-in spellings + Settings list (`acal_load_aliases($conn)` once per request); `acal_report_rows()`.
- Settings: Import Excel page, Auditor name aliases (action `save_aliases`, manage permission, CSRF).

## V2.668 - Shared report layout preparation (16 October 2026)
assets/dashboard_report_export.js keeps fit/ready/partitionVisual/keepTableLabels in ORDESKReportStage. Measured availableHeight and fitGauges allocate internal content space. Existing pivot-table year/period partition helpers are shared by live and Custom Sections paths. Category period/group and stacked-year partitions operate on report-only DOM copies. Excel still reads the original authorized snapshot; no query, data or authorization change.
Audit live/fallback/company captures and generic visual captures retain font/overflow/overlap checks. Layout failures are collected over the remaining deck; no partially validated deck is cached for download. After the first failure, remaining cards receive layout checks without additional rasterization. PNG/JPEG/PPTX/PDF continue using cached page images from the shared stage.
# V2.679 - Charges export snapshot contract

`assets/charges_overview.js` publishes applied panel state and shares pivot filtering/sorting with the exporter. `assets/dashboard_report_export.js` captures settings, filtered graph choices, workbook options and the applied URL before rendering. Hidden tabs use `ordesk_ro=1` and replay captured settings/data through `cov:report-settings`; browser/session failures reject preview generation. Native chart rendering is reused for report overrides, with measured stage space and source-font-aware scale. Fonts/images settle before capture. Cached visual pages feed PDF/JPEG/PowerPoint without a second render when only the container format changes. Source fingerprints reject stale previews; busy/cancellation checks prevent duplicate or late downloads. Numeric workbook cells remain numeric, text cells use inline strings, and percentage columns use percentage formats. No database migration or new export endpoint is introduced.


## V2.697 - Barcode feedback boundary (22 October 2026)
`helpers/barcode_feedback.php` provides checked prepared queries, schema availability checks (no GET DDL/backfill), receipt-bound initialization, cumulative submissions/reviews, effective-role access, private evidence storage and list context. `helpers/barcode_feedback_view.php` renders the existing Barcode detail panel; `assets/barcode_feedback.js` uses delegated form/list handlers, AJAX errors retain selected files, and dirty forms pause shared page synchronization. The no-JS retry preserves scalar drafts and explicitly asks for photo reselection. `assets/barcode_feedback.css` scopes existing ORDESK colors/components to responsive feedback/list layouts.
V2.698: `pouch_delivery.php` owns a pouch-first delivery transaction: receipt/receiver/branch, pouch completion, checked Stock/Barcode delivery synchronization/history, activity audit and a durable feedback-required marker in the new barcode receipt's existing verification_note. The marker and a BARCODE_FEEDBACK_DUE activity entry are written only for actual canonical barcode contents. No feedback table/activation/storage check gates delivery. After commit, `bfi_recover_pouch()` owns a separate transaction; failure leaves a verified, visible, recoverable obligation. `barcode_sync_pouch_status()` only synchronizes delivery. Explicit `barcode_feedback_retry` POST inside Barcode Requests verifies effective manage/branch rights, CSRF, unique original receipt, request/pouch and canonical quantity before inserting missing tasks. Pouch/request locks, task PK and existing retry keys preserve evidence and prevent duplicate tasks/revisions/events. No GET repair/DDL or historical backfill. Existing task states remain readable when other feedback tables are unavailable; absent tasks derive pending/legacy/review state from verified receipt data, never absence alone. Activation remains immutable; marker eligibility outranks a late migration watermark. `helpers/pouch_contents.php` strict reads, V2.696 search and shared automatic state are unchanged. Failed delivery writes still roll back. Notifications retain their task/revision identities. Archived completed pouches remain usable; permanent deletion also retains pending recovery obligations.
Evidence is stored outside both DOCUMENT_ROOT and application root, defaulting to a sibling `ordesk-private/<app-path-hash>/barcode_feedback` directory of DOCUMENT_ROOT. An optional absolute `ORDESK_BARCODE_FEEDBACK_STORAGE` overrides it, still requiring an outside-web-root location. The PHP service account needs write/read access there. `barcode_feedback_photo.php` enforces login, STOCK_REQUESTS access and request ownership before streaming. No direct evidence URLs or business data are packaged. Uncertain commits retain possibly committed images; uncommitted files are removed on known pre-commit failures. Deployment must pause receiving/submitting while SQL/files are changed. Local application/SQL/browser tests are intentionally not run.

Feedback/receipt saves verify participating tables use InnoDB before beginning a transaction; an incompatible legacy engine blocks the save with an administrator-setup message instead of implying atomic rollback. No automatic engine conversion is performed. Activation uses receipt IDs rather than session-dependent timestamp comparisons.
Pouch archive/restore writes compare the expected source state so a stale operation cannot overwrite a concurrently committed Branch receipt.

## V2.699 - Shared feedback compatibility boundary (22 October 2026)
Confirmed using installed metadata and PREPARE-only analysis: MariaDB 10.4.32 rejects both V2.698 list/retention statements with errno 1267 / HY000, Illegal mix of collations, at ds.linked_request_no=br.request_no (snapshot general_ci versus request unicode_ci). The optional five feedback tables are absent locally; that separately explains readiness failure, not error 1267. No application request/business SELECT execution, migration or business mutation was performed. Hosting state is uninspected.
`bfi_sql_text()` normalizes cross-table/combined feedback comparisons explicitly. Shared eligibility uses stable snapshot precedence, scoped aliases, whole-quantity/duplicate checks and parameterized request/branch scope. `bfi_query` records read/write plus prepare/bind/execute/result phase, errno/SQLSTATE, query fingerprint and caller; quoted values are redacted, and no raw SQL/bound values/stack trace reaches ordinary UI. Only actual table-not-found (1146) establishes absent tasks; denied/incomplete/unavailable reads remain unknown. List/detail/notification callers consume explicit nullable read results; failed optional reads do not masquerade as an empty dataset. Retention requires readable complete setup and fresh checks under the pouch lock; orphan submissions/reviews also retain their linked pouch and prevent missing-task recreation. Receipt synchronization, durable marker, activation, independent recovery, transition/version/idempotency/actor guards remain intact. Historical photos do not depend on activation/review readiness. Shared live snapshots carry availability through custom access filtering and client badges, and revisions include receipt/setup/canonical sources. Static/syntax/metadata/PREPARE/package checks do not establish runtime behavior.


## V2.704 - Audit field operations (23 October 2026)
Audit Calendar now defaults effective AUDIT STAFF to My Audit Schedule; effective ADMIN or AUDIT TC/MANAGER retains coordinator workspaces. `helpers/audit_field_operations.php` implements explicit link resolution and assignment ownership, `audit_field_api.php` exposes authenticated no-store list/detail/history/diagnostics reads and CSRF-protected updates, and `helpers/audit_field_view.php` plus scoped assets provides the smartphone interface. Calendar drawers mount independent employee progress. A single append-only `audit_cal_field_events` table derives current activity from the latest per-inventory/per-employee event; schedule row locks, expected-event versions and unique request keys serialize writes and retries. Actual admin actor and effective user are recorded separately, using established sessions without granting actor privileges. Historical snapshots survive schedule deletion/import replacement; relational ownership is checked under locks instead of cascading FKs. No notification triggers or report-calculation changes.


## V2.705 - Audit account links and schedule recovery (23 October 2026)
V2.705 adds reviewed existing-account links in helpers/audit_account_linking.php through audit_team.php and Admin User Control, reusing stable audit_personnel_links IDs/code/unique constraints. Effective TC/Manager remains Staff-only; genuine Admin may link Audit staff/TC/Manager; acting Staff cannot manage links. Transactional snapshot review, explicit reasoned corrections and strict actual/effective actor logs preserve history and revoke stale sessions. Staff schedule shell server-renders initial state; API/asset/config failures have bounded recovery. No schema or report/KPI/notification change.
