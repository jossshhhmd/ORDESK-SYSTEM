# SPEC: Retail Dashboard redesign (Administrative Documents > Retail, `permit_files.php?mode=overview`)

Status: DRAFT, awaiting John's approve. No code changed. Builds on V2.909 + V2.910 (BUILT LOCAL); keeps them.

## Goal
John (2026-11-20, live screenshot): "ayusin natin yung UI/UX design neto, sobra dami kasi ng yayare". The page has too much going on. Make the Retail Dashboard read top-down in one pass: context -> filters -> headline numbers -> what needs action -> charts -> detail table. Same data, same totals, fewer and better-ordered blocks.

## Users
Admin Office / Administrative Documents staff who hold `PERMIT_FILES` access: they open the dashboard to see how many branches are compliant, what is missing/expired, and jump into Records. Managers use Download Report for slides.

## Files and line ranges inspected
- `permit_files.php:55-86` header :65, lone KPI tile :69, List of Permits :70-74, Filters `<details>` :77-83 (shared with `mode=history`), `#brContent` :86.
- `assets/branch_records.js` renewalReminderPanel :141, documentBoxes :163, dashboardChart :171, mountStatusCharts :194, summaryTotalsChart :208, uploadsCard :221, mountUploads :244, renderOverview :257-264, downloadReport :366-370, Clear filters :458.
- `assets/branch_records.css` :2 (`.br-filters summary`), :56-59 (dashboard layout + sticky aside), :100-102 (`.br-kpi-link max-width:300px`, permit tables), :103-108 (Documents Uploaded options).
- `lease_of_contract.php:34-41` (loads `branch_records.css?v=2.910`, uses `.br-page-header`, `.br-card`, `.br-form-grid`).

## Problems (ranked)
1. **Duplicate numbers, no hierarchy.** The same 11 totals appear twice: the "Summary Totals" KPI grid (`branch_records.js:208`) and the sticky right-hand "Summary totals" aside (`:263`, CSS :56 `248px` column), plus a third copy of "Number of Branches" in the lone tile (`permit_files.php:69`). Nothing tells the eye what matters first.
2. **Static reference list in prime space.** "List of Permits" (`permit_files.php:70-74`, two full tables) sits above the fold and never changes. It pushes every live number below the first screen.
3. **Empty space / lone tile.** `.br-kpi-link{max-width:300px}` (CSS :100) leaves the rest of the row blank; the tile repeats a number already in Summary Totals.
4. **Filter placement + control.** Filters come after the static list, so users scroll past reference data to filter. The toggle is a `<details><summary>Filters</summary>` text summary, which breaks the "toggles are real buttons" rule.
5. **Section order.** Current: header -> branch tile -> permit list -> filters -> reminder -> Documents boxes -> Summary Totals -> 4 status graphs + Documents Uploaded -> note -> Branch monitoring table, with the aside floating beside it. The action item (reminder) and the drill-down boxes are buried mid-page; the long footnote paragraph reads as noise.

## Proposed information order
Header (context + actions) -> Filter bar (one inline row) -> Reminder (only when needed) -> Summary Totals (single KPI grid, Number of Branches first, links to Records) -> Documents (per-type boxes) -> Charts (Documents Uploaded full width, then 4 status graphs 2x2) -> Branch monitoring table -> Reference: List of Permits (collapsed by default, real button).

## MVP (build now)
1. **Header** (`permit_files.php:65`): keep overline, title, Refresh, Download Report. Add a one-line "Last updated hh:mm" status in `#brMessage` (already exists, only reword when loaded). No new controls.
2. **Filter bar first** (`permit_files.php:77-83`): replace `<details open><summary>Filters</summary>` with a plain `<section class="br-card br-filters" aria-label="Filters">` always visible, laid out as one row (wraps on small screens), Clear filters at the end. Keep class `br-filters` and all `#brFilter*` ids (used by `:458` Clear filters, `filterState`, `restoreView`, `downloadReport :369`). Same markup serves `mode=history`. No toggle needed, so no summary-link problem.
3. **Remove the lone tile** (`permit_files.php:69`) and the `#brBranchCount` write in `renderOverview :263` (guarded by `if(branchCount)`, safe). Number of Branches stays as card 1 of Summary Totals and becomes the link to `permit_files.php?mode=history` (same URL, "View records" text).
4. **One Summary Totals only:** remove the sticky aside from the overview view (`renderOverview :263`, `.br-summary-panel`); its "Document File Totals" values already appear in the Document File Status graph. The dashboard layout becomes a single column (`.br-dashboard-layout` -> 1 column). Keep the click-to-filter behaviour the aside items had by keeping it on Summary Totals tiles (`data-br-point`, already focusable). Download Report: `data-report-card="Summary"` slide goes away with the aside; "Summary KPIs" slide stays (see Open question 3).
5. **Move List of Permits to the bottom** as a reference section collapsed by default, opened by a real `<button class="pf-btn" aria-expanded aria-controls>` ("Show list of permits" / "Hide list of permits"), tables unchanged (`br_permit_reference_list()`). Not a `data-report-card` (unchanged).
6. **Order inside `#brContent`** (`renderOverview :263`): reminder -> Summary Totals -> Documents -> graphs grid (Documents Uploaded first and full width, then the 4 status graphs) -> Branch monitoring. Shorten the footnote paragraph to one muted line under the graphs ("Expiring soon = within 3 months. Updates every 30 seconds.") and move the "Documents with Details" explanation into that tile's `title`/aria description.
7. **States:** existing loading (`Loading…`), error (`#brSetup`, chart fallbacks :174 :222) and empty texts stay; add an empty state for Summary Totals when 0 branches match the filters ("No branches match these filters. Clear filters.").
8. Bump `?v=` on `branch_records.css`/`.js` in `permit_files.php:58,60`, `lease_of_contract.php:34`, and the report link `branch_records.js:370` (same filename, overwrite).

## Later (not now)
- Active-filter chips under the filter bar: nice, but more JS; current selects already show the choice.
- Separate "Reference" tab for List of Permits: needs a new mode/tab and menu wiring; collapsed section does the job now.
- "On file x / y" per permit row (from the earlier spec's Better idea 1): new aggregation.
- Period picker on Summary Totals: status is as-of-today data; only Documents Uploaded is time-based (V2.910 rule).
- Per-series color pickers on status graphs: not requested.

## Acceptance criteria
1. At 1366x768 with sidebar open (293px), the first screen shows header, filter bar and the full Summary Totals grid; no blank half-row next to a lone tile.
2. Every total appears once on screen (no aside, no lone tile); values equal the pre-change values for the same filters.
3. Filters are a visible inline row, no `<details>/<summary>` text toggle; Clear filters resets all selects in both `mode=overview` and `mode=history`.
4. List of Permits is at the bottom, collapsed by default, toggled by a real button with correct `aria-expanded`; both tables render unchanged when open.
5. Number of Branches tile links to `permit_files.php?mode=history`.
6. V2.909 Documents Uploaded (period picker + bar style) and V2.910 status graphs (Charges bar, Bar style, halo labels) work and keep saved choices (sessionStorage keys unchanged).
7. Download Report opens and contains Summary KPIs, Documents, the 4 status graphs and Documents Uploaded, with selects/options stripped as before; no slide for removed blocks.
8. Mobile (<=650px, sidebar collapsed 105px or off-canvas): single column, filter selects stack, KPI grid 2 columns, no horizontal page scroll (tables scroll inside `.br-table-wrap`).
9. Records/Files/Add/Bulk/Exchange modes and `lease_of_contract.php` look unchanged.
10. All UI text English; `php -l permit_files.php` passes.

## Impact / Heads-up
- Download Report clone/strip -> `downloadReport` (`branch_records.js:366-368`) clones every `[data-report-card]` in DOM order and strips `select,.br-docs-options`; reordering changes slide order and removing the aside drops the "Summary" slide -> check slide list/order after build.
- Records/History modes share the filter markup -> `permit_files.php:76` renders filters for every mode except add/files/bulk; `restoreView :161` and `renderFilters` read `#brFilter*`; `:458` clears `.br-filters select` -> keep ids + class, check `mode=history` (Type/Year hidden there).
- `lease_of_contract.php` shares the CSS -> loads `branch_records.css` (:34) and uses `.br-page-header/.br-card/.br-form-grid` (:38-41) -> scope new rules under `body[data-br-mode=overview]` or new classes only; do not edit shared base selectors.
- Report CSS link -> `branch_records.js:370` hard-codes `branch_records.css?v=2.910`; slides reuse `.br-card`, `.br-kpis` -> bump version there too and keep slide-only rules intact.
- Mobile + sidebar -> CSS :58-59 breakpoints assume the aside (`grid-row:1`, 4-col summary list); removing the aside means those rules become dead or must move to the KPI grid -> check 1150/650px and collapsed 105px sidebar.

## Suggestions (bug-preventing, optional)
- `documentFileTotals(a.rows)` is called 5 times in `renderOverview :259`; compute once (also used :260).
- The 30s auto refresh re-renders `#brContent`; keep the List of Permits section outside `#brContent` (as today) so its open state survives refreshes.
- `restoreView` whitelists statuses as literal strings; keep labels as-is when renaming tile captions.

## UI preview
Desktop (sidebar 293px open):
```
| ADMINISTRATIVE DOCUMENTS · RETAIL                    [Refresh] [Download Report] |
| Retail Dashboard   Branch information, yearly documents and supporting files.    |
| Last updated 10:42                                                              |
| [Branch v] [Area v] [Legal company v] [Document type v] [Year v] [Clear filters]|
| ! Reminder: 6 documents expire within 3 months.            View documents ->    |
| Summary Totals                                                                  |
| [Branches 80 ->][Permit types][Required][Existing][Missing][Valid]              |
| [Expired][Expiring soon][With details][Unknown][Active]                         |
| Documents  [Mayor's Permit 41][BIR 2303 ..][Fire ..][Sanitary ..] ...           |
| Documents Uploaded                                   [Graph Options]  (full)    |
| [Total Required Documents]      [Permit Record Status]                          |
| [Document File Status]          [Total Branches]                                |
| Expiring soon = within 3 months. Updates every 30 seconds.                      |
| Branch monitoring (table)                                                       |
| Reference: List of Permits                           [Show list of permits]     |
```
Mobile (<=650px):
```
| ADMIN DOCS · RETAIL          |
| Retail Dashboard             |
| [Refresh] [Download Report]  |
| [Branch v]                   |
| [Area v]                     |
| [Legal company v]            |
| [Type v] [Year v]            |
| [Clear filters]              |
| ! 6 expire in 3 months  ->   |
| [Branches 80][Required 960]  |
| [Missing ..][Expired ..] ... |
| Documents (2-col boxes)      |
| Documents Uploaded (scroll)  |
| status graphs, 1 column      |
| Branch monitoring (scroll)   |
| [Show list of permits]       |
```

## Better idea
1. (Recommended) Headline strip: show only 4 large tiles (Branches, Missing, Expired, Expiring soon) at the top and move the other 7 totals into a "More totals" row below; strongest hierarchy, keeps every number.
2. Filters as a compact bar with a "Filters (2 active)" button that expands inline on mobile only; saves ~4 rows of height on phones.
3. Make the reminder the first thing under the header with a red/amber count chip in the header itself, so the action is visible even before filters.

## Decisions (John, 2026-11-20) - SPEC APPROVED
1. List of Permits = collapsed reference section at the bottom (MVP).
2. Filters: keep as-is, Document type stays on the dashboard.
3. Yes: remove the right-hand "Summary totals" aside and its "Summary" report slide; "Summary KPIs" stays.
4. Use Better idea 1: 4 headline tiles (Branches, Missing, Expired, Expiring soon) + "More totals" row with the other 7 (replaces the 11-tile grid in MVP step 4 / preview).

## Open questions (answered above)
1. List of Permits: collapsed reference section at the bottom (MVP) or a separate "Reference" tab/mode?
2. Do the filters apply to all panels? Today Branch/Area/Company/Year filter every panel; Document type only filters the Documents boxes highlight and Records. Keep as-is (MVP) or hide Document type on the dashboard?
3. OK to remove the right-hand "Summary totals" aside (duplicate) and its "Summary" Download Report slide? (MVP assumes yes; report keeps "Summary KPIs".)
4. Better idea 1 (4 headline tiles + "More totals") instead of the full 11-tile grid?

## Addendum A (2026-11-20) - build to John's canvas design
Source: Design canvas "Retail Dashboard Redesign" (claude.ai artifact Kryu321KKsKH1jMLczMJiL), boards Desktop / Mobile / States. John: "as is" design, minus the items below.
Status: APPROVED by John 2026-11-20 (Export table + pagination removed). Overrides MVP steps 4-6 and Decision 1 where they conflict.

### In scope (all from existing data, no schema change)
1. Header: overline, title, subtitle, live line "Live · last updated hh:mm · refreshes every 30 seconds", Refresh, Download Report (overview only).
2. Tabs (real buttons, role=tab + tabpanel/aria-controls): Overview / Documents / Branches / Expiry (count badge = expired + expiring soon).
3. Filter bar always visible, one row (keeps `#brFilter*` ids, `.br-filters`, Clear filters).
4. Overview: reminder banner -> Summary Totals (Compliance score ring: valid / expiring soon / expired / missing of required, % valid of required; 4 headline tiles Branches, Missing, Expired, Expiring soon, each a button that opens Branches tab filtered; "More totals" row with the other 7) -> Documents Uploaded (period tabs, All/Clear checkboxes, partial note, stat strip Total / Average / Highest / Change vs previous, 3D/Flat, show values, average line, bar color Retail-only) -> Document status by branch heatmap (columns = real catalog types, horizontal scroll, "Highlight problems only", first N branches + link to Branches tab) -> 4 status charts 2x2 -> Expiring next (top 4) + Recent activity (from `branch_record_history`) -> footnote line.
5. Documents tab: Document coverage boxes (on file / branches, %, missing, sort) + List of Permits reference (moved from overview; Decision 1 replaced).
6. Branches tab: Branch monitoring table with score bar, sortable headers, KPI filter chip + Show all, Total row, empty row.
7. Expiry tab: Expiry timeline (expired + next 90 days, filter chips with counts) + Recent activity.
8. "Renew" = link to that record's edit in `permit_files.php?mode=history` (existing route).
9. States board: loading skeleton, empty (no branch matches filters + Clear filters), error (Refresh) and per-chart failure.
10. Download Report: every `[data-report-card]` must still render/clone even when its tab is hidden; slide set = Summary KPIs, Documents, 4 status graphs, Documents Uploaded.

### Removed from the design (John, 2026-11-20)
- Trend deltas and sparklines on KPI tiles, "Trends compare with ..." text (no history snapshots).
- "Target 90% · n points to go" (no target setting); keep only required-documents count.
- Header search box and notification bell (global banner already has notifications; Branch filter covers search).
- Bar color is a Retail-only saved choice, not "saved for all dashboards".
- "Export table" and Previous/Next pagination (Download Report covers export; table shows all rows).

### Acceptance additions
- No invented numbers: every value on screen comes from loaded data for the current filters.
- Tab switch keeps filters; 30 s refresh keeps active tab and Graph Options (sessionStorage keys unchanged + new Retail bar color key).
- Mobile board: tabs scroll/wrap, KPI 2 columns, tables scroll in their box, no page horizontal scroll.
