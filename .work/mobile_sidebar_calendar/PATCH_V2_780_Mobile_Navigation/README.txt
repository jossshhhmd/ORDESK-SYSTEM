PATCH V2.780 - Mobile Navigation at Audit Field Calendar

Kailangan muna: V2.779-compatible local baseline; nakadepende rin ang buong files sa naunang V2.777/V2.778 changes. HINDI pa verified ang hosting baseline. Ihambing muna ang SHA-256 before values sa MANIFEST.json sa bawat live file. Kung hindi tugma, HUWAG i-upload; kailangan munang siyasatin ang pagkakaiba.
1. Mag-backup muna ng bawat live file at tiyaking maibabalik ang backup.
2. Ilagay ang sidebar.php at audit_calendar.php sa project root; ilagay ang dalawang audit_field_operations files sa assets/.
3. Walang SQL. Walang awtomatikong deployment.
4. I-verify sa View Page Source ang <!-- patch-v2.780 --> at audit_field_operations.css/js?v=2.780; tingnan ang Last Modified at mag-hard refresh.
5. Sa aktuwal na phone, subukan ang Menu/Close, sariling role, acting-as kung applicable, Calendar date at buong activity details; subukan din ang desktop. Hindi pa ito device-tested.
Rollback: ibalik ang bawat katugmang live backup at hard refresh. Huwag burahin ang ibang files.
