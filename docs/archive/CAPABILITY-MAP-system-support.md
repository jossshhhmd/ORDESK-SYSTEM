# Capability map: ORDESK Support & Patch Calendar

Author: Codex. Date: 8 November 2026. Revised scope approved by John on 8 November 2026 ("approve na bro").

John accepted the original calendar/progress/intake direction, then requested review and cleanup of the whole existing System Support flow before implementation. Review evidence: `REVIEW-system-support.md`. This revision adds a shared workflow prerequisite; the original module ids are retained.

| Module id | Responsibility | Depends on |
|---|---|---|
| support-workflow | Repair existing ticket lifecycle, save/retry, resolution, queue/history and notification issues; simplify redundant entry/actions without losing existing data | Existing accounts, tickets, attachments, read records |
| support-calendar | Shared approved support schedule: department focus, date range, owner, safe public summary and linked tickets; Month/Week and mobile day/list presentation | support-workflow |
| support-progress | Shared progress projection from linked work plus explicit public updates/blockers; preserve private ticket detail boundaries; no independent conflicting ticket lifecycle | support-workflow, support-calendar |
| support-intake | Extend the existing request intake with preferred support dates; operator review confirms/reschedules/defers; no duplicate calendar request system | support-workflow, support-calendar |

Build order: support-workflow -> support-calendar -> support-progress -> support-intake.

## Delivery clarification - John, 8 November 2026

John explicitly requested the calendar plus all needed support fixes together, not a workflow-only patch. Deliver one integrated local patch/package containing all four module scopes. Approved workflow spec/plan remain valid; its unchecked task list is retained as a cleanup component and must be incorporated, not silently executed/shipped alone. Calendar/progress/intake specs are now drafted for joint review; integrated technical Plan and final combined Tasks follow after that review. No new capability-map approval is needed for these already-mapped modules.

Current review files: `SPEC-support-calendar.md`, `SPEC-support-progress.md`, `SPEC-support-intake.md`. They propose John as sole effective calendar editor, whole-day Month/Week allocations, explicit public progress/evidence and the same request form with tentative preferences. Additional calendar schema/source footprint is not covered by the earlier workflow-only SQL approval; integrate it transparently in the later Plan.

## Approved product direction; details subject to module specs

- Everyone authenticated can view the approved calendar under System Support. This does not grant everyone access to each other's full support tickets.
- Users submit their own requests and preferred dates; John controls his confirmed schedule. Existing ADMIN/MIS operator capability is preserved. Exact schedule-owner/editor delegation is an open specification question; do not silently grant all MIS users authority to change John's personal schedule.
- John can publish a whole-week department focus (for example Audit next week) and direct work items without requiring a fake requester account. A focus block is an allocation of support time, not automatic completion of every ticket in the department.
- Show progress as truthful workflow stages and latest update/blocker first; no invented percentage. Patch prepared, uploaded, and live accepted remain distinct facts. No automatic deployment or completion inferred from dates.
- Publish a deliberately safe title/department/owner/schedule/progress summary; private messages, internal notes and attachments remain restricted. Sensitive work must have a safe summary before publication, and unauthorized viewers must not receive private fields through JSON or direct URLs.
- Preserve existing feedback and ratings, but make one canonical work-request path and one resolution/reopen path. Historical records stay intact; no silent status/data remap.
- Include F01-F10 from the review, plus scoped desktop/mobile/accessibility cleanup. Exact migrations, endpoints, runtime files, and technical task order belong to the approved spec/plan stages.

## Open decisions for Specify

1. Who besides John may confirm or edit John's schedule? Existing support operator access alone does not answer this personal scheduling rule.
2. CLOSED-ticket complaint policy resolved by John on 8 November 2026: explicit same-ticket Reopen with a required reason and history. RESOLVED retains requester confirmation/reopen.
3. Progress granularity for a focus week spanning multiple tickets, and explicit definition of locally done versus live accepted.

Defaults for specification: John controls his schedule; progress uses stages/latest update rather than percentage; request date is tentative until confirmed. No runtime implementation yet. John selected same-ticket Reopen and approved the workflow spec/plan. Current gate is joint review of the three added module specs for the combined delivery; retain earlier approvals and do not request them again.

## Gates and limits

`SPEC-support-workflow.md` and `tasks/support-workflow/plan.md` are approved. Its unchecked checklist is retained for integration. `SPEC-support-calendar.md`, `SPEC-support-progress.md` and `SPEC-support-intake.md` are draft specs for the remaining already-approved scope; review them together, then create one integrated Plan and final Tasks/GO PATCH gate for the full patch. No runtime implementation or application schema/data/access changes have been executed.

Current application/live state remains the vault checkpoint's V2.804 local package, owner-reported recovery SQL import success, and V2.803 last explicit working-live acceptance; V2.804 upload and functional acceptance remain unknown. This documentation does not create a new application patch/version/package.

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
