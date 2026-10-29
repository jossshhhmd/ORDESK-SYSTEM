from pathlib import Path
import json,hashlib,zipfile,shutil
root=Path.cwd(); dest=Path(r'C:\Users\John Joshua\Desktop\PATCH_V2_745_Audit_Calendar_Photos_Monitoring'); dest.mkdir(exist_ok=False)
files=['audit_calendar.php','sidebar.php','helpers/audit_field_operations.php','helpers/audit_calendar_xlsx.php','assets/audit_calendar.css','assets/audit_field_operations.css','assets/audit_field_operations.js','migrations/V2_745_audit_field_multiple_pictures.sql']
for name in files:
 target=dest/name;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/name,target)
readme='''PATCH V2.745 - Audit Calendar photos at TC monitoring
Kailangan muna: V2.744 at V2.743 kasama ang lahat ng prerequisites nito. Ang live version, V2.743 SQL at hosting files ay HINDI pa na-verify. Ihambing muna ang actual live files at backup; huwag umasa sa screenshot.
Kailangan ang existing helpers/adjustment_export.php, PHP ZipArchive at writable temporary directory. Local SHA-256 ng helper: F752A32D8BBDDA5E737A4A27FC804A25E16A19746C2E04A8C7D29397EE435B8D. I-verify ang hosting copy at compatibility.
Bago mag-install: backup ng database at bawat live file; itigil muna ang field updates habang nagmi-migrate at nag-u-upload. Piliin ang tamang ORDESK database, tiyaking naka-apply ang V2.743 SQL at InnoDB, saka import ang additive migrations/V2_745_audit_field_multiple_pictures.sql. I-verify gamit ang SHOW CREATE TABLE audit_cal_field_event_picture_extra. Hindi ito automatic na na-apply.
Ilalagay sa root: audit_calendar.php, sidebar.php. Sa helpers/: audit_field_operations.php, audit_calendar_xlsx.php. Sa assets/: audit_calendar.css, audit_field_operations.css, audit_field_operations.js. Ilalagay sa migrations/: V2_745_audit_field_multiple_pictures.sql. I-upload ang helper/assets bago ang root callers.
Paano i-verify sa live: View Page Source para sa patch-v2.745 at tatlong assets na ?v=2.745; tingnan ang Last Modified ng lahat ng file at mag-hard refresh.
Tatlong scenario: (1) 1-5 camera photos, preview/remove, save at retry; tingnan lumang single photo. (2) TC navigation, assigned staff at aktwal na chronological report timeline sa desktop/mobile. (3) Filter/sort/date toggle, XLSX Monitoring at Staff Activity laban sa lahat ng matching records, kasama ang formula-like text.
Rollback: ibalik ang eksaktong backed-up runtime files; panatilihin ang picture tables at data, huwag mag-drop. Bago ibalik ang lumang runtime, suriin ang compatibility nito sa photos na bagong naitala.
Syntax at synthetic XLSX checks lang ang nagawa. Walang live, browser, device, authenticated role, DB migration, upload/retry, concurrency o actual export data test. Walang deployment.
'''
(dest/'README_FILIPINO.txt').write_text(readme,encoding='utf-8')
manifest={name:hashlib.sha256((dest/name).read_bytes()).hexdigest() for name in files}
(dest/'MANIFEST_SHA256.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
zpath=dest.with_suffix('.zip')
with zipfile.ZipFile(zpath,'x',zipfile.ZIP_DEFLATED) as z:
 for f in sorted(dest.rglob('*')):
  if f.is_file(): z.write(f,f.relative_to(dest).as_posix())
with zipfile.ZipFile(zpath) as z:
 assert z.testzip() is None
 for name in files: assert z.read(name)==(root/name).read_bytes()
 print(str(zpath));print('\n'.join(z.namelist()));print('ZIP SHA256',hashlib.sha256(zpath.read_bytes()).hexdigest())
