from pathlib import Path
import difflib
p=Path('.work/audit_field_v2704/patch-stage/audit_calendar.php').read_text(encoding='utf-8-sig')
s=Path('audit_calendar.php').read_text(encoding='utf-8-sig')
print(''.join(difflib.unified_diff(p.splitlines(True),s.splitlines(True)))[:6000])
