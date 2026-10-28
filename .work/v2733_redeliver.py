from pathlib import Path
import shutil,zipfile,json,hashlib
root=Path(r'C:\xampp\htdocs\monitoring_system'); out=Path(r'C:\Users\John Joshua\Desktop\PATCH_V2_733_Duration_Click')
out.mkdir(exist_ok=False)
files=['audit_directory.php','assets/audit_directory_insights.js']
manifest={}
for name in files:
 p=out/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/name,p);b=p.read_bytes();manifest[name]={'bytes':len(b),'sha256':hashlib.sha256(b).hexdigest()}
(out/'README_FILIPINO.md').write_text('''# V2.733 - Clickable Employment Duration\n\nKailangan muna: V2.732 at mga dependency nito; kumpirmahin ang hosting baseline.\n\n1. I-backup muna ang kasalukuyang files sa hosting.\n2. Upload audit_directory.php sa root; assets/audit_directory_insights.js sa assets/.\n3. Walang SQL.\n4. Sa View Page Source, hanapin <!-- patch-v2.733 --> at assets/audit_directory_insights.js?v=2.733; tingnan ang Last Modified at mag-hard refresh.\n5. I-click ang bilang at totals, tingnan ang Employee details, at gamitin ang Showing chip para i-clear. Ang total across periods ay maaaring umulit ang employee sa bawat period; unique employees ang details.\n6. Kung may problema, ibalik ang backup ng parehong files.\n\nHindi na-verify ang visual, browser, live data at Download Report.\n''',encoding='utf-8')
(out/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
with zipfile.ZipFile(str(out)+'.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(str(out)+'.zip') as z:
 assert z.testzip() is None;print('ZIP:',', '.join(z.namelist()))
