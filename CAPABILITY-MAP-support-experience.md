# Capability map: Support Calendar, date requests and Gantt

Author: Codex. Date: 9 November 2026. Status: APPROVED by John on 9 November 2026 ("approve ko jarvis"). All three supplementary module specs APPROVED by John ("approve bro"); tasks/support-experience/plan.md APPROVED by John ("approve bro"); tasks/support-experience/todo.md APPROVED; V2.807 local delivery complete, live acceptance pending.
Extends CAPABILITY-MAP-system-support.md; existing module ids and approved security boundaries are retained. Does not reopen or supersede the V2.805/V2.806 delivery record.

## Assumptions for review
- "Lahat ng UI/UX" means the System Support journey shown: calendar, request form, project progress and connected support navigation; unrelated ORDESK modules are excluded.
- Clicking a calendar date should immediately reveal an accessible selected-day panel with a prominent Request support action and that exact date. Creating a request opens the existing form, with preferred start/end visible and prefilled; returning preserves calendar context.
- Preferred dates remain tentative until the existing calendar owner confirms them. Unavailable schedules must never imply free time.
- Project tracker means published department/project work, using existing focus/work allocations and linked-ticket progress. Private ticket contents remain restricted.
- Reuse existing Tailwind 4.3.4, daisyUI 5.7.50 and Alpine 3.17.5 tooling; the production asset entry and scoped build remain subject to the later Plan. No project-wide framework migration.

| Module id | Responsibility | Depends on |
|---|---|---|
| support-calendar | Framework-based responsive calendar, readable header below acting-user banner, clear Month/Week controls and selected-day panel; distinguish unavailable, empty and loading/error states | Existing support-workflow and calendar readiness/publication guards |
| support-intake | Exact selected-date handoff to existing request form; visible preferred dates, error recovery, back navigation and successful ticket confirmation without unexpected return | support-calendar; existing support-workflow |
| support-progress | Gantt view of existing published focus/work allocations: date ranges, named stages, blockers, next step and evidence of completion; readable mobile/list alternative | Existing support-calendar public projection and support-workflow progress |

Build order: support-calendar -> support-intake -> support-progress. Each module proceeds through Spec -> Plan -> Tasks -> implementation after its applicable approval gates. One integrated delivery can be agreed in the Plan.

## Verified current evidence
- support_calendar.php calendar cells link back to sc_url with a day parameter; they select a day using full-page navigation rather than directly opening the request form. This can explain the reported return/jump; the live behavior has not been reproduced.
- The page already links Request Support to system_support.php?mode=new&preferred_date=<selected day>. system_support.php permits new mode for ordinary users and validates the preferred date. Root cause of any later redirect remains unconfirmed.
- Missing readiness/configuration and load failures deliberately produce Schedule unavailable. UI changes alone cannot restore missing setup. Diagnose using safe operator-only reasons; no guessed owner IDs or blind SQL imports.
- tools/calendar-kpi-ui/package.json contains the existing framework tooling; this does not establish that Support currently loads its compiled components.
- Current shared checkpoint records V2.806 as local/package verified, not deployed; hosting prerequisites and browser/phone acceptance remain unknown.

## Proposed Gantt behavior for the module spec
- Show department focus/project grouping with work rows and a Today marker; color plus text identify actual existing stages.
- Bar click opens a safe public work summary; authorized ticket links retain existing server restrictions.
- Display explicit progress counts/stages from existing records. Do not invent completion percentages from elapsed time or equate local preparation/upload with live acceptance.
- Start with a read-only timeline; retain existing owner editor for schedule changes. Dependency arrows require actual dependency data and are deferred unless separately specified.
- Candidate: Frappe Gantt, pending scoped compatibility/accessibility, licensing and pinned-version review in the Plan. No dependency installed by this document.

## Boundaries and verification proposal
No runtime edits, schema/data/owner/permission changes, package, deployment or commit at this stage. Existing uncommitted work is preserved. Framework preference is recorded for this Support scope; applying it to other modules requires their own authorized scope.
Later verification remains at most three groups: selected-date/navigation/recovery; truthful setup and privacy/effective identity; Gantt projection/responsive fallback. Preserve existing TDD requirement for behavior changes, PHP/JS syntax checks and exact-file delivery. No browser testing without John's explicit instruction.

## Sources and pending decisions
- Existing project: support_calendar.php, system_support.php, CAPABILITY-MAP-system-support.md, SPEC-support-calendar-availability-font.md, tools/calendar-kpi-ui/package.json.
- https://daisyui.com/docs/install/ - official Tailwind component integration.
- https://docs.frappe.io/gantt/introduction - official timeline library overview; recommendation only.
- Module boundaries, build order and selected-day-panel assumption approved. Drafts: SPEC-support-calendar-experience.md, SPEC-support-intake-experience.md, SPEC-support-progress-gantt.md. Review these three supplementary specs before technical planning; existing approved base specs/delivery history remain intact.
- Graphify query was attempted; initial execution policy failure followed by process-scoped retry. Freshness is not assumed; exact current query/export outcome remains pending.

## V2.807 Support experience delivered locally - 9 November 2026, Codex
John approved map, three supplementary specs, technical Plan and final Tasks/GO PATCH (go patch jarvis). Main completed local implementation, required checks and Desktop PATCH_V2_807_Support_Experience folder/ZIP, NOT DEPLOYED. Canonical tasks/support-experience/plan.md and todo.md. Nine runtime/license files: support_calendar.php, system_support.php, helpers/system_support.php, helpers/support_calendar.php, assets/support_calendar.css, assets/support_calendar.js, assets/support_ui.css, assets/support_gantt.min.js, assets/support_gantt_LICENSE.txt; plus README/MANIFEST in 11-entry forward-slash ZIP. Requires verified V2.806 before hashes, existing workflow/calendar schema/config and existing Alpine 3.17.5 asset. No new SQL/schema/data/owner/permission changes or deployment/commit.
Framework Support UI/day panel, exact tentative start/end date handoff, allowlisted local return context and server-restored input/token on failure; success goes to existing authorized ticket receipt. Read-only public Gantt with 25-row filtered SQL pagination, actual stage counts, safe parent context, explicit cancellation, accessible list and escaped chart labels. Owner confirmation/publication/privacy guards preserved. Tailwind/daisyUI existing tooling reused; pinned Frappe Gantt 1.2.2 MIT integrity/source/options/license verified and locally hosted. Dedicated Support build uses explicit-candidate compiler API after CLI stalled; Audit/sidebar/Alpine fingerprints unchanged. Gantt UTF-8 punctuation regression caught and fixed by actual rendered-template assertion.
Evidence: three genuine RED failures before runtime edits; GREEN 147 isolated MariaDB assertions (41/46/60), five PHP + three JS + one inline syntax checks, chart adapter assertions and 185 parsed scoped CSS selectors, reproducible assets, original line endings, bounded task diff/security sweep and ZIP paths/bytes/hashes PASS. Groups 1-2 revision ccb9349c; affected group 3 revision 548099ba after final Gantt render/encoding tests. Evidence .work/support_experience_20261109/verification.json, green-1/2/3.json, patch.diff, baseline.json, package-result.json. Baseline backups _codex_backups/V2_807_Support_Experience_20261109/. ZIP SHA256 81d27da695a3a94a773e981f15729ef700ea1d70c59492ea6a3864b5e1262bf9.
Not verified: browser/UI/desktop/phone geometry and interaction, HTTP multipart transport, real hosting baseline/schema/config/owner/performance and actual live request/publication acceptance. Exact hosting unavailable/redirect cause remains UNKNOWN; no application/live DB reads/writes or deployment. Existing unrelated access-helper runtime DDL and old worktree deletions left outside scope. Owner compares before hashes/prior dependencies, manually uploads, checks source sentinel/cache versions/Last Modified/hard refresh and performs device/live acceptance. V2.803 remains last explicitly accepted working live evidence; newer local packages/screenshots do not establish live acceptance. Actual Graphify result is .work/support_experience_20261109/continuity-result.json; do not infer freshness from this note.
