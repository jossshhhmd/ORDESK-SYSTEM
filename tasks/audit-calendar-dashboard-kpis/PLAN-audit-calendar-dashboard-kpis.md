# PLAN: Audit Calendar Dashboard - Assignment and Branch KPIs
Source: SPEC-audit-calendar-dashboard-kpis.md (APPROVED 2026-11-19). D1-D8 override the MVP text. No code yet.
Schema change: NO. Permission change: NO (reuse `$repKpi` gate, audit_calendar.php:1260). Payment: NO. Nothing here needs John approval unless an Open question answer changes that.

## Architecture (reuse, no new engines)
- Charts: the existing W panel engine in assets/audit_calendar.js (`W`, `DEF`, `seriesOf`, `model`, `drawW`/`renderW`, `drawPlot` = Charges geometry, `ctx` = shared label engine, 3D extruded default via `base()` L972). New panels are new `W` keys, nothing else.
- Period: existing PER-PANEL core (L979-996: `PERS`, `use(w)`, `perHtml(w)` = Monthly/Quarterly/Yearly + checkbox + All/Clear, default Monthly/All). KPI strip uses the existing small picker `buildPer()` (L1205, key `kpi`, needs `#acalPerBody`/`#acalPerCap`/`#acalPerBar` in the markup).
- Filters (D5): one filter state per panel key, exactly like `PERS`: `RFS[key]={a,c,g,f,t}` (Area, Company, Group SW/OCAMPOS, Date From/To). `use(w)` also points the global `rF` at `RFS[w]`, so `repRows`/`inRange` keep working unchanged. Controls render inside each panel's Graph Options right after Period (`fHtml(w)`), and inside the KPI strip picker for key `kpi`. No page-level bar (vault "Period is PER PANEL").
- Panel keys: `fun` Functional Assignments, `fap` Summary per Audit Personnel (shares `fun`'s period+filter: `use('fap')` = `use('fun')`), `hod` H.O Assignment drill, `brd` Branch drill (Onsite / No. of Branch / Visited / For Visit), `acc` Accomplishment. `fun fap hod` exist only when `DATA.kpi` (coordinators); `brd acc` for every dashboard viewer.
- Branch data for JS: server emits `br` = one row per roster branch-period from the SAME `acal_tc_summary` used for `$dbBo` (L1281) so cards match Branch Overview at default filters.
- Drill (D8): inline `<section data-drill="...">` blocks under the cards, server-rendered `hidden`, one open at a time. Level lists are real `<button>` rows under the chart (no SVG click targets, no drawers). Back button per level; filter/period kept because state lives in `RFS`/`PERS`, not in the level.
- URL: `?kpi=fun|ho|ons|br|vis|rem|acc` via `history.replaceState` on view=report (L814 reads `kpi` only when workspace=branches, so no clash). Unknown value = default.

## Tasks (ordered; B = backend / ordesk-build, U = UI / ordesk-ui)

### T1 (B) Branch-period rows helper - helpers/audit_calendar.php after `acal_branch_overview` (~L1383-1440, find its closing `}`/`}`)
Change: add `if (!function_exists('acal_dash_branch_rows')) { function acal_dash_branch_rows(array $summary) }` -> list of `['b'=>code,'g'=>SW|OCAMPOS,'y'=>year,'p'=>'Q1'|'M3','m'=>start month 0-11 (from group 'month'-1),'a'=>area,'c'=>company,'v'=>0|1 (visited),'d'=>visit dates (keys of visit_dates),'s'=>staff names of the visit rows]` from `$summary['groups']`. Staff names: read the same field `acal_report_rows` (L1843) uses for physical counters; do not add a query. Returns [] when `tc_target` is null.
Check: php -l; check.php S2 (distinct `b` == `acal_branch_overview()['total']`, distinct `b` with any `v` == `visited`).

### T2 (B) Report rows carry branch + group - helpers/audit_calendar.php `acal_report_rows` L1843-~1890
Change: Grep the row array; if no branch code / group key, add `'b' => abc_normalize_branch_code(code)` and `'g' => acal_branch_group(code)` (static-cached, no extra query). Skip any key already present.
Check: php -l; check.php S3 greps `'g' =>` in acal_report_rows.

### T3 (B) Wire data - audit_calendar.php L1247-1260, L1280-1281, L1315
Change: (a) `$repPanels` L1247-1258 add `fun` ['Functional Assignments','H.O + Onsite staff-days'], `fap` ['Summary per Audit Personnel','Staff-days per staff'], `hod` ['H.O Assignment','Staff-days per department and section'], `brd` ['Branches','Visited vs for visit branches'], `acc` ['Accomplishment','SW per quarter, Ocampos per month']. (b) L1281 split into `$dbSum = acal_tc_summary(...)`; `$dbBo = acal_branch_overview($dbSum, ...)` (same args). (c) `$repJson` L1315 add `'br' => !empty($dbBo['available']) ? acal_dash_branch_rows($dbSum) : []`, `'brNote' => $dbBo['available'] ? '' : ($dbBo['reason'] ?? '')`. Keep JSON_HEX_* flags. Assignment data stays only in `kpi` (already null for non-coordinators).
Check: php -l; check.php S1.

### Checkpoint A (after T1-T3): php -l batch; check.php S1+S2 pass; page loads with old strip still there (data only).

### T4 (U) KPI strip + drill host markup - audit_calendar.php L1292-1306 (replace the coverage strip; keep L1293-1294 unavailable card for the branch part)
Change: `<section class="panel adjustment-kpi-panel ordesk-kpi-panel acal-kpis" data-report-name="Audit KPIs">` with the existing `.kpi-head > .kpi-cap` structure (download-report check S2 + `fitKpi` depend on it) and `<details id="acalPerBar"><summary>Change period</summary><div id="acalPerBody"></div><div id="acalKF"></div></details><span id="acalPerCap">`.
Row 1 (only `if ($repKpi !== null)`): `<button type="button" data-kcard="fun|ho|ons" aria-pressed="false">` Functional Assignment / H.O Assignment / Onsite Assignment, sub "staff-days" (D1). Row 2 (all viewers): `<a data-kcard="br" href="$dbLink('')">` No. of Branch, `<a data-kcard="vis" href="$dbLink('visited')">` Visited Branch, `<a data-kcard="rem" href="$dbLink('remaining')">` Branch for Visit, `<button data-kcard="acc">` Accomplishment ("SW Q3 82% · Ocampos Oct 75%"). Repeat-visited card removed (D3). Initial numbers: branch cards from `$dbBo`, assignment cards "—" (JS fills). Every value via `acal_h()` / `number_format`.
Drill host `<div id="acalDrill">`: `section data-drill="fun"` (panels `fun` + `fap`), `"ho"` (`hod`), `"ons|br|vis|rem"` one section `data-drill="brd"` (`brd`), `"acc"` (`acc`); each `hidden`, own `data-report-name`, head = `<button type="button" class="btn sm" data-drill-back>Back</button>` + `<nav aria-label="Drill path" data-crumbs>`; `brd` head also `<a href="$dbLink('visited'|'remaining')" data-bo-link>Open in Branch Overview</a>` (JS swaps href). Panels use the same markup as L1308 (`acal_rep_head($w,...)` + `[data-qk]` + `[data-box]`). `fun fap hod` sections only when `$repKpi !== null`; show `$repKpi['notice']` (`acal_h`) above row 1 when set (SPEC MVP 6).
Check: php -l; check.php S1 (7 labels, `$dbLink('visited')`/`('remaining')` present, `'repeat'` card gone, row 1 + `fun|fap|hod` inside `$repKpi !== null`).

### T5 (U) Per-panel filter state - assets/audit_calendar.js L979-1016, L1061-1071, L1086, L1225-1229
Change: `RFS` per key (`kpi`,`fun`,`hod`,`brd`,`acc` + existing PKEYS, default `{a:'All',c:'All',g:'All',f:'',t:''}`), `use(w)` sets `PER` and `rF` (`fap` -> `fun`). Add `fap fun hod brd acc` to `PKEYS` (`fun fap hod` only when `DATA.kpi`). `fHtml(w)` = Date From/To inputs + Area/Company selects (options from ROWS `a`/`c`) + Group switch All/SW/Ocampos, `data-fw`/`data-fk`; `buildOpts` appends it for the new keys only (existing panels unchanged). `change` handler: `data-fw` -> `use(w); rF[k]=value (date regex as L1229)` -> `perChanged(w)`. `repRows` ROWS filter adds `(rF.g==='All'||r.g===rF.g)`. `syncContext` L1071 lists per-panel Period + filters of visible panels (report header filters, replaces the hard-coded "All" from L1263 at runtime).
Check: node not assumed; check.php S3 static greps (`RFS`, `use` assigns `rF`, `data-fw`).

### T6 (U) KPI math + cards - assets/audit_calendar.js L966-971, L1072-1075 (+ new fn near L1061)
Change: `pdays()` ONS add carries `a,c,g,b` from the inventory row (harmless for `per`). One pure `kpiCalc(key)` used by cards, `fun`, `fap` and export: `ho` = distinct (staff, date) of `pdays()` k=HO passing period/date + Company (section company `secs[i][2]`); `ons` = distinct (staff, date) k=ONS passing period/date/Area/Company/Group; `fun = ho + ons`; branch: filter `DATA.br` by period (Monthly: OCAMPOS month in picked months, SW quarter containing any picked month - D6; Quarterly: OCAMPOS month's quarter or SW quarter picked; Yearly: `y` picked) + Area/Company/Group; `nb` = distinct `b`, `vis` = distinct `b` with any `v`, `rem = nb - vis`; `swP`/`ocP` = visited / target branch-periods per group (`pc()`), unknown group never present (server roster drops it). `repKpis()` rewritten to fill `[data-kcard]` values (strip key `kpi`) instead of `#acalRepK`.
Check: check.php S3 greps `fun:` uses `ho+ons` from `kpiCalc` (no second formula).

### T7 (U) New W panels + drill controller - assets/audit_calendar.js L972-973 (DEF), L1026-1032 (W/ROWHEAD), L1048-1053 (seriesOf), L1092-1120 (model), L1129-1131 (ctx pct), L1192 (VLAB/VUNIT), L1208-1211, L1241
Change: DEF `fun:base({gby:'per'})`, `fap:base({order:'size'})`, `hod:base({order:'size'})`, `brd:base({gby:'area',order:'size'})`, `acc:base({axis:'percent'})` (all extruded by `base`). W: `fun` series `pho`/`pons` (H.O / Onsite), Group by Period/Area/Company/SW-Ocampos; `fap` rows = staff (name + ID, initials badge; roster has no photo) with series pho/pons, table extra columns Total + Branches visited, sorted Total desc, footer total = card `fun` (D7); `hod` level 0 rows = Departments, level `DR.hod=dept` rows = its Sections (+ staff names in the values table); `brd` level 0 = Visited vs For Visit, level 1 (`st`) = Areas, level 2 (`area`) = Branches table (Branch | Area | Company | Group | Date visited | Staff, or "Not yet visited"); `acc` rows = periods, series SW % / Ocampos % (treat like qtr `cov` in `ctx`). Level lists = `<button type="button" data-drill-to>` rows (label + value) under the chart.
Controller: click on `[data-kcard]` (for `<a>` only plain left click, no modifier keys, so links still open Branch Overview) -> unhide its section, hide others, `aria-pressed`/`.on` on the card, set start level (`ons|br` -> brd L0, `vis` -> brd L1 st=vis, `rem` -> brd L1 st=rem), `replaceState ?kpi=`, then `renderW` its panels (avoids the hidden 640px fallback). `data-drill-back` pops one level, at L0 closes the drill. Crumbs text updates. On load: whitelist `?kpi`; default open = `fun` for coordinators, none for others. `report()` skips panels inside hidden drill sections.
Check: check.php S3 greps `data-drill-back`, `replaceState`, whitelist array.

### T8 (U) CSS + cache - assets/audit_calendar.css L1215-1221 (old `.acal-cov` grid), audit_calendar.php L547 and L1334
Change: `.acal-kpis` grid: row 1 three cards, row 2 four (<=1320px 2 cols, <=600px 1-2 cols), button cards reset to card look, `.on`/`[aria-pressed=true]` active ring, focus-visible outline, reduced-motion; drill head (Back + crumbs + link) flex wrap; level list buttons full-width rows. Remove the `.acal-cov` rules only if Grep shows no other user (Branch Overview uses `.tc-coverage`, keep it). Bump `audit_calendar.css?v=2.889` -> `2.893`, `audit_calendar.js?v=2.887` -> `2.893`; Grep other pages that include these two assets and bump the same.
Check: check.php S3 asserts both ?v= values.

### T9 (B) tasks/audit-calendar-dashboard-kpis/check.php (new; in-memory fixtures, no DB, nothing to drop)
- S1 Static PHP: 7 card labels; `$dbLink('visited')` + `$dbLink('remaining')`; no `'repeat'` dashboard card; assignment row + `fun|fap|hod` sections inside `$repKpi !== null`; `ask_kpi_data` still only behind `$repKpi`; no new `echo` of a raw variable in the touched block (every value through `acal_h`/`number_format`/`(int)`).
- S2 Parity: build a 3-branch fixture (1 SW visited Q1 in March, 1 SW not visited, 1 OCAMPOS visited Oct) -> `acal_tc_summary(rows, '2026-12-31', roster)` -> assert distinct `b` of `acal_dash_branch_rows` == `acal_branch_overview()['total']`, visited equal, visited + for visit == total, March SW visit lands in Q1.
- S3 Static JS/CSS: `RFS` + `use` sets `rF`; single `kpiCalc` used by cards and `fun`; `data-drill-back`; `?kpi` whitelist; ?v= bumps; then `php tasks/audit-calendar-download-report/check.php` still all PASS.
Check: `php -l` on audit_calendar.php, helpers/audit_calendar.php, check.php in ONE command + ONE `php check.php` run.

### Checkpoint B (end): one php -l batch + check.php; John tests on localhost (no browser runs by agents).

## Heads up (area -> risk -> how the plan handles it)
1. Branch Overview deep links `?kpi=visited|remaining` (L814, L1282) -> new cards could drop them -> kept as real `href` on Visited / For Visit (+ "Open in Branch Overview" in the drill); repeat-visited dashboard link dropped per D3 (Branch Overview still accepts `repeat`). Checked.
2. Permission `ask_kpi_data()` -> `acd_require_manage()` (audit_schedule_kpi.php:38) -> assignment cards/panels only when `$repKpi !== null` / `DATA.kpi`; `br` holds branch codes, dates and counter names already shown to all viewers in Branch Overview. Checked (confirm in Open Q2).
3. Global `rF` (L1016) feeds every existing panel -> per-key `RFS` defaults to All, so trend/area/aud/tim/qtr/ons/ho/per/act/chg behave as today; the dead `acalF*` handlers stay inert. Not checked panel by panel.
4. Download Report deck (dashboard_report_export.js skips `[hidden]` panels, L943/3295; `fitKpi`/`.kpi-cap` asserts) -> only the open drill prints, KPI section keeps `.kpi-head/.kpi-cap`; export JS not touched; old check re-run in S3.
5. Hidden-panel redraw (ResizeObserver L1209, `ORDESKAcalRedraw`) -> charts in hidden drill sections would draw at 640px -> `report()` skips hidden drill panels, controller redraws on open.

## ASCII preview - desktop
```
Inventory Dashboard                                   [Download Report v]
[Overview] [Areas & QTR] [Reports] [Team] [Visits]
Audit KPIs  Monthly - all 12 months - All areas      [Change period v]
[ Functional 412   ] [ H.O 130          ] [ Onsite 282          ]
  staff-days          staff-days at H.O     staff-days on inventory
[ No. of Branch 96 ] [ Visited 71 ] [ For Visit 25 ] [ Accomplishment ]
  target branches      >=1 visit      no visit yet     SW Q3 82% | Oca Oct 75%
+- Functional Assignments --------------------- [Back]  Graph Options -+
|  ## ## ## ##  (H.O / Onsite, 3D extruded, labels above)            |
|  JAN FEB MAR APR ...                           Period values (12)   |
+- Summary per Audit Personnel ----------------------------------------+
| JD Juan Dela Cruz 1023 | H.O 14 | Onsite 31 | Total 45 | Branches 9 |
| Total                  |    130 |       282 |      412 |            |
```

## ASCII preview - mobile
```
Inventory Dashboard  [Download v]
[Overview][Areas..]  (scroll tabs)
Audit KPIs     [Change period v]
[ Functional 412            ]
[ H.O 130   ] [ Onsite 282   ]
[ Branch 96 ] [ Visited 71   ]
[ For Visit 25 ] [ Accompl.  ]
  SW Q3 82% | Oca Oct 75%
[Back]  Onsite > Visited > NCR
[ BR-014  NCR  Oct 3  J. Cruz >]
[ BR-022  NCR  Not yet visited >]
```

## Open questions for John (assumptions used until answered)
1. SPEC Q5 / D5: ASSUMED each panel's Area / Company / SW-Ocampos filter narrows ONLY its own panel (the strip filter narrows the strip incl. No. of Branch / Visited / For Visit). At default (All) the numbers equal Branch Overview; once narrowed they differ on purpose. Confirm.
2. D4: ASSUMED only the 3 assignment cards + their drills are coordinator-only; the 4 branch cards stay visible to every dashboard viewer (they replace the coverage strip everyone sees today). Or hide all 7 from non-coordinators?
3. H.O has no Area / branch group: ASSUMED Area and SW/Ocampos filters do not narrow H.O (a note says so); Company narrows H.O by the section's company. OK?
4. A staff with H.O and Onsite on the same day = 1 H.O + 1 Onsite staff-day (Functional = sum, per D1). OK?
5. Default drill open = Functional Assignment for coordinators (so the report always has the breakdown), none for others. OK?
6. Yearly mode on branch cards covers the selected Year only (roster is built for that year, L790-791).

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| `use(w)` now swaps `rF` too; a missed `use` call reads another panel's filter | Med | every `repRows`/`model` already starts with `use(w)`; S3 grep; John localhost test of old panels |
| Branch card numbers drift from Branch Overview | Med | same `$dbSum` + S2 parity assert |
| Report deck / Excel shape changes (new sections, hidden drills) | Med | no export JS change, `.kpi-cap` kept, old check re-run |
