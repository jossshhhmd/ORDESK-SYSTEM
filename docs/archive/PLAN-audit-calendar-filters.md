# PLAN: audit-calendar-filters
Source: SPEC-audit-calendar-filters.md v2 (APPROVED, all defaults). Date 2026-11-13.
Approved defaults: Dashboard Area/Company/Staff stay single selects; hero search removed on the 5 pages; Delete-data filter + Transpo pickers untouched; Area chip row kept.
No schema, permission or payment change. No "needs John approval" tasks. Line numbers are from the spec/grep at plan time; the builder must re-Grep before editing (working tree has uncommitted edits).

## Tasks (ordered)

### T1 [backend / ordesk-build] Shared render function
- File: audit_calendar.php, insert after `acal_multiselect` (starts :406; find its closing brace).
- Change: add `acal_filter_bar(array $cfg)`. `$cfg` = workspace, controls (ordered: Search, Year, Quarter, Month, Staff, Status, Area, Company, Type, Group, Period date), hidden params, summary text, count label, reset URL, `js` flag. Output `<form method="get" class="acal-fbar">` (or `data-acal-fbar-js`, no submit, for Dashboard). Each control = `<label for>` + `id`. Reuse `acal_multiselect`. Summary built from the same `$cfg` as hidden inputs. Staff empty roster (`aper_ready` false) -> "No staff in the Audit Directory yet". No `<details>`, no `hidden`.
- Check: `php -l audit_calendar.php`; function exists once (Grep `function acal_filter_bar`).

### T2 [UI / ordesk-ui] One CSS block
- Files: assets/audit_calendar.css (new `.mk .acal-fbar` block; old rules at :226-231, :451 `.filters[hidden]`, :568-570, :846-849, `.fshell` :587-593 and :785-789), assets/audit_calendar_mock.css (:31-33, :358-364 copies), audit_calendar_kpi_ui*.css (`bo-filters`).
- Change: heading row (Filters + summary + Reset), grid `repeat(auto-fit,minmax(170px,1fr))`, chip row (wrap desktop, sideways scroll <=480px), Apply at grid end, visible focus ring. Remove the now-unused old rules after T3-T5 swap. Keep the same file names, bump `?v=` on the enqueue.
- Check: Grep that the removed class names have no remaining user; 375px dropdown width and sidebar 293/105 layout reviewed by reading CSS (no screenshots).

### T3 [backend + UI / ordesk-build, then ordesk-ui] Schedule / Monitoring / Records
- File: audit_calendar.php :803-807 (remove hero search on these pages), :848-880 (replace `<details class="acal-calendar-filters">`, `.panel.filters`, chips, `#acalMore` form with one `acal_filter_bar()` call), :861 (hidden `staff/sort/undated` kept on Monitoring), :1021-1024 (Records: remove second Year select + Apply; keep sort/undated tools on Monitoring). Records Year includes "All years" (`year=all`). Inventories-only hint moves into the bar on Audit Schedule. Branch Overview link stays right below the bar. Summary format `2026 · All months · All areas · All staff · N inventory slots`; drop "selected staff".
- Params kept: view, workspace, year, quarters[], months[], auditors[], statuses[], areas[], companies[], types[], q (+ staff, sort, undated on Monitoring).
- Check: render each workspace in a CLI harness (see check.php); Grep no `acalMore`, `acal-calendar-filters` left.

### T4 [backend + UI] Branch Overview
- File: audit_calendar.php :1090-1105 (replace `<details class="bo-filters">`). Controls: Search, Group, Year (incl. All years), Quarter, Month. Params: workspace=branches, group, year, quarters[], months[], q. kpi/page reset on Apply as today. Summary `… · N unique branches`.
- Check: Grep no `bo-filters`; params round-trip in check.php.

### T5 [UI / ordesk-ui] Dashboard
- Files: audit_calendar.php :1205-1214 (replace `<details class="fshell" id="acalRepF">` with `acal_filter_bar(['js'=>true])`); assets/audit_calendar.js :1066, 1073, 1224-1238.
- Change: keep IDs `acalFYear/acalFArea/acalFCo/acalFAud/acalFFrom/acalFTo`, `#acalRepFs`, `#acalRepF` (JS finds them). Area/Company/Staff stay single selects; Year still reloads with `year=`; others re-render via `rF`. Per-panel Monthly/Quarterly/Yearly pickers (js:977-1003) untouched. Remove only the Show/Hide toggle code if any.
- Check: Grep every ID still present in PHP output and used in JS; no `fshell` in the PHP.

### T6 [UI / ordesk-ui] JS cleanup
- File: assets/audit_calendar.js :909-921 (remove `#acalMoreBtn/#acalMore` toggle; keep "/" shortcut at ~:922 bound to `#acalSearch`; null-safe when the page has no bar, e.g. view=mine / create). Also :285 note (move/remove; hint now in the bar).
- Check: `node --check assets/audit_calendar.js` if node exists, else Grep braces; Grep `acalMore` = 0 hits in assets and PHP.

### T7 [backend / ordesk-test] check.php + final batch
- File: tasks/audit-calendar-filters/check.php (outline below). Then ONE `php -l` batch over audit_calendar.php (and any other touched PHP) plus tasks/schedule-kpi-dashboard/check.php run once.

## check.php outline (max 3 scenarios; no DB writes expected, so no fixture; if one is needed, create a temp DB/file and drop it in a `finally`)
1. Static source scan: audit_calendar.php + assets/audit_calendar.js contain no `acalMore`, `acal-calendar-filters`, `bo-filters`, `fshell`, "selected staff", "More filters"; `acal_filter_bar` defined once and called for calendar, schedule, records, branches, report; Dashboard IDs `acalFYear/acalFArea/acalFCo/acalFAud/acalFFrom/acalFTo/acalRepFs` and `id="acalSearch"` still present.
2. Render `acal_filter_bar()` with sample cfgs (Audit Schedule, Branch Overview, Dashboard js): output has one `acal-fbar`, one search input at most, every control has matching `<label for>`/`id`, hidden inputs match the param table, no `<details>`/`hidden`.
3. Role/param safety: with sessions raw TC (AUDIT) and Admin acting as TC, `af_coordinator()` true and the Staff option list equals `aper_roster_options()`; `sidebar.php:2532/2536` still reads `auditors` (Grep) and the `auditors[]` preset at js:592 is unchanged.

## Impact / Heads-up (per item: check)
- More-filters JS js:909-921 + "/" shortcut -> `#acalSearch` must stay. Check: Grep IDs (T6).
- Dashboard JS js:1066, 1073, 1224-1238 -> finds filters by ID, updates `#acalRepFs`. Check: IDs kept (T5, check.php 1).
- CSS :226-231, 451, 568-570, 846-849 and mock.css :31-33, 358-364, kpi_ui*.css -> Grep any JS toggling `.filters[hidden]` before deleting classes; bump `?v=` on same filenames (T2).
- `auditors[]` preset and focus banner js:592/602/628/663, audit_calendar.php:817-818 -> param name unchanged.
- Multiselect widget assets/ordesk-select.js -> controls now render on load: check dropdown width/overflow at 375px and collapsed sidebar 293/105.
- sidebar.php:2532/2536 active state uses `auditors` -> unchanged if param stays (check.php 3).
- Role menus/tabs: Staff view=mine and Schedule Creation have no bar; keep the other pages' tabs intact.

## Risks
- Uncommitted edits in audit_calendar.php/js/css: re-Grep line ranges before each edit.
- Dashboard single selects vs multiselects look different; the same bar chrome only.
- Removing the hero search changes the header layout on 5 pages; keep the hero on pages without the bar (create, mine, report if no search).
- 10 controls at 375px make a tall bar (accepted by John: nothing hidden).
- Not checked on live data (spec TC finding).
