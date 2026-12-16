> **SCOPE NOTE (John, 2026-12-16): CALENDAR ONLY. Transpo + inventory are TBD/later. SKIP the 4 mis_ transpo tables, transpo rates, transpo upload dir and any transpo/inventory page or menu. Overrides any task below that includes them.**

# PLAN: MIS Calendar (Phase 1) + Admin Calendar (Phase 2)

Source: SPEC-mis-admin-calendar.md (approved by John 2026-12-16). Date 2026-12-16. Plan only; no code or schema changed.
John's answers applied: separate tables per section, keys `MIS_CALENDAR` / `ADMIN_CALENDAR`, coordinator = section TC/Manager + System Admin,
inventory/transpo/close report INCLUDED NOW, additive SQL OK (one clean .sql per phase), MIS first, then Admin + Dorm.

## 1. Decision: section profile, NOT a file copy
- Copying ~5.6k PHP + ~2k JS lines per section is rejected (drifts on every Audit patch). Parametrize the shared code by a section profile, exactly like
  `helpers/personnel_directory_profile.php:5-46` (`adir_profiles()` / `adir_profile()` / `adir_t()` / `adir_departments()`).
- New helper `helpers/field_calendar_profile.php`: `fcal_profiles()`, `fcal_profile(?string $set)`, `fcal_t(string $key)`.
  Prefix `fcal_`, NOT `acal_`: `acal_` is already shared by Audit Calendar and `helpers/accounting_calendar.php:85` (`acal_require_edit`). Grep `function fcal_` = 0 hits before creating.
- Default profile = `audit` (static var). Set ONLY by entry wrapper files; never from GET/POST/cookie/session. Unknown key throws (same as `adir_profile()` :33).
- Each wrapper also calls `adir_profile('mis')` so the roster/links/directory helpers follow.

Profile fields (one array per key `audit`, `mis`; `admin_office` added in Phase 2):
`label` (Audit/MIS/Admin Section), `staff_label` (Auditor/Staff), `module` (AUDIT_CALENDAR/MIS_CALENDAR), `prefs_key` (audit_calendar/mis_calendar),
`route` (audit_calendar.php/mis_calendar.php), `api_route` (audit_field_api.php/mis_field_api.php), `time_off_route` (audit_time_off.php/mis_time_off.php),
`team_route` (audit_team.php/mis_team.php), `dir_profile` (audit/mis), `coordinator` fn name, `notif_prefix` (AUDIT_CALENDAR/MIS_CALENDAR),
`upload_imports` (uploads/audit_calendar_imports / uploads/mis_calendar_imports), `upload_transpo` (uploads/audit_transpo / uploads/mis_transpo),
`runtime_ddl` (true only for audit), `tables` map below.

Table keys (19 calendar + 4 transpo; Audit value = the exact current literal):
inventories, personnel_assignments, daily_activities, daily_reports, native_daily, field_events, daily_batches, activity_corrections, staff_updates,
time_off_requests, import_batches, assignment_instructions, master_items, schedule_history, field_event_pictures, field_event_picture_extra,
write_guard, settings, logs (`audit_cal_*` -> `mis_cal_*`); transpo_rates, transpo_releases, transpo_lines, transpo_files (`audit_transpo_*` -> `mis_transpo_*`);
directory/links come from `adir_t('directory')` / `adir_t('links')` (audit_directory, audit_personnel_links / mis_directory, mis_personnel_links).
Not tables (checked): `audit_cal_onsite_visit` = migration/column flag (helpers/audit_calendar.php:84); `audit_schedule_history` = helper file name.

## 2. Source files to parametrize (literal counts from Grep, excluding tasks/output/docs)
| File | refs | Key lines |
|---|---|---|
| audit_calendar.php (page) | 52 | :12-17 requires, :19 `ordesk_require_module_access('AUDIT_CALENDAR', ...)`, :21-23 POST guard + CSRF, :38-39 view guard, :394 export guard, :494 GET form action, :618-621 nav + "No audit personnel" text, workspace=transpo :172-227,:381-386 |
| helpers/audit_calendar.php | 73 | :38 `acal_table_exists`, :128-206 `acal_ensure_schema` (runtime CREATE of 4 tables :131,:162,:178,:184), :206 `acal_schema_ready`, :617-628 import upload dir, :770, :892-1025 delete/clear (:934 transpo guard), :1139, :1298 `acal_apply_filters`, :1779 `acal_close_report`, :1822-1850 export, :2009 `acal_parse_branch_sheet`, :2115 |
| helpers/audit_calendar_corrections.php | 21 | all SQL table names |
| helpers/audit_calendar_daily.php / _daily_view.php | 32 / 3 | daily batches/activities, reopen |
| helpers/audit_calendar_data_delete_view.php / _instructions.php | 2 / 7 | System Admin delete, assignment instructions |
| helpers/audit_calendar_requests.php | 24 | :75 Audit links join (spec), RD/Leave |
| helpers/audit_schedule_history.php | 10 | :21 notice text names Audit migration |
| helpers/audit_field_operations.php | 27 | `af_coordinator` :12-14, `af_allowed` :16-18 (`'AUDIT'` dept), `af_require_schema` :22-38 (information_schema list :25, index names :35), `af_identity` :40-44 |
| helpers/audit_field_reports.php / audit_field_view.php | 28 / 3 | `af_report_coordinator` :5 |
| helpers/audit_personnel.php / _schema.php / _admin.php / audit_account_linking.php | 15 / 4 / 2 / 5 | verify each already uses `adir_t()`; replace any leftover literal |
| helpers/audit_transpo.php (+ _view, _print, _rates_view) | 3 + table SQL | `ATR_UPLOAD_DIR` const :8 + :478, rates/releases/lines/files SQL :73-520 |
| audit_field_api.php / audit_time_off.php | 1 / 8 | :57-60 eyebrow "AUDIT CALENDAR", back link, nav |
| assets/audit_calendar.js | 7 | :354, :517, :544, :565 (`audit_field_api.php`), :738, :768, :772 |
| assets/audit_field_operations.js | 6 | :11, :26, :114, :186, :212, :217 (+ :135, :187 long lines) |
| assets/ordesk-live-notifications.js | 5 | :407 badge url match, :445 `a[href^='audit_calendar.php']` |
| helpers/live_notifications.php | 17 | :1147-1186 Audit feed queries, :1287-1288 badge keys |
No change (read Audit tables on purpose, keep default profile): audit_team.php, display_assets.php, helpers/pmmd_tracking.php, helpers/audit_dashboard_dataset.php,
helpers/audit_schedule_kpi.php (0 table literals; takes rows), helpers/audit_calendar_overview.php (0), helpers/audit_calendar_xlsx.php.

## 3. SQL (NEEDS JOHN SCHEMA OK before import) - `migrations/V2_XXXX_mis_calendar.sql`
Clean file, no information_schema, no verification queries. `LIKE` copies the live structure + all indexes (incl. later ALTERs such as `reopened_at`
and index names `uq_af_request`, `idx_af_inventory_employee`, `idx_af_employee_inventory` that `af_require_schema` :35 checks). No FKs exist on these tables (Grep CONSTRAINT = 0).
```
CREATE TABLE IF NOT EXISTS mis_cal_inventories LIKE audit_cal_inventories;
... one line per table key in section 1 (19 mis_cal_* + 4 mis_transpo_*) ...
```
- No data copied, no ALTER/INSERT on any `audit_*` table. Settings rows: code defaults when `mis_cal_settings` is empty (Veronica confirms `acal_report_due_days` :251 default).
- Runtime DDL: `acal_ensure_schema()` (:128) runs only when `fcal_profile()['runtime_ddl']`; for mis it only checks `acal_schema_ready()` and shows
  "MIS Calendar is not set up yet. Ask the System Administrator to import migrations/V2_XXXX_mis_calendar.sql." (no silent CREATE).
- Phase 2 file `V2_YYYY_admin_calendar.sql`: same LIKE lines with `admin_cal_*` / `admin_transpo_*`, plus
  `ALTER TABLE admin_cal_inventories ADD COLUMN target_type ENUM('BRANCH','DORM') NOT NULL DEFAULT 'BRANCH', ADD COLUMN target_code VARCHAR(40) NULL, ADD KEY idx_target (target_type, target_code);` (NEEDS JOHN SCHEMA OK).
- Heads-up for the future: every later Audit ALTER on `audit_cal_*` / `audit_transpo_*` must also ship for `mis_*` (and `admin_*`), else `af_require_schema` / column checks fail for that section.

## 4. Tasks - Phase 1 MIS (Session B build). V = Veronica (backend), K = Karen (UI)
T1 (V) Profile helper. Create `helpers/field_calendar_profile.php` (fields above). Check: `php -l`; check.php scenario A.
T2 (V) SQL. Create `migrations/V2_XXXX_mis_calendar.sql` (section 3; take next free V2 number). NEEDS JOHN SCHEMA OK. Check: file has only `CREATE TABLE IF NOT EXISTS mis_* LIKE audit_*` lines; import on local DB, `SHOW TABLES LIKE 'mis_cal_%'` = 19, `'mis_transpo_%'` = 4.
T3 (V) Core helper. `helpers/audit_calendar.php`: require the profile helper; every `audit_cal_*` literal -> `fcal_t()`; `acal_ensure_schema` guard (:128-206); upload dir :623-628 from profile; Audit wording in messages -> profile `label`. Check: `php -l`; check.php scenario B (no literal left).
T4 (V) Calendar sub-helpers. `helpers/audit_calendar_corrections.php`, `_daily.php`, `_daily_view.php`, `_data_delete_view.php`, `_instructions.php`, `_requests.php` (+:75 links via `adir_t('links')`), `helpers/audit_schedule_history.php`. Check: same.
T5 (V) Field ops + personnel. `helpers/audit_field_operations.php` (:12 coordinator = `ordesk_is_admin() || <profile can_manage>()`; :17 `in_array(ordesk_current_department(), adir_departments(), true)`; :25 table list + :27/:32 table names via `fcal_t`/`adir_t`, index names unchanged; :42 identity via `adir_t`), `audit_field_reports.php` (:5), `audit_field_view.php`, `audit_personnel*.php`, `audit_account_linking.php`. Check: same + MIS staff without link row gets the "Ask your coordinator to link your account" notice (not 500).
T6 (V) Transpo. `helpers/audit_transpo.php` (`ATR_UPLOAD_DIR` :8 -> function from profile; SQL :73-520 via `fcal_t`), `_view.php`, `_print.php`, `_rates_view.php`; :934 guard in audit_calendar.php uses `fcal_t('transpo_lines')`. Check: same.
-- Checkpoint 1: `php -l` batch; Audit Calendar opens locally with identical output (default profile).
T7 (V) Access + prefs. `helpers/access.php` :381-397 add `MIS_CALENDAR => ["label"=>"MIS Calendar","route"=>"mis_calendar.php","icon"=>...]`, near :601 `if ($module === "MIS_CALENDAR") return ordesk_is_mis_team();` (:326);
`helpers/personnel_directory_profile.php` :22 `'roster' => 'mis_cal_personnel_assignments'`, :26 `'calendar_links' => true`; `dashboard_prefs.php:17` + `dashboard_report_authorize.php:18` add `mis_calendar => MIS_CALENDAR`; `helpers/dashboard_report_export.php:7` add `mis_calendar`. PERMISSION CHANGE - NEEDS JOHN APPROVAL (new module key only; no existing role loses/gains Audit access). Check: Audit user 403 on mis_calendar.php, MIS user 403 on audit_calendar.php, MIS staff 200.
T8 (V) Entry wrappers. Create `mis_calendar.php`, `mis_field_api.php`, `mis_time_off.php`: each = bootstrap requires, `fcal_profile('mis'); adir_profile('mis');` then `require __DIR__ . '/audit_calendar.php'` (resp. audit_field_api.php / audit_time_off.php). Edit `audit_calendar.php` (:19,:21,:39,:394,:494,:618-621 module/routes/text from profile; add `data-fcal-route`/`data-fcal-api`/`data-fcal-timeoff` on the app root), `audit_field_api.php`, `audit_time_off.php` (:57-60). Note: required files must not re-set the profile and must use `require_once` for helpers so double-include is safe. Check: `mis_calendar.php?section=audit` still shows MIS data.
T9 (K) JS + sidebar. `assets/audit_calendar.js` and `assets/audit_field_operations.js` read routes from the data attributes (fallback = audit literal); `assets/ordesk-live-notifications.js` :407/:445 match both routes; `sidebar.php` MIS menu (:2913-2917) add "MIS Calendar" group mirroring the Audit block :2661-2678 (Dashboard/Summary Schedule/Schedule Creation/Records/Transpo), coordinator-only items behind `ordesk_can_manage_mis_personnel() || ordesk_is_admin()`, shown only if `ordesk_can_access_module('MIS_CALENDAR')`. Bump `?v=` on changed assets (same filenames). Check: render desktop + mobile (vault tools/ui-render), sidebar collapsed, staff vs TC.
T10 (V) Notifications. `helpers/live_notifications.php` :1147-1186 run the same blocks for the MIS profile (gated by `ordesk_is_mis_team()`), types `MIS_CALENDAR*`, URLs `mis_calendar.php?...`, category "MIS"; :1287-1288 badge key per route. Audit blocks unchanged. Check: one Audit and one MIS user feed (no cross items).
T11 (Dum-E) `tasks/mis-admin-calendar/check.php` + one `php -l` batch + render. Check: PASS.
-- Checkpoint 2 (end of Session B): all checks pass, Audit Calendar render unchanged, MIS Calendar render desktop + mobile.

## 5. Phase 2 Admin + Dorm (LATER session, after Phase 1 is live)
T12 (V) Profile `admin_office` (module ADMIN_CALENDAR, routes admin_calendar.php/admin_field_api.php/admin_time_off.php, coordinator `ordesk_can_manage_admin_office_personnel` access.php:938, team `ordesk_is_admin_office_team` :299); personnel_directory_profile.php :15/:19 roster + calendar_links. Permission NEEDS JOHN APPROVAL.
T13 (V) SQL `V2_YYYY_admin_calendar.sql` (section 3). NEEDS JOHN SCHEMA OK. Wrappers admin_calendar.php / admin_field_api.php / admin_time_off.php.
T14 (V) Dorm targets: target picker (Branch or Dorm from `dorm_catalog()` helpers/dorm.php:12, read-only); `acal_parse_branch_sheet` :2009 accepts a Dorm column; `acal_apply_filters` :1298 CLOSED/NOT OPEN filter only for BRANCH rows; report groups by target type; transpo lines allow dorm target.
T15 (K) Sidebar Admin Office menus - THREE copies: sidebar.php :2197, :2279, :2798 (next to Dorm :2792); calendar chip `[DORM]`/`[BRANCH]`; render.

## 6. check.php outline (tasks/mis-admin-calendar/check.php, CLI, no DB writes, max 3 scenarios)
A. Profile map: default key = audit and every `fcal_t(k)` equals the old literal; after `fcal_profile('mis')` every table value starts with `mis_` and none with `audit_`/`admin_`; `fcal_profile('x')` throws.
B. Static scan: in the files of section 2 (helpers + JS + page), no literal `audit_cal_`, `audit_transpo_`, `audit_directory`, `audit_personnel_links`, `audit_calendar.php`, `audit_field_api.php` outside `field_calendar_profile.php` and the JS fallback lines (explicit allowlist with file:line).
C. Wrapper guard: `mis_*.php` wrappers contain no `$_GET`/`$_POST`/`$_COOKIE`/`$_REQUEST` read before `fcal_profile('mis')`; shared files never call `fcal_profile(` with an argument. Report tests (if any) use `ordesk_ro=1`.

## 7. Impact / Heads-up
1. Live Audit Calendar -> ~300 literals become `fcal_t()`; wrong default = live Audit breaks -> check.php A + render Audit Calendar once -> not checked yet.
2. MIS Directory page -> flipping `roster`/`calendar_links` (personnel_directory_profile.php:22,26) turns on calendar-link features in mis_directory.php/mis_team.php before tables exist -> ship T2 SQL with T7; test MIS Directory open -> not checked.
3. Uncommitted shared files -> sidebar.php, helpers/access.php, helpers/live_notifications.php, assets/ordesk-live-notifications.js, dashboard_* are already modified locally (unshipped Monthly Supplies/LOG work) -> ZIP must be built from the live baseline + MIS hunks only -> main decides at ZIP time.
4. Graph Options / Download Report -> missing `mis_calendar` in dashboard_prefs.php:17 / dashboard_report_authorize.php:18 = 403 or MIS overwrites Audit prefs -> T7; test with `ordesk_ro=1`.
5. Sidebar + tabs -> active state `sb_is_page("audit_calendar.php")` (:2661-2678) and staff-hidden items must hide in sidebar AND page nav (audit_calendar.php:618-619, audit_time_off.php:60); Admin Office menu exists 3x (Phase 2) -> check collapsed/mobile, staff vs TC, System Admin acting-as.

## Later (not now)
- Cross-section combined view (not asked; conflicts with "no mixing"). Dorm visit checklist (Dorm module has no visit concept). Generic upload-path cleanup (keep per-profile dirs only).

## Open questions (real blockers only)
1. Transpo P2P rates for MIS: separate empty `mis_transpo_rates` table that the MIS coordinator fills (recommended, no mixing) vs reuse Audit's rates?
2. Approve T2 SQL (schema) and T7 new module key `MIS_CALENDAR` (permission) before Session B runs them.

