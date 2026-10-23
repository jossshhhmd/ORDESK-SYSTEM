---
tags: [module, stock]
module_key: STOCK_REQUESTS
---
# Stock Requests, Inventory at Barcode Requests

## V2.700 - Feedback setup/photos corrected locally (22 October 2026)
Verified full private DB export, then applied original V2.697 additive SQL: all five missing feedback tables/activation are now present locally (InnoDB, floor 13). Existing private photo storage prepared. Scoped existing recovery for BAR-20261022-1078 created one Awaiting Feedback task; repeat 0, original receipt/pouch/Branch Attachment unchanged. No historical backfill, new Receive or fabricated progress/evidence. One setup notice with no futile Retry; ready-only Open Feedback, cumulative label, effective limits, selected-photo previews and actionable errors reuse existing form/storage/security/review flow. Caller assets ?v=2.700.
Desktop [[plans/2026-10-22-barcode-installation-feedback]] records exact 10-entry PATCH_V2_700_Barcode_Feedback_Setup_Photos.zip, original prerequisite SQL/hosting setup and backup/rollback. Requires V2.699 application baseline; latest-task-only, no unchanged runtime dependency resend. Syntax/schema/backup/recovery/static/package checks pass; actual upload/application/browser/review/FPM access/hosting/restore checks UNRUN. Owner installs/tests hosting; live confirmation unchanged.


## V2.699 - confirmed feedback SQL regression corrected locally; owner verification pending
22 October 2026: V2.698 original shared Pouch retention and Barcode list SQL both fail PREPARE on installed MariaDB 10.4.32 with **1267 / HY000, Illegal mix of collations**. Exact conflicting comparison: `pouch_dispatch_items.linked_request_no` (utf8mb4_general_ci) = `barcode_requests.request_no` (utf8mb4_unicode_ci). Existing Apache traces, independent read-only metadata and PREPARE-only reproduction establish this; it is not an assumed unsupported SQL/missing-column/permission cause. The five feedback tables are separately absent in the inspected LOCAL schema. Hosting schema/state is not inspected.
Correction applied locally at `C:\xampp\htdocs\monitoring_system`: shared explicit utf8mb4/unicode_ci comparisons, safe optional read projections, distinguishable internal prepare/bind/execute/result diagnostics with errno/SQLSTATE/query fingerprint/caller and redacted quoted values; no raw SQL or stack trace in normal UI. Known quantities/submissions/photos/reviews remain independently readable through partial setup. Unknown feedback/results/counts stay unavailable, not zero/approval/Legacy. Complete-readiness and fresh locked deletion guards retain evidence/obligations, including orphan submissions/reviews. Recovery refuses to recreate a zero-progress task over existing evidence. Receipt still commits receiver/original receipt, completion, checked Stock/Barcode delivery and durable eligibility marker before independent feedback initialization; no feedback/photos/storage gate on Receive. Marker/floor/legacy boundaries, effective permissions, CSRF, ownership, idempotency/version checks, mixed inventory and original attachments remain protected by source review. Shared missing-task attention/revisions, custom access snapshot hash and automatic badges preserve unavailable states. V2.696 search/tab/branch/filter/dirty-state flow retained; JS caller cache is ?v=2.699.
Desktop: `C:\Users\John Joshua\Desktop\PATCH_V2_699_Barcode_Feedback_SQL_Recovery.zip`, 17 entries: 9 changed PHP, 1 changed JS, 5 changed root guides, Filipino README and SHA-256 manifest. Requires V2.698 application baseline (with V2.697 feature / V2.696 reference search). No new SQL or unchanged/cumulative resend; original V2.697 migration remains needed only for feedback actions and was not executed. All 10 previous V2.698 packaged source files matched installed code before editing; 8 unchanged dependencies verified and omitted. Exact backup-first per-file upload/order, original SQL prerequisite, rollback and three owner-run groups are in README. Local before-files: `_codex_backups/V2.699_20261022/`.
PASSED: source/caller/security/SQL-binding review; 9 PHP lint, 1 JS node check and 7 static inline-script extracts; 46 literal binding contracts; 22 PREPARE/parameter analyses across absent, typed task/evidence projection and unknown contexts (NO business EXECUTE); ZIP CRC/forward paths/bytes/SHA-256/final-local equality/cache/sentinels/dependencies. UNRUN/PENDING: local application/HTTP/browser/login/database functional/Receive/upload/review/concurrency/visual tests, migrations, business queries/mutations, hosting upload or live acceptance. Static/metadata/PREPARE checks are not runtime/visual verification. Owner-run groups: (1) lists/filter/count/pagination/actions with normal/missing/partial setup; (2) barcode-only/mixed/no-barcode Receive, sync, init failure and later recovery; (3) progress/retries/permissions/evidence/deletion/notifications/responsive UI. No claim of error-free/fully tested/verified live-ready. Last confirmed-live status unchanged.
ZIP SHA-256: `8575551a7b7a2c17fb56c27e7eee5e40b8c640aa1bf2e33e68e269b35f8e4103`; 338730 bytes. See [[bug-log/2026-10-22-v2698-feedback-sql-regression]].


## V2.698 correction - local complete, owner verification pending
V2.698 (22 October 2026), local correction only, LIVE/OWNER ACCEPTANCE PENDING: valid Branch Receive commits receipt/receiver/branch, pouch COMPLETED, checked linked Stock/Barcode delivery/history and durable feedback-required receipt note independently of feedback storage/setup. Post-commit feedback initialization uses its own transaction. Barcode Requests shows eligible missing tasks as Awaiting Feedback with effective-rights/CSRF-protected Retry Feedback; unavailable/ambiguous receipt states never imply approval/Legacy. Recovery verifies original unique destination receipt, canonical requests/quantity and inserts only missing tasks; original times, existing quantities/evidence/reviews and notification identities are retained. Receipt note eligibility survives late MAX(receipt id) activation; existing activation and genuine legacy exemptions are untouched, no blanket historical backfill. Archived completed pouches support recovery; unresolved obligations block permanent deletion. V2.696 reference search/filters/tabs/automatic state and unchanged V2.697 assets are preserved. No new SQL; existing V2.697 feedback setup is needed only for feedback actions.

Desktop: `C:\Users\John Joshua\Desktop\PATCH_V2_698_Pouch_Receive_Feedback_Recovery.zip` (12 entries: 5 changed runtime PHP, 5 changed root guides, Filipino README and SHA-256 manifest). Requires V2.697 application/V2.696 prerequisites; no unchanged dependency or full/cumulative resend. Local backup: `_codex_backups/V2.698_20261022/`. PHP lint and static/package checks only; no local application/browser/database/migration/upload/concurrency tests, no business-data mutation or hosting deployment. Actual readiness cause and runtime/visual behavior remain unverified. Owner-run groups: (1) barcode-only/mixed/no-barcode receipt; (2) missing/failed setup, late activation and recovery without Receive; (3) existing partial/full feedback, retries/permissions/notifications/responsive appearance. Exact backup-first upload/SQL setup/rollback steps are in the packaged README. Last confirmed-live status remains unchanged.

The V2.697 mandatory receipt/task atomicity wording below is historical and superseded by this correction. No deployment or runtime acceptance is claimed.


Stock Requests (`stock_requests`, `stock_request_items`, `stock_request_logs`), Inventory truth (`stock_inventory`, `stock_inventory_movements`, `stock_inventory_adjustments`), at Barcode Requests. Ang request ay maaaring ma-link sa pouch (`pouch_id`/`pouch_code`). Module keys: `STOCK_REQUESTS`, `INVENTORY`.

Module key (access): `STOCK_REQUESTS` - tingnan [[modules/access-security-core]].

## Files at functions (grep ang pangalan, wag basahin ang buong file)
| File | Laki | Mga function |
|---|---|---|
| `stock_requests.php` | 101KB | `srp_flash`, `srp_take_flash`, `srp_redirect`, `srp_type_label`, `srp_status_class`, `srp_qty`, `srp_date`, `srp_request_visible`, `srp_catalog_item`, `srp_build_items_from_post`, `srp_update_replenishment_release`, `filterInventory`, `setView`, `syncItem`, `openDrawer`, `closeDrawer` |
| `inventory.php` | 35KB | `h`, `redirectInventory`, `flash`, `getFlash`, `tableExists`, `ensureInventoryTable`, `ensureActivityTable`, `logActivity`, `countQuery`, `getDepartments`, `stockStatusText`, `stockStatusClass` |
| `helpers/stock_requests.php` | 87KB | `stockreq_h`, `stockreq_error_reference`, `stockreq_log_exception`, `stockreq_validate_release_qty`, `stockreq_table_exists`, `stockreq_column_exists`, `stockreq_is_branch`, `stockreq_is_stock`, `stockreq_is_admin_office`, `stockreq_is_manager`, `stockreq_allowed_solution_branch`, `stockreq_material_catalog`, `stockreq_solution_catalog`, `stockreq_gas_catalog`, `stockreq_is_goldsmith_item_code`, `stockreq_is_material_item_code`, `stockreq_status_label`, `stockreq_inventory_unit_label`, `stockreq_inventory_is_liquid_solution`, `stockreq_inventory_display_unit`, `stockreq_inventory_display_qty`, `stockreq_inventory_display_to_base_qty` ... (+48 pa; grep "function") |
| `helpers/barcode_requests.php` | 32KB | `barcode_h`, `barcode_table_exists`, `barcode_column_exists`, `barcode_ensure_schema`, `barcode_status_label`, `barcode_status_class`, `barcode_generate_no`, `barcode_log`, `barcode_get`, `barcode_logs`, `barcode_save_attachment`, `barcode_format_file_size`, `barcode_uploaded_file_present`, `barcode_validate_edit_fields`, `barcode_delete_owned_attachment`, `barcode_return_for_correction`, `barcode_resubmit`, `barcode_create`, `barcode_start_preparing`, `barcode_mark_ready`, `barcode_prepare_draft_pouch`, `barcode_sync_pouch_status` ... (+1 pa; grep "function") |

## Database tables
Nasa SCHEMA.md: `activity_logs`, `barcode_request_logs`, `barcode_requests`, `pouch_items`, `stock_inventory`, `stock_inventory_adjustments`, `stock_inventory_movements`, `stock_request_items`, `stock_request_logs`, `stock_requests`
Iba pang pangalan na nahuli sa SQL ng code (runtime tables; may ilang column name na nahuli, i-verify): `item_name`, `items_master`
Detalye ng columns: [[reference/schema-map]] o `grep -n "### `table`" SCHEMA.md`.

## POST actions na nakita (`$action ===`)
`add_item`, `admin_prepare_release`, `admin_release`, `barcode_add_to_pouch`, `barcode_cancel`, `barcode_create`, `barcode_mark_ready`, `barcode_resubmit`, `barcode_return_correction`, `barcode_start`, `cancel_request`, `confirm_branch_fulfillment`, `create_branch_material`, `create_branch_solution`, `create_replenishment`, `delete_item`, `inventory_admin_adjust`, `inventory_manual_add`, `inventory_opening`, `manager_approve_all`, `manager_decline`, `manager_review`, `start_branch_processing`, `stock_receive`, `update_quantity`

## Rules (mula sa RULES.md)
- `requested_qty` ay historical; huwag palitan maliban sa explicit correction workflow. Itago nang hiwalay ang approved/released/received qty.
- Bawat pagbabago ng inventory ay may movement record; reservations at on-hand ay dapat mag-reconcile. Gumamit ng dedupe keys para hindi madoble sa refresh/retry (lalo na sa pouch link).
- Manual adjustment = may reason at actor/target audit data. Branch Solution eligibility ay central; huwag palawakin nang hindi sinasadya.

## Product requirements (PRD.md §4.5)
The system shall support:

- Branch Material requests;
- Branch Solution requests for configured eligible branches;
- Stock Replenishment;
- request item lines with unit type and quantity;
- approval/preparation/fulfillment;
- pouch linkage;
- branch receive;
- inventory on-hand/reserved quantities;
- immutable inventory movement history;
- manual adjustment records with administrator/target/reason details;
- history and reports.

Requested quantity, approved quantity, released quantity, and received quantity must remain distinct values.

## Product requirements (PRD.md §4.6)
The system shall support barcode request creation, optional attachment/proof data, Stock preparation, correction requests, ready state, pouch linkage, in-transit synchronization, receive/completion, cancellation, and a separate history log.

## Changelog (dagdagan pagkatapos ng bawat patch)
- V2.700 (22 October 2026): actual missing SQL/activation/private storage resolved locally after verified backup; scoped existing idempotent recovery; setup notice, photo previews/validation and ?v=2.700. Owner upload/browser/live checks pending.
- V2.697 (22 October 2026): separate post-receipt installation feedback implemented locally; required additive SQL, static/syntax/package checks only; hosting/owner acceptance pending.

## Barcode installation feedback ? V2.697 local implemented, live pending
V2.697 (22 October 2026): applied locally with affected-file backups; Barcode installation feedback after verified destination Branch Receive, per actual included request/canonical sent quantity. Separate delivery RECEIVED/pouch COMPLETED; independent Awaiting Feedback/For Review/Needs Update/Partially Installed/Completed states, cumulative reported versus verified quantities, immutable submissions/photos/reviews, required update reason, effective-branch submit and existing Stock Control/Admin manage review with self-review protection. Atomic receipt/sync/task initialization and strict canonical-read errors, idempotency/row locks/version checks, legacy activation watermark, protected outside-web-root photos, independent feedback filter/live server search, revisions/notifications/counts and responsive source CSS. Mark Ready/Add to Draft Pouch, original attachment, mixed-pouch inventory rules and V2.696 reference search preserved. Archived completed pouches retain feedback; permanent deletion of feedback pouches is blocked.

Desktop ZIP: `C:\Users\John Joshua\Desktop\PATCH_V2_697_Barcode_Installation_Feedback.zip` (19 entries: 11 runtime + 1 required SQL + 5 changed root guides + Filipino README + manifest). Required additive `migrations/V2_697_barcode_installation_feedback.sql` creates five InnoDB tables and freezes a receipt-ID activation watermark; not executed. Requires installed V2.696/current approved shared runtime; local baseline hashes matched, no missing dependency proven and no unchanged/cumulative resend. New photos use an outside-web-root directory, optionally configured by ORDESK_BARCODE_FEEDBACK_STORAGE; hosting PHP permissions/limits and InnoDB engine compatibility must be verified by owner. Back up DB and each file; pause receipt/submission during SQL/file upload; dependencies/assets first, controllers last. File rollback restores exact before-files; DB/evidence must be retained and reconciled separately, no destructive down SQL.

Static code review, 9 PHP syntax checks, new JS syntax, SQL literal-bind/additive-structure checks, V2.696 baseline/reference helper/asset preservation and ZIP paths/CRC/bytes/SHA-256/final-local equality PASS. No local database connection/migration, application/HTTP/browser/login/upload/concurrency tests, real business data, responsive/photo visual checks or hosting/deployment action. Owner-run verification remains pending, maximum three groups in Filipino README. Last confirmed live stays V2.683; do not mark this live without John confirmation.

Plan/current contract: [[plans/2026-10-22-barcode-installation-feedback]]. New helper/view/photo route and assets implement the separate detail panel; do not confuse installation Needs Update with intake NEEDS_CORRECTION.

Kaugnay: [[pouch-delivery]] [[stock-reimbursements]]


## V2.701 - Installation Feedback Admin approval (23 October 2026)
Local two-helper hotfix validates current DB identities/audited Stock workspace and grants verified System Admin the feedback self-review exception; non-admin separation, CSRF, quantities/status and unrelated operations retained. Existing audit columns and visible history preserve real actor + effective user. PASS: 2 PHP lint, 3 isolated HTTP/DB groups / 7 requested cases / 50 assertions, V2.700 baseline and forward/reverse diff checks; source data unchanged. No actual login/browser/upload/concurrency/live checks. Owner confirmed V2.700 live; V2.701 remains NOT DEPLOYED. Desktop/Codex contains the named .patch + README only. Exact changes, security evidence, deployment/rollback and continuation: [[plans/2026-10-23-admin-approval-impersonation-hotfix]].
