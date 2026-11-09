# Plan: Stock Transfer (SPEC-stock-transfer.md, approved by John 9 Nov 2026)

## Overview
New page `stock_transfers.php` + `helpers/stock_transfers.php`, new tables only (created by `sttr_ensure_schema`, no ALTER, no manual SQL). Routes: DIRECT (request first) and VIA_HO. Stock Control (= H.O., location code `SM`, same as pouch_delivery) verifies/forwards/approves. In-app bell only; no email.

## Facts found in code (reuse, do not reinvent)
- Module registry: helpers/access.php `ordesk_module_catalog` (~L283), `ordesk_can_access_module` (~L459 STOCK_REQUESTS block), notification map `ordesk_notification_permission_module` (~L615).
- Bell: helpers/live_notifications.php: module whitelist (~L171), revision tables map (~L240), per-module item blocks (~L477 POUCH = pattern: branch rows `target_branch=?`, stock rows `ctx["is_stock"]||$isAdmin`, `ordesk_live_add(...)`).
- Sidebar: sidebar.php count block (~L331-360), dropdown groups (~L2082 manager, ~L2225 branch/stock, ~L2356 stock), total at ~L969.
- Attachments: copy pattern of `stockreq_validate_attachments / save_attachments / attachment_get` (helpers/stock_requests.php L1043-1090) and guarded GET `download_attachment` (stock_requests.php L416). Upload dir `uploads/stock_transfers/`.
- Role helpers: ordesk_is_stock_team, ordesk_is_branch_user, ordesk_current_branch, ordesk_is_admin, ordesk_branch_label. Use effective $_SESSION role (V2.684).

## Design decisions
- One table `stock_transfers` per ticket; DIRECT starts at REQUESTED, VIA_HO starts at PENDING_VERIFY.
- Every move through `sttr_transition()` (`UPDATE ... WHERE id=? AND status=?`, affected_rows===1) + log row. Permission check per action in `sttr_can($action,$row,$actor)`, one function, used by page and check.php.
- Notifications are queries on status (like POUCH), no notification table.
- Receive needs >=1 attachment (server-side). Reject/Decline/Pending need a note.

## Phases
1. Foundation (helper: schema, statuses, permissions, transition, create) 
2. Actions (request/decline/send/verify/forward/receive/decide + attachments + check.php)
3. Page (list, forms, detail, download)
4. Wiring (access.php, sidebar.php, live_notifications.php)
5. Final batch check + package

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| H.O. location code assumed `SM` | Med | Confirm with grep of pouch usage in task 1; constant `STTR_HO='SM'` in one place |
| Custom-access users can't see module | Med | Register in ordesk_module_catalog + notification map; test with Stock + Branch only (no browser) |
| Schema create fails on live (no CREATE rights) | Low | Same pattern as stockreq_ensure_schema, which already works live |
| Attachment upload size | Low | Reuse stockreq limits via ordesk_validate_uploaded_file |
| Sidebar/live_notifications are big shared files | Med | Minimal inserts only; php -l after |

## Out of scope
Email/Telegram, on-hand inventory, request-via-H.O., item master, reports/dashboard.
