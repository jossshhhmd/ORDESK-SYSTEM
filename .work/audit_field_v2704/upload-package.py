from pathlib import Path
import json,hashlib,shutil,zipfile,subprocess,datetime
root=Path.cwd();desktop=Path.home()/'Desktop';old=desktop/'Codex/PATCH_V2_704_Audit_Field_Operations_Mobile';m=json.loads((old/'BASELINE_AND_MANIFEST.json').read_text(encoding='utf-8'))
folder=desktop/'PATCH_V2_704_Audit_Field_Operations_LIVE_UPLOAD'
if folder.exists():raise RuntimeError('Delivery destination already exists; do not overwrite blindly')
folder.mkdir()
for entry in m['paths']:
 source=root/entry['path'];b=source.read_bytes();assert hashlib.sha256(b).hexdigest()==entry['after_sha256'],'Source drift: '+entry['path']
 target=folder/entry['path'];target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(source,target)
 if source.suffix=='.php':subprocess.run([r'C:\xampp\php\php.exe','-l',str(target)],check=True,capture_output=True)
 if source.suffix=='.js':subprocess.run(['node','--check',str(target)],check=True,capture_output=True)
readme='''# PATCH V2.704 — LIVE HOSTING UPLOAD FILES

Ito ang mismong source-file package para sa manual hosting upload. Kumpleto ang pitong runtime files at isang SQL migration, ayon sa eksaktong tested localhost version. Delivery-format correction lang ito; walang bagong source-code o database change sa paggawa ng ZIP na ito.

Kailangan muna: V2.703 Calendar runtime at existing V2.689 personnel runtime/schema 2688. Actual production baseline at deployment: UNVERIFIED / HINDI NA-DEPLOY. Hindi kasama ang older patches, unchanged dependencies, config/database.php, credentials, test fixtures o buong application.

## Eksaktong laman ng ZIP — 11 files
- audit_calendar.php
- audit_field_api.php
- assets/audit_calendar.js
- assets/audit_field_operations.js
- assets/audit_field_operations.css
- helpers/audit_field_operations.php
- helpers/audit_field_view.php
- migrations/V2_704_audit_field_operations.sql
- README_FILIPINO.md
- PATCH_MANIFEST.json
- VERIFICATION.json

## Bago upload
1. I-confirm ang actual application document root sa hosting; iyon ang folder na may existing audit_calendar.php.
2. I-download at itabi ang untouched ACTUAL LIVE audit_calendar.php at assets/audit_calendar.js para sa rollback. Ang ibang limang runtime paths ay bagong files sa patch na ito: kung may existing files na sa hosting, STOP muna at i-review ang version upang hindi ma-overwrite ang unrelated live changes.
3. I-check ang before_lf_sha256 ng dalawang existing files at unchanged_prerequisites_not_bundled sa PATCH_MANIFEST.json laban sa downloaded actual hosting files. UTF-8 LF ang normalized hashes. Kapag hindi tugma, huwag i-overwrite nang bulag; kailangang i-reconcile ang actual live changes. Walang independently verified hosting copy sa session na ito.
4. Mag-export ng backup ng selected existing ORDESK database bago mag-SQL. Walang database dump o credentials sa ZIP.

## SQL muna — phpMyAdmin
Piliin ang tamang existing ORDESK database, saka import ang migrations/V2_704_audit_field_operations.sql. Bagong InnoDB audit_cal_field_events table lang; rerunnable CREATE TABLE IF NOT EXISTS, walang deletion/reset o auto-linking ng personnel. Existing personnel schema 2688 at InnoDB prerequisite ang kailangan. Huwag i-upload ang caller kung hindi kumpleto ang setup.

## Upload one file at a time — eksaktong destination at order
1. helpers/audit_field_operations.php → application root/helpers/audit_field_operations.php
2. helpers/audit_field_view.php → application root/helpers/audit_field_view.php
3. audit_field_api.php → application root/audit_field_api.php
4. assets/audit_field_operations.css → application root/assets/audit_field_operations.css
5. assets/audit_field_operations.js → application root/assets/audit_field_operations.js
6. assets/audit_calendar.js → application root/assets/audit_calendar.js (replace backed-up existing file)
7. audit_calendar.php → application root/audit_calendar.php (replace backed-up existing file; HULI)
Ang migrations/SQL ay para sa import; puwedeng itabi sa migrations/ kung kailangan. Huwag basta i-upload ang README, manifest o verification JSON sa public hosting. Huwag i-upload ang enclosing PATCH_V2_704 folder bilang bagong application directory; ang laman ay ilagay sa eksaktong paths sa itaas.

## Paano i-verify sa live
- Check uploaded file hashes/Last Modified laban sa manifest.
- View Page Source: <!-- patch-v2.704 -->; assets/audit_calendar.js?v=2.704 at new field JS/CSS ?v=2.704. Existing unchanged audit_calendar.css remains ?v=2.703.
- Saka hard refresh. Staff default: My Audit Schedule; coordinator keeps existing Calendar/Schedule/Report. Missing account links must be corrected explicitly in existing authorized account tools; huwag manghula ng pangalan/identity.
- Tatlong acceptance groups lang: (1) real staff own schedule/details/status/save/refresh and independent team progress; (2) unauthorized/CSRF/forged-ID/effective-role/actual-actor/correction/cancelled-update rules; (3) 360/390/430 mobile layout/menu/back at coordinator filters/Add/Edit/import/report regression.
- Count Completed ay hindi Report Closed. Existing reporting statuses/KPIs remain independent.

## Rollback
Restore ang actual-live backup ng assets/audit_calendar.js, saka audit_calendar.php. Pagkatapos ma-restore ang caller, alisin lamang ang limang bagong runtime files kung tugma pa sa patch hashes at walang newer patch na umaasa rito. Huwag mag-delete nang bulag kung may newer changes.
I-RETAIN ang audit_cal_field_events table at history. Walang destructive SQL rollback o schedule/personnel reset. Hindi kailangang i-restore ang buong database para sa runtime rollback.

## Verification at limitations
Package source hashes match the previously tested V2.704 localhost files. Apat na packaged PHP lint at dalawang JS syntax checks PASS; ZIP CRC, forward-slash paths, content equality at final source-file hashes PASS. Existing earlier functional/security/mobile/regression results are retained in VERIFICATION.json; hindi inulit ang browser/business tests para sa packaging-only correction.
Actual live baseline/deployment, real-account password login, multi-worker concurrency at full downloaded reports remain unverified. Walang production upload o DB action sa delivery correction na ito.
Audit Schedule Bell Notifications: ON HOLD — WAIT FOR USER TO REQUEST THE NEXT PATCH. Walang bagong notification triggers/jobs/SMS/email.
'''
(folder/'README_FILIPINO.md').write_text(readme,encoding='utf-8',newline='\n')
m['delivery_format']='Actual complete changed PHP/JS/CSS files plus required SQL, for manual hosting upload; not a unified-diff-only package'
m['package_scope']='V2.704 only; eight source/migration paths; no unchanged dependencies or older patches'
(folder/'PATCH_MANIFEST.json').write_text(json.dumps(m,ensure_ascii=False,indent=2),encoding='utf-8')
v=json.loads((old/'VERIFICATION.json').read_text(encoding='utf-8'));v['delivery_correction']={'date':'2026-10-23','format':'full changed-file upload ZIP','source_changed':False,'database_changed':False,'packaged_php_lint':4,'packaged_js_syntax':2,'source_hash_equality':'PASS','browser_and_business_tests_repeated':False,'production_deployed':False}
(folder/'VERIFICATION.json').write_text(json.dumps(v,ensure_ascii=False,indent=2),encoding='utf-8')
zip_path=desktop/(folder.name+'.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(folder.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(folder).as_posix())
with zipfile.ZipFile(zip_path) as z:
 assert len(z.namelist())==11 and z.testzip() is None
 for n in z.namelist():
  assert '\\' not in n and not n.startswith('/') and '..' not in Path(n).parts
  assert z.read(n)==(folder/n).read_bytes()
 for entry in m['paths']:assert hashlib.sha256(z.read(entry['path'])).hexdigest()==entry['after_sha256']
receipt={'folder':str(folder),'zip':str(zip_path),'zip_bytes':zip_path.stat().st_size,'zip_sha256':hashlib.sha256(zip_path.read_bytes()).hexdigest(),'entries':sorted(p.relative_to(folder).as_posix() for p in folder.rglob('*') if p.is_file()),'checks':'4 PHP lint / 2 JS syntax / eight source hashes / ZIP content, CRC and forward-slash paths PASS','production':'NOT DEPLOYED; BASELINE UNVERIFIED'}
(root/'.work/audit_field_v2704/upload-delivery.json').write_text(json.dumps(receipt,indent=2),encoding='utf-8')
# Update existing checkpoint only; preserve previous diff-delivery history.
vault=desktop/'ORDESK-Vault';stamp=datetime.datetime.now().strftime('%Y%m%d_%H%M%S');backup=root/('_codex_backups/V2.704_Upload_Delivery_'+stamp)
for rel in ['modules/audit-calendar.md','NEXT.md']:
 p=vault/rel;bp=backup/'vault'/rel;bp.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(p,bp)
entry='\n\n## V2.704 hosting upload delivery correction - 23 October 2026\nOwner needs actual changed upload files, superseding the earlier diff-only delivery format for this handoff. Source/database unchanged. New delivery: `'+str(zip_path)+'` and same-name Desktop folder; '+str(receipt['zip_bytes'])+' bytes; SHA-256 `'+receipt['zip_sha256']+'`. Exactly 11 entries: seven actual PHP/JS/CSS runtime files, migrations/V2_704_audit_field_operations.sql, README_FILIPINO.md, PATCH_MANIFEST.json, VERIFICATION.json. All eight source/migration bytes match previously verified V2.704 source; packaged 4 PHP lint/2 JS syntax, ZIP CRC/forward paths/content/hash checks PASS. No older patches/unchanged dependencies/secrets. Filipino guide: actual-live backup/baseline check, selected DB backup and additive SQL import first, seven-file upload order with caller last, sentinel/cache/Last Modified validation and runtime rollback retaining history. Browser/business tests not rerun for unchanged-source packaging. Actual production compatibility remains UNVERIFIED; no deployment performed. Earlier diff artifacts retained as historical optional tooling. Notifications remain ON HOLD.\n'
p=vault/'modules/audit-calendar.md';p.write_text(p.read_text(encoding='utf-8')+entry,encoding='utf-8',newline='\n')
p=vault/'NEXT.md';s=p.read_text(encoding='utf-8');anchor='## V2.704 - Audit Field Operations - local implemented, live acceptance pending (23 October 2026)';assert anchor in s
s=s.replace(anchor,anchor+'\n\n**LATEST DELIVERY: actual hosting-upload files** — `'+str(zip_path)+'` (11 entries: 7 runtime + SQL + README/manifest/verification). Owner requested actual files; use this instead of the earlier diff-only ZIP. Source unchanged; packaged lint/hash/CRC/path checks PASS. Read the included Filipino backup/SQL/upload/rollback instructions. Production baseline remains UNVERIFIED and deployment pending.\n',1);p.write_text(s,encoding='utf-8',newline='\n')
print(json.dumps(receipt,indent=2))
