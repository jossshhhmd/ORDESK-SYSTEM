# Implementation Plan: Schedule History + KPI Dashboard (v2)

Spec: `SPEC-audit-schedule-kpi-dashboard.md` v2 - approved by John 12 Nov 2026 incl. 2 migrations,
condition: "hindi magkakasabog-sabog at dapat nababasa ng tama" (data in one place, read correctly).
Saved here, not `tasks/plan.md`: `tasks/todo.md` has open Codex mobile-sidebar tasks (5 Nov), untouched.

## Integrity rules (John's condition)
1. **One writer:** every schedule change goes through one helper `ash_record()` in `helpers/audit_schedule_history.php`. No page writes history directly.
2. **Same transaction:** the history row and the schedule change commit together. If the history insert fails, the change rolls back (no silent change without trail).
3. **Append-only:** history rows are never updated or deleted (not even by "Delete imported data").
4. **One reader:** Entry History view, Cancelled/Changed list and the KPI dashboard all read through the same `ash_*` read functions, so the numbers cannot disagree.
5. **Snapshot before delete:** a cancel stores the full row (JSON) before the existing hard DELETE, so cancelled schedules stay readable.

## Save points that must call `ash_record()` (verified 12 Nov)
| Save point | File:line | Event | Reason required |
|---|---|---|---|
| Onsite create / edit | `acal_save_entry` helpers/audit_calendar.php:907 | CREATE / EDIT | EDIT: yes, if date or auditor changes |
| Onsite cancel | `acal_delete_entry` helpers/audit_calendar.php:930 (hard DELETE :935) | CANCEL | yes |
| Onsite visit details | `acal_save_visit` helpers/audit_calendar.php:115 | VISIT | no |
| H.O create | `acn_create_ho` helpers/audit_calendar_requests.php:105 | CREATE | no |
| RD / Leave approved | `acn_decide` helpers/audit_calendar_requests.php:174 | CREATE | no |
| Daily edit / remove | `acx_save` helpers/audit_calendar_corrections.php:51 | EDIT / CANCEL | yes |
| Calendar import / undo / delete imported | helpers/audit_calendar.php:733, 770, 818 | IMPORT / UNDO_IMPORT (one row per batch) | no |
Not schedule changes (skipped): close report (:1695), report submitted (audit_field_reports.php:80), settings.

## Phase 1 - Migrations (approved)
- `migrations/V2_856_audit_schedule_history.sql`: `audit_cal_schedule_history` (id, source_kind, source_id, event, date_old, date_new, employee_old, employee_new, place_old, place_new, reason_code, reason_remarks, snapshot JSON/LONGTEXT, actor_user_id, effective_user_id, actor_name, created_at; keys (source_kind,source_id,id), (created_at), (reason_code)).
- `migrations/V2_856_audit_master_items.sql`: `audit_cal_master_items` (list_key, code, label, department, company, location, active, sort, updated_by, updated_at; unique (list_key, code)) + seed HO_SECTION from `aci_departments()` and CHANGE_REASON defaults.
- Code checks readiness (`ash_ready()`, like `acx_ready()`); while SQL is not imported, edit/cancel forms show "History is not set up yet" and block (no change without trail).

## Phase 2 - Modules in order
1. schedule-history-trail (Tasks 1-4)
2. ho-section-master + reason list settings (Tasks 5-6)
3. leave-pay-type (Task 7)
4. schedule-kpi-dashboard (Tasks 8-11, from the earlier plan, now reading `ash_*`)
Each module = its own patch ZIP after "GO PATCH", so TC can test in small steps.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| `acal_*` writes use plain `mysqli_query`, no transaction | High | Wrap the touched save points in begin/commit with rollback; check.php forces a history insert failure and asserts the schedule row is unchanged. |
| A save point is missed -> scattered trail | High | check.php calls every save point in the table above and asserts exactly one history row each; grep for `audit_cal_inventories`/`audit_cal_native_daily` writes in the final diff. |
| Onsite edits before this patch have no history | Med | UI note: "History starts on <patch date>". Dashboard counts changes only from that date. |
| Old `LEAVE` requests have no pay type | Low | Shown as "Leave (type not set)". |
| Hard DELETE stays (no soft delete) | Low | Snapshot in history; changing to soft delete would touch every reader - not needed. |

## Checks (per module, one batch)
`php -l` all changed PHP in one command; `node --check` changed JS; one `php tasks/schedule-kpi-dashboard/check.php` run (fixture DB, drops itself). No browser run unless John asks.
