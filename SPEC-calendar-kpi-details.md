# Spec: Audit Calendar clickable KPI details

Status: APPROVED by John, 6 November 2026. Author: Codex.
Phase: Spec and technical plan approved; task checklist for review. No runtime patch approved.

## Objective and assumptions for review
Make the four circled branch KPI cards clickable so an authorized user can see exactly which branch-periods contribute to each total. Proposed interaction: an inline detail panel below the cards, retaining the current workspace and filters. One capability; no capability map needed.
Assumptions: all four cards, including zero counts, open read-only details; existing visible workspaces Calendar, Schedule Monitoring and Records share this behavior. Dashboard/report workspace has no such cards and is outside scope. Review these defaults before approval.

## User experience and success criteria
1. Clicking or keyboard-activating Visited Branch, Remaining Branch for visit, Submitted Report (initial), or Final / Close Report opens the selected category below the cards. Show its title, total branch-periods, current scope, selected-card state and Close control. Switching cards replaces the panel; closing restores focus to the trigger without clearing filters or changing workspace.
2. Display one summary per counted branch-period, with branch code, business group, year and month/quarter, company or companies represented, area, assigned Physical/Reporting staff, inventory date/range and report progress. Missing information is shown honestly. Where several source records contribute, expose their individual dates, assignments, submission and closure facts in an expandable section; do not invent a single combined date or staff pairing.
3. Detail membership and total use the exact same eligible rows, normalized branch identity and status aggregation as the cards. The total across pages equals the clicked count. Default 20 summaries per page, ordered by year descending, period descending then branch code ascending. Source rows are nested under their summary and do not inflate the total. Accessible pagination retains card selection and filters.
4. Preserve V2.787 rules: key = group + normalized branch + year + month (Ocampos) / quarter (SW); company is filter-only. SW includes its whole quarter when a month is picked. Existing search, company, area, auditor, type and status filters apply; All years remains All years. Unknown group/period, blank branch and inactive rows retain their current exclusions.
5. Visited means any valid inventory end date before today; Remaining means no past visit, with planned/not-yet-scheduled distinction. Initial submitted means at least one existing report submission, including later closed reports. Final means at least one existing close date, showing closed-late facts. These categories overlap as already defined; no count recalculation policy changes.
6. Zero counts show a clear empty state. Long names and multi-record entries remain readable on desktop and phone; keyboard focus, expanded/selected state and labels are accessible. Existing safe report/detail links may be reused only with their current server authorization; no additional editing or permission grant.

## Tech stack and source structure
Existing PHP/MySQL application with vanilla JavaScript and CSS; no new dependency.
- `audit_calendar.php`: server access guards, filtered rows, four cards and workspace rendering.
- `helpers/audit_calendar.php`: `acal_kpi_rows`, `acal_kpis`, grouping/filtering and report flags.
- `assets/audit_calendar.css`, `assets/audit_calendar.js`: inspect existing scoped styles/interactions; exact runtime edit list belongs to the later approved plan. Existing Calendar drawer is initialized within Calendar code, so do not assume it works in Records.
- `tasks/calendar-tc-kpis/kpis.test.php`, `tasks/calendar-kpi-cadence/cadence.test.php`: existing isolated regression suites.
- Proposed focused fixture: `tasks/calendar-kpi-details/details.test.php` if PHP owns membership; exact verification files settled in Plan.
- Canonical spec: `SPEC-calendar-kpi-details.md`; shared vault: `plans/audit-calendar-kpi-details-spec.md`.

## Commands
Existing PHP regressions, after authorized implementation:
`C:\xampp\php\php.exe tasks/calendar-tc-kpis/kpis.test.php`
`C:\xampp\php\php.exe tasks/calendar-kpi-cadence/cadence.test.php`
Syntax for candidate changed runtime files:
`C:\xampp\php\php.exe -l audit_calendar.php`
`C:\xampp\php\php.exe -l helpers/audit_calendar.php`
`node --check assets/audit_calendar.js`
Review: `git diff --stat -- audit_calendar.php helpers/audit_calendar.php assets/audit_calendar.css assets/audit_calendar.js`
No build/install/dev-server command is required. No browser testing under current project rules.

## Code style
Reuse PHP `acal_` helpers, escaped output, existing validation and surrounding indentation. Preserve each file's actual line endings; targeted edits only.
Existing real output style:
```php
<strong><?php echo number_format($kpis['tc_visited']); ?></strong>
```
Reuse the actual membership logic for totals and details rather than creating a separate status approximation. Do not expose unrelated daily activities or their private text.

## Testing strategy: maximum three scenario groups
1. Membership reconciliation: duplicates, monthly/quarterly identities, visited/remaining precedence, submitted then closed, closed-late and excluded rows; total equals complete detail membership.
2. Scope and paging: company/area/auditor/search/type/status, picked SW month, disjoint periods, All years, zero state and page transitions. Preserve legacy count/filter regression assertions.
3. Static/isolated interaction and security checks: all three card-bearing workspaces, keyboard/Close focus behavior, escaped strings and effective-role guard reuse. PHP/JS syntax and targeted diff review. Browser, real DB, real-role HTTP and hosting acceptance remain unverified unless separately authorized.

## Boundaries and risks
- Always: preserve existing effective-role server access and data scope, validate category/page/filter input, escape output, reuse prepared-query conventions if querying, keep CSRF for any existing mutations. New panel is read-only.
- Always at implementation: backup each changed file; small same-pattern sweep across these four card renderings; provide latest-task-only Desktop package, manifests, asset version/sentinel and Filipino README with exact compatible baseline. No package is produced for this draft spec.
- Ask through the next approval gates: technical plan, then task checklist, then implementation. Schema, permission, payment, data corrections, new dependencies and broader redesign require explicit scope approval.
- Never: deploy, commit, delete files, change KPI rules or fix historical data in this feature; widen access via client identifiers; include daily schedules in inventory KPIs.
- Risks: raw Records rows do not equal branch-period totals; SW month selection can include other months in its quarter; concurrent live changes can change totals after refresh. Panel and count must represent the same evaluated snapshot, and large lists require pagination without silently truncating contributing records.

## Open questions / proposed defaults
John approved inline panel, 20 summaries/page and the listed read-only fields. No unresolved data-mapping decision is required for this feature; retain existing exclusions. No screenshot totals are hard-coded or accepted as a hosting baseline.

## Current evidence and next gate
Source inspected: `audit_calendar.php:501-520,600-611`, `helpers/audit_calendar.php:1125-1234` and Calendar-specific drawer initialization in `assets/audit_calendar.js`. Latest actual recorded app patch remains V2.789 local/Desktop packaged; hosting baseline unknown. Working tree already has unrelated prior changes; preserve them. Documentation only. Technical plan: `tasks/calendar-kpi-details/plan.md`, approved by John on 6 November 2026. Task checklist: `tasks/calendar-kpi-details/todo.md`, for review. Next gate: checklist approval and implementation authorization.


## V2.790 implementation receipt — current status
V2.790 (6 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. John approved spec/plan/tasks and authorized patch. Four runtime files implement shared branch-period summary, clickable cards, read-only paginated source details and focus handling. No SQL, endpoint or permission change. 101 legacy KPI + 154 cadence + 15 detail assertions and 21 isolated focus cases/template contracts pass; PHP/JS syntax and ZIP/hash/newline checks pass. Browser/device/HTTP/real DB/hosting/restore unverified. Desktop/Codex/PATCH_V2_790_Calendar_KPI_Details folder/ZIP, exactly four runtime files plus README.md/manifest.json. Requires exact manifest before hashes with V2.787-compatible Calendar. Owner baseline/backups/manual upload next. Graph receipt .work/kpi_details_v2790/graph_receipt.json.
Earlier approval-gate wording above is historical; implementation is now authorized and locally completed.
