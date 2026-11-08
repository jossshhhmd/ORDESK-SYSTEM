from pathlib import Path
import json,subprocess,hashlib,difflib
root=Path.cwd();work=root/'.work/general_audit_v2804'
before=json.loads((work/'before.json').read_text())
added=['helpers/audit_calendar_instructions.php','migrations/audit_calendar_assignment_instructions.sql','tasks/general-audit-calendar/instructions.test.php','tasks/general-audit-calendar/instructions.test.cjs']
names=[n for n in before if n!='assets/calendar_kpi_alpine.min.js']+added
log=[]
def run(args):
    result=subprocess.run(args,capture_output=True,text=True,encoding='utf-8',errors='replace');log.append('$ '+' '.join(args)+'\n'+result.stdout+result.stderr)
    if result.returncode:(work/'checks.log').write_text('\n'.join(log),encoding='utf-8');raise SystemExit(result.stdout+result.stderr)
for name in names:
    if name.endswith('.php'):run([r'C:\xampp\php\php.exe','-l',name])
    elif name.endswith(('.js','.cjs')):run(['node','--check',name])
run([r'C:\xampp\php\php.exe','tasks/general-audit-calendar/instructions.test.php'])
run(['node','tasks/general-audit-calendar/instructions.test.cjs'])
run(['node','tasks/calendar-kpi-ui/ui.test.cjs'])
run([r'C:\xampp\php\php.exe','tasks/calendar-branch-overview/render.test.php'])
run(['git','diff','--check','--',*names])
run(['git','diff','--stat','--',*names])
assert hashlib.sha256((root/'assets/calendar_kpi_alpine.min.js').read_bytes()).hexdigest()==before['assets/calendar_kpi_alpine.min.js'],'Alpine changed unexpectedly'
diff=[]
for name in before:
    saved=root/'_codex_backups/V2_804_General_Audit_Calendar_20261108'/name
    if not saved.exists():continue
    after=(root/name).read_bytes();old=saved.read_bytes()
    # Match each file's original newline convention, including originally LF PHP.
    assert (old.count(b'\r\n')>old.count(b'\n')/2)==(after.count(b'\r\n')>after.count(b'\n')/2),name+' newline style'
    if name.endswith('.css') and 'kpi_ui.css' in name:continue
    diff.extend(difflib.unified_diff(old.decode().splitlines(True),after.decode().splitlines(True),fromfile='before/'+name,tofile=name))
(work/'patch.diff').write_text(''.join(diff),encoding='utf-8')
(work/'checks.log').write_text('\n'.join(log),encoding='utf-8')
(work/'files.json').write_text(json.dumps(names,indent=2))
print('PASS lint/syntax, three fixture groups + static UI/KPI/Branch Overview regression, diff check, original newlines and unchanged Alpine')
