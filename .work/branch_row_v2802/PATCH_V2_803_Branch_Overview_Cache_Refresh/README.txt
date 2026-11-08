V2.803 Branch Overview cache refresh
Kailangan muna: V2.802. Walang SQL.
Upload audit_calendar.php sa root lamang. I-backup muna ang live PHP; ihambing ang before_sha256 sa MANIFEST, huminto kapag hindi tugma. Pagkatapos, ihambing ang after_sha256.
tasks/calendar-kpi-ui/ui.test.cjs: development checkout lamang. README at MANIFEST: gabay, hindi upload.
Naka-upload na ang fixed CSS: fresh public query matches local V2.802 SHA256. Ang ?v=2.802 ay stale sa Cloudflare HIT kaya bagong query ?v=2.803 ang gamit.
Paano i-verify sa live: View Page Source -> canonical CSS ?v=2.803 at <!-- patch-v2.803-branch-overview-cache-refresh -->; tingnan ang Last Modified ng root PHP; Ctrl+F5. Kung lumang PHP link pa rin ang source, purge page cache sa CloudPanel/Cloudflare.
Rollback: ibalik ang sariling PHP backup. Walang deployment/commit dito. Browser/phone/live visual result hindi verified.
