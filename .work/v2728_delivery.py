from pathlib import Path
import hashlib,json,zipfile
root=Path(r'C:\xampp\htdocs\monitoring_system')
desktop=Path(r'C:\Users\John Joshua\Desktop')
vault=desktop/'ORDESK-Vault'
name='PATCH_V2_728_Audit_Directory_Typography'
out=desktop/name
archive=desktop/(name+'.zip')
if out.exists() or archive.exists(): raise SystemExit('Delivery already exists')
files=['assets/audit_directory.css','audit_directory.php']
out.mkdir()
manifest={}
for f in files:
 data=(root/f).read_bytes(); p=out/f; p.parent.mkdir(parents=True,exist_ok=True); p.write_bytes(data); manifest[f]=hashlib.sha256(data).hexdigest()
(out/'README_FILIPINO.txt').write_text('''PATCH V2.728 - Audit Directory typography\n\nKailangan muna: V2.727 (kasama ang dependency na V2.726). Kumpirmahin muna ang live baseline; hindi ito standalone. I-backup muna ang dalawang live file. Walang SQL.\n\nI-upload sa document root:\n- assets/audit_directory.css -> assets/audit_directory.css\n- audit_directory.php -> audit_directory.php (huli)\n\nPaano i-verify sa live: sa View Page Source hanapin ang <!-- patch-v2.728 --> at audit_directory.css?v=2.728; tingnan ang Last Modified at mag-hard refresh. Suriin Employee details at Active Manpower table, maraming period, mobile at Download Report. Hindi pa verified ang live at visual output.\n\nRollback: ibalik ang dalawang backup na file at hard refresh.\n''',encoding='utf-8')
(out/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(archive) as z:
 if z.testzip(): raise SystemExit('ZIP verification failed')
with (vault/'rules/design-and-report-standard.md').open('a',encoding='utf-8') as f: f.write('\n## Table typography - John, 28 October 2026\nFor authorized dashboard and report table work, use consistent readable Adjustment Report typography, sizes, weights, alignment and spacing. Keep complete words and dates readable; do not split a month name or allow labels to overlap. Provide adequate column widths and responsive overflow, and preserve Download Report parity.\n')
with (vault/'00_INDEX.md').open('a',encoding='utf-8') as f: f.write('\n- 2026-10-28: Table typography and unbroken labels added to [[rules/design-and-report-standard]]; V2.728 Audit Directory local, live and visual acceptance pending.\n')
with (vault/'NEXT.md').open('a',encoding='utf-8') as f: f.write('\n## V2.728 - Audit Directory typography (28 October 2026)\nLocal CSS and caller update; requires V2.727. PHP syntax passed; live, visual, mobile and Download Report acceptance unverified. No SQL or deployment. Desktop PATCH_V2_728_Audit_Directory_Typography.\n')
print('Created',archive,'entries:',', '.join(manifest), 'README_FILIPINO.txt, MANIFEST.json')
