from pathlib import Path
import hashlib,json,zipfile
root=Path(r'C:\xampp\htdocs\monitoring_system'); desktop=Path(r'C:\Users\John Joshua\Desktop'); vault=desktop/'ORDESK-Vault'
name='PATCH_V2_731_Employment_Duration_Simplify'; out=desktop/name; archive=desktop/(name+'.zip')
if out.exists() or archive.exists(): raise SystemExit('Delivery already exists')
out.mkdir(); files=['assets/audit_directory.css','assets/audit_directory_insights.js','helpers/audit_directory_insights.php','audit_directory.php']; manifest={}
for f in files:
 data=(root/f).read_bytes(); p=out/f; p.parent.mkdir(parents=True,exist_ok=True); p.write_bytes(data); manifest[f]=hashlib.sha256(data).hexdigest()
(out/'README_FILIPINO.txt').write_text('''PATCH V2.731 - Employment Duration: isang row bawat tao, mas simple\n\nKailangan muna: V2.730 at mga prerequisite nito (V2.729-V2.726). Kumpirmahin ang live baseline bago mag-upload. I-backup muna ang apat na live file. Walang SQL.\n\nI-upload sa document root:\n- assets/audit_directory.css -> assets/audit_directory.css\n- audit_directory.php -> audit_directory.php (huli)\n\nPaano i-verify sa live: View Page Source, hanapin <!-- patch-v2.731 --> at audit_directory.css?v=2.730; suriin ang Last Modified at mag-hard refresh. Suriin ang Employee details (isang row bawat tao, walang wrap), ang KPI (Average/Median/Left within), at ang Download Report/CSV sa desktop at mobile. Mag-hard refresh; ang naka-save na Hire Year ay puwedeng i-Reset filters. Visual at live output ay hindi pa na-verify.\n\nRollback: ibalik ang apat na backup na file at hard refresh.\n''',encoding='utf-8')
(out/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(archive) as z:
 if z.testzip(): raise SystemExit('ZIP check failed')
print('Created',archive)
