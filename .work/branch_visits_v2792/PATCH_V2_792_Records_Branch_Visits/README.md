# V2.792 — Recorded branch visits sa Records

Kailangan muna: V2.791-compatible Audit Calendar at eksaktong before_sha256 at unchanged_dependencies sa PATCH_MANIFEST.json. Hindi sapat ang version label. Local baseline verified sa V2.791 package; HINDI verified ang hosting baseline. STOP kapag may hash mismatch at ipa-reconcile muna ang source.

## Eksaktong upload
- audit_calendar.php -> root
- helpers/audit_calendar.php -> helpers/
- assets/audit_calendar_kpi_ui.css -> assets/
- README.md at PATCH_MANIFEST.json -> delivery reference lamang; hindi kailangan i-public upload.
Walang SQL, migration, data write, bagong dependency, permission o payment change. Walang deployment na ginawa ni Codex. Latest-task-only ito; hindi cumulative.

## Naidagdag
Sa Records branch details: personal Recorded visits para sa labelled month/quarter, secondary period count, Last recorded visit at View visit dates na may source inventory ids. Iisang start date = isang visit kahit maraming company/records. Isang continuous multi-day inventory = isang visit pagkatapos lumipas ang end date. Actual start date ang month/quarter, hindi imported period/year label. Independent ang personal counts sa card filters/status/pagination; ang filters ay pumipili pa rin ng visible branch cards. Team KPIs at report statuses hindi binago.
Verified effective user's physical assignments lang, kasama ang System Admin acting as that linked user. Reporting-only/hindi sariling assignments hindi kasama. Nawawalang account link, hindi linked na historical physical assignment o query failure = Unavailable, hindi guessed zero. Walang team-count fallback. Current non-coordinator Audit access remains My Schedule only; walang permission grant sa Records.
Base sa lumipas na inventory schedules ang count, HINDI confirmed actual attendance. Future/ongoing/invalid dates hindi kasama; current-day end date hindi pa elapsed. Historical cards may explicit month/quarter/year. Unlinked history can make only the affected period Unavailable.
Tailwind 4.3.4, daisyUI 5.7.50, Alpine 3.17.5 reused. Existing Alpine Expand/Collapse includes visit dates; native details works without JS. Scoped compiled CSS lang; walang Node/npm/CDN/build na kailangan sa hosting.

## Backup, hash check at manual apply
1. I-download/backup muna ang tatlong hosting files at ihambing sa before_sha256 gamit ang Get-FileHash -Algorithm SHA256 <downloaded-file>. Ihambing din ang unchanged_dependencies. STOP sa mismatch; huwag i-overwrite ang bagong hosting work.
2. Kapag eksaktong tugma: manual upload ang helpers/audit_calendar.php at CSS, saka audit_calendar.php. Walang SQL na irurun. Huwag mag-delete ng files o palitan ang DB.
3. Rollback: restore nang sabay ang sariling backup ng parehong tatlong files. Walang data restore/migration undo. Hindi na-test ang hosting restore.

## Paano i-verify sa live — owner, hanggang 3 grupo
1. Records -> open KPI details: View Page Source para sa patch-v2.792-branch-visits at audit_calendar_kpi_ui.css?v=2.792; tingnan Last Modified at hard refresh. Gamitin ang verified linked effective account; kung wala, dapat Unavailable.
2. Ihambing ang distinct start dates/source ids sa selected branch. Same-day duplicate records at continuous range once lang; check monthly/quarterly/historical labels at future/ongoing exclusion. Team KPI unchanged; source/filter scope note visible.
3. Desktop/phone: primary count, secondary context, latest date, native disclosure, keyboard focus at Expand/Collapse page; compare own physical vs reporting-only and Unavailable vs zero. Owner pa ang visual at live-data acceptance.

## Lokal na ebidensya at limitasyon
PASS PHP lint (runtime/tests), node --check, 43 personal assertions in 3 scenario groups with prepared-read stub, 169 existing cadence/detail assertions, 3 panel-render groups, compiled CSS/isolation/bulk checks at 21 focus cases. Initial missing normalizer dependency in isolated test fixed, failed checks rerun PASS. Scoped diff/newline/dependency hashes at ZIP CRC/path/hash checks PASS.
HINDI ginawa: browser/real phone, keyboard/screen-reader/axe, HTTP, real DB query/performance, hosting hash/upload/deployment, live acceptance o restore. Synthetic SQL stub at static markup ay hindi proof ng real SQL execution o visual acceptance.
Local authored source: tools/calendar-kpi-ui/input.css; tests: tasks/calendar-branch-visits/visits.test.php at updated tasks/calendar-kpi-ui/ui.test.php/ui.test.cjs. Hindi kasama ang build source/tests/node_modules sa hosting ZIP.
