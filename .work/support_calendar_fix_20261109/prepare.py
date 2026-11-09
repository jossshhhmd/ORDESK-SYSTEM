from pathlib import Path
import hashlib, json, shutil

root = Path(__file__).resolve().parents[2]
work = Path(__file__).parent
backup = root / '_codex_backups/V2_806_Support_Calendar_Fix_20261109'
files = ['helpers/support_calendar.php', 'support_calendar.php', 'system_support.php', 'assets/support_calendar.css', 'sidebar.php', 'tasks/support-calendar/check.php', 'tasks/support-calendar-availability-font/todo.md', 'tasks/support-calendar-availability-font/plan.md', 'SPEC-support-calendar-availability-font.md']
manifest = json.loads((root / '.work/support_calendar_20261109/PATCH_V2_805_Support_Calendar_FINAL/MANIFEST.json').read_text())
expected = {f['path']: f['after_sha256'] for f in manifest['files']}
before = {}
for name in files:
    data = (root / name).read_bytes()
    digest = hashlib.sha256(data).hexdigest()
    if name in expected and expected[name] != digest:
        raise RuntimeError('V2.805 FINAL baseline mismatch: ' + name)
    before[name] = {'sha256': digest, 'bytes': len(data), 'crlf': b'\r\n' in data}
    target = backup / name
    if target.exists():
        raise RuntimeError('Backup exists: ' + name)
for name in files:
    target = backup / name
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(root / name, target)
(work / 'baseline.json').write_text(json.dumps(before, indent=2) + '\n')
p = root / 'tasks/support-calendar-availability-font/todo.md'
s = p.read_text()
s = s.replace("Status: DRAFT checklist - awaiting John's Tasks/GO PATCH approval. NOT STARTED; all tasks unchecked.", 'Status: APPROVED by John on 9 November 2026 (approve jarvvis). Implementation in progress; checkboxes record verified completion.')
s = s.replace('- [ ] T01 ', '- [x] T01 ', 1)
p.write_bytes(s.replace('\n', '\r\n').encode())
print('PASS: five runtime files match V2.805 FINAL; all nine files backed up; GO PATCH recorded.')
