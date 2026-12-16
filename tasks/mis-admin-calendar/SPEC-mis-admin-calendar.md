# SPEC: MIS Calendar + Admin Calendar (section calendars from Audit Calendar)

Status: DRAFT for John's review. Read-only on code; no schema applied. Date 2026-12-16.
Request: "Calendar ni Audit, lahat ng function nun lalagyan natin yung MIS AND ADMIN SECTION."

## Goal
Give the MIS section and the Admin Section their own field calendar with the same functions as Audit Calendar
(Calendar views, Daily Activities, RD/Leave + coordinator decisions/corrections, KPIs + Report/Download Report,
Excel schedule import, Branch visits/overview). Each section has its OWN data, roster and coordinator. Nothing
mixes with Audit and nothing is visible across sections.

## Users
- MIS staff (dept MIS / MANAGEMENT INFORMATION SYSTEM(S)): see "My Schedule", update their visit status and daily report, file RD/Leave.
- MIS coordinator: TC/Manager of MIS (`ordesk_can_manage_mis_personnel`, helpers/access.php:951) + System Admin.
- Admin Section staff (dept ADMIN OFFICE): same, with visits to dorms and sometimes branches.
- Admin coordinator: TC/Manager of ADMIN OFFICE (`ordesk_can_manage_admin_office_personnel`, helpers/access.php:938) + System Admin.
- Audit users: no change at all.

## Design decision (recommended): parameterize by a section profile, separate prefixed tables
Precedent already in the codebase: `helpers/personnel_directory_profile.php:5-46` (`adir_profiles()` / `adir_profile()` /
`adir_t()`), which runs Audit, Admin Section and MIS directories on one codebase with separate tables.

- Add a calendar section profile next to it (e.g. `acal_profiles()` / `acal_profile()` / `acal_t('inventories')`), keys `audit` (default), `mis`, `admin_office`. Each entry: table map, module key, route, page title, coordinator function, allowed departments (use `adir_departments()` for MIS aliases), directory profile key, visit target types.
- Default = `audit`. ONLY the entry pages (`mis_calendar.php`, `admin_calendar.php`: thin wrappers that set the profile then run the shared page) set it. Never from GET/POST/cookie. This is the privacy guard and why Audit behavior stays byte-identical.
- Tables: NEW prefixed copies (`mis_cal_*`, `admin_cal_*`) with the same DDL as the 20 `audit_cal_*` tables actually needed (see MVP). Not a `section` column, because: (a) a column means ALTER on ~20 live Audit tables + a WHERE on every query, and one missed WHERE leaks data; (b) prefixed tables never touch Audit data; (c) leftovers are checkable mechanically (grep for literal Audit table names).
- Rejected: copying the files (~5k PHP + 1.6k JS lines x2 would drift on every Audit patch).
- Roster: the existing section directories (`mis_directory` + `mis_personnel_links`, `admin_office_directory` + `admin_office_personnel_links`) via the directory profile. Flip `roster`/`calendar_links` for mis/admin_office (personnel_directory_profile.php:15,22) to the new `*_cal_personnel_assignments` tables.
- Module keys: new `MIS_CALENDAR` and `ADMIN_CALENDAR` in the module catalog (helpers/access.php:381-397), team checks `ordesk_is_mis_team()` (:326) / `ordesk_is_admin_office_team()` (:299), same shape as `AUDIT_CALENDAR` (:601).
- Admin dorm targets: the admin schedule table gets `target_type` (BRANCH|DORM) + `target_code` (branch code or `dorm_code` from `dorm_catalog()`, helpers/dorm.php:12). Dorm data tables (`dorm_beds`, etc.) are only read for the name, never written.

## MVP (build now) - Phase 1 = MIS Calendar (near-clone, branch visits)
1. Section profile + `acal_t()` replacing literal `audit_cal_*` / `audit_directory` / `audit_personnel_links` / `AUDIT_CALENDAR` / `audit_calendar.php` in: audit_calendar.php, helpers/audit_calendar*.php (9 files), helpers/audit_field_operations.php (`af_coordinator`:12, `af_allowed`:16-17, `af_require_schema`:25-26, `af_identity`:42), helpers/audit_calendar_requests.php:75, helpers/audit_personnel.php, assets/audit_calendar.js (7 route literals -> read from a data attribute).
2. `mis_calendar.php` entry page + one clean `.sql` migration creating `mis_cal_*` tables (needs John's OK before apply).
3. Functions: Calendar (Month/Week/Agenda/Year), Schedule, My Schedule, Daily Activities + reopen, RD/Leave requests + coordinator decide/correct, Assignment instructions, Branch overview, Excel import (preview/commit/undo), Report tab + Download Report (Charges-style: Monthly/Quarterly/Yearly + checkbox period picker, default Monthly/All, Charges bar design), KPIs, System Admin-only bulk delete (existing data_delete_view pattern).
4. Sidebar: "MIS Calendar" under the MIS menu, shown only when `ordesk_can_access_module('MIS_CALENDAR')`; coordinator-only items hidden for staff in BOTH sidebar and page tabs.
5. Notifications: section-scoped types and URLs (`MIS_CALENDAR*`) in helpers/live_notifications.php; Audit types untouched.
6. UI text English, page title/labels from profile ("MIS Calendar", "MIS Coordinator", "Staff" instead of "Auditor").

## MVP Phase 2 = Admin Calendar (after Phase 1 is live)
- `admin_calendar.php` + `admin_cal_*` migration; same functions.
- Visit target picker: Dorm (from `dorm_catalog()`) or Branch; calendar chip shows target type; Report groups by target type.
- Import: accept a Dorm column; non-branch rows must NOT be dropped by `acal_parse_branch_sheet` / `acal_apply_filters` (CLOSED/NOT OPEN filter is branch-only).

## Later (not now)
- Audit-only inventory features for MIS/Admin: master items, branch inventory per staff, inventory close-report/report-due days, transpo (`audit_transpo.php`), staff updates. Why: inventory-specific, no stated MIS/Admin need. (See Open question 2.)
- Cross-section combined view for CEO/System Admin. Why: not asked; conflicts with "no mixing".
- Dorm visit checklist tied to dorm records. Why: Dorm module has no visit concept yet.
- More dorms than Brindisi. Why: `dorm_catalog()` already supports it when added.

## Acceptance criteria
- Audit Calendar output (all views, report, export, notifications) is unchanged for Audit users; no ALTER/INSERT/DELETE on any `audit_cal_*`, `audit_directory`, `audit_personnel_links` table.
- With profile `mis`, a grep of the request path shows zero queries against `audit_cal_*` / `audit_directory` / `audit_personnel_links` (check script asserts `acal_t()` returns `mis_cal_*` for every table key).
- Section cannot be switched by URL/POST (e.g. `mis_calendar.php?section=audit` still shows MIS data; `audit_calendar.php?section=mis` still shows Audit).
- MIS staff see only their own "My Schedule" (via `mis_personnel_links` with matching employee_code); Audit/Admin users get 403 on mis_calendar.php; MIS users get 403 on audit_calendar.php (unchanged rule).
- Only MIS coordinator/System Admin can POST changes, decide RD/Leave, correct activities, import; CSRF on every POST.
- Download Report for MIS: Monthly/Quarterly/Yearly + checkbox period picker (All/Clear), Charges bar style; Graph Options saved per section (not overwriting Audit prefs).
- Notifications for MIS events reach only MIS users and link to mis_calendar.php.
- Phase 2: Admin schedule can target a dorm or branch; dorm rows survive import; reports split by target type.
- `php -l` on all changed PHP + one task check.php PASS; desktop + mobile render of MIS Calendar before ZIP.

## Impact / Heads-up (area -> why -> how to check)
1. Audit Calendar runtime -> ~200 literal Audit table/route refs get replaced by `acal_t()`; a wrong default would break live Audit -> check.php asserts default profile = audit and each `acal_t()` = old literal; render Audit Calendar once.
2. Field ops / identity (`audit_field_operations.php:12-42`, `audit_calendar_requests.php:75`) -> hardcoded `'AUDIT'` dept and Audit link tables; MIS has 3 dept aliases -> use `adir_departments()`; test MIS staff with and without a directory link row.
3. Live notifications (`helpers/live_notifications.php:1186,1288` + ~12 `audit_cal_` refs) -> a shared query could push MIS events to Audit users or vice versa -> per-section type keys + URL; check one MIS and one Audit user feed.
4. Download Report / Graph Options (`helpers/dashboard_report_export.php:7` module list; prefs key) -> MIS may share Audit's `audit_calendar` module key and overwrite saved prefs -> add `mis_calendar`/`admin_calendar` modules; use `ordesk_ro=1` in tests.
5. Sidebar + tabs (`sidebar.php:2659-2667`, MIS and Admin Office menus) -> active-state uses `sb_is_page("audit_calendar.php")`; coordinator-only items must hide in sidebar AND page tabs -> check collapsed/mobile, staff vs TC, System Admin acting-as.
Not checked: `helpers/audit_schedule_kpi.php` (`ask_kpi_data`), `helpers/audit_transpo.php`, `helpers/audit_field_reports.php` internals; Branch Inventory Monitoring pages that read `audit_cal_*`.

## Must NOT be touched in Audit
- Any `audit_cal_*` / `audit_directory*` / `audit_personnel_*` table structure or data.
- Module key `AUDIT_CALENDAR`, route `audit_calendar.php`, Audit sidebar entries, Audit notification types and text.
- Audit default behavior when no profile is set (every existing include path keeps working).

## Suggestions (bug-preventing, optional)
- check.php: loop every profile and assert no table key resolves to another section's prefix.
- Fail closed: unknown profile throws (same as `adir_profile()` line 33).
- Put the section name in the page header and every export file name ("MIS Calendar Report ...") so screenshots cannot be confused.

## UI preview (desktop; mobile = same stacked, tabs wrap)
```
+ Sidebar ---------+  MIS Calendar                       [Download Report]
| MIS              |  Calendar | Schedule | Daily | Requests | Branches | Report
|  > MIS Directory |  [< Dec 2026 >]  Month Week Agenda Year   Staff: [All v]
|  > MIS Calendar  |  Mon   Tue        Wed   Thu         Fri
|  > MIS Ticketing |   1    2 BGC-01   3     4 CAL-02     5
|                  |        J.Cruz           A.Reyes +1
+------------------+
Admin Calendar (Phase 2): chip shows [DORM] Brindisi or [BRANCH] BGC-01; Report has
"By target: Dorm | Branch" bars (Charges style).
```

## Better idea (UI)
1. (Recommended) One shared page, section name + color accent in the header only; identical layout so staff trained on Audit need no training.
2. Admin "Target" filter chip row (All / Dorms / Branches) above the calendar instead of a separate Dorm tab.
3. Coordinator "Today" strip at top (who is on the road, at which branch/dorm) reusing the field-status labels.

## Open questions (recommended answer first)
1. Table strategy: separate `mis_cal_*` / `admin_cal_*` tables via a section profile? Recommended: YES (vs a `section` column on Audit tables).
2. "All functions" includes Audit inventory features (master items, inventory per staff, close report/due days, transpo). Recommended: Later; MVP keeps visit schedule, field status + photo, daily report, RD/Leave, KPIs, report, import.
3. Coordinator: MIS = MIS TC/Manager, Admin = Admin Office TC/Manager, plus System Admin. Recommended: YES (same functions the directories already use).
4. Roster: MIS Directory / Admin Section Directory ACTIVE staff with linked accounts. Recommended: YES; staff without a link see a "Ask your coordinator to link your account" notice.
5. Phasing: Phase 1 MIS (branches) first, Phase 2 Admin + dorm targets. Recommended: YES.
6. Admin visit targets: Dorm OR Branch per schedule row (`target_type` + `target_code`). Recommended: YES; dorm list = `dorm_catalog()` (Brindisi only today).
7. Schema: new tables need one clean `.sql` migration per phase that you import. Recommended: approve when the plan is ready.
8. Sidebar placement: "MIS Calendar" inside the MIS menu, "Admin Calendar" inside the Admin Office menu (next to Dorm). Recommended: YES.
9. Excel import format for MIS/Admin: same columns as the Audit BRANCH INVENTORY SCHEDULE sheet (+ Dorm column for Admin)? Recommended: YES; send a sample file if different.


## John answers 2026-12-16 (popup)
- Inventory/transpo/close report: INCLUDE NOW (overrides recommendation; spec scope grows).
- Coordinator: section TC/Manager + System Admin.
- Phasing: MIS first, Admin + Dorm phase 2.
- Additive SQL migration OK (one .sql per phase; John imports).
- Others (sidebar, roster, import format incl. Dorm column): spec recommendations.
- STATUS: awaiting explicit "approve" before Homer.
