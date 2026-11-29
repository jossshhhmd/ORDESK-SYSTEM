# SPEC: System-generated Acknowledgement Receipt (AR) on Billing Approve

Status: DRAFT (Vision, 2026-11-27). No code, no schema applied. Waiting for John's "approve".
Builds on: `SPEC-charges-billing-flow.md` + `PLAN-charges-billing-flow.md` (built locally, not committed).

## Goal
When a Billing user approves a submitted charge, the system creates the Acknowledgement Receipt itself, as a Word file (.docx) built from the company AR template. The file is attached to the charge, so the section or branch that filed it downloads it through the existing scoped AR link. Billing no longer uploads an AR by hand.

## Users
- Billing user (`acm_actor()` kind BILLING) and Admin: approve. They now type Mode of payment and Reference No instead of attaching a file.
- Submitter scope (creator, same retail branch, same dept/section MANAGER/TC): download the generated AR. Unchanged.
- Audit / ADL: can still view and download the AR within their existing scope. Unchanged.

## MVP (build now)
1. **Approve form** (charges_monitoring.php:1178): remove the file input and `enctype`. Add:
   - `Mode of payment`: required text input, max 60 chars, with a `<datalist>` of suggestions: `CASH`, `BPI QRPH`, `BPI QRPH / CASH`, `SALARY DEDUCTION`.
   - `Reference No`: optional, max 80 chars (cash payments have none).
   - Button `Approve + Generate AR`. Confirm text: `Approve this charge and generate the AR?`
2. **Remove manual AR**: drop the `Replace AR` form (charges_monitoring.php:1180-1181), the `billing_replace_ar` action from the flow map (helpers/charges_monitoring.php:1016), from `acm_actor_can` (:967), from the POST list (charges_monitoring.php:309) and from the flash messages (:315). Remove the `$arUpload` / `ap_store_files` branch (helpers/charges_monitoring.php:1034-1038). Keep the `ar_path` / `ar_name` columns and the download route (charges_monitoring.php:246-266) as they are. Manual ARs that were uploaded before this change still download.
3. **Template**: one placeholder version of John's template, made once and stored in the repo at `templates/ar_template.docx`. It keeps the original layout, the logo (header1 image) and the fonts. The literal values are replaced by tokens, and each token must sit inside a single `<w:t>` run (check.php asserts this):
   `{{CO_NAME}} {{CO_ADDR1}} {{CO_ADDR2}} {{CO_ADDR3}} {{CO_TEL}} {{CO_TIN}} {{AR_NO}} {{AR_DATE}} {{RECEIVED_FROM}} {{AMOUNT}} {{PAY_MODE}} {{REF_NO}} {{TOTAL}} {{NET_OF_VAT}} {{VAT}} {{AMOUNT_DUE}} {{SIGNED_BY}}` plus one item row (`<w:tr>` #2) holding `{{I_NO}} {{I_QTY}} {{I_UOM}} {{I_DESC}} {{I_PRICE}} {{I_TOTAL}}`. The stray number `3476625219075` (the sdt block) is removed from the template. Whether the signature image stays is open question Q1.
4. **Fill** (new helper `acm_ar_generate($conn, $row, $items, $arNo, $fields)` in helpers/charges_monitoring.php, next to `acm_billing_transition`): copy the template to a temporary file, open it with `ZipArchive` (already used in helpers/adjustment_export.php:145), read `word/document.xml` (and `word/header1.xml` if the company lines sit in the header), clone the item `<w:tr>` once per item, replace the tokens with XML-escaped values (reuse `acm_xml_escape`, helpers/charges_monitoring.php:2828; no new escape helper), write the file and close it. Save it as `private_storage/charge_billing/Y/m/<random hex>.docx`, the same folder and naming style as `ap_store_files` (helpers/accounting_payments.php:175-180), so the download route's realpath check keeps passing. `ar_name` = `AR-<AR_NO> <record_no>.docx`.
5. **Company header map**: a code constant `acm_ar_companies()` that returns `canonical company => [name, addr1, addr2, addr3, tel, tin, seq_key]`. Its only entry today is `2 L.O.G., INC.` with `1406 Robinson Equitable Tower` / `ADB Ave. cor Poveda Road` / `Ortigas Pasig City` / `Tel No: 86340097` / `TIN: 204-958-529-000`. The company is matched through the existing `acm_canonical_company()` (:334). Unknown company: see Q2. A blank company always blocks approval with `Set the company on this charge before approving.`
6. **AR number (schema, needs John OK)**: new table `audit_charge_ar_sequences (company_key VARCHAR(120) PRIMARY KEY, last_no INT UNSIGNED NOT NULL DEFAULT 0, updated_at TIMESTAMP ...)`, added through `acm_ensure_schema()`. The number is allocated inside the approve transaction with `INSERT ... ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1)` and read with `LAST_INSERT_ID()`. The row lock is held until commit, and a rollback restores the counter, so two Billing users never get the same number and a failed approval leaves no gap. The number runs per company and never resets. It is shown padded to 4 digits (`0003`) and grows naturally after 9999. The starting number is set in Q3.
7. **New columns (schema, same approval)** on `audit_charge_monitoring`: `ar_no VARCHAR(20) NULL`, `ar_company VARCHAR(120) NULL`, `ar_payment_mode VARCHAR(60) NULL`, `ar_reference_no VARCHAR(80) NULL`. They are needed to show the AR No in the detail panel and in search, and to regenerate the same receipt. Plus a `UNIQUE (ar_company, ar_no)` index as a database-level guard against duplicate numbers.
8. **Transaction order inside `acm_billing_transition` (approve)**: lock the charge (`acd_lock`) -> check state -> validate Mode of payment / Ref -> resolve the company (block if blank or unknown, per Q2) -> load items (`aci_load`, helpers/charges_items.php:12) -> check the totals -> allocate the AR No -> generate the .docx -> UPDATE the row (status, `ar_*` columns, `ar_path`, `ar_name`) -> `acd_log` (note `AR <no> generated`) -> `acd_sync` -> commit. Any failure rolls back and unlinks the generated file (the existing catch at :1053-1056 already unlinks `$ar` paths). Result: a charge is never APPROVED without an AR, and an AR file never exists without an approval.
9. **Error handling**: ZipArchive or file errors are caught inside `acm_ar_generate`, logged with `error_log('charges_ar: ...')`, and rethrown as `RuntimeException('Unable to create the Acknowledgement Receipt. The charge was not approved. Please try again.')`. This matters because the page catch shows non-mysqli messages raw (charges_monitoring.php:733), so paths and Zip errors must never reach that catch. A missing `ZipArchive` extension or template file produces the same safe message.
10. **Regenerate rule**: APPROVED is terminal (approve only runs from SUBMITTED, :1013), so there is no re-approval today. Guard: if `ar_no` is already set, reuse that number and never allocate a second one. MVP has no Regenerate button (see Later).
11. **Notifications**: no change needed. The bell already gives the submitter `CHARGE_APPROVED` (helpers/live_notifications.php:758-760) and `CHARGE_RETURNED` (:755-757). The one change: the APPROVED message text becomes `<record_no> was approved. AR <ar_no> is ready.` (add `c.ar_no` to `$acmFields` :742).
12. **Detail panel** (charges_monitoring.php:1172): the label shows `AR No 0003` + a download link + `Mode of payment` and `Reference No` lines.

### Data mapping
| AR field | Source |
|---|---|
| Header lines | `acm_ar_companies()[canonical company]` |
| AR No | sequence value, `str_pad($n, 4, '0', STR_PAD_LEFT)` |
| Date | approval date in the server timezone, `date('F j, Y')` -> `November 24, 2026` |
| Received from | `employee_name` (the charged person). If blank (non-employee categories): `branch_section`. If both are blank, approval is blocked. |
| The amount of | `(Php 1,790.00)` = `'(Php ' . number_format(TOTAL, 2) . ')'` |
| Mode of payment / Reference Number | approve form input. A blank Ref prints empty. |
| Item rows (one `<w:tr>` per item) | `aci_load()` items. No = `1.`, `2.`... Qty = `quantity` (shown without `.00` when whole). UOM = Q4. Description = `trim(code . ' ' . particular)`. For SR: `code_negative / code_positive`. Unit Price = `unit_price` (SR: blank). Total = `amount`. |
| Legacy charge with no items_json | one row from the record itself: `quantity`, `code`/`particular`, `charge_amount`. Unit Price = amount / qty (or the amount when qty is 0). |
| TOTAL / TOTAL AMOUNT DUE | sum of item amounts in cents. Must equal `round(charge_amount * 100)`, otherwise approval is blocked with `Item totals do not match the charge amount. Return the charge for correction.` |
| Amount Net of VAT | `net = intdiv(G * 100 + 56, 112)` on gross cents G (half-up of G/1.12) |
| Add VAT | `vat = G - net` (so net + VAT always equals the total; 179000 -> 159821 + 19179) |
| By: | approver's `users.full_name` read from the DB by `billing_by` (Admin Access acting-as uses the effective user, helpers/admin_user_control.php:196), plus the fixed line `Billing and collection` |

VAT rule: 12% VAT-inclusive for every charge (Q5 covers exempt cases). Integer cents throughout, `number_format(x/100, 2)` only for display.

## Later (not now)
- Regenerate/void AR button: approval is terminal and nobody has asked for it yet.
- Company header admin page / DB table: one company is known, so a code constant is enough.
- PDF output: John asked for .docx only. PDF needs LibreOffice or a library.
- Amount in words: not in the template.
- Batch AR covering several charges: one charge = one AR today.
- Signature per Billing user (uploaded image): depends on Q1.

## Acceptance criteria
1. Approve without Mode of payment fails, and the row stays SUBMITTED. Approve with it -> APPROVED + POSTED, `ar_no` set, and `ar_path` points to an existing .docx under `private_storage/charge_billing/`.
2. Two approvals for the same company get consecutive numbers (n, n+1). Different companies keep separate counters. Numbers do not reset in a new year.
3. A forced generation failure (missing template) leaves the row SUBMITTED, the counter unchanged, no file on disk, and only the safe message in the flash.
4. The generated file opens as a zip with `word/document.xml`, contains no `{{` token, has one table row per item + header, and shows XML-escaped values (a name with `&` or `<` stays valid XML).
5. VAT: gross 1,790.00 -> net 1,598.21, VAT 191.79. For a sample of amounts, net + VAT = total every time.
6. The Replace AR form and the `billing_replace_ar` POST are gone (POST -> 403). Old manual ARs still download. An out-of-scope download still returns 404.
7. The submitter gets the bell item `... AR 0003 is ready.` and downloads the AR from the detail panel.

## Impact / Heads-up (area -> why -> how to check)
1. `tasks/charges-billing-flow/check.php:95-98` -> the approve tests pass a fake upload (`['name'=>'x']`) and expect a manual AR -> rewrite them to the new contract (Mode of payment, generated docx). Do not delete them, which would weaken the checks.
2. `charges_monitoring.php:733` raw error flash -> a Zip or filesystem message could leak server paths -> wrap generation errors (MVP 9). Check: the forced-failure test shows only the safe text.
3. `acm_actor_can` :967 / POST whitelist :309 / flash :315 / helpers/live_notifications.php -> removing `billing_replace_ar` in one place but not the others leaves a dead button or an action that still opens -> Grep `billing_replace_ar` must return 0 hits after the build.
4. Download route :256-260 -> .docx mime is not inline, so it is served as an attachment, which is correct. `mime_content_type` may report `application/zip` -> still an attachment. Check: the file downloads with the `AR-0003 ...docx` name.
5. Admin Access acting-as + `users.full_name` -> the "By:" name must be the effective Billing user, not the admin (vault memory effective-role-admin-access) -> test once direct and once acting-as.

## Suggestions (bug-preventing, optional)
- check.php asserts that every token in `templates/ar_template.docx` sits inside a single `<w:t>`, so a later edit of the template in Word cannot silently break the fill.
- Store the template's SHA-256 in check.php so an unreviewed template swap is noticed.
- Also fix while there: the detail panel's `Updated` line (charges_monitoring.php:1170) prints the numeric `billing_by` id. Show the user's name instead.

## UI preview + Better idea
```
Desktop - Billing detail panel (SUBMITTED)
+-------------------------------------------------------------+
| Return reason [______________________________] [Return]     |
|-------------------------------------------------------------|
| Mode of payment * [CASH            v]  Reference No [_____] |
|                                  [Approve + Generate AR]    |
+-------------------------------------------------------------+
After approve (APPROVED):
| Acknowledgement Receipt  AR No 0003  [Download AR (.docx)]  |
| Mode of payment  BPI QRPH / CASH    Reference No  12345     |
Mobile: same fields stacked full width, button full width.
```
Better ideas:
1. (Recommended) Read-only "AR preview" line above the button: `AR for JENILYN AGACER - Php 1,790.00 (Net 1,598.21 + VAT 191.79) - 2 L.O.G., INC.`, so Billing sees the receipt values before the number is used up.
2. Mode of payment as a fixed select (with Other + text) instead of a free-text datalist, which gives cleaner reports later.
3. AR No column in the Records table, so finance can search by receipt number.

## Open questions (John)
1. **Signature**: the template carries Gino Layola's signature image. Reco: **remove the image**, print the approving Billing user's name over a blank signing line. Printing Gino's signature under someone else's name misrepresents the signer. Alternative: always print "By: Gino Layola" with his signature, whoever approves.
2. **Unknown company** (not in the map): Reco: **block the approval** with `No AR header is set up for <company>. Ask Admin to add it.`, because a receipt with the wrong TIN or address is a legal problem. Alternative "safe fallback": print the record's company name only, with no address or TIN, and a separate counter per company.
3. **Starting AR No for 2 L.O.G., INC.**: the sample shows 0003. Reco: start the counter at **the last number already issued by hand** (John gives it, e.g. 3, so the next is 0004). Default if no answer: start at 0001.
4. **UOM**: charges have no unit column. Reco: **`PC`** for every item, as in the sample (`blank` is the alternative).
5. **VAT**: is every charge 12% VAT-inclusive, including employee salary-deduction charges? Reco: **yes, always** (as the template does).
6. **Schema OK**: approve the new table `audit_charge_ar_sequences` + 4 `ar_*` columns + the unique index (MVP 6-7)? Without them, numbering cannot be made safe.
