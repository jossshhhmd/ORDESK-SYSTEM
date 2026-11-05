from pathlib import Path
import hashlib, json, shutil, zipfile

root = Path.cwd()
stage = root / '.work' / 'calendar_mobile_v2779' / 'PATCH_V2_779_Calendar_Mobile'
stage.mkdir(parents=True, exist_ok=False)
files = ['audit_calendar.php', 'assets/audit_calendar.js', 'assets/audit_calendar.css']
backup = root / '_codex_backups' / 'V2_779_Calendar_Mobile_20261105'
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
manifest = {}
for name in files:
    target = stage / name
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copyfile(root / name, target)
    manifest[name] = {'before_sha256': sha(backup / name), 'after_sha256': sha(target)}
(stage / 'MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
(stage / 'README.txt').write_text('''PATCH V2.779 — Audit Calendar Mobile

Kailangan muna: V2.778-compatible na runtime at V2.777 dependencies. Hindi pa verified ang live baseline; ihambing muna ang before_sha256 sa MANIFEST.json sa aktuwal na live files. Kung hindi tugma, huwag mag-overwrite; kailangan muna ng compatibility review.

Bago mag-upload, mag-backup ng tatlong aktuwal na live file. Walang SQL sa patch na ito.
Ilagay sa root: audit_calendar.php
Ilagay sa assets/: audit_calendar.js, audit_calendar.css
I-upload ang assets at pagkatapos ang PHP. Ang buong file ay naglalaman ng prerequisite na naunang pagbabago; huwag ihalo sa hindi tugmang baseline.

Paano i-verify sa live: hard refresh; sa View Page Source hanapin ang patch-v2.779 at assets/audit_calendar.css?v=2.779 at assets/audit_calendar.js?v=2.779. Suriin ang Last Modified ng tatlong file. Sa phone, tingnan ang buong buwan, piliin ang may maraming activity at tingnan ang lahat ng detalye; subukan din ang empty month, views at filters. Suriin muli ang desktop. Ang lokal na automated checks ay hindi kapalit ng live/phone acceptance.
Kung may problema, ibalik ang tatlong aktuwal na live backup file at i-hard refresh.
''', encoding='utf-8')
zip_path = stage.with_suffix('.zip')
with zipfile.ZipFile(zip_path, 'x', zipfile.ZIP_DEFLATED) as archive:
    for file in sorted(stage.rglob('*')):
        if file.is_file(): archive.write(file, file.relative_to(stage).as_posix())
with zipfile.ZipFile(zip_path) as archive:
    assert archive.testzip() is None
    assert set(archive.namelist()) == set(files + ['README.txt','MANIFEST.json'])
print('Stage:', stage)
print('ZIP SHA256:', sha(zip_path))
