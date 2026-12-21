# PLAN - Admin Inventory v1 (from APPROVED SPEC-inventory-v1.md, John "approve" 2026-12-18)

LOCAL only. No commit, push or deploy. The "John decisions" sections override the spec body: no adjustment approval, no CEO section, static branch map, no migration 005, Retail access + seeded local accounts, no placeholder UI.
Agents: **[BE]** = veronica (backend), **[UI]** = karen (frontend-ui-engineering + impeccable). Each slice ends in a working state. Line anchors are from 2026-12-18; Grep them again before editing.

## Facts found (these change the spec)
- Role `RETAIL` **already exists** (users.php:91 label "Retail / Branch", admin_users_control.php:23 "Branch User", 7 local users: 6 Ocampos + `SWASIA`). We **reuse it, with no new role and no new column**. Company and area come from the branch code through the static map, so `users.branch` stays the only stored field.
- users.php: create form :1373-1399, edit form :1612, `add_user` :587 (only checks branch != '' at :633, not that it is a real branch), `update_user` :692, hardcoded `$branches` :341 (Ocampos + SWASIA only), `normalizeUserFields` :160.
- ADL = `department='ADL'`, role MANAGER/STAFF (`adt_adl_users` helpers/admin_tickets.php:556, `ms_is_adl` helpers/monthly_supplies.php:458). Local ADL is user 26 "Ocampo's Area Development Leader". `adl_branch_assignments` PK = branch_code, and the local DB has 6 Ocampos rows -> 26.
- Mockup map (vault tools/inventory-mockup/index.html:97-101) has **MM2 8, Metro South 8, VIS 5**. The task list says MM2 7, MS 7, VIS 4. The Excel sheet is the source of truth; see S1 step 1.
- Mockup ADL per area (index.html:101): Ocampos=Cherry, MM1=Bheverly, MM2=Jenilyn Aquino, MM3=Yna Apiado, North=Harold (default), Prov South=Harold, Metro South=Harold, VIS=Mar Vie, MIN=Carlo Ombao.
- Branch flow reads `ordesk_current_branch()` from the session (helpers/monthly_supplies.php:55), so a seeded RETAIL user works in Monthly Supplies with no code change.

## Slices (ordered)

**S1 [BE + small UI] Retail access (company -> area -> branch) + static map + local seed.** Files: NEW helpers/inventory.php; users.php :341, :587-636, :692+, :1391-1399, :1612; NEW tasks/inventory/seed_local.php.
1. Read the Excel sheet "BRANCH REMOTE ID 2026" once (PHP ZipArchive + SimpleXML; there is no python here) and paste the codes into `inv_branch_map()` in helpers/inventory.php: `['OCAMPOS'=>[6 codes], 'MM1'=>[...], ...]`. OFJI is **not** a branch (it is the Stock Control section). Keep `SWASIA` as is (existing all-SW account), outside the map. If the Excel counts differ from the mockup, the Excel wins; report the difference.
2. Add the helpers `inv_branch_company($code)` (SW/OCAMPOS/''), `inv_branch_area($code)` and `inv_all_branches()`.
3. users.php: `$branches` :341 = `array_merge(inv_all_branches(), ['SWASIA'])`. In the create form :1391 and the edit form :1612, add a Company select (SW | Ocampos) and, for SW only, an Area select, both shown only when role = RETAIL. The existing Branch select is filtered by JS (`data-company`/`data-area` on each option). Only `branch` is posted.
4. Server side in add_user (:633) and update_user: if role = RETAIL, the branch must be in `$branches`, otherwise "Choose a valid branch." (fixes the current gap).
5. Seed (`php tasks/inventory/seed_local.php`): it exits unless run from CLI and the DB host is localhost. ADL users (department ADL, role MANAGER) and one RETAIL user per mapped branch (`<code>@monitoring.local`, existing pattern) are upserted by email with `INSERT IGNORE`. They get one policy-valid test password, printed once and documented in tasks/inventory/README-seed.md. Assignments use `INSERT IGNORE INTO adl_branch_assignments`, so the existing Ocampos -> user 26 rows are **kept**. NORTH -> Harold Conde.
- Check: run the seed twice; the second run prints 0 inserts. The OFAR form save with branch "ZZZZ" is rejected.

**S2 [BE] DB backup + additive schema (local approved).** Files: NEW tasks/inventory/migrations/000_backup.ps1 (`mysqldump monitoring_system > tasks/inventory/backup-YYYYMMDD.sql`), 001_supply_adjust_reasons.sql (table + 6 seed reasons, `*` = needs_remarks), 002_supply_deliveries.sql (dr_no UNIQUE). Add the same `CREATE TABLE IF NOT EXISTS` to `supply_ensure_schema()` helpers/admin_supplies.php:302.
- Dropped against the spec: `supply_adjustment_requests` (no approval) and `supply_counts` (no draft; the snapshot is posted with the form). Check: `SHOW TABLES LIKE 'supply_%'` lists both; a second run creates nothing.

**S3 [BE gate + UI] inventory.php shell + sub-nav + Status view.** Files: NEW inventory.php, NEW assets/inventory.css (`.inv-page` prefix, tabs wrap), sidebar.php :2144-2145.
- Gate: first line `if (!supply_can_manage_inventory()) { http_response_code(403); exit; }` (helpers/admin_supplies.php:126), and every POST also gets `require_csrf_for_post()`. The sub-nav shows only built views (no Expiry, no Count draft). Status = Needs attention/Low/Out/All from `office_supply_items` + `ms_available_sql()` :64.
- Sidebar: replace the two admin_supplies links with `inventory.php` under the gate `supply_can_manage_inventory()`. Old URLs stay working. Check: OFAR session -> 403; Admin Office -> status renders.

**S4 [BE] Ledger with shared scope + item popup + Export.** Files: helpers/inventory.php, inventory.php, admin_supplies.php :186-187.
- `inv_ledger_where($conn,$f)` = `supply_movement_where_sql()` :190 (unchanged) + `AND dest IN (company/area codes)` + `AND dest = location` + month range. It is the ONLY builder, used by the table, the popup and the Export.
- Add `WHEN m.reason LIKE 'Transfer: %' THEN SUBSTRING(m.reason,11)` to `supply_movement_dest_sql()` :187. This only matches new transfer rows, so old exports do not change.
- Popup: the Beginning balance = on_hand before the first movement of the period, for ADMIN, unfiltered, KPI + first row. There is no ending balance. Check: SW+BALI+Dec gives the same id set in all 3.

**S5 [BE + UI] Adjust + Reasons.** Files: inventory.php, helpers/inventory.php. Reuse the `stock_adjust` logic admin_supplies.php:1087-1150 (call it or move it into a helper, without duplicating it).
- Reason is required; remarks are required when `needs_remarks`; new qty >= reserved; `FOR UPDATE`; the change applies immediately. Reasons view: Add + Active toggle, no delete. Check: Damaged without remarks is rejected, and a new qty below reserved is rejected.

**S6 [BE + UI] Receive Delivery + Count (post only).** Receive: multi-line, the DR is inserted into `supply_deliveries` first (a duplicate hits UNIQUE -> "DR number already received."), then STOCK_IN movements with reference_no = DR (reuse `stock_in` :1087). Count: per category, form carries snapshot_qty; on post, under `FOR UPDATE`, warn+stop if live != snapshot, else one "Count correction" adjustment per changed line.
- Check: posting the same DR twice is rejected.

**S7 [BE + UI] Transfer + Monthly Kits + Monthly Need.** Transfer: ADMIN -> branch/section, AVAILABLE check, lock order = item id ASC like `ms_issue` helpers/monthly_supplies.php:230, reason `Transfer: <CODE>`. Kits: UI over `ms_save_allotments` :202 / `ms_add_requester` :218 (BRANCH rows), tabs All/Sections/Ocampos/SW + area filter + Copy from. Need: SUM(qty_per_month) of active `supply_allotments` per item split Sections/Ocampos/SW vs available; OFJI counted once as Stock Control. Check: transfer > available rejected.

**S8 [BE + UI] Reorder + Summary + Dead (read-only) + Export CSV.** Summary uses the Monthly/Quarterly/Yearly + All/Clear picker, default Monthly/All; Download uses the same filters. Check: Summary opening+in-out = closing per item.

**S9 [BE] Guards on existing admin actions + Cats/Add/Deact/Import views.** admin_supplies.php :668 (reject negative values and duplicate names), :760/:787 (block when the item is in an active `supply_allotments` row or `supply_item_open_usage()` :64), :929 (preview first; the second run reports 0 changes; negative -> 0 + flag). The views link to or post into the same handlers, with no copies.

**S10 [BE] Verify branch/ADL flow + check.php.** Run the existing tasks/monthly_supplies/check.php Z-block as a seeded SW user (e.g. SDAV -> Carlo Ombao), with no code change unless it fails. New tasks/inventory/check.php (test-DB style like tasks/monthly_supplies/check.php) covers these 3 scenarios:
1. Scoping: an OFAR session fails the inventory gate; `ms_session_requester()` = OFAR even with a forged GET/POST requester; add_user rejects an unknown branch; the seed run twice leaves the counts unchanged.
2. Ledger: SW+BALI+month gives the same rows in the table, the popup and the Export; the popup still has the Admin Beginning balance.
3. Stock guards: adjust below reserved, Damaged without remarks, duplicate DR and transfer > available are all rejected; on_hand never goes below 0 and ledger sum == on_hand.

Final `php -l` batch: inventory.php helpers/inventory.php helpers/admin_supplies.php admin_supplies.php users.php sidebar.php tasks/inventory/seed_local.php tasks/inventory/check.php

## Impact / Heads-up
- New SW RETAIL users -> helpers/access.php :117/:132/:578, users.php `accessReviewModules` :213 and dashboard.php:584 assume RETAIL = Ocampos branch, so SW branch users may get Ocampos modules (Audit, Billing, Card...) -> **needs John approval** (permission): proposed MVP = SW branch users see Home + Monthly Supplies only. Check this in S1.
- sidebar.php:2138 `$sb_ms_inv` includes ADL -> ADL sees the Inventory links today; the new link is gated by `supply_can_manage_inventory()` -> check collapsed/mobile + RETAIL hidden.
- adl_branch_assignments: the seed uses INSERT IGNORE (Ocampos stays on user 26, not Cherry). The admin_tickets screen `adt_save_assignments` :569 DELETE+reinserts per ADL, and `adt_branch_options` lists the new branches once they are seeded -> check.
- `supply_movement_dest_sql()` :186 is shared by the movements view, Export and reports -> only add the Transfer CASE -> check old exports have the same row count.
- Notifications: helpers/ms_notifications.php `ms_live_notifications` :5 + live_notifications.php -> new SW branch/ADL users begin getting MS bell items; no new type is needed (no approval step) -> check for no double ADL count.

## Later
Expiry Alert (no batch data) / Count draft (post covers the core) / Reorder purchase list (no PO module) / redirect old admin_supplies modes (after parity) / Telegram (in-app bell is enough).

## Needs John
1. SW branch user module access (permission) - see Heads-up 1.
2. Ocampos ADL: keep user 26, or move to the seeded "Cherry"?
3. Excel vs mockup counts (MM2/Metro South/VIS) - S1 reports the real Excel numbers.

## Main note 2026-12-18 (verified from Excel sheet BRANCH REMOTE ID 2026, PHP ZipArchive)
Branch counts: MM1 10, MM2 8, MM3 9, NORTH 8, PROVINCE SOUTH 10 (incl SMCL), METRO SOUTH 8, VIS 5, MIN 5, OCAMPOS 6 = 69. The mockup map is right; the earlier 7/7/4 in the packet was wrong. Excel codes: MM2 includes VENI FAR3 GALE MKT(TJW) MKT2 MEGA NOVA HILS; METRO SOUTH FILI SOUT ALTC ROSA BICU SCT3 PITX SNUV; VIS SBAC SCBU SILO ROBI SIDE.

## John answers 2026-12-18 (override plan text)
1. RETAIL users (SW and Ocampos branch users) see Home + Monthly Supplies only. Fix access.php:117/132/578, dashboard.php:584, users.php:213 so RETAIL no longer implies "Ocampos modules" (check nothing existing Ocampos users rely on breaks; report).
2. SW ADLs: seed NEW accounts (Harold Conde, Bheverly Cabaot, Jenilyn Aquino, Yna Apiado, Mar Vie, Carlo Ombao) with Monthly Supplies access ONLY. Ocampos ADL (existing user 26, keep) ADD Monthly Supplies access, REMOVE nothing from their current access. Cherry: no separate account needed unless user 26 is not Cherry (verify name; report).
