PATCH V2.740 - Branch Inventory Monitoring: latest first, 20 rows per page, no horizontal scroll

Kailangan muna ang: V2.739 (Audit Dashboard Tabs), na-deploy na.
Walang SQL. Walang bagong DB column.

Mga binago:
- Naka-sort na latest inventory date muna (default). May toggle na "Latest first / Oldest first". Laging nasa dulo ang mga row na walang date.
- 20 rows per page; may Previous / Next at "Page x of y". Dala ng pager ang filters at sort. Tuloy ang numbering ng No.
- Walang horizontal scrollbar sa desktop: fixed layout, 14 columns. Tinanggal ang "Month" column (nasa Inventory date na ang buwan) at inilipat ang Store/Kiosk bilang maliit na text sa ilalim ng Branch. Sa lapad na 1100px pababa, may scroll pa rin.
- Sumusunod sa napiling sort ang Export Excel (CSV).

HAKBANG:
1. I-backup ang live: audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar.css.
2. I-upload: audit_calendar.php (root), helpers/audit_calendar.php, assets/audit_calendar.css.
3. View Page Source ng Audit Calendar > Branch Inventory Monitoring: hanapin ang patch-v2.739 at audit_calendar.css?v=2.740. Mag-hard refresh.
4. Subukan (3 scenario): (a) pinakabagong inventory date ang nasa itaas, at gumagana ang Oldest first; (b) 20 rows lang, gumagana ang Next/Previous at nananatili ang filters at sort; (c) walang horizontal scrollbar sa desktop, at tugma ang order ng Export Excel (CSV).
5. Rollback: ibalik ang tatlong backup file.

Hindi pa verified: browser/visual (kung kasya talaga ang 14 columns, 125% zoom, phone) at "System Admin acting as" sa runtime. Lumipas ang php -l at test ng sort logic.
