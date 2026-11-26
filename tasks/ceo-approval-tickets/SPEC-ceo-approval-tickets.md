# SPEC: CEO Approval Tickets (LGT Approval Form in ORDESK)

Status: DRAFT (Vision, 2026-11-26). Needs John "approve" + schema OK before Homer plans. No code yet.

## Goal
Replace the Google Form "LGT Approval Form" + LGT's Excel sheet with one ORDESK module:
any logged-in user sends an approval request to the CEO (LGT, role CEO, dept EXECUTIVE);
LGT approves / declines / returns with "LGT's Comment"; on approve the involved
departments/sections get a notification and a "To act" item. CEO is NOT a new role:
the existing CEO account (helpers/access.php:184 `ordesk_is_ceo()`) gets its first real module.

## Users
- Requester: any logged-in non-CEO user (staff, manager, TC, stock, billing, HR, branch...).
- LGT (CEO): reads all, decides.
- Involved section: members of a section picked as Involved Department #1/#2; act after approval.
- System Admin: reads all (support), never decides.

## Assumptions (correct me)
1. "Department" in the form = the account's stored department value (a section such as MIS, BILLING, ADMIN OFFICE). Parent group (MANPOWER PLANNING, FINANCE...) is derived, not typed.
2. Approval Number = `CEO-YYYY-NNNN`, resets every year (same as `ap_next_no`, helpers/accounting_payments.php:118). John said "global running"; per-year matches ACC-YYYY and is still unique.
3. "My Requests" = requests from my own section (same rule as Accounting `ap_can_view`, accounting_payments.php:67-71), not only my own.
4. Involved sections see a request only after it is APPROVED.
5. Decide uses the RAW role (`ordesk_raw_role()`, like `ap_actor` accounting_payments.php:41/54), so Admin Access acting as CEO can view but never approve.

## MVP (build now)
1. Page `ceo_approvals.php` with tabs (mode=):
   - `new` New Request (all non-CEO users)
   - `my` My Requests (my section)
   - `involved` To Act (approved requests that involve my section)
   - `queue` CEO Queue (CEO + System Admin read; CEO default tab), grouped Department group > Section
   - `view&id=` detail + log + actions
2. Request form: Name (read-only, session), Requesting Department (read-only, account dept), Involved Department #1 (required) and #2 (optional, must differ from #1; own section allowed), Request Description/Justification (required, 10-5000 chars), Priority (required: High / Medium / Low), Date Needed (optional, not in the past), Attachment (optional, 1 file, max 10 MB, PDF / JPG / PNG / DOCX / XLSX via `ordesk_validate_uploaded_file`, helpers/upload.php:133).
3. CEO actions on PENDING: Approve, Decline, Return. Comment = "LGT's Comment" (required for Decline/Return, optional for Approve).
4. Requester actions: Cancel while PENDING/RETURNED; Resubmit after RETURNED (edit description/priority/date/involved, replace attachment) -> PENDING.
5. Involved section: "Mark Done" with optional note (one row per involved section). When all involved rows are Done, request shows "Completed" chip (status stays APPROVED).
6. Notifications in the bell (helpers/live_notifications.php, computed pattern like Accounting at :840-859): CEO = new/resubmitted PENDING; requester section = APPROVED/DECLINED/RETURNED (7 days); involved sections = APPROVED with OPEN involved row.
7. Sidebar: one shared "CEO Approvals" dropdown for every role, rendered after the role branches like the Accounting block (sidebar.php:2864-2893). Badge: CEO = pending count; others = open "To act" count for my section.
8. CEO dashboard: Approvals tile (dashboard.php:834) shows the real pending count + link; replace placeholder texts at dashboard.php:848, 849, 1569.
9. Audit log row for every action (submit, approve, decline, return, resubmit, cancel, mark done).

## Later (not now)
- Excel/PDF export of the CEO sheet: core flow first; the table already mirrors the sheet.
- More than 2 involved sections: the child table supports it, UI keeps 2 like the Google Form.
- CEO dashboard charts (Monthly/Quarterly/Yearly standard): needs data first.
- Telegram/email to LGT: bell is enough for v1.
- Delegate/secretary who files for LGT, multi-level approval (manager before CEO): no request for it.
- Import of the old Google Form / Excel rows: one-off, ask if needed.
- Multiple attachments: form asks for 1.

## Status list
| Code | Label | Who sets | Next |
|---|---|---|---|
| PENDING | Pending | requester submit/resubmit | APPROVED, DECLINED, RETURNED, CANCELLED |
| RETURNED | Returned | CEO (comment required) | PENDING (resubmit), CANCELLED |
| APPROVED | Approved | CEO | final (involved rows OPEN -> DONE) |
| DECLINED | Declined | CEO (comment required) | final |
| CANCELLED | Cancelled | requester | final |
Involved row: OPEN -> DONE. Every transition uses a guarded `UPDATE ... WHERE id=? AND status=?` (affected rows = 1) so double clicks cannot decide twice.

## Permission matrix
| Who | New | My Requests | To Act | CEO Queue | Decide | Mark Done | File download |
|---|---|---|---|---|---|---|---|
| CEO (raw role) | no | no | no | all | yes | no | all |
| Admin Access acting as CEO | no | no | no | all (read) | no | no | all |
| System Admin | no | no | no | all (read) | no | no | all |
| Requester section member | yes | own section | - | no | no | - | own section |
| Involved section member | yes | own section | approved, involving my section | no | no | yes (own section row) | those requests |
| Anyone else | yes | own section | - | no | no | no | 403 |
All checks live in one helper (`ca_can_view`, `ca_can_decide`, `ca_can_act`) used by the page, the file endpoint and check.php (same split as accounting_payments.php:2-3). CSRF on every POST (existing ORDESK CSRF helper + form token like `ap_form_token`, accounting_payments.php:421-444).

## Schema sketch (tables only; migration SQL file, needs John approval)
`migrations/V2_9xx_ceo_approval_tickets.sql` (Accounting used a migration file, migrations/V2_949_accounting_payment_tickets.sql):
- `ceo_approvals`: id, approval_no (unique), requester_id, requester_name, requester_department (section snapshot), requester_group (parent snapshot), description, priority, date_needed NULL, status, ceo_comment NULL, decided_by NULL, decided_at NULL, file_path/file_name/file_mime/file_size NULL (single file, no files table), created_at, updated_at; indexes (status, updated_at), (requester_department, status).
- `ceo_approval_involved`: id, approval_id, department, sort_no (1/2), status OPEN/DONE, done_by NULL, done_note NULL, done_at NULL; unique (approval_id, department); index (department, status).
- `ceo_approval_logs`: id, approval_id, actor_id, action, details, old_status, new_status, created_at.
- `ceo_approval_seq`: year PK, last_no (same upsert lock as `ap_next_no`).

## Department > Section grouping (recommendation)
Use the users.php list (users.php:325-334 `$departmentGroups`): group headers ADMIN, EXECUTIVE, HR, FINANCE, MANPOWER PLANNING, STOCK MANAGEMENT, ONLINE AND MARKETING, RETAIL; section = stored department. Move that array into one helper `ordesk_department_groups()` in helpers/access.php so users.php, the involved dropdown and the CEO grouping share it (rules: no duplicate helpers). Keep it in step with `ordesk_department_sections()` (access.php:104). Unknown/legacy departments fall under an "OTHER" group so no row disappears. Retail branch users: section = RETAIL, show branch code in the Requestor column.

## Files
New: `ceo_approvals.php`, `ceo_approval_file.php` (same checks as accounting_payment_file.php:9-34, own folder `private_storage/ceo_approvals`), `helpers/ceo_approvals.php` (prefix `ca_`), `assets/ceo_approvals.css` (or reuse assets/accounting_payments.css classes if enough), `migrations/V2_9xx_ceo_approval_tickets.sql`, `tasks/ceo-approval-tickets/check.php`.
Edit: `helpers/access.php` (catalog :325-359 new key `CEO_APPROVALS` always_on; access level rule before the admin/custom rows like :608-612; legacy :496-497 so CEO is not blocked), `sidebar.php` (shared block after :2893 + badge; CEO branch :2118), `helpers/live_notifications.php` (:174 module list, :254 revision map, new block after :859), `assets/ordesk-live-notifications.js` (module label/filter if it lists modules), `helpers/admin_user_control.php:303` (+ every role's menu list), `dashboard.php` (:834, :848-849, :1569), `users.php:325` (read groups from helper), `helpers/accounting_payments.php:154-188` (reuse `ap_store_files`: add optional allowed-extensions arg, default unchanged).

## Acceptance criteria
1. Any non-CEO user submits; gets `CEO-2026-0001`-style number; Name and Requesting Department cannot be edited (server ignores posted values).
2. Required fields validated server-side with English messages; file >10 MB or wrong type rejected and nothing is saved.
3. CEO Queue lists all requests grouped Department group > Section, columns: Approval Number, Timestamp, Name of Requestor, Requesting Department, Request Description/Justification, Attachment, Approval Status, LGT's Comment, plus Priority, Date Needed, Involved; filters Status (default Pending), Group, Section, Priority, date range, search; empty/loading/error states.
4. Only raw-role CEO can approve/decline/return; a second decision on the same request fails safely.
5. After Approve, each involved section sees it under To Act with a badge and bell item; Mark Done clears it for that section only.
6. Other users get 403 on the detail page and on the file endpoint (IDOR checked by request, not file id).
7. Existing Accounting uploads still only accept PDF/JPG/PNG.
8. All UI text English; works on mobile (table becomes cards) and with sidebar collapsed.

## Check scenarios (check.php, 3 only)
1. MIS staff submits with a PDF, involved ADMIN OFFICE + BILLING -> number issued, CEO bell item, Billing user cannot open it or its file while PENDING.
2. CEO approves with comment -> requester bell "Approved"; Billing + Admin Office see To Act; Billing marks Done, Admin Office row stays OPEN.
3. AUDIT user opens the request id and file id -> forbidden; Admin acting as CEO POSTs approve -> rejected; POST without CSRF -> rejected.

## Impact / Heads-up
- Sidebar (every role branch + CEO branch) -> new shared block must render once per role, and not twice for Custom Access users (catalog loop, see comment sidebar.php:2864) -> check CEO, branch, staff, custom-access, collapsed and mobile.
- helpers/access.php module rules -> CEO currently returns false for all modules at :497 and custom rows can hide modules -> rule must run early like :608-612; check CEO, System Admin, custom-access staff.
- live_notifications + JS -> new module key must be in the normalize list (:174) and revision map (:254) or the bell never refreshes; Jobs badge was overwritten by the JS once (V2.968) -> check bell count vs sidebar badge.
- ap_store_files reuse -> changing it can loosen Accounting file types -> default arg must keep pdf/jpg/png; check one Accounting upload.
- users.php department list move -> user create/edit dropdowns use `departmentOptionsHtml` (:336) -> check create + edit user still selects the saved department.
- admin_user_control.php:303 menu preview -> CEO and other roles must list "CEO Approvals" or the preview lies.

## Suggestions (optional, bug-preventing)
- Snapshot requester section/group on the row so moving a user to another department does not move old requests.
- Show "Return" comment as a banner on the requester's edit form so they see what to fix.
- check.php drops its own fixture data (no storage footprint rule).

## UI preview
Desktop (CEO Queue):
```
CEO Approvals                          [Pending 7] [All]
Status[Pending v] Group[All v] Section[All v] Priority[All v] [Search...]
+------------------------------------------------------------------------+
| MANPOWER PLANNING                                                  (4) |
|  MIS (2)                                                               |
|  CEO-2026-0003 | Nov 26 09:12 | J. Cruz | MIS | Buy 2 UPS for... | PDF |
|                | High | Needed Dec 01 | Involved: ADMIN OFFICE, BILLING |
|                | [Pending]  LGT's Comment: -            [Open]          |
|  AUDIT (2) ...                                                         |
| FINANCE                                                            (3) |
+------------------------------------------------------------------------+
```
Mobile (cards):
```
[Pending v] [Filters]
MANPOWER PLANNING > MIS
+--------------------------+
| CEO-2026-0003   [High]   |
| J. Cruz - Nov 26         |
| Buy 2 UPS for server...  |
| Pending   PDF  [Open]    |
+--------------------------+
```

## Better idea (UI)
1. (Recommended) Detail page with Approve / Decline / Return buttons and comment box inline under the request, so LGT decides in one screen without a modal.
2. "Group by" toggle on the CEO Queue (Department / Priority / None) for quick triage of High items.
3. Show the requester the involved sections' Done/Open state on My Requests so they know who is still acting.

## Open questions (John only)
1. Schema OK? 4 new tables via one migration SQL file (sketch above).
2. Who sees "My Requests": only the person who filed, or the whole section (default: whole section, like Accounting)? Some CEO requests may be confidential.
3. Return with comment in v1 (default yes, with resubmit), or only Approve/Decline?
4. Involved sections: keep max 2, and do they need a "Mark Done" step (default yes) or is notify-only enough?
5. Can branch (RETAIL) users and Stock Control Viewer submit too, or offices only?
6. Priority values: High / Medium / Low, or the exact options from the Google Form?
7. The Excel had a second column set "requested by other dept": does LGT herself also file requests to departments (reverse direction)? Default: not in v1.
8. Approval Number: `CEO-2026-0001` resetting yearly (default) or never resetting?
