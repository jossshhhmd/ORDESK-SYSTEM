from pathlib import Path
import hashlib, json, shutil

R = Path(r'C:\xampp\htdocs\monitoring_system')
W = R / '.work/branch_visits_v2792'
B = R / '_codex_backups/V2_792_Branch_Visits_20261106'
files = ['audit_calendar.php', 'helpers/audit_calendar.php', 'tools/calendar-kpi-ui/input.css', 'assets/audit_calendar_kpi_ui.css', 'tasks/calendar-kpi-ui/ui.test.php', 'tasks/calendar-kpi-ui/ui.test.cjs', 'SPEC-calendar-branch-visit-counts.md', 'tasks/calendar-branch-visits/plan.md', 'tasks/calendar-branch-visits/todo.md']
unchanged = ['assets/audit_calendar.js', 'assets/audit_calendar.css', 'assets/calendar_kpi_alpine.min.js', 'assets/calendar_kpi_ui.LICENSE.txt', 'tools/calendar-kpi-ui/package-lock.json', 'helpers/audit_field_operations.php', 'helpers/audit_personnel.php', 'helpers/audit_branch_catalog.php', 'helpers/access.php']
assert not B.exists(), 'Backup already exists; inspect before reusing'
receipt = {'files': {}, 'unchanged': {}}
for f in files:
    p = R / f
    data = p.read_bytes()
    dest = B / f
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(p, dest)
    assert dest.read_bytes() == data
    receipt['files'][f] = {'sha256': hashlib.sha256(data).hexdigest(), 'bytes': len(data), 'crlf': data.count(b'\r\n'), 'lf': data.count(b'\n')}
for f in unchanged:
    receipt['unchanged'][f] = hashlib.sha256((R / f).read_bytes()).hexdigest()
(W / 'before.json').write_text(json.dumps(receipt, indent=2) + '\n', encoding='utf-8')
print('PASS verified backups and unchanged dependency hashes; V2.792. Original newline counts recorded per file.')
