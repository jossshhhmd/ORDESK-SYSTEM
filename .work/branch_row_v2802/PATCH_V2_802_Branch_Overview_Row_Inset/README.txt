PATCH V2.802 - Branch Overview row inset
Kailangan muna: V2.801. Walang SQL.
Ayos: Code badge at History ay may tamang pagitan sa row border at aligned sa header; compact at desktop padding ay hindi na natatalo ng legacy summary CSS.

Mga file at paglalagyan:
1. audit_calendar.php -> root ng ORDESK.
2. assets/audit_calendar_kpi_ui.css -> assets/, parehong filename, overwrite; huwag palitan ang pangalan.
3. tools/calendar-kpi-ui/input.css -> kaparehong path sa development checkout lamang.
4. tasks/calendar-kpi-ui/ui.test.cjs -> kaparehong path sa development checkout lamang.
5. README.txt at MANIFEST.json -> gabay, hindi kailangang i-upload.

Bago mag-upload:
- I-backup ang kasalukuyang root PHP at assets CSS. Ihambing ang SHA256 sa before_sha256 ng MANIFEST.json (PowerShell: Get-FileHash -Algorithm SHA256 -LiteralPath <file>).
- Kapag hindi tugma ang baseline, huminto muna; huwag ipatong sa hindi kilalang version.
- I-upload ang #1 at #2 lamang; buong file ang ipalit. Ihambing sa after_sha256 pagkatapos.

Paano i-verify sa live:
- View Page Source sa Branch Overview: assets/audit_calendar_kpi_ui.css?v=2.802 at sentinel <!-- patch-v2.802-branch-overview-row-inset -->.
- Tingnan ang Last Modified ng dalawang uploaded file; hard refresh (Ctrl+F5). Kung stale pa rin, i-purge ang kaukulang CloudPanel/Cloudflare cache.
- Desktop: Code badge may 16px inset at naka-align sa Code heading; History may right inset; header/row columns pareho.
- Phone: walang dikit sa gilid, labeled cards at History disclosure ay gumagana pa rin.

Rollback: ibalik ang sariling backup ng dalawang upload file nang sabay; hard refresh.
PASS lokal: build, php -l, node --check, static UI assertions, scoped diff/line endings, git diff --check; Alpine unchanged.
Hindi nasubukan: browser/phone/live hosting. Walang deployment o commit. Graphify pending dahil sa execution policy.
