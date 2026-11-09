# Spec: support-dashboard
Status: DRAFT (9 Nov 2026, Claude). Inherits Shared sections from CAPABILITY-MAP-support-ui-upgrade.md. Universal Dashboard Standard applies (vault rules/dashboard-standard-universal.md, rules/design-and-report-standard.md).

## Objective
Turn the Support Dashboard (operator only) from 4 plain number boxes + table into a real dashboard matching "2026 Charges Summary" AS IS.

## Scope
1. **KPI strip**: Needs Review, In Progress, Waiting for User, Resolved (+ Reopened) with ui-kit chips/icons; own small period picker.
2. **Panel A - Requests by Status** (Charges card anatomy: header, Graph Options, CSV/View, metric line, legend, chart, Period values). Charges bar (3D extruded default + Bar style option), value label above with halo, shared label engine.
3. **Panel B - Requests by Type / Department** (same anatomy).
4. **Panel C - Feedback** (average rating trend + total/low/converted) same anatomy.
5. **Per-panel Period** (first item of Graph Options): Monthly / Quarterly / Yearly + checkbox list with All/Clear, default Monthly/All, ongoing period as-of today, future disabled; axis labels January... / Q1-Q4 / year.
6. **Download Report** on Overview only, mirroring each panel's mode/periods/chart/colors (existing shared engine).
7. Support Queue table kept below panels with chips + "View All Requests".
8. Preferences saved via existing `dashboard_prefs.js` mechanism.

## Files (expected)
`system_support.php`, `helpers/system_support.php` (read-only aggregate queries by created_at period), reuse `assets/charges_*` / `dashboard_*` engine files (unchanged if possible), `assets/support_ui.css`.

## Success criteria
- Fixture: aggregates per Monthly/Quarterly/Yearly equal raw row counts; future periods excluded; empty period = 0 shown as 0 (not hidden) and unknown status bucket not dropped.
- Rendered panel has the Charges card anatomy elements and period picker defaults Monthly/All.
- Download Report payload mirrors panel settings (existing export assertions pattern).
- Operator-only: requester never receives dashboard markup or aggregates.
- Read-only queries, bound parameters, no schema change.

## Open question
- Does the existing preferences store accept a new dashboard key without schema change? (Plan verifies; if not, ask first.)

## Out of scope
SLA/response-time metrics (no reliable timestamps verified yet).
