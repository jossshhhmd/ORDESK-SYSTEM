from pathlib import Path
import difflib, json, hashlib

root = Path.cwd()
before = json.loads((root / '.work/branch_row_v2802/before.json').read_text())
backup = root / '_codex_backups/V2_802_Branch_Overview_Row_Inset_20261107'
for name in before:
    if name.startswith('assets/'):
        continue
    old, new = (backup / name).read_bytes(), (root / name).read_bytes()
    assert old.count(b'\r\n') == new.count(b'\r\n'), 'preserved original line endings'
    print(''.join(difflib.unified_diff(old.decode().splitlines(True), new.decode().splitlines(True), fromfile='before/' + name, tofile='after/' + name)))
assert hashlib.sha256((root / 'assets/calendar_kpi_alpine.min.js').read_bytes()).hexdigest() == before['assets/calendar_kpi_alpine.min.js']
old = (backup / 'assets/audit_calendar_kpi_ui.css').read_bytes()
new = (root / 'assets/audit_calendar_kpi_ui.css').read_bytes()
assert old.count(b'.bo .bo-sum{') == 2
assert old.replace(b'.bo .bo-sum{', b'.mk .bo .bo-sum{') == new
print('Compiled CSS differs only by two selector prefixes; Alpine unchanged.')
