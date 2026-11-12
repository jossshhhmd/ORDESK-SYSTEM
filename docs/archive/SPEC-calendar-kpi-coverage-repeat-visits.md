# Spec: Calendar KPI coverage and repeat visits

Status: COMPUTATION SPEC APPROVED by John, 6 November 2026. John then requested UI/UX redesign in the technical plan. UI proposal below is FOR REVIEW. Codex prepares documents only; John intends Claude Code to implement later. No runtime patch authorized in this Codex session.

## Objective
Separate target-branch coverage from visit frequency. John confirmed both clarifications: include ALL eligible active target branches plus their respective Stock Control even without a schedule row; count repeat visits at TEAM level, including different physical auditors on separate dates.

Latest actual application checkpoint remains V2.793, locally packaged; exact hosting version and data are unverified. Existing approved cadence and personal Recorded visits rules remain references; this draft proposes the explicit target denominator and team frequency contract below.

## Assumptions for review
- The 6 Ocampos branches + 1 Stock Control are an illustrative target of 7, not a hardcoded live roster.
- Use the approved active target roster for the selected group/period and existing authorized scope; do not infer targets solely from inventory rows. Historical roster membership/effective dates must be established before historical numeric acceptance.
- A recorded visit is a distinct normalized branch/start date with valid completed inventory dates, using existing elapsed-end-date eligibility. A continuous multi-day inventory is one visit; duplicate rows or several auditors on the same start date are one team visit. This remains recorded inventory evidence, not confirmed attendance.
- The four existing KPI cards and personal Records counter retain their responsibilities; no new dashboard, chart, export format or attendance feature is requested.

## Counting contract
1. Ocampos and its respective Stock Control: one coverage obligation per target branch/year/MONTH.
2. SW and its respective Stock Control: one coverage obligation per target branch/year/QUARTER. October, November and December share Q4.
3. Identity uses established normalized branch/group mapping; company is a filter, not a substitute for group ownership. Include every applicable company; never hardcode the example's seven branches or guess ambiguous mappings.
4. Target = all eligible active target branch-period obligations, including targets without schedule rows. Missing rows remain unvisited/unscheduled; do not manufacture stored inventory rows.
5. Visited = number of target branch-period obligations with at least one qualifying visit. A revisit cannot increase this numerator or denominator.
6. Coverage % = 100 * Visited / Target. If Target is zero or unavailable, show N/A or Unavailable with the reason; never manufacture 100%. Do not hide missing targets by simply clamping a bad calculation.
7. Remaining = Target - Visited; keep Planned and Not yet scheduled details consistent. Visit/status filters must not erase outstanding target obligations from the denominator. Preserve role, area, group, company, branch and effective-user security scope; exact display-filter interaction is for plan review.
8. Per-branch total visits = distinct qualifying team visit start dates within its month/quarter. OBIC x2 means TWO total visits, of which ONE is a repeat. Different physical auditors on separate dates still contribute to the same team frequency; two auditors on one date do not make x2.
9. Total recorded visits = sum of per-branch visit totals; repeat visits = sum(max(branch visit total - 1, 0)) within each branch-period. Neither total changes coverage. An out-of-target visit must not inflate target coverage; disclose unresolved/out-of-period evidence rather than silently relocating it.
10. Same branch counts again in its next required month/quarter/year. Across multiple selected periods, sum branch-period obligations and visited obligations; percentage uses the summed numerator/denominator, not an unweighted average. Keep Ocampos monthly and SW quarterly labels explicit.
11. Preserve current initial/final report evidence rules and independent counts. Repeated visits do not multiply a report's branch-period KPI count. No report status is inferred from a visit.
12. Retain personal Recorded visits in Records as personal; any team frequency display must say Team visits / Multiple visits to avoid presenting team totals as personal attendance. Personal access is not expanded.

## Success criteria / maximum three scenario groups
| Scenario | Expected |
|---|---|
| Ocampos October: 6 branches + respective Stock Control; all seven visited, OBIC revisited on another date by another auditor | Target 7; Visited 7; Remaining 0; Coverage 100%; total team visits 8; repeat visits 1; OBIC x2. Duplicate records/same-day co-auditors/one continuous range do not add visits. |
| Ocampos October: same target seven; only six branches visited and seventh has no schedule row; OBIC among the six has two visits | Target 7; Visited 6; Remaining 1, unscheduled; Coverage 85.71% using existing display precision; total team visits 7; repeat visits 1. A revisit cannot compensate for a missing branch. |
| SW Q4: all N targets visited; same branch revisited in November after October | Target N; Visited N; Coverage 100%; branch x2 in Q4. January begins Q1 with a separate coverage obligation. Full-year/multiple-period totals sum obligations; unresolved roster/identity/source returns disclosed Unavailable, never guessed zero. |

## Tech stack and project structure
Existing PHP 8.2/XAMPP, mysqli and existing Calendar frontend. No new dependency proposed.
- helpers/audit_calendar.php: inspected acal_kpi_rows(), acal_tc_summary(), acal_recorded_visits(); shared aggregation, source reads and details.
- audit_calendar.php: existing shared Calendar/Schedule Monitoring/Records KPI rendering and personal Records presentation.
- helpers/audit_branch_catalog.php and helpers/charges_entry_catalog.php: existing branch/group mapping references; plan must verify whether they establish historical target eligibility before selecting a denominator source.
- tasks/calendar-kpi-cadence/cadence.test.php, tasks/calendar-tc-kpis/kpis.test.php, tasks/calendar-kpi-details/, tasks/calendar-branch-visits/: existing isolated regression locations to reuse where relevant.
- assets/audit_calendar_kpi_ui.css, tools/calendar-kpi-ui/input.css, assets/audit_calendar.js: only if the later approved plan needs presentation changes; retain existing panel components and responsive layout.
- Canonical spec: SPEC-calendar-kpi-coverage-repeat-visits.md; shared task note: vault plans/audit-calendar-kpi-coverage-repeat-visits-spec.md.

## Commands (implementation stage only)
```powershell
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-kpi-cadence/cadence.test.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-tc-kpis/kpis.test.php
node --check assets/audit_calendar.js
git diff --stat -- helpers/audit_calendar.php audit_calendar.php assets/audit_calendar.js assets/audit_calendar_kpi_ui.css
```
Run Node syntax only if that asset changes. Extend/reuse isolated fixtures for the three scenario groups; exact test changes belong in the later approved plan. No browser testing authorized.

## Code style
Preserve actual file line endings, targeted edits and existing acal_* naming. Reuse server aggregation and escaping; no competing browser formula.
```php
$code = strtoupper(trim((string) $r['branch_code']));
$group = acal_branch_group($code);
```
Example output: `Visited 7 / Target 7 | Coverage 100% | Team visits 8 | Repeat visits 1 | OBIC x2 (October 2026)`.

## Testing strategy
Pure fixture assertions for target membership, distinct branch-period coverage and team frequency. Include missing schedule targets, date deduplication, continuous ranges, different auditors and period boundaries within the three scenario groups above. Preserve existing cadence/report/personal-identity regressions. Inspect exact callers and matching patterns before any patch; no production DB writes or large test matrix. Real roster/history/hosting acceptance remains separate from synthetic correctness.

## Boundaries
- Always: validate inputs, preserve effective-role server scope, CSRF on existing mutations, prepared reads, escaped output, disclose unknown mappings/source failure, back up changed runtime files, syntax/diff checks and latest-task-only package if implemented.
- Ask first: human approval of this spec, then separate plan and task gates; any schema/data/permission/payment change, new dependency, attendance semantics, or broader redesign.
- Never: deploy, commit, delete, remap people/branches, invent historical target membership, alter stored schedules or count daily activities/H.O./RD/Leave as inventory coverage.

## Verified current behavior and gap
acal_tc_summary() already deduplicates represented rows by group/normalized branch/year/month-or-quarter. Its current denominator is represented obligations only: it cannot alone guarantee a missing branch without any row remains a target. acal_recorded_visits() is personal, deduplicates branch/start dates, and requires inventory end before today. Team visit frequency must be explicit and must not silently replace this personal count. No claim is made that current live totals already match the example.

## Open review items
Business clarifications about all target branches and team scope are confirmed. Review assumptions about same-day deduplication and elapsed-end-date eligibility. The technical plan must establish the authoritative historical target roster and reconcile date-vs-scheduled-period conflicts without guessing; missing authority is a blocker to trustworthy historical percentages, not permission to use schedule rows as the denominator.

## Next gate
Computation spec approved. Review technical plan at tasks/calendar-kpi-coverage-repeat-visits/plan.md, including the new UI proposal. Separate task-checklist/implementation gates remain with John and the implementing assistant. Codex stops at the plan in this session.

## UI/UX scope addendum - requested after computation approval
John explicitly requests a changed UI/UX alongside the computation work. Proposed design: a clear coverage header showing visited/target and percentage, existing four KPI cards restyled within the Calendar/Schedule Monitoring/Records strip, team visit/repeat totals as secondary information, branch-level x2 badges with dates, and clearly separate personal Recorded visits. Retain the existing page navigation, dashboard/export workspace, chart types and period controls. Reuse Tailwind/daisyUI/Alpine already installed, with scoped CSS, responsive layout, visible keyboard focus and readable non-color status labels. This presentation proposal is for plan review, not a claim that John approved exact layout details or that visual testing occurred.
