# SPEC: Admin Monthly Supplies (APPROVED by John 2026-12-15)
Mockup (source of truth for look): https://claude.ai/artifact/Ts2p8Lk78nUmariUiy7tzu , page "Admin Monthly Supplies (DRAFT)", boards MS-0..MS-5.
Local build only. Live still uses old Request Supply: never drop old tables, never ZIP without John "go patch".

## Flow
- Requesters (sections/departments AND branches) do NOT raise tickets for supplies. Each has a fixed monthly allotment (item + qty/month).
- Admin issues the monthly kit in one click per requester per month: tick/untick, lower qty, receiver name REQUIRED. Issue lowers office_supply_items.on_hand_qty and writes office_supply_movements. Cannot issue more than on_hand. No carry-over.
- Requester sees own kit (read-only) + per-item "Ran out early" button = a flag (note optional), NOT a ticket, no approval. Admin sees open flags, can "Issue extra" (kind EXTRA) or Dismiss.
- Stock alerts: on_hand <= threshold_qty (low); total December allotment > on_hand (shortage).
- Only Admin section edits allotments. Admin can add any branch or section (free name, no code) with its own list.

## UI (English only, real names, ORDESK style, no overflow, tabs wrap)
Page "Monthly Supplies" tabs: Monthly Issue | Allotments | Stock | History (see mockups 1-3). Requester page "My Monthly Supplies" (mockup 4). Mobile = mockup 5. Receiver name field required.
Sidebar (mockup 0): new collapsible parent "Admin Section" = Monthly Supplies + Admin Tickets. Stock Transfer STAYS its own item. REMOVE "Supply Requests" (Browse Supplies, My Requests) everywhere: sidebar (2 role blocks sidebar.php ~L2385 and ~L2519), page tabs, dashboard/live_notifications links, telegram supply path. Check collapsed + mobile sidebar, role-hidden items, admin banner offset.

## Schema (APPROVED, additive only)
- supply_allotments(id, requester_type ENUM('SECTION','BRANCH'), requester_name VARCHAR(80), supply_item_id, qty_per_month DECIMAL(12,2), is_active, created_by, timestamps; UNIQUE(requester_type, requester_name, supply_item_id))
- supply_monthly_issues(id, period CHAR(7) 'YYYY-MM', requester_type, requester_name, supply_item_id, planned_qty, issued_qty, status ENUM('ISSUED','SKIPPED'), kind ENUM('MONTHLY','EXTRA'), skip_reason, receiver_name NOT NULL for issued, issued_by, issued_at)
- supply_runout_flags(id, period, requester_type, requester_name, supply_item_id, note, status ENUM('OPEN','RESOLVED','DISMISSED'), flagged_by, flagged_at, resolved_issue_id)
Create via supply_ensure_schema pattern (helpers/admin_supplies.php:301). Old office_supply_requests/_request_items/_movements stay untouched.

## Seed data
Source: C:\Users\John Joshua\Downloads\MONTHLY SUPPLIES REQUEST.xlsx, sheet "DECEMBER 2026" (worksheets/sheet13.xml). Col A=category, B=item, C=UOM, S=THRESHOLD, D..O = request qty per section.
Sections: D Accounting, E Treasury, F Audit, G Billing & Collection, H Creatives, I Online, J Production, K Stock Management (sheet "SM"), L Stock Control (sheet "OFJI"), M HR, N MIS, O PMMD. Admin not in sheet (Not set up).
Items per section: Acct 2, Treasury 2, Audit 0, B&C 5, Creatives 10, Online 5, Production 9, Stock Mgmt 19, Stock Control 5, HR 10, MIS 17, PMMD 0. L89 text "2 WHITE" = Trash bag black X-large qty 2 (note white).
HR = Bond A4/Short/Long 1 ream, Epson 664 x4 colors 1 bottle, Scotch 1in 2 roll, Double sided 1/2in 2 roll, Trash bag black large 1 roll.
Import items missing from office_supply_items (name, category, UOM, threshold) - John said approve; existing 111 catalog items stay. Branches start empty.

## Not in scope / open for Homer to resolve and report
- How a logged-in user maps to a requester (section/department/branch) - find in users table / existing helpers; report options if unclear.
- Stock tab + History tab detail: keep minimal (stock list with low/short flags; movement history).
- Telegram: remove supply approval/ADL path only; helpers/telegram_adl.php is shared with PMMD (telegram_pmmd.php), dashboard, live_notifications, admin_data_cleanup, system_support, access.php. Must not break PMMD Telegram.
