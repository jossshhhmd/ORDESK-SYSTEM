# SPEC - Admin Inventory v1 (DRAFT, waiting for John's explicit "approve")

Date: 2026-12-18. Source: the approved mockup (vault `tools/inventory-mockup/tpl.html`, artifact 7db2ce31), vault `rules/inventory-build-rules.md`, and the NEXT.md decisions from 2026-12-18.
Scope: LOCAL build only. No commit, push or deploy. Every schema change below is marked **NEEDS-APPROVAL**.
Legend: **EXISTS** = already in the working tree (uncommitted Monthly Supplies / Admin Supplies), so reuse it or verify it. **NEW** = has to be built.

## Goal
Admin Office runs the office-supply store from one Inventory area: stock status, an immutable ledger, receiving, adjustments, counts, transfers, monthly kits, Monthly Need, reorder and reports. Every number traces back to a ledger row. Branches see only their own monthly supplies. The ADL vets "Ran out early" reports before Admin releases any extra.

## Users and server-side permission
| Role | Detection (existing helper) | Can do | Must be blocked server-side |
|---|---|---|---|
| Admin Office (+ system admin) | `supply_can_manage_inventory()` helpers/admin_supplies.php:126; `ms_can_edit()` helpers/monthly_supplies.php:7 | All Inventory views and actions. Approve large adjustments only if listed as approver (see Open Q2) | - |
| Branch user (OFAR, SDAV...) | `ms_session_requester()` helpers/monthly_supplies.php:50 -> BRANCH + `ordesk_current_branch()` | Own Monthly Supplies only: kit, Confirm received, Ran out early, Resubmit | Every Inventory view and POST (403). Branch name is always taken from the session and never from GET/POST |
| ADL | `ms_is_adl()` helpers/monthly_supplies.php:458; branch->ADL `ms_adl_for_branch()` :444 | Decide reports in their queue: Approve, Resubmit or Reject, plus site-visit tick, remarks and photo | Deciding a report for a branch they are not assigned to (EXISTS: `ms_adl_decide` :546 checks `adl_user_id`) |
| H.O. sections (HR, MIS, Stock Control...) | `ms_session_requester()` SECTION, via `ms_section_for_department()` :13 | Own kit, Confirm, Ran out early (goes straight to Admin, no ADL) | Same as branch: own requester only |

Rule: every query a non-admin runs is filtered by the session requester in SQL. Hiding something in the UI is not enough (build-rules #7).

## MVP (build now): screens, route, status
Route proposal (Open Q1): new thin page `inventory.php?view=<name>` with sub-nav like the mockup. Logic goes in new `helpers/inventory.php`, which reuses the `supply_*` and `ms_*` helpers. Branch and ADL screens stay in `monthly_supplies.php`.

| # | Mockup view | Route | Status | Reuse / notes |
|---|---|---|---|---|
| 1 | status (Stock status: Needs attention, Low, Out, All) | inventory.php?view=status (default) | NEW UI over EXISTS data | `office_supply_items.on_hand_qty/threshold_qty/reserved_qty`. Available = `ms_available_sql()` :64 |
| 2 | ledger + item popup + Export | inventory.php?view=ledger | Partly EXISTS: admin_supplies.php?mode=movements, filters :165-221, export :1198 | NEW: company + location + month filters. ONE shared WHERE builder used by the table, the popup and Export. Location = `supply_movement_dest_sql()` :186, not `r.branch` (:201 misses Monthly Supplies releases). The popup always shows the Admin **Beginning balance** (KPI + first row), even when filtered, with no ending balance (build-rules #6) |
| 3 | adjust | view=adjust | Partly EXISTS: `stock_adjust` admin_supplies.php:1087 (applies immediately) | NEW: reason from the reasons list is required; remarks are required for Damaged, Lost and Expired; the new quantity cannot be below reserved; a large change creates a PENDING row and stock does not change until it is approved |
| 4 | count | view=count | NEW | Per category. Post = one adjustment per changed line (reason "Count correction"). Snapshot qty is stored; at post time, warn if live stock changed since the snapshot. Save draft -> Later |
| 5 | receive (Receive Delivery) | view=receive | Partly EXISTS: `stock_in` :1087 | NEW: multi-line delivery, DR number required and UNIQUE, supplier, unit price. Writes STOCK_IN movements with reference_no = DR |
| 6 | reorder | view=reorder | NEW (read-only) | to order = threshold - on_hand where on_hand < threshold. Export CSV. "Create purchase list" -> Later |
| 7 | forecast = Monthly Need | view=need | NEW (read-only) | Sum of `supply_allotments` qty_per_month by item, split into Sections / Ocampos / SW, compared with available. OFJI is counted once, as Stock Control |
| 8 | kits = Monthly Kits | view=kits | Partly EXISTS: monthly_supplies.php?tab=allot, `ms_save_allotments` :202, `ms_add_requester` :218 | NEW UI: list of sections + branches (tabs All/Sections/Ocampos/SW, area filter, search), Copy kit from..., "Above stock" pill. Writes the existing `supply_allotments` (BRANCH rows) |
| 9 | transfer | view=transfer | NEW | ADMIN -> branch/section, multi-line, checks AVAILABLE, row lock `FOR UPDATE` like `ms_issue` :230 |
| 10 | summary (Summary Report) | view=summary | NEW (read-only) | Opening / In / Out / Closing per item. Monthly/Quarterly/Yearly picker + All/Clear, default Monthly/All (dashboard standard). Download Report uses the same filters |
| 11 | dead (Dead Stock) | view=dead | NEW (read-only) | Last OUT movement per item; 60/90/180 days |
| 12 | reasons | view=reasons | NEW (needs table) | Add, plus Active toggle only. Never delete |
| 13 | cats (Categories & UOM) | view=cats | EXISTS tables `office_supply_categories/uoms` | UI only |
| 14 | import / export | view=import | Partly EXISTS `import_supply_master` :929 | Preview before apply; a second import changes nothing; negatives -> 0 and flagged for count |
| 15 | addsupply | view=add | EXISTS `save_supply_item` :668 | Reject negative price/min/opening and duplicate names; decimals OK |
| 16 | deact | view=deact | EXISTS `toggle_supply_item` :760 / `bulk_supply_status` :787 | Block if the item is in any active kit (`supply_allotments`) or `supply_item_open_usage()` :64 |
| 17 | branch view (Confirm received, Ran out early) | monthly_supplies.php (session requester) | **EXISTS** | `ms_kit` :138, `ms_confirm_receipt` :323, `ms_flag` :372, `ms_resubmit` :566. Verify only |
| 18 | ADL review queue | monthly_supplies.php?tab=adl | **EXISTS** | `ms_adl_queue` :521, `ms_adl_decide` :532, photos `supply_runout_files` kind ADL. Verify only |

Ran-out-early flow (EXISTS, verify): Branch -> its ADL (PENDING) -> Approve (goes to Admin as an open flag) / Resubmit (RETURNED, branch sends a new photo, back to PENDING) / Reject (FINAL). Admin releases the extra (`ms_issue` kind EXTRA). The branch confirms receipt. A branch without an ADL cannot report. H.O. sections skip the ADL (adl_stage NONE).
**Reject-final assumption:** after Reject, the same item cannot be re-reported in that period. This is already enforced by `ms_flag` helpers/monthly_supplies.php:377 (`status='OPEN' OR adl_stage='REJECTED'`). Keep it, pending John's confirm (Open Q4).

## DB changes (all NEEDS-APPROVAL, additive only, inside `supply_ensure_schema()` helpers/admin_supplies.php:302 + a SQL file for live)
1. `tasks/inventory/migrations/001_supply_adjustment_requests.sql`: `supply_adjustment_requests` (id, supply_item_id, location VARCHAR(30) DEFAULT 'ADMIN', before_qty, new_qty, delta, reason_id, remarks, status ENUM('PENDING','APPROVED','REJECTED'), requested_by, decided_by, decided_at, movement_id NULL, created_at). Small changes are stored too, auto-APPROVED, so there is one audit list.
2. `002_supply_adjust_reasons.sql`: `supply_adjust_reasons` (id, name UNIQUE, direction ENUM('IN','OUT','BOTH'), needs_remarks TINYINT, is_active). Seed: Count correction, Damaged*, Lost*, Found, Opening balance, Expired* (* = remarks required).
3. `003_supply_deliveries.sql`: `supply_deliveries` (id, dr_no VARCHAR(60) UNIQUE, supplier, received_at, received_by, created_at). STOCK_IN movements point to it via reference_no = dr_no.
4. `004_supply_counts.sql`: `supply_counts` (id, category, status DRAFT/POSTED, posted_by, posted_at) + `supply_count_lines` (count_id, supply_item_id, snapshot_qty, counted_qty).
5. `005_office_supply_movements_location.sql`: `office_supply_movements.location_code VARCHAR(30) NULL` + index (filled for transfers/MS issues; old rows fall back to `supply_movement_dest_sql()`). Optional if Open Q3 picks "keep reason parsing".
No change to `adl_branch_assignments`. Expiry batches: no table in v1 (see Later).

## Fixed decisions
- **Adjustment threshold (proposal):** PENDING when |delta| >= 10 AND |delta| >= 50% of on_hand (on_hand 0 -> any delta >= 10). Approver = a different Admin Office user than the requester (no self-approval), or system admin. Stock changes only on approval, under `FOR UPDATE`.
- **Never negative:** release, transfer and adjust check `on_hand - reserved` in the same transaction with a row lock.
- **Ledger immutable:** no edit/delete. `reverse_stock_movement` :1038 stays, because it posts a new REVERSAL row (consistent).
- **NORTH 2 ADLs (proposal):** keep 1 ADL per branch (`adl_branch_assignments.branch_code` is the key; confirm on the real table in build). Split NORTH's 8 branches between Harold Conde and Bheverly Cabaot through the existing ADL assignment screen (helpers/admin_tickets.php:580). No schema change. Data entry by John or Admin.
- **OFJI:** never a BRANCH requester. It is counted once, as the Stock Control section (company Ocampos, dept Inventory Management), in Monthly Need, kits and ledger company totals.
- **Branch -> area/company map:** static PHP map in `helpers/inventory.php`, copied from the Excel sheet "BRANCH REMOTE ID 2026" (MM1 10, MM2 7, MM3 9, NORTH 8, PROV SOUTH 10, METRO SOUTH 8, VIS 4, MIN 5, OCAMPOS 6 + OFJI). No table (Open Q3).
- **Excel dept -> section map:** extend `ms_section_for_department()` helpers/monthly_supplies.php:13 (no new helper) with the Excel codes: ACCTG=Accounting, CRTV=Creatives, SM=Stock Management, PROD=Production, ONLINE=Online, AUDIT=Audit, HR=HR, MIS=MIS, ADMIN=Admin, CEO=? (Open Q5), OFJI=Stock Control.
- English-only UI. CSRF on every POST (existing token pattern). Page CSS is prefixed (`.inv-page`) per vault rules/ui-global-overrides.md. Tabs wrap, with no horizontal scroll.

## Later (not now)
- Expiry Alert: needs batch + expiry tracking per delivery line; no data exists yet.
- Count "Save draft": post-in-one-go covers the core.
- Reorder "Create purchase list" / PO: no purchasing module exists.
- Replacing admin_supplies.php `mode=inventory/movements` with redirects: do it after parity is checked.
- Per-branch stock levels (stock at the branch): out of scope, because branches only receive.
- Telegram pings for ADL reports: in-app notification is enough for v1.

## Acceptance criteria
1. A branch user (OFAR) opening `inventory.php` or any inventory POST gets 403. In monthly_supplies.php they see only OFAR rows, even with a forged requester in GET/POST.
2. Ledger SW + BALI + Dec: table, popup and Export all show only matching rows. The popup still shows the Admin Beginning balance.
3. Adjust 40 -> 10 (delta 30, 75%) creates PENDING, and on_hand is unchanged until a second Admin Office user approves. Self-approval is blocked.
4. Adjust below reserved, or a transfer above available, is rejected. Stock never goes below 0.
5. Damaged/Lost/Expired without remarks is rejected. A duplicate DR number is rejected.
6. Running Import twice: the second run reports 0 changes.
7. Deactivating an item that is in any kit is blocked with a clear message.
8. Monthly Need totals = sum of active `supply_allotments`. OFJI appears once (Stock Control).
9. Ran out early: existing tasks/monthly_supplies/check.php Z-block passes. A rejected item cannot be re-reported in the same month.
10. One `php -l` batch + `tasks/inventory/check.php` (new, test-DB style like tasks/monthly_supplies/check.php) pass. Existing monthly_supplies check still passes.

## Impact / Heads-up
- sidebar.php:2142-2145 (Monthly Supplies / Inventory / Stock Movements links) -> new route needs menu entries, collapsed + mobile state, and must stay hidden for branch/ADL roles -> check in build.
- admin_supplies.php `$allowedModes` :1160 and fallback :1154 -> old links must keep working while both pages exist -> check.
- `supply_movement_where_sql` :190 is shared by the movements view, export and reports -> changing the location logic changes old exports -> add the new filter, do not alter the old one.
- helpers/ms_notifications.php `ms_live_notifications` :5 + live_notifications.php -> pending adjustment approvals need a notification type, and ADL counts must not double up -> check.
- `ms_issue` :230 / `ms_stock_alerts` :613 also deduct and read stock -> the new transfer must use the same lock order to avoid deadlocks -> check.

## Suggestions (bug-preventing, optional)
- One `inv_scope_where()` used by the table, popup and Export, so the filter-mismatch bug class cannot come back.
- Unit test: ledger sum (beginning + in - out) == on_hand for every item after the check script runs.
- Store `location_code` on movements instead of parsing `reason` text (migration 005).

## UI preview (desktop; mobile = table rows as cards, sub-nav wraps)
```
+-- Inventory ------------------------------------------------------+
| Status | Ledger | Receive | Adjust | Count | Transfer | Kits |    |
| Need | Reorder | Summary | Dead | Reasons | Cats | Import | Add   |
+-------------------------------------------------------------------+
| Ledger                                              [Export]      |
| [Search item] [All companies v] [All locations v] [Dec 2026 v]    |
| Date | Item        | Location      | Source     | In | Out | Bal  |
| Dec17| Ballpen Blk | OFAR Ocampos  | Kit MS-112 |    | -5  | 120  |
| Dec16| Bondpaper A4| ADMIN         | DR-20481   |+10 |     | 45   |
| Ledger rows cannot be edited. Use Adjustment to correct.          |
+-------------------------------------------------------------------+
```
Better idea (pick one, the default is John's mockup as is):
- **(Recommended)** Pending-approval badge on the "Adjust" sub-nav item + a row on the Status view, so approvers never miss one.
- Item popup "Where it went" grouped by company first (SW / Ocampos / H.O.), then location.
- Monthly Need -> one-click "Add shortages to Reorder" pre-ticks only short items.

## Proposed slice order (one build session each, <= ~5 files)
S1 schema 001-004 (+005 if chosen) + `helpers/inventory.php` skeleton + page shell/sub-nav + sidebar link + permission gate. S2 Status + Ledger + popup + Export (shared scope). S3 Adjust + reasons + approval. S4 Receive Delivery + Count. S5 Transfer + Monthly Kits (BRANCH rows) + Monthly Need. S6 Reorder + Summary + Dead + Cats + Add/Deactivate/Import guards. S7 verify the EXISTS branch/ADL flow + NORTH ADL split data + check.php.

## Open questions
1. Route: new `inventory.php` (recommended; admin_supplies.php is already ~2.4k lines) or new modes inside admin_supplies.php? The vault says "Option A page" but does not define it.
2. Approver for large adjustments: any *other* Admin Office user (proposed), or a named head/system admin only? Is the threshold >=10 AND >=50% OK?
3. Branch->area map: static PHP map (proposed, no schema) or a `supply_branch_areas` table (NEEDS-APPROVAL)? Add migration 005 `location_code`, yes/no?
4. Confirm Reject = final for that item for that month (already how the code behaves).
5. Excel "CEO": is it a section with its own kit? Which section name?
6. NORTH: which 4 branches go to Harold and which 4 to Bheverly?
7. Approve migrations 001-004 for the LOCAL DB?

## John decisions 2026-12-18 (override anything above that conflicts)
1. New `inventory.php` (recommended accepted).
2. NO adjustment approval step (John: "bakit may approve?"). Adjustment = reason required (+ remarks for Damaged/Lost/Expired), applied immediately, logged immutably. Drops the pending-approval column/flow; migration 001 shrinks to reasons only.
3. Branch->area map = static PHP map built from Excel 'BRANCH REMOTE ID 2026' (MM1 10, MM2 7, MM3 9, NORTH 8, PROVINCE SOUTH 10 incl SMCL, METRO SOUTH 7+, VIS 4, MIN 5, OCAMPOS 6). No migration 005.
4. Reject = final for that month (already in code).
5. NO "CEO" section. Monthly Supplies has only its 10 sections; Excel CEO rows are ignored/flagged, not mapped.
6. Excel does NOT split NORTH between ADLs ("ADL NORTH - HAROLD CONDE / BHEVERLY CABAOT"). Local DB adl_branch_assignments only has the 6 Ocampos branches (ADL user 26). Default: assign NORTH to Harold Conde (1 ADL per branch); John can change per branch in Admin screen. SW ADL assignments must be seeded/assigned before those branches can report.
7. Migrations approved for LOCAL DB only; additive only (no drop/alter of existing columns/data); DB backup before applying. "Basta walang masisira".

## John decisions round 2 (2026-12-18)
- A. New ACCESS ROLE "Retail" for SW and Ocampos branch users. Account-creation form: pick access = Retail -> field Company (SW | Ocampos). SW -> then Area + Branch code. Ocampos -> then Branch code. Saved on the user; server scopes everything (Monthly Supplies branch view, ledger) from it. Homer: find the existing user-create/edit page + users columns first (reuse branch_code if present); any new column = additive migration, local only.
- B. NO "coming soon" placeholders anywhere. Expiry Alert + Count "Save draft" (and any unbuilt mockup item) are simply NOT in the menu/UI until built. v1 menu = only what works.
- C. Seed LOCAL accounts automatically: ADL users (Harold Conde, Bheverly Cabaot, Jenilyn Aquino, Yna Apiado, Cherry, Mar Vie, Carlo Ombao) + one Retail branch user per branch (all areas), plus adl_branch_assignments for every branch (NORTH default Harold Conde). Local only, test passwords not real, idempotent seed script, documented in tasks/inventory/.
