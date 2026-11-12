# Spec: Branch Overview page UI/UX refinement

Status: APPROVED by John on 7 November 2026 ("approve kona bro pa plan na sya"). Author: Codex. Technical plan requested; runtime implementation remains pending Plan and Tasks gates.

## Objective
Refine the entire Branch Overview content area into one cohesive, readable page within the existing ORDESK shell. John clarified that almost all visible page elements need better UI/UX, beyond the two marked areas. Scope includes page heading, filters, coverage summary, four KPI cards, branch-list heading, rows, expanded History and pagination. This remains one page presentation capability.

## Assumptions for review
1. John's follow-up expands the proposed visual scope to the entire Branch Overview content area. Keep all existing information and actions; improve their hierarchy, spacing, alignment and states together.
2. Image 2 requests folding the filter controls, while Branch Overview title and applied scope remain visible.
3. Filters start collapsed on each page load, including after Apply or Reset. No saved open/closed preference is needed.
4. Retain the ORDESK visual language and compact density while refining typography, card treatments and status colors consistently. Preserve inventory/report meaning and native branch History disclosure.
5. Shared sidebar, impersonation banner, notification control and global Calendar toolbar remain reference context; changing those shared surfaces requires a separate explicit scope.

## Source baseline
- Current source includes V2.799 row-alignment rules and a V2.800 CSS-cachebust sentinel/reference to assets/audit_calendar_kpi_ui_v2800.css?v=2.800.
- Vault records V2.799 as local/packaged, hosting unverified; it does not yet explain the V2.800 source change. Screenshot asset version is unknown. Inspect current asset/build wiring before a later patch; do not assume a stale screenshot proves a source defect.
- Earlier approved row-alignment spec remains history. This draft now covers the whole Branch Overview content presentation, adds filter folding and revalidates the marked row requirements without implying the previous patch failed.

## Success criteria
1. Code badges have a consistent left inset, clear separation from the colored rail, centered text and no clipping, including CLRK and longer codes. Header and all eight row columns align using the same tracks/insets; no per-branch offsets.
2. History cues share width/right inset, keep their label/chevron and clearly indicate expansion. Preserve keyboard focus, native details/summary interaction, at least 36px desktop and 44px touch targets. Expanded history remains under its own branch.
3. Ordinary desktop rows remain compact (approximately 52-60px where content fits). Longer content may increase height. Normal desktop use needs no horizontal page scrolling; narrow containers retain labeled stacked cards and all fields at 360px.
4. The filter panel shows title, applied scope/branch count and a clear Filters disclosure when collapsed. Expanding reveals existing Group, Year, Quarter, Month, Search, Apply Filters and Reset. Use native details/summary if consistent with existing page patterns; controls belong outside summary. Toggle works by keyboard and exposes its expanded state accessibly.
5. Folding/unfolding never submits, resets or changes selections. Applying filters preserves existing GET semantics; Reset restores existing defaults. Active scope remains understandable while collapsed, including an active search. KPI/list/pagination and History continue to work independently of filter disclosure.
6. Preserve coverage, counts, query behavior, unavailable/empty/conflict states, server authorization and escaped output. English-only UI; scoped styles only. No changes to other Audit Calendar workspaces or the shared shell.
7. Page composition follows one clear order: compact heading/applied scope and folded filters, coverage summary, four KPI cards, branch list and pagination. Use consistent section gutters, padding, border radii and restrained borders/shadows; remove excessive blank space and competing decorative emphasis.
8. Coverage percentage is the primary metric in its summary, with visited/target branches and team visits clearly readable as supporting values. Keep existing text-based coverage presentation; do not add charts or repeat large scope headings in every section.
9. The four KPI cards have consistent padding, readable label/value/supporting-text hierarchy and balanced sizing. Active, hover and keyboard-focus states are distinct; active state must not rely on color alone. Preserve their existing filtering actions and definitions.
10. The list heading/count/search state and pagination form a consistent visual frame. Company/code identity takes priority; area/group/date/counts remain readable without cramped tracks or excessive wrapping. Inventory progress and Initial/Final chips use consistent sizing and alignment; status remains understandable from text.
11. Expanded History has clear grouping, readable dates/references/statuses and spacing aligned with its branch. Empty/unavailable/conflict messages and pagination links use the same visual hierarchy and accessible states. No new sorting, exports, metrics or business behavior.

## Tech stack and project structure
Existing PHP/MySQLi, native HTML/CSS, vanilla JS, Tailwind 4.3.4/daisyUI 5.7.50 build; no dependency additions.
- audit_calendar.php: Branch Overview markup around lines 902-990; active asset link around line 346; later asset version/sentinel.
- tools/calendar-kpi-ui/input.css: authored .bo layout and responsive rules; source of compiled CSS.
- tools/calendar-kpi-ui/build.cjs: inspect output wiring before implementation; edit only if the active versioned stylesheet requires it.
- assets/audit_calendar_kpi_ui_v2800.css and assets/audit_calendar_kpi_ui.css: verify active/generated output relationship, then ship only the stylesheet actually required by the approved later patch.
- tasks/calendar-branch-overview/render.test.php and tasks/calendar-kpi-ui/ui.test.cjs: existing isolated checks.
- helpers/audit_calendar.php, sidebar.php: reference only; backend calculations/navigation are outside scope.

## Code style
Follow existing scoped .bo classes, compact PHP markup, acal_h escaping and CRLF. Targeted edits; never hand-edit generated CSS independently of its authored source.
```php
<small><?php echo acal_h($boScope); ?></small>
```

## Commands for later implementation
From C:\xampp\htdocs\monitoring_system:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
npm.cmd --prefix tools/calendar-kpi-ui run build
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check
git diff --stat
```
If a JavaScript source/build/test file changes, run node --check on that exact file too.

## Testing strategy
Maximum three scenarios, once: (1) desktop page hierarchy, coverage/KPI/list/History/pagination markup and CSS contracts, (2) collapsed/expanded filter structure, keyboard semantics and existing GET state, (3) narrow-container wrapping/stacked layout and accessible states across the page. Reuse existing isolated checks and add only necessary assertions. Static checks cannot prove rendered alignment or touch behavior. No browser testing unless John explicitly requests it; owner visual acceptance remains separate.

## Boundaries
- Always: inspect exact current sources/callers, preserve unrelated working-tree edits, backup before runtime edits, sweep the same scoped layout pattern, review diff and run applicable checks. Later delivery needs scoped package, dependency/before-hash verification, README, asset bump and sentinel; update shared checkpoint/Graphify honestly.
- Ask first: spec approval, then separate Plan and Tasks approvals before implementation; any backend, schema, data, permission, payment or dependency change needs explicit scope approval.
- Never: deploy, commit, delete files, alter vendor/generated output without source, redesign the shell, change KPI definitions or launch another assistant.

## Open questions
None blocking the technical plan. John approved the expanded Branch Overview scope and proposed default-folded filter behavior. Runtime version/package selection still needs current-baseline verification before implementation.

## Next gate
Technical plan: tasks/calendar-branch-overview-layout-filters/plan.md, for John's review. Separate Tasks and implementation gates follow plan approval. No runtime patch during planning.
