# SPEC: Branch Payment Findings (Jobs Ticketing)

Status: DRAFT, waiting for John's "approve". No plan, no code yet.
Date: 2026-11-24. Module: `jobs_ticketing.php` (Jobs + BackJobs, Fully Paid path only).

## Goal
When Billing returns a Fully Paid record as "Payment Needs Fix", the branch can fix the job detail that was actually wrong (customer name, contact, etc.), not only amount/invoice/receipt. Every corrected field is saved as a **finding** against that branch, so Billing can see which branches mistype which fields and follow up.

Real case: JOB-20261017171028-507E (OMOA). Billing reason "WRONG CUSTOMER NAME". Receipt was correct; staff typed Jasmin Pallera instead of Marcery Calazan. Today the branch cannot fix the name and is forced to upload a new receipt.

## Users
- Branch staff (own branch only): correct and resend.
- Admin: same correction (acting), existing rule at `jobs_ticketing.php:3307`.
- Billing team (`ordesk_is_billing_team()`, `sidebar.php:240`): reads findings dashboard.

## MVP (build now)
1. **Correction card** (`jobs_ticketing.php:5983-6005`) shows editable fields prefilled with current values:
   Customer Name `customer_name`, Contact `contact_no`, LWF # (`lwf_from_no` / `lwf_to_no`), Alliance # `alliance_no`, Invoice # `invoice_no`, Final Amount `price`. Columns confirmed at `jobs_ticketing.php:1118-1141`.
   Not editable: goldsmith, services, due date, items, size, gold use.
2. **Receipt optional.** File input loses `required`; the existing proof stays unless a new file is attached (handler `:3334-3345` no longer rejects an empty upload; the UPDATE keeps `attachment_path/name` when no file).
3. **Handler** `branch_full_payment_correction` (`:3307-3369`): server-side whitelist of the 7 columns above; anything else in POST is ignored. Same CSRF, branch-ownership check (`:3316`), and the same guarded UPDATE `WHERE ... billing_status='PAYMENT NEEDS FIX' AND billing_date IS NULL`. Diff old vs new per field (trimmed; amount compared at 2 decimals). At least one change OR a new receipt is required, else error "Nothing was changed. Update the wrong detail or attach a new receipt."
4. **Findings table** `job_branch_findings` (NEW, schema approved by John): one row per changed field, written in the same request after the UPDATE succeeds (affected_rows > 0). New receipt = one row with field `receipt`.
   Columns: id, job_id, job_no, ticket_type, branch, field, old_value, new_value, billing_reason (billing remarks text at the time of return), corrected_by (user id), corrected_by_email, corrected_at DATETIME. Indexes: (branch, corrected_at), (field), (job_id).
   Migration `migrations/V2_958_job_branch_findings.sql` (latest seen: `V2_955_accounting_cash_advances.sql`, NEXT.md mentions up to V2.957; main confirms the number). Plain `CREATE TABLE IF NOT EXISTS`, no information_schema. Mirror the same CREATE in the jobs `*_ensure_schema()` block next to `job_ticket_logs` (`:1201`).
5. **Logs:** existing `RESUBMIT_FULL_PAYMENT` log + `billing_remarks` note stay; note now lists changed fields ("Customer Name: Jasmin Pallera -> Marcery Calazan"). Plus one `jobsLog(... "BRANCH_FINDING" ...)` (`jobsLog` at `:1832`) with the same summary.
6. **Cancelled guard (bug):** `jobsIsFullPaymentFixRequired()` (`:623`) returns false when job `status` = CANCELLED. This hides the card and blocks the handler (it already calls this gate at `:3311`) in one place. Also re-check `status <> 'CANCELLED'` in the UPDATE WHERE.
7. **Billing dashboard** "Branch Findings": new mode `jobs_ticketing.php?mode=findings`, Billing + Admin only (server-side gate; others get the normal "not allowed" redirect). Panels, each with its own Period picker (Monthly/Quarterly/Yearly + checkbox list All/Clear, default Monthly/All, per vault rule "period is per panel"):
   - Findings by Branch (Charges bar, 3D extruded default, label above with halo)
   - Most Mistyped Fields (Charges bar)
   - Trend (Charges bar by period, axis January... / Q1-Q4 / year)
   - Recent Findings table (Job #, Branch, Field, Old -> New, Billing reason, By, Date; link to job).
   Reuse the shared engine: `assets/charges_overview.js`, `assets/dashboard_prefs.js`, `assets/dashboard_report_export.js` + `helpers/dashboard_report_export.php` (Download Report on the overview, `data-report-entry="overview"`, mirrors mode/periods/colors). No new chart library, no new picker.
8. **Sidebar:** under Billing block (`sidebar.php:2155-2163`) add "Branch Findings" link next to "Jobs Billing". Admin gets it in the Jobs dropdown (`sidebar.php:2113-2115`). Not shown to Branch/SM/Goldsmith. Active-state check must not also light "Jobs Billing" (that link marks any `jobs_ticketing.php` as active, `:2161`).

## Later (not now)
- Branch-side "My findings" view: Billing asked first; avoids a second role surface.
- Findings for Partial / No Charge / BackJob-charge returns: same idea, separate flows, ship Fully Paid first.
- Editing goldsmith/services/items/size/gold use: affects work orders and goldsmith, risky.
- Notifications/Telegram on new finding: Billing already sees the record in the queue.
- Excluding Billing's own mistakes (finding "not branch fault" toggle): wait for real data.

## Acceptance criteria
- AC1 Returned Fully Paid job, branch edits Customer Name only, no file: saved, billing_status -> FOR VERIFICATION, proof unchanged, 1 finding row (field customer_name, old/new), BRANCH_FINDING log.
- AC2 Edit nothing and no file -> error, no DB change.
- AC3 POST with an extra field (e.g. `goldsmith`) or another branch's job_id -> ignored / rejected server-side.
- AC4 Job with status CANCELLED and billing PAYMENT NEEDS FIX -> no correction card; direct POST rejected.
- AC5 Double submit -> second gets the existing "already submitted" message, no duplicate findings.
- AC6 Billing opens Branch Findings: counts per branch/field match the table for Monthly/All; Download Report shows the same numbers.
- AC7 Branch user opening `?mode=findings` -> blocked; no sidebar link.
- AC8 All new UI text English; all values escaped with `h()`.

## Scenarios (test, max 3)
1. OMOA job 507E-style: fix customer name, keep receipt -> AC1.
2. Change amount + invoice + new receipt -> 3 finding rows (price, invoice_no, receipt).
3. Cancelled job with PAYMENT NEEDS FIX -> AC4.

## Security
- CSRF: keep `csrf_field()` in form (`:5997`) and existing POST CSRF check.
- Branch ownership: keep `:3316`; findings `branch` = job `request_branch`, never from POST.
- Server-side field whitelist; lengths capped to column sizes (160/80/100); amount > 0.
- Prepared statements for UPDATE and finding INSERTs.
- Escape every value on card and dashboard (`h()`), including old/new values in the table and log text.
- Dashboard gate in PHP (Billing/Admin), not only hidden link. **Permission item: new Billing-only page -> needs John's approval (marked).**
- Upload stays on existing `jobsUpload()` (type/size checks unchanged).

## Impact / Heads-up
| Area | Why it can break | How to check |
|---|---|---|
| Billing/branch counts using PAYMENT NEEDS FIX (`jobs_ticketing.php:829,845,866,1699`, `sidebar.php` 2 hits, `helpers/live_notifications.php`, `goldsmith_accomplishments.php`) | Cancelled guard changes what counts as "fix required" if any of these call the gate | Grep callers of `jobsIsFullPaymentFixRequired`; decide if SQL counts also exclude CANCELLED (open Q) |
| Job detail / job lists showing customer_name, contact, LWF | Branch now edits these after creation; lists must show new value, old only in findings | Open job + All Jobs list after AC1 |
| Job log viewer (`job_ticket_logs`) | New action BRANCH_FINDING needs a readable label wherever actions are mapped | Grep action label map for RESUBMIT_FULL_PAYMENT, add sibling |
| Download Report / dashboard prefs | Shared export engine keyed by module name; a new module key must not overwrite Charges prefs | Check `dashboard_prefs.js moduleName()`; use ordesk_ro=1 in report harness |
| Sidebar active states + collapsed/mobile | "Jobs Billing" lights for any jobs_ticketing.php; new link needs its own check; collapsed 105px, mobile, admin banner | Visual check of Billing + Admin sidebar |

## Suggestions (bug-preventing, optional)
- Show a "what changed" preview line under the form before submit (Old -> New) so staff do not resend unchanged data.
- Normalize compare (trim, collapse spaces, case-insensitive for names) so "marcery calazan" vs "Marcery Calazan" is still recorded but a trailing space is not a finding.
- Store `billing_reason` at insert time; billing_remarks is appended text and gets long.

## UI preview
Correction card, desktop:
```
+ Payment Needs Fix ---------------------------------------------+
| Correct and resend                                              |
| Billing return reason: WRONG CUSTOMER NAME                      |
| Fix the wrong detail. The current receipt stays unless you      |
| attach a new one.                                               |
| Customer Name [Jasmin Pallera     ]  Contact     [09xx...     ] |
| LWF From      [1234  ] LWF To [1240]  Alliance #  [AL-...     ] |
| Invoice #     [INV-889            ]  Final Amount[ 2,500.00   ] |
| Receipt: current proof (Open)  [Replace receipt (optional)]     |
|                                          [ Resend to Billing ]  |
+-----------------------------------------------------------------+
```
Mobile: one column, same order, button full width.

Branch Findings dashboard, desktop (mobile = panels stacked, table becomes cards):
```
Jobs > Branch Findings                         [Download Report]
+ Findings by Branch --[Graph Options v]-+ + Most Mistyped Fields -[v]-+
| Period: Monthly [x]All Oct Nov  Clear  | | Period: Monthly ...       |
|   12                                   | |  18                       |
|  ###  7                                | |  ###  9                   |
|  ###  ###  3                           | |  ###  ###  4              |
|  OMOA OBIC OSMA                        | |  Cust  Inv   Amt          |
+----------------------------------------+ +---------------------------+
+ Trend ---------------------------------------------------[v]------+
+ Recent Findings --------------------------------------------------+
| Job #      Branch Field         Old -> New            By   Date    |
| JOB-..507E OMOA   Customer Name Jasmin P. -> Marcery C. ana 10/17  |
+------------------------------------------------------------------+
```

## Better idea (max 3, one recommended)
1. **(Recommended)** Billing picks the wrong field(s) when returning (checkboxes on the decline form); the branch card then highlights only those fields. Fewer accidental edits, and findings show Billing's reason as a clean category.
2. Put Branch Findings as a tab inside the existing Charges Dashboard page instead of a new mode (reuses its layout fully, one less page).
3. Add a "Top branch this month" KPI strip above the charts for a one-glance summary.
Default = John's idea (new mode + correction card as above).

## Files (expected)
- `jobs_ticketing.php` (gate `:623`, schema block `:1201`, handler `:3307-3369`, card `:5983-6005`, new findings mode + route gate, log label)
- `sidebar.php` (Billing block `:2155-2163`, Admin Jobs dropdown `:2113-2115`)
- `migrations/V2_958_job_branch_findings.sql` (new; number to confirm)
- Possibly a small `assets/jobs_findings.js` only if the shared engine needs a page bootstrap; CSS reuse of `charges_overview.css`.

## Approval needed
- SCHEMA: new table `job_branch_findings` (John approved in principle; confirm columns + migration number).
- PERMISSION: new Billing/Admin-only page + sidebar link.
- WORKFLOW: branch may now edit customer/contact/LWF/alliance after creation (only while PAYMENT NEEDS FIX).

## Open questions
1. Extra fields: `rr_no`, `code_services`, `option_resize` + `size_from/size_to`, `gold_use`, `staff_name`, `source` are also typed by staff (`:1115-1135`). Recommend keep out (they drive goldsmith work); include `rr_no` only if Billing checks it against the receipt. Which ones?
2. LWF: edit both `lwf_from_no` and `lwf_to_no` as one "LWF #" finding, or two fields?
3. Cancelled bug root cause: need the `job_ticket_logs` rows for the affected job. Is the header "Cancelled" the job `status` or `payment_status` (label map at `:570` also has CANCELLED)? Possible paths: payment_status CANCELLED -> status CANCELLED (`:3615-3625`), quotation cancel (`:2514`). Which job number?
4. Should SQL counts/badges (`:829-866`, sidebar, live notifications) also exclude CANCELLED jobs, or only the card/handler?
5. Does a finding count when Billing's reason was a receipt problem and the branch only replaced the receipt (field `receipt`)? Recommend yes.
6. Should Admin corrections (acting) be recorded as findings against the branch? Recommend yes, with corrected_by = admin.
7. BackJobs with charge use the same card: include them in findings (ticket_type stored), or Jobs only?
8. Better idea 1 (Billing ticks wrong fields on return): in MVP or Later?
