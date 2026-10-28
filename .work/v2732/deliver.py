from pathlib import Path
import shutil, zipfile, json, hashlib
root=Path(r'C:\xampp\htdocs\monitoring_system')
out=Path(r'C:\Users\John Joshua\Desktop\PATCH_V2_732_Employee_Details_Fit')
out.mkdir(exist_ok=True)
files=['audit_directory.php','assets/audit_directory.css']
for name in files:
 p=out/name; p.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(root/name,p)
(out/'README_FILIPINO.md').write_text('''# V2.732 Employee Details Fit\n\nKailangan muna: V2.731 at mga dependency nito; kumpirmahin ang hosting baseline bago mag-upload.\n\n1. I-backup muna ang kasalukuyang files sa hosting.\n2. I-upload ang audit_directory.php sa root at assets/audit_directory.css sa assets/.\n3. Walang SQL.\n4. I-verify sa View Page Source ang <!-- patch-v2.732 --> at assets/audit_directory.css?v=2.732; tingnan ang Last Modified at mag-hard refresh.\n5. I-check ang Employee details sa desktop at mobile. Kapag may problema, ibalik ang dalawang backup.\n\nHindi pa verified ang visual, live at Download Report.\n''',encoding='utf-8')
(out/'PATCH_MANIFEST.json').write_text(json.dumps({n:hashlib.sha256((out/n).read_bytes()).hexdigest() for n in files},indent=2),encoding='utf-8')
with zipfile.ZipFile(str(out)+'.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(str(out)+'.zip') as z:
 assert z.testzip() is None
 print('ZIP:',', '.join(z.namelist()))
vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
with (vault/'NEXT.md').open('a',encoding='utf-8') as f: f.write('\n## V2.732 - Employee details fit (28 October 2026)\nLocal CSS fit and cache bump; requires V2.731. PHP lint passed; visual, mobile, report and live unverified. No SQL or deployment. Desktop PATCH_V2_732_Employee_Details_Fit.\n')
with (vault/'rules/audit-directory-ui-standard.md').open('a',encoding='utf-8') as f: f.write('\n## V2.732 - Employee details fit (28 October 2026)\nJohn requested removing desktop horizontal scrolling from Employee details; cells wrap to fit. Local patch, visual and live acceptance pending.\n')
with (vault/'00_INDEX.md').open('a',encoding='utf-8') as f: f.write('\n- 2026-10-28: V2.732 Employee details fit; local only, live and visual acceptance pending.\n')
