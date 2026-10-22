# PATCH V2.700 — Barcode Installation Feedback setup/photos

Kailangan muna: V2.699 application baseline (kasama ang V2.697 feature at V2.696/V2.698 prerequisites). Hindi cumulative ang ZIP. Hindi nito pinapalitan ang hindi pa naka-install na naunang application patches.

## Aktuwal na sanhi at lokal na ginawa
- Sa LOCAL monitoring_system database, absent ang lahat ng limang feedback tables at activation row; Apache 1146 / 42S02 ang katumbas na error. Hindi kulang ang attachment input: mayroon nang multipart installation_photos[] at existing save/review/photo route.
- Verified muna ang full DB export: 133 base-table definitions, successful mysqldump exit, completion marker, 5,407,056 bytes at SHA-256 e241b4dfee03d44ff8de67b5143eefe3df80e787bf318c6618f3deda7f28a34e. Nasa pribadong folder sa labas ng website; lokasyon/verification record: .work/barcode_feedback_v2700/DB_BACKUP.json (LOCAL record lamang; huwag i-upload). Hindi restore-tested ang dump.
- In-import locally ang EXACT existing migrations/V2_697_barcode_installation_feedback.sql, SHA-256 dbf2e596442138836cfe7e2d6243559d0c9b96aabb0c480f35ed20bb84e8fe4d. Walang bagong feature SQL. Limang InnoDB tables/columns/index names verified; activation id=1, receipt_floor=13, activated_at=2026-10-22 23:18:28 Asia/Manila. Walang reset/backfill.
- Inihanda ang existing outside-web-root photo directory at deny file. Writable ang directory/temp path sa CLI account; hindi nito pinapatunayan ang Apache/FPM identity o upload-save.
- Scoped LOCAL repair lamang ng BAR-20261022-1078 (request 1, pouch 12, receipt 13) gamit ang existing internal bfi_recover_pouch service. May unique valid OGAL receipt at feedback-required marker. Isang task ang nalikha: sent=2, verified=0, Awaiting Feedback, walang submission/photo/review. Inulit ang recovery: 0 bagong task at eksaktong parehong task. Hindi nagbago ang original request/Branch Attachment, pouch o receipt. Walang bagong Receive, fake user/session, installed quantity report o blanket recovery ng historical records. Hosting record/ID ay hindi inspected; huwag kopyahin ang local ID bilang live SQL.

## Eksaktong laman at patutunguhan (relative sa project root)
1. helpers/barcode_feedback.php — palitan sa helpers/: readiness/engine/activation checks, upload prerequisite checks at actionable validation; existing persistence/recovery flow.
2. helpers/barcode_feedback_view.php — palitan sa helpers/: isang setup notice; Open Feedback kapag ready at recoverable; cumulative quantity label, effective limits, selected-image preview slot.
3. assets/barcode_feedback.js — palitan sa assets/: existing multipart form handlers, selected-image previews, filename/size/count/format validation at HTTP 413 explanation.
4. assets/barcode_feedback.css — palitan sa assets/: existing gallery-based preview captions at wrapping file control.
5. stock_requests.php — palitan sa root: caller ?v=2.700 sa parehong feedback assets at accurate setup text sa existing list.
6. RULES.md — root documentation update; walang runtime import.
7. DESIGN.md — root documentation update; walang runtime import.
8. migrations/V2_697_barcode_installation_feedback.sql — EXISTING unchanged prerequisite; import lamang kung kailangan ayon sa ibaba. Hindi PHP runtime upload requirement at hindi bagong migration.
9. PATCH_V2_700_README.md — itong gabay; panatilihing local.
10. PATCH_MANIFEST.json — bytes/SHA-256 ng lahat ng ZIP entries maliban sa manifest mismo; panatilihing local.
Walang database dump, photo/Branch Attachment, .env, secrets, .work, backups, unrelated files o unchanged application dependencies sa ZIP. Kung maglalagay ng guides sa server, ilagay lamang sa pribadong documentation area.

## Eksaktong hosting order — si owner ang gagawa
1. I-pause muna ang Barcode feedback at pouch receipt actions habang ini-install; ipatigil ang pending submissions para walang sabay na maintenance. Hindi dagdag na requirement ng normal Receive ang feedback setup. Kumpirmahing installed na ang prerequisite V2.699 application; huwag mag-resend ng whole system. Ang 18 latest baseline/dependency hashes ay na-match locally sa V2.699 package/manifest; hindi inspected o confirmed ang hosting files/schema.
2. I-backup isa-isa ang KASALUKUYANG live files #1–#7, relative folders intact, sa private dated backup. Kopyahin din ang kasalukuyang installation photo storage kung mayroon na; dapat tugma ang evidence metadata at physical photos.
3. Sa phpMyAdmin, i-click sa LEFT sidebar ang aktuwal na database na ginagamit ng live ORDESK_DB_NAME/config/database.php. Huwag hulaan o basta gamitin ang ordeskdb na halimbawa sa SQL comment. Sa SQL tab, read-only verification: SELECT DATABASE(); Dapat ito ang tamang app database.
4. Sa napiling database: Export > Custom > piliin LAHAT ng tables > SQL, Structure AND Data, kasama ang triggers/routines/events kung mayroon > Export/Go. I-save sa private location sa labas ng website. Verify: successful download, nonzero size, tamang database/tables at kumpletong dulo; kumuha ng SHA-256 (Get-FileHash -LiteralPath '<downloaded-backup.sql>' -Algorithm SHA256). Huwag mag-import kung hindi naverify ang backup. Walang backup/dump na ia-upload sa public website.
5. Inspect muna ang existing setup gamit ang read-only SQL sa kasunod na seksyon. Kung kumpleto na ang five-table schema/keys/InnoDB at activation id=1, SKIP SQL import. Huwag baguhin ang existing activation o evidence. Kung wala ang tables/activation, Import tab > Choose File > migrations/V2_697_barcode_installation_feedback.sql > SQL > Go. Database dapat selected; kung #1046 No database selected, piliin muna ang tamang database bago ulitin. Kailangan ng authorized DB administrator na may CREATE/INSERT permissions; walang automatic app migration. CREATE TABLE IF NOT EXISTS at INSERT IGNORE ang existing SQL, at pinapanatili ang activation kung naroon na.
6. Kung partial/populated table ang may missing column/index, maling type o non-InnoDB engine, STOP muna ang feedback setup at ibigay sa DB administrator ang SHOW CREATE TABLE result. Hindi inaayos ng CREATE IF NOT EXISTS ang malformed existing table. Huwag DROP/DELETE/reset ng table, task, activation, photos, submissions o reviews; kailangan ng hiwalay na verified additive repair para sa aktuwal na schema. Hindi mapapagana ng Retry ang ganitong blocker. Huwag mag-UPDATE ng historical receipt markers o mag-backfill ng old requests.
7. Ihanda ang storage/PHP prerequisites sa ibaba at i-verify ang schema/activation pagkatapos ng import. Walang SQL na awtomatikong nag-iinitialize ng lahat ng lumang request.
8. Upload/overwrite #1 helpers/barcode_feedback.php; #2 helpers/barcode_feedback_view.php; #3 assets/barcode_feedback.js; #4 assets/barcode_feedback.css; LAST #5 stock_requests.php. Parehong relative path, forward slashes. Hindi i-upload bilang isang filename na assets\barcode_feedback.js sa root. #6/#7 ay documentation lamang. Huwag i-overwrite ang unrelated pending work sa ibang module.
9. Ibalik ang access pagkatapos ng checks. Branch o Stock Control/Admin na may kasalukuyang manage permission: buksan ang mismong RECEIVED Barcode Request > Installation Feedback > Open Feedback. Ito ang existing CSRF/ownership/effective-role-protected barcode_feedback_retry action; walang bagong Receive. Isang beses lang: dapat lumabas ang existing feedback form. Repeated recovery ay insert-only/idempotent at hindi nagre-reset ng evidence. Kung Administrator Setup o Receipt Review notice ang lumabas, sundin ang notice; huwag paulit-ulit na Receive/Retry. Receipt Review requires actual receipt/canonical dispatch reconciliation, hindi forced SQL.

## Read-only schema/activation verification sa selected database
```sql
SELECT DATABASE();
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
('barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions',
 'barcode_feedback_photos','barcode_feedback_reviews','barcode_requests','pouches','pouch_receipts');
SHOW CREATE TABLE barcode_feedback_activation;
SHOW CREATE TABLE barcode_feedback;
SHOW CREATE TABLE barcode_feedback_submissions;
SHOW CREATE TABLE barcode_feedback_photos;
SHOW CREATE TABLE barcode_feedback_reviews;
SELECT id, activated_at, receipt_floor FROM barcode_feedback_activation WHERE id=1;
SELECT COALESCE(MAX(id),0) AS current_receipt_max FROM pouch_receipts;
```
Ihambing ang five CREATE definitions sa included existing SQL: kumpletong columns/types/keys; lahat five at transactional workflow tables ay InnoDB. Required unique keys: activation.id, feedback.request_id, submissions(request_id,idempotency_key), photos.stored_name, reviews.submission_id at reviews(request_id,idempotency_key). Activation may id=1, valid activated_at at nonnegative receipt_floor. Existing floor must stay unchanged kahit may mas bagong receipt IDs; huwag palitan ng current MAX sa rerun. Mas bago sa floor O may existing feedback-required marker lamang ang puwedeng ma-initialize. Genuinely legacy receipts stay legacy.
Para sa OWNER-SELECTED request, read-only query (palitan ang <REQUEST_ID> ng aktuwal na ID mula sa live request URL; walang write):
```sql
SELECT request_id,pouch_id,receipt_id,branch,sent_qty,verified_qty,status,version,latest_submission_id
FROM barcode_feedback WHERE request_id=<REQUEST_ID>;
SELECT id,request_id,installed_qty,created_at FROM barcode_feedback_submissions
WHERE request_id=<REQUEST_ID> ORDER BY id;
SELECT id,request_id,submission_id,decision,verified_qty,created_at FROM barcode_feedback_reviews
WHERE request_id=<REQUEST_ID> ORDER BY id;
```
Kapag may SQL/permission error, incomplete pa ang setup; huwag markahan na completed ang attachment feature. Kapag walang task pero valid at eligible ang received request, gamitin ang Open Feedback action, hindi manual INSERT/UPDATE ng quantities. Kung walang eligible marker at receipt ay bago pa sa activation, i-review muna ng authorized owner/Stock Control; walang silent historical backfill.

## Private storage at actual upload limits
- Reuse existing bfi_storage() / barcode_feedback_photo.php. Hindi bagong attachment system. Installation photos ay hiwalay sa original Branch Attachment; walang photos na packaged.
- Itakda ang ORDESK_BARCODE_FEEDBACK_STORAGE sa stable ABSOLUTE directory na nasa labas ng app at lahat ng public DocumentRoot/web roots, writable/readable ng mismong PHP-FPM/Apache account. Ang directory ay hindi website URL. Huwag palitan ang path kapag may existing photos maliban kung sabay na ligtas na inililipat ang evidence at nagveverify ng hashes. Huwag gumamit ng 777.
- Kung unset ang env, existing default: parent(DocumentRoot)/ordesk-private/<first 16 SHA-256 chars of realpath(app root)>/barcode_feedback. Hosting root/user ay hindi inspected, kaya walang iniimbentong fixed live path. Ipa-confirm sa hosting admin ang aktuwal na directory at permission/open_basedir ng PHP worker. Ang local private directory ay inihanda; hosting storage setup ay owner/admin prerequisite.
- Verify ang actual web PHP settings, hindi CLI lamang: file_uploads=On; valid writable upload_tmp_dir; fileinfo at getimagesize; max_file_uploads >=5 para sa full app count; upload_max_filesize >=2M at post_max_size >=9M para sa full 8 MiB combined plus multipart reserve. Nginx/Apache/proxy request-size limit dapat sapat din. Mas mababang PHP limits ay awtomatikong magpapababa sa displayed limits; invalid/disabled/unwritable settings produce actionable setup notice. PHP FPM/Apache restart/reload lamang kung kailangan ayon sa hosting admin.
- App ceiling: 5 JPG/JPEG/PNG/WEBP photos, 2 MiB bawat isa, 8 MiB combined; 64 KiB reserved for non-file form data. Local CLI effective limits: 5 / 2 MiB / 8 MiB. Actual form computes its web-process settings. Client checks are convenience; existing centralized extension/MIME/image/upload validation, protected storage, SHA-256 metadata and server-side count/combined validation remain authoritative.
- Positive cumulative installed quantity requires installation photos. Cumulative means total so far, at least verified and at most sent. Photos should show barcodes attached to relevant items; Remarks should identify items/batches and must explain remaining labels/issues. Branch submits; Stock Control reviews; Awaiting Feedback > For Review > Needs Update / Partially Installed / Completed, with original quantity and history rules retained.

## Paano i-verify sa live — hanggang 3 owner-run groups
1. Setup/recovery: View Page Source sa selected Barcode Request, hanapin <!-- patch-v2.700 --> at assets/barcode_feedback.js?v=2.700 / assets/barcode_feedback.css?v=2.700. I-check Last Modified at SHA-256 ng limang runtime files kontra manifest; Ctrl+F5. Correct DB/activation/storage ready, successful receipt already recorded, Open Feedback creates at most one task. Missing setup: isang administrator notice at walang walang-katapusang Retry; normal valid pouch Receive remains independent, kasama ang mixed-stock pouch.
2. Branch evidence: sa authorized branch, multiple valid images preview with readable filenames/sizes and full-image links. Check actual configured format/count/file/combined limits, invalid file/oversize errors, positive quantity without image, remaining-label Remarks. Submit actual legitimate progress once; verify persistence and protected photos. Original Branch Attachment must remain separate. Huwag maglagay ng fabricated production progress bilang test.
3. Review/history/access: authorized different Stock Control reviewer handles genuine partial/full/update evidence; preserve prior photos/reviews and cumulative progress. Repeated submit/recovery must not duplicate; branch ownership/effective-role/CSRF/direct photo access, notifications, responsive labels/previews and dirty-form refresh are owner checks. Huwag ulitin ang unrelated report/test matrix.

## Passed at hindi pa na-test
PASS: 18 local V2.699 runtime/dependency baseline hashes; before-file backups; verified full local DB export (not restore-tested); existing V2.697 migration applied locally; five table column/index-name sets/InnoDB/activation and CLI private/temp prerequisites; scoped existing recovery created 1 then 0 with original request/pouch/receipt unchanged; 2 generated list/missing-state SQL PREPAREs after real schema setup (no business query EXECUTE for these); source/security/flow preservation review; 3 PHP lint, 1 JS syntax; ZIP CRC/forward paths/exact contents/bytes/SHA-256/final-local equality.
UNRUN: actual file upload/move/save/preview request, HTTP application/login/permission/review/notifications/concurrency and desktop/mobile/browser checks; Apache/FPM account write/access; database restore rehearsal; hosting schema/files/storage/deployment/live acceptance. Existing recovery service executed as explicitly authorized LOCAL maintenance; this is not an authenticated UI or upload acceptance test. Walang claim na successfully saved ang installation photos, visually passed ang panel o live na ang patch.

## Backup at rollback
- Local before-files: _codex_backups/V2.700_20261022/ (not in ZIP). Private DB export record: .work/barcode_feedback_v2700/DB_BACKUP.json. Hindi in-upload ang backup o evidence. May backup din ang binagong vault notes.
- Hosting code rollback: pause actions; ibalik mula sa per-file LIVE backup ang #1–#5 (at docs kung kinopya), parehong paths; Ctrl+F5; verify old hashes/cache references. Huwag i-rollback sa receipt-coupled broken application baseline. V2.699 code rollback is separate from data rollback.
- Additive SQL: walang destructive down migration. Iwan ang activation/tasks/photos/submissions/reviews at private storage. Hindi sapat ang pagbura ng five tables para mag-rollback, at maaari nitong sirain ang evidence/activation boundaries. Huwag i-drop/reset ang setup o tanggalin ang recovered task.
- Kung kailangan ng DB restore: authorized DB admin lamang, maintenance window, bagong backup muna ng current DB AND physical evidence; restore verified pre-change dump sa ISOLATED database, verify/reconcile lahat ng post-backup receipts/progress/photos/reviews bago anumang approved cutover. Huwag blanket-restore sa live para lang baligtarin itong additive setup. Wala kaming isinagawang restore rehearsal o hosting deployment.
