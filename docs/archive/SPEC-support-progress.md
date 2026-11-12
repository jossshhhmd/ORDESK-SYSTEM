# Spec: Shared support progress

Module: `support-progress` | Author/date: Codex, 8 November 2026  
Status: APPROVED by John on 9 November 2026 ("approve ko na bro")  
Depends on: `support-workflow`, `support-calendar`.

## Objective and assumptions

Let users and the CEO see where published work stands without opening other people's private tickets. Show truthful work stages, latest deliberate public update, blocker and next step. Progress is a projection of linked work, not a second ticket lifecycle or a guessed percentage.

Owner-only public update editing follows the calendar owner rule. All authenticated users view published summaries. Dates, packaging and owner upload statements do not prove live acceptance. Existing Accounting/Billing/Audit progress is not automatically filled from conversation.

## Behavior and boundaries between work types

| Stored linked-ticket status | Public work label |
|---|---|
| NEEDS_REVIEW | Under Review |
| PLANNED | Planned |
| IN_PROGRESS | In Progress |
| WAITING_FOR_USER | Waiting for Requester |
| DEFERRED | Deferred |
| RESOLVED | For Checking |
| CLOSED | Completed support workflow |
| REJECTED | Rejected / removed from accepted work |

- Publish only deliberately selected work/public summaries. A later linked-ticket state change updates its safe stage without exposing private history/text; CLOSED means support workflow completed, not automatically deployed/live accepted.
- A focus week displays published allocation and linked item counts/stages (for example 1 Completed, 2 In Progress). Do not claim its whole department is finished, infer a percentage or invent one aggregate phase that hides mixed work.
- Standalone owner work may have an explicit owner-maintained Planned/In Progress/For Checking/Completed stage because it has no ticket. Record who/when/reason. Once linked to a ticket, use its lifecycle projection rather than retaining a competing manual status.
- Public update is deliberate safe text, separately labeled from private internal notes. Show updated time, blocker and next step when supplied; never auto-publish internal notes/replies or attachment contents. Old updates remain in a safe public history; sensitive corrections preserve private audit history without leaving confidential text publicly visible.
- Release evidence is separate: Local patch prepared, Owner-reported uploaded, and Live accepted, each explicitly recorded by the owner with time and safe note. Unknown stays unknown. No build/file date/ticket status automatically changes these facts.
- Reopen of a linked CLOSED ticket moves its public work stage back to In Progress through the existing lifecycle. It does not falsely revoke or invent historical upload/acceptance evidence; current unresolved issue is visible beside that history.
- Use existing support event/receipt behavior and approved calendar publication revisions. No new duplicate notification queue, status table for linked tickets, progress dashboard/report deck or percentage calculation.

## Tech stack, project structure and code style

Existing PHP/MySQLi/session/CSRF and actual ORDESK shell; no dependency. Projection/update ownership belongs to the calendar/support helper footprint finalized in the integrated Plan. Private ticket reads continue using existing ownership/operator helpers. Example style: `echo ss_h($publicProgress['label']);` where the array is produced by an allowlisted projection, not a raw request fetch.

Canonical source: this spec plus approved workflow spec and draft calendar/intake specs. Later plan lists exact source/fixture files and commands; no new runtime path is asserted to exist now.

## Commands and testing strategy

```powershell
& 'C:\xampp\php\php.exe' -l helpers/system_support.php
& 'C:\xampp\php\php.exe' -l system_support.php
node --check .work/support-workflow/inline.js
```

Expand this list to actual planned new files before coding. Fold checks into the single combined three-group verification: access/owner edits, durable update/reopen behavior, then safe projection/labels/evidence/notifications. Mock SQL alone is not DB atomicity proof; no browser/device automation, deployment or app/live-data tests.

## Boundaries

- Always: distinguish allocation, ticket stage and release evidence; preserve safe history/ownership/version checks; escape all updates; explicit publication; local/live truthfulness.
- Plan/review first: exact progress storage for standalone items, public/private correction handling and evidence fields within the calendar schema.
- Never: automatic percentages/deployment/completion, public private notes/messages/files, independent ticket lifecycle, status remap/backfill or new analytics/reporting scope.

## Success criteria and approval

- PRO01: all eight linked statuses map consistently; reopening returns the public stage to active work.
- PRO02: focus-week mixed counts are truthful; standalone stages are explicit and do not compete once linked.
- PRO03: public updates/evidence require the effective owner and cannot leak private details; direct requests enforce the same rule.
- PRO04: prepared/uploaded/live-accepted facts stay distinct, explicitly attributed and unknown when not established.
- PRO05: combined fixture/source/syntax verification passes; actual mobile/desktop/live acceptance remains explicit.

Review with the calendar/intake specs before integrated Plan/Tasks. No runtime implementation, public updates or deployment occurred.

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
