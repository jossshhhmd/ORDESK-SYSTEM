---
tags: [patch, audit, directory, calendar, personnel, security]
patch: V2.688
date: 2026-10-21
---
# V2.688 — Audit Directory manpower at personnel workflow

Candidate/version check: latest vault patch history/NEXT and Desktop/Claude code/Codex delivery names were V2.687; no V2.688 plan/delivery/work marker occupied before reservation. Local source/file backups in `_codex_backups/V2.688_20261021/`; affected-table recoverable SQL snapshot created before additive local migration, in `_codex_backups/V2.688_data_20261021_095606/restore.sql`.

Implemented: Audit Directory dropdown Dashboard/Directory/My Audit Team; default manpower dashboard uses Directory employees only, including those without accounts. Home dashboard unchanged. Four employment statuses and retained all-status Remarks; Position and Job Assignment independent of system Role. Exact four source JD blocks extracted from `#04_DIRECTORY.xlsx` JOB DESCRIPTION, with separate Inventory and Adjustment assignments for one Audit Specialist Position; no personnel import from reference workbook. No assignment guessed for existing rows.

Access: effective TC or MANAGER in AUDIT only for Directory and My Audit Team, including acting workspaces. Existing Staff/AUDIT-only account creation/management policy retained. Explicit matching by Employee Code and permanent employee_id/user_id unique links; no automatic accounts from import. Non-active employment disables linked account and increments access epoch; shared DB/session and login helpers reject direct pages/AJAX/login and old sessions even after reactivation. ACTIVE does not automatically re-enable; explicit authorized Reactivate requires linked ACTIVE employee. Personnel/import/account/status actions logged.

Calendar current roster uses ACTIVE Directory IDs, independent of login accounts. Historical names/report rows do not populate selectors or map to new employees by name. Existing assignment is kept unless explicitly replaced with validated current employee IDs. Original local Directory had 0 rows (no destructive personnel conflict). Original 723 inventories, 1 import batch, 1 Calendar log and 0 settings were hash-verified unchanged. No historical schedule reset.

Migration: required CLI-only `migrations/V2_688_audit_personnel.php --apply`; recoverable data backup before any DDL. Add position/job_assignment, widen existing remarks; nullable unique users.employee_code, unique audit_personnel_links with access_epoch, audit_cal_personnel_assignments and version marker. No automatic reset/import/link on page load. Run in maintenance after backup and complete file upload to selected configured database.

Verification: 3 focused synthetic authenticated HTTP scenarios PASS on an isolated local database; actual-password denial used only a synthetic account. All 18 packaged PHP and 4 JS syntax checks pass. No available authenticated browser in inventory, so no screenshots. No separate personnel Excel supplied; actual file-picker import, browser JS/mobile, Graph Options persistence, report visual/download formats and live hosting not verified. Do not describe source/syntax checks as a visual pass. Final small guard/presentation/error-handling refinements were syntax/static checked after the three scenarios; no expanded matrix.

Delivery: Desktop `PATCH_V2_688_Audit_Personnel` folder + forward-slash ZIP, 25 runtime files plus Filipino README, verification, exact CONTENTS and SHA256 manifest. Prerequisite V2.686 Directory/TC installed over V2.683 base. Four existing shared export/preferences files included as runtime dependencies for new dashboard. No unrelated module/Sentry SDK, private data, fixture, backup or workbook personnel in package. No live deployment; last confirmed deployed remains V2.683.
