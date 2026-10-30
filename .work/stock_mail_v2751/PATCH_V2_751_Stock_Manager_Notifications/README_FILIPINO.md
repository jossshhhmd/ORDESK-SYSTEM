# V2.751 - Stock Control / Manager notifications

Kailangan muna: Wala na bagong prerequisite patch o SQL. Kailangan ang compatible na kasalukuyang Stock Requests, Manager approval, live notifications at notification-read installation. Hindi verified ang aktuwal na hosting baseline. Nasa PATCH_MANIFEST.json ang eksaktong local before/after SHA-256; ihambing muna ang tatlong replace file sa live. Kapag iba, i-reconcile muna ang approved changes bago mag-overwrite. Ang V2.750 ay pinakahuling local vault entry sa ibang module, hindi bagong dependency ng email.

## Naayos
- Pending approval: reuse ng existing ORDESK notification. Bagong request: isang SMTP attempt pagkatapos ng successful commit.
- Full/partial approval: isang email confirmation pagkatapos ng commit, pati sa shared Telegram approval path. Admin Office ang susunod.
- ORDESK confirmation: para sa mismong Manager actor; stable approval-log identity, informational at gumagamit ng existing read state. Hindi nagiging unread ulit sa later request status changes. Makikita ang huling 30 araw/50 decisions; maaaring makita ang existing recent approvals sa bell, pero walang historical email resend.
- Email: request number, requester name, requested/approved materials at quantities, status, Open sa ORDESK link. Plain text ang email. Login at approval ay nasa ORDESK.
- Hiwalay ang recipient config: Inventorymanagement.2log@gmail.com. Hindi binago ang account/login na jessa@monitoring.local o approval permissions.
- Failed SMTP: saved pa rin ang action; sanitized request ID/event/exception class lang ang log. Disabled by default hanggang i-configure ng owner.

## Eksaktong application files at lokasyon
- helpers/stock_requests.php -> helpers/; shared post-commit hooks at explicit commit-result checks.
- helpers/live_notifications.php -> helpers/; read-aware confirmation mula sa existing decision log.
- stock_requests.php -> root; HTML sentinel lang ang bagong pagbabago.
- helpers/stock_request_mail.php -> helpers/; configured secure SMTP sender.
- helpers/phpmailer/Exception.php, helpers/phpmailer/SMTP.php, helpers/phpmailer/PHPMailer.php, helpers/phpmailer/LICENSE -> helpers/phpmailer/; bagong pinned PHPMailer 7.1.1 dependency at license.
- README_FILIPINO.md, SMTP_CONFIGURATION_FILIPINO.md at PATCH_MANIFEST.json -> reference lamang; huwag ilagay ang credentials rito.

Walang SQL, schema/account/permission/payment change, JS/CSS edit, queue, automatic retry o historical resend. Walang asset ?v= bump dahil walang binagong asset. Repeated approval sa parehong request ay blocked ng existing locked pending-state guard; repeated NEW-request submissions ay hiwalay na requests gaya ng dating behavior.

## Backup at manual upload
1. I-backup ang live files at private SMTP config; panatilihin ang database/evidence. Local original files: _codex_backups/V2.751_20261030/.
2. Ihambing ang live replace-file hashes sa manifest before_sha256. UNKNOWN ang actual live compatibility; huwag ipagpalagay na latest ang hosting.
3. I-pause muna ang submission/approval habang nag-a-upload. Upload helpers/phpmailer/* at helpers/stock_request_mail.php muna; saka shared helpers at root stock_requests.php sa parehong relative paths. Walang automatic deployment/installer.
4. Sundin ang SMTP_CONFIGURATION_FILIPINO.md; credentials private sa hosting. Enable lamang matapos makumpleto ang configuration. Huwag baguhin ang Manager approver key/login email para lang sa notification recipient.

## Paano i-verify sa live (owner-controlled, hanggang 3 grupo)
View Page Source sa Stock Requests: hanapin <!-- patch-v2.751 -->; i-check Last Modified/SHA ng bawat runtime file at mag-hard refresh. Sentinel lamang ay hindi patunay na updated ang helpers. Walang bagong ?v= asset.
1. Bagong Stock Control replenishment: makita ni Jessa ang pending bell, makatanggap ng email na tama ang requester/items/qty/status at authenticated ORDESK link. Walang email sa ordinary Branch requests.
2. Full/partial approve (ORDESK at Telegram): saved status, Admin Office next, isang confirmation email bawat successful event, duplicate approval blocked; basahin ang bell at i-refresh/advance status, hindi dapat bumalik bilang unread. Confirm na jessa@monitoring.local pa rin ang login.
3. SMTP failure sa approved test environment: saved pa rin ang request/approval, sanitized send_failed log, walang credentials sa output. Ibalik ang tamang private config pagkatapos.
Hindi pa authorized o ginawa ang actual Gmail sending test. Ang owner ang magseset at mag-a-authorize ng live sends.

## Aktuwal na checks
PASS: 7 runtime PHP lint; 3 isolated non-browser groups, 15 PHP assertions plus SMTP/message assertions. Real PHPMailer via loopback SMTP STARTTLS/TLS with trusted test certificate; mock database only. New request=1 message; full+partial=2; duplicate approvals=0 extra; rejected SMTP authentication=0 delivered/2 attempts at saved actions. Read keys retained after later status. Diff/line endings reviewed; ZIP paths, CRC, bytes and SHA verified by package builder.
Inayos bago final checks: PHPMailer Timelimit belongs to SMTP instance (PHP 8.2 dynamic-property warning). Test harness intentionally runs php -n (without mysqli), not normal php.ini; php -n lint passed.
NOT VERIFIED: actual database SQL execution/locking/concurrency, real login/effective-role flows, browser/UI, Telegram webhook/network, Gmail inbox/spam/delivery, hosting baseline/config/ports/CA trust, deployment at rollback execution. Hindi katumbas ng live acceptance ang synthetic checks.

## Rollback / limitasyon
Disable ORDESK_STOCK_MAIL_ENABLED=0 at ibalik ang tatlong replace files mula sa exact live backup. Huwag burahin ang requests/logs/read state. Bagong mail files puwedeng manatiling unused. Walang schema rollback. Isang synchronous attempt bawat event; may SMTP latency, process-interruption gap at walang retry/outbox/delivery guarantee. Huwag ulitin ang business approval para mag-resend.
