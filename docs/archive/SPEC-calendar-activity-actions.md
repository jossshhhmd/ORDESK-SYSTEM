# Draft spec: Calendar activity actions and Head Office drawer

Status: user approved scope, 5 November 2026; TC alone may edit and remove. Technical plan requires review. Latest application patch V2.783 is local/packaged; hosting baseline unknown.

## Objective and success criteria
- Clicking a daily activity in Calendar opens its details. Only the effective Audit Team Coordinator may edit or remove an individual activity; enforce this on the server as well as in the UI. Editing and removing must not silently affect other staff, dates, inventory rows, or unrelated activities. Confirm removal before it takes effect.
- Add schedule > Head Office activity displays the existing Head Office form (date, active staff and optional time) directly in the same drawer and saves there, without navigating to a separate Head Office page or browser tab. Retain the established validation and conflict behavior; adapt the layout for the drawer.
- Existing inventory actions, staff privacy, effective-role authorization, audit history, import receipts and Undo, and approved request integrity must remain correct. Conflicts or stale changes produce a clear error without partial writes.
- Open question: For an activity created by an approved RD/Leave request, should edit/delete also change that request and its approval history? For imported entries, should edits survive receipt Undo and subsequent imports? These rules must be agreed before implementation.

## Existing context and structure
PHP/MySQLi, MariaDB, vanilla JavaScript and CSS. `audit_calendar.php` routes coordinator actions and serves the Calendar; `assets/audit_calendar.js` renders drawer/details. `audit_time_off.php` currently serves the Head Office form; `helpers/audit_calendar_daily.php` and `helpers/audit_calendar_requests.php` manage daily records and requests. Inspect exact consumers, authorization and storage before planning changes. Existing daily details state imported activities are read-only; Head Office selector is currently a link.

## Style and boundaries
Targeted changes, preserve line endings and existing conventions. Example from current source: `if (r.kind === 'daily') {` selects the daily detail flow. Validate inputs, use existing CSRF and effective-role server guards, escaped output, prepared queries and transactional conflict handling. Preserve provenance and private request reasons. No automatic deployment, commit or destructive database operation. Schema, permission or data model changes require an explicit reviewed plan; no new dependencies without approval.

## Checks and commands
After approved implementation, run applicable commands on all changed files, e.g.:
```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l audit_time_off.php
node --check assets/audit_calendar.js
git diff --stat -- audit_calendar.php audit_time_off.php assets/audit_calendar.js
```
Also lint any other changed PHP/JS files. At most three focused scenarios: (1) edit/delete individual entries and conflict/confirmation; (2) same-drawer Head Office save and validation; (3) role/CSRF/privacy plus import/request integrity. Use isolated fixtures for write checks; no browser or live testing under project rules. Back up changed files and package only after implementation authorization.
