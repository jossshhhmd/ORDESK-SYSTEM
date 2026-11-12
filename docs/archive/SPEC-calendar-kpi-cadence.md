# Spec: Audit Calendar KPIs by business-group cadence
Codex, 6 November 2026. SPEC APPROVED by John; technical plan for review; no application patch.
Single capability: correct the four shared Calendar branch KPI cards.

## Approval summary - computation only
1. Existing FOUR KPI cards and current layout remain; no additional cards or redesign.
2. Include ALL companies/subsidiaries and their own branches under the correct group. Ocampos + respective Stock Control = monthly; SW + respective Stock Control = quarterly. No company shortlist or company-name-only group guessing.
3. Count each resolved company/group/branch once per selected year and required month/quarter. Duplicate staff/rows/visits in the same obligation do not multiply it. Ocampos Jan+Feb = two; SW Jan+Feb in Q1 = one; SW Q1+Q2 = two.
4. Visited = last inventory day has passed; Remaining = no passed visit in that SAME obligation; Initial = actual submitted-report evidence including later closed; Final = actual close-date evidence. Closing does not invent an initial submission.
5. Use the same authorized year/period/area/company/staff/type/status scope and Asia/Manila cutoff for every card and reconciliation. Daily activities, H.O/RD/Leave do not become branch inventories. Preserve existing inactive-branch exclusions unless separately approved.
6. Excel is source evidence; actual hosting inventory/report events are system evidence. Local DB is NOT the hosting baseline. Compare common fields row by row; preserve legitimate later system updates and list differences instead of forcing equal totals or overwriting either source.
7. Monthless rows, conflicting company/group identities and off-period dates need explicit resolution or documented exclusions before numeric acceptance. Never fabricate a month, quarter, missing Stock Control schedule, report submission or close date.
8. Acceptance: Visited + Remaining = eligible represented branch-periods; Remaining = Planned + Not yet scheduled. Same reconciled source/scope/rules must reproduce the cards across Calendar, Schedule Monitoring and Records; unchanged legacy consumers stay intact.
John approved the spec and requested technical planning on 6 November 2026. Review sequence: technical plan including hosting reconciliation -> later tasks/implementation authorization. Hosting export is required before final numeric/live acceptance, NOT a prerequisite to writing that plan. No final KPI totals are approved from screenshots or provisional Excel/local calculations.

## Objective and confirmed requirement
John reports incorrect Visited Branch calculation in the supplied Calendar screenshot.
Ocampos business group, including its Stock Control, follows MONTHLY inventory;
SW business group, including its Stock Control, follows QUARTERLY inventory.
John clarified: include EVERY company/subsidiary in each group, not only the four example company names below. The four refers to KPI cards, never a company limit.
Company membership must come from the full applicable Charges/master mapping; no fixed shortlist. Each company's own branches contribute under its group's cadence; do not merge distinct company/branch entities merely because labels match.
John confirmed the branch-period examples and grouping explanation on 6 November.
This corrects V2.786's distinct-branch-across-entire-selection contract; it does not change stored inventory data.

## Verified findings
- `helpers/audit_calendar.php:1136`, `acal_kpis()`: new tc_* values currently aggregate only by trimmed uppercase branch_code. Two visited months or quarters collapse to one branch.
- `audit_calendar.php:506-512`: filtered inventory rows feed that helper before pagination; strip shared by Calendar, Schedule Monitoring and Records, excluded from report workspace.
- `helpers/charges_entry_catalog.php`, `acd_entry_catalog()`: Charges entry branch -> business group / area / company metadata.
- OCAMPOS examples: OBIC -> ALMANDITE VENTURES INC; OMEG -> ARTCHIC VENTURES INC; OFAR/ORMI -> CRYSSOBERYL VENTURES, INC.; OGAL/OMOA -> OCAMPO'S VENTURES INC.
- SM-OCAMPOS -> OCAMPOS; SM-SW -> SW. BOTH have company 2LOG INC, as do other locations. Company name alone cannot determine cadence.
- `helpers/audit_branch_catalog.php` also records operational ownership and historical aliases. Inspect the exact applicable Charges resolver during planning; do not silently choose conflicting metadata or invent a second company taxonomy.
- `acal_apply_filters()` presently drops monthless quarterly rows when only months are selected. This is a related scope issue requiring explicit handling in the later plan, not an authorized filter rewrite now.

## Counting contract for review
Use an inventory obligation identified by normalized branch + schedule year + required period.
Retain the resolved company/group context for branch identity and filtering; shared company names such as 2LOG INC do not override explicit branch group membership.
OCAMPOS: period is month 1-12. SW: period is quarter 1-4; months in one quarter share a single obligation.
Different staff, duplicate rows and repeated visits in the same obligation do not multiply a count.
Same branch in different required periods or years counts again; no cross-year merging.
Resolve group from established branch metadata, including SM-OCAMPOS/SM-SW; retain actual company names for filtering/display.
Unknown/conflicting branch group or unusable year/period must be disclosed for review, never silently treated as SW or Ocampos. No stored-data rewrite.
Prefer scheduled period fields for the obligation identity; actual dates supply visited evidence. Off-period dates and conflicting source_sheet cadence require review rather than silent reassignment.
Count only represented inventory obligations within the authorized scope; do not invent missing months/quarters or multiply all branches by 12/4 without approved coverage/master rules.

Proposed consistent basis for ALL FOUR circled cards (approve this whole contract):
| Card | Within each branch-period obligation |
|---|---|
| Visited Branch | Any valid inventory end date (start if end missing) strictly before server today |
| Remaining Branch for visit | No passed visit; Planned if any valid current/future inventory end date, otherwise Not yet scheduled |
| Submitted Report (initial) | Any initial submission evidence, including a report later closed |
| Final / Close Report | Any closed-report date; late subtotal counts an obligation once if any close is late |

Visited beats future/undated duplicates only INSIDE the same obligation, never across periods.
Visited + Remaining = eligible represented obligations; Remaining = Planned + Not yet scheduled.
Keep today's/in-progress inventory unvisited, last-day rule for multi-day inventory, no visit/submission inferred from CLOSED alone.
Keep initial and final independent when legacy initial evidence is absent. Exclude daily activities, H.O, RD and Leave.
Keep existing area/company/type/status/auditor/text/effective-user scope and persistence. Same scoped inputs must agree across the three workspaces.
Partial-month selections must not erase undated quarterly obligations or count a quarter twice. Exact overlap/status-filter evaluation order is a planning review item; no silent broadening of staff/permission scope.

## UI and scope
Retain four cards, order, colors and current responsive layout; no redesign or chart/dashboard/export rewrite.
Supporting text must explain monthly Ocampos / quarterly SW totals so All months is not mistaken for globally unique branches.
Use escaped disclosure for excluded/unresolved rows when necessary. Do not claim the screenshot's 67/1/2/54 are corrected expected totals without the matching actual inventory dataset and scope.
Charges is a read-only mapping reference; do not change Charges transactions, company masters or business ownership.

## Tech stack and project structure
Existing PHP 8.2/XAMPP + mysqli, vanilla JS/CSS; no new dependency.
`helpers/audit_calendar.php`: KPI aggregation and narrowly related inventory filtering.
`audit_calendar.php`: scope handoff, shared KPI text/disclosure and sentinel if later patched.
`helpers/charges_entry_catalog.php`, `helpers/audit_branch_catalog.php`, `helpers/charges_monitoring.php`: existing mapping references; inspect/reuse applicable helpers.
`tasks/calendar-tc-kpis/kpis.test.php`: extend existing isolated fixture after implementation authorization; preserve legacy assertions.
`assets/audit_calendar.css` / `.js`: inspection dependencies; change only if the approved plan needs them.
Canonical spec: repo `SPEC-calendar-kpi-cadence.md`; shared copy: vault `plans/audit-calendar-kpi-cadence-spec.md`. Keep older approved specs/history intact, supersede only the KPI identity after approval.

## Code style
Preserve each file's actual line endings; targeted changes only, no whole-file rewrite. Reuse acal_* and existing tc_* conventions.
Existing source style:
```php
$code = strtoupper(trim((string) $r['branch_code']));
$kpis = acal_kpis($rows);
```
Aggregate in PHP helpers; no client-side second calculation or generic new metrics framework.

## Commands (later implementation stage, not run for this spec)
```powershell
& 'C:\xampp\php\php.exe' -l helpers/audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -d zend.assertions=1 -d assert.exception=1 tasks/calendar-tc-kpis/kpis.test.php
node --check assets/audit_calendar.js # only if changed
git diff --stat
git diff --check
```
No application build required. No browser testing, DB migration or live upload authorized.

## Testing strategy: maximum three groups, once per relevant revision
1. Cadence: Ocampos Jan+Feb visited = 2; SW Jan+Feb in Q1 = 1, Q1+Q2 = 2; same-period duplicates/staff = 1. Stock Control split follows group despite shared 2LOG company. Preserve year separation and legacy KPI consumers.
2. Scope/workflow: same branch visited Jan but undated Feb remains one visited + one remaining for Ocampos. Check selected-month/quarter overlap, CHECK/blank/unknown metadata, report/close per obligation, date boundaries and daily exclusion, with synthetic fixtures only.
3. Static/delivery: changed PHP/JS lint, targeted diff/line endings/security review; when implementation is authorized, backup-first noncumulative Desktop ZIP with Filipino README, hashes, prerequisite baseline, cache/sentinel and no SQL unless separately approved.

## Boundaries
- Always: inspect exact source/callers, preserve effective-role scope, validation, CSRF, escaped output, prepared-query conventions, unrelated edits and legacy dashboard/rail/export consumers.
- Ask first: approve this spec, then separately review the technical plan and tasks before implementation; schema/data/permission/payment changes, dependencies and expanded scope need explicit authorization.
- Never: browser testing without request; deploy, commit, delete or rewrite inventory/Charges data; infer live installation or expected totals from ZIP names or screenshot alone.

## Success criteria and open review items
Business-group cadence drives the shared cards; duplicates collapse only within branch-year-month/quarter. All four share a clear unit and reconcile where defined; mappings handle Stock Control without company-only guesses.
Approve/revise: all-four cadence, represented-obligation denominator, scheduled-period identity/off-period treatment, partial-month quarterly scope, and unresolved-mapping disclosure.
No new Excel needed to establish this rule. Latest workbook or equivalent scoped inventory export is needed for exact source/mapping exceptions and numeric reconciliation if it differs from previously inspected workbook evidence.

## Current checkpoint
Latest actual application patch remains V2.786 local/Desktop packaged, hosting baseline unverified. New screenshot shows four cards but does not establish installed version/hash. V2.785 broader edit plan remains incomplete.
This turn: source/spec documentation only; no runtime edits, fixture execution, syntax test, browser, app/live DB, package or deployment.
Next: John reviews this saved spec; stop before technical planning/tasks/implementation per invoked SDD skill.

## Source reconciliation update - 6 November 2026
John supplied `C:/Users/John Joshua/Downloads/#02_CALENDAR  (1) (1).xlsx` and confirms actual system is HOSTING at `https://ordesk.ocamposfinejewellery.com/audit_calendar.php`; local DB is a different diagnostic dataset, not actual hosting state.
Exact workbook SHA256 `2ed6b2111242203d8c5dd6c741b8e5ad2fda0be9a4d145d20b537009a5ab8bcd`. 742 source inventory rows contain 13 company labels; parser reads 729, ignores 13 monthless rows. Of parsed rows, 35 CLOSED/NOT OPEN are excluded by existing policy, leaving 694 active versus 699 hosting screenshot slots.
Company/period conflicts and absence of initial-submission evidence prevent final hosting KPI targets. Do not invent missing Stock Control periods or silently correct company mappings. No new KPI cards; computation only within the existing four.
Detailed evidence, provisional source-only totals, separate local diagnostics, checks and limits: vault `plans/audit-calendar-kpi-cadence-reconciliation.md`, authored local `.work/calendar_kpi_cadence_spec/RECONCILIATION.md`. PHP diagnosis lint and read-only local snapshot passed; workbook unchanged. No application edit, hosting read, import/schema change, browser test or deployment.
Next: review the approval summary above, then prepare the technical plan after approval; that plan must include comparing actual hosting inventory export and required submission evidence against this exact workbook before final numeric acceptance. A hosting URL alone is insufficient; credentials are not requested. Earlier wording that placed export before all planning is superseded by this proposed review sequence.

## Approval receipt and current next step
6 November 2026, John: spec approved; requested technical plan. Draft plan: `tasks/calendar-kpi-cadence/plan.md`, shared vault `plans/audit-calendar-kpi-cadence-plan.md`. Older draft/review-pending wording is historical; the approved eight-point summary governs requirements.
Technical choices in the plan await review; no Phase 3 execution checklist or application implementation started. Hosting reconciliation and final numeric acceptance remain outstanding. Root tasks and the V2.786 execution record are preserved.

## Implementation receipt
6 November 2026 (Claude): implemented as V2.787 with simplifications John approved (see vault NEXT.md). Local/Desktop packaged, not deployed.
