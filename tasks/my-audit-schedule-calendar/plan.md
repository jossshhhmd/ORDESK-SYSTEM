# Plan: V2.855 Staff-only "View assignments" + "Calendar" renamed to "Audit Schedule" (12 Nov 2026, Claude)

Status: waiting for John's approval. No code edited yet.

## John's context (12 Nov)
1. TC clicks "View assignments" on a staff row in Schedule Monitoring (e.g. Hayden). The calendar
   must show only that staff's items, for every staff in the table.
2. Remove "My Audit Schedule" from the TC sidebar (top item).
3. Rename the sidebar "Calendar" item to "Audit Schedule".

## Findings
- The server already filters by staff (`auditors[]`): Nov 11 shows only Hayden's daily activity.
- Nov 13 "ROSELLA CAMPOS +1 more" is a team inventory where Hayden is a member. The chip uses the
  first team name (`assets/audit_calendar.js:119/155`), so it looks like Rosella's task.
- The TC sidebar is at `sidebar.php:2549-2554`. Regular auditors have a single "Audit Calendar" link to
  their own page. That part does not change.
- The page tab "My Audit Schedule" and "General Audit Calendar" are at `audit_calendar.php:368`. The h1
  "General Audit Calendar" is at `audit_calendar.php:593`.
- The AUDIT_CALENDAR badge sits on "My Audit Schedule" (V2.854). Mark-read happens in
  `assets/ordesk-live-notifications.js:397` (view=mine only).

## Tasks
T1. Staff view shows ONLY that staff (John, 12 Nov: no teammates even on the same day)
- `audit_calendar.php` (~line 795): `$calPayload['focus'] = $focusStaff['full_name'] ?? ''`.
- `assets/audit_calendar.js:119` (normalize): when `focus` is set, keep only the focus name in
  `names`, `pn` and `rn`, so the chip (155), avatars (152), event label (154) and detail panel (444/446)
  show no teammates.
- Also confirm the Nov 13 entry really has Hayden as a member. If it does not, the server filter is
  wrong: fix it in the helper that builds the rows (grep `auditors` in helpers/audit_calendar.php).
- Accept: Hayden view shows "HAYDEN GAYE ALMARIO" with no "+1 more" and no Rosella anywhere (chip,
  avatar, details). Same for every staff row. No change without a staff filter.

T2. Remove "My Audit Schedule" for TC, no dead ends
- `sidebar.php:2549`: remove the item from the TC submenu.
- `audit_calendar.php:368`: remove the "My Audit Schedule" tab in the coordinator page nav.
- Badge: move `data-live-badge="AUDIT_CALENDAR"` to the renamed "Audit Schedule" item, and in
  `ordesk-live-notifications.js:397` also mark read on `workspace=calendar` (no staff filter).
- Keep the `view=mine` route working: notification links and regular auditors still use it.
- Accept: TC sidebar has no My Audit Schedule. The badge shows on Audit Schedule and clears when it is opened. A regular auditor's sidebar is unchanged.

T3. Rename Calendar to Audit Schedule
- `sidebar.php:2554` label "Audit Schedule".
- `audit_calendar.php:368` tab "General Audit Calendar" becomes "Audit Schedule".
- `audit_calendar.php:593` h1 becomes "Audit Schedule".
- Accept: no "General Audit Calendar" text left in the UI (grep). The parent menu "Audit Calendar" stays.

### Checkpoint
John checks on localhost as Glaiza (TC): Hayden view, Rosella view, sidebar items and badge. Then as Hayden: own page unchanged.

T4. Package
- `php -l` (sidebar.php, audit_calendar.php, helpers changed) and `node --check` (2 JS), as one command.
- One ZIP on Desktop `PATCH_V2_855_Audit_Schedule_Rename.zip`, ?v bump, NEXT.md + patch-history. No SQL.

## Risks / not covered
- Uncommitted V2.852/V2.854 changes are in the same files, so the ZIP needs V2.854 live first.
- A TC who is also assigned field work opens it through the notification (view=mine page). There is no sidebar link anymore.
- No browser check unless John asks.
