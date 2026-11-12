# Spec: mis-ticketing
Status: DRAFT (12 Nov 2026, Claude). Waiting for John's approval. No code yet.

## Objective
Branches (RETAIL users) send IT concerns to MIS through ORDESK instead of an outside form. MIS staff (`ordesk_is_mis_team()`) see one queue, work the ticket, and close it. Branch sees its own tickets and their status.

## Categories (from John's screenshot, in this order)
Branch can pick:
1. Alliance Concern
2. Laptop Borrow
3. Branch Multi-Store
4. CCTV
5. Biometric Concerns
6. Internet
7. Computer - Hardware
8. Computer - Software
9. Ticketing Concern
10. Telephone
11. Inventory Sheets
12. TeamViewer Assistance
13. New Email Address
14. Burglar Alarm

MIS only (hidden from branch dropdown; MIS logs its own internal work):
15. For MIS Only - CCTV
16. For MIS Only - Biometric
17. For MIS Only - Hardware / Software

Stored as fixed keys in code (same as `$categories` in `hr_ticketing.php`), not a settings table.

## Flow
- **Branch**: New Ticket (category, title, details, priority Normal/Urgent, 1 optional attachment) -> My Tickets list -> view ticket + MIS remarks. Can cancel only while PENDING.
- **MIS**: All Tickets queue (filter by status/category/branch, search) -> open ticket -> set status + remarks. Can also create "For MIS Only" tickets.
- **Statuses**: PENDING -> IN_PROGRESS -> COMPLETED; CANCELLED (branch, while pending) / REJECTED (MIS, with remark). COMPLETED/REJECTED/CANCELLED are locked.
- Every create/status change writes a log row (who, when, old -> new, remark).
- Sidebar: "MIS Ticketing" for RETAIL (New Ticket / My Tickets) and MIS (All Tickets, badge = PENDING count). ADMIN sees the MIS view.

## Tech / Structure
- PHP + mysqli, copy the `hr_ticketing.php` pattern (prepared statements, flash + redirect, attachment upload, log helper).
- New: `mis_ticketing.php`, `sql/` migration for `mis_tickets` + `mis_ticket_logs` (same columns as `hr_tickets` / `hr_ticket_logs`, `hr_remarks` -> `mis_remarks`).
- Changed: `sidebar.php` (menu + badge).
- UI English only, modern list (status chips, search, empty state), inline panels (no drawers).

## Testing
- `tasks/mis-ticketing/check.php`: fixture DB (drops itself) -> branch create, branch cannot see other branch, branch cannot pick MIS-only category (server-side), MIS status change + lock, log rows written, badge count.
- `php -l` on every changed PHP file, one batch.

## Boundaries
- Always: server-side role + category validation, prepared statements, escape output, attachment type/size limit.
- Ask first: the SQL migration (schema), any notification/email.
- Never: touch `hr_tickets`/System Support data, commit/deploy.

## Success criteria
- RETAIL user can submit each of the 14 branch categories; the 3 MIS-only ones are rejected for RETAIL even if posted manually.
- RETAIL sees only its own branch's tickets; MIS/ADMIN see all.
- Status rules + locks enforced server-side; every change logged.
- Sidebar badge shows PENDING count for MIS only.
- check.php all PASS, php -l clean.

## Out of scope (unless John says otherwise)
Dashboard/Download Report, email/live notifications, SLA timers, laptop return tracking, assigning to a specific MIS staff, comments thread (single remarks field only).

## Open questions
1. "Alliance Concern" already exists in 2LOG Ticketing (HR). Same concern going to MIS, or remove it from one side?
2. "For MIS Only" categories: MIS-only internal tickets (my assumption), or branch can see them but only MIS can pick?
3. Laptop Borrow: need extra fields (borrow date / return date / who borrows), or just details text?
4. Assign ticket to a specific MIS staff, or one shared queue is enough?
5. Notify MIS (live notification bell) on new ticket in this patch, or next patch?
