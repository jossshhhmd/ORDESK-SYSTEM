from pathlib import Path
import difflib,hashlib,json,subprocess,zipfile,shutil,tempfile
root=Path.cwd(); backup=root/'_codex_backups/V2.704_20261023'; work=root/'.work/audit_field_v2704'
desktop=Path.home()/'Desktop'; delivery=desktop/'Codex'; delivery.mkdir(exist_ok=True)
name='ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch'
folder=delivery/'PATCH_V2_704_Audit_Field_Operations_Mobile';folder.mkdir(exist_ok=True)
paths=['audit_calendar.php','assets/audit_calendar.js','audit_field_api.php','helpers/audit_field_operations.php','helpers/audit_field_view.php','assets/audit_field_operations.js','assets/audit_field_operations.css','migrations/V2_704_audit_field_operations.sql']
def sha(b):return hashlib.sha256(b).hexdigest()
def normal(b):return b.decode('utf-8-sig').replace('\r\n','\n').replace('\r','\n').encode('utf-8')
entries=[];patch='';stage=Path(tempfile.mkdtemp(prefix='patch-stage-',dir=work))
for path in paths:
 after=(root/path).read_bytes(); old=backup/path;before=old.read_bytes() if old.exists() else b'';new=not old.exists()
 if not new:
  target=stage/path;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(normal(before))
 text='diff --git a/'+path+' b/'+path+'\n'+('new file mode 100644\n' if new else '')
 text+=''.join(difflib.unified_diff(normal(before).decode().splitlines(True),normal(after).decode().splitlines(True),fromfile='/dev/null' if new else 'a/'+path,tofile='b/'+path,n=3))
 patch+=text
 entries.append({'path':path,'change':'new' if new else 'modified','before_sha256':None if new else sha(before),'before_lf_sha256':None if new else sha(normal(before)),'after_sha256':sha(after),'after_lf_sha256':sha(normal(after)),'bytes':len(after)})
subprocess.run(['git','init','--quiet',str(stage)],check=True)
subprocess.run(['git','-C',str(stage),'config','core.autocrlf','false'],check=True)
patch_path=delivery/name;patch_path.write_text(patch,encoding='utf-8',newline='\n')
def git(*args):
 r=subprocess.run(['git','-C',str(stage),*args],capture_output=True,text=True)
 if r.returncode:raise RuntimeError('git '+str(args)+': '+r.stderr)
 return r
git('apply','--check',str(patch_path));git('apply',str(patch_path))
for e in entries:assert normal((stage/e['path']).read_bytes())==normal((root/e['path']).read_bytes()),e['path']
# Validate the exact reconstructed deliverable, not only the checkout.
php=r'C:\xampp\php\php.exe'
for path in paths:
 if path.endswith('.php'):subprocess.run([php,'-l',str(stage/path)],check=True,capture_output=True)
 if path.endswith('.js'):subprocess.run(['node','--check',str(stage/path)],check=True,capture_output=True)
git('apply','--reverse','--check',str(patch_path));git('apply','--reverse',str(patch_path))
for e in entries:
 p=stage/e['path']
 if e['change']=='new':assert not p.exists()
 else:assert sha(normal(p.read_bytes()))==e['before_lf_sha256']
git('apply',str(patch_path))
r=subprocess.run(['git','-C',str(stage),'apply','--check',str(patch_path)],capture_output=True,text=True);assert r.returncode!=0,'Repeated apply should fail'
prerequisites=[]
for path in ['helpers/audit_calendar.php','assets/audit_calendar.css','helpers/audit_personnel.php','helpers/audit_personnel_schema.php','helpers/access.php','helpers/security.php','helpers/bootstrap.php','helpers/admin_user_control.php','helpers/personnel_access.php']:
 b=(root/path).read_bytes();prerequisites.append({'path':path,'sha256':sha(b),'lf_sha256':sha(normal(b))})
manifest={'patch':'V2.704','baseline':'Inspected local V2.703 Calendar + existing personnel runtime/schema 2688; production UNVERIFIED','production_compatibility':'UNVERIFIED - actual hosting files/database/session unavailable','paths':entries,'unchanged_prerequisites_not_bundled':prerequisites,'patch_sha256':sha(patch_path.read_bytes()),'source_backup':str(backup),'root_documentation_updated_not_in_live_diff':['ARCHITECTURE.md','DESIGN.md','SCHEMA.md','RULES.md']}
verification={'implementation':'LOCAL IMPLEMENTED; REAL ACCOUNT/LIVE ACCEPTANCE PENDING','date':'2026-10-23','scenarios':[{'group':1,'result':'PASS','checks':35,'scope':'Staff own assignments, branch/team, full activity sequence, refresh, report independence, timestamps/actor, slow/double/interrupted/idempotent saves; actual isolated HTTP/browser'},{'group':2,'result':'PASS','checks':29,'corrective_boundary_checks':4,'scope':'Ownership/forged IDs/effective roles/CSRF/invalid and stale transitions/cancelled, closed, future, no-date schedules; corrections and actual actor'},{'group':3,'result':'PASS','checks':35,'corrective_layout_checks':8,'scope':'Coordinator drawer, four Calendar views, filters, Add/Edit, Report JSON, synthetic XLSX upload-preview-commit-undo; 360/390/430 navigation/overflow/back/empty state'}],'syntax':{'php':4,'javascript':2,'result':'PASS','also_linted_reconstructed_patch_files':True},'preservation':json.loads((work/'preservation.json').read_text()),'fixed_before_delivery':['Collation conflict in aggregate teammate query: replaced with ID-based PHP grouping','Forbidden API now consistently returns JSON','Mobile sidebar compact Menu and separate detail/back screen','Cancelled/future card notices and detail-error recovery'],'unperformed':['Real user password login or Rosella/live account verification','Genuine admin acting-session initiation (tests used isolated fixture sessions)','Actual hosting baseline/schema/deployment','Multi-worker/concurrent database writes','Full Download Report outputs and visual exports','Physical smartphone/mobile network'], 'test_isolation':'Separate loopback PHP server + scratch schema, synthetic sessions; existing notification polling stubbed only in test router to avoid single-worker SSE blocking. No notification runtime changes.','screenshots':'output/playwright/audit-field-v2704/','packaging':{'forward_apply':True,'content_equality':True,'reverse_apply':True,'restored_before_equality':True,'repeated_apply_rejected':True,'forward_slash_zip':True},'notifications':'ON HOLD - WAIT FOR USER TO REQUEST NEXT PATCH','production_deployed':False}
readme='''# ORDESK V2.704 — Audit Field Operations Mobile

LOCALHOST: ipinatupad at pumasa sa tatlong isolated test groups. LIVE: HINDI NA-DEPLOY. Actual hosting compatibility: UNVERIFIED.
Kailangan muna: V2.703 Audit Calendar runtime; existing V2.689 personnel runtime/schema 2688 at established account-link helpers. Hindi ebidensiya ng live installation ang localhost version. Walang lumang patch o unchanged dependency na isinama.

## Eksaktong laman ng ZIP
1. ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch
2. README_FILIPINO.md
3. BASELINE_AND_MANIFEST.json
4. VERIFICATION.json

Diff-only ito. WALANG buong application o full replacement copies ng lumang files. Ang bagong files ay buong new-file hunks dahil kailangang likhain ang mga ito. Hindi awtomatikong na-aapply ang .patch kapag in-upload lang sa File Manager.

## Mga path na inaapply ng diff
| Path | Destinasyon / gamit |
|---|---|
| audit_calendar.php | root; staff route/guards, mobile Menu, links, cache versions and sentinel |
| assets/audit_calendar.js | assets/; coordinator drawer activity mount only |
| audit_field_api.php | root; authenticated GET list/detail/history/diagnostics and POST update |
| helpers/audit_field_operations.php | helpers/; ownership, mapping, events, transitions and corrections |
| helpers/audit_field_view.php | helpers/; staff screen |
| assets/audit_field_operations.js | assets/; cards/details/history/save/retry |
| assets/audit_field_operations.css | assets/; scoped mobile-first styles |
| migrations/V2_704_audit_field_operations.sql | migrations/; bagong additive field-events table |

Dalawang existing paths lang ang binago; anim ang bagong paths, kasama ang SQL. Root ARCHITECTURE/DESIGN/SCHEMA/RULES at tatlong Obsidian notes ay na-update sa localhost at HINDI kasama sa live diff.

## Na-implement at permissions
Own assignments lang ang effective AUDIT STAFF, ayon sa existing exact Directory/account/Employee Code link at employee-ID assignments. Missing link: safe empty state; coordinator-only account mapping attention. Walang automatic links, hardcoded names, roles o accounts.
Scheduled → On the Way → Arrived at Branch → Counting in Progress → Count Completed; hiwalay bawat employee at hiwalay sa report status. Ang Count Completed ay HINDI report closure. Next adjacent step lang sa staff; authorized effective ADMIN o AUDIT TC/MANAGER corrections require 5–500-character reasons and history. Module VIEW cannot write. Actual actor at effective user are logged separately, walang inherited actor privilege. Bawal updates bago inventory date, walang date, cancelled/inactive, closed report, removed assignment. Walang offline queue o notification triggers.
Server timestamps use existing Asia/Manila/+08:00 convention. Current state comes from latest immutable event, protected by schedule locks, expected-event versions and unique request keys. Historical snapshots stay even after source schedule deletion/import replacement; no cascading deletion.

## Bago mag-apply: kunin ang ACTUAL LIVE baseline
Huwag i-apply sa live nang diretso. Kailangan ng Git at PHP/Node sa staging PC. Kung walang tools sa hosting, gumawa ng local staging mula sa actual downloaded hosting files, saka i-upload ang tested results.
1. I-confirm ang actual hosting document root. I-download ang dalawang existing changed files at lahat ng unchanged prerequisite paths sa manifest sa ISANG empty staging folder, parehong root/asset/helper paths. Itabi nang hiwalay ang untouched actual-live copies para sa rollback; huwag gamitin ang localhost backup bilang live backup.
2. Ang anim na NEW paths ay dapat absent sa hosting. Kung may existing path o ibang live change, STOP at i-reconcile ang actual changes. Huwag force, overwrite o bundle older patches.
3. I-export ang selected live database para sa recovery bago mag-SQL. Hindi kasama ang credentials o DB dump dito.
4. Sa PowerShell, palitan ang stage path ng ACTUAL staging folder. Ang source application root ay HINDI ang staging folder.

```powershell
$stage = 'C:\\ORDESK-LIVE-STAGING-V2704'
$package = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Codex\\PATCH_V2_704_Audit_Field_Operations_Mobile'
$patch = Join-Path $package 'ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch'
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
        if (Test-Path -LiteralPath $path) { throw "STOP: new path already exists: $path" }
    } else {
        if ((Normalized-Hash $path) -ne $entry.before_lf_sha256) { throw "STOP: baseline mismatch: $path" }
        $text = [IO.File]::ReadAllText($path).Replace("`r`n", "`n").Replace("`r", "`n")
        [IO.File]::WriteAllText($path, $text, $utf8)
    }
}
foreach ($entry in $m.unchanged_prerequisites_not_bundled) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.lf_sha256) { throw "STOP: prerequisite differs: $($entry.path); review actual live code" }
}
git -C $stage init --quiet
if ($LASTEXITCODE -ne 0) { throw 'STOP: staging repository setup failed' }
git -C $stage config core.autocrlf false
git -C $stage apply --check $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch dry-run failed' }
git -C $stage apply $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch apply failed' }
foreach ($entry in $m.paths) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.after_lf_sha256) { throw "STOP: result mismatch: $($entry.path)" }
}
```

Pumasa ang exact local baseline sa forward dry-run/apply, byte-normalized final comparison, reverse dry-run/apply at identical before-file restore; rejected ang repeated apply. Hindi nito napatunayan ang actual hosting compatibility. Kapag mismatch, ipasuri muna ang downloaded actual files; huwag palitan ng localhost copies para lang pumasa.

## Lint at database setup
Sa staging PC, patakbuhin `php -l` sa apat na PHP paths sa table at `node --check` sa dalawang JS paths. I-review ang eight-path diff at exact after hashes bago upload.
MAY SQL: sa phpMyAdmin piliin ang existing ORDESK database, tiyaking may verified database export, saka i-import ang reconstructed `migrations/V2_704_audit_field_operations.sql`. CREATE TABLE IF NOT EXISTS lang ito, walang reset/backfill/role change o deletion. Required InnoDB + existing personnel schema; incomplete setup fails closed. Rerun preserves history. Huwag i-run sa maling database o gumawa ng duplicate staff.

## Manual upload: helpers/assets muna, caller huli
1. helpers/audit_field_operations.php
2. helpers/audit_field_view.php
3. audit_field_api.php
4. assets/audit_field_operations.css
5. assets/audit_field_operations.js
6. assets/audit_calendar.js
7. audit_calendar.php — HULI
Ang SQL file ay migration artifact; kung itatabi sa hosting, ilagay sa migrations/. Hindi ito isang browser route. Existing unchanged prerequisite files ay HINDI kasama at HINDI dapat basta i-overwrite.

## Paano i-verify sa live
Check exact actual document root, Last Modified at hashes ng seven uploaded runtime files. View Page Source: `<!-- patch-v2.704 -->`, `audit_calendar.js?v=2.704`, new field JS/CSS `?v=2.704`; unchanged calendar CSS remains `?v=2.703`. Saka hard refresh.
Tatlong owner acceptance groups: (1) real linked staff own Today/Upcoming/Previous assignments, branch/team/details, all five steps, refresh, two independent auditors, slow/retry; (2) forged staff ID/CSRF/direct coordinator routes and effective acting role, exact actual actor, reasoned correction, cancelled/closed/future/removal rejection; (3) 360/390/430 phone layout/menu/back and coordinator views/filters/add/edit/import, KPIs/report status and actual downloaded reports. Local isolated tests are not live verification. Missing identity links must be reviewed explicitly in existing My Audit Team/User Control; never guess identities.

## Rollback
If staging is untouched after apply: `git -C $stage apply --reverse --check $patch`, then `git -C $stage apply --reverse $patch`; stop on conflict. For LIVE, restore the untouched ACTUAL LIVE backups of assets/audit_calendar.js then root audit_calendar.php. After restoring caller, remove only the five NEW runtime paths if their hashes still match this patch and no newer patch depends on them; otherwise review, do not remove blindly.
KEEP audit_cal_field_events and its history, plus the existing schedules/personnel/account links. Runtime rollback needs NO DROP TABLE or data restore. No destructive SQL rollback is provided. If a migration itself fails, do not upload caller; retain the DB export and inspect setup error. Historical snapshots do not cascade-delete. No production action was performed here.

## Tests at natitirang limitations
See VERIFICATION.json: three targeted isolated groups pass; four PHP/two JS syntax pass; 360/390/430 actual browser checks/screenshots; original eight tables and all 723 schedules unchanged. Initial query/API/mobile issues corrected and affected checks re-run. Scratch users/session fixtures, not real account password login. Real identities, genuine acting-session initiation, multi-worker concurrency, full downloaded reports, physical devices and actual production baseline/deployment remain pending.
Audit Schedule Bell Notifications: ON HOLD — WAIT FOR USER TO REQUEST THE NEXT PATCH. Walang SMS/email/jobs/triggers sa patch.
'''
(folder/'README_FILIPINO.md').write_text(readme,encoding='utf-8',newline='\n')
(folder/'BASELINE_AND_MANIFEST.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2),encoding='utf-8')
(folder/'VERIFICATION.json').write_text(json.dumps(verification,ensure_ascii=False,indent=2),encoding='utf-8')
shutil.copyfile(patch_path,folder/name)
zip_path=delivery/(folder.name+'.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(folder.iterdir()):assert p.is_file();z.write(p,p.name)
with zipfile.ZipFile(zip_path) as z:
 assert len(z.namelist())==4 and z.testzip() is None
 assert all('\\' not in n and not n.startswith('/') and '..' not in Path(n).parts for n in z.namelist())
 for n in z.namelist():assert z.read(n)==(folder/n).read_bytes()
for file in ['README_FILIPINO.md','BASELINE_AND_MANIFEST.json','VERIFICATION.json']:
 shutil.copyfile(folder/file,delivery/('ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023_'+file))
report={'patch':str(patch_path),'folder':str(folder),'zip':str(zip_path),'zip_sha256':sha(zip_path.read_bytes()),'zip_bytes':zip_path.stat().st_size,'zip_entries':sorted(p.name for p in folder.iterdir()),'code_paths':paths,'forward_reverse_hash_lint_checks':'PASS','compatibility':'UNVERIFIED production; verified inspected local baseline'}
(work/'delivery.json').write_text(json.dumps(report,indent=2),encoding='utf-8')
print(json.dumps(report,indent=2))
