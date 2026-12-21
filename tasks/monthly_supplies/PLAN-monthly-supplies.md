# PLAN: Admin Monthly Supplies (Homer, 2026-12-15)
Source: `tasks/monthly_supplies/SPEC-monthly-supplies.md` (APPROVED). Mockup MS-0..MS-5 = look. Local build only, no ZIP without "go patch".
MVP = allotments + one-click monthly issue + own-kit view + run-out flag + low/short alerts + Supply Requests removed. Everything else is in "Later".

## 1. Impact / Heads-up (check per row)
| Area | Why it can break | Check |
|---|---|---|
| PMMD Telegram | `helpers/telegram_pmmd.php:324-326` reads `telegram_adl_links` (duplicate-link guard); `helpers/telegram_adl.php:6` requires telegram_pmmd.php | Do NOT edit/delete telegram_adl.php, its tables, telegram_adl_webhook.php. Only unplug callers. Grep `telegram_adl_links` after patch = same 2 hits in telegram_pmmd.php |
| ADL deferred Telegram sync | `live_notifications.php:77-84` dispatches/reminds old supply requests on every bell poll | Remove that try-block only; bell JSON still returns (php -l + e2e GET live_notifications.php = 200) |
| Sidebar, all roles | `$sb_cea_html` (sidebar.php:2071-2072) is echoed in every role block (e.g. 2307, 2745); Admin Tickets link comes from `helpers/adt_sidebar.php:4-13` | New "Admin Section" parent built once at L2072 so every role gets it; render collapsed (105px) + mobile; ADL Branch Setup (System Admin only) must stay inside |
| Role-hidden items | Supply Requests in branch block (2383-2392) and Stock Control block (2517-2526); ADL block 2754-2762; System Admin 2091-2093 + 2107-2109; Admin Office 2798-2813 | Grep `admin_supplies.php?mode=request` and `Supply Requests` in sidebar.php = 0 hits after; open `<details>` count balanced |
| Dashboard cards / pending tasks | dashboard.php:1069, 1174, 1467, 1616 (requester cards), 1409-1422 + 1516 (ADL), 1155-1156 (branch counts) link to removed views | Remove/replace links; no dead tile; dashboard.php opens for RETAIL, STOCK_CONTROL, ADL, ADMIN OFFICE |
| Bell notifications | helpers/live_notifications.php:676-733 points to `mode=request` / `mode=approvals` | Drop ADL_APPROVAL (678-679) and requester (693-733) items; keep ADMIN_PROCESS (682-687) while old Processing page stays (see Q2) |
| Admin banner offset / layout | new page must use the same shell as admin_tickets.php (sidebar include + banner) | Render desktop + mobile with System Admin acting-as banner visible |
| Stock math vs old flow | old requests reserve stock (`reserved_qty`); dashboard low-stock uses `on_hand_qty - reserved_qty` (dashboard.php:1392) | Issue checks `on_hand_qty - reserved_qty >= qty` so reserved live-request stock is never taken; movements keep before/after_reserved unchanged |
| system_support / acting | helpers/system_support.php:169 page-label map; acting-as uses swapped `$_SESSION` role/department (memory: effective-role-admin-access) | Add `monthly_supplies.php => Monthly Supplies`; check.php scenario runs as acting user |

## 2. Requester mapping (resolved, one open point)
- Branch: `$_SESSION['role']==='RETAIL'` (`ordesk_is_branch_user`, used at admin_supplies.php:24) -> type BRANCH, name `ordesk_current_branch()` (helpers/access.php:167-171).
- Section: STAFF/MANAGER/TC -> type SECTION, name from `ordesk_current_department()` (helpers/access.php:103-107) through one map in the new helper (`ms_section_for_department()`):
  ACCOUNTING->Accounting, CASH MANAGEMENT->Treasury, AUDIT->Audit, BILLING / BILLING AND COLLECTION->Billing & Collection, CREATIVES / MARKETING->Creatives, CREATIVE MARKETING / ONLINE->Online, HR->HR, MIS / MANAGEMENT INFORMATION SYSTEM(S)->MIS, PMMD / PMDD->PMMD, ADMIN OFFICE->Admin. (Dept values from `ordesk_department_sections()` access.php:110-119 + local users table.)
- STOCK_CONTROL role: all 5 local users have department STOCK MANAGEMENT -> maps to "Stock Management". Sheet also has "Stock Control" (OFJI) and "Production" with no login department -> see Q1.
- Acting-as: map reads `$_SESSION` (already swapped when acting), same as admin_supplies.php:20-30. No raw-role use.
- Unmapped user -> page shows "Your account is not linked to a supply list" empty state, no error.

## 3. File map
New
- `monthly_supplies.php` - controller (guard, CSRF, POST actions, PRG redirect) + view; tabs Monthly Issue | Allotments | Stock | History for editors; "My Monthly Supplies" view for requesters. Shell copied from admin_tickets.php.
- `helpers/monthly_supplies.php` - requires helpers/admin_supplies.php. Functions: `ms_can_edit()`, `ms_section_for_department()`, `ms_session_requester()`, `ms_requesters($conn,$period)`, `ms_allotments($conn,$type,$name)`, `ms_save_allotment()`, `ms_add_requester()`, `ms_issue($conn,$period,$type,$name,array $lines,$receiver,$kind,$flagId=0)`, `ms_flag()`, `ms_dismiss_flag()`, `ms_stock_alerts($conn)`, `ms_history($conn,$limit)`.
- `assets/monthly_supplies.css` - page-prefixed `.ms-page` (read vault rules/ui-global-overrides.md first). JS only if the mockup needs it (tick-all / live count); default none.
- `tasks/monthly_supplies/seed_from_xlsx.php` - one-time CLI seed (dry-run default, `--apply` writes).
- `tasks/monthly_supplies/check.php` + `tasks/monthly_supplies/e2e.php`.
Edited
- `helpers/admin_supplies.php` (3 CREATE TABLEs in `supply_ensure_schema`), `sidebar.php`, `dashboard.php`, `helpers/live_notifications.php`, `live_notifications.php`, `admin_supplies.php` (requester redirect), `helpers/system_support.php:169`, `system_check.php` (grep `office_supply`, add 3 tables next to it).
Untouched: helpers/telegram_adl.php, telegram_adl_webhook.php, telegram_adl_link.php, telegram_adl_setup.php (files stay, only links hidden), admin_data_cleanup.php, helpers/access.php, old office_supply_* tables, hr_inventory_request.php (its "New Supply Request" L281 is HR's own inventory form, not Supply Requests -> see Q3).

## 4. Ordered tasks
### Veronica (backend)
T1 Schema - needs John approval (APPROVED in SPEC 2026-12-15, additive only)
- File: helpers/admin_supplies.php, insert 3 `$queries[] = "CREATE TABLE IF NOT EXISTS ..."` after the office_supply_item_changes block (L412-~425), before `foreach ($queries` (L427). Exact columns per SPEC L17-19; ENGINE/charset same as L304. Indexes: supply_monthly_issues (period, requester_type, requester_name), supply_runout_flags (status, period).
- Check: load any admin_supplies page locally; `SHOW TABLES LIKE 'supply_%'` = 3; second load no error.

T2 Helper - helpers/monthly_supplies.php (new)
- `ms_can_edit()` = `ordesk_is_admin() || supply_is_admin_office()` (helpers/admin_supplies.php:114). Every POST re-checks server-side.
- Requester POSTs (flag) take NO requester from the form: always `ms_session_requester()`; item must be in that requester's active allotment -> else 403.
- `ms_issue()` transaction: `mysqli_begin_transaction`; `SELECT id,on_hand_qty,reserved_qty FROM office_supply_items WHERE id IN (...) ORDER BY id FOR UPDATE`; for MONTHLY: `SELECT ... FROM supply_monthly_issues WHERE period=? AND requester_type=? AND requester_name=? AND kind='MONTHLY' FOR UPDATE` -> if any row exists, rollback "Already issued for this month"; receiver_name trimmed, required (1-120 chars) for any ISSUED line; qty > 0 and <= allotment qty (MONTHLY) and <= on_hand-reserved, else rollback with item name; unticked lines -> status SKIPPED (issued_qty 0, skip_reason optional); per issued line: UPDATE on_hand_qty, `supply_add_movement($conn,$itemId,0,'MONTHLY_ISSUE'|'EXTRA_ISSUE',$qty,$before,$after,$res,$res,$ref,"Monthly supplies: <requester>")` (helpers/admin_supplies.php:530) with `$ref = supply_generate_movement_reference($conn,'MS')` (L516); EXTRA with flagId sets flag RESOLVED + resolved_issue_id; `supply_log_activity()` (L499); commit. Any exception -> rollback, message to flash.
- `ms_stock_alerts()`: low = `is_active=1 AND on_hand_qty-reserved_qty <= threshold_qty`; short = SUM(active qty_per_month) per item > on_hand_qty-reserved_qty.
- Check: check.php scenarios A-C below.

T3 Controller - monthly_supplies.php (new)
- Bootstrap/session/access/security requires like admin_supplies.php:5-16 (no `ordesk_require_module_access('ADMIN_SUPPLIES')`: page is for every logged-in user); `require_csrf_for_post()`; `supply_ensure_schema($conn)` in try like L36-41.
- Guard: editor -> all tabs; mapped requester -> own kit only (GET params for requester ignored); otherwise empty state. POST actions: save_allotment, add_requester, issue, issue_extra, dismiss_flag (editor only), flag (requester only). PRG + flash. Period = `date('Y-m')`.
- Check: e2e as requester POST issue -> 403; editor issue -> 302 + rows.

T4 Seed - tasks/monthly_supplies/seed_from_xlsx.php (new, CLI only: `if (PHP_SAPI !== 'cli') exit;`)
- `php -m` must list zip; read xlsx with ZipArchive (`xl/sharedStrings.xml`, `xl/worksheets/sheet13.xml`) via SimpleXML. Fallback if zip ext missing: PowerShell `[IO.Compression.ZipFile]::ExtractToDirectory` to the scratchpad, pass folder path as arg.
- Map columns D..O -> section labels (SPEC L24); A category, B item, C UOM, S threshold. Qty parse: leading number (`"2 WHITE"` -> 2, note "white" kept in the CLI log). Match items by `supply_normalize_master_name()` (L41) case-insensitive on item_description; missing -> INSERT with `supply_generate_item_code()` (L49), category/UOM/threshold, on_hand 0; `supply_sync_master_lists()` after.
- Allotments: `INSERT ... ON DUPLICATE KEY UPDATE qty_per_month=VALUES(qty_per_month)` (idempotent). Branches/Admin: none.
- Output per-section counts; must equal SPEC L25 (2,2,0,5,10,5,9,19,5,10,17,0) or script exits 1 without writing.
- Check: dry-run counts match; `--apply` twice -> same row count.

T5 Removal of Supply Requests (local) + Telegram supply path
- live_notifications.php:77-84 remove the ADL Telegram try-block (keep fastcgi_finish_request lines only if other work follows; else drop the block). helpers/live_notifications.php:676-680 (ADL) and 693-733 (requester) items removed.
- dashboard.php: 1069, 1174, 1616 cards -> "My Monthly Supplies" `monthly_supplies.php`; 1467 pending task removed; 1155-1156 counts removed if only used by removed card; ADL 1409-1422 + 1516 removed (ADL dashboard keeps other cards).
- admin_supplies.php:1150/1154: requesters (`$isRequester`) and ADL redirect to monthly_supplies.php instead of `mode=request` / `mode=approvals`.
- Check: Grep `mode=request\b|mode=approvals|telegramAdl` outside admin_supplies.php/telegram_adl*.php = 0.

### Karen (UI)
T6 Sidebar (sidebar.php)
- L2072: wrap `adt_sidebar_links_html()` + Monthly Supplies link in `<details class="side-dropdown">` "Admin Section" (open when page is monthly_supplies.php/admin_tickets.php/adl_branch_setup.php). Link text: editor "Monthly Supplies", requester "My Monthly Supplies". Keep adt fail-safe (`function_exists`).
- Delete blocks 2383-2392 and 2517-2526; ADL 2754-2762 (Pending Approvals, Approval History, ADL Telegram Link); System Admin 2107-2109 (Telegram ADL Setup). Stock Transfer 2098-2100/2379-2381/2513-2515 untouched. Admin Office 2798-2813 per Q2.
- Badge: `$sb_supply_badge` remains for Admin Office only; add open-flag count to Admin Section badge for editors (one COUNT query, guarded by table exists).
- Check: render collapsed + expanded + mobile; grep checks from Heads-up.

T7 Page UI (monthly_supplies.php view + assets/monthly_supplies.css)
- Build mockup MS-1..MS-5 as is. Tabs wrap (no slide); tables fixed layout desktop, stacked cards mobile; no scroll boxes; receiver input `required` + server check; English only; empty/error states; flash messages; `.ms-page` prefix, `a.btn {box-sizing:border-box}`; no `.red/.amb/.green` class names; HTML escaped with `supply_h()`.
- Check: render desktop + mobile (2 shots), last column inside card.

## 5. Check plan (one batch)
- `php -l` on all new/edited PHP files in ONE command.
- `php tasks/monthly_supplies/check.php` (own fixture DB, drops it after) - 3 scenarios:
  A "issue-kit": editor issues HR kit with 1 unticked + 1 lowered qty -> on_hand down, 2 movements MONTHLY_ISSUE, SKIPPED row; second issue same month rejected; missing receiver rejected; qty > available rejected (no partial writes).
  B "requester-own-only": RETAIL/section session sees own kit, flag on own item OK, flag on other requester's item 403, requester issue POST 403, acting-as uses swapped session.
  C "flag-extra-alerts": open flag -> issue_extra (kind EXTRA, flag RESOLVED, resolved_issue_id set); dismiss flag; low + shortage alerts listed.
- `php tasks/monthly_supplies/e2e.php` HTTP: GET page as editor/requester/ADL = 200, POST without CSRF = 403, live_notifications.php = 200 JSON, dashboard.php 200 per role.
- Render desktop + mobile, max 2 shots, delete after.

## 6. Open questions for John
Q1 Sheet sections "Stock Control" (OFJI) and "Production" have no login department (Stock Control users are dept STOCK MANAGEMENT). Recommended: seed them as lists Admin issues to (no own-kit view for those users); Stock Management users see "Stock Management". OK? Also confirm CASH MANAGEMENT = Treasury.
Q2 Admin Office "Admin Office Supplies" menu (sidebar.php:2798-2813: Processing/Inventory/Stock Movements/History/Reports) and System Admin "Admin Supplies" (2091): recommended keep Inventory + Stock Movements (restock lives there), hide Processing/History/Reports (old request flow). OK?
Q3 HR "Inventory" page (hr_inventory_request.php, sidebar 2309) has its own "New Supply Request" form - leave as is? (recommended: leave, separate flow).

## Later (not MVP)
- Bell/Telegram alerts for open flags or low stock - page badge is enough for now.
- Carry-over, multi-month planning, printable issue slip - not asked.
- System Admin bulk delete for new tables (memory rule applies only when John asks).
- Dropping old Supply Request tables/pages and telegram_adl files - live still uses them.

## JOHN DECISIONS on Open Qs (2026-12-15) - override anything above
- Q1: Production gets its OWN login account (department/section = Production, listed under Stock Management). Local DB user creation = John explicitly asked; create via the project's normal user-creation helper/seed, local only, report credentials/username to John (no secrets in vault). Production then maps to the Production allotment + own "My Monthly Supplies" view. Stock Control (OFJI): no answer on a login -> default Admin issues, no own-kit view (flag to John in report). CASH MANAGEMENT = Treasury: not answered, assume yes and flag in report.
- Q2: KEEP Admin Office 'Admin Office Supplies' (Inventory + Stock Movements) and System Admin 'Admin Supplies' stock pages, visible to the Admin Office accounts (inside Admin Section side). HIDE/remove only the old request pages.
- Q3: REMOVE HR 'New Supply Request' form in hr_inventory_request.php (and every link/tab/notification to it; remove-everywhere rule).
- CONFIRMED by John 2026-12-15: OFJI = Stock Control (label 'Stock Control' everywhere); CASH MANAGEMENT = Treasury (confirmed, no longer an assumption). Stock Control login still unanswered -> Admin issues, no own-kit view.
