# Spec: Support "New Request" form redesign + file-for-a-department and schedule-now (System Support)

Status: v3, 9 Nov 2026, Claude. APPROVED by John ("okay approve bro"), including the `for_department` schema change and department notifications. Technical Plan: tasks/support-request-form/plan.md (draft, awaiting Plan approval). No Tasks or code until the Plan and the GO PATCH gate.
Single capability, so no capability map (Phase 0 skipped). Both parts share one page and one command.
File name follows the existing `SPEC-support-*.md` convention instead of a root `SPEC.md`.

## Objective
Two problems on `system_support.php?mode=new`:
1. Department users avoid the form. It is a flat wall of 8+ same-weight fields, the type tiles leave an orphan gap and carry no hints, impact labels are unexplained, the native "Choose Files" button is unstyled, and preferred dates hide in a collapsed section below the fold.
2. Many requests are given verbally. John (Support operator) ends up laying out the request and schedule himself, then the department checks the calendar for updates. Today the only route is Admin Access "acting as", which makes the request look like the user wrote it. It also needs a named person.

Success looks like:
- A requester finishes a typical request in under 60 seconds, with no field they do not understand.
- John can file a request **for a department** (no person needed) and place it on the calendar in one submit.
- The department sees the schedule on the Support Calendar under its own department name.

### Users
- **Requester**: any logged-in department user. Needs a short, guided form.
- **Support operator** (System Admin / calendar owner): same form plus "file for a department" and "schedule now".

## Decisions from John (9 Nov 2026)
1. A department is enough. No person is needed. The person picker is dropped from scope.
2. John lays out the schedule himself. The department checks the Support Calendar for updates. Recommended and adopted: the schedule John sets is confirmed and **published immediately**, with an opt-out checkbox "Keep as draft".
3. V2.809 is already patched (owner-reported). The baseline is V2.809. This patch is incremental from V2.809, tentative **V2.810**, and ships only changed files.
4. Impact wording: John asked me to pick. Adopted: *Can wait / Slows my work / I cannot work*. Stored values stay `MINOR / NORMAL / BLOCKING`.
5. Schema approved: nullable `for_department` on `system_support_requests` via manual SQL.
6. **Department members are notified** when John publishes a scheduled item for their department (changed from the earlier "no notification" recommendation).

## Assumptions (correct me now or I proceed)
1. System Support only. English-only UI. No other module changes.
2. **One additive schema change, needs John's approval at the Plan gate:** nullable `for_department VARCHAR(120)` on `system_support_requests`, in a manual missing-only SQL file. `requester_user_id` is NOT NULL, so a department ticket is owned by the operator who filed it, and `for_department` records who it is for. No new table. No other column.
3. Departments see the work **through the calendar**, not by opening the ticket. Ticket visibility rules and permissions stay unchanged. A department-only ticket is not opened to department members.
4. Department names come from active users' `users.department` values (a dropdown, not free text), so they match the calendar's department filter.
5. "Schedule now" reuses the existing owner-only calendar allocation, publish state and overlap check. It adds no new calendar tables or rules. The existing public projection stays: the department sees only a safe public title and note, never the private ticket text.
6. Standalone scheduling with no ticket already exists as a calendar-owner action. The Plan verifies the selected-day panel offers it with a department choice, and adds only a missing entry point.
7. **Department notifications.** When a department schedule is **published** (not draft), every active user in that department (excluding the operator, capped at 200) gets one in-app notification, new type `DEPARTMENT_SCHEDULED`. The text is safe public text only: department, calendar title, dates. It never includes the ticket subject or description, and it never shows the ticket number. Its link opens the Support Calendar, never the ticket (members cannot open it). Later reschedules and cancellations of that entry do not notify in this patch.
8. Inline panels only. No drawers or overlays. No localStorage.

## Part A: Requester form (everyone)
One page, four numbered sections, using the existing Support UI kit. The context header and the "My Requests" back link stay. Layout: single column up to about 720px, 2 columns for paired fields.

1. **What do you need?** Seven type cards in a balanced grid (no orphan cell). Each has a one-line hint, for example *System Problem: something is broken or wrong*, *Data Correction: a record needs fixing*. The selected card is clear without relying on colour alone.
2. **Details**
   - Subject. The placeholder and the description prompt change with the type.
   - Module / Area as a real searchable select, pre-filled from the page the user came from. No stray "Other" default.
   - Description with a short "Helpful to include" hint per type. The duplicate "Tell us what you need" heading and label are removed.
   - Type-specific extras stay: when it happened, access needed, report or data needed.
3. **Urgency and timing**
   - Impact as three cards: *Can wait / Slows my work / I cannot work*.
   - "When do you need this?" is visible, not collapsed: *No specific date / Around a date / Date range*, with start/end inputs and a note. The helper text says dates are a preference and John confirms the schedule. It maps to the existing `preferred_start_date`, `preferred_end_date`, `preferred_date_note`.
4. **Attachments.** A styled drop area replaces "Choose Files". It lists chosen files with size and a Remove button. It enforces the existing limits (up to 5; jpg, png, webp, pdf, doc(x), xls(x)) and shows errors inline.

The sticky submit bar has idle, sending (button disabled, no double submit) and failed (inline error, input retained) states. Existing draft recovery and the idempotency token are preserved. The no-JS fallback is a plain working form.

## Part B: Operator tools (support operators only)
Shown only when the effective role is a Support operator. While "acting as" a user, the effective role is that user, so these tools are hidden. John returns to System Admin to use them.

- **Filing for**: *Myself* (default) / *A department*. "A department" shows a department dropdown (required). The ticket is stored with `for_department`. Lists and ticket detail show "For: <Department> · filed by <operator>".
- **Schedule now** (optional, collapsed by default): start date, end date, **Calendar title** (default = subject, editable, because the department can see it) and an optional public note. The checkbox "Keep as draft (department cannot see it yet)" is unchecked by default.
  - Submit creates the request and a confirmed, published calendar allocation tagged with the department, in one transaction. The overlap check runs inside that transaction.
  - On overlap, calendar unavailable, or no verified owner, **nothing is saved**. The form returns with all input kept and a clear message naming the conflict.
  - An optional "Overlap reason" field is shown. The existing rule that any overlapping published item needs an explicit reason still applies, and an empty reason on a conflict returns the form with that message.
  - Scheduling does not auto-resolve the ticket. It follows the same status flow as any request.
  - John does not get the usual "new request needs review" or "schedule updated" notification about his own action.
  - When the schedule is published, department members are notified as in Assumption 7.
  - "Schedule now" is available only to the configured calendar owner while the calendar is ready. Otherwise it is hidden with a short reason.
- If the `for_department` column is not yet installed, the "A department" option is hidden and a short operator-only note says to run the SQL. Ordinary requests keep working.
- Access / Permission requests filed for a department follow the normal review. Nothing is granted automatically.

## Commands
```
php -l system_support.php
php -l helpers/system_support.php
php -l helpers/support_calendar.php
node --check assets/support_calendar.js
node tasks/support-ui-upgrade/ui.test.cjs
php tasks/support-calendar/check.php      # isolated fixture DB, drops its own DB
cd tools/calendar-kpi-ui && npm run build:support   # only if Support Tailwind classes change
```
The exact fixture/PHP binary invocation is confirmed in the Plan from `check.php`'s header.

## Project structure (existing files only, plus one SQL)
```
system_support.php            form markup, POST handling, "For: dept" line on lists/detail
helpers/system_support.php    ss_command create_request, validation, history actor, for_department
helpers/support_calendar.php  reuse owner allocation + overlap check + publish (no new rules)
helpers/live_notifications.php  render DEPARTMENT_SCHEDULED with a Support Calendar link
assets/support_ui.css         form sections, cards, dropzone, sticky bar
assets/support_calendar.js    only if shared; otherwise a small scoped inline script
migrations/system_support_request_department.sql   manual, additive, missing-only (needs approval)
tasks/support-request-form/   plan.md, todo.md
tasks/support-calendar/check.php, tasks/support-ui-upgrade/ui.test.cjs   extended
```
Per standing rule, overwrite the same asset filenames and bump `?v=`. No `_v2810`-style copies.

## Code style
Follow the surrounding PHP: procedural `ss_*` helpers, prepared statements through `ss_rows` and `ss_exec`, output through `ss_h()`, the `ss-` class prefix, and no inline styles.
```php
$dept = '';
if (ss_is_support_operator() && ($input['filing_for'] ?? '') === 'department') {
    $dept = ss_text($input['for_department'] ?? '', 120);
    if (!in_array($dept, ss_department_options($conn), true)) {
        throw new InvalidArgumentException('Choose a department to file this request for.');
    }
} // for everyone else the posted value is ignored, never trusted
```

## Testing strategy
TDD: RED first on the real helpers and rendered PHP fragments, then GREEN. Isolated MariaDB fixture, at most three groups. A local headless Edge render is allowed (installed only, screenshots deleted after). I report only what actually ran.
- Fixture: `for_department` is honoured only for operators (a forged value from a non-operator is ignored or rejected); an unknown department is rejected; the ticket is owned by the operator and carries the department; the payload hash includes the department so a retry with a changed target is refused; schedule-now happy path creates a published allocation visible in the public projection under that department; draft opt-out stays hidden from non-owners; the public projection never exposes private ticket text; overlap, no owner or unavailable calendar saves nothing and keeps input; an idempotent retry creates no duplicate ticket or allocation; behaviour is correct before the new column exists (clear "run the SQL" message, no fatal error).
- Render: four sections present; hints per type; dates visible, not collapsed; operator controls absent for non-operators and while acting-as; error and sending states; no inline styles; English only.
- Notifications: a published department schedule creates one event per active department member and none for other departments, the operator or inactive users; draft creates none; the text carries no subject, description or ticket number; the notification link is the calendar; a retry creates no duplicate events; the 200 cap holds.
- Static/UI node tests: dropzone limit, remove file, double-submit guard.
- Regression: the existing 208 fixture assertions and 19 node tests still pass.

## Boundaries
- **Always**: validate the department and dates server-side; keep CSRF and the idempotency token; preserve input on any failure; escape output; keep private-ticket privacy and the safe public calendar projection; English UI; one frontend skill for the build.
- **Ask first**: the `for_department` column (this spec asks for it); any other schema change; new dependencies; changing permissions, roles or ticket visibility; changing the calendar overlap policy; notifying on reschedule or cancel.
- **Never**: let a non-operator set the target department; auto-confirm a schedule for an ordinary requester; auto-grant access; weaken tests or checks; drawers or overlays; commit, push or deploy; touch the live DB; remove existing retry or draft recovery.

## Success criteria
1. All four sections render at 390px and desktop with no horizontal scroll, and every field has a visible label.
2. A requester can submit with keyboard only. Errors are announced and focus moves to the error summary.
3. Dates are visible without expanding anything, and a saved preference appears unchanged on the ticket.
4. A forged `for_department` from a non-operator never changes the ticket (tested).
5. A department ticket shows "For: <Department> · filed by <operator>".
6. Schedule-now is all-or-nothing. A conflict keeps every input (tested). A published result shows on the Support Calendar under that department and the department filter finds it (tested).
7. A duplicate submit or retry produces exactly one ticket and one allocation (tested).
8. All previous fixture and node tests stay green. `php -l` passes on every changed PHP file.

## Out of scope
Person picker, notifying on reschedule/cancel, email or push for notifications, giving department members access to the ticket itself, live summary side panel, bulk filing, editing a ticket's department after creation, a Download Report for this form, touch drag for dates, and any live DB or deployment step.

## Open questions
None. Both earlier questions are answered (schema approved; department notified).
