# PLAN: LGT Approvals - selectable parent departments (Requesting picker only)

Source: tasks/lgt-treasury/SPEC-parent-departments.md, approved by John 2026-12-09. "John's answers" override the spec body.
Scope: LGT only. No schema change, no migration, no Admin Tickets, no STOCK MANAGEMENT code, no access.php change, no IM queue tab.

## Decisions (from John's answers + code read)
- Parent heads are selectable in the REQUESTING picker only. RECEIVING picker = sections only (today's list).
- So `ca_picker_groups()` helpers/ceo_approvals.php:216-221 stays AS IS (it is exactly the receiving list). A new sibling list feeds
  `involved_1` only. Result: `ap_send_lgt` helpers/accounting_payments.php:470/478 behaves exactly as today (this reverses the
  spec's old heads-up that Finance/MP tickets would change requester). accounting-payment-lgt/check.php = rerun only.
- Picked Requesting codes are labels only: users of that dept get NO access (John answer 1/5).
- Submitter (requester_id) always keeps view/cancel/revise/resubmit, even if moved to another department.
- `ca_group_of('INVENTORY MANAGEMENT')` returns `STOCK MANAGEMENT` (deviation from spec item 3): queue tabs come from
  `ordesk_department_groups()` keys (ceo_approvals.php:171, :221); a row with requester_group INVENTORY MANAGEMENT would get no
  tab (only OTHER is appended at :232) and vanish from the queue. Mapping to STOCK MANAGEMENT = "no IM tab", IM rows sit in the
  existing Stock tab as their own section key (ca_section_key :71-77 returns the dept for non-Stock-Management codes).

## CONFLICT to settle with John before T4 (do NOT resolve silently)
Packet says "ONLY the submitter (requester_id) sees/owns/resubmits". Spec matrix row 2 keeps today's full rights for users of the
submitter's own department (requester_department). MVP below ADDS requester_id (T3) and keeps dept colleagues (no regression).
Removing colleague access is T4, "needs John approval" (narrows permissions).

## Already done locally (include in ZIP, no rework)
- [x] D1 Partial-payment UI: ceo_approvals.php ~519 + assets/ceo_approvals.css (link ?v=2.1019 at ceo_approvals.php:328).
- [x] D2 Timestamp fix: helpers/ceo_approvals.php `ca_release_paid` (:535) + ceo_approval_form.php:111 + assert in tasks/lgt-treasury/check_a.php.

## Tasks

### T0 (Veronica) Requesting list helper - helpers/ceo_approvals.php after :221
Add `ca_requesting_groups()`: start from `ca_picker_groups()`; put heads first inside their group, no duplicates:
FINANCE => [FINANCE, ...], MANPOWER PLANNING => [MANPOWER PLANNING, ...] (re-add the head removed at :219),
ONLINE AND MARKETING => [ONLINE AND MARKETING, ...]; HR and RETAIL already contain their head (unchanged);
replace key STOCK MANAGEMENT with `INVENTORY MANAGEMENT => [INVENTORY MANAGEMENT, STOCK MANAGEMENT]` (keep position).
Update the docblock at :215 (it says "no MANPOWER PLANNING parent" -> receiving list only).
Check: php -l; check_p scenario 1 asserts the requesting list contains the 5 heads once each and `ca_picker_groups()` is unchanged.

### T1 (Veronica) Validation split - `ca_clean_input` helpers/ceo_approvals.php:250-263
`$valid1 = array_merge(...array_values(ca_requesting_groups()))` for `$inv1` (:257); keep `$valid` from `ca_picker_groups()` for `$inv2` (:261).
Same-dept check :262 unchanged. ap_send_lgt untouched.
Check: involved_1 = INVENTORY MANAGEMENT passes; involved_2 = FINANCE is rejected ("Choose a valid receiving...").

### T2 (Veronica) Requesting-dept users get no access - `ca_can_view` helpers/ceo_approvals.php:163-164
Fallback reads receivers only: `array_column(ca_receivers($row), 'department')`. No caller passes `$involvedDepts`
(ceo_approval_form.php:19, ceo_approvals.php:187), so safe. Update the summary line at :14.
Check: a user whose dept = the picked Requesting code (not submitter, not submitter's dept) gets 403 on an APPROVED row; a receiver dept still views.

### T3 (Veronica) Submitter access by requester_id - helpers/ceo_approvals.php
- `ca_can_view` :158-165: after the admin line, `if ((int)$row['requester_id'] === $a['user_id'] && $a['user_id'] > 0) return true;` (before the empty-dept return).
- `ca_is_requester_section` :193-195: also true when requester_id === user_id (still not CEO/admin). Feeds resubmit :379/:512, cancel :403, revise :415, ceo_approvals.php:382.
- `ca_list` :586 -> `(requester_department=? OR requester_id=?)` 'si'; drop the empty-dept early return :581 only if user_id>0 (keep for user_id 0).
- `ca_counts` :620-623 same OR scope. TO_ACT :628, `ca_to_act` :610-615, `ca_can_act` :172 stay department-exact.
- Do NOT touch `ca_can_view` in helpers/accounting_cash_advances.php:40 (name clash, different module).
Check: check_p scenario 2 (moved submitter still lists, counts, resubmits).

### T4 (Veronica) NEEDS JOHN APPROVAL - drop dept-colleague rights (only if John confirms the CONFLICT above)
Remove the requester_department clause from :162, :194, :586, :623. Breaks/changes: check_a.php MIS flows (:87-105 assume the MIS
submitter; any colleague-based assert must be re-read, never weakened), helpers/live_notifications.php:1007/:1038 bells (dept-based),
queue tabs ceo_approvals.php:218-233, `ca_dash_rows` :636. Skip entirely if not approved.

### T5 (Veronica) Group for IM submitters - `ca_group_of` helpers/ceo_approvals.php:104-109
Add first line: `if ($dept === 'INVENTORY MANAGEMENT') return 'STOCK MANAGEMENT';` (see Decisions). Stock Control users keep STOCK MANAGEMENT.
Check: check_p scenario 3 (IM-dept submitter row has requester_group STOCK MANAGEMENT and appears in the queue Stock tab).

### T6 (Karen) Requesting picker shows heads - ceo_approvals.php `cax_fields` :249-263, :280-284
`$opts` closure (:255-263) is shared by both pickers: make it take the group list as a parameter; involved_1 -> `ca_requesting_groups()`,
involved_2 -> `ca_picker_groups()` (:254 today). Head option text = `cax_title($d) . " (whole department)"` when `$d === $g` and the
group has more than one option (HR/Retail shown once, plain). Optgroup labels stay non-selectable. Hint text for involved_1 (:280)
"Add every section that is requesting this." -> "Add the departments or sections requesting this." (English, no layout change).
Check chip JS picks up the option text (chips show "Finance (whole department)"). Mobile: native select, no layout change.
Check: GET ceo_approvals.php?mode=new HTML has `value="FINANCE"` inside the requesting select only; receiving select has no FINANCE/MANPOWER PLANNING/ONLINE AND MARKETING/INVENTORY MANAGEMENT option.

### T7 (Veronica) NEEDS JOHN APPROVAL (account access) - users.php IM department
Add `INVENTORY MANAGEMENT` to the users.php local list only: after :327 `$departmentGroups = ordesk_department_groups();` append it
(e.g. own group "INVENTORY MANAGEMENT" => ["INVENTORY MANAGEMENT"]); :328 `$departments` then accepts it at :306, :607, :736.
Not FINANCE / ONLINE AND MARKETING (would trigger `ordesk_parent_manager_covers` access.php:130, V2.967 widening).
Before editing: Grep Stock Control pages for `department` === 'STOCK MANAGEMENT' checks (jobs/transactions) and list what the IM
manager loses when moved off STOCK MANAGEMENT -> report to John, do not change those pages. Also check users.php :298-302 warnings,
`DEPT_GROUPS` :1738, `FORCED_DEPT` :1739 (STOCK_CONTROL roles forced to STOCK MANAGEMENT: an IM manager must not hold a STOCK_CONTROL role), display map :1787.
Check: php -l; users.php add/edit form lists Inventory Management; saving it does not trip the "Choose a department" flash.

## Checkpoint after T0-T3, T5 (backend) and after T6 (UI)
php -l batch + check run below; then T4/T7 only if John approved.

## Impact / Heads-up
- Accounting Payments -> `ap_send_lgt` accounting_payments.php:470 uses `ca_picker_groups()` -> unchanged by design (T0 adds a sibling) -> rerun tasks/accounting-payment-lgt/check.php.
- `ca_group_of` :104 -> feeds `ca_actor` :123 and requester_group on insert :306 -> only INVENTORY MANAGEMENT changes -> check_p scenario 3.
- `ca_can_view` :158 -> ceo_approval_form.php:19, ceo_approvals.php:187, ca_dash_rows -> involved-requester read access removed (T2) -> check_p + check_a.
- `ca_is_requester_section` :193 -> resubmit/cancel/revise :379/:403/:415/:512 + ceo_approvals.php:382 buttons -> check_p scenario 2.
- `ca_list` :586 / `ca_counts` :623 -> My Requests list, status counts, Dashboard tab (ca_dash_rows :639) -> OR scope must keep the `group`/`section` filters :589-590 AND-ed -> check_p scenario 2.
- users.php :327, :607, :736 -> department save validation; only changes in T7 (approval) -> manual check on Users page.
- Bells live_notifications.php:1007/:1038 stay dept-based: a moved submitter loses bells (Later).

## Final checks (one batch)
New `tasks/lgt-treasury/check_p.php` (copy check_a.php harness: ok()/gap(), fixture DB dropped at end, ordesk_ro=1 style, no saved-option writes), 3 scenarios:
1. MP submitter, involved_1 = INVENTORY MANAGEMENT, involved_2 = ACCOUNTING: validates, stored, listed + counted for submitter; involved_2 = FINANCE rejected; requesting list heads present, receiving list unchanged.
2. Same row after submitter's users.department changes (and after Accounting return): submitter still views, sees it in list/counts, resubmit allowed; a user with dept INVENTORY MANAGEMENT (not submitter) gets 403 and no list row.
3. Stock Control submitter: requester_group STOCK MANAGEMENT; IM-dept submitter also STOCK MANAGEMENT and visible in the queue Stock tab.
Command: one `php -l` over helpers/ceo_approvals.php ceo_approvals.php ceo_approval_form.php (users.php if T7) tasks/lgt-treasury/check_p.php,
then php check_p.php + check_a.php + tasks/accounting-payment-lgt/check.php. Failure: fix, one rerun, report rest. Never weaken an assert.
UI gate (T6): read vault rules/ui-global-overrides.md first; render ceo_approvals.php?mode=new desktop + mobile via vault tools/ui-render, look, delete shots.

## Packaging
One ZIP on Desktop (no folder copy), built with .NET ZipFile (forward-slash paths). Contents: helpers/ceo_approvals.php, ceo_approvals.php,
ceo_approval_form.php, assets/ceo_approvals.css (?v=2.1019), users.php only if T7 approved; no check scripts unless asked; no SQL (none needed, never resend applied SQL).
Patch number: last vault entry is V2.1018 (patch-history.md:549-552); CSS already at ?v=2.1019 for D1 -> likely V2.1019, confirm in NEXT.md before naming.
Report opens with "NEW in this patch" vs already-live in the same files.

## Later
- Parent heads in Receiving picker: John said receivers must be specific sections.
- Relabel the receiving optgroup "Stock Management" -> "Inventory Management": cosmetic, not asked.
- ap_send_lgt using the requesting list (FINANCE/MP as requester): behavior change, not asked.
- Bells by requester_id: dept match covers today's submitters.
- Warn on receiving codes with no active user; "Submitted by X for Y" line on detail view: suggestions only.

## John decisions on plan (2026-12-09)
- T4 SKIPPED: colleagues of the submitter keep today access; only ADD access by requester_id (T3).
- T7 GO: add INVENTORY MANAGEMENT to users.php local list only; grep STOCK MANAGEMENT checks first.
