# Technical Plan: usable shared Support Calendar and banner repair

Author: Codex, 9 November 2026
Status: APPROVED by John on 9 November 2026 (approve bro). Spec and Plan approved; final Tasks/GO PATCH approval is next.
Source: SPEC-support-calendar-availability-font.md, including owner's clarified scheduling flow and TDD requirement.

## Goal and existing behavior
Restore a usable shared calendar: department users see John's published commitments across departments, select a day to request support, and see the eventual owner-confirmed allocation. Preserve tentative requests, private ticket access and owner-only publishing. Include shared banner font/header-clearance repairs.

Reuse V2.805 rather than build another scheduler. Existing sc_list_range/sc_public_entry/sc_confirmed/sc_apply_command and ss_command already implement publication, requested versus confirmed dates, linking and server validation. Current blockers/gaps: calendar markup is hidden on readiness failure; failed entry queries can resemble an empty schedule; preferred dates are folded in the request form; shared banner lacks a font family and desktop .sc clearance.

## Proposed footprint
| File | Planned change |
|---|---|
| helpers/support_calendar.php | Extend existing sc_readiness with an optional by-reference safe reason code, preserving its config-or-null return and existing callers. Differentiate missing table/columns, unsupported engine, missing/incorrect unique index, missing config, invalid/inactive/ineligible owner, blank label and metadata/query failure. No raw errors/account identifiers in reason messages. |
| support_calendar.php | Always render Month/Week navigation and date grid. Separate setup readiness, successful schedule load and legitimate empty results. Show truthful unavailable state; suppress fabricated zero counts/availability claims and dependent reads/actions. Show authorized operators a safe prerequisite diagnosis. Add clear selected-day Request schedule link carrying the date. Default to all departments, retaining explicit filters. |
| system_support.php | Calendar-origin request opens preferred-date section. Use strict real-date validation for query prefill without treating malformed input as a valid date. Preserve valid selected date and submitted range/note through the existing token/session-draft recovery; submitted/draft values take precedence over GET. Keep request identity and tentative/confirmed semantics. |
| assets/support_calendar.css | Scoped unavailable presentation and .sc fixed-banner clearance at existing desktop/mobile breakpoints; normal/collapsed sidebar behavior retained. |
| sidebar.php | Add established shared sans-serif stack to acting-as banner and explicit inheritance for its controls; preserve sizes/weights, live styling, CSRF forms and actions. |
| tasks/support-calendar/check.php | Extend existing CLI isolated fixtures with behavioral regressions and safe rendering/input checks for this correction; no production config/database includes. |

No planned JS edit: date selection/request navigation already uses server-rendered links. Inspect existing JS/callers but preserve the dirty-form guard. If implementation requires more runtime files, stop and amend scope first. No new endpoint, SQL migration, owner mutation, permission rule or dependency.

## Work order and dependency boundaries
1. **Baseline and backups.** Check git status and relevant versions/asset callers once. Compare five planned runtime files against V2.805 FINAL after-hashes; record any divergence before editing. Back up every changed existing file under _codex_backups/<patch>_<date>/. Do not reset unrelated changes. Confirm test DB targets remain explicitly isolated.
2. **TDD RED.** Add focused failing regressions to the existing three-group fixture runner before runtime edits. Verify failure is the reported behavior rather than missing infrastructure. Expand the fixture fingerprint to include affected renderer/input sources, and add phase/run isolation so RED databases cannot collide with GREEN. Keep strict fixture-name and selected-database guards; never drop/overwrite an existing DB. Preserve logs and assertion labels.
3. **Backend readiness.** Preserve sc_readiness return compatibility and all write-side callers. Optional safe reason output is diagnostic only, never an alternate authorization source. Catch metadata/query failures as unavailable. Check every caller with rg before changing the helper. Existing schema/index checks remain enforced.
4. **Frontend calendar state.** Reuse existing sc_window/date navigation and date-grid loop outside the readiness-only branch. Track load success separately from config readiness. Missing tables skip dependent queries; failed loading does not render a successful empty schedule. Ordinary viewers get a safe warning; existing effective support operators get prerequisite messages. No private content in diagnostics or public grid. Day action remains available to the ordinary request path only when workflow readiness allows that request; otherwise explain its unavailability.
5. **Request-to-confirmation path.** Selected day carries a valid preferred date to the existing request form; open that section and preserve input via existing draft flow. Prefer rendering recovered values server-side where needed rather than rely on JS restoration for visibility. Reuse ss_command date validation and requester identity. Request creates a pending private ticket, not a reservation. Owner publishes via the existing linked allocation; other departments see its safe public projection and requester sees confirmed dates.
6. **Shared visual repair and bounded sweep.** Apply shared banner font once, include controls without overwriting existing size/weight. Add calendar-only offset rules matching the real fixed banner/mobile header. Inspect Request schedule links, readiness callers, preferred-date recovery and shared banner descendants for small identical defects. List broader auth/schema/data/delete/payment issues without changing them. Do not retrofit unrelated pages.
7. **GREEN and regressions.** Run affected RED groups against corrected code, then remaining existing groups once. Rerun only affected groups when a changed implementation or failure justifies it. Validate syntax/diff and package hashes; no browser/HTTP/live claims.
8. **Package and handoff.** Version is tentatively V2.806; verify current checkpoint before assigning it. Require the verified V2.805 FINAL baseline and prior prerequisites. Desktop folder+ZIP contains exactly the five changed runtime files plus Filipino README.txt and MANIFEST.json; reduce footprint if any planned file needs no edit. Full files, forward-slash ZIP paths, before/after hashes, asset query bump at its caller and a View Source sentinel. Tests/docs are local development artifacts, not hosting uploads. No cumulative V2.805 SQL repackage.

## TDD groups and executable commands
The existing runner is CLI PHP/mysqli against a uniquely named local fixture database. It never loads config/database.php. Before running, confirm local MariaDB is available and the runner's isolation guards are intact. Do not start services or change credentials silently.

```powershell
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=1
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=2
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=3
```

Use the same focused group command for RED and GREEN; record revision/database identity and results. RED/GREEN repeats are necessary TDD cycles within these three groups, not an extra scenario matrix.

1. **Readiness/visibility and privacy.** Missing owner/schema/index/query failure yields truthful unavailability; valid empty calendar differs from failure. Real published allocations from two departments appear by default to an ordinary user, explicit filter works, drafts/private data stay protected, and nonowners cannot publish. Assert real rendered calendar state with a constrained test renderer that isolates view markup from application bootstrap/DB startup; do not require the production page against application config or add a runtime test bypass. Keep existing lifecycle/access regression assertions.
2. **Date request and owner confirmation.** Use real helpers in isolated fixtures: selected date prefill and recovered input; invalid/impossible/reversed/past dates rejected under existing Manila rules; user request remains tentative with no public allocation; correct owner links/publishes; safe public view and requester's confirmed dates reflect it. Preserve existing retry/transaction/conflict regressions.
3. **Projection/source/package checks.** Keep existing filtering/history/pagination/privacy regressions. Add DOM-free source assertions for consistent shared font and relevant clearance selectors, selected-day action and opened preference fields; label these static checks. Syntax/diff/asset/sentinel/hash/ZIP checks supplement behavior tests, not replace them.

Applicable syntax/diff commands:
```powershell
& 'C:\xampp\php\php.exe' -l helpers/support_calendar.php
& 'C:\xampp\php\php.exe' -l support_calendar.php
& 'C:\xampp\php\php.exe' -l system_support.php
& 'C:\xampp\php\php.exe' -l sidebar.php
& 'C:\xampp\php\php.exe' -l tasks/support-calendar/check.php
git diff --check -- helpers/support_calendar.php support_calendar.php system_support.php sidebar.php assets/support_calendar.css tasks/support-calendar/check.php
git diff --stat -- helpers/support_calendar.php support_calendar.php system_support.php sidebar.php assets/support_calendar.css tasks/support-calendar/check.php
```
If inline JS is changed, extract only those changed script blocks and run node --check on the extracted files. No external browser testing under current project rules. TDD cannot prove actual visual appearance, hosting metadata permissions or live setup.

## Live setup and completion boundary
The screenshot proves the live page returned unavailable; it does not prove the specific missing prerequisite. An empty grid cannot repair missing live config/tables.

Provide in README a read-only hosting checklist using SHOW TABLE STATUS, SHOW COLUMNS, SHOW INDEX and a config-presence check scoped to the four calendar tables. Show operator diagnostics safely. Verify the designated existing owner account privately only if config exists and John authorizes that check. Reuse V2.805 manual setup guidance for any missing prerequisite; do not execute INSERT/ALTER/CREATE, infer an account ID from the screenshot or declare owner setup complete.

Local patch completion requires RED/GREEN evidence, relevant regressions/syntax/diff/package checks and honest limits. Live working acceptance remains pending until actual hosting evidence identifies/resolves the blocker and John verifies requests/confirmed allocations. This Plan authorizes no automatic deployment or DB repair. If required hosting evidence is unavailable, hand off the locally verified package as such and explicitly retain the live blocker.

## Risks and approval
- Shared sidebar font affects every acting-as banner; keep the change selector-scoped and preserve controls/mobile behavior.
- Rendering unavailable dates can imply availability unless warning and failed-load state are explicit; never equate missing data with free days.
- Preferred-date recovery must not mix users/tokens or override a user's submitted range with GET defaults.
- Existing accounts/real owner configuration and uploaded V2.805 baseline remain unverified on hosting.

Approve this technical Plan, then create the final Tasks checklist and seek Tasks/GO PATCH approval before implementation. No runtime tests or runtime edits were performed to write this Plan.

## Plan approval recorded - 9 November 2026
John approved this technical Plan. Canonical final checklist: tasks/support-calendar-availability-font/todo.md, awaiting Tasks/GO PATCH approval. Historical Plan-review wording above does not override this status. No runtime implementation, test execution, SQL/owner change, packaging or deployment occurred in this approval-recording turn.

## V2.806 Support Calendar correction delivered - 9 November 2026, Codex
John approved the revised spec, technical Plan and final Tasks/GO PATCH (approve jarvvis). Main implemented and Desktop packaged PATCH_V2_806_Support_Calendar_Fix, LOCAL VERIFIED / NOT DEPLOYED. Canonical scope: SPEC-support-calendar-availability-font.md; tasks/support-calendar-availability-font/plan.md and todo.md.
Five runtime files only: support_calendar.php, helpers/support_calendar.php, system_support.php, sidebar.php, assets/support_calendar.css. Actual Month/Week date grid survives unavailable setup; truthful failed-load versus empty state; selected-day Request schedule with open, strictly validated/recovered preferred dates; existing cross-department public commitments and owner-confirmed allocation/private-ticket guards retained; safe operator-only readiness reasons, shared sans-serif banner and scoped heading/sidebar clearance. No new JS/dependency/schema/permission/owner/data changes.
TDD RED reproduced missing grid, collapsed selected-date controls and failed load appearing empty before runtime edits. GREEN: 114 isolated MariaDB assertions (36/39/39), real helpers and rendered PHP fragments; groups 1-2 revision fc487353, group 3 c3c22722 after CSS line-ending normalization. Test harness extraction/date issues were corrected before GREEN. PHP lint (4 runtime + runner), 4 inline JS syntax checks, scoped diff review, original PHP CRLF/CSS LF and package bytes/hashes/7 forward-slash ZIP entries PASS. Backup _codex_backups/V2_806_Support_Calendar_Fix_20261109/; evidence .work/support_calendar_fix_20261109/verification.json and patch.diff.
Desktop folder+ZIP contains 5 runtime files plus Filipino README.txt/MANIFEST.json. Requires V2.805 FINAL exact before hashes and existing workflow/calendar prerequisites; all five local runtime baselines matched V2.805 FINAL. No new SQL; read-only hosting prerequisite checklist supplied. No deployment/commit, application/live DB reads/writes, browser/HTTP/phone tests, real owner selection or hosting baseline/functional acceptance. Exact live missing prerequisite remains UNKNOWN; visible date grid does not repair absent hosting schema/config or prove availability. Next owner checks baseline, uploads manually and reports safe operator setup reason/read-only evidence to resolve live blocker; then verifies actual request/publication flow. V2.803 remains last explicit working-live acceptance; newer screenshot is issue evidence, not acceptance. Graphify actual freshness/export result: .work/support_calendar_fix_20261109/continuity-result.json; never infer freshness from this note.
