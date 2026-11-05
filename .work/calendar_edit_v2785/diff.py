from pathlib import Path
import difflib
root=Path.cwd();backup=root/'_codex_backups/V2_785_Calendar_Edit_20261105'
for f in ['audit_calendar.php','assets/audit_calendar.js']:
 a=(backup/f).read_bytes();b=(root/f).read_bytes();print(f,'line endings before/after',a.count(b'\r\n'),a.count(b'\n'),b.count(b'\r\n'),b.count(b'\n'))
 d=''.join(difflib.unified_diff(a.decode().splitlines(True),b.decode().splitlines(True),fromfile='before/'+f,tofile=f));print(d)
