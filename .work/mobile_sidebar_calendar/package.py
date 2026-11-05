from pathlib import Path
import hashlib, json, zipfile

root = Path('.')
out = root / '.work/mobile_sidebar_calendar/PATCH_V2_780_Mobile_Navigation'
out.mkdir(parents=True, exist_ok=True)
files = ['sidebar.php','audit_calendar.php','assets/audit_field_operations.css','assets/audit_field_operations.js']
backup = root / '_codex_backups/V2_780_Mobile_Navigation_20261105'
manifest = {}
for name in files:
    data = (root / name).read_bytes()
    dest = out / name
    dest.parent.mkdir(parents=True, exist_ok=True)
    dest.write_bytes(data)
    manifest[name] = {'before_sha256': hashlib.sha256((backup / name).read_bytes()).hexdigest(), 'after_sha256': hashlib.sha256(data).hexdigest()}
(out / 'MANIFEST.json').write_text(json.dumps(manifest, indent=2)+'\n', encoding='utf-8')
(out / 'README.txt').write_text('''PATCH V2.780 - Mobile Navigation at Audit Field Calendar

Kailangan muna: V2.779-compatible local baseline; nakadepende rin ang buong files sa naunang V2.777/V2.778 changes. HINDI pa verified ang hosting baseline. Ihambing muna ang SHA-256 before values sa MANIFEST.json sa bawat live file. Kung hindi tugma, HUWAG i-upload; kailangan munang siyasatin ang pagkakaiba.
1. Mag-backup muna ng bawat live file at tiyaking maibabalik ang backup.
2. Ilagay ang sidebar.php at audit_calendar.php sa project root; ilagay ang dalawang audit_field_operations files sa assets/.
3. Walang SQL. Walang awtomatikong deployment.
4. I-verify sa View Page Source ang <!-- patch-v2.780 --> at audit_field_operations.css/js?v=2.780; tingnan ang Last Modified at mag-hard refresh.
5. Sa aktuwal na phone, subukan ang Menu/Close, sariling role, acting-as kung applicable, Calendar date at buong activity details; subukan din ang desktop. Hindi pa ito device-tested.
Rollback: ibalik ang bawat katugmang live backup at hard refresh. Huwag burahin ang ibang files.
''', encoding='utf-8')
zip_path = out.with_suffix('.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
    for path in sorted(out.rglob('*')):
        if path.is_file(): z.write(path, path.relative_to(out).as_posix())
with zipfile.ZipFile(zip_path) as z:
    assert z.testzip() is None
    for name in files:
        assert hashlib.sha256(z.read(name)).hexdigest() == manifest[name]['after_sha256']
print(zip_path, 'PASS', len(files)+2, 'entries')
