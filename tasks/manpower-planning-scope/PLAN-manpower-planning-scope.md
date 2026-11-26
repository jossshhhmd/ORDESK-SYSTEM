# PLAN: Manpower Planning scope + MIS Directory (V2.967)

Status: PLAN (Homer, 2026-11-26). Spec APPROVED by John 26 Nov (explicit "approve", incl. SCHEMA V2_967 + PERMISSION changes).
Source: `tasks/manpower-planning-scope/SPEC-manpower-planning-scope.md`. Answers: vault NEXT.md "John ANSWERS 26 Nov".
Patch number: **V2.967** (checked: NEXT.md tops at V2.966 LIVE; migrations/ tops at V2_965). Note: "V2.965" was already used twice (transpo-select 25 Nov + AO directory 26 Nov); V2.967 is free.

## Final decisions (from the answers)
1. MANPOWER PLANNING Manager gets NO System Support (`ordesk_is_mis_team` access.php:257-264 stays exact).
2. Audit TC-only delete rights (adjustment_report.php:79, charges_monitoring.php:32) ALSO for the MANPOWER PLANNING Manager.
3. Sidebar: directories only, no PMMD/Admin Office module links.
4. MIS login block for inactive MIS employees (mirror AO in helpers/personnel_access.php:27-46).
5. My MIS Team / MIS profile accepts `MIS`, `MANAGEMENT INFORMATION SYSTEM`, `MANAGEMENT INFORMATION SYSTEMS`.
6. ONE sidebar group "Manpower Planning Directory" (Audit Directory, Admin Office Directory, MIS Directory inside), shown only to the parent manager. Audit TC / AO TC / MIS TC keep their own single group.
- users.php: AUDIT moves from FINANCE to MANPOWER PLANNING; `MANPOWER PLANNING` itself becomes a selectable value, MANAGER only (server-side).
- Homer choice (Ponytail): users.php `$departmentGroups` stays a literal list (not derived from the access map), because deriving would put legacy aliases (PMDD, MANAGEMENT INFORMATION SYSTEM(S)) into the dropdown. One-line comment points to `ordesk_department_sections()`.
- Glaiza's account change (role MANAGER, dept MANPOWER PLANNING) = John in User Control, not in the patch.

## Approval gates (John)
- G1 SCHEMA (approved): `migrations/V2_967_mis_directory.sql`, 4 tables, CREATE TABLE IF NOT EXISTS only. John imports it ONCE in phpMyAdmin BEFORE uploading the code (fail-closed MIS gate otherwise; see Risk 1).
- G2 PERMISSION (approved): Tasks 1, 2, 3, 6. Any deviation from this plan during build = stop and ask.
- No commit, push, deploy, ZIP. ZIP only on John's "go patch".

## Ordered tasks

### Task 1 (veronica) Section map + scope fn: helpers/access.php
- Add after `ordesk_current_department()` (:89-93): `ordesk_department_sections()` (exact array in SPEC :24-32) and `ordesk_parent_manager_covers(array $sections): bool` = `ordesk_raw_role()==='MANAGER'` AND stored dept is a map key that is NOT itself a section value of any parent (pure parent; RETAIL / STOCK MANAGEMENT give nothing) AND `array_intersect(strtoupper sections, map[dept])` non-empty. Static array + in_array only, zero DB, no session writes.
- :166-172 `ordesk_is_staff_department`: append `|| ordesk_parent_manager_covers((array)$departments)`.
- :789-791 `ordesk_can_manage_audit_personnel`: `|| ordesk_parent_manager_covers(['AUDIT'])` (keep logged-in check).
- :802-804 `ordesk_can_manage_admin_office_personnel`: `|| ordesk_parent_manager_covers(['ADMIN OFFICE'])`.
- New after :813: `ordesk_can_manage_mis_personnel()` (dept in 3 MIS aliases + raw TC/MANAGER, or parent covers MIS) and `ordesk_require_mis_personnel()` (copy :805-813, text "MIS TC / MIS Manager access required.").
- New after :67: `ordesk_mis_tc_can_manage_account($user)`. Problem: `ordesk_dept_staff_can_manage_account` (:70-78) compares ONE department string; MIS has 3 aliases. Change :76 to accept `(array)$department` via `in_array($userDepartment, (array)$department, true)`; message uses the first value. Audit/AO callers pass a string = same behavior.
- :325 module catalog: add `"MIS_DIRECTORY" => [label "MIS Directory", route "mis_directory.php?view=dashboard", icon users, tc_only true]`. :561-566: add `MIS_DIRECTORY` access level mirroring `ADMIN_OFFICE_DIRECTORY`.
- Check: `php -l helpers/access.php`; Task 9 scenarios 1-2.

### Task 2 (veronica) Literal AUDIT page gates -> keep exact OR parent
Replace `$department === 'AUDIT'` with `($department === 'AUDIT' || ordesk_parent_manager_covers(['AUDIT']))` (literal OR keeps every existing user byte-for-byte; parent manager is raw MANAGER so the effective-role part already passes):
- audit.php:31, audit_adjustments.php:28, audit_dashboard.php:36, audit_import.php:29, charges_monitoring.php:28, adjustment_report.php:76, dashboard_prefs.php:24, dashboard_report_authorize.php:17, secure_file.php:51, secure_storage.php:65 (Audit storage she has today as AUDIT TC), sidebar.php:1978 (own sidebar photo).
- Delete rights (decision 2): adjustment_report.php:79 and charges_monitoring.php:32 -> `... || (ordesk_current_department()==='AUDIT' && ordesk_raw_role()==='TC') || ordesk_parent_manager_covers(['AUDIT'])`. Audit Manager (dept AUDIT) stays without delete, as today.
- helpers/admin_user_control.php:317 and users.php:245-249 (module preview): add a `MANPOWER PLANNING` case listing "Home, Audit Charges, Jobs Audit, Reports, Audit Directory, Admin Office Directory, MIS Directory".
- LEAVE (by design, see Heads-up 2): admin_data_cleanup.php:256/359/420/510 (data module keys); audit_time_off.php:13, helpers/audit_calendar_requests.php:162, helpers/audit_field_operations.php:17 (Audit STAFF field flows); helpers/audit_field_reports.php:6, helpers/live_notifications.php:976 (raw Audit TC only); access.php:85 `ordesk_is_audit_tc`; helpers/personnel_access.php:20 (Audit employment gate, section users only); all ADMIN OFFICE literals (dashboard.php:587, secure_file.php:55, secure_storage.php:69, hr_inventory_request.php:27, helpers/stock_reimbursements.php:35, helpers/live_notifications.php:101, sidebar.php:242) per decision 3.
- Check: after edits Grep `=== ?['"]AUDIT['"]` must return ONLY the LEAVE list above + the two TC clauses.

### Task 3 (veronica) SCHEMA (G1): migrations/V2_967_mis_directory.sql
- Copy `migrations/V2_965_admin_office_directory.sql`, rename `admin_office_` -> `mis_` for tables/keys/FKs: `mis_directory`, `mis_personnel_links`, `mis_directory_status_ledger`, `mis_personnel_schema` (version 2967). CREATE IF NOT EXISTS only, no ALTER/DROP on existing tables. Keep the verification query.
- Check: diff vs V2_965 shows only renames + version; Task 9 imports it into the fixture DB.

### Task 4 (veronica) MIS profile + entry pages
- helpers/personnel_directory_profile.php:5-20 add `'mis'` profile: department `MIS`, label `MIS`, module `MIS_DIRECTORY`, prefs_key `mis_directory`, route `mis_directory.php`, team_route `mis_team.php`, team_title `My MIS Team`, tables mis_*, roster null, schema_version 2967, migration V2_967, photo_dir `mis_profile_photos`, jobs_file null (`shortcut:` comment like :17), can_manage/require/can_manage_account = Task 1 fns, calendar_links false.
- :32-34 `adir_profile_for_department`: 3 MIS aliases -> `mis`; ADMIN OFFICE -> admin_office; else audit (MANPOWER PLANNING falls to audit).
- Any place the profile `department` is compared as one string (Grep `adir_profile()['department']` in audit_directory.php, audit_team.php, helpers/audit_directory*.php, helpers/audit_personnel*.php): MIS must match all 3 aliases. Add optional profile key `'departments' => [3 aliases]` for mis only and read `$p['departments'] ?? [$p['department']]` where needed; audit/admin_office unchanged.
- New `mis_directory.php` / `mis_team.php`: copy admin_office_directory.php / admin_office_team.php (2-3 lines each) with `adir_profile('mis')`.
- Module key everywhere AO added it: dashboard_prefs.php:17 (`'mis_directory' => 'MIS_DIRECTORY'`), dashboard_report_authorize.php:18, sidebar.php:2054 skip list (Karen if she owns sidebar; coordinate), and Grep `admin_office_directory` in assets/*.js, helpers/dashboard_report_export.php, helpers/audit_directory_dashboard.php, helpers/audit_directory_insights.php, profile.php:16 -> mirror for `mis_directory`.
- Check: `php -l`; Task 9 scenario 3.

### Task 5 (veronica) Photo endpoint directory selection: audit_profile_photo.php:12
- Replace :12 with: read whitelisted `directory` key from POST (save) / GET (read); if key is in `adir_profiles()` AND that profile's `can_manage` fn returns true -> `adir_profile($key)`; else current default `adir_profile(adir_profile_for_department(ordesk_current_department()))`. Never trust the key without can_manage.
- Callers that build photo URLs/forms (Grep `audit_profile_photo.php` in audit_directory.php, helpers/audit_directory*.php, helpers/audit_profile_photos.php, assets/*.js): append `directory=<key>` ONLY when profile key !== 'audit' (Audit output stays byte-identical).
- Check: Task 9 scenario 3 (MIS user cannot read Audit/AO photo -> 404; parent manager with directory=mis writes to mis_profile_photos).

### Task 6 (veronica) MIS employment gate: helpers/personnel_access.php
- New `pacc_mis_state($conn,$id,$state)` = copy of :29-45 with mis_* tables, key prefix `mis:`, alias check on 3 MIS names, state keys `mis_employment` / `mis_linked_employee_id`, epoch added.
- Chain: `pacc_admin_office_state` returns via `pacc_mis_state(...)` (both return paths :39 and :44). `pacc_eligible` (:46) add `&& (empty($state['mis_linked_employee_id']) || ($state['mis_employment']??null)==='ACTIVE')`.
- Table absent = skip; present but incomplete = fail closed for MIS users only (same as AO).
- Check: Task 9 scenario 3 (table absent, active, inactive).

### Task 7 (veronica) users.php department + MIS linking
- :319-328: FINANCE loses AUDIT; MANPOWER PLANNING => `["MANPOWER PLANNING","MIS","AUDIT","ADMIN OFFICE","PMMD"]`; comment "keep in step with ordesk_department_sections()".
- Server-side: right after `normalizeUserFields(...)` in create (:605) and update (the same call after :704): `if ($department === 'MANPOWER PLANNING' && $role !== 'MANAGER') { flash('error','Manpower Planning (whole department) is for role Manager only.'); redirectSelf(); }`.
- :298-301 accessReviewWarnings: add "Parent department needs role Manager" when dept MANPOWER PLANNING and role != MANAGER.
- :20-21: add `mis` profile selection (`$_POST['directory']==='mis' || isset($_GET['mis_link_user'])`, param `mis_link_user`). :1634 area: "Link MIS Directory" button for MIS TC/MANAGER targets (3 aliases), mirror the AO button condition.
- Check: `php -l users.php`; Task 9 scenario 2 asserts the reject.

### Checkpoint A (main, after Tasks 1-7)
- One `php -l` batch on all changed PHP. Grep from Task 2 returns only the LEAVE list. No literal edits outside listed lines.

### Task 8 (karen, frontend-ui-engineering + impeccable) Sidebar: sidebar.php
- :246-248 add `$sb_is_mp_mgr = function_exists('ordesk_parent_manager_covers') && ordesk_parent_manager_covers(['AUDIT','ADMIN OFFICE','MIS']);` and `$sb_is_mis_mgr = function_exists('ordesk_can_manage_mis_personnel') && ordesk_can_manage_mis_personnel() && !$sb_is_mp_mgr;`.
- Audit branch (:2534) directory block :2596-2607: `if ($sb_is_mp_mgr)` -> ONE `<details class="side-dropdown">` "Manpower Planning Directory" (open when on any of the 6 pages), submenu with three small sub-headers (Audit / Admin Office / MIS), each: Dashboard, Directory, My <X> Team (copy link markup of :2602-2604 and :2093-2095). `elseif ($sb_is_audit_tc)` -> existing Audit Directory group unchanged.
- MIS TC/Manager: add an "MIS Directory" group (copy :2090-2097 with mis routes) gated by `$sb_is_mis_mgr` in the branch MIS users render (Grep where `$sb_is_mis` users fall in the :1995-2638 chain; likely the final/support section near :2805-2889) and in the Admin block next to :2089 (admin acting as MIS TC).
- :2054 skip list: add `"MIS_DIRECTORY"`.
- Real buttons/`<details>` like siblings, no link-style toggles, no drawers. English text only.
- Check: collapsed (105px) + mobile drawer + admin banner offset; Audit TC, AO TC menus unchanged (diff shows no edits in their blocks except the new elseif wrapper).

### Task 9 (dume) tasks/manpower-planning-scope/check.php (max 3 scenarios)
Extend the pattern of tasks/admin-office-directory/check.php: CLI, session stubs, fixture DB created + V2_965 + V2_967 imported, fixture DB DROPPED at the end (also on failure, try/finally). Never touch the real DB rows; use `ordesk_ro=1` style read-only where the harness needs it.
1. Parent manager (MANAGER / MANPOWER PLANNING): can_manage audit/AO/MIS true; `ordesk_is_mis_team` + `ordesk_is_system_support_operator` false; `ordesk_is_staff_department` true for AUDIT/ADMIN OFFICE/PMMD, false for HR/BILLING/ADL/ACCOUNTING; delete flags (adjustment :79, charges :32 expressions) true; `ordesk_*_can_manage_account` true only for STAFF of the section, false for TC and own id.
2. Regression truth table: Audit TC, Audit Manager, AO TC, AO Manager, MIS TC, MANAGER/RETAIL, MANAGER/STOCK MANAGEMENT, RETAIL branch user, STAFF/AUDIT: every gate (Task 1 fns, Task 2 expressions, `ordesk_is_branch_user`, `ordesk_is_audit_tc`) equals the pre-patch value (hard-coded expected table). TC or STAFF with dept MANPOWER PLANNING: no parent scope, and users.php reject expression fires. Default profile still resolves audit_directory / AUDIT_DIRECTORY / audit_directory.php.
3. MIS directory: `adir_profile('mis')` tables/route/team_title; `adir_profile_for_department` for 3 aliases; photo selection (directory=mis without can_manage -> default profile; MIS user GET Audit/AO photo -> unavailable); `pacc_state` MIS gate with links table absent (skip), ACTIVE (eligible), INACTIVE (not eligible).
- Check: one run, PASS = done; one rerun after a fix, then report.

### Checkpoint B (main, Session C later: ultron -> edith -> jocasta)
- php -l batch + check.php once; update NEXT.md; no commit/deploy. John imports V2_967 SQL once before upload.

## Impact / Heads-up (area -> why -> check)
1. `ordesk_is_staff_department` callers (access.php:221-252, :491-594, helpers/admin_supplies.php:115,121, live_notifications.php:97-99) -> parent manager gains PMMD + Admin Office module access server-side (no menu, decision 3) -> scenario 1 asserts exact true/false set; see Open question A.
2. Audit Calendar: `$sb_is_audit_tc` (sidebar.php:246) becomes true for Glaiza (it is can_manage, already true for Audit Managers), but raw-TC-only flows (audit_field_reports.php:6, live_notifications.php:976, Transpo Releases) stay TC-only -> she behaves like today's Audit Manager -> see Open question B.
3. Sidebar chain (:1995-2638): Glaiza lands in the Audit branch (:2534) unless she is the oversight email (access.php:279-285, :2110 branch first) -> check with her real email; collapsed/mobile/banner.
4. Photo profile picked by session dept (audit_profile_photo.php:12, profile.php:16, sidebar.php:1978) -> wrong folder or cross-directory read -> Task 5 + scenario 3.
5. Every-request gate (personnel_access.php, called from `ordesk_is_logged_in`) -> MIS half-import locks MIS = System Support out -> import SQL before upload; scenario 3 table-absent case.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| MIS SQL half-imported locks support team | High | Import full V2_967 before upload; table absent = skip |
| Missed literal AUDIT gate -> Glaiza 403 | Med | Task 2 exhaustive list + Grep check |
| `ordesk_dept_staff_can_manage_account` array change breaks Audit/AO | Med | string arg = same path; scenario 2 |
| information_schema denial on live phpMyAdmin also hits MIS readiness | Med | same as AO, unverified live |
| +1 PK query per request (MIS gate) | Low | same cost as AO; optional later UNION |

## Later (not now)
- FINANCE/RETAIL/STOCK parent scope (inert by pure-parent rule; no managers yet).
- MIS job-description JSON (free text until John sends the list).
- PMMD/AO module links for the parent manager (decision 3).
- Combined Manpower Planning overview page; section switcher tabs.
- UNION of AO + MIS employment lookups.

## Open questions (new, for John; build can start with the defaults)
A. Widening `ordesk_is_staff_department` (approved spec) also gives Glaiza hidden server access to PMMD and Admin Office modules (e.g. supply processing via admin_supplies.php:115) with no sidebar link (decision 3). Default = as approved. Alternative = widen only `ordesk_is_audit_team` + the 3 can_manage fns (smaller permission change). Which?
B. As MANAGER she loses raw-TC-only Audit Calendar powers she has today as Audit TC (field report review, daily-report bell, Transpo Releases/download). Default = accept (same as today's Audit Manager).

## John ANSWERS A/B (26 Nov, after plan) - SUPERSEDE the defaults above
A. Manpower Planning Manager needs ONLY the 3 Directories (MIS, Audit, Admin Office) as new module access. No other module access (no PMMD / Admin Office modules, supplies). => Task 1: REMOVE the `ordesk_is_staff_department` widening. Widen only `ordesk_is_audit_team` (Audit modules she already has), the 3 `can_manage` fns, directory/team gates and the photo endpoint. Veronica re-Greps `ordesk_is_staff_department` callers; scenario 1 asserts PMMD / Admin Office modules / admin_supplies = FALSE for her.
B. EVERYTHING she can do today as Audit TC stays unchanged (screenshot: Home, Charges Report, Adjustment Report, Audit Calendar, Transpo Liquidation, Audit Directory, Reports, Masterlist, History Logs, Accounting, System Support, Profile). => the raw-TC-only "LEAVE" items (helpers/audit_field_reports.php:6, helpers/live_notifications.php:976, Transpo Releases/download, `ordesk_is_audit_tc` access.php:85, `$sb_is_audit_tc` sidebar.php:246) now ALSO accept parent manager covering AUDIT. Her sidebar = today's Audit sidebar, with the single Audit Directory entry replaced by the "Manpower Planning Directory" group.
DECIDED (John, 26 Nov: "go default"): keep exactly what she has today (System Support + Accounting unchanged). Was: the screenshot shows System Support + Accounting for her today, but decision 1 said no System Support. Default = keep exactly what she has today (Homer/Veronica check what those menus show her now and preserve it). Remove instead?
