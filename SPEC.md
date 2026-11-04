# Spec: Audit Calendar > Dashboard - Charges-style period (Monthly / Quarterly / Yearly + checkbox picker) (draft v1, not approved)

Source: John's 4 Nov 2026 request + screenshot (Auditor Workload panel). Previous TC-cleanup spec kept at `.work/staff_calendar_v2765/SPEC-tc-cleanup-draft-v1.md`.
Single capability (period control on the Dashboard workspace) -> no capability map (Phase 0 skipped).

## Objective
Users: Audit / Team Coordinator / Admin viewing `audit_calendar.php?view=dashboard` (workspace `report`, titled "Inventory Dashboard").
Every panel on that page - **Inventory Trend, Area Coverage, Auditor Workload, Report Timeliness, QTR Report** + the KPI strip - must use the same period control as Charges / Adjustment dashboards (vault `rules/dashboard-standard-universal.md`):
- Period mode **Monthly / Quarterly / Yearly**, default **Monthly**.
- **Charges-style checkbox picker** (Months or Quarters, with **All** / **Clear**), default **All**.
- Axis labels: Monthly = January...; Quarterly = Q1-Q4 (existing `MS` / `Q#` labels).
- **Download Report** (PNG / PDF / Excel) mirrors the same mode + selection.
- Charts keep the Charges bar design (3D extruded default, label above with halo) - already in place, do not redesign.

## Findings (verified in code)
- Today only **Inventory Trend** has period options: `DEF.trend.period` (m/q) + `per:{m,q}` selection and the "Compare periods" All/Clear checklist (`assets/audit_calendar.js:593, 616, 648, 716, 734, 746`). Area, Auditor Workload, Timeliness, QTR have **no period control** - they always aggregate the whole year (rows come from `acal_report_rows`, each row has month `r.m` 0-11).
- Panel Graph Options are per panel (`OPT[w]`, saved in `acal_rep_opts2`); filters (Year/Area/Company/Auditor) are page-wide (`rF`, `#acalRepF`).
- Dashboard has no Yearly mode: the Year filter is a single-year select (`#acalFYear`).
- Charges reference implementation: `assets/adjustment_overview.js` `state.pmode` / `state.psel` (lines ~266-460, 1365-1398).
- Download Report reads the same `OPT` / `rF` (`assets/dashboard_report_export.js`, `#acalDlBtn`) - to be confirmed in Plan.

## Proposed behaviour (decision needed - see Open Questions)
Recommended: **one page-level period bar** (above the KPI strip, beside the Year/Area/Company/Auditor filters) that drives *all* panels: `Monthly | Quarterly | Yearly` + checkbox list. A row is included when its month `r.m` falls in the picked months (or in the picked quarter). Per-panel Trend "Compare periods" is replaced by this shared control (its saved `per` migrates to the page control).
- **Monthly:** 12 checkboxes January-December, default all.
- **Quarterly:** Q1-Q4, default all.
- **Yearly:** all selected Years as bars (needs a multi-year picker; see Open Question 2).
- All / Clear buttons; Clear = nothing selected shows empty state, not an error.
- Panel sub-text shows e.g. "Monthly - 3 of 12 months".
- Stored with the existing prefs key (new key, e.g. `acal_rep_period`), so old saved options don't break.

## Tech Stack
PHP (XAMPP, mysqli), vanilla JS/CSS, MySQL. No new dependencies, **no schema change**.

## Commands
- Lint: `php -l audit_calendar.php` (every PHP file touched)
- JS check: `node --check assets/audit_calendar.js` (+ `assets/dashboard_report_export.js` if touched)
- Run: `http://localhost/monitoring_system/audit_calendar.php?view=dashboard`
- Report harness: headless Download Report with `ordesk_ro=1` only (memory: report-test-harness). No browser/UI automation.

## Project Structure
- `audit_calendar.php:670-730` - Dashboard markup (`acal_rep_head`, panels, filters)
- `assets/audit_calendar.js` - OPT/DEF, `W` panel defs, row aggregation (~640-720), export
- `assets/audit_calendar.css` - period bar / checklist styles (reuse Charges `.gchk`, `.gmini` classes)
- Bump `?v=` cache-bust on css/js links. Patch folder to Desktop; update vault `NEXT.md` after the patch.
- Check patch number before naming (memory: check numbers).

## Code Style
Match existing compact JS, e.g. filter helper:
```js
const inPeriod=r=>PER.mode==='y'||(PER.mode==='q'?PER.sel.q:PER.sel.m)?.includes(PER.mode==='q'?Math.floor(r.m/3):r.m)!==false;
rs=rs.filter(inPeriod);
```
English-only UI text; reuse the Charges checklist markup; no new libraries.

## Testing Strategy
- `php -l` + `node --check` clean.
- Small node self-check of the period filter: rows in Jan/Apr/Nov -> Monthly[Jan]=1 row, Quarterly[Q2]=1 row, Clear=0 rows, All=3.
- Three named scenarios on localhost (John): (1) default Monthly/All equals today's numbers, (2) Quarterly Q1 only changes every panel + KPIs, (3) Download PNG/Excel matches the on-screen selection.
- Do not weaken existing checks.

## Boundaries
- Always: English UI; keep Year/Area/Company/Auditor filters working; keep Charges bar design; mirror in Download Report; php -l; vault + NEXT.md update.
- Ask first: Yearly semantics, moving Trend's own period control, any schema/permission change, commit/deploy.
- Never: touch other workspaces (Calendar / Schedule Monitoring / Records), other roles' access, other modules' dashboards; no commit/push without approval.

## Success Criteria
1. Dashboard shows a Monthly/Quarterly/Yearly control with checkbox picker + All/Clear, default Monthly/All.
2. With default settings every panel and KPI equals current numbers (no regression).
3. Changing period/selection updates **all 5 panels + KPI strip** consistently.
4. Download Report (PNG, PDF, Excel) reflects the same mode and selection, with period named in the header/filters.
5. Axis labels: January... / Q1-Q4.
6. `php -l`, `node --check` clean.

## Decisions (John, 4 Nov 2026)
1. **One shared page-level period bar** for all panels. (yes)
2. **Yearly = Charges standard** (vault `rules/dashboard-standard-universal.md`, V2.718): axis label = the year; picker lists years (All/Clear); each checked period has its own as-of end date - ongoing period = today, **future periods disabled**; Download Report mirrors mode, checked periods and as-of scope. Needs the Year filter to allow multi-year on this page (years come from `$repYears`).
3. **Non-time panels (Area, Auditor Workload, Timeliness, QTR) split bars per checked period, side by side** like Charges (Quarterly default side by side). UI must stay clean: legend shows periods, Graph Options keeps a Compare strip.
4. KPI strip follows the period selection. (yes)
5. Trend's own "Compare periods" removed; its saved `per` migrates to the shared bar. (yes)

## Open Questions
1. TC cleanup spec (Records KPIs/chips) is separate and stays parked; confirm it is not part of this patch.
2. Auditor Workload (10 auditors x up to 12 months) gets crowded: OK to auto-switch to summed (filter-only) above 4 checked periods, with a hint? (proposal)

---
## Revision v2 (4 Nov 2026, John: remove top picker + fix Quarterly checks)
### Objective
1. Remove the top "Summary period" bar (Monthly/Quarterly/Yearly + month checkboxes + All/Clear) from the Audit Dashboard. Each panel keeps its own Period in Graph Options.
2. Fix Graph Options > Period > Quarterly: Q1-Q4 checkboxes must toggle in every panel (Trend, Area Coverage, Auditor Workload, Report Timeliness, QTR Report).
### Findings
- Top bar = `buildPer()` (`assets/audit_calendar.js:~768-770`, mount `#acalPerBar` in `audit_calendar.php`) + `per-row/per-note` CSS; it also drives the KPI cards via `PERS.kpi`.
- Per-panel picker = `assets/audit_calendar.js:676`; change handler `~:787`. Quarter ids are 0-3 and `node .work/audit_period_v2766/period.test.js` passes, so the data logic is OK. The Q-check failure is in the DOM/event layer (suspects: picker re-rendered by `buildOpts` inside `perChanged` while the `<details>` popup is open; `.gchk` tile CSS; label/checkbox hit-area). Root cause NOT yet reproduced.
### Open decision
- KPI cards lose their period control. Proposed: cards follow Monthly/All of the selected Year (full year). Confirm.
### Success criteria
- No "Summary period" text/bar in page, Download Report preview, or exported context (`syncContext` "Summary cards" row removed).
- In all 5 panels: click Q1..Q4 toggles each, count text "n of 4 quarters" updates, chart redraws, All/Clear work, survives reload.
- `php -l` on changed PHP; period.test.js passes.
### Boundaries
Always: English UI, Charges bar design untouched. Ask first: any schema/permission change. Never: weaken tests.

---
## Revision v3 (John: keep the control, move it INTO the KPI cards panel, compact)
Supersedes v2 point 1 and the "Open decision". The Summary period control is NOT removed: it is relocated and shrunk.
### Design (interface-design + frontend-ui-engineering + better-layout/accessibility; Charges look, English only)
- The KPI strip becomes one card with a slim header row: left = small title "Summary" + live caption ("Monthly · all 12 months"), right = one compact **Period** button, same look/placement as the panels' **Graph Options** button.
- Button opens a small popover (same `<details class="gopt">` pattern, closes on outside click/Esc) holding: Monthly/Quarterly/Yearly segmented switch, compact checkbox chips (months wrap 6x2, quarters 4x1), All / Clear, "n of N months".
- Closed state is ~36px high, so the page loses the whole 160px bar; cards stay in the existing 6-column grid.
- Removed: separate `#acalPerBar` section and its note paragraph (note shortened into the popover footer: "Showing 2026. Change the Year filter for another year.").
- Responsive: header wraps at <=640px, popover max-width 92vw; chips >=32px touch target; focus-visible, aria-pressed/aria-expanded kept.
### Success criteria (replace v2 #1)
- No standalone period bar above the cards; control lives in the KPI card header and still drives the 6 cards (`PERS.kpi`), Download Report context, and persists.
- Quarterly Q1-Q4 toggle works in the KPI popover and all 5 panel popovers (same shared fix).
