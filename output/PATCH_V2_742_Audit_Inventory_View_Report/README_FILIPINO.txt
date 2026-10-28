PATCH V2.742 - Branch Inventory Monitoring: View report summary

Kailangan muna ang: V2.741 (Audit Inventory Table Polish).
Walang SQL. Walang bagong DB column. Walang backend/permission change.

Mga binago:
- Ang "View / Edit" ay hinati: "View report" (bubukas ng summary sa mismong page, hindi na pumupunta sa Calendar) at "Edit" (Calendar link; para lang sa may manage access).
- Summary dialog: branch, company, date, status; Report (remarks, nag-submit, oras, picture ng staff); Progress updates na may picture.
- Team Coordinator ang nakakakita ng buong report at lahat ng picture. Ang ibang staff ay sarili lang nilang notes (umiiral nang rule sa server).
- Mga user na walang field-activity access ay "View" link na lang papuntang Calendar (dating behavior).
- Esc/Close/overlay click isinasara ang dialog; bumabalik ang focus sa button.

HAKBANG:
1. I-backup ang live: audit_calendar.php, assets/audit_field_operations.js, assets/audit_field_operations.css.
2. I-upload ang tatlong file sa parehong path.
3. View Page Source ng Audit Calendar > Branch Inventory Monitoring: hanapin ang patch-v2.742 at audit_field_operations.js?v=2.742. Hard refresh.
4. Subukan (3 scenario): (a) TC/Admin acting as TC: row na may submitted report + picture > View report, may remarks, author, picture na nabubuksan; (b) row na walang report: "No report submitted yet", Esc isinasara; (c) non-TC/view-only: walang Edit, walang error na dead-end.
5. Rollback: ibalik ang tatlong backup file.

Hindi pa verified: browser/visual (thumbnail, 480px layout, focus/Esc sa totoong browser) at ang detail response laban sa live DB. Pumasa ang php -l at node --check; code-level review ng patch-tester: PASS WITH NOTES (naayos na ang dalawang note).
