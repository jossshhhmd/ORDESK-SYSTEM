PATCH V2.737 - Branch Inventory Monitoring

Kailangan muna: V2.736 Audit Calendar staff reports at V2.725 Schedule layout, pati mga dependency nila. I-verify muna ang aktuwal na live baseline; huwag i-upload kung hindi tugma.
Walang SQL sa patch na ito. Hindi binabago ang records o ang Google Drive Excel.

1. I-backup ang live audit_calendar.php at assets/audit_calendar.css.
2. Upload assets/audit_calendar.css sa assets/, pagkatapos audit_calendar.php sa root.
3. View Page Source: hanapin ang patch-v2.737 at assets/audit_calendar.css?v=2.737. Suriin ang Last Modified at mag-hard refresh.
4. Audit Calendar > Schedule: suriin ang monitoring, assigned staff, activity, report at closed date. Ang report submission ay para sa Audit TC.
5. Rollback: ibalik ang dalawang live backup. Huwag burahin ang data.

Hindi pa napatakbo ang PHP lint dahil binlock ng Windows Application Control. Browser, authenticated roles, live data at hosting ay hindi pa verified. Huwag i-deploy hanggang makapasa ang PHP lint at ma-review ang baseline.
