from pathlib import Path
import hashlib, json, shutil, zipfile, subprocess

root=Path.cwd(); work=root/'.work/stock_mail_v2751'; work.mkdir(exist_ok=True)
prior=root/'.work/stock_mail_v2727'
for name in ['check.php','check.py','checks.json','baseline.json']:
    shutil.copy2(prior/name,work/name)
runtime=['helpers/stock_requests.php','helpers/live_notifications.php','stock_requests.php','helpers/stock_request_mail.php','helpers/phpmailer/Exception.php','helpers/phpmailer/SMTP.php','helpers/phpmailer/PHPMailer.php','helpers/phpmailer/LICENSE']
baseline=json.loads((work/'baseline.json').read_text())
backup=root/'_codex_backups/V2.751_20261030'
for name in baseline:
    p=backup/name; p.parent.mkdir(parents=True,exist_ok=True)
    if not p.exists(): shutil.copy2(root/'_codex_backups/V2.727_20261030'/name,p)
    assert hashlib.sha256(p.read_bytes()).hexdigest()==baseline[name]

stage=work/'PATCH_V2_751_Stock_Manager_Notifications'
stage.mkdir(exist_ok=True)
for name in runtime:
    p=stage/name; p.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(root/name,p)

readme='''# V2.751 - Stock Control / Manager notifications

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
'''
guide='''# SMTP configuration - Filipino guide (V2.751)

Ang ORDESK login ni Jessa ay jessa@monitoring.local pa rin. Ang notification destination lamang ang Inventorymanagement.2log@gmail.com. Hiwalay ang sender account; puwedeng ang parehong Gmail kung pinili ng owner at may access siya rito.

## Private environment settings
Gamitin ang private hosting PHP-FPM/pool environment o existing private secret configuration na binabasa ng getenv/$_ENV/$_SERVER. Hindi automatic binabasa ng application ang bagong .env file. Huwag maglagay ng secrets sa public PHP, ZIP, README, screenshots o logs. Reload ng PHP-FPM kung kailangan matapos ang environment change; hosting owner ang gagawa.

| Key | Ilalagay |
|---|---|
| ORDESK_STOCK_MAIL_ENABLED | 0 habang setup; 1 kapag kumpleto at ready |
| ORDESK_STOCK_MAIL_TO | Inventorymanagement.2log@gmail.com |
| ORDESK_SMTP_HOST | smtp.gmail.com |
| ORDESK_SMTP_PORT | 587 |
| ORDESK_SMTP_SECURITY | tls (STARTTLS); alternative 465 + ssl |
| ORDESK_SMTP_USER | buong authorized sender Gmail address |
| ORDESK_SMTP_PASS | private Google App Password ng sender; walang tunay na credential sa package |
| ORDESK_SMTP_FROM | parehong sender Gmail address o approved sending alias |
| ORDESK_PUBLIC_BASE_URL | tunay na HTTPS ORDESK base URL, kasama ang subfolder kung mayroon; walang query/fragment/credentials |

Walang default recipient kapag hindi naka-configure; disabled by default ang feature. Ang existing ORDESK_STOCK_MANAGER_APPROVER_EMAIL ay permission identity setting, hindi delivery mailbox. Huwag itong palitan ng Gmail recipient. Hindi binabago ng patch ang existing approver configuration.

## Gmail sender setup
1. Sa owner-controlled sender Google Account, enable 2-Step Verification at gumawa ng App Password para sa ORDESK, kung pinapayagan ng account policy. Normal Google password ay huwag gamitin. Kung walang App Password option, ipa-check ang account/Workspace policy sa administrator; walang OAuth flow na idinagdag sa patch na ito.
2. Ilagay ang App Password sa private ORDESK_SMTP_PASS; user/from ang authorized sender. Huwag ipadala ang password sa chat o isama sa patch files.
3. Hosting PHP needs OpenSSL, trusted current CA certificates, DNS at outbound SMTP port access. Certificate verification stays enabled; huwag i-disable para maipilit ang sending.
4. I-configure ang tunay na HTTPS ORDESK URL at recipient. Owner enables sending at nagpapatakbo lamang ng authorized test transaction. Walang auto test-send endpoint o background resend.
5. Kapag failed: hanapin [ORDESK][stock_mail] send_failed sa private PHP log at i-check private credentials/account policy/port/CA/base URL. Hindi nilalabas ang raw SMTP response o password. Saved ang business action; walang automatic retry. Huwag magsubmit ng duplicate real request/approval para lang mag-test ng email.

## Official references / pinned dependency
- Google App Password requirements: https://support.google.com/mail/answer/185833
- Google SMTP/TLS ports: https://developers.google.com/workspace/gmail/imap/imap-smtp
- PHPMailer official repository: https://github.com/PHPMailer/PHPMailer
- Pinned release: https://github.com/PHPMailer/PHPMailer/releases/tag/v7.1.1
Only PHPMailer.php, SMTP.php, Exception.php and LGPL LICENSE are bundled from that release; SMTP AUTH LOGIN/PLAIN uses no extra OAuth dependency. Exact downloaded SHA-256 hashes are in PATCH_MANIFEST.json. No dependency installer is required on hosting.
'''
(stage/'README_FILIPINO.md').write_text(readme,encoding='utf-8')
(stage/'SMTP_CONFIGURATION_FILIPINO.md').write_text(guide,encoding='utf-8')
entries=[]
for p in sorted(stage.rglob('*')):
    if not p.is_file() or p.name=='PATCH_MANIFEST.json': continue
    name=p.relative_to(stage).as_posix()
    entry={'path':name,'action':'replace' if name in baseline else 'add','bytes':p.stat().st_size,'sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
    if name in baseline: entry['before_sha256']=baseline[name]
    if name.startswith('helpers/phpmailer/'): entry['upstream']='https://github.com/PHPMailer/PHPMailer/tree/v7.1.1'
    entries.append(entry)
(stage/'PATCH_MANIFEST.json').write_text(json.dumps({'patch':'V2.751','live_baseline':'UNVERIFIED','files':entries},indent=2),encoding='utf-8')
archive=stage.with_suffix('.zip')
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(stage.rglob('*')):
        if p.is_file(): z.write(p,p.relative_to(stage).as_posix())
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    assert len(z.namelist())==11
    for n in z.namelist():
        assert '\\' not in n and not n.startswith('/') and '..' not in Path(n).parts
        assert z.read(n)==(stage/n).read_bytes()
    for e in entries: assert hashlib.sha256(z.read(e['path'])).hexdigest()==e['sha256']
print(json.dumps({'stage':str(stage),'zip':str(archive),'entries':len(entries)+1,'sha256':hashlib.sha256(archive.read_bytes()).hexdigest()},indent=2))
