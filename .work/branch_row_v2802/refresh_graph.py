from pathlib import Path
import json, subprocess, sys

script = Path.home() / 'Documents/Brain/00-Inbox/Graphify-Setup/graphify_project.py'
work = Path.cwd() / '.work/branch_row_v2802'
for action in ['refresh', 'export', 'status']:
    result = subprocess.run([sys.executable, str(script), action, 'ordesk', '--budget', '1000'], capture_output=True, text=True, encoding='utf-8', errors='replace')
    (work / ('graphify-' + action + '.log')).write_text(result.stdout + result.stderr, encoding='utf-8')
    if result.returncode:
        print(action, 'FAILED', (result.stdout + result.stderr)[-2000:], flush=True)
        sys.exit(result.returncode)
    print(action, 'PASS', flush=True)
m = json.loads(script.with_name('manifest.json').read_text(encoding='utf-8-sig'))
p = next(p for p in m['projects'] if p['id'] == 'ordesk')
status = json.loads((Path(p['graphRoot']) / 'status.json').read_text(encoding='utf-8-sig'))
print(json.dumps({key: status.get(key) if key not in ['code', 'semantic'] else {k: status[key].get(k) for k in ['state', 'nodes', 'edges', 'reason']} for key in ['refresh', 'code', 'semantic', 'export']}, indent=2))
