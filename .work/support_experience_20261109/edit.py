from pathlib import Path
import hashlib, json, shutil

ROOT = Path(__file__).resolve().parents[2]
WORK = Path(__file__).parent
BACKUP = ROOT / '_codex_backups/V2_807_Support_Experience_20261109'

def read(name):
    return (ROOT / name).read_bytes().decode('utf-8').replace('\r\n', '\n')

def write(name, content):
    path = ROOT / name
    newline = b'\r\n' if path.exists() and b'\r\n' in path.read_bytes() else b'\n'
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(content.replace('\r\n', '\n').encode().replace(b'\n', newline))

def replace(name, old, new):
    content = read(name)
    assert content.count(old) == 1, (name, old[:100], content.count(old))
    write(name, content.replace(old, new, 1))

if __name__ == '__main__':
    files = ['support_calendar.php','system_support.php','helpers/system_support.php','helpers/support_calendar.php','assets/support_calendar.css','assets/support_calendar.js','tools/calendar-kpi-ui/package.json','tools/calendar-kpi-ui/package-lock.json','tasks/support-calendar/check.php']
    assert not (WORK / 'baseline.json').exists(), 'Baseline already exists'
    baseline = {}
    previous = json.loads((ROOT / '.work/support_calendar_fix_20261109/PATCH_V2_806_Support_Calendar_Fix/MANIFEST.json').read_text())
    hashes = {v['path']: v['after_sha256'] for v in previous['files']}
    for name in files + ['assets/audit_calendar_kpi_ui.css','assets/calendar_kpi_alpine.min.js','tools/calendar-kpi-ui/input.css','tools/calendar-kpi-ui/build.cjs','sidebar.php']:
        data = (ROOT / name).read_bytes()
        sha = hashlib.sha256(data).hexdigest()
        if name in hashes:
            assert sha == hashes[name], 'V2.806 baseline drift: ' + name
        baseline[name] = {'sha256':sha, 'bytes':len(data), 'crlf':data.count(b'\r\n'), 'lf':data.count(b'\n')}
        if name in files:
            target = BACKUP / name
            assert not target.exists(), 'Backup already exists'
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(ROOT / name, target)
    (WORK / 'baseline.json').write_text(json.dumps(baseline, indent=2))
    print('PASS: scoped V2.806 hashes match; backups and unchanged Audit/Alpine/sidebar fingerprints saved.')
