PATCH V2.736 - AUDIT CALENDAR

MAHALAGA: May hindi pa na-verify na PHP syntax, database, picture upload, permissions/acting-as at concurrency. Windows Code Integrity ang humarang sa PHP sa Codex environment. Existing delete flow ay maaaring mag-iwan ng orphaned report history. Suriin at tanggapin ang mga ito bago i-upload.

Kailangan muna: existing Audit Calendar field operations V2.704 at account linking V2.705 at compatible current hosting baseline. audit_calendar.php may kasamang naunang local edits; ikumpara ang buong files sa hosting backup bago palitan. Huwag pilitin kapag hindi tugma.

1. I-backup ang database at bawat existing file sa listahan sa ibaba.
2. Piliin ang tamang ORDESK database; patakbuhin ang additive migrations/V2_736_audit_calendar_staff_reports.sql. I-verify na may InnoDB table audit_cal_staff_updates.
3. I-upload ang helpers at assets sa kaparehong paths, kasunod audit_field_api.php, at audit_calendar.php sa huli.
4. I-check View Page Source para sa ?v=2.736, file Last Modified at hard refresh. Ang patch-v2.736 sentinel ay hindi pa naidagdag.
5. I-verify ang sariling calendar, staff report at picture, TC closure, at historical Excel import. Ang import/undo ay haharang kapag maaapektuhan ang imported rows na may assignment o history.
6. Rollback: ibalik ang eksaktong backed-up runtime files. Panatilihin ang bagong table at records; huwag burahin ang history.

Mga file at destination (relative sa document root):
audit_calendar.php
audit_field_api.php
helpers/audit_calendar.php
helpers/audit_field_operations.php
helpers/audit_field_reports.php
assets/audit_calendar.js
assets/audit_field_operations.js
assets/audit_field_operations.css
migrations/V2_736_audit_calendar_staff_reports.sql
