# SPEC (DRAFT): LGT Approvals - selectable parent departments

Status: DRAFT, waiting for John's "approve". No plan, no code.

## Goal
Parent departments (Finance, Manpower Planning, Online and Marketing, Retail, HR, new Inventory Management) can be picked in the LGT Requesting and Receiving pickers. A user can submit on behalf of another department (e.g. a Manpower Planning user submits for Inventory Management) and keeps access as the submitter. LGT only.

## Users
Submitter = anyone with CEO_APPROVALS MANAGE (requester_id). Receiver = users whose department equals a receiving code. LGT/CEO decides (unchanged).

## MVP (build now)
1. `ca_picker_groups()` helpers/ceo_approvals.php:216 - each group head becomes a real option (first option inside its optgroup), no duplicates:
   - HR (head = only section, shown once), Finance, Manpower Planning (today removed at :219 -> now kept), Online and Marketing, Retail (already its own section, shown once).
   - Group key STOCK MANAGEMENT replaced in the LGT picker only by `INVENTORY MANAGEMENT => [INVENTORY MANAGEMENT, STOCK MANAGEMENT]` (Stock Control stays the section, code untouched).
   - Head option text: "<Department> (whole department)". Validation (`ca_clean_input` :250-263) uses the same list. Same list feeds both pickers.
2. Submitter access: `ca_can_view` :158 and `ca_is_requester_section` :193 also pass when `(int)$row['requester_id'] === $a['user_id']` (view, cancel, revise, resubmit after Accounting return). `ca_list` :586 and `ca_counts` :623 scope becomes `(requester_department=? OR requester_id=?)`.
3. `ca_group_of` :104 - add ONE case: INVENTORY MANAGEMENT -> INVENTORY MANAGEMENT (today returns OTHER). STOCK MANAGEMENT still returns STOCK MANAGEMENT. Do NOT route it through `ca_picker_groups()`: `ca_actor` stores it in `requester_group` (:123, :307), and new Stock Control rows would get a different group than old rows, splitting the tab and the :589 filter.
4. Receiver side unchanged: `ca_can_act` :172, `ca_to_act` :612, `ca_counts` TO_ACT :628, sidebar link count sidebar.php:2058 stay department-exact. Parent receiver = users whose department is that parent code; section staff not auto-included.

Not touched: `ordesk_department_groups/sections` (helpers/access.php:104-128), `ordesk_parent_manager_covers` (:130), helpers/admin_tickets.php (adt_dept_groups), STOCK MANAGEMENT code, existing rows. `requester_department` stays the submitter's own session department (:307); the picked Requesting codes live in ceo_approval_involved (sort_no <= 1, :280-285).

## Behavior matrix
| Who | Requesting = section (e.g. Stock Control) | Requesting = parent (e.g. Inventory Management) |
|---|---|---|
| Submitter (requester_id), any dept | view + cancel/revise/resubmit always | same |
| Users of submitter's own dept (requester_department) | same as today (full requester rights) | same as today |
| Users whose dept = a picked Requesting code | today: read-only once APPROVED (involved rule :163-164) | same; Open question 1 |
| Receiver = section (e.g. Accounting) | exact dept acts; treasury when ACCOUNTING | same |
| Receiver = parent (e.g. Finance) | users with dept = FINANCE act (plain Mark done) | same |

John's example: a Manpower Planning user submits with Requesting = Inventory Management (IM/Stock Control needs it), Receiving = e.g. Accounting. The submitter keeps view + resubmit by requester_id; Accounting acts; IM users follow Open question 1. Same rule for any parent pair.
Treasury (Accounting -> Cash Management) only when receiver is exactly ACCOUNTING (`ca_acc_can` :461-466, `ca_lock_acc` :472).

## Data / schema impact
None: no schema change, no migration. Only new value = string `INVENTORY MANAGEMENT` (20 chars) in `ceo_approval_involved.department`, and in `requester_group` only when an IM user submits. Longer values (`CREATIVE MARKETING / ONLINE`, 27) already fit. Existing rows untouched.

## Later (not now)
- Auto-include section staff under a parent receiver: John said no.
- Global INVENTORY MANAGEMENT parent in access.php: would widen V2.967 manager coverage.
- Bells by requester_id (live_notifications): submitter already matches by dept today.
- Admin Tickets parent pickers: out of scope by decision.

## Acceptance criteria
1. Both pickers show Finance, Manpower Planning, Online and Marketing, Inventory Management heads as selectable; HR and Retail once each; Stock Control under Inventory Management; optgroup labels non-selectable.
2. A Manpower Planning user submits with involved_1[] = INVENTORY MANAGEMENT: passes validation, shows in that user's list/counts, can resubmit after an Accounting return.
3. A user whose users.department no longer equals requester_department still views + resubmits own request.
4. Receiver INVENTORY MANAGEMENT/FINANCE: only users with that exact dept see it in To act.
5. Existing LGT rows, Stock Control tab and Admin Tickets pickers render as before.

## Checks to add (tasks/lgt-treasury check, max 3)
1. MP submitter + involved_1 = INVENTORY MANAGEMENT: validates, listed + counted, resubmit allowed by requester_id.
2. Receiver FINANCE: in To act only for dept FINANCE; ACCOUNTING user does not see it; treasury not started.
3. Stock Control submitter: requester_group still STOCK MANAGEMENT (tab does not split).

## Impact / Heads-up
- Accounting Payments -> `ap_send_lgt` helpers/accounting_payments.php:470 uses `ca_picker_groups()`; ticket dept FINANCE/MANPOWER PLANNING now becomes the requester instead of the CASH MANAGEMENT fallback (:478) -> run tasks/accounting-payment-lgt/check.php.
- Users page -> users.php:607, :736 accept only `ordesk_department_groups()` values; INVENTORY MANAGEMENT, FINANCE, ONLINE AND MARKETING cannot be set today -> a parent receiver has NO user (row OPEN forever). Open question 3.
- Stock Control module -> an IM manager moved off STOCK MANAGEMENT loses every department = 'STOCK MANAGEMENT' check (jobs/transactions) -> note only.
- Bells/sidebar -> helpers/live_notifications.php:1007, :1038 match requester_department; sidebar.php:2058 count is receiver-only and the badge is the live unread count -> a later-moved submitter loses bells (Later).
- Queue tabs -> `requester_group` + `ca_section_key` :71-77 (STOCK MANAGEMENT -> OCAMPOS SM); tabs group by submitter's dept -> check ceo_approvals.php:712-767.
- Name clash -> `ca_can_view` also exists in helpers/accounting_cash_advances.php:40; do not edit that one.

## Suggestions (optional)
- Warn (not block) on submit when a receiving code has no active user.
- Detail view: "Submitted by <name> (<dept>) for <Requesting codes>" so on-behalf requests are clear.

## UI preview (desktop, both pickers)
```
Requesting department / section (required)   Receiving department / section (required)
[ Choose department or section   v ]          [ Choose department or section   v ]
  -- HR --                 HR
  -- Finance --            Finance (whole department) | Accounting | Cash Management | Billing ...
  -- Manpower Planning --  Manpower Planning (whole department) | MIS | Audit | Admin Section | PMMD
  -- Inventory Management -- Inventory Management (whole department) | Stock Control
  -- Online and Marketing -- / -- Retail --  (same pattern)
```
Mobile: same native selects/chips, no layout change.

## Better idea for UI
- (Recommended) "(whole department)" head option inside its optgroup: zero new UI.
- Hint under Requesting: "You can request on behalf of another department. You keep access as the submitter."
- Muted "no users yet" tag on codes with no active account.

## Open questions (recommended answer first)
1. Users whose dept = a picked Requesting code (e.g. IM when MP submits for IM): see it? Rec: read-only from submit (not only after APPROVED); resubmit stays submitter + submitter's dept. Needs a small EXISTS on involved sort_no <= 1 in list/count.
2. Queue tab for IM rows: Rec: one "Inventory Management" tab with sections "Inventory Management" + existing "Ocampos SM" (display only).
3. How does the IM manager get users.department = INVENTORY MANAGEMENT? Rec: separate approved change to users.php:327-328 local list adding INVENTORY MANAGEMENT only. FINANCE / ONLINE AND MARKETING there would trigger `ordesk_parent_manager_covers` (access.php:130) for MANAGERs and widen audit/jobs access app-wide (V2.967); INVENTORY MANAGEMENT is safe (not in the sections map).
4. Parent FINANCE as receiver: Rec: plain Mark done; pick Accounting for treasury.
5. Parent-dept manager acting for section receiver rows? Rec: no, exact match only (decision 2).

## John's answers (2026-12-09) — override the recommendations above
1. Only the submitter (requester_id) sees/owns the ticket. Users of a picked Requesting dept/section get NO access (picker value is a label only).
2. No separate IM queue tab: the ticket lives under the submitter only.
3. Inventory Management (I.M) = ONE department; Stock Control is its section. Live: set the I.M manager's users.department = INVENTORY MANAGEMENT (users.php local list, INVENTORY MANAGEMENT only). Must not break existing Stock Control jobs/transactions.
4. Not understood by John yet: Finance as receiver (explained in chat). Pending.
5. Only the submitter acts on a returned/for-revision ticket; Requesting-dept users never receive it.
4. (answered) RECEIVING picker stays sections only (no parent heads): payment goes only to Accounting then Cash Management, receivers must be specific. Parent heads become selectable in the REQUESTING picker only. This removes the "parent receiver has no user / stays OPEN" risk.
