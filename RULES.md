# ORDESK SYSTEM — RULES.md

> **Document role:** Mandatory rules for every future ORDESK patch, feature, bug fix, schema change, or redesign.
> **Priority:** This is the first ORDESK guide a developer/AI should read before editing code.
> **Reviewed against:** current codebase on 2026-09-22.

## 1. Golden Rule

**Do not patch ORDESK as isolated pages. Treat every change as part of one shared system.**

Before editing, identify the affected:

- role/department/branch;
- module and linked modules;
- database tables/statuses;
- notification/badge logic;
- reports/exports;
- sidebar/navigation;
- file uploads/storage;
- audit/history records;
- mobile layout.

Fix the root cause, not only the visible symptom.

---

## 2. Required Reading Order Before a Future Update

1. `RULES.md`
2. `PRD.md`
3. `ARCHITECTURE.md`
4. `SCHEMA.md`
5. `DESIGN.md`
6. the actual target PHP/helper/CSS/JS files

The codebase is still the evidence for current implementation. If an intentional change makes these docs outdated, update the docs in the same patch.

---

## 3. Scope and Change-Control Rules

### MUST

- preserve unrelated working behavior;
- make the smallest coherent change that solves the full root cause;
- inspect both the action side and receiving/view side of a workflow;
- keep production compatibility;
- maintain existing data;
- document intentional behavior/schema changes.

### MUST NOT

- rewrite a large module only to fix a small bug without a clear migration reason;
- remove existing fields/statuses/history just because the new UI does not show them;
- silently change business rules;
- add localhost-only URLs, XAMPP paths, hard-coded credentials, or test accounts to production code;
- ship debug dumps, `var_dump`, raw SQL errors, temporary buttons, or test routes;
- create duplicate helpers for a function already centralized.

---

## 4. Authentication and Access Rules

1. Every protected page requires authentication.
2. Use `helpers/access.php` for authorization.
3. Prefer `ordesk_require_module_access()` for GET/view access.
4. Use `ordesk_require_module_manage_on_post()` for state-changing POST operations in assignable modules.
5. Server-side permission checks are mandatory even if a button is hidden in the UI.
6. Read-only users must not be able to POST management actions by manually crafting requests.
7. System Admin is full management; MIS support capability must not be confused with full System Admin authority.
8. `SYSTEM_SUPPORT` remains visible to every authenticated user; only authorized support operators get operator actions.
9. Custom access levels are `NONE`, `VIEW`, `MANAGE`. Do not invent alternate permission strings without a planned migration.
10. When adding a new assignable module, update `ordesk_module_catalog()` and default/legacy access rules.

---

## 5. CSRF and Request Rules

- Every state-changing form uses POST.
- Every POST uses `csrf_field()` and centralized CSRF verification.
- GET requests must not delete, approve, receive, release, cancel, or mutate records.
- Validate all incoming IDs and re-fetch the target record server-side before acting.
- Never trust hidden form fields for authorization, ownership, branch, price, or current status.
- Re-check expected current status immediately before transition.
- Use Post/Redirect/Get after successful form mutation where practical to reduce duplicate submissions.

---

## 6. Database Rules

### 6.1 Schema changes

- Additive migrations are the default.
- Use `CREATE TABLE IF NOT EXISTS` for new tables where consistent with the module.
- For deployed tables, check for a column/index before additive `ALTER TABLE`.
- Do not `DROP`, rename, or change meaning of a populated column without a written migration/backfill/rollback plan.
- Add indexes to new high-frequency status/branch/date/reference lookups.
- Use `utf8mb4`.
- Use `DECIMAL` for money/quantities where precision matters.
- Keep `created_at`; keep `updated_at` for mutable operational records.

### 6.2 Queries

- In Jobs Monitoring, all date-range filters (`date_from` / `date_to`) must filter the ticket **submission date** using `DATE(job_tickets.created_at)`. Never substitute `due_date`, `updated_at`, or another workflow timestamp for this filter unless a separately labeled filter is intentionally introduced.
- In Stock Control Jobs Monitoring, the **Dates** column must expose all three distinct timestamps when available: **Submitted** = `created_at`, **Due** = `due_date`, and **Updated** = `updated_at`. Do not relabel one timestamp as another.
- Prefer prepared statements for user-controlled values.
- If dynamic SQL is unavoidable, whitelist column/table/order values and escape values.
- Never concatenate raw POST/GET values into SQL.
- Select only needed columns in heavy list/report queries where practical.

### 6.3 Transactions

Use a transaction whenever one user action must update multiple related records atomically. Examples:

- request status + line items + log;
- stock reservation + movement + request;
- pouch creation/link + source request state;
- payment verification + job state + approval snapshot/log;
- receive action + destination/status + receipt/log.

If any required step fails, rollback the entire business action.

---

## 7. Status / Workflow Rules

1. Stored status codes are API-like contracts inside ORDESK.
2. Do not rename existing codes casually.
3. Display labels may be friendlier than stored values.
4. Every transition must define:
   - allowed actor;
   - allowed current status;
   - next status;
   - required fields/reason/proof;
   - history/log action;
   - notification recipients;
   - downstream effect.
5. A page must not offer an action that the server would reject because of current status.
6. Reopen/undo actions require explicit business rules and audit information.
7. Cancelled/declined records are historical records; do not delete them just to remove them from active queues.

---

## 8. Logging and Audit Rules

For important workflow actions, log at minimum:

- record ID/reference;
- action code;
- previous status;
- new status;
- actor user ID/email when available;
- timestamp;
- reason/details when relevant.

Use the module's existing history/log table. Do not create a second history mechanism for the same domain unless there is a clear different purpose.

Inventory quantity changes require movement/adjustment records, not only a changed balance.

System Admin data cleanup must preserve deletion audit metadata.

---

## 9. File Upload and Storage Rules

1. Use `helpers/upload.php` or the approved common upload path.
2. Platform default hard limit is 10 MB; a module may impose a lower limit.
3. Validate extension and content/MIME.
4. Block executable/script types.
5. Never save user uploads with an executable extension.
6. Generate server-side stored names; preserve original name only as metadata.
7. Keep runtime upload directories protected by `.htaccess`.
8. Private files must be served through an authorized PHP endpoint.
9. Never expose full filesystem paths to users.
10. Do not commit uploaded business files to Git.
11. If adding automatic image compression/resizing, keep the original business requirement for quality/readability and never make compression a way to bypass unsafe file validation.

---

## 10. Notification and Badge Rules

- Notification scope must match access scope.
- A branch must never receive another branch's private operational alert unless the workflow explicitly shares it.
- Shared department teams should see their department queue consistently.
- Badge count must equal the filtered actionable queue it opens.
- Avoid duplicate notification generation from every page refresh.
- Persistent reminders should be derived from stable unresolved state or a deduped event.
- When the source record leaves the actionable state, the badge/reminder must clear.
- Update `helpers/live_notifications.php`, `notifications.php`, and `sidebar.php` together when the same event is represented in all three.

---

## 11. Branch and Department Rules

### Core Stock/Pouch branches

`OFAR`, `OGAL`, `OMEG`, `ORMI`, `OMOA`, `OBIC`.

### SW Asia

Canonical stored code: `SWASIA`.
Human label: `SW Asia`.
Accept/normalize legacy aliases through the central normalization helper; do not create new spellings in stored records.

### Goldsmith routing

- OGAL origin routes through OFJI/Stock Control processing; OGAL is not the processing owner.
- OBIC may represent outsource processing according to Goldsmith mapping.
- OMOA supports the implemented SW Asia Goldsmith handling flow.
- Use `helpers/goldsmith.php` mappings; do not hard-code conflicting mapping in a new page.

### Shared-team behavior

Stock, Billing, and Audit operational queues are shared across their team accounts unless a workflow explicitly states otherwise. Action history must identify the actual user who acted.

---

## 12. Pouch Delivery Non-Negotiable Rules

- Preserve direction: Branch → SM and SM → Branch.
- PMMD only owns courier movement actions; final receive remains with destination.
- The 72-hour transit clock starts at `IN_TRANSIT`, not at draft creation.
- `HANDED_OVER` does not mean destination received.
- New receipts require Receiver Name + Receiver ID Number.
- Legacy signature fields may remain for historical records; do not require signature for new receive flow unless product rules are intentionally changed.
- Do not permit adding/editing contents after a stage that business rules lock.
- Do not reassign an SM-stored pouch when the state disallows re-assignment.
- Pouch updates must synchronize linked Stock/Barcode request state when applicable.
- Completing/cancelling a pouch must not silently corrupt linked inventory/request data.

---

## 13. Jobs / Quotation / BackJob Non-Negotiable Rules

- `JOB`, `QUOTATION`, and `BACKJOB` remain distinguishable via `ticket_type`.
- Quotation conversion creates a **new Job** and preserves the quotation.
- Store source quotation ID/no. on the Job and converted Job ID/no. on the quotation.
- Do not reuse a quotation number as a job number.
- Payment proof/update is a separate record in `job_payment_updates`.
- Billing/Audit/final-release gates must not be bypassed by UI shortcuts.
- A payment/release/receive button must be enabled only when server-side workflow prerequisites are satisfied.
- BackJob no-charge/warranty behavior must remain separate from charged BackJobs.
- Goldsmith processing status is not a substitute for overall Job status.
- Billing approval undo must use the controlled approval snapshot/audit mechanism; never simply overwrite fields back by guesswork.

---

## 14. Stock Request / Inventory Non-Negotiable Rules

- `requested_qty` is historical and must remain unchanged after submission except via an explicit correction workflow.
- Store approved/released/received quantities separately.
- Inventory changes require movement records.
- Reservations and on-hand must reconcile.
- Use dedupe keys where repeated synchronization could occur.
- Manual adjustment requires reason and actor/target audit data.
- Linking to a pouch must not duplicate inventory movement on refresh/retry.
- Branch Solution eligibility remains controlled centrally; do not expand branches accidentally.

---

## 15. Reimbursement Rules

- Receipt/proof is required according to existing form rules.
- Approval stages remain Manager then Admin Office.
- Return/decline reason is required where current workflow requires it.
- Resubmission must keep the same reimbursement identity/history rather than creating an unrelated duplicate.
- Completed/approved reimbursements must remain visible in history/reporting.

---

## 16. Admin Office Supplies Rules

Keep these quantities distinct:

- requested
- approved
- reserved
- released
- received

Do not overwrite one with another. ADL approval and Admin Office processing are separate responsibilities and must remain traceable.

---

## 17. UI/UX Rules

- Follow `DESIGN.md` and shared `assets/ordesk-ui.css`.
- English labels only.
- Do not create a new color/theme for one page.
- Reuse existing components/classes where practical.
- All pages must work with expanded/collapsed sidebar.
- Mobile layout is required, not optional.
- Tables must use responsive wrappers.
- Status must have readable text, not color only.
- Primary, secondary, warning, and destructive actions must be visually distinct.
- Hidden controls are not security; permission must be checked on the server.
- If redesigning a page, do not change backend behavior unless requested.

---

## 18. Error Handling Rules

- Production users see friendly errors, not SQL/PHP internals.
- Log server details where appropriate.
- Use existing 403/404 helpers for access/not-found situations.
- Validation errors must say what the user needs to correct.
- If a multi-record action fails, show failure only after rollback.
- Avoid partially saved records.

---

## 19. Time and Date Rules

- Application timezone: `Asia/Manila`.
- DB session timezone: `+08:00`.
- Do not mix browser local time, PHP server time, and database time without normalization.
- Timers/SLA calculations must define their start/end event fields explicitly.
- Reports must use the same timezone/date boundaries as the operational UI.

---

## 20. Git and Deployment Rules

Never commit:

- `.env` or filled secret files;
- DB dumps;
- deployment archives;
- `_codex_backups`;
- runtime uploads/private files/storage;
- real API/bot tokens/passwords.

Before production deploy:

1. backup DB;
2. review changed files;
3. run PHP syntax checks;
4. verify schema upgrade path;
5. test target workflows for every affected role;
6. test mobile and sidebar;
7. verify `system_check.php`;
8. confirm environment variables/HTTPS;
9. confirm no local paths/test credentials/debug output.

---

## 21. Required Patch Verification

For every patch, record/check:

### Functional

- expected actor can perform action;
- recipient sees resulting state;
- invalid actor/status is rejected;
- history/log created;
- notification/badge updates correctly;
- report/export still reconciles if affected.

### Security

- CSRF included;
- server permission enforced;
- user input validated;
- file validation used;
- no secrets/log leaks.

### Data

- no existing data lost;
- schema migration is safe on an existing database;
- transaction protects multi-table action;
- duplicate retry behavior checked.

### UI

- desktop;
- collapsed sidebar;
- tablet/mobile;
- long text/reference values;
- empty state;
- validation/error state;
- read-only user view.

---

## 22. Definition of Done

A future ORDESK update is **not done** until code, database behavior, permissions, notifications, reports, audit trail, UI, and these guide documents all agree.

### Stock Control Monitoring sort rule (Patch V2 402)
- `OFJI Jobs`, `Quotations`, and `BackJobs` under Stock Control Monitoring MUST sort by ticket submission timestamp (`created_at`) newest-to-oldest.
- Use `id DESC` as the deterministic tie-breaker when submission timestamps are equal.
- Do not use `updated_at` as the primary sort for these monitoring lists; workflow updates must not reshuffle historical submission chronology.
- The monitoring date range filter and the monitoring sort order therefore share the same source-of-truth field: `created_at`.


## 23. Sales Payment Approval Rules (Patch V2 405)

- New Sales Payment Approval requests MUST use `approval_flow='PAYMENT_ROUTING'`. Do not create new V2 403 `ADL_APPROVAL` records.
- Branch MUST come from the authenticated Branch session; never accept a posted Branch value as authoritative. Submission time MUST be server-generated in `Asia/Manila`.
- `original_amount` and `discount_percentage` are inputs. The server MUST compute `discount_amount` and `final_amount`; never trust client-calculated totals.
- Discount Percentage MUST be between 0 and 100. Final Amount MUST be greater than zero.
- Payment Type MUST be `SINGLE` or `SPLIT`. Payment components MUST use `CASH`, `CARD`, `BANK TRANSFER`, or `OTHER`.
- CARD MUST have a valid term: `STRAIGHT`, `3 MONTHS`, `6 MONTHS`, `9 MONTHS`, or `12 MONTHS`. OTHER MUST have a non-empty custom method description.
- Every component MUST have an amount greater than zero and a successfully validated/uploaded attachment. Client-side `required` attributes are not sufficient; enforce all rules server-side.
- The centavo-rounded sum of payment components MUST equal `final_amount`. Reject the submission if the totals differ.
- CASH routes to `CASH_APPROVER`; CARD, BANK TRANSFER, and OTHER route to `ADL_APPROVER`. Branch MUST NOT select an approver manually.
- ADL routing MUST never dead-end. If no explicit active `ADL_APPROVER` mapping exists, active STAFF/MANAGER accounts in department `ADL` may decide ADL-routed payment components as a fallback. Once System Admin configures explicit ADL approver mappings, only those mapped accounts may decide; other ADL users are view-only.
- Explicit active records in `billing_card_approval_approvers` are the source of truth for approver membership after initial setup. Bootstrap name matching for the named initial approvers is allowed only when a group has no active mapping.
- Either active Cash Approver may decide a CASH component. Only users in the component's assigned group may decide it. Billing must never approve/decline V2 405 payment components.
- Declining a component MUST require remarks. Component decisions are immutable through the normal action once they are no longer `PENDING`; do not overwrite the original decision actor/time.
- Overall status MUST be derived from component statuses: `PENDING_APPROVAL`, `PARTIALLY_APPROVED`, `APPROVED`, or `DECLINED`. Never manually mark a V2 405 ticket Approved while any required component is pending or declined.
- Billing comments are append-only records with author identity and timestamp and MUST be visible to Branch and relevant approvers.
- ADL/Cash Approver/Billing monitoring MUST use a list-only page; full details and actions belong on `card_ticket_view.php`.
- Legacy `ADL_APPROVAL` and `LEGACY_BILLING` rows retain their original compatibility controls. Never mass-convert existing rows to `PAYMENT_ROUTING`.
- Do not hard-block duplicate SI numbers globally.
- Every submission, component decision, overall status transition, Billing comment, and legacy transition MUST remain auditable in Sales Payment Approval logs.

### 23.1 Split-Payment Row Removal (Patch V2 407)

- Sales Payment Approval Split Payment must never trap a Branch user with accidentally added blank payment components.
- `Payment 1` is mandatory and non-removable. `Payment 2` onward must be removable before submission.
- Removing an extra payment component must also remove its unsaved method, amount, term/other-method value, and pending file selection from the form.
- After a removal, the client must renumber payment rows and recompute the breakdown total; normal server-side final-amount validation remains authoritative at submission.
- If a removable row contains user-entered data, require a discard confirmation before removal.

### Sales Payment Approval notification update - V2 408

- Pending ADL-routed Sales Payment Approval payment components MUST produce an attention badge for the ADL Sales Payment Approvals workspace. Visibility of the badge does not grant decision authority; `card_ticket_view.php` remains the authorization gate for Approve / Decline.
- Billing MUST receive a persistent Sales Payment Approval attention notification for every unresolved Sales Payment Approval because Billing is expected to review status/proofs and add comments when needed. Billing remains non-approving for the payment-routing workflow.
- Billing navigation MUST expose the shared Notifications page.
- Sales Payment Approval notification counts for custom-access users are based on module access for monitoring workflows; do not hide relevant Sales Payment Approval reminders merely because a user has view/comment authority instead of approval authority.


### Sales Payment Approval naming rule - V2 409

- User-facing UI, notifications, reports, access labels, and documentation MUST call this workflow **Sales Payment Approval**.
- Do not reintroduce **Card Approval** or **Card Ticketing** as current user-facing module names.
- Internal compatibility identifiers (`CARD_TICKETING`, `card_ticketing.php`, `card_ticket_view.php`, `helpers/card_approvals.php`, `billing_card_*`, notification type `CARD`, and existing `CARD-*` numbers) remain valid and MUST NOT be renamed without a dedicated migration plan.

## Audit Charges Trend Rule (V2 411 / V2 412)
- Do not remove or replace the Quarterly Trend when adding Monthly Charges Trend. Both must remain switchable inside the same Charges Trend widget.
- Do not calculate either trend from a separate ad-hoc query. Both must use the same canonical filtered Charges dataset used by the dashboard KPIs so totals remain reconcilable.
- Quarterly must preserve Q1-Q4 positions; Monthly must preserve Jan-Dec positions, including zero-value periods.
- Trend titles must derive the year from the active Year filter. Never hard-code `2026` or any other reporting year.


## Audit Dashboard presentation rules (V2 413)
- Do not stack all Audit analytics widgets on the Overview page. Keep secondary analytics in their assigned workspace tabs.
- Workspace navigation is presentation-only. It MUST preserve current filters, permissions, backend queries, import/export behavior, routes, CSRF, and saved dashboard settings.
- Total Charges and Employee Charges MUST remain separate accounting streams. The Trend Data switch changes only which existing dataset is visualized; it MUST NOT merge Employee Charges into Total Charges.
- Do not remove or rename working form IDs, field names, route parameters, JavaScript selectors, or sidebar routes as part of Audit UI restyling.
- Dashboard filters may be visually collapsed for focus, but the full existing filter set must remain directly accessible and functional.

## Patch V2 415 — Employee Branch / Section Rule
1. Employee Charges summaries must never omit location context when Branch / Section data is available.
2. Use the Employee Charge record's own `branch_section` first.
3. Only when `branch_section` is blank may a verified linked source provide fallback Branch / Section metadata.
4. Multiple actual branches for one employee must all remain visible; do not pick the first one as a fake single assignment.
5. Branch display changes must not alter Employee Charges amounts, record counts, source-category classification, or filtering rules.

## Patch V2 416 — Time-Aware Home Greetings
- Executive/CEO Home MUST follow the same server-controlled `Asia/Manila` greeting convention as other ORDESK department workspaces.
- Do not hardcode a permanent hero greeting such as `Executive Workspace` when a user-facing time-aware greeting is required.
- Greeting changes are presentation-only and MUST NOT alter approval, notification, role, or module-access logic.



## Patch V2 417 — All Records Rules
1. `ALL` is never a database category; it is only a Records view scope.
2. Existing categories remain authoritative: Employee Charges Monitoring, Lost Product, SR, Accountability, Services, Other Charges.
3. Aggregate rows must render details/status according to each row’s actual category.
4. Employee-status filters in All view apply to Employee records; system statuses continue to use the record system status.
5. Export Filtered Excel from All view must export the same filtered aggregate result set.
6. Do not remove or alter category-specific New Entry/Bulk Entry workflows to support All view.

## Audit Branch / Company Visibility Rule (V2 418)

- Never apply a hidden Top-N limit to the dedicated `Branch & Company` workspace.
- Preserve the authoritative Branch catalog and Company masterlist as the complete-list source.
- Use canonical filtered Audit rows only for amount and record totals.
- Explicit Branch/Company filters must constrain the list to those selections.
- SW/Ocampos and Area/H.O. filters must constrain the Branch catalog to compatible branches.
- Zero-activity applicable entries remain visible and sort below active entries.
- Do not represent a zero amount with a nonzero progress bar.

## Audit Records Filter Persistence (V2 419)
- Never require an Apply button for Charges Monitoring Records filters.
- Auto-submit the complete GET filter form so unchanged filters are preserved.
- A filter change must reset pagination to page 1, but must not reset Year/Month/Quarter/Status/Branch/Search or the active category.
- Live search must be debounced to avoid one server request per keystroke and should restore search focus after refresh.
- Pagination, record-detail links, and Export Filtered Excel must continue carrying the active filter query state.
- Clear Filters is the explicit reset control; do not silently reset filters when another control changes.

## Patch V2 421 — Audit Records Filter Contract

- Never reduce the Records multi-select filters back to single-select dropdowns unless Audit explicitly changes the requirement.
- Within a filter, selected values are OR conditions; across filters, conditions are AND.
- An empty selected-value set means the corresponding `All` state.
- Auto-apply must preserve all other active filters.
- Pagination, category tabs, View links, and Export Filtered Excel must keep the complete active filter state.
- In the All Records view, employee statuses apply to Employee Charges records; system statuses apply to non-Employee categories so the displayed Status column remains semantically consistent.

## Patch V2 422 — UI/UX regression rule for filters
Whenever a filter control is added or changed, validate the complete affected control visually after implementation: checkbox-to-label spacing, alignment, wrapping, dropdown width, scrollbar, hover/focus state, responsive behavior, and neighboring controls. A functionally correct filter is not complete if its UI is cramped, overlapping, or visually inconsistent.


## Patch V2 423 — Multi-Select UI verification rule
- Do not rely only on `gap` for checkbox-option spacing when shared/global form CSS can override child layout.
- Use a dedicated checkbox-control wrapper and label wrapper so checkbox and text cannot visually touch.
- Before release, verify the same markup/CSS contract is used by Year, Month, Quarter, Status, and Branch multi-selects.
- UI-only repairs must not rename filter inputs, query parameters, data attributes, or JavaScript selectors.


## Audit Charges Reconciliation Tolerance (V2 424)

- The Audit Manager-approved rounding tolerance is **less than PHP 0.05**.
- An absolute Total Charges vs Employee Charges variance of PHP 0.01, 0.02, 0.03, or 0.04 is treated as **matched** for reconciliation/dashboard comparison.
- An absolute variance of **PHP 0.05 or greater is a real variance** and must remain visible/countable.
- Never alter source/database transaction amounts to force a match. Records, Excel import/export, history, and raw Audit amounts remain exact.
- The tolerance applies only to reconciliation/comparison presentation, including the Employee Charges KPI and Employee Charges trend display where the same filtered financial scope is being compared.

## Patch V2 425 — Audit Branch / Section Naming Rule
- In Charges Monitoring and Audit dashboard views, `branch_section` is a mixed Branch-or-Section source field. User-facing copy must say **Branch / Section**.
- Do not rename the database column, query parameter (`branch`), internal variables, or backend contracts solely for this wording change.
- Keep **Area / H.O.** separate. Values such as OFJI, MM1, NORTH, VISAYAS, and H.O. are not to be presented as Branch / Section values unless they actually exist in the `branch_section` source field.



### V2 426 — Area / H.O canonical value
Audit treats `H.O` and `H.O.` as the same Area / H.O value. The canonical user-facing/system reporting value is `H.O`. Filters, dashboard aggregation, Branch / Section dependency metadata, records display, manual/bulk entry, import normalization, and Excel exports must not split these punctuation variants into separate Head Office groups. Historical raw rows that still contain either spelling remain filter-compatible; no destructive database rewrite is required.

## V2 427 — Audit Trend Naming Rule

Never hardcode the Charges Trend year or category label. Build the title from the active Year and Main Category selections. Use canonical category UI labels, suppress the category suffix for All Categories, join exactly two selected categories with `+`, and summarize three or more as `N Categories`. Title changes must not rewrite or bypass existing Audit filter/calculation logic.


## V2 428 — Audit Company Breakdown Rule
- `All Company Breakdown` is not the global Company masterlist.
- Its visible company catalog comes from the latest successfully completed Audit Charges Monitoring workbook import.
- Companies absent from the latest workbook are hidden from this breakdown only.
- Companies present in the latest workbook may still show `0 records / ₱0.00` under narrower Year/Month/Category filters.
- Never delete or deactivate a Company master record solely to remove it from this breakdown.

## V2 429 — Audit Company Breakdown Rule
- Never hide all zero-value companies as a shortcut.
- In `All Company Breakdown`, only `Ocampo's Fine Jewellery` and `SilverWorks` are excluded from display.
- `San Gimignano Holdings` and every other valid company remain eligible for display even at `0 records / ₱0.00`.
- This is presentation-only; never delete or deactivate the excluded companies because of this rule.

## V2 430 — Donut Legend Formatting Rule

- Format period/count as `Q1: 338 records` or `JAN: 63 records`; never concatenate the period and count.
- Show `amount • percentage` on the right side of each donut legend row.
- Compute percentage from the active filtered trend total only.
- Do not alter Audit amounts, record counts, reconciliation rules, or filters to produce the percentage display.

## Audit donut display rule (V2 431)
- `Total` shows only the peso amount in each donut period row.
- `%` shows only the period percentage share.
- `Total + %` shows both and is the default.
- The setting is per user and must not alter dataset selection, accounting totals, rounding reconciliation, records, exports, or chart source data.

## V2.516 — Contextual Adjustment dashboard downloads

- One Download Report control exports the authorized active workspace only, with server-normalized applied filters and current graph/display/company-period choices.
- Export visible widgets, not sidebar, navigation, administrative controls or raw unfiltered records.
- Summary downloads reuse the loaded canonical dashboard data. No export-only SQL or second aggregation is introduced.
- Existing Records raw Excel export and all record-management permissions remain unchanged.
- Client-only file generation makes no mutating request; no new export endpoint or CSRF exception is introduced.

## V2.517 — Selected visual dashboard exports (supersedes V2.516 rendering)

PNG/PDF preserve selected live dashboard components: KPI cards, vertical charts, ranking bars, complete labels and Qty/SKU summary rows. Export-safe DOM clones remove interactive controls and application chrome; report metadata records current selections. Excel remains structured numeric data and uses the same section selection. One contextual Download Report dropdown offers Select all/Clear and per-section checkboxes. No selection produces a useful validation message.

The header uses two aligned columns; export status stays within the actions column and does not displace the title/buttons. Local html2canvas 1.4.1 is loaded only for visual downloads. PDF uses PNG images with aspect-ratio-preserving placement and intact chart cards; long ranking lists paginate by complete rows. No analytical recalculation, database query, schema migration, permission change or deployment. All export files use existing authorized dashboard state. V2.516 prerequisites remain installed.

## V2.518 — Current dashboard Preview & Download contract (7 October 2026)

This replaces the V2.516/V2.517 dropdown and persistent header-feedback behavior. Both Adjustment and Charges must use the shared dashboard-local Preview & Download dialog. Export only selected, currently visible sections in the active workspace; preserve each chart's independent data/display/period/color settings. Never scan the raw ledger or rerun analytical aggregations for preview/download. Server authorization must check the signed manifest, account, workspace, selected section IDs, format, expiry, CSRF and existing module permissions. Charges export remains Audit/System Admin; its shared read-only viewers keep their existing restrictions. Do not expand access through the reporting UI.

Remember section selections per account/module/workspace in sessionStorage only. Download stays disabled for an empty or changed preview. Reuse the approved preview images for PNG/PDF instead of rendering a second output. Keep guide updates and changed-file-only delivery; no deployment or live-data changes are part of this patch.

## V2.519 — Dashboard presentation and independent sorting (7 October 2026)

Charges uses the Adjustment dashboard design family while retaining its existing five workspace routes, authorized filters, financial streams, employee reconciliation, catalog mappings, zero rows and query behavior. Continuous charts replace individual chart cards. Keep complete names, aligned values, readable typography, keyboard focus and responsive controls. Full Branch and Company lists are stacked at full width with bounded internal scrolling; do not add horizontal sliding to these charts.

Comparable chart/list/table panels in Charges and Adjustment have independent Default order, Highest to Lowest and Lowest to Highest controls. Order by the selected raw Amount/Qty or Records/SKU; Both uses Amount/Qty. Signed descending order places positive values before zero and negatives. Keep ties stable and missing values last. Default restores source order, including period chronology. Do not reorder mixed KPI/indicator cards or change calculations, filters, authorization or stored data. Sort whole groups so labels, bars and values stay aligned.

Charges Summary and full Branch/Company panels have independent Amount/Records/Both, Total/%/Total + % and Colors settings. Amount share is signed group net amount divided by the sum of absolute group net amounts within that panel; Records share uses total grouped record counts within that panel. Zero denominators display zero. These are presentation shares, not revised financial totals. Donuts show absolute amount magnitude while labels retain signed amounts.

Continue using the shared authorized Preview & Download engine. Reports preserve selected panel order, colors and display modes; metadata names the sort choice. Excel retains structured numeric amounts/counts/shares. Keep raw ledger export separate. Deliver changed-file-only ZIPs and update the five guides. No application checkout edit or deployment is included.

## V2.520 — Shared Overview KPI sizing (7 October 2026)

Charges Overview must reuse the current Adjustment KPI component's dimensions and typography. `assets/dashboard_kpi.css` owns shared card geometry: 94px minimum height, 12px padding, 11px icon/copy gap, 14px radius, 36px icon container with 8px padding, 9px labels, 15–18px primary values and 10px supporting text. Shared grids use a 10px gap. Keep semantic colors, complete titles, amounts and record counts. Charges has equal-height rows, three desktop columns, two tablet columns and one narrow-phone column. Do not shrink its shared primary values below 15px using the legacy fit routine.

Adjustment's existing rendered KPI appearance, quantity/SKU formatting and responsive grid remain unchanged. Charges changes are confined to Overview KPI sizing and its section padding/border/shadow. Preserve calculations, reconciliation, filters, chart controls, workspace functionality, reporting engine, permissions and source records. Upload the entire changed-file patch, including the new shared stylesheet and both modules' component markup.

## V2.521 — Charges KPI color correction and single desktop row (7 October 2026)

Charges Overview shows all six KPI cards in ONE desktop row above 1024px, superseding the V2.520 three-column desktop rule. Retain two tablet columns and one column at 600px and below, with no horizontal sliding. All six cards must retain their semantic pastel backgrounds and colored rounded icon boxes, using the shared Adjustment KPI geometry/typography. Keep amounts, record counts, compact spacing, equal-height rows and existing functionality unchanged. When removing a CSS rule, match the complete selector; never remove a suffix selector from a longer semantic-color selector.

## V2.522 — Hide Adjustment dashboard diagnostic/help/type panels (7 October 2026)

Do not show Dashboard first-open details, About percentages or Type Summary in the Adjustment dashboard. Remove the complete presentation blocks rather than leaving invisible panels, empty spacing or selectable report widgets. Keep internal first-open profiling, calculations, record-type aggregates and the admin Performance Check unchanged. Type Summary is no longer a configurable dashboard widget. Existing saved layouts ignore its obsolete widget key.

## V2.523 — Adjustment Analysis Records (7 October 2026)

Analysis Records uses existing authorized group record counts, never SKU or quantity totals. Controls remain independent per graph. Both continues to mean Qty + SKU. Preserve all posting, import, access, history, filters and aggregation contracts. No local testing or deployment was performed, per current user instructions.

## V2.524 — Adjustment Summary Records (7 October 2026)

Adjustment Summary now also supports Records in Overview and Trends, using existing period record counts. Monthly/Quarterly filters, Qty/SKU calculations, independent graph selections and Both = Qty + SKU remain unchanged. Preserve Analysis Records from V2.523.

## V2.525 — Location Records and independent Analysis periods (7 October 2026)

All Transacting Locations and SW/Ocampos add independent Records selection, color, sorting and record shares; Both remains Qty + SKU. Each Analysis graph gets independent multiple Monthly/Quarterly selections, narrowing only its loaded graph within authorized global filters. Keep posted data, permissions, history, imports and other graphs unchanged. No local application tests or deployment were run.

## V2.526 — Adjustment graph button handling (7 October 2026)

Adjustment graph controls must initialize once and survive AJAX workspace replacement. Local Period/Graph Data/Display clicks redraw only their own graph. A missing node or failed period model in one panel must not stop other controls. Keep V2.525 data models, Queries, aggregation, colors, sorting and access contracts unchanged.

## V2.527 — Analysis period identifiers (7 October 2026)

Analysis explicit period selections display each selected month/quarter separately with period + metric identifiers. Only enabled Graph Data metrics appear (Both = Qty + SKU). All retains the existing filtered aggregate. Controls remain independent; preserve selected-period percentage bases, sorting by the combined selected metric, colors, authorization and filters.

## V2.528 — Charges Report module name (8 October 2026)

The user-facing module name is Charges Report. This is a naming-only change. Keep existing routes, CHARGES_MONITORING permission key, database contracts, category names and historical workbook labels unchanged.

## V2.529 — Employee Charges whole-peso display (8 October 2026)

Employee Charges dashboard comparison totals use nearest-whole-peso PHP_ROUND_HALF_UP rounding for all filtered years, superseding the V2.424 1–4-centavo display tolerance. Round the final aggregate, never individual records. Do not force materially different totals to equal financial Total Charges. Preserve raw amounts and record counts.

## V2.530 — Hide rounding annotation (8 October 2026)

Do not show the rounding matched annotation in the Employee Charges KPI. Preserve the whole-peso display rule and raw data.

## V2.531 — Unified Charges Details (8 October 2026)

New manual Charges Report entries use one Charges Details form. Employee fields are always visible; Charges Type is limited to LOST_PRODUCT, SR, ACCOUNTABILITY and OTHER_CHARGES. EMPLOYEE is created automatically and SERVICES is excluded from new manual entry choices. Save the financial record, linked employee record and both histories atomically. Lock linked records in financial/employee order before editing or transitioning. Existing manage permission, Audit/System Admin access, CSRF, upload validation, duplicate review and allowed status transitions remain authoritative. Bulk/import and historical unlinked drafts retain their independent workflows. No automatic migration or pairing of historical records.

## V2.532 — Directory mapping and type categories (8 October 2026)

Charges Details uses DIRECTORY.xlsx as the authoritative current branch/area/company catalog; old transaction metadata must not override it. The previous general-charges workbook supplies type-specific Category choices only. Filter branches by SW/OCAMPOS and enforce mapped dimensions on the server for unified entry saves. Preserve amount/quantity calculations, linked transactions, access/CSRF, history, bulk/import and historical data. Allow unchanged saved legacy categories when editing their original type; new category choices come only from their own source lists.

## V2.533 — Charges Details controls correction (8 October 2026)

Charges Details controls must have exactly one HTML id attribute and matching label targets. Resolve Directory mapping controls inside chargeForm by their canonical form-field names so decorative IDs cannot break initialization. Keep existing Directory/category and save contracts unchanged.

## V2.534 — Restored and unified Charges Categories (8 October 2026)

The approved V2.534 category masterlist supersedes the V2.532 Excel-only categories for Charges Details. Use EARRINGS and SAMPLES as the product choices; Lost Product and both SR sides share one identical product list. Restore the ten original Accountability choices. Preserve historical values and unchanged saved legacy categories; do not rewrite stored records or alter calculations.

## V2.535 — Multiple Charges Details items (8 October 2026)

Unified Charges Details accepts 1–100 item rows of one selected Charges Type. Derive totals on the server from validated item quantities and prices, never trust posted subtotals or charge_amount. Lost Product/Accountability/Other Charges use Quantity × Unit Price; SR uses a manual positive Amount per item. Save item details, aggregate financial charge, linked employee copy and checked history in the same transaction. Keep shared dimensions, permissions, CSRF, attachments and existing transitions. Item storage is additive; no historical backfill or automatic rewriting.

## V2.536 — Charges Overview period comparison (8 October 2026)

Charges Report Overview opens/reset to the latest actual report_year in the existing data-year query, without comparison. Apply Filters explicitly sets overview_compare=1; navigation and chart links preserve it, and Reset clears it. Compare each selected year against year minus one with exactly the same month/quarter intersection and business-group/area/branch/company/category/detail-category/employee-status filters. Preserve canonical financial/employee classification, rounding, active-amount/count semantics, exports and settlement totals. Comparison is presentation only; no stored-data or calculation change.

## V2.537 — Charges Overview UI/UX polish (8 October 2026)

Overview layout polish is scoped to dashboard-content[data-workspace="overview"]. Preserve the V2.536 latest-data-year default, explicit filter comparison state, canonical amounts/counts, shared category/rounding contracts and independent graph controls. Do not change other workspace layouts or shared KPI CSS to implement Overview-only styling.

## V2.538 — Audit-approved Charges Overview (8 October 2026)

Charges Overview follows the Audit-approved V2.538 layout. Every section remains inside the existing sidebar-aware main/dashboard-content containers. Do not change shared sidebar geometry or Adjustment Report to style this page. Reuse authorized filtered aggregates, canonical category exclusions, company display exclusions and existing rounding helpers; no new query or financial calculation. Do not copy illustrative company/matrix values from generated designs into production. Independent chart preferences are presentation only. User performs runtime/live verification; agent delivers changed files without local application testing or deployment.

## V2.539 — Overview chart proportions and Display controls (8 October 2026)

Charges Overview control delegation must target button[data-charges-metric] and button[data-charges-display], never generic ancestor attributes: panel state carries the same attribute names and can intercept the wrong command. Keep approved independent states and source calculations. Correct Charges Trend and Employee Charges Trend together through the shared presentation renderer. Maintain the original sidebar-aware container and no-local-runtime-testing instruction.

## V2.540 — Compact trend period-value tables (8 October 2026)

Charges Overview period values are optional display disclosures, not a data filter. Preserve all authorized periods/metrics, canonical totals, sorting, independent controls and numeric export data when simplifying their layout. Never remove exact values from reports because their on-screen disclosure is collapsed. Scope changes to the two Overview trend panels and their specific export-clone handling; no local application testing or deployment.

## V2.541 — Overview spacing cleanup (8 October 2026)

Remove redundant Overview comparison prose while retaining filters, year legends, scope tooltips and exact period values. Paired cards align their lower edges and use available space for continuous plots. No calculation, database or unrelated workspace change.

## V2.542 — Respect selected years in Overview (8 October 2026)

An explicit multi-year Charges Overview filter must not silently introduce unselected prior years. Automatic same-period previous-year comparison applies only to a single effective year when comparison is requested. Multi-year totals retain their existing additive meaning.

## V2.543 — Explicit selected-year comparisons (8 October 2026)

V2.543 supersedes the automatic previous-year comparison behavior in V2.536–V2.542. In Charges Report Overview, use only effective selected years, including a single-year view. Never shift selected years backward or infer an unselected comparison year. Give each year its own identified values and percentage denominator. Keep combined totals explicitly labeled, preserve canonical employee filtering/rounding, shared authorization, existing graph controls and report contracts.


## V2.544 — Compact Overview KPI breakdown (8 October 2026)

Overview KPI details use one collapsed Year breakdown. Keep combined totals/counts visible and year identification accessible; selected-year/filter/rounding contracts remain unchanged.


## V2.545 — Full-width Company Performance (8 October 2026)

Employee Charges Trend is removed only from Charges Report Overview. Preserve employee totals, the Trends workspace and all canonical calculations. Company Performance uses the full content width with independent controls.


## V2.546 — Compact Company chart sizing (8 October 2026)

Company Performance remains full-width, but its plot must stay compact with readable normal-size SVG labels. Preserve graph data, controls and all other charts.


## V2.547 — Audit Report download layout (8 October 2026)

Charges Overview Download Report defaults to Audit Report with standard section grouping; Custom Sections retains existing visible-widget selection. Use only applied filters and selected-year data; never add a previous year implicitly. Export access/CSRF and signed section manifest remain mandatory.


## V2.548 — Report activation fix (8 October 2026)

Charges Overview must show the Audit Report layout even when report-only data is missing. Incomplete uploads must produce a specific error instead of silently reverting to Custom Sections. Signed manifest validation and server authorisation remain required.


## V2.549 — Report gauge preview repair (8 October 2026)

Remove implementation versions from the report subtitle. Category gauges and percentage labels must render completely in preview and downloaded pages; continuation tables remain legible.


## V2.550 — Overview settings and report customization (8 October 2026)

Audit Report defaults to current Overview chart settings. Report-only overrides must never change dashboard DOM controls or persisted preferences. Signed data and financial contracts remain unchanged.


## V2.559 — Canonical SOUTH Area filters (9 October 2026)

SOUTH(M) and SOUTH (M) have one Area/H.O identity, SOUTH (M); SOUTH(P) and SOUTH (P) similarly map to SOUTH (P). Plain SOUTH and the M/P areas remain separate. Use the shared normalizer for option deduplication, submitted selections, canonical financial/employee row matching, branch compatibility and reporting. Queries expand the two historical spellings; do not bulk rewrite existing records or alter financial amounts.


## V2.562 — Three-page presentation download (9 October 2026)

Audit Download Report has exactly three presentation pages: Page 1 KPI/Trend/Company/SW-Ocampos; Page 2 Category/Summary; Page 3 Area/Branch. Use only applied filters and selected-year data. Current visible graph settings or validated saved tab settings supply defaults; report overrides remain ephemeral. PDF, PNG and PowerPoint use the same cached preview page images. PowerPoint authorization is restricted to Charges Overview with existing manager/session/CSRF/signed section checks retained.


## V2.570 - Functional graph Period and dataset controls

All Charges cov_panel menus now share eight working control groups, including independent Monthly/Quarterly and Total/Employee dataset switches. Trends plot the selected period bins from existing reconciled covReportPeriods. Group charts retain their category/company/location identity; their Period row adds a month/quarter scope selector. Initial All filtered periods preserves existing totals; choosing Monthly/Quarterly selects the first available filtered bin, and All filtered periods remains available. The period scope and data mode are shown above the chart and in tooltips; percentages and scales are recomputed over the selected full model. Group projections reuse canonical ada helpers over already-filtered rows; Employee selections use existing source/monitoring dimension matching, while grouped amounts keep their existing raw aggregate rules. Company catalog zeros and approved exclusions remain. Saved controls are independent; Reset restores the applied default dataset/period and full scope. Download Report shares prepared graph choices and scope, supports report-only overrides, and preserves signed export contracts. No SQL, records, permissions, imports or Adjustment changes. This supersedes earlier guidance limiting Period/Trend Data to temporal charts.


## V2.574 - Multi-period dashboard comparisons

Charges group graphs project every applied monthly/quarterly bin into year-period cells, using existing prepared group aggregates. Monthly/Quarterly no longer selects the first period; stale single-scope preferences migrate to all comparisons. Applied month/quarter filters still constrain bins. Horizontal bars retain group identities and show each period with exact values; line graphs transpose the same cells onto a period X-axis with group/year series. Full-name checkbox/color legends permit one/multiple/all groups; deselection affects only the visual plot, not underlying data or complete company value tables. Percentages use full filtered group denominators per year/period. Separate Amount/Records scales, signed values, catalog zeros and company exclusions persist. Trend Data returns under the latest explicit user requirement. Category gains compatible Line mode. Annual keys remain on rows for the existing three-page audit report summary, while dashboard/custom table exports retain actual period-series cells. No SQL or accounting/filter/permission/Adjustment changes. This supersedes V2.570 single-period scope behavior and V2.571 removal of Trend Data.


## V2.575 - Final Company comparison cleanup

Trend Data is exposed only in Charges Trend Graph Options and its report editor. Hidden chart dataset state remains intact; removing a control does not switch stored/applied datasets. Category projection, renderer, layout and interactions remain unchanged. Company Bar now means Charges Trend-style vertical bars (the user's latest clarification), with all filtered companies in continuous compact period plots on a common metric scale. Horizontal Bar remains an alternative. JAN-DEC/Q1-Q4 use the existing prepared filtered cells; Line uses real period axes and defaults to the first three companies in the current order. One searchable full-name selector supports any, multiple, all or no companies; selection affects only Bar/Line visual visibility, never complete Company Values, financial sums or percentage denominators. Bar defaults to all companies, Horizontal/Table always retain all companies. A one-time presentation migration chooses Bar and resets plot-only selection; other settings and datasets persist. Company legend no longer duplicates a year marker for every period. Company names, tooltips, Amount/Records/Both, Total/percent/both and the existing full-height accessible Company Values disclosure remain. Company horizontal comparisons grow with the page; no new nested scroll viewport. Report accepts the new Bar setting through its existing renderer; the approved annual three-page Audit layout is retained. No database, query, filter, permission, import or Adjustment changes. This supersedes the V2.574 universal Trend Data control and the previous Company Horizontal default only.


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

V2.604 RULE: any patch that adds or changes a dashboard chart panel must follow "ORDESK Dashboard Panel Standard" in DESIGN.md (same header, same Graph Options order, same chart types, same value rows). Do not invent a new panel layout in a patch.


V2.605 RULE: every period axis in a dashboard chart shows the period AND what it covers (months for a quarter, year(s) for a month); add it to any new chart.


V2.607 RULE: a comparison of periods is always ONE chart with the periods side by side (one colour per period), never a grid of cards.


V2.611 RULE: every bar shows its value; three or more bars per group use flat staggered labels. Charts must draw after a tab switch without a reload.


V2.613 RULE: label placement is collision-checked, never fixed offsets. A new chart test must count overlaps with real dashboard numbers.


V2.614 RULE: there is one chart panel for the whole dashboard. A new chart goes through aov_panel(); no panel-specific toolbar.


V2.615 RULE: a chart that cannot show its groups legibly must switch to the Horizontal Bar list instead of drawing a smear.


V2.616 RULE: never swap the chart type behind the user's back; scroll instead.


V2.617 RULE: every Bar chart type is drawn through the shared 3D bar routine (bar3d in the Adjustment engine, decorateBars3d in the Charges engine). Do not draw a plain rect for a Bar chart.


V2.618 RULE: every Semi-donut is drawn through gauge3d (gauge3d in both engines). Do not append a bare stroked arc for a Semi-donut; the Donut style control is separate from Bar style.


V2.620 RULE (Dorm): Dorm is an Admin Office module (module key DORM, ADMIN OFFICE STAFF/MANAGER and System Admin; assignable through Custom Access). Every Dorm table carries dorm_code so more dorms plug in without a new schema. Dorm panels follow the ORDESK Dashboard Panel Standard and reuse assets/adjustment_overview.js through helpers/dorm_overview.php (dorm_panel); do not fork the chart engine. Renter personal details (address, contact, email, emergency contact) appear only on the Records view and never on the dashboard or in Download Report. An import is previewed, committed and can be undone (newest import of a year first); blank values stay blank, never zero.


V2.619 RULE: never hard-code the peso sign in the Charges engine; use pesoSign()/moneyNow() so the per-panel Peso sign switch is honoured (export: pesoOn via withPeso).


V2.620 RULE: Company KPI Cards use pesoSign() (company_scorecards.js) and the Overview KPI strip uses kpi_peso.js; do not hard-code the peso sign there.


V2.621 RULE: Charges report slides carry no header/footer/page number; do not stack several panels on one slide. Slides are laid out at their natural width then scaled to fill the 1920x1080 stage (fitSlide).


V2.622 RULE: any new slide type must go through fitSlide (collision self-check) and may never throw for density; split the content instead.


V2.623 RULE: draw chart value labels in a second pass after the bars.


V2.624 RULE: Adjustment charts take every series colour from colorFor(); never hard-code PERIOD_COLORS in a drawing routine. Trends and Overview share the same aov_panel summary.


V2.625 RULE: ranking plots (drawRanking) never draw more than one bar per branch unless six or fewer periods are ticked; wide plots scroll, they do not shrink the bars.


V2.626 RULE: wrapped ranking rows must share one scale (companyPlotRange); never draw one scale per row.


V2.627 RULE: Value Labels OFF never removes axis numbers or percent labels; periods are columns in comparison tables, never repeated rows.


V2.628 RULE: Display changes labels only; the plotted values and the side axis follow state.axis (axisPercent()).


V2.629 RULE: new dashboard panels get the Year row from dashboard_year_switch.js (no per-panel markup) and tables mark the highest value with cov-hi / aov-hi / ar-hi; do not invent another highlight style.


V2.630 RULE: group panels sort by sortValue() (first-year total of the ticked periods); never sort comparison rows by row.amount.


V2.631 RULE: a series that is a year is coloured by its year colour (state.yearColors / yearDefaults), never by its group; groups are named, not coloured, in year comparisons.


## V2.697 - Barcode installation feedback (22 October 2026)
After an eligible destination Branch receipt, keep pouch COMPLETED and barcode delivery RECEIVED; create one separate feedback task per canonically included Barcode Request. Mark Ready and Add to Draft Pouch remain separate. V2.698 eligibility preserves the migration's immutable receipt watermark and also honors the durable feedback-required marker on new verified barcode receipts, including receipts before late setup. No historical backfill or invented approvals.
Only authorized effective users of the requesting branch may submit; existing Stock Control/Admin STOCK_REQUESTS manage access reviews, with self-review (including the same real Admin actor) denied. Enforce CSRF, receipt/branch ownership, expected version, row locks and unique retry keys. Submissions/photos/reviews are append-only. Cumulative installed quantity stays between prior verified quantity and actual dispatched quantity; approval replaces the verified total, never sums revisions. Pending/returned reports do not alter verified progress. Positive reports require new installation images; remaining labels/issues require remarks. Missing/damaged/unused labels are not installed by exception.
V2.698 correction: destination receipt, checked linked delivery synchronization/history and durable receipt eligibility commit together. Feedback initialization runs afterward in its own transaction; feedback setup/storage failure cannot undo delivery. Strict canonical/receipt/authorization/linked-write failures still abort delivery. Missing eligible tasks display Awaiting Feedback and expose an effective-branch/Stock Control manage, CSRF-protected Retry Feedback action inside Barcode Requests, without another Receive. Recovery verifies unique destination receipt, original request linkage and canonical quantity, inserts only missing tasks, and retains existing evidence/approvals/timestamps. Missing or unverified tasks are never treated as Completed/approved/Legacy merely by absence. Completed feedback is read-only; received pouches with tasks or unresolved feedback obligations may be archived, but not permanently deleted. Installation images remain private and request-scoped. No new permission is granted. Runtime/database/browser checks remain owner-run and unverified.

## V2.699 - Feedback SQL and safe optional reads (22 October 2026)
Cross-table text equality in shared feedback SQL must explicitly convert to utf8mb4 / utf8mb4_unicode_ci. Installed snapshot/request collations differ; do not convert business tables or remove receipt/deletion guards. Missing or unreadable setup never means approval, zero unknown counts or a legacy exemption. Preserve numeric scope/bind checks and canonical snapshot precedence; missing-task eligibility requires exactly one whole positive dispatched quantity and one valid destination receipt. Existing evidence without a task requires reconciliation, never a new zero-progress task. Destructive retention checks fail closed (UI and locked server action), including incomplete setup; viewing, archive rules and ordinary authorized Receive remain available. Keep durable marker/original receipt times and activation floor; feedback retries are independent of committed delivery. Runtime/visual acceptance is owner-run and pending.


## V2.701 - Installation feedback administrator review (23 October 2026)
Installation Feedback Approve and Request Update retain Stock Control manage access and non-administrator separation of duties. A current ACTIVE authenticated System Admin, directly or through the existing audited Stock Control workspace, may override the feedback self-review restriction. Verify current database identities and the server-created workspace transition; displayed roles, request fields and fabricated acting-as flags do not confer administrator authority. Preserve effective reviewer and original actor IDs/emails, request/submission/action/time/remarks in existing immutable review rows; show both identities in acting review history. Keep CSRF, photos, cumulative quantities, receipt checks, version locks and all other workflows unchanged. No schema or asset change.

## V2.700 - Existing feedback setup and evidence form (22 October 2026)
Use the existing V2.697 additive migration after a verified database backup; preserve activation boundaries, prior evidence and receipt independence. No new attachment tables or historical backfill. Recovery remains the existing idempotent service and effective-role/CSRF-protected action, only after verified receipt and canonical dispatch. Offer recovery only when complete feedback setup is ready; otherwise show one administrator setup message, without repeated Retry controls. Partial reads retain available evidence. Image settings and private/temp storage prerequisites gate only new feedback uploads, never pouch Receive. Retain cumulative quantity, photo requirement for positive quantities, review transitions and immutable revisions. Show configured JPG/JPEG/PNG/WEBP count/per-file/combined limits, selected-image previews and actionable client/server errors. Hosting is owner-installed/tested; syntax/setup checks do not establish upload success.


## V2.704 - Audit field permissions and workflow (23 October 2026)
Effective AUDIT STAFF may read only their explicit Directory-ID assignments and update only their own activity. Unresolved/mismatched account links fail closed; never map historical names to logins. Only effective ADMIN or AUDIT TC/MANAGER may use coordinator workspaces, mapping diagnostics or reasoned corrections; the actual admin actor never grants effective staff coordinator rights. Existing module VIEW remains read-only. Field activity is independent per employee and never closes the report or changes existing inventory/report calculations. No updates before the inventory date, on missing-date/cancelled/inactive/closed-report schedules, or after assignment removal. Ordinary steps are forward-only; corrections require 5-500 characters and retained audit history. Unique request keys, expected latest event id, CSRF, parameterized SQL and row locks are mandatory. Current implementation has no notifications, offline queue, SMS or email. Deployment remains a manual verified-baseline operation.


## V2.705 - Audit account links and schedule recovery (23 October 2026)
V2.705: Never map Audit identities from staff names. Select existing immutable user/staff IDs, type exact Employee Code, review/confirm with CSRF and fresh actor-bound snapshot. Corrections require a reason; do not displace another account or rewrite assignment history. Existing effective-role target scopes apply; admin actor grants no staff linking privilege. Keep real actor and effective user in transactional logs; stale sessions must sign in again. Schedule loading must terminate in data, exact unlinked/empty state or error with Retry, including failed JS/API/config/migration. Actual live failures/identity must be verified on hosting before a fixed claim.
