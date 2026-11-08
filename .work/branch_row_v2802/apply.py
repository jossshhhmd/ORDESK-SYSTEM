from pathlib import Path
import hashlib, json, shutil

root = Path.cwd()
files = ['audit_calendar.php', 'tools/calendar-kpi-ui/input.css', 'assets/audit_calendar_kpi_ui.css', 'tasks/calendar-kpi-ui/ui.test.cjs']
backup = root / '_codex_backups/V2_802_Branch_Overview_Row_Inset_20261107'
backup.mkdir(parents=True, exist_ok=False)
before = {}
for name in files:
    src = root / name
    before[name] = hashlib.sha256(src.read_bytes()).hexdigest()
    dest = backup / name
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(src, dest)
before['assets/calendar_kpi_alpine.min.js'] = hashlib.sha256((root / 'assets/calendar_kpi_alpine.min.js').read_bytes()).hexdigest()
(root / '.work/branch_row_v2802/before.json').write_text(json.dumps(before, indent=2))

def replace(name, old, new, count=1):
    path = root / name
    data = path.read_bytes()
    assert data.count(old.encode()) == count, (name, old)
    path.write_bytes(data.replace(old.encode(), new.encode()))

# Both responsive rules must outrank the legacy .mk .tc-details summary padding.
replace('tools/calendar-kpi-ui/input.css', '.bo .bo-sum {', '.mk .bo .bo-sum {', 2)
replace('audit_calendar.php', 'audit_calendar_kpi_ui.css?v=2.801', 'audit_calendar_kpi_ui.css?v=2.802')
replace('audit_calendar.php', '<!-- patch-v2.801-branch-overview-layout-filters -->', '<!-- patch-v2.801-branch-overview-layout-filters -->\n<!-- patch-v2.802-branch-overview-row-inset -->')
replace('tasks/calendar-kpi-ui/ui.test.cjs', 'audit_calendar_kpi_ui.css?v=2.801', 'audit_calendar_kpi_ui.css?v=2.802')
replace('tasks/calendar-kpi-ui/ui.test.cjs', "console.log('PASS", "assert(/\\.mk \\.bo \\.bo-sum\\{[^}]*padding:12px var\\(--bo-pad\\)/.test(css), 'row inset outranks legacy .mk .tc-details summary on compact cards');\nassert(/@container \\(min-width:1080px\\)\\{[^]*?\\.mk \\.bo \\.bo-sum\\{[^}]*padding-block:8px/.test(css), 'desktop row spacing outranks legacy summary padding');\nconsole.log('PASS")
print('Backed up and applied scoped V2.802 changes.')
