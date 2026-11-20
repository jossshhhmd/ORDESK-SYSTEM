# PLAN: Administrative Documents (MVP)

Spec: `SPEC-administrative-documents.md` (approved by John 20 Nov 2026: period date = upload `created_at`; Number of Branches follows filters and replaces "Total Branches"). No schema, permission, key, URL or payment change. No task here needs John's approval beyond the spec, except Q1/Q2 below.

Spec note: acceptance line 74 ("Changing filters does not change Number of Branches") contradicts the approved recommendation. This plan follows the approval: the tile follows filters. Dume checks the approved behavior.

## Reuse map (located, do not copy)
| Need | Existing code | Status |
|---|---|---|
| Period picker Monthly/Quarterly/Yearly + checklist All/Clear | `mountPeriods(mount,model,current,changed)` assets/audit_directory_insights.js:245-277, with `PERIOD_MODES/periodDefaults/normalizePeriods/periodChoices/chosenPeriods/periodCaption` :222-243. Markup uses Charges classes `.cov-period-picker*` | internal to IIFE, not exported |
| Charges bar (3D extruded default + Bar style) | `drawBar(svg,style,x1,x2,top,base,fill,attrs,tip,face)` :106-119, `BAR_STYLES` :102, `barStyleOf` :103, `niceScale` :121 (already exported) | internal except niceScale |
| Label above with halo | Charges `placeValueLabel` / `layoutBarLabels` assets/charges_overview.js:151, 165 (halo text attrs :705; Directory draws the same halo at audit_directory_insights.js:437) | internal; export object at charges_overview.js:121 |
| Period row shape `{id,label,full,start,end,state}` | built server-side in helpers/audit_directory_history.php:185-219 (closure, not reusable) | build the same shape client-side from `attachments[].createdAt` (helpers/branch_records.php:209, already in `data.records`) |
| Download Report | Permit Files has its OWN deck: `downloadReport()` assets/branch_records.js:303-308 (clones every `[data-report-card]` into slides). It does not use dashboard_report_export.js | Mirror = clone of the rendered card; strip picker controls in the clone |

Chosen path: widen the two existing `window` exports (one line each) and load those scripts on `permit_files.php` overview only. Zero copied drawing/picker code.

## Tasks

### T1 Rename strings (veronica + karen) - S
Files: permit_files.php:7, 29, 50, 57, 63-65; lease_of_contract.php:33, 38; helpers/access.php:295 (label only); notifications.php:37 (value only); assets/ordesk-live-notifications.js:464, 474; assets/branch_records.js:212, 307 (title + slide h1), 399.
Change: exactly the Rename map in the spec. Keys/URLs/comments untouched.
Check: Grep `Permit Files` over these files = comments only; Grep `PERMIT_FILES` count unchanged vs git HEAD.

### T2 Sidebar group (karen) - S
Files: sidebar.php:2792-2805 (confirm range with Grep `permit_files.php` first).
Change: one `<details class="side-dropdown">` "Administrative Documents", `open` when `sb_is_page("permit_files.php") || sb_is_page("lease_of_contract.php")`; group labels `<div class="side-submenu-group">Retail</div>` + 5 existing links, `<div class="side-submenu-group side-submenu-group-bsr">Properties</div>` + Lease link; delete standalone Lease link 2802-2804. Same `ordesk_can_access_module("PERMIT_FILES")` gate. No new CSS (pattern sidebar.php:1428-1447, 2175-2183).
Check: `php -l sidebar.php`; Grep `lease_of_contract.php` in sidebar.php = 1 link.

### T3 Permit reference list helper (veronica) - XS
Files: helpers/branch_records.php (new function after `br_data` ends, before :548).
Change: `br_permit_reference_list(): array` returning 2 groups `[title, rows[[permit, agency]]]` with the 3 + 5 rows from spec MVP 3. Pure array, no DB.
Check: check.php scenario 2.

### T4 Retail Dashboard header, tile, List of Permits (karen) - M
Files: permit_files.php:53 (`overview` => "Retail Dashboard"), 63 (overline), insert between 65 and 67 (above Filters `<details>`), `mode==='overview'` only; assets/branch_records.css (append); assets/branch_records.js:196.
Change:
- PHP: `<a class="br-kpi-link" href="permit_files.php?mode=history"><span>Number of Branches</span><strong id="brBranchCount">-</strong></a>` + `<section class="br-card br-permit-list">` with two `<table>` (`<caption>` = group title, `<th scope="col">` Permit / Registration | Issuing Agency) looped from `br_permit_reference_list()`, escaped with `htmlspecialchars`. No `data-report-card` on either.
- JS :196: label `'Total Branches'` -> `'Number of Branches'` in `cards` (this is the "replace"; keeps Summary list + Summary KPIs slide). In `renderOverview()` set `$('#brBranchCount').textContent=a.results.length` when present.
- CSS: `.br-permit-list` grid 2 cols, 1 col `<768px`; muted `#5f6f86`; `.br-kpi-link:focus-visible{outline:2px solid #2f62c7}`.
Leave: chart `graph('Total Branches',...)` :198/200 (a chart of complete vs needs review, not the card).
Check: `php -l permit_files.php`; check.php scenario 2 renders 3 + 5 `<tr>`.

### Checkpoint A (after T1-T4): php -l batch; spec acceptance items 1-4, 6, 7, 9.

### T5 Expose shared Charges primitives (veronica) - XS, shared code
Files: assets/audit_directory_insights.js:1316; assets/charges_overview.js:121.
Change: add to `window.ORDESKAuditDirectory`: `drawBar, BAR_STYLES, barStyleOf, mountPeriods, periodDefaults, normalizePeriods, chosenPeriods, periodCaption`. Add `layoutLabels:layoutBarLabels` to `window.ORDESKChargesGraphChoices`. Additive only; no behavior change. Bump `?v=` for both where they load: audit_directory.php:385, 387 and audit_dashboard.php (Grep `charges_overview.js?v=`).
Before editing: confirm both scripts no-op on a page without their panels (read their init / DOMContentLoaded block). If either auto-runs page-wide, STOP and report (do not copy instead).
Check: Grep the export lines; Audit Directory + Charges dashboards unchanged (no logic touched).

### T6 "Documents Uploaded" period card (karen) - M
Files: assets/branch_records.js `renderOverview()` :195-201 (new card inside `.br-graphs-grid` at :200); permit_files.php:58 (add on overview only: `assets/charges_overview.css`, `assets/audit_directory_insights.js` + `assets/charges_overview.js` before branch_records.js, all with their current `?v=`); assets/branch_records.css.
Change: one Charges-anatomy card `data-report-card="Documents Uploaded"`: header + Graph Options `<details>` (Period first via `mountPeriods`, then Bar style `<select>` from `BAR_STYLES`), bars via `drawBar` (default extruded), value labels via `layoutLabels` with white halo, axis January.../Q1-Q4/year. Data: non-superseded attachments of `a.rows` (current filters) bucketed by `createdAt` (`YYYY-MM`). Period model built in JS with the audit_directory_history.php:185-219 shape; `years` = years present in createdAt + current year; default Monthly/All, current year. State per panel in `sessionStorage` (no ORDESKPrefs needed for MVP). Existing Year filter stays; it filters `a.rows` as today.
Check: Dume scenario 3 (bucketing). Manual: Monthly/Quarterly/Yearly, All, Clear ("None selected", empty-state text), Bar style switch.

### T7 Download Report mirror (karen) - S
Files: assets/branch_records.js:303-307.
Change: in the clone also remove `details.cov-options` / `[data-directory-period-picker]` and buttons; keep the rendered SVG and a caption line from `periodCaption` (rendered in the card under the header). Bump the hardcoded `branch_records.css?v=2.742` in :307 to the new version. No change to slide logic.
Check: report shows "Documents Uploaded" slide with the same periods + bar style; no new slide for the tile / List of Permits.

### T8 Cache bump (karen) - XS
Files: permit_files.php:58 (`branch_records.css`, `branch_records.js`), lease_of_contract.php (only if its CSS/JS changed), sidebar.php (none), ordesk-live-notifications.js loader (Grep `ordesk-live-notifications.js?v=`).
Change: overwrite same filenames, bump `?v=` to this patch number.
Check: Grep `?v=` on every touched asset.

### Checkpoint B: one `php -l` batch on all touched PHP + `php tasks/administrative-documents/check.php`.

## Impact / Heads-up
1. Audit Directory + Charges dashboards share audit_directory_insights.js / charges_overview.js -> T5 edits the export lines and may load on a new page -> confirm additive only and init guards; check both dashboards once. (not checked)
2. Download Report (branch_records.js:303) clones every `[data-report-card]` -> tile/List must not carry it; picker must be stripped -> T7. (checked in code)
3. Summary list + statusFromLabel (branch_records.js:160, 200) key on card labels -> "Total Branches" is not in `statusFromLabel`, rename is safe. (checked)
4. Sidebar collapsed (sidebar.php:1563-1568) / mobile and Lease page active state -> group labels hidden when collapsed; `open` must cover both pages. (spec, not checked)
5. Notification label in 3 places (access.php:295, notifications.php:37, ordesk-live-notifications.js:474) + any code comparing the label string -> Grep `"Permit Files"|'Permit Files'` for comparisons. (not checked)
Also: loading charges_overview.css on permit_files.php may restyle shared class names (`.panel`, `.btn`) -> karen scopes markup to `cov-period-picker*` only; if the stylesheet leaks, report instead of overriding.

## Later
- Period-bucketed versions of the existing status charts (Permit Record Status, Document File Status): need a "status as of period end" rule, not in spec.
- Saving period state in ORDESKPrefs (server-side prefs): sessionStorage is enough for MVP.
- Colors picker per series, CSV/View, Compare strip: Charges extras not asked here.
- On-file column, expiry chips, Dorm under Properties: see spec "Later".

## Questions for John
1. Which existing charts become Charges-style? Plan: ONE new "Documents Uploaded" period card + the existing charts unchanged. If John wants the status charts on the Charges bar too (3D, no period), add as T6b (small: swap the flat `rect` at branch_records.js:183 for `drawBar`). Not a blocker.
2. No other blocker. Download Report exists (own deck), so no new report is invented.
