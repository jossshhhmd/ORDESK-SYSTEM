# SPEC: Audit Calendar Dashboard - Assignment and Branch KPIs (DRAFT)
Status: APPROVED by John 2026-11-19 (with D1-D8). No plan, no code yet. Decisions D1-D8 override the MVP text where they conflict.

## Goal
Show the Audit team's workload on the Audit Calendar > Dashboard (`audit_calendar.php` report workspace, "Inventory Dashboard", ~L1238-1300) as one KPI set:
Functional Assignment = H.O Assignment + Onsite Assignment, plus branch accomplishment (SW quarterly, Ocampos monthly). Add a filter with the same design as the
Charges / Adjustment dashboards. All KPIs and their breakdown chart(s) also appear in Download Report (PNG / PDF / Excel).

## Users
- Audit TC, Audit Manager, System Admin (coordinators; today `$repKpi` gate at audit_calendar.php:1260 = `$canManage && (ordesk_is_admin() || ordesk_can_manage_audit_personnel())`).
- Other Audit Calendar dashboard viewers: see branch KPIs only (see Open question 4).

## Data definitions (proposed; all data exists, NO schema change)
| KPI | Proposed definition | Source |
|---|---|---|
| H.O Assignment | One staff-day whose activity kind is `HO` | `ask_kpi_data()` days, `ask_kind()` (helpers/audit_schedule_kpi.php:7-14, 37-53) over `acx_rows()` = `audit_cal_daily_activities` + `audit_cal_native_daily` with corrections |
| - per Department / per Section | Parsed from native H.O text "H.O - Dept · Sec" | `ask_ho_parse()` (audit_schedule_kpi.php:17-34); section master `audit_cal_master_items` HO_SECTION (department, label, company) via `aci_section_rows()`; imported "H.O" rows have no section -> "Unspecified" |
| Onsite Assignment | One staff-day on a branch inventory (physical counter, past days only) | JS `pdays()` 'ONS' rows (assets/audit_calendar.js:967-969): `audit_cal_inventories` date span x assigned staff ids (`pids`) |
| Functional Assignment | H.O Assignment + Onsite Assignment (same unit) | sum of the two above |
| No. of Branch | Unique target branches of the year | `acal_branch_overview()` `total` (same as current "Total branches", audit_calendar.php:1281) from `acal_tc_roster()` (helpers/audit_calendar.php:1335-1377) |
| Visited Branch | Target branches with at least one past count | `acal_branch_overview()` `visited` |
| Branch for Visit | Target branches with no visit yet | `acal_branch_overview()` `remaining` |
| Accomplishment (SW / Ocampos) | Visited branch-periods / target branch-periods, per group: SW per quarter (Q1-Q4), Ocampos per month | `acal_tc_summary()` groups keyed `GROUP|code|year|period` (helpers/audit_calendar.php:1268-1327) |
| Breakdowns | Date From-To, QTR, Month, Year, Area, Company, SW / Ocampos | inventory row `area`, `company`; branch group from `acal_branch_group()` (V2.787, :1186); H.O company from section master `company` |

## Drill-down flow (John, 2026-11-19: "the boxes are the KPIs; click = its own dashboard")
The 7 boxes are KPI cards. Clicking a card opens its dashboard INLINE under the cards (no drawer/overlay; one open at a time; card shows active state; URL `?kpi=` so it can be linked/back).
- Functional Assignment -> overall dashboard: everything, H.O + Onsite together (totals + chart).
- H.O Assignment -> Total H.O dashboard: total, then per Department chart/table, then per Section chart/table.
- Onsite Assignment -> Total Onsite dashboard: overall first (Total Visited Branch/Section vs Total For Visit Branch/Section).
  - "View all visited" button -> list of the specific branches/sections visited.
  - "View all for visit" button -> list of the specific branches/sections not yet visited.
- No. of Branch / Visited Branch / Branch for Visit / Accomplishment -> same pattern (summary + "View all" list); reuse Branch Overview list rows where possible.
- Filters (page-level, apply to every card and drill-down, per paper): Period Date From & To, Per QTR, Per Month, Per Year, Per Area, Per Company, SW, Ocampos.

## MVP (build now)
1. Filter bar on the Dashboard: reuse `acal_filter_bar(['js' => true, ...])` (audit_calendar.php:430-, renders `#acalRepF`) with Area, Company, Staff, Date From / To.
   The JS already reads `acalFArea`, `acalFCo`, `acalFAud` and `rF.f / rF.t` (assets/audit_calendar.js:1068-1075, latent since the old bar was removed). No new filter engine.
   Period (Monthly / Quarterly / Yearly + checkbox list + All / Clear, default Monthly / All) stays PER PANEL (vault rule "Period is PER PANEL", V2.766); the KPI strip gets its own small picker.
2. Overview tab, KPI row 1 (3 cards): Functional Assignment | H.O Assignment | Onsite Assignment.
   KPI row 2 (4 cards): No. of Branch | Visited Branch | Branch for Visit | Accomplishment (SW / Ocampos, two values in one card: "SW Q3 82% · Ocampos Oct 75%").
3. One new panel "Functional Assignments" (Charges bar, 3D extruded default + Bar style, label above with halo, shared label engine): series H.O vs Onsite; Graph Options "Group by" = Period / Department / Section / Area / Company / SW-Ocampos. Axis per Charges rule (Q1-Q4 / January... / year).
4. Existing "Head Office Visits" and "Onsite Visits" panels (Visits tab) stay; their Group by already covers Department / Section / Company / Area.
5. Download Report: new KPI strip + panel get `data-report-name` so the existing deck picks them up; Excel sheet with the numbers; report header filters (audit_calendar.php:1263, now hard-coded "All") show the real filter.
6. Empty / unavailable states: no daily activities set up -> show the `ask_kpi_data` notice; no roster -> existing "Branch coverage unavailable" card.

## Later (not now)
- Per-auditor accomplishment targets, saved KPI targets, drill-down list behind each assignment card.
- Onsite "Section" (warehouse sections) unless John confirms it exists (Open question 2).
- Removing the Branch coverage % / Repeat-visited cards (kept until John decides).

## Acceptance criteria
- Functional = H.O + Onsite on screen, in PNG/PDF and in Excel, for every filter combination.
- No. of Branch / Visited / For Visit equal the Branch Overview numbers for the same year and filters (Visited + For Visit = No. of Branch).
- Accomplishment SW counts one per branch per quarter, Ocampos one per branch per month; unknown group rows are not counted (same as V2.787).
- Default view: Monthly / All periods; All / Clear work; panel period choice mirrors into Download Report.
- Non-coordinator viewers never trigger `acd_require_manage()` errors; assignment cards hidden or replaced by a notice for them.
- All UI text English. `php -l` clean; new `tasks/audit-calendar-dashboard-kpis/check.php` passes; existing `tasks/audit-calendar-download-report/check.php` still passes.

## Impact / Heads-up
- Branch Overview deep links (`?kpi=visited|remaining|repeat`, audit_calendar.php:814, 1282) -> renaming/replacing cards breaks the links -> checked (grep); keep `$dbLink` on the new branch cards.
- Coverage parity -> the Dashboard clears all filters before `acal_branch_overview` (audit_calendar.php:1280, V2.879) so it matches Branch Overview; a new Area/Company filter changes that -> checked; decide in Open question 5.
- Permission -> `ask_kpi_data()` calls `acd_require_manage()` (audit_schedule_kpi.php:38); assignment KPIs for all roles would throw -> checked; keep the `$repKpi` gate.
- Latent filter JS (`repFilters`/`filterText`/`repKpis`, audit_calendar.js:1068-1075) -> re-adding the ids re-activates old filtering on every panel (trend, area, aud, tim, qtr) -> not checked panel by panel.
- Download Report deck (`assets/dashboard_report_export.js`, `data-report-name`, `tasks/audit-calendar-download-report/check.php` 12 asserts) -> new section names / Excel columns may break asserts or page split -> not checked.

## Suggestions (bug-preventing, optional)
- Compute every KPI from one JS function shared by the cards, the panel and the Excel export, so screen and report cannot disagree.
- Show "Unspecified section" for imported H.O rows instead of dropping them, so Department totals still add up to H.O Assignment.
- Add one assert to the check: Functional == H.O + Onsite and Visited + For Visit == No. of Branch.

## UI preview (desktop)
```
Inventory Dashboard                                  [Download Report v]
[Overview] [Areas & QTR] [Reports] [Team] [Visits]
+ Filters  2026 - All areas - All companies - All staff     Reset ------+
| Area [All v] Company [All v] Staff [All v] From [    ] To [    ]      |
+-----------------------------------------------------------------------+
Assignments   Period: (Monthly) Quarterly Yearly  [x]All ... [All][Clear]
[ Functional 412 ] [ H.O 130            ] [ Onsite 282            ]
  H.O + Onsite      staff-days at H.O       staff-days on inventory
[ No. of Branch 96 ] [ Visited 71 ] [ For Visit 25 ] [ Accomplishment  ]
                                                      SW Q3 82% | Oca Oct 75%
Functional Assignments          Group by [Period v]  Graph Options  CSV
  ##  ##  ##  ##   (H.O / Onsite, Charges 3D bars, labels above)
  Jan Feb Mar Apr ...                         Period values (12)
```
## UI preview (after clicking Onsite Assignment)
```
[ Functional ] [ H.O ] [*Onsite 282*] ...cards...
Total Onsite Assignment                         (inline, under cards)
[ Visited Branch/Section 71 ]  [ For Visit Branch/Section 25 ]
  chart: Visited vs For Visit by Period/Area/Company/SW-Ocampos
  [View all visited]  [View all for visit]
  -> table: Branch/Section | Area | Company | Group | Date visited | Staff
```

## UI preview (mobile)
```
Inventory Dashboard   [Download v]
[Overview][Areas..] (scroll tabs)
[Filters v] 2026 - All areas
Period [Monthly v] [All][Clear]
[ Functional 412          ]
[ H.O 130 ] [ Onsite 282  ]
[ Branch 96 ] [ Visited 71 ]
[ For Visit 25 ] [ Accompl.]
  SW Q3 82% | Oca Oct 75%
Functional Assignments  [Options]
  ## ## ## (scroll x)
```

## Better idea (max 3)
1. RECOMMENDED: Accomplishment card shows a small SW-by-quarter / Ocampos-by-month mini bar row under the % so the gap per period is visible without another panel.
2. Make each assignment card clickable to open the Visits tab pre-grouped (H.O -> Department, Onsite -> Area) instead of building new drill-down lists.
3. Put the 7 KPI cards on a new "Summary" tab and leave Overview untouched (zero risk to current coverage cards and deep links).

## Files to touch (expected)
- `audit_calendar.php` report section ~L1247-1300 (filter bar call, KPI rows, panel key, report filters L1263).
- `assets/audit_calendar.js` (KPI calc, panel `DEF`/`OPT` entries ~L973-1032, filter wiring L1068-1075).
- `assets/audit_calendar.css` only if the 3+4 card rows need a grid tweak; bump `?v=`.
- New `tasks/audit-calendar-dashboard-kpis/check.php`.
- No change expected: `helpers/audit_schedule_kpi.php`, `helpers/audit_calendar.php`, `assets/dashboard_report_export.js`.
- Schema change: NO. Permission change: NO (reuse `$repKpi` gate).

## Decisions (John, 2026-11-19) - override anything above that conflicts
- D1 Unit: 1 assignment = 1 staff x 1 day (H.O and Onsite). Labels must read plainly, e.g. "staff-days".
- D2 H.O = Department + Section from the HO_SECTION master list John provided (aci_section_rows). Onsite = the branch roster (all branches, acal_tc_roster). No "section" on Onsite; card/list labels say "Branch".
- D3 Old Branch coverage strip (coverage %, Total, Visited, Remaining, Repeat-visited) is REPLACED by the 7 cards from the paper. Keep `?kpi=visited|remaining` links on Visited / For Visit; repeat-visited link is dropped (Heads up).
- D4 Visibility: Audit TC, Audit Manager, System Admin only = existing `$repKpi` gate. No permission change.
- D5 Filters: EACH drill-down dashboard has its OWN filter, like Charges Report (Period Monthly/Quarterly/Yearly + checkbox All/Clear, default Monthly/All, Date From/To, Area, Company, SW/Ocampos). No single page-level bar (vault rule "Period is PER PANEL" kept). Mirror into Download Report.
- D6 Accomplishment follows the selected period(s). Quarters = 3 months (Q1 Jan-Mar ... Q4 Oct-Dec); a SW count in March counts for Q1. SW = % of SW branches counted once in each quarter; Ocampos = % counted once in each month.

- D7 Functional Assignment dashboard adds "Summary per Audit Personnel": one row per staff (photo/name, ID) | H.O staff-days | Onsite staff-days | Total | Branches visited; sorted by Total desc; footer total = card total; same per-panel filter; chart (Charges bar, H.O vs Onsite per person) + table; also in Download Report + Excel.

- D8 Step-by-step drill (John 2026-11-19): H.O card -> Departments (total per department) -> click a department -> its Sections (staff-days per section, staff who went). Onsite card -> Visited / For Visit -> click -> Areas -> click an area -> its Branches (visited date + staff, or "not yet visited"). Each level has a Back button and keeps the filter.

## Open questions
Answered 2026-11-19: drill-down = click card -> its own inline dashboard (see Drill-down flow); all questions below answered by D1-D6.
0. Filter UI: one page bar (Date From/To, Period Monthly/Quarterly/Yearly picker, Area, Company, Group All/SW/Ocampos) — OK, or keep period per panel (current vault rule)?
1. What is ONE assignment: a staff-day (proposed), one schedule row / inventory, or one section-day (current H.O Visits panel unit)? Onsite and H.O must use the same unit for the sum to mean anything.
2. "Visited / For Visit Branch/Section": is "Section" the H.O section (then H.O also needs visited / for-visit, which has no target list today) or a branch section (warehouse)? No onsite section field exists in `audit_cal_inventories`.
3. Do the current Branch coverage cards (coverage %, Repeat-visited) stay, merge into row 2, or go away?
4. Who sees the assignment cards: coordinators only (current `$repKpi` rule) or every dashboard viewer (would need a permission decision)?
5. Should the new Area / Company filter also narrow No. of Branch / Visited / For Visit (breaks parity with Branch Overview), or only the assignment KPIs?
6. Accomplishment: % of visited branch-periods for the selected period(s), or for the current quarter (SW) / current month (Ocampos) only? And is "Date From / To" a page filter or a per-panel range?
