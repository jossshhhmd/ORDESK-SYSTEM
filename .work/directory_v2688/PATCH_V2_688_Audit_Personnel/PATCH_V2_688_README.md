# PATCH V2.688 — Audit Directory at Audit personnel

Kailangan muna: **V2.686 Team Coordinator / Audit Directory**, kasama ang kumpletong V2.683 base nito. Ang huling kumpirmadong live version sa NEXT.md ay V2.683; hindi nangangahulugang deployed na ang V2.686. I-install muna ang prerequisite kung wala pa. Hindi kailangan ang hiwalay na Sentry V2.687 package. Walang live deployment na ginawa sa task na ito.

## Ano ang binago
- Audit Directory dropdown: Dashboard (default), Directory, My Audit Team. Hindi binago ang Home `dashboard.php`.
- Manpower: isang bilang bawat Directory employee; kasama ang walang account. Active breakdown per Position; walang join sa login accounts o assignments para sa counts. Ang Active Manpower at ACTIVE ay parehong bilang at hindi idinadagdag sa isa't isa. Walang hinulaang historical trend.
- Remarks para sa lahat ng status; retained ang existing notes at personal information. ACTIVE / RESIGN / AWOL / TRANSFER; hindi required ang resignation date para sa AWOL / TRANSFER. Position at Job Assignment ay hiwalay sa system Role.
- TC / MANAGER na AUDIT department lang ang puwedeng mag-manage, ayon sa effective workspace session. Hindi binubuksan ng custom access o admin actor ang isang HR Manager/Staff workspace. Direct System Admin remains under the existing policy: gumamit ng Audit TC/Manager workspace para sa Directory; privileged roles are managed in User Control.
- Explicit account create/link sa My Audit Team gamit ang Employee Code; permanent employee_id/user_id link pagkatapos ng match. Staff / AUDIT lang ang puwedeng i-create/manage dito, hindi sarili, TC, Manager o Admin. Explicit confirmation ang paglalagay ng Employee Code sa isang dating account na wala pang code; hindi hinuhulaan mula sa pangalan. Walang automatic account creation/link mula sa import.
- RESIGN / AWOL / TRANSFER disables linked accounts at binabago ang access epoch. Login at susunod na authenticated page/AJAX ay blocked, pati held sessions matapos mag-reactivate. Returning ACTIVE does not enable the account; explicit Reactivate sa My Audit Team ang kailangan.
- Calendar selectors, personnel chips at auditor filters: ACTIVE Directory IDs lang, kahit walang login. Historical names stay in schedules/reports; hindi sila ginagawang current employee identities. Pag-edit ng lumang schedule: keep historical assignment ang default; kailangang explicit Replace para palitan gamit ang current IDs.
- Local Directory was empty; walang personnel conflict at walang binurang Directory employee. Lahat ng 723 existing Calendar records at import/history logs/settings ay preserved. Walang destructive reset sa migration o page load.
- Profile JD: eksaktong source rows ng JOB DESCRIPTION. Coordinator: 32 duty rows; Specialist Inventory: 11; Specialist Adjustment: 10; Staff: 11; tig-3 primary functions. Iisang Audit Specialist Position. Hindi pinunan ang blank source cells at hindi pinaghalo ang duties. Existing unassigned records remain editable.

## Eksaktong files at destinations
Relative sa project root ang lahat. Panatilihin ang folders; huwag i-flatten ang helpers/.

| File | Destination folder | Gagawin |
|---|---|---|
| `audit_directory.php` | `root/` | Palitan |
| `audit_team.php` | `root/` | Palitan |
| `audit_calendar.php` | `root/` | Palitan |
| `profile.php` | `root/` | Palitan |
| `login.php` | `root/` | Palitan |
| `sidebar.php` | `root/` | Palitan |
| `dashboard_prefs.php` | `root/` | Palitan |
| `dashboard_report_authorize.php` | `root/` | Palitan |
| `helpers/access.php` | `helpers/` | Palitan |
| `helpers/audit_directory.php` | `helpers/` | Palitan |
| `helpers/audit_personnel.php` | `helpers/` | Bago |
| `helpers/personnel_access.php` | `helpers/` | Bago |
| `helpers/admin_user_control.php` | `helpers/` | Palitan |
| `helpers/audit_calendar.php` | `helpers/` | Palitan |
| `helpers/audit_directory_dashboard.php` | `helpers/` | Bago |
| `helpers/dashboard_report_export.php` | `helpers/` | Palitan |
| `assets/audit_personnel.js` | `assets/` | Bago |
| `assets/audit_personnel.css` | `assets/` | Bago |
| `assets/audit_calendar.js` | `assets/` | Palitan |
| `config/audit_job_descriptions.json` | `config/` | Bago |
| `migrations/V2_688_audit_personnel.php` | `migrations/` | Bago |
| `assets/dashboard_report_export.js` | `assets/` | Dependency |
| `assets/dashboard_report_export.css` | `assets/` | Dependency |
| `assets/dashboard_prefs.js` | `assets/` | Dependency |
| `helpers/dashboard_prefs.php` | `helpers/` | Dependency |

Kasamang dokumento: `PATCH_V2_688_README.md`, `VERIFICATION.md`, `CONTENTS.txt`, `PATCH_MANIFEST.json`. Kung hindi naisulat ang active vault, kasama rin ang `VAULT_NOTE_V2_688.md` at `VAULT_UPDATE_STATUS.json`.
Ang apat na Dependency files ay kasalukuyang shared report/preferences engine: kailangan ng bagong dashboard at ng kaparehong preview/download path. Hindi kasama ang unrelated modules, Sentry SDK, .env, password, database dump, workbook personnel, fixtures o backups. Vendor libraries at ibang hindi binagong runtime files ay galing sa prerequisite V2.686/V2.683 installation.

## Backup-first upload at migration
1. I-schedule ang maintenance window. I-backup ang database at bawat kasalukuyang live file sa table sa itaas, isang file sa parehong relative path. Huwag isama ang credentials o backup dump sa ZIP/public downloads.
2. I-extract ang ZIP sa sariling computer. Sa project root ng hosting, ilagay muna ang bagong `helpers/personnel_access.php`, `helpers/audit_personnel.php` at `config/audit_job_descriptions.json`. Ilagay ang natitirang helpers/, assets/ at migrations/ ayon sa table; saka ang root PHP files, isa-isa. Huwag folder drag-and-drop na nagfa-flatten ng helpers/. Panatilihing naka-maintenance hanggang kumpleto ang migration.
3. May **required additive schema/data migration**, hindi ito optional. Walang hiwalay na SQL import: ang exact checked SQL ay nasa CLI script `migrations/V2_688_audit_personnel.php`. Walang kusang migration/reset sa ordinaryong page load. Tiyaking tama ang ORDESK_DB_NAME/config database bago mag-run; huwag hulaan ang pangalan ng live database.
4. Mula sa hosting project root, patakbuhin: `php migrations/V2_688_audit_personnel.php --apply`. Kailangan ng SELECT/CREATE/ALTER/INDEX/INSERT privileges at writable `_codex_backups/`. Gumagawa muna ito ng recoverable affected-table snapshot na `restore.sql` sa `_codex_backups/V2.688_data_<timestamp>/` bago anumang DDL. Kapag pumalya ang backup, hindi itutuloy ang schema. Additive/idempotent: directory.position/job_assignment; pinalawak na existing status_remarks; users.employee_code UNIQUE nullable; audit_personnel_links; audit_cal_personnel_assignments; audit_personnel_schema version 2688. Hindi nito binabago ang employment status, account role, schedules o existing personal data.
5. I-verify ang output na `V2.688 schema installed`, backup location, at SQL checks sa tamang database: `SHOW COLUMNS FROM audit_directory;`, `SHOW COLUMNS FROM users LIKE 'employee_code';`, `SHOW INDEX FROM users WHERE Key_name='uq_personnel_employee_code';`, `SELECT * FROM audit_personnel_schema WHERE version=2688;`. May `position`, `job_assignment` at widened `status_remarks`; existing Position/Assignment remain blank. Walang sample personnel na auto-import.
6. Sa ibang installation, i-review muna ang kasalukuyang ACTIVE Directory rows. Kung sila ang lumang roster na ayaw isama, huwag silang burahin o basta palitan ng status: kailangan ng konkretong pag-review/paglilinaw. Automatic na gagamitin ng Calendar ang lahat ng ACTIVE Directory employees.
7. Buksan ang Audit Directory gamit ang authorized Audit TC / Audit Manager workspace. Hindi awtomatikong magkakaroon ng TC/Manager role ang employee dahil sa Position. Sundan ang User Control policy para sa privileged accounts.

## Personnel Excel: supported template
Hiwalay na personnel Excel ang gagamitin; **hindi personnel import ang #04_DIRECTORY.xlsx sa task na ito**. JD reference lang ang binasa mula rito.
File: `.xlsx`, hanggang 5MB; sheet **AUDIT DIRECTORY**; headers sa row 1; max 3,000 nonblank rows. Required headers/values: **EMPLOYEE CODE**, **NAME**. Optional headers: **BIRTH DATE**, **MOBILE NUMBER**, **PERMANENT ADDRESS**, **PRESENT ADDRESS**, **DATE HIRED**, **PERSONAL EMAIL**, **COMPANY EMAIL**, **STATUS**, **RESIGNATION DATE**, **REMARKS**, **POSITION**, **JOB ASSIGNMENT**. Recognized din ang lumang STATUS NOTE (RESIGN ONLY) header. Date: yyyy-mm-dd / mm/dd/yyyy / Excel date. Status: ACTIVE, RESIGN, AWOL, TRANSFER; legacy FORCE RESIGN text ay retained bilang Remarks.
Position: Audit Team Coordinator / Audit Specialist / Audit Staff. Assignment labels o keys: Coordination (`coordinator`), Inventory (`inventory`), Adjustment (`adjustment`), Field Audit (`staff`). Dapat tugma sa Position; maaaring manatiling blank ang assignment, walang guessing.
Preview muna: New, Update, No change, Errors kasama ang duplicate Employee Code/invalid rows. Confirm reclassifies under transaction; errors are skipped. Employee Code ang merge key. Blank optional import cells keep existing values; manual Edit lang ang para tahasang mag-clear. I-review ang Position at Assignment combination sa preview. Walang account creation; status changes use the same disabling rules. Directory CSV export includes all 14 fields, including Remarks, Position and Assignment; save as .xlsx with the required sheet/header if reusing it for import.

## Paano i-verify sa live
- Last Modified/size/hash ng bawat target file ay dapat tumugma sa PATCH_MANIFEST.json; file timestamps alone are not proof.
- View Page Source: `<!-- patch-v2.688 -->` sa Directory/Team/Calendar/Profile; sidebar dropdown marker. Directory: `assets/audit_personnel.js?v=2.688` at CSS `?v=2.688`; Calendar: `assets/audit_calendar.js?v=2.688`. Hard refresh pagkatapos ma-verify ang paths/files.
- Sa Audit Directory default Dashboard, ikumpara ang counts sa Directory records, kasama ang walang account. I-check ang Position/Assignment sa sariling linked employee profile, desktop at mobile.
- Sa Calendar: tamang ACTIVE roster/empty state, walang legacy personnel chips. Lumang event/report names are display history only. Hindi puwedeng i-map sa bagong employee gamit ang pangalan.
- Sundan ang tatlong scenarios sa VERIFICATION.md sa controlled test accounts; huwag baguhin ang totoong personnel para lang mag-test. Verify GET, POST at AJAX at effective acting roles.
- Dashboard Download Report uses the existing shared PDF/PNG/Excel path; graphical preview/export, all slides, chart labels/font/fill/overflow and saved colors still require browser verification. Hindi naka-claim na visual-pass.

## Rollback
I-maintenance muna. Ibalik ang eksaktong backed-up files sa parehong paths; panatilihin ang additive tables/columns para hindi mawala ang bagong personnel/history. File rollback returns the previous application behavior. Para sa agarang database rollback bago may bagong production writes, piliin muna ang original database at i-restore ang generated `restore.sql` mula sa matching backup. Recovery-only ang DROP/INSERT statements sa snapshot; hindi sila pinapatakbo ng migration. Kung may bagong writes na pagkatapos, huwag basta full-restore: i-reconcile muna para hindi mawala ang bagong schedules/logs. Walang data reset na isinagawa sa task na ito.

## Verification limits
Basahin ang VERIFICATION.md. Totoong JD workbook extraction at 3 isolated synthetic HTTP scenarios ang nagawa. Walang available na authenticated local browser tab; walang screenshots. Walang ibinigay na hiwalay na personnel Excel, kaya hindi na-test ang actual personnel file/upload picker. Hindi na-test ang browser JS interactions, mobile rendering, actual preview/download formats, hosting PHP/DB privileges, live migration o live users. Walang live upload/deployment.
