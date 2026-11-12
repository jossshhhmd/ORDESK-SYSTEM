# SPEC V2.855: Staff-only "View assignments" + "Audit Schedule" rename (12 Nov 2026, Claude)

Status: DRAFT, waiting for John's approval. Plan: `tasks/my-audit-schedule-calendar/plan.md`.

## 1. Objective
A Team Coordinator (TC) opens Schedule Monitoring and clicks "View assignments" on any staff row.
The calendar must show only that staff's work. Teammates on the same task or day must not appear.
The TC sidebar should also have one calendar entry, named "Audit Schedule".

Users: TC / Audit coordinators (sidebar `$sb_is_audit_tc`). Regular auditors are unaffected.

## 2. Requirements and acceptance criteria
R1. Staff view = that staff only
- URL `audit_calendar.php?view=dashboard&workspace=calendar&auditors[]=<id>` (one staff).
- Chip label, avatars, event label and detail panel (Inventory count / Report closed names) show
  only the focused staff. Example: Hayden view, Nov 13 shows "HAYDEN GAYE ALMARIO", with no "+1 more" and no Rosella.
- Entries where the staff is not a member do not appear at all. This needs a check: if the Nov 13 row does not include Hayden, fix the server filter.
- Daily activities of other staff are not shown (already true).
- Works for every staff row. With no staff filter, or with 2+ staff, behavior is unchanged.

R2. Remove "My Audit Schedule" for TC
- Gone from the TC sidebar submenu (`sidebar.php:2549`) and from the coordinator page tab (`audit_calendar.php:368`).
- The AUDIT_CALENDAR badge moves to the "Audit Schedule" item. It is marked read when the TC opens
  `workspace=calendar` with no staff filter (`assets/ordesk-live-notifications.js:397`).
- The `view=mine` route still works: notification links and regular auditors use it. No dead links.
- A regular auditor's sidebar ("Audit Calendar" single link) is unchanged.

R3. Rename "Calendar" to "Audit Schedule"
- Sidebar item `sidebar.php:2554`, page tab `audit_calendar.php:368`, page h1 `audit_calendar.php:593`.
- After the patch, grep finds no visible "General Audit Calendar". The parent menu "Audit Calendar" stays.

## 3. Commands
- `C:\xampp\php\php.exe -l sidebar.php audit_calendar.php [+ any changed helper]` (one call)
- `node --check assets/audit_calendar.js` and `node --check assets/ordesk-live-notifications.js`
- `php tasks/my-audit-schedule-calendar/check.php` (small assert script, see 6)

## 4. Project structure (files touched)
- `audit_calendar.php`: `$calPayload['focus']`, tab and h1 text, `?v=2.855`
- `assets/audit_calendar.js`: normalize (line ~119) filters names/pn/rn to the focus name
- `sidebar.php`: remove the My Audit Schedule item, rename Calendar, move the badge, `?v=2.855`
- `assets/ordesk-live-notifications.js`: mark-read destination for workspace=calendar
- `helpers/audit_calendar.php`: only if the server filter is wrong (R1 check)

## 5. Code style
Existing PHP/vanilla JS style, smallest diff. English-only UI text. Same asset filenames with a ?v bump (no copies).

## 6. Testing strategy
- One `check.php` in `tasks/my-audit-schedule-calendar/`. It reads the source files and asserts: the
  sidebar has no `view=mine` item in the TC menu, the "Audit Schedule" label exists, the page has no
  "General Audit Calendar", and the JS normalize uses `focus`.
- John tests manually on localhost as Glaiza (TC): Hayden view, Rosella view, sidebar, badge. Then as Hayden: own page unchanged.
- No browser or screenshot run unless John asks.

## 7. Boundaries
- Always: php -l + node --check, one ZIP on Desktop, NEXT.md + patch-history update.
- Ask first: any change to permissions, to `view=mine` access, or to SQL/schema (none planned).
- Never: commit, push, deploy, or delete data. Never change what regular auditors see.

## Risks
- Uncommitted V2.852/V2.854 changes sit in the same files, so the ZIP needs V2.854 live first.
- A TC who also has field work reaches the view=mine page only from notifications.
