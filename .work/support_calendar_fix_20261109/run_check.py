from pathlib import Path
import subprocess, sys, json
root=Path(__file__).resolve().parents[2]
group=sys.argv[1]
assert group in ['1','2','3']
r=subprocess.run([r'C:\xampp\php\php.exe','tasks/support-calendar/check.php','--group='+group],cwd=root,capture_output=True,text=True)
work=Path(__file__).parent
(work/('green-group-'+group+'.log')).write_text(r.stdout+r.stderr)
(work/('green-group-'+group+'.json')).write_text(json.dumps({'exit_code':r.returncode,'stdout':r.stdout,'stderr':r.stderr},indent=2))
print(r.stdout+r.stderr,end='')
sys.exit(r.returncode)
