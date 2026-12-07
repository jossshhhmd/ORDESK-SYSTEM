# SPEC: Admin Ticketing v1 (Approval + Booking)

Status: DRAFT rev 2 (Vision, 2026-12-07). Includes John's final 12-07 answers (vault `reference/admin-ticketing-whiteboard.md` :62-70). Needs John "approve" + schema/permission OK before Homer plans. No code, no schema applied.
Base pattern: LGT ticketing (`helpers/ceo_approvals.php`, `ceo_approvals.php`).

## Goal
A new ORDESK module, separate from LGT. Any section or branch sends a ticket to the Admin section (dept ADMIN OFFICE). v1 has two ticket types:
1. **Approval**: reimbursement of items staff paid for out of pocket. A branch ticket goes first to **its own ADL**, then to Admin. When it is approved, ORDESK produces an Approval Form (real PDF + JPEG) that the requester pastes into NetSuite.
2. **Booking**: Admin books the request and returns a Tracking Number.

## Non-goals (v1)
P.O Request, Concerns, Accountability, Parking, Gate Pass, Pull Out, an In Progress status, NetSuite integration, Telegram ADL buttons, dashboards, Admin filing on behalf of a section or branch.

## Users
- **Requester (H.O)**: any logged-in non-branch user. Visibility = own department.
- **Requester (Branch)**: `ordesk_is_branch_user()`. Visibility = own branch only.
- **ADL**: dept ADL user (`ordesk_is_adl_team()`, helpers/access.php:289) who is **assigned** to the ticket's branch. Silverworks has several ADLs (for example MM1 = 7 branches); Ocampo's has one ADL (7 branches).
- **Admin section**: `ordesk_is_admin_office_team()` (access.php:283). One shared queue; any member can process any ticket.
- **System Admin** (`ordesk_is_admin()`): read-only support. Also manages the ADL branch assignments. It never decides on tickets, and acting mode never decides (same as `ca_actor` is_admin_mode, ceo_approvals.php:103-120).
- Only the requester files a ticket. Admin does not file on behalf of anyone.

## Assumptions (correct me)
1. The ticket's origin is snapshotted when it is first sent: `requester_type` BRANCH/HO from `ordesk_is_branch_user()`, `requester_branch` from the session. office_supply_requests uses the same `requester_type` idea (helpers/admin_supplies.php:438).
2. The ADL is resolved **when the ticket is sent** and stored on the ticket (`adl_user_id`). Reassigning a branch later moves only tickets that are still PENDING_ADL (see Heads-up 2).
3. Visibility key = the LGT rule `ca_section_key` (ceo_approvals.php:62-67), moved to a shared helper (no duplicate helpers).
4. Ticket number = `ADT-0001`, a running number that never resets (sequence table like `ca_next_no`, ceo_approvals.php:184-189).
5. Helper prefix = `adt_` (`ca_` already clashes between ceo_approvals and accounting cash advance).

## Branch -> ADL mapping (new, required)
Checked: there is no mapping today. The ADL check only looks at the department (admin_supplies.php:120, access.php:289), the ADL queue has no branch filter (admin_supplies.php:1559), and Telegram notifies every ADL (helpers/telegram_adl.php:681). There is no branches master table either. Branches exist only as `users.branch` on branch accounts and as `office_supply_requests.branch` (admin_supplies.php:1470).
- **Why not a column on users**: one ADL owns many branches, and one branch can have several user accounts. A column on users would duplicate the value and drift. A small table keyed by branch code holds it cleanly.
- **Proposed table** `adl_branch_assignments`: branch_code VARCHAR PK (one ADL per branch), adl_user_id INT, updated_by, updated_at. The name is generic so Admin Supplies can adopt it later; v1 does not change Supplies.
- **Setting page** `adl_branch_setup.php` (System Admin only, CSRF): one row per ADL user (STAFF/MANAGER, dept ADL, ACTIVE) with a checkbox list of branches. The branch list = distinct `users.branch` of active branch accounts, plus any branch already assigned. Saving replaces that ADL's set in one transaction. If a branch is already owned by another ADL, the page shows "Moved from <name>". A branch with no ADL is listed under "Unassigned". The link goes in the System Admin menu next to "Telegram ADL Setup".
- **Lookup**: `adt_adl_for_branch($conn, $branch)` returns the user id or null. If the branch has no ADL, Send is refused: "Your branch has no ADL assigned yet. Ask System Admin." No silent fallback to all ADLs.

## MVP (build now)
1. Page `admin_tickets.php`. Tabs wrap (no sliding) and are selected by `mode=`:
   - `new`: New Ticket (Approval or Booking). Hidden for System Admin and ADL-only accounts.
   - `mine`: My Tickets (own branch or section, including my Drafts).
   - `adl`: ADL Review (only tickets where `adl_user_id` = me and status is PENDING_ADL).
   - `queue`: Admin Queue (Admin section; System Admin read-only). Chips for type and status.
   - `view&id=`: detail, items, attachments, log, and the actions this actor may take.
2. **Approval form**: 1-10 item rows. Each row has Item name (2-150 chars), Amount (> 0, peso regex reused from ceo_approvals.php:249-251), Item picture and Receipt (each required, **JPEG or PDF**). The total is computed on the server. Name, department and branch come from the session only.
3. **Booking form**: Contact Person (2-100 chars), Contact Number (7-20 chars: digits, +, spaces, dashes), Drop Pin (`https://` URL only, shown as a link with `rel="noopener"`), Pickup location (required for Branch, not shown and not stored for H.O).
4. **Draft**: "Save draft" stores the ticket as DRAFT, visible only to its creator, with no number, no notification and no queue entry. "Send" validates everything, assigns the ADT number, resolves the ADL (branch Approval) and routes the ticket. The creator can delete a Draft together with its files.
5. **Actions.** Each one is a guarded `UPDATE ... WHERE id=? AND status=?` that must affect exactly 1 row. Remarks are 3-2000 chars wherever required.
   - **ADL** (assigned ADL only): Approve, or Send for Revision (remarks required).
   - **Admin, Approval ticket**: Approve, Send for Revision (remarks required), or Reject (final, ticket closed, remarks required).
   - **Admin, Booking ticket**: Mark Booked (Tracking Number required, 3-60 chars), Send for Revision (remarks required), or Reject (final, remarks required).
   - **Requester**: Revise & Resend (only while FOR_REVISION: edit fields, replace files, add or remove items). Cancel is allowed while PENDING_ADL, PENDING_ADMIN or FOR_REVISION.
6. **Approval Form (real files)**: page `admin_ticket_form.php?id=` renders one form card. It opens only when type = APPROVAL, status = APPROVED and `adt_can_view` passes. It shows Ticket #, date sent, date approved, requester, department or branch, the item table, the total, the ADL name and date (branch tickets), and the Admin approver name and date.
   - **Download JPEG**: the existing `assets/vendor/report/html2canvas-1.4.1.min.js` renders the card to a canvas, saved as `ADT-0012-approval-form.jpg`.
   - **Download PDF**: the same canvas goes into **jsPDF** (one new vendor file, `assets/vendor/report/jspdf.umd.min.js`, pinned version, approved by John 12-07) as an A4 page, saved as `ADT-0012-approval-form.pdf`.
   - A Print button stays as a fallback (`window.print()`, the helpers/audit_transpo_print.php:21-24 pattern).
   - Item pictures are not drawn on the form (text only), so html2canvas has no cross-origin or PDF-image problems.
7. **Files** are stored under `private_storage/admin_tickets/YYYY/MM/` via `ap_store_files` (helpers/accounting_payments.php:158 → `ordesk_validate_uploaded_file`, helpers/upload.php:138). It is called once per item file with `$max=1` and allowed types jpg/jpeg/pdf, within `ORDESK_UPLOAD_MAX_BYTES`. Files are downloaded through `admin_ticket_file.php?id=`, which mirrors ceo_approval_file.php: realpath inside the storage root, `adt_can_view`, otherwise `ordesk_forbidden()`. JPEGs show as thumbnails through that endpoint; PDFs show a "PDF" tile with a link.
8. **Notifications** are a new bell source in helpers/live_notifications.php, next to CEO approvals (:966-1006), with a table map entry near :281 and local display copies following the :969 note.
   - The **assigned ADL only**: a branch ticket is waiting (new, or resent after an ADL revision).
   - The Admin section: a ticket is waiting.
   - The requester's branch or section (for 7 days): ADL approved, For Revision (with remarks), Approved, Booked (with Tracking #), Rejected (with remarks), Cancelled.
9. **Sidebar**: one shared "Admin Tickets" block for every logged-in role, like LGT (sidebar.php:2050-2060). The default tab is queue for Admin, adl for ADL, and mine for everyone else. The badge is the live unread count.
10. **Audit log**: one row per action (CREATE_DRAFT, SEND, ADL_APPROVE, ADL_REVISION, ADMIN_APPROVE, ADMIN_REVISION, ADMIN_REJECT, BOOKED, RESEND, CANCEL, DELETE_DRAFT, plus ADL_ASSIGN on the setup page), following `ca_log` (ceo_approvals.php:191-199).
11. **CSRF**: the existing ORDESK CSRF check on every POST, plus the one-time form token `ap_form_token*` (accounting_payments.php:505-526).
12. Empty, loading and error states on every tab. English-only UI.

## Status machine
| Code | Label | Set by | Next |
|---|---|---|---|
| DRAFT | Draft | requester | PENDING_ADL (Branch Approval) / PENDING_ADMIN (other) / deleted |
| PENDING_ADL | Waiting for ADL | send, or resend after an ADL revision | PENDING_ADMIN (ADL approve), FOR_REVISION (ADL), CANCELLED |
| PENDING_ADMIN | Waiting for Admin | send / ADL approve / resend after an Admin revision | APPROVED, BOOKED, FOR_REVISION (Admin), REJECTED, CANCELLED |
| FOR_REVISION | For Revision | ADL or Admin (remarks) | resend → see routing below, CANCELLED |
| APPROVED | Approved | Admin (Approval) | final, form downloads open |
| BOOKED | Booked | Admin (Booking, Tracking # required) | final |
| REJECTED | Rejected | Admin (remarks) | final, closed |
| CANCELLED | Cancelled | requester | final |

**Resend routing** uses the `revision_by` column (ADL or ADMIN), set when a ticket is sent for revision:
- **Approval, Branch**: Branch → PENDING_ADL → (ADL approve) PENDING_ADMIN → APPROVED. If the ADL sends it for revision, the resend goes **back to PENDING_ADL** (the same assigned ADL). If Admin sends it for revision, the resend goes **straight to PENDING_ADMIN** (the ADL already approved). Admin Reject = REJECTED (final).
- **Approval, H.O**: H.O → PENDING_ADMIN → APPROVED. An Admin revision → resend → PENDING_ADMIN. Admin Reject = final.
- **Booking (any origin)**: PENDING_ADMIN → BOOKED. An Admin revision → resend → PENDING_ADMIN → BOOKED. Admin Reject = final.

## Permission matrix (server-side, one helper: `adt_can_view`, `adt_can_adl`, `adt_can_admin`, `adt_can_edit`)
| Who | New | My Tickets | ADL Review | Admin Queue | ADL decide | Admin decide/book | Form + files | ADL setup |
|---|---|---|---|---|---|---|---|---|
| H.O requester | yes | own section | no | no | no | no | own section | no |
| Branch requester | yes | own branch | no | no | no | no | own branch | no |
| ADL | yes (as H.O) | own | tickets where adl_user_id = me | no | yes (raw role, only their own tickets) | no | tickets where adl_user_id = me | no |
| Admin section | yes | own | no | all except Draft | no | yes (raw role) | all except Draft | no |
| System Admin / acting mode | no | - | read | read | no | no | all except Draft | **yes (System Admin only)** |
| Anyone else | yes | own section | no | no | no | no | 403 | no |

Drafts are visible only to their creator. The page, file endpoint, form page, setup page, sidebar badge and check.php all use the same helper.

## Proposed tables (PROPOSAL ONLY: needs John's schema OK; file `migrations/V2_xxxx_admin_tickets.sql`, gated by `adt_ready()` like `ca_ready`, ceo_approvals.php:35-43)
- `admin_tickets`: id, ticket_no NULL (unique), ticket_type, requester_type, requester_id/name/email/department, requester_branch NULL, status, revision_by NULL (ADL/ADMIN), total_amount DECIMAL(12,2) NULL, contact_person, contact_number, drop_pin_url, pickup_location, tracking_no (all NULL), last_remarks NULL, adl_user_id NULL, adl_name/adl_at NULL, admin_by/admin_name/admin_at NULL, sent_at NULL, created_at, updated_at. Indexes: (status, updated_at), (adl_user_id, status), (requester_department, requester_branch, status).
- `admin_ticket_items`: id, ticket_id, sort_no, item_name, amount DECIMAL(12,2).
- `admin_ticket_files`: id, ticket_id, item_id, kind (ITEM_PHOTO/RECEIPT), path, original_name, mime, size, created_at; unique (item_id, kind).
- `admin_ticket_logs`, `admin_ticket_seq` (same shape as ceo_approval_logs and ceo_approval_seq).
- `adl_branch_assignments`: branch_code PK, adl_user_id, updated_by, updated_at; index (adl_user_id).

## Later (not now)
- Admin Supplies switching to `adl_branch_assignments`: Supplies stays as it is in v1 to avoid breaking a live flow.
- Telegram ADL buttons for tickets: telegram_adl.php is bound to office_supply_requests.
- P.O Request, Concerns, Accountability, Parking, Gate Pass, Pull Out, In Progress: John moved these to a later phase.
- Cleanup of stale Drafts: a manual delete is enough for v1.
- Dashboard and Download Report: needs data first.

## Acceptance criteria
1. Branch MM1-A (owned by ADL X) sends an Approval ticket with 3 items. Only ADL X sees it and gets the bell notification. ADL Y and Admin do not see it in their queues until ADL X approves.
2. Sending from a branch with no ADL assigned is refused with the "no ADL assigned" message.
3. ADL X sends the ticket for revision (remarks required). The branch resends it and it returns to **ADL X** (PENDING_ADL). ADL X approves → PENDING_ADMIN → Admin approves → APPROVED.
4. Admin sends a branch ticket for revision. The resend goes straight to PENDING_ADMIN. Admin Reject with empty remarks is refused; Reject with remarks → REJECTED, and every action is gone (final).
5. H.O Approval goes straight to Admin. Booking: Mark Booked without a Tracking # is refused; a revision and resend come back to Admin; after Booked the requester sees the Tracking # and gets a notification.
6. On APPROVED, both Download PDF and Download JPEG produce a file containing the Ticket #, dates, requester/branch, items, a total equal to the sum of the items, and the approver names. Any other user gets a 403 on the form page.
7. Branch A cannot open Branch B's ticket, its files or its form. A Draft is invisible to everyone except its creator.
8. System Admin and acting mode cannot decide. Only System Admin can open and save the ADL setup page, and moving a branch shows "Moved from".
9. A double click on Send, Approve or Book changes the ticket only once. An 11th item or a PNG/DOCX file is refused with a clear message, and no orphan file is left behind.
10. One `php -l` batch passes, and `tasks/admin-ticketing/check.php` covers the status machine, the resend routing, the ADL lookup and the permission helper, and drops its own fixture data.

## Impact / Heads-up
1. sidebar.php:2050-2060 + System Admin menu ("Telegram ADL Setup") → a new shared link plus a new setup link can break the collapsed/mobile view, the banner offset or role-hidden items (ADL and Branch have their own sidebar branches) → check ADL, Branch and Admin accounts, collapsed and mobile.
2. `adl_branch_assignments` reassignment → tickets already in PENDING_ADL keep the old `adl_user_id` → **the setup save also moves that branch's PENDING_ADL tickets to the new ADL** (logged); approved history stays as it is → check.
3. access.php:660-663 + :770 (new module key `ADMIN_TICKETS`, always on like CEO_APPROVALS) → Custom Access users could lose the module or its bell items → **permission change, needs John OK** → check with one Custom Access account.
4. helpers/live_notifications.php:281, :966+ → new source; an ADL-scoped query (adl_user_id = me) must not leak other ADLs' tickets → check the bell for two ADL accounts.
5. Uploads: up to 20 files per POST equals PHP's default `max_file_uploads` (20); `post_max_size` may be lower than 20 × the upload limit, and then the POST arrives empty → check php.ini locally and live; detect an empty POST with a large CONTENT_LENGTH and show "Upload too large".

## Suggestions (bug-preventing, optional)
- Snapshot the ADL and Admin approver names on the ticket so the form stays correct after a user is renamed or disabled.
- Pin the jsPDF version in the filename comment and load it only on `admin_ticket_form.php` (not globally).
- On the setup page, warn when an assigned ADL user is INACTIVE (otherwise their branches' tickets would get stuck).
- In the Admin Queue, show "Revised" plus the last remarks so a resent ticket is easy to re-check.

## UI preview (desktop)
```
+ Admin Tickets --------------------------------------------------------+
| [New Ticket] [My Tickets] [ADL Review 3] [Admin Queue 5]   (wrap)     |
| Type: (All) (Approval) (Booking)   Status: [Waiting for Admin v]      |
| Ticket    Type      From      Amount    Status              Updated   |
| ADT-0012  Approval  OFJ-MOA   1,250.00  Waiting for Admin   2h        |
| ADT-0011  Booking   MIS       -         Booked: LBC12345    1d        |
+ ADT-0012 Approval - OFJ-MOA (ADL: J. Cruz approved 12-07) ------------+
| # Item          Amount   Item photo  Receipt                          |
| 1 Packing tape  250.00   [thumb]     [PDF]                            |
| Total 1,250.00   [Send for Revision] [Reject] [Approve]               |
| Approved form:   [Download PDF] [Download JPEG] [Print]               |
```
Mobile: tabs wrap onto 2 lines; each ticket is a card (No + status chip / type + from / amount); items stack as cards; action buttons are full width at the bottom. ADL setup: one card per ADL with branch checkboxes that wrap.

## Better idea (UI)
1. **(Recommended)** On the ADL setup page, show each branch's pending ticket count next to its checkbox, so System Admin sees what moves before saving.
2. "Copy for NetSuite" button (item lines + total as text) next to the downloads.
3. Booking remembers the last Contact Person, Number and Pickup per user, so repeat bookings take one click.

## Open questions
1. Is the branch list from active branch accounts (`users.branch`) complete, or are there branches without an ORDESK account that still need an ADL?
2. Should System Admin be the only one who edits ADL assignments, or should an Admin section manager edit them too (default: System Admin only)?
3. When a branch moves to a new ADL, should its PENDING_ADL tickets move with it (default: yes, logged)?
