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


## 23. Card Approval Rules (Patch V2 403)

- New Card Approval requests MUST use `approval_flow='ADL_APPROVAL'` and initial status `PENDING_ADL_APPROVAL`.
- Branch MUST come from the authenticated Branch session; never accept a posted Branch value for a Branch-originated request.
- Submission time MUST be server-generated in `Asia/Manila`; `created_at` is the audit source of truth.
- Required new-request fields: SI Number, Item Code, Original Price / Amount (> 0), Discount Percentage (0-100), Mode of Payment, and Attachment. The browser may preview the calculation, but the backend MUST recompute `discount_amount = round(original_amount * discount_percentage / 100, 2)` and `amount = round(original_amount - discount_amount, 2)` before saving. Never trust a client-posted final amount.
- ADL is the only normal business role that can set a new request to `APPROVED` or `DECLINED`.
- Declining requires a non-empty ADL reason.
- Billing MUST NOT approve/decline a new ADL-flow request; Billing may view from submission onward and append comments.
- Billing comments are append-only records with author identity and timestamp and MUST be visible to Branch, ADL, and Billing.
- Legacy `LEGACY_BILLING` Card Ticket rows retain old Billing approval controls only for continuity; do not apply those controls to `ADL_APPROVAL` rows.
- Mode of Payment for new Card Approval requests MUST be one of `BANK TRANSFER`, `CASH`, or `OTHER`. If `OTHER` is selected, a non-empty custom payment description is required and must be stored separately from the normalized mode.
- Attachment is mandatory for every new Card Approval request. Enforce this both client-side and server-side; never rely on the HTML `required` attribute alone.
- Do not hard-block duplicate SI numbers globally because a valid SI may require more than one item/request.
- Notifications: submission -> ADL + Billing; ADL decision -> Branch + Billing; Billing comment -> Branch + ADL. A new Branch submission is an **actionable Billing Card Approval notification** while it is `PENDING_ADL_APPROVAL`, so the Billing bell and `Card Approvals` sidebar badge must update live and reconcile with the pending queue.
- New Card Approval list ordering is based on submission/decision timestamps, not arbitrary `updated_at` reshuffling.

## Card Approval UI routing rule — V2 405

- ADL/Billing Card Approval monitoring pages are list-only. Never reintroduce an always-visible right-side ticket details pane.
- Full ticket review must route through `card_ticket_view.php?id=<ticket_id>&from=<mode>`.
- Preserve role authorization when a ticket is opened directly; ADL remains limited to ADL-flow requests and Branch remains limited to its own branch records.
- ADL decisions, Billing comments, legacy Billing completion controls, CSRF checks, audit logging, and server-side permissions must remain backend-enforced regardless of the UI route.
- After an action in the dedicated details page, redirect back to that ticket details page when possible, not to a split monitoring layout.
