# SPEC: Summary Schedule (Audit Calendar workspace rework)

Status: DRAFT, waiting for John's "approve". No plan, no code yet.
Source: John's paper list + screenshot, 2026-11-19. Back of the paper = out of scope.

## Goal
Make the Audit Calendar workspace simpler for the Team Coordinator: one clear name ("Summary Schedule"),
no filter wall above the calendar, smaller day squares with details in the right column, a cleaner
Branch Overview, and a new "Audit Overview" tab that shows each auditor's attendance for a date range.

## Users
- Audit Team Coordinator (raw role `TC`) and Audit MANAGER / System Admin (coordinator access).
- Staff (`view=mine`, My Audit Schedule) are NOT changed.

## MVP (build now)
1. Rename "Audit Schedule" -> "Summary Schedule" (labels only; DB values, keys, URLs, `workspace=` params, badge keys unchanged):
   - sidebar.php:2550 link text (+ comment 2549).
   - audit_calendar.php:560 af-nav link, :852 h1 (calendar/schedule), :886 "View Audit Schedule" button, :929 tabs aria-label.
   - "My Audit Schedule" (audit_calendar.php:39, helpers/audit_field_view.php:8) is the staff page, left as is (see Q1).
2. Remove the Filters panel on Calendar and Audit Overview (audit_calendar.php:895-927, the `acal_filter_bar()` call).
   Records keeps its filter bar (condition becomes `$workspace === 'records'`).
   Safe default: right after `$f = $filters;` (:787), when workspace is `calendar`, `schedule` or `create`,
   clear `q, quarters, months, areas, companies, types, statuses`; keep `year` (hero year switch, :850) and
   `auditors` (one-staff focus banner :863-872 still works from old links, its "All staff" button clears it).
   Result: calendar, daily activities (:950) and the 2026 Progress card (:828, :857-861) show the whole year, same as today with no filter.
3. Smaller month-view day squares: `.day2` min-height 112px -> ~72px (assets/audit_calendar.css:380, also :373, :377);
   cell shows day number, status dots, count and max 2 compact chips + "+N more" (assets/audit_calendar.js:194-209, `slice(0,3)` -> 2).
   Mobile rule at css:797-800 (number + dots only) unchanged.
4. Day click -> inline "Day details" panel in the right rail (new first `.panel` in `<aside class="rail">`, audit_calendar.php:1004-1009).
   `openDay()` (audit_calendar.js:573-587) renders into that panel instead of `show()`/drawer; the daily_status lookup
   (`drawer.querySelector`, :583) targets the panel. Head Office / On-site buttons in the panel still open the existing
   assignment form (unchanged). Empty state: "Select a day to see its details." Selected day gets `aria-pressed`/outline.
   On <=1250px the rail sits under the calendar (css:436-438): after click, scroll the panel into view and focus its heading.
5. Branch Overview (audit_calendar.php:810-827, 1141-1170, 1218-1226):
   - Filter bar controls: Search, Year, Company (multi-select, options = `$options['companies']`), Date From, Date To.
     Quarter and Month controls replaced by Date From/To (see Q3); Group select kept (see Q2).
   - Date From/To must sit inside the selected Year (input min/max), From <= To; invalid -> ignored + inline note.
     Server: rows filtered by inventory date in range, range mapped to its months for `$fBo['months']` so the roster
     targets only the touched periods (reuses existing month filter path, :815-818). `$fBo['companies']` stops being cleared.
   - History rows: remove the record numbers (`#ids`, `.tc-visit-records`, :1222) and the Initial/Final report tags (:1223).
     Row-level "Reports" column (:1213) stays (see Q4).
6. Tab "Schedule Monitoring" -> "Audit Overview" (audit_calendar.php:801, :931 keeps `data-live-badge="AUDIT_CALENDAR_REVIEW"`,
   :1082 heading, sidebar comment :2549, helpers/live_notifications.php:917 label + :1012 comment, comment :863/:928).
   New content replaces the staff table (:1017-1095 for `schedule`; Records branch keeps its table):
   - Date From / Date To (GET `from`, `to`; default = 1st of current month .. today; max span 366 days; validated `Y-m-d`).
   - Table: Audit Personnel | Total Working Days | Present | Leave | Absent.
     * Audit Personnel = "Full name - Position"; Position from system role via `audit_personnel_links` -> `users.role`:
       `TC` -> "TC", `STAFF` -> "Auditor", `MANAGER` -> "Manager"; no linked account -> directory position, else "No account" (Q5).
     * Total Working Days = count of Mon-Sat dates in range (same for every row; holidays not excluded).
     * Per staff, per Mon-Sat date, one bucket from daily activities (`acx_rows($conn, $from, $to+1day)` + `ask_kind()`,
       helpers/audit_schedule_kpi.php:7-14): `ACT`/`HO` -> Present; `LV`/`LWP`/`LWOP` -> Leave; `ABS` -> Absent; `RD` not counted.
       Same date with several kinds: Present > Leave > Absent (Q6).
   - Rows = active roster (`aper_roster`, helpers/audit_personnel.php:102). Daily rows with no linked employee are not counted;
     show a one-line note with their count. Daily activities not set up -> existing `acd_notice()` message.
   - New pure helper `ask_attendance(array $acxRows, string $from, string $to): array` next to `ask_daily_totals()`
     (helpers/audit_schedule_kpi.php:119); page does the role lookup. Server-side gate: same as `acd_calendar_rows`
     (`ordesk_is_admin() || ordesk_can_manage_audit_personnel()`, helpers/audit_calendar_daily.php:253).
   - No schema change needed.

## Later (not now)
- Excel export of Audit Overview: old schedule export (:1063) goes with the old table; Records export stays. Add if John asks.
- Holidays excluded from Total Working Days: no holiday master exists for Audit.
- Per-staff drill-down (`staff=`) on Audit Overview: Records already lists rows per staff.
- Moving the add/edit assignment form out of the drawer: not requested, bigger change.

## Acceptance criteria
- No user-visible "Audit Schedule" (except "My Audit Schedule") or "Schedule Monitoring" in sidebar.php, audit_calendar.php, helpers/live_notifications.php.
- Calendar and Audit Overview render no filter bar; Records still does; Calendar with `?areas[]=X&q=Y` shows the full year.
- Progress card numbers with no URL params equal today's numbers.
- Month day cell <= ~72px tall on desktop, max 2 chips; clicking a day fills the rail panel, no scrim/drawer opens.
- Branch Overview filters by Company, Year, Date From/To; history rows have no `#ids` and no Initial/Final tags.
- Audit Overview: for a known fixture, Working Days/Present/Leave/Absent match hand counts; RD ignored; staff not coordinator -> no data (403 path unchanged).

## Impact / Heads-up
1. tasks/audit-calendar-badge/check.php:10-18 and tasks/my-audit-schedule-calendar/check.php:10-16 -> assert old labels "Audit Schedule</a>"/"Schedule Monitoring" -> update the expected strings to the new labels (same strength, not removed).
2. Drawer delegation (audit_calendar.js show()/`[data-day-office]`/`[data-day-branch]` handlers) -> buttons now live in the rail panel, clicks may not be caught -> Grep handler binding, bind on document or the panel.
3. Old deep links (Records "Edit" :1118, focus banner, notifications `workspace=schedule`) carry filter params -> ignored now; Edit still opens via `edit=` -> check `open.edit` still fires (:970).
4. Branch Overview roster with Company + month subset -> `acal_tc_roster`/`acal_tc_summary` may not honour `companies` -> read helper before build; else filter `$boSummary` rows by company.
5. Rail on tablet/mobile (css:436-438, 3-col grid) + cache -> new panel changes grid count; bump `?v=` on audit_calendar.css/js, overwrite same filenames.

## Suggestions (optional, bug-preventing)
- Keep the label text in one place (`$workspaceItems`, :801) and echo it in the tab/heading instead of repeating strings.
- Unit-style check for `ask_attendance()` with a Sunday, an RD and a double-kind date in the fixture.

## UI preview
Desktop - Calendar
```
Summary Schedule                                  [+ Add schedule] [Import Excel]
2026 PROGRESS  [=====closed===|=rep=|late|==planned==|   open   ]
[ Calendar ] [ Audit Overview (3) ]
+------------------------------------------------+ +------------------------+
| < November 2026 >  [Today]   Month|Week|Agenda | | Day details            |
| Sun  Mon  Tue  Wed  Thu  Fri  Sat              | | Thu, Nov 19 · 4 items  |
| [ 1 ][ 2•][ 3•][ 4 ][ 5•][ 6 ][ 7 ]            | | - Ana  On-site  BR012  |
| [ 8 ][ 9•][10 ][11•][12 ][13•][14 ]            | | - Ben  H.O  Finance    |
| [15 ][16 ][17•][18 ][19*][20 ][21 ]  * = selected| | [Head Office][On-site] |
|  each cell: day no., dots, 2 chips, +N more    | +------------------------+
+------------------------------------------------+ | mini month | Today | Tray
```
Mobile - Calendar
```
Summary Schedule        [+ Add]
2026 PROGRESS [=====|==|=|===]
[Calendar] [Audit Overview]
< Nov 2026 >  Month|Week|Agenda
S  M  T  W  T  F  S
1  2• 3• 4  5• 6  7
...           19*
+---------------------------+
| Day details  Thu, Nov 19  |
| Ana  On-site  BR012       |
| [Head Office] [On-site]   |
+---------------------------+
```
Desktop / Mobile - Audit Overview
```
[ Calendar ] [ Audit Overview ]
Date from [2026-11-01]  Date to [2026-11-19]  [Apply]
Audit Personnel          | Working days | Present | Leave | Absent
Ana Cruz - TC            |      17      |   15    |   1   |   0
Ben Reyes - Auditor      |      17      |   12    |   2   |   1
Mobile: each row becomes a card -> "Ben Reyes - Auditor" / Working 17 · Present 12 · Leave 2 · Absent 1
```

## Better idea (max 3)
- (Recommended) Add a "No record" column = Working days - Present - Leave - Absent, so missing daily entries stand out.
- Name in Audit Overview opens the Calendar focused on that staff (existing `auditors=` focus banner).
- Selected day kept in the URL (`date=`, already parsed at :970) so refresh/back keeps the Day details panel.

## check.php scenarios (tasks/summary-schedule/check.php, max 3)
- S1 labels: no visible "Audit Schedule"/"Schedule Monitoring" in sidebar.php, audit_calendar.php, helpers/live_notifications.php; tab "Audit Overview" keeps `AUDIT_CALENDAR_REVIEW`; filter bar only for `records`.
- S2 `ask_attendance()` fixture: range Mon-Sat count, Present/Leave/Absent buckets, RD ignored, Sunday ignored, same-day priority.
- S3 static: `openDay` writes to the rail panel (no `show(` in it); `.day2` min-height <= 72px; Branch Overview has company/from/to controls and no `tc-visit-records`.

## Decisions (John, 2026-11-19)
1. Yes: "My Audit Schedule" -> "My Summary Schedule" too.
2. Company = branch company field (new filter); Group stays.
3. Yes: drop Quarter/Month in Branch Overview, use Date From/To.
4. Yes: remove Initial/Final report tags + `#record` numbers from History rows.
5. Staff without a linked account: NOT listed in Audit Overview (hidden). MANAGER = "Manager".
6. Mon-Sat only; one kind per day, priority Present > Leave > Absent.
7. Default range = first of this month to today. Inventory assignments without a daily activity = not Present.

## Open questions
None. Awaiting John's explicit "approve".
