# ORDESK SYSTEM — SCHEMA.md

> **Document role:** Database/data-contract guide for ORDESK.
> **Reviewed against:** the included database export plus current runtime `CREATE TABLE IF NOT EXISTS` / additive schema code on 2026-09-22.
> **Important:** ORDESK performs runtime additive schema upgrades. Always inspect current module `ensure/create` functions before writing destructive migration SQL.

## 1. Database Conventions

- Engine: InnoDB for operational tables.
- Charset: `utf8mb4` (many newer tables explicitly use `utf8mb4_unicode_ci`).
- PHP timezone: `Asia/Manila`.
- MySQL session timezone: `+08:00`.
- Primary keys are generally integer/bigint auto-increment IDs.
- Business references (`job_no`, `request_no`, `pouch_code`, etc.) are unique when they identify a record externally.
- Mutable operational tables generally have `created_at` + `updated_at`.
- Workflow history is stored in separate `*_logs`, `*_history`, movement, or audit tables.
- Money/precise quantities use `DECIMAL`.
- New schema changes should be additive and backward compatible.

---

## 2. Identity, Access, Security, and Platform Tables

### `users`

Canonical user/account table.

Key fields:

- `id`
- `full_name`
- `email` (unique)
- `password_hash` (legacy `password` column may still exist)
- `role`
- `department`
- `branch`
- `sc_tag`
- `status`
- timestamps

Do not create a second user identity table for a new module.

### `ordesk_user_module_permissions`

Per-user module overrides.

- `(user_id, module_key)` unique
- `access_level`: `NONE`, `VIEW`, `MANAGE`
- `granted_by`

### `ordesk_session_registry`

Tracks sessions and administrative/open-workspace context.

Key fields: `session_key`, `user_id`, `actor_admin_id`, `mode`, `ip_address`, `user_agent`, `started_at`, `last_seen_at`, `revoked_at`.

### `ordesk_admin_mode_audit`

Audit trail for System Admin/MIS workspace-access actions.

### `login_attempts`

Login throttling/rate-limit state and attempt metadata.

### `ordesk_security_events`

Security event log.

### `ordesk_notification_reads`

Persistent notification read/acknowledgment state.

### `activity_logs`

General system activity log used by operational modules.

---

## 3. Pouch Delivery Domain

### `pouches`

Primary pouch record.

Key fields:

- `pouch_code` unique
- `status`
- `archived_status`
- `source_branch`
- `target_branch`
- `current_branch`
- `notes`
- creator/updater/sender/canceller/archive actor fields
- `sent_at`, `cancelled_at`, `archived_at`
- PMMD pickup/handover actor/email/timestamps
- timestamps

Observed status vocabulary includes:

`DRAFT`, `FOR_PMMD_PICKUP`, `IN_TRANSIT`, `HANDED_OVER`, `SENT_TO_SM`, `IN_STORAGE`, `FOR_RECEIVE`, `IN_USE`, `COMPLETED`, `CANCELLED`, `ARCHIVED`.

### `pouch_items`

One-to-many pouch contents. Core fields include `pouch_id`, `pouch_code`, source/item/category/quantity, attachment metadata, and actor. Current runtime code may add linkage fields for Stock/Barcode requests; inspect current schema ensure before manual migration.

Relationship:

```text
pouches 1 --- N pouch_items
```

### `pouch_receipts`

Receive evidence/history per pouch.

Key fields include:

- `receipt_no` unique
- `receive_mode`
- `pouch_id` / `pouch_code`
- `receiver_name`
- receive date/time/timestamp
- receiver user/role/branch
- legacy `signature_data_url`
- verification method/code/note

New receive workflow stores Receiver ID Number through current verification fields while preserving legacy signature compatibility.

### `pouch_dispatch_items`

Dispatch snapshot used to preserve item state during dispatch/synchronization.

### `pouch_item_save_batches`

Batch/dedupe support for saving pouch items.

---

## 4. Jobs / Quotation / BackJob / Goldsmith Domain

### `job_tickets`

Central record for Jobs, Quotations, and BackJobs.

Key identity/context fields:

- `job_no` unique
- `ticket_type` (`JOB`, `QUOTATION`, `BACKJOB`)
- `request_branch`
- creator/updater identity
- attachment metadata

Customer/reference fields:

- `staff_name`
- `concern_type`
- `source`
- `customer_name`
- `contact_no`
- `rr_no`
- `alliance_no`
- `lwf_from_no`, `lwf_to_no`

Item/service fields:

- `item_category`
- `item_quantity`
- `items_description`
- `job_services_breakdown`
- `jobs_description`
- `code_services`
- resize fields
- Goldsmith fields
- due date

Commercial/payment fields:

- `price`
- `payment_status`
- `initial_payment`
- `balance`
- `invoice_no`
- `billing_status`, billing actor/date/remarks
- `partial_payment_stage`

Audit/processing/release fields:

- `audit_status`, audit date/remarks/actor
- Stock Management receive/release fields
- Goldsmith completion/process/status fields
- final white-copy fields
- branch receive/release/customer release fields

Quotation link fields:

- `source_quotation_id`, `source_quotation_no`
- `converted_job_id`, `converted_job_no`, `converted_at`
- quotation approval/remarks/cancellation fields

BackJob/no-charge fields:

- `backjob_charge_type`
- `backjob_no_charge_reason`, `backjob_no_charge_note`
- `no_charge_reason`, `no_charge_note`

Main workflow field: `status`.

### `job_ticket_logs`

Append-only Job/Quotation/BackJob history: action, old/new status, details, actor, timestamp.

### `job_payment_updates`

Separate branch/payment proof submissions.

Key fields: `job_id`, `job_no`, ticket type/branch, amount/date/method/reference/transaction ref, proof file, remarks, status, reported/reviewed actor/date/remarks.

### `job_billing_approval_actions`

Stores before/after JSON snapshots for controlled reversible Billing approvals. This table exists specifically to avoid unsafe “guess and overwrite” rollback behavior.

### `goldsmith_accomplishments`

Goldsmith accomplishment/progress records.

### `job_goldsmith_transfers`

Tracks Goldsmith transfer/routing actions.

### `job_goldsmith_support_sessions`

Tracks special support/handling sessions such as the SW Asia/OMOA support flow.

---

## 5. Stock Request / Inventory Domain

### `stock_requests`

Header table.

Key fields:

- `request_no` unique
- `request_type`
- `branch`
- requester identity
- `purpose`
- `status`
- Manager action fields
- Stock action fields
- Admin action fields
- `pouch_id`, `pouch_code`
- cancel/completion fields
- timestamps

Observed request types include `BRANCH_MATERIAL`, `BRANCH_SOLUTION`, `STOCK_REPLENISHMENT`.

Observed states include `DRAFT`, `PENDING_MANAGER_APPROVAL`, `SUBMITTED`, `STOCK_PREPARING`, `READY_FOR_POUCH`, `IN_POUCH`, `IN_TRANSIT`, `COMPLETED` plus exceptional/cancel states implemented by the module.

### `stock_request_items`

Line items:

- `request_id`
- `item_code`, `item_name`
- `unit_type`, `size_ml`
- `requested_qty`
- `approved_qty`
- `released_qty`
- `received_qty`
- manager decision/reason

**Data rule:** requested quantity is not the same field as fulfilled quantity.

### `stock_request_logs`

Append-only request history with actor/source.

### `stock_inventory`

Current inventory balances by unique `item_code`.

Key fields: name/unit, `on_hand`, `reserved`, `last_movement_at`.

### `stock_inventory_movements`

Ledger for every inventory quantity/reservation change.

Key fields:

- inventory/item references
- optional request/request-item/pouch links
- `movement_type`
- on-hand/reserved before/change/after values
- note/actor
- `dedupe_key` unique

### `stock_inventory_adjustments`

Explicit administrative inventory correction records with adjustment number, before/new quantity, type/quantity, reason, reference request, admin/target user, IP/user agent, and linked movement.

---

## 6. Barcode Request Domain

### `barcode_requests`

Key fields include request/reference, branch, barcode label context, quantities, date needed, notes, attachment metadata, correction metadata, status, requester/Stock actors, pouch link, receive/cancel timestamps.

Observed states include `NEW`, `PREPARING`, `NEEDS_CORRECTION`, `READY`, `IN_POUCH`, `IN_TRANSIT`, `RECEIVED`, `COMPLETED`, `CANCELLED`.

### `barcode_request_logs`

Append-only Barcode Request workflow history.

Barcode requests may link into `pouch_items`; preserve idempotent synchronization.

---

## 7. Stock Reimbursement Domain

### `stock_reimbursements`

Header fields:

- `reimbursement_no` unique
- `purchase_date`
- requester identity
- `total_amount`
- reason/note
- receipt original/stored path/MIME/size
- `status`
- returned stage
- Manager action fields
- Admin Office action fields
- completion/timestamps

States include `PENDING_MANAGER_APPROVAL`, `PENDING_ADMIN_OFFICE_APPROVAL`, `RETURNED_FOR_CORRECTION`, `APPROVED`, `DECLINED`.

### `stock_reimbursement_items`

Line items: description, quantity, unit, supplier/store, amount.

### `stock_reimbursement_logs`

Append-only status/action history.

---

## 8. Display Assets Domain

### `display_assets`

Primary asset registry.

Key fields include:

- `display_code` unique
- `base_code`
- `sc_tag`
- `asset_type`
- `status`
- `current_location`
- `assigned_branch`
- create/assign/branch receive/return/SM receive actor/timestamps

Primary states: `IN_STORAGE`, `IN_USE`, `FOR_RETURN`, `FOR_RECEIVE` (plus deletion/history handling where implemented).

### `display_asset_logs`

Append-only display asset history.

---

## 9. Billing / BSR / Booklet / Card Domain

### `billing_tickets`

Shared Billing/BSR header table.

Key fields: `ticket_no`, creator, `sender_branch`, `receiver`, `status`, remarks, updater/completion, and current `ticket_type` discriminator (for example `GENERAL`, `BSR`, form-request variants as implemented).

### `billing_ticket_items`

One-to-many Billing request item rows with particulars/details/date and optional attachment metadata.

### `billing_ticket_attachments`

Multiple attachments used by BSR/current Billing workflows.

### `billing_history_logs`

Append-only Billing/BSR history.

### `billing_card_tickets`

Sales Payment Approval header. V2 405 retains existing legacy columns and adds header-level amount/payment-summary fields for new payment-routing requests:

- `si_number` - Sales Invoice/reference number.
- `original_amount` - amount before discount.
- `discount_percentage` - numeric discount percentage from 0 to 100.
- `discount_amount` - server-calculated discount value.
- `final_amount` - server-calculated amount payable after discount. Legacy-compatible `amount` is also populated with the final amount for V2 405 rows.
- `payment_type` - `SINGLE` or `SPLIT` for V2 405.
- `mode_of_payment`, `mode_of_payment_other`, `terms_of_payment`, `attachment_path`, `attachment_name` remain compatibility/summary fields; the child payment table is authoritative for V2 405 payment details.
- `approval_flow` - `PAYMENT_ROUTING` for V2 405; `ADL_APPROVAL` identifies V2 403/V2 404; older rows remain `LEGACY_BILLING`.
- `adl_status` and ADL decision fields remain for compatibility/summary use.
- `status` - V2 405 overall state: `PENDING_APPROVAL`, `PARTIALLY_APPROVED`, `APPROVED`, or `DECLINED`. Legacy statuses remain supported.
- `created_at` - authoritative submission timestamp.

### `billing_card_ticket_payments`

One-to-many payment components for V2 405 Sales Payment Approvals. Important fields:

- `ticket_id`, `ticket_no`, `sort_order` - parent and display ordering.
- `payment_method` - `CASH`, `CARD`, `BANK TRANSFER`, or `OTHER`.
- `amount` - this component's share of the final amount.
- `card_term` - required only for CARD: `STRAIGHT`, `3 MONTHS`, `6 MONTHS`, `9 MONTHS`, `12 MONTHS`.
- `other_method` - required only for OTHER.
- `approval_group` - normally `CASH_APPROVER` or `ADL_APPROVER`.
- `approval_status` - `PENDING`, `APPROVED`, or `DECLINED`.
- `decision_by`, `decision_by_email`, `decision_at`, `decision_remarks` - immutable normal-workflow decision audit metadata.
- `attachment_path`, `attachment_name` - required at the application layer for every V2 405 component.

The sum of component `amount` values must equal the parent `final_amount`. Overall parent status is derived from child approval statuses.

### `billing_card_approval_approvers`

Configurable Sales Payment Approval routing membership. `user_id + approval_group` is unique. `active=1` marks current members. Initial bootstrap attempts to map Mam Angel/Mam Alice to `CASH_APPROVER` and Mam Cherry to `ADL_APPROVER`. For ADL only, if there is no explicit active `ADL_APPROVER` mapping, active STAFF/MANAGER users whose department is `ADL` receive fallback decision authority so new CARD/BANK TRANSFER/OTHER requests remain actionable. Once System Admin saves one or more explicit active ADL mappings, those mappings become authoritative and non-selected ADL users are view-only.

### `billing_card_ticket_comments`

Append-only Billing comment thread shared with Branch and relevant approvers. Important fields: `ticket_id`, `ticket_no`, `comment`, creator identity/role/department, and `created_at`. Do not overwrite earlier comments.

### `billing_card_ticket_logs`

Append-only Sales Payment Approval audit history for submission, per-payment decisions, derived overall status changes, Billing comments, and legacy transitions.

### `booklet_invoice_types`

Master list of Booklet invoice types.

### `booklet_used_submissions`

Used-booklet verification record: reference, branch, invoice type, start/end series and numeric ranges/count, attachment, status, correction and verification metadata.

States: `FOR_VERIFICATION`, `RETURNED_FOR_CORRECTION`, `VERIFIED`.

### `booklet_requests`

New-booklet request header with requested/released quantity, notes, status, actors/timestamps.

States include `PENDING`, `PARTIALLY_RELEASED`, `RELEASED`, `COMPLETED`, `CANCELLED`, `ISSUE_REPORTED` as used by the workflow.

### `booklet_request_ranges`

Specific issued booklet series ranges linked to a request, including issue/receive actor/timestamps.

### `booklet_history`

Unified history for Booklet entities.

---

## 10. Admin Office Supplies Domain

### `office_supply_items`

Supply catalog and current stock metadata.

### `office_supply_categories`

Supply category master data.

### `office_supply_uoms`

Unit-of-measure master data.

### `office_supply_item_changes`

Audit of supply item master changes.

### `office_supply_requests`

Request header.

Key fields include request no., branch, purpose/date needed, status, requester, ADL decision metadata, Admin Office processing metadata, prepared/released/received info and receiver identity.

Observed states include `PENDING_ADL_APPROVAL`, `ADL_APPROVED`, `ADL_PARTIALLY_APPROVED`, `ADL_REJECTED`, `RETURNED_FOR_REVISION`, `ADMIN_PENDING`, `PROCESSING`, `READY_FOR_RELEASE`, `PARTIALLY_RELEASED`, `RELEASED`, `COMPLETED`, `CANCELLED`.

### `office_supply_request_items`

Separates `requested_qty`, `approved_qty`, `reserved_qty`, `released_qty`, `received_qty`.

### `office_supply_movements`

Inventory movement ledger for supplies.

---

## 11. HR Domain

### `hr_tickets`

Key fields: ticket no., category/request type/title/details, priority, status, requester/branch/employee context, attachment, HR remarks, resolver/update metadata.

Observed states: `OPEN`, `PENDING`, `IN_PROGRESS`, `APPROVED`, `REJECTED`, `COMPLETED`, `CANCELLED` depending category/action.

### `hr_ticket_logs`

HR request history.

### `department_inventory_requests`

Department/HR inventory request records.

---

## 12. Creatives / Marketing Domain

### `creative_requests`

Request header including branch, request/material type, campaign, quantity, needed date, display area, description, request attachment, status, Creative remarks, dispatch/receive/installation proof fields and actor/timestamps.

Observed states include `PENDING`, `WITH_CREATIVES`, `MARKETING_REVIEW`, `FOR_MARKETING_APPROVAL`, `APPROVED`, `REVISION_TO_CREATIVES`, `FOR_CLARIFICATION`, `FOR_DISPATCH`, `IN_TRANSIT`, `FOR_BRANCH_RECEIVE`, `RECEIVED`, `INSTALLED`, `COMPLETED`, `RETURNED`, `REJECTED`, `CANCELLED`.

### `creative_request_logs`

Request history.

### `creative_material_types`

Material type master data.

### `creative_campaigns`

Campaign master data.

### `creative_material_items`

Produced/material inventory/detail records.

### `creative_material_dispatches`

Dispatch records to branches.

### `creative_material_logs`

Material-level activity/history.

---

## 13. Audit / Charges / Adjustment Domain

### Core audit tables

- `audit_charges` — finding/charge header with branch, employee, type, quantity/amount, dates, description, attachment, status, approval metadata.
- `audit_charge_responses` — branch responses.
- `audit_charge_logs` — audit finding history.
- `audit_companies` — company master.
- `audit_area_sections` — area/section master.
- `audit_charge_types` — charge type master.
- `audit_import_batches`, `audit_import_rows` — import traceability.

### Charges monitoring tables

- `audit_charge_monitoring`
- `audit_charge_monitoring_settlements`
- `audit_charge_monitoring_logs`
- `audit_charge_monitoring_import_batches`
- `audit_charge_monitoring_import_rows`
- `audit_charge_master_options`
- `audit_dashboard_preferences`
- `audit_data_reconciliation_migrations`

### Legacy/additional charge tables present in the exported schema

- `audit_charge_monitoring` family above
- `audit_charge_responses`
- `audit_charge_types`
- `audit_companies`
- `audit_area_sections`

### Adjustment tables

Current code contains both older `audit_adjustments` / `audit_adjustment_logs` and the newer reporting family:

- `audit_adjustment_records`
- `audit_adjustment_import_batches`
- `audit_adjustment_import_rows`
- `audit_adjustment_master_values`
- `audit_adjustment_logs`
- `audit_adjustment_period_locks`

Do not merge/drop legacy and newer tables merely because names overlap. Reconcile usage first.

---

## 14. Secure Storage Domain

### `department_files`

File metadata: storage scope/title/category/description, original/stored names/path, MIME/size, status, uploader context, archive metadata, timestamps.

### `department_file_logs`

File access/action audit trail.

Physical private storage must remain protected and accessed through permission-aware endpoints.

---

## 15. System Support Domain

### `system_support_sequences`

Per-date sequence generator for support ticket numbers.

### `system_support_requests`

Header fields include ticket number, request type, subject/description, module/page context, impact/status/internal priority/note, extra diagnostic context, requester, assignee/assigner, feedback conversion link, dedupe submission token, view/resolved/closed timestamps.

Observed states include `NEEDS_REVIEW`, `IN_PROGRESS`, `WAITING_FOR_USER`, `RESOLVED`, `CLOSED`, `REJECTED`, and planning/deferred states where operator actions use them.

### `system_support_messages`

Conversation messages with `is_internal` and submission token dedupe.

### `system_feedback`

General product feedback with rating/category/module/page/text and optional conversion to a support request.

### `system_support_attachments`

Attachment metadata linked to request/message/feedback.

### `system_support_history`

Append-only request action/status history.

### `support_ratings`

One support rating per request.

### `system_support_notification_events`

Support-specific notification event records.

---

## 16. Telegram Integration Tables

### PMMD

- `telegram_pmmd_links`
- `telegram_pmmd_link_codes`
- `telegram_pmmd_messages`

### ADL

- `telegram_adl_links`
- `telegram_adl_link_codes`
- `telegram_adl_messages`
- `telegram_adl_pending_declines`
- `telegram_adl_item_reviews`
- `telegram_adl_item_review_items`
- `telegram_adl_runtime`

### Manager

- `telegram_manager_links`
- `telegram_manager_link_codes`
- `telegram_manager_messages`
- `telegram_manager_pending_declines`

Telegram IDs/messages are integration metadata; they must not become the primary identity for ORDESK users/business records.

---

## 17. Administrative Data-Cleanup / Issue Tables

- `admin_deleted_records` — deletion audit records.
- `admin_cleanup_record_flags` — cleanup safety/flags.
- `admin_issue_resolutions` — System Admin issue-resolution history.

Deletion tools must write audit information before/with deletion and must not be treated as normal workflow completion.

---

## 18. Other Operational Tables

- `items_master` — inventory/master item data used by inventory functions.
- `department_inventory_requests` — department inventory request data.
- `file_access_logs` behavior is represented through `department_file_logs` in current schema code.

---

## 19. Relationship Map

```text
users
 |\
 | +--> module permissions / session registry / security & activity logs
 |
 +--> pouches --> pouch_items
 |             --> pouch_receipts
 |             --> dispatch snapshots
 |
 +--> job_tickets --> job_ticket_logs
 |                 --> job_payment_updates
 |                 --> billing approval actions
 |                 --> goldsmith accomplishment/transfer/support records
 |
 +--> stock_requests --> stock_request_items
 |                   --> stock_request_logs
 |                   --> pouches (optional fulfillment link)
 |
 +--> stock_inventory --> stock_inventory_movements
 |                    --> stock_inventory_adjustments
 |
 +--> stock_reimbursements --> stock_reimbursement_items
 |                           --> stock_reimbursement_logs
 |
 +--> billing_tickets --> billing_ticket_items / attachments
 |                     --> billing_history_logs
 |
 +--> booklet_requests --> booklet_request_ranges
 |                      --> booklet_history
 |
 +--> creative_requests --> creative_request_logs
 |                        --> creative material/dispatch records
 |
 +--> system_support_requests --> messages
                               --> attachments
                               --> history
                               --> rating
                               --> notification events
```

---

## 20. Data Integrity Rules

1. Business reference numbers are never silently reused for another entity type.
2. Parent/detail deletes should only cascade where historical/business requirements allow it; operational deletion must be audited.
3. Status transitions write history.
4. Current balances must be explainable by movement records.
5. Existing historical fields must remain readable after a UI redesign.
6. New relationship fields must be indexed if used in joins/queues.
7. Use nullable foreign references for optional cross-module links rather than copying an entire record.
8. Use unique submission/dedupe tokens for retry-prone integrations/actions.
9. Store canonical branch codes, not display aliases.
10. Avoid free-text duplicates of master data when the module already has a master table, unless the copied value is intentionally a historical snapshot.

---

## 21. Schema Change Checklist

For every schema patch:

- [ ] Is the change additive/backward compatible?
- [ ] Does the target table already contain data?
- [ ] Is a backfill needed?
- [ ] Is the migration idempotent?
- [ ] Are indexes required?
- [ ] Are foreign-key/cascade effects safe?
- [ ] Is history preserved?
- [ ] Do reports/notifications need query changes?
- [ ] Does `system_check.php` need a new check?
- [ ] Is `SCHEMA.md` updated?
- [ ] Has the change been tested on an existing database, not only a blank database?

---

## 22. Current Table Registry

The audited codebase/database export contains the following table names. Some are legacy/supporting tables and some are created only when their module is first used:

```text
activity_logs
admin_cleanup_record_flags
admin_deleted_records
admin_issue_resolutions
audit_adjustment_import_batches
audit_adjustment_import_rows
audit_adjustment_logs
audit_adjustment_master_values
audit_adjustment_period_locks
audit_adjustment_records
audit_adjustments
audit_area_sections
audit_charge_logs
audit_charge_master_options
audit_charge_monitoring
audit_charge_monitoring_import_batches
audit_charge_monitoring_import_rows
audit_charge_monitoring_logs
audit_charge_monitoring_settlements
audit_charge_responses
audit_charge_types
audit_charges
audit_companies
audit_dashboard_preferences
audit_data_reconciliation_migrations
audit_import_batches
audit_import_rows
barcode_request_logs
barcode_requests
billing_card_approval_approvers
billing_card_ticket_comments
billing_card_ticket_logs
billing_card_ticket_payments
billing_card_tickets
billing_history_logs
billing_ticket_attachments
billing_ticket_items
billing_tickets
booklet_history
booklet_invoice_types
booklet_request_ranges
booklet_requests
booklet_used_submissions
creative_campaigns
creative_material_dispatches
creative_material_items
creative_material_logs
creative_material_types
creative_request_logs
creative_requests
department_file_logs
department_files
department_inventory_requests
display_asset_logs
display_assets
goldsmith_accomplishments
hr_ticket_logs
hr_tickets
items_master
job_billing_approval_actions
job_goldsmith_support_sessions
job_goldsmith_transfers
job_payment_updates
job_ticket_logs
job_tickets
login_attempts
office_supply_categories
office_supply_item_changes
office_supply_items
office_supply_movements
office_supply_request_items
office_supply_requests
office_supply_uoms
ordesk_admin_mode_audit
ordesk_notification_reads
ordesk_security_events
ordesk_session_registry
ordesk_user_module_permissions
pouch_dispatch_items
pouch_item_save_batches
pouch_items
pouch_receipts
pouches
stock_inventory
stock_inventory_adjustments
stock_inventory_movements
stock_reimbursement_items
stock_reimbursement_logs
stock_reimbursements
stock_request_items
stock_request_logs
stock_requests
support_ratings
system_feedback
system_support_attachments
system_support_history
system_support_messages
system_support_notification_events
system_support_requests
system_support_sequences
telegram_adl_item_review_items
telegram_adl_item_reviews
telegram_adl_link_codes
telegram_adl_links
telegram_adl_messages
telegram_adl_pending_declines
telegram_adl_runtime
telegram_manager_link_codes
telegram_manager_links
telegram_manager_messages
telegram_manager_pending_declines
telegram_pmmd_link_codes
telegram_pmmd_links
telegram_pmmd_messages
users
```

**Important:** this registry is for impact analysis. Do not assume every table is equally active. Before changing/removing a table, search the current codebase for all reads/writes and check live data.

### Sales Payment Approval notification state - V2 408

V2 408 introduces no new Sales Payment Approval tables or columns. Pending attention is derived from the existing `billing_card_ticket_payments`, `billing_card_tickets`, and `billing_card_approval_approvers` data. Live-notification read state continues to use `ordesk_notification_reads`; approval authority remains separate from notification visibility.

### Sales Payment Approval naming compatibility - V2 409

The V2 409 rename is presentation-only. No tables or columns are renamed. The `billing_card_*` schema family remains the authoritative storage contract for the user-facing **Sales Payment Approval** workflow, and existing `CARD-*` ticket numbers remain immutable historical/business identifiers.

## V2 411 / V2 412 Schema Impact
No database schema change. Quarterly/Monthly Charges Trend uses existing `audit_charge_monitoring.report_quarter`, `report_month`, `charge_amount`, category/status fields, and the canonical Audit dashboard dataset.


## V2 413 Schema Impact
No database schema change. `workspace` and `trend_data` are view/query parameters only. The redesigned Audit Charges Monitoring Dashboard continues to read the existing `audit_charge_monitoring` dataset and existing dashboard-preference tables/contracts.

## V2 418 Schema Impact

No database schema change. Complete Branch/Company visibility is derived at read time by merging canonical Audit activity totals with the existing authoritative Branch catalog and Company masterlist.


### V2 426 — Area / H.O canonical value
Audit treats `H.O` and `H.O.` as the same Area / H.O value. The canonical user-facing/system reporting value is `H.O`. Filters, dashboard aggregation, Branch / Section dependency metadata, records display, manual/bulk entry, import normalization, and Excel exports must not split these punctuation variants into separate Head Office groups. Historical raw rows that still contain either spelling remain filter-compatible; no destructive database rewrite is required.

## V2 427 — No Schema Change

Dynamic Charges Trend titles are derived from existing dashboard filter state only. No database column, table, index, or stored value is introduced for the trend title.


## V2 429 — No Schema Change
Company Breakdown exclusions for `Ocampo's Fine Jewellery` and `SilverWorks` are implemented at presentation/aggregation time only. No company master or Audit schema fields are removed or changed.

## V2 430 — Schema Impact

No schema change. Donut/pie period percentages are calculated at render time from existing filtered trend totals and are not stored.

## `audit_dashboard_preferences` — V2 431 addition
`donut_value_display VARCHAR(20) NOT NULL DEFAULT 'both'` stores the Audit user's Donut Charges Trend right-side value preference. Supported application values are `amount`, `percentage`, and `both`. This column is added automatically by the existing runtime schema-upgrade path.

## V2.516 — Adjustment dashboard download schema impact

No schema change, migration, index, table or persisted report payload. Summary downloads use existing authorized dashboard aggregates and rendered local graph selections. Excel summary sheets are export artifacts, not new data sources. The Records raw Excel exporter remains separate and unchanged.

## V2.517 — Selected visual dashboard exports (supersedes V2.516 rendering)

PNG/PDF preserve selected live dashboard components: KPI cards, vertical charts, ranking bars, complete labels and Qty/SKU summary rows. Export-safe DOM clones remove interactive controls and application chrome; report metadata records current selections. Excel remains structured numeric data and uses the same section selection. One contextual Download Report dropdown offers Select all/Clear and per-section checkboxes. No selection produces a useful validation message.

The header uses two aligned columns; export status stays within the actions column and does not displace the title/buttons. Local html2canvas 1.4.1 is loaded only for visual downloads. PDF uses PNG images with aspect-ratio-preserving placement and intact chart cards; long ranking lists paginate by complete rows. No analytical recalculation, database query, schema migration, permission change or deployment. All export files use existing authorized dashboard state. V2.516 prerequisites remain installed.

## V2.518 — Report preview state (7 October 2026)

No table, column, index, migration or ledger update is introduced. Preview models read only the existing authorized dashboard aggregates/rendered rows. Charges trend bars and donut values expose their existing raw totals/counts/share values as HTML data attributes; these are presentation metadata, not database fields. Detailed Audit Report retains its existing latest-40-record bound.

New ephemeral session key: `ordesk_report_signing_key` (random HMAC key). Existing CSRF/session identity remains authoritative. A manifest records account/module/workspace, normalized filter labels/values, valid rendered section identities, issue time and expiry; it contains no signing key. Browser selection key: `ordesk-report-v518:<account>:<module>:<workspace>`, stored only in sessionStorage. Preview blobs and snapshots are page-memory state and are released when changed/closed. Existing saved dashboard preferences, financial reconciliation rules and import data remain unchanged.

## V2.519 — Client-only chart and ordering state (7 October 2026)

No new table, column, index, migration or data update is introduced. Existing Charges initialization and aggregation remain in place; this patch adds no DDL. Amount/record models are derived from existing authorized trend, branch and company aggregates. Adjustment source values and query sequence are unchanged.

Charges presentation models contain label, signed numeric amount and integer records. Amount share divides each signed group net amount by the sum of absolute group net amounts within the same panel; Records share divides by that panel's grouped record total. These values do not replace ledger totals or existing financial category denominators. Donut geometry uses absolute magnitude, with signed values retained in displayed/exported data.

New HTML metadata includes independent selected metric/display, current sorted model and sort order. Browser localStorage keys `ordesk.charges.visual.v519:<account>:<panel>` and `ordesk.dashboard.sort.v519:<account>:<module>:<section>` hold validated presentation preferences only. No account role or permission is stored there. Existing HMAC manifests, CSRF validation, session selection state and dashboard preference tables remain authoritative for their existing purposes.

## V2.520 — KPI sizing has no data/schema impact (7 October 2026)

No table, column, index, migration, query or data mutation is introduced. The six Charges amounts/counts and Adjustment quantities/SKU counts use their existing calculations and formatting. Employee rounding reconciliation is unchanged. Shared `ordesk-kpi-*` classes and a versioned CSS asset are presentation metadata only. There are no new browser preference keys, session fields or report data fields.

## V2.521 — Charges KPI color correction and single desktop row (7 October 2026)

This is a presentation-only correction. No database table, column, index, query, migration, data mutation, session field or preference key changes. CSS custom properties for card tint, icon tint and icon color contain static visual presets only. Existing six KPI values/counts and employee reconciliation remain authoritative and unchanged.

## V2.522 — Hide Adjustment dashboard diagnostic/help/type panels (7 October 2026)

No database/schema/query change. Record-type totals, blank-quantity counts and first-open profiling remain internal existing data; their specified dashboard presentations are omitted. No new settings or browser storage keys are added. Previously saved type_summary layout keys are filtered out by the existing layout normalizer; other saved choices remain intact.

## V2.523 — Adjustment Analysis Records (7 October 2026)

No schema change or migration. Records comes from existing COUNT(*)/records aggregates over authorized posted audit_adjustment_records. It counts source rows rather than distinct item codes or SKU totals; group Records % divides by the existing filtered records KPI. Missing aggregate values remain unavailable rather than fabricated counts.

## V2.524 — Adjustment Summary Records (7 October 2026)

No schema change, migration or query change. Summary Records comes from existing authorized monthly/quarterly records aggregates; the share denominator is the existing filtered records KPI. Zero-record periods remain zero; unavailable counts remain unavailable.

## V2.525 — Location Records and independent Analysis periods (7 October 2026)

No schema migration or data mutation. Monthly aggregates use existing report_month, adjustment_reason, category_1, ref_code, item_qty and sku_count from posted audit_adjustment_records within the controller WHERE. New queries are grouped and bounded at 16,000 result groups, use the existing revision cache, and are executed only in Analysis. Record shares include rows without Item/Quantity. Unknown-month rows remain in All and are excluded from explicit month/quarter selections.

## V2.526 — Adjustment graph button handling (7 October 2026)

No schema, data or query change. V2.526 changes browser controller initialization, delegated click handling and local rendering only. All record/Qty/SKU values and monthly bases remain the V2.525 authorized models.

## V2.527 — Analysis period identifiers (7 October 2026)

No schema, query, cache or mutation changes. Analysis presentation uses existing authorized monthly group facts and monthly movement bases. Selected-period Qty/SKU/Records percentages retain V2.525 denominators. Per-plot analysisComparison metadata carries selected bucket values/shares only for browser rendering and report extraction; no new persisted preference keys.

## V2.528 — Charges Report module name (8 October 2026)

The Charges Report rename has no schema, migration, query, calculation or data changes. CHARGES_MONITORING stays the canonical permission key. Employee Charges Monitoring remains an existing category label; historical workbook/sheet names remain supported.

## V2.529 — Employee Charges whole-peso display (8 October 2026)

No migration or data mutation. Employee raw monetary values, raw aggregate metadata, financial Total Charges and category calculations remain unchanged. Rounding applies only to completed Employee KPI and monthly/quarterly comparison aggregates; PHP_ROUND_HALF_UP retains standard negative tie handling away from zero. Raw-record exports retain original centavos.

## V2.530 — Hide rounding annotation (8 October 2026)

This annotation removal has no schema, query, mutation, calculation or monetary rounding changes.

## V2.531 — Unified Charges Details (8 October 2026)

Additive table audit_charge_details_links (InnoDB, utf8mb4): financial_charge_id INT PRIMARY KEY, employee_charge_id INT UNIQUE NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP. Both charge IDs reference audit_charge_monitoring(id) with ON DELETE RESTRICT, preventing accidental removal of one linked charge. The table initializes automatically through the existing Charges Report initialization path; no data backfill. New unified manual entries create one selected financial-category row and one EMPLOYEE row; existing category codes and imported identities are preserved. Employee quantity remains 1, while selected-type quantity follows existing rules (SR uses max of the two quantities). Shared amount/date/dimensions/status/attachment references are copied; record IDs, record numbers and creation metadata remain distinct. Each mirrored settlement is stored against its own charge ID. Financial report totals exclude employee copies under the existing canonical contract. Administrative hard deletion of linked records must explicitly handle their link in one transaction; ordinary cancellation/reversal preserves both records and history.

## V2.532 — Directory mapping and type categories (8 October 2026)

V2.532 adds no database table/column or data migration. The prepared configuration has 79 branches with group, area and company, plus per-type detail/negative/positive category arrays. Directory sheet " 2026", A2:D80 supplies current branch/area/company. Group is OCAMPOS when source Area is OCAMPOS or the branch explicitly ends in -OCAMPOS; remaining codes are SW. OCAMPOS Area is displayed/stored as OFJI per the user instruction; IM, ONLINE, MARKETING, FINANCE and MP area labels remain as supplied. Company punctuation/known aliases normalize consistently: 2.LOG INC. -> 2LOG INC, OCAMPOS VENTURES INC. -> OCAMPO'S VENTURES INC, CRYSSOBERRYL VENTURES INC. -> CRYSSOBERYL VENTURES, INC., ORVIETO TRADING CORPORATION -> ORVIETO TRADING CORP. ARTCHIC VENTURES INC and SAN GIMIGNANO HOLDINGS INC remain the Directory names; no legal suffix is silently converted to OPC. Existing records are not rewritten. The V2.531 link table and financial/employee contracts remain unchanged.

## V2.533 — Charges Details controls correction (8 October 2026)

V2.533 changes form markup and client-side control lookup only. No schema, stored data, Directory catalog, category catalog or financial/employee record contract changes.

## V2.534 — Restored and unified Charges Categories (8 October 2026)

V2.534 changes the configured choices only, with no schema migration or record backfill. New product category choices use EARRINGS and SAMPLES; Accountability uses the restored ten-category list. Existing records containing EARRING, SAMPLE, LOST ACCOUNTABILITY or other saved legacy categories are not rewritten and remain editable under the existing unchanged-value exception. Amounts, quantities, links and status/history contracts remain unchanged.

## V2.535 — Multiple Charges Details items (8 October 2026)

V2.535 adds audit_charge_item_details (InnoDB/utf8mb4): charge_id INT PRIMARY KEY referencing audit_charge_monitoring(id) ON DELETE RESTRICT, items_json LONGTEXT NOT NULL. Only financial IDs own item payloads; linked employee views resolve to that financial ID. Payload rows contain detail_category, negative_category, positive_category, code, code_negative, code_positive, particular, quantity, qty_negative, qty_positive, unit_price (null for SR), and amount. New money and quantities accept at most two decimal places; positive amounts are required. Each non-SR subtotal is half-up rounded to cents before summing; SR Amount is summed directly. No historical data is migrated. Legacy linked drafts without items become one editable row; a two-decimal unit price is proposed only when it reproduces the stored total exactly, otherwise Audit must explicitly enter/review the price. Higher-precision historical SR amounts likewise require explicit review instead of silent rounding. Existing parent reporting, settlement/status, link and history schemas remain unchanged. Payload is capped at 60,000 bytes to fit the existing TEXT history snapshot; descriptions retain existing field-length bounds. Authorized administrative hard deletion must explicitly handle the item child table and existing link table within its transaction.

## V2.536 — Charges Overview period comparison (8 October 2026)

V2.536 adds no table, column, migration or stored amount changes. Comparison filters clone the full current filter set and replace only year with year-1. Year sets can overlap when multiple consecutive years are selected; each side remains an independently aggregated period set. Canonical record counts and active amount semantics are unchanged. Employee KPI and period comparisons reuse the existing whole-peso display helpers on each side independently, not forced equality with Total Charges. Percentage changes use (current - prior) / abs(prior) x 100 and are unavailable at a zero base. Display shares are calculated separately per year-side and metric; Amount uses absolute aggregate values as its denominator and Records uses its period-side record count. Current raw exports remain current-filter rows only; visual report capture includes the displayed overview comparisons.

## V2.537 — Charges Overview UI/UX polish (8 October 2026)

V2.537 introduces no schema or data contract changes. Amounts, records, periods and comparison values remain the existing authorized aggregates. Category share annotations reuse the existing current-side Amount absolute-sum and Records count denominators, independently per metric. New Entry item tables, linked transactions, imports, settlements and raw exports are unchanged.

## V2.538 — Audit-approved Charges Overview (8 October 2026)

No schema, stored amount, category, mapping or charge-item changes in V2.538. Employee period projections use ad_reconcile_period_totals exactly as the existing trend implementation; raw records remain untouched. Total Charges still excludes Employee Charges. Company summaries retain the existing display-only company exclusions. Current/prior period projections use identically filtered canonical sources; comparison is not a second financial dataset for posting/settlement. Semi-donut fill is the magnitude of a signed panel share; exact signed values and percentages remain readable. Matrix preview shows the first five existing matrix rows and selected quarter columns, without fabricated total rows.

## V2.539 — Overview chart proportions and Display controls (8 October 2026)

V2.539 adds no schema or analytical calculation. Current/prior amounts/counts and shares still use V2.538 prepared models and denominators. Plot padding, numerical ticks and compact comparison text are presentation only. Category prior-year data remains in its model, compact comparison labels and existing numeric export columns; removing the second arc does not remove data.

## V2.540 — Compact trend period-value tables (8 October 2026)

V2.540 changes no schema, filters, canonical amount/counts, employee rounding or comparison/share calculations. Presentation tables consume the same existing current/prior rows and denominators. Total/%/Total+% and Amount/Records/Both retain their existing meaning. Excel keeps the existing raw numeric current/prior columns independently of the on-screen disclosure state.

## V2.541 — Overview spacing cleanup (8 October 2026)

V2.541 is presentation-only. No schema, persisted records, rounding, financial totals, record counts, percentages, period filters, comparison aggregation or report numeric data changes. Resizing affects only SVG pixel positions.

## V2.542 — Respect selected years in Overview (8 October 2026)

No schema or stored-data change. Existing multi-year sums, category classification, employee rounding, counts, percentages and intersections of month/quarter/branch/company filters are preserved. The correction removes the unintended shifted multi-year comparison dataset; it does not split or alter the selected-year aggregate. Numeric exports already obey the model comparison flag and therefore omit prior columns for multi-year selection.

## V2.543 — Explicit selected-year comparisons (8 October 2026)

No schema or persisted-data change. Existing financial category inclusion, active/cancelled/reversed handling, record counts, ownership/company mapping and all filters remain. Year splits reuse canonical aggregation methods; Employee amounts keep nearest-whole-peso rounding at each completed year/period, and combined Employee totals keep the original aggregate rounding rather than forcing a match to the sum of rounded parts. Amount share remains signed amount divided by sum of absolute displayed-panel amounts, now calculated independently within each year. Records share uses that year's panel record base. Sorting/ranking stays based on the existing combined selected-year amount/count; it does not change accounting totals. KPI change uses newer minus older and absolute older amount as percentage base only when exactly two years are selected.


## V2.544 — Compact Overview KPI breakdown (8 October 2026)

No schema or data-contract changes. The existing indicator years map supplies the compact KPI breakdown; source values, record counts and zero-base percentage handling are preserved.


## V2.545 — Full-width Company Performance (8 October 2026)

No schema/data-contract changes. Company Performance uses the existing combined ranking and prepared per-year amount/record values; employee data is retained.


## V2.546 — Compact Company chart sizing (8 October 2026)

No schema or calculation changes. V2.546 adjusts Company chart geometry and CSS only; amounts, records, percentages, ranking and selected-year filters are untouched.


## V2.547 — Audit Report download layout (8 October 2026)

No schema changes. Report groups business_group, area_ho and branch_section via existing ada_group_totals with Unspecified retaining blank dimensions. Year projections use canonical active-charge totals and record counts. Charges Summary uses filtered total-charge period aggregates. Employee KPI continues existing rounded display values. Report-only data is not a new source of truth.


## V2.548 — Report activation fix (8 October 2026)

No schema, financial/filter/rounding or report data changes. Activation fix changes module loading and source validation only.


## V2.549 — Report gauge preview repair (8 October 2026)

No data or calculation changes. Gauge magnitude still uses absolute signed share capped at 100; percentage text retains the signed share. Category colors now match labels independently of category order.


## V2.550 — Overview settings and report customization (8 October 2026)

No schema or source financial changes. Additional period choices reuse totalMonthData/totalQuarterData, existing employee reconciliation and covYearData, with selected month/quarter intersection. Shares use full-panel absolute metric denominators before top-five limits; presentation sort/type does not alter canonical values.


## V2.559 — Canonical SOUTH Area filters (9 October 2026)

No schema change, migration, bulk record update or financial amount/count modification. Existing SOUTH(M)/SOUTH(P) rows remain stored as-is and match canonical spaced Area/H.O selections. Shared normalization also applies to future imports/new-entry validation through existing helper callers. Canonical employee source fallback, rounding, selected-year scope and status rules are retained.


## V2.562 — Three-page presentation download (9 October 2026)

No schema, database write or financial source change. Three-page report reuses all eight canonical signed projections and existing periodChoices. Branch chunking retains every row, complete signed amounts/records and full-panel share denominators. Saved presentation metadata uses existing per-account per-panel localStorage keys. Report override changes do not write dashboard state.


## V2.620 - Dorm (Admin Office)

Created on demand by dorm_ensure_schema() (CREATE TABLE IF NOT EXISTS). dorm_beds: one row per dorm, year, floor, room and bed sequence (renter, bed type, gender, rental and electric amount, move-in/out date or text, status OCCUPIED/VACANT, row_hash). dorm_bed_payments: per-bed monthly payments (only when filled in the workbook). dorm_collections: dorm, year, month, quarter, total collected. dorm_import_batches: preview payload, summary and the undo snapshot of the year (status PREVIEW, COMMITTED, UNDONE). dorm_logs: commit and undo log. Uploaded workbooks are kept in uploads/dorm_imports/.


## V2.643 Audit Calendar
Created on demand by acal_ensure_schema() (CREATE TABLE IF NOT EXISTS). audit_cal_inventories: one row per branch inventory slot (schedule_year, month_no, quarter_no, area, branch_code, company, outlet_type, inventory_date, inventory_end_date, inventory_text, inventory_type, physical_by, reporting_by, closed_report_date, remarks, source IMPORT or MANUAL, source_sheet, batch_id). audit_cal_import_batches: preview payload, summary and the undo snapshot of the year (status PREVIEW, COMMITTED, UNDONE). audit_cal_settings: report_due_days. audit_cal_logs: who added, edited, deleted or imported. Uploaded workbooks are kept in uploads/audit_calendar_imports/. Re-importing a year replaces only IMPORT rows; rows added or edited in the system are MANUAL and are kept.

## V2.646 Audit Calendar - branch status

`audit_cal_inventories.branch_status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE'` holds the Status column of the workbook, trimmed and uppercase (ACTIVE, CLOSED, CL, NOT OPEN). The column is added with `ALTER TABLE` on first open when it is missing (`acal_ensure_schema`; `acal_schema_ready` checks it). Rows with CLOSED, CL or NOT OPEN are never deleted; the application leaves them out of every KPI, calendar, list and report. Import identity of a row is the sheet name, month, branch and inventory date (the new workbook has one row per count day). No other table changed.

## V2.647 Audit Calendar - name aliases

No table or column changed. `audit_cal_settings` gets one more key, `auditor_aliases`: lines of `WRONG=Right` (uppercase wrong spelling, title-case right name), applied on top of the built-in spellings in `acal_auditor_aliases()`.


## V2.697 - Additive Barcode feedback tables (22 October 2026)
Required, rerunnable migration: `migrations/V2_697_barcode_installation_feedback.sql`. Select the destination database before import; no existing rows are updated, deleted or backfilled. All new tables use InnoDB/utf8mb4. The final INSERT IGNORE records activation once, after all CREATE statements.
- `barcode_feedback_activation`: singleton id=1, activated_at and receipt_floor (MAX pouch_receipts.id at activation); receipt IDs above the frozen watermark are eligible. Re-import does not advance activation.
- `barcode_feedback`: PK request_id, pouch_id, receipt_id, branch, sent_qty (actual canonical dispatch), verified_qty, separate status, version, latest_submission_id, created_at/updated_at; branch/status, queue and pouch indexes. One task per Barcode Request.
- `barcode_feedback_submissions`: immutable request_id, cumulative installed_qty, remarks, unique (request_id,idempotency_key), effective actor name/email/id, optional Admin actor id/email, created_at; request/id index.
- `barcode_feedback_photos`: immutable submission_id, randomized stored_name (unique), original_name, mime, bytes, sha256; submission/id index. Physical paths are not public URLs.
- `barcode_feedback_reviews`: immutable request_id/submission_id, APPROVE or REQUEST_UPDATE, reason, resulting verified_qty, unique submission_id and unique (request_id,idempotency_key), effective/Admin actor snapshots, created_at; request/id index. Task version/latest submission checks prevent stale review.
No existing delivery status, requested/prepared quantity, attachment or inventory column changes. No destructive rollback SQL is supplied; retain these tables and the external evidence store on file rollback. Migration has not been executed locally or on hosting in this task.

V2.698 correction (no new SQL/schema): new verified barcode receipts append `Barcode installation feedback required.` to the existing `pouch_receipts.verification_note` in the delivery transaction, with a corresponding `activity_logs` POUCH_DELIVERY / BARCODE_FEEDBACK_DUE entry referenced by receipt_no. Eligibility uses this durable receipt marker OR receipt id above the existing activation floor; no activation row is changed and no historical marker/backfill is written. A late V2.697 migration may keep its MAX(id) watermark: already marked receipts remain eligible below it. Only independently verified legacy receipts lacking the marker and at/below an existing floor are exempt. Missing activation stays unavailable, not legacy. Recovery inserts only absent tasks using original receipt_id and canonical sent_qty. Retain receipt notes, audit logs, feedback tables and private evidence on rollback. Existing V2.697 setup remains required for feedback actions, never for committing delivery.

## V2.699 - Installed metadata compatibility; no new SQL (22 October 2026)
Read-only metadata identifies `pouch_dispatch_items.linked_request_no` as utf8mb4_general_ci and `barcode_requests.request_no` as utf8mb4_unicode_ci. V2.698 cross-table equality fails PREPARE with 1267/HY000. V2.699 explicitly converts comparison expressions; no ALTER, collation rewrite, DDL/DML or migration was executed. All five V2.697 feedback tables are absent in the inspected local schema; hosting has not been inspected. The existing V2.697 migration remains a feedback-action prerequisite and is not resent or executed. Normal destination receipt requires no feedback tables/storage. Activation IDs and existing durable receipt marker remain unchanged; unreadable task/receipt data is never grounds for a Legacy classification. Existing submissions/reviews without a task block reset/recreation pending reconciliation. Retain all feedback tables, receipts and private images on rollback.


## V2.704 - audit_cal_field_events (23 October 2026)
Additive rerunnable migration: `migrations/V2_704_audit_field_operations.sql`. New InnoDB table only: BIGINT event id; inventory_id, employee_id; employee/branch/date snapshots; from_status, to_status, previous_event_id; unique 64-character request_key; is_correction and reason; actor_user_id/effective_user_id and name snapshots; server CURRENT_TIMESTAMP created_at in existing +08:00 connection timezone. Indexes (inventory_id,employee_id,id) and (employee_id,inventory_id,id). Server revalidates active account/Directory/link/assignment/schedule under a schedule lock, with strict next-step transitions and expected latest event id. Preserve events when rolling back runtime or deleting schedules; no cascade and no destructive down migration. No existing table/row/status changed by setup. Local migration applied; original eight personnel/Calendar/account tables and all 723 schedules passed before/after fingerprints. Production migration NOT applied.
