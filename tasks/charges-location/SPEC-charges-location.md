# SPEC: Charges Report > New Entry location (H.O | Retail)

Status: DRAFT, waiting for John's "approve". Source: vault NEXT.md 2026-11-29 "CHARGES NEW ENTRY location redesign"; mockup Design canvas page "Charges location" (artifact Ts2p8Lk78nUmariUiy7tzu, CL-1..CL-4), approved by John.

## Goal
Audit (and other submitters) can enter a charge for a Head Office employee without a branch. The entry starts with **Location * = H.O | Retail**:
- H.O -> Department * -> Section (optional when the department has no sections). No Branch.
- Retail -> Area * -> Branch * (only that area's branches).
Today `Branch / Section *` is required and only lists the branch directory, so H.O charges (e.g. Glaiza Francisco, Audit + Admin, Manpower Planning) cannot be entered properly.

## Users
- Audit / Admin (kind AUDIT/ADMIN, helpers/charges_monitoring.php:950-951): any location.
- Dept/Section managers and staff (DEPT_MANAGER/SECTION_MANAGER/STAFF): any location; their record scope stays by `submitter_department/section/created_by` (helpers/charges_monitoring.php:968-971), unchanged.
- Retail branch users (kind RETAIL): Retail only, Area/Branch locked to their own branch (rule at charges_monitoring.php:346 stays).
- Billing / ADL: read only, no entry change.

## Where the lists come from (found in code, no new master)
- **H.O Departments/Sections**: `ordesk_department_groups()` helpers/access.php:116-127 (same list as users.php). Exclude the `RETAIL` group. A group whose only section is itself (ADMIN, EXECUTIVE, HR, STOCK MANAGEMENT) = no Section select. In MANPOWER PLANNING drop the self entry, so sections = MIS, AUDIT, ADMIN OFFICE, PMMD.
- **Retail Areas -> Branches**: `acd_entry_catalog()['branches']` helpers/charges_entry_catalog.php:10 (code -> group/area/company). Area list = distinct catalog `area` values minus the Head Office areas (MP, FINANCE, MARKETING, IM, ONLINE; see Open question 1). Branch list = catalog codes with that area. JS already receives this catalog (assets/charges_details.js:146).

## What is stored (no schema change)
Columns already exist: `area_ho`, `branch_section` VARCHAR(100) NULL (helpers/charges_monitoring.php:555), `business_group`, `company`.
- **H.O**: `area_ho = 'H.O'` (canonical value, helpers/charges_monitoring.php:39; Records `area=ho` filter charges_monitoring.php:183 already uses it). `branch_section = SECTION`, or the DEPARTMENT name when no section is picked. So `branch_section` is never blank. Department is not stored separately; it is derived from the section via `ordesk_department_groups()` (each section belongs to one group). `business_group`/`company` = what the user picks (no catalog auto-fill for H.O).
- **Retail**: same as today: `branch_section = branch code`, `area_ho/business_group/company` auto-filled from the catalog (charges_monitoring.php:353-360).
- New POST fields: `location` (HO|RETAIL) and `ho_department` (validation only, not a column).
- `submitter_department/section/branch` (charges_monitoring.php:460) are NOT reused for location; they stay "who submitted" for scoping.

## MVP (build now)
1. **Form** helpers/charges_details_form.php:64-65: replace `Branch / Section *` + `Area / H.O` with Location segmented buttons (real `<button type="button">` / radio pair, `aria-pressed`), then H.O: Department * + Section; Retail: Area * + Branch *. Hidden real inputs `area_ho`, `branch_section` filled by JS so the POST shape stays the same.
2. **JS** assets/charges_details.js:135-160: toggle groups, filter Branch by Area, Section by Department, toggle `required` on the visible selects only; keep existing branch -> group/company auto-fill for Retail. Pass department groups to JS the same way the catalog is passed.
3. **Server** charges_monitoring.php:343-361, :411:
   - `location=HO`: require `ho_department` in groups (not RETAIL); if the group has sections, Section must be one of them or blank; set `area='H.O'`, `branch = section ?: department`; skip catalog lookup. RETAIL actor posting HO -> reject ("Branch accounts can only submit charges for their own branch.").
   - `location=RETAIL`: current catalog rule (:347-360) unchanged; additionally the branch's catalog area must equal the posted Area.
   - Edit of an old row: keep today's allowance (:350) that an unchanged existing `branch_section` passes.
   - :411 message -> "Select a Location." / "Select a Department." / "Select a Branch." as applicable.
4. **Bulk Entry** charges_monitoring.php:1072-1080 (UI) + :555-600 (save): one Location toggle above the table for the whole batch; columns become Department * / Section (H.O) or Area * / Branch * (Retail). Server applies the same rules per row (:592). Mixed = two batches.
5. **Edit / backward compat**: form opens in H.O when `area_ho` normalizes to `H.O` or `branch_section` is a department/section name in the groups; otherwise Retail. A saved value missing from the lists is appended as an option (existing pattern at form :64-65). No historical row is rewritten.
6. English-only UI text for every touched label/message.

## Later (not now)
- Workbook Import (helpers/charges_monitoring.php:2087): stays strict/unchanged (John).
- Legacy entry form charges_monitoring.php:1063 (non-details path): unchanged; it still saves a branch and is Audit-only.
- Remap old H.O-like rows (branch MIS/ADMIN/AUDIT with area MP/FINANCE) to `H.O`: data change, needs its own OK.
- Separate `charge_department` column / H.O dashboard by department: schema, not needed for the core job.
- Locking non-audit staff to their own department in the picker: not asked.

## Acceptance criteria
1. Audit user picks H.O -> Manpower Planning -> AUDIT, saves: row has `area_ho='H.O'`, `branch_section='AUDIT'`, goes to Billing as SUBMITTED like today.
2. H.O -> HR (no sections): Section select hidden; saves `branch_section='HR'`.
3. Retail -> MM1 shows only MM1 branches; saving a branch from another area via crafted POST is rejected.
4. RETAIL account sees Retail only with own branch; a crafted `location=HO` POST is rejected.
5. Submitting with no Location, or H.O without Department, or Retail without Area/Branch is blocked by the browser and by the server.
6. Editing an old Retail record and an old record with `branch_section='MIS', area_ho='MP'` opens, saves unchanged without errors.
7. Bulk Entry H.O batch of 2 rows saves both with `area_ho='H.O'`; Retail batch validates Area/Branch per row.
8. Records filter "Branch / Section" lists the new H.O sections (not dropped by :818/:828); dashboard does not show them as UNASSIGNED (:1042).
9. Duplicate check (:433-446) still triggers on a repeated H.O entry (same section/control/amount).
10. CSRF field and `ap_form_token_use` stay; no new permission.

## Impact / Heads-up
- Records filter + branch directory (charges_monitoring.php:818, :828) -> drop blank branches -> H.O always stores a non-blank `branch_section`; check AC 8.
- Dashboard / reports (charges_monitoring.php:1042 UNASSIGNED; helpers/charges_audit_report.php, helpers/charges_overview.php, helpers/charges_overview_years.php group by area/branch) -> new H.O rows roll up under area `H.O`, while old MIS/AUDIT rows stay under MP/FINANCE (split view) -> check Download Report area/branch rows once; see Open question 2.
- Duplicate + company resolution (charges_monitoring.php:437; helpers/charges_monitoring.php:406 key = year+branch+control) -> unchanged, works because branch is filled.
- ADL scope (helpers/charges_monitoring.php:967) -> filters by branch list; H.O sections are not ADL branches, so ADL never sees H.O rows (correct) -> check ADL records count unchanged.
- Old entry form (:1063) and Import (:2087) still require a Branch / Section -> intentionally unchanged; check they still save.
- Branch auto-fill JS (assets/charges_details.js:148) assumes `branch` select always present -> must not throw when H.O is selected (null guards).
- UI CSS: prefix `.acm-page`, read vault rules/ui-global-overrides.md (input/label `!important`); segmented control wraps on mobile, no horizontal scroll.

## Suggestions (optional, bug-preventing)
- One PHP helper `acm_ho_departments()` (groups minus RETAIL, minus self entries) used by form, bulk and server so the three never drift.
- Put the location decision in one server function used by single and bulk save (avoid two copies of the rules).
- check.php: assert HO save, Retail area mismatch reject, RETAIL actor HO reject, old-row edit.

## UI preview
```
Desktop (Charge information)
Location *   [ H.O ]  [ Retail ]
H.O:     Department *  [Manpower Planning v]   Section  [AUDIT v]
Retail:  Area *        [MM1 v]                 Branch * [ASIA v]
SW / Ocampos [SW v]   Company [..v]   Control No. [____]
Charges Type * [Select Charges Type v]

Mobile (stacked)
Location *
[  H.O  ][ Retail ]
Department * [Manpower Planning v]
Section      [AUDIT v]

Bulk Entry
Location for this batch: [ H.O ] [ Retail ]
# | Date | SW/Ocampos | Department * | Section | Company | Control | ...
```
Better idea:
1. (Recommended) Default the H.O Department/Section to the submitter's own department/section (editable), fewer clicks for Glaiza-type users.
2. Show a read-only "Charged to: Manpower Planning / AUDIT" chip next to the Location so the choice is visible before save.
3. In Records, show Department under the branch for `area_ho='H.O'` rows (derived, no schema).

## Checks
- `php -l` on all changed PHP in one command; one check.php run if the plan adds one (fixture DB dropped).
- UI render gate: desktop + mobile of New Entry and Bulk Entry via vault tools/ui-render, then delete shots.

## Open questions
1. Retail Area list: hide the Head Office areas MP, FINANCE, MARKETING, IM, ONLINE? Recommended: yes, hide all five (their codes are H.O sections like MIS, ACCTG, MKTG, PROD/SM, ONLINE).
2. Old rows like MIS/AUDIT saved under area MP/FINANCE: leave as is (reports show them apart from new `H.O` rows)? Recommended: leave as is now; remap later as a separate approved data patch.
3. Should H.O Department/Section default to the submitter's own department/section? Recommended: yes, prefilled but editable (Retail accounts stay locked).

## John's answers (2026-11-29) - AMENDMENTS (override anything above)
1. Retail Area list hides head-office areas (MP, FINANCE, MARKETING, IM, ONLINE): YES ("retail lang, walang head office").
2. Old MIS/AUDIT rows: DO include them. Move old rows that sit under MP/FINANCE for AUDIT/MIS into H.O (area_ho='H.O', Section/Department as in the org list). AUDIT belongs under Manpower Planning, NOT Finance (fix the catalog mapping too). This is a DATA migration: deliver as ONE clean .sql file (no information_schema/verification), John imports after backup; needs his go on the exact row list in the plan. No schema change.
3. NO auto-fill: Location/Department/Section/Area/Branch start BLANK on every new entry, user picks each time (entries are often for another department/section or Retail).
