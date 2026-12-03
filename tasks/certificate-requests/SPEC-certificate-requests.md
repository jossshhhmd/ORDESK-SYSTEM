# SPEC: Certificate Requests (Branch -> Stock Control)

Status: DRAFT, waiting for John's explicit "approve". No plan, no code.
Date: 2026-12-03. Model: Barcode Requests (helpers/barcode_requests.php) + the same pouch ride + a much smaller feedback step.

## Summary
Branches file certificate requests in a Google Form/Sheet today. A certificate is printed by Stock Control for an item the branch sold to a customer. This spec moves that flow into ORDESK:
Branch files a request -> Stock Control prepares/prints -> it rides the branch's next request-linked pouch (no new ticket, same as Barcode) -> branch receives the pouch -> branch submits feedback with an attachment -> Stock Control sees aging (days since received with no feedback).

## Goal
- One place for certificate requests, with a status the branch can see (Sheet retired).
- Certificates travel in the existing pouch flow and are received in the existing Receive step.
- Stock Control sees which delivered certificates have no feedback yet, and for how many days.

## Users
- Branch (stockreq_is_branch(), own branch only): files, corrects, cancels (NEW only), receives the pouch, submits feedback.
- Stock Control (stockreq_is_stock()): prepares, returns for correction, marks Done Printing (READY), adds to pouch, watches aging.
- Admin: same as Stock Control, all branches (mirrors the barcode allowed list, stock_requests.php:416).
- Audit: not in barcode today -> Open question 6 (default: no access in v1).
All checks server-side on effective session role (vault effective-role-admin-access), not on hidden buttons.

## Where it lives
New tab `mode=certificate` inside Stock Requests, exactly like `mode=barcode`:
- Allowed modes: stock_requests.php:412 (branch), :413 (stock), :416 (admin).
- Title map :512, tab strip :554-555, mode block beside :563.
- Sidebar links beside sidebar.php:2350 and :2478.
- Permission = existing STOCK_REQUESTS module (same as bfi_can_view / bfi_can_submit, helpers/barcode_feedback.php:172-179). No new module, no new permission key.
Why: no new page or role menu; the same users already have access. Own page = Later.

## Status flow (mirrors barcode map, helpers/barcode_requests.php:120)
```
NEW -> PREPARING -> READY ("Done Printing") -> IN_POUCH ("Ready for Dispatch") -> IN_TRANSIT ("Released") -> RECEIVED
NEW/PREPARING -> NEEDS_CORRECTION -> (branch edits + resubmits) -> NEW
NEW -> CANCELLED (branch, NEW only)
IN_POUCH -> READY  (item removed from DRAFT pouch / draft pouch cancelled)  <- see Heads-up 3
```
Feedback state (derived, only when RECEIVED):
- AWAITING_FEEDBACK = received_at set, feedback_at NULL. Aging = DATEDIFF(today, received_at) days.
- FEEDBACK_SUBMITTED = feedback_at set.
Push back: barcode feedback has FOR_REVIEW / NEEDS_UPDATE / PARTIALLY_INSTALLED, a review table, an activation floor and receipt recovery (barcode_feedback.php:141-167, :235-242, :282-333). That is not justified for a printed certificate in v1. Stock Control only sees the feedback. Review step = Later.

## Fields (branch form)
| Field | Old Sheet column | Rule |
|---|---|---|
| Branch | Branch code (OBIC/OMOA/OGAL) | from session (ordesk_current_branch()), never typed |
| SI Number | SI#015206 | required, max 50 |
| Customer Name | customer name | required, max 190 |
| Customer City / Province | city/province | required, max 190 |
| Contact Number | contact no. | required, max 50 |
| Purchase Date | purchase date | required, valid date, not in the future |
| Certificate / Serial Codes | HOR5840, "HC056 HC057", GD124 | required, one or more; one TEXT field, one code per line, trimmed + uppercase, max 1000 |
| SI Photo (attachment) | Drive link | required (Open question 3); JPG/PNG/WEBP/PDF via ordesk_validate_uploaded_file like barcode_requests.php:163-173 |
| Note to Stock Control | - | optional, max 500 |
Request no. generated like barcode_generate_no (barcode_requests.php:134), prefix `CR-`.
Old "Timestamp" = created_at. Old "DONE PRINTING" = status READY.
Unknown columns (two YES/NO, a 5-digit number) are NOT built until John names them (Open questions 1-2).

## Attachment storage (customer data)
The request holds customer name, contact number and an SI photo. Barcode saves attachments under the web root (`uploads/barcode_requests/`, barcode_requests.php:174-182). Certificates must NOT copy that:
- Store request and feedback files outside the web root, served by a small download script with STOCK_REQUESTS + own-branch check, like barcode feedback photos (barcode_feedback_photo.php, vault modules/secure-storage.md).
- Bell, badge and log text show request no. + branch only, never customer name or contact.

## Feedback (branch, after RECEIVED)
- One submission: required attachment (JPG/PNG/WEBP/PDF, same limits as the request attachment) + optional remark.
- v1: submit once; resubmit = Later (Open question 4).
- Stock Control/Admin see it on the request detail. Feedback never blocks pouch Receive.

## Aging
- Stock Control list chip "No feedback" (RECEIVED and feedback_at IS NULL), oldest received first, column "Days without feedback".
- Highlight at >= 7 days (Open question 5).
- Bell (helpers/live_notifications.php, new block beside :602-642): Stock Control/Admin = NEW requests + "Certificate feedback overdue" (RECEIVED, no feedback, >= 7 days). Branch = NEEDS_CORRECTION + AWAITING_FEEDBACK.
- Sidebar badge (sidebar.php:376-383): Stock/Admin = NEW/PREPARING/READY; Branch = NEEDS_CORRECTION + AWAITING_FEEDBACK.

## MVP (build now)
1. Tables certificate_requests + certificate_request_logs via certificate_ensure_schema() (pattern: barcode_ensure_schema, barcode_requests.php:27-117).
2. New helpers/certificate_requests.php: create, edit/resubmit, cancel, start preparing, return for correction, mark ready, add to draft pouch, pouch sync, submit feedback. Copy the barcode function shapes; do not add a "type" flag to barcode functions.
3. Tab mode=certificate in stock_requests.php: form, list (status chips + "No feedback" + search), detail with history, feedback form.
4. Secure attachment download script (one file) for request + feedback files.
5. Pouch ride + receive hooks (table below).
6. Bell + sidebar badge.
7. tasks/certificate-requests/check.php: create -> ready -> pouch -> dispatch -> receive -> feedback -> aging count; also "receive works when certificate tables are missing"; drops its own fixture DB.

## Schema proposal (additive; needs John's schema approval)
```
certificate_requests: id, request_no UNIQUE, branch, si_no, customer_name, customer_city, contact_no,
  purchase_date DATE, certificate_codes TEXT, branch_note,
  attachment_path/name/type/size,
  status VARCHAR(30) DEFAULT 'NEW', stock_note, correction_reason, correction_requested_by/_name/_at,
  correction_count, resubmitted_at,
  requested_by, requested_by_email, requested_by_name, stock_action_by, stock_action_email, prepared_at,
  pouch_id, pouch_code, received_at, cancelled_at,
  feedback_note, feedback_attachment_path/name/type/size, feedback_at, feedback_by, feedback_by_name,
  created_at, updated_at; KEY (branch,status), KEY (status), KEY (pouch_id)
certificate_request_logs: same shape as barcode_request_logs (barcode_requests.php:71-84), FK -> certificate_requests
pouch_items: ADD certificate_request_id INT NULL + UNIQUE KEY uniq_pouch_certificate_request   <- SHARED TABLE, approval needed
```
Feedback lives in certificate_requests (one submission in v1); no feedback tables.
pouch_items values for a certificate: item_code = request no., category = 'Certificate', quantity = number of codes, unit_label = 'PCS', source_type = 'CERTIFICATE_REQUEST', is_pasabay = 0.
No change to any barcode_* table. InnoDB, utf8mb4_unicode_ci. Deliver as one clean .sql file (vault feedback-clean-migration-sql) + ensure_schema fallback; SQL goes live before PHP.

## Shared code that needs a hook (exact)
| File:line | Hook | Why |
|---|---|---|
| helpers/pouch_contents.php:79-86 | add `WHEN COALESCE(certificate_request_id,0)>0 THEN 'CERTIFICATE_REQUEST'` + add it to the NOT IN list | otherwise every page load rewrites certificate items to ADDITIONAL_ITEM |
| helpers/pouch_contents.php:90-95 | add `AND certificate_request_id IS NULL` (column-exists guarded) | otherwise certificates get is_pasabay=1 |
| helpers/stock_requests.php:960 | same CASE / NOT IN change | second copy of the same normalizer |
| helpers/pouch_contents.php:284-308, :338, :375-389 | join certificate_requests; label "Certificate Request"; requested qty; content_source | pouch contents / receipt display |
| helpers/pouch_contents.php:455 (via capturePouchContentsForDispatch, pouch_delivery.php:1608) | snapshot writes item_source='CERTIFICATE_REQUEST' + linked_request_no | dispatched pouch keeps the right label/ref |
| pouch_delivery.php:1615 | `if(function_exists('certificate_sync_pouch_status'))` ... 'IN_TRANSIT' | IN_POUCH -> IN_TRANSIT on dispatch |
| helpers/barcode_feedback.php:544 + :558 + :568 | add certificate tables to the bfi_begin list ONLY when the table exists; call certificate_sync_pouch_status(..., 'COMPLETED') behind function_exists in both new-receipt and duplicate-receipt paths | RECEIVED + received_at commit in the same receive transaction, without bfi_begin (:53-66) throwing when tables are missing |
| pouch_delivery.php:1459 + helpers/pouch_contents.php:258 (draft item delete / pouch delete) | revert linked certificate IN_POUCH -> READY, clear pouch_id | not leave a certificate stuck in IN_POUCH |
| pouch_delivery.php:4477, :4881 | source label "Certificate Request" | today falls through to "Additional Item" |
| helpers/live_notifications.php:602-642 | new certificate block | bell |
| sidebar.php:376-383, :2350, :2478 | badge + tab link | menu |

## Later (not now)
- Feedback review / Needs Update (barcode-style): only if Stock Control actually rejects feedback.
- Resubmit/replace feedback: one submission covers the job.
- Import old Google Sheet rows: one-time job, separate approval.
- Print template generated from request data: Stock Control prints outside ORDESK today.
- Dashboard / Download Report: not asked.
- Own page / Audit view: the tab is enough for v1.
- Per-code status (one code printed, another not): request-level status is enough.

## Acceptance criteria
1. Branch submits a request with all required fields + attachment; it shows as NEW in its list and in Stock Control's list; another branch cannot list, open or download it (server check).
2. Stock Control: NEW -> PREPARING -> READY; return for correction with a reason; branch edits and resubmits -> NEW; correction is blocked once linked to a pouch.
3. "Add to pouch" on READY puts the certificate in that branch's DRAFT request-linked pouch (same logic as barcode_prepare_draft_pouch, barcode_requests.php:329-347); status IN_POUCH; pouch contents show "Certificate Request" + request no.
4. Removing it from the draft pouch (or deleting the draft pouch) returns it to READY.
5. Dispatch -> IN_TRANSIT with no inventory change; branch Receive -> RECEIVED with received_at = receipt time, same transaction. Receive still works if certificate tables/helper are missing.
6. After RECEIVED, branch submits feedback with attachment; status Feedback Submitted; Stock Control can open the file.
7. "No feedback" chip lists RECEIVED without feedback, oldest first, correct day count; bell/badge counts match; no customer data in bell text.
8. Barcode Requests, Stock Requests and pouch flows behave exactly as before (existing task checks pass). All POSTs CSRF-checked; English-only UI; php -l clean; tasks/certificate-requests/check.php passes.

## Impact / Heads-up (area -> why -> how to check)
1. Pouch source_type normalizer (pouch_contents.php:79-86, stock_requests.php:960) -> silently converts CERTIFICATE_REQUEST to ADDITIONAL_ITEM -> after page load the certificate pouch_item keeps its source_type.
2. Branch Receive transaction (barcode_feedback.php:543-582) -> bfi_begin throws if a listed table is missing; a throw blocks ALL receives (V2.708 incident) -> receive stock-only, barcode-only, certificate-only and mixed pouches, plus once with certificate tables absent.
3. Leaving a draft pouch (pouch_delivery.php:1459, pouch_contents.php:258) -> certificate stuck IN_POUCH -> remove item / delete draft, confirm READY. Barcode handling here NOT verified.
4. Dispatch inventory (stockreq_inventory_dispatch_pouch, pouch_delivery.php:1606) -> must not deduct stock for certificates -> VERIFY it only reads stock_request links; inventory unchanged after dispatch.
5. Bell/sidebar counts (live_notifications.php:602-642, sidebar.php:376-390) -> extra queries on every page; wrong scope leaks other branches -> branch sees own only, Stock/Admin counts, acting-admin effective role.

## Suggestions (bug-preventing, optional)
- Keep certificate code separate from barcode code (no shared "type" flag); the barcode feedback path is fragile.
- Wrap every shared-file hook in function_exists / column_exists, so a skipped ZIP on live never blocks Receive (V2.698 lesson).
- Warn (not block) on duplicate SI number or certificate code for the same branch to catch double filing.
- Later: move barcode attachments outside the web root too (same customer-data risk class), separate approval.

## UI preview
Desktop (Stock Control, tab Certificate Requests):
```
Stock Requests  [Branch Requests][Barcode Requests][Certificate Requests][...]   (tabs wrap)
Status: [All][New][Preparing][Done Printing][In Pouch][Released][Received][No feedback (4)]
Search [SI no. / customer / code ______] [Search]
+---------+--------+-----------+------------+-----------+---------------+---------------+
| Req no. | Branch | SI no.    | Customer   | Codes     | Status        | No feedback   |
| CR-0012 | OBIC   | SI#015206 | Juan D.    | HOR5840   | Received      | 9 days (red)  |
| CR-0015 | OMOA   | SI#015311 | Maria S.   | HC056 +1  | Done Printing | -             |
+---------+--------+-----------+------------+-----------+---------------+---------------+
```
Mobile: same rows as stacked cards (Req no. + status pill, customer, codes, "9 days without feedback").
Branch detail after Received:
```
CR-0012  Received 25 Nov 2026 via Pouch P-0441
Feedback  [Attach photo *] [Remark ______]  [Submit Feedback]
```

## Better idea for UI
1. (Recommended) Aging as a "No feedback" chip + day column in the same list; no separate aging page.
2. Bulk "Add all Done Printing to pouch" per branch for Stock Control.
3. Show the certificate request no. on the pouch receipt line so the branch knows which customer it is for at Receive.

## Open questions (each with a recommended default)
1. The two YES/NO columns in the old Sheet: what are they? Default: leave out of v1 until named.
2. The 5-digit number: employee/agent ID? Default: leave out until named (or optional "Sales Agent ID" text).
3. Is the SI photo required on the request? Default: required (replaces the Drive link).
4. Feedback proof = what (customer holding certificate / signed acknowledgement)? One submit or editable? Default: one required photo + remark, submit once.
5. Overdue threshold for highlight and bell? Default: 7 days.
6. Should Audit see Certificate Requests? Default: no in v1.
7. One request = one SI/customer with several codes? Default: yes.
8. Approve schema: 2 new tables + additive pouch_items.certificate_request_id + outside-web-root file storage? Default: yes, one clean .sql file.

## John's sheet walkthrough (2026-12-03, supersedes defaults for Q1-Q3)
Old Google Sheet columns, left to right:
- Status dropdown (e.g. DONE PRINTING) = Stock Control side.
- Timestamp + Branch account code (OBIC/OMOA/OGAL) = AUTO from system (requested at, requested by branch). Not typed.
- SI number = number of the certificate. Typed by branch.
- Client name = name to be printed on the certificate.
- Client address (city/area).
- Client mobile number.
- Date column (e.g. 10/31/2026) = John did not name it; read as client purchase date. CONFIRM.
- Purchased item code(s) (e.g. HOR5840, HC056 HC057, 2 codes in one cell).
- 2 YES/NO columns = John does not know -> LEFT OUT of v1 (Q1 closed).
- 5-digit number (18173) = not circled by John -> LEFT OUT (Q2 closed).
- Last column = attachment (Drive link) = proof that branch received the certificate. CONFIRM: is this also the SI photo at request time, or only the receipt proof?
Still open: Q4 proof type, Q5 overdue days, Q6 Audit, Q7 one request = many codes (sheet shows 2 codes in one cell = yes), Q8 schema OK.

## John answers round 2 (2026-12-03)
- Date column = client's PURCHASE date (typed, required).
- Request step: SI NUMBER only (no SI photo). Attachment (photo) is only the feedback after the branch receives the certificate. (Q3 -> no SI photo.)
- Q5 overdue = 7 days: YES. Q6 Audit: NO access. Q8 schema (2 tables + pouch_items.certificate_request_id + files outside web root, one clean .sql): YES.
- Q7 (one request = how many codes) not understood by John; explained with sheet example (SI002077 = 5 rows, 5 codes). Pending his pick.
- Q7 DECIDED (John 2026-12-03): B = ONE request holds MANY item codes (one list per request; one status, one aging, one feedback photo for the whole request). HC056 HC057 style = just 2 codes in the list. All open Qs now closed; only explicit "approve" missing.
- JOHN APPROVED this SPEC 2026-12-03 (incl. schema). Homer (opus) writing PLAN-certificate-requests.md.
