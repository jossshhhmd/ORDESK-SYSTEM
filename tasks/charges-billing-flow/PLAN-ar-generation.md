# PLAN: System-generated Acknowledgement Receipt (AR) on Billing Approve

Status: PLAN (Homer, 2026-11-28). Spec: `SPEC-ar-generation.md` (APPROVED by John 2026-11-27, schema ADD only).
Owners: V = veronica (backend), K = karen (UI), D = dume (check.php). No commit/deploy.
Ships in ONE ZIP with charges-billing-flow (built locally, not zipped). Proposed version **V2.982** (V2.980 and V2.981 are already used by the CEO UI and sidebar ZIPs, see vault NEXT.md:33-35).

## Decisions locked (John's final decisions override the spec)
1. No signature image. Remove Gino's image (document.xml `<w:drawing>`, rel `rId7` = `media/image2.png`) from the template. The Approve form shows "Prepared by" (approver name, read-only) plus an OPTIONAL "ID No." typed by Billing. Template: line `By: {{SIGNED_BY}}`, then `Billing and collection{{SIGNER_ID}}`, where SIGNER_ID = ` - ID No. <x>` or ``. ID No is printed only and not stored (no column), and it goes into the acd_log note.
2. One issuer company: `2 L.O.G., INC.` (constant). Recommended (simplest and safe): **always print the constant header**, whatever the charge's `company` field says. The AR issuer is Billing's company, not the charged person's. So there is no company block, `ar_company` = `2 L.O.G., INC.`, and there is one sequence key. This also removes the dependency on `acm_canonical_company` (:334) and the company master in the fixture DB. (Open Q1.)
3. AR No starts at 0001, runs per company and never resets. Display: `str_pad($n, 4, '0', STR_PAD_LEFT)`.
4. UOM: one input per item in the Approve form (default `PC`, max 10 chars). Used only in the AR, no schema.
5. VAT is always 12% inclusive, in integer cents: `net = intdiv(G*100+56, 112)`, `vat = G-net` (179000 -> 159821 + 19179).
6. Manual AR upload and Replace AR are removed entirely. `Grep billing_replace_ar` must return 0 hits after the build. Old `ar_path` files still download.
7. Schema (approved, ADD only): table `audit_charge_ar_sequences` + columns `ar_no VARCHAR(20)`, `ar_company VARCHAR(120)`, `ar_payment_mode VARCHAR(60)`, `ar_reference_no VARCHAR(80)` (all NULL) + `UNIQUE uniq_acm_ar_company_no (ar_company, ar_no)`. The migrations folder has V2_980 as the highest number, so the new file is **`migrations/V2_982_charges_ar.sql`**.
8. Received from = `employee_name`, else `branch_section`. If both are blank, the approval is blocked. Any generation error rolls back the approval and shows only the safe generic message.

## Facts checked (file:line)
- Template `C:\Users\John Joshua\Downloads\Acknowledgement receipt , Mlao.docx` (34 KB). The company lines are in **document.xml**, not the header. header1.xml holds only the logo (image1). document.xml has 2 `<w:tr>` (header + 1 item row), 1 `<w:drawing>` (the signature, rId7/image2.png) and 1 `<w:sdt>` (Google Docs `contentLocked` wrapper around the item table). Each literal value is already in its own `<w:t>`, but `1,790.00` occurs 4 times (unit price, item total, TOTAL, AMOUNT DUE) and `Reference Number : ` has no value run. `3476625219075` is not in the document text (John Q4: ignore).
- `ZipArchive`: the `zip` ext is loaded in local `C:\xampp\php` (`php -m`). Live is unknown, but the Import page already depends on it (charges_monitoring.php:1310 disables the button without it). Generation must still check `class_exists('ZipArchive')` and fail with the safe message.
- Storage: `ap_store_files` writes `private_storage/<folder>/Y/m/<bin2hex(random_bytes(18))>.<ext>` and calls `ordesk_ensure_upload_dir` (helpers/accounting_payments.php:175-180, helpers/upload.php:240). The download route requires realpath under `private_storage/charge_billing` (charges_monitoring.php:248-251).
- `acm_billing_transition` (helpers/charges_monitoring.php:1008-1060) has 2 callers: charges_monitoring.php:314 and check.php:30 (`try_t`).
- Items: `aci_load($conn,$id)` (helpers/charges_items.php:12) returns the items_json array, or `[]` for a legacy row. Item keys: code, code_negative, code_positive, particular, quantity, unit_price (null for SR), amount (helpers/charges_items.php:37-69).
- The approver name comes from `users.full_name`, read by `$a['uid']` (the effective user, as acm_actor reads `$_SESSION`). Fall back to `$a['email']`.

## Tasks

### Phase 1: Foundation
**T1 Schema** (V, needs John approval: approved 2026-11-27, ADD only)
- NEW `migrations/V2_982_charges_ar.sql`: `CREATE TABLE IF NOT EXISTS audit_charge_ar_sequences (company_key VARCHAR(120) NOT NULL PRIMARY KEY, last_no INT UNSIGNED NOT NULL DEFAULT 0, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;` + 4 `ALTER TABLE audit_charge_monitoring ADD COLUMN ...` + `ADD UNIQUE INDEX uniq_acm_ar_company_no (ar_company, ar_no)`. Plain SQL only: no information_schema, no SELECT checks, no seed row.
- `helpers/charges_monitoring.php:710` area (`$queries[]` CREATE list): add the same CREATE TABLE.
- `:748-749` (column list): add the 4 `ar_*` columns after `ar_name`.
- `:784-789` (index blocks): add the `acm_index_exists` + `ADD UNIQUE INDEX` block, same pattern.
- Check: `php -l`. check.php runs ensure_schema twice without error.

**T2 One-time template builder** (V, NOT shipped)
- NEW `tasks/charges-billing-flow/build_ar_template.php` (CLI only; args: source docx path, output path). It writes NEW `templates/ar_template.docx`, which IS shipped. Use ZipArchive on a copy and never touch John's original.
- Edits in word/document.xml, each an exact `<w:t>` text match with an expected occurrence count. If a count is wrong, abort with no output:
  - Header and fields: company lines -> `{{CO_NAME}}`/`{{CO_ADDR1..3}}`/`{{CO_TEL}}`/`{{CO_TIN}}`; `    AR No: 0003` -> `    AR No: {{AR_NO}}`; `Date: November 24, 2026` -> `Date: {{AR_DATE}}`; `JENILYN AGACER` -> `{{RECEIVED_FROM}}`; `(Php 1,790.00)` -> `{{AMOUNT}}`; `BPI QRPH / CASH ` -> `{{PAY_MODE}}`; append `{{REF_NO}}` to the `Reference Number : ` run.
  - Item row (tr #2): `1.`/`1`/`PC`/description/`1,790.00`/`1,790.00 ` -> `{{I_NO}} {{I_QTY}} {{I_UOM}} {{I_DESC}} {{I_PRICE}} {{I_TOTAL}}`. Replace the 4 `1,790.00` occurrences by position.
  - Totals: `  1,790.00` (TOTAL) -> `{{TOTAL}}`, `  1,598.21` -> `{{NET_OF_VAT}}`, `     191.79` -> `{{VAT}}`, ` 1,790.00` (AMOUNT DUE) -> `{{AMOUNT_DUE}}`.
  - Signer: `By: Gino Layola` -> `By: {{SIGNED_BY}}`; `           Billing and collection` -> same + `{{SIGNER_ID}}`.
  - Remove the `<w:r>` that holds `<w:drawing>`, the rId7 Relationship in `word/_rels/document.xml.rels` and `word/media/image2.png`. Keep the png Default content-type (the logo uses it).
  - Unwrap the `<w:sdt>`: keep `<w:tbl>`, drop `sdtPr`/`sdtContent`, so Word does not lock the item table.
- At the end, the builder asserts: no `JENILYN|Gino|0003|1,790` text left, 0 `<w:drawing>` in document.xml, the header1 logo is intact, and every `{{X}}` sits inside one `<w:t>`.
- Recommended over manual Word editing: Word splits typed text into several runs (rsid/proofing), which silently breaks the token replace. The script is repeatable and reviewable.
- Check: `php -l`; run it once; open the output in Word once (John or main).

### Checkpoint A: `php -l` T1-T2; `templates/ar_template.docx` exists, and the builder asserts pass.

### Phase 2: Generation + flow
**T3 AR helpers** (V). File: `helpers/charges_monitoring.php`, new functions right after `acm_billing_transition` (after :1060). No new escape helper: use `acm_xml_escape` (:2828).
- `acm_ar_company()`: returns `['key'=>'2LOG','name'=>'2 L.O.G., INC.','addr1'=>'1406 Robinson Equitable Tower','addr2'=>'ADB Ave. cor Poveda Road','addr3'=>'Ortigas Pasig City','tel'=>'Tel No: 86340097','tin'=>'TIN: 204-958-529-000']`.
- `acm_ar_vat_split(int $g)`: returns `[$net, $g-$net]`.
- `acm_ar_template_path($set = null)`: static override, used only by check.php to force a failure (one-line comment "test seam"). Default: `__DIR__ . '/../templates/ar_template.docx'`.
- `acm_ar_next_no($conn, $key)`: `INSERT INTO audit_charge_ar_sequences (company_key,last_no) VALUES (?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE last_no=LAST_INSERT_ID(last_no+1)`, then `SELECT LAST_INSERT_ID()`. Note: the spec form without `LAST_INSERT_ID(1)` on the first insert returns 0, because the table has no auto-increment. The call runs inside the caller's transaction, so a rollback restores the counter.
- `acm_ar_generate(array $row, array $lines, string $arNo, array $f)`:
  - Returns `['path'=>'private_storage/charge_billing/Y/m/<hex36>.docx','original_name'=>"AR-{$arNo} {$record_no}.docx"]`.
  - Steps: copy the template to `tempnam(sys_get_temp_dir())`, then ZipArchive open. Clone the `<w:tr>` that holds `{{I_NO}}` once per line (`preg_replace_callback` on a non-greedy `<w:tr\b.*?</w:tr>` containing the token), then `strtr` the escaped tokens, write the file and close it. `ordesk_ensure_upload_dir` (require helpers/upload.php if the function is missing), then `rename`/`copy` into place.
  - Every Throwable is caught: `error_log('charges_ar: '.$msg)`, unlink the temp file and the partial file, then `throw new RuntimeException('Unable to create the Acknowledgement Receipt. The charge was not approved. Please try again.')`. A missing ZipArchive or template goes through the same path.
- Line mapping (spec Data mapping table):
  - No = `1.`. Qty: no `.00` when whole. UOM comes from the form.
  - Description: `trim(code.' '.particular)`; for SR, `code_negative / code_positive`. Unit price: SR = blank.
  - Legacy row with `[]` items: one line from `quantity`/`code`/`particular`/`charge_amount`.
  - Money is in integer cents: `(int)round($v*100)`, shown with `number_format($c/100, 2)`.
- Check: `php -l`; check.php S1.

**T4 `acm_billing_transition` approve rewrite** (V). File: `helpers/charges_monitoring.php:962-1060`.
- :967: drop `'billing_replace_ar'` from the list.
- :1010: the parameter `$arUpload = null` becomes `array $arFields = []` (keys `pay_mode`, `ref_no`, `id_no`, `uom` = array by item index). Update the docblock :1009.
- :1016: delete the `billing_replace_ar` flow entry.
- :1034-1038: replace with the approve branch, in this order:
  1. Validate: `pay_mode` 1-60 chars; `ref_no` <=80; `id_no` <=30; each `uom` <=10, `PC` when blank. Invalid input throws InvalidArgumentException with a plain message.
  2. Received from: if blank, throw `Enter the employee name or branch/section before approving.`
  3. `aci_load`, then the totals check: sum of cents must equal `round(charge_amount*100)`, else throw the spec message.
  4. AR number: `$arNo = $row['ar_no'] ?: str_pad(acm_ar_next_no(...),4,'0',STR_PAD_LEFT)`.
  5. Approver name: `SELECT full_name FROM users WHERE id=uid`.
  6. `$ar = [acm_ar_generate(...)]`.
- :1044: also SET `ar_no`, `ar_company`, `ar_payment_mode`, `ar_reference_no`.
- :1049: the note becomes `'AR '.$arNo.' generated'` (+ ` ID No. x`). Drop the replace text.
- :1055: replace `ap_unlink(...)` with a direct `@unlink(__DIR__.'/../'.$path)` per `$ar` entry. That removes the `accounting_payments.php` require (:1035), so check.php needs no stubs.
- Check: `php -l`; check.php S1-S3.

**T5 Page POST wiring** (V). File: `charges_monitoring.php:309-315`.
- :309: remove `'billing_replace_ar'` from the list.
- :314: pass `['pay_mode'=>$_POST['pay_mode']??'', 'ref_no'=>..., 'id_no'=>..., 'uom'=>(array)($_POST['uom']??[])]` instead of `$_FILES['ar']`.
- :315: drop the `billing_replace_ar` flash. Approve text: `Charge approved. The AR was generated.`
- The :733 raw flash stays as it is: T3 guarantees only safe text reaches it.
- Check: `php -l`; `Grep billing_replace_ar` returns 0 hits (repo-wide, after T4 + T6).

**T6 Approve form + detail panel** (K). File: `charges_monitoring.php`.
- :1178, Approve form: drop `enctype`, the file input and its label. Add:
  - `Prepared by` read-only (session `full_name`, display only; the server uses the DB name).
  - `ID No.`: optional, maxlength 30.
  - `Mode of payment *`: required, maxlength 60, with `<datalist>` CASH / BPI QRPH / BPI QRPH / CASH / SALARY DEDUCTION.
  - `Reference No`: maxlength 80.
  - Per item: `UOM` input `name="uom[i]"` value `PC`, maxlength 10, labelled `Item N: <description>`. Reuse the items the detail panel already renders (Grep `aci_load` in charges_monitoring.php first; call it once only if it is missing).
  - Button `Approve + Generate AR`; confirm text `Approve this charge and generate the AR?`.
  - Inputs wrap (no horizontal scroll). Prefix CSS with the page class (vault rules/ui-global-overrides.md).
- :1180-1182: delete the Replace AR block.
- :1172: label `Acknowledgement Receipt` + `AR No 0001` + the existing link text, plus `Mode of payment` / `Reference No` drawer-info lines when `ar_no` is set.
- :1082: billing meta text `...approve it with the AR.` becomes `...or approve it to generate the AR.`
- Also fix (spec suggestion): :1170 `Updated` prints the numeric `billing_by`. Show the name from the users lookup, or drop the id.
- My Entries (`$acmTab==='my'`): add an `AR No` column to the records table (Grep the table header after :1082). It shows `ar_no` or `-`.
- Check: `php -l`; render desktop + mobile per the UI patch gate (vault tools/ui-render), then delete the shots.

**T7 Bell text** (V, small). File: `helpers/live_notifications.php`.
- :742: add `c.ar_no` to `$acmFields`.
- :759: the message becomes `$r["record_no"] . ($r["ar_no"] ? " was approved. AR " . $r["ar_no"] . " is ready." : " was approved and posted.")`, so legacy approvals without an AR keep the old text.
- Check: `php -l`.

### Checkpoint B: `php -l` on all changed PHP in one batch; check.php run once.

### Phase 3: Check
**T8 check.php rewrite** (D). File: `tasks/charges-billing-flow/check.php`. Rewrite the tests to the new contract; do not weaken them.
- :2-4 and :13-17: delete the `ap_store_files`/`ap_unlink` stubs and update the header comment.
- :28-31: `try_t($a,$action,$id,$reason='',$fields=[])` + also return the message for S2.
- :32 `bs()`: also select `ar_no, ar_company, ar_name`.
- Fixture :44-57: set `employee_name` on row 3 (legacy, no items, 300). Give row 8 two items via `audit_charge_item_details` (`charge_id=8`, 500 + 300 = 800, one description with `A & B <x>`). Insert the items row directly; check `acd_pair` if row 8 needs a pair.
- :95: 403 with valid fields (kept).
- :96: `approve without Mode of payment fails`, row stays SUBMITTED.
- :98: approve with fields -> APPROVED + POSTED, `ar_no='0001'`, ar_path file exists.
- Finally block (:110): unlink every fixture `ar_path` file, so no files are left in private_storage (no storage footprint).
- 3 scenarios max:
  - S1 Happy path + numbering: approve row 8 -> `0002` after row 3's `0001`. Open the docx: `word/document.xml` loads with `DOMDocument::loadXML` (escape OK), has no `{{`, has 3 `<w:tr>` (header + 2 items), contains `A &amp; B &lt;x&gt;`. VAT: `acm_ar_vat_split(179000) === [159821,19179]`, and a loop over sample amounts gives net+vat===G.
  - S2 Forced failure: `acm_ar_template_path('missing.docx')` on a fresh SUBMITTED row -> ERR, message === the safe text, row SUBMITTED, `last_no` unchanged, no new file under `private_storage/charge_billing/Y/m`. Reset the seam afterwards.
  - S3 Removal + template guard: `try_t($billing,'billing_replace_ar',3)==='403'`. In `templates/ar_template.docx`, every `{{[A-Z_]+}}` match in the raw XML also appears inside one `<w:t>` text (count equal), and there are 0 `<w:drawing>` in document.xml.
- Keep :99-101 and Group 3 (:103-106). Move the AR assertions after :101 so the `1700` total stays valid.
- Check: run `C:\xampp\php\php.exe tasks/charges-billing-flow/check.php` once, then repo `Grep billing_replace_ar` = 0.

### Checkpoint C (main): one `php -l` batch; check.php PASSED; render the Billing panel; ZIP V2.982.

## Impact / Heads-up (rules/impact-heads-up.md)
1. check.php:95-98 approve tests use a fake upload + stubs -> T8 rewrites them to fields + a real docx (no deletion). Checked.
2. charges_monitoring.php:733 shows non-mysqli messages raw -> T3 wraps every Zip/file error in the safe RuntimeException. S2 asserts the exact text.
3. `billing_replace_ar` sits in 6 places (helpers :967, :1016, :1034, :1049; page :309, :315, :1180-1181) -> a dead button or open action if one is missed -> repo Grep must be 0.
4. Download route :246-266: a .docx gets `mime_content_type` = zip/word, which is not inline, so it is served as an attachment (correct). The path must start with `private_storage/charge_billing/` or realpath returns 404. Old manual ARs are unaffected.
5. live_notifications.php:742 `$acmFields` feeds all 4 charge bell queries -> `c.ar_no` errors if the live DB lacks the column. Import BOTH `V2_980_charges_billing.sql` and then `V2_982_charges_ar.sql` BEFORE uploading files. Also the approver name with Admin Access acting-as: test once direct and once acting-as (vault effective-role-admin-access).

## Risks
| Risk | Impact | Mitigation |
|---|---|---|
| A token split across runs after a later Word edit | AR prints `{{X}}` | Builder asserts + check S3 |
| ZipArchive missing on live | No approval possible | Safe message; Import already needs zip, so it is likely present. John confirms on live |
| Counter row lock serializes approvals | Concurrent approvals wait | Lock lasts one short transaction, acceptable |
| Generated file orphaned when commit fails | Disk litter | catch unlinks `$ar` (:1053-1056 pattern) |
| `V2_980` SQL name vs the V2.980 CEO ZIP | Confusion at import | Keep the filename; list the import order in the ZIP note |

## Later (not now)
- Regenerate/void AR: approval is terminal, nobody asked.
- Storing the ID No: John's schema list has no column for it, so it is printed and logged only.
- PDF output: needs LibreOffice.
- Multi-company headers or an admin page: only one issuer exists.
- AR No search in Records: not requested for MVP (the My Entries column only).

## Open questions (John)
1. Issuer header: always print 2 L.O.G., INC., whatever the charge's company field? **Recommended: yes** (no company block). Alternative: block when the company is blank.
2. ID No is printed and logged but not saved in a column (the schema list is fixed). OK? **Recommended: yes.**
3. SR items: Description = `code_negative / code_positive`, Unit Price blank, Qty = the larger of the negative/positive quantity. OK? **Recommended: yes.**
4. ZIP name V2.982 with both SQL files (`V2_980_charges_billing.sql` + `V2_982_charges_ar.sql`). Confirm V2_980 has not been imported anywhere yet. **Recommended: V2.982, import 980 then 982.**
