---
tags: [plan, spec, audit-calendar, tc]
status: SDD v2 drafted 5 Nov 2026 - review pending; no implementation authorized
---
# Spec: Audit Calendar TC branch KPIs
Codex, 5 November 2026. Single capability: one shared KPI strip. John requested SDD plus draft Plan together; this authorizes concurrent documentation, not application edits. Prior 4 Nov draft remains in `.work/staff_calendar_v2765/SPEC-tc-cleanup-draft-v1.md` and this session's before-copy.

## Objective
Replace six slot-based cards with four branch KPIs in the existing coordinator Calendar, Schedule Monitoring and Records workspaces. Same filtered inventory set gives the same strip. Labels/order: **Visited Branch**, **Remaining Branch for visit**, **Submitted Report (initial)**, **Final / Close Report**.
Dashboard/report workspace, charts, Download Report, Today/late rails, progress bars and inventory records keep their metrics. Ordinary staff My Audit Schedule and existing coordinator access stay intact.

## Confirmed versus proposed
Prior recorded decisions: shared strip in three workspaces, distinct-branch Visited/Remaining, Visited means count day passed, Remaining has planned/unscheduled breakdown.
John, 5 Nov: accepted scoped `tasks/calendar-tc-kpis/plan.md`; accepted Submitted including reports later closed and the distinct-branch report headline proposal presented in this session.
Detailed counting/layout below and the technical plan are drafts for review. Staff-chip removal was separately delivered locally in V2.778; do not repeat that work. Latest application patch remains V2.785 local/package, broader approved Calendar edit plan incomplete; hosting baseline unknown.

## Counting contract (proposed)
Input: existing authorized filtered `$rows` inventory array, before pagination. Keep existing year/month/quarter/area/company/type/status/auditor/text filtering and persistence. Records All years deduplicates across selected years. Equal inputs agree across workspaces; different selected scopes need not.
Identity: compare trim/uppercase stored `branch_code`; no fuzzy-name matching or stored-code rewrite. Blank codes are excluded from all four counts, with a small excluded-row disclosure near the strip when nonzero, rather than one invented blank branch.

| KPI | Distinct-branch definition | Supporting text |
|---|---|---|
| Visited Branch | Any filtered slot has valid inventory end date (start if end absent) strictly before server today. | Count day passed |
| Remaining Branch for visit | Branch has no passed visit in the filtered set. Planned if any valid current/future dated slot; otherwise Not yet scheduled. | N planned - N not yet scheduled |
| Submitted Report (initial) | Any filtered slot has `report_submitted_at`, including later closed slots; reuse existing staff-report fallback. | Includes later closed reports |
| Final / Close Report | Any filtered slot has `closed_report_date`. | N branches closed late; count each branch once if any filtered close is late |

Overlap: past plus future/undated slots for one branch counts only as Visited. A remaining branch with both future and undated slots counts only as Planned. Multiple months, years, slots or staff never multiply a branch. Visited + Remaining equals nonblank distinct branches; Remaining equals its two disjoint subtotals.
Today/in-progress is not passed; multi-day inventory becomes visited after the last day. Use current Calendar server-local date; fix/inject today in tests. Undated CHECK/unparsed-text slots are not proof of a visit: CHECK-only branches fall under Not yet scheduled. This intentionally replaces the old slot counter's omission of CHECK in the new branch keys only.
Never infer visit/submission solely from CLOSED. Legacy close without initial evidence remains Final but not Submitted, so no guaranteed funnel inequality. Visit/submission/close flags may come from different selected slots of the same branch: these cards measure coverage, not one slot's workflow. No data repair or timestamp backfill.

## UI and accessibility
Use current card colors, typography and spacing. Four equal columns above existing 1250px breakpoint; two by two below; one column at 400px and below if needed for full labels. No horizontal scrolling or clipped labels/numbers at 360/390/430px. Supporting text can wrap naturally. Scope new grid rules to this strip so report grids remain intact. Retain Summary accessible labeling, English UI, formatted numbers and escaped dynamic text. No new click actions.

## Tech stack
Existing PHP 8.2/XAMPP, mysqli and vanilla CSS/JS. Reuse loaded rows and `acal_kpis()`; no new query, endpoint, dependency, SQL/schema/data write.

## Project structure / verified source
- `helpers/audit_calendar.php`: `acal_kpis()` at 1136 currently counts slots. Add `tc_*` fields; preserve every existing key/value. `acal_load_rows()` fills initial submission via existing `acal_report_submissions()` fallback; `acal_row_status()` uses last inventory day.
- `audit_calendar.php`: filtered rows/KPI call at 505-512; shared non-report six-card strip at 600-609; module/effective-role/staff-route guards at 17-35.
- `assets/audit_calendar.css`: grid at 232, breakpoint overrides at 336/339, typography at 538-541. Scope the new four-card class after relevant overrides.
- `assets/audit_calendar.js`: inspection-only regression dependency; no KPI client recomputation intended.
- Canonical implementation plan: `tasks/calendar-tc-kpis/plan.md`; shared copy: vault `plans/audit-calendar-tc-kpis-plan.md`. Preserve unrelated root SPEC.md and root task files.
- Planned fixture: `tasks/calendar-tc-kpis/kpis.test.php` (not created/run during this docs task).

## Code style
Preserve actual line endings and surrounding one-line template conventions; targeted changes only. Current source example:
```php
<div class="kpi green"><label>Inventory done</label><strong><?php echo number_format($kpis['done']); ?></strong><span>Count day passed</span></div>
```
Compute counts in the helper, not the template. Add clearly named `tc_*` fields and one per-branch flag aggregation; retain legacy slot counters. No generic metric framework or new aggregation service.

## Commands (implementation stage; not executed now)
From `C:\xampp\htdocs\monitoring_system` in PowerShell:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-tc-kpis/kpis.test.php
node --check assets/audit_calendar.js # only if JS actually changes
 git diff --stat
 git diff --check
```
No app build command. Owner manual URL after authorized delivery: `audit_calendar.php?view=dashboard&workspace=calendar`; also `workspace=schedule` and `workspace=records&year=all`.

## Testing strategy: at most three groups
1. Counting fixture: duplicate branch across periods/years/staff, past/today/multi-day/future/undated/CHECK, initial including closed, legacy closed without initial, blank codes and empty input. Assert four counts, Remaining reconciliation, unchanged old keys.
2. Scope/render: same filtered inventory input gives the four labels/order/counts in all three workspaces before pagination; narrowed filters/All years; daily/H.O/RD/Leave excluded. Source/synthetic checks preserve staff scope/effective-role guards, existing rails/progress/report/export metrics. No application DB writes.
3. Static/delivery: PHP lint, scoped CSS cascade inspection, diff/line-ending review, package ZIP paths/hash/CRC and cache/sentinel checks. Browser/device/hosting visuals remain unverified unless separately requested. Run once per relevant revision, no broad matrix.

## Boundaries
- Always: inspect exact sources, preserve unrelated work, back up application changes, effective-role guards/CSRF/validation/escaping/prepared-query conventions, current filters, legacy consumers and daily/inventory separation.
- Ask first: implementation of this draft; expanded scope, dependencies, schema/data/permission/payment changes or deployment.
- Never: auto-commit/deploy/delete, backfill dates/submissions, overwrite other unfinished plans, browser testing without request, call static evidence live acceptance.

## Success criteria
Exactly four shared cards with these agreed definitions; no duplicate branch inflation; Remaining subtotals reconcile; equal inputs agree across workspaces; current filters and legacy metrics retain behavior. Scoped responsive layout and readable full labels. After implementation authorization, backed-up/verified changed files get a non-cumulative Desktop package with exact prerequisite hashes. No release number reserved; no SQL expected.

## Open review items
Approve/change proposed overlap, today/multi-day, CHECK/blank-code, report coverage and responsive rules. Submitted including later closed and plan location are resolved; no need to repeat those choices.

## Current checkpoint
Docs/source inspection only. No runtime edit, fixture execution, PHP lint, browser/DB/hosting check, package or deployment in this task. Latest actual app remains V2.785 local/scoped/incomplete. Next: review SDD/plan, then authorize implementation. Scoped semantic evidence/refresh outcome: `.work/calendar_tc_kpis_spec/graph_receipt.json`; do not claim unrelated stale graph notes fresh.
