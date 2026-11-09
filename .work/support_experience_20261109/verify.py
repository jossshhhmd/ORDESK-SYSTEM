from edit import *
import re, subprocess, difflib

files=['support_calendar.php','system_support.php','helpers/system_support.php','helpers/support_calendar.php','assets/support_calendar.css','assets/support_calendar.js','tools/calendar-kpi-ui/package.json','tools/calendar-kpi-ui/package-lock.json','tasks/support-calendar/check.php']
baseline=json.loads((WORK/'baseline.json').read_text())
diffs=[];stats={}
for name in files:
    before=(BACKUP/name).read_bytes();after=(ROOT/name).read_bytes()
    assert (b'\n' not in after.replace(b'\r\n',b'')) if b'\r\n' in before else b'\r\n' not in after, name
    diff=list(difflib.unified_diff(before.decode().splitlines(),after.decode().splitlines(),fromfile='before/'+name,tofile='after/'+name,n=2))
    diffs.extend(diff);stats[name]={'added':sum(v.startswith('+') and not v.startswith('+++') for v in diff),'removed':sum(v.startswith('-') and not v.startswith('---') for v in diff)}
for name in ['assets/audit_calendar_kpi_ui.css','assets/calendar_kpi_alpine.min.js','tools/calendar-kpi-ui/input.css','tools/calendar-kpi-ui/build.cjs','sidebar.php']:
    assert hashlib.sha256((ROOT/name).read_bytes()).hexdigest()==baseline[name]['sha256'], 'Unrelated asset drift: '+name
(WORK/'patch.diff').write_text('\n'.join(diffs)+'\n',encoding='utf-8')
(WORK/'diff-stat.json').write_text(json.dumps(stats,indent=2))
commands=[]
for name in ['support_calendar.php','system_support.php','helpers/system_support.php','helpers/support_calendar.php','tasks/support-calendar/check.php']:
    commands.append([r'C:\xampp\php\php.exe','-l',name])
for name in ['assets/support_calendar.js','assets/support_gantt.min.js','tools/calendar-kpi-ui/build-support.cjs']:
    commands.append(['node','--check',name])
inline=0
for name in ['support_calendar.php','system_support.php']:
    for index,match in enumerate(re.finditer(r'<script\b([^>]*)>(.*?)</script>',read(name),re.S|re.I)):
        attrs,code=match.groups()
        if not code.strip() or 'application/json' in attrs: continue
        code=re.sub(r'<\?php.*?\?>','null',code,flags=re.S)
        target=WORK/f'{Path(name).stem}-inline-{index}.js';target.write_text(code)
        commands.append(['node','--check',str(target)]);inline+=1
results=[]
for cmd in commands:
    result=subprocess.run(cmd,cwd=ROOT,capture_output=True,text=True)
    results.append({'command':cmd,'exit_code':result.returncode,'stdout':result.stdout,'stderr':result.stderr})
    assert result.returncode==0, result.stdout+result.stderr
def generated_hashes():
    return {name:hashlib.sha256((ROOT/name).read_bytes()).hexdigest() for name in ['assets/support_ui.css','assets/support_gantt.min.js','assets/support_gantt_LICENSE.txt']}
build=subprocess.run(['npm.cmd','--prefix','tools/calendar-kpi-ui','run','build:support'],cwd=ROOT,capture_output=True,text=True,timeout=30)
assert build.returncode==0,build.stdout+build.stderr
before=generated_hashes()
build2=subprocess.run(['npm.cmd','--prefix','tools/calendar-kpi-ui','run','build:support'],cwd=ROOT,capture_output=True,text=True,timeout=30)
assert build2.returncode==0 and before==generated_hashes(),'Non-deterministic Support build'
client=subprocess.run(['node',str(WORK/'client-check.cjs')],cwd=ROOT,capture_output=True,text=True)
assert client.returncode==0,client.stdout+client.stderr
result={'syntax':results,'inline_scripts':inline,'reproducible_build':before,'client_assertions':client.stdout.strip(),'unchanged_audit_sidebar_alpine':True,'line_endings_preserved':True,'limits':'No browser/HTTP/device/application or live DB tests.'}
(WORK/'verification.json').write_text(json.dumps(result,indent=2))
print('PASS: five PHP, three JS and '+str(inline)+' inline syntax checks; preserved line endings; unchanged Audit/sidebar/Alpine; reproducible generated assets.')
print(client.stdout.strip())
print(json.dumps(stats))
