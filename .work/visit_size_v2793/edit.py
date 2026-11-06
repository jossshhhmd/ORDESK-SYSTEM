from pathlib import Path
import shutil
R = Path(r'C:\xampp\htdocs\monitoring_system')
B = R / '_codex_backups/V2_793_Visit_Size_20261106'
changes = {
 'tools/calendar-kpi-ui/input.css': [('font-size: 28px; font-variant-numeric: tabular-nums;', 'font-size: 16px; font-weight: 600; font-variant-numeric: tabular-nums;')],
 'audit_calendar.php': [('audit_calendar_kpi_ui.css?v=2.792', 'audit_calendar_kpi_ui.css?v=2.793'), ('<!-- patch-v2.792-branch-visits -->', '<!-- patch-v2.792-branch-visits -->\n<!-- patch-v2.793-visit-size -->')],
 'tasks/calendar-kpi-ui/ui.test.cjs': [('audit_calendar_kpi_ui.css?v=2.792', 'audit_calendar_kpi_ui.css?v=2.793'), ('patch-v2.792-branch-visits', 'patch-v2.793-visit-size')]
}
for name in [*changes, 'assets/audit_calendar_kpi_ui.css']:
 p = R / name
 dst = B / name
 assert not dst.exists()
 dst.parent.mkdir(parents=True, exist_ok=True)
 shutil.copy2(p, dst)
for name, replacements in changes.items():
 p = R / name
 data = p.read_bytes()
 for old, new in replacements:
  assert data.count(old.encode()) == 1, name
  data = data.replace(old.encode(), new.encode())
 p.write_bytes(data)
print('Backed up and applied targeted typography/version edits.')
