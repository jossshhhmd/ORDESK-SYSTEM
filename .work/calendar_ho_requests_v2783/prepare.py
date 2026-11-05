from pathlib import Path
import hashlib, json, zipfile, difflib, datetime
root=Path(__file__).resolve().parents[2]
work=Path(__file__).resolve().parent
name='PATCH_V2_783_Head_Office_RD_Leave'
stage=work/name
assert not stage.exists(), 'Never overwrite a previous staging package'
backup=root/'_codex_backups/V2_783_Head_Office_RD_Leave_20261105'
files=['audit_calendar.php','audit_time_off.php','helpers/audit_calendar.php','helpers/audit_calendar_daily.php','helpers/audit_calendar_requests.php','helpers/audit_field_view.php','assets/audit_calendar.js','assets/audit_field_operations.js','assets/audit_time_off.css','migrations/audit_calendar_manual_requests.sql']
dependencies=['helpers/audit_field_operations.php','helpers/audit_field_reports.php','helpers/audit_personnel.php','helpers/audit_personnel_schema.php','helpers/personnel_access.php','helpers/access.php','assets/audit_calendar.css','assets/audit_field_operations.css','sidebar.php']
def sha(raw): return hashlib.sha256(raw).hexdigest()
manifest={'patch':'V2.783','author':'Codex','date':'2026-11-05','status':'LOCAL / PACKAGED; hosting baseline and acceptance unverified','prerequisite':'V2.782-compatible runtime, V2.777 daily and V2.688 personnel schema; exact before/dependency hashes must match actual hosting baseline','backup':str(backup),'files':[],'unchanged_dependencies':[],'checks':json.loads((work/'checks.json').read_text()),'sql_applied_to_application_or_live':False}
diffs=[]
for file in files:
    raw=(root/file).read_bytes();old=backup/file
    entry={'path':file,'action':'replace' if old.exists() else 'add','bytes':len(raw),'sha256':sha(raw),'before_sha256':sha(old.read_bytes()) if old.exists() else None}
    manifest['files'].append(entry)
    if old.exists():
        before=old.read_bytes()
        assert (b'\r\n' in before)==(b'\r\n' in raw), f'Line ending changed: {file}'
        diff=list(difflib.unified_diff(before.decode('utf-8').splitlines(True),raw.decode('utf-8').splitlines(True),fromfile='before/'+file,tofile='after/'+file))
        diffs.extend(diff)
        entry['added_lines']=sum(x.startswith('+') and not x.startswith('+++') for x in diff)
        entry['removed_lines']=sum(x.startswith('-') and not x.startswith('---') for x in diff)
    target=stage/file;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(raw)
for file in dependencies:
    raw=(root/file).read_bytes();manifest['unchanged_dependencies'].append({'path':file,'sha256':sha(raw),'bytes':len(raw)})
(work/'patch.diff').write_text(''.join(diffs),encoding='utf-8')
readme='''PATCH V2.783 - Head Office at Audit RD/Leave Requests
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
'''+''.join('- '+f+' -> '+('root' if '/' not in f else f.rsplit('/',1)[0]+'/')+'\n' for f in files)+'''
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
'''
(stage/'README.txt').write_text(readme,encoding='utf-8')
(stage/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2,ensure_ascii=False),encoding='utf-8')
archive=work/(name+'.zip')
assert not archive.exists()
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(stage.rglob('*')):
        if p.is_file():z.write(p,p.relative_to(stage).as_posix())
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    assert len(z.namelist())==len(files)+2
    assert all('\\' not in p and not p.startswith('/') and '..' not in p.split('/') for p in z.namelist())
    for entry in manifest['files']:assert sha(z.read(entry['path']))==entry['sha256']
receipt={'name':name,'stage':str(stage),'archive':str(archive),'zip_bytes':archive.stat().st_size,'zip_sha256':sha(archive.read_bytes()),'entry_count':len(files)+2,'files':files,'new_files':[x['path'] for x in manifest['files'] if x['action']=='add'],'diff':[{'path':x['path'],'added':x.get('added_lines'),'removed':x.get('removed_lines')} for x in manifest['files'] if x['action']=='replace']}
(work/'package_receipt.json').write_text(json.dumps(receipt,indent=2),encoding='utf-8')
print(json.dumps(receipt,indent=2))
