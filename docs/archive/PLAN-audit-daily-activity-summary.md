# Plan: Audit daily activity summary (V2.869)

Spec: `SPEC-audit-daily-activity-summary.md` (APPROVED by John 2026-11-13, see its "## Decisions (approved 2026-11-13)").
Scope = MVP with the decisions applied: card + Download Report live on the **Dashboard** (Schedule KPI group), NOT on Schedule Monitoring. Later items stay out.
No schema, permission, payment, delete, commit or deploy change. English-only UI.
Checks (one batch): `php -l` on touched PHP + `node --check assets/audit_calendar.js` + `php tasks/audit-daily-activity-summary/check.php`.

## Decisions applied (changes vs the SPEC MVP text)
- B moves to the Dashboard: new panel key `act` in the existing Schedule KPI group (`audit_calendar.php:1299-1304`), so Download Report (PNG/PDF/Excel) covers it with zero export changes (`helpers/dashboard_report_export.php:7` stays `['report']`). Schedule Monitoring is untouched.
- Grouped bars (Charges Summary AS IS). X = periods, series = kinds from `ask_kind()` present in the data: `aHO, aACT, aRD, aABS, aLV, aLWP, aLWOP`.
- Data = `DATA.kpi.days` (KD, `assets/audit_calendar.js:973`) = daily imported + native rows after corrections. NOT `pdays()` (that adds Onsite days and reason-of-change absences and stops at today). One staff-day = distinct (staff, date, kind). So card totals equal the Personnel panel only for HO/RD/LV/LWP/LWOP when dates <= today and no reason-of-change absences; acceptance 6 is checked that way.
- Empty state (Dashboard, `!$hasData`):
  - Coordinator gate = exactly `:1263` (`$canManage && (ordesk_is_admin() || ordesk_can_manage_audit_personnel())`), daily rows exist -> "Daily activities loaded (N activities, M staff). Branch inventory schedule not imported yet." + primary "Import branch inventory" (`?view=import&seg=inventory`) + link "View Audit Schedule" (`?view=dashboard&workspace=calendar`).
  - Non-coordinator, daily rows exist -> "Schedule not imported yet. Please contact the Audit team." No counts, no `acx_rows`/`ask_kpi_data` call; presence comes from a boolean probe only (T1).
  - Both empty, or any error (try/catch) -> "No schedule yet." + existing manager links, exactly as today.

## Contract (so build and ui can run in parallel)
- `ask_daily_totals(array $rows)` in `helpers/audit_schedule_kpi.php` (PURE): input = `acx_rows()` rows; returns `['n'=>int rows, 'm'=>int distinct staff]`, staff key = `employee_id` if not null else `'n:'.strtoupper(trim(source_staff_name))`.
- `acd_has_rows($conn)` in `helpers/audit_calendar_daily.php` (after `acd_ready`, `:12`): bool; `acd_ready($conn)` then `SELECT 1 ... LIMIT 1` on `audit_cal_daily_activities`, then on `audit_cal_native_daily` (skip when table missing); try/catch -> false. Returns no data, so no permission gate needed. Grep first that no equivalent helper exists.

## Tasks

### T1 (ordesk-build) Helpers for the empty state - S
Files: `helpers/audit_schedule_kpi.php` (append after `:68`), `helpers/audit_calendar_daily.php` (insert after `acd_ready`, ~`:12-30`).
Change: add `ask_daily_totals()` and `acd_has_rows()` per Contract. No other edits.
Check: `php -l` both; T5 scenario 1.

### T2 (ordesk-ui) Dashboard empty state - S
File: `audit_calendar.php:811-812` only (`$hasData` at `:769` unchanged).
Change: before the markup, in one try/catch: `$isCoord` = `:1263` rule; if coord and `acd_ready && acx_ready` -> `ask_daily_totals(acx_rows($conn,'2000-01-01','2101-01-01'))`; else `acd_has_rows($conn)`. Render the 3 variants from "Decisions applied" with existing classes (`.panel .empty`, `.btn primary`). Escape numbers with `intval`. Keep the old line as the fallback branch verbatim.
Check: `php -l`; manual acceptance 1-3 (coord daily-only, non-coord daily-only, both empty).

### T3 (ordesk-ui) Register the `act` panel in PHP - XS
File: `audit_calendar.php:1260` (add `'act' => ['Daily Activities', 'Staff-days by activity type']` after `per`), `:1301` (loop becomes `['ons','ho','chg','per','act']`), `:1300` sub text: append "daily activity types" wording only if needed.
Check: `php -l`; panel shows for coordinators only (it sits inside `if ($repKpi !== null)`).

### T4 (ordesk-ui) `act` chart in the Report IIFE - M
File: `assets/audit_calendar.js` (targeted edits only; never revert the in-flight uncommitted edits):
- `:969-970` SCOL/SLAB: `aHO` Head Office #7c4dff, `aACT` Other activity #1765db, `aRD` Rest day #8aa4c8, `aABS` Absent #e5484d, `aLV` Leave #8a6d3b, `aLWP` Leave with pay #0f9aa8, `aLWOP` Leave without pay #c25ab0.
- `:986` DEF: `act:base({})` (bar, extruded, labels on).
- `:995` PKEYS: `concat(DATA.kpi?['ons','ho','chg','per','act']:[])`. Verify `loadPer(PERS.act, undefined)` (`:1009-1014`) keeps the Monthly/All default for users with old saved prefs.
- `:1039-1043` W: `act:{t:'Daily Activities',s:'Staff-days by activity type from the Daily Schedule import and Calendar entries',types:T4,opts:['type','barStyle','highlight','axis','display','labels','col']}` (Period stays the first Graph Options item via `perHtml`, `:1091`).
- `:1044` ROWHEAD `act:()=>'Period'`.
- `:1063` seriesOf: `act` -> `['HO','ACT','RD','ABS','LV','LWP','LWOP'].filter(k=>KD.some(r=>r.y===DATA.year&&r.k===k)).map(k=>'a'+k)`.
- `:1075` repRows: `act` -> `KD.filter(r=>inPer(r)&&inRange(r)&&(U||r.e===rF.u))` (same filter as `ho`, `:1073`).
- `:1114` model: new branch `else if(w==='act')` before `ons`: rows = `pPick().map(id=>({label:plab(id),v:{a<kind>: distinct (e||'n:'+up(n))+'|'+dt count}}))` for rows with `pOf(r)===id`; calendar order, no sort/topn.
- `:1200` VLAB `act:'Period values'`, VUNIT `act:'periods'`; `:1210` foot for `act`: "Counts follow the selected periods, Period date and Auditor filter; each staff-day counts once per type."
- Empty data: if `drawW` has a per-panel empty text, use "No daily activities for {year}." + link to Import Excel (daily segment; Grep the seg key in `audit_calendar.php` near `:100-170`); otherwise leave the shared empty text.
- Bump `audit_calendar.php:1327` `audit_calendar.js?v=2.867` -> `?v=2.869` (Grep `v=2.869` first; use the next free number). CSS only if T2 needs a layout rule; then edit `assets/audit_calendar.css` targeted and bump `:478` `?v=2.868` -> same next number.
Check: `node --check assets/audit_calendar.js`; manual acceptance 5, 8.

### T5 (ordesk-build) `tasks/audit-daily-activity-summary/check.php` - S (3 scenarios, no DB, no fixture)
1. `ask_daily_totals`: 3 rows, 2 with same employee_id, 1 with null id + name -> n=3, m=2; empty array -> n=0, m=0.
2. Empty-state source guard: `audit_calendar.php` contains the 3 strings ("Daily activities loaded", "Schedule not imported yet. Please contact the Audit team.", "No schedule yet."), and the `acx_rows(` call in that block appears after `ordesk_can_manage_audit_personnel()`.
3. JS/asset guard: `assets/audit_calendar.js` has `act:` in DEF, W, VLAB, VUNIT and `'act'` in PKEYS; `audit_calendar.php` references `audit_calendar.js?v=` greater than 2.867.
Prints PASS/FAIL per scenario, exit 1 on any FAIL.

## Order / parallel
T1 + T5 (build) || T2 + T3 + T4 (ui, one agent: same file `audit_calendar.php`). Then one check batch.
Checkpoint after all: php -l (4 files), node --check, check.php; manual Dashboard + Download Report by John.

## Impact / Heads-up
1. `$hasData` / empty state -> hits only `audit_calendar.php:769, :811, :1321`; T2 edits markup only -> check Records/Branch/Schedule still render (always `$hasData`).
2. Daily permission -> `acd_require_manage()` (`helpers/audit_calendar_daily.php:9-11`) also needs `ordesk_can_manage_module('AUDIT_CALENDAR')`; `:1263` gate includes `$canManage` -> T2 must use the full `:1263` rule, else non-coordinator managers get a 403 path.
3. Report IIFE keys (`PKEYS`/`PERS`/`OPT`, `acal_rep_opts2`, `acal_rep_period2`, `dashboard_prefs.js`) -> new key `act` must load with old saved prefs (`:990`, `:1013-1014`) -> check Dashboard with existing prefs and after Reset.
4. Download Report -> `syncContext` (`:1081`) lists every PKEY as "Period · Daily Activities"; export reads all `[data-w]` panels generically -> check PNG/PDF/Excel include `act` with same periods/colors/bar style.
5. Shared assets in flight -> `assets/audit_calendar.js` / `.css` have uncommitted edits (audit-import-excel-ux, transpo-liquidation) -> targeted edits only, same filename, bump `?v=`; mobile <=640px: 12 months x 7 series scroll inside `.cov-values-scroll`/plot like other panels.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| "Other activity" dominates (free-text imports) | Low | Accepted (Decision 3); legend still shows real HO/leave/RD |
| Non-coord probe returns true while all rows are removed via corrections | Low | Shows "not imported yet" instead of "No schedule yet."; acceptable |
| Card vs Personnel totals differ (future days, reason-of-change absences) | Med (confusion) | Subtitle says "from the Daily Schedule import and Calendar entries"; acceptance 6 compared on past dates only |
| Card only visible after inventory import (Dashboard hidden while `!$hasData`) | Low | Expected per Decision 1; empty state explains |
