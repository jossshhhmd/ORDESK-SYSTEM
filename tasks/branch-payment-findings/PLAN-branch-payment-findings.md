# PLAN: Branch Payment Findings (V2.958)

Spec: `tasks/branch-payment-findings/SPEC-branch-payment-findings.md` (approved by John 2026-11-24).
Patch: **V2.958**. Migration: **`migrations/V2_958_job_branch_findings.sql`**.
- Number check: latest file in `migrations/` = `V2_955_accounting_cash_advances.sql`. NEXT.md reserves V2.956 (Calendar, accounting-phase2 B3) and V2.957. So the next free number is V2.958. If V2.956/957 ship a migration they use their own numbers, so no clash.

Decisions John accepted (open-question defaults):
1. Whitelist = `customer_name, contact_no, lwf_from_no, lwf_to_no, alliance_no, invoice_no, price`. Out of scope: rr_no, code_services, size, gold_use, staff_name, source.
2. LWF from + to = ONE finding (field `lwf_no`, value "from-to").
3. Cancelled jobs ARE counted in the counts/badges (SQL at `:829-866`, the sidebar and live_notifications stay unchanged). Only the card and the handler get the guard.
4. A receipt-only replacement is NOT a finding. It is logged only.
5. Admin (acting) corrections count against the job's `request_branch`.
6. BackJobs are included (`ticket_type` stored).
7. "Billing ticks wrong fields" goes to Later.

## Approval flags
- T1 SCHEMA (new table): **needs John approval** (approved in principle 2026-11-24; John must still confirm the columns below before import).
- T6 PERMISSION (new Billing/Admin-only mode + sidebar link): **needs John approval**.
- No payment logic change. The UPDATE keeps the same payment columns; only the receipt becomes optional.

## Impact / Heads-up (check per item)
| Area | Why it can break | Check |
|---|---|---|
| `jobsIsFullPaymentFixRequired` callers `jobs_ticketing.php:3311` (handler), `:4947` (list row flag), `:5538` (detail card flag) | The CANCELLED guard changes all 3 at once | T2: Grep again before editing. All 3 should hide or reject cancelled jobs (intended) |
| `jobsIsNoChargeFixRequired` `:677-680` (duplicate gate shape) | Same bug class, so a cancelled No Charge job could show the No Charge correction card | T2: Grep its callers. Add the same one-line guard if they are only the card and handler; otherwise list it and leave it |
| SQL counts `:829,845,866,1699`, `sidebar.php` badges, `helpers/live_notifications.php` | Decision 3 says these stay counting cancelled jobs | Do not edit. Confirm none of them calls the PHP gate (Grep in T2) |
| Billing decline `billing_full_payment_decision` `:3463` | It can return a CANCELLED job to PAYMENT NEEDS FIX (no status check), which is the likely way 507E got stuck | T3 |
| Sidebar active state `sidebar.php:2161` | "Jobs Billing" is active for ANY `jobs_ticketing.php`, so it would also light on `mode=findings` | T6: add `&& ($_GET["mode"] ?? "") !== "findings"` |
| Admin sidebar | Spec `:2113-2115` is the **manager-oversight** block (`elseif $sb_is_manager_oversight` `:2098`), not Admin. The Admin block `:1993-2087` has no jobs_ticketing link | T6: no Admin sidebar link. Admin gets a "Branch Findings" button in the Jobs page header instead (Admin `$is_billing` is already true, `:77`) |
| Dashboard prefs / Download Report | A new module key must not overwrite the Charges prefs | T7: unique `data-dashboard-module="jobs_findings"`; harness with `ordesk_ro=1` |
| Job detail and lists showing customer_name/contact/LWF | After a correction they show the new value | Scenario 1: open the job |

## Tasks (ordered)

### T0 (veronica, read-only) Find how JOB-20261017171028-507E became CANCELLED
- The job is not in the local DB (checked: 0 rows), so trace the code only. Per John's rule, do not ask John for live SQL.
- Read `jobs_ticketing.php:3096-3170` (`billing_payment_update_decision`, `SET status = ?, payment_status = ?` at `:3165`), `:2840-3075` (`SET status = ?` writers `:2851,:2894,:2930,:3071`), `:3540-3720` (`billing_update`: payment_status CANCELLED -> status CANCELLED, `:3615/:3624`) and `:3456-3538` (full-payment decline with no status check).
- Find any path that leaves `payment_status` FULLY PAID and `billing_date` NULL while `status` = CANCELLED, or that later returns it to PAYMENT NEEDS FIX.
- Check: report the cause (file:line) in the build return. The fix stays T2+T3 (it fixes the whole bug class).

### T1 (veronica) Migration and ensure_schema. **needs John approval (schema)**
- New `migrations/V2_958_job_branch_findings.sql`: `CREATE TABLE IF NOT EXISTS job_branch_findings (id INT AUTO_INCREMENT PK, job_id INT NOT NULL, job_no VARCHAR(80), ticket_type VARCHAR(30), branch VARCHAR(80), field VARCHAR(40), old_value VARCHAR(255), new_value VARCHAR(255), billing_reason TEXT, corrected_by INT, corrected_by_email VARCHAR(160), corrected_at DATETIME NOT NULL, KEY idx_branch_date (branch, corrected_at), KEY idx_field (field), KEY idx_job (job_id))`, using the same engine/charset as `job_ticket_logs`. No information_schema.
- Copy the same CREATE right after the `job_ticket_logs` block in `jobs_ticketing.php` (~`:1201`, read `:1195-1225`).
- Check: `php -l jobs_ticketing.php`. Then import the SQL twice on local; the second run gives no error.

### T2 (veronica) Cancelled guard on the gate
- `jobs_ticketing.php:623-626`: add `if (strtoupper(trim((string)($job["status"] ?? ""))) === "CANCELLED") return false;`.
- Before editing, Grep `jobsIsFullPaymentFixRequired\(` and `jobsIsNoChargeFixRequired\(` across `*.php`. Expected callers: `:3311, :4947, :5538`. Apply the same line to `:677-680` only if its callers are the card and handler (see Impact).
- Check: check.php scenario 3 (cancelled job: no card, POST rejected).

### T3 (veronica) Block returning cancelled jobs
- `:3463`: add `|| strtoupper((string)($job["status"] ?? "")) === "CANCELLED"` to the not-waiting guard. The existing error text stays.
- Check: `php -l`. Scenario 3 seeds the bad state directly, so this is only a code-read check.

### T4 (veronica) Correction handler: whitelist, diff, optional receipt, findings
- `jobs_ticketing.php:3322-3368`:
  - Read the 6 text fields from POST (trim, cap with `mb_substr` at the column sizes 160/80/100 per `:1118-1141`). Server whitelist only; other POST keys are ignored. `price` > 0 is kept (`:3324`) and invoice is still required (`:3329`).
  - Diff old vs new: trimmed, with spaces collapsed; price compared with `round(..., 2)`. LWF from/to diff = one `lwf_no` finding.
  - `jobsUpload("full_payment_proof")` stays. Remove the empty-file error `:3341-3345`. If there is no file, keep `$job["attachment_path/name"]`.
  - If there are no field changes and no new file, show the error "Nothing was changed. Update the wrong detail or attach a new receipt." with no DB write.
  - UPDATE `:3349-3357`: add `customer_name=?, contact_no=?, lwf_from_no=?, lwf_to_no=?, alliance_no=?` and `AND UPPER(COALESCE(status,'')) <> 'CANCELLED'` to the WHERE. Fix the bind types to match.
  - The note `:3348` lists the changes ("Customer Name: A -> B; ..."), plus the receipt line if a new file was attached.
  - After `affected_rows > 0`: prepared INSERT, one row per changed field (not the receipt, decision 4). `branch` = `$job["request_branch"]`, `billing_reason` = the last line of `billing_remarks` that starts with "Fully Paid payment declined by Billing." (`:3522`), `corrected_at` = now. Then `jobsLog(... "BRANCH_FINDING" ...)` only if at least 1 finding. The existing `RESUBMIT_FULL_PAYMENT` log `:3360` stays.
  - shortcut: no transaction around UPDATE + INSERTs. That matches the existing handler. Upgrade if findings ever go missing.
- Check: check.php scenarios 1+2. Double submit hits the existing "already submitted" branch `:3363` (affected_rows 0, so no INSERT).

### T5 (karen) Correction card UI
- `jobs_ticketing.php:5983-6005` (read once): add prefilled inputs Customer Name, Contact, LWF From, LWF To, Alliance #, next to the existing Invoice #/Final Amount. Every value goes through `h()`.
- File input `:6002`: remove `required`; label "Replace receipt (optional)"; show the current proof link and the helper text "Fix the wrong detail. The current receipt stays unless you attach a new one."
- Show the Billing return reason if one exists. English only. Mobile: one column, full-width button (existing `smart-form-wide` grid).
- Check: `php -l`. Scenario 1 shows the card prefilled.

### T6 (karen + veronica gate) Findings mode, route gate, sidebar. **needs John approval (permission)**
- veronica: right after `$mode` is set at `:3910`, add: if `$mode === "findings" && !$is_billing` (includes Admin, `:77`), show the existing flash "not allowed" style and redirect to the default mode. Build the queries for `mode=findings` (prepared, grouped by branch / field / month over `corrected_at`) as one small `jobsFindingsData($conn)` helper near the other jobs helpers. Branch/SM/Goldsmith never reach it.
- karen: Billing sidebar `sidebar.php:2161-2163`: add the `!== "findings"` check to the Jobs Billing active state, and below it add a "Branch Findings" link (`jobs_ticketing.php?mode=findings`, active only on that mode). Admin: a header button on the Jobs page (`:8415` heading area), not in the sidebar.
- Check: Branch user GET `?mode=findings` is blocked (AC7). Check the sidebar collapsed (105px), mobile and admin banner.

### T7 (karen) Findings dashboard UI
- Render branch at `mode=findings`: panels Findings by Branch, Most Mistyped Fields, Trend, Recent Findings table (Job #, Branch, Field, Old -> New, Billing reason, By, Date; Job # links to `job_id`). Field keys get English labels (`lwf_no` -> "LWF #").
- Reuse the markup and data attributes of the Charges overview as used in `audit_dashboard.php:1159-1162` (`dashboard_prefs.js?v=2.675`, `dashboard_report_export.js?v=2.878`, `charges_overview.js?v=2.909`, `charges_overview.css`). Each panel has its own period picker (Monthly/Quarterly/Yearly + All/Clear, default Monthly/All). Charges bar is 3D by default, with labels above with halo. Download Report on the overview (`data-report-entry="overview"`).
- No new JS/CSS file unless the engine needs a bootstrap. If an existing asset is edited, overwrite the same filename and bump `?v=2.958` in every page that includes it (Grep the includes first).
- Empty state: "No findings yet for this period." Table becomes cards on mobile.
- Check: AC6 counts match a manual `SELECT branch, COUNT(*)`. Download Report harness with `ordesk_ro=1`.

### T8 (dume) Checks: one batch
- `php -l jobs_ticketing.php sidebar.php` (and any other changed PHP) in one command.
- `tasks/branch-payment-findings/check.php`: creates its own fixture DB (`ordesk_chk_v2958`), runs the schema, seeds 3 jobs, POSTs to the handler logic, then **drops the fixture DB**. 3 scenarios:
  1. Fully Paid + PAYMENT NEEDS FIX: change customer_name only, no file. Expect FOR VERIFICATION, the proof unchanged, 1 finding row, and a BRANCH_FINDING log. A second submit makes no new rows.
  2. Change price + invoice + new receipt. Expect 2 finding rows (price, invoice_no); the receipt is logged only (decision 4).
  3. status CANCELLED + PAYMENT NEEDS FIX. Expect the gate to return false and the POST to be rejected (no UPDATE, no finding).
- Pass = done. One rerun on failure, then report.

## Order and agents
T0 -> T1 -> T2 -> T3 -> T4 (veronica, sequential) | T5 after T4's field names are fixed (karen) | T6 gate+helper (veronica) then T6 sidebar + T7 (karen) | T8 (dume).
Checkpoint after T4: php -l + scenarios 1-3 pass before the UI work.

## Later
- Branch "My findings" view: Billing asked first.
- Partial / No Charge / BackJob-charge findings: separate flows; Fully Paid first.
- Billing ticks the wrong fields on return (decision 7).
- Editing goldsmith/services/size/gold use: affects work orders.
- Notifications on a new finding: Billing already sees it in the queue.
- Transaction around UPDATE + findings: matches the current handler; add it if rows go missing.
