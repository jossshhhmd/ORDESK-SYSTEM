# PLAN: Summary Schedule (Audit Calendar workspace rework)

Spec: `SPEC-summary-schedule.md` (approved by John 2026-11-19; its "Decisions" section wins over earlier defaults).
Scope: MVP 1-6 only. No schema, permission or payment change. No commit/deploy.
Line numbers = state on 2026-11-19. Veronica inserts code above Karen's regions, so **Karen anchors every edit on the quoted string, not the line number**.

## Ownership (no shared region)
| Owner | Files / regions |
|---|---|
| veronica (backend) | `helpers/audit_schedule_kpi.php` (new fn after :126); `audit_calendar.php` **:786-838 only** (controller block of the dashboard view); `helpers/live_notifications.php` :917, :1012 |
| karen (UI) | `audit_calendar.php` :39, :432-500 (only if a date control is missing), :547, :560, :840-1230 (markup), :1366; `sidebar.php` :2549-2550; `helpers/audit_field_view.php` :8; `assets/audit_calendar.css`; `assets/audit_calendar.js` |
| dume (test) | `tasks/summary-schedule/check.php` (new); `tasks/audit-calendar-badge/check.php` :10-18; `tasks/my-audit-schedule-calendar/check.php` :10-11 |

veronica and karen run in parallel. Karen consumes the variables in the Contract below; dume runs after both.

## Contract (veronica produces, karen renders)
- `$ao` (only when `$workspace === 'schedule'`, else `null`):
  `['from'=>'Y-m-d','to'=>'Y-m-d','days'=>int,'rows'=>[['name'=>,'position'=>,'present'=>int,'leave'=>int,'absent'=>int]],'unlinked'=>int,'notice'=>'','error'=>'']`
  `notice` = `acd_notice()` text or gate text; `error` = invalid-range note (range then falls back to the default).
- `$boRange` (only when `$workspace === 'branches'`): `['from'=>'','to'=>'','min'=>'YYYY-01-01','max'=>'YYYY-12-31','note'=>'']` (`min/max` empty when year = all).
- `$boQuery` (:820) carries `companies`, `from`, `to`; drops `quarters`, `months`.

## Heads-up #4 resolved (Company in Branch Overview)
Read `helpers/audit_calendar.php:1335-1377`: `acal_tc_roster()` already skips branches whose company is not in `$f['companies']` (:1366), and `acal_kpi_rows()` (:1202) passes `$f` to `acal_apply_filters()` with only months/quarters cleared.
**Chosen approach: no helper change.** Stop clearing `companies` at audit_calendar.php:816 (drop it from the `foreach` list). Date range -> touched months into `$fBo['months']` (`quarters` = `[]`), so `acal_tc_roster()` :1371 keeps only those periods; then drop kpi rows whose `inventory_date` is set and outside `from..to` (undated rows kept: they still mean "planned" in a touched period).

## Tasks

### T1 veronica: `ask_attendance()` pure helper  (S)
- File: `helpers/audit_schedule_kpi.php`, insert after `ask_daily_totals()` (:119-126).
- `ask_attendance(array $acxRows, string $from, string $to): array` -> `['days'=>N Mon-Sat dates in range, 'by'=>[employee_id=>['present','leave','absent']], 'unlinked'=>rows with null/'' employee_id]`.
  Per row use `$r['date']`, `$r['employee_id']`, `ask_kind($r['text'])` (keys from `acx_rows`, helpers/audit_calendar_corrections.php:29-32). Skip Sunday (`N`=7) and dates outside range. `ACT`/`HO`=present, `LV`/`LWP`/`LWOP`=leave, `ABS`=absent, `RD`=skip. One bucket per staff+date, priority present > leave > absent.
- Check: dume S2.

### T2 veronica: controller block, audit_calendar.php :786-838  (M)
1. Right after `$workspace = ...` (:788) — not :787, `$workspace` is set on :788: when workspace is `calendar|schedule|create`, set `$f['q']=''` and `quarters, months, areas, companies, types, statuses` = `[]`. Keep `year`, `auditors`.
2. Branch Overview (:812-826): remove `'companies'` from the clear list :816; parse GET `from`/`to` (`DateTimeImmutable::createFromFormat('!Y-m-d')` + format round-trip), must be inside `$f['year']`, From <= To, ignored when year=all; invalid -> ignored + `$boRange['note']`. One side only = open range to year start/end. Set `$fBo['months']` = touched months, `$fBo['quarters']=[]` (also clear old quarter/month GET for branches, Decision 3). Filter `acal_kpi_rows($allRows,$fBo)` by inventory date (see #4 above) before `acal_tc_summary()`. Update `$boQuery` :820.
3. Audit Overview (new, after :835, inside `if ($workspace === 'schedule')`): parse `from`/`to` (default `date('Y-m-01')`..`date('Y-m-d')`, max span 366 days, invalid -> default + `$ao['error']`). Gate `ordesk_is_admin() || ordesk_can_manage_audit_personnel()` (same as helpers/audit_calendar_daily.php:253); gate false -> empty rows + notice. If `!(acd_ready($conn) && acx_ready($conn))` -> `notice = acd_notice()`. Else `ask_attendance(acx_rows($conn,$from,$to+1 day),$from,$to)`.
   Rows = `aper_roster($conn)` (helpers/audit_personnel.php:102) joined to linked role: one `aper_query` `SELECT l.employee_id,u.role FROM audit_personnel_links l JOIN users u ON u.id=l.user_id` (confirm `users.role` via `Grep "^## " SCHEMA.md`). No link -> row hidden (Decision 5). Position map `TC`->"TC", `STAFF`->"Auditor", `MANAGER`->"Manager", other -> `ucwords(strtolower(role))`. Wrap DB work in try/catch -> `notice` "Attendance could not be loaded. Retry or contact your Audit Coordinator." + `error_log`.
- Check: `php -l audit_calendar.php`; dume S1/S2.

### T3 veronica: notification label, helpers/live_notifications.php :917, :1012  (XS)
- :917 link label `"Schedule Monitoring"` -> `"Audit Overview"` (URL `workspace=schedule` unchanged); :1012 comment wording.
- Check: badge check :11 still passes (it asserts the URL, not the label).

### T4 karen: labels  (S)
- `sidebar.php:2550` "Audit Schedule" -> "Summary Schedule"; :2549 comment.
- `audit_calendar.php`: :39 "My Audit Schedule" -> "My Summary Schedule"; :560 af-nav text; :852 h1 "Summary Schedule"; :886 "View Summary Schedule"; :929 aria-label "Summary Schedule sections"; :931 tab text "Audit Overview" (keep `data-live-badge="AUDIT_CALENDAR_REVIEW"` and the `workspace' => 'schedule'])); ?>"` text exactly, badge check :15 regex depends on it); :863/:928 comments; :801 `'schedule' => 'Audit Overview'` (veronica's region: **veronica edits :801**, karen reads `$workspaceItems['schedule']` for tab/heading).
- `helpers/audit_field_view.php:8` h1 -> "My Summary Schedule".
- Check: dume S1.

### T5 karen: no filter bar on Calendar / Audit Overview  (XS)
- `audit_calendar.php:895` condition -> `if ($workspace === 'records' && !$createPage):`. Drop the now-dead `schedule` line :906.
- Check: dume S1 (filter bar only for records).

### T6 karen: Audit Overview view  (M)
- Split `:1017` `elseif ($workspace === 'schedule' || $workspace === 'records')` -> new `elseif ($workspace === 'schedule'):` block rendering `$ao`, then `elseif ($workspace === 'records'):` keeps the old block (its `!$isRecords` branches become dead; leave them, Jocasta may trim).
- Block: small GET form (hidden `view=dashboard`, `workspace=schedule`, `year`), Date from / Date to `type="date"` + Apply; `$ao['error']`/`notice` as `.note`; table `Audit Personnel | Total Working Days | Present | Leave | Absent` (reuse `.acal-table` + `.table-wrap`); "Name - Position"; `unlinked > 0` -> one-line note "N daily activities have no linked staff and are not counted."; empty state "No linked audit staff found.". Mobile: rows as cards (reuse `.acal-staff-table` mobile pattern if present, else small CSS in T8).
- Check: dume S1; manual on localhost by John.

### T7 karen: Branch Overview filters + history rows  (S)
- `:1157-1168` controls: Search, Year, Company (`'t'=>'ms','name'=>'companies','options'=>$options['companies'],'sel'=>$f['companies']`), Date From, Date To (`min/max` from `$boRange`), Group kept. Remove Quarter/Month controls and the unused `$boMonths` :1153-1154.
  `acal_filter_bar()` (:432) has search/select/ms; if it has no date type, add a minimal `'t'=>'date'` case there (karen owns :432-500). Show `$boRange['note']` under the bar.
- `:1147` `$boScope`: replace quarter/month text with the range ("Nov 1 – Nov 19, 2026") or "All dates"; add company count.
- `:1222` delete `<span class="tc-visit-records">...</span>`; `:1223` delete the Initial/Final badges (keep "Closed late"). Reports column :1213 stays.
- Check: dume S3.

### T8 karen: smaller day cells + Day details rail panel  (M)
- CSS `assets/audit_calendar.css:373, :377, :380` `.day2` min-height 112px -> 72px; mobile :797-800 unchanged; `.tc-visit-records` rule removed if now unused.
- JS `assets/audit_calendar.js:206`: `slice(0, 3)` -> `slice(0, 2)`, `> 3` -> `> 2`, `- 3` -> `- 2`.
- PHP `audit_calendar.php:1004`: new first rail panel `<div class="panel" id="dayPanel" aria-live="polite"><h3 id="dayPanelTitle" tabindex="-1">Day details</h3><div id="dayPanelBody"><p class="note">Select a day to see its details.</p></div></div>`.
- JS `openDay()` :573-587: write into `#dayPanelBody`/title instead of `show()`; no Close button; `drawer.querySelector` :583 -> panel query; mark selected `[data-d]` cell (`aria-pressed="true"` + outline class, clear previous); at `matchMedia('(max-width:1250px)')` scroll panel into view + focus `#dayPanelTitle`.
- JS click router :739-789: `[data-day-office]`/`[data-day-branch]` are only handled inside `if (!drawer.hidden && drawer.contains(t))` (:756-758) -> add the same two lines before :756 for clicks inside `#dayPanel`. `[data-i]`/`[data-edit]` outside the drawer already work (:786-787).
- Grep `openDay(` callers (e.g. `open.date` deep link :970, week/agenda views) — all must still work with the panel.
- Check: dume S3.

### T9 karen: cache bump  (XS)
- `audit_calendar.php:547` `audit_calendar.css?v=2.900` and `:1366` `audit_calendar.js?v=2.903` -> main's next patch version. Same filenames, overwrite. Grep `audit_calendar\.(css|js)\?v=` repo-wide and bump every page that loads them.

### Checkpoint A (after T1-T9)
- `php -l` batch passes; no edits outside the ownership table.

### T10 dume: checks  (S)
- New `tasks/summary-schedule/check.php` (no DB, source + pure fn, exit 1 on fail):
  - S1 labels: no `>Audit Schedule<`/"View Audit Schedule"/"Schedule Monitoring" visible text in sidebar.php, audit_calendar.php, helpers/live_notifications.php (comments excluded or also updated); "My Summary Schedule" in audit_calendar.php:39 + audit_field_view.php; tab "Audit Overview" keeps `AUDIT_CALENDAR_REVIEW`; `acal_filter_bar([` for the main bar guarded by `$workspace === 'records'`; T2 clear-list present for calendar/schedule/create.
  - S2 `ask_attendance()` fixture: range Mon 2026-11-02..Sat 2026-11-14 = 12 days; Sunday row ignored; RD ignored; ACT+LV same day = present; LWOP = leave; ABS = absent; null employee -> `unlinked`.
  - S3 static: `openDay` body has no `show(` and references `dayPanel`; `.day2` min-height <= 72px; `slice(0, 2)` in the chip line; Branch Overview controls have `companies`, `from`, `to`, no `'quarters'` control, no `tc-visit-records`; `?v=` values bumped (not 2.900 / 2.903).
- `tasks/audit-calendar-badge/check.php` :10-18: rename names/comments "Schedule Monitoring" -> "Audit Overview", "Audit Schedule" -> "Summary Schedule"; :16 keep `>Schedule Monitoring</a>` === false and **add** `>Audit Overview</a>` === false (tab only, not sidebar). Assertions otherwise unchanged.
- `tasks/my-audit-schedule-calendar/check.php` :10 assert neither "My Audit Schedule" nor "My Summary Schedule" in `$tc`; :11 `">Audit Schedule</a>"` -> `">Summary Schedule</a>"`. Same strength.
- **Run both old checks once BEFORE T4 for a baseline.** Suspected pre-existing FAILs (grep 2026-11-19): badge :18 expects `view=mine` link in sidebar.php (none found); my-audit :11 expects `data-live-badge="AUDIT_CALENDAR"` but sidebar has `AUDIT_CALENDAR_ALL` (V2.887). If baseline fails, report to John; do not change those assertions.

### Final check (one batch)
`php -l audit_calendar.php sidebar.php helpers/audit_schedule_kpi.php helpers/live_notifications.php helpers/audit_field_view.php tasks/summary-schedule/check.php tasks/audit-calendar-badge/check.php tasks/my-audit-schedule-calendar/check.php`
then `php tasks/summary-schedule/check.php; php tasks/audit-calendar-badge/check.php; php tasks/my-audit-schedule-calendar/check.php`.

## Impact / Heads-up
1. Click router gate audit_calendar.js:756 -> Head Office / On-site buttons in the rail panel would be dead -> fixed in T8 (handlers before the gate).
2. Old deep links with filter params (Records Edit :1118, focus banner :866, notifications `workspace=schedule`) -> filters ignored by T2, `edit=`/`date=` still read at :970 and `auditors` kept -> check `open.edit` + `open.date` in T8 manual test.
3. Notification "Daily report submitted" (live_notifications.php:917) now opens Audit Overview, which no longer lists report rows -> TC sees attendance, not the report -> not fixed (Later); mark-read in assets/ordesk-live-notifications.js:400 still keys on `ws === "schedule"` -> unchanged.
4. Rail grid at <=1250px (css:436-438) gets a 4th panel -> check tablet/mobile order (Day details first) -> T8.
5. Other pages loading audit_calendar.css/js -> stale cache -> T9 repo-wide Grep.

## Later (not now)
- Excel export for Audit Overview (old schedule export :1063 goes with the old table).
- Holidays out of Working Days (no Audit holiday master).
- "No record" column, staff drill-down, `date=` kept in URL (spec Better ideas, not approved).
- Notification :917 pointing to the Calendar day instead of Audit Overview.
- Removing the dead `!$isRecords` code inside the Records block (Jocasta).

## Approvals
None needed: no schema, permission or payment change (gate reuses the existing `acd_calendar_rows` rule; `users.role` is read-only).
