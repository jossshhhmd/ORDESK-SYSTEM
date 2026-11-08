# Spec: Branch Overview UI/UX polish

Status: APPROVED by John on 7 November 2026 ("approve go plan mo na bro"). Author: Codex.
Phase: Specify complete; technical Plan for review at tasks/calendar-branch-overview-ui-polish/plan.md. Implementation is not authorized.

## Objective
Polish the V2.795 Branch Overview so Audit users can scan branch identity, latest visit, inventory completion, reports and period history without crowded columns or ambiguous controls. The supplied 7 November screenshot and actual ORDESK source are the visual baseline.

## Assumptions for review
1. Scope is workspace=branches only, including its filters, existing cards, list, expanded history and pagination; the list in the screenshot is the priority.
2. Keep the existing ORDESK sidebar, logo, profile, blue navigation, acting-as strip, typography family and restrained blue/white palette.
3. Preserve all calculations, labels' underlying meaning, filters, search, 20-branch pagination, query state and one row per branch.
4. Retain native details/summary interaction; no dependency or new feature is required.

## Proposed experience
- Header: clear Branch Overview title, current scope and branch count; compact, aligned existing filters. Existing KPI cards use consistent spacing and clear selected/focus states. No additional cards, chart or export.
- Desktop list: retain Code, Branch / Company, Group, Latest visit, Team visits, Inventory and Reports. Header and rows share identical column sizing and horizontal padding. Branch identity gets the most width; dates and short counts remain intact. A normal desktop viewport must not require routine horizontal scrolling.
- Identity: bold branch code, semibold company and quieter area. Long names may wrap intentionally to two lines; the full company remains available in expanded details without a hover-only dependency.
- Density: approximately 14px main row text, secondary text at least 12px, consistent 72-88px rows for ordinary content; exceptional long names may increase height. Use restrained separators/borders and minimal shadows instead of a heavy shadow per row.
- Visits: replace ambiguous x5 presentation with a readable value such as '5 visits', preserving the count. Do not use amber solely because visits exceed one: multiple visits are not automatically a warning.
- Inventory: retain readable '3 of 4 quarters' or month equivalent and the existing progress bar. Completion remains understandable without color. Zero obligations must not appear as successful completion.
- Reports: align 'Initial 0/4' and 'Final 1/4' as two readable lines with distinct labels and values. Do not reinterpret submitted/closed status or introduce overdue labels.
- Disclosure: visible 'History' text with chevron and an identifiable expanded state. Keep the whole summary clickable, keyboard operable and visibly focused; no nested interactive button inside summary. Pointer target at least 44px high.
- Expanded history: clear boundary below its branch, period heading first, then visit dates and report statuses; retain source references and all existing data. Avoid visual competition between badges and primary information.
- Mobile/tablet: use labeled stacked fields/cards when desktop columns no longer fit; retain code/company first and all remaining fields. No clipped company/status text or page-wide horizontal overflow at 360px. Header, filters and pager wrap intentionally.
- States: preserve no-target, no-match, unavailable, not-visited and group-conflict messages. Selected KPI, hover, focus and expanded states must remain distinguishable without color alone. Honor reduced motion and target WCAG AA contrast.

## Tech stack and project structure
- PHP/MySQLi application; native HTML disclosures and existing vanilla JS.
- Existing Tailwind v4 prefixed utilities (tw:), scoped daisyUI and Alpine tooling; installed versions remain unchanged.
- audit_calendar.php: Branch Overview markup and asset reference.
- tools/calendar-kpi-ui/input.css: authored shared stylesheet; new selectors scoped to .bo so other Calendar panels remain stable.
- assets/audit_calendar_kpi_ui.css: compiled upload asset; never hand-edit generated CSS.
- tasks/calendar-branch-overview/render.test.php: existing isolated template checks.
- tasks/calendar-kpi-ui/: existing shared UI checks.
- helpers/audit_calendar.php and sidebar.php: reference only; backend calculations and shell are outside this polish.
- SPEC-calendar-branch-overview.md and tasks/calendar-branch-overview/plan.md: prior functional spec/plan; this draft adds visual requirements only.

## Commands (future authorized implementation)
Run from C:\xampp\htdocs\monitoring_system:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
npm.cmd --prefix tools/calendar-kpi-ui run build
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --stat -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
git diff --check -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
```
No development server or browser launch is required. Run node --check on any changed JS only if the later plan justifies JS changes. Preserve pre-existing uncommitted work.

## Code style
Preserve surrounding PHP markup, escape output and use targeted edits with each file's actual line endings. Existing source pattern:
```php
<strong class="tw:text-[15px] tw:text-[#183861]"><?php echo acal_h($b['code']); ?></strong>
```
Use existing helpers/classes rather than new abstraction. Keep Tailwind responsive variants after the prefix (tw:lg:grid). Do not introduce global CSS overrides.

## Testing strategy
At most three scenario groups, once after implementation:
1. Mixed desktop data: SW/Ocampos, long names, zero/multiple visits, partial/full obligations and report counts; verify source rendering, field preservation and unchanged calculations.
2. Empty/unavailable states plus existing filter/KPI/search/pagination contracts; confirm labels remain truthful and links preserve query state.
3. Responsive/accessibility source and compiled-style checks: layout breakpoints, full-name access, native keyboard disclosure, focus styling and reduced motion; shared UI regression checks.
These are local static/isolated checks, not proof of visual or assistive-technology behavior. Browser/phone testing is not authorized; desktop/mobile visual acceptance remains unverified until separately requested or owner-tested. No DB test is needed for this presentation scope.

## Boundaries
- Always: preserve escaping, server guards, data meaning, shell, state and native accessibility; inspect callers/shared CSS; back up every runtime file before patching; keep changes scoped and review the diff.
- Ask first: changes to scope, business labels/semantics, repeat-visit definition, roster, dependencies, schema, auth/permissions, data or payments.
- Never: implement before Spec -> Plan -> Tasks approvals and GO PATCH; commit, deploy, delete, edit vendor, or read private other-provider configuration.
- Future delivery: allocate patch number only at implementation; scoped Desktop ZIP with full changed files, forward-slash paths, Filipino README, dependency/before hashes, cache bump and sentinel. No application package for this spec-only task.
- Sweep: inspect the same Branch Overview alignment, spacing, focus, disclosure and overflow patterns; list larger/shared/auth/data findings without expanding scope.

## Success criteria
1. Each header aligns with its data; branch identity is prominent and dates/counts are readable without awkward wrapping.
2. Desktop uses available content width; mobile retains every field in a deliberate labeled layout without page overflow.
3. Counts and all existing query/filter/pagination behavior remain identical for identical input.
4. History is discoverable, keyboard accessible, and shows the same periods, dates and source/status information.
5. Existing ORDESK shell and unrelated Calendar/Records/Schedule/Dashboard styling remain stable.
6. Local checks pass; visual/live limits are explicitly reported.

## Known issues outside scope
V2.795 checkpoint records schedule-derived roster incompleteness and Repeat-visited meaning 2+ distinct dates across the entire selected scope. This polish must not silently resolve either business issue. Hosting version/hashes remain unverified; the screenshot alone does not establish deployment.

## Approval
John approved the proposed clean aligned rows with restrained borders, readable visit counts and visible History control on 7 November 2026 and requested the technical plan. No blocking data decision is required because calculations stay unchanged. Plan, Tasks and GO PATCH remain separate gates.
