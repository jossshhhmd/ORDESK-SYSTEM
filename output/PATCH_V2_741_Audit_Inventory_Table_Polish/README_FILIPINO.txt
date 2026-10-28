PATCH V2.741 - Branch Inventory Monitoring table UI/UX polish

Kailangan muna ang: V2.740 (Audit Inventory Sort Pages).
Walang SQL. Walang bagong DB column. Presentation lang.

Mga binago:
- Header ng table: light blue (kapareho ng ibang table ng system), hindi na dark navy.
- 14 columns -> 11. Ang Area, Outlet type at Branch status ay nasa maliit na linya sa ilalim ng Branch.
- Ang "View / Edit" ay buo na (nasa loob ng Activity / report cell), hindi na putol.
- Activity / report: pill, Report submitted (may dot), at bawat tao sa sariling linya.
- Row separators, zebra at hover. Ang "Live system records" ay nasa ilalim ng title.

HAKBANG:
1. I-backup ang live: audit_calendar.php, assets/audit_calendar.css.
2. I-upload ang dalawang file sa parehong path.
3. View Page Source ng Audit Calendar: hanapin ang patch-v2.741 at audit_calendar.css?v=2.741. Hard refresh.
4. Subukan (3 scenario): (a) desktop: light blue header, buo ang View / Edit; (b) row na maraming tao sa Activity: nababasa, walang overlap; (c) 1100px pababa: may horizontal scroll, walang overlap.
5. Rollback: ibalik ang dalawang backup file.

Hindi pa verified: browser/visual (lapad sa 125% zoom, phone). Lumipas ang php -l.
