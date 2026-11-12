# Spec: On-site assignment form (Audit Calendar > Schedule Creation)

Status: DRAFT, awaiting approval. No code edited. Date: 2026-11-11.

## Objective
Fix the Head Office / On-site switch and rebuild the On-site form per John's handwritten note, for Audit TC / Audit users who create schedules.

## Findings (source: assets/audit_calendar.js)
- F1 Switch jumps. Clicking "On-site" (data-branch at :581) opens a different form, `renderForm()` (:590). The title changes ("Head Office assignment" to "Add schedule"), the subtitle changes, the tabs are renamed ("Head Office / On-site" to "Branch inventory / Head Office activity") and their order flips. The layout shifts, so it looks like a different page.
- F2 Branch list. Branch code suggestions come only from `acal_branch_suggestions()`, which reads `audit_cal_inventories`. That covers branches already scheduled before, not every branch under the user. Charges holds the full branch list.
- F3 Time. The On-site form has no start or end time. The Head Office form has both (required).
- F4 Reason. The On-site form has "Type of inventory" (Regular / Turnover / Special) and no reason of visit or checklist. The Head Office reasons are in `aci_reasons()` (helpers/audit_calendar_instructions.php:10).

## Requested changes (from screenshots + note)
1. Use one shared tab bar and header: same title, same subtitle, same tab labels and order, and the active tab changes in place. Labels are "Head Office | On-site" on both.
2. Replace "Branch code" with "Location code". Section heading "Branch" becomes "Location". Rename it everywhere in the On-site form (labels, errors, preview, review).
3. The Location code dropdown lists every location the user handles: branches from Charges, plus the SW and Ocampos groups, plus extra locations. The extra location in the note reads "Pmmo Whse" and is unconfirmed (see Q1).
4. "When" comes before "Location": Date (label "Visited date"), Start time, End time. The location field is enabled only after the times are filled.
5. "Reason of visit" dropdown: Regular Inventory, Turnover Inventory, Special Inventory, Others. These three replace the old "Type of inventory" buttons (see Q2). A Remarks field applies to all four reasons (the note braces them to "Remarks").
6. Checklist (checkboxes): Product, Accountability, Permits, Documents & Monitoring, Others. The note draws arrows from Regular, Turnover and Special to the checklist. The word at the right edge ("Keywords"?) is cut off in the photo (see Q3).

## Assumptions (correct me)
A1. English-only UI. Sections stay numbered 1 When, 2 Location, 3 Reason, 4 Checklist, then the existing personnel/instructions section.
A2. Reuse the existing Head Office form look (`tw:sched-input`, three-column When row). No new library, no slide drawer.
A3. The checklist saves as a new column or table on the on-site schedule. The schema change needs John's approval and a manual SQL file. No auto-DDL.
A4. Existing on-site rows and the existing inventory_type values (REGULAR / TURNOVER / SPECIAL / Other) keep working. Regular, Turnover and Special map 1:1 to the new reasons.
A5. The "Month only (no date yet)" option and "Takes more than one day" stay, unless you say to drop them (Q4).
A6. Edit mode (existing row) keeps the location code read-only, as today.

## Commands
- Lint: `php -l audit_calendar.php audit_field_api.php helpers/audit_calendar.php`
- JS: `node --check assets/audit_calendar.js`
- Task check: `php tasks/general-audit-calendar/instructions.test.php`

## Project Structure (expected touch list, max 5 to 6 files)
- assets/audit_calendar.js: shared tab/header, renderForm reorder, reason + checklist.
- assets/audit_calendar.css: only if spacing needs it.
- audit_calendar.php: save_entry fields, location source, version bump.
- helpers/audit_calendar.php: `acal_branch_suggestions()` to the Charges list + SW/Ocampos.
- migrations/V2_8xx_*.sql: checklist and visit reason (manual, needs approval).
- tasks/general-audit-calendar/instructions.test.php: new group.

## Code Style
Match the existing string-built forms: `esc()`, `data-*` hooks, `tw:sched-*` classes, English labels.

## Testing Strategy
Three scenarios, run once: (1) tab switch keeps the header and tabs unchanged; (2) location is locked until the times are filled; (3) saving with a reason + checklist round-trips and old rows still load. No browser screenshots unless you ask.

## Boundaries
- Always: validate server-side (reason in the allowlist, location exists, end time after start time); CSRF unchanged; English UI.
- Ask first: the schema change for the checklist and visit reason; changing the data source of the location list.
- Never: auto-run SQL, deploy, commit, or drop old inventory_type data.

## Success Criteria
- Switching tabs changes only the form body. The title, subtitle and tab labels are identical on both tabs.
- The words "Branch code" no longer appear in the On-site form.
- The location dropdown contains all Charges branches plus the SW and Ocampos groups, and is disabled until the date and both times are set.
- The saved schedule stores visited date, times, location, reason, remarks and checklist, and shows them on the calendar card and the review step.
- Old on-site schedules open and edit without errors.

## Decisions (John, 2026-11-11)
- D1 Extra location is "PMBBD Warehouse" (one entry; location code to confirm in the Plan).
- D2 The new Reason of visit REPLACES "Type of inventory" (my pick; Regular/Turnover/Special map 1:1 to old values).
- D3 Checklist is required: at least one box ticked, for all four reasons.
- D4 Remarks required when the reason is "Others".
- D5 Location field is type-or-pick (searchable combobox). It lists every branch individually, so typing "SW" or "Ocampos" filters to those groups. The value must still be a real location from the list.
- D6 Applies to On-site only; the Head Office form and its reasons stay as they are.
Still open: none blocking. Needs approval, then the manual SQL approval for the checklist and reason columns.

## Original questions (answered above)
- Q1. The extra dropdown item in the note reads "Pmmo Whse". Is it "PMMO Warehouse", "Ammo Whse", or something else? Is it one entry or a group of warehouses?
- Q2. Do the new reasons REPLACE "Type of inventory" (my assumption), or does the On-site form keep both?
- Q3. Is the checklist shown for ALL four reasons or only Regular, Turnover and Special? What does the cut-off word at the right edge say? Is at least one box required?
- Q4. Is "Others" in the reason list a free-text remark, required? (Head Office makes remarks required for Product Inventory.)
- Q5. "SW and Ocampos": do you want them as two group entries in the dropdown (e.g. "SW (all)", "Ocampos (all)") or every individual branch of each group? I will check how Charges tags a branch as SW or Ocampos in the Plan.
- Q6. Should Head Office "Reason of visit" stay as it is, or be aligned to the same list?
