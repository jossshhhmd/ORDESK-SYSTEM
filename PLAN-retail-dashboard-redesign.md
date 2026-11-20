# PLAN: Retail Dashboard redesign, Addendum A (`permit_files.php?mode=overview`)

Source: `SPEC-retail-dashboard-redesign.md`, APPROVED. **Addendum A (spec :124-151) is the source of truth**; it overrides MVP steps 4-6 and Decision 1. Decisions 2-4 hold (filters as-is incl. Document type; aside + "Summary" slide gone; 4 headline tiles + "More totals" 7).
Design reference (layout only): scratchpad `.../project/Main.dc.html` (desktop :18-480) + `States.dc.html`. Dropped per spec :140-145: trend deltas, sparklines, "Trends compare", target line, header search, bell, Export table, pagination, "saved for all dashboards" wording (Main.dc.html:160).
Baseline: V2.911 already built locally (filters section, permit toggle, 4+7 tiles, `#brUpdated`). This plan builds V2.912 on top.
No schema, permission or payment change. No backend change: `br_data()` already returns `history` (`helpers/branch_records.php:239`, `:305`, fields `branch_key, record_key, action, detail, actor_name, created_at`) and attachments with expiry data read by `documentExpiryInfo` (`branch_records.js:105`). If a builder finds a payload gap, STOP and report (do not add columns/queries).
Version: `?v=2.912` everywhere (same filenames, overwrite).

## Architecture decisions
- **Tabs are static PHP, panels are mounts.** Tablist + 4 `role=tabpanel` sections are rendered in `permit_files.php` (overview only). `#brContent` stays the Overview mount (id kept for other modes and `render()`); JS fills `#brDocumentsMount`, `#brBranchesMount`, `#brExpiryMount`. List of Permits becomes static content of the Documents panel, so its open state survives refresh.
- **Active tab = module variable** `activeTab` in `branch_records.js` (no new sessionStorage key); the 30 s refresh (`:470`) re-renders mounts only, never the tablist, so the tab and keyboard focus survive.
- **Hidden tabs use `hidden` on the panel only.** `downloadReport` (`:374`) queries `[data-report-card]` from the whole document, so hidden-panel cards still clone. Only these carry `data-report-card`: Summary KPIs, Documents Uploaded, 4 status graphs, Documents (coverage). Heatmap, Expiring next, Recent activity, Branch table, Expiry timeline do NOT.
- **One data pass:** extend `analytics()` (`:142-152`) to also return per-branch `cells` (typeKey -> 'valid'|'soon'|'expired'|'unknown'|'missing', not-required types absent) + `score` (valid/required %). Heatmap, coverage, score bars, ring all read this; no second computation.
- **Headline tiles are `<button data-br-kpi="all|missing|expired|soon">`**, NOT `data-br-point`, so the global click handler (`:398`) and keydown handler (`:155`) do not navigate them to Records. "More totals" tiles keep `data-br-point` behaviour unchanged.
- **New Retail-only key** `ordesk-permit-bar-color` = JSON `{color,showValues,showAvg}` for Documents Uploaded. Existing keys unchanged: `ordesk-permit-view` (`:160`), `ordesk-permit-docs-uploaded` (`:214`), `ordesk-permit-status-style` (`:165`).
- **Expiry window = existing "Expiring soon" status (3 calendar months)**, same as reminder (`:141`); chips: All / Expired / Within 30 days / 31 days to 3 months. No new 90-day rule (avoids two definitions).

## Tasks (all owner = karen unless noted; veronica = none, no backend work)

### T1 Markup: header, tabs, panels, skeleton, versions (karen)
Files: `permit_files.php:56-86`, `lease_of_contract.php:34`.
Change: comment `patch-v2.912`; `?v=2.912` on `branch_records.css` (:58) and `.js` (:60); subtitle under h1 (overview only, English, from design header); keep `#brUpdated`, Refresh, Download Report. Overview only: `<div role="tablist" aria-label="Dashboard sections" class="br-tabs">` with 4 `<button type="button" role="tab" id="brTab-overview|documents|branches|expiry" aria-controls="brPanel-…" aria-selected tabindex>`; Expiry tab has `<span class="br-tab-badge" id="brExpiryBadge" hidden>`. Order: header -> `#brMessage` -> `#brSetup` -> filters (:68-76 unchanged ids/class) -> tablist -> panels. `#brPanel-overview` wraps `#brContent` (skeleton blocks instead of "Loading…" for overview; other modes keep `<p class="pf-empty">Loading…</p>`). `#brPanel-documents` = `#brDocumentsMount` + the List of Permits section (:79-84 moved inside, unchanged markup/ids). `#brPanel-branches` = `#brBranchesMount`; `#brPanel-expiry` = `#brExpiryMount`. Non-overview panels start `hidden`. Lease: `?v=2.912` only.
Check: `php -l` both; non-overview modes render exactly as before (`#brContent` outside any tabpanel).

### T2 Tab controller + refresh survival (karen)
Files: `assets/branch_records.js:5-6` (state vars), `:29-31` (refresh), `:261-270` (renderOverview split), `:460-470` (listeners).
Change: `let activeTab='overview'`; `showTab(name,focus)` sets `aria-selected`, roving `tabindex`, panel `hidden`; click + ArrowLeft/ArrowRight/Home/End on `[role=tab]`. `renderOverview` writes 4 mounts then calls `showTab(activeTab)` (never rebuilds tablist). Live line in `refresh()` :30: `'Live · last updated '+time+' · refreshes every 30 seconds'`. On fetch failure with `data===null`, overview panel shows error card + Refresh button (reuse `#brRefresh` handler). Expiry badge = count of expired + expiring-soon documents (same list as T7), hidden when 0. `#brClearFilters` (:464) also clears KPI chip and expiry chip state.
Check: switch to Branches, wait 30 s -> still Branches, focus not lost; filters change -> tab kept.

### T3 Overview summary: ring + headline buttons + More totals (karen)
Files: `assets/branch_records.js:142-152` (analytics cells/score), `:207-212` (summaryTotalsChart), `:263-266` (head/more arrays).
Change: compliance ring (inline SVG, `role=img`, aria-label lists counts) from `a.sum('valid'|'soon'|'expired'|'unknown'|'missing')` of `a.sum('required')`, centre = % valid of required, caption "n required documents" (no target). 4 headline tiles become `<button data-br-kpi>`: Branches (`all`), Missing, Expired, Expiring soon -> `kpiFilter=…; showTab('branches',true)`. Keep `data-report-card="Summary KPIs"` once, "More totals" 7 tiles + existing empty state ("No branches match these filters…", Clear filters button). Keep head array literal shape so `head=[['Number of Branches'…]]` stays 4 entries.
Note: ring is record-level (same basis as "Permit Record Status" chart); Expired/Expiring tiles stay document-level (`fileTotals`) as today. See Open question 1.
Check: values equal V2.911 values for same filters; tile click opens Branches with chip.

### T4 Documents Uploaded extras (karen)
Files: `assets/branch_records.js:225-260` (uploadsCard, drawUploads, mountUploads).
Change: stat strip under caption from `AD.chosenPeriods(model,state)`: Total, Average per period (1 decimal), Highest (label + value), Change vs previous (last chosen vs the one before; "n/a" when <2 periods or previous is 0). Partial note when a chosen row has `state==='current'` ("Current period is still in progress."). In Graph Options: keep period picker + existing Bar style select (3D/Flat via `BAR_STYLES`); add "Show values on bars", "Show average line" checkboxes, Bar color group (4 swatch `<button aria-pressed>`, label "Bar color"), all saved in `ordesk-permit-bar-color`. `drawUploads` takes `{color,showValues,showAvg}`: replace hard-coded `'#3b70d9'` (:239), skip label items when `!showValues`, draw dashed avg line + label when `showAvg`.
Check: choices survive refresh and reload; `ordesk-permit-docs-uploaded` contents unchanged in shape.

### T5 Overview: heatmap, 2x2 status charts, Expiring next, Recent activity (karen)
Files: `assets/branch_records.js:261-270` (+ small helper fns placed before :261).
Change: order inside `#brContent`: reminder (:141, add "Open expiry timeline" button -> `showTab('expiry')`) -> Summary -> Documents Uploaded -> heatmap -> 4 status graphs (existing `graph()` calls, unchanged names) -> two-column Expiring next (top 4 of T7 list, each with Renew link) + Recent activity -> one muted footnote line. Heatmap: rows = `a.results` (first 12) + "View all n branches" button -> Branches tab; columns = `visibleTemplates()` names (real catalog, `<th scope=col>` with full name in `title`); cell = status from `cells` (text + colour, sr label); `.br-table-wrap` horizontal scroll; "Highlight problems only" checkbox (module var) dims valid/not-required cells. Recent activity: `data.history` filtered to branches in scope (`branch_key`), excluding `Attachment year assigned`, first 6: action, branch name, actor_name, time; `esc()` everything; empty text "No recent activity for these filters."
Check: heatmap column count = `visibleTemplates().length`; no `data-report-card` on new blocks.

### T6 Documents tab + Branches tab (karen)
Files: `assets/branch_records.js:163` (dashboard branch of `documentBoxes`; records-mode branch untouched), new `branchTableHTML()` replacing the Branch monitoring string inside `:269`.
Change: Documents mount = coverage section `data-report-card="Documents"` (kept once): per template on-file / branches requiring it, %, missing count, sort select (Most missing / Name / Coverage), existing link to `viewURL(t.key)` kept. Branches mount = table: columns per design (Branch, Legal company, Area, Score bar, Required, Existing, Missing, Expired, Soon, Status), header `<button>` sort with `aria-sort` on `<th>` (module vars `sortKey/sortDir`, default score asc), KPI chip row "Showing branches with X · Show all" when `kpiFilter!=='all'`, Total row (score = total valid/required), empty row "No branches match these filters." Hint line "Select a column heading to sort. Score = valid documents out of required."
Check: Total row equals sums; sort survives refresh.

### T7 Expiry tab + Renew link (karen)
Files: `assets/branch_records.js` new `expiryList(rows)` + `expiryHTML()` before `:261`.
Change: list = non-superseded attachments with `documentExpiryInfo(r,a).status` Expired or Expiring soon, sorted by expiry date; row: date, "n days left"/"expired n days ago", branch, document type, status chip, Renew link. Chips with counts: All / Expired / Within 30 days / 31 days to 3 months (module var). Renew href = `'permit_files.php?mode=history&branch='+enc(r.branchKey)+'&type='+enc(r.typeKey)+'&record='+enc(r.key)` (+`&year=` when set) so `viewURL` (:159) keeps `record` focus. Recent activity block reused from T5. Empty: "No expired or expiring documents for these filters."
Check: Renew opens Records with that record first; `mode=history` code untouched.

### T8 CSS scoped + mobile + states (karen)
Files: `assets/branch_records.css` append after `:105` (one V2.912 block).
Change: all new rules under `body[data-br-mode=overview]` or new classes (`.br-tabs`, `.br-tab-badge`, `.br-ring`, `.br-headline`, `.br-stat-strip`, `.br-swatch`, `.br-heatmap`, `.br-expiry-list`, `.br-activity`, `.br-skeleton`, `.br-score-bar`). Do not edit base `.br-card/.br-page-header/.br-form-grid/.br-table` (lease uses them). `<=1150px`: 2x2 charts -> 1 col where needed; `<=650px`: tabs `overflow-x:auto` single row, headline + More totals 2 cols, Expiring/Activity stack, heatmap + tables scroll inside wrap, filter selects stack, no page horizontal scroll. Focus-visible rings on tabs/tiles/swatches; `prefers-reduced-motion` for skeleton shimmer.
Check: 1366 with 293px sidebar, 105px collapsed, 390px mobile (no browser run unless John asks).

### T9 Checks (dume)
Files: `tasks/retail-dashboard-redesign/check.php` (update, never weaken).
Update: S2 version asserts 2.911 -> 2.912 (:32-33, :48); S3 order (:41) -> reminder < summaryTotals < uploadsCard < heatmap < `graph('Total Required Documents'`; `br-documents-panel` now in Documents mount; `#brUpdated` assert (:51) -> `'Live · last updated '`. Add: 4 `role="tab"` with `aria-controls="brPanel-` and 4 `role="tabpanel"`; List of Permits inside `brPanel-documents`; `data-report-card` names in JS = exactly {Summary KPIs, Documents Uploaded, Documents, 4 graph names}; `ordesk-permit-bar-color` present and the 3 old keys still present; Renew href contains `mode=history` and `record=`; heatmap columns built from `visibleTemplates()`; no `Export table`, `Target`, `sparkline`, `saved for all dashboards` strings.
Run (one batch): `php -l permit_files.php lease_of_contract.php tasks/retail-dashboard-redesign/check.php` + `php tasks/retail-dashboard-redesign/check.php`.
Scenarios (max 3, headless, `ordesk_ro=1`, only if John allows a render): (1) overview default: 4 tabs, Overview selected, ring % = valid/required; (2) click Expired tile -> Branches tab with chip, wait for refresh -> still Branches; (3) Download Report with Expiry tab active -> slides = Summary KPIs, Documents Uploaded, 4 graphs, Documents.

## Checkpoints
- After T1-T2: php -l + tabs switch, refresh keeps tab, other modes unchanged.
- After T3-T7: check.php passes; numbers match V2.911 for same filters.
- After T8-T9: mobile/sidebar review, report slides.

## Impact / Heads-up
1. Download Report -> `downloadReport` `:374` clones all `[data-report-card]` in DOM order; Documents slide moves after the graphs (panel order) -> check slide set/order (T9 scenario 3); new blocks must not carry the attribute.
2. Global `[data-br-point]` click/keydown handlers `:155`, `:398` navigate to Records -> headline buttons, heatmap cells, swatches must use other attributes -> check by grep in T9.
3. `#brContent` + filters shared by history/files/add/bulk/exchange (`permit_files.php:68-78`, `render()` `:326`, Clear filters `:464`) -> tablist/panels only in overview, ids kept -> check `mode=history` + `mode=files`.
4. `lease_of_contract.php:34` loads the same CSS -> scoped rules only, version bump -> check lease page unchanged.
5. 30 s refresh `:470` re-renders mounts -> activeTab, sort, chips, Graph Options open state (`uploadUi`, `statusOpen`) and permit list open state must live outside the re-rendered HTML -> T2 check.

## Later (not now)
- Trend deltas/sparklines/target line: no history snapshots or target setting (spec :141-142).
- Remember active tab across page loads: would need another key; module var covers refresh.
- Per-series colours on status graphs: not requested.

## Open questions (defaults used if John does not answer)
1. Ring is record-level (valid/soon/expired/unknown/missing of required); Expired/Expiring tiles are document-file counts, so they can differ. Default: keep both, label ring "of required documents". OK?
2. Expiry tab window: default = existing 3-calendar-month "Expiring soon" rule, not a new 90-day rule. OK?
3. Number of Branches tile: Addendum says it opens the Branches tab (replaces V2.911 link to `mode=history`). Default: follow Addendum.
