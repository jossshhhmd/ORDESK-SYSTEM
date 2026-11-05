# Spec: Manual H.O activity in Audit Calendar

Status: approved and IMPLEMENTED LOCALLY as V2.783, Codex, 5 November 2026. H.O means Head Office. John authorized the patch after H.O, map and RD/Leave spec approvals. See tasks/calendar-ho-requests/ and shared plans/V2.783-head-office-rd-leave.md; hosting unverified.

## Assumptions for review
- H.O means Head Office work by selected Audit staff on a specific date, separate from branch inventory.
- H.O manual entry remains a distinct capability. John also requested Audit staff/team RD and Leave requests with TC approval or rejection; detailed request rules are pending specification.
- Proposed entry has a required date and one or more verified active staff, plus optional time text such as 8-5. No automatic attendance/progress inference.

## Objective
Allow the existing authorized coordinator to add H.O work manually without importing Excel or entering a fake branch. Existing imported H.O activities remain visible and preserved.

## Verified pre-patch behavior
- assets/audit_calendar.js renderForm()/updForm() builds a branch inventory drawer; unknown H.O displays New branch code. Fill in its details.
- audit_calendar.php save_entry calls acal_save_entry(), the inventory write path. The server-rendered entry form is another affected entry point.
- helpers/audit_calendar_daily.php provides workbook preview/commit/undo and daily readers; no manual daily create handler exists.
- SPEC-calendar-daily-activities.md records imported H.O 8-5 examples and requires daily activities to remain separate from inventory metrics.
- Latest application checkpoint remains V2.782 local/packaged; hosting baseline is unverified. This draft does not supersede it.

## Proposed user behavior and success criteria
1. Add schedule clearly offers Branch inventory and H.O activity. H.O requires a date and staff; optional time text is escaped on display. It does not request branch, Area, Company, Store/Kiosk, inventory type, physical/reporting teams or report closure.
2. Saving creates dated H.O daily activities for selected verified staff. Authorized coordinator Calendar and each assigned staff's own calendar show them under existing privacy/filter rules, including the existing day-details flow. All existing Calendar views consume the same daily records.
3. H.O does not increase inventory totals, overdue reports, branch coverage or inventory field-progress records. Preserve imported daily entries, inventory records and import receipts/Undo boundaries. A staff/date already occupied by an imported or manual daily activity must produce a clear conflict for that staff/date, without silent overwrite or partial save. Exact retry/transaction contract belongs in the approved plan.

## Tech stack and project structure
Existing PHP/MySQLi, MariaDB/MySQL, vanilla JS/CSS. No new dependency.
- audit_calendar.php: coordinator routing, POST guards and fallback entry form.
- assets/audit_calendar.js: existing drawer, validation and Calendar event integration.
- helpers/audit_calendar_daily.php: daily validation, persistence and shared payload/read behavior.
- helpers/audit_calendar_daily_view.php: existing daily presentation if needed.
- assets/audit_calendar.css: only if existing controls cannot accommodate the selector.
- helpers/audit_field_view.php and assets/audit_field_operations.js: own-staff consumers to inspect; change only if shared payload is insufficient.
- .work/calendar_manual_ho/: eventual focused self-checks; exact files belong to PLAN.
- This spec and the matching shared vault note: requirements and continuity.

## Code style
Keep existing naming, targeted edits and original line endings. Reuse the current guard style:
```php
function acd_require_ready($conn) { if(!acd_ready($conn))throw new RuntimeException(acd_notice(),503); }
```
Use validated date/staff IDs, prepared writes, escaped output, existing CSRF and effective-role authorization on server routes. UI visibility alone grants no access.

## Commands
Run applicable checks only after a later approved implementation:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar_daily.php
node --check assets/audit_calendar.js
git diff --stat -- audit_calendar.php helpers/audit_calendar_daily.php assets/audit_calendar.js
```
Lint any additional changed PHP/JS paths. No build step or browser testing for this scope.

## Testing strategy (maximum 3 scenarios)
1. Valid H.O/date/active staff input produces correct shared daily payload; existing staff/date conflict and retry preserve all prior data with no partial save.
2. Invalid date/staff, CSRF failure and unauthorized/direct POST fail; staff can read only their authorized own activities, using isolated fixtures.
3. Mixed imported/manual daily and inventory fixtures retain inventory totals, imported Undo ownership, privacy and date/filter behavior. Include a small assert-based check for new logic; no browser/live DB tests implied.

## Boundaries
- Always: backup changed files, inspect callers/consumers, preserve source provenance and import conflict/Undo semantics, review diff and run scoped checks. Package only after implementation approval with exact prerequisites and Filipino README.
- Ask first: schema/data migrations, permission rules, dependencies, broader activity types, edit/delete capabilities. Existing import-oriented storage has required provenance fields; do not fabricate workbook origins for manual entries. PLAN must establish honest manual provenance and whether additive schema is required, for separate review.
- Never: save H.O as a fake branch inventory, auto-backfill/reimport, overwrite imported history, add attendance/notifications, deploy, commit, delete existing files/data or change payments.

## Approval and remaining questions
- John approved this H.O specification and confirmed Head Office. Date, selected staff and optional time are the approved proposed fields.
- John requested RD/Leave submission by Audit staff/team members to TC for approval/rejection. This is additional approved intent, not approval of an unreviewed schema, permission change or detailed workflow.
- Clarify self-service versus requests on behalf of teammates, date ranges/partial days, reason requirements, and conflict handling in the separate request specification.

## Pre-patch checks and prior next step
Source inspection only; no PHP/JS edits, DB queries/writes, browser or hosting checks. Graphify query was attempted but blocked by PowerShell execution policy; graph freshness is not established. Shared checkpoint save and graph refresh/export are documentation follow-up steps. After spec review, proceed to PLAN in a later turn, then TASKS/IMPLEMENT through the skill gates.

## V2.783 implementation receipt - Codex, 5 November 2026
Implemented after John said goo patch natin yan. Manual Head Office and self-service RD/Leave with exact effective Audit TC decisions, no self-approval/acting-as bypass, native daily provenance, immutable requester ownership and private reasons. Additive SQL is delivered only; application/live DB unchanged.
Exact 10 runtime/SQL files and before/dependency hashes: .work/calendar_ho_requests_v2783/package_receipt.json and PATCH_V2_783_Head_Office_RD_Leave/PATCH_MANIFEST.json. Existing six runtime files backed up under _codex_backups/V2_783_Head_Office_RD_Leave_20261105; four new files recorded as add. helpers/audit_personnel.php and audit_field_api.php were inspected but did not need edits. Other tasks/plan.md and tasks/todo.md preserved.
PASS: six PHP/two JS syntax checks, three isolated MariaDB groups (53 assertions), actual daily import commit/receipt Undo, H.O partial-batch rollback, injected late-approval storage-failure rollback, concurrent replay, exact diff/line-ending and ZIP/CRC/hash checks. Fixture port33318 stopped/data retained. No browser/HTTP/device, actual-account permission, application/live migration/upload/restore/deploy/commit checks. Role/module adapters are synthetic; no real-account acceptance claim.
Legacy inventory names without reviewed ID assignments remain outside verified staff/date conflict matching and need TC review; no identities inferred. Existing imported activities may intentionally block new entries. Sole TC cannot approve own request. No cancellation/edit/delete/notification/payroll changes. Next: verify actual hosting hashes/backups, manual selected-DB SQL/upload, owner acceptance in up to three groups. Desktop/shared-vault delivery and Graphify final receipt recorded separately; no freshness/deployment inference from files alone.
