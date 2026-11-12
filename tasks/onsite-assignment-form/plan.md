# Plan: On-site assignment form (spec: SPEC-onsite-assignment-form.md, approved 2026-11-11)

Skill for UI: impeccable (Operate mode, scoped refinement; keep incumbent look, `tw:sched-*`, `.fsec`, `.tabs`).

## Findings from Plan phase
- Full branch list already exists: `abc_load_branch_catalog($conn)` (helpers/audit_branch_catalog.php:285). It merges the branch master table, RETAIL users, Audit master options and Audit history. Groups SW / OCAMPOS come from `abc_operational_group_for_branch()` and `users` (RETAIL not in the Ocampos list = SW). No new Charges query needed.
- `acal_branch_suggestions()` (helpers/audit_calendar.php:1584) reads only `audit_cal_inventories`. Save check `audit_calendar.php:147` uses the same list, so widening this one function widens the dropdown AND the server check.
- `audit_cal_inventories` has NO time columns and NO checklist/reason columns (helpers/audit_calendar.php:86-116). A schema change is required for start/end time, reason and checklist.
- Consumers read `inventory_type` (type_group, export, card colour). Keep writing it from the reason so they do not change.

## Design
1. Suggestions: catalog entries merged with history metadata (company/area), plus one extra entry `PMBBD-WH` "PMBBD Warehouse" (code proposed, 30-char column is enough). Each entry also carries `group` (SW/OCAMPOS) so typing "SW" or "Ocampos" filters.
2. JS (assets/audit_calendar.js): shared header/tab bar for both forms ("Head Office | On-site", same title + subtitle); renderForm order = When (Visited date, Start, End) then Location (disabled until date+start+end set) then Reason + Remarks then Checklist then team. Replace "Branch code" with "Location code" and heading "Branch" with "Location" everywhere in the On-site form. `showSug()` becomes a type-or-pick list that matches code, name, company and group.
3. Reason of visit replaces type buttons: Regular Inventory, Turnover Inventory, Special Inventory, Others. Maps to inventory_type REGULAR / TURNOVER / SPECIAL / OTHER. Remarks required for Others. Checklist (Product, Accountability, Permits, Documents & Monitoring, Others) requires at least one box for all reasons.
4. Server (audit_calendar.php save_entry + helpers): validate reason in allowlist, checklist codes in allowlist and non-empty, end time after start time, location in widened list. Edit mode keeps location read-only. Old rows with no reason/checklist load without errors (checklist rule applies to new saves and to edits that touch these fields).
5. Schema (NEEDS JOHN'S APPROVAL, manual file, no auto-DDL): `migrations/V2_8xx_audit_cal_onsite_visit.sql` adds to `audit_cal_inventories`: `start_time TIME NULL`, `end_time TIME NULL`, `visit_reason VARCHAR(12) NOT NULL DEFAULT ''`, `visit_checklist VARCHAR(120) NOT NULL DEFAULT ''` (comma codes). Code must tolerate the columns being absent until the file is run (column-exists guard) so localhost does not break.

## Files (6)
assets/audit_calendar.js, assets/audit_calendar.css (only if needed), audit_calendar.php, helpers/audit_calendar.php, migrations/V2_8xx_*.sql, tasks/general-audit-calendar/instructions.test.php (new group).
Overwrite same asset names; bump `?v=`.

## Risks
- Calendar card/preview/review step must show times, reason, checklist (spec success criterion). Find the render points while building.
- `audit_calendar.php`, JS and tests already have uncommitted edits from V2.840/V2.841: edit in place, do not revert.
- Month-only and multi-day inventories conflict with a single visited date + times. Spec A5 keeps them; times apply when a date is set.

## Verify (once)
`php -l audit_calendar.php audit_field_api.php helpers/audit_calendar.php` + `node --check assets/audit_calendar.js` + `php tasks/general-audit-calendar/instructions.test.php`, then detector once on the JS/CSS. No browser.
