# PLAN: PMMD Tracking (TC module) - V2.1023 - 2026-12-10 (Homer)

Source: SPEC-PMMD-Tracking.md (approved 2026-12-10, schema approved, Q1-Q6 answered) + vault plans/PMMD-tracking-john-asks-2026-12-10.md + rules/ui-global-overrides.md.
Patch number: V2.1023 (NEXT.md:8: V2.1022 = held patch A ZIP, never deployed; V2.1021 last live). LGT Addendum A is also queued for a new number (NEXT.md:16-21): confirm the number at ZIP time.
One upload: patch A files (sidebar.php, dashboard.php, profile.php, telegram_pmmd_setup.php, already edited locally) + this module go in ONE ZIP.

## Verified before planning (the items Vision could not check)
1. TC vs MANAGER: `ordesk_role_aliases()` = `["TC" => "MANAGER"]` (helpers/access.php:25-27); `ordesk_effective_role()` maps it (:37-41); `ordesk_current_role()` returns the effective role (:45-47); `ordesk_is_team_coordinator()` = raw role `TC` (:51-53). `ordesk_is_staff_department()` (:211-217) compares `ordesk_current_role()` (effective) with STAFF/MANAGER, so `ordesk_is_pmmd_team()` (:264-268) is TRUE for the PMMD TC (that is why the TC sees sidebar.php:2701 today). New guard, written like `ordesk_is_audit_tc()` (:90-94) minus parent-manager cover (spec "Later"):
   `return ordesk_is_logged_in() && ordesk_is_team_coordinator() && in_array(ordesk_current_department(), ["PMMD","PMDD"], true);`
   Reads `$_SESSION` role, so System Admin acting as the TC passes; direct admin login does not (V2.684 rule). Staff read-only showcase card guard = `ordesk_is_pmmd_team()` (covers TC + staff + admin acting).
2. Audit log: a shared table ALREADY exists: `activity_logs` (user_id, user_email, role, branch, module, action, reference_code, details TEXT, created_at; KEY idx_module) - deployment_exports/ordesk_database_20260731_224038.sql:14-29, SCHEMA.md:73. 10+ modules write it inline (helpers/audit_directory.php:145, helpers/pmmd_delivery.php:144). No shared writer function exists. DECISION: drop `pmmd_audit_log` from the migration; write `activity_logs` with module `PMMD_TRACKING`, reference_code `<ENTITY>:<id>` (e.g. `MATERIAL:12`), details = short "field: old -> new" text (bank_account = "changed", never the value). History = `WHERE module='PMMD_TRACKING' AND reference_code=? ORDER BY id DESC LIMIT 50` (idx_module keeps it small).
3. Login redirect: NO. login.php:119-122 always sends to dashboard.php; `ordesk_require_login()` (helpers/access.php:184-188) redirects to bare login.php. Smallest fix (whitelist, no open redirect, no user-supplied URL): pmmd_tracking.php, when not logged in AND tab=showcases AND id>0, sets `$_SESSION["ordesk_login_return"] = "pmmd_tracking.php?tab=showcases&id=".(int)$id` before redirecting; login.php:119-122 uses it only if it matches `/^pmmd_tracking\.php\?tab=showcases&id=\d+$/`, then unsets it. `session_regenerate_id(true)` (:104) keeps session data. NEEDS JOHN APPROVAL (auth flow; login.php is not in the spec file list).
4. Branch list (Q6): no branches table (grep `FROM branches` = 0); PMMD pouch code has no branch-options helper (grep helpers/pmmd_delivery.php, pouch_delivery.php = 0). Reuse `adt_branch_options($conn)` helpers/admin_tickets.php:549-551 (ACTIVE RETAIL users' branches UNION adl_branch_assignments). Store branch text in `pmmd_showcases.branch`; server rejects a branch not in that list (except the row's current value on edit).
5. Menus/tabs: sidebar.php has ONE nav markup for desktop/collapsed/mobile (no separate mobile nav; collapsed = CSS hiding `.nav-text`). PMMD branch = sidebar.php:2701-2712 (Home echoes `$sb_cea_html` at :2704); `$sb_is_pmmd` at :284, pouch badge :432-437, role label :2039, Profile Settings :3072. Per-tab active pattern: sidebar.php:2697. Page tabs live inside pmmd_tracking.php only.

## Architecture decisions
- One page `pmmd_tracking.php?tab=materials|projects|partners|showcases|reports[&id=N]`, PRG on every POST, `require_csrf_for_post()` (helpers/security.php:35) + `csrf_field()` (:21).
- Reused, not copied: `ap_rows()` helpers/accounting_payments.php:25, `ap_store_files()` :162 (folder `pmmd_tracking`, allowed pdf/jpg/jpeg/png/xlsx), `ordesk_validate_uploaded_file()` helpers/upload.php:138, `arm_export_xlsx()` helpers/adjustment_report.php:814, `adt_branch_options()` helpers/admin_tickets.php:549, `ordesk_branch_label()` helpers/access.php:154.
- Schema: migrations/V2_1023_pmmd_tracking.sql (convention: migrations/V2_1013_admin_tickets.sql) + `pmmd_ensure_schema($conn)` guard like helpers/dorm.php:48-137. 9 tables (spec list minus pmmd_audit_log); soft delete `is_archived`.
- Reports: shared dashboard engines via data attributes only, as loaded in audit_directory.php:385-387 (dorm.js, dashboard_prefs.js, charges_overview.js, dashboard_report_export.js); Download Report button contract = adjustment_report.php:2158 (`data-open-report data-report-entry="overview"`); newest Graph Options markup sample ceo_approvals.php:812. Do NOT edit the engines.
- QR: no QR lib in repo (Glob `**/*qr*.js` = 0). Vendor ONE MIT file `assets/vendor/qrcode.min.js` (davidshimjs/qrcodejs, MIT, keep license header). One download in Session B; if offline, stop and report.

## Task list (Session B). V = veronica (backend), K = karen (UI). Max 2 parallel.
Order: V does T1 -> T2 -> T3 -> T4 -> T5 -> T6 sequentially. K starts T7 after T1 (parallel with V), T8 after T5.

### T1 (V) Guard + schema + migration - schema approved by John 2026-12-10; permission guard approved via SPEC 2026-12-10
- helpers/access.php: add `ordesk_is_pmmd_tc()` right after :94 (text above).
- NEW migrations/V2_1023_pmmd_tracking.sql: 9 `CREATE TABLE IF NOT EXISTS` (pmmd_locations, pmmd_materials, pmmd_material_moves, pmmd_partners, pmmd_projects, pmmd_project_suppliers, pmmd_files, pmmd_showcases, pmmd_showcase_entries), InnoDB utf8mb4_unicode_ci, columns/indexes as SPEC:28-36. No information_schema, no SELECT checks.
- NEW helpers/pmmd_tracking.php: `pmmd_ensure_schema()` (same SQL), `pmmd_schema_ready()`, `pmmd_log($conn,$entity,$id,$action,$details)` -> activity_logs.
- Check: php -l; check.php asserts TC true / staff false / admin-direct false / admin-acting-TC true.

### T2 (V) Materials + locations + stock moves (depends T1)
- helpers/pmmd_tracking.php: list/search, low-stock count (`current_qty <= min_qty AND is_archived=0`), add item (first qty = IN move), stock in, log usage: transaction + `SELECT current_qty ... FOR UPDATE`, reject qty > current with "Only N left in stock.", personnel = active user id OR "Other" text (one required). Locations add/rename/archive (UNIQUE name -> friendly duplicate error).
- pmmd_tracking.php: POST handlers, all behind `ordesk_is_pmmd_tc()`.
- Check: check.php scenario 1 (qty 5, use 3 -> 2, low badge; use 5 -> rejected, stays 2; activity_logs rows written).

### T3 (V) Directory + projects + files (depends T1)
- helpers: partners CRUD (bank_account full only in detail, "changed" in log), projects CRUD + suppliers sync (replace rows for that project only), files via `ap_store_files(..., 'pmmd_tracking', ['pdf','jpg','jpeg','png','xlsx'])`; INVOICE requires amount > 0 + doc_date.
- NEW pmmd_file.php: TC-only private stream; row exists and is_archived=0; realpath must stay inside private_storage/pmmd_tracking; inline for pdf/images, attachment for xlsx; `X-Content-Type-Options: nosniff`. Mirror an existing private stream (Grep root `*file*.php` for `private_storage` + `readfile`).
- Check: scenario 2 data part (invoice 10,000.00 Nov 2026 + BOQ xlsx; staff GET pmmd_file.php -> 403).

### T4 (V) Showcases + QR login return + export (depends T1) - login.php part NEEDS JOHN APPROVAL (auth flow)
- helpers: add showcase (insert, then `code = sprintf('SC-%07d', id)` UPDATE in same transaction), branch validated via `adt_branch_options()` (first Grep helpers/admin_tickets.php for top-level side effects), append-only entries.
- pmmd_tracking.php top: not logged in + tab=showcases + id -> set `ordesk_login_return`, redirect login.php. Logged in: TC = full page; `ordesk_is_pmmd_team()` non-TC + tab=showcases + id -> read-only card only (code, size, branch, supplier name, entries); anything else -> 403 page, no data.
- login.php:119-122: whitelisted `ordesk_login_return` (Verified 3). login.php:20-23 unchanged. If John says no: skip; QR then lands on dashboard after login and the user re-scans.
- NEW pmmd_export.php: TC-only GET, module Materials/Projects/Showcases, mode + checked periods validated against allowed values, `arm_export_xlsx()`.
- Check: scenario 3 (staff: tabs/file/export/POST denied; QR id -> read-only card, no bank/files; logged-out QR -> login -> lands on showcase).

### T5 (V) Reports data model (depends T2, T3)
- helpers: `pmmd_report_model($conn)` = project cost SUM(amount) by doc_date month (INVOICE, not archived) + top 5 materials SUM(OUT qty) by month; same JSON shape the engine reads (copy from audit_directory.php dashboard view, do not invent).
- Check: check.php asserts Nov 2026 = 10000.00.

### T6 (V) Sidebar (depends T1) - menu change approved via SPEC 2026-12-10; keep patch A edits
- sidebar.php:284: add `$sb_is_pmmd_tc = function_exists("ordesk_is_pmmd_tc") && ordesk_is_pmmd_tc();`
- sidebar.php:432-437 area: `$sb_pmmd_low_count` one COUNT only when `$sb_is_pmmd_tc && sb_table_exists($conn,"pmmd_materials")`.
- sidebar.php:2701: insert `<?php elseif ($sb_is_pmmd_tc): ?>` BEFORE `elseif ($sb_is_pmmd)`: Home + `<?php echo $sb_cea_html ?? ""; ?>` (same as :2704), Materials Inventory (+badge), Projects, Contractors & Suppliers, Showcases, Reports; active per `$_GET["tab"]` like :2697; existing `sb_icon()` names; NO Pouch Courier/Pouch Reports. Staff branch unchanged.
- Check: php -l; check.php includes sidebar for TC/staff sessions and asserts link sets.

### T7 (K) Vendor QR + CSS/JS shell (after T1, parallel with V)
- NEW assets/vendor/qrcode.min.js (MIT header kept), assets/pmmd_tracking.css (all `.pmmd-page ...`; per ui-global-overrides: GET-form buttons width:auto !important, th/td padding !important, no `.table-wrap`, `a.btn` border-box, tabs wrap, mobile rows -> stacked cards, no h-scroll), assets/pmmd_tracking.js (submit disable on click, Other personnel toggle, invoice fields toggle, QR render + Print label).
- Check: Grep new CSS for `.table-wrap` / `overflow-x:auto` = 0.

### T8 (K) Page markup per tab (after T5)
- pmmd_tracking.php view: context header + wrapping tabs; Materials (list, Low badge, Add, detail Stock in / Log usage / Activity filter, Manage locations); Projects (list, contractor filter, form, 3 file boxes); Contractors & Suppliers (list, detail: bank, profile files, linked projects, showcases); Showcases (list + defect count, Add, detail QR + Print label + entries); staff read-only card; Reports (2 Charges-style cards + Download Report, Excel only, mirrors mode + periods); History per record. Empty/error states everywhere. English only. `?v=2.1023`.
- Check: render (below).

### Checkpoint (end of Session B)
- ONE php -l batch: helpers/access.php helpers/pmmd_tracking.php pmmd_tracking.php pmmd_file.php pmmd_export.php login.php sidebar.php dashboard.php profile.php telegram_pmmd_setup.php tasks/pmmd_tracking/check.php
- ONE run: `php tasks/pmmd_tracking/check.php` (creates + drops its own fixture DB; never writes real users' prefs) = SPEC:83-85 scenarios.
- Render (UI gate, vault tools/ui-render, delete shots + scratch DB): (1) TC Materials desktop 1280 with sidebar, (2) TC Showcase detail mobile 390 (QR + wrapped tabs), (3) staff QR read-only card mobile.

### T9 (main, after Session C) ZIP
- Desktop\ORDESK-V2.1023-PMMD-Tracking.zip (confirm number; .NET ZipFile, forward slashes): pmmd_tracking.php, pmmd_file.php, pmmd_export.php, login.php (if approved), sidebar.php, dashboard.php, profile.php, telegram_pmmd_setup.php, helpers/access.php, helpers/pmmd_tracking.php, assets/pmmd_tracking.css, assets/pmmd_tracking.js, assets/vendor/qrcode.min.js, migrations/V2_1023_pmmd_tracking.sql. Not check.php. Then delete Desktop\ORDESK-V2.1022-PMMD-Home-Profile.zip. No deploy.

## Impact / Heads-up (Grep evidence)
1. sidebar.php:284 `$sb_is_pmmd` is TRUE for the PMMD TC (access.php:212 uses effective role) -> TC branch must come before :2701 and keep the `$sb_cea_html` echo -> check staff, TC, admin acting as TC, collapsed + mobile (same markup).
2. sidebar.php:432-437 runs on every page -> low-stock COUNT behind `sb_table_exists` or every page 500s before the SQL import (cf. commit c39829a) -> check.php runs sidebar with tables absent.
3. login.php:119-122 is every user's login -> whitelist regex only, unset after use; STOCK_CONTROL_VIEWER target unchanged -> check normal login still lands on dashboard.php.
4. dashboard.php:1944-1945 still looks up `#pmmdLiveState` / `#pmmdEnableNotifications` (now only profile.php:548) -> keep patch A null-guards -> no JS error on PMMD Home render.
5. Shared engines charges_overview.js / dashboard_report_export.js drive Charges, Audit Directory, Adjustment -> data attributes only -> `git diff --stat assets/` shows no engine change.

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| login.php edit not yet approved | Med | ask John before T4 login part; fallback = no return URL |
| QR lib download blocked offline | Med | stop T7 and report |
| adt_branch_options needs admin_tickets.php + `adl_branch_assignments` table + ap_rows | Low | Grep side effects first; table exists on live since V2.1013; if missing, ask main (no copy) |
| activity_logs reuse (pmmd_audit_log dropped): bank number leak | Med | writer never receives bank value, only "changed" |
| Patch number collision with LGT Addendum A | Low | confirm at ZIP time |
| Pouch pages still reachable by URL for TC (menu hidden only) | Low | John's choice |

## Later (not now)
- Excel import (John: typed directly). Staff usage logging. Unit price. Hard delete. Parent-manager cover. Telegram low-stock alerts. Batch A4 QR labels (spec Better idea A, not chosen).

## Open questions
- login.php return-to-showcase edit: OK? (recommended yes; whitelist only)
