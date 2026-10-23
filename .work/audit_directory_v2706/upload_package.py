from pathlib import Path
import json,hashlib,shutil,zipfile,subprocess,datetime
root=Path(__file__).resolve().parents[2]
desktop=Path('C:/Users/John Joshua/Desktop')
prior=desktop/'Codex/PATCH_V2_706_Audit_Directory_UIUX_COMPLETE'
manifest=json.loads((prior/'PATCH_MANIFEST.json').read_text(encoding='utf-8'))
dest=desktop/'PATCH_V2_706_Audit_Directory_LIVE_UPLOAD'
dest.mkdir(exist_ok=True)
sha=lambda b:hashlib.sha256(b).hexdigest()
checks=[]
for item in manifest['files']:
    path=item['path'];source=root/path;data=source.read_bytes()
    assert sha(data)==item['after_sha256'],'Source drift: '+path
    target=dest/path;target.parent.mkdir(parents=True,exist_ok=True)
    if target.exists():assert target.read_bytes()==data,'Unknown existing delivery file: '+path
    shutil.copy2(source,target)
    if path.endswith('.php'):
        r=subprocess.run(['php','-l',str(target)],capture_output=True,text=True);assert r.returncode==0,r.stderr
        checks.append({'path':path,'check':'php -l','result':'PASS'})
    if path.endswith('.js'):
        r=subprocess.run(['node','--check',str(target)],capture_output=True,text=True);assert r.returncode==0,r.stderr
        checks.append({'path':path,'check':'node --check','result':'PASS'})
readme='''# V2.706 Audit Directory — ACTUAL LIVE-UPLOAD FILES

Ito ang actual updated files para sa manual live-hosting upload. Latest Audit Directory changes lang: 11 runtime files + 1 SQL + itong guide/manifest/verification. Hindi buong ORDESK. Source code hindi binago nitong packaging follow-up.

Kailangan muna: installed V2.695 Audit Directory runtime, V2.694 transfer_date/personnel schema 2688 prerequisites, at V2.705 My Audit Team/account-linking dependencies. Walang unchanged dependency o lumang patch na isinama.

PRODUCTION: HINDI PA NA-DEPLOY. Actual hosting baseline UNVERIFIED. Bago mag-Replace, i-download/backup ang actual live files at database. I-compare ang installed prerequisites at normalized before hashes sa PATCH_MANIFEST.json. Kapag custom/unknown ang live files, huwag bulag na patungan: gamitin ang retained unified diff sa Desktop/Codex/ORDESK_AUDIT_DIRECTORY_UIUX_COMPLETE_20261023.patch laban sa actual downloaded files sa isolated staging (git apply --check), para mapanatili ang unrelated production edits. Nasa retained Codex README ang eksaktong staging commands. Kapag conflict/missing prerequisite, STOP at i-reconcile muna.

## 1. SQL muna, pagkatapos ng database backup
Sa phpMyAdmin, piliin ang tamang EXISTING ORDESK database at i-import ang migrations/V2_706_audit_directory_end_dates.sql mula sa ZIP. Nullable DATE awol_date at termination_date lang ang idinadagdag; rerunnable, walang reset/backfill/status rewrite. I-check ang parehong columns sa Structure. Hindi kailangang i-upload ang SQL sa public web root.

## 2. Manual Copy/Paste, isang file kada hakbang
Sa tamang active ORDESK document root, i-backup muna ang dating file. Copy ang file mula rito, Paste sa exact destination, saka Replace/Overwrite kung compatible ang baseline. Huwag Cut; huwag patagin ang assets/helpers folders.

Upload order at exact destinations:
1. helpers/audit_directory_analytics.php -> helpers/ (bago)
2. helpers/audit_directory_cards.php -> helpers/ (bago)
3. helpers/audit_directory_insights.php -> helpers/ (bago)
4. helpers/audit_directory_context.php -> helpers/
5. helpers/audit_directory.php -> helpers/
6. helpers/audit_directory_dashboard.php -> helpers/
7. assets/audit_directory_insights.js -> assets/ (bago)
8. assets/audit_directory.css -> assets/
9. assets/dashboard_report_export.js -> assets/
10. audit_directory.php -> ROOT, last
11. audit_team.php -> ROOT, last

Huwag i-upload sa public root ang README/manifest/verification. Backup at compatibility review muna bago mag-upload. Ang full-file delivery na ito ay owner-requested hosting follow-up; original diff retained para sa custom-baseline application.

## 3. Paano i-verify sa live
Last Modified at actual response/hash ng exact files. View Page Source: patch-v2.706 at ?v=2.706 sa Audit Directory CSS/new insights JS/shared exporter; My Audit Team may patch-v2.706 at audit_directory.css?v=2.706. Hard refresh pagkatapos makumpirmang tamang files ang served.
Genuine TC/Manager at acting-as: six KPI counts vs Directory IDs, colors/reset/reload, month/quarter/year multi-selection, snapshot/movement data at table parity, tenure dates/filters/sorts/CSV, Grid/Table/Profile/Edit-Save/import, existing team/account links. I-check lahat ng report continuation pages at actual PDF/PNG/Excel. Unauthorized GET/POST/AJAX dapat blocked. Historical snapshots ay unavailable kung walang complete history; hindi fabricated counts. Bell Notifications ON HOLD.

## 4. Rollback
Ibalik ang ACTUAL LIVE seven existing-file backups (helpers/assets muna, root callers last). Puwedeng manatili muna ang apat na unused new runtime files. I-retain ang nullable date columns at captured dates; huwag mag-drop o mag-restore ng lumang DB sa ibabaw ng later employee changes. Kung may bagong TERMINATED records, kailangan ng compatible management UI; huwag baguhin ang status para lang mag-rollback.

## Validation
Packaging-only follow-up: 12/12 source hashes match the verified V2.706 manifest; 8 PHP/2 JS syntax checks on packaged bytes, ZIP CRC/forward paths/source-content checks PASS. Functional/browser/DB tests hindi inulit dahil walang source change. Previous isolated functional/report/role/import/responsive evidence retained in VERIFICATION.json. Real hosting baseline/schema/login/data acceptance at full unrelated-module UAT remain UNVERIFIED. No automatic production deployment.
'''
(dest/'README_FILIPINO.md').write_text(readme,encoding='utf-8',newline='\n')
upload_manifest={'version':'V2.706','delivery':'actual files, owner-requested live-hosting follow-up','production_deployed':False,'actual_hosting_baseline':'UNVERIFIED','prerequisites':manifest['prerequisites'],'files':manifest['files'],'source_unchanged':True,'runtime_files':11,'sql_files':1,'sql':'migrations/V2_706_audit_directory_end_dates.sql'}
(dest/'PATCH_MANIFEST.json').write_text(json.dumps(upload_manifest,indent=2),encoding='utf-8')
old=json.loads((prior/'VERIFICATION.json').read_text(encoding='utf-8'))
old['upload_delivery_followup']={'source_hashes':'12/12 match original verified manifest','syntax_on_packaged_files':checks,'functional_tests_repeated':False,'reason':'packaging-only; no source changes','production_deployed':False,'actual_hosting_baseline':'UNVERIFIED'}
(dest/'VERIFICATION.json').write_text(json.dumps(old,indent=2),encoding='utf-8')
expected={f['path'] for f in manifest['files']}|{'README_FILIPINO.md','PATCH_MANIFEST.json','VERIFICATION.json'}
actual={p.relative_to(dest).as_posix() for p in dest.rglob('*') if p.is_file()}
assert actual==expected,(actual-expected)
archive=dest.with_suffix('.zip')
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for path in sorted(expected):z.write(dest/path,path)
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None and set(z.namelist())==expected
    assert all('\\' not in name for name in z.namelist())
    for path in expected:assert z.read(path)==(dest/path).read_bytes()
    for f in manifest['files']:assert sha(z.read(f['path']))==f['after_sha256']
receipt={'status':'PASS','folder':str(dest),'zip':str(archive),'entries':len(expected),'runtime_files':11,'sql_files':1,'sha256':sha(archive.read_bytes()),'syntax_checks':len(checks),'production_deployed':False}
(Path(__file__).parent/'upload-delivery.json').write_text(json.dumps(receipt,indent=2),encoding='utf-8')
vault=desktop/'ORDESK-Vault'
backup=root/'_codex_backups/V2.706_live_upload_delivery_20261023/vault'
note=f'''\n## V2.706 actual live-upload delivery follow-up — 23 October 2026\nOwner requested the Desktop patch for live hosting. Prepared Desktop/PATCH_V2_706_Audit_Directory_LIVE_UPLOAD folder + ZIP: exactly 11 current runtime files + migrations/V2_706_audit_directory_end_dates.sql + README_FILIPINO.md/PATCH_MANIFEST.json/VERIFICATION.json (15 entries). This hosting-upload follow-up provides actual files; original unified diff remains in Desktop/Codex for custom-baseline staging. Source unchanged and all 12 hashes match the verified V2.706 manifest. Packaged 8 PHP/2 JS lint, ZIP CRC/forward paths/content/hash checks PASS. Functional/browser/DB tests not repeated for packaging only. Filipino backup-first SQL/upload-one-file-at-a-time/root-callers-last/verification/rollback guide included. Actual hosting baseline/compatibility remains UNVERIFIED; no production deployment. Prerequisites unchanged; no unchanged dependency/full-project resend. Keep nullable dates/new TERMINATED data during rollback; compatible management UI required. Bell Notifications ON HOLD. ZIP SHA-256: {receipt['sha256']}. Next: actual hosting backup/compatibility check and genuine acceptance before manual deployment.\n'''
for rel in ['NEXT.md','system design.md','plans/V2.695-audit-directory-ui.md']:
    p=vault/rel;b=backup/rel;b.parent.mkdir(parents=True,exist_ok=True)
    if not b.exists():shutil.copy2(p,b)
    s=p.read_text(encoding='utf-8-sig')
    if '## V2.706 actual live-upload delivery follow-up' not in s:p.write_text(s+note,encoding='utf-8',newline='\n')
print(json.dumps(receipt))
