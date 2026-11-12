# Spec: Audit staff RD and Leave requests

Module id: audit-time-off-requests. Depends on calendar-daily-entry.
Codex, 5 November 2026. Status: approved and IMPLEMENTED LOCALLY as V2.783 after John authorized the patch. Scoped plan/tasks: tasks/calendar-ho-requests/. Hosting and actual application/production DB setup unverified.

## Approved defaults
1. Any eligible Audit team member with a verified active staff/account identity submits for themselves. No teammate proxy submission in this first version.
2. RD means Rest Day. RD/Leave are full-day requests: type, start date, end date (same date allowed), required reason. No leave subtype, balance or payroll computation.
3. TC rejects with a required reason; approval remarks are optional. No self-approval, including through acting-as views. TC can submit their own request if eligible, but another authorized TC must decide it; a sole TC's request stays pending until an authorized different reviewer exists. No permission escalation is inferred.
4. No cancellation, editing, withdrawal, attachments, notifications or retroactive correction in this initial capability. These can be separately specified if needed.

## Objective
Give Audit staff a self-service RD/Leave request and personal status/history view; give authorized TC a review queue with approve/reject actions. Only approved requests appear as dated daily Calendar activities. Preserve Head Office/manual/imported activities and branch inventory workflows.

## Approved behavior
- Request lifecycle: Pending -> Approved or Rejected, decided by TC.
- Pending and Rejected remain request records; they do not create Calendar activities.
- Approved requests create the matching daily activities through calendar-daily-entry.
- Both kinds of daily activity remain separate from inventory totals, overdue reports, branch coverage and field/report progress.

## Approved detailed success criteria
1. Staff can open My Requests from the existing own-schedule workspace, submit RD/Leave, and see only their requests and decisions. Requester identity is derived server-side; client-supplied staff IDs cannot request on behalf of another person. Unlinked/inactive identities receive a clear blocked message.
2. Require a valid type, real dates, end >= start, and trimmed reason (1-500 characters). Initial date policy: today or later in Asia/Manila; maximum 31 consecutive calendar days per request. Each date is literal, including weekends; no working-day/holiday calculation. Show the full date range before submission. These limits are assumptions for review.
3. Prevent overlapping Pending/Approved requests for the same staff/date and make identical retries return the existing result or a clear duplicate message, never duplicate rows. Rejected requests do not prevent a corrected new request. Do not silently merge requests or change dates.
4. TC review queue shows requester, type, range, reason, submitted date, status and decision history; filters Pending/Approved/Rejected. Only authorized effective TC can decide. Revalidate active requester identity and conflicts at decision time; client status/reviewer IDs are not authoritative. Self-approval is blocked using the real actor as well as effective staff identity so impersonation cannot bypass it. Exact identity and TC predicate must be source-verified in PLAN; do not broaden existing coordinator/admin guards silently.
5. Approve creates one daily activity per requested day for that staff, labelled Rest Day or Leave, with request provenance. Approval decision, audit history and all dated daily rows succeed together or none do. Repeated clicks, concurrent TC decisions and retries must not create duplicate activities or opposite terminal decisions. Approved/Rejected are terminal in this scope; new submissions do not rewrite them.
6. Before creation/approval, show conflicts with existing daily activities and dated branch inventory assignments, including imported H.O/RD/Leave and manual Head Office entries. Proposed initial policy: block conflicting requests/approval, identify affected dates and preserve the existing entries. Never auto-replace an imported RD just because the new request also says RD. Inventory assignment conflicts check the employee's physical and reporting assignments. Do not infer an exact-day conflict from a month-only inventory record; show that as an advisory. Parallel daily or dated-inventory writes must preserve the same no-conflict contract, or PLAN must explicitly surface the unresolved race before implementation.
7. Coordinator and assigned-staff Calendar views, day details and existing staff/date filters read approved daily entries consistently, using existing privacy behavior. Show activity type/date and ordinary staff identity under existing scope; private request/rejection reasons stay in authorized request details, outside shared Calendar payloads, exports and logs intended for other staff. No inventory/report closure is inferred.
8. Audit history records verified requester and reviewer identities, submit/decision timestamps, status transitions, rejection reason and links between request and created daily activities. Manual/request provenance is distinct from workbook import provenance. Import Undo may remove only its own imported records; it cannot remove approved requests or their daily rows. Existing requests remain readable after staff deactivation, but an inactive staff request cannot be newly approved.

## Provider boundary
calendar-daily-entry supplies the validated, authorized daily persistence/provenance/conflict contract used by TC Head Office creation and request approval. The request capability owns Pending/Approved/Rejected state and private reasons. It supplies verified staff, literal dates, activity type and request reference; it cannot forge workbook provenance. Technical function signatures, transaction boundaries, schema and locking strategy belong in the later reviewed plan.

## Tech stack
Existing PHP/MySQLi, MariaDB/MySQL, vanilla JS/CSS, existing session/CSRF/Directory identities. No new dependency. Exact installed DB version and schema baseline are unverified; inspect safely before selecting migrations/locking.

## Project structure and affected surfaces
- audit_calendar.php and assets/audit_calendar.js: TC entry/review surface and shared Calendar integration.
- audit_field_api.php: existing authenticated own-staff JSON route; exact new versus reused route belongs in PLAN.
- helpers/audit_field_view.php and assets/audit_field_operations.js: own-schedule entry and request status UI.
- helpers/audit_field_operations.php: existing identity/authorization consumers to inspect, not blanket approval to change permissions.
- helpers/audit_calendar_daily.php: provider daily readiness, readers, import conflict and Undo boundaries.
- Existing permission/identity helpers and all provider writers/import callers: inspect targeted functions for compatibility and races. Exact new request helper/SQL/test paths must be established in PLAN before edits.
- .work/audit_time_off_requests/: proposed isolated check location; no production data fixtures.
- SPEC-audit-time-off-requests.md and matching vault note: requirements; CAPABILITY-calendar-ho-requests.md: module/build-order index.

## Code style
Preserve current names, layout and line endings; targeted changes only. Existing endpoint convention:
```php
if ($_SERVER['REQUEST_METHOD']==='POST' && !verify_csrf_token($_POST['csrf_token'] ?? null)) af_error('Security token expired. Reload this page before saving.',403);
```
Use existing prepared-query and transaction helpers, strict date/type/length validation, escaped output, and clear JSON failure responses. A hidden menu/button is not authorization. New nontrivial logic needs small executable assertion checks.

## Commands
No build system or browser testing required for this scope. After later approved implementation, run checks for each changed PHP/JS file, for example:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_field_api.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar_daily.php
node --check assets/audit_calendar.js
node --check assets/audit_field_operations.js
git diff --stat -- audit_calendar.php audit_field_api.php helpers assets/audit_calendar.js assets/audit_field_operations.js
```
Exact harness commands are pending approved technical files. No runtime command was executed for this documentation step.

## Testing strategy (maximum 3 scenario groups, once)
1. Valid submission/approval/rejection: correct own identity, range expansion, personal/TC history and Calendar privacy; Pending/Rejected produce no daily rows and inventory totals remain unchanged.
2. Invalid/adversarial access: dates/type/reason, CSRF, inactive/unlinked identities, peer access, non-TC direct actions, self-approval and acting-as bypass attempts all fail safely.
3. Isolated persistence/conflicts: overlapping requests, daily/import/inventory conflicts, simultaneous decisions/writers, duplicate retries, transaction failure rollback, import Undo ownership and mixed historical data preservation. No live DB writes or browser tests; test limits must be reported.

## Boundaries
- Always: source-check all changed callers/writers, backup before patch/data work, retain import/history/permissions/privacy, review diffs, run scoped checks, update shared checkpoint, deliver changed-file-only package after implementation approval with Filipino README and exact dependencies.
- Ask first: schema changes and migrations, exact decision authorization rule if existing predicates differ, on-behalf submission, self-approval exceptions, alternate date/conflict policy, cancellations/edits, dependencies and notifications.
- Never: auto-approve, write Pending/Rejected into Calendar, silently overwrite schedules, manufacture import provenance, delete historical data, alter payments/payroll/leave balances, deploy, commit or change permission rules without reviewed scope.

## Approval receipt
John approved the detailed defaults: self-service only; full-day RD/Leave with date range and required reason; future/today dates, 31-day maximum; rejection reason required; no self-approval; existing daily or dated inventory conflicts block approval instead of overwriting. Detailed schema and implementation plan still require review.

## Pre-implementation checkpoint (historical)
H.O spec, capability map and detailed request spec are approved. Latest application patch remains V2.782 local/packaged, hosting unverified. Source-only inspection of API/identity/daily readers; no application code/schema/data/permissions changed, tests, browser or deployment. Prior Graphify query failed under PowerShell execution policy; selected-note semantic extraction/refresh/export remain pending. PLAN preparation found different work in tasks/plan.md and unchecked tasks in tasks/todo.md; a location question is pending under the planning skill's no-overwrite rule. Recommended location: tasks/calendar-ho-requests/. Exact schema/guards/conflict-write plan must be saved and reviewed once the location is confirmed.

### Pre-implementation source findings (historical)
- Imported daily rows require workbook_sha256, source_sheet/source_cell and batch_id; manual/request persistence must not fabricate them. Separate native daily storage is the proposed direction for the technical plan.
- af_coordinator() includes Admin/Audit Manager; af_report_coordinator() is the existing exact effective AUDIT + TC check, suitable as the decision guard with Calendar manage access and actor/self-approval checks.
- af_identity() requires ACTIVE Directory/account and matching Employee Code; personal request history needs a stable ownership read after deactivation rather than reusing its active-only result blindly.
- acd_commit_batch() and inventory save/import/Undo/reset paths need shared transaction/conflict sequencing; locking only the new approval handler would leave a concurrent-writer race.
- Existing tasks/plan.md contains Audit Dashboard/mobile-sidebar work and tasks/todo.md has unchecked mobile-sidebar tasks. Do not assume these stale-looking tasks are abandoned; preserve them pending owner's location selection.

## V2.783 implementation receipt - Codex, 5 November 2026
Implemented after John said goo patch natin yan. Manual Head Office and self-service RD/Leave with exact effective Audit TC decisions, no self-approval/acting-as bypass, native daily provenance, immutable requester ownership and private reasons. Additive SQL is delivered only; application/live DB unchanged.
Exact 10 runtime/SQL files and before/dependency hashes: .work/calendar_ho_requests_v2783/package_receipt.json and PATCH_V2_783_Head_Office_RD_Leave/PATCH_MANIFEST.json. Existing six runtime files backed up under _codex_backups/V2_783_Head_Office_RD_Leave_20261105; four new files recorded as add. helpers/audit_personnel.php and audit_field_api.php were inspected but did not need edits. Other tasks/plan.md and tasks/todo.md preserved.
PASS: six PHP/two JS syntax checks, three isolated MariaDB groups (53 assertions), actual daily import commit/receipt Undo, H.O partial-batch rollback, injected late-approval storage-failure rollback, concurrent replay, exact diff/line-ending and ZIP/CRC/hash checks. Fixture port33318 stopped/data retained. No browser/HTTP/device, actual-account permission, application/live migration/upload/restore/deploy/commit checks. Role/module adapters are synthetic; no real-account acceptance claim.
Legacy inventory names without reviewed ID assignments remain outside verified staff/date conflict matching and need TC review; no identities inferred. Existing imported activities may intentionally block new entries. Sole TC cannot approve own request. No cancellation/edit/delete/notification/payroll changes. Next: verify actual hosting hashes/backups, manual selected-DB SQL/upload, owner acceptance in up to three groups. Desktop/shared-vault delivery and Graphify final receipt recorded separately; no freshness/deployment inference from files alone.
