# ORDESK SYSTEM — PRD.md

> **Document role:** Product requirements source of truth for ORDESK.
> **Reviewed against:** current ORDESK codebase on 2026-09-22.

## 1. Product Summary

**ORDESK (Office Request & Dispatch System)** is the internal operating workspace for branch-to-office and department-to-department requests, dispatches, jobs, approvals, inventory movements, audit actions, reports, secure files, notifications, and support.

The product must replace scattered manual monitoring with traceable workflows where each business item has:

- a unique reference;
- a clear owner/origin;
- a current status;
- controlled next actions;
- required proofs/attachments where applicable;
- a timestamped history;
- role/department/branch visibility;
- reportable operational data.

---

## 2. Product Objectives

1. **Single operational source of truth** for internal requests and movements.
2. **Traceability** from creation to completion, including who changed what and when.
3. **Role-safe workflows** so users only see and perform actions relevant to their responsibility.
4. **Faster coordination** between Branch, Stock Management, Billing, Audit, HR, Admin Office, Creatives/Marketing, PMMD, ADL, MIS, and System Admin.
5. **Reliable reporting** where dashboard/export totals reconcile with operational records.
6. **Production readiness** with secure authentication, protected uploads, environment-based secrets, and deployment checks.
7. **Consistent UX** so users do not have to relearn every module.

---

## 3. User Groups

### 3.1 System Admin

Responsibilities:

- user/account control;
- module permission assignment;
- workspace access/support;
- system issue center;
- safe data cleanup where explicitly supported;
- session/activity oversight;
- system health/deployment verification.

System Admin has full management access but must still produce audit records for administrative actions.

### 3.2 Branch / Retail users

Branch users create and track operational requests, receive dispatches, submit jobs/quotations/backjobs, provide payments/proofs, respond to Audit, request Billing/BSR/Booklet/Card services, submit HR/Creative requests, and receive Stock/Pouch/Display Asset items according to enabled modules.

Operational branch codes in the core Stock/Pouch/Jobs workflows include OFAR, OGAL, OMEG, ORMI, OMOA, OBIC, with SW Asia (`SWASIA`) supported by selected Jobs/Goldsmith/report logic.

### 3.3 Stock Management / Stock Control

Responsibilities include:

- Pouch workspace;
- Display Assets;
- Stock Requests and stock inventory;
- Barcode requests;
- Replenishment;
- Reimbursements;
- Jobs/Goldsmith workflow;
- related reports/history.

Multiple Stock Management accounts must operate on the shared operational pool unless a feature explicitly scopes by user.

Stock Control Jobs navigation is intentionally split into dedicated destinations: **OFJI Jobs**, **Quotations**, and **BackJobs**. The **OFJI Jobs** monitoring destination shows only normal `JOB` records assigned to the `OFJI` processing workspace across branches. Quotations and BackJobs remain separate Stock Control views, while Work Queue may still combine request types when an operational inbox is required.

### 3.4 Billing and Collection

Responsibilities include Billing ticketing, BSR, Booklet, Sales Payment Approval, Jobs payment/billing verification, and Billing reports. Team visibility is shared across the department unless explicitly restricted.

### 3.5 Audit

Responsibilities include audit findings, branch responses, charge monitoring, adjustment reporting, charge dashboards, reconciliation/import functions, and Jobs-related verification where applicable.

### 3.6 HR

Responsibilities include HR requests/ticketing, HR inventory, shared read-only analytics where granted, and secure storage where granted.

### 3.7 Admin Office

Responsibilities include Admin Supplies processing, approved stock-related flows, HR inventory read-only/operational access as implemented, and reimbursement approval.

### 3.8 Creatives / Marketing

Responsibilities include review/approval/production/dispatch/receipt tracking for marketing materials and creative requests.

### 3.9 PMMD

PMMD is the courier/transit actor for Pouch Delivery. PMMD confirms pickup/in-transit/hand-over; final receipt belongs to the destination user, not PMMD.

### 3.10 ADL / Manager / MIS

- ADL participates in Admin Supplies approval and approved shared analytics/workflows.
- Manager roles provide configured oversight/approval functions.
- MIS and System Admin operate the System Support queue; MIS does not automatically become full System Admin.

---

## 4. Product Modules and Functional Requirements

### 4.1 Authentication, Profile, and Sessions

The system shall:

- authenticate active users;
- use hashed passwords;
- rate-limit repeated failed login attempts;
- regenerate session ID on successful login;
- support secure session cookies;
- register active sessions for administrative oversight;
- prevent unauthorized page access through centralized access rules;
- support custom per-user module permission levels (`NONE`, `VIEW`, `MANAGE`).

### 4.2 Home / Dashboard / Notifications

The system shall:

- show role-relevant operational summaries;
- show pending/actionable counts;
- provide a central Notifications page;
- prevent notification leakage across roles/branches/modules;
- support read state;
- keep persistent unresolved reminders without generating uncontrolled duplicates.

### 4.3 Pouch Delivery

The system shall support:

- Branch Pouch: Branch → Stock Management;
- SM Pouch: Stock Management → Branch;
- item lists and attachments;
- assignment/dispatch/receipt history;
- PMMD courier states when PMMD is used;
- 72-hour transit measurement starting at `IN_TRANSIT`;
- final destination receive action;
- Receiver Name + Receiver ID Number for new receipts;
- historical compatibility with legacy receipt/signature data;
- Pouch Tracking and reports;
- linkage to Stock and Barcode requests without breaking request state.

Expected courier status sequence:

```text
Draft/Prepared
-> FOR_PMMD_PICKUP
-> IN_TRANSIT
-> HANDED_OVER
-> destination Receive
-> COMPLETED or domain-appropriate stored state
```

Direct/non-PMMD flows may use `SENT_TO_SM`, `FOR_RECEIVE`, or other existing states according to direction.

### 4.4 Display Assets

The system shall support:

- Stock Management creation/bulk creation of display assets;
- unique display codes;
- assignment to a branch;
- branch receive;
- return request;
- Stock Management receipt back;
- clear current location/status;
- immutable action history.

Core states include `IN_STORAGE`, `IN_USE`, `FOR_RETURN`, `FOR_RECEIVE`.

### 4.5 Stock Requests and Inventory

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

### 4.6 Barcode Requests

The system shall support barcode request creation, optional attachment/proof data, Stock preparation, correction requests, ready state, pouch linkage, in-transit synchronization, receive/completion, cancellation, and a separate history log.

### 4.7 Stock Reimbursements

The system shall support:

- reimbursement header + item lines;
- receipt file;
- Stock requester submission;
- Manager approval/return/decline;
- Admin Office approval/return/decline;
- correction and resubmission;
- final completion;
- full history.

Required main chain:

```text
PENDING_MANAGER_APPROVAL
-> PENDING_ADMIN_OFFICE_APPROVAL
-> APPROVED / completed
```

Exceptional states include `RETURNED_FOR_CORRECTION` and `DECLINED`.

### 4.8 Jobs Ticketing

The system shall support three related ticket types:

- `JOB`
- `QUOTATION`
- `BACKJOB`

A Job contains branch/customer/reference/item/service/Goldsmith/due date/price/payment/billing/audit/release information plus attachments and history.

#### Quotation requirements

- quotation number uses its own `QTN-...` identity;
- Jobs Monitoring date-range filters represent the **ticket submission date** (`job_tickets.created_at`), including Quotations and BackJobs; `due_date` is a deadline/display field and must not be used to decide whether a record matches the monitoring date range;
- Stock Control monitoring must visibly distinguish **Submitted** (`created_at`), **Due** (`due_date`), and **Updated** (`updated_at`) in the Dates column so users can see when the ticket was originally created as well as its deadline and last change;
- status is independent from Job status;
- Stock Management approval/decline must be traceable;
- client decision states may be tracked;
- conversion creates a **new Job record and new Job number**;
- quotation remains and is marked converted;
- quotation and resulting Job store reciprocal source/converted references.

Observed quotation states include:

`QTN_DRAFT`, `QTN_SENT_TO_SM`, `QTN_APPROVED`, `QTN_DECLINED`, `QTN_CLIENT_APPROVED`, `QTN_CLIENT_DECLINED`, `QTN_CONVERTED`, and correction/cancellation-related states.

#### Payment and final-release requirements

- payment updates are separate records with proof and verification metadata;
- Billing approval must be reversible only through the controlled approval-action mechanism where downstream state still allows it;
- final-payment workflows must not enable branch release/receive before required verifications are complete;
- payment state must not be inferred only from attachment existence.

### 4.9 Goldsmith Processing

The system shall support:

- assignment/processing location;
- progress and completion;
- stock/branch visibility appropriate to origin and processor;
- transfer/support session records where used;
- cancellation visibility;
- SW Asia support flow via OMOA where implemented;
- OGAL origin visibility while OFJI/Stock Control owns its processing workflow.

### 4.10 Billing Requests and BSR

Generic Billing Requests shall support branch submit, Billing receive/process/dispatch, branch receive, history, and attachments.

BSR Ticketing shall support:

- BSR submission and review;
- correction cycle;
- blank-form request flow;
- form sent/received/completed flow;
- status history and attachments.

### 4.11 Booklet

Booklet shall support two workflows:

1. Used booklet submission for verification.
2. New booklet request/release/receipt.

Used submissions must preserve invoice type and series range. Current UI requires exactly 50 series per used submission. Verification may return a submission for correction.

Booklet requests must preserve requested quantity, released quantity, issued series ranges, receive confirmation, issue reporting, and history.

### 4.12 Sales Payment Approval

For all **new** Sales Payment Approval requests, the system shall implement the V2 405 payment-routing workflow:

1. Branch and submission date/time are automatically derived by the server. Branch users cannot submit a different branch or backdate the ticket.
2. Branch enters SI Number, Item Code, Original Amount, and Discount Percentage. Discount must be numeric from 0 to 100.
3. The system calculates Discount Amount and Final Amount. The server calculation is authoritative even when the browser also previews the values.
4. Branch chooses **Single Payment** or **Split Payment**. A split request may contain multiple payment components so combinations such as Cash+Card, Cash+Bank Transfer, Card+Bank Transfer, or Cash+Card+Bank Transfer do not require separate ticket types.
5. Supported component methods are `CASH`, `CARD`, `BANK TRANSFER`, and `OTHER`. CARD requires one of `STRAIGHT`, `3 MONTHS`, `6 MONTHS`, `9 MONTHS`, or `12 MONTHS`. OTHER requires a description.
6. Every component requires an amount greater than zero and its own supporting attachment. The sum of component amounts must equal Final Amount after discount before submission is accepted.
7. CASH components route to the configurable `CASH_APPROVER` group, initially intended for Mam Angel and Mam Alice. Either active Cash Approver may approve/decline a pending Cash component; a single decision completes that component.
8. CARD and BANK TRANSFER components route to the configurable `ADL_APPROVER` group, initially intended for Mam Cherry (ADL). OTHER uses the ADL group unless a later approved product rule changes its routing.
9. If no explicit active `ADL_APPROVER` mapping exists yet, active ADL department STAFF/MANAGER accounts act as the temporary approval fallback so CARD/BANK TRANSFER/OTHER requests remain actionable. Saving an explicit ADL approver mapping immediately makes that configuration authoritative.
10. Billing sees the full request immediately after submission regardless of which approval groups are involved. Billing does not decide V2 405 components; Billing can append timestamped comments visible to Branch and relevant approvers.
11. Each component has its own `PENDING`, `APPROVED`, or `DECLINED` state and decision audit metadata. Declining requires remarks.
12. Overall request state is derived from component states: no approvals yet -> `PENDING_APPROVAL`; some approved while others remain pending -> `PARTIALLY_APPROVED`; all approved -> `APPROVED`; any declined -> `DECLINED`. Component decisions already made are retained even when another component causes the overall request to be declined.
13. Monitoring for Billing and approvers is list-only. Selecting a ticket opens a dedicated Sales Payment Approval Details page containing amount/discount computation, payment breakdown, attachments, decisions, Billing comments, and activity history.
14. Approver assignments are configurable by System Admin. Explicit active mappings take precedence over bootstrap name/department detection.
15. Existing V2 403/V2 404 `ADL_APPROVAL` records and older `LEGACY_BILLING` records remain readable and completable under their original rules; they must not be silently converted into V2 405 payment components.

New Sales Payment Approval monitoring lists sort by submission time unless a specific work-queue view intentionally uses oldest-pending-first. Duplicate SI Numbers are not globally prohibited because more than one valid request may reference the same SI.

### 4.13 HR Requests and HR Inventory

HR Requests shall support categorized requests, branch/user requester identity, priority, status, attachment, HR remarks, completion, and history.

HR Inventory shall support department inventory requests and role-safe access for HR/Admin Office according to current access policy.

### 4.14 Creatives / Marketing Materials

The system shall support:

- branch creative requests;
- material type/campaign/master data;
- review/clarification/revision/approval;
- production/dispatch;
- branch receipt;
- installation proof where applicable;
- completion;
- material items/dispatches and logs;
- reporting/masterlist.

### 4.15 Audit Findings

The system shall support:

- creation/import of audit charges/findings;
- assignment to branch;
- branch response;
- Audit review/resolution;
- master data for companies, areas, and charge types;
- audit logs;
- attachments;
- filters/reports.

### 4.16 Charges Dashboard / Monitoring / Adjustment Report

The product shall support:

- charge monitoring and settlements;
- import batches/rows;
- dashboard preferences;
- reconciliation/migration tracking;
- adjustment records/import/master values/period locks;
- shared read-only Charges Dashboard for approved departments;
- Audit management controls for the underlying data.

### 4.17 Admin Office Supplies

The system shall support:

- supply item catalog/category/UOM;
- branch requests with item quantities;
- ADL approval/partial approval/reject/return;
- Admin Office processing/preparation/release;
- receiver information;
- movements and item-change history;
- reports/monitoring.

### 4.18 Secure Storage

The system shall support department-scoped file storage with:

- metadata;
- archive state;
- permission-aware secure delivery;
- access logging;
- no direct public exposure of private physical paths.

### 4.19 System Support and Feedback

Every authenticated user shall be able to:

- submit a support request;
- add messages/attachments;
- track status;
- submit product feedback;
- rate completed support.

System Admin/MIS support operators shall be able to:

- review/assign/unassign;
- set support priority/status/internal notes;
- respond;
- resolve/close/reject/defer/plan according to current workflow;
- convert feedback to a support request;
- see history and support notifications.

### 4.20 System Administration

System Admin tools may include:

- user control;
- custom module access;
- session/workspace access oversight;
- activity monitoring;
- data cleanup with deletion audit trail;
- global search;
- issue center;
- import error logs;
- system check.

Administrative convenience must never bypass audit/security requirements.

---

## 5. Cross-Module Product Requirements

### 5.1 Auditability

Every meaningful state-changing workflow action must capture actor + timestamp and either:

- append a history/log row; or
- create an immutable movement/audit record.

### 5.2 Status integrity

Statuses are domain contracts. New code must not casually rename stored status codes. Human-readable labels can change without changing storage values.

### 5.3 Data ownership

- Branch data visibility follows branch/module rules.
- Shared department teams should see their common queue unless an explicit user-private feature is intended.
- System Admin can oversee all data but administrative actions remain logged.

### 5.4 Time

All business timestamps are interpreted/displayed in **Asia/Manila** unless a documented integration requires another representation.

### 5.5 Attachments

- common validation must be used;
- private files must not be directly exposed;
- file metadata must be stored with the owning business record or attachment table;
- user-visible error must explain invalid type/size without exposing server paths.

### 5.6 Reports

Every report/export shall use the same filtering semantics as its visible totals. A dashboard count and its drill-down should reconcile for the same filter set.

---

## 6. Non-Functional Requirements

### Security

- CSRF protection on state-changing requests.
- Prepared/escaped database input handling.
- Password hashing.
- Login throttling.
- Secure cookies on HTTPS production.
- Role/module authorization on server side.
- Upload MIME/content validation.
- No credentials committed to Git.

### Reliability

- Multi-table workflow actions must be atomic when partial updates would corrupt state.
- Duplicate browser submissions/retries should not create duplicate business actions where dedupe/idempotency is feasible.
- Logs/movements must allow reconstruction of important actions.

### Performance

- Index status, reference number, branch, owner, date fields used in frequent queues/reports.
- Paginate or limit large operational/history lists.
- Avoid loading full attachment contents into list pages.

### Maintainability

- Reuse shared helpers.
- Keep domain logic out of duplicated page snippets where it can be centralized.
- Every schema/workflow/design contract change updates the relevant `.md` guide.

### Usability

- responsive desktop/mobile operation;
- English labels;
- readable statuses;
- clear next actions;
- consistent navigation/buttons/tables/forms.

---

## 7. Product Acceptance Criteria for Any Future Feature

A feature is ready only if:

1. correct users can access it;
2. incorrect users cannot access or execute it even by manually posting a URL;
3. expected success path works;
4. correction/reject/cancel path works if applicable;
5. history/audit data is created;
6. relevant notification/badge appears only to intended recipients;
7. reports remain consistent if the feature affects reportable data;
8. attachments are securely validated if used;
9. schema upgrades preserve existing data;
10. desktop/mobile UI is consistent with ORDESK;
11. no PHP warnings/errors are exposed in production mode;
12. related documentation is updated.

---

## 8. Out-of-Scope by Default

Unless separately approved, future patches should not automatically:

- replace PHP/MySQL with another framework;
- introduce a separate authentication provider;
- split ORDESK into microservices;
- change all legacy status codes;
- expose a public API for internal data;
- move private attachments to public web paths;
- delete historical data to simplify a workflow;
- redesign unrelated modules during a focused bug fix.

These can be future projects, but require an explicit architecture/product migration plan.

### Stock Control Monitoring chronology (Patch V2 402)
Stock Control users must see OFJI Jobs, Quotations, and BackJobs in submission chronology, with the latest submitted ticket first. Filtering by a submitted-date range must preserve the same chronology. Later edits or workflow updates must not move an older submitted ticket ahead of a newer one.

#### Sales Payment Approval usability update - V2 407

For Split Payment entry, Branch users can remove accidentally added payment components before submission. Payment 1 remains required; Payment 2 onward has a visible Remove Payment action. Removing a component immediately updates row numbering and the payment-total validation, with confirmation when the row already contains entered data or an attached file.

#### Sales Payment Approval attention notifications - V2 408

The Sales Payment Approval workflow shall provide persistent operational awareness in addition to the monitoring list. ADL users shall see an attention badge while ADL-routed payment components remain pending, even when the configured decision-maker is another ADL account. Billing shall receive an active Sales Payment Approval notification and sidebar count for unresolved requests so the Billing team can review payment/approval status and add comments when needed. These notifications do not change approval authority.


#### Sales Payment Approval naming - V2 409

The former Card Approval/Card Ticketing user-facing terminology is retired. The official product name is **Sales Payment Approval**, reflecting support for CASH, CARD, BANK TRANSFER, OTHER, split payments, discounts, routed approvals, Billing review/comments, and audit history. Internal legacy identifiers remain unchanged for compatibility.

## Audit Charges Monitoring — Quarterly / Monthly Trend (V2 411 / V2 412)
- The original **Quarterly Trend** remains available. Audit can switch the same widget between **Quarterly Trend** and **Monthly Charges Trend**.
- Quarterly shows Q1-Q4; Monthly shows January-December, including zero-value periods so chronology never shifts.
- The trend uses the same canonical filtered dataset as the Charges KPI cards and shows amount plus record count.
- The year in the title is dynamic from the active Year filter; it is not limited or hard-coded to 2026.
- Employee Charges-only views use Employee Charges rows; normal Total Charges views continue to exclude Employee Charges from financial totals.


## Audit Charges Monitoring focused workspace UI (V2 413)
Audit users shall no longer receive every analytics widget in one continuous dashboard. The Dashboard provides five focused workspaces while preserving the same filters, calculations, routes, imports/exports, permissions, and saved visualization settings.

- **Overview:** KPI cards, Charges Trend, top Branch Performance, Category Breakdown.
- **Trends:** dedicated Charges Trend analysis.
- **Branch & Company:** Branch Performance, Company Breakdown, focused Branch Dashboard.
- **Audit Matrix:** Audit Matrix plus Detailed Audit Report.
- **Management:** Management Summary, Employee Status Summary, Employee Charges Monitoring, and Audit-only dashboard customization.

The trend dataset selector shall allow Total Charges and Employee Charges to be compared separately without combining Employee Charges into the Total Charges accounting KPI.

## Patch V2 415 — Employee Charges Location Context
Audit users must be able to identify the Branch / Section represented by each employee in `Employee Charges Monitoring` under the current dashboard filters. The summary groups by Employee Code + Employee Name and exposes all distinct Branch / Section values represented by that employee's filtered Employee Charge records. Existing Employee Charges totals, records, status logic, filters, and accounting separation remain unchanged.

## Patch V2 416 — Executive Home Greeting
The CEO / Executive Home page MUST use the standard ORDESK time-aware greeting instead of the static `Executive Workspace` hero title. The greeting follows `Asia/Manila` time and the authenticated Executive user's name. No Executive permissions or workflow behavior changes are introduced by this presentation update.



## Patch V2 417 — Charges Monitoring All Records
Audit users can open an aggregate `All` Records view to review every Charges Monitoring record in one list while retaining the existing category-specific views. The aggregate list must identify each record’s source category and support existing filters, search, pagination, record details, and filtered Excel export. `All` is a reporting/view state only and does not change category classification or accounting calculations.

## Audit Full Branch / Company Requirement (V2 418)

Audit users must be able to see every applicable Branch and every Company in the `Branch & Company` workspace under the current filters. The view must not be limited to the top 10. Branch/Company totals and record counts come from the canonical filtered Audit dataset. Applicable master entries with no matching activity must still be shown with zero values at the bottom. Overview may continue showing a compact top-five Branch preview with a link to the dedicated workspace.

## Audit Records Live Filtering (V2 419)
Audit users must be able to refine Charges Monitoring Records without pressing Apply. Year, Month, Quarter, Status, and Branch changes immediately refresh the result set. Search updates after a short typing debounce. All other active filter values remain selected when one filter changes. The behavior applies to every charge-category Records tab, including the aggregate All view. Clear Filters resets only the current Records category to its default unfiltered state.

## Patch V2 421 — Mixed Records Comparison Filters

Audit users can mix multiple values when reviewing Charges Monitoring records. Year, Month, Quarter, Status, and Branch support multi-selection. Values within one filter use OR semantics, while different filters are combined with AND semantics. Example: `(2025 OR 2026) AND (JANUARY OR FEBRUARY) AND (SMMB OR ROSA)`.

The same selected combination must be preserved by pagination, category navigation, record details links, and Export Filtered Excel. Search remains live and combines with all checkbox filters.


## Audit Rounding Reconciliation (V2 424)

For Charges Monitoring reconciliation, ORDESK shall treat centavo differences below PHP 0.05 between Total Charges and Employee Charges as an accepted rounding variance. Dashboard comparison values may reconcile to the Total Charges reference when the difference is 1-4 centavos. Differences of PHP 0.05 or more remain actionable variances. Raw transaction and exported amounts are never modified by this rule.

## Patch V2 425 — Audit Branch / Section Visibility
Audit users must see Branch/Section terminology consistently anywhere Charges Monitoring uses the `branch_section` dataset, including filters, Records, Branch/Section Performance, Audit Matrix, focused dashboard, import preview, and detailed reports. Existing backend filtering and source data remain unchanged.



### V2 426 — Area / H.O canonical value
Audit treats `H.O` and `H.O.` as the same Area / H.O value. The canonical user-facing/system reporting value is `H.O`. Filters, dashboard aggregation, Branch / Section dependency metadata, records display, manual/bulk entry, import normalization, and Excel exports must not split these punctuation variants into separate Head Office groups. Historical raw rows that still contain either spelling remain filter-compatible; no destructive database rewrite is required.

## V2 427 — Dynamic Trend Context

Charges Monitoring must identify the selected year and Main Category scope directly in the trend title. Single-category selections display the category name, two-category selections display both names, and selections of three or more categories display the selected category count. All Categories keeps the base year trend title. This is a contextual presentation requirement only; existing filtering and trend calculations remain authoritative.


## V2 428 — Latest-Workbook Company Breakdown
For Audit Charges Monitoring, the dedicated Company Breakdown is sourced from the company values present in the latest completed Excel import. Current filters determine each visible company's record count and amount, but the visibility catalog itself comes from the latest workbook. Companies no longer present in that workbook are excluded from Company Breakdown without deleting historical records or Company masterlist entries.

## V2 429 — Company Breakdown Requirement
The Audit `All Company Breakdown` must continue to show all catalog companies, including zero-activity entries, except for the two explicitly excluded display entries: `Ocampo's Fine Jewellery` and `SilverWorks`. `San Gimignano Holdings` and all other zero-activity companies remain visible.

## V2 430 — Audit Donut Trend Percentage Share

For donut/pie Charges Trend views, ORDESK shall display a percentage share beside each period amount and shall format quarter/month record labels with a colon separator. The percentage denominator is the current filtered trend total. Zero-total periods display `0.00%`. Existing financial calculations and source amounts remain unchanged.

## Audit donut value customization (V2 431)
Audit users can choose whether Donut Charges Trend period rows show the peso total, percentage share, or both. Selection is saved per user and applies to monthly and quarterly donut views. Percentages are computed from the current filtered trend total. This is a display preference only; raw and reconciled amounts remain unchanged.


## V2 432 — Adjustment Report Quarter Filtering

Audit Adjustment Report Dashboard supports a single Quarter selector: All Quarters, Q1, Q2, Q3, or Q4. The selected quarter constrains dashboard KPI cards, company/reason/location/type summaries, monthly trend/calculation, and Export Current View to the corresponding three reporting months. Month selections remain available inside the active quarter; conflicting months outside the selected quarter are discarded so the dashboard never presents an ambiguous Quarter + Month combination. When a specific valid month is selected, reporting narrows to that month. Clear Filters returns to the selected year with All Quarters and All Months.

## V2 433 — Unified Audit Dashboard Experience

Adjustment Report Dashboard shall follow the established Charges Monitoring dashboard pattern so Audit users interact with both reporting modules consistently. The redesign is presentation and navigation focused: Adjustment Report continues to calculate from its existing posted adjustment dataset and existing filters.

The dashboard provides five workspaces: **Overview**, **Trends**, **Location & Company**, **Analysis**, and **Management**. Overview shows Records, Net Amount, Positive, Negative, Total SKUs, and Item Qty; Trends supports Monthly/Quarterly views and calculation transparency; Location & Company shows filtered transacting-location and company summaries; Analysis shows Reason and Adjustment Type breakdowns; Management shows operational indicators plus Warehouse and Source summaries.

All workspaces must preserve the current Year/Quarter/Month synchronization, multi-select filters, search, export scope, posted-record computation, and responsive behavior. No adjustment record, import, posting, correction, permission, or database semantics are changed by this dashboard alignment.

## V2.516 — Workspace report downloads

Adjustment dashboards offer contextual PNG Image, PDF Report and Excel Data from one header control. All five workspaces use their active filtered, visible summaries and independent graph settings. PDF is paginated; long PNG reports download as a ZIP of readable image pages; XLSX contains Summary plus relevant workspace sheets, numeric values, percentage columns, formatting and frozen headers. Report headers show workspace, applied filters, generated-by and Asia/Manila time. No separate Report Center or raw-record replication is added.

## V2.517 — Selected visual dashboard exports (supersedes V2.516 rendering)

PNG/PDF preserve selected live dashboard components: KPI cards, vertical charts, ranking bars, complete labels and Qty/SKU summary rows. Export-safe DOM clones remove interactive controls and application chrome; report metadata records current selections. Excel remains structured numeric data and uses the same section selection. One contextual Download Report dropdown offers Select all/Clear and per-section checkboxes. No selection produces a useful validation message.

The header uses two aligned columns; export status stays within the actions column and does not displace the title/buttons. Local html2canvas 1.4.1 is loaded only for visual downloads. PDF uses PNG images with aspect-ratio-preserving placement and intact chart cards; long ranking lists paginate by complete rows. No analytical recalculation, database query, schema migration, permission change or deployment. All export files use existing authorized dashboard state. V2.516 prerequisites remain installed.

## V2.518 — Shared report preview (7 October 2026)

Adjustment workspaces: Overview, Trends, Location & Company, Analysis, Management. Charges workspaces: Overview, Trends, Branch / Section & Company, Audit Matrix, Management. Download Report opens a contextual dialog with active-filter details, available-section checkboxes, Select all/Clear, PNG/PDF/Excel choices, an output preview, Update Preview, Reset, Cancel and Download. Default selection is the first three available sections unless this browser session has a saved selection; Reset restores that selection and PDF. Empty selections remain empty until changed.

PNG/PDF preview uses the selected actual dashboard cards, including current colors, Qty/SKU modes, percentages and local Company month/quarter selections. Long lists continue in complete row groups with repeated titles. PNG produces one image or numbered images in a ZIP. PDF embeds the exact cached preview images with aspect-preserving placement. Excel preview lists the actual selected sheet names and row/column counts; the workbook contains Summary/filter provenance plus only the selected sections, numeric amounts/counts/percentages, frozen headers and filters. Percentage cells are fractional numeric values; PHP money columns use peso formats and count columns use integer formats.

Changing selection/format marks the preview stale and disables Download until Update Preview succeeds. Success uses an automatically dismissed toast. Header actions are Open Records, Download Report and Dashboard Tools; existing secondary actions remain available within Tools. No separate Report Center.

## V2.519 — Charges dashboard and dashboard sorting (7 October 2026)

Charges Overview, Trends, Branch & Company, Audit Matrix and Management retain their existing workspace routes and scopes. The header, filters, six existing KPIs, controls and full lists use a consistent visual hierarchy. Charges Summary supports the existing Monthly/Quarterly and Total Charges/Employee Charges selectors, plus independent Amount/Records/Both, Total/%/Total + % and series colors. Preserve Bar, Line, Donut and Table preferences, focused Branch Dashboard, employee/management summaries, customization, Matrix and latest-40 detailed report.

Full Branch/Company lists retain every authorized group, including zero values and complete company names. Use stacked full-width tables, sticky headings, bounded scrolling and responsive labels. Main plots remain continuous; smaller screens wrap period groups without horizontal chart sliding. Keep the Audit Matrix as an accessible bounded table on small screens.

Add independent Default order / Highest to Lowest / Lowest to Highest to comparable panels across Charges and Adjustment workspaces. Use the currently selected raw metric; Both uses Amount/Qty. Signed values, counts, stable ties and missing values have defined ordering. Fixed mixed KPI cards stay in their existing positions. Changing one panel's order does not change another panel's selection or source data.

Shared PNG/PDF previews preserve the current sorted visual layout, chosen colors and shares. Excel includes Summary provenance and selected sections with numeric amounts, record counts and fractional shares; panel sort appears in provenance. Existing permissions, imports, records, raw Excel export, historical data and financial aggregation remain unchanged. Live database and deployment verification remain the operator's responsibility after uploading the patch.

## V2.520 — Compact Charges Overview KPIs (7 October 2026)

The six Charges Overview metrics remain Total Charges, Employee Charges, Lost Product, SR Charges, Accountability and Other Charges, with existing icons, amounts and counts. Use the same compact KPI component as Adjustment instead of the larger V2.519 Charges typography/padding. Preserve a clear label/value/records hierarchy and equal card heights. Currency stays on one readable line at supported widths.

Charges uses three columns above 1024px, two columns at tablet widths and one column at 600px and below. Its KPI section uses 12px padding and 16px radius; card gaps are 10px. Adjustment retains its existing five/three/two/one column rules and all calculations. No other dashboard section or workflow is redesigned in this refinement.

Acceptance: compare both components' geometry and typography at 1920/1366/1024/768px and phone widths; preserve the Adjustment before/after rendering; ensure all six Charges values/counts remain visible, with no horizontal page overflow and equal heights. Verify modified PHP syntax, shared CSS parsing and existing KPI Preview & Download behavior using isolated fixtures before changed-file-only delivery.

## V2.521 — Charges KPI color correction and single desktop row (7 October 2026)

Restore the Charges KPI visual design: blue Total Charges, green Employee Charges, red Lost Product, purple SR Charges, amber Accountability and neutral Other Charges cards/icon boxes. Put all six in one desktop row; tablet/mobile remain responsive. This corrects the V2.520 CSS cleanup regression without changing financial calculations, reconciliation, counts, permissions, filters, graph logic or reporting behavior. Validate all six color presets and screenshot amounts, not just sizing.

## V2.522 — Hide Adjustment dashboard diagnostic/help/type panels (7 October 2026)

Adjustment users see the header, tabs, filters and relevant KPI/chart panels without the first-open diagnostic panel, percentage-help disclosure or Type Summary table/Sort control. The removal applies to full-page and workspace-fragment rendering. Management retains its applicable List Display controls, customization and summaries. Type Summary is omitted from Customize Dashboard and the rendered-section export scope. No source data or calculations are removed.

## V2.523 — Adjustment Analysis Records (7 October 2026)

Type of Adjustment, Reason of Adjustment and Inventory Category Breakdown each support Qty / SKU / Records / Both. Records plots the posted-row count for each group, including rows without Item or Quantity. Add an aligned Records row. Total / % / Total + % works independently; Records share uses all records in the active filtered results. Existing Both remains Qty + SKU. Other workspaces retain their metrics.

## V2.524 — Adjustment Summary Records (7 October 2026)

Adjustment Summary offers Qty / SKU / Records / Both for Monthly and Quarterly graphs. Records displays posted rows per selected period, an aligned Records row and Total / % / Total + %. Records % uses period count divided by all records in the active filtered results. Its selection, sorting and Records color remain independent from Analysis graphs.

## V2.525 — Location Records and independent Analysis periods (7 October 2026)

Locations and SW/Ocampos Graph Data offers Qty / SKU / Records / Both. Records bars use count scales and support Total/%/Total + %; counts remain totals when another metric is selected. Type of Adjustment, Reason of Adjustment and Inventory Category each offer Monthly/Quarterly plus multi-select Jan–Dec/Q1–Q4 and All. All restores existing filtered totals; selecting periods recalculates only that graph. Each mode retains its selections independently. Empty matching periods show zero counts; no invented records are introduced.

## V2.526 — Adjustment graph button handling (7 October 2026)

Fix unresponsive new controls in Analysis and Location & Company. Monthly/Quarterly and multi-period buttons, Qty/SKU/Records/Both and Total/%/Total + % use delegated local updates after full-page loads and tab changes. Preserve independent selections and existing controls. Display a short graph-specific status if a graph cannot update; other graphs remain usable.

## V2.527 — Analysis period identifiers (7 October 2026)

Every Analysis panel with a loaded period model shows JAN–DEC or Q1–Q4 identifiers on each enabled series and each aligned value row, including single-period selection. Multiple selections compare separate values rather than displaying only their combined total. Responsive continuous category groups wrap without horizontal sliding. Period-specific values remain present in table layout and exported spreadsheets.

## V2.528 — Charges Report module name (8 October 2026)

Sidebar navigation displays Charges Report and the dashboard heading/browser title displays Charges Report Dashboard. Charges entry/records pages, Home links, permission display labels and report titles use the same module name. Existing features and access remain unchanged.

## V2.529 — Employee Charges whole-peso display (8 October 2026)

Employee Charges KPI and Employee monthly/quarterly trend totals use whole-peso display rounding for all years: .00–.49 down, .50–.99 up for positive amounts. Example: 828,819.89 displays 828,820.00 and naturally matches financial Total Charges of 828,820.00. Original source amounts remain available in the KPI tooltip and raw records/exports.

## V2.530 — Hide rounding annotation (8 October 2026)

Employee Charges KPI supporting text displays only the record count, matching other KPI cards. Its existing rounded amount and raw-total tooltip remain.

## V2.531 — Unified Charges Details (8 October 2026)

Charges Details is the unified New Entry workflow. Default Employee Code, Employee Name, Employee Status and Charges Status remain visible. Shared transaction, branch, area, company, control, amount, attachment and remarks fields remain. Choosing Lost Product or Other Charges adds Category, Code/Description, Particular/Details and Quantity; Accountability requires Particular and Quantity; SR adds its existing negative and positive category/code/quantity fields. One Save Draft or Save & Post creates a financial row plus a linked EMPLOYEE row with the same amount. The canonical Total Charges dashboard continues counting only its four financial categories, with Employee Charges separate. Editing, posting, cancellation, reversal and settlements made from either linked record resolve to the financial record and synchronize its employee counterpart. Existing unlinked drafts remain editable without converting history. Services history, bulk entry and import remain available.

## V2.532 — Directory mapping and type categories (8 October 2026)

SW/Ocampos filters Branch/Section in Charges Details. Selecting a Directory branch automatically selects its group, Area/H.O and Company and replaces stale values from the previous branch. All 79 Directory codes are available without requiring historical charge records. New branches outside the Directory are rejected; an existing linked draft with a branch absent from the current Directory remains editable without inventing a mapping. Category options change with Charges Type: Lost Product (23), Accountability (1), Other Charges (6), SR Negative (13) and SR Positive (14). Other Charges retains SERVICES CHARGES as a source category; SERVICES remains excluded from the top-level Charges Type dropdown.

## V2.533 — Charges Details controls correction (8 October 2026)

Corrected the V2.532 SW/Ocampos dropdown markup which prevented mapping initialization. Group filtering, branch Area/H.O and Company auto-fill, and type-specific Category selection retain the approved V2.532 behavior.

## V2.534 — Restored and unified Charges Categories (8 October 2026)

Charges Details offers 22 identical product categories for Lost Product, SR Negative and SR Positive. EARRING is consolidated into EARRINGS; SAMPLE and SAMPLES are consolidated into SAMPLES across these choices. Accountability restores its ten original categories: OFFICE SUPPLIES, OFFICE EQUIPMENT, COMPUTER EQUIPMENT & SYSTEM, COMPUTER PERIPHERALS, COMMUNICATION DEVICE, CAMERA ACCESSORIES, PAYMENT GATEWAY DISPLAY, FURNITURE & FIXTURES, TRANSPORTATION EQUIPMENT and MARKETING COLLATERALS. Other Charges choices remain unchanged.

## V2.535 — Multiple Charges Details items (8 October 2026)

Charges Details supports Add Item and Remove Item for all four Charges Types. Each item has its own category/details and quantity; non-SR items have Unit Price and computed Item Amount. SR items retain independent negative/positive categories, codes and quantities and add a manual Amount. Total Charge Amount is read-only and sums all rounded item amounts. Employee details, mapping, attachment and remarks remain shared. Unsaved rows persist during type switching; validation failures retain scalar item inputs for retry. Record Details displays each saved item for financial and linked employee views; draft Edit reloads all items. One submission remains one financial record and one linked employee record, regardless of item count.

## V2.536 — Charges Overview period comparison (8 October 2026)

Overview defaults to the latest year containing charge records, all months and quarters, showing current values only. After Apply Filters, KPI cards show the prior amount and currency/percentage difference, Charges Summary compares matching month/quarter positions, and Branch/Section and Category previews show paired current/prior bars with exact values. Example JAN–FEB 2026 compares with JAN–FEB 2025; Q1 2026 compares with Q1 2025; 2025 compares with 2024. Multiple selected years compare their aggregate with the matching shifted-year set. No previous matching records displays No comparison data; a zero previous amount with existing records has no percentage rate. Reset returns to the current-only latest-year overview. View All continues navigating to the existing detailed workspaces with current filters.

## V2.537 — Charges Overview UI/UX polish (8 October 2026)

Charges Report Overview uses six compact semantic KPI tiles on wide desktop, a full-width Charges Summary, then side-by-side Branch/Section Performance and Category Breakdown. Narrow content widths adapt to three/two/one KPI columns and stacked graph panels. Branch rows display their sorted position. Category rows display current Amount and/or Records share according to Graph Data. Exact values and prior-period comparisons stay visible with full-value tooltips. View All, widget visibility and existing visual preferences remain available.

## V2.538 — Audit-approved Charges Overview (8 October 2026)

Charges Overview contains a continuous six-indicator summary; paired Charges Trend and Category Breakdown; full-width top-five Branch/Section Performance; Employee Charges Trend and top-five Company Performance; and Audit Matrix Summary. The category default is a semi-donut share view, employee default is Line, main trend default is Bar, branch/company default is horizontal Bar. Each graph has independent Graph Options for compatible chart types, Amount/Records/Both, Total/%/Total+%, Colors, Sort and Reset, persisted per signed-in account in the browser. View All opens detailed Trends, Branch & Company or Audit Matrix with filters retained. Existing Management widget visibility controls still govern the sections (the quarterly/trend widget governs both trend previews). The matrix preview uses actual quarter columns from the existing Audit Matrix, not invented category matrix values. Latest-data-year opening and previous-year comparison after explicit filter application remain V2.536 behavior.

## V2.539 — Overview chart proportions and Display controls (8 October 2026)

Charges Trend and Employee Charges Trend use a larger readable plot with numerical axes, quarter/month labels, current/prior series identity and complete aligned values. Quarterly plots also display exact values above the corresponding period groups; current/prior value labels occupy separate vertical lanes. Category Breakdown shows one current-period semi-donut per enabled metric for each category, with compact prior-year amount/percentage text rather than a duplicate prior-year gauge. Four categories therefore occupy a compact two-by-two layout in Amount mode. Display Total/%/Total+% must change independently from Amount/Records/Both. Explicit Monthly selection is retained; Quarterly is already the default in the source and is not forced over selected filters.

## V2.540 — Compact trend period-value tables (8 October 2026)

Charges Trend and Employee Charges Trend replace repetitive period/year value blocks with one collapsible Period values comparison table. Default is collapsed for a cleaner Overview. Expanded state displays period rows with Current and Previous columns, complete amounts/counts or selected percentages, and the year scope once above the table. Both uses separate Amount and Records tables inside the same disclosure. The expanded table state survives per-panel control redraws while on the page; reopening the page starts collapsed. All filtered periods remain accessible through bounded vertical scrolling. Existing Graph Options/Table mode, sorting, colors, reset, View All, category gauges and other workspaces remain.

## V2.541 — Overview spacing cleanup (8 October 2026)

Charges Report Overview removes the comparison sentence between Filters and KPI cards. Charges Trend/Category Breakdown and Employee Charges Trend/Company Performance align at their lower edges; trend plots adapt to available paired-panel space. Company rows use tighter spacing, with full names and exact values preserved. Period values remains optional and collapsed initially. Independent controls and reports retain their existing behavior.

## V2.542 — Respect selected years in Overview (8 October 2026)

Selecting 2026 + 2025 displays the combined selected-year totals and activity only. Do not add a 2025 + 2024 comparison series, KPI comparison amounts/change percentages, category prior captions or previous-value columns. This applies to every Overview chart and table, including Company and Employee trends, and report output. A single effective year retains the existing requested same-period previous-year comparison. The initial latest-year view remains governed by the existing comparison-request flag.

## V2.543 — Explicit selected-year comparisons (8 October 2026)

Default Overview shows the latest data year alone. Selecting 2026 shows only 2026; selecting 2026 + 2025 shows separate 2026/2025 series, values and records; three or more years show only those years. The same month/quarter and organizational/category filters apply to every year. KPI cards label their overall amount Selected Years Total for multiple years and show per-year amounts/counts below; exactly two selected years also show an explicitly labeled newer-year vs older-year amount/% change. A zero comparison base has no percentage. No automatic previous-year data is added. Charges Trend, Employee Charges Trend, Category Breakdown, Branch/Section, Company and Audit Matrix previews follow the same year scope. Existing independent controls and selected-period navigation remain.


## V2.544 — Compact Overview KPI breakdown (8 October 2026)

The Charges Report Overview summary shows six headline totals/counts and one scope label. Multiple selected years enable a collapsed Year breakdown with year amounts/counts and two-year change. Single-year view has no comparison disclosure.


## V2.545 — Full-width Company Performance (8 October 2026)

Overview More insights now contains full-width Company Performance and Audit Matrix Summary. Company Chart Type supports Bar, Line and Table. Employee Charges remain available in the KPI strip and existing Trends workspace.


## V2.546 — Compact Company chart sizing (8 October 2026)

Company Line view uses a 300px desktop plot and 250px smaller-screen plot, instead of increasing height with panel width. Both retains separate compact metric plots.


## V2.547 — Audit Report download layout (8 October 2026)

Audit Report provides Executive Overview (KPI, Charges Trend, Category, Company, SW/Ocampos) and Detailed Performance (Charges Summary, Branch/Section, Area/H.O). Landscape continuation pages retain complete rows. Preview navigation shows one page at a time. PDF/PNG download the cached preview images; Excel includes corresponding numeric sheets. Area/H.O is the existing data dimension, not a new department field.


## V2.548 — Report activation fix (8 October 2026)

V2.548 makes Audit/Custom selection visible by the authenticated Charges Overview context. The modal subtitle shows V2.548 for upload verification. Incomplete report sources trigger an actionable message naming the required PHP files.


## V2.549 — Report gauge preview repair (8 October 2026)

V2.549 fixes cropped Category Breakdown gauges in Audit Report and removes the version subtitle. Opening the dialog or navigating pages resets the relevant scroll position. Actual page count includes continuation tables.


## V2.550 — Overview settings and report customization (8 October 2026)

Download modal adds collapsed Customize report charts: per-graph Type, Graph Data, Display, Sort, Colors, and Trend Period/Total or Employee. Reset to Overview settings re-reads current dashboard values. SW/Ocampos has independent report defaults. Update Preview applies overrides; PDF/PNG uses cached preview. Custom Sections retains current dashboard visuals.


## V2.551 — Audit report page grouping (8 October 2026)

Audit Report Page 1 groups KPI Summary, Charges Trend, Category Breakdown, Company Performance and SW/Ocampos Breakdown. Page 2 begins Charges Summary, Branch/Section Performance and Area/H.O Performance. Only detailed tables continue; duplicate standalone Chart Values pages are removed. Per-graph report customization remains available.


## V2.552 — Grouped detail page (8 October 2026)

Page 2 must show Charges Summary in full plus Branch/Section and Area/H.O first five groups side by side. If a section exceeds five groups, a visible continuation note points to the following pages, which contain only remaining groups and the section total.


## V2.553 — Presentation graph options (9 October 2026)

Charges Trends Summary and Branch/Company/Area panels use independent collapsed Graph Options (Type, Graph Data, Display, Colors, Sort). Report customization now includes Charges Summary, Branch and Area. Audit export has exactly two presentation pages: accepted executive page plus complete summary/area/branch page, without first-five cutoff or continuation pages.


## V2.555 — Overview composition (9 October 2026)

Overview adopts the accepted report composition as a flexible interactive dashboard: compact KPI, Trend/Category, Company/SW-Ocampos, Summary/Area left and Branch right. Branch shows Top 10 in selected sort order with View All linking to complete Branch/Company workspace. Matrix remains accessible below. Widget visibility for existing panels is retained.


## V2.557 — Simplified Audit Overview (9 October 2026)

Overview shows only KPI Summary, Charges Trend, Category Breakdown, Company Performance and SW/Ocampos Breakdown, as requested by Audit. Detailed Charges Summary, Branch/Section, Area/H.O and Audit Matrix previews are removed from visible Overview; their dedicated workspaces and full report sources remain available. This supersedes the Overview additions in V2.555/V2.556.


## V2.559 — Canonical SOUTH Area filters (9 October 2026)

Area/H.O dropdown displays SOUTH (M) and SOUTH (P) once each. Each selection includes rows stored with or without the space before the parenthesis. Trends, Overview, Branch/Company and exports inherit the shared canonical filter identity. Checkbox edits still require Apply Filters. The filter summary and Trends chart subtitle identify the applied Area/H.O selection; All Areas remains valid for unrestricted/all-option selections.


## V2.560 — Branch Performance in Trends (9 October 2026)

Trends contains Charges Summary followed by full-width Branch / Section Performance. Branch shows the top ten groups in the selected sort order, with View All leading to the complete filtered Branch & Company workspace. Its existing branch widget visibility preference is respected. Each chart has independent Graph Options: Bar/Line/Table, Amount/Records/Both, Total/percent/both, colors, sort and reset. Branch uses the existing canonical branch analytics dataset (Total Charges normally, Employee Charges in the Employee-only category view) and the same applied filters and selected-year scope. Charges Summary Trend Data/Period controls remain independent.


## V2.562 — Three-page presentation download (9 October 2026)

Audit Report is three 16:9 landscape presentation pages with the approved section grouping. Area and Branch include every selected group; Company retains the existing top-five executive preview. Read graph type/metric/display/sort/colors from current Overview panels and saved Trends/Branch & Company settings for absent sections, including Summary Period/Trend Data. Download modal retains independent report customization, Reset to tab settings and Update Preview. Formats: PDF, PNG (three images in ZIP), PowerPoint (.pptx, three slides matching preview), Excel (complete source tables). PowerPoint slides contain report page images; chart changes occur in report customization before download.


## V2.565 - Company and line controls

Company Performance includes every company already present in the existing filtered aggregate, including applicable zero-activity rows; existing business exclusions remain. No new query or financial change. Independent Line Value Labels ON/OFF defaults ON, persists with graph options, and follows dashboard settings into report customization. Collision-free labels use bounded free lanes; values too crowded for a lane remain accessible through exact point tooltips and complete value tables. Axis ticks use abbreviated names with full-name tooltips rather than unexplained ordinal labels. Company horizontal list uses compact rows and sticky header/vertical scrolling. Reports remove Top 5 truncation, retain all company rows and share denominators, and chunk dense horizontal/table companies. Existing three-page readability limits still apply to exceptionally dense exports; Excel retains complete rows. Adjustment is unchanged.


## V2.570 - Functional graph Period and dataset controls

All Charges cov_panel menus now share eight working control groups, including independent Monthly/Quarterly and Total/Employee dataset switches. Trends plot the selected period bins from existing reconciled covReportPeriods. Group charts retain their category/company/location identity; their Period row adds a month/quarter scope selector. Initial All filtered periods preserves existing totals; choosing Monthly/Quarterly selects the first available filtered bin, and All filtered periods remains available. The period scope and data mode are shown above the chart and in tooltips; percentages and scales are recomputed over the selected full model. Group projections reuse canonical ada helpers over already-filtered rows; Employee selections use existing source/monitoring dimension matching, while grouped amounts keep their existing raw aggregate rules. Company catalog zeros and approved exclusions remain. Saved controls are independent; Reset restores the applied default dataset/period and full scope. Download Report shares prepared graph choices and scope, supports report-only overrides, and preserves signed export contracts. No SQL, records, permissions, imports or Adjustment changes. This supersedes earlier guidance limiting Period/Trend Data to temporal charts.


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


V2.605: every period axis now says where the bar comes from. Under a quarter label (Q1) a smaller second line shows the months it covers (JAN-MAR, APR-JUN, JUL-SEP, OCT-DEC); under a month label it shows the year or years the numbers cover (for example 2026 / 2025). The second line is fitted to its column (shortened, then dropped) so it never overlaps, hover text, the Table view, the Horizontal view and Download Report carry the full wording (for example Q1 (January - March)), and the same rule applies to every Bar and Line chart drawn by the Adjustment chart engine. No total changes.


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


V2.620 (Admin Office 4.18 Dorm): Admin Office users get a Dorm menu. It lists the dorms (Brindisi live, others coming soon). Brindisi has Dashboard (Overview, Occupancy, Collections), Records and Import Excel. The import reads the RENTER LIST and PAYMENT REPORT sheets of the Brindisi directory workbook for a chosen year, with preview, commit and undo. The dashboard shows beds, occupied, vacant, occupancy %, expected rent and collections, with Floor, Room, Gender, Bed, Month and Quarter filters and Download Report.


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


V2.621 (4.18 Dorm): the Dorm Overview shows beds occupied and vacant per floor, with optional Lower / Upper columns.


V2.624 (4.18 Dorm): Report tab with head count by room and by floor and the quarterly Collection Report, included in Download Report.


V2.635 (Dashboards): the Year row in Graph Options keeps the order the years are chosen in (2025 then 2026, or 2026 then 2025) with a Swap button; Charges charts, tables, category cards and reports follow that order while "vs" changes always read newest year first. Adjustment carries the order as year_order (per-year split of Adjustment data is the next patch).


V2.636 (Dashboards): Year row also in the Dorm panels (one year at a time) and in the Company KPI Cards options.


V2.637 (Adjustment): with two or more years chosen, every Adjustment chart panel draws one block per year (title, tint, own numbers, shared scale) in the order chosen, fetched year by year through the dashboard fragment; Year layout Auto / Side by side / Stacked, one colour per year. Year colours in Charges, Company KPI Cards and Download Report follow the year, not its place in the order. Visual settings are saved before drawing.


V2.638 (Adjustment): Year view Compare / Separate in Graph Options. Compare (default) draws every chosen year in one graph (bar, line, table), one colour per year, lighter shade for SKU or later periods; Separate keeps one block per year. Horizontal Bar and Semi-donut always use Separate.


V2.639 (Adjustment): year bars keep full colour (only the second metric of Both is lighter); a notice with Show all appears when a saved choice hides periods or groups, because those choices live in each browser and can differ between users.


V2.640 (Dashboards): Graph Options folds into five sections (Chart, Period & Year, Data & Display, Colors, Sort & Highlight) on Charges, Adjustment and Dorm panels, one open at a time with a summary on each header; Adjustment bars follow the % when Display is %, and the side axis is written in %.


V2.641 (Adjustment): per-year requests run one after another and are checked (the answer must cover only that year, and the years must differ); otherwise the panel says so and shows the combined numbers instead of two identical years. Compare table: gap between periods, Total per year and change (value and %) at the end.


V2.642 (Adjustment): fixed the cause of identical years - the page address can hold the years as years[0], years[1]; every spelling is now removed before asking for one year (per-year requests and the Year row Apply). Graph Options sections are tighter.


V2.643 (Audit Calendar): new module AUDIT_CALENDAR for the Audit team (audit_calendar.php). First patch = Branch Inventory Schedule: KPIs, filters, status (Planned / Reporting / Closed / Late / Not yet scheduled / No schedule), add and edit by the whole Audit team, Coverage by Area, Inventories by Month, Auditor Workload and the QTR Report pivot, and Excel import (MONTHLY and QUARTERLY BRANCH SCHEDULE sheets) with preview, commit and undo. Late = report not closed N days after the last inventory day (setting, default 2, to be confirmed by Audit). Daily Schedule, Month Calendar and Transpo / Liquidation follow in later patches.


V2.644 (Audit Calendar, Calendar tab): new default Calendar tab on the Audit Calendar page with Month, Week, Agenda and Year views of the filtered Branch Inventory Schedule rows (no new tables), auditor chips, a right rail (mini month, Today, Not yet scheduled tray), a detail drawer (timeline, Close report, Reschedule, Edit), a day drawer and an Add / Edit drawer that posts the same fields and handlers as before. The hero shows a progress bar of the filtered period. Late rule changed: a report is due 2 WORKING days (Saturday and Sunday skipped; a holiday list can be added later) after the last inventory day, confirmed by the owner; setting report_due_days stays 2. Editing a row that came from an import keeps it from being added a second time on re-import. Read-only users see no Add, Import, Edit or Close report controls and the server rejects their POSTs. Team Roster and Transpo are not part of this patch.


V2.644 correction: the Calendar page layout now follows the approved mockup exactly (hero with progress panel, tabs, Filters panel with area chips and a More filters toggle, KPI cards, calendar and rail); the design rules live in assets/audit_calendar_mock.css, scoped under .mk. The page keeps the real ORDESK sidebar and the same font as the other dashboards (Inter, then Segoe UI, Arial).


V2.644 fix: assets/audit_calendar.css started with a stray comment tail that made the browser drop the first rule (box-sizing), so the sidebar of the Audit Calendar page was wider than 260px and covered the left edge of the content. Removed.


V2.645: the Calendar design rules are now inside assets/audit_calendar.css (one file, v=2.645); the separate audit_calendar_mock.css is no longer used, so a missing or cached second file can no longer leave the page unstyled.


V2.646 (Audit Calendar, Report tab and new workbook): the Coverage & QTR Report workspace is replaced by a Report tab that follows the Charges Monitoring dashboard design. It shows six KPI cards (Planned slots, Inventories counted, Reports closed, On-time reports, Avg days to close, Not yet scheduled), an Inventory Trend card (stacked bars with numbers on the bars and totals above, Monthly / Quarterly and Bar / Table switches; the Table shows the calculation, each row adding up to its total), compact Area Coverage, Auditor Workload (physical and reporting) and Report Timeliness cards, and the QTR Report (counted / planned per area and quarter). The Report uses the same filters as the Calendar and has the shared Download Report dialog (PNG, PDF, Excel with section checkboxes). A report is on time when it is closed within 2 working days after the last inventory day (Saturday and Sunday are skipped; the setting stays report_due_days = 2). The importer reads the new single sheet BRANCH INVENTORY SCHEDULE (one row per count day, dotted or two-date cells, Status column, new areas MINDANAO / VISAYAS / OTHERS); the schedule year is read from the dates when the year field is left empty, and the older MONTHLY / QUARTERLY sheets still import. Branches whose Status is CLOSED, CL or NOT OPEN are kept in the data but are not counted in any KPI, the calendar, the schedule list or Not yet scheduled. Known limit: if an imported row is rescheduled by hand and the same workbook is imported again, the original date is added back as a new row (the rescheduled row stays as it is).


V2.647 (Audit Calendar, Report charts): every Report card now uses the same chart engine, geometry and Graph Options as the Charges Report: Inventory Trend, Area Coverage, Auditor Workload, Report Timeliness and QTR Report each have their own Graph Options (Chart Type, Bar style, Donut style, Highlight highest, Side axis Count / %, Show top N, Display Total / % / Total + %, Value labels, Order, Compare periods for the Trend, Colors, Reset graph, Done). Chart types are Bar, Horizontal Bar, Line and Table, plus Semi-donut on Report Timeliness. The Inventory Trend has quick Trend Period (Monthly / Quarterly) and Trend Data (Report status / Coverage) controls; Report status shows Report closed, Counted with report open, Planned (date ahead) and Not yet scheduled so the bars always add up to the planned slots. The Report has its own collapsible filter shell (Year, Area, Company, Auditor) and ignores the Calendar filters. Download Report is a menu (PNG Image, PDF Report, Excel Data) that opens the shared Preview & Download dialog with the chosen format selected. Graph choices are remembered per browser. Auditor names are cleaned (trim, title case, split on / , &, built-in spellings such as CJAY and C-JAYR -> C-Jay, MARJORE -> Marjorie) and Audit can add more spellings in Settings (Import Excel page, Auditor name aliases, one WRONG=Right per line).
# V2.679 - Charges Report export settings and output parity

Charges Report previews and downloads use one captured applied-settings/data snapshot. Report-only chart overrides replay through the native chart engine in a read-only copy; quarterly datasets, year/quarter identities and custom colors remain separate. Updating a preview after a dashboard change refreshes inherited settings while retaining intentional report overrides. PDF, JPEG and PowerPoint package the same preview images; visual exports include an applied-filter summary. Excel follows selected group/period rows, metric sorting, table column filters and header sorting; Both tables may use separate metric sheets because their filters can differ. Share values use numeric percentage formatting. Stale, empty, failed or cancelled exports must not start a download, and controls recover after errors. Existing module permissions and financial calculations remain unchanged.


## V2.697 - Barcode installation feedback (22 October 2026)
Barcode Request details include Installation Feedback below pouch/receipt information and above Request History, retaining the original Branch Attachment. Independent labels: Awaiting Feedback, For Review, Needs Update, Partially Installed, Completed. Display actual Sent, Branch-reported Installed, Verified Installed and Pending Verification (sent minus verified) separately. Branch reports cumulative quantity and multiple/batch installation images; Stock Control approves that exact cumulative report or requests an update with a reason. Retain all submissions, photos, review reasons, actors and dates. Approving zero progress keeps Awaiting Feedback; positive partial/full approvals set Partially Installed/Completed. No exception closure or reopening is introduced.
Use an independent feedback filter alongside delivery status; literal automatic server search covers the full authorized dataset before 100-row pagination and preserves navigation/refresh context. New notifications and counts follow task revisions. V2.698: receipt uses the existing receiver name/ID and completes independently of feedback setup, photos, submission or review, including mixed/no-barcode pouches. Eligible missing tasks show Awaiting Feedback with Retry Feedback in each Barcode Request; unavailable setup and unverified receipts remain distinct. New verified barcode receipts durably retain eligibility even if setup is installed later; preserve the existing activation watermark and genuine legacy exemptions. Recovery must not repeat Receive, reset receipt timestamps, overwrite quantities/evidence/reviews or duplicate notifications. Current hosting/runtime/visual acceptance is pending owner-run verification.

## V2.699 - Feedback availability and recovery (22 October 2026)
Pouch/Barcode lists, authorized request details and delivery actions remain usable through absent, partial or unavailable feedback setup. Unknown feedback shows Feedback Unavailable; a failed filtered read shows an unavailable result count rather than zero/no matches. Known task quantities/history remain visible independently of missing activation/review setup; show unavailable history/photos distinctly. Original Branch Attachment remains separate. Barcode details retain explicit Retry Feedback for missing eligible tasks, original receipt evidence and per-request cumulative submit/review workflow. Receipt commits independently. Missing-task attention reaches effective-branch/Stock queues and page revisions; existing task event identities are retained. Unavailable notification totals stay explicit during automatic refresh. No broad redesign or new permissions; hosting/visual verification remains pending.
