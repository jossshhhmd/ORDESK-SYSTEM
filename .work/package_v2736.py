from pathlib import Path
from hashlib import sha256
from zipfile import ZipFile, ZIP_DEFLATED
import json, shutil

root = Path(__file__).resolve().parent.parent
dest = root / 'output' / 'PATCH_V2_736_Audit_Calendar'
dest.mkdir(parents=True, exist_ok=True)
files = ['audit_calendar.php', 'audit_field_api.php', 'helpers/audit_calendar.php', 'helpers/audit_field_operations.php', 'helpers/audit_field_reports.php', 'assets/audit_calendar.js', 'assets/audit_field_operations.js', 'assets/audit_field_operations.css', 'migrations/V2_736_audit_calendar_staff_reports.sql']
manifest = {}
for name in files:
    source = root / name
    target = dest / name
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(source, target)
    manifest[name] = sha256(target.read_bytes()).hexdigest()
readme = '''PATCH V2.736 - AUDIT CALENDAR\n\nMAHALAGA: May hindi pa na-verify na PHP syntax, database, picture upload, permissions/acting-as at concurrency. Windows Code Integrity ang humarang sa PHP sa Codex environment. Existing delete flow ay maaaring mag-iwan ng orphaned report history. Suriin at tanggapin ang mga ito bago i-upload.\n\nKailangan muna: existing Audit Calendar field operations V2.704 at account linking V2.705 at compatible current hosting baseline. audit_calendar.php may kasamang naunang local edits; ikumpara ang buong files sa hosting backup bago palitan. Huwag pilitin kapag hindi tugma.\n\n1. I-backup ang database at bawat existing file sa listahan sa ibaba.\n2. Piliin ang tamang ORDESK database; patakbuhin ang additive migrations/V2_736_audit_calendar_staff_reports.sql. I-verify na may InnoDB table audit_cal_staff_updates.\n3. I-upload ang helpers at assets sa kaparehong paths, kasunod audit_field_api.php, at audit_calendar.php sa huli.\n4. I-check View Page Source para sa ?v=2.736, file Last Modified at hard refresh. Ang patch-v2.736 sentinel ay hindi pa naidagdag.\n5. I-verify ang sariling calendar, staff report at picture, TC closure, at historical Excel import. Ang import/undo ay haharang kapag maaapektuhan ang imported rows na may assignment o history.\n6. Rollback: ibalik ang eksaktong backed-up runtime files. Panatilihin ang bagong table at records; huwag burahin ang history.\n\nMga file at destination (relative sa document root):\n''' + '\n'.join(files) + '\n'
(dest / 'README_FILIPINO.txt').write_text(readme, encoding='utf-8')
(dest / 'MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
zip_path = dest.with_suffix('.zip')
with ZipFile(zip_path, 'w', ZIP_DEFLATED) as archive:
    for path in sorted(dest.rglob('*')):
        if path.is_file(): archive.write(path, path.relative_to(dest).as_posix())
with ZipFile(zip_path) as archive:
    assert archive.testzip() is None
    assert all('\\' not in name for name in archive.namelist())
    print(zip_path, len(archive.namelist()), 'entries; CRC OK')
