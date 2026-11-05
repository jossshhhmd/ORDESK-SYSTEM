from pathlib import Path
import hashlib,json,shutil,zipfile,difflib
root=Path.cwd(); desktop=Path('C:/Users/John Joshua/Desktop'); vault=desktop/'ORDESK-Vault'
name='PATCH_V2_782_Calendar_Readability'; out=desktop/name
files=['audit_calendar.php','assets/audit_field_operations.js','assets/audit_field_operations.css']
backup=root/'_codex_backups/V2_782_Calendar_Readability_20261105'
def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()
assert not out.exists(), 'Do not overwrite delivery'
out.mkdir()
manifest={}
for f in files:
    p=root/f; dest=out/f;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
    manifest[f]={'bytes':p.stat().st_size,'sha256':sha(p),'required_before_sha256':sha(backup/f)}
    print(''.join(difflib.unified_diff((backup/f).read_text(encoding='utf-8').splitlines(True),p.read_text(encoding='utf-8').splitlines(True),fromfile='before/'+f,tofile=f)))
(out/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
(out/'README.txt').write_text('''V2.782 - Mobile Calendar readability
Kailangan muna: V2.780-compatible Field Calendar assets at eksaktong kasalukuyang audit_calendar.php baseline; V2.781 ang pinakahuling overall local package. Hosting baseline hindi pa verified. Ikumpara ang required_before_sha256 sa manifest bago upload; huminto kung iba.
I-backup muna ang tatlong hosting files. Ilagay ang audit_calendar.php sa root; ang assets/audit_field_operations.js at assets/audit_field_operations.css sa assets/.
Walang SQL. Walang data/schema/permission change. Hindi cumulative; huwag mag-upload nang hindi tugma ang prerequisites.
Naayos: numeric count badge, mobile legend, selected-day outline/state, readable date heading at existing complete day details.
Paano i-verify sa live: Last Modified ng tatlong files; View Page Source para sa patch-v2.782 at parehong Field asset ?v=2.782; hard refresh sa audit_calendar.php?view=mine. Tingnan ang busy/empty month, day details, desktop. Manu-manong upload lamang.
Rollback: ibalik ang tatlong hosting backups bilang isang set at hard refresh.
PASS: PHP/JS syntax at focused synthetic empty/busy mixed month, selected day/date/details and accessible labels. Hindi browser/phone/live/real-role tested. Layout acceptance kailangan sa phone ni John.
''',encoding='utf-8')
z=desktop/(name+'.zip')
assert not z.exists()
with zipfile.ZipFile(z,'w',zipfile.ZIP_DEFLATED) as a:
    for p in out.rglob('*'):
        if p.is_file():a.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(z) as a:
    assert a.testzip() is None
    for f in files:assert hashlib.sha256(a.read(f)).hexdigest()==manifest[f]['sha256']
note='''# V2.782 mobile calendar readability
Codex, 5 November 2026. John approved numeric badge direction, scoped plan and build. Local/package only; hosting unverified. Uses Ponytail/frontend-ui-engineering and bounded Test Engineer check. Runtime: audit_calendar.php, assets/audit_field_operations.js, assets/audit_field_operations.css. Count badge/legend, selected day state and readable date heading; existing templates and complete day details retained. No SQL/data/permission changes. Backup _codex_backups/V2_782_Calendar_Readability_20261105. Desktop PATCH_V2_782_Calendar_Readability folder and ZIP, 3 runtime files plus README.txt and PATCH_MANIFEST.json. Requires exact manifest before hashes and V2.780-compatible baseline; actual hosting baseline unknown.
Checks: PHP/JS syntax and focused synthetic empty/busy mixed month, selection/accessibility/date/details PASS; byte-level targeted diff, ZIP CRC/hash checks PASS. No browser/device/hosting/real-role acceptance or deploy. Similar audit_calendar.css mobile-count wrapping remains outside this My Schedule slice. Spec SPEC-audit-field-calendar-readability.md; scoped plan tasks/audit-field-calendar/plan.md. Next: baseline comparison/backups, owner manual upload and phone acceptance. Graph semantic extraction/refresh/export pending, prior query blocked by PowerShell execution policy; no freshness claim.
'''
(vault/'plans/V2.782-calendar-readability.md').write_text(note,encoding='utf-8')
for rel,entry,anchor in [('NEXT.md','- **V2.782 (5 Nov 2026, Codex): LOCAL / PACKAGED; live unverified.** [[plans/V2.782-calendar-readability]]. Numeric count badges, selected day and readable date. PHP/JS and synthetic checks PASS; no phone/browser/live acceptance. Exact baseline hashes required; Graphify pending.','## Latest actual state (updated 3 Nov 2026, Claude)'),('00_INDEX.md','- 2026-11-05 (Codex): [[plans/V2.782-calendar-readability]] local/package; phone/hosting and Graphify unverified.','# ORDESK Vault - INDEX (basahin ito LANG muna)')]:
    p=vault/rel;b=p.read_bytes();a=anchor.encode();assert b.count(a)==1;p.write_bytes(b.replace(a,a+b'\r\n\r\n'+entry.encode()))
print('DELIVERED',z,'ZIP CRC/hash PASS; checkpoint saved')
