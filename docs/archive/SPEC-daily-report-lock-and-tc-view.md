# Spec: Daily Activity report — final submit + TC report viewing + UI/UX

Status: APPROVED 2026-11-11 (D1-D4) and BUILT as V2.840; SQL migrations/V2_840_audit_daily_report_reopen.sql is manual (John imports). Assumption A4 "No SQL" superseded by D1. Scope: Audit Calendar, Daily / Head Office activity only (not branch inventory reports).

## Findings (source-checked)
- F1. Staff page `assets/audit_field_operations.js:142-160`: details are a plain label/value list; the report form stays open after submit, so staff can submit unlimited reports (`helpers/audit_field_reports.php:132 afd_submit` has no "already submitted" check).
- F2. TC calendar drawer `assets/audit_calendar.js:451-455`: a daily activity shows only facts + "Edit / Remove". No report, no picture, no submitted/not-submitted state. TC can't "view" anything.
- F3. `afd_list` (`helpers/audit_field_reports.php:120`) calls `afd_activity`, which requires the activity to be assigned to the caller's own identity. A TC reading another staff's activity gets "This activity is not assigned to your account." So TC cannot read reports even if the UI asked. (`afd_picture` already allows coordinator.)
- F4. Day-list drawer (screenshot 2) shows no report state per activity, so TC must open each one blind.

## Objective
1. Staff: one report per daily activity per assigned person. After "Submit report" it is FINAL: no edit, no second submit, no form; the page shows the submitted report read-only (text, picture, time).
2. TC (Audit coordinator): clicking a daily activity shows the submitted report(s) clearly (who, when, text, picture), and a clear "Not submitted yet" state otherwise. The day list shows a Submitted / Not submitted badge per activity.
3. Modern, tidy UI for both: grouped detail card, status badge, spacing, mobile-friendly, no slide-in redesign beyond the existing drawer.

## Assumptions (correct me now)
A1. "Final" = enforced on the server (not just hiding the button). Corrections after submit are NOT offered to staff; a TC/admin can use the existing Edit/Remove on the activity only (no report editing). 
A2. One report per (activity_key, employee_id). Existing rows with more than one report keep showing, oldest first; those staff are treated as already submitted.
A3. "TC" = existing `af_report_coordinator()` (department AUDIT + raw role TC). Admins acting as TC are covered the same way (effective role). Admin / audit-personnel managers (`ordesk_can_manage_audit_personnel`) also view, read-only.
A4. No new table or column. The lock uses a check in `afd_submit` inside the existing transaction plus a lookup; a DB unique index is optional (see Open Questions).
A5. English-only UI text. Reuse existing CSS classes/tokens (`af-*` on staff page, `dhead/dbody/dl/pill` in the drawer). The ui-styling skill (shadcn/Tailwind) does not apply as-is: this is plain PHP + vanilla JS with scoped CSS; I use it only for its hierarchy/spacing/accessibility guidance.

## Commands
- Lint: `php -l helpers/audit_field_reports.php audit_field_api.php` (all changed PHP in ONE command)
- JS syntax: `node --check assets/audit_field_operations.js; node --check assets/audit_calendar.js`
- Task check: `php tasks/general-audit-calendar/instructions.test.php` (existing) plus a small new group in the same file for lock + TC read
- php.exe has been blocked by Application Control in some earlier sessions; if it fails to start I will say "UNLINTED", not claim PASS.

## Project Structure (files expected to change, 5-6)
- `helpers/audit_field_reports.php` — `afd_submit` lock; `afd_list` coordinator path (skip own-assignment check, return all reports for the activity); new `afd_status_for_day` (counts per activity) for badges.
- `audit_field_api.php` — route for the day/status lookup if needed.
- `assets/audit_field_operations.js` + `assets/audit_field_operations.css` — staff detail card, locked read-only state.
- `assets/audit_calendar.js` + `assets/audit_calendar.css` — TC drawer: Report section, badge in day list. Bump `?v=` on both callers (overwrite same filename, per standing rule).
- `tasks/general-audit-calendar/instructions.test.php` — tests.
- No SQL, no schema, no permission changes.

## Design (UI/UX)
Staff page (after open): Back link, then ONE card: title "Daily activity", status badge (Report pending / Report submitted), facts grid (Date, Activity, Section, Work instructions, Source), then a "Report" card.
- Pending: form (What was done, picture, Submit report). Submit shows a confirm line "This report is final and cannot be edited." (inline text under the button, not a modal).
- Submitted: form removed; read-only block: text, picture thumbnail, "Submitted <date time> PHT".
TC drawer (daily activity): header with status badge; facts; "Report" section showing author, time, text, picture, or "No report submitted yet". Footer keeps Edit / Remove.
TC day list: each daily row gets a small badge: Submitted (green) / Not submitted (amber). Inline panel only, no new overlay (matches existing drawer).
States: loading, empty, error (reuse `af-error`), unavailable (migration missing message kept).
Accessibility: badge has text, not color only; buttons keep focus; picture has alt text.

## Code Style
Follow existing: vanilla JS string templates with `esc()`, PHP helpers prefixed `afd_`, `af_error()` for failures, `aper_tx` for writes. No new dependency.

## Testing Strategy
One batch at the end, 3 scenarios max (no browser unless you ask):
1. Staff submits once OK; second submit rejected with a clear error; list shows the report read-only (`can_report=false`).
2. TC lists another staff's activity reports and gets them (previously 404); non-TC non-owner still gets 404/403.
3. Day status helper returns Submitted/Not submitted correctly; picture endpoint unchanged for coordinator.
Plus `php -l` and `node --check`. Race test: two near-simultaneous submits (transaction + `FOR UPDATE` on identity row already exists in `afd_submit`; I add the existence check inside it).

## Boundaries
- Always: server-side enforcement; keep CSRF/auth checks; English UI; overwrite same asset names + bump `?v=`.
- Ask first: adding a DB unique index (schema change), allowing TC to reopen/delete a report, changing who counts as TC.
- Never: commit/push/deploy; touch branch-inventory reports; delete existing report rows; screenshot loops.

## Success Criteria
- A staff member cannot submit twice (UI and API) and sees their report read-only after submit.
- TC clicking a daily activity (from calendar grid or day list) sees the report text/picture/time or "Not submitted yet".
- Day list badges match report existence.
- php -l / node --check / the new check group pass; no existing check weakened.

## Decisions (John, 2026-11-11)
- D1. TC CAN reopen a submitted report; staff can NOT edit or resubmit by themselves. Reopen keeps the old report as history (never deleted); the staff may then submit one new report. Needs one additive nullable column `reopened_at` (+ `reopened_by`) on `audit_cal_daily_reports` via a manual SQL file (schema change: needs John's OK at plan approval). Lock rule = no report row without `reopened_at`.
- D2. No unique index; code-level lock inside the existing transaction (a unique index would block reopen anyway).
- D3. Show all reports for an activity (reopened ones marked "Reopened by TC <time>").
- D4. Bell notification to Audit TC(s) when a report is submitted, and to the staff when their report is reopened. Reuse `helpers/live_notifications.php`; recipient lookup decided in plan.

## Open Questions
None blocking. To confirm at plan: exact TC recipient set for D4 (all Audit TCs vs. only TC over that staff).
