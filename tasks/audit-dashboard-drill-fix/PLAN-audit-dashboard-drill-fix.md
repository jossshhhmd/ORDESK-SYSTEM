# PLAN: Audit Dashboard drill fixes (V2.894)

Source: `SPEC-audit-dashboard-drill-fix.md` (APPROVED 2026-11-19, all assumed answers accepted, Better idea 1 adopted).
Scope: MVP 1-5 only. No SQL, no schema, no permission change (access stays `$repKpi !== null` for fun/hod/H.O/Onsite, every viewer for brd/acc), no payment, no delete. Line numbers verified 2026-11-19 against the working tree.

## Architecture decisions
- A1 Parsers live in PHP `helpers/audit_schedule_kpi.php` as two pure functions (testable in check.php without DB): `ask_ho_place($text)` and `ask_branch_matcher(array $branches)` / `ask_match_branch($text, $re)`. `ask_kind()` is NOT changed (Calendar/History meaning stays).
- A2 Branch list = `acal_dash_branch_rows($dbSum)` (the same rows as `DATA.br`). Computed once into `$dbBr`, passed to `ask_kpi_data()` and reused for `DATA.br`.
- A3 Matched daily rows get `k='ONS'` plus `b,a,c,g` from the branch row. JS `kpiCalc` then counts them with no new branch; dedupe stays `r.id|r.dt`. JS inventory rows resolve ids the same way as daily rows: `pids` -> `RN[up(name)]` -> `n:NAME`.
- A4 Trend: the panel markup stays but gets `hidden`; `report()` skips hidden panels. Download Report already drops `panel.hidden` (dashboard_report_export.js:943, :3295); the open-report handler (js:1432) only un-hides `.acal-tabpanel`, so trend stays hidden.
- A5 View All on `fun`: a flag `VALL` shows the existing `hod` + `brd` drill sections under `fun` (they already sit after `fun` in `#acalDrill`, php:1327). No markup move, so the existing check S1-20 regex still matches. Each section's Back/crumbs work from its own `data-drill` key, not only `OPEN`.

## Tasks (in order)

### T1 PHP parsers + branch-work marking (ordesk-build, S)
Files: `helpers/audit_schedule_kpi.php` 16-34, 37-53.
- Add `ask_ho_place($text)`: strip leading `H.O` / `HO` / `Head Office` (case-insensitive, optional dot) and a separator (` - `, `-`, `:`), cut at the first ` / `, trim, collapse spaces, Title-case for grouping; empty -> `'H.O (place not recorded)'`.
- `ask_ho_parse()` keeps its output and adds `'pl' => $out['secs'] ? '' : ask_ho_place($text)` on every return path (incl. the early return at :19).
- Add `ask_branch_matcher(array $branches)`: map `strtoupper(b)` -> `['b','a','c','g']` (first row per code wins), one regex `/(?<![A-Z0-9])(CODE1|CODE2|...)(?![A-Z0-9])/i` with `preg_quote`, codes sorted longest first (MM1-045 before MM1, MM12 never matches MM1). Return `['re' => ..., 'map' => ...]`, `re = ''` when no codes. `shortcut: one alternation regex, chunk it if the roster grows past ~2000 codes`.
- Add `ask_match_branch($text, array $m)`: leftmost match (= first branch in the text, Open Q2) -> branch row or null.
- `ask_kpi_data($conn, array $years, array $branches = [])`: build the matcher once; at :48-50, when `$kind === 'ACT'` and a branch matches, set `k='ONS'` and add `b,a,c,g`. HO rows unchanged apart from `pl`.
Check: `php -l`; T6 check.php S1/S2.

### T2 Call site + version (ordesk-build, XS)
Files: `audit_calendar.php` 1265, 1286-1290, 1346, 547, 1365; `audit_time_off.php` (css `?v=`).
- Move the `$repKpi = ... ask_kpi_data($conn, $repYears) ...` line (1265) to just after `$dbBo` (1287), add `$dbBr = !empty($dbBo['available']) ? acal_dash_branch_rows($dbSum) : [];` and pass `$dbBr` as the 3rd argument. Keep the exact `$repKpi = $canManage && ... ? ask_kpi_data(...) : null;` shape (old check S1-21).
- 1346 `'br' => ... acal_dash_branch_rows($dbSum)` -> `$dbBr` (no second build).
- 1339: trend panel gets `hidden` (`<?php echo $w === 'trend' ? ' hidden' : ''; ?>` on the section). Labels at 1248 stay.
- `?v=2.893` -> `?v=2.894` for audit_calendar.css/js (547, 1365) and audit_time_off.php css.
Check: `php -l`; old check.php S1-20/21/26.

### T3 JS data: Onsite + H.O places + trend skip (ordesk-ui, S)
File: `assets/audit_calendar.js`.
- 968 KD add: pass `{secs:r.secs,pl:r.pl,b:r.b,a:r.a,c:r.c,g:r.g}`.
- 969 inventory: ids = `r.pids` if non-empty, else `(r.p||[]).map(n=>RN[up(n)]||'')` with name kept, so `add(id,name,...)` falls back to `n:NAME`. One `staffKey` is already inside `add()` (id or `n:`+up(n)); do not add another.
- 1076 act series: add `'ONS'` (SLAB `aONS:'Branch work'`, SCOL green `#1f9d63`, at 956/957) so matched daily rows do not drop out of Daily Activities; `aACT` stays "Other activity".
- New tiny helper `hoSecs(r)` = `r.secs&&r.secs.length?r.secs:[[r.pl||'H.O (place not recorded)','',''],]`; use it at 1160 (ho) and 1169/1170 (hod, fun `co`). In hod level 2 when the picked dept is a fallback place (rows with no `secs`): label = `r.dt`, staff list = names, sort newest first.
- 1280 `report()`: skip `if(p.hidden||s&&s.hidden)continue;` (p = panelOf(w)). `heads()` 1128 keeps working (panel exists).
Check: `node --check assets/audit_calendar.js`; T6 S3 static asserts.

### T4 JS drill: View All, brd area chart, no jump (ordesk-ui, M)
Files: `assets/audit_calendar.js` 1111-1125, 1174-1175, 1256, 1264-1271, 1277, 1286-1287; `audit_calendar.php` 485 (acal_rep_head View All button: for `fun` render label "Show H.O and Onsite" + `aria-expanded="false"`).
- `let VALL=false`; View All click (1277): if `viewall==='fun'` toggle VALL, un-hide/hide `dsec('hod')` + `dsec('brd')` (DR reset to top level), set label "Show/Hide H.O and Onsite" + aria-expanded, then `drawDrill`. Other panels: today's behavior. `openDrill()` resets VALL=false.
- `drawDrill`: loop over open sections (`DRILL[OPEN]` plus hod/brd when VALL); crumb root = `KNAME[card]` with card = OPEN for the main section, `ho`/`ons` for extras. Before render store `sec.getBoundingClientRect().top`; after render `window.scrollBy(0, newTop-oldTop)` if it moved (fix R5 jump).
- Back (1287) and drill-to (1286): read `sk` from `t.closest('[data-drill]').dataset.drill`; Back at top level of an extra section = VALL off (hide extras, focus the View All button).
- brd area level: `renderW` (1256) draws the chart (no early return), then appends `brTable()`; `model` brd (1174) when `DR.brd.area`: vis -> one row per branch `{bvis:b.d.size}`; rem -> one row per Company `{brem:n}`. `brTable()` drops the Area column. `lvHtml` returns '' at area level.
- Onsite staff-days total line in the brd section when VALL: `Onsite staff-days: N` from `kpiCalc('fun').ons` (cov-data-scope `<p>`).
Check: `node --check`; manual (John): Back from each level, `?kpi=` reload, View All twice.

### T5 CSS fit (ordesk-ui, XS)
File: `assets/audit_calendar.css` 1229 area.
- `.mk .acal-dsec>*{min-width:0}`; `.mk .acal-brt td,.mk .acal-brt th{white-space:normal;overflow-wrap:anywhere}`; table stays inside `.cov-values-scroll` (664, already overflow-x:auto).
Check: no horizontal page scroll at 1280/390 px (John, manual).

### T6 check.php (ordesk-test, S)
New `tasks/audit-dashboard-drill-fix/check.php` (in-memory, no DB, same `ok()` style as the old check). Max 3 scenarios:
- S1 matcher: codes [MM1, MM12, MM1-045]: "Inventory MM1-045" -> MM1-045; "inv mm12 today" -> MM12; "MM1 and MM12" -> MM1 (leftmost); "Training", "Meeting with HR", "MM123" -> null.
- S2 H.O place: "H.O - Treasury" -> Treasury; "HO - treasury" -> Treasury; "H.O ACCOUNTING" -> Accounting; "H.O" -> "H.O (place not recorded)"; "H.O - Payroll / Reason: x" -> Payroll; master text `H.O - Dept · Sec / Reason: R` -> secs filled, pl ''.
- S3 static: trend panel rendered `hidden`; report() skips hidden panels; pdays uses `RN[up(` fallback and passes `b:r.b` from KD; dedupe key `r.id+'|'+r.dt` unchanged; `?v=2.894`.
- Old `tasks/audit-calendar-dashboard-kpis/check.php` 59-60: version pin moves `2.893` -> `2.894` (same strictness, follows the bump; not a weakening).

### Final (main, one batch)
`php -l helpers/audit_schedule_kpi.php audit_calendar.php audit_time_off.php tasks/audit-dashboard-drill-fix/check.php`; `node --check assets/audit_calendar.js`; `php tasks/audit-dashboard-drill-fix/check.php`; `php tasks/audit-calendar-dashboard-kpis/check.php` (all old checks pass). One rerun on failure.

## Checkpoints
- After T1-T2: php -l + new check S1/S2 + old check pass.
- After T3-T5: node --check + full check batch.

## Impact / Heads-up
1. Personnel (`pons`, `ppres` js:1164) + Daily Activities (js:1155, series 1076) -> matched daily rows move ACT -> ONS -> `aONS` added so Daily totals stay; Present unchanged (ONS already counts as work) -> checked in code.
2. Old check S1-20/21 regexes + S3 version pin (old check.php 20, 21, 59-60) -> moving the `$repKpi` line / bumping `?v=` -> keep the exact shape; update only the version pin.
3. `for(w in W)` loops (`heads` 1128, `report` 1280), `ORDESKAcalRedraw`, ResizeObserver 1278 -> hidden trend must not null-deref -> panel markup kept, only `hidden`.
4. Drill controller (openDrill/drawDrill/Back, `?kpi=` URL, card aria-pressed) -> extra sections under View All -> Back uses the section's own key; VALL not stored in URL (reload shows fun only) -> manual check.
5. `ho` panel (Visits tab) + fun `co` grouping share `hoSecs()` -> "Section not recorded" becomes the place label; H.O totals must not change (same staff-day keys) -> compare card total vs sum of hod level-1 bars.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| Daily employee ids not in the roster id space -> same person counted twice | Med | ids come from `acx_rows` employee_id, roster ids from the same employee table; S3 asserts the shared key; John checks one staff on a live day |
| Short codes (e.g. "SM") match ordinary words | Med | whole-token + case-insensitive is the approved rule; listed for John, no extra rule now |
| Multi-year (Yearly) mode: branch list is the selected year only | Low | same as DATA.br today; noted |

Not in this patch: Calendar chip label (js:156-162), name/alias matching, coordinator "unmatched entries" note, trend code removal.
