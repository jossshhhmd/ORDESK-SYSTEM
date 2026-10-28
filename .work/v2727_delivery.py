from pathlib import Path
import hashlib, json, zipfile

root=Path(r'C:\xampp\htdocs\monitoring_system')
desktop=Path(r'C:\Users\John Joshua\Desktop')
vault=desktop/'ORDESK-Vault'
name='PATCH_V2_727_Audit_Directory_Tables'
out=desktop/name
if out.exists() or (desktop/(name+'.zip')).exists():
    raise SystemExit('Delivery already exists; refusing to overwrite.')
files=['audit_directory.php','assets/audit_directory.css','assets/audit_directory_insights.js']
out.mkdir()
manifest={}
for rel in files:
    data=(root/rel).read_bytes()
    target=out/rel
    target.parent.mkdir(parents=True,exist_ok=True)
    target.write_bytes(data)
    manifest[rel]=hashlib.sha256(data).hexdigest()
readme='''PATCH V2.727 — Audit Directory tables

Kailangan muna: V2.726. Kumpirmahin muna ang installed live baseline; huwag mag-upload kung hindi tugma.
I-backup muna ang bawat kasalukuyang live file. Walang SQL.

I-upload ang buong file sa katumbas na path sa document root:
- assets/audit_directory.css → assets/audit_directory.css
- assets/audit_directory_insights.js → assets/audit_directory_insights.js
- audit_directory.php → audit_directory.php (huli, para sa cache version)

Paano i-verify sa live: sa View Page Source hanapin ang <!-- patch-v2.727 --> at ang ?v=2.727 sa dalawang asset. Suriin ang Last Modified ng bawat file at mag-hard refresh. Tingnan ang Position, Employment Duration at Employee details pati Download Report. Visual at live behavior ay hindi pa na-verify.

Rollback: ibalik ang tatlong na-backup na file, kasama ang lumang PHP caller, at hard refresh.
'''
(out/'README_FILIPINO.txt').write_text(readme,encoding='utf-8')
(out/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
with zipfile.ZipFile(desktop/(name+'.zip'),'x',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(out.rglob('*')):
        if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(desktop/(name+'.zip')) as z:
    if z.testzip(): raise SystemExit('ZIP check failed')
entry='\n## V2.727 - Audit Directory tables (28 October 2026)\nLocal: period comparison matrix, Adjustment-style employee details; requires V2.726. Syntax checks passed; visual, live and report acceptance pending. No SQL or deployment. Desktop PATCH_V2_727_Audit_Directory_Tables.\n'
with (vault/'NEXT.md').open('a',encoding='utf-8') as f: f.write(entry)
with (vault/'00_INDEX.md').open('a',encoding='utf-8') as f: f.write('\n- 2026-10-28: V2.727 Audit Directory comparison tables local; live and visual acceptance pending.\n')
print('Delivered',out,desktop/(name+'.zip'))
