# Spec: System Support workflow cleanup

Module id: `support-workflow`  
Author/date: Codex, 8 November 2026  
Status: APPROVED by John on 8 November 2026 ("approve na jarvis")  
Capability map: `CAPABILITY-MAP-system-support.md`, approved by John on 8 November 2026  
Evidence: `REVIEW-system-support.md` (F01-F10)  
Current phase: workflow Plan approved; cleanup Tasks retained for integration into the full calendar/progress/intake delivery requested by John. New module specs await joint review. No implementation authorization yet.

## Objective

Make existing System Support a reliable, simple source of work before adding the shared Support & Patch Calendar. A user submits once, sees truthful status, supplies follow-up information, and confirms resolution. System Admin/MIS operators review and manage the same ticket without duplicate forms, lost uploads, stale updates, or misleading alerts.

Consumers: authenticated requesters; existing System Admin/MIS support operators; later `support-calendar`, `support-progress`, and `support-intake` modules. A department focus week and a support request remain different concepts; this module does not implement scheduling.

Success means F01-F10 are addressed with preserved historical records and existing role membership. A local patch/package, an upload, and live acceptance remain distinct evidence; dates/status labels never imply deployment.

## Assumptions and explicit proposals

1. Keep existing login/effective-session rules and ADMIN/MIS operator membership. Other users see only their own ticket details. No CEO/global ticket-detail visibility is implied by the future shared calendar.
2. Keep all eight existing stored status codes, existing ticket numbers, feedback and ratings. No silent historical status/data backfill.
3. One canonical resolution action controls close/reopen; satisfaction rating does not change state.
4. Owner-selected CLOSED policy (8 November 2026): requester or existing operator may explicitly reopen the same ticket for the same issue, with a required reason and history. John selected the recommended same-ticket option; implementation remains subject to the spec/plan/tasks gates. A different issue uses New Request.
5. Preserve all existing feedback. Actionable work uses Submit Request; optional product feedback stays separate and may be converted after review. No automatic conversion or new feedback taxonomy.
6. Existing routes and ticket links stay valid. No new library/framework, analytics/report deck, recurring task engine, email integration, SLA, or automatic deployment.

## Scope and user flow

### Requester

`Submit Request -> Needs Review -> Planned/In Progress -> optional Waiting for User -> Resolved: Confirm or Still an issue -> Closed -> optional rating`

- Keep a single prominent Submit Request action and My Requests. Calendar-specific preferred dates come later through `support-intake` in this same request path.
- Show the full original description once. Conversation begins with a clear submitted marker/link to that description, then replies; Activity History records actions without copying the full description again.
- Show current status, support owner/unassigned, submitted/last activity times, latest public update, and the one appropriate next action. Internal priority/notes never become requester-visible.
- In Waiting for User, an accepted requester reply resumes In Progress, as today, and records one transition. Replying elsewhere does not silently change the work stage.
- CLOSED/REJECTED tickets reject ordinary replies server-side. CLOSED has an explicit Reopen action under the owner-selected policy; REJECTED may be returned to review by an operator with a reason. No hidden POST route bypass.
- RESOLVED presents one question: Confirm Resolved closes the ticket; Still Having an Issue requires a short explanation, resumes In Progress, and alerts support. Rating is optional after closure and asks only satisfaction/comments.
- Existing `resolved_yes` ratings are retained as historical answers. New satisfaction saves never close/reopen a ticket or rewrite prior resolution events. A complaint uses the explicit lifecycle action.
- Invalid/conflicting/failed submissions retain safe non-file fields and context. Users are told which files need reselecting and whether anything actually saved. No private drafts in shared URLs or global browser storage.

### Support operator

- Active Queue shows all nonterminal work, with attention-needed/unassigned work discoverable; CLOSED/REJECTED remain in All Requests/history. Recent Activity, if retained, is clearly labeled and does not replace Active Queue.
- A coherent ticket panel edits assignment, allowed status, internal priority and private note in one save. Public status explanation is a separate labeled field from the private note. Nothing private is copied into a public history message by default.
- Only changed fields create meaningful history/notifications. A no-op save does not bump activity or emit duplicate alerts. The first successful view is recorded once without promoting ordinary viewing to new work activity.
- State/assignment conflicts return a clear stale-update message and preserve the attempted input; they never overwrite newer decisions silently.
- Conversion reviews a feedback item's proposed ticket fields; operator can supply missing subject/description information while retaining the exact original feedback and its link/attachments. Keep conversion permission System Admin only; MIS may view existing feedback but gains no new conversion authority.
- Repeated conversion of the same feedback produces/returns the same linked ticket, not duplicate work or history. Conversion has a clear creation time versus original feedback time; original timestamps are not silently rewritten.

## Lifecycle rules

All transitions use the current stored request state, ownership/operator checks, CSRF and conflict validation. A status dropdown does not grant arbitrary transitions. Reasons are required for reject, defer, reopen, and operator closure; Waiting for User requires a public explanation of what is needed. Confirmation alone does not require a second rating form to finish.

| Current state | Operator choices | Requester state-changing action |
|---|---|---|
| NEEDS_REVIEW | PLANNED, IN_PROGRESS, WAITING_FOR_USER, DEFERRED, REJECTED | None; may supply an ordinary reply |
| PLANNED | IN_PROGRESS, WAITING_FOR_USER, DEFERRED, REJECTED | None; may supply an ordinary reply |
| IN_PROGRESS | WAITING_FOR_USER, RESOLVED, DEFERRED | None; may supply an ordinary reply |
| WAITING_FOR_USER | IN_PROGRESS, DEFERRED, REJECTED | Accepted reply resumes IN_PROGRESS |
| DEFERRED | NEEDS_REVIEW, PLANNED, IN_PROGRESS, REJECTED | None; may supply an ordinary reply |
| RESOLVED | IN_PROGRESS; explicit CLOSED with reason if operator closes on behalf of user | Confirm -> CLOSED; Still an issue + reason -> IN_PROGRESS |
| CLOSED | Explicit Reopen + reason -> IN_PROGRESS (owner-selected policy) | Same issue: explicit Reopen + reason -> IN_PROGRESS (owner-selected policy) |
| REJECTED | Return to review + reason -> NEEDS_REVIEW | No ordinary replies or direct state change |

- PLANNED means accepted into the work queue; it does not prove a calendar date exists. Scheduling comes later.
- RESOLVED means support considers the issue ready for verification; CLOSED means explicitly closed. Operator closure must remain distinguishable from requester confirmation.
- Reopening clears current `resolved_at`/`closed_at` as appropriate while preserving prior closure timestamps in immutable history; previous ratings remain historical rather than being deleted/reset.
- Terminal-state replies, invalid action values, stale confirmations and unknown status transitions fail clearly. Do not interpret a missing/malformed action as Reopen.
- A repeated successful action with the same identity returns the prior outcome or an accurate already-applied message; no duplicate messages, ratings events, transitions or alerts.

## Save/retry and concurrent work

- Parent record, message/attachment metadata, history and support notification events form one logical submission. The UI may claim success only for the complete committed result.
- File move/metadata failure must not leave a ticket that looks fully submitted while files were lost. Newly staged files may be compensated during a failed submission; existing user files/records must never be deleted as cleanup.
- Preserve the submission identity across validation/storage retries. A committed retry returns the same result; an incomplete failed attempt can retry without skipping missing files or creating another ticket/reply/feedback.
- Keep existing upload limits and content/MIME/extension validation. Validate before persistence, and fail safely if storage cannot be protected. Never expose raw stored file paths or original temporary upload locations.
- Status, assignment, resolution, reply and conversion writes must validate current state under a consistent transaction/concurrency policy. The later technical plan chooses locks or an equivalent safe conflict check; timestamps with insufficient resolution alone must not serve as a reliable revision.
- Ticket sequence generation must not commit an outer request transaction accidentally. Concurrent first tickets of the day either receive unique numbers or a retryable failure, without duplicate parents or misleading success.
- A history/notification write failure cannot be ignored while reporting a fully successful transition. Handle errors visibly to the operator while logging technical details privately; no raw SQL or sensitive diagnostics in the user message.
- Every accepted reply updates parent activity time along with its message. Viewing, repeated/no-op saves, and read markers do not reorder the support queue as if work progressed.

## Notifications and read-state compatibility

- Notification identity is stable per event. Changing the ticket status does not turn an already-read historical event unread.
- Recognize existing per-user read records without mass deletion/reset or guessed global read status. The plan must document compatibility for the former status-dependent keys.
- Current actionability is derived for the viewer from current ticket/assignment state. Once a requested action is completed/superseded, its old event becomes a historical update, not another pending task.
- Examples: resolved-confirmation alert stops needing action after closure; requester-information alert stops needing action after the requester reply; old review/reply alerts stop needing action when work is terminal. Reassignment removes pending assignment action from the former assignee.
- Read is independent of action completion: merely reading an unresolved task does not complete it. Support events must not change other modules' event identities or notification semantics.
- Existing sidebar badge, notification center and bell must use compatible current-state meanings. Preserve recipient/ownership checks and effective-role behavior on every direct link and endpoint.

## Lists, counts and scoped UI

- Paginate All Requests, My Requests, operator Feedback and own Feedback (proposed default 25 per page), with total/visible counts and stable sorting. No older matching record becomes unreachable because of the old hard limits.
- Preserve filters/page context across detail/back navigation; validate query parameters and clamp invalid/out-of-range pages. Query failures show Unavailable/error rather than a successful zero/empty list.
- Batch attachment metadata for only the current feedback page. No per-card attachment query across hundreds of records.
- Summary counts link to matching filtered results. Active Queue includes every nonterminal state, with clear waiting/deferred/planned labels, and excludes CLOSED/REJECTED by default. No silent hard-cap substitute for pagination.
- Existing Support Dashboard's query/queue correctness is included. This module does not add analytics charts, a dashboard redesign, a new Download Report deck, or change unrelated reports. If the technical plan extends dashboard panels/period UI, it must explicitly apply the Charges standard: per-panel Monthly/Quarterly/Yearly checklist, All/Clear, Monthly/All default, no future periods, and matching report scope wherever a report already exists. Such reporting work cannot be silently added to workflow cleanup.
- Reuse the actual ORDESK shell. Keep secondary filters folded by default, readable desktop tables, intentional mobile cards/list presentation, minimum usable touch targets, keyboard-visible focus, explicit field labels and radio group legends, and accessible success/error messages.
- Submit buttons recover after validation errors or browser back-navigation; save state is understandable, and double-submission safeguards do not prevent a valid retry.
- No unrequested whole-module visual redesign. No browser/device automation per project rules; owner visual acceptance remains explicit.

## Privacy, access and safe setup

- Keep existing requester ownership checks and ADMIN/MIS operator checks on GET and POST/AJAX using effective session identity. Form visibility must match server permission/lifecycle enforcement.
- Future shared calendar consumers receive only deliberately public fields through a separate allowlisted projection; they cannot use a calendar link to read another requester's description, conversation, attachment, contact data, private note or internal priority. No publication endpoint is added in this module.
- File access must check the attachment's parent request/feedback and, when applicable, its parent message visibility; internal-message files are operator-only. Keep path containment, MIME validation and private/no-store delivery. This closes a latent boundary without claiming a demonstrated existing disclosure.
- Normal page/file reads use readiness checks rather than opportunistic CREATE/ALTER. Existing schema initialization must be separated from runtime use through a controlled manual additive setup path; no GET should change application schema.
- Do not infer that a metadata query needs broad hosting grants. Prefer least-privilege table/column readiness checks; missing prerequisites show clear setup guidance without exposing database credentials or SQL errors.
- Exact additive schema/setup requirements remain a technical-plan decision requiring approval. No schema/data/grant operation, historical remap, migration execution, deletion, live access or permission-membership change is authorized now.

## Provider boundary for later modules

`support-workflow` owns ticket identity, lifecycle, requester/operator access, assignee, activity, conversation, attachments, history, notification events and resolution/rating rules. Later modules must call this behavior rather than duplicating status writes.

- `support-calendar` owns approved date allocations/focus blocks and explicit public summaries; linking a ticket never grants detail access or changes its status merely because a date elapsed.
- `support-progress` projects existing ticket stages and intentional public progress updates; it does not invent another ticket lifecycle or infer live deployment.
- `support-intake` extends the same submission with preferred dates; it cannot turn a requested date into a confirmed allocation.
- Concrete PHP/JSON contract names, allowed fields, conflict response shape and data storage belong in the provider's technical plan before dependent modules implement callers. Existing stored status codes and ticket links remain stable.

## Tech stack and project structure

Existing server-rendered PHP/MySQLi application with session cookies, shared CSRF/access/upload helpers and plain inline JavaScript/CSS. Current CLI checks: PHP 8.2.35 and Node v24.13.0; Apache/hosting versions and runtime extensions are not verified. Use the existing MySQL/MariaDB setup; no new dependency required.

| Path | Responsibility |
|---|---|
| `system_support.php` | GET modes, POST actions, forms, lists, inline UI |
| `helpers/system_support.php` | Shared validation, persistence, lifecycle, ownership and feedback |
| `system_support_file.php` | Protected attachment delivery |
| `helpers/live_notifications.php` | Support event projection into shared notifications; other modules untouched |
| `sidebar.php` | Existing support navigation/badge integration only |
| `helpers/security.php`, `helpers/access.php`, `helpers/upload.php` | Reuse existing contracts; changes only if the plan demonstrates a shared root cause |
| `tasks/support-workflow/` | Future approved plan/todo and narrow verification runner; not created in Specify |
| `.work/support-workflow/` | Future scratch/isolated fixture evidence and extracted inline JS |
| `_codex_backups/<approved-patch>_<date>/` | Mandatory before-file backups for implementation |
| `SPEC-support-workflow.md`, capability map, review | Canonical requirements and evidence |
| Vault `plans/system-support-calendar-spec.md` | Compact approval/checkpoint continuity |

This is the verified source footprint, not a finalized edit list. New runtime/SQL files, asset separation or helper signatures require the Plan phase; preserve CRLF and targeted diffs.

## Code style

Follow existing guarded `ss_` helpers, explicit errors, MySQLi prepared statements and `ss_h()` escaping. Reuse shared security/access/upload behavior; do not create competing abstractions.

Existing style example from `helpers/system_support.php`:

```php
if (!function_exists('ss_h')) {
    function ss_h($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
```

Keep internal status codes unchanged; use existing label maps for display. Public/private text must be explicitly distinct. Preserve line endings and validate every changed PHP/JS file; never rewrite a large file just to reformat it.

## Commands

Commands below are verification contracts for later implementation, not checks claimed complete now. Run in PowerShell at `C:\xampp\htdocs\monitoring_system`; lint only files actually changed.

```powershell
& 'C:\xampp\php\php.exe' -l system_support.php
& 'C:\xampp\php\php.exe' -l helpers/system_support.php
& 'C:\xampp\php\php.exe' -l system_support_file.php
& 'C:\xampp\php\php.exe' -l helpers/live_notifications.php
& 'C:\xampp\php\php.exe' -l sidebar.php
# Future verification runner; create only during approved implementation.
& 'C:\xampp\php\php.exe' -d session.save_path=.work/support-workflow/session tasks/support-workflow/check.php --group=1
& 'C:\xampp\php\php.exe' -d session.save_path=.work/support-workflow/session tasks/support-workflow/check.php --group=2
& 'C:\xampp\php\php.exe' -d session.save_path=.work/support-workflow/session tasks/support-workflow/check.php --group=3
# Extract the page's inline JS into this scratch file before checking it.
node --check .work/support-workflow/inline.js
git diff --check -- system_support.php helpers/system_support.php system_support_file.php helpers/live_notifications.php sidebar.php
git diff --stat -- system_support.php helpers/system_support.php system_support_file.php helpers/live_notifications.php sidebar.php
```

There is no new dependency install/build/server-launch command. Exact fixture prerequisites and safe commands belong in the Plan before a runnable check is created. Never run fixtures against the application/live database. Any approved SQL is manual and explicitly selects the intended DB in its README.

## Testing strategy - at most three scenario groups, once

1. **Lifecycle/access/concurrency:** allowed transitions, terminal POST rejection, owner/operator/other-user and effective-session cases, explicit confirm/reopen versus independent rating, no-op/repeated actions, stale status/assignment conflict, internal attachment denial. Validate with real helpers and isolated fixture data where needed.
2. **Save/retry/conversion:** request/reply/feedback with attachments, controlled move/metadata/history/event failures, safe retry identity, unique ticket/conversion under competing writers, short feedback review and committed reply activity ordering. No existing user files/records may be touched by fixtures.
3. **Lists/notifications/UI source:** enough fixture rows to cross page boundaries; filter/back context, active queue/count membership, per-page attachment batching, stable reads/actionability before/after reply/close/reassign, escaped rendering, form preservation, accessible labels/focus and submit-reset source behavior. Use source/render checks, not browser automation.

The plan must select minimal meaningful assertions within these groups, not create a large matrix. If the environment cannot safely run a required fixture/concurrency case, report it as Not verified; do not substitute mocked SQL for proof of DB atomicity. The earlier three mock-SQL groups established review defects only and are not evidence the eventual fix works.

Owner acceptance after manual upload covers actual desktop/mobile readability, retry/upload experience, notification bell/read behavior, multi-user updates and hosting setup. These remain unverified until observed/reported and must be labeled accordingly.

## Boundaries

- **Always:** read before edits; backup each changed runtime file; preserve history/role membership/private boundaries; validate/CSRF/guard every mutation; prepared SQL/escaped output; targeted CRLF-preserving edits; mandatory scoped fix sweep; max three check groups; latest-task-only package with hashes, README, asset query bump if needed and patch sentinel; truthful local/live evidence; vault/checkpoint and scoped Graphify updates.
- **Ask through the spec/plan gates:** this lifecycle proposal (especially CLOSED Reopen), exact additive schema/setup change, new endpoint/storage/contract, any shared-helper modification affecting unrelated modules, permission-policy change, new dependency or reporting scope. Approval of this draft is not deployment/commit authorization.
- **Never:** delete/backfill/remap historical tickets/ratings/files, expand ordinary users' access, publish private ticket fields to everyone, bypass effective identity, edit vendor/provider configuration, change other calendars/payments, run tests/migrations against app/live data, deploy, commit or perform browser automation without explicit authorization.

## Success criteria

- SC01 (F01/F03): terminal replies and stale transitions are rejected by the server; authorized explicit actions follow the approved transition table and preserve attempted text on conflict.
- SC02 (F02): failure/retry cannot create a misleading complete submission, orphaned staged files, duplicate parent or skipped attachment; committed history/notifications agree with the saved result.
- SC03 (F04): historical events have stable read identity and accurate current actionability across reply/close/reassign without mass-resetting reads.
- SC04 (F05/F10): accepted replies update activity, active tickets remain reachable, and dashboard queue/count links agree on state membership.
- SC05 (F06): one canonical close/reopen path; satisfaction rating never changes status; prior ratings and lifecycle history remain readable.
- SC06 (F07): validation/storage/conflict errors preserve safe text/context and give accurate retry/file guidance without exposing sensitive diagnostics.
- SC07 (F08): every matching own/operator request or feedback record is reachable by pagination; errors are not displayed as successful zero counts.
- SC08 (F09): all accepted feedback can reach a valid conversion review; a repeat conversion cannot create a second linked ticket.
- SC09: original description appears once; operator save flow is coherent; private/public inputs and ownership boundaries remain explicit; scoped responsive/accessibility source checks pass.
- SC10: runtime reads do not perform schema DDL; missing prerequisites fail clearly; any additive setup is approved, packaged and run manually by the owner.
- SC11: syntax/static/required isolated checks pass with bounded diffs; any missing browser/hosting/DB evidence is listed before delivery. Later modules can reuse this lifecycle without duplicating it.

## Open questions and approval

- CLOSED-ticket policy resolved by John: use explicit same-ticket Reopen with a required reason and history. No workflow-specific product question remains open before spec review.
- Personal schedule editor/delegation and focus-week progress granularity belong to the later calendar/progress specs; they do not block reviewing this workflow spec.
- Exact schema/read-state compatibility/transaction mechanics are Plan decisions, not permission to change data in Specify.

John approved this specification in a later turn on 8 November 2026. Technical Plan and Tasks remain separate subsequent approvals. No runtime patch, new application version, SQL execution or deployment has occurred.

## Current integrated delivery gate - 9 November 2026
John approved SPEC-support-calendar.md, SPEC-support-progress.md and SPEC-support-intake.md. Workflow approvals and T01-T11 remain intact. tasks/support-calendar/plan.md is the canonical combined technical Plan, awaiting approval; then final combined tasks/support-calendar/todo.md and Tasks/GO PATCH. Historical draft/spec-review and workflow-only execution instructions above do not override this gate. No runtime implementation started.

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
