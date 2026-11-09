# Technical plan: System Support workflow cleanup

Module: `support-workflow`  
Author/date: Codex, 8 November 2026  
Spec: `SPEC-support-workflow.md`, approved by John ("approve na jarvis")  
Plan status: APPROVED by John on 8 November 2026 ("aprpove bro")  
Delivery clarification: John requested all four mapped modules in one patch. This approved workflow component remains valid; its unchecked Tasks must be incorporated into the later integrated Plan/Tasks, not shipped alone. Calendar/progress/intake specs await joint review; no runtime edits or database writes yet.

## Goal and scope

Repair F01-F10 in `REVIEW-system-support.md` so existing requests, conversations, resolution, uploads, history and notifications form one trustworthy workflow. Preserve current ADMIN/MIS membership, effective identity, ticket numbers, private details, historical records and existing URLs. Include the approved explicit same-ticket Reopen policy with required reason/history; rating never changes ticket status.

This plan implements only `support-workflow`. The calendar, public progress and preferred-date intake remain later module specs. No deployment, permission-membership change, new library, report deck or unrelated redesign.

## Exact edit footprint

| File | Planned change |
|---|---|
| `helpers/system_support.php` | Readiness instead of runtime DDL; transaction ownership, sequence allocation, bounded retry/conflict checks, command receipts, lifecycle/combined operator save, upload/retry recovery, draft handling, pagination/filter queries and conversion helpers |
| `system_support.php` | Route actions through shared mutations; expected version/token inputs, one operator panel, one resolution path, independent rating, editable feedback conversion, retained form/filter context, paginated lists and targeted inline CSS/JS |
| `system_support_file.php` | Fail clearly on missing setup; enforce parent-message internal visibility as well as request/feedback ownership; retain private delivery and path containment |
| `helpers/live_notifications.php` | Support-only stable event identity, legacy read aliases and current actionability; no other module key/recipient changes |
| `sidebar.php` | Reuse one support-state definition for its badge; current-state count/error handling only; no menu-role redesign |
| `migrations/system_support_workflow_create.sql` (new) | Manual CREATE-only bootstrap of the eight existing support tables, with the new fields/keys included for fresh installations |
| `migrations/system_support_workflow_upgrade.sql` (new) | Manual additive upgrade for existing installations; four columns and one unique index below |
| `tasks/support-workflow/check.php` (new, implementation phase) | Three isolated verification groups; refuse application/live DB targets; local development evidence, not hosting runtime |

Planning/continuity artifacts: this plan, approved spec/map, future `tasks/support-workflow/todo.md`, the vault task note/NEXT/index, and `.work/system_support_review_20261108/`. No new runtime JS/CSS asset: targeted inline changes stay in the page; extract its inline script into scratch for `node --check`. Therefore no external asset caller `?v=` change is planned; add the patch sentinel in page HTML.

Read/reuse but do not edit `helpers/access.php`, `helpers/security.php`, `helpers/upload.php`, `live_notifications.php`, `notifications.php`, and existing notification JS unless a verified blocker shows a shared root cause. Report any necessary expansion before changing scope. Do not overwrite generic `tasks/plan.md`/`tasks/todo.md` or unrelated module plans.

## Data/setup design - explicit approval item

Use existing tables, with this additive delta only:

| Table | Addition | Purpose |
|---|---|---|
| `system_support_requests` | `workflow_version BIGINT UNSIGNED NOT NULL DEFAULT 0` | Reliable optimistic conflict check under row lock; no dependence on second-resolution timestamps |
| `system_support_history` | `submission_token CHAR(64) NULL` | Durable receipt identity on exactly one primary history event for a mutating command |
| `system_support_history` | `payload_hash CHAR(64) NULL` | Reject reuse of a committed token for a different command payload |
| `system_support_history` | `UNIQUE KEY uq_ss_history_submission (submission_token)` | Concurrent/repeated commands cannot create two primary receipts |
| `support_ratings` | `rating_mode VARCHAR(16) NOT NULL DEFAULT 'LEGACY'` | Distinguish preserved historical resolution answers from new satisfaction-only ratings |

No new tables, dropped/renamed columns, data rewrite, role update, trigger, grant, payment or historical status migration. Existing rows acquire only schema defaults; existing rating answers/statuses/text remain unchanged. New history receipt columns remain NULL for old rows, including multiple NULLs under the new key.

The existing `resolved_yes` column is NOT NULL DEFAULT 1. Do not fabricate a new requester answer: satisfaction-mode code must ignore it as an answer, expose no resolution answer for SATISFACTION records, and never drive lifecycle from it. New rows use the legacy default only as a documented storage compatibility value; `rating_mode='SATISFACTION'` is authoritative. Updates retain the original legacy `resolved_yes` bytes. Existing LEGACY responses remain readable; if a legacy rating is later edited, preserve its prior value/mode in private history before changing the satisfaction fields. Do not turn old Yes/No values into new workflow transitions.

Readiness uses explicit allowlisted table/column/index checks and verifies InnoDB before transactional writes; no `information_schema` dependency or GET-side CREATE/ALTER. Keep `ss_ensure_schema()` callable as a non-mutating compatibility check, and remove setup calls from nested write/sequence helpers. Setup failure is an actionable unavailable state, not an empty queue.

README distinguishes fresh-create from existing-upgrade paths. User selects/backups the intended database, inspects SHOW COLUMNS/SHOW INDEX, and imports only missing additions. Do not blindly re-import ALTER statements or rely on vendor-specific ADD COLUMN IF NOT EXISTS. Partial/repeated setup must be diagnosable without drop/recreate or broader grants. Execute no migration against application/live data during development; only an explicitly isolated fixture schema may be prepared during approved implementation.

## Backend: one transactional write path

### Concrete helper/page contracts

Proposed names below are new interfaces, not claims that these helpers already exist:

- `ss_process_submission($conn, $action, $input, $fileField = 'attachments')` is the single page-facing support mutation entry. It derives the actor/role from the effective session, accepts only the known actions (including guarded legacy aliases), and owns the transaction/receipt behavior. Existing create/message/status/assignment/rating/conversion helpers become internal building blocks rather than separate bypass paths. Return `outcome` (`saved`, `unchanged`, `replayed`) plus only relevant IDs (`request_id`, `message_id`, `feedback_id`), `ticket_no` and current `workflow_version`. The page builds a safe redirect from these typed results; it never trusts client-provided requester/actor identity.
- `ss_request_page($conn, $filters, $page, $scope)` returns `rows,total,page,pages,filters` at a fixed 25-row size. Scope is allowlisted `my`, `all`, `active`; nonoperators are always restricted to `my` regardless of supplied mode/scope. Count and page queries share predicates. No success result on query failure.
- `ss_feedback_page($conn, $page)` returns the same paging shape plus per-page attachment metadata; actor-based own/operator scope is enforced inside it. Conversion authorization remains a separate Admin-only mutation check.
- `ss_support_pending_count($conn)` derives the current viewer and shared pending-state definition; sidebar and notification projection reuse compatible predicates without broadening access. Missing setup/query failure returns an explicit unavailable result, never fabricated zero.

Validation/conflict/storage errors carry a safe user message and preserved form scope; log technical diagnostics separately. The server-rendered page remains the transport: no new HTTP/JSON endpoint and no export of raw request arrays to future shared calendar consumers. Later modules must reuse this mutation entry with the same authorization/version/token requirements; the public calendar projection will be specified separately.

### Identity, authorization and conflicts

Keep session identity, `require_csrf_for_post()`, ownership and current operator checks. Every action validates its explicit action name, payload lengths/shape and current stored state. No ordinary terminal replies, unrecognized resolution_action fallback, or UI-only state restrictions.

Render `expected_version` plus a scoped random submission token for each mutation of an existing ticket. Under `SELECT ... FOR UPDATE`, compare the expected/current version and enforce the approved transition table. Increment workflow_version once per accepted meaningful command, including a committed reply; no increment for views/read markers or unchanged saves. A version mismatch preserves typed values and returns a generic reload/review message without exposing private changes.

Before requiring an unconsumed form token, a valid-CSRF retry may retrieve its already-committed receipt, but only after actor/scope/request ownership and normalized payload-hash checks. The canonical hash includes validated action fields and upload content digests/metadata, not arbitrary POST fields or volatile temporary paths. Return the previous outcome plus current state; never replay the old write over newer work. A token reused with changed fields/files is rejected. Do not offer an unsafe compatibility bypass for pre-patch forms lacking version/token; preserve their text and request refresh.

### Transaction ownership and durable receipts

One outer service owns begin/commit/rollback for each logical command. Shared lower-level helpers never begin/commit that transaction. History/events/attachment metadata required for a successful action must succeed in the same transaction; failures are not ignored. Preserve private activity logging without letting a late logging failure falsely report a rolled-back operation after commit.

Use existing unique submission tokens for request/message/feedback creates. Resolve duplicates by loading the existing record for the same actor and matching payload, not by treating every 1062 error as successful retry. Existing-ticket operator/resolve/reopen/rating commands write submission_token/payload_hash on one primary history event; any additional public/private history events use NULL tokens. This reuses history rather than adding a generic command table.

Allocate daily sequence numbers under the same outer transaction. Use the existing date PK to insert-or-lock the sequence row, then increment/read while locked; do not call the current independently committing generator unchanged. A small bounded retry (at most two retries) is allowed only for a confirmed deadlock/lock-timeout before successful commit, using the same operation identity and staged files. A failed or ambiguous commit must be resolved by receipt lookup before any replay; otherwise report outcome uncertain, never claim nothing saved.

### Files and recovery limits

Prevalidate all uploads with the existing upload helper/limits before starting the DB work. Write to protected token-scoped storage using server-generated names. Metadata records, parent/message and primary receipt commit together. No private file becomes accessible merely because it exists on disk; serving always requires committed metadata and access checks.

Ordinary validation/move/metadata/history/event failure rolls back DB work and compensates only newly staged paths owned by the attempted token. Never unlink existing committed files or other tokens' files. Retry first checks durable receipts and metadata, then safely reconciles uncommitted paths for its own token. Do not skip missing attachments simply because a parent token already exists.

Filesystem and DB are not one atomic resource: abrupt process/host loss can leave an uncommitted token directory until retry or explicit operator recovery. Document that limit; no watcher, broad cleanup or automatic deletion of old files. Verification must cover recoverable crash points and distinguish immediate rollback cleanup from later token-scoped recovery. Do not claim crash-proof cross-resource atomicity.

### Lifecycle, combined operator save and first view

One new page action `support_update` submits assignment, allowed status/public explanation, internal priority/private note together. Keep legacy admin_status/admin_fields/support_assign routes as guarded adapters to the same service for a defined rollout; they must require version/token too and cannot bypass transitions. Requester resolution uses exact confirm/reopen choices on RESOLVED; the new `reopen_request` action handles CLOSED with a reason. REJECTED returns to review only through the existing operator authority.

Update timestamps consistently and capture the previous close/resolve facts in history before clearing current timestamps on reopen. Ordinary replies touch updated_at/version; no-op operator saves do neither. Record the original description once in the page, with a timeline marker.

Set first_viewed_at only once under a conditional update/lock; append SUPPORT_VIEWED only when that write wins. Explicitly preserve updated_at and workflow_version on viewing so it does not look like new work activity. Do not load the page and accidentally reorder the queue.

Rating is available after CLOSED, asks satisfaction/comments only, and does not call resolution. Changed ratings capture prior satisfaction fields in private history; identical saves return no-op/prior outcome. No historical answer/score rewrite outside an explicit user rating edit.

### Conversion and draft recovery

Add an Admin-only conversion review in existing `mode=feedback`; do not create a separate public endpoint or give MIS conversion rights. Preserve original feedback and attachments; let the Admin complete missing ticket fields. Lock the feedback row before checking/setting converted_request_id. Deterministic conversion identity plus the existing unique request submission token guarantees one linked ticket; create/link/attachment references/history/events commit together. A new converted ticket has current creation time and a link showing the preserved original feedback date; leave old converted-ticket dates unchanged.

Retain failed non-file fields in a bounded, session-scoped draft keyed by form scope + token, using the existing 12-hour/12-form bounds. Do not store raw file bodies, sensitive drafts in URLs, or shared browser storage. Keep the same identity on an uncommitted retry; consume it after the successful result can be resolved durably. Clear successful drafts; expiry is explicit. Use an allowlisted return mode/request ID rather than trusting arbitrary return_to text.

## Notifications: support-only compatibility

For SYSTEM_SUPPORT events with a valid immutable `event:<id>` extra key, derive the key without current request status. Preserve the existing module:sha1 wire format and every non-support key byte-for-byte; old browser mark-read calls remain accepted under the existing validation.

For the loaded support events, compute legacy aliases using the former key algorithm across the eight stored status codes (plus any current raw value needed for a legacy record). Expand only this bounded per-user read lookup and map aliases back to the stable event. A match marks the stable event read without mass-writing/deleting historical read rows. New read operations store the stable key. No global notification read reset or new read-table migration.

Derive pending action from current state, viewer, current assignee and later support events for the same request; use event IDs for same-second ordering, not timestamps alone. Requester action is limited to current WAITING_FOR_USER/RESOLVED duties. Closed/rejected/superseded requests and former assignees lose obsolete pending actions; historical updates remain viewable. Later support replies/status events supersede handled requester-reply alerts; an internal note alone is not proof the requester received a reply.

Keep action-needed independent of read. Use the same pending-state definition for sidebar/center/bell; preserve existing shared queue visibility. Keep existing recipient guards and 30-day notification horizon; older work remains reachable through paginated requests/history. No change to unrelated notifications or permissions.

## Frontend/query split

Move page-local list query logic into the existing support helper where needed so rendering, total counts, filters and queue membership use the same validated predicates. Default page size 25, stable `updated_at DESC,id DESC` for tickets and `created_at DESC,id DESC` for feedback. Prepared LIMIT/OFFSET, validated/clamped page, real total, preserved filters/back links, and an explicit unavailable state on query failure. Batch attachments only for the current feedback page.

Active Queue is nonterminal work; show attention-needed/unassigned work first, keep PLANNED/DEFERRED/WAITING visible and CLOSED/REJECTED in All Requests. Preserve a 20-row dashboard preview only if it explicitly links to the same paginated active scope with a truthful total. Existing dashboard layout/KPI design remains; no analytics-panel or report expansion. All Requests gains only the assignment filtering needed to find mine/unassigned work.

Use targeted inline CSS/JS edits: one coherent operator panel; explicit public/private labels; folded secondary filters; description once; clear error/retry/reopen controls; accessible labels/fieldsets, focus/error summaries and mobile list/card behavior. Existing data-entry controls stay native where adequate. Reset submitting buttons on pageshow/back navigation and recover after failures. Do not rewrite the large original style block or add a UI dependency.

The current operational queue correction does not add charts/period analytics/report UI. If implementation needs to expand dashboard panels, stop that expansion and revise the plan to apply the project Charges period/report standards rather than silently growing this cleanup.

## Implementation order and checkpoints

These are reviewable vertical slices, not the approved Tasks checklist. Create `todo.md` only after plan approval.

1. **Safe setup + protected reads:** manual create/upgrade artifacts, non-mutating readiness, version/receipt plumbing and attachment visibility. Existing pages still read safely; missing prerequisites fail clearly. No writes enabled against an incomplete schema.
2. **Submit/reply/retry:** one transaction boundary, sequence allocation, upload compensation/token recovery, duplicate resolution and parent activity. Include requester form preservation and terminal POST guard so the user-facing path is complete.
3. **Manage/resolve/reopen/rate/convert:** current-state/version checks, combined operator panel, explicit lifecycle and rating mode, conversion review and first-view handling. Keep public/private history distinct.
4. **Find work and trust alerts:** paginated filtered lists/active queue, attachment batching, stable event keys/read aliases and pending action semantics; finish scoped accessibility/responsive source fixes.
5. **Verify/package:** the three groups below once, syntax/diff/encoding checks, latest-task-only package/manifest/README and continuity. Do not deploy or commit.

Sequential dependencies: setup -> shared transactions -> state/UI -> notifications/list integration -> final package. UI markup preparation and fixture design can be reasoned about independently, but execution stays with the main agent and no partially compatible patch is uploaded. Check invariants after slices 2 and 4 using source/diff review; reserve the three scenario runs for the completed implementation. Additional test runs require an actual failure/new change/unresolved concern, not routine repetition. No extra permission stop between implementation slices once the task list and GO PATCH are approved.

## Verification - exactly three scenario groups

Future runner: `tasks/support-workflow/check.php --group=1|2|3`. Use an explicitly disposable isolated schema and token-scoped fixture storage; refuse the configured application DB or any unknown target. A safe fixture/schema permission blocker is reported rather than bypassed. No tests against application/live data.

| Group | Concrete acceptance evidence |
|---|---|
| 1 - lifecycle/access/conflicts | Full transition table, terminal POST rejection, owner/operator/other-user/effective-session checks; concurrent same-second edits and repeat receipt behavior; same-ticket Reopen, independent rating and internal attachment denial |
| 2 - submissions/recovery/conversion | Multi-file success/failure rollback and token recovery; committed versus ambiguous outcome; concurrent daily number/feedback conversion; short-feedback review, draft preservation and correct activity/first-view behavior |
| 3 - query/notification/UI source | Cross page boundaries with matching totals/filter context; active queue membership and per-page attachment query bounds; old read keys survive status changes, superseded action flags clear, non-support keys unchanged; escaped markup, labels/focus, public/private fields and submit reset |

Use real helper/isolated DB writes where atomicity/locking is claimed. The previous mocked review checks are defect evidence only. Coverage is success-criteria driven, no blanket percentage or new framework. Each assertion belongs to one group. Browser/phone/HTTP/hosting acceptance is owner-run and not claimed locally.

Traceability: SC01/SC05 -> group 1; SC02/SC08 -> group 2; SC03/SC07/SC09 -> group 3; SC04 -> groups 2-3; SC06 -> groups 2-3; SC10 -> setup assertions in group 1; SC11 -> syntax/diff/package checks below. F01-F10 stay in scope; this plan does not claim any finding fixed.

Syntax: `& 'C:\xampp\php\php.exe' -l <each changed PHP file>`; extract inline JS to `.work/support-workflow/inline.js`, then `node --check .work/support-workflow/inline.js`. Use the full command list from the approved spec plus the final actual file list. `git diff --check`, bounded `git diff --stat` and before/after hashes verify targeted CRLF edits. Fixtures must not rely on PHP assertions being enabled to fail correctly.

## Risks, sweep and delivery

- **Schema prerequisite:** new writes need all columns/keys and InnoDB. Manual readiness proof before upload; no runtime auto-upgrade or broad grants. Mixed runtime versions are unsupported for the new command protocol; old forms get a safe refresh error.
- **Filesystem crash window:** compensate only current uncommitted token files; retain uncertainty and document explicit recovery. No broad delete/watch/cleanup service.
- **Legacy notification reads:** compatibility aliases are bounded to loaded support events; verify unchanged non-support key identities and old-browser reads. Do not silently mark everything read.
- **Rating legacy field:** mode distinguishes satisfaction-only data from old resolution answers; compatibility defaults must never be reported as a new user's Yes answer.
- **Shared notification helper:** edit only support branching and per-user alias lookup. Unknown old custom status/read keys, real hosting permissions and performance remain live-acceptance limits if not reproducible.
- **Fix sweep:** grep all first-party callers of `ss_ensure_schema`, sequence/create/reply/status/assign/rating/conversion, direct support SQL status updates, closed/rejected form/POST gates, notification key/read consumers, attachment visibility, list caps and failure redirects. Reuse current evidence until files change. Fix only small approved equivalents; list unrelated auth/schema/payments/deletes or large redesigns without changing them.
- **Package:** reserve the next free V2 version only at implementation after checking NEXT. Back up every edited runtime file before editing. Desktop folder+ZIP contains only the five changed PHP files plus two SQL files, README and MANIFEST unless the approved task list explicitly changes that footprint. Use forward-slash ZIP paths, full changed files, baseline/after hashes and root/migrations destinations; dev fixtures stay out of hosting ZIP.
- **Dependency/rollback:** derive "Kailangan muna" and before hashes from the actual owner hosting baseline; current documented V2.804 local package is not proof of deployment. On mismatch stop incremental upload. Keep additive schema on rollback and restore only backed-up runtime files; do not drop columns or erase history/files. Deployment/SQL import remains manual.
- **Live verification:** README lists setup check, patch sentinel/View Source, Last Modified/hard refresh, plus the owner desktop/mobile/notification/upload/reopen checks. Separate local PASS from unverified HTTP/device/DB/hosting behavior. No auto-deploy/commit.

## Approval / next step

John approved this plan, including the exact additive fields/index, existing-table transaction/receipt design, rating-mode compatibility, support-only legacy read handling and file footprint. The discrete Tasks checklist is now drafted; SQL execution or runtime edits have not begun. No new product decision is needed for this module; calendar ownership remains for its later spec.

Next: approve `tasks/support-workflow/todo.md`/GO PATCH, then implement the approved scope through verification, package and handoff without repeated slice-by-slice permission prompts. Deployment/live SQL import/commit remain manual and unauthorized.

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
