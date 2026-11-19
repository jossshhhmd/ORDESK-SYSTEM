# SPEC: Audit Dashboard drill fixes (V2.894 candidate)

Status: DRAFT, waiting for John's "approve". No plan, no code yet.
Builds on: `tasks/audit-calendar-dashboard-kpis/SPEC-audit-calendar-dashboard-kpis.md` (D1 unit = staff-day, D2 H.O = HO_SECTION master, D8 step-by-step drill). V2.893 is live.

## Goal
Make the Audit Calendar Dashboard (Overview tab, `audit_calendar.php` report view + `assets/audit_calendar.js`) match Audit's paper form and show real numbers:
1. Hide the Inventory Trend panel.
2. View All on Functional Assignments shows the H.O Assignment and Onsite Assignment dashboards.
3. H.O Assignment lists every H.O place audit went to, not one "Department not recorded = 911" bar.
4. Onsite Assignment stops showing 0 while Visited Branch = 62.
5. Branch drill keeps a chart at the area level, does not make the page jump, and the branch table fits.

## Users
Audit coordinators (`$repKpi !== null`: admin or audit-personnel manager) for Functional / H.O / Onsite. Every Dashboard viewer for Branches / Accomplishment (unchanged access).

## Decisions (John, 2026-11-19)
- D9 Onsite Assignment = inventory physical counters (inventory rows) PLUS daily entries that are BRANCH WORK. Training, meetings and other non-branch activities do NOT count. One staff on one day counts once (dedupe staff|date across both sources).
- D9a Branch-work detection rule (proposed, server side in `ask_kpi_data()`): a daily row with `ask_kind()` = `ACT` is branch work when its text contains a branch code from the branch masterlist used by Branch Overview (`acal_tc_roster()` codes for the loaded years, same list as `DATA.br[].b`) as a whole token, case-insensitive (word boundaries, so "MM1" does not match inside "MM12"). The matched code is stored on the row (`b`), and the row takes that branch's Area / Company / SW-Ocampos group from the roster. Branch NAME matching is added only if the masterlist carries names (not verified). No match = stays "Other activity" (`ACT`), not Onsite.
- D10 View All on the Functional Assignments panel is where the H.O Assignment and Onsite Assignment dashboards appear.

## Root causes (diagnosis, confirmed in code; not checked against live data)
- R3 H.O: `ask_ho_parse()` (helpers/audit_schedule_kpi.php:17-34) only fills `secs` for text shaped exactly `H.O - Dept · Sec, Sec / Reason: ...` (regex `^\s*H\.O - `, needs ` · `). Imported / older texts ("H.O", "HO - Treasury", "H.O ACCOUNTING") get `secs = []`, so js:1169 puts every one under "Department not recorded".
- R4 Onsite: `pdays()` js:969 builds `ONS` rows only from `r.pids` (`personnel_links.physical`, helpers/audit_calendar.php:1886). Live rows have `physical_by` names (`r.p`, :1878) but no linked ids, so Onsite = 0. Visited Branch (62) reads names (`acal_auditor_names(physical_by)`, :1441), which is why it is not 0. Daily rows are never Onsite (kpiCalc js:1050-1051 checks `k==='ONS'` only), and `ask_kind()` lumps branch work with training/meetings as `ACT`, while the Calendar chip (js:156-162) labels all of them "On-site".
- R5 jump: `renderW` js:1256 replaces the brd chart with `brTable()` (js:1268) at the area level; the page gets shorter, the browser clamps scroll, so the view lands lower (Inventory Trend). `drawDrill` js:1125 focuses Back with `preventScroll` but never restores the section position. Overflow: `.acal-dsec` is a grid (css:1229); grid children default to `min-width:auto`, so the wide table stretches the panel past the viewport and the Staff column is cut.
- R2 View All: js:1277 only opens the panel's Values expander.

## MVP (build now)
1. Inventory Trend hidden: the `trend` panel is not shown on the Overview tab, not listed in Download Report sections (PNG / PDF / Excel), and draws nothing. Code stays (W.trend js:1021, model js:1143, PHP label :1248). No JS error from `report()` / `heads()` looping `W` (panelOf('trend') must not be null-dereferenced). Saved `acal_rep_opts2` / `acal_rep_period2` keys for `trend` are left untouched.
2. View All on `fun` (D10): opens the H.O Assignment (`hod`) and Onsite Assignment dashboards inline under the Functional Assignment section (stacked, below Summary per Audit Personnel), each with its own title, chart, level list, Back. Onsite Assignment dashboard = the Branches drill (`brd`, same as clicking the Onsite card per `DRILL.ons='brd'`) plus an Onsite staff-days total line. The button label becomes "Show H.O and Onsite" / "Hide H.O and Onsite" (real button, aria-expanded). Values expander stays reachable via its own summary. View All on every other panel keeps today's behavior.
3. H.O places (R3): when `secs` is empty, the place = raw text with the leading `H.O` / `HO` / `Head Office` and separator (` - `, `:`) stripped, cut at the first ` / `, trimmed, case-normalised for grouping; empty -> "H.O (place not recorded)". Level 1 bars = master Departments plus these places, together. Click a master Department -> its Sections (today). Click a fallback place -> list of that place: date, staff (one line per staff-day, newest first). Parser lives in ONE place (recommended: `ask_ho_parse()` returns a `pl` field so `check.php` can test it); `ho` panel (Visits tab) uses the same place label instead of "Section not recorded".
4. Onsite (R4 + D9 + D9a): ONS staff-days = (a) inventory rows: `pids`, else each `r.p` name mapped through `RN` (js:960-961) to a roster id, else `n:NAME`; (b) daily `ACT` rows that match a branch per D9a (PHP marks them, e.g. kind `ONS` or a `b` field; unmatched rows stay `ACT` = "Other activity" in Daily Activities and Personnel). Dedupe key = staff|date; the same person must resolve to the same key in both sources (id when known, else upper-cased name). Area / Company / SW-Ocampos filters apply to both sources (daily rows use the matched branch's roster values). Card, Functional sum, Summary per Audit Personnel, Personnel `pons`, and Excel all use this one `kpiCalc` result. The Calendar chip label (js:156-162) is NOT changed in this patch (see Open question 3).
5. Branch area level (R5): clicking an area keeps a chart above the table: Visited -> one bar per branch = visit days (`b.d.size`); For visit -> branches per Company in that area (all For visit branches would be 0 visits). Table below (Branch, Company, Group, Date visited, Staff; Area column dropped since the crumb shows it). No jump: after any level change or Back, the drill section top stays where it was in the viewport (restore scroll or scroll section top into view only if it moved above it). Table fits: no horizontal page overflow at 1280 px and 390 px; long Date/Staff values wrap; the table scrolls inside its own box if still wider.

## Later (not now)
- Linking `physical_by` names to employee ids in the data (fixes pids at the source; data change, needs approval).
- A "Branch" field on daily entries / import column so detection does not depend on free text.
- Section-level "visited vs for visit" for H.O (no target list exists).
- Removing the trend code for good.

## Acceptance criteria
- Overview tab shows no Inventory Trend panel; Download Report section list has no Inventory Trend; console has no error on load, tab change, period change, Graph Options change, resize.
- With live-like data (inventory rows with `physical_by` names and empty `personnel_links`), Onsite Assignment > 0, and Functional = H.O + Onsite on card, chart, Summary per Audit Personnel footer and Excel.
- Daily text "Inventory MM1-045" (a roster code) counts as Onsite with that branch's area; "Training", "Meeting with HR" and texts with no roster code stay "Other activity" and are not Onsite; "MM12" text does not match code "MM1".
- A staff with an inventory count and a branch-work daily entry on the same day counts 1 Onsite staff-day.
- H.O Assignment level 1 has no "Department not recorded" bar when texts carry a place; sum of level-1 bars = H.O card total; "H.O - Treasury" groups under "Treasury"; plain "H.O" goes to "H.O (place not recorded)".
- View All on Functional Assignments shows H.O Assignment and Onsite Assignment inline; clicking again hides them; other panels' View All unchanged.
- Branch drill: Visited > MM1 shows a chart and a table; the section header does not move more than one row after clicking an area or Back; no horizontal page scroll at 1280 px / 390 px; Staff column fully readable.
- `php -l` on changed PHP + one `tasks/audit-dashboard-drill-fix/check.php` run pass (asserts: H.O place parser cases; branch-work matcher cases incl. word boundary; trend panel hidden; Onsite name fallback present).

## Impact / Heads-up (area -> why -> how to check)
1. `for(const w in W)` loops (`heads` js:1128, `report` js:1280) -> a missing trend panel makes `panelOf()` null and breaks every chart -> Grep `in W)` / `panelOf(` callers; hide via `hidden` section or skip list, not by dropping the markup blindly.
2. Download Report (`dashboard_report_export.js:943/3295`, filters `!panel.hidden`) and `ORDESKAcalRedraw` (js:1281 un-hides tabs) -> trend could reappear in PNG/PDF/Excel -> check the section list after hiding.
3. Onsite numbers feed Personnel (`pons`, `ppres` js:1164-1165), Daily Activities (`aACT` "Other activity" js:1155), Summary per Audit Personnel, Functional cards and Excel -> branch-work rows moving from ACT to Onsite change those panels; name vs id keys can double count -> check.php fixture with one staff in both sources; Personnel Present must not change for that staff-day.
4. `ask_kind()` is also mirrored by the Calendar chip (js:156-162) and used by `ask_kpi_data()` only -> changing `ask_kind()` itself would shift Calendar/History meaning -> keep `ask_kind()` as is; add branch matching as a separate step in `ask_kpi_data()`.
5. `ho` panel (Visits tab, js:1159-1161) and `hod` share `secs`; drill controller (`openDrill`/`drawDrill` js:1114-1125, one section open, `?kpi=` in URL) -> parser change shifts both panels; two open sections can break Back, crumbs, URL restore, card `aria-pressed` -> compare H.O totals before/after; test Back from each level and reload with `?kpi=`.

## Suggestions (bug-preventing, optional)
- One `staffKey(id,name)` helper in JS used by pdays() for all sources, so dedupe cannot drift.
- check.php assert: sum of H.O level-1 bars == H.O card; Visited + For visit == No. of Branch.
- Coordinator-only note: "N daily entries had no branch code and count as Other activity" so unmatched branch work is visible, not silently lost.

## UI preview (desktop)
```
[Functional 412] [H.O 130] [Onsite 282]        <- Onsite no longer 0
[No. of Branch 120] [Visited 62] [For visit 58] [Accomplishment]
Functional Assignments ............ [Graph Options] [Show H.O and Onsite v]
  ## ## ## ##  H.O vs Onsite per period
Summary per Audit Personnel  (chart + table)
 -- H.O Assignment ---------------------------------------- [Back]
  ## Treasury  ## Accounting  ## Payroll  ## H.O (place not recorded)
  [Treasury 41 >] [Accounting 33 >] ...
 -- Onsite Assignment > Visited > MM1 --------------------- [Back]
  ## BR-012  ## BR-044  ## BR-101   (visit days per branch)
  | Branch | Company | Group | Date visited | Staff (wraps)   |
```
## UI preview (mobile 390 px)
```
[Functional 412][H.O 130]
[Onsite 282]
Visited > MM1          [Back]
 ##  ##  ##  (bars, names wrap)
 Branch | Date visited | Staff  -> scrolls inside its box, page does not
```

## Better idea (max 3)
1. (Recommended) Put the H.O place fallback AND the branch-work matcher in `helpers/audit_schedule_kpi.php` (PHP), so `ho`, `hod`, Onsite, Excel and check.php share one parser each.
2. Instead of View All revealing two extra sections, show two tabs inside Functional ("H.O Assignment" | "Onsite Assignment") so only one long chart block is on screen.
3. Area level for For visit: list branches as cards grouped by Company with "Not yet visited" instead of a chart of zeros.

## Open questions
1. Unmatched daily text that looks like branch work but has no roster code (typo, branch name only, "INV ANGONO"): stays "Other activity" (assumed, D9a). Should coordinators get the note from Suggestions, or should branch names / aliases also be matched (needs a name list; not verified it exists)?
2. Daily text naming two branches on one day: count 1 Onsite staff-day (assumed, D1) and credit the first matched branch's area?
3. Calendar chip still says "On-site" for training/meetings (js:156-162). Change it to "Other activity" for unmatched texts in this patch, or leave it (assumed: leave)?
4. Branch area-level chart: Visited = visit days per branch, For visit = branches per Company (assumed). Or one bar per branch in both?
5. Onsite Assignment dashboard under View All = the Branches drill + Onsite staff-days total (assumed). Or staff-days per Area / per staff instead?
6. Hide Inventory Trend everywhere incl. Download Report (assumed), or Dashboard only?

## Approval (John, 2026-11-19)
APPROVED. "okay sa lahat ng suggested answers, approve". Open questions resolved:
1. Branch work without a branch code stays "Other activity" (no name/alias matching now).
2. Two branches in one text = 1 Onsite staff-day, credited to the first matched branch's area.
3. Calendar chip "On-site" label left as is (separate patch later).
4. Area-level chart: Visited = visit days per branch; For visit = branches per Company.
5. Onsite dashboard under View All = Branches drill + Onsite staff-days total.
6. Inventory Trend hidden on Dashboard AND in Download Report.
Better idea 1 adopted (recommended default): H.O place fallback + branch-work matcher in helpers/audit_schedule_kpi.php.
