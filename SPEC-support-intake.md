# Spec: Support requests with preferred dates

Module: `support-intake` | Author/date: Codex, 8 November 2026  
Status: APPROVED by John on 9 November 2026 ("approve ko na bro")  
Depends on: `support-workflow`, `support-calendar`.

## Objective and assumptions

Users can lay out the support they need and preferred dates while seeing John's published commitments. Reuse Submit Request/My Requests, attachments, conversation and status. A preferred date is a request, never a confirmed booking. Every authenticated account, including support operators, may submit its own support request; render the same intake safely for those accounts too. This does not grant schedule-edit rights.

## Request and confirmation flow

1. Calendar Request Support opens the same existing ticket form, optionally with the selected date as a clearly tentative preference. Ordinary support requests can omit preferred dates.
2. User provides request type/module, subject/description, impact, optional attachments and optional preferred start/end plus scheduling note. Validate real dates, end >= start and no past preferred dates in Asia/Manila; retain safe input on error. Server uses effective requester identity; no client-selected impersonation or auto-assignment.
3. Submission creates one Needs Review ticket with its preferences and existing receipt/notification. It creates no public calendar draft/booking merely because a date was requested.
4. Existing support operators can triage/assign/change ticket state per the approved workflow. Only the designated calendar owner confirms calendar allocation, chooses actual dates and safe public title/department, checks overlaps and publishes. Approving a ticket alone does not confirm a date.
5. Requester sees Requested dates and Confirmed dates as distinct fields in My Requests/detail. Private scheduling notes stay private unless the owner writes an explicit safe public summary. Calendar publication uses that summary, not the submitted subject automatically.
6. If dates need changing, requester replies on the same ticket; owner reschedules with reason/history and notifies the requester. Deferral/rejection uses the existing lifecycle and does not manufacture an allocation. No duplicate scheduling-request queue or second task form.

Owner-initiated standalone work/focus creation is part of the calendar module, not a fake self-request. A requester cannot alter confirmed fields via a crafted POST, change another user's preferences/ticket or view private tickets by following a calendar link.

## Data and transaction contract

Store preferred date range/note with the existing support request through approved additive fields; exact names/indexes belong to the integrated Plan. Do not reuse created_at/resolved_at as scheduling fields or backfill missing preferences for old requests.

Extend the approved workflow submission payload/hash so the same token with changed preference dates is not mistaken for the same committed request. Confirm/reschedule must make the request link, allocation/history and support notification consistent under version/conflict/overlap checks; no confirmed ticket dates with a missing calendar allocation. Reuse the existing notification event system and current recipient checks. Calendar-specific mutation contracts must be established in Plan before implementation.

## Tech stack, project structure and style

Existing server-rendered PHP/MySQLi/session/CSRF/validation/upload patterns; no new libraries. Extend `system_support.php`, `helpers/system_support.php` and calendar boundaries named in the integrated Plan. A selected calendar date is validated server-side even when prefilled by a URL.

House style example: `echo ss_h($request['preferred_start_date'] ?? '');` for an authorized private request view. Public pages must use an allowlisted calendar summary instead of the raw request. Preserve CRLF, prepared SQL and bounded diffs.

## Commands and testing strategy

```powershell
& 'C:\xampp\php\php.exe' -l system_support.php
& 'C:\xampp\php\php.exe' -l helpers/system_support.php
node --check .work/support-workflow/inline.js
```

Add actual new planned PHP/JS paths to the final command list. Use the combined three verification groups: permissions/date validation/competing owner changes; submit/retry/confirm/reschedule transactions; labels/private-public projection/read-safe notifications/UI source. No separate intake test matrix or browser automation. Owner performs actual device/hosting acceptance after manual upload/import.

## Boundaries

- Always: one request identity, strict dates/CSRF/ownership, tentative versus confirmed labels, owner-only calendar confirmation, private notes, safe retries and version/history evidence.
- Plan/review first: exact additive preference fields and atomic calendar/request-link contract; the earlier workflow-only four-column SQL approval does not silently authorize new fields.
- Never: automatic bookings or deadlines, changing confirmed dates as an ordinary requester, duplicate intake/ticket/lifecycle/notification systems, historical backfill, deploy/commit/live data writes or unrelated roles/payments.

## Success criteria and approval

- INT01: every existing requester role can submit ordinary or preferred-date support through one form; one successful/retried submission yields one ticket.
- INT02: invalid/past/reversed dates fail with preserved safe input; requester identity and confirmed fields cannot be forged.
- INT03: only the calendar owner confirms/reschedules with conflict/overlap protection and consistent link/history/notification records.
- INT04: Requested/Confirmed dates are distinct; private request text/files never become public automatically; old records remain unchanged.
- INT05: combined fixture/source/syntax checks pass and hosting/device acceptance remains honestly unverified until observed.

Review with calendar/progress requirements, then prepare one integrated Plan/Tasks covering these modules plus the already-approved workflow fixes. No runtime/SQL/public bookings created now.

## Approval recorded - 9 November 2026
John approved this spec jointly with the calendar/progress/intake requirements. Canonical combined technical Plan: tasks/support-calendar/plan.md (DRAFT, awaiting Plan approval). Earlier draft-review wording is historical; owner-only editing and safe shared access are approved product rules. No runtime edits/SQL execution authorized yet; final combined Tasks/GO PATCH follow Plan approval.

## Integrated Plan approved; combined Tasks gate - 9 November 2026
John approved tasks/support-calendar/plan.md (approve na din bro). All four specs and the integrated Plan are approved. Final combined tasks/support-calendar/todo.md contains T01-T16, all unchecked/NOT STARTED, awaiting Tasks approval/GO PATCH. Earlier Plan/spec-review gates are historical; workflow T01-T11 remain retained components, not a standalone delivery. No runtime/SQL/DB work has started.

## V2.805 implementation and delivery - 9 November 2026, Codex
John authorized final Tasks/GO PATCH (okay go na jarvis kung ano na next step). Main implemented the combined approved workflow/calendar/progress/intake scope. LOCAL VERIFIED and Desktop packaged, NOT DEPLOYED. Exact files/checks/limits are in .work/support_calendar_20261109/PATCH_V2_805_Support_Calendar/MANIFEST.json and README.txt; tasks/support-calendar/todo.md records completion.
Twelve runtime/SQL files: five existing PHP, support_calendar.php + helpers/support_calendar.php, scoped CSS/JS and three manual SQL scripts. Four new calendar tables, preference fields and earlier workflow delta; SQL prepared only, no app/live migration or real owner selection. Requires V2.804 file baseline/exact before hashes plus existing support setup. Missing calendar config is explicit unavailable, ordinary support works only with complete workflow schema. No new dependencies, permission-membership changes, historical remap, deployment or commit.
PHP lint: 7 runtime PHP + fixture runner PASS. Node: calendar asset + extracted inline scripts PASS. Three isolated MariaDB 10.4 fixture groups PASS, 84 assertions (26/29/29), revision 1cfbb23d: lifecycle/ownership/conflicts, owner lock contention, durable retries/rollback/staged-file recovery, links/moves/parent constraints/corrections/privacy, real pagination and static notification/UI guards. Initial PHP-closing-tag regression was caught and fixed before packaging. Bounded diff/CRLF/backup/ZIP hashes/14 forward-slash entries PASS. New JS Escape/dirty-discard adjustment syntax verified; no additional fixture run needed for that source-only change.
Not verified: browser/phone/HTTP multipart transport, abrupt cross-resource crash or ambiguous network-commit injection, hosting baseline/schema/owner/performance and live acceptance. No application/live DB reads or writes; only explicitly isolated fixture schemas/storage. Private uncommitted token files can remain for same-token retry/manual recovery. Global access helper runtime DDL and unrelated existing .work deletions were left untouched as out of scope. Public correction cannot recall external copies.
Desktop PATCH_V2_805_Support_Calendar folder + ZIP: twelve files + Filipino README/MANIFEST. Next John compares hosting before hashes, verifies missing-only manual SQL and actual owner ID, imports/uploads himself and performs desktop/phone/live acceptance. V2.804 upload/acceptance still unknown; V2.803 remains last explicit working-live acceptance. Graphify exact-note result: .work/support_calendar_20261109/delivery-continuity-result.json; report pending layers honestly.

## V2.805 FINAL verified delivery - 9 November 2026, Codex
John authorized final Tasks/GO PATCH (okay go na jarvis kung ano na next step). Main implemented the combined approved workflow/calendar/progress/intake scope. LOCAL VERIFIED and Desktop FINAL packaged, NOT DEPLOYED. Exact files/checks/limits are in .work/support_calendar_20261109/PATCH_V2_805_Support_Calendar_FINAL/MANIFEST.json and README.txt; tasks/support-calendar/todo.md records completion. Use FINAL only; the initial same-task package is superseded and retained, not deleted. Final source review corrected department parameter binding and draft reads across explicit owner identity boundaries; affected group 3 rerun passed.
Twelve runtime/SQL files: five existing PHP, support_calendar.php + helpers/support_calendar.php, scoped CSS/JS and three manual SQL scripts. Four new calendar tables, preference fields and earlier workflow delta; SQL prepared only, no app/live migration or real owner selection. Requires V2.804 file baseline/exact before hashes plus existing support setup. Missing calendar config is explicit unavailable, ordinary support works only with complete workflow schema. No new dependencies, permission-membership changes, historical remap, deployment or commit.
PHP lint: 7 runtime PHP + fixture runner PASS. Node: calendar asset + extracted inline scripts PASS. Three isolated MariaDB 10.4 fixture groups PASS, 87 assertions (26/29/32), groups 1-2 revision 1cfbb23d and affected group 3 revision 6c927975: lifecycle/ownership/conflicts, owner lock contention, durable retries/rollback/staged-file recovery, links/moves/parent constraints/corrections/privacy, department filtering and real pagination/static notification/UI guards. Initial PHP-closing-tag regression was caught and fixed before packaging. Bounded diff/CRLF/backup/ZIP hashes/14 forward-slash entries PASS. New JS Escape/dirty-discard adjustment syntax verified; no additional fixture run needed for that source-only change.
Not verified: browser/phone/HTTP multipart transport, abrupt cross-resource crash or ambiguous network-commit injection, hosting baseline/schema/owner/performance and live acceptance. No application/live DB reads or writes; only explicitly isolated fixture schemas/storage. Private uncommitted token files can remain for same-token retry/manual recovery. Global access helper runtime DDL and unrelated existing .work deletions were left untouched as out of scope. Public correction cannot recall external copies.
Desktop PATCH_V2_805_Support_Calendar_FINAL folder + ZIP: twelve files + Filipino README/MANIFEST. Next John compares hosting before hashes, verifies missing-only manual SQL and actual owner ID, imports/uploads himself and performs desktop/phone/live acceptance. V2.804 upload/acceptance still unknown; V2.803 remains last explicit working-live acceptance. Graphify exact-note result: .work/support_calendar_20261109/delivery-continuity-result.json; report pending layers honestly.
