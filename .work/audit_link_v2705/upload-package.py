from pathlib import Path
import json,hashlib,shutil,subprocess,zipfile
root=Path.cwd();desktop=Path.home()/'Desktop';prior=desktop/'Codex/PATCH_V2_705_Audit_Account_Linking_Hotfix'
m=json.loads((prior/'BASELINE_AND_MANIFEST.json').read_text());out=desktop/'PATCH_V2_705_Audit_Account_Linking_LIVE_UPLOAD';out.mkdir(exist_ok=True)
for e in m['paths']:
 p=root/e['path'];b=p.read_bytes()
 assert hashlib.sha256(b).hexdigest()==e['after_sha256'],'Source changed since tested patch: '+e['path']
 target=out/e['path'];target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,target)
 if p.suffix=='.php':subprocess.run([r'C:\xampp\php\php.exe','-l',str(target)],check=True,capture_output=True)
 if p.suffix=='.js':subprocess.run(['node','--check',str(target)],check=True,capture_output=True)
m['delivery']='Actual changed runtime files for manual hosting upload; supersedes diff-only delivery for this follow-up. No source changes.'
m['production_deployed']=False
(out/'PATCH_MANIFEST.json').write_text(json.dumps(m,indent=2),encoding='utf-8')
v=json.loads((prior/'VERIFICATION.json').read_text());v['followup']='Packaging only: ten tested runtime files copied byte-for-byte; seven PHP/one JS lint repeated on delivered copies, source hashes verified. Functional/browser/DB tests not repeated; no live action.'
(out/'VERIFICATION.json').write_text(json.dumps(v,indent=2),encoding='utf-8')
order=['helpers/audit_account_linking.php','helpers/audit_field_operations.php','helpers/audit_field_view.php','assets/audit_account_linking.css','assets/audit_field_operations.js','assets/audit_field_operations.css','audit_field_api.php','audit_team.php','audit_calendar.php','admin_users_control.php']
steps='\n'.join(f'{i}. Backup ang existing `{p}` sa hiwalay na live backup folder, tapos Copy/Paste o Upload ang package `{p}` sa actual ORDESK document root `{p}`. '+('Bagong file ito; kung may existing live file, STOP at ipa-reconcile muna.' if next(e for e in m['paths'] if e['path']==p)['change']=='new' else 'Panatilihin ang exact folder path.') for i,p in enumerate(order,1))
readme='''# ORDESK V2.705 - Actual hosting upload files

Ito ang actual changed files para sa live hosting; walang kailangang i-apply na .patch. Latest hotfix lang: 10 runtime files + README + manifest + verification. Hindi buong project export. Source is identical to the previously tested V2.705 patch.

Kailangan muna: V2.704 Audit Field Operations, existing V2.693 personnel account-link helper/runtime at schema marker 2688. WALANG BAGONG SQL sa hotfix na ito. Kung wala ang prerequisite field-events table o helpers sa hosting, STOP at ayusin muna ang verified prerequisite installation. Walang unchanged dependencies na muling isinama; hindi pa independently verified ang actual live baseline.

## Bago upload
Kumpirmahin ang actual ORDESK document root (kung nasaan ang login.php/audit_calendar.php). I-download muna ang 8 existing modified paths at DB recovery export bago magbago ng real account links. Panatilihin ang untouched backups sa hiwalay na folder sa labas ng public webroot. Ang 2 new paths ay dapat absent. Compare actual downloaded before-file SHA-256 sa before_sha256 o normalized-LF before_lf_sha256 sa PATCH_MANIFEST.json; compare required unchanged dependencies sa manifest. Kung magkaiba, huwag basta i-overwrite: reconcile muna ang actual hosting code. Unknown live state is not proof na missing ang dependency.
Sa File Manager, buksan ang package folder at i-upload ang laman nito sa matching document-root paths; huwag ilagay ang buong PATCH_V2_705 folder bilang bagong application directory. Sundin ang helper/assets/API-before-callers order sa ibaba. Huwag mag-upload ng tests, credentials, local backups o buong project.

## Upload, isang file bawat hakbang
'''+steps+'''

README_FILIPINO.md, PATCH_MANIFEST.json at VERIFICATION.json ay delivery references; hindi kailangang i-upload bilang runtime files. Kung may PHP/Node tools sa hosting, lint ang 7 PHP at `node --check assets/audit_field_operations.js`. Na-lint na ang exact delivered copies locally.

## Paano i-verify sa live
1. File Manager: check Last Modified at downloaded after hashes mula sa manifest. View Page Source: `patch-v2.705` sa audit_calendar.php/audit_team.php/admin_users_control.php; field JS/CSS at account-link CSS ay `?v=2.705`. Hard refresh pagkatapos makumpirma ang tamang files.
2. System Admin: bumalik muna sa genuine System Admin workspace -> User Control -> Staff Account Linking. TC/Manager: Audit Directory -> My Audit Team. Acting-as ordinary Staff cannot manage links.
3. Review exact Directory employee ID, existing user ID at verified Employee Code. Never guess Campo/Campos identity by name. Piliin ang tamang existing Audit account, type exact code, Review, identity confirmation at Save. Corrections require reason. Hindi nito awtomatikong nili-link si Rosella o gumagawa ng account.
4. Sign in again/reopen authorized acting-as workspace after linking. Existing Calendar must also contain explicit employee-ID assignments; kung legacy name text lang, authorized coordinator selects verified Directory staff through existing Calendar Edit. Verify real branch/date/team at individual activity. Keep actual Admin actor separate from effective employee.
5. Browser Network: versioned JS/CSS should return actual asset bodies with 200. `audit_field_api.php?action=list` must return JSON: 401 session/access, 403 effective-role permission, 503 incomplete setup; HTML/login/PHP output needs investigation. Unlinked users get exact contact-Coordinator message; no assignments gets empty state; API failure gets Retry. Check mobile Menu/cards/details and a permitted activity update.
No claim na live fixed until these checks pass. Actual live root trigger, Rosella identity/assignments at production schema/permissions remain unverified.

## Rollback
Restore the 8 actual-live before-files from your backup: helpers/assets/API first, callers last. Remove the 2 new files only if their current hashes still match this package and no later code depends on them. WALANG DB deletion/downgrade: keep account mappings, field events at audit logs. A deliberate account-link correction uses the audited authorized UI; do not restore a whole DB over later transactions.

## Verification / exact ZIP contents
7 PHP at 1 JS syntax PASS on packaged copies; all 10 runtime hashes match the previously tested V2.705 manifest; ZIP CRC/forward-slash paths/byte equality verified. Functional/browser/DB tests were not repeated for this packaging-only follow-up. Prior three isolated test groups are recorded in VERIFICATION.json. Bell notifications remain ON HOLD; no SMS/email/bell edits; no live deployment performed.
'''+ '\n'.join('- '+p for p in order)+ '\n- README_FILIPINO.md\n- PATCH_MANIFEST.json\n- VERIFICATION.json\n'
(out/'README_FILIPINO.md').write_text(readme,encoding='utf-8')
expected=set(order+['README_FILIPINO.md','PATCH_MANIFEST.json','VERIFICATION.json']);actual={p.relative_to(out).as_posix() for p in out.rglob('*') if p.is_file()};assert actual==expected
zpath=desktop/(out.name+'.zip')
with zipfile.ZipFile(zpath,'w',zipfile.ZIP_DEFLATED) as z:
 for rel in sorted(expected):z.write(out/rel,rel)
with zipfile.ZipFile(zpath) as z:
 assert z.testzip() is None and set(z.namelist())==expected
 for rel in z.namelist():assert '\\' not in rel and z.read(rel)==(out/rel).read_bytes()
receipt='\nV2.705 hosting-upload delivery follow-up: owner requested the Desktop live-hosting patch. Created Desktop/PATCH_V2_705_Audit_Account_Linking_LIVE_UPLOAD folder + .zip, exactly 10 actual changed runtime files + README_FILIPINO.md + PATCH_MANIFEST.json + VERIFICATION.json (13 entries). This actual-file request supersedes diff-only delivery for this follow-up; original Desktop/Codex diff retained. Runtime source unchanged; all delivered hashes match tested V2.705 manifest, seven PHP/one JS syntax and ZIP CRC/forward-path/content checks PASS. Filipino backup-first one-file-at-a-time upload/rollback guide included; no new SQL/unchanged dependencies. Functional/browser/DB tests not repeated for packaging only. Live compatibility/real Rosella identity and deployment remain UNVERIFIED; no live action. Notifications ON HOLD.\n'
vault=desktop/'ORDESK-Vault';backup=root/'_codex_backups/V2.705_upload_delivery_20261023/vault'
for rel in ['NEXT.md','modules/audit-calendar.md']:
 p=vault/rel;b=backup/rel;b.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,b)
 s=p.read_text(encoding='utf-8-sig')
 if rel=='NEXT.md':
  at=s.index('\n## V2.704');s=s[:at]+receipt+s[at:]
 else:s+=receipt
 p.write_text(s,encoding='utf-8',newline='\n')
print(json.dumps({'folder':str(out),'zip':str(zpath),'runtime_files':10,'zip_entries':13,'sha256':hashlib.sha256(zpath.read_bytes()).hexdigest(),'verification':'PASS','vault_updated':True,'live_deployed':False}))
