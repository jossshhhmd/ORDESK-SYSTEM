# Schedule History + KPI Dashboard tasks (v2, 12 Nov 2026, Claude; plan pending review)

## Module 1: schedule-history-trail (patch 1)
- [x] Task 1 (done 12 Nov, check.php 18/18): Migrations + `ash_record()` / `ash_ready()` / `ash_history()` (S)
  - Files: `migrations/V2_856_audit_schedule_history.sql`, `migrations/V2_856_audit_master_items.sql`, `helpers/audit_schedule_history.php`, `tasks/schedule-kpi-dashboard/check.php`.
  - Acceptance: record + read round-trip; failure inside transaction rolls back caller's change; no UPDATE/DELETE on history anywhere.
  - Verify: check.php; php -l.
- [x] Task 2 (done 12 Nov, check.php 27/27; VISIT event dropped: visit details are inside CREATE/EDIT snapshot): Onsite save points (M)
  - `acal_save_entry`, `acal_delete_entry` (snapshot before DELETE), `acal_save_visit`, import/undo/delete-imported batch rows; Edit/Cancel form gets required Reason of change (from CHANGE_REASON list) + remarks.
  - Files: `helpers/audit_calendar.php`, `audit_calendar.php`, `assets/audit_calendar.js`, check.php.
  - Acceptance: edit date without reason -> 422; with reason -> 1 EDIT row (old/new date); cancel -> CANCEL row with snapshot, branch row gone; rollback test passes.
  - Verify: check.php; php -l; node --check.
- [x] Task 3 (done 12 Nov, check.php 33/33, instructions.test.php 4/4 groups): Daily save points (S)
  - `acn_create_ho`, `acn_decide`, `acx_save` (reason required on EDIT/REMOVE).
  - Files: `helpers/audit_calendar_requests.php`, `helpers/audit_calendar_corrections.php`, `assets/audit_calendar.js`, check.php.
  - Acceptance: each call writes exactly 1 history row; corrections table still written as before.
  - Verify: check.php; php -l; node --check.
- [x] Task 4 (done 12 Nov, check.php 39/39; endpoint in audit_field_api.php action=schedule_history): Entry "History" view (S)
  - Button on entry -> inline panel (no slide drawer) listing events: date, who, event, old -> new, reason. Body text >= 16px, phone width OK.
  - Files: `audit_calendar.php`, `assets/audit_calendar.js`, `assets/audit_calendar.css`.
  - Acceptance: shows all events in order for an onsite and an H.O entry; "History starts on <date>" note.
  - Verify: node --check; php -l.

### Checkpoint 1
- [ ] check.php all pass; John imports 2 SQL on localhost and tests edit/cancel/history; GO PATCH -> ZIP 1.

## Module 2: ho-section-master + reason list (patch 2)
- [x] Task 5 (done 12 Nov, V2.857): Settings: H.O sections + Reasons of change (S)
  - Add/edit/deactivate (no delete); TC or admin access only; staff read-only.
  - Files: `audit_calendar.php` (settings), `helpers/audit_schedule_history.php` (master read/write), check.php.
  - Acceptance: non-TC/non-admin POST -> 403; deactivated item hidden in forms but label kept in history.
- [x] Task 6 (done 12 Nov, V2.857; Company/Location shown read-only under the picker): H.O form reads master (S)
  - `aci_departments()` reads `audit_cal_master_items` (fallback to current list if not ready); picking a section auto-fills Department + Company (+ Location for PMMD).
  - Files: `helpers/audit_calendar_instructions.php`, `assets/audit_calendar.js`, check.php.
  - Acceptance: existing section codes unchanged; new section appears in form.

## Module 3: leave-pay-type (patch 2, same ZIP)
- [x] Task 7 (done 12 Nov, V2.857): Leave with pay / without pay (S)
  - Request form: Leave with pay (`LWP`) / Leave without pay (`LWOP`); calendar text "Leave with pay" / "Leave without pay"; old `LEAVE` -> "Leave (type not set)".
  - Files: `helpers/audit_calendar_requests.php`, `audit_calendar.php`, `assets/audit_calendar.js`, check.php.

### Checkpoint 2
- [ ] check.php all pass; John tests; GO PATCH -> ZIP 2.

## Module 4: schedule-kpi-dashboard (patch 3)
- [x] Task 8 (done 12 Nov, V2.862): `helpers/audit_schedule_kpi.php` normalize rows (onsite, H.O via master codes, leave types, reasons from `ash_*`).
- [x] Task 9 (done 12 Nov, V2.862): Onsite section (Visited, Remaining, Reasons of visit, Changes by reason; Company/Area; period picker + From-To).
- [x] Task 10 (done 12 Nov, V2.862): H.O section (Department/Company/Section) + clickable Cancelled/Changed list.
- [x] Task 11 (done 12 Nov, V2.862): Personnel chart (H.O, Onsite, Absent, LWP, LWOP, RD, Present) + Download Report; large text.

### Checkpoint 3
- [ ] check.php numbers match for month, quarter, year, From-To; John tests; GO PATCH -> ZIP 3.
