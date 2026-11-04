# Spec: Audit Calendar - TC view cleanup + TC KPIs (draft v1, not approved)

Source: John's 4 Nov 2026 screenshots (Admin acting as Glaiza Francisco, TC). Previous V2.765 spec moved to `.work/staff_calendar_v2765/SPEC-v2765-draft.md`.
Single capability, two small changes -> no capability map (Phase 0 skipped).

## Objective
Users: Team Coordinator (TC) / Admin acting as TC.
1. **Schedule Monitoring (Calendar workspace of one staff):** remove the staff chip row (Annie / Glaiza / Hayden ... with counts, circled in screenshot 1). TC wants: click **View assignments** on a person in Schedule Monitoring -> see **only that person's** schedule. No way to hop to other staff from chips; the "All staff" back button stays.
2. **Records page:** replace the 6 KPI cards (Scheduled slots, Inventory done, Planned, Reports closed, Late reports, Not yet scheduled) with 4 TC KPIs:
   - **Visited Branch**
   - **Remaining Branch for visit**
   - **Submitted Report (initial)**
   - **Final / Close Report**

## Findings (verified in code)
- Chips row is rendered by `assets/audit_calendar.js` inside the calendar payload (`#acalCal` in `audit_calendar.php:545+`); grep did not find the exact class yet - locate in Plan phase.
- KPI cards: `audit_calendar.php:523-531`, fed by `acal_kpis($rows)` in `helpers/audit_calendar.php` (~line 1066): counts `total, done, planned, closed, late, noschedule, branches, closed_late`, status-based per row.
- Initial report data exists: `report_submitted_at` (helpers/audit_calendar.php:70-76, 1004) and `audit_status` via `acal_audit_status()`. Final/close = `closed_report_date` / status `CLOSED`.
- The same KPI strip also shows on Calendar and Schedule Monitoring workspaces (`$workspace !== 'report'`).

## Proposed KPI definitions (need John's OK - see Open Questions)
Counted by **distinct branch** (`branch_code`) over the filtered rows (year/month/area/auditor filters still apply):
| KPI | Rule |
|---|---|
| Visited Branch | branch with at least one slot whose count day has passed (status CLOSED / REPORTING / LATE = existing `done`) |
| Remaining Branch for visit | branch with no passed count day: PLANNED (date ahead) or no inventory date (OPEN / MISSED) |
| Submitted Report (initial) | slots with `report_submitted_at` set (initial report in), not yet closed |
| Final / Close Report | slots with `closed_report_date` set (status CLOSED); sub-text "N closed late" kept |

## Tech Stack
PHP (XAMPP, mysqli), vanilla JS/CSS, MySQL. No new dependencies, **no schema change**.

## Commands
- Lint: `php -l audit_calendar.php` and `php -l helpers/audit_calendar.php` (every PHP file touched)
- Run: localhost `http://localhost/monitoring_system/audit_calendar.php?view=dashboard&workspace=records`
- JS check: `node --check assets/audit_calendar.js`
- No browser/UI automated testing (John tests on localhost; per memory).

## Project Structure
- `audit_calendar.php` - page + KPI strip (523-531)
- `helpers/audit_calendar.php` - `acal_kpis()`, status logic
- `assets/audit_calendar.js` / `.css` - calendar render, chip row, styles
- Bump cache-bust `?v=` on css/js links (audit_calendar.php:273, 738) - stale cache already bit V2.765.
- Patch folder to Desktop; vault NEXT.md checkpoint after the patch.

## Code Style
Match existing: one-line `<div class="kpi green"><label>..</label><strong><?php echo number_format($kpis['x']); ?></strong><span>..</span></div>`; English-only UI text; new counts added as keys in `acal_kpis()` not computed in the template.

## Testing Strategy
- `php -l` on changed files; `node --check` on JS.
- Small PHP self-check of `acal_kpis()` with a fake `$rows` array (one branch visited+closed, one planned, one unscheduled, one reporting-submitted) asserting the 4 numbers.
- Manual on localhost by John: Records (All years) shows 4 cards; filters change numbers; Schedule Monitoring > View assignments shows banner + calendar without chips.
- Do not weaken existing checks.

## Boundaries
- Always: English UI; keep filters working; bump asset version; keep TC-only access (`$canManage`) unchanged; run php -l.
- Ask first: any schema/permission change; commit/deploy.
- Never: touch Dashboard (report) workspace, Download Report, other roles' views, payment/permissions; no commit/push without approval.

## Success Criteria
1. Staff chip row no longer appears anywhere in the staff calendar; View assignments still shows only that staff's schedule, with "All staff" back link.
2. Records page shows exactly the 4 KPI cards with the agreed definitions; numbers match the table rows under the same filters.
3. Calendar, Schedule Monitoring and Records show the same 4 cards; Dashboard (report) workspace unchanged.
4. `php -l` and `node --check` clean.

## Decisions (John, 4 Nov 2026)
1. The 4 TC KPIs go on all three workspaces (Calendar, Schedule Monitoring, Records) as one shared strip, same pattern everywhere. Dashboard (report) workspace untouched.
2. Visited / Remaining count distinct branches.
3. "Visited" = count day has passed.
5. Remaining Branch card shows sub-text "N planned - N not yet scheduled"; readable, clean, 4 cards in one row, responsive.
6. Keep the blue staff banner ("Showing this staff's schedule only" + All staff). Only the chip row below it is removed.

## Open Questions
- Q4 (John to confirm with TC): "Submitted Report (initial)". Default I will build: every slot that already has an initial report submitted (including later closed), so Visited >= Submitted >= Final reads like a funnel. Alternative: submitted-but-not-closed only. One line in acal_kpis(), cheap to change later.

Note: root SPEC.md now belongs to another task (Dashboard period picker); this spec lives here to avoid clobbering it.
