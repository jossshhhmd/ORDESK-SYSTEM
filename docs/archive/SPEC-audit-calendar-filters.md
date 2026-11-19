# SPEC: audit-calendar-filters

Status: DRAFT v2, waiting for John's "approve". No plan, no code yet.
Date: 2026-11-13. Request: "check mo lahat ng ganito sa audit calendar; gusto ko maayos yung filter natin at dapat nakikita ni Audit TC."
John's answer to Q1 (2026-11-13): every search/filter control must be visible right away (no collapsed panel, no hidden "More filters" click). ALL Audit Calendar pages must share ONE identical filter/search design. Q5 = YES: Branch Overview and Dashboard are in scope.

## Goal
One shared filter bar (one PHP render function + one CSS block) used by every Audit Calendar page that has search or filters.
- Every control the page supports is visible on page load. Too many controls = the row wraps; nothing is collapsed or hidden.
- One search box per page, inside the bar (no second search elsewhere).
- Same look, labels, order and summary line on every page.
- The Audit Team Coordinator (TC), and System Admin acting as TC, see it on every page they can open.

## Users
- Audit TC (raw role `TC`, department AUDIT): `af_coordinator()` is true through `ordesk_can_manage_audit_personnel()` (helpers/access.php:745), so TC opens the dashboard views (audit_calendar.php:38-39).
- Audit Manager, System Admin, and System Admin acting as TC (checks read the `$_SESSION` role).
- Not affected: Audit STAFF. They are forced to `view=mine` (audit_calendar.php:39), which has no search or filter.

## TC finding (kept)
- No role gate on any filter panel. The main panel renders for every workspace except report/branches/create (audit_calendar.php:848).
- Staff options = `aper_roster_options()` = every ACTIVE `audit_directory` row (helpers/audit_personnel.php:102-106). Not role-gated, not team-scoped.
- So TC already gets the filters in code. The problem is that they are hidden: on Audit Schedule you need two clicks (the `<details>` summary, then "More filters"). On Branch Overview and Dashboard they are collapsed by default. Not checked on live data.

## Inventory: page -> current markup -> gap vs the shared bar
| Page (sidebar) | Current filter/search markup | Gap |
|---|---|---|
| Audit Schedule `workspace=calendar` | hero search audit_calendar.php:803-807; `<details class="acal-calendar-filters">` :849; `.panel.filters` + chips + `#acalMore hidden` form :850-880; note in assets/audit_calendar.js:285 | Collapsed twice, "Filters" label appears twice, "0 selected staff", two search boxes, note sits far from the bar |
| Schedule Monitoring `workspace=schedule` | hero search :803; same `.panel.filters` :850-880 (+ hidden `staff/sort/undated` :861); table tools sort/undated :1021-1024 | Controls behind "More filters", two search boxes. `?staff=` single person next to `auditors[]` |
| Records `workspace=records` | hero search :803; same `.panel.filters`; second Year select + Apply in table tools :1022 | Hidden controls, two search boxes, TWO Year selects |
| Branch Overview `workspace=branches` | `<details class="bo-filters">` :1090-1105 (Group, Year, Quarter, Month, Search, Reset); hero search :803 | Collapsed, different look, two search boxes |
| Dashboard `workspace=report` | `<details class="fshell" id="acalRepF">` :1205-1214 (Year, Area, Company, Auditor, Period date from/to), JS-driven (assets/audit_calendar.js:1066, 1224-1238); per-panel Monthly/Quarterly/Yearly pickers (js:977-1003) | Collapsed ("Show / Hide"), different look, single selects instead of multiselects, filters live in JS (only `year` goes to the URL) |
| Schedule Creation `workspace=create` | none (:848 excludes it) | None, no search/filter needed |
| My schedule `view=mine` (helpers/audit_field_view.php) | none | None |
| Import > Settings > Delete data | `form.acx-del-filter` helpers/audit_calendar_data_delete_view.php:14 | Tool filter inside a danger area, not a page filter. Left alone (see Open questions) |
| Transpo Liquidation `workspace=transpo` | week form helpers/audit_transpo_view.php:50; export period form :186 | Period pickers, not a search/filter bar. Left alone (see Open questions) |
Not in the module (separate sidebar groups): audit_directory.php (Audit Directory), audit_dashboard.php (Charges group).

## MVP (build now)
1. **Shared render function** `acal_filter_bar(array $cfg)` in audit_calendar.php next to `acal_multiselect` (:406), which it reuses. `$cfg` = workspace, list of controls, hidden params to keep, summary text, slot count, Reset URL. Outputs one `<form method="get" class="acal-fbar">` (or `data-acal-fbar-js` for Dashboard, no submit).
2. **One CSS block** `.mk .acal-fbar` in assets/audit_calendar.css. Heading row: "Filters" + summary + Reset. Controls in a wrapping grid (`repeat(auto-fit,minmax(170px,1fr))`, the same rule `.fgrid` uses now). Area chips on their own row (wraps on desktop, scrolls sideways on mobile). Apply button at the end of the grid.
3. **Always visible**: no `<details>`, no `hidden`, no "More filters" button on any page.
4. **One search per page**: the Search field lives in the bar. The hero search (:803-807) is removed on pages that have the bar. The "/" shortcut (js:922) moves to the bar's search input (keep `id="acalSearch"`).
5. **Per-page controls and kept params** (fixed order: Search, Year, Quarter, Month, Staff, Status, Area, Company, Type, Group, Period date):

| Page | Controls shown | URL params kept / hidden inputs |
|---|---|---|
| Audit Schedule | Search, Year, Quarter, Month, Staff, Status, Area, Company, Type + Area chips | view, workspace, year, quarters[], months[], auditors[], statuses[], areas[], companies[], types[], q |
| Schedule Monitoring | same as Audit Schedule | same + staff, sort, undated (:861) |
| Records | same, Year includes "All years" | same as Audit Schedule (`year=all`). Second Year select at :1022 is removed |
| Branch Overview | Search, Group, Year (incl. All years), Quarter, Month | workspace=branches, group, year, quarters[], months[], q. kpi/page reset on Apply (current behaviour) |
| Dashboard | Year, Area, Company, Staff, Period date from/to | year goes to the URL (js:1224); other values stay JS state (`rF`). Keep element IDs `acalFYear/acalFArea/acalFCo/acalFAud/acalFFrom/acalFTo` and `#acalRepFs`. Per-panel Monthly/Quarterly/Yearly pickers stay in their panels (dashboard-standard rule) |

6. **Summary line** (same format everywhere): `2026 · All months · All areas · All staff · 694 inventory slots` (Branch Overview: `… · 412 unique branches`). "selected staff" text removed.
7. **Labels**: "Staff" (was "Auditor"/"selected staff"; Q3 default). The inventories-only hint moves into the bar on Audit Schedule: "Area, company, type and status apply to inventories only."
8. **Accessibility**: every control has `<label for>` + `id` (fixes Year :862 and Search :874). Visible focus ring kept.
9. Branch Overview link stays right below the bar on Audit Schedule.
No change to: filter logic (`acal_apply_filters`, Dashboard `rF` logic), URL param names, permissions, schema.

## Later (not now)
- Turn Dashboard Area/Company/Staff single selects into multiselects (changes JS filter logic).
- Merge Schedule Monitoring `?staff=` into `auditors[]`.
- Saved filter presets per user.
- Team-scoped Staff list for TC (only if Audit gets sub-teams).

## Acceptance criteria
1. Audit Schedule, Schedule Monitoring, Records, Branch Overview and Dashboard each render `.acal-fbar` produced by `acal_filter_bar()`. No `<details>`, `hidden` or "More filters" remains in any of them. Every control is visible on load at 1280px and 375px.
2. Each page has exactly one search input and one Year select.
3. The text "selected staff" no longer appears; the summary uses the same format on all five pages.
4. As raw TC (AUDIT) and as System Admin acting as TC: the bar renders on all five pages and the Staff list = all ACTIVE audit_directory names. Plain System Admin unchanged.
5. Each page keeps the params in the table above after Apply. Old links/bookmarks and the Schedule Creation preset (`auditors[]`, js:592) still work.
6. Dashboard: changing Area/Company/Staff/Period date re-renders the charts as before; changing Year reloads with `year=`; `#acalRepFs` text still updates.
7. All visible text English. `php -l audit_calendar.php` passes; tasks/schedule-kpi-dashboard/check.php still passes.

## Impact / Heads-up
- More filters JS -> assets/audit_calendar.js:909-921 binds `#acalMoreBtn/#acalMore` and the "/" shortcut to `#acalSearch` -> remove the toggle and keep `#acalSearch` on the bar's input, or "/" stops working. Check: Grep the IDs after the patch.
- Dashboard JS -> js:1066, 1073, 1224-1238 find the filters by ID and update `#acalRepFs` -> keep every ID. `.fshell` CSS :587-593 and :785-789 becomes unused. Check: change each filter and confirm the charts update.
- Hidden/visible CSS -> assets/audit_calendar.css:226-231, 451 (`.filters[hidden]`), 568-570, 846-849; duplicate rules in assets/audit_calendar_mock.css:31-33, 358-364; Branch Overview styles in audit_calendar_kpi_ui*.css -> Grep for JS that sets `.filters` hidden before deleting the old classes. Bump `?v=` on the same file names.
- Staff preset and focus banner -> js:592/602/628/663 and audit_calendar.php:817-818 read `auditors[]` -> param name must stay.
- Multiselect widget -> assets/ordesk-select.js enhances `acal_multiselect` -> controls that used to be hidden now render on load, so check dropdown width/overflow at 375px and in the collapsed-sidebar layout (293/105px).
- Sidebar active state -> sidebar.php:2532/2536 use `auditors` to choose Audit Schedule vs Schedule Monitoring -> unchanged if the param stays.

## Suggestions (bug-preventing, optional)
- Build the summary text and the hidden inputs from the same `$cfg` in `acal_filter_bar()` so labels and URL never drift.
- When the roster is empty (`aper_ready` false), show "No staff in the Audit Directory yet" instead of an empty Staff select.
- Add a small check script in tasks/audit-calendar-filters/ that fails if any of the five workspaces still outputs `acalMore`, `<details class="acal-calendar-filters"`, `bo-filters` or `fshell`.

## UI preview
Desktop (same bar on all five pages; controls differ per the table)
```
+------------------------------------------------------------------------------+
| Filters  2026 · All months · All areas · All staff · 694 inventory slots  Reset |
| Search [Branch, company...]  Year [2026 v]  Quarter [All v]  Month [All v]     |
| Staff [All v]  Status [All v]  Area [All v]  Company [All v]  Type [All v] [Apply] |
| Area: (All) MINDANAO MM1 MM2 MM3 NORTH OFJI SOUTH(M) SOUTH(P) VISAYAS          |
| Area, company, type and status apply to inventories only.                      |
+------------------------------------------------------------------------------+
```
Mobile (375px)
```
+----------------------------------+
| Filters                    Reset |
| 2026 · All months · All staff    |
| Search [                     ]   |
| Year   [2026 v] Quarter [All v]  |
| Month  [All  v] Staff   [All v]  |
| Status [All  v] Area    [All v]  |
| Company[All  v] Type    [All v]  |
| [Apply]                          |
| Area: (All) MINDANAO MM1 >>>     |  <- sideways scroll
+----------------------------------+
```

## Better idea (UI)
1. (Recommended) Active-filter chips with an "x" under the summary (e.g. "Staff: Glaiza F. x") so removing one filter is one click.
2. Auto-apply on change for selects (no Apply button), the same as Dashboard already does.
3. Drop the Area chip row; the Area select already covers it and saves a row on mobile.

## Open questions (recommended default in brackets)
1. Dashboard keeps its Area/Company/Staff as single selects in this patch (same look, different input type)? [Default: yes, multiselects later; keeps chart logic unchanged.]
2. Remove the hero search on pages with the bar (one search per page)? [Default: yes.]
3. Import > Settings > Delete data filter and Transpo week/export pickers: leave out of the shared bar? [Default: yes, they are tool/period forms, not page filters.]
4. Keep the Area chip row? [Default: keep, wraps on desktop and scrolls on mobile.]
Resolved defaults kept from v1: Q2 TC Staff list = all ACTIVE Audit Directory staff (no sub-team); Q3 label "Staff"; Q4 panel search merged into one search.
