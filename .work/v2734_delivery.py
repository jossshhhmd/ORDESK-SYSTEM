from pathlib import Path
import shutil,zipfile,json,hashlib
root=Path(r'C:\xampp\htdocs\monitoring_system');out=Path(r'C:\Users\John Joshua\Desktop\PATCH_V2_734_Audit_Directory_Bar_Click');out.mkdir(exist_ok=False)
files=['audit_directory.php','assets/audit_directory_insights.js'];manifest={}
for name in files:
 p=out/name;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/name,p);b=p.read_bytes();manifest[name]={'bytes':len(b),'sha256':hashlib.sha256(b).hexdigest()}
(out/'README_FILIPINO.md').write_text('''# V2.734 Audit Directory bar click\n\nKailangan muna: V2.733 at mga dependency nito. Kumpirmahin muna ang hosting baseline.\n1. I-backup ang kasalukuyang audit_directory.php at assets/audit_directory_insights.js sa hosting.\n2. I-upload ang audit_directory.php sa root at assets/audit_directory_insights.js sa assets/.\n3. Walang SQL.\n4. Sa View Page Source hanapin ang <!-- patch-v2.734 --> at assets/audit_directory_insights.js?v=2.734; tingnan ang Last Modified at mag-hard refresh.\n5. I-click ang bar sa Status, Employment Duration at Active Manpower; ihambing ang period, category, bilang at mga empleyado. Kapag hindi nagtugma ang count, magpapakita ng mismatch sa halip na maling listahan.\n6. Kapag may problema, ibalik ang dalawang backup files.\n\nHindi na-verify ang browser, visual, live data at Download Report.\n''',encoding='utf-8')
(out/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
with zipfile.ZipFile(str(out)+'.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(str(out)+'.zip') as z:
 assert z.testzip() is None;print('ZIP:',', '.join(z.namelist()))
vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
for name,entry in [('NEXT.md','\n## V2.734 - Audit Directory bar click (28 October 2026)\nLocal Status, Duration and Position bar drill-down; requires V2.733. Browser, visual, live and report unverified. No SQL or deployment.\n'),('rules/audit-directory-ui-standard.md','\n## V2.734 - Audit Directory bar click (28 October 2026)\nChart bars drill down by period and category; historical counts are checked against matching employees/events. Local only.\n'),('00_INDEX.md','\n- 2026-10-28: V2.734 Audit Directory bar drill-down; local, live and visual acceptance pending.\n')]:
 with (vault/name).open('a',encoding='utf-8') as f:f.write(entry)
