from pathlib import Path
import json,shutil,hashlib,zipfile,subprocess,re,datetime
ROOT=Path(__file__).resolve().parents[2];W=Path(__file__).parent
NAME='PATCH_V2_689_Audit_Personnel_Complete';DESKTOP=Path(r'C:\Users\John Joshua\Desktop');OUT=DESKTOP/NAME
CHANGED=json.loads((W/'changed.json').read_text())
OLD=[p.strip() for p in (W.parent/'directory_v2688/final_files.txt').read_text(encoding='utf-8-sig').splitlines() if p.strip()]
EXTRA=['assets/charges_dashboard.css','assets/charges_overview.css','assets/charges_graph_options.css','assets/dashboard_kpi.css','assets/dashboard_table_totals.js']
FILES=sorted(set(CHANGED+OLD+EXTRA));SQL='migrations/V2_688_audit_personnel_update.sql'
assert len(json.loads((W/'verification.json').read_text()))==3
assert all(x['result']=='PASS' for x in json.loads((W/'verification.json').read_text()))
assert json.loads((W/'dom_verification.json').read_text())['result']=='PASS'
assert json.loads((W/'export_endpoint_verification.json').read_text())['result']=='PASS'
PHP=r'C:\xampp\php\php.exe';lint=[]
for rel in FILES:
 if rel.endswith('.php'):cmd=[PHP,'-l',str(ROOT/rel)]
 elif rel.endswith('.js'):cmd=['node','--check',str(ROOT/rel)]
 else:continue
 result=subprocess.run(cmd,capture_output=True,text=True);assert result.returncode==0,(rel,result.stdout,result.stderr);lint.append({'file':rel,'check':'php -l' if rel.endswith('.php') else 'node --check','result':'PASS'})
(W/'syntax.json').write_text(json.dumps(lint,indent=2))
OUT.mkdir(exist_ok=False)
for rel in FILES:
 dest=OUT/rel;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(ROOT/rel,dest)
rows='\n'.join('| `'+f+'` | `'+(f.rsplit('/',1)[0]+'/' if '/'in f else 'root/')+'` | '+('Binago sa V2.689' if f in CHANGED else 'Kinakailangang runtime dependency; kasalukuyang local copy')+' |' for f in FILES)
readme='''# PATCH V2.689 — Audit Directory / Audit personnel

Kailangan muna: **V2.686 Team Coordinator / Audit Directory over V2.683 base**. Hindi kailangan ang V2.688 application ZIP o hiwalay nitong SQL ZIP: kasama rito ang buong kinakailangang V2.688 personnel runtime at corrected SQL. Puwede sa wala pa, partial, o installed na V2.688 schema. Hindi kasama ang unrelated cumulative patches o Sentry SDK.
Huling confirmed live sa vault: V2.683. Local implementation at verification lang; **walang live upload, production SQL import, o confirmed live recovery**.

## Resulta
- Audit Directory dropdown: Dashboard (default), Directory, My Audit Team. Walang pagbabago sa Home dashboard.
- Directory employees ang source ng manpower at ACTIVE Calendar roster; kasama ang walang account, isang count bawat employee. Active Manpower at ACTIVE ay parehong population; walang pinagsamang KPI grand total o fabricated historical trend.
- ACTIVE / RESIGN / AWOL / TRANSFER; Remarks sa lahat ng status, preserved personal fields/Employee Code. Position / Job Assignment ay hiwalay sa system role.
- Existing V2.688 explicit Employee Code create/link workflow, unique stable employee/user links, Staff/AUDIT-only account management, approved Audit TC/Manager/effective-role guards at logs ay retained.
- RESIGN/AWOL/TRANSFER disable linked account; login at existing sessions blocked sa next page/AJAX. Returning ACTIVE does not enable; explicit Reactivate needs linked ACTIVE employee. Walang employee/account deletion.
- Calendar chips/filters/new assignment selectors use ACTIVE Directory IDs; historical names/schedules/reports/imports/logs retained. Explicit Replace lang ang nagpapalit sa historical assignment; walang name-only matching.
- English ang affected UI/setup errors/profile/empty states. Exact Calendar empty state: “No audit personnel yet. Add or import employees in Audit Directory.”
- Dashboard now reuses Charges CSS, graph renderer/3D styles/options, per-user server preferences at shared export collector/stage. Naayos ang missing export allowlist at report-root registration para sa multi-class wrappers. Ang ibang dashboard callers ay asset-version bump lang.
- JOB DESCRIPTION reference verified read-only: Coordination 32 duty rows, Inventory 11, Adjustment 10, Field Audit 11, tig-3 primary functions; eksakto ang source fields/blank cells. Iisang Audit Specialist Position, hiwalay ang Inventory at Adjustment. Walang personnel import mula sa reference workbook.

## Eksaktong application files at destinations
Relative sa ORDESK project root ang lahat. **Huwag i-flatten ang helpers/, assets/, config/, migrations/**. Ang hindi binagong dependency files ay kailangan dahil hindi confirmed na deployed ang V2.688; current local copies ang kasama, hindi nirestore mula sa lumang ZIP.

| File | Destination | Dahilan |
|---|---|---|
'''+rows+'''

`CONTENTS.txt` ang eksaktong ZIP inventory; `PATCH_MANIFEST.json` ang bytes at SHA-256 ng bawat payload/document file (hindi isinasama ang sariling hash ng manifest). `VERIFICATION.md` ang tests at limits.

## Installation order: maintenance, private backups, SQL, files, verify
1. I-maintenance muna ang live app para walang personnel edits/logins habang may partial upload o DDL. Huwag mag-edit ng production employees para lang mag-test.
2. **Tukuyin ang tamang database:** basahin nang pribado ang hosting app configuration/environment `ORDESK_DB_NAME` at fallback sa `config/database.php`. Huwag i-post o isama ang credentials sa screenshot/ZIP/vault. Sa phpMyAdmin, i-click ang kaparehong database sa kaliwa. Run `SELECT DATABASE();` at tingnan na ang schema ay may ORDESK `users` at existing business tables. Huwag hulaan ang database name mula sa localhost. Walang hardcoded production database sa SQL.
3. **Recovery copy:** sa napiling live database, Export → Custom → lahat ng tables → SQL, kasama ang structure at data → Go. Itago ang download sa pribadong folder sa computer o secure hosting backup, **hindi sa public_html/project/web-accessible folder**. I-backup din ang bawat existing target file sa table sa itaas, sa private recovery folder, bago Copy/Paste overwrite. Walang database dump o credentials sa package.
4. **Import ang eksaktong SQL:** phpMyAdmin → tiyaking napili pa rin ang database → Import → piliin ang `migrations/V2_688_audit_personnel_update.sql` mula sa extracted package → Go. Ito ang corrected canonical V2.688 schema update para sa V2.689 app, kapalit ng lumang hiwalay na V2.688 SQL delivery. Update lang ito, **hindi full database replacement**. Hindi ito nag-i-import ng sample personnel, nag-aactivate ng accounts, naglilink, o naglilinis ng historical data.
5. Success: may `Preflight passed` at **`V2.688 schema ready for V2.689 application`** sa final result, required columns/indexes sa kasamang verification queries, at version **2688** sa `audit_personnel_schema`. Sadyang 2688 pa rin ang schema marker; walang parallel 2689 migration path. Kapag installed na, ligtas ulitin: completion timestamp at existing records remain intact.
6. **Kapag may error / STOP / INCOMPLETE:** huwag ituloy ang normal operations o mag-delete ng duplicates. Itabi ang error text/query at selected database name (walang credentials/personnel dump); panatilihin ang maintenance. Duplicate Employee Codes/links ay nirereport at bina-block ang feature DDL; dapat i-review ang authoritative records bago ayusin, hindi awtomatikong i-rewrite. Nonempty partial tables na kulang ang identity columns, maling/narrow columns o maling unique index ay hindi tinatanggap bilang complete. Ayusin ang sanhi/permissions kasama ang administrator, saka ulitin ang parehong SQL. Kung may DDL error, maaaring additive partial schema ang naiwan; walang successful-install claim hangga't hindi pumapasa ang final schema checks. Huwag mag-import ng complete localhost database.
7. **Files:** ihanda ang folder structure; kopyahin muna `config/audit_job_descriptions.json`, `helpers/personnel_access.php`, `helpers/audit_personnel_schema.php`, `helpers/audit_personnel.php`; saka ang ibang helpers, assets at root PHP, **isang file bawat destination sa table**. Root PHP ang huli. SQL can be imported directly from your computer; no need to publish it. Kung gagamit ng optional CLI, kailangan ang SQL file sa migrations/. Bagong files: create; existing: Copy/Paste overwrite pagkatapos ng backup. Walang folder drag-and-drop na nagfa-flatten ng paths.
8. **SQL replaces CLI:** oo, sapat ang successful phpMyAdmin import; huwag nang patakbuhin ang CLI. Optional compatibility command lang: `php migrations/V2_688_audit_personnel.php --apply --backup-confirmed`, gamit ang tamang configured database at private backup na ginawa mo na. Parehong SQL file lang ang pinapatakbo nito; wala nang automatic dump sa public project root. Kailangan ng SELECT/CREATE/ALTER/INDEX/INSERT privileges. Wala itong sariling credentials o hardcoded DB name.
9. **Bago buksan ang roster:** i-review ang existing ACTIVE Directory records sa live. Lahat ng ACTIVE records ay magiging selectable, kahit walang account. Sa local ay 0 original employees kaya walang conflict. Kung may live ACTIVE records na ayaw isama sa requested cleanup, i-report ang mismong records para mapagdesisyunan; huwag burahin o basta gawing inactive. Hindi nagde-delete/reset ng Directory ang patch.
10. Verify sa ibaba bago alisin ang maintenance. Huwag ilabel na deployed o recovered ang live hangga't hindi mismo na-check ng owner ang live page.

## Bakit may users.employee_code
Shared `users` table: nullable `VARCHAR(40)` Employee Code at unique full-column index, para explicit initial matching at duplicate prevention. Existing user values, roles, department, passwords at statuses ay hindi binabago ng SQL; walang bulk autofill o name matching. Stable link pagkatapos ng explicit confirmation ang `audit_personnel_links.employee_id/user_id`. Non-active account disabling ay sa authorized Directory edit/import workflow, hindi sa schema import.
Other required schema: Directory position/job_assignment, wider existing status_remarks (Remarks), links/access_epoch, Calendar employee-ID assignments/name snapshots, completion marker. Mga indexes ay checked bago idagdag. Existing remarks/data/history retained. An incompatible existing same-name index stops completion rather than being replaced.

## Personnel Excel template
Hiwalay na personnel workbook; **hindi #04_DIRECTORY.xlsx**. `.xlsx`, max 5MB; sheet **AUDIT DIRECTORY**, headers row 1; max 3,000 populated rows. Required headers/values: **EMPLOYEE CODE**, **NAME**.
Optional: **BIRTH DATE, MOBILE NUMBER, PERMANENT ADDRESS, PRESENT ADDRESS, DATE HIRED, PERSONAL EMAIL, COMPANY EMAIL, STATUS, RESIGNATION DATE, REMARKS, POSITION, JOB ASSIGNMENT**. Supported legacy header: STATUS NOTE (RESIGN ONLY). Dates: yyyy-mm-dd, mm/dd/yyyy o Excel serial. Company Email: one per line. Empty optional import cells keep saved values; manual Edit ang para tahasang mag-clear.
Status: ACTIVE, RESIGN, AWOL, TRANSFER; bagong row na blank status defaults ACTIVE. Hindi required ang resignation date para sa AWOL/TRANSFER. Employee Code ang merge key, hindi name. Duplicate codes sa file at invalid combinations nasa preview; rows with errors are skipped at Confirm. Preview expires after 30 minutes; Confirm revalidates against the current DB.
Positions/assignments: Audit Team Coordinator → Coordination (`coordinator`); Audit Specialist → Inventory (`inventory`) **o** Adjustment (`adjustment`); Audit Staff → Field Audit (`staff`). Labels o keys puwede. Existing missing Position/Assignment may stay blank; walang guessing. Import never creates/links accounts or grants privileged roles. Confirmed status updates use the same account-disabling rules.
Actual separate personnel file was not supplied/tested. Ang nagawang upload/preview/confirm ay **synthetic workbook lamang**.

## Paano i-verify sa live
- Ihambing ang exact paths, Last Modified/size at SHA-256 sa manifest; hindi sapat ang timestamp lang. View Page Source: Directory/Team/Calendar/Profile `<!-- patch-v2.689 -->`; Directory `audit_personnel.js?v=2.689`, `charges_overview.js?v=2.689`, `dashboard_report_export.js?v=2.689`; Calendar `audit_calendar.js?v=2.689`. Sidebar dependency retains the V2.688 dropdown marker. Hard refresh **pagkatapos** ma-confirm ang paths/hashes/schema.
- Authorized Audit TC/Audit Manager effective workspace: Dashboard/Directory/My Audit Team available. Staff/other-department Manager/direct Admin stay under existing restrictions; acting as another department does not gain access. Check direct URL/POST/AJAX, not menu only.
- Controlled employee workflow: add/import ACTIVE → set Position/Assignment → explicitly create/link Staff/AUDIT account by Code → own profile JD, manpower and Calendar. No-account employee still counted/selectable.
- Controlled status workflow: each non-ACTIVE status blocks login/old session/next AJAX. Return ACTIVE keeps account INACTIVE; Reactivate is explicit and needs linked ACTIVE employee. Never delete records for status changes.
- Compare all three manpower report sections: Summary (no grand total), Active Manpower by Position, Employment Status Breakdown. Table = one Total per snapshot. Saved chart type/order/colors/display must match dashboard/Excel and preview. PDF/PNG/Excel remain the shared generic dashboard formats; no new chart/export type was invented. Verify desktop/mobile typography, every preview/download slide including continuations, 16:9 margins, min fonts, fill and no overflow. **Actual visual formats/screenshots are still unverified.**
- Previous live error “Unable to open the Audit Directory.” is consistent with missing setup. Current local schema and authenticated synthetic page are ready; live files/schema/page are not directly available here. Sentry read-only search found no matching issue in the last 7 days; absence of telemetry does not prove recovery.

## Rollback
I-maintenance muna. Ibalik ang matching private file backups sa original relative paths. Panatilihin ang additive tables/columns para hindi mawala ang bagong records/history. Huwag basta database restore kapag may bagong writes; reconcile muna ang recovery copy at bagong data. Kung immediate recovery bago anumang bagong writes at kailangang ibalik ang database, piliin muna ang tamang live DB at ipa-restore ang private pre-install export sa administrator. Walang destructive rollback SQL na kasama.

## Verification / limitations
Basahin `VERIFICATION.md`. Walang actual production operation. User credentials at personnel PII were not copied into tests/package/vault. Local originals remain unchanged. Browser inventory had no available apps/tabs, kaya walang actual authenticated visual/mobile capture, screenshots o native PDF/PNG/Excel downloads. DOM tests use synthetic geometry and are not proof of layout, font floors, slide fill or overflow. Live hosting privileges/phpMyAdmin GUI and separate real personnel Excel remain unverified. SQL executed against isolated MariaDB fixtures, not production.
'''
(OUT/'PATCH_V2_689_README.md').write_text(readme,encoding='utf-8')
verification='''# V2.689 verification

Three focused scenarios, isolated synthetic database/users only:
1. PASS — Add ACTIVE employee; actual multipart synthetic XLSX preview/confirm with new/update/duplicate/invalid rows; blank optional preservation; no auto accounts; correct Position/Assignment; explicit create/link; duplicate prevention; own-profile Inventory JD; no-account headcount/Calendar selection. Support checks: SQL initial install/rerun/partial install preserve base records/marker, duplicate Employee Codes halt all feature DDL. After final schema guards were added, the SQL checks alone were repeated. Shared DOM chart controls, all five existing types, saved-state handoff, one Total footer, shared export collector/structured workbook sheets, per-account server preference roundtrip and signed export authorization passed. Export registration/allowlist defects found during this check were corrected and the affected export check repeated.
2. PASS — RESIGN/AWOL/TRANSFER disable linked account, synthetic password login denied, direct profile redirects, AJAX 401, old/held sessions stay invalid after reactivation. ACTIVE leaves account INACTIVE; explicit Audit Manager Reactivate succeeds only with linked ACTIVE Directory employee. Import status updates use the same rule.
3. PASS — ACTIVE-ID-only roster and exact English empty state; no legacy-name repopulation/mapping; inactive/forged ID rejected; historical schedule untouched; TC/Audit Manager permitted; Staff/HR Manager/direct Admin rejected GET/POST/AJAX, acting workspace follows target. Local real-data hashes unchanged: users, original empty Directory, all 723 Calendar entries, imports/settings/logs. Partial-authentication setup shape blocks Audit access without crashing unrelated departments.

Reference comparison: four JOB DESCRIPTION blocks verified field-by-field against #04_DIRECTORY.xlsx; 32/11/10/11 duty rows and all primary functions preserved, source blanks retained. Reference workbook not modified; its personnel sheet was not imported. No separate real personnel workbook was available.

Syntax/static: all packaged PHP passed php -l; all packaged JS passed node --check. Package paths, current-source hashes, complete payload manifest and dependency assets verified. Current localhost required schema validated without DDL. Final small refinements to snapshot messages, required column widths and partial-access gate were linted and covered by focused DOM/SQL/partial checks; the full three workflow scenarios were not redundantly rerun.

DOM runtime is not an authenticated browser or visual check: JS was executed in jsdom with synthetic geometry only. Three report sections and both charts were checked for values/options/export data. No visual PASS claimed for Summary, Position, Status slides or any continuation. No screenshot was captured because browser inventory contained no apps or browser tabs. Desktop/mobile rendering, real slide geometry/minimum fonts/fill/overflow and actual PDF/PNG/Excel file download/Office opening remain unverified.

Live: no deployment/import/production personnel action. No direct live filesystem/schema/browser access; prior live migration error cannot be marked recovered. Read-only Sentry search for Audit Directory over 7 days returned no issue; this is not live page validation. phpMyAdmin GUI/live account privileges not tested; its standalone SQL was executed through mysqli_multi_query against isolated local MariaDB, including initial/rerun/partial/duplicate-stop cases.
'''
verification+='\nSyntax results: '+str(sum(i['check']=='php -l' for i in lint))+' PHP; '+str(sum(i['check']=='node --check' for i in lint))+' JS — PASS.\n'
(OUT/'VERIFICATION.md').write_text(verification,encoding='utf-8')
# Read-only delivery consistency facts, with no personnel data or local credentials.
baseline=Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_688_Audit_Personnel')
consistency={'baseline':'Existing V2.688 application and SQL package inspected; current files preserved','required_schema_marker':2688,'patch':'V2.689','changed_application_files':[x for x in CHANGED if x!=SQL],'required_sql':SQL,'runtime_dependencies':[x for x in FILES if x not in CHANGED],'source_matches_packaged':True,'last_confirmed_deployed':'V2.683','production_action':False,'original_v2688_same_hash_dependencies':[],'preserved_newer_dependency_copies':[]}
for f in consistency['runtime_dependencies']:
 if (baseline/f).is_file():
  field='original_v2688_same_hash_dependencies' if hashlib.sha256((baseline/f).read_bytes()).digest()==hashlib.sha256((ROOT/f).read_bytes()).digest() else 'preserved_newer_dependency_copies'
  consistency[field].append(f)
(OUT/'DEPLOYMENT_CONSISTENCY.json').write_text(json.dumps(consistency,indent=2),encoding='utf-8')
# Actual vault writes are authorized by the task; preserve history and add only scoped handoff entries.
vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
note='''---
tags: [patch, audit, directory, calendar, personnel, security]
patch: V2.689
date: 2026-10-21
---
# V2.689 — Audit personnel consolidation and phpMyAdmin delivery

Inspected AGENTS/CLAUDE, INDEX/NEXT/master standards, current V2.688 source, existing V2.688 application + separate SQL deliveries under Desktop/Codex. Do not treat V2.688 as a fresh install or overwrite current shared sources from older packages. Current package retains necessary V2.688 runtime dependencies; V2.686 over V2.683 remains the prerequisite, V2.688 installation is not required beforehand. Last confirmed live remains V2.683.

Approved behavior retained: Audit Directory dropdown Dashboard/Directory/My Audit Team, employee-based snapshot headcounts (ACTIVE alias not additive), all-status Remarks, four employment statuses, Position/Job Assignment independent of role, explicit Code matching then stable ID links, no automatic accounts/import roles, assigned source JD in own profile, TC/Audit Manager AUDIT-only effective-role guards, linked non-ACTIVE account/session revocation, explicit Reactivate only for linked ACTIVE employee, ACTIVE Directory-ID Calendar roster independent of accounts. No name-based historic mapping or destructive roster reset. Local original Directory was empty; all 723 Calendar records/history/imports and actual user records were hash-preserved. Live existing ACTIVE Directory conflict cannot be assumed absent; owner must review without deleting/changing real employees merely to empty the roster.

V2.689 refinements: English affected UI/empty states/setup messages; preview Position/Assignment/Status/Remarks cells aligned; manual additions atomic. Manpower reuses existing Charges renderer/CSS/3D Graph Options and table-total engine, not a separate SVG implementation. Shared exporter recognizes audit_directory, registers multi-class roots correctly, collects exact snapshot totals/order/display without adding Active Manpower twice. Other dashboard caller edits only bump changed shared JS URLs. Profile source blocks verified exact: 32/11/10/11 duty rows, two separate Specialist assignments, all blank values preserved.

SQL: migrations/V2_688_audit_personnel_update.sql is the corrected canonical standalone phpMyAdmin update. Same required schema marker 2688, no conflicting 2689 migration. Select the configured live DB in phpMyAdmin, export a full recovery copy privately, then Import this file. No hardcoded DB, dump, credentials, DROP/DELETE/TRUNCATE/data reset or sample personnel. Duplicate codes/links reported and stop all feature DDL; columns/tables/indexes checked before adding, marker only after actual required schema/index/width checks. users.employee_code is nullable and uniquely indexed for explicit initial matching; existing values/roles/statuses stay intact. Corrected CLI compatibility entry executes the same file and requires --apply --backup-confirmed; successful phpMyAdmin import replaces CLI, do not run both. No automatic web-root SQL backup. On STOP/INCOMPLETE/error: keep maintenance, preserve data, report the exact error, resolve cause without deleting duplicates, rerun same file.

Verification: three focused isolated synthetic HTTP scenarios passed. Actual multipart synthetic XLSX preview/confirm covered duplicate/invalid/blank optional cells; actual separate personnel workbook unavailable. SQL initial/rerun/partial/duplicate-stop and record preservation passed. DOM chart controls/type/state/table totals/shared export collector + structured workbook sheets passed with synthetic geometry only. Server preferences persisted/reloaded and signed export authorization passed. All packaged PHP/JS syntax passed; package hashes and forward-slash paths checked. Partial-authentication shape blocks Audit users without breaking unrelated departments. Browser inventory empty: no authenticated screenshots, mobile/typography/real slide fill/overflow or PDF/PNG/Excel downloads verified. Read-only Sentry Audit Directory 7-day search returned none; not evidence of live recovery. No production action.

Delivery: Desktop/PATCH_V2_689_Audit_Personnel_Complete folder + ZIP; PATCH_V2_689_README.md (Filipino), VERIFICATION.md, CONTENTS.txt, DEPLOYMENT_CONSISTENCY.json, PATCH_MANIFEST.json. Exact affected/runtime files in CONTENTS and manifest. Backup before local edits: _codex_backups/V2.689_20261021/. No private data/backups/tests/reference workbook packaged.

Next: owner installs prerequisite if needed, backups + phpMyAdmin SQL + preserved folder/file upload, then verifies actual authenticated live Directory/Team/Profile/Calendar, real personnel file, desktop/mobile and every report preview/download slide. Do not mark deployed until owner confirmation. No Home dashboard edit.
'''
note+='\n## Exact package application/SQL files\n'+'\n'.join('- `'+f+'`'+(' (dependency)' if f not in CHANGED else '') for f in FILES)+'\n'
updates={'plans/V2.689-audit-personnel-consolidation.md':note}
entry='- V2.689 (21 Okt 2026): English Audit personnel UI; Charges shared manpower graphs/export root + snapshot totals corrected; rerunnable canonical phpMyAdmin V2.688 SQL (same marker 2688), partial-schema guards. 3 isolated workflow scenarios + synthetic XLSX, DOM/export/prefs and SQL initial/rerun/partial/duplicate-preservation checks PASS; real personnel file, browser/mobile/slides/downloads/live not verified. Desktop `PATCH_V2_689_Audit_Personnel_Complete` + ZIP. Prerequisite V2.686 over V2.683; includes required V2.688 runtime. No production action; last confirmed deployed V2.683. See [[plans/V2.689-audit-personnel-consolidation]].\n'
for rel in ['NEXT.md','reference/patch-history.md','plans/V2.688-audit-personnel.md','modules/audit-calendar.md','modules/access-security-core.md','modules/home-sidebar-auth.md','modules/system-admin-users.md']:
 updates[rel]=(vault/rel).read_text(encoding='utf-8-sig').rstrip()+'\n\n'+entry
errors=[]
for rel,text in updates.items():
 try:(vault/rel).write_text(text,encoding='utf-8')
 except OSError as e:errors.append({'file':rel,'error':str(e)})
status={'updated':[p for p in updates if not any(e['file']==p for e in errors)],'errors':errors,'live_deployed':False}
(W/'vault_status.json').write_text(json.dumps(status,indent=2))
if errors:(OUT/'VAULT_NOTE_V2_689.md').write_text(note,encoding='utf-8');(OUT/'VAULT_UPDATE_STATUS.json').write_text(json.dumps(status,indent=2))
# Only add INDEX routing when required: existing TC route now points at latest handoff.
index=vault/'00_INDEX.md';text=index.read_text(encoding='utf-8-sig');old='| Team Coordinator (TC), Audit Directory, My Audit Team | [[plans/V2.686-team-coordinator-audit-directory]] |';new='| Team Coordinator (TC), Audit Directory, My Audit Team, manpower/profile JD | [[plans/V2.689-audit-personnel-consolidation]] (latest); [[plans/V2.686-team-coordinator-audit-directory]] (origin) |'
try:
 assert old in text;index.write_text(text.replace(old,new),encoding='utf-8');status['updated'].append('00_INDEX.md');(W/'vault_status.json').write_text(json.dumps(status,indent=2))
except (OSError,AssertionError) as e:
 errors.append({'file':'00_INDEX.md','error':str(e)});(OUT/'VAULT_NOTE_V2_689.md').write_text(note,encoding='utf-8')
allpaths=sorted(p.relative_to(OUT).as_posix() for p in OUT.rglob('*') if p.is_file())+['CONTENTS.txt','PATCH_MANIFEST.json']
(OUT/'CONTENTS.txt').write_text('\n'.join(sorted(allpaths))+'\n',encoding='utf-8')
manifest={'patch':'V2.689','prerequisite':'V2.686 over V2.683; V2.688 personnel runtime included','schema_version':2688,'production_action':False,'files':[]}
for rel in sorted(allpaths):
 if rel=='PATCH_MANIFEST.json':continue
 data=(OUT/rel).read_bytes();manifest['files'].append({'path':rel,'action':'add' if rel in ['helpers/audit_personnel_schema.php',SQL] or rel not in FILES else 'replace_or_add_if_missing','dependency':rel in FILES and rel not in CHANGED,'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
(OUT/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
archive=OUT.with_suffix('.zip')
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED)as z:
 for rel in sorted(allpaths):z.write(OUT/rel,arcname=rel)
with zipfile.ZipFile(archive)as z:
 assert z.testzip()is None and sorted(z.namelist())==sorted(allpaths)
 for rel in z.namelist():assert '\\'not in rel and '..'not in rel.split('/') and z.read(rel)==(OUT/rel).read_bytes()
for f in manifest['files']:assert hashlib.sha256((OUT/f['path']).read_bytes()).hexdigest()==f['sha256'] and (OUT/f['path']).stat().st_size==f['bytes']
result={'folder':str(OUT),'zip':str(archive),'zip_sha256':hashlib.sha256(archive.read_bytes()).hexdigest(),'runtime_application_files':len(FILES)-1,'sql_files':1,'total_files':len(allpaths),'php_syntax':sum(i['check']=='php -l' for i in lint),'js_syntax':sum(i['check']=='node --check' for i in lint),'vault_updated':status['updated'],'vault_errors':errors}
(W/'delivery.json').write_text(json.dumps(result,indent=2));print(json.dumps(result,indent=2))
