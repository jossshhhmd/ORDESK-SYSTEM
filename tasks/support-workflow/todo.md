# Tasks: System Support workflow cleanup

Module: `support-workflow`  
Author/date: Codex, 8 November 2026  
Spec and technical plan: approved by John; see `SPEC-support-workflow.md` and `tasks/support-workflow/plan.md`  
Tasks status: RETAINED DRAFT - cleanup component awaiting integration into the full calendar/progress/intake delivery  
Implementation status: NOT STARTED; unchecked means not done, not a discovered failure.

Latest scope clarification (John, 8 November 2026): include the calendar and all needed support fixes together. Do not treat this workflow-only checklist as a standalone GO PATCH target. Retain T01-T11 and their approved requirements while drafting the integrated Plan/final checklist after joint calendar/progress/intake spec review; no existing unchecked work is discarded.

## Execution contract

- One approval of this checklist/GO PATCH authorizes T01-T11 through local verification, latest-task-only packaging and handoff. Main agent only; no repeated permission gate between slices unless a concrete blocker changes the approved scope.
- Do not deploy, commit, import SQL into application/live data, change permission membership or implement calendar/progress/preferred-date modules. The two SQL files are prepared for manual owner import; development DB work is restricted to the explicit disposable fixture schema.
- Runtime footprint remains five existing PHP files plus two new manual SQL files. One new verification runner is development-only. Preserve CRLF with targeted edits; back up before editing; no vendor/provider configuration changes.
- Every task leaves its accepted state clear. Missing setup shows unavailable guidance rather than enabling unsafe writes. No source/render check is described as browser/HTTP/DB integration proof.
- PHP lint follows each changed PHP file. Add meaningful assertions while implementing; execute scenario groups 1-3 once at T09, not separately after every task. A failed group or a subsequent fix may justify a focused rerun, which must be reported. No new test matrix or browser automation.

## T01 - Establish baseline and safe verification workspace

- [x] **T01 complete.** Dependency: none. Scope: S.
- **Files/output:** `tasks/support-workflow/check.php` scaffold; `.work/support-workflow/` scratch/evidence; `_codex_backups/<patch>_<date>/` before-file copies. Runtime files are read/backed up, not edited in this task.
- **Acceptance:** Verify latest NEXT and owner deployment evidence; reserve the next free version without assuming V2.804 is deployed. Capture hashes/newlines of the five runtime sources and existing relevant schema definitions. Create a fixture runner that refuses the configured application DB/unknown targets and uses a validated private fixture-storage root; no secrets in evidence.
- **Verify:** Runner/scratch script syntax and target-refusal self-check; backup bytes/hashes match originals. No application DB query/write or broad workspace cleanup. Record hosting baseline as unknown if no owner evidence; package before hashes remain local evidence until compared.

## T02 - Make setup explicit and reads safe

- [x] **T02 complete.** Dependency: T01. Scope: M (five runtime/SQL files).
- **Files:** `helpers/system_support.php`, `system_support.php`, `system_support_file.php`, `migrations/system_support_workflow_create.sql`, `migrations/system_support_workflow_upgrade.sql`.
- **Acceptance:** Prepare fresh-create for the eight existing tables and the approved existing-install upgrade: requests.workflow_version; history.submission_token/payload_hash plus unique index; ratings.rating_mode. Readiness checks required columns/key/InnoDB without runtime CREATE/ALTER or information_schema dependency. Page/file requests fail clearly when prerequisites are absent; internal-message attachments require operator access.
- **Verify:** PHP lint; source trace all `ss_ensure_schema()` callers including sequence/create; review both SQL paths for explicit DB-selection/backup/partial-repeat guidance and additive-only changes. Add group-1 setup/access assertions for the later fixture run; execute no app/live migration.

## T03 - Establish transaction, version and receipt behavior

- [x] **T03 complete.** Dependency: T02. Scope: S/M.
- **Files:** `helpers/system_support.php`, `tasks/support-workflow/check.php`.
- **Acceptance:** Implement `ss_process_submission()` with one transaction owner, strict action allowlist/effective actor, row lock + expected_version, one primary history receipt, normalized payload/upload hashes and durable replay checks. Daily ticket allocation joins that outer transaction; lower-level helpers cannot commit it. Distinguish conflict, unchanged/replayed outcome and uncertain commit; at most two confirmed deadlock/lock-timeout retries before successful commit.
- **Verify:** PHP lint; inspect every begin/commit/rollback and write-helper caller. Prepare group-1 conflict/receipt and group-2 sequence/commit-outcome assertions, including same-second races. Do not claim concurrency correctness until T09's real isolated DB run.

## T04 - Complete submit/reply/upload retry path

- [x] **T04 complete.** Dependency: T03. Scope: M.
- **Files:** `helpers/system_support.php`, `system_support.php`, `tasks/support-workflow/check.php`.
- **Acceptance:** Route create/reply/feedback submission through the shared service. Prevalidate uploads, protect token-scoped storage and atomically commit parent/message/metadata/history/events; compensate only the attempted token's new uncommitted files. Durable retry cannot duplicate work or skip attachments; terminal replies are rejected and every accepted ordinary reply touches activity/version. Preserve bounded non-file drafts/token/context and accurate file-reselect/error guidance.
- **Verify:** PHP lint and targeted inline-JS syntax after extraction. Prepare group-2 move/metadata/history/event failure, rollback, retry and token-recovery assertions. Record hard-crash filesystem recovery limits explicitly; do not promise cross-resource atomicity or delete old files.

### Checkpoint A - Request path consistency

- [x] Source/diff review confirms no nested commit, no ordinary terminal POST reply, no swallowed required history/event error, no private draft in URL and no fake success after partial upload. Source footprint remains approved. This is an implementation self-check, not an extra human approval or another scenario run.

## T05 - Unify operator and resolution actions

- [x] **T05 complete.** Dependency: T04. Scope: M.
- **Files:** `helpers/system_support.php`, `system_support.php`, `tasks/support-workflow/check.php`.
- **Acceptance:** Deliver one support_update panel/action for assignment/status/priority/private note, with distinct public explanation. Guard legacy action adapters with the same version/token/transition checks. Implement the approved transition table, explicit same-ticket CLOSED Reopen with reason, RESOLVED confirm/reopen and operator-only REJECTED return-to-review; preserve prior closure facts in history.
- **Verify:** PHP lint and inline-JS syntax when changed; prepare group-1 state/ownership/effective-session/stale-tab assertions. Inspect hidden forms versus POST service and no-op behavior. First view records only once and preserves activity/version; no label implies deployed/live accepted.

## T06 - Separate rating and complete feedback conversion

- [x] **T06 complete.** Dependency: T05. Scope: M.
- **Files:** `helpers/system_support.php`, `system_support.php`, `tasks/support-workflow/check.php`.
- **Acceptance:** New satisfaction-only ratings are optional after CLOSED, use rating_mode and never change lifecycle or present a compatibility default as a new resolution answer. Preserve legacy values/prior changed scores in private history. Admin-only editable conversion accepts completion of short feedback, locks/checks the feedback link and commits one ticket/link/attachments/history/events; preserve original feedback text/date and old converted-ticket dates.
- **Verify:** PHP lint; prepare group-1 independent rating/no-op tests and group-2 short-feedback/concurrent conversion/failure assertions. Check MIS and ordinary users do not gain conversion rights, and no duplicate initial description or resolution question remains in the page.

## T07 - Make work reachable and the scoped UI coherent

- [x] **T07 complete.** Dependency: T06. Scope: M.
- **Files:** `helpers/system_support.php`, `system_support.php`, `tasks/support-workflow/check.php`.
- **Acceptance:** Implement shared request/feedback paging contracts (25 rows), matching totals/predicates, stable sorting and validated page/filter/return context; batch only current-page attachments. Active Queue excludes terminal work and keeps planned/deferred/waiting/unassigned discoverable. Add only the needed assignment filter; keep existing dashboard layout and no reporting expansion.
- **Verify:** PHP lint plus extracted inline JS; prepare group-3 boundary-page/count/filter/query-failure/attachment-query assertions. Source/render review explicit labels/fieldsets/focus, folded secondary filters, desktop readability/mobile list behavior, public/private text and submit reset on pageshow. No browser/visual acceptance claim.

## T08 - Correct pending alerts without resetting reads

- [x] **T08 complete.** Dependency: T07. Scope: M (four files).
- **Files:** `helpers/live_notifications.php`, `helpers/system_support.php`, `sidebar.php`, `tasks/support-workflow/check.php`.
- **Acceptance:** Stable SYSTEM_SUPPORT event keys use immutable event identity, recognize old per-status aliases for that user and preserve all non-support keys. Derive current actionability from viewer/state/assignee/later support events; read does not mean completed. Sidebar/center/bell use compatible pending-state meanings; superseded/closed/former-assignee alerts stop requiring action without erasing their history.
- **Verify:** PHP lint; prepare group-3 historical read/status/reply/reassign/close/same-second event assertions and unchanged other-module key checks. Trace existing mark-read callers without changing their public wire format or recipient/access policy.

### Checkpoint B - Integrated scope/security review

- [x] Review F01-F10/SC01-SC11 coverage and the approved fix sweep: setup/create/sequence/reply/status/assignment/rating/conversion callers, direct status SQL, form/POST gates, file-message visibility, notification read consumers, list caps and redirects. Small approved equivalents are fixed; unrelated auth/schema/payments/deletes/large changes are listed untouched. No additional human gate or scenario run.

## T09 - Run final verification and review the diff

- [x] **T09 complete.** Dependency: T08. Scope: S for verification source/evidence; runtime files are review inputs.
- **Files/output:** `tasks/support-workflow/check.php`, `.work/support-workflow/` results, this checklist. If a failure requires a runtime fix, reopen its owning task and report the justified rerun.
- **Acceptance:** All required isolated fixture assertions pass in the three groups, with real DB/locking evidence where claimed. Validate all five changed PHP files, extracted JS and SQL initial/upgrade/partial/repeat paths inside the disposable fixture setup. Read final diff, verify bounded CRLF-preserving edits/security/access boundaries and no unauthorized dependency/file/schema expansion.
- **Verify (full commands, PowerShell at project root):**

```powershell
& 'C:\xampp\php\php.exe' -d session.save_path=.work/support-workflow/session tasks/support-workflow/check.php --group=1
& 'C:\xampp\php\php.exe' -d session.save_path=.work/support-workflow/session tasks/support-workflow/check.php --group=2
& 'C:\xampp\php\php.exe' -d session.save_path=.work/support-workflow/session tasks/support-workflow/check.php --group=3
& 'C:\xampp\php\php.exe' -l system_support.php
& 'C:\xampp\php\php.exe' -l helpers/system_support.php
& 'C:\xampp\php\php.exe' -l system_support_file.php
& 'C:\xampp\php\php.exe' -l helpers/live_notifications.php
& 'C:\xampp\php\php.exe' -l sidebar.php
& 'C:\xampp\php\php.exe' -l tasks/support-workflow/check.php
node --check .work/support-workflow/inline.js
git diff --check -- system_support.php helpers/system_support.php system_support_file.php helpers/live_notifications.php sidebar.php
git diff --stat -- system_support.php helpers/system_support.php system_support_file.php helpers/live_notifications.php sidebar.php
```

Group 1: lifecycle/access/conflicts/setup (SC01,SC05,SC10). Group 2: save/recovery/conversion/activity/drafts (SC02,SC04,SC06,SC08). Group 3: lists/notifications/UI source (SC03,SC04,SC06,SC07,SC09). Syntax/diff/package checks cover SC11. Fixture storage/session directories must be created safely by T01/T09 before use; no assumption that the path already exists. Production/device/HTTP checks remain Not verified. Do not mark this task complete with a required failed/unrun assertion.

## T10 - Build the latest-task-only delivery

- [x] **T10 complete.** Dependency: T09. Scope: M for generated documentation/package; source runtime/SQL files are copied, not further edited.
- **Files/output:** Desktop `PATCH_V2_<next>_System_Support_Workflow/` and matching forward-slash ZIP; generated README/MANIFEST; spec/plan execution-status references and this checklist.
- **Acceptance:** Hosting ZIP contains exactly the five changed PHP files, the two manual SQL files, README and MANIFEST. Omit dev runner/scratch/backups/specs and unrelated patches. README in Filipino lists root/helpers/migrations destinations, "Kailangan muna" with honest baseline limits, backup/hash-stop steps, fresh-create versus upgrade/setup verification, no automatic SQL import, rollback retaining additive schema/history, sentinel/View Source/Last Modified/hard refresh and known checks/limits. No external asset changed, so no ?v bump is claimed.
- **Verify:** Read ZIP entries and compare content hashes against source/manifest; no backslashes, missing files or unexpected payload. Confirm sentinel/version and explicit manual live acceptance steps. Preserve older packages; no upload, commit or delete.

## T11 - Save final continuity and hand off

- [x] **T11 complete.** Dependency: T10. Scope: M (five documentation files).
- **Files:** vault `NEXT.md`, `plans/system-support-calendar-spec.md`, `00_INDEX.md`; root `CAPABILITY-MAP-system-support.md`; this checklist.
- **Acceptance:** Record actual author/date/version, exact changed files/package/dependencies/checks and remaining limitations. Distinguish locally implemented/packaged from owner-reported/verified live; mark this module's local outcome accurately and leave later module specs pending. Register exact changed note scopes, perform genuine session extraction/hash/coverage checks, refresh/export Graphify or report pending layers.
- **Verify:** Read compact saved status/results, no stale approval gate and no unsupported live claim. Final handoff <=10 lines with Fixed/file references, found-and-fixed, left-alone reasons, Not verified and exact ZIP contents/destination. No new approval request to finish authorized local packaging/continuity.

## Final approval gate

Tasks approval/GO PATCH authorizes T01-T11 for `support-workflow` only, including the already-approved additive SQL preparation and isolated fixture verification. It does not authorize app/live SQL execution, deployment, commit, access membership changes or implementation of the later calendar/progress/intake modules. After this approval, finish the authorized local implementation/checks/package/handoff without repeated permission requests; request environment escalation only if an actual filesystem/network restriction requires it.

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
