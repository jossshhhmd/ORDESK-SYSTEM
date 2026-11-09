# Spec: Shared Support & Patch Calendar

Module: `support-calendar` | Author/date: Codex, 8 November 2026  
Status: APPROVED by John on 9 November 2026 ("approve ko na bro")  
Depends on: approved `support-workflow` specification and plan. No runtime implementation yet.

## Objective

Let every authenticated ORDESK user see John's deliberately published support allocation: for example Audit for the coming week, upcoming Accounting/Billing work, and safe work summaries. John controls confirmed dates; users request support through the existing ticket path. A focus allocation is not proof a ticket is completed or a patch is deployed.

John explicitly requested calendar + progress + intake + required support fixes in one delivery. Stable module ids/dependency direction remain; approved cleanup decisions are retained. This module's additional requirements are not silently treated as previously approved implementation details.

## Assumptions and ownership

- One explicitly designated existing active support-operator account is the primary calendar owner (John). Setup verifies the chosen account; never infer identity by name/email, hardcode a guessed ID or grant all MIS staff edit access. Missing configuration shows setup unavailable, not an empty/free calendar.
- That effective account alone confirms/publishes/edits its calendar in this first version. Other users, including other operators, view published entries and submit requests. Additional delegates remain outside this first version unless John requests them.
- Dates are whole-day ranges in Asia/Manila. No hourly booking, recurring rules, automated availability/capacity promise or external calendar synchronization.
- Existing Audit Calendar is unchanged. Accounting/Billing/Audit work is not automatically imported from chat or inferred as completed; John enters/publishes accurate information.

## User-facing flow and UI

- Add **System Support -> Support Calendar** for all authenticated accounts, using the actual ORDESK shell. User Control does not become the calendar editor.
- Calendar opens at the current month, supports Month/Week, Today and previous/next navigation. Week is Monday-Sunday. Date selection opens a day/list of entries; mobile keeps compact readable month counts and a clear selected-day list, without packing long text into day cells.
- Owner sees Create Focus / Create Work Item and draft/published state. Everyone sees Request Support linking to the same support form, plus permitted safe calendar details. Department/owner/status filtering is compact and secondary filters are folded.
- **Focus block:** department, inclusive start/end dates, safe title and public allocation note; e.g. Audit, Monday-Friday. It can contain linked scheduled work; it does not close or change every department ticket.
- **Work item:** safe public title, department, inclusive dates, primary owner, optional focus parent and zero or more deliberately selected ticket links. Standalone owner work does not require a fake requester/ticket. Linked work uses the existing ticket lifecycle; public progress rules are in `SPEC-support-progress.md`.
- Before publication, preview exactly the allowlisted public fields. A private ticket subject/description must not be copied into the public title automatically. Ticket-detail links appear only to authorized viewers; others can read only the explicit public summary.
- Drafts are owner-only. Confirm/publish makes the approved allocation visible. Edits/reschedules and cancellation preserve who/when/reason history; a previously published cancellation remains recognizable. Do not erase history or silently overwrite a schedule.
- Validate start/end, department and safe required title server-side. Preferred requester dates never become confirmed automatically. An empty day means no published allocation, not guaranteed availability.
- Check overlapping confirmed allocations for the same owner on the server, including competing saves. An in-range work item matching its parent focus is intentional; other overlap requires the owner's explicit override and recorded reason. No hidden double-booking race or automatic displacement of other work.
- Dirty forms, validation/storage/conflict errors preserve safe input; show clear Save/Cancel, errors/focus and file/retry guidance. No calendar drag/drop is required.

## Data, privacy and provider boundary

Persist owner configuration, entries, publication/cancellation state, date ranges, safe public fields, parent/link relationships, revision and immutable schedule history through approved additive setup. Exact tables/columns/commands belong to the integrated technical plan; existing four-column workflow upgrade does not cover these new calendar prerequisites.

Only the owner may mutate schedule fields under login/CSRF/effective-identity/current-version checks. All authenticated viewers get only published allowlisted fields. No private message, attachment path, internal priority/note, requester contact data or full raw ticket array in markup/JSON/print or direct links. The shared calendar does not broaden ticket permissions.

This module owns allocations/publication/link permissions and provides date/item/public-summary context to `support-progress` and `support-intake`. It reuses the approved workflow mutation/receipt behavior for any linked ticket change. It must not write independent copies of ticket status. Scheduling alone does not imply accepted testing/deployment or modify Audit inventory/activities.

## Tech stack, structure and style

Existing session-based PHP/MySQLi, ORDESK access/CSRF/upload helpers and plain page UI; no new library. Reuse existing System Support source footprint; proposed calendar helper/page/assets and additive setup paths must be verified/named in the integrated Plan before edits. Canonical docs: this spec, `SPEC-support-progress.md`, `SPEC-support-intake.md`, existing workflow spec/plan/review and the capability map.

Follow existing `ss_` helper naming, prepared statements, explicit errors, escaped output and targeted CRLF-preserving edits. Example house style: `echo ss_h($entry['public_title']);` after an explicit public projection, never raw ticket output.

## Commands and testing strategy

No implementation files are created here. During the later combined patch, run full `php -l` commands for every changed PHP path and `node --check` for each changed/extracted JS file as listed in the integrated task list. Existing commands remain:

```powershell
& 'C:\xampp\php\php.exe' -l system_support.php
& 'C:\xampp\php\php.exe' -l helpers/system_support.php
node --check .work/support-workflow/inline.js
```

Do not invent an executable test path for an unplanned calendar implementation. Integrate calendar assertions into the combined three scenario groups (access/lifecycle/schedule conflicts; submission/recovery/preferred dates; projection/list/UI/notifications). Use disposable fixture data only. No automated browser/device test per project rules; owner desktop/mobile acceptance is distinct from source/fixture checks.

## Boundaries

- Always: approved cleanup F01-F10, role/CSRF/ownership/escaping, deliberate publication, conflict-safe schedule writes, preserved history, backup/lint/bounded diff, scoped delivery/vault/Graphify.
- Review in Plan before implementation: exact owner setup, additive schema, page/helper/asset contracts, overlap locking and combined package. No guessed identity/default delegates.
- Never: deploy/import app/live SQL/commit, expose private tickets, overwrite Audit Calendar, rewrite historical support records, auto-complete work by date, add unrelated reports/dependencies or claim empty slots guarantee availability.

## Success criteria

- CAL01: every authenticated role can navigate Month/Week/day list of published entries; drafts/private fields are inaccessible through direct requests too.
- CAL02: the designated effective owner can publish a whole-week department focus and individual/standalone linked work; other users cannot edit confirmed dates.
- CAL03: date/department/public-title validation, deliberate preview/publication, version conflicts, overlap override and reschedule/cancel history work server-side.
- CAL04: calendar summaries remain separate from private ticket detail and from Audit Calendar; safe links and projections do not grant extra access.
- CAL05: scope passes the combined three-group verification and syntax checks; desktop/mobile/live behavior is labeled unverified until owner acceptance.

## Approval

Proposed default for review: John is the sole calendar editor; designate his real existing account during verified setup. Approval of this spec approves that product rule, not an inferred user ID or SQL execution. Review this spec with the progress/intake specs, then prepare one integrated technical Plan and final delivery checklist. No runtime changes yet.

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
