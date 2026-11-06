# Plan: Audit Calendar clickable KPI details

Author: Codex, 6 November 2026. APPROVED by John; no implementation authorization yet.
Approved source: `SPEC-calendar-kpi-details.md` (John: "approve bro").
Use this feature-specific folder; do not replace unrelated root plans/checklists.

## Goal and scope
The four existing branch KPI cards open a read-only inline panel showing their exact contributing branch-periods, 20/page, with expandable underlying inventory records. Preserve V2.787 computation, filters, business-group cadence, exclusions and effective-role access. No new endpoint, SQL, data correction, dependency or permission change.

## Source evidence and important distinctions
- `audit_calendar.php:501-527`: loads the current scope, filters rows and calls `acal_kpis($rows, null, acal_kpi_rows($allRows, $f))`. All years is currently a Records feature; retain this behavior.
- `helpers/audit_calendar.php:1125-1234`: KPI filtering keeps a whole SW quarter when a month is selected; grouping ORs flags by group/normalized branch/year/period. Source rows and group identities currently are not returned.
- `audit_calendar.php:600-611`: one shared four-card block covers Calendar, Schedule Monitoring and Records; report workspace excluded.
- `audit_calendar.php:667-693`: Schedule Monitoring's local `staff` selection is applied after the cards. Preserve this distinction: panel follows exactly the card's auditor filters, not the later staff-list subsection. Include the effective card filter scope in the panel; do not silently recalculate cards by `staff`.
- `helpers/audit_calendar.php:1484+`: `acal_calendar_payload` already resolves linked assignment names, snapshots and recorded legacy names, exposing `pn`/`rn`; reuse for only visible source records instead of inventing identity rules.
- `assets/audit_calendar.js:71+`: drawer is Calendar-only. Place shared KPI focus handling in the existing page-wide initializer, outside that conditional.

## Exact file responsibility
| File | Planned change |
|---|---|
| `helpers/audit_calendar.php` | Extract current branch-period aggregation into a shared pure helper; retain membership, source rows and exclusion counts. Keep legacy KPI behavior. Add pure category selection/sorting/paging helper. |
| `audit_calendar.php` | Compute shared summary once; render link cards, validate selected category/page, render scoped panel and nested records; reuse visible-record staff payload; preserve URL filters/list state. Bump changed asset versions and add sentinel. |
| `assets/audit_calendar.css` | Scope link/active/focus states and detail layout to `tc-branch-kpis` and the new panel. Preserve existing 4/2/1 card grid. |
| `assets/audit_calendar.js` | Small page-wide focus handling after card/page/Close navigation; no fetch, client grouping or drawer reuse. |
| `tasks/calendar-kpi-details/details.test.php` | New isolated membership/scope/paging and PHP-template contract assertions. |
| `tasks/calendar-kpi-details/details.test.cjs` | Small isolated DOM stub for panel/card focus behavior; no browser or external test dependency. |

Existing `tasks/calendar-tc-kpis/kpis.test.php` and `tasks/calendar-kpi-cadence/cadence.test.php` run as regressions. Their baseline extraction/eval and first-three-argument calling contracts must remain compatible; no expected-value edits merely to make failures pass. Exact existing consumers of `acal_kpis` must be searched before changes.

## Backend design
Proposed helper `acal_tc_summary(array $rows, $today = null)` returns `groups` plus existing `tc_*` counts. Move the existing cadence/grouping/flag logic into it without changing normalization, period resolution, visited precedence, exclusions or submission/closure rules. Each group retains normalized identity, display period/year, aggregated flags and the original member rows. Do not discard a source row just because another row already established the group's flag.

Keep `acal_kpis(array $rows, $today = null, $tcRows = null, $tcSummary = null)` backward compatible: existing callers get identical results; its legacy slot metrics stay untouched. A fourth optional server-generated summary lets this page pass the same evaluated summary used for details. It is never accepted from HTTP. The template captures one date for summary evaluation, computes `acal_kpi_rows($allRows,$f)` once, builds the summary once and supplies it to both consumers. Pure tests compare the old and new results.

Proposed `acal_tc_detail_page(array $summary, $category, $page)` selects eligible groups using a fixed category-to-flag map: visited, remaining (!visited), submitted, closed. Sort year descending, period start-month descending (SW Qn => first month of Qn), normalized branch ascending, with group as stable tie-break. Return total, page count, clamped current page and a 20-group slice. Empty category is no panel. Zero category total gives page 1 and a clear empty state. Invalid non-scalar/unknown category means no panel; nonpositive, nonscalar, malformed or excessive page input safely normalizes/clamps. Reject arbitrary sort, field and SQL identifiers.

No additional DB inventory query: work from the already loaded, authorized inventory scope. Resolve assignment names once for the visible slice's member rows through `acal_calendar_payload`, using its `pn`/`rn` output and the source rows for year and audit fields; its singular payload `year` must not label All-years groups. Only the required display fields are rendered. No hidden full-dataset JSON, private daily activity text, new report action or unguarded record lookup.

## Frontend and URL behavior
Use native anchor cards with ids, readable labels, `aria-controls`, `aria-expanded` and a visible selected state. Native links support keyboard Enter and navigation without JS. Replace the current card label element with appropriate text markup inside the link while preserving appearance.

Use validated GET parameters `kpi=visited|remaining|submitted|closed` and `kpi_page=<positive integer>`, separate from the existing list `page`. Generate URLs from the existing validated query context and explicitly preserve workspace plus its validated staff/sort/undated/list page context. Never copy arbitrary query strings. A card switch starts KPI page 1. Pagination retains the selected card, full filter scope and underlying list state. Close removes KPI parameters and targets the triggering card's fragment. Filter submissions can close the panel; filters must not be lost through card navigation. No AJAX interception or history-state machinery.

Render `#acalKpiDetails` below the count explanation and before existing workspace content. Header: category, total branch-periods, scope, 20/page range and Close. Body: readable summary rows/cards with branch, group, period/year, companies, areas, distinct Physical/Reporting names, recorded schedule(s) and report flags. Avoid a wide duplicate Records table. Wrap long text; preserve individual dates and assignments in native `<details><summary>` source-record sections. Missing values use existing neutral display convention. A branch-period may contain several companies because company is filter-only; list observed values without changing identity.

For multiple member records show the source-record count and individual entries, preserving record id, company, area, inventory date/range or original unscheduled text, assignment names, submitted date, close date and closed-late fact. No truncation of member records. Do not present unioned staff names as a single assignment/date pair. Initial submission and final closure remain separate facts.

Page-wide JS focuses the rendered panel heading (`tabindex=-1`) when the validated KPI panel fragment is targeted, and focuses the known card id after Close navigation. It does nothing on ordinary page loads or unrelated fragments. No focus trap is needed for an inline section. CSS provides visible hover/focus/selected state, roomy targets and responsive content without routine horizontal scroll.

## Dependency order and checkpoints
Sequential work, main agent only; this scope needs no parallel agents.
1. Shared grouping/membership and pure paging foundations, checked against current KPI results before adding UI.
2. One complete card-to-panel path, then use its fixed category map for the other three; integrate the shared block across the three workspaces and resolve names for the visible page only.
3. Finish scoped responsive/focus behavior, verify all three scenario groups, review small diff and package the authorized runtime changes.
John approved this plan on 6 November 2026. Separate scoped checklist: `tasks/calendar-kpi-details/todo.md`, for review; await checklist approval and implementation authorization.

## Verification: three scenario groups, once
1. Membership/regression: baseline parity, duplicate rows, Ocampos month/SW quarter, past vs future precedence, submitted then closed, closed late, unknown/missing/inactive exclusions and total-to-membership equality. Run focused PHP and existing two PHP regression suites as this one group.
2. Scope/page: all existing KPI filters, All years, SW month-to-quarter, empty period intersection, zero counts, >20 groups, stable ordering, final page, malformed query inputs, URL persistence and independent list/KPI page state. Include multiple company/staff/date source records.
3. Presentation/security: PHP template contract plus isolated JS focus stub across three workspace cases; escaping hostile strings, no leaked daily data, no new endpoint/action, existing effective-role guard unchanged, source-record completeness, asset bump/sentinel and diff review. Browser/visual/real-role HTTP/DB/hosting not run under current restrictions.

Commands after implementation:
```powershell
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-details/details.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-tc-kpis/kpis.test.php
& 'C:\xampp\php\php.exe' tasks/calendar-kpi-cadence/cadence.test.php
node tasks/calendar-kpi-details/details.test.cjs
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_calendar.php
node --check assets/audit_calendar.js
git diff --stat -- audit_calendar.php helpers/audit_calendar.php assets/audit_calendar.css assets/audit_calendar.js
```
Inspect actual diff and each changed file's original newline style. A source/test failure must be resolved or reported; synthetic passes do not establish visual or hosting acceptance.

## Risks, sweep and delivery
- Shared helper refactor can alter old consumers: retain optional signature compatibility and compare all legacy metrics, not only four counts.
- Card totals can differ from raw Records/staff list rows by design: group summaries must explain cadence and expose every contributing source row.
- A refresh can observe newer live data: render cards/panel from one in-request summary; no cross-request snapshot promise.
- Large branch groups: page branch-periods but keep every nested member record on the selected page; do not serialize other pages. Measure fixture output size; do not introduce a new API or silent source-row cap.
- Sweep only all callers of `acal_kpis` and shared four-card instances/focus hooks/filter URL construction. List larger unrelated auth/schema/data/payment/delete issues without editing them.
- Later implementation backup: each runtime file before edit under `_codex_backups/<allocated-patch>_<date>/`; preserve unrelated dirty changes. Allocate the next available application version only after rechecking current checkpoint; V2.790 is not reserved by this plan.
- Latest-task-only Desktop/Codex package: four runtime files plus Filipino README and manifest, forward-slash ZIP paths, exact before/after/dependency hashes, sentinel and asset versions. Compatible V2.787 cadence/Calendar baseline must be proven by hashes; latest overall V2.789 photo patch does not prove Calendar hosting compatibility. No SQL. Manual deployment stays with John.
- Update approved spec, plan/checklist, shared checkpoint/index and genuine selected-note Graphify extraction/refresh/export with actual outcomes. Do not label a timed-out export complete.

## Current status / next gate
Spec and plan approved. Task checklist for review. No runtime/test implementation, package or deployment in this turn. Latest actual recorded application patch remains V2.789 local/Desktop packaged; hosting baseline unknown. Previous spec/plan Graphify refresh passed, exports timed out. Next: John approves the checklist and authorizes implementation.


## V2.790 implementation receipt — current status
V2.790 (6 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. John approved spec/plan/tasks and authorized patch. Four runtime files implement shared branch-period summary, clickable cards, read-only paginated source details and focus handling. No SQL, endpoint or permission change. 101 legacy KPI + 154 cadence + 15 detail assertions and 21 isolated focus cases/template contracts pass; PHP/JS syntax and ZIP/hash/newline checks pass. Browser/device/HTTP/real DB/hosting/restore unverified. Desktop/Codex/PATCH_V2_790_Calendar_KPI_Details folder/ZIP, exactly four runtime files plus README.md/manifest.json. Requires exact manifest before hashes with V2.787-compatible Calendar. Owner baseline/backups/manual upload next. Graph receipt .work/kpi_details_v2790/graph_receipt.json.
Earlier approval-gate wording above is historical; implementation is now authorized and locally completed.
