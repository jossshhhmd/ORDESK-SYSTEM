from pathlib import Path
import json,hashlib,zipfile,subprocess,re,difflib
R=Path.cwd();W=R/'.work/directory_v2694';D=Path('C:/Users/John Joshua/Desktop');B=R/'_codex_backups/V2.694_20261021'
app=['audit_directory.php','helpers/audit_directory.php','helpers/audit_directory_context.php','helpers/audit_directory_dashboard.php','assets/audit_directory.css','migrations/V2_694_audit_directory_transfer_date.sql']
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
packages=[D/'Claude code/PATCH_V2_686_Team_Coordinator_Audit_Directory',D/'Codex/PATCH_V2_689_Audit_Personnel_Complete',D/'Codex/PATCH_V2_690_Audit_Position_Auto_JD',D/'Codex/PATCH_V2_691_Audit_Personnel_Clean_Copy',D/'Codex/PATCH_V2_692_Audit_Directory_Personal_Information_Import',D/'Codex/PATCH_V2_693_Admin_Audit_Account_Link']
expected={}
for package in packages:
 m=package/'PATCH_MANIFEST.json'
 if m.exists():
  data=json.loads(m.read_text(encoding='utf-8-sig'));entries=data if isinstance(data,list)else data['files']
  for f in entries:
   path=f.get('path',f.get('relative_path',''))
   if path.endswith(('.php','.js','.css','.json'))and not path.startswith(('migrations/','PATCH_','VERIFICATION','BASELINE','DEPLOYMENT'))and(R/path).is_file():expected[path]=(package,f)
 else:
  for path in ['helpers/access.php','helpers/admin_user_control.php','sidebar.php']:
   if(package/path).is_file():expected[path]=(package,{'path':path,'sha256':sha(package/path)})
required=['helpers/access.php','helpers/admin_user_control.php','helpers/audit_personnel.php','helpers/audit_personnel_schema.php','helpers/personnel_access.php','config/audit_job_descriptions.json','assets/audit_personnel.css','helpers/security.php','helpers/bootstrap.php','helpers/upload.php','helpers/dorm.php','config/database.php','helpers/dashboard_prefs.php','helpers/dashboard_report_export.php','dashboard_report_authorize.php','dashboard_prefs.php','assets/dashboard_prefs.js','assets/dorm.css','assets/dorm.js','assets/dashboard_kpi.css','assets/charges_dashboard.css','assets/charges_overview.css','assets/charges_graph_options.css','assets/charges_overview.js','assets/dashboard_report_export.css','assets/dashboard_report_export.js','assets/dashboard_table_totals.js','sidebar.php','audit_team.php','profile.php']
checks=[]
for path in required+['audit_directory.php','helpers/audit_directory.php','helpers/audit_directory_dashboard.php']:
 p=B/path if path in app else R/path
 assert p.is_file(),path
 f={'path':path,'installed_before_patch_sha256':sha(p),'exists':True}
 if path in expected:
  package,item=expected[path];f.update(reference_package=package.name,reference_sha256=item['sha256'],matches=sha(p)==item['sha256']);assert f['matches'],f
 else:f['reference_package']='Existing installed core/shared runtime; no older package hash used'
 checks.append(f)
baseline={'required_dependencies':checks,'proven_missing_dependencies':[],'unchanged_dependencies_resent':[],'local_baseline':'Installed V2.693 over V2.692/V2.691/V2.690/V2.689/V2.686, personnel schema 2688','live_baseline':'Not inspected; vault last owner-confirmed V2.683. Prerequisites must be installed separately; unknown live state is not evidence of missing files.'}
syntax=[]
for f in app:
 if f.endswith('.php'):
  p=subprocess.run(['php','-l',f],capture_output=True,text=True);assert p.returncode==0,p.stdout+p.stderr;syntax.append({'file':f,'result':'PASS'})
syntax.append({'file':'JavaScript assets','result':'No JS asset changed; node --check on DOM verification harness passed; existing shared JS executed in DOM runtime'})
verification=json.loads((W/'verification.json').read_text());assert len(verification['scenarios'])==3and all(s['result']=='PASS'for s in verification['scenarios'])
verification.update(syntax=syntax,calculation_checks=json.loads((W/'duration_verification.json').read_text()),shared_dashboard_export=json.loads((W/'dom_verification.json').read_text()),preservation=json.loads((W/'preservation.json').read_text()),local_schema=json.loads((W/'local_schema.json').read_text()),sql='Required additive Transfer Date SQL passed on fresh cloned schema and rerun; local schema applied after private recovery export',ui_review='English labels, associated new labels, long-name wrapping, scoped responsive grids and scrollable table reviewed in source/actual server-rendered HTML. No browser/mobile screenshots or measured layout verification available.',limitations=['No browser surfaces: desktop/mobile visual interaction and clipping/overflow measurements unavailable.','No real login or production personnel edits/import. Synthetic sessions and scratch schema only.','No actual downloaded PNG/PDF/XLSX file verification or report slide fit/overflow gate; shared collector/structured workbook sheets and signed export authorization passed.','Local additive schema only; no production schema import/upload/deploy.'])
name='PATCH_V2_694_Audit_Directory_Filters_Tenure';P=D/name;assert not P.exists(),'Do not overwrite an earlier delivery';P.mkdir()
for f in app:
 dest=P/f;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes((R/f).read_bytes())
(P/'BASELINE.json').write_text(json.dumps(baseline,indent=2),encoding='utf-8');(P/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
readme='''# V2.694 — Audit Directory filters, save context at employment duration

Kailangan muna: V2.693 personnel baseline (kasama ang dating V2.692/V2.691/V2.690/V2.689/V2.686 runtime at schema 2688).
Incremental lang ito. Hindi nito ikinakabit ang mga naunang patch. Latest local dependency hashes nasuri; walang napatunayang nawawalang dependency kaya walang unchanged file na ipinadala.
Huling owner-confirmed live ayon sa vault: V2.683. Hindi ito patunay na naka-install na ang personnel prerequisites sa hosting. Lokal lamang ang completion na ito; walang production deploy/import.

## Eksaktong application files at destinasyon
Lahat ng path ay relative sa aktuwal na project/document root ng ORDESK sa hosting. Huwag pagsamahin ang laman ng helpers/ o assets/ sa root.

| File | Ilalagay / gagawin |
|---|---|
| audit_directory.php | Root — palitan ang kapangalan |
| helpers/audit_directory.php | helpers/ — palitan ang kapangalan |
| helpers/audit_directory_context.php | helpers/ — bagong file |
| helpers/audit_directory_dashboard.php | helpers/ — palitan ang kapangalan |
| assets/audit_directory.css | assets/ — bagong file |
| migrations/V2_694_audit_directory_transfer_date.sql | SQL delivery file; i-import sa napiling database sa phpMyAdmin. Kung itatabi sa project, panatilihin sa migrations/. Hindi PHP/automatic installer. |

Kasama ring documentation: PATCH_V2_694_README.md, PATCH_MANIFEST.json, BASELINE.json, VERIFICATION.json. Walang workbook, credentials, database dump, test fixture/router, vendor files o naunang unchanged dependencies sa ZIP.

## Naayos
- Employee Code/name search (nanatili ang mobile/email/address search), Position, ACTIVE/RESIGN/AWOL/TRANSFER/All, inclusive Date Hired From/To, Apply at Reset Filters.
- Default/reset: ACTIVE, blank search/date range, All Positions. Naise-save ang reset. Normal Directory link bumabalik sa saved selections; explicit criteria ang masusunod. Ang status links sa dashboard ay may sariling kumpletong criteria.
- Server-side dashboard_user_prefs ang gamit: effective session user_id lamang, kasama ang acting workspace. Walang localStorage copy ng Directory search. Walang shared preference schema change; isang bagong key lamang bawat gumamit ng Directory filters.
- Kapag may kahit isang Date Hired boundary, hindi isinasama ang walang Date Hired. Invalid/reversed range: malinaw na validation, walang maling export o overwrite ng saved selections.
- List count, 50-row pagination at buong filtered CSV ay iisang query criteria. Walang lumang 1,000-row truncation sa export/list navigation.
- Save/Edit at Cancel ay bumabalik sa safe Directory context: original search/status/Position/date range at valid page. Hindi na ginagawang search ang Employee Code. Kapag lumabas ang employee sa criteria, nananatili ang filters at may concise success message. Validation failure bumabalik sa form kasama ang typed values/error. Return query keys/destination ay whitelist lamang.
- Date Hired ang start; ACTIVE Current Tenure hanggang today; RESIGN Service Duration hanggang Resignation Date at Days Since Resignation hanggang today; TRANSFER Service Before Transfer hanggang Transfer Date at Days Since Transfer hanggang today.
- Asia/Manila calendar date, same-day = 0 elapsed days. DateTime calendar years/months/days, hindi 365/30 approximation. Missing/invalid dates = Not available; walang negative/AWOL duration o invented date. Hindi awtomatikong binubura ang historical event dates kapag nagpalit ng status.
- Transfer Date sa Add/Edit, validation, list at header-based PERSONAL INFORMATION import/CSV export. Blank/missing optional import cell ay keep existing. Preview → Confirm at stable Employee Code/account links ay nanatili.
- Manpower Dashboard nananatili sa Audit Directory. Apat na clickable status counts; averages ay may status population at included-record count, invalid/missing dates excluded. Walang sum ng tenure o duplicate ACTIVE headcount. Home at Calendar history hindi binago.
- Existing TC/Manager/effective-role guard, four Positions/profile JD, account disabling/session epoch at explicit reactivation ay hindi pinalitan.

## Required SQL — backup muna
May SQL: isang nullable DATE column na audit_directory.transfer_date. Walang bagong table/index, backfill, fabricated dates, shared users/link/Calendar schema changes, DROP/DELETE/TRUNCATE/reset. Ligtas ulitin ang SQL: tinitingnan muna ang information_schema. Hindi binabago ang incompatible existing column; verification/runtime guard ang magpapakita kung hindi DATE NULL.
Existing dashboard_user_prefs table ang ginagamit ng dating shared pattern. Walang SQL para rito sa patch. Kung unavailable ang server preference store, may save-failure message; hindi sinasabing naka-save ang filters.

1. Sa phpMyAdmin, piliin sa kaliwa ang TAMANG existing ORDESK database. Huwag gumawa/pumalit ng live database. Tiyaking tama ang database name sa header/breadcrumb.
2. Bago SQL o upload: Export → Custom → SQL → Structure and data. I-export ang buong selected database at i-download sa pribadong backup folder na may petsa. Tiyaking natapos at hindi zero bytes. I-backup din ang kasalukuyang tatlong application files na papalitan, kasama ang folder paths.
3. Sa napiling database: Import → Choose file → migrations/V2_694_audit_directory_transfer_date.sql → Go. Maaari ring SQL tab at i-paste ang buong file. Hindi kailangang CLI. Huwag patakbuhin sa ibang database; piliin muna ang database para maiwasan ang #1046.
4. I-check ang output verification queries. Dapat audit_directory.transfer_date = DATA_TYPE date, IS_NULLABLE YES. Walang event dates na na-backfill. Kung may error, huwag mag-upload ng bagong runtime hangga't hindi tama ang prerequisites/schema.
5. Saka i-upload ang limang PHP/CSS files, isa-isa sa eksaktong destinasyon sa itaas, backup-first Copy/Paste/overwrite. I-upload muna ang bagong helper/context at CSS, kasunod ang helpers, audit_directory.php ang huli. Huwag i-drag ang laman ng lahat ng folders papunta sa root.

Mano-manong verification queries (piliin muna ang database):
```sql
SELECT DATABASE();
SHOW COLUMNS FROM audit_directory LIKE 'transfer_date';
SELECT COUNT(*) AS directory_records, COUNT(transfer_date) AS supplied_transfer_dates FROM audit_directory;
SHOW TABLES LIKE 'dashboard_user_prefs';
```

## Recovery / rollback
- Bago rollback, i-export din ang kasalukuyang database para mapanatili ang anumang bagong personnel edits. Ibalik ang tatlong dating PHP files mula sa sariling live backup. Maaaring iwan ang additive nullable transfer_date at bagong unused files; huwag mag-DROP ng column o mag-clear ng preferences/personnel.
- Kung kailangang database recovery: gumawa ng hiwalay na recovery database sa phpMyAdmin; piliin iyon → Import → piliin ang pribadong pre-update SQL export → Go. I-check ang personnel counts/Employee Code links at ibang table. Huwag direktang i-import sa populated live database; maaaring magkaroon ng duplicate/table-exists error o mag-overwrite ang dump options. Ang anumang live restore ay hiwalay na authorized maintenance matapos masuri ang recovery copy at mailigtas ang newer data.
- Lokal na application backup: _codex_backups/V2.694_20261021/. Private local recovery export ginawa bago ang additive schema at hindi kasama sa delivery. Walang production SQL import na ginawa ng Codex.

## Paano i-verify sa live
1. Last Modified/size/hash ng limang runtime files: ikumpara sa PATCH_MANIFEST.json; bawat folder path dapat tama.
2. Buksan ang Audit Directory. View Page Source: `<!-- patch-v2.694 -->`, meta `audit_directory V2.694`, at `assets/audit_directory.css?v=2.694`. Hindi pinantay/pinalitan ang cache versions ng unchanged assets.
3. Hard refresh pagkatapos ma-confirm na tama ang uploaded bytes. Direct URL: `audit_directory.php?view=list`. Gamitin ang isang authorized TC/Manager workspace; i-check din ang acting-user isolation.
4. Sa isolated/test personnel: inclusive dates + Position/status/search, leave/return at Reset; Edit Position/status at Save; missing/same-day employment dates, status links, filtered CSV at selected Employment Duration Summary sa Download Report. Naka-select ang unang tatlong sections bilang dating default ng shared report dialog; piliin din ang duration summary kung kailangan.
5. Real desktop/mobile at Download Report visual outputs ay kailangan pang i-review sa target environment. Walang claim na bug-free o visually verified.

## Verification na ginawa
Eksaktong tatlong focused scenario groups, synthetic records at cloned scratch schema; walang production personnel:
1. PASS: inclusive boundaries, Employee Code/name, Position/status, invalid/reversed ranges, filtered CSV/pagination, leave/return, reset, effective-user/acting isolation at direct GET/POST access.
2. PASS: actual form POST/redirect, blank at existing search preservation, valid/clamped page, record leaving filter, immutable code, typed validation drafts, valid/future/invalid event dates, safe internal return, status disable/session revocation at explicit reactivation.
3. PASS: same-day/leap/month/year calculations, valid-population averages, legacy missing dates editable, actual synthetic XLSX multipart Preview → Confirm at blank Transfer Date preservation, list/CSV/dashboard/shared collector/structured workbook sheets at signed export authorization.
4 PHP lint PASS. Walang JS asset na binago; node --check ng DOM harness PASS at existing shared JS executed sa DOM test. SQL initial install/rerun PASS. Existing data fingerprints (personnel, users, links, Calendar history/assignments, logs at preferences) unchanged. Local nullable column added only after private recovery export. Scratch database removed.

HINDI na-test: browser desktop/mobile screenshots/actual dropdown layout, measured clipping/overflow/slide fit gate; actual PNG/PDF/XLSX downloads; real login/personnel workbook/live integration; hosting upload/production SQL. CUA inventory: walang available app/browser surface. DOM geometry shim ay data/interaction verification lamang, hindi visual proof. Product Design audit could not capture actual screenshots; existing ORDESK components/scoped responsive CSS at server-rendered HTML ang nasuri.
Detalyadong checks at limitations: VERIFICATION.json; installed dependency evidence: BASELINE.json. Owner upload/live review/deployment confirmation ay pending.
'''
(P/'PATCH_V2_694_README.md').write_text(readme,encoding='utf-8')
for f in ['audit_directory.php','helpers/audit_directory.php','helpers/audit_directory_dashboard.php']:
 diff=''.join(difflib.unified_diff((B/f).read_text(encoding='utf-8-sig').splitlines(True),(R/f).read_text(encoding='utf-8-sig').splitlines(True),fromfile='before/'+f,tofile=f));(W/(Path(f).stem+('_dashboard'if'dashboard'in f else'_helper'if f.startswith('helpers/')else'_page')+'.diff')).write_text(diff,encoding='utf-8')
files=[]
for p in sorted(P.rglob('*')):
 if p.is_file():
  rel=p.relative_to(P).as_posix();files.append({'path':rel,'action':('replace'if(B/rel).is_file()else'add')if rel in app else'documentation','bytes':p.stat().st_size,'sha256':sha(p)})
(P/'PATCH_MANIFEST.json').write_text(json.dumps({'patch':'V2.694','files':files},indent=2),encoding='utf-8')
zpath=D/(name+'.zip');assert not zpath.exists()
with zipfile.ZipFile(zpath,'w',zipfile.ZIP_DEFLATED)as z:
 for p in sorted(P.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(P).as_posix())
with zipfile.ZipFile(zpath)as z:
 assert z.testzip()is None
 assert len(z.namelist())==10and not any('\\'in n or n.startswith('/')or'..'in n.split('/')for n in z.namelist())
 assert set(z.namelist())==set(app+['BASELINE.json','VERIFICATION.json','PATCH_V2_694_README.md','PATCH_MANIFEST.json'])
 for f in files:assert hashlib.sha256(z.read(f['path'])).hexdigest()==f['sha256']
 for f in app:assert z.read(f)==(R/f).read_bytes()
out={'folder':str(P),'zip':str(zpath),'zip_sha256':sha(zpath),'application_files':app,'zip_entries':len(files)+1,'baseline_hash_matches':sum(f.get('matches',False)for f in checks),'missing_dependencies':[],'zip_forward_slashes':True,'manifest_verified':True}
(W/'delivery.json').write_text(json.dumps(out,indent=2),encoding='utf-8');print(json.dumps(out,indent=2))
