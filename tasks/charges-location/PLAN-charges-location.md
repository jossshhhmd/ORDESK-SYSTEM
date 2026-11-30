# PLAN: Charges New Entry location (H.O | Retail) - V2.984

Source: `tasks/charges-location/SPEC-charges-location.md` (approved by John 2026-11-29; the "AMENDMENTS" section wins).
Owners: veronica = PHP/backend, karen = form UI/JS/CSS, dume = check.php. No commit/deploy. One `php -l` batch + one check.php run.

## Decisions (from code)
- `ordesk_department_groups()` helpers/access.php:116-127 already puts AUDIT under MANPOWER PLANNING (:122). The wrong mapping is in the **entry catalog**: `AUDIT` has `"area": "FINANCE"` (helpers/charges_entry_catalog.php:~36-40). Fix that one value only. access.php is not touched.
- Catalog HQ codes (from a php dump of `acd_entry_catalog()`): ACCTG, AUDIT, BILLING, TREASURY = FINANCE; ADMIN, MIS, PMMD = MP; MKTG = MARKETING; ONLINE = ONLINE; PROD-SW, PROD-OCAMPOS, SM-SW, SM-OCAMPOS = IM. Retail areas left: MINDANAO, MM1, MM2, MM3, NORTH, OFJI, SOUTH (M), SOUTH (P), VISAYAS.
- One rule set for single save and bulk save: a new helper `acm_resolve_location()`, so the two never drift (spec suggestion).
- POST shape stays the same (`area_ho`, `branch_section`) plus `location` (HO|RETAIL) and `ho_department`. No schema change.
- The legacy form (charges_monitoring.php:1063, Audit, non-details) and Import (:2087) do not post `location` and keep today's code path. The new rules apply only when `charges_details=1`, or in bulk mode.
- Blank by default (Amendment 3): a new entry has no Location pressed and no Department/Section/Area/Branch selected. Exception: a RETAIL account gets Retail with its own branch, locked (spec "Users"; this is a permission lock, not auto-fill).

## Tasks

### T1 (veronica) Shared helpers - helpers/charges_monitoring.php, insert after `acm_adl_scope_branches()` :931-937
- `acm_ho_departments()`: `ordesk_department_groups()` minus `RETAIL`. Drop the self entry when a group has other sections (MANPOWER PLANNING -> MIS, AUDIT, ADMIN OFFICE, PMMD). Groups whose only section is themselves (ADMIN, EXECUTIVE, HR, STOCK MANAGEMENT) -> `[]` = no Section select. Add `require_once __DIR__.'/access.php'` only if it is not loaded yet (Grep first).
- `acm_retail_areas()`: distinct catalog areas minus `['MP','FINANCE','MARKETING','IM','ONLINE']`, natural sort.
- `acm_resolve_location(array $actor, $location, $dept, $section, $area, $branch, $group, ?array $existing): array` returns `['area','branch','group','company']` (company `null` = keep the posted one) or throws an Exception with English text:
  - `location` not HO/RETAIL -> "Select a Location."
  - Old-row allowance first: if `$existing`, the branch equals `strtoupper(trim(existing.branch_section))` and the area equals `acm_normalize_area_ho(existing.area_ho)` -> return the values unchanged (today's :350 rule).
  - HO: a RETAIL actor -> "Branch accounts can only submit charges for their own branch." The dept must be a key of `acm_ho_departments()`, else "Select a Department.". If the group has sections, the section must be blank or in the list, else "Select a valid Section.". Return `area='H.O'`, `branch = section ?: dept`, group = posted SW/OCAMPOS or '' (no catalog lookup).
  - RETAIL: a RETAIL actor needs `branch === actor.branch` (keep :346). The area must be in `acm_retail_areas()`, else "Select an Area.". The branch must be in the catalog with `catalog.area === area`, else "Select a Branch from this Area.". A posted group that differs from the catalog group gives the existing :355 message (reword it to "The selected Branch does not belong to this SW / Ocampos group."). Return the catalog area/group/company (as :357-359).
- Check: `php -l`; T7 scenarios.

### T2 (veronica) Single save - charges_monitoring.php:343-361 and :411
- Keep :341-345. Wrap :346-361 so that `if ($detailsEntry)` calls `acm_resolve_location($acmActor, $_POST['location']??'', $_POST['ho_department']??'', $_POST['ho_section']??'', $area, $branch, $businessGroup, $existing)` and assigns the result. The `else` branch keeps today's :346-361 code exactly (legacy Audit form plus the `!$isAudit` path).
- :411 stays as a safety net. Its text becomes "Select a Location." when `$detailsEntry`, otherwise it keeps "Branch / Section is required.".
- Do not touch: duplicate check :433-446 (keyed on `branch_section`, which is always filled), CSRF/`ap_form_token_use`, the retry session (`acd_entry_retry`). The retry must keep `location`/`ho_department`/`ho_section` (Grep where `acd_entry_retry` is written, then add the 3 keys).
- Check: AC 1-6, 9, 10.

### T3 (karen) Details form - helpers/charges_details_form.php:7-14, :62-66, :104-106
- :7-14: `$areaOptions = acm_retail_areas();` plus `$hoDepartments = acm_ho_departments();`. Work out the edit state: H.O when `acm_normalize_area_ho(area_ho)==='H.O'` or branch_section is a dept key or a section in `$hoDepartments`. Retail when branch_section is not blank. Otherwise blank. Derive `$formDept`/`$formSection` from the section.
- Replace :64-65 with: a `Location *` group of 2 `<button type="button" class="acd-loc" aria-pressed>` (H.O, Retail) plus a hidden `name="location"`; an H.O block with `Department *` select (`name="ho_department"`) and `Section` select (`name="ho_section"`, hidden when the dept has no sections); a Retail block with `Area *` select and `Branch *` select. The real `area_ho`/`branch_section` become hidden inputs filled by JS. Remove the static `required` on Branch. A saved value missing from a list is appended as an option (same pattern as :64). RETAIL actor: H.O button disabled, Retail pressed, area/branch preset and locked.
- :104 add `<script type="application/json" id="chargesHoDepartments">` (same json_encode flags). :106 bump `charges_details.js?v=831` -> `?v=832`, same file name.
- Check: render (T8). English labels only.

### T4 (karen) Form JS - assets/charges_details.js:135-170 (branch block at :146-164)
- Location buttons toggle `aria-pressed`, set the hidden `location`, show/hide the blocks, and set `required` only on the visible selects (Location missing = block submit with a message next to the group).
- Dept -> Section options. Area -> Branch options (filter `catalog.branches[code].area === area`, plus the existing group filter at :163). On change, write the hidden `area_ho`/`branch_section` (H.O: `'H.O'` and `section || dept`).
- Keep the Retail branch -> group/company fill at :148-160. Add null guards so H.O mode never throws (spec heads-up).
- Check: no console error in the render; `node --check assets/charges_details.js` if node is installed.

### T5 (karen UI + veronica save) Bulk Entry - charges_monitoring.php:1072-1080 (UI), :1342-1388 (inline JS), :549-600 (save)
- UI: above `.bulk-wrap` add the same Location segmented control for the whole batch (hidden `name="location"`, blank by default). Columns :1076 `Branch / Section *` + `Area / H.O` become `Department *` + `Section` (H.O) or `Area *` + `Branch *` (Retail). `rowHtml` (:1372) builds the selects from `acm_ho_departments()` / `acm_retail_areas()` / the catalog (JSON next to `branchDirectory` :1342). Switching Location re-renders the empty rows; a batch that has data asks for confirmation first. `fillBulkBranch` (:1383) keeps working for Retail.
- Save :549: read `$batchLocation = $_POST['location']`. Add `ho_department`, `ho_section`, `area_ho` to the has-data keys at :563. At :570-572 call `acm_resolve_location($acmActor, $batchLocation, ...row..., null)` inside a try. The exception text goes to `$rowErrors` (all-or-nothing stays). Drop the :592 line (the resolver covers it).
- Check: AC 7. Mixed batch = two saves (as spec).

### T6 (veronica) Catalog fix - helpers/charges_entry_catalog.php AUDIT entry (~:36-40)
- `"area": "FINANCE"` -> `"area": "MP"` for `AUDIT` only. Callers checked: charges_monitoring.php:348 (server area fill, now HQ-hidden), helpers/charges_monitoring.php:299 (company only), helpers/audit_calendar.php:1274 (group only), charges_details.js catalog. None depend on AUDIT=FINANCE.

### T7 (veronica writes SQL; NEEDS JOHN GO on the row list) Data migration - tasks/charges-location/V2_984_charges_ho_location.sql
- File content (only this, no information_schema, no SELECT/verification):
  ```sql
  UPDATE audit_charge_monitoring
     SET area_ho = 'H.O'
   WHERE UPPER(TRIM(branch_section)) IN ('MIS','AUDIT')
     AND UPPER(TRIM(area_ho)) IN ('MP','FINANCE');
  ```
- `branch_section` stays MIS/AUDIT (these are already Manpower Planning section names, access.php:122). business_group/company stay as they are. This also covers paired EMPLOYEE rows in the same table.
- Before delivery John counts the rows in phpMyAdmin (NOT in the .sql): `SELECT branch_section, area_ho, report_year, COUNT(*) n FROM audit_charge_monitoring WHERE UPPER(TRIM(branch_section)) IN ('MIS','AUDIT') AND UPPER(TRIM(area_ho)) IN ('MP','FINANCE') GROUP BY 1,2,3;`. John says go on that list, then the file goes into the ZIP. Import after a backup.
- Not included (ask John): ADMIN/PMMD (area MP) and ACCTG/BILLING/TREASURY (FINANCE) old rows. These are H.O too, but John named only MIS/AUDIT.

### T8 (dume) tasks/charges-location/check.php - pure function, no DB, so no fixture to drop
1. HO: MANPOWER PLANNING/AUDIT -> `H.O`/`AUDIT`; HR + blank section -> `HR`; MANPOWER PLANNING + section `HR` -> throws.
2. Reject: Retail area MM1 + a branch from another area -> throws; Retail `MIS`/area `MP` (new row) -> throws; RETAIL actor + location HO -> throws; missing location -> throws.
3. Old row: existing `MIS`/`MP` posted unchanged as RETAIL -> passes unchanged; plus `acm_ho_departments()['MANPOWER PLANNING']` == MIS, AUDIT, ADMIN OFFICE, PMMD and `acm_retail_areas()` has none of the 5 HQ areas.
- Run: `php -l` batch (charges_monitoring.php, helpers/charges_monitoring.php, helpers/charges_details_form.php, helpers/charges_entry_catalog.php, check.php), then `php tasks/charges-location/check.php`.

### T9 (main) UI gate + ZIP
- Read vault `rules/ui-global-overrides.md` before CSS. Prefix `.acm-page`/`.charges-details` (input/label `!important`). The segmented control wraps on mobile, no horizontal scroll. If `assets/charges_details.css` changes, bump `?v=535` -> `?v=536` at charges_monitoring.php:1014 (same file name).
- Render New Entry with H.O selected, desktop + mobile (max 2 shots) via vault `tools/ui-render/`, look, fix, delete shots and scratch DB.
- ZIP `Desktop/ORDESK_V2.984_charges_location.zip`, one file, .NET ZipFile with forward-slash paths. V2.984 is free (last = V2.983 in patch-history:474 / NEXT.md:16); check again just before zipping. The SQL goes in only after John's go (T7).

## Order / checkpoints
T1 -> T6 -> T2 -> (T3+T4 karen || T5 save veronica) -> T5 UI -> T8 -> T7 count by John -> T9.
Checkpoint after T2: `php -l` + T8 scenarios 1-3 pass before UI work.

## Impact / Heads-up (check per item)
- Records "Branch / Section" filter :818 and branchDirectory :828 skip blank branches -> H.O always writes `section ?: dept` -> check AC 8 (AUDIT/HR listed).
- Records area filter :182-183 (`area=ho` / `branch`) -> new and migrated rows move from branch view to H.O view -> expected; check the counts once.
- Dashboard UNASSIGNED charges_monitoring.php:1042, helpers/charges_monitoring.php:1468 + helpers/charges_audit_report.php, charges_overview*.php -> after T7, MIS/AUDIT totals move from MP/FINANCE to H.O in charts and the Download Report -> check one report year.
- ADL scope helpers/charges_monitoring.php:931/967 -> H.O sections are not ADL branches -> ADL counts unchanged.
- Bulk save before had NO catalog check (:592 only checked non-blank) -> Retail bulk rows with a non-catalog branch (master BRANCH_SECTION :822) are now rejected -> intended; mention it in the report.
- Bulk access `acm_actor_can($a,'bulk')` helpers/charges_monitoring.php:979 -> unchanged; RETAIL is blocked by the resolver anyway.
- Legacy form :1063 and Import :2087 -> no `location` -> old path; check that a legacy Audit edit still saves.
- JS :148 branch auto-fill -> null guards in H.O mode.

## Later (not now)
- Separate `charge_department` column / H.O dashboard by department: schema, not needed.
- Migrate ADMIN/PMMD/ACCTG/BILLING/TREASURY old rows: John named only MIS/AUDIT.
- Remove HQ codes from the catalog entirely: the old rows and the legacy form still use them.

## Needs John
- GO on the T7 row list (count query above) before the .sql goes into the ZIP. Data change; import after a backup.
- Should old ADMIN/PMMD (MP) and ACCTG/BILLING/TREASURY (FINANCE) rows also move to H.O? (Default: no.)
- No permission/payment/schema change in this plan.

## John's answers (2026-11-29, after plan) - AMENDMENT to T7 (overrides T7 WHERE list)
- Manpower Planning group (helpers/access.php:122 = MANPOWER PLANNING, MIS, AUDIT, ADMIN OFFICE, PMMD; John confirmed incl. Admin Office) are all H.O. T7 migration covers old rows whose branch_section is one of MIS, AUDIT, ADMIN OFFICE, PMMD (also ADMIN / PMBBD spellings if they exist as stored values - count first), area_ho in (MP, FINANCE) -> 'H.O'.
- FINANCE group (ACCOUNTING, CASH MANAGEMENT, BILLING, BILLING AND COLLECTION) NOT moved. Head Office Department list for the H.O picker = ordesk_department_groups() minus RETAIL.
- John still gets the row-count query + go before the SQL enters the ZIP.
