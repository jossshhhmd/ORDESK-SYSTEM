from pathlib import Path
import difflib,hashlib,json,subprocess,zipfile,tempfile
root=Path.cwd();work=root/'.work/audit_link_v2705';backup=root/'_codex_backups/V2.705_20261023'
delivery=Path.home()/'Desktop/Codex';delivery.mkdir(exist_ok=True)
folder=delivery/'PATCH_V2_705_Audit_Account_Linking_Hotfix';folder.mkdir(exist_ok=True)
name='ORDESK_AUDIT_ACCOUNT_LINKING_HOTFIX_20261023.patch'
paths=['admin_users_control.php','audit_team.php','audit_calendar.php','audit_field_api.php','helpers/audit_account_linking.php','helpers/audit_field_operations.php','helpers/audit_field_view.php','assets/audit_account_linking.css','assets/audit_field_operations.js','assets/audit_field_operations.css']
def norm(b):return b.decode('utf-8-sig').replace('\r\n','\n').replace('\r','\n').encode()
def sha(b):return hashlib.sha256(b).hexdigest()
stage=Path(tempfile.mkdtemp(prefix='stage-',dir=work));entries=[];diff=''
for path in paths:
 old=backup/path;before=old.read_bytes() if old.exists() else b'';after=(root/path).read_bytes();new=not old.exists()
 if not new:
  p=stage/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(norm(before))
 diff+='diff --git a/'+path+' b/'+path+'\n'+('new file mode 100644\n' if new else '')
 diff+=''.join(difflib.unified_diff(norm(before).decode().splitlines(True),norm(after).decode().splitlines(True),fromfile='/dev/null' if new else 'a/'+path,tofile='b/'+path,n=3))
 entries.append({'path':path,'change':'new' if new else 'modified','bytes':len(after),'before_sha256':None if new else sha(before),'before_lf_sha256':None if new else sha(norm(before)),'after_sha256':sha(after),'after_lf_sha256':sha(norm(after))})
patch=delivery/name;patch.write_text(diff,encoding='utf-8',newline='\n');(folder/name).write_bytes(patch.read_bytes())
subprocess.run(['git','init','--quiet',str(stage)],check=True);subprocess.run(['git','-C',str(stage),'config','core.autocrlf','false'],check=True)
def git(*args,ok=True):
 r=subprocess.run(['git','-C',str(stage),*args],capture_output=True,text=True)
 if ok and r.returncode:raise RuntimeError(r.stderr)
 return r
git('apply','--check',str(patch));git('apply',str(patch))
for e in entries:assert norm((stage/e['path']).read_bytes())==norm((root/e['path']).read_bytes()),e['path']
for p in paths:
 if p.endswith('.php'):subprocess.run([r'C:\xampp\php\php.exe','-l',str(stage/p)],check=True,capture_output=True)
 if p.endswith('.js'):subprocess.run(['node','--check',str(stage/p)],check=True,capture_output=True)
git('apply','--reverse','--check',str(patch));git('apply','--reverse',str(patch))
for e in entries:
 p=stage/e['path'];assert (not p.exists()) if e['change']=='new' else sha(norm(p.read_bytes()))==e['before_lf_sha256']
git('apply',str(patch));assert git('apply','--check',str(patch),ok=False).returncode!=0
deps=[]
for p in ['helpers/audit_personnel.php','helpers/audit_personnel_admin.php','helpers/audit_directory.php','helpers/audit_personnel_schema.php','helpers/access.php','helpers/admin_user_control.php','helpers/personnel_access.php','helpers/security.php','helpers/bootstrap.php','helpers/audit_calendar.php','assets/audit_calendar.js','assets/audit_calendar.css','assets/audit_personnel.css','config/audit_job_descriptions.json','migrations/V2_704_audit_field_operations.sql']:
 b=(root/p).read_bytes();deps.append({'path':p,'sha256':sha(b),'lf_sha256':sha(norm(b))})
baseline_matches=[]
prior_zip=next(p for p in [Path.home()/'Desktop/PATCH_V2_704_Audit_Field_Operations_LIVE_UPLOAD.zip',delivery/'PATCH_V2_704_Audit_Field_Operations_LIVE_UPLOAD.zip'] if p.exists())
with zipfile.ZipFile(prior_zip) as z:
 for e in entries:
  if e['path'] in z.namelist() and e['change']=='modified':
   assert norm(z.read(e['path']))==norm((backup/e['path']).read_bytes()),e['path'];baseline_matches.append(e['path'])
manifest={'patch':'V2.705','date':'2026-10-23','baseline':'Installed V2.704 field operations + V2.693 personnel account-link helper and existing Audit Directory; actual production UNVERIFIED','production_compatibility':'UNVERIFIED - no live URL, hosting files, real-account session or production schema supplied','paths':entries,'unchanged_prerequisites_not_bundled':deps,'local_v2704_upload_baseline_matches':baseline_matches,'patch_sha256':sha(patch.read_bytes()),'source_backup':str(backup),'database_changes':'NONE; existing schema 2688, unique employee/user constraints and V2.704 field table required','root_docs_changed_not_in_runtime_diff':['ARCHITECTURE.md','RULES.md']}
(folder/'BASELINE_AND_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
verification={'date':'2026-10-23','local_status':'IMPLEMENTED AND VALIDATED with isolated synthetic accounts and genuine acting-as function','groups':[
 {'group':1,'result':'PASS','scope':'Direct Admin and TC Staff account linking; exact identity review; conflict prevention; reasoned corrections; repeat idempotency; CSRF; unauthorized GET/POST; privileged target scope; transactional actor/effective log; expired/stale review; no duplicate accounts'},
 {'group':2,'result':'PASS','scope':'Linked schedules, branch/date/team, independent field update and history, persistence, genuine ordesk_admin_open_workspace initiation, actual actor vs effective user IDs, empty and unlinked states'},
 {'group':3,'result':'PASS','scope':'API 503, invalid JSON, network, timeout, missing asset, invalid config, missing field table, Retry; mobile 360/390/430 and geometry/screenshots, corrected menu specificity and acting-banner overlap'}],
 'syntax':{'php_files':7,'js_files':1,'result':'PASS','reconstructed_patch_linted':True},
 'corrections_during_verification':['Test router duplicate require corrected','Numeric/string fixture assertion corrected; remaining checks resumed without repeating successful activity writes','Mobile admin sidebar specificity corrected after screenshot review; open/closed state rechecked'],
 'source_preservation':json.loads((work/'preservation.json').read_text(encoding='utf-8-sig')),
 'actual_local_data':{'schedules':723,'legacy_ROSELLA_schedules':74,'Directory_rows':0,'account_links':0,'employee_ID_assignments':0,'verified_Rosella_login_found':False,'auto_linked_any_real_account':False},
 'not_verified':['Exact live loading trigger/network response/deployed JS/API/version/schema','Rosella Campo vs Campos identity or actual live employee/user IDs','Real password login and production permissions','Production deployment and multi-worker concurrency','Full existing Calendar import/report exports (not changed)'],
 'source_root_causes':'Existing direct System Admin cannot access My Audit Team; old view has static loading placeholder, JS silently returns when config missing and failed list only updates message while retaining placeholder. Underlying live trigger remains UNDETERMINED.',
 'test_isolation':'Separate loopback server, schema-only scratch DB, synthetic accounts; notification polling stubbed ONLY in test router. Original application data fingerprint-identical.',
 'package_checks':['baseline comparison','forward check/apply','final content equality','reverse check/apply','identical baseline restore','repeat apply rejected','reconstructed lint','ZIP CRC/forward paths/content'],
 'production_deployed':False,'notifications':'ON HOLD'}
(folder/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
table='\n'.join('| '+p+' | '+('root' if '/' not in p else p.split('/')[0]+'/')+' |' for p in paths)
readme='''# ORDESK V2.705 - Audit Account Linking Hotfix

LOCALHOST IMPLEMENTED / TESTED. LIVE HOSTING: HINDI NA-DEPLOY; compatibility at actual root cause sa live ay UNVERIFIED.
Kailangan muna: V2.704 Audit Field Operations at V2.693 existing account-link helper/personnel runtime, existing Directory schema marker 2688. Hindi sapat ang version label: ikumpara ang ACTUAL hosting files/schema sa manifest. Walang unchanged dependencies o lumang patches na muling isinama.

## Eksaktong laman ng ZIP
- ORDESK_AUDIT_ACCOUNT_LINKING_HOTFIX_20261023.patch
- README_FILIPINO.md
- BASELINE_AND_MANIFEST.json
- VERIFICATION.json

Diff-only: 8 modified runtime files at 2 new files. Walang buong project export, tests, credentials, DB dump o unrelated files. HINDI sapat na i-upload ang .patch sa hosting: i-apply muna sa verified staging copies at saka i-upload ang results.

## Mga file / destinasyon
| File | Saan ilalagay |
|---|---|
'''+table+'''

Root ARCHITECTURE.md at RULES.md ay updated sa localhost lang, hindi kasama sa runtime diff.

## Saan ang account linking
System Admin: bumalik muna sa genuine System Admin workspace -> User Control -> Staff Account Linking. Maaari rin sa Audit Calendar -> Staff Account Linking o `audit_team.php#staff-account-linking`.
Authorized Audit TC/Manager: Audit Directory -> My Audit Team -> Staff Account Linking. Staff-only ang kanilang target scope; privileged AUDIT TC/Manager targets ay genuine Admin only. Acting-as Staff cannot open/manipulate links. Acting-as TC retains existing Staff-only scope, with actual Admin actor logged separately. Walang role/permission inheritance.
Piliin ang Directory staff ID + existing Audit user ID, i-type ang exact Employee Code, Review, i-verify ang dalawang identity at Save. Corrections need a reason and second confirmation. Hindi awtomatikong pinapalitan ang link ng ibang account. Hindi gumagawa ng account ang linking. Ang existing Create Staff function ay nananatili sa authorized coordinator lang.
Hindi ipagpapalagay na iisang tao ang Campo/Campos. Huwag link batay sa pangalan lang. Local has 74 legacy ROSELLA schedules pero walang verified Rosella login/Directory record/ID assignment; hindi ito ebidensiya ng live state. Walang real account link o historical-name backfill na ginawa.
Matapos ma-link: sign in again / reopen authorized acting-as workspace. Dapat may employee-ID assignments din ang Calendar. Kung legacy text lang, authorized coordinator explicitly selects verified Directory staff sa existing Calendar Edit; walang guessed bulk conversion. Existing assignments/history/report KPIs remain.

## Cause / compatibility
Confirmed sa inspected source: direct Admin was excluded from existing My Audit Team guard; old staff view used static Loading text; missing config silently stopped JS and failed API left that text behind. New state is server-rendered with visible errors/Retry, exact unlinked text, bounded 20s requests and initialization recovery. API authorization uses effective user; real actor is retained for updates/logs. Session lock is released before field queries.
Actual LIVE trigger (missing/wrong asset, API authorization/JSON, schema or deployment inconsistency) cannot be established without actual hosting files/network/session. Huwag sabihing live fixed o missing mapping lang ang dahilan.

## Database
WALANG bagong SQL/migration sa V2.705. Existing InnoDB users, Directory, one-to-one audit_personnel_links, activity_logs at V2.704 audit_cal_field_events ang kailangan. Walang schema/data reset. Existing link actions are deliberate business writes, not installation-time migration.
Kung wala ang V2.704 table o personnel schema sa live, STOP: gamitin ang original verified prerequisite migration after DB backup; huwag gumawa ng duplicate users o force-apply itong hotfix sa incomplete baseline. I-check ang exact columns/unique indexes/engines; field API gives setup error.

## Backup at apply sa STAGING PC lamang
1. Kumpirmahin ang actual live document root. I-download ang 8 existing modified files at lahat ng unchanged prerequisites sa manifest. Itabi ang untouched actual-live copies sa hiwalay na backup folder, kasama ang selected live DB export bago mag-correct ng links. Huwag localhost backup ang gamitin bilang live rollback copy.
2. Ang 2 new paths ay dapat absent. Kung may different file o hash, STOP at reconcile sa actual live baseline. Hindi unverified status ang dahilan para mag-resend ng lumang patches o mag-overwrite ng live changes.
3. Kailangan ng Git, PHP at Node sa staging PC. Palitan ang staging path sa commands; HINDI application root ang staging folder.

```powershell
$stage = 'C:\\ORDESK-LIVE-STAGING-V2705'
$package = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Codex\\PATCH_V2_705_Audit_Account_Linking_Hotfix'
$patch = Join-Path $package 'ORDESK_AUDIT_ACCOUNT_LINKING_HOTFIX_20261023.patch'
$m = Get-Content -Raw -LiteralPath (Join-Path $package 'BASELINE_AND_MANIFEST.json') | ConvertFrom-Json
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Normalized-Hash([string]$path) {
    $text = [IO.File]::ReadAllText($path).Replace("`r`n", "`n").Replace("`r", "`n")
    $hash = [Security.Cryptography.SHA256]::Create()
    try { ([BitConverter]::ToString($hash.ComputeHash($utf8.GetBytes($text)))).Replace('-', '').ToLowerInvariant() }
    finally { $hash.Dispose() }
}
foreach ($entry in $m.paths) {
    $path = Join-Path $stage $entry.path
    if ($entry.change -eq 'new') {
        if (Test-Path -LiteralPath $path) { throw "STOP: new path exists: $path" }
    } else {
        if ((Normalized-Hash $path) -ne $entry.before_lf_sha256) { throw "STOP: baseline differs: $path" }
        $text = [IO.File]::ReadAllText($path).Replace("`r`n", "`n").Replace("`r", "`n")
        [IO.File]::WriteAllText($path, $text, $utf8)
    }
}
foreach ($entry in $m.unchanged_prerequisites_not_bundled) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.lf_sha256) { throw "STOP: prerequisite differs: $($entry.path)" }
}
git -C $stage init --quiet
if ($LASTEXITCODE -ne 0) { throw 'STOP: staging init failed' }
git -C $stage config core.autocrlf false
git -C $stage apply --check $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch dry-run failed' }
git -C $stage apply $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch apply failed' }
foreach ($entry in $m.paths) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.after_lf_sha256) { throw "STOP: result differs: $($entry.path)" }
}
```

Patakbuhin `php -l` sa 7 PHP at `node --check` sa assets/audit_field_operations.js sa reconstructed staging results. Huwag force/reject/partial-apply. Kapag walang baseline match, ipasuri ang actual hosting files.

## Manual upload: dependencies muna, callers huli
Backup bawat destination bago palitan. Upload helpers/audit_account_linking.php, helpers/audit_field_operations.php, helpers/audit_field_view.php; sunod assets/audit_account_linking.css, assets/audit_field_operations.js, assets/audit_field_operations.css; sunod audit_field_api.php; huli audit_team.php, audit_calendar.php, admin_users_control.php. Preserve relative paths. Walang automatic live deploy.

## Paano i-verify sa live
1. File Manager: Last Modified at actual downloaded file hashes should match staging after hashes. View Page Source: `patch-v2.705`; audit_calendar.php loads audit_field_operations.js/.css `?v=2.705`; audit_team.php loads audit_account_linking.css `?v=2.705`. Hard refresh pagkatapos makumpirma ang tamang files. Kung stale pa matapos tamang body/hash, saka suriin hosting OPcache/CDN; huwag gawing assumption ang cache.
2. Directly open versioned assets: HTTP 200, actual JS/CSS body, tamang Content-Type. Sa authenticated effective Audit user, check `audit_field_api.php?action=list`: HTTP status + JSON `ok`/`mapping_required`/person ID. 401 = session/access; 403 = effective permission; 503 = incomplete schema; HTML/login/PHP error = response/deployment issue. Huwag i-share ang cookies/tokens.
3. Genuine System Admin User Control has linking button. Verify Rosella's exact employee code and account ID using existing verified records; resolve Campo/Campos manually. Review/confirm only after reliable verification. Verify link uniqueness, actual branch/date/team and field event actor/effective IDs. Existing Calendar employee-ID assignments are required independently of linking.
4. Open authorized acting-as Rosella workspace: linked own schedule or exact unlinked state, clear no-assignment state, Retry after request failure. Ordinary Staff direct URL/POST cannot link. Check mobile Menu, branch cards, details and independent updates. Do not finalize production status until these actual hosting checks pass.

## Rollback
Restore the 8 actual-live before-files (helpers/assets/API first; callers last). Remove only the 2 NEW patch-owned files if their current hashes still equal manifest after hashes and no other code depends on them. No schema downgrade or data deletion. Keep staff mappings, field events and audit logs; correct a mapping through the audited authorized correction flow, never restore the whole live DB over later transactions.
Optional code rollback in untouched staging: `git apply --reverse --check <patch>` then `git apply --reverse <patch>`; compare restored baseline hashes before any manual upload. Restoring code does not undo deliberately saved account links.

## Verification / limits
Three isolated synthetic HTTP/browser scenario groups PASS; genuine existing acting-as function exercised; syntax, reconstructed diff forward/reverse/content, repeat rejection and ZIP checks PASS. See VERIFICATION.json for actual scope/corrections. Original local tables fingerprint-identical. Real Rosella login/identity/schedules, actual live schema/baseline/request failure, production deployment and multi-worker concurrency NOT verified. Bell notifications remain ON HOLD; no SMS/email/bell runtime changes.
'''
(folder/'README_FILIPINO.md').write_text(readme,encoding='utf-8',newline='\n')
zip_path=delivery/(folder.name+'.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(folder.iterdir()):z.write(p,p.name)
with zipfile.ZipFile(zip_path) as z:
 assert z.testzip() is None
 assert len(z.namelist())==4
 for p in z.namelist():assert '\\' not in p and z.read(p)==(folder/p).read_bytes()
result={'patch':str(patch),'folder':str(folder),'zip':str(zip_path),'zip_sha256':sha(zip_path.read_bytes()),'patch_sha256':sha(patch.read_bytes()),'paths':len(paths),'zip_entries':4,'package_checks':'PASS'}
(work/'delivery.json').write_text(json.dumps(result,indent=2),encoding='utf-8');print(json.dumps(result))
