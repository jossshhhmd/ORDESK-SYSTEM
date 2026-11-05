"""Record spec approval and the pending plan-location choice; no app/DB writes."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

root = Path(__file__).resolve().parents[2]
work = Path(__file__).resolve().parent
vault = Path('C:/Users/John Joshua/Desktop/ORDESK-Vault')
setup = Path('C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup')
spec = root / 'SPEC-calendar-daily-activities.md'
shared = vault / 'plans/audit-calendar-daily-activities-spec.md'
next_file = vault / 'NEXT.md'
index = vault / '00_INDEX.md'
backup = work / 'approval_documentation_backup'
backup.mkdir(exist_ok=True)
for path in [spec, shared, next_file, index]:
    if not (backup / path.name).exists():
        shutil.copy2(path, backup / path.name)

def replace(path, old, new):
    raw = path.read_bytes()
    if new.encode() in raw:
        return
    assert raw.count(old.encode()) == 1, (str(path), old)
    path.write_bytes(raw.replace(old.encode(), new.encode(), 1))

for path in [spec, shared]:
    replace(path, "Status: DRAFT for John's review, 5 November 2026. Author: Codex.",
            'Status: APPROVED by John, 5 November 2026. Author: Codex.')
    replace(path, 'Phase: SPECIFY only. Planning, tasks, application changes and data recovery are not approved yet.',
            'Phase: SPEC approved; technical planning requested. Application changes, schema/data execution and recovery remain unapproved.')
    replace(path, 'John has confirmed activity coverage. Spec approval is pending. Technical storage/schema and safe recovery/rollback design are pending PLAN; hosting baseline and actual committed import remain unverified. Next: John approves/revises this spec, then Planning and Task Breakdown in a later turn. No patch number or release ZIP for this spec-only task.',
            'John has confirmed activity coverage and approved this spec. Technical planning is requested; saving it is pending his choice of location because tasks/plan.md belongs to different Dashboard work. Codex recommends tasks/calendar-daily-activities/plan.md and todo.md. Technical storage/schema and safe recovery/rollback design are pending PLAN; hosting baseline and actual committed import remain unverified. No patch number or release ZIP for this documentation-only task.')

old_line = next(line for line in next_file.read_text(encoding='utf-8-sig').splitlines() if line.startswith('- **5 Nov 2026 (Codex), daily Calendar activities'))
new_line = old_line.replace('SPEC ONLY, awaiting approval', 'SPEC APPROVED, plan location pending')
new_line = new_line.replace('Pending: approve/revise spec, then Planning and Task Breakdown (storage/schema, verified identity mapping and safe daily-only recovery/rollback; check existing tasks/plan.md before saving a different plan).',
    'John approved the spec and requested planning. Existing tasks/plan.md belongs to different Dashboard work with no recorded closure. Pending user choice: recommended separate tasks/calendar-daily-activities/plan.md and todo.md versus explicit replacement/closure of the old plan. Planning skill requires this location decision before saving; storage/schema, verified identity mapping and safe daily-only recovery/rollback remain to be designed and approved. No application/schema/data execution approved.')
replace(next_file, old_line, new_line)
raw = index.read_bytes()
entry = '- 2026-11-05 (Codex, approval): John approved [[plans/audit-calendar-daily-activities-spec]]. Planning requested; separate tasks/calendar-daily-activities/ plan and todo recommended, pending location choice to preserve existing Dashboard plan. No new app patch or DB/schema execution.'
if entry.encode() not in raw:
    newline = b'\r\n' if b'\r\n' in raw else b'\n'
    anchor = b'## Changelog ng INDEX' + newline
    assert raw.count(anchor) == 1
    index.write_bytes(raw.replace(anchor, anchor + entry.encode() + newline, 1))

manifest = json.loads((setup / 'manifest.json').read_text(encoding='utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
if not (backup / host_path.name).exists():
    shutil.copy2(host_path, backup / host_path.name)
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
roots = {v['id']: Path(v['root']) for v in manifest['vaults']}
notes = sorted({roots[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']})
hashes = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in notes}
changed = {p for p in notes if hashes[str(p)] != host['source_hashes'].get(str(p))}
assert changed <= {shared, next_file}
for node in host['nodes']:
    if node.get('source_file') == str(shared) and node['id'].endswith('_boundary'):
        node['label'] = 'John approved the spec; technical planning requested, implementation and schema/data execution not approved'
    if node.get('source_file') == str(next_file) and node['id'].endswith('_active'):
        node['label'] = 'Daily Calendar spec approved; recommended separate plan location awaits user choice; app patch remains V2.776'
host['source_hashes'] = hashes
host['coverage'] = {str(p): len(p.read_text(encoding='utf-8-sig').splitlines()) for p in notes}
host['session_extraction'] = {'author': 'Codex', 'date': '2026-11-05', 'changed_sources': [str(p) for p in sorted(changed)], 'claims': 'Spec approval and pending independent plan location re-extracted this turn; unchanged source hashes retain prior extraction.'}
assert spec.read_bytes() == shared.read_bytes()
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
for action in ['refresh', 'export']:
    result = subprocess.run(['powershell.exe', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', str(setup / 'Graphify.ps1'), '-Project', 'ordesk', '-Action', action, '-Budget', '1000'], capture_output=True, text=True)
    (work / ('approval_graph_' + action + '.txt')).write_text(result.stdout + result.stderr, encoding='utf-8')
    print(action, result.returncode, flush=True)
    if result.returncode:
        raise RuntimeError((result.stdout + result.stderr)[-1400:])
status = json.loads((Path(project['graphRoot']) / 'status.json').read_text(encoding='utf-8-sig'))
print(json.dumps({'spec': 'approved', 'plan_location': 'awaiting user choice', 'refresh': status.get('refresh'), 'code': status['code']['state'], 'semantic': status['semantic']['state']}))
