# PLAN: Certificate Requests (Branch -> Stock Control)

Source: SPEC-certificate-requests.md (APPROVED by John 2026-12-03, incl. schema). The "John's sheet walkthrough" + "John answers round 2" sections override the earlier SPEC body.
Author: Homer (plan). Date: 2026-12-03. No code yet.

## Final decisions baked in
- Branch form: SI Number, Client Name, Client Address (city/area), Client Mobile, Purchase Date (required, not future), Item Codes (one TEXT list, one code per line, trimmed + uppercase, max 1000). Optional "Note to Stock Control" (max 500).
- NO SI photo at request. NO YES/NO columns. NO 5-digit number. Timestamp = created_at, branch = ordesk_current_branch() (session, never typed).
- ONE request = MANY codes, stored as one TEXT column `item_codes` (no child table: one status / aging / feedback per request, so a child table buys nothing). Pouch quantity = number of codes.
- Flow = Barcode: NEW -> PREPARING -> READY (Done Printing) -> IN_POUCH -> IN_TRANSIT (Released) -> RECEIVED; NEW/PREPARING -> NEEDS_CORRECTION -> resubmit -> NEW; NEW -> CANCELLED (branch). IN_POUCH -> READY when its draft pouch is deleted.
- Feedback (branch, after RECEIVED): exactly 1 photo (JPG/PNG/WEBP) + optional remark, submit once. No review step.
- Aging = DATEDIFF(today, received_at) while feedback_at IS NULL. Overdue = 7 days, ONE constant `CERTIFICATE_FEEDBACK_OVERDUE_DAYS = 7` in the helper.
- Access: Branch (own branch only), Stock Control, Admin. Audit = NO access. Tab `mode=certificate` in Stock Requests, module STOCK_REQUESTS (no new permission key).
- Files: feedback photo stored OUTSIDE web root (same root pattern as helpers/barcode_feedback.php:395, subdir `certificate_feedback`), served only by a guarded download script.
- Bell/badge/log text: request no. + branch only, never customer name/mobile.

## Schema (APPROVED by John 2026-12-03 - not "needs approval")
`migrations/V2_1010_certificate_requests.sql` (confirm the number is still free at build: latest shipped V2.1009, untracked task folders may claim numbers). One clean file, no information_schema / verification queries, InnoDB utf8mb4_unicode_ci:
```
certificate_requests: id PK, request_no VARCHAR(30) UNIQUE, branch VARCHAR(20), si_no VARCHAR(50), client_name VARCHAR(190),
  client_address VARCHAR(190), client_mobile VARCHAR(50), purchase_date DATE, item_codes TEXT, branch_note VARCHAR(500) NULL,
  status VARCHAR(30) DEFAULT 'NEW', stock_note, correction_reason, correction_requested_by/_name/_at, correction_count INT DEFAULT 0, resubmitted_at,
  requested_by INT, requested_by_email, requested_by_name, stock_action_by, stock_action_email, prepared_at,
  pouch_id INT NULL, pouch_code, received_at DATETIME NULL, cancelled_at,
  feedback_note VARCHAR(500) NULL, feedback_file_stored/name/mime VARCHAR, feedback_file_bytes INT, feedback_at DATETIME NULL, feedback_by INT, feedback_by_name,
  created_at, updated_at; KEY(branch,status), KEY(status), KEY(pouch_id)
certificate_request_logs: same shape as barcode_request_logs (helpers/barcode_requests.php:71-84), FK request_id -> certificate_requests(id)
pouch_items: ADD certificate_request_id INT NULL + UNIQUE KEY uniq_pouch_certificate_request (certificate_request_id)
```
Fallback `certificate_ensure_schema()` creates the same (ENGINE=InnoDB is mandatory: bfi_begin, helpers/barcode_feedback.php:62, throws on non-InnoDB). SQL goes live before PHP.

## Tasks (in order)

### T1 Migration + helper core - veronica
- New `migrations/V2_1010_certificate_requests.sql` (above).
- New `helpers/certificate_requests.php`, copy barcode function shapes from helpers/barcode_requests.php (no shared "type" flag on barcode code):
  - `certificate_table_exists/column_exists` (or reuse barcode_table_exists :13 / barcode_column_exists :20 - prefer reuse, require barcode_requests.php), `certificate_ensure_schema` (pattern :27-117), `certificate_status_label/class` (:119-125, labels "New", "Preparing", "Done Printing", "Ready for Dispatch", "Released", "Received", "Needs Correction", "Cancelled"), `certificate_generate_no` (:134, prefix `CR-`), `certificate_log` (:144), `certificate_get` (:151), `certificate_logs` (:156).
  - `certificate_ready($conn)`: true only when both tables exist; every public entry point returns/shows "Certificate Requests need administrator setup." when false (no throw on page load).
  - `certificate_validate_fields(...)`: required fields, max lengths, valid date not in future, >=1 code after split.
  - `certificate_create`, `certificate_resubmit` (NEEDS_CORRECTION -> NEW, own branch, blocked when pouch-linked), `certificate_cancel` (NEW only, own branch), `certificate_start_preparing`, `certificate_return_for_correction` (NEW/PREPARING, reason required), `certificate_mark_ready` (PREPARING -> READY). Each in a transaction with FOR UPDATE + log.
- Check: `php -l` both files; import SQL on local DB once; ensure_schema on empty DB creates InnoDB tables.

### T2 Pouch ride (add to draft pouch + dispatch) - veronica
- `certificate_prepare_draft_pouch($conn,$id)` in the helper: copy helpers/barcode_requests.php:329-347 (READY/IN_POUCH only, same DRAFT request_linked pouch lookup/creation, pouch_items row: item_code=request_no, category='Certificate Request '.request_no, quantity=count(codes), unit_label='PCS', is_pasabay=0, source_type='CERTIFICATE_REQUEST', certificate_request_id=id) -> status IN_POUCH + log.
- `certificate_sync_pouch_status($conn,$pouchId,$to,$details)`: copy shape of :351-383 without bfi feedback parts. Select certificates by the LIVE link: `JOIN pouch_items pi ON pi.certificate_request_id=cr.id AND pi.pouch_id=?`. IN_TRANSIT from IN_POUCH; RECEIVED (accept 'COMPLETED') from IN_TRANSIT only, received_at = the unique BRANCH pouch_receipts.received_at (same query as :359). Returns 0 when !certificate_ready.
- `certificate_revert_draft_pouch($conn,$pouchId)`: `UPDATE certificate_requests SET status='READY',pouch_id=NULL,pouch_code=NULL WHERE pouch_id=? AND status='IN_POUCH'` + log per row.
- Hooks:
  - helpers/stock_requests.php:657-671 (stockreq_inventory_dispatch_pouch): after the barcode loop, guarded `stockreq_table_exists($conn,'certificate_requests')`, lock `SELECT id,branch,status FROM certificate_requests WHERE pouch_id=? FOR UPDATE`, same branch/target/IN_POUCH checks, NO inventory movement; change :671 to `if(!$rows&&!$barcodeRows&&!$certRows)` and its message to "...Stock Request, Barcode Request or Certificate Request." Without this a certificate-only pouch cannot dispatch.
  - pouch_delivery.php:1615: next line `if(function_exists('certificate_sync_pouch_status')) certificate_sync_pouch_status($conn,$pouch_id,'IN_TRANSIT','Certificate Request dispatched to '.$target_branch...)`; add `require_once __DIR__.'/helpers/certificate_requests.php';` beside :27.
  - pouch_delivery.php:1426-1461 (delete_pouch): inside the transaction, before the DELETE at :1459, `if(function_exists('certificate_revert_draft_pouch')) certificate_revert_draft_pouch($conn,$pouch_id);`.
  - Draft item removal: FIRST locate the draft pouch save handler behind the "Remove" buttons (pouch_delivery.php:4324/4941/5579 -> clearOrRemoveItemRow :5587 is client-side only; find the POST that rewrites pouch_items). If it deletes non-stock rows, add the same revert for the removed certificate rows; if it only touches ADDITIONAL rows, note "not reachable" in the report. Do NOT hook helpers/pouch_contents.php:258 (it only deletes STOCK_REQUEST rows).
- Check: php -l; check.php scenario B.

### T3 Source-type normalizers + pouch contents labels - veronica
- helpers/pouch_contents.php:79-86: add `WHEN COALESCE(certificate_request_id,0)>0 THEN 'CERTIFICATE_REQUEST'` first in CASE + add to the NOT IN list, guarded by `pouch_contents_column_exists($conn,'pouch_items','certificate_request_id')` (two SQL variants; column missing = current SQL unchanged).
- helpers/pouch_contents.php:89-95: add `AND certificate_request_id IS NULL` (same guard).
- helpers/stock_requests.php:959-960: same CASE / NOT IN change, same guard (stockreq_column_exists).
- helpers/pouch_contents.php:266-308 (pouch_contents_live): guarded LEFT JOIN certificate_requests cr ON cr.id=pi.certificate_request_id; source 'CERTIFICATE_REQUEST' -> content_source 'CERTIFICATE_REQUEST', display name "Certificate Request ".request_no, requested = qty PCS.
- :338 (snapshot content_source map), :375-392 (search/references names), :429 (rank: certificate after barcode), :440-455 capturePouchContentsForDispatch (item_source='CERTIFICATE_REQUEST', linked_request_no).
- pouch_delivery.php:4477, :4881, :5123: label "Certificate Request" for content_source CERTIFICATE_REQUEST (today falls to "Additional Item").
- Check: php -l; after any page load a certificate pouch_item keeps source_type CERTIFICATE_REQUEST and is_pasabay=0 (check.php B).

### T4 Branch Receive hook - veronica (HIGH RISK, do early after T2)
- helpers/barcode_feedback.php:544: `if(function_exists('certificate_ready') && certificate_ready($conn)) array_push($tables,'certificate_requests','certificate_request_logs');` before bfi_begin :545.
- :558 (duplicate-receipt path) and :568 (new-receipt path): add `if(function_exists('certificate_sync_pouch_status')) certificate_sync_pouch_status($conn,$pouchId,'COMPLETED',...)` right after the barcode call. Same transaction, so RECEIVED + received_at commit with the receipt.
- No other change in barcode_feedback.php. Feedback never blocks Receive.
- Check: check.php C (tables absent -> receive still works) + B (certificate-only + mixed pouch receive).

### Checkpoint 1 (after T1-T4): php -l batch on touched files; check.php scenarios B + C pass. STOP if receive fails.

### T5 Feedback + secure download - veronica
- Helper: `certificate_storage_dir()` using the same private root as helpers/barcode_feedback.php:395 (reuse that function if it accepts a subdir; otherwise one line of the same formula with `/certificate_feedback`), mkdir 0750 + deny file. `certificate_submit_feedback($conn,$id,$file,$remark)`: own branch, status RECEIVED, feedback_at IS NULL (else "Feedback was already submitted."), exactly 1 file via ordesk_validate_uploaded_file (helpers/upload.php:138), JPG/PNG/WEBP only, random stored name, write file, then UPDATE ... WHERE feedback_at IS NULL (rowcount 1 else delete file) + log.
- New `certificate_feedback_file.php` (copy barcode_feedback_photo.php shape): require login + STOCK_REQUESTS module access; Branch = own branch only, Stock/Admin = all, Audit/others = 404; basename-only path, `X-Content-Type-Options: nosniff`, `Content-Disposition: inline`, Cache-Control private no-store.
- Check: php -l; check.php A (submit once, second submit refused; other branch gets 404).

### T6 Stock Requests tab UI - karen (frontend-ui-engineering + impeccable)
- stock_requests.php (797 lines):
  - :16-17 add `require_once __DIR__.'/helpers/certificate_requests.php';`
  - :23 add 'certificate' to the oversize-POST mode list (else a big photo shows as a CSRF failure, not the 413 message).
  - POST handlers beside the barcode ones (:212-:399 area): `certificate_*` actions (create, resubmit, cancel, start, return, ready, add_to_pouch, feedback); server-side role checks (branch actions = stockreq_is_branch() + own branch; stock actions = stockreq_is_stock()||admin); redirect pattern like :399 with `mode=certificate&certificate_id=`.
  - :412 / :413 / :416 add 'certificate' (branch / stock / admin). Audit lists untouched.
  - :452, :485: exclude/handle `certificate` like `barcode` where the mode-specific default list logic applies.
  - :512 title 'certificate'=>'Certificate Requests'; :554-555 tab link "Certificate Requests" for Branch/Stock/Admin.
  - New mode block beside :563: branch create form (fields above), list with status chips All/New/Preparing/Done Printing/In Pouch/Released/Received/Needs Correction + "No feedback (n)" chip (RECEIVED + no feedback, oldest received first, column "Days without feedback", red at >= 7), search (request no. / SI no. / client / code), detail with history log, correction/resubmit form, Stock actions, branch feedback form (1 photo + remark, shown only RECEIVED + no feedback), feedback view with file link to certificate_feedback_file.php.
  - When !certificate_ready: one inline notice "Certificate Requests need administrator setup." and no form.
- CSS: page-prefixed classes only; read vault rules/ui-global-overrides.md first. All text English. Escape every value (h()/barcode_h).
- UI gate: render desktop + mobile via vault tools/ui-render (max 2 shots, delete after); no overflow (last column inside card, long codes wrap); tabs + chips wrap (no horizontal-scroll tabs); no drawers, no scrollbars inside cards; mobile list = stacked cards.
- Check: php -l; render shots reviewed.

### T7 Sidebar link + badge + bell - karen (links) / veronica (counts)
- sidebar.php: link "Certificate Requests" beside :2350 and :2478 (same role conditions as the barcode link); badge beside :376-383 guarded by sb_table_exists: Stock/Admin = NEW/PREPARING/READY; Branch (own) = NEEDS_CORRECTION + RECEIVED without feedback.
- helpers/live_notifications.php beside :601-642, guarded by ordesk_live_table_exists: Stock/Admin = "New Certificate Request" (NEW) + "Certificate feedback overdue" (RECEIVED, no feedback, >= 7 days); Branch = "Certificate Request needs correction" + "Certificate feedback needed". Text = request no. + branch only. Link `stock_requests.php?mode=certificate&certificate_id=`.
- Check: php -l; check.php A counts the aging/overdue query.

### T8 check.php - dume
- `tasks/certificate-requests/check.php`, own fixture DB (dropped at end), max 3 scenarios:
  - A: create -> preparing -> return -> resubmit -> ready -> pouch -> dispatch -> receive -> feedback once (second refused) -> aging/overdue count with received_at back-dated 8 days; other branch cannot get/download.
  - B: certificate-only pouch dispatch + receive; mixed barcode+certificate pouch; source_type survives normalizers; delete draft pouch reverts IN_POUCH -> READY.
  - C: certificate tables absent -> stock pouch receive still works, stock_requests page logic does not throw.
- One `php -l` batch on all touched PHP + one check.php run. Fix, one rerun max.

### Checkpoint 2 (end): php -l batch clean; check.php pass; render shots reviewed; NEXT.md updated by main.

## Heads up (area -> why -> check)
1. Dispatch of certificate-only pouch (helpers/stock_requests.php:671) -> throws "no linked ... request" -> fixed in T2, check.php B.
2. Branch Receive (helpers/barcode_feedback.php:544-568) -> bfi_begin throws if a listed table is missing/non-InnoDB and blocks ALL receives (V2.708) -> tables appended only when certificate_ready; check.php C.
3. Source normalizers (pouch_contents.php:79-95, stock_requests.php:960) -> rewrite CERTIFICATE_REQUEST to ADDITIONAL_ITEM / is_pasabay=1 on every page load -> T3, check.php B.
4. Draft item removal save handler (not located yet) -> certificate could stay IN_POUCH with a dead link -> T2 first step; sync uses the live pouch_items link so a missed revert cannot dispatch/receive a wrong row. Barcode has the same gap today (left alone).
5. Bell/sidebar counts (live_notifications.php:601-642, sidebar.php:376-383) -> extra queries every page + branch scope leak -> own-branch WHERE, guarded by table exists; acting-admin uses effective session role.
6. Pouch labels (pouch_delivery.php:4477/4881/5123, pouch_contents.php:338/429) -> show "Additional Item" -> T3.

## Not verified / Later
- No existing barcode/pouch regression check scripts exist under tasks/; regression relies on check.php B/C only.
- Later: feedback review/resubmit, import of old Sheet rows, print template, dashboard/report, Audit view, per-code status, duplicate SI warning, moving barcode attachments outside web root.
