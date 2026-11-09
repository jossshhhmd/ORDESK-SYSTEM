from pathlib import Path
import datetime
import hashlib
import json
import shutil
import subprocess
import sys

root = Path(__file__).resolve().parents[2]
vault = Path.home() / 'Desktop/ORDESK-Vault'
setup = Path.home() / 'Documents/Brain/00-Inbox/Graphify-Setup'
work = root / '.work/system_support_review_20261108'
backup = root / '_codex_backups/Docs_Support_Workflow_Spec_20261108'
backup.mkdir(parents=True, exist_ok=True)
paths = [vault / 'plans/system-support-calendar-spec.md', vault / 'NEXT.md', vault / '00_INDEX.md']
originals = {str(p): p.read_bytes() for p in paths}
for path in paths:
    assert not (backup / path.name).exists(), 'Already saved; inspect current status before repeating'
    shutil.copy2(path, backup / path.name)

def write(path, text):
    newline = '\r\n' if b'\r\n' in originals[str(path)] else '\n'
    path.write_bytes(text.replace('\r\n', '\n').replace('\n', newline).encode('utf-8'))

task = paths[0].read_text(encoding='utf-8-sig')
old = 'Revised capability map awaiting approval: support-workflow -> support-calendar -> support-progress -> support-intake. Existing module ids retained; support-workflow is a new prerequisite. Stable root artifacts: CAPABILITY-MAP-system-support.md and REVIEW-system-support.md. Not an approved technical plan or permission to patch. After map approval, create SPEC-support-workflow.md, then spec/plan/tasks approval gates per module. No spec/technical task list written yet.'
new = 'John approved the revised capability map on 8 November 2026: support-workflow -> support-calendar -> support-progress -> support-intake. Root CAPABILITY-MAP-system-support.md records approval. SPEC-support-workflow.md is now drafted, awaiting specification approval. No technical plan/task list or implementation approved. REVIEW-system-support.md remains the source review, not a repair claim.'
assert old in task
task = task.replace(old, new).replace('Approve revised capability map, then specify support-workflow first.', 'Review/approve SPEC-support-workflow.md next, then create the technical plan in a later turn.')
task += '''
## Workflow spec drafted - 8 November 2026, Codex
John approved the map and selected the recommended CLOSED-ticket policy: explicit same-ticket Reopen with a required reason and history. Rating never changes state. These are approved direction/policy decisions; the full module spec still awaits review, with no runtime implementation authorization.
SPEC-support-workflow.md covers F01-F10, an explicit transition table, one requester/operator flow, save/retry atomicity and conflicts, activity timestamps, stable notification reads/current actionability, paginated lists, editable feedback conversion, protected attachments/read-only readiness and no historical remap. Existing ADMIN/MIS membership/private ticket access preserved. Calendar/progress/intake remain later dependent specs; schedule-editor delegation remains open for the calendar spec.
Verified footprint: system_support.php, helpers/system_support.php, system_support_file.php, helpers/live_notifications.php, sidebar.php; reuse existing security/access/upload helpers. Exact edits/storage/migrations/contracts are Plan decisions. No new library, report deck, unrelated redesign or tests against application data. PHP CLI 8.2.35, Node v24.13.0 checked; hosting versions/extensions unknown.
Spec provides syntax/static commands and at most three future isolated verification groups; no new runtime tests/DB/browser checks run for this docs-only turn. Existing mock-SQL review evidence is not fix verification. Docs structure/state-policy checks PASS and scoped runtime diff remains empty. No new version/package/SQL/deployment/commit. Graphify status is recorded in .work/system_support_review_20261108/spec-continuity-result.json; earlier export timed out.
Next gate: approve the workflow spec, then Plan -> approval -> Tasks -> approval -> implementation. Other modules follow in map order.
'''
write(paths[0], task)
write(paths[1], paths[1].read_text(encoding='utf-8-sig') + '''
## Support workflow specification - 8 November 2026, Codex
John approved the revised four-module map and selected same-ticket Reopen (required reason/history; rating independent). SPEC-support-workflow.md drafted and awaits spec approval; no Plan/Tasks/runtime edits approved. Covers F01-F10 and explicit lifecycle/retry/conflict/privacy/notification/pagination/UI boundaries. Map records approval; review remains historical evidence. See [[plans/system-support-calendar-spec]]. PHP/Node versions and doc checks only this turn; no DB/browser/live writes, application version/package change or deployment. Next approve spec then technical Plan. Graphify exact-note extraction/refresh/export from .work/system_support_review_20261108/spec-continuity-result.json; earlier export timeout is not proof of freshness.
''')
index = paths[2].read_text(encoding='utf-8-sig')
old_index = '- System Support cleanup and shared calendar (8 Nov 2026, revised scope pending): [[plans/system-support-calendar-spec]]; root CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. No runtime patch.'
new_index = '- System Support cleanup and shared calendar (8 Nov 2026, map approved; workflow spec pending): [[plans/system-support-calendar-spec]]; root SPEC-support-workflow.md, CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. Same-ticket Reopen selected by John; no runtime patch.'
assert old_index in index
write(paths[2], index.replace(old_index, new_index))
result = {'docs_saved': True, 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
print('Saved map approval, Reopen decision, spec/checkpoint/index; runtime unchanged.', flush=True)
try:
    manifest = json.loads((setup / 'manifest.json').read_text(encoding='utf-8-sig'))
    project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
    host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
    host = json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults = {v['id']: Path(v['root']) for v in manifest['vaults']}
    sources = {vaults[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']}
    for source in sources:
        data = originals.get(str(source), source.read_bytes())
        assert hashlib.sha256(data).hexdigest() == host['source_hashes'].get(str(source)), 'Unrelated/prior semantic source drift; leave pending'
    shutil.copy2(host_path, backup / 'graphify-host-extraction.json')
    changed = set(originals)
    # Prior NEXT facts remain valid in unchanged ranges; replace only superseded support-review nodes.
    host['nodes'] = [n for n in host['nodes'] if not (n.get('source_file') in changed and
                     (n.get('source_file') == str(paths[0]) or n['id'].startswith('support_review_20261108_')))]
    ids = {n['id'] for n in host['nodes']}
    host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
    facts = [
        ('approval', 'John approved four-module map; same-ticket Reopen requires reason/history; full workflow spec pending'),
        ('requirements', 'Workflow spec covers F01-F10, lifecycle, safe retries/conflicts, stable notification reads, pagination and privacy; no historical remap'),
        ('limits', 'Docs-only; no runtime/version/deploy/DB/browser change; next gate is spec approval before technical Plan'),
    ]
    for path in paths:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        start = next(i+1 for i, line in enumerate(lines) if line.startswith('## Workflow spec drafted') or line.startswith('## Support workflow specification') or line.startswith('- System Support cleanup and shared calendar'))
        for suffix, label in facts:
            host['nodes'].append({'id': 'support_spec_20261108_' + path.stem.replace('-', '_') + '_' + suffix,
                'label': label, 'file_type': 'document', 'source_file': str(path), 'source_location': f'L{start}-L{len(lines)}'})
        if path == paths[0]:
            host['nodes'].append({'id': 'support_spec_20261108_review_findings', 'label': 'F01-F10 remain unfixed source-review findings; three earlier isolated mock-SQL groups reproduced defects',
                'file_type': 'document', 'source_file': str(path), 'source_location': f'L{lines.index("## Findings from current source")+1}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session semantic extraction of changed task/checkpoint/index; prior facts reused only when unchanged source ranges and SHA256 baseline match.',
        'extracted_sources': list(originals)}
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        print('Graphify ' + action + ' starting.', flush=True)
        with (work / ('spec-graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
            try:
                run = subprocess.run([sys.executable, str(setup / 'graphify_project.py'), action, 'ordesk', '--budget', '1000'], stdout=output, stderr=output, timeout=240)
                result[action] = 'pass' if run.returncode == 0 else 'failed'
            except subprocess.TimeoutExpired:
                result[action] = 'timeout_pending'
        print('Graphify ' + action + ': ' + result[action], flush=True)
        if result[action] != 'pass':
            break
except Exception as error:
    result['blocker'] = str(error)
    print('Graphify pending: ' + str(error), flush=True)
(work / 'spec-continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
