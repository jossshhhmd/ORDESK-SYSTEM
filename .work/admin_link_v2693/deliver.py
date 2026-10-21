from pathlib import Path
import json,hashlib,subprocess,zipfile,difflib
R=Path.cwd();W=R/'.work/admin_link_v2693';D=Path('C:/Users/John Joshua/Desktop');V=D/'ORDESK-Vault';C=D/'Codex'
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
app=['users.php','helpers/audit_personnel.php','helpers/audit_personnel_admin.php']
packages=[D/'Claude code/PATCH_V2_686_Team_Coordinator_Audit_Directory',C/'PATCH_V2_689_Audit_Personnel_Complete',C/'PATCH_V2_690_Audit_Position_Auto_JD',C/'PATCH_V2_691_Audit_Personnel_Clean_Copy',C/'PATCH_V2_692_Audit_Directory_Personal_Information_Import']
expected={}
for package in packages:
 m=package/'PATCH_MANIFEST.json'
 if m.exists():
  data=json.loads(m.read_text(encoding='utf-8-sig'))
  entries=data if isinstance(data,list) else data['files']
  for f in entries:
   path=f.get('path',f.get('relative_path',''))
   if path.endswith(('.php','.js','.css','.json'))and not path.startswith(('migrations/','PATCH_','VERIFICATION','BASELINE','DEPLOYMENT'))and(R/path).is_file():expected[path]=(package,f)
 else:
  for path in ['users.php','helpers/access.php','helpers/admin_user_control.php']:
   if(package/path).is_file():expected[path]=(package,{'path':path,'sha256':sha(package/path)})
# Only the existing personnel/account/profile dependency chain is relevant.
required=['helpers/access.php','helpers/admin_user_control.php','helpers/audit_directory.php','helpers/audit_personnel_schema.php','helpers/personnel_access.php','profile.php','audit_team.php','config/audit_job_descriptions.json','assets/audit_personnel.css','helpers/security.php','helpers/bootstrap.php','helpers/password_policy.php','helpers/dorm.php','config/database.php']
checks=[]
for path in required:
 p=R/path;assert p.is_file(),path
 f={'path':path,'installed_sha256':sha(p),'exists':True}
 if path in expected:
  package,item=expected[path];f.update(reference_package=package.name,reference_sha256=item['sha256'],matches=p.is_file()and sha(p)==item['sha256']);assert f['matches'],f
 else:f['reference_package']='unchanged core dependency, no delivery baseline hash available'
 checks.append(f)
assert len([x for x in checks if x.get('matches')])>=8,checks
baseline={'required_dependencies':checks,'proven_missing_dependencies':[],'unchanged_dependencies_resent':[],'local_baseline':'V2.692 personnel files over V2.690/V2.691 and V2.689/V2.686; schema 2688','live_baseline':'Hosting not inspected; last owner-confirmed vault deployment V2.683. User confirms Glaiza exists on live.'}
for path in ['users.php','helpers/audit_personnel.php']:
 if path in expected:
  package,item=expected[path];before=(package/path).read_text(encoding='utf-8-sig');after=(R/path).read_text(encoding='utf-8-sig')
  (W/(Path(path).stem+'_review.diff')).write_text(''.join(difflib.unified_diff(before.splitlines(True),after.splitlines(True),fromfile=package.name+'/'+path,tofile=path)),encoding='utf-8')
syntax=[]
for path in app:
 p=subprocess.run(['php','-l',path],capture_output=True,text=True);assert p.returncode==0,p.stdout+p.stderr;syntax.append({'file':path,'result':'PASS'})
scripts=__import__('re').findall(r'<script[^>]*>(.*?)</script>',(R/'users.php').read_text(encoding='utf-8'),__import__('re').S)
for i,s in enumerate(scripts):
 if not s.strip():continue
 f=W/f'users_inline_{i}.js';f.write_text(s,encoding='utf-8');p=subprocess.run(['node','--check',str(f)],capture_output=True,text=True);assert p.returncode==0,p.stderr
syntax.append({'file':'users.php existing inline JavaScript','result':'PASS; node --check (no JS asset changed)'})
verification=json.loads((W/'verification.json').read_text());verification['syntax']=syntax;verification['preservation']=json.loads((W/'preservation.json').read_text());verification['limitations']=['Synthetic sessions and isolated records only; no real login credentials used.','No browser/mobile visual verification or production/hosting verification.','Glaiza live identity, Directory Position and actual profile remain pending manual authorized review/link after deployment.'];assert all(s['result']=='PASS'for s in verification['scenarios'])
name='PATCH_V2_693_Admin_Audit_Account_Link';P=D/name;assert not P.exists(),'Do not overwrite an existing delivery';P.mkdir()
for path in app:
 dest=P/path;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes((R/path).read_bytes())
(P/'BASELINE.json').write_text(json.dumps(baseline,indent=2),encoding='utf-8')
(P/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
readme='''# V2.693 — System Admin Audit account linking

Kailangan muna: V2.692 personnel baseline (V2.690 four-Position/JD mapping, V2.691 clean copy, V2.689 personnel runtime at V2.686 account/TC prerequisites), existing schema version 2688. Huling owner-confirmed live sa vault: V2.683 lamang; hindi ito patunay na kulang ang anumang file sa hosting. I-verify muna ang naka-install na baseline. Hindi standalone/cumulative ang patch.

## Laman at destinasyon
- `users.php` — PALITAN sa project root: existing User Control account-edit link/review/confirmation at server guards; sentinel `<!-- patch-v2.693 -->`, build meta `users V2.693`.
- `helpers/audit_personnel.php` — PALITAN sa `helpers/`: shared one-to-one link validation/storage, idempotent repeat, unchanged Staff-only guard, actionable TC/Manager profile message at profile sentinel V2.693.
- `helpers/audit_personnel_admin.php` — BAGONG file sa `helpers/`: privileged workspace validation, exact ID/code review, explicit Position correction, transaction/CSRF/minimal audit logs, English form rendered with existing User Control controls.
- `PATCH_V2_693_README.md`, `PATCH_MANIFEST.json`, `BASELINE.json`, `VERIFICATION.json` — gabay/evidence lamang; huwag i-upload bilang application files.

Walang SQL, bagong schema, migration, auto-import o automatic account link. Huwag ulitin ang lumang migrations para sa patch na ito. Walang JS/CSS asset na binago kaya walang bagong asset `?v=`; existing inline JS syntax checked. Walang individually proven missing dependency; walang lumang patch files na nire-send. Required installed dependency hashes nasa BASELINE.json. Calendar, manpower, imports at JD content hindi binago.

## Backup at upload — isa-isang file, tamang folder
1. I-backup muna ang live `users.php` at `helpers/audit_personnel.php` sa hiwalay na backup folder; kung may existing `helpers/audit_personnel_admin.php`, i-backup din bago palitan. Local pre-review backup: `_codex_backups/V2.693_review_20261021/` (preserved existing in-progress local files; hindi clean pre-task snapshot).
2. Sa hosting project `helpers/`, Copy/Paste ang bagong `audit_personnel_admin.php` mula sa patch `helpers/`.
3. Sa hosting project `helpers/`, Copy/Paste at overwrite ang `audit_personnel.php` mula sa patch `helpers/`.
4. Sa hosting project root kung nasaan ang kasalukuyang `users.php`, Copy/Paste at overwrite ang patch `users.php`.
5. Huwag i-flatten o i-drag ang buong folder papunta sa root. ZIP uses forward-slash paths; i-check ang SHA-256/bytes sa manifest at Last Modified sa tatlong destinasyon. Panatilihin ang naunang deployed files.

## Eksaktong pag-link kay Glaiza pagkatapos ng deployment
1. Bumalik muna sa genuine System Admin workspace gamit ang existing Return to System Admin control kung acting mode. Ang System Admin acting as TC/Manager/Staff ay hindi pinapayagang gamitin ang privileged action; hindi rin ito nabubuksan ng custom User Control permission.
2. Buksan ang User Control (`users.php`), hanapin ang EXISTING account ni Glaiza. I-verify ang exact User ID at login email sa may-ari o verified account record; hindi sapat ang kaparehong pangalan. Dapat existing role TC o MANAGER at department AUDIT. Huwag gumawa ng bagong account o magpalit ng role.
3. Sa existing account row, click **Edit**, pagkatapos **Link Audit Directory**. Hindi kailangang i-save ang account-edit fields. Sa review page, tingnan ang Account ID/name/login email/role/department/access.
4. Ilagay ang Directory Employee Code **14570**, click **Review Employee**. I-verify ang code/name/Position/employment status sa employee record. Kapag hindi ang tamang employee o may conflict, Cancel; huwag mag-unlink, overwrite o reassign para lang magpatuloy.
5. Dapat **Audit Team Coordinator** ang Directory Position ni Glaiza. Hindi pa ito live-verified sa run na ito. Kung blank o mali, ang authorized Admin ay tahasang pipili ng Audit Team Coordinator sa **Directory Position**; walang role-based inference. I-check ang **I verified this account and employee.** Pagkatapos click **Confirm Position and Link**. Ang Position correction at link ay sabay na nase-save; walang hiwalay na Job Assignment.
6. Kung non-ACTIVE ang employee, may malinaw na warning at hiwalay na acknowledgment: ang pag-confirm ay magdi-disable ng account. Huwag magpatuloy kung hindi iyon ang authorized na layunin. Ang INACTIVE account na nilink sa ACTIVE employee ay mananatiling INACTIVE; walang automatic activation.
7. Buksan ang linked account profile / System Admin Open Workspace as Glaiza → Profile. I-verify ang code 14570, Position Audit Team Coordinator at buong Reports To/Section/Primary Functions/Duties/Sections Involved/Time Frame. Ang effective employee account ang binabasa, hindi ang Admin actor. Bumalik sa System Admin pagkatapos.

## Paano i-verify sa live
- Sa genuine System Admin `users.php`: View Page Source, hanapin ang `patch-v2.693` at `users V2.693`. Last Modified/size/SHA-256 ng lahat ng tatlong files dapat tugma. Walang bagong `?v=` dahil walang changed asset. Hard refresh pagkatapos ng upload.
- Sa linked profile: View Page Source, hanapin ang `patch-v2.693` sa JD section at kumpletong JD. Unlinked profile ay walang JD sentinel; gamitin muna ang users-page sentinel.
- Unauthorized direct GET/POST/AJAX ay server-rejected; custom User Control access ay hindi privileged-link authority. Ang ordinary TC/Manager My Audit Team ay Staff/AUDIT-only pa rin.
- Review ay walang link write; Confirm lamang ang mutation at may CSRF + expiring one-use review. Changed account/employee details require a fresh review. Same exact link ay walang duplicate; mismatched links/codes fail without reassignment. InnoDB row locks at existing unique employee/account/code constraints ang gamit; errors roll back.
- Audit activity actions: ADMIN_LINK_REVIEW, ADMIN_ACCOUNT_LINK, ADMIN_LINK_UNCHANGED, ADMIN_LINK_POSITION, ADMIN_LINK_BLOCKED; privileged logs carry Admin/account/employee IDs and code without contact data/credentials/JD. Existing shared personnel logging remains.

## Verification at limitasyon
Tatlong focused scenarios PASS sa scratch DB na schema lamang ang kinopya, synthetic accounts/employees at sessions lamang: (1) actual User Control → TC/Manager link → complete actual profile JD in direct/acting modes; (2) unauthorized direct/AJAX GET/POST + CSRF rejection, ordinary Staff create/link/status workflow; (3) conflicts/repeats, explicit Position correction, inactive/access/session rules, concurrent Admin link attempts (one winner), preserved role/department/credentials and minimal logs. Tatlong PHP lint + existing inline JS node --check PASS. Walang bagong JS asset. Original users/Directory/links/activity logs/Calendar fingerprints unchanged; scratch DB removed; walang migration run.

Hindi na-test: authenticated browser/mobile layout, totoong live login/hosting/deployed baseline, actual Glaiza identity/14570 Position/link/profile. Test-harness setup issues were corrected before the final three-scenario run. Hindi ito production deployment o patunay na linked na si Glaiza. User confirmed account exists on live; no local match/code 14570 was present. Pending ang exact identity at authorized manual live linking.

Rollback: ibalik ang live backups ng dalawang replaced files; ibalik ang dating admin helper kung mayroon, o alisin lamang ang bagong admin helper kung wala dati. Code rollback does not unlink a confirmed employee or undo an authorized Position correction. Walang automatic data rollback/reassignment; i-review nang hiwalay ang anumang confirmed data action.
'''
(P/'PATCH_V2_693_README.md').write_text(readme,encoding='utf-8')
files=[]
for p in sorted(P.rglob('*')):
 if p.is_file():
  path=p.relative_to(P).as_posix();files.append({'path':path,'action':('add'if path=='helpers/audit_personnel_admin.php'else'replace')if path in app else'documentation','bytes':p.stat().st_size,'sha256':sha(p)})
manifest={'patch':'V2.693','prerequisite':'Installed V2.692 personnel baseline and V2.690/V2.689/V2.686 prerequisites; schema 2688','sql_required':False,'asset_changes':False,'proven_missing_dependencies':[],'production_action':False,'manifest_self_hash':'excluded','files':files}
(P/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
Z=D/(name+'.zip')
assert not Z.exists()
with zipfile.ZipFile(Z,'w',zipfile.ZIP_DEFLATED)as z:
 for p in sorted(P.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(P).as_posix())
with zipfile.ZipFile(Z)as z:
 assert z.testzip()is None and all('\\'not in n for n in z.namelist())
 assert sorted(z.namelist())==sorted([f['path']for f in files]+['PATCH_MANIFEST.json'])
 for f in files:assert hashlib.sha256(z.read(f['path'])).hexdigest()==f['sha256']
(W/'delivery.json').write_text(json.dumps({'folder':str(P),'zip':str(Z),'zip_sha256':sha(Z),'files':files,'baseline_hash_matches':sum(x.get('matches',False)for x in checks)},indent=2),encoding='utf-8')
print(json.dumps({'package':str(Z),'application_files':app,'dependency_hashes_matched':sum(x.get('matches',False)for x in checks),'zip_entries':len(files)+1,'zip_verified':True}))
