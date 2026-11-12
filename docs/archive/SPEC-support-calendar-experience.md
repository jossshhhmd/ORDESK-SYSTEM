# Spec: Support Calendar framework UI and selected-day experience

Module: support-calendar. Author: Codex. Date: 9 November 2026.
Status: APPROVED by John on 9 November 2026 ("approve bro"). Technical Plan APPROVED; final tasks/support-experience/todo.md APPROVED; V2.807 local delivery complete, live acceptance pending.
Index: CAPABILITY-MAP-support-experience.md. Supplements SPEC-support-calendar.md and SPEC-support-calendar-availability-font.md; existing privacy, readiness, ownership and publication rules remain authoritative.

## Objective and scope
Make the existing Support Calendar understandable on desktop and phone, and make date selection visibly lead to a request action. Scope includes calendar, selected-day/public detail panels and connected Support navigation. Unrelated ORDESK pages are excluded.

## Frontend behavior and boundary contract
- Preserve the actual ORDESK shell, blue palette and sans-serif type. Header and first action must clear the acting-user banner and sidebar. Use existing Tailwind 4.3.4, daisyUI 5.7.50 and Alpine 3.17.5 tooling with scoped components, no global reset/theme or unrelated asset changes.
- Keep Month/Week, Previous/Next, Today and collapsed secondary filters. Selected date, displayed period and active filters must be unambiguous. This is a schedule, not a Monthly/Quarterly/Yearly analytics dashboard.
- Clicking a date updates its selection and immediately reveals the selected-day panel: date heading, published allocations and prominent Request support for this day. Desktop places it beside or directly above/below the grid within immediate reach; phone reveals it directly after selection. Avoid unexplained full-page jumps. Keyboard operation must offer the same result.
- With JavaScript unavailable, a real link reloads the selected day and targets the day panel below the fixed banner. Preserve period, view and validated filters. Selection cannot lose unsaved owner-editor changes without the existing discard guard.
- The request action passes one strictly validated YYYY-MM-DD date and allowlisted calendar return context to support-intake. ISO date semantics use Asia/Manila and cannot shift through UTC conversion. A historical date shows that new preferred dates cannot be in the past; offer today's request action explicitly rather than silently changing the chosen date.
- With support workflow available but schedule unavailable, users may still request tentative dates. If workflow setup is unavailable, explain that request submission is unavailable; offer a safe retry/calendar navigation, no dead form action.
- Distinguish published commitments, no published allocations, failed load and missing setup. No empty day is labeled Available. Show operator-only safe diagnostics through existing guards; ordinary users see a neutral message. No schema/config/owner writes or account guesses.
- Preserve existing owner-only preview/save/publication and private drafts. Public day/detail content uses existing allowlisted projection; owner data must never enter a shared client payload.
- Accessible heading order, visible focus, labeled navigation, selected-date announcement, text alongside colors and at least 44px primary touch controls. Seven-day month stays readable; phone can prioritize day numbers/counts plus selected-day list. Prevent page-wide horizontal overflow; a timeline's internal scroll is handled separately by support-progress.

## Structure, style and commands
Known boundaries: support_calendar.php (render/navigation), helpers/support_calendar.php (safe reads/readiness), assets/support_calendar.css and assets/support_calendar.js (presentation/interaction), sidebar.php (shared banner only when necessary). tools/calendar-kpi-ui currently builds audit_calendar_kpi_ui.css; do not repurpose that output. The Plan must name a dedicated Support build entry/output using existing tooling.
House style: `echo ss_h($day);` for escaped display; use sc_url for allowlisted calendar navigation and prepared queries for reads. Preserve source line endings and bounded targeted diffs.

```powershell
& 'C:\xampp\php\php.exe' -l support_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/support_calendar.php
node --check assets/support_calendar.js
```
Additional build/syntax commands must use the actual paths approved in the Plan, not the audit-only build as a substitute. No build or runtime test is run during specification.

## Testing and acceptance
Use shared group 1 (date navigation/intake) and group 2 (readiness/privacy) defined in SPEC-support-intake-experience.md; no separate matrix. Reproduce changed behavior RED before runtime edits, then GREEN and syntax/build checks. Static/render checks cannot prove visual acceptance; no browser testing unless John explicitly requests it.
- CAL01: selecting Nov 9 while today is Nov 9 opens/reveals that day's panel, with a matching dated action, without returning to an unrelated view.
- CAL02: month/week/filter context survives selection and intake return, including no-JS navigation; unsaved owner changes retain their guard.
- CAL03: unavailable, empty and historical-date states stay truthful; requester workflow availability is checked independently from calendar readiness.
- CAL04: keyboard/day-panel operation, source accessibility checks and scoped framework build pass; desktop/phone visuals remain owner acceptance until observed.

## Boundaries and open questions
Always retain effective identity, server guards, CSRF for mutations, escaped output and private/public separation. No new schema, permission membership, owner changes, booking automation, deployment or global redesign. Actual hosting setup failure and reported live redirect remain unknown; local source findings are not live root-cause proof.
No product question blocks this draft. Exact Support asset paths and final Gantt dependency decision belong to the later technical Plan. Approve this spec before planning.

## V2.807 Support experience delivered locally - 9 November 2026, Codex
John approved map, three supplementary specs, technical Plan and final Tasks/GO PATCH (go patch jarvis). Main completed local implementation, required checks and Desktop PATCH_V2_807_Support_Experience folder/ZIP, NOT DEPLOYED. Canonical tasks/support-experience/plan.md and todo.md. Nine runtime/license files: support_calendar.php, system_support.php, helpers/system_support.php, helpers/support_calendar.php, assets/support_calendar.css, assets/support_calendar.js, assets/support_ui.css, assets/support_gantt.min.js, assets/support_gantt_LICENSE.txt; plus README/MANIFEST in 11-entry forward-slash ZIP. Requires verified V2.806 before hashes, existing workflow/calendar schema/config and existing Alpine 3.17.5 asset. No new SQL/schema/data/owner/permission changes or deployment/commit.
Framework Support UI/day panel, exact tentative start/end date handoff, allowlisted local return context and server-restored input/token on failure; success goes to existing authorized ticket receipt. Read-only public Gantt with 25-row filtered SQL pagination, actual stage counts, safe parent context, explicit cancellation, accessible list and escaped chart labels. Owner confirmation/publication/privacy guards preserved. Tailwind/daisyUI existing tooling reused; pinned Frappe Gantt 1.2.2 MIT integrity/source/options/license verified and locally hosted. Dedicated Support build uses explicit-candidate compiler API after CLI stalled; Audit/sidebar/Alpine fingerprints unchanged. Gantt UTF-8 punctuation regression caught and fixed by actual rendered-template assertion.
Evidence: three genuine RED failures before runtime edits; GREEN 147 isolated MariaDB assertions (41/46/60), five PHP + three JS + one inline syntax checks, chart adapter assertions and 185 parsed scoped CSS selectors, reproducible assets, original line endings, bounded task diff/security sweep and ZIP paths/bytes/hashes PASS. Groups 1-2 revision ccb9349c; affected group 3 revision 548099ba after final Gantt render/encoding tests. Evidence .work/support_experience_20261109/verification.json, green-1/2/3.json, patch.diff, baseline.json, package-result.json. Baseline backups _codex_backups/V2_807_Support_Experience_20261109/. ZIP SHA256 81d27da695a3a94a773e981f15729ef700ea1d70c59492ea6a3864b5e1262bf9.
Not verified: browser/UI/desktop/phone geometry and interaction, HTTP multipart transport, real hosting baseline/schema/config/owner/performance and actual live request/publication acceptance. Exact hosting unavailable/redirect cause remains UNKNOWN; no application/live DB reads/writes or deployment. Existing unrelated access-helper runtime DDL and old worktree deletions left outside scope. Owner compares before hashes/prior dependencies, manually uploads, checks source sentinel/cache versions/Last Modified/hard refresh and performs device/live acceptance. V2.803 remains last explicitly accepted working live evidence; newer local packages/screenshots do not establish live acceptance. Actual Graphify result is .work/support_experience_20261109/continuity-result.json; do not infer freshness from this note.
