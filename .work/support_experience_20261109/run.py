from pathlib import Path
import subprocess, sys, json
root=Path(__file__).resolve().parents[2]
group=sys.argv[1];phase=sys.argv[2]
assert group in ('1','2','3') and phase in ('red','green')
r=subprocess.run([r'C:\xampp\php\php.exe','tasks/support-calendar/check.php','--group='+group],cwd=root,capture_output=True,text=True)
result={'exit_code':r.returncode,'stdout':r.stdout,'stderr':r.stderr}
(Path(__file__).parent / f'{phase}-{group}.json').write_text(json.dumps(result,indent=2))
print(r.stdout+r.stderr)
sys.exit(r.returncode)
