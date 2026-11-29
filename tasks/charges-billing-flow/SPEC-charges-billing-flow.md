# SPEC: Charges Report for all departments + Billing review flow

Status: DRAFT (Vision, 2026-11-27). No plan, no code, no schema applied. Needs John "approve" + explicit schema/permission OK.
Source: vault NEXT.md "2026-11-27 NEXT PATCH IDEA Charges Report" + "John ANSWERS 27 Nov".

## Goal
Any department, section or retail branch can file a charge with the same New Entry form Audit uses. Every new charge, Audit's own entries included, goes to Billing. Billing either returns it (with a reason) to the section that filed it, or approves it and sends an Acknowledgement Receipt (AR) back. Records stay scoped so each person sees only what their role allows. The scope is enforced on the server and cannot be bypassed by editing the URL.

## Users
| Who | How detected (existing helpers) | Gets |
|---|---|---|
| System Admin | `ordesk_is_admin()` / admin actor (charges_monitoring.php:31) | Everything, as today |
| Audit (staff, TC, Manager, Manpower parent manager) | `$isAudit` rule, charges_monitoring.php:28 | Today's pages (Entry, Bulk, Records, Import). TC/Manager Records are limited to the branches they handle (Q2) |
| Billing | department `BILLING` / `BILLING AND COLLECTION` (helpers/admin_user_control.php:314) | Billing Review queue + read-only Records (all) |
| Other department MANAGER / TC | `ordesk_current_department()`, `ordesk_raw_role()` | New Entry + their department's entries (Branch / H.O views) |
| Other department STAFF | role STAFF | New Entry + "My Entries" (own `created_by` only). No Records |
| Retail branch account | `ordesk_is_branch_user()` + `ordesk_current_branch()` (helpers/access.php:161,205) | New Entry (branch locked to their own) + their own branch's records |

## MVP (build now)
1. **Status model** (new column `billing_status`, separate from the existing `status` DRAFT/POSTED/CLOSED/CANCELLED/REVERSED so the 70+ existing queries keep their meaning):
   - `NULL` = legacy, outside the flow (the 1,570 imported rows and all imports). Shown as "Approved (legacy)". **No backfill UPDATE needed**: the new column defaults to NULL.
   - `SUBMITTED` -> Billing `RETURN` (reason required, 5-500 chars) -> `RETURNED`
   - `RETURNED` -> submitter's section `RESUBMIT` (edits allowed only in this state) -> `SUBMITTED`
   - `SUBMITTED` -> Billing `APPROVE` (AR file required) -> `APPROVED`. In the same transaction it sets the existing `status` to `POSTED`, `posted_by` = Billing user, `posted_at` = NOW(), so dashboards and settlements keep working.
   - New non-import entries (Audit included) save as `status='DRAFT'` + `billing_status='SUBMITTED'`. The existing Audit "Post" action (charges_monitoring.php:413) is blocked while billing_status is SUBMITTED or RETURNED. Billing approval is the post.
   - Every transition locks the row (`SELECT ... FOR UPDATE`, as `acd_lock` at charges_monitoring.php:259 does), checks the from-state, and writes `audit_charge_monitoring_logs` (old/new status, actor, reason). This follows `ap_transition` (helpers/accounting_payments.php:223).
2. **Who can do what (server-side, per POST action)**: submit = anyone with New Entry. RETURN/APPROVE = Billing only (plus System Admin). RESUBMIT = original creator, or a MANAGER/TC of the same `submitter_department` + `submitter_section`, or the same retail branch. Audit keeps Import/Bulk/Delete exactly as today. Bulk/Import entries stay legacy (NULL); see Q4.
3. **Scope rule** (one helper, e.g. `acm_scope_where($conn, $actor)`): it builds one WHERE clause that is appended to `$where` in the filter builder (charges_monitoring.php:183). The same clause is applied in `acm_get_record` (charges_monitoring.php:67) and in every POST that takes a record id, so a guessed `record=` id returns "not found". The scope is never read from GET/POST, only from the session.
   - Admin/Audit full: no clause. Audit TC/Manager: `branch_section IN (<handled branches>)` (source = Q2).
   - Billing: no clause (read). Dept MANAGER/TC: `submitter_department = :dept`. STAFF: `created_by = :uid`. Retail: `branch_section = :own_branch` (see Q3 for Audit-made charges).
4. **Gate change**: replace the Audit-only gate (charges_monitoring.php:20-29) with: logged in + actor kind resolved + a per-kind whitelist of views (`entry`, `my`, `records`, `billing`, `bulk`, `import`) and POST actions. `ordesk_require_module_manage_on_post("CHARGES_MONITORING")` (line 21) must not block the new submitters (permission change, see Q1).
5. **Schema proposal** (in `acm_ensure_schema` add-column list, helpers/charges_monitoring.php:~740-760, plus one clean `migrations/V2_xxx_charges_billing.sql` for John to import once). All NULL-able, no data rewrite:
   `billing_status VARCHAR(20) NULL`, `submitter_department VARCHAR(60) NULL`, `submitter_section VARCHAR(100) NULL`, `submitter_branch VARCHAR(40) NULL`, `billing_reason TEXT NULL`, `billing_by INT NULL`, `billing_at DATETIME NULL`, `resubmit_count TINYINT NOT NULL DEFAULT 0`, `ar_path VARCHAR(255) NULL`, `ar_name VARCHAR(255) NULL`, plus `INDEX (billing_status)` and `INDEX (submitter_department)`. Submitter fields are copied from the session at submit time (not free text), so the "no department column" gap is closed only for new rows.
6. **AR upload**: reuse `ap_store_files` (helpers/accounting_payments.php:154) with folder `charge_billing`. Exactly 1 file, pdf/jpg/jpeg/png, the existing max size, stored outside a guessable public path. Download goes through a scoped endpoint that re-runs the scope check, using the same pattern as the accounting payment file download (exact file named in the plan). Only Billing (or Admin) can replace the AR on an APPROVED row; each replacement is logged.
7. **Notifications**: computed from table state in `helpers/live_notifications.php` via `ordesk_live_add` (line 120), as the billing_tickets block does (lines 693-718). Billing gets SUBMITTED items (actionable). The submitter (creator, or same dept/branch MANAGER/TC) gets RETURNED (actionable, shows the reason) and APPROVED with AR (last 7 days). Sidebar badge: Billing = SUBMITTED count, submitter = RETURNED count.
8. **Records views**: two wrap tabs, **Branch (Retail)** = `area_ho <> 'H.O'` and **Head Office** = `area_ho = 'H.O'` (canonical value, V2.426). They sit above the existing category tabs and work with the existing filters. A Billing status chip column appears on every row. Retail and STAFF never see the H.O tab. A Billing-status filter (Submitted / Returned / Approved / Legacy) is added to the existing checkbox filter.
9. **Sidebar + page tabs per role** (sidebar.php:2559-2569; hide in BOTH sidebar and page tabs, no dead ends):
   Audit = New Entry, Bulk Entry, Records, Import/Export (unchanged). Billing = Billing Review, Records. Dept MANAGER/TC = New Entry, Records. STAFF = New Entry, My Entries. Retail = New Entry, Records (own branch). A hidden view opened by URL redirects to the role's first allowed view and never shows a blank page.

## Later (not now)
- Billing editing amounts itself: John said "return to fix", so a two-sided edit flow is not needed now.
- Multiple AR files / AR numbering series: one file covers the job now.
- Telegram/email alerts: bell + badge are enough for the MVP.
- Bulk Entry and Import for non-Audit departments: Audit-only tools, too risky to open now.
- Backfilling `submitter_department` on legacy rows: `branch_section` free text cannot be mapped reliably.
- Billing SLA/aging dashboard: wait for real volume.

## Acceptance criteria
1. A STAFF user of a non-Audit department sees only New Entry + My Entries. Opening `?view=records` or `?record=<other id>` redirects or shows "not found", never someone else's data.
2. A retail branch user cannot submit for another branch: the branch field is locked, and a tampered POST is rejected server-side.
3. A new entry (any department, Audit included) shows as SUBMITTED in the Billing queue and raises a Billing bell item.
4. RETURN without a reason fails. With a reason, the row becomes RETURNED, the submitter's section gets a bell item, and only they can edit and resubmit.
5. APPROVE without an AR file fails. With an AR, the row becomes APPROVED + status POSTED, the AR downloads only for in-scope users, and the submitter gets a bell item.
6. A non-Billing user posting `action=billing_approve` gets 403 (server check, also behind CSRF `require_csrf_for_post`, line 22).
7. The 1,570 legacy rows show "Approved (legacy)", do not appear in the Billing queue, and dashboard totals are unchanged before vs after the migration.
8. SUBMITTED/RETURNED rows are excluded from Charges Dashboard / Download Report totals (see Q5).
9. Audit TC sees only her handled branches in Records, dashboard drill-downs and Download Report.
10. `php -l` passes on all changed files, and a `tasks/charges-billing-flow/check.php` covers transitions, scope per role and the legacy NULL case.

## Impact / Heads-up (area -> why -> how to check)
1. `audit_dashboard.php` (12 refs) + `helpers/audit_dashboard_dataset.php`, `dashboard.php` (2) -> unapproved SUBMITTED/RETURNED charges would inflate "2026 Charges Summary" and the Download Report -> add `(billing_status IS NULL OR billing_status='APPROVED')` to the shared dataset query. Compare totals before and after on a fixture.
2. `helpers/charges_overview.php` / `charges_overview.js` + `audit_dashboard_preferences` (dashboard prefs) -> the shared dashboard is read-only for Billing/HR/MIS/ADL (helpers/access.php:354, 644). A TC branch scope here changes what they see -> apply the scope only to Audit TC, leave the other read-only departments as today. Grep the dataset entry point in the plan.
3. `admin_data_cleanup.php` (7 refs) + `delete_imported_audit_data` (charges_monitoring.php:593) -> "delete imported data" must never delete submitted/approved flow rows -> restrict it to `billing_status IS NULL AND source_file IS NOT NULL`. Check the WHERE clause.
4. `helpers/audit_branch_catalog.php` `abc_load_historical_audit_branches` (line 227) -> it reads branch values from this table, so a bad submitted branch would enter the catalog -> New Entry only accepts Directory branches (charges_monitoring.php:273-276 already enforces this for details entries; extend it to all non-Audit entries).
5. `sidebar.php:1009` Audit pending count + `live_notifications.php` -> Billing and submitters need their own counts, and Audit's count must not double-count -> check the badge per role, plus collapsed sidebar, mobile and the Admin Access banner.
Also touched by the scope helper: `helpers/charges_details.php` (11 refs), `charges_items.php`, `adjustment_dimensions.php`. Child rows are read through the parent id, so they inherit the scope as long as every read goes through `acm_get_record`.

## Suggestions (bug-preventing, optional)
- One `acm_actor()` array, like `ap_actor()` (helpers/accounting_payments.php:40), reused by the gate, sidebar, scope and notifications, so the role rules cannot drift between files.
- Copy the submitter's department/section/branch from the session at submit time. Never trust form fields for scope.
- Use the idempotent form token from Accounting Payments (`ap_form_token*`, helpers/accounting_payments.php:425-446) so a double-click cannot create two charges.
- Put a check.php assert on "legacy NULL rows never enter the Billing queue".

## UI preview + Better idea
Desktop (Records, Billing user):
```
Charges Report > Records                         [Download Report]
[ Branch (Retail) 412 ] [ Head Office 96 ]          <- wrap tabs
[Employee][Lost Product][SR][Accountability][Other][All]
Search [____________] [Filters (2)]  chips: Billing: Submitted x
| Record  | Branch | Employee   | Amount   | Billing        | >|
| CH-1023 | OMOA   | Dela Cruz  | 1,250.00 | Submitted      | >|
| CH-1019 | OMOB   | Santos     |   480.00 | Returned: qty  | >|
| CH-0871 | OMOA   | Reyes      | 2,000.00 | Approved  [AR] | >|
```
Billing Review (queue): same table filtered to Submitted, with row actions [Return] [Approve + AR] shown inline in the detail panel (no drawer).
Mobile (390): the tabs wrap onto 2 lines, rows become cards (Record / Branch / Amount / status chip), and the actions stack full width.

Better ideas (default = John's idea):
1. **(Recommended)** "My Entries" for STAFF uses the same Records table with the scope set to own rows, not a new page. It is one table to maintain and looks the same for everyone.
2. A Billing queue header strip with 3 status cards (Submitted / Returned / Approved this month). Counts only, not filters (UI patch gate rule).
3. Show the return reason as a banner at the top of the edit form on RETURNED entries, so the submitter sees what to fix without opening the log.
Mockups: to be drawn later in the one ORDESK UI mockups canvas (page "Charges Billing").

## Risks
- Permission widening: opening CHARGES_MONITORING to everyone also opens Bulk/Import/Delete unless the per-view/per-action whitelist is complete. The plan must list every `$action` (charges_monitoring.php:253-645) with its allowed roles.
- Audit's own new entries will no longer count on the dashboard until Billing approves them. This is a workflow change for Audit (Q4).
- Unknown source for TC "handled branches" (no helper found; Q2).
- A schema change on a 1,570-row table: ALTER ADD NULL columns only, no rewrite. John imports the .sql once before upload.

## Open questions (John)
1. **Permission**: open this through a new always-on module key (e.g. `CHARGES_SUBMIT`, like `CHARGES_DASHBOARD` at helpers/access.php:354), or grant `CHARGES_MONITORING` to everyone? Reco: **new key**, so the existing Audit grant and Admin User Control stay untouched.
2. **TC handled branches**: where is the list of Glaiza's 6 Ocampos branches kept (Audit Directory, Audit Calendar roster, or a fixed list)? Reco: **reuse the Audit Directory/Calendar assignment** if one exists; otherwise an Admin-editable list per TC.
3. **Retail sees Audit-made charges on its branch?** Reco: **yes, but only APPROVED/legacy ones**, read-only. Do they also see employee names?
4. **Audit Bulk Entry / Import**: do these also go to Billing? Reco: **no**. Imports and bulk entries stay legacy (historical/batch data); only single New Entry goes through Billing.
5. **Dashboard totals**: count only APPROVED + legacy (reco), or also show "Pending Billing" as a separate figure?
6. **Audit STAFF**: does "STAFF = no Records" also apply to Audit staff? Reco: **no**, Audit staff keep today's access (non-Audit departments only).
7. **Withdraw**: can a submitter cancel their own SUBMITTED/RETURNED entry? Reco: **yes**, sets `status='CANCELLED'`, logged.
8. **Section for H.O departments**: is the department enough, or do sections (e.g. MIS > Support) need their own scope? Reco: **department + section from the user profile**. A section MANAGER sees their own section, and a department MANAGER sees all sections of the department.
