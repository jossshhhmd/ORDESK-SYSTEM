from pathlib import Path
import difflib, json, subprocess, re
root=Path(__file__).resolve().parents[2]
work=Path(__file__).parent
backup=root/'_codex_backups/V2_806_Support_Calendar_Fix_20261109'
files=['helpers/support_calendar.php','support_calendar.php','system_support.php','assets/support_calendar.css','sidebar.php','tasks/support-calendar/check.php']
diffs=[];stats={}
for f in files:
    a=(backup/f).read_bytes();b=(root/f).read_bytes()
    assert (b'\n' not in b.replace(b'\r\n',b'')) if b'\r\n' in a else (b'\r\n' not in b), 'Line-ending drift: '+f
    old=a.decode().splitlines();new=b.decode().splitlines()
    diff=list(difflib.unified_diff(old,new,fromfile='before/'+f,tofile='after/'+f,n=2))
    diffs+=diff
    stats[f]={'added':sum(x.startswith('+') and not x.startswith('+++') for x in diff),'removed':sum(x.startswith('-') and not x.startswith('---') for x in diff)}
(work/'patch.diff').write_text('\n'.join(diffs)+'\n')
(work/'diff-stat.json').write_text(json.dumps(stats,indent=2)+'\n')
for f in ['helpers/support_calendar.php','support_calendar.php','system_support.php','sidebar.php','tasks/support-calendar/check.php']:
    r=subprocess.run([r'C:\xampp\php\php.exe','-l',f],cwd=root,capture_output=True,text=True)
    if r.returncode:raise RuntimeError(r.stdout+r.stderr)
    print(r.stdout.strip())
# Check all inline JS from changed PHP files without running a browser.
count=0
for f in ['support_calendar.php','system_support.php','sidebar.php']:
    for i,match in enumerate(re.finditer(r'<script\b([^>]*)>(.*?)</script>',(root/f).read_text(),re.S|re.I)):
        attrs,js=match.groups()
        if not js.strip():continue
        js=re.sub(r'<\?php.*?\?>','null',js,flags=re.S)
        p=work/(Path(f).stem+'-inline-'+str(i)+'.js');p.write_text(js)
        r=subprocess.run(['node','--check',str(p)],cwd=root,capture_output=True,text=True)
        if r.returncode:raise RuntimeError(r.stdout+r.stderr)
        count+=1
print('PASS: CRLF, five PHP syntax checks and '+str(count)+' inline JS syntax checks; PHP-generated JS values substituted for syntax only.')
print(json.dumps(stats,indent=2))
print('\n'.join(x for x in diffs if not any(f in x for f in [])))
