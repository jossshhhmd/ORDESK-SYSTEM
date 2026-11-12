# Spec: Branch Overview row alignment and History polish

Status: APPROVED by John on 7 November 2026 ("approve ko na bro"). Author: Codex. Technical plan also approved: tasks/calendar-branch-overview-row-alignment/plan.md. Task checklist prepared for review in John's Claude Code session; no Codex implementation authorized.

## Objective
Polish the marked Code column, repeated row alignment and History control in John's screenshot. Audit users should scan branch identity and open its existing history easily. Preserve the compact ORDESK presentation and all current data.

## Assumptions for review
1. The orange marks request consistent Code/row insets and a cleaner History affordance; they do not request removal of either field.
2. Scope is only the Branch Overview list, its column header and disclosure presentation. Keep current shell, filters, KPI cards, coverage card and pagination.
3. Use the current local V2.798 presentation as the baseline. The supplied screenshot's deployed version is unknown. Do not restore older 72-88px row requirements.
4. Keep native details/summary: the whole row remains clickable, and History remains a visible cue for that disclosure.

## Proposed result and success criteria
- Code: use one consistent column and left inset for the header and every row. Center code text within its badge, vertically align it with row content, and leave a visible gap from the colored status rail. Do not clip longer codes or use per-branch offsets.
- Rows: align header and row tracks, gaps and horizontal insets. Keep company/area readable and counts/dates intact. Retain approximately 52-60px ordinary desktop rows where content fits; longer content may increase height. Keep restrained borders and the existing status meaning.
- History: retain the English label and chevron, align controls in one right-hand column with consistent width/inset, and reduce visual competition with branch identity. Keep at least 36px desktop and 44px touch targets, visible keyboard focus and a clear expanded state. No nested button inside summary.
- Expansion: history stays attached below its own branch; opening it must not shift neighboring column alignment. Preserve full company identity, period history, dates, references and report statuses.
- Responsive: when columns cannot fit the actual content width, use the existing labeled stacked layout. All fields and History remain visible at 360px without page-wide horizontal overflow. Normal desktop use must not require horizontal scrolling.
- Preserve identical values, filter/search/KPI/pagination query state, one row per branch, unavailable/empty/conflict states and escaped output. No new UI feature or business interpretation.

## Verified source and project structure
- audit_calendar.php: Branch Overview header/list around lines 947-980; .bo-head, .bo-sum, .bo-code and .bo-hist markup; asset reference/sentinel if later changed.
- tools/calendar-kpi-ui/input.css: authored .bo layout at lines 110-167 and compact overrides at 181-198. Desktop container threshold currently 1040px. Generated CSS must come from this source.
- assets/audit_calendar_kpi_ui.css: compiled upload stylesheet.
- tasks/calendar-branch-overview/render.test.php and tasks/calendar-kpi-ui/ui.test.cjs: existing isolated rendering/style checks, adjust only if requirements need it.
- helpers/audit_calendar.php and sidebar.php: reference only; calculations and navigation are outside scope.
- Existing working-tree changes belong to prior work and must be preserved. Prior specs remain historical; this narrow spec governs only the newly marked list treatment.

## Tech stack
Existing PHP/MySQLi, native HTML details/summary, scoped CSS and installed Tailwind v4 build. Keep existing dependencies and versions; no new JavaScript behavior.

## Commands for later authorized implementation
Run from C:\xampp\htdocs\monitoring_system:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
npm.cmd --prefix tools/calendar-kpi-ui run build
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
git diff --stat -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css
```
Run node --check for any changed JS. Compare build outputs and exclude unchanged generated dependencies from delivery.

## Code style
Targeted edits, preserve actual line endings, reuse scoped .bo selectors and existing escaping. Existing source example:
```php
<strong class="bo-code"><?php echo acal_h($b['code']); ?></strong>
```
Avoid global summary/button overrides, fixed row heights and per-record layout exceptions.

## Testing strategy
Maximum three scenario groups, once after implementation:
1. Mixed desktop content: short/long codes and company names, different visit/report counts; preserve fields and shared column alignment contracts.
2. Closed/open disclosure and keyboard/focus source contracts, including full identity and attached history.
3. Narrow-width stacked layout plus empty/unavailable states and shared compiled-style checks.
Use existing isolated rendering/style checks; no redundant new test framework. Browser/UI testing is prohibited by current project rules. Static checks cannot prove visual alignment; John must verify desktop/phone rendering separately.

## Boundaries
- Always: inspect exact sources/callers, preserve escaping and server guards, scope same-pattern sweep to related .bo selectors, back up touched files before implementation, review diff and run required checks. Package only after approved implementation using project release rules.
- Ask first: scope or data-label changes, new dependencies, roster/repeat semantics, schema/auth/permission/data/payment changes. Report larger unrelated layout findings without changing them.
- Never: implement before Spec -> Plan -> Tasks approvals and GO PATCH; edit generated CSS directly; commit, deploy or delete files; alter business calculations or other Calendar workspaces.

## Open questions and gate
No blocking technical question. John approved the interpretation: consistent Code/row alignment plus a quieter, aligned History control, retaining both fields.
Specification approved. Technical Plan is now for review; Tasks and implementation remain separate gates.

## Evidence and limits
Inspected screenshot, current markup/CSS, existing specs and shared checkpoint. NEXT records V2.798 local work; its packaging statements conflict (packaged versus ZIP pending), so no package or hosting status is inferred. No runtime edits, build, lint, tests, browser or DB checks performed for this specification. Graphify query was blocked by PowerShell execution policy; semantic freshness is unverified.
