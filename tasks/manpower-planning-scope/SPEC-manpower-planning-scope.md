# SPEC: Manpower Planning scope (Department vs Section) + MIS Directory

Status: DRAFT (Vision, 2026-11-26). Not approved. No plan, no code.
Precedent: V2.965 Admin Office Directory (vault `plans/SPEC-admin-office-directory.md`, `plans/PLAN-admin-office-directory.md`), V2.966 users.php department optgroups.
Next free patch number: V2.967 (NEXT.md tops out at V2.966; Homer re-checks before naming the migration).

NEEDS JOHN'S APPROVAL before build:
- SCHEMA: new MIS Directory tables (migration `migrations/V2_967_mis_directory.sql`, additive only).
- PERMISSION: parent-department MANAGER scope in `helpers/access.php` (widens who passes team/directory gates), MIS Directory gates, photo endpoint `directory` key, users.php accepting `MANPOWER PLANNING` as a stored department value.

## Goal
Separate "Department" (parent, e.g. MANPOWER PLANNING) from "Section" (the value already stored in `users.department`, e.g. AUDIT, MIS). A MANAGER whose stored department is a parent department gets every section of that parent. TC and STAFF stay section-only, exactly as today. First real user: Glaiza Francisco = MANAGER of MANPOWER PLANNING, who must reach Audit Directory + My Audit Team, Admin Office Directory + team, and a new MIS Directory + My MIS Team.

## Users
- MANAGER of a parent department (Glaiza): whole parent, all sections.
- TC of a section (Audit TC, Admin Office TC, MIS TC): own section staff only (unchanged).
- STAFF: own section only (unchanged).
- System Admin: sets accounts in User Control; John changes Glaiza's account himself (data change, not part of the patch).
- Retail branch users (role RETAIL + branch): unaffected.

## Design: section map + scope function (in memory, zero queries)
`helpers/access.php` (one place, next to `ordesk_current_department()` :89):
```php
function ordesk_department_sections(): array {   // parent => sections (stored dept values, incl. legacy aliases)
    return [
        'MANPOWER PLANNING' => ['MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS','AUDIT','ADMIN OFFICE','PMMD','PMDD'],
        'FINANCE'           => ['ACCOUNTING','CASH MANAGEMENT','BILLING','BILLING AND COLLECTION'],
        'STOCK MANAGEMENT'  => ['STOCK MANAGEMENT'],
        'ONLINE AND MARKETING' => ['CREATIVES / MARKETING','CREATIVE MARKETING / ONLINE'],
        'RETAIL'            => ['RETAIL','ADL'],
    ];
}
// True only for raw role MANAGER whose stored department is a PURE parent (a key that is not itself a section value).
function ordesk_parent_manager_covers(array $sections): bool
```
- Rule "pure parent": a parent key that also appears as a section value (RETAIL, STOCK MANAGEMENT) gives NO extra scope. So an existing MANAGER with department RETAIL does not silently gain ADL; FINANCE has no users today, so it is map-only (decision 8). Only MANPOWER PLANNING has effect after this patch.
- Raw role (`ordesk_raw_role()` :31), not effective role: TC never gets parent scope (decision 2).
- Cost: one static array + `in_array`; no DB, no session writes. Session department stays the stored value.
- users.php `$departmentGroups` (:319) is built from this map (plus ADMIN, EXECUTIVE, HR) so the list lives in one place; AUDIT moves from FINANCE to MANPOWER PLANNING (decision 4).

## Gates that change (exact lines, Homer confirms)
| File:line | Today | Change |
|---|---|---|
| helpers/access.php:166 `ordesk_is_staff_department` | role STAFF/MANAGER + exact dept | `|| ordesk_parent_manager_covers($departments)`. Flows into audit/AO/PMMD/ADL/accounting/billing team fns (:219-254) and module access (:491-594). |
| helpers/access.php:789 `ordesk_can_manage_audit_personnel` | dept === AUDIT + TC/MANAGER | also parent manager covering AUDIT |
| helpers/access.php:802 `ordesk_can_manage_admin_office_personnel` | dept === ADMIN OFFICE | also parent manager covering ADMIN OFFICE |
| helpers/access.php (new) `ordesk_can_manage_mis_personnel` / `ordesk_require_mis_personnel` / `ordesk_mis_tc_can_manage_account` | n/a | mirror :802-813 and :64-67; dept MIS + TC/MANAGER, or parent manager covering MIS |
| Literal `$department === 'AUDIT'` page gates: audit.php:31, audit_adjustments.php:28, audit_dashboard.php:36, audit_import.php:29, charges_monitoring.php:28, adjustment_report.php:76, dashboard_prefs.php:24, dashboard_report_authorize.php:17 | exact AUDIT | use `ordesk_is_audit_team()` (or keep literal OR parent check) so Glaiza keeps the Audit access she has today as AUDIT TC |
| helpers/personnel_directory_profile.php:5-34 | audit, admin_office | add `mis` profile; `adir_profile_for_department` maps MIS aliases -> `mis` |
| helpers/personnel_access.php:29-46 | Audit + AO employment gate | add MIS gate mirroring `pacc_admin_office_state` (table absent = skip) |
| audit_profile_photo.php:12 | profile from session dept | accept a whitelisted `directory` key ONLY when that profile's `can_manage` passes; else session-dept default (parent manager has one session dept but three directories) |
| users.php:233-255 module preview, :298 warnings, save handler | no parent value | parent value selectable only for role MANAGER; server rejects parent value for STAFF/TC; preview lists the three directories |

## What stays (must not change)
- `ordesk_is_mis_team` (access.php:257) stays exact: it is System Support (`ordesk_is_system_support_operator` :266). Parent manager does NOT become System Support (see Open question 1).
- `ordesk_is_audit_tc` (:84) and the TC-only reset rights (adjustment_report.php:79, charges_monitoring.php:32, dept AUDIT + raw TC) stay TC-only.
- `ordesk_dept_staff_can_manage_account` (:70-78): target must be STAFF in the profile's section. A parent manager manages STAFF of AUDIT / ADMIN OFFICE / MIS; never TCs, never own account.
- Stored department values of every existing user. Audit TC/Manager and AO TC/Manager behave exactly as now.
- Audit Calendar "Department and sections" picker (helpers/audit_calendar_instructions.php:5-10 + master list) is a field-visit code list, not access; untouched (it still shows Audit under Finance).
- Retail branch logic (`ordesk_is_branch_user` :159).

## MVP (build now)
1. Section map + `ordesk_parent_manager_covers` in access.php; gates in the table above.
2. users.php: groups from the map, AUDIT under MANPOWER PLANNING, parent value MANPOWER PLANNING selectable for MANAGER only (server-side check).
3. MIS Directory via the profile approach (no copied views):
   - `mis_directory.php` = `adir_profile('mis'); require __DIR__.'/audit_directory.php';`, `mis_team.php` -> `audit_team.php` (same as admin_office_directory.php / admin_office_team.php).
   - Profile: department `MIS`, label `MIS`, module `MIS_DIRECTORY`, prefs_key `mis_directory`, team_title `My MIS Team`, photo_dir `mis_profile_photos` (private), jobs_file null (free-text Position), roster null, calendar_links false.
   - Tables (SCHEMA, approval): `mis_directory`, `mis_personnel_links`, `mis_directory_status_ledger`, `mis_personnel_schema` (version 2967). Copy of V2_965 SQL with renamed tables/keys; CREATE IF NOT EXISTS only; verification query against `audit_directory` columns.
   - Module key `MIS_DIRECTORY` everywhere AO added `ADMIN_OFFICE_DIRECTORY` (module catalog, saved chart options, Download Report JS helper).
   - System Admin linking in users.php: "Link MIS Directory" for MIS TC/MANAGER targets (mirror AO Task 9).
4. Sidebar (see UI preview): parent manager lands in the Audit branch (sidebar.php:2534, because `$sb_is_audit` :244 becomes true); add the AO group (copy of :2717-2722) and a new MIS group there. MIS group also in Admin (:2078-2094 area), CEO (:2167 area) and the branch MIS TCs fall into. Add `$sb_is_mis_mgr` next to :248.
5. One check script `tasks/manpower-planning-scope/check.php` (fixture DB, CLI session stubs; extend the pattern of tasks/admin-office-directory/check.php).

## Later (not now)
- Activating FINANCE / RETAIL / STOCK parent scope: no manager assigned yet (decision 8); the "pure parent" rule keeps them inert.
- A separate `users.section` column: rejected by John (decision 6); the map is enough.
- MIS job-description list (`config/mis_job_descriptions.json`): free text until John sends the list.
- PMMD and Admin Office module menus (supply requests etc.) inside the Audit-branch sidebar for a parent manager: access works via `ordesk_is_staff_department`; menu links only if John wants them (Open question 3).
- One combined "Manpower Planning" overview page across the three directories: nice, not needed for the core job.

## Acceptance criteria
- Glaiza (MANAGER, MANPOWER PLANNING) opens audit_directory.php, audit_team.php, admin_office_directory.php, admin_office_team.php, mis_directory.php, mis_team.php: all 200; each lists only its own section's employees and STAFF accounts.
- She keeps the Audit pages she has today (audit.php, Jobs Audit, Audit Calendar overview, Adjustment report) but NOT the TC-only reset buttons (unless Open question 2 says otherwise) and NOT System Support.
- Audit TC (dept AUDIT) sees only Audit; AO TC only AO; MIS TC only MIS; a STAFF in any section gets 403 on every directory.
- A MANAGER with department RETAIL or STOCK MANAGEMENT sees exactly what they see today.
- A STAFF/TC saved with department MANPOWER PLANNING is rejected by users.php server-side.
- No new SQL query on a normal page request from the scope code (MIS employment gate adds one indexed lookup, same cost as AO; see Risks).
- MIS photo upload goes to `mis_profile_photos`; an MIS user cannot GET an Audit or AO employee photo (404).
- Sidebar for Glaiza shows Audit Directory, Admin Office Directory, MIS Directory groups, collapsed + mobile; no link leads to a 403.

## Impact / Heads-up (area -> why -> how to check)
1. `ordesk_is_staff_department` callers (access.php:221-252, :491-594, helpers/admin_supplies.php:115,121) -> widening hands the parent manager PMMD + Admin Office module access, intended by decision 2 but new -> check.php asserts parent manager true for AUDIT/ADMIN OFFICE/PMMD, false for HR/BILLING/ADL; existing STAFF/MANAGER unchanged.
2. Literal `'AUDIT'` page gates (8 files listed above) + dashboard.php:587 `$isAdminOffice` literal -> moving Glaiza off AUDIT silently drops her Audit pages / AO home cards if missed -> Grep `=== ?['"](AUDIT|ADMIN OFFICE)['"]` after build; only TC-only reset lines and data-module keys (admin_data_cleanup.php) may remain.
3. Sidebar branch order (sidebar.php:1995-2638 elseif chain) -> parent manager falls into the Audit branch, so AO/PMMD branches never render for her -> check the three directory groups exist in the Audit branch; collapsed/mobile/admin banner; Audit TC and AO TC menus unchanged.
4. Profile picked by session department (audit_profile_photo.php:12, profile.php:16) -> a parent manager's dept maps to the default `audit` profile, so AO/MIS photo upload would write to the Audit folder -> whitelisted `directory` key + can_manage check; check.php covers cross-directory 404.
5. Every-request employment gate (helpers/personnel_access.php:48-58, called from `ordesk_is_logged_in` :127) -> MIS gate adds a query on every request and can lock out MIS = System Support if the MIS SQL is half-imported (fail closed) -> table absent = skip; test login of an MIS user with SQL imported and not imported.

## Risks
- Gate cost: scope fn is pure PHP (negligible). Real cost is the MIS employment lookup (+1 PK query per request for every user, like AO). Suggestion: fold AO + MIS lookups into one UNION query (optional).
- Audit regression: Audit pages use literal department checks in 8+ files; a missed one = Glaiza 403 (not a data risk). The default `audit` profile must stay byte-identical for Audit callers.
- Lockout: MIS fail-closed on a partial import locks the support team; import SQL before upload (same as V2.965).
- information_schema denial seen on live phpMyAdmin (NEXT 26 Nov) also affects the MIS readiness check; not yet verified live for AO either.

## Suggestions (bug-preventing, optional)
- Derive users.php groups and the access map from the one array (no second list to drift).
- Add `accessReviewWarnings` line "Parent department needs role Manager" so wrong accounts show up in User Control.
- check.php asserts the default profile still resolves `audit_directory` / `AUDIT_DIRECTORY` / audit_directory.php (Audit regression guard).

## UI preview
Sidebar, Glaiza (desktop; mobile drawer shows the same groups):
```
| ORDESK                     |
| Home                       |
| Audit Charges / Jobs Audit |
| Audit Calendar             |
| v Audit Directory          |
|     Dashboard / Directory  |
|     My Audit Team          |
| v Admin Office Directory   |
|     Dashboard / Directory  |
|     My Admin Office Team   |
| v MIS Directory            |
|     Dashboard / Directory  |
|     My MIS Team            |
```
User Control > Department select:
```
[ MANPOWER PLANNING            v]
  -- MANPOWER PLANNING --
     MANPOWER PLANNING (whole department, Manager only)
     MIS / AUDIT / ADMIN OFFICE / PMMD
  -- FINANCE --  ACCOUNTING / CASH MANAGEMENT / BILLING ...
```
Better idea (UI):
1. (Recommended) One collapsible "Manpower Planning" sidebar group with three sub-headers (Audit / Admin Office / MIS) instead of three top-level groups: shorter menu, clear ownership.
2. Department chip on each directory page header ("Manpower Planning > MIS") so a parent manager always knows which section she is editing.
3. A small section switcher (Audit | Admin Office | MIS tabs) at the top of every directory page for parent managers, linking the three routes.

## Open questions
1. Should the MANPOWER PLANNING manager also get MIS System Support powers (`ordesk_is_mis_team`)? Default: NO (directory + team only).
2. Audit TC-only rights (delete imported Adjustment / Audit data: adjustment_report.php:79, charges_monitoring.php:32): Glaiza loses them as MANAGER. Keep TC-only (default) or extend to the parent manager?
3. Sidebar: show PMMD and Admin Office module links (supply requests, etc.) for the parent manager too, or directories only (default: directories only)?
4. MIS employment gate (login block for inactive MIS employees, mirror AO): yes (default, per "mirror AO") or skip for MIS because MIS is System Support?
5. MIS profile department: store only `MIS`, or also accept legacy `MANAGEMENT INFORMATION SYSTEM(S)` users in My MIS Team (default: all three aliases)?
6. Sidebar layout: three separate groups (as requested) or the recommended single "Manpower Planning" group?
