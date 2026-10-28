from pathlib import Path
import hashlib,json,zipfile
root=Path(r'C:\xampp\htdocs\monitoring_system'); desktop=Path(r'C:\Users\John Joshua\Desktop'); vault=desktop/'ORDESK-Vault'
name='PATCH_V2_730_Employee_Details_Readable'; out=desktop/name; archive=desktop/(name+'.zip')
if out.exists() or archive.exists(): raise SystemExit('Delivery already exists')
out.mkdir(); files=['assets/audit_directory.css','audit_directory.php']; manifest={}
for f in files:
 data=(root/f).read_bytes(); p=out/f; p.parent.mkdir(parents=True,exist_ok=True); p.write_bytes(data); manifest[f]=hashlib.sha256(data).hexdigest()
(out/'README_FILIPINO.txt').write_text('''PATCH V2.730 - Employee details table\n\nKailangan muna: V2.729 at mga prerequisite nito (V2.728, V2.727, V2.726). Kumpirmahin ang live baseline bago mag-upload. I-backup muna ang dalawang live file. Walang SQL.\n\nI-upload sa document root:\n- assets/audit_directory.css -> assets/audit_directory.css\n- audit_directory.php -> audit_directory.php (huli)\n\nPaano i-verify sa live: View Page Source, hanapin <!-- patch-v2.730 --> at audit_directory.css?v=2.730; suriin ang Last Modified at mag-hard refresh. Suriin ang Employee details sa desktop, mobile at Download Report. Visual at live output ay hindi pa na-verify.\n\nRollback: ibalik ang dalawang backup na file at hard refresh.\n''',encoding='utf-8')
(out/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(archive) as z:
 if z.testzip(): raise SystemExit('ZIP check failed')
with (vault/'NEXT.md').open('a',encoding='utf-8') as f: f.write('\n## V2.730 - Employee details table (28 October 2026)\nLocal one-line cells + horizontal scroll (CSS only); requires V2.729. PHP syntax passed. Live, visual, mobile and report appearance unverified; no SQL or deployment. Desktop PATCH_V2_730_Employee_Details_Readable.\n')
with (vault/'00_INDEX.md').open('a',encoding='utf-8') as f: f.write('\n- 2026-10-28: V2.730 Employee details readable table (no wrapped dates) local; live and visual acceptance pending.\n')
print('Created',archive)
