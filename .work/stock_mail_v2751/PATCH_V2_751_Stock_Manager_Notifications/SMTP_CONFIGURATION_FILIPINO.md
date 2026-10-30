# SMTP configuration - Filipino guide (V2.751)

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
