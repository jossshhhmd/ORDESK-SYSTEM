# SPEC: PMMD Tracking (TC module) - DRAFT 2026-12-10

Status: draft, awaiting John "approve". No plan, no code yet.
Sources: vault `plans/PMMD-tracking-john-asks-2026-12-10.md` (Q1-Q12 answers), Desktop `PMMD-Prototype.html` (approved design direction), `Downloads/PMMD-TRACKING-SYSTEM.xlsx` (4 sheets: INVENTORY OF MATLS, PROJECTS, CONTRACTORS SUPPLIERS, INVENTORY OF SHOWCASE).
Delivery: ONE ZIP that also carries patch A files (sidebar.php, dashboard.php, profile.php, telegram_pmmd_setup.php). Delete Desktop `ORDESK-V2.1022-PMMD-Home-Profile.zip` when the B ZIP is built.

## Goal
Replace Mam Laura's PMMD Excel workbook with an ORDESK module for the PMMD Team Coordinator: materials stock (in/out with auto current qty), projects with contractor/suppliers/files, one contractor+supplier directory, showcases with code + QR + defect history, and a Charges-style Reports dashboard with Excel download.

## Users / permissions
How roles are identified today (verified):
- TC = raw role `TC` (`ordesk_is_team_coordinator()`, helpers/access.php:50-54); for menus it aliases to MANAGER, so `ordesk_is_pmmd_team()` (access.php:264-268, dept PMMD/PMDD, role STAFF/MANAGER) is TRUE for the PMMD TC too. That is why the TC sees the PMMD sidebar branch today (sidebar.php:284, 2701-2712).
- New guard: `ordesk_is_pmmd_tc()` in helpers/access.php, mirroring `ordesk_is_audit_tc()` (access.php:90-94): `ordesk_is_team_coordinator() && ordesk_current_department() in [PMMD, PMDD]`. Reads the effective session, so System Admin "acting as" the TC passes (V2.684 rule); direct System Admin login does not.

| Action | PMMD TC | PMMD Staff | System Admin acting as TC | Anyone else |
|---|---|---|---|---|
| See PMMD Tracking menu + pages | Yes | No (sidebar/Home unchanged) | Yes | No |
| Add/edit/archive materials, locations, projects, directory, showcases | Yes | No | Yes | No |
| See full bank account | Yes | No | Yes | No |
| Open project/profile files | Yes | No | Yes | No |
| Reports dashboard + Excel download | Yes | No | Yes | No |
| Open a showcase QR link | Yes (after login) | Read-only: that showcase only (identify the item), after login | Yes | No |
Every page, POST, file download and export checks `ordesk_is_pmmd_tc()` server-side; every POST uses `require_csrf_for_post()` (helpers/security.php:35).

## MVP (build now)
### Tables (new; clean .sql migration only + `pmmd_ensure_schema($conn)` guard like helpers/dorm.php:49)
All tables InnoDB utf8mb4; `created_by`, `created_at`, `updated_by`, `updated_at` on editable rows; soft delete = `is_archived TINYINT(1) DEFAULT 0` (no hard delete in MVP).
- `pmmd_locations`: id PK, name VARCHAR(120) UNIQUE, is_archived, audit cols.
- `pmmd_materials`: id PK, item_name VARCHAR(150), brand VARCHAR(120) NULL, current_qty INT UNSIGNED DEFAULT 0, min_qty INT UNSIGNED DEFAULT 3, remarks TEXT NULL, is_archived, audit cols. INDEX(item_name).
- `pmmd_material_moves` (append-only ledger): id PK, material_id FK, move_type ENUM('IN','OUT'), qty INT UNSIGNED (>0), move_date DATE, location_id FK NULL (OUT), personnel_user_id INT NULL (ORDESK user), personnel_other VARCHAR(120) NULL ("Other"), remarks TEXT NULL, created_by, created_at. INDEX(material_id, move_date), INDEX(move_type, move_date).
- `pmmd_partners` (one directory): id PK, name VARCHAR(150), partner_type ENUM('CONTRACTOR','SUPPLIER','BOTH'), services VARCHAR(255) NULL, contact_person VARCHAR(120) NULL, contact_number VARCHAR(60) NULL, bank_account VARCHAR(255) NULL, remarks TEXT NULL, is_archived, audit cols. INDEX(partner_type, name).
- `pmmd_projects`: id PK, name VARCHAR(150), description TEXT NULL, location_text VARCHAR(200) NULL, contractor_id FK partners NULL, is_archived, audit cols.
- `pmmd_project_suppliers`: project_id + partner_id composite PK.
- `pmmd_files`: id PK, entity_type ENUM('PROJECT','PARTNER'), entity_id INT, kind ENUM('INVOICE','BOQ','PLAN','PROFILE'), path, original_name, mime, size, amount DECIMAL(14,2) NULL (INVOICE only), doc_date DATE NULL (INVOICE only), is_archived, uploaded_by, uploaded_at. INDEX(entity_type, entity_id, kind), INDEX(kind, doc_date).
- `pmmd_showcases`: id PK, code VARCHAR(20) UNIQUE (`SC-0000001`, from id after insert), width_cm/depth_cm/height_cm DECIMAL(7,1), branch VARCHAR(150), supplier_id FK partners NULL, remarks TEXT NULL, is_archived, audit cols.
- `pmmd_showcase_entries` (append-only): id PK, showcase_id FK, entry_type ENUM('DEFECT','REMARK'), details TEXT, created_by, created_at.
- `pmmd_audit_log`: id PK, entity_type VARCHAR(30), entity_id INT, action VARCHAR(30) (create/update/archive/restore/file_add/file_archive), changes_json TEXT (old->new per field, bank_account value masked), actor_user_id, created_at. INDEX(entity_type, entity_id). (Plan step: reuse an existing ORDESK activity-log table instead if Homer finds one; none found by name grep.)

### Files
- New: `pmmd_tracking.php` (one page, `?tab=materials|projects|partners|showcases|reports`, `&id=` opens a record detail inline), `helpers/pmmd_tracking.php` (schema guard, queries, stock move in a transaction, code generator), `pmmd_file.php` (TC-only private file stream), `pmmd_export.php` (Excel), `assets/pmmd_tracking.css` (prefixed `.pmmd-page`), `assets/pmmd_tracking.js`, migration `.sql` (path set in plan), `tasks/pmmd_tracking/check.php`.
- Edited: `helpers/access.php` (add `ordesk_is_pmmd_tc`), `sidebar.php` (PMMD branch 2701-2712), plus patch A files already modified (dashboard.php, profile.php, telegram_pmmd_setup.php).
- Reused, not copied: `ap_store_files()` helpers/accounting_payments.php:162 (private_storage, folder `pmmd_tracking`; allowed pdf/jpg/jpeg/png/xlsx), `ordesk_validate_uploaded_file()` helpers/upload.php:138 (xlsx already supported, :39/:208), `arm_export_xlsx()` helpers/adjustment_report.php:814, dashboard engines as loaded in audit_directory.php:385-387 (`dorm.js`, `dashboard_prefs.js`, `charges_overview.js`, `dashboard_report_export.js`).

### Per tab
- Materials Inventory: list (search, Low stock badge where current_qty <= min_qty), Add item (item, brand, qty bought, min qty default 3, date bought; first qty creates an IN move). Detail: Stock in (qty, date) and Log usage (qty, location, personnel = ORDESK user picker or "Other" + text, remarks). OUT is rejected with a clear message if qty > current (row locked `FOR UPDATE`, never negative). Activity list = all moves (All / Stock in / Usage). Locations: small "Manage locations" section on this tab (add/rename/archive).
- Projects: list (search, contractor filter), Add/edit (name, description, location text, contractor from directory, suppliers multi-pick from directory). Detail: three file boxes Invoices / BOQ / Plans (upload, open, archive); invoice upload also asks amount + invoice date.
- Contractors & Suppliers: list (search, type), Add/edit (name, type, services, contact person, number, bank account, remarks). Clicking a row opens full details: all fields, bank account in full, company profile files, linked projects (auto from Projects), showcases supplied.
- Showcases: list (search code/branch, defect count badge), Add (W/D/H cm, branch, supplier from directory) -> code auto `SC-0000001`. Detail: QR (encodes absolute URL `pmmd_tracking.php?tab=showcases&id=<id>`), Print label, Defects and remarks history (append-only), Add entry.
- Reports: Charges-style dashboard. Two cards, each with its own Period in Graph Options (Monthly/Quarterly/Yearly + checkbox list All/Clear, default Monthly/All; axis January... / Q1-Q4 / year; Charges 3D extruded bar + Bar style option; label above with halo): (1) Project cost = SUM(invoice amount) by invoice date; (2) Top 5 materials used = SUM(OUT qty) in the checked periods. Download Report button (Overview only, `data-report-entry="overview"`) -> Excel only, module select Materials / Projects / Showcases, mirrors the card's mode + checked periods.
- Audit trail: every create/update/archive/file change writes `pmmd_audit_log`; record details show "History" (who, when, what changed).

### Sidebar / menus
- PMMD TC (desktop, collapsed, mobile): Home, Materials Inventory (low-stock count badge), Projects, Contractors & Suppliers, Showcases, Reports (Pouch Courier + Pouch Reports HIDDEN from the TC menu, John 2026-12-10; he asks if needed), Profile Settings (already at sidebar.php:3072). Icons reuse existing `sb_icon()` names.
- PMMD Staff: unchanged (Home, Pouch Courier, Pouch Reports, Profile Settings).
- All other roles: no change.

## UI preview
```
Desktop (TC)                                   Mobile 390
+-----------+--------------------------------+ +----------------------+
| Home      | PMMD Tracking                  | | = PMMD Tracking      |
| Materials3| Materials Inventory            | | [Materials][Projects]|
| Projects  | [Materials][Projects][Contr.&  | | [Contr.&Supp][Show-] |
| Contr&Supp|  Suppliers][Showcases][Reports]| | [cases][Reports]     |
| Showcases | Search [________]   [+ Add item]| | Search [__________]  |
| Reports   | Item        Brand Current Min  | | +------------------+ |
| Pouch ... | Masking tape 3M     2 LOW   3  | | | Masking tape  LOW| |
| Profile   | Paint white  Boy.  12     3    | | | 3M  Current 2/3  | |
+-----------+--------------------------------+ +----------------------+
Tabs wrap (no slide), rows become stacked cards on mobile, detail opens inline below the list.
```
Better idea (pick 0-1): (A, recommended) "Print labels" for several showcases on one A4 sheet so QR stickers are made in one go. (B) Optional supplier on Stock in so the directory shows what each supplier delivered. (C) Optional "Used for project" on Log usage, enabling material cost per project later.

## Later (not now)
- Excel import of the old workbook: John said Mam Laura types data directly.
- Staff usage logging: John kept staff unchanged. (Staff read-only SCAN view of one showcase is IN scope, see Q3.)
- Unit price / material cost: not in the workbook; needed only if cost-per-material reports are asked.
- Hard delete / purge: archive covers mistakes; delete needs its own approval.
- Manpower Planning-style parent manager access (`ordesk_parent_manager_covers`): not requested.
- Telegram alerts for low stock: not requested.

## Acceptance criteria (3 scenarios)
1. TC: add location "Warehouse"; add "Masking tape" qty 5 (min 3); log usage 3 by an ORDESK user -> current 2, Low stock badge on list and sidebar count; log usage 5 -> rejected, current stays 2; activity and History show both moves with actor and time.
2. TC: add contractor (with bank account) and supplier; add project picking both; upload invoice (10,000.00, dated Nov 2026) + BOQ .xlsx; contractor detail lists the project; Reports Monthly/All shows November 10,000 bar (3D bar, label above); Download Report > Projects gives an .xlsx with the same periods.
3. PMMD staff login: sidebar unchanged; direct URL to the tabs, pmmd_file.php, pmmd_export.php and any POST -> denied (no data); BUT a showcase QR link (id) opens a read-only showcase card (code, size, branch, supplier, defects/remarks, no edit, no files, no bank data). Logged-out showcase QR link -> login page; TC after login sees the showcase.
Checks: `php -l` batch + `tasks/pmmd_tracking/check.php` (drops its own fixture DB); render desktop + mobile per UI patch gate.

## Impact / Heads-up
1. sidebar.php PMMD branch (2701) -> TC is also `$sb_is_pmmd` (TC aliases to MANAGER), so new items must be gated by `ordesk_is_pmmd_tc()` only or staff will see them -> check staff, TC, admin-acting, collapsed + mobile.
2. Sidebar low-stock badge query runs on every page -> if the migration is not imported yet the sidebar can 500 every page (cf. commit c39829a 524 fix) -> table-exists guard / try-catch, one COUNT query.
3. Patch A files ride the same ZIP (dashboard.php, profile.php, telegram_pmmd_setup.php) -> dashboard.php JS still looks up `#pmmdLiveState/#pmmdEnableNotifications` -> keep null-guard; delete V2.1022 ZIP.
4. Shared dashboard engines (`charges_overview.js`, `dashboard_report_export.js`) also drive Charges + Audit Directory -> use data attributes only, do not edit the engines -> quick render of Charges after.
5. Global CSS (ordesk-ui.css GET-form buttons 100% width, th/td padding, `.table-wrap` scroll) -> prefix `.pmmd-page`, no scroll wrappers.

## Suggestions (bug-preventing, optional)
- Stock move + current_qty update in one transaction with `SELECT ... FOR UPDATE` (two quick double-clicks cannot go negative); also disable the submit button after click.
- Showcase code from the inserted id (not MAX+1) so two saves never get the same code.
- Bank account never written in plain text to `pmmd_audit_log` (store "changed").
- File stream checks `ordesk_is_pmmd_tc()` and that the file row is not archived; files stay in private_storage (not web-reachable).

## Open questions (each has a recommended default)
1. ANSWERED (John): HIDE Pouch Courier + Pouch Reports from the TC menu; he will ask to bring them back.
2. ANSWERED: yes, default (amount + invoice date per invoice; chart sums per month).
3. ANSWERED (changed): QR stickers are printed and stuck on showcases; PMMD staff and TC scan them to identify the item. Logged-in PMMD team (TC, staff, admin acting) may open a READ-ONLY showcase card via QR; editing = TC only.
4. ANSWERED: yes, add one small MIT QR JS file to assets (offline).
5. ANSWERED: yes, TC Home unchanged.
6. ANSWERED: yes, branch picked from ORDESK branch list.
