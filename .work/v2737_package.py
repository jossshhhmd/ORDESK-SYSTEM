from pathlib import Path
import hashlib, json, shutil, zipfile
out=Path('output/PATCH_V2_737_Audit_Inventory_Monitoring')
out.mkdir(parents=True,exist_ok=True)
files=['audit_calendar.php','assets/audit_calendar.css']
for f in files:
    dest=out/f; dest.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(f,dest)
readme='''PATCH V2.737 - Branch Inventory Monitoring

Kailangan muna: V2.736 Audit Calendar staff reports at V2.725 Schedule layout, pati mga dependency nila. I-verify muna ang aktuwal na live baseline; huwag i-upload kung hindi tugma.
Walang SQL sa patch na ito. Hindi binabago ang records o ang Google Drive Excel.

1. I-backup ang live audit_calendar.php at assets/audit_calendar.css.
2. Upload assets/audit_calendar.css sa assets/, pagkatapos audit_calendar.php sa root.
3. View Page Source: hanapin ang patch-v2.737 at assets/audit_calendar.css?v=2.737. Suriin ang Last Modified at mag-hard refresh.
4. Audit Calendar > Schedule: suriin ang monitoring, assigned staff, activity, report at closed date. Ang report submission ay para sa Audit TC.
5. Rollback: ibalik ang dalawang live backup. Huwag burahin ang data.

Hindi pa napatakbo ang PHP lint dahil binlock ng Windows Application Control. Browser, authenticated roles, live data at hosting ay hindi pa verified. Huwag i-deploy hanggang makapasa ang PHP lint at ma-review ang baseline.
'''
(out/'README_FILIPINO.txt').write_text(readme,encoding='utf-8')
(out/'MANIFEST.json').write_text(json.dumps({f:hashlib.sha256((out/f).read_bytes()).hexdigest() for f in files},indent=2),encoding='utf-8')
with zipfile.ZipFile(str(out)+'.zip','w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(out.rglob('*')):
        if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(str(out)+'.zip') as z:
    assert z.testzip() is None
    print('\n'.join(z.namelist()))
