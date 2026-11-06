# Calendar KPI source reconciliation - 6 November 2026
Codex. Read-only source analysis, NOT an application patch or final hosting acceptance.

## Actual environment and authority
John explicitly confirms actual ORDESK is HOSTING, not localhost. Latest screenshot supplies `https://ordesk.ocamposfinejewellery.com/audit_calendar.php`.
Hosting screenshot scope: 2026, All months, All areas, All auditors; 699 slots. Observed cards: Visited 67, Remaining 1, Initial 2, Final 54. Progress: Closed 111, Reporting 0, Late 211, Planned 0, Not scheduled 377.
These are owner-supplied screenshot observations, not a direct hosting DB read or proof of installed patch hashes.
The local DB inspected below is a separate diagnostic dataset; NEVER use its rows or totals as actual hosting state. No hosting browser test, query, login or export was performed.

## Exact Excel evidence
Read-only file: `C:/Users/John Joshua/Downloads/#02_CALENDAR  (1) (1).xlsx`, 423825 bytes.
SHA256: `2ed6b2111242203d8c5dd6c741b8e5ad2fda0be9a4d145d20b537009a5ab8bcd` (verified before/after).
Relevant source: BRANCH INVENTORY SCHEDULE; 743 nonempty rows including header = 742 source rows.
The 742 rows contain 13 different company labels, including SAN GIMIGNANO HOLDINGS INC. This is evidence about this file, never a hardcoded maximum/company shortlist.
Existing native importer reads 729 rows and ignores 13 rows 731-743 because Month is blank. All 13 have branch/company information; PMMD/SAN GIMIGNANO exists in that incomplete block. No period was fabricated for these rows.
Among 729 parsed rows: 694 ACTIVE, 34 CLOSED, 1 NOT OPEN. Current `acal_branch_inactive()` excludes the 35 CLOSED/NOT OPEN rows. Hosting shows 699 slots, so even the comparable active-row count differs from Excel by 5, pending exact row comparison.
Among all parsed rows, including inactive: 320 have inventory dates before cutoff 2026-11-06; 107 have closed-report dates. These are raw ROW counts, not final cadence-based KPI targets.
The sheet has no formulas and no initial-report submission column. Initial cannot be equated to Closed or inferred from the workbook alone.
Native parser uses date month over source Month in two rows: row 380 DSMA, September label but 2026-08-14; row 404 GEN3, September label but 2026-08-04. Both stay within Q3, but monthly scope differs. Period policy needs review; no repair done.
260 numeric Excel inventory-date cells independently matched Python Excel-serial conversion; text/date ranges rely on the existing importer and remain available in diagnosis JSON.

## Group/company findings
Use ALL mapped companies and their branches, Ocampos including respective Stock Control monthly, SW including respective Stock Control quarterly. Retain the existing four cards without adding cards or redesign.
Static catalog plus exact local Charges-history metadata resolves every ACTIVE workbook branch. That does not prove hosting master metadata is identical.
SMOC is a separate ORVIETO/NORTH SW branch in local Charges history; never treat its similar label as SM-OCAMPOS. SNUV is NOT OPEN and has no local group evidence; already excluded by current inactive policy.
Source has SM-OCAMPOS, but no SM-SW inventory rows. Do not invent absent Stock Control obligations.
Company labels requiring review include ARTCHIC VENTURES OPC versus catalog ARTCHIC VENTURES INC, and SMLU source VICENZA versus static catalog STERLING. Existing normalization aliases cover some 2LOG/CORTONA/Ocampos spelling differences; legal/ownership differences are not silently interchangeable.

## Provisional source calculations, not hosting targets
Using represented active branch-period obligations, exact available local group evidence, the same 2026-11-06 cutoff and current inactive exclusion:
| Dataset | Eligible branch-periods | Visited | Remaining | Final | Initial |
|---|---:|---:|---:|---:|---|
| Excel parsed active rows | 306 | 265 | 41 | 91 | Not present in workbook |
| Separate local dataset | 331 | 229 | 102 | 89 | 0 recorded by current helper |
Do not present either row as corrected hosting totals. Company/master conflicts and the spec's identity/filter rules remain under review. Source Month versus parsed-date Month gives the same annual cadence totals in this file, not necessarily the same selected-month totals.
Excel group breakdown: Ocampos 83 obligations (69 visited, 14 remaining, 21 final); SW 223 (196 visited, 27 remaining, 70 final). These reconcile to the Excel provisional row; no all-branches x12/x4 expansion was done.

## Separate local diagnostic comparison
Read-only transaction with consistent snapshot, rollback, no session/login or import/schema functions invoked; 723 rows for 2026. Local source sheets: MONTHLY 671, QUARTERLY 52; 26 rows have month_no 0.
616 exact matches across common inventory fields (branch/month/quarter/company/area/outlet/start/end/text/close/status/type); 113 Excel rows and 107 local rows lack exact counterparts. This is a multiset comparison, not proof that 113+107 records are independently wrong. Staff assignment names and initial-submission events are outside this exact-match signature.
Local current cards are 67/2/0/53, which differ from hosting screenshot 67/1/2/54. Local data must not be substituted for hosting.
Full exact differences: `.work/calendar_kpi_cadence_spec/inventory-differences.csv`; input and summary JSON alongside. These are diagnostics for the separate local dataset.
An initial optional batch query referenced a nonexistent source_file column and failed; transaction rolled back. Removed that unnecessary query, then successful read-only diagnosis completed. No application schema/data edits occurred.

## Checks and next step
PASS: diagnostic PHP lint; native workbook parse; before/after workbook SHA; read-only local snapshot; 260 independent numeric-date checks; aggregation/remaining conservation assertions and exact-signature multiset report. No workbook edit or export.
NOT RUN: hosting authenticated read/export, hosting row-by-row comparison, actual installed-code/hash verification, browser/UI checks, live acceptance. No app patch, deployment, commit, data/schema/permission/payment modification.
Next: obtain actual hosting 2026 Records inventory XLSX through the existing authenticated export. Local inspected route is `audit_calendar.php?action=export_xlsx&workspace=records&year=2026` with no dated-only filter; available hosting route/version remains unverified. Compare hosting rows to exact Excel source, reconcile initial submissions from available hosting event evidence, then revise/review the spec before planning and implementation.
No password or direct DB credential is needed for a user-provided export. URL alone and screenshots cannot establish row-level equality.
Latest actual application patch remains V2.786 local/Desktop packaged, hosting installed version unknown. V2.785 broader edit plan remains incomplete.
