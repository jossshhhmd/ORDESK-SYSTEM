# Final combined Tasks: Support Calendar and workflow fixes

Author/date: Codex, 9 November 2026.
Specs: all four approved. Integrated Plan: tasks/support-calendar/plan.md, approved by John on 9 November 2026 ("approve na din bro").
Tasks/GO PATCH: APPROVED by John on 9 November 2026. Implementation: LOCAL VERIFIED / DESKTOP PACKAGED, NOT DEPLOYED. Acceptance items record local evidence; live/device limits remain explicit.

## Execution contract

One approval of this combined checklist/GO PATCH authorizes main-agent implementation through local verification, latest-task-only packaging and handoff without repeated per-task approvals. Preserve existing workflow approvals and the component T01-T11; this is the authoritative delivery checklist. Do not ship workflow alone or interpret Plan approval as GO PATCH.

Follow the approved Plan's exact twelve-runtime/SQL-file footprint, four calendar tables, three preference fields plus workflow delta, explicit verified owner setup and one-current-allocation-per-ticket design. No new dependencies, permission-membership changes, historical remap, application/live SQL import, browser/UI/HTTP/device tests, deployment, commit or file/folder deletion. Prepare SQL for manual owner setup only; any fixture DB must be explicitly isolated and disposable. Actual owner ID remains a manual verified setup dependency, never guessed.

Read each exact source before editing, back it up, preserve CRLF and use targeted changes. Reuse verified evidence while unchanged. Internal source checkpoints below are self-checks, not new human gates. Only a concrete scope-changing blocker requires another decision.

## T01 - Baseline, backups and fixture safety

Dependencies: none. Files: .work/support_calendar_20261109/ and _codex_backups/<reserved-patch>_<date>/; inspect the Plan's runtime footprint without editing it yet.

- [x] Read current NEXT/version/live evidence, inspect the exact scoped working-tree baseline and callers; record existing unrelated changes without touching them.
- [x] Reserve the next available application version only at implementation; save before hashes and backups for every existing runtime file before its first edit.
- [x] Scaffold tasks/support-calendar/check.php with a hard refusal of configured application/live/unknown DBs and real storage/accounts; assign each assertion to exactly one of three groups.

Verification: baseline/hash/fixture-target source review; no scenario run yet. Incorporates workflow T01.

## T02 - Manual schema and read-only readiness

Dependencies: T01. Files: helpers/system_support.php; migrations/system_support_workflow_create.sql, system_support_workflow_upgrade.sql, system_support_calendar_create.sql (new).

- [x] Prepare fresh/upgrade SQL with the approved seven request/history/rating/preference columns in total, one workflow unique index, and four exact calendar tables/indexes. No SQL executed against application/live data.
- [x] Replace GET-side support DDL with allowlisted SHOW-based readiness/engine checks; retain ss_ensure_schema compatibility without nested setup/commits.
- [x] Document inspected partial/repeat setup and the manually filled verified active owner configuration; absent calendar setup does not disable ordinary unscheduled support.

Verification: compare SQL/readiness to Plan; reserve actual isolated setup assertions for groups 1/2. Incorporates workflow T02 setup.

## T03 - Shared durable command foundation

Dependencies: T02. Files: helpers/system_support.php; tasks/support-calendar/check.php.

- [x] One outer transaction, deterministic lock order, expected workflow versions, actor-scoped token/canonical payload hash and primary durable history receipt; lower helpers never independently commit.
- [x] Move daily ticket sequence allocation into the same transaction; duplicate lookup verifies actor/payload, and at most two confirmed pre-commit deadlock/timeout retries reuse operation identity.
- [x] Resolve uncertain commit by receipt before replay; reject token reuse with changed payload and never overwrite newer state or falsely report that nothing saved.

Verification: source trace all mutation callers/transaction ownership; locking/receipt assertions in groups 1/2. Incorporates workflow T03.

## T04 - Complete submit, reply and upload recovery

Dependencies: T03. Files: helpers/system_support.php; system_support.php; system_support_file.php.

- [x] Validate/stage uploads, commit parent/messages/attachment metadata/history/events coherently, compensate only the operation's own staged files and preserve token-scoped crash recovery limits.
- [x] Preserve bounded session drafts, safe return context and stable retry identity; reject terminal replies server-side, touch activity/version on accepted reply and keep first-view writes from reordering work.
- [x] Enforce parent request/feedback and internal-message attachment visibility/path containment; setup/query failure is unavailable rather than fabricated empty/success.

Verification: bounded submit/reply/file/redirect sweep and fixture assertions in groups 1/2. Incorporates workflow T02 attachment safety/T04; F01/F02/F05/F07.

### Checkpoint A - Shared write boundary

Source review: no independently committing helper, unguarded old POST action, ignored required history/event failure or unsafe upload retry. Keep recovery limitations explicit. Do not run a separate test matrix.

## T05 - Operator lifecycle and explicit Reopen

Dependencies: T04. Files: helpers/system_support.php; system_support.php.

- [x] Route combined operator update and retained legacy actions through the same version/token/transition guards without changing ADMIN/MIS membership or effective identity.
- [x] Implement approved RESOLVED confirm/reopen and CLOSED same-ticket Reopen with required reason/history; preserve historical resolve/close facts before clearing current timestamps.
- [x] Remove redundant resolution paths and repeated initial description; terminal commands/no-ops cannot create false activity or bypass permission/CSRF checks.

Verification: transition-table source comparison; lifecycle/conflicts in group 1. Incorporates workflow T05; F01/F03/F06.

## T06 - Independent rating and reviewed feedback conversion

Dependencies: T05. Files: helpers/system_support.php; system_support.php.

- [x] Satisfaction-only rating never changes ticket state; preserve LEGACY values, capture prior edited rating facts privately and treat SATISFACTION compatibility defaults correctly.
- [x] Admin-only conversion review allows completing short feedback without discarding original feedback/files; MIS conversion access remains unchanged.
- [x] Lock conversion source and atomically create/link one request with receipts/history/events and current creation time; repeated conversion returns the same outcome.

Verification: rating/conversion guards and transactional caller sweep; groups 1/2. Incorporates workflow T06; F06/F09.

## T07 - Reachable lists and useful active work

Dependencies: T06. Files: helpers/system_support.php; system_support.php.

- [x] Paginate All/My Requests and Feedback with matching totals, stable ordering, authorized filters and preserved return context, replacing silent hard caps.
- [x] Dashboard's compact active queue uses the shared pending definition; terminal work cannot hide older active requests and errors are not shown as zero.
- [x] Batch attachment/list data for displayed IDs; keep original private scope and targeted readable list/form states.

Verification: bounded list/query/cap sweep; group 3. Incorporates workflow T07; F08/F10. No new dashboard/report scope.

## T08 - Trustworthy support notifications

Dependencies: T07. Files: helpers/live_notifications.php; helpers/system_support.php; sidebar.php.

- [x] Stable support event identity recognizes legacy per-status read aliases without resetting reads or changing unrelated modules' notification keys/recipients.
- [x] Action-needed derives from current state/assignee/relevant later events separately from read; terminal/superseded actions clear while historical alerts remain readable.
- [x] Sidebar/bell/center reuse compatible pending semantics and explicit error handling, preserving existing horizon and private recipients.

Verification: notification key/action/read caller sweep; group 3. Incorporates workflow T08; F04.

### Checkpoint B - Workflow completeness

Confirm F01-F10 and all original workflow T01-T08 requirements are covered, with no historical data/status rewrite. T09-T11 verification/package/continuity remain deferred to the combined final tasks below.

## T09 - Owner calendar command service

Dependencies: T03, T08. Files: helpers/support_calendar.php (new); tasks/support-calendar/check.php.

- [x] Implement calendar readiness/effective owner, strict normalized dates, field bounds, entry version/token/hash/receipt and immutable private calendar history; no guessed owner or automatic delegate.
- [x] Lock singleton config then linked requests and affected entries in deterministic order; validate inclusive overlaps, explicit override reason, parent containment and concurrent unique allocation.
- [x] Implement draft/create/edit/publish/reschedule/cancel/link/unlink/move without silent child movement/deletion; required private history/notification and link/version updates commit together.

Verification: compare every calendar command to the Plan's permission/lock/receipt rules; groups 1/2. CAL01/03/04; INT03.

## T10 - Safe published calendar read and owner routes

Dependencies: T09. Files: support_calendar.php (new); helpers/support_calendar.php.

- [x] Guard GET/POST routes with login, effective owner where required, CSRF, strict allowlists and fresh version/overlap rechecks after server public preview.
- [x] Provide Month/Week/Today navigation, bounded inclusive visible-range queries and stable paginated day/history lists; drafts/private payload never enter ordinary-viewer responses.
- [x] Render deliberately safe published/cancelled entries and add private ticket links only after existing ticket-view permission; batch range/link projections without N+1 queries.

Verification: route/projection source audit; groups 1/3. CAL01/02/03/04.

## T11 - Truthful progress and evidence

Dependencies: T10. Files: helpers/support_calendar.php; support_calendar.php.

- [x] Map all eight linked ticket states consistently, show mixed counts for focus/multi-ticket work and ignore standalone manual stage when linked; Reopen is visible through live projection.
- [x] Owner-authored safe public update/blocker/next-step and correction events preserve immutable private audit while suppressing corrected sensitive public text from current public history.
- [x] LOCAL_PREPARED/OWNER_UPLOADED/LIVE_ACCEPTED facts stay separately attributed/timed, unknown when absent, independent of ticket closure, dates or later Reopen.

Verification: no second linked-ticket lifecycle or automatic release/completion inference; groups 2/3. PRO01-PRO04.

## T12 - Preferred-date intake and confirmed-date integration

Dependencies: T04, T10. Files: helpers/system_support.php; system_support.php; helpers/support_calendar.php.

- [x] Every authenticated role uses the same own-request intake; optional preferred dates/note are normalized/validated, retained on error and included in canonical receipt hashes, never an automatic booking.
- [x] Owner-only confirmation/rescheduling uses the existing authorized ticket context and calendar transaction; ordinary requester cannot forge owner, requester or confirmed fields.
- [x] My Requests/detail shows Requested versus Confirmed dates from current published links with private notes protected; old requests stay unchanged and missing calendar setup does not break ordinary requests.

Verification: intake/hash/confirmed-date query caller sweep; groups 1/2/3. INT01-INT04.

## T13 - Scoped calendar UI and shared navigation

Dependencies: T10-T12. Files: support_calendar.php; assets/support_calendar.css and assets/support_calendar.js (new); sidebar.php; system_support.php.

- [x] Actual ORDESK shell, compact folded filters, Month/Week/day list and owner editor/preview; readable mobile counts/list, stacked forms and no cramped desktop columns/routine horizontal scrolling.
- [x] English labels, keyboard/focus/selected states, 44px touch controls, safe progressive enhancement and dirty-discard/focus return; forms remain usable without JS and safe input survives failures.
- [x] All authenticated roles see Support Calendar/Request Support/My Requests as applicable, owner-only controls match server guards; scoped CSS, versioned asset callers and final patch sentinels.

Verification: source-only labels/handler/state/overflow/caller sweep; group 3 and syntax checks. CAL02; PRO03; INT01. No browser/device testing.

### Checkpoint C - Complete integrated scope

Read the full scoped diff and sweep first-party equivalent callers. Confirm public responses contain no private ticket fields/payload; no duplicate ticket lifecycle, preference queue, confirmed-date storage or broad notification system. List unrelated auth/schema/payments/deletes/large findings without editing them. Do not broaden to Audit Calendar or unrelated dashboards.

## T14 - Three final verification groups and syntax/diff

Dependencies: T01-T13. Files: tasks/support-calendar/check.php; exact changed runtime files; .work/support_calendar_20261109/ check evidence.

- [x] Run Plan groups 1 security/lifecycle/setup/conflicts, 2 durable commands/recovery, and 3 reads/notifications/UI source once each against isolated fixtures; real locking/transactions support concurrency claims. Prior mock review is not fix evidence.
- [x] PHP lint all seven runtime PHP files plus fixture runner; node --check calendar JS and extracted inline scripts when present; review diff/check/stat, CRLF and caller/sentinel versions.
- [x] Record pass/fail and limitations against SC01-SC11, CAL01-CAL05, PRO01-PRO05, INT01-INT05; fix actual failures and rerun only affected checks. Never label unavailable fixtures or untested live behavior as passed.

Verification: preserve bounded logs/results. Incorporates workflow T09. No fourth scenario group, browser/phone/HTTP tests or application/live data writes.

## T15 - Single scoped delivery package

Dependencies: T14 with required checks passing; unresolved blockers must be reported rather than hidden. Files: .work/support_calendar_20261109/ packaging evidence and Desktop PATCH_V2_xxx folder/ZIP.

- [x] Include exactly five existing PHP, two new PHP, CSS, JS and three SQL files listed in the Plan, plus Filipino README/MANIFEST; exclude fixtures/dev/docs and unrelated work.
- [x] Forward-slash ZIP paths, full changed files, before/after SHA256 and final version; README specifies exact destinations/baseline dependency, manual fresh/upgrade setup and verified owner configuration.
- [x] Verify package paths/content/hashes and document live View Source sentinel/?v=, Last Modified/hard refresh, manual DB prerequisites and later owner desktop/phone acceptance; preserve older deliveries.

Verification: package/hash assertions; no upload, deploy, commit, DB import or historical data changes. Incorporates workflow T10.

## T16 - Shared continuity and honest handoff

Dependencies: T15. Files: this checklist, vault task note/NEXT/INDEX, exact registered Graphify note scopes and .work/support_calendar_20261109/continuity-result.json.

- [x] Mark only actually completed combined tasks; reconcile original workflow component items against implementation evidence without discarding their requirements.
- [x] Record approved scope, exact changed files/version/package/dependencies, real checks/limits and local versus owner-reported/verified live status; extract exact changed notes with current hashes, refresh/export and report pending layers honestly.
- [x] Deliver at most ten lines: Fixed file:line / also fixed / left alone with reason / not verified, exact ZIP contents/location and manual next steps.

Verification: scoped continuity/package/status agreement. Incorporates workflow T11. Deployment/owner acceptance remain outside authorized local work.

## Final gate

This final combined checklist is ready for review. Tasks approval/GO PATCH authorizes T01-T16 as one complete local implementation through checks/package/handoff. Plan/spec approvals are already recorded; no runtime work has begun. No per-slice permission prompts unless scope materially changes or platform approval is required. Manual live SQL import, account-owner selection, upload/deploy and production acceptance remain owner actions.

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
