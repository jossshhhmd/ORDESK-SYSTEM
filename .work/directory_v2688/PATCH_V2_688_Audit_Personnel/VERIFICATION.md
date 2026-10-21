# V2.688 verification

Executed on 21 Oct 2026. Local isolated synthetic database; synthetic authenticated HTTP sessions. No real user login or actual personnel workbook was used. No browser was connected/available in Computer Use inventory.

1. **PASS** — Synthetic add/import merge; no automatic accounts; explicit create + link; duplicate prevention; all Inventory JD source rows; manpower; stable Calendar selection.
2. **PASS** — RESIGN/AWOL/TRANSFER; import status disabling; login denial; direct/AJAX revocation; held-session epoch; ACTIVE keeps account disabled; explicit Audit Manager reactivation.
3. **PASS** — ID-only current roster; historical assignments untouched; inactive IDs refused; TC/Audit Manager allowed; HR Manager/Staff/direct Admin blocked GET/POST/AJAX; acting roles follow target; empty state.

Original local data preservation: audit_cal_inventories 723 rows; audit_cal_import_batches 1; audit_cal_logs 1; audit_cal_settings 0. Full ordered-row SHA256 digests before/after match. Actual local Directory remains 0 rows; synthetic employees/accounts were created only in a separate test database.

Reference check: exact cell extraction of all four JOB DESCRIPTION blocks, including the two distinct Audit Specialist descriptions. 32/11/10/11 duty rows and 3 primary functions each. No personnel import from the reference workbook.

Syntax: all 18 packaged PHP and 4 packaged JS files passed php -l / node --check. The three HTTP scenarios passed once; final small guard/error-handling/presentation refinements received fresh syntax/static review. No broader matrix was run.

Static review: prepared statements and CSRF; department + effective-role guards on Directory/Team and related endpoints; fixed STAFF/AUDIT creation; unique Employee Code/account/employee links; no name-based historical mapping; employment gate at shared DB/session registration and shared require-login path; access epoch; server-side active-roster validation and explicit historical replacement; no destructive roster migration.

Not verified: authenticated real-user UI/screenshots; actual separate personnel XLSX upload/preview via file picker; visual mobile/desktop layout; Graph Options browser persistence; report preview/export/font/fill/overflow or downloaded formats; all non-Inventory JD profile layouts; hosting/live. Do not interpret syntax/source review as a visual or live pass.

Backup and schema: recoverable affected-data snapshot completed before local additive migration. Local original Calendar data was not reset. Test router/fixtures/session folders and all DB dumps are excluded from the deliverable.
