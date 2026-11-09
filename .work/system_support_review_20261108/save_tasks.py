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
backup = root / '_codex_backups/Docs_Support_Workflow_Tasks_20261108'
backup.mkdir(parents=True, exist_ok=True)
paths = [vault / 'plans/system-support-calendar-spec.md', vault / 'NEXT.md', vault / '00_INDEX.md']
originals = {str(p): p.read_bytes() for p in paths}
for path in paths:
    assert not (backup / path.name).exists(), 'Already saved; inspect current checkpoint'
    shutil.copy2(path, backup / path.name)

def write(path, text):
    nl = '\r\n' if b'\r\n' in originals[str(path)] else '\n'
    path.write_bytes(text.replace('\r\n', '\n').replace('\n', nl).encode('utf-8'))

task = paths[0].read_text(encoding='utf-8-sig')
old = 'John approved SPEC-support-workflow.md on 8 November 2026. Technical plan tasks/support-workflow/plan.md is drafted and awaits approval; no Tasks or implementation approved.'
new = 'John approved the support-workflow spec and technical plan on 8 November 2026. Checklist tasks/support-workflow/todo.md is drafted (T01-T11 unchecked), awaiting Tasks approval/GO PATCH. No runtime implementation started.'
assert old in task
task = task.replace(old, new)
old_next = 'Review/approve tasks/support-workflow/plan.md next, then create the discrete Tasks checklist in a later turn.'
assert old_next in task
task = task.replace(old_next, 'Review/approve tasks/support-workflow/todo.md / GO PATCH next, then execute T01-T11 through verification/package/handoff without per-task approval prompts.')
task += '''
## Technical plan approved; Tasks drafted - 8 November 2026, Codex
John approved the technical plan (aprpove bro), including the four additive columns/one unique history index, file footprint and compatibility design. Plan/spec/map record the current gate. Canonical tasks/support-workflow/todo.md now contains T01-T11, all unchecked/NOT STARTED; Tasks approval/GO PATCH is the final pre-implementation gate.
Task order: T01 baseline/backup/safe fixture scaffold; T02 manual SQL/readiness/protected reads; T03 transaction/version/history receipts; T04 submit/reply/uploads/retry/drafts; T05 operator panel/lifecycle/Reopen; T06 independent rating/feedback conversion; T07 pagination/scoped UI; T08 notification legacy-read compatibility/pending work; T09 three scenario groups/syntax/diff; T10 latest-task-only Desktop folder/ZIP; T11 vault/Graphify/handoff. Source/diff self-checkpoints after T04/T08 are not new human gates or extra scenario runs.
Tasks stay within the approved five PHP/two SQL runtime footprint plus one development-only runner; no dependencies/new tables/reporting/calendar implementation. SC01-SC11 map to three final isolated groups, no browser automation or app/live data tests. Group execution deferred to T09; adding assertions/source checks during implementation does not claim test PASS. Runtime fixture failure must not be marked complete.
Checklist/status/ordering/coverage checks PASS; runtime diff remains empty. No SQL files/fixture runner/runtime implementation created in this docs phase, no DB/browser/HTTP checks, app version/package/deploy/commit. Earlier review defects remain unfixed. Historical app/live evidence unchanged: V2.804 local packaged, recovery SQL owner-reported imported, runtime upload/acceptance unknown; V2.803 last explicit working-live acceptance.
One Tasks approval/GO PATCH authorizes local implementation through all T01-T11 without repeated slice-by-slice permission questions; actual environment escalation remains subject to sandbox. Deployment, app/live SQL import, commits, access membership changes and later module implementation are excluded. Next await that final gate. Scoped Graphify result/logs: .work/system_support_review_20261108/tasks-continuity-result.json.
'''
write(paths[0], task)
write(paths[1], paths[1].read_text(encoding='utf-8-sig') + '''
## Support workflow Tasks gate - 8 November 2026, Codex
John approved technical plan tasks/support-workflow/plan.md (spec already approved). Canonical tasks/support-workflow/todo.md drafted: T01-T11 all unchecked, NOT STARTED; Tasks approval/GO PATCH final gate before local implementation through tests/package/handoff. See [[plans/system-support-calendar-spec]]. Four additive columns/one index and five PHP/two SQL footprint remain approved; no runtime/SQL/DB/browser change, new version/package/deployment/commit. Docs ordering/coverage/status checks PASS and runtime diff empty. App/live uncertainty unchanged. After gate, main executes without per-task approval prompts; live SQL/import/deploy/later modules excluded. Exact-note Graphify result: .work/system_support_review_20261108/tasks-continuity-result.json.
''')
index = paths[2].read_text(encoding='utf-8-sig')
old_index = '- System Support cleanup and shared calendar (8 Nov 2026, spec approved; technical plan pending): [[plans/system-support-calendar-spec]]; tasks/support-workflow/plan.md, SPEC-support-workflow.md, CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. Same-ticket Reopen approved; no runtime patch.'
new_index = '- System Support cleanup and shared calendar (8 Nov 2026, spec/plan approved; Tasks/GO PATCH pending): [[plans/system-support-calendar-spec]]; tasks/support-workflow/todo.md + plan.md, SPEC-support-workflow.md, CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. T01-T11 unchecked; no runtime patch.'
assert old_index in index
write(paths[2], index.replace(old_index, new_index))
result = {'docs_saved': True, 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
print('Saved plan approval and Tasks/checkpoint/index; implementation not started.', flush=True)
try:
    manifest = json.loads((setup / 'manifest.json').read_text(encoding='utf-8-sig'))
    project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
    host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
    host = json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults = {v['id']: Path(v['root']) for v in manifest['vaults']}
    sources = {vaults[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']}
    for source in sources:
        prior_data = originals.get(str(source), source.read_bytes())
        assert hashlib.sha256(prior_data).hexdigest() == host['source_hashes'].get(str(source)), 'Other/prior source drift; extraction pending'
    shutil.copy2(host_path, backup / 'graphify-host-extraction.json')
    changed = set(originals)
    host['nodes'] = [n for n in host['nodes'] if not (n.get('source_file') in changed and n['id'].startswith('support_plan_20261108_'))]
    ids = {n['id'] for n in host['nodes']}
    host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
    facts = [
        ('gate', 'John approved workflow spec and technical plan; T01-T11 drafted/unchecked; Tasks approval/GO PATCH final gate'),
        ('scope', 'Approved footprint remains five PHP/two SQL files, four additive columns/one index; no dependencies/new tables/later module work'),
        ('checks', 'Tasks ordering/coverage/status checks PASS; three isolated groups run only during implementation; bugs remain unfixed'),
        ('limits', 'No runtime/SQL/DB/browser/version/deployment change; after gate execute through local package/handoff without per-task approvals'),
    ]
    for path in paths:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        start = next(i+1 for i, line in enumerate(lines) if line.startswith('## Technical plan approved;') or line.startswith('## Support workflow Tasks gate') or line.startswith('- System Support cleanup and shared calendar'))
        for suffix, label in facts:
            host['nodes'].append({'id': 'support_tasks_20261108_' + path.stem.replace('-', '_') + '_' + suffix,
                'label': label, 'file_type': 'document', 'source_file': str(path), 'source_location': f'L{start}-L{len(lines)}'})
        if path == paths[0]:
            host['nodes'].append({'id': 'support_tasks_20261108_review_findings', 'label': 'F01-F10 remain unfixed source-review findings; previous three mock-SQL groups reproduced defects',
                'file_type': 'document', 'source_file': str(path), 'source_location': f'L{lines.index("## Findings from current source")+1}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session semantic extraction of changed task/checkpoint/index; unchanged source facts reused only after SHA256 baseline verification.',
        'extracted_sources': list(originals)}
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        print('Graphify ' + action + ' starting.', flush=True)
        with (work / ('tasks-graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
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
(work / 'tasks-continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
