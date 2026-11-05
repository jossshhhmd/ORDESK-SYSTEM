# Capability map: Head Office schedules and Audit RD/Leave requests

Codex, 5 November 2026. Status: map and both specifications approved; John authorized implementation. Both capabilities are implemented locally in V2.783 with additive SQL supplied, not applied to application/live DB. Scoped plan/tasks: tasks/calendar-ho-requests/. Hosting remains unverified.

## Confirmed requirements
- H.O means Head Office; John approved SPEC-calendar-manual-ho.md.
- Audit staff/team members can request RD or Leave, submitted to TC.
- TC can approve or reject requests.

| Module id | Responsibility | Depends on |
|---|---|---|
| calendar-daily-entry | Coordinator creates Head Office schedules for selected staff/date; preserves imported daily entries and branch inventory separation. Provides an authorized daily-entry contract with honest manual provenance and conflict handling. | Existing Calendar daily storage/readers and verified staff identity |
| audit-time-off-requests | Audit staff submit RD/Leave; TC reviews and approves/rejects; stores request decisions/history and projects approved requests through the provider's daily-entry contract. | calendar-daily-entry |

Build order: calendar-daily-entry -> audit-time-off-requests.

## Proposed workflow, awaiting detailed spec review
Staff submits own RD/Leave request -> Pending -> TC approves or rejects.
Only approval creates the dated Calendar daily activity. Pending/rejected requests remain request history and do not count as inventory. Approval and Calendar projection must not leave mismatched states; repeated decisions must not duplicate activities. An occupied staff/date must be surfaced for review, never silently overwritten. Exact decisions on conflicts with imported daily activities or inventory assignments belong in the request spec.

## Boundary and scope safeguards
Existing effective-role checks, verified staff account links, CSRF, server validation, prepared writes and escaped output remain required. A hidden button alone cannot grant or deny access. Do not assume who qualifies as TC or allow self-approval without a reviewed rule. Requests on behalf of teammates, partial days, attachments, leave balances/payroll, notifications, cancellations and edit/delete are not approved detailed capabilities; establish only what is needed with John in the request spec. No HR/payroll integration is inferred.

## Pre-implementation evidence and continuation
- assets/audit_calendar.js renderForm()/updForm() and audit_calendar.php save_entry currently serve inventories.
- helpers/audit_calendar_daily.php has imported daily create/commit/undo and readers, no manual daily writer.
- Vault modules/hr-requests-inventory.md describes HR tickets and inventory requests; a bounded search in helpers/audit_field_api.php/audit_calendar.php did not identify a dedicated RD/Leave request workflow. This is not a repository-wide absence claim.
- Continue with audit_calendar.php, assets/audit_calendar.js, helpers/audit_calendar_daily.php, audit_field_api.php, helpers/audit_field_view.php and verified coordinator/own-staff guards. Exact request files/schema belong to the later reviewed plan.
- Latest application patch remains V2.782 local/packaged; hosting remains unverified. No runtime tests performed in this documentation step. Prior Graphify query blocked by execution policy; semantic extraction/refresh/export remain pending.

## Historical next gate
Review SPEC-audit-time-off-requests.md, including the explicitly proposed self-service/full-day/reason/conflict rules. Then prepare reviewed plans/tasks in dependency order. H.O specification and capability-map approval are retained; detailed schema/permission changes and implementation remain gated.

## V2.783 implementation receipt - Codex, 5 November 2026
Implemented after John said goo patch natin yan. Manual Head Office and self-service RD/Leave with exact effective Audit TC decisions, no self-approval/acting-as bypass, native daily provenance, immutable requester ownership and private reasons. Additive SQL is delivered only; application/live DB unchanged.
Exact 10 runtime/SQL files and before/dependency hashes: .work/calendar_ho_requests_v2783/package_receipt.json and PATCH_V2_783_Head_Office_RD_Leave/PATCH_MANIFEST.json. Existing six runtime files backed up under _codex_backups/V2_783_Head_Office_RD_Leave_20261105; four new files recorded as add. helpers/audit_personnel.php and audit_field_api.php were inspected but did not need edits. Other tasks/plan.md and tasks/todo.md preserved.
PASS: six PHP/two JS syntax checks, three isolated MariaDB groups (53 assertions), actual daily import commit/receipt Undo, H.O partial-batch rollback, injected late-approval storage-failure rollback, concurrent replay, exact diff/line-ending and ZIP/CRC/hash checks. Fixture port33318 stopped/data retained. No browser/HTTP/device, actual-account permission, application/live migration/upload/restore/deploy/commit checks. Role/module adapters are synthetic; no real-account acceptance claim.
Legacy inventory names without reviewed ID assignments remain outside verified staff/date conflict matching and need TC review; no identities inferred. Existing imported activities may intentionally block new entries. Sole TC cannot approve own request. No cancellation/edit/delete/notification/payroll changes. Next: verify actual hosting hashes/backups, manual selected-DB SQL/upload, owner acceptance in up to three groups. Desktop/shared-vault delivery and Graphify final receipt recorded separately; no freshness/deployment inference from files alone.
