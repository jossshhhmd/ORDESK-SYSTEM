ORDESK V2.718 - Audit Directory period picker

Kailangan muna: V2.714, kasama ang lahat ng mas naunang Audit Directory prerequisites nito.
Hindi kailangan ang V2.717 Barcode patch para sa feature na ito.
Huling owner-confirmed live ayon sa NEXT.md: V2.683; hiwalay ang confirmed V2.700 Barcode.
Hindi standalone/cumulative ang package. Huwag ipilit sa hosting na wala pang Directory prerequisites.
Walang SQL. Walang migration, bagong endpoint, pagbabago sa role guard o employee-record update.
Existing per-user dashboard preferences lamang ang sini-save ng mga controls.

ANO ANG BINAGO
Employee Status Report, Employment Duration at Active Manpower by Position:
Monthly / Quarterly / Yearly at Compare periods checkbox chips, All/Clear.
Default Monthly/All; All = lahat ng available periods, Clear = walang period.
Bawat period ay may sariling as-of: period end; current period = today; future disabled.
Pinapanatili/mine-migrate ang lumang chart/position/color/display preferences.
Download Report at Filtered CSV ay gumagamit ng parehong napiling periods at settings.
Kapag hindi kasya sa report, coordinated ang period/category chart at table continuations; hiwalay ang page subtotal at full-selection totals.
Ang Headcount at ACTIVE populations ay snapshots; cross-period sums ay hindi unique employees.
Tenure history: approximation gamit ang current status at recorded exit dates; hindi nire-reconstruct ang returns to Active.

MGA FILE AT TAMANG LAGAYAN
1. audit_directory.php -> root/audit_directory.php
2. assets/audit_directory_insights.js -> assets/audit_directory_insights.js
3. assets/audit_directory.css -> assets/audit_directory.css
4. assets/dashboard_report_export.js -> assets/dashboard_report_export.js
5. helpers/audit_directory_insights.php -> helpers/audit_directory_insights.php
6. helpers/audit_directory_dashboard.php -> helpers/audit_directory_dashboard.php
README.txt at PATCH_MANIFEST.json ay gabay/verification; hindi kailangang i-upload.
Local before-edit backup: _codex_backups/V2.718_20261027/, parehong relative paths.

BACKUP MUNA / UPLOAD
1. Suriin ang hosting prerequisite at i-backup ang anim na kasalukuyang hosting files.
2. I-upload muna ang helpers at assets, saka audit_directory.php. Panatilihin ang paths/case.
3. Si John ang mag-upload; walang automatic deployment o production data change.
4. Rollback: ibalik ang anim na hosting backups, assets/helpers muna, page caller sa huli.

PAANO I-VERIFY SA LIVE (SI JOHN)
1. Buksan ang Audit Directory dashboard; View Page Source: <!-- patch-v2.718 -->.
2. Hanapin ang ?v=2.718 sa audit_directory.css, audit_directory_insights.js at dashboard_report_export.js.
3. Suriin ang Last Modified at SHA256 laban sa PATCH_MANIFEST.json; hard refresh (Ctrl+F5).
4. Status: Quarterly Q1+Q3 at Yearly; All/Clear; reload at lumang preferences.
5. Position/Duration: parehong 3 months; scoped Position/Hire filters; current/future dates.
6. I-download ang report (PPTX/PDF/PNG): parehong periods, data, chart, kulay, labels, sort at Total; tingnan ang overflow.
7. I-check ang direct effective user at System Admin acting-as; hindi binago ang guards.

VERIFICATION STATUS
PASS WITH NOTES: php -l (3 PHP), node --check (2 JS), static period/data/export review (hanggang 3 scenarios).
Na-correct ang dense horizontal export pagination; limited recheck ng dalawang JS at export path ay pumasa.
Preserved ang original LF/CRLF bawat file; may backup ang anim na runtime files; walang bagong !important.
Forward-slash ZIP paths at source/manifest/ZIP SHA256 ay chine-check ng packaging script.
Detalye at native child IDs: katabing CHECK_RESULTS.md at PIPELINE.txt sa staging delivery.
Walang browser/UI test, real-data validation, authenticated acting-as test, actual PPTX/PDF/PNG render o live acceptance.
Hindi patunay ng deployment ang syntax/static/ZIP checks.

DESKTOP / VAULT
Ang coding session ay may write access sa repository lamang.
Ang package at vault-update payloads ay staged sa .work/V2.718_delivery.
Sa normal na PowerShell, patakbuhin ang apply_desktop_and_vault.ps1 mula sa folder na iyon.
Kokopyahin nito ang folder+ZIP sa Desktop at ilalapat ang plan/NEXT/patch-history/INDEX/standing-rule notes.
Delivery/docs copy lang iyon; hindi hosting deployment. Hindi pa na-update ang canonical vault hangga't hindi iyon pinatakbo.
