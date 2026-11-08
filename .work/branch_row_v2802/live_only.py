from pathlib import Path
import hashlib, shutil, sys, zipfile

work = Path.cwd() / '.work/branch_row_v2802'
name = 'UPLOAD_ONLY_V2_802_Branch_Overview_Row_Inset'
files = ['audit_calendar.php', 'assets/audit_calendar_kpi_ui.css']
archive = work / (name + '.zip')
if '--publish' in sys.argv:
    target = Path.home() / 'Desktop' / archive.name
    assert not target.exists(), 'Preserve existing deliveries'
    shutil.copy2(archive, target)
    assert hashlib.sha256(target.read_bytes()).digest() == hashlib.sha256(archive.read_bytes()).digest()
    print(target)
else:
    source = work / 'PATCH_V2_802_Branch_Overview_Row_Inset.zip'
    with zipfile.ZipFile(source) as original, zipfile.ZipFile(archive, 'x', zipfile.ZIP_DEFLATED) as output:
        for name in files:
            output.writestr(name, original.read(name))
    with zipfile.ZipFile(archive) as output:
        assert output.namelist() == files and output.testzip() is None
        print('\n'.join(output.namelist()))
