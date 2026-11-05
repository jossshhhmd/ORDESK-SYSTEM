PATCH V2.783 - Head Office at Audit RD/Leave Requests
Codex | 5 Nobyembre 2026 | LOCAL/PACKAGED lamang; hindi deployed.

Kailangan muna: V2.782-compatible runtime, V2.777 daily tables at V2.688 personnel setup.
I-compare ang bawat before_sha256 at unchanged_dependencies sa manifest laban sa aktuwal na live files BAGO mag-upload. Hindi sapat ang ZIP/backup name bilang patunay ng installed baseline. Kung iba ang hashes, ihinto muna at ipa-reconcile ang baseline; huwag patungan nang bulag. Hindi kasama ang naunang packages o ibang unrelated files.

ANO ANG BAGO
- Add schedule -> Head Office activity: date, active staff, optional oras; hindi branch inventory.
- My RD/Leave Requests: sariling request, required reason, full days, today/future hanggang 31 magkakasunod na araw (inclusive).
- TC Review: Audit TC lang ang approve/reject. Required rejection reason; walang self-approval, pati acting-as. Ang TC na may sariling request ay kailangan ng ibang authorized TC; walang automatic Admin/Manager bypass.
- Approved lang ang nagiging Calendar daily activities. Pending/Rejected ay nasa request history. Private request/TC reasons ay hindi kasama sa ordinary Calendar payloads.
- Walang overwrite ng imported/manual daily activities o dated inventory assignments. Maaaring maraming imported H.O/RD dates na occupied: lumalabas ang conflict dates at walang partial save. Walang auto-replace kahit pareho ang imported RD.
- Month-only inventory assignments ay advisory, hindi hinuhulaang may exact day. Legacy inventory names na walang reviewed employee-ID assignment ay hindi ginagawang identity link. I-review muna ng TC ang legacy/unlinked schedules bago gumawa ng posibleng conflicting entry.
- Walang attachments, cancellation/edit/delete, leave balance/payroll, notification o automatic deployment sa scope na ito.

BACKUP MUNA
1. I-backup ang kasalukuyang live files at buong selected database bago SQL/upload. Itabi ang backup sa labas ng web root.
2. Piliin muna ang tamang database sa kaliwa ng phpMyAdmin. Import migrations/audit_calendar_manual_requests.sql. REQUIRED/additive ang SQL; lumilikha lang ng 3 native tables at singleton guard, walang existing-data backfill o pagbura. Huwag patakbuhin sa maling database.
3. I-verify ang lahat ng SHOW COLUMNS/SHOW INDEX outputs, 3 InnoDB tables at guard id=1. Partial/missing schema ay nagpapakita ng setup unavailable; walang runtime auto-repair. New schema na partial ay bina-block ang affected writes para hindi lumusot ang conflict checks.
4. I-upload ang 10 listed files sa parehong relative folders. Panatilihin ang folder names. Walang settings/secrets/config dump sa package.

EKSAKTONG FILES AT DESTINATION (relative sa app root)
- audit_calendar.php -> root
- audit_time_off.php -> root
- helpers/audit_calendar.php -> helpers/
- helpers/audit_calendar_daily.php -> helpers/
- helpers/audit_calendar_requests.php -> helpers/
- helpers/audit_field_view.php -> helpers/
- assets/audit_calendar.js -> assets/
- assets/audit_field_operations.js -> assets/
- assets/audit_time_off.css -> assets/
- migrations/audit_calendar_manual_requests.sql -> migrations/

Kasama rin: README.txt at PATCH_MANIFEST.json (documentation; hindi kailangang ilagay sa public web root).

PAANO I-VERIFY SA LIVE (John/manual; HINDI pa ginawa)
1. Tingnan ang Last Modified at hashes. View Page Source ng audit_calendar.php: sentinel patch-v2.783-head-office-requests; JS ?v=2.783. Bagong page audit_time_off.php: sentinel at assets/audit_time_off.css?v=2.783. Hard refresh.
2. Authorized coordinator: Add schedule -> Head Office; pumili ng free date at staff, save. Makita sa tamang staff/date; inventory totals/report closure hindi nadadagdagan. Existing occupied date ay conflict, walang overwrite.
3. Audit staff: submit RD/Leave; Pending muna at sariling history lang. Ibang Audit TC: approve o reject; approved dates lang sa Calendar. Suriin ang direct URL/POST, ordinary staff/Manager/Admin at acting-as/self-approval. Max 3 acceptance groups; huwag gumamit ng tunay na production request nang walang owner approval.

CHECKS
PASS: PHP lint sa 6 PHP files at node --check sa 2 JS; scoped diff/line-ending review. Isolated MariaDB 10.4.32, sariling port 33318/datadir sa .work lamang: 53 assertions across lifecycle/security/persistence groups; actual import commit/receipt Undo, partial H.O batch rollback at injected late-storage-failure approval rollback. Concurrent HO/decision replay passed. Native rows retained at walang unapproved request projection. Fixture server stopped, data retained.
PASS: forward-slash ZIP entries, CRC, byte/hash match sa manifest. Review ordinary staff/TC predicates used fixture role/module adapters; hindi ito real-account acceptance.
HINDI NA-TEST: browser/device/visual layout, HTTP login/session/real permission setup, actual application/live DB migration/import, actual upload/hosting, restore/rollback sa live. Hindi na-deploy o na-commit.
Graphify/vault result nasa shared project checkpoint; walang graph-freshness claim kung may pending layer.

ROLLBACK
Ibalik ang pre-upload runtime backups bilang isang matched set. Itabi ang bagong additive tables/data; huwag mag-DROP o mag-delete. Kapag may bagong requests/approved activities na, owner-reviewed maintenance/backup muna dahil hindi mababasa ng lumang runtime ang native records. Ang imported daily Undo ay para lang sa sariling import receipt, hindi rollback ng H.O/RD/Leave. I-review ang preserved requests bago mag-resume sa lumang version para hindi mawala sa visibility ang approved time off.
