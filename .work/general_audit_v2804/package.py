from pathlib import Path
import json,hashlib,shutil,zipfile
root=Path.cwd();work=root/'.work/general_audit_v2804';name='PATCH_V2_804_General_Audit_Calendar'
target=work/name
assert not target.exists(),'Do not overwrite an existing delivery'
files=json.loads((work/'files.json').read_text());before=json.loads((work/'before.json').read_text())
runtime=[p for p in files if not p.startswith(('tasks/','tools/'))]
target.mkdir()
manifest={'patch':'V2.804','author':'Codex','date':'2026-11-08','requires':'V2.803 files and existing personnel/daily/native/corrections database setup','status':'Local verified; application/live SQL not executed; not deployed','files':[],'checks':'PHP lint; Node syntax; isolated MariaDB three scenario groups; Node static UI/build/form/escaping; existing KPI and Branch Overview render regression; original newlines; unchanged Alpine; scoped diff check','not_verified':['browser/phone/keyboard visual behavior','authenticated HTTP/CSRF execution','hosting baseline hashes/live migration/deployment','independent live KPI accuracy'],'source_only':[p for p in files if p not in runtime]}
for rel in runtime:
    dst=target/rel;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/rel,dst)
    manifest['files'].append({'path':rel,'before_sha256':before.get(rel),'after_sha256':hashlib.sha256(dst.read_bytes()).hexdigest(),'action':'replace' if rel in before else 'add'})
(target/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
readme='''# PATCH V2.804 - General Audit Calendar
Kailangan muna: V2.803 (kasama ang fixed V2.802 CSS). Hindi cumulative ang ZIP na ito.
May SQL: migrations/audit_calendar_assignment_instructions.sql. Additive, walang backfill.
Hindi pa pinatakbo ang migration sa application/live DB. Walang deployment o commit.

## Naayos
Date-first H.O./On-site flow; apat na H.O. section; checkbox personnel; on-site 1-3 at per-person duties; required work instructions bawat employee; matching own-calendar instructions; H.O. replay at correction preservation; overlay/review/dirty-discard/focus controls; Calendar-only summary removal at folded filters. Pareho ang framework versions; canonical CSS filename lang.

## Bago mag-upload
1. I-backup ang intended database at lahat ng papalitang files. Basahin ang MANIFEST.json.
2. Ihambing ang SHA256 ng kasalukuyang hosting files sa before_sha256. STOP kapag may mismatch; ipa-review ang baseline. Ang before hashes ay local pre-patch baseline, hindi independently verified hosting hashes. Sa bagong file (null before), siguraduhing walang ibang conflicting existing file.
   PowerShell halimbawa: Get-FileHash -Algorithm SHA256 -LiteralPath .\\audit_calendar.php
3. Kailangan ang existing V2.688 personnel, V2.777 daily, V2.783 native requests at V2.784 corrections setup. Ang bagong SQL ay hindi nag-aayos ng kulang na lumang setup.
4. Sa phpMyAdmin, PILIIN MUNA ANG TAMANG DATABASE. Patakbuhin nang manual ang bagong SQL matapos ang verified backup. Verify SHOW COLUMNS/SHOW INDEX at InnoDB result sa dulo ng SQL. Dapat may 12 columns, composite PRIMARY (source_kind,source_id,employee_id), at idx_acai_employee (employee_id,source_kind,source_id). IF NOT EXISTS ay hindi repair ng partial table; STOP sa mismatch. Walang SQL execution na ginawa sa application/live DB sa patch na ito.

## Saan ilalagay (13 application/SQL files)
'''
for rel in runtime:
    readme+='- '+rel+' -> '+('hosting root' if '/' not in rel else 'kaparehong '+rel.rsplit('/',1)[0]+'/ folder')+'\n'
readme+='''
MANIFEST.json at README.md ay reference lamang. Ang migrations/ SQL ay manual admin artifact; hindi nito pinapatakbo ang sarili. Walang SQL sa public request handler.
Upload habang walang nag-eedit ng schedule: bagong helper at iba pang helpers/assets muna, root audit_calendar.php huli. Huwag magdagdag ng suffix sa CSS filename. Huwag i-probe ang future ?v=2.804 sa live bago ma-upload ang asset dahil puwedeng ma-cache ang lumang bytes.

## Paano i-verify sa live (owner acceptance, 3 grupo)
1. H.O.: apat na section; dalawang staff na may magkaibang instructions; sariling calendar ng bawat isa; Select all; conflict/error/retry; correction/reassignment na may sariling bagong instruction.
2. On-site: existing branch; Turnover/Special/Regular; 1-3 staff at Inventory/Reporting/both; reject fourth/blank instruction; existing historical teams readable sa date-only edit.
3. Calendar/own views: summary wala kahit lumang kpi URL; folded filters at views/events/rail retained; Branch Overview at Schedule/Records summaries retained; drawer close returns full calendar, desktop/phone focus/Escape/dirty discard; other employee cannot read private instruction.
View Page Source: patch-v2.804-general-audit-calendar at apat na changed assets ?v=2.804. Verify Last Modified at after_sha256, saka hard refresh. Kung stale pa rin, compare bytes/hash at cache headers; purge only through owner-controlled hosting/CDN controls. Hindi nangangailangan ng framework upgrade.

## Actual local checks / limits
PASS PHP lint, JS syntax, disposable MariaDB fixture groups (105-person H.O., sections/replay/rollback/corrections; branch real entry/save/membership/instructions/duties/legacy; own list/month/daily identity and direct-ID checks), static form/escaping/modal/build/CSRF guard contracts, Calendar stale-kpi template rendering, existing KPI and Branch Overview regression, scoped diff check/newlines, unchanged Alpine hash.
Test DB created with a random isolated name and cleaned up by its owning test. Application data/schema untouched. Test auth roles were controlled fixture inputs; actual authenticated HTTP/CSRF behavior was not exercised. Browser, phone, visual/keyboard runtime and live hosting acceptance NOT tested. No independent live summary-formula verification.
Source/build/check files stay in workspace: tools/calendar-kpi-ui/input.css, tasks/calendar-kpi-ui/ui.test.cjs, tasks/general-audit-calendar/instructions.test.php and instructions.test.cjs. They are not hosting upload files. No node_modules/vendor/backup/data included in ZIP.

Rollback: restore the exact backed-up runtime files together; leave the additive instruction table/data intact. Never drop the table or private instructions as a rollback shortcut.
'''
(target/'README.md').write_text(readme,encoding='utf-8')
zip_path=work/(name+'.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
    for path in sorted(target.rglob('*')):
        if path.is_file():z.write(path,path.relative_to(target).as_posix())
with zipfile.ZipFile(zip_path) as z:
    assert len(z.namelist())==len(runtime)+2
    assert all('\\' not in p and not p.startswith('/') and '..' not in p.split('/') for p in z.namelist())
    for item in manifest['files']:assert hashlib.sha256(z.read(item['path'])).hexdigest()==item['after_sha256']
print('Staged',zip_path,'with',len(runtime),'runtime/SQL files + README + MANIFEST; paths/hashes verified')
