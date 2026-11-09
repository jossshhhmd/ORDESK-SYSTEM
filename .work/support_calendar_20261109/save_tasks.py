from pathlib import Path
import datetime
import hashlib
import json
import re
import shutil
import subprocess
import sys

root = Path(__file__).resolve().parents[2]
vault = Path.home() / 'Desktop/ORDESK-Vault'
setup = Path.home() / 'Documents/Brain/00-Inbox/Graphify-Setup'
work = Path(__file__).parent
backup = root / '_codex_backups/Docs_Support_Combined_Tasks_20261109'
originals = {}

def save(path, text):
    if path not in originals:
        data = path.read_bytes()
        target = backup / ('vault' if vault in path.parents else 'project') / path.relative_to(vault if vault in path.parents else root)
        if target.exists():
            raise RuntimeError('Backup exists; inspect before retry: ' + str(target))
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
        originals[path] = data
    nl = '\r\n' if b'\r\n' in originals[path] else '\n'
    path.write_bytes(text.replace('\r\n', '\n').replace('\n', nl).encode('utf-8'))

plan_path = root / 'tasks/support-calendar/plan.md'
plan = plan_path.read_text(encoding='utf-8-sig')
old = 'Author/date: Codex, 9 November 2026. Status: DRAFT, awaiting integrated Plan approval.'
if plan.count(old) != 1:
    raise RuntimeError('Plan approval baseline changed')
plan = plan.replace(old, 'Author/date: Codex, 9 November 2026. Status: APPROVED by John on 9 November 2026 ("approve na din bro").', 1)
old_gate = 'Approve this integrated Plan including the four calendar tables, three preference columns, one-allocation-per-ticket rule, explicit manual owner setup, source/SQL footprint and verification/delivery boundaries. Then author the final combined Tasks for approval/GO PATCH.'
if old_gate not in plan:
    raise RuntimeError('Expected Plan gate missing')
plan = plan.replace(old_gate, 'John approved this integrated Plan including the four calendar tables, three preference columns, one-allocation-per-ticket rule, explicit manual owner setup, source/SQL footprint and verification/delivery boundaries. Final combined Tasks are drafted at tasks/support-calendar/todo.md, awaiting Tasks approval/GO PATCH.', 1)
save(plan_path, plan)

route = '\n## Integrated Plan approved; combined Tasks gate - 9 November 2026\nJohn approved tasks/support-calendar/plan.md (approve na din bro). All four specs and the integrated Plan are approved. Final combined tasks/support-calendar/todo.md contains T01-T16, all unchecked/NOT STARTED, awaiting Tasks approval/GO PATCH. Earlier Plan/spec-review gates are historical; workflow T01-T11 remain retained components, not a standalone delivery. No runtime/SQL/DB work has started.\n'
for rel in ['CAPABILITY-MAP-system-support.md', 'SPEC-support-workflow.md', 'SPEC-support-calendar.md', 'SPEC-support-progress.md', 'SPEC-support-intake.md', 'tasks/support-workflow/plan.md', 'tasks/support-workflow/todo.md']:
    path = root / rel
    save(path, path.read_text(encoding='utf-8-sig') + route)

summary = '''
## Integrated Support Plan approved; final Tasks - 9 November 2026, Codex
John approved tasks/support-calendar/plan.md (approve na din bro), including four calendar tables, three preference columns, the prior workflow delta and twelve-runtime/SQL-file footprint. All four specs and integrated Plan approved. Final tasks/support-calendar/todo.md drafted: T01-T16 all unchecked/NOT STARTED; Tasks approval/GO PATCH is the final local implementation gate. Main executes through checks/package/handoff after that gate, without per-task approval prompts.
Checklist covers baseline/backup/fixture safety; manual schema/readiness; durable commands/uploads/recovery; lifecycle/Reopen/rating/conversion/lists/notifications; owner-only draft/public calendar/overlap/links; safe progress/evidence; preferred/confirmed dates; scoped UI/navigation; three isolated verification groups; twelve runtime/SQL files plus README/MANIFEST; continuity/handoff. Original workflow T01-T11 are explicitly incorporated and retained; no workflow-only package. No new dependencies or owner-ID guess.
Docs approval/order/coverage/unchecked-status checks PASS; scoped runtime diff empty. No runtime/SQL/DB/browser/HTTP edits/tests, application version/package/deploy/commit. Existing V2.804 local package/live upload uncertainty and V2.803 last explicit live acceptance unchanged. No application/live migration or account setup performed. Next Tasks approval/GO PATCH. Backup: _codex_backups/Docs_Support_Combined_Tasks_20261109/. Graphify exact-note result: .work/support_calendar_20261109/tasks-continuity-result.json; earlier export timeout remains historical pending evidence until current result.
'''
note = vault / 'plans/system-support-calendar-spec.md'
checkpoint = vault / 'NEXT.md'
index = vault / '00_INDEX.md'
for path in [note, checkpoint]:
    save(path, path.read_text(encoding='utf-8-sig') + summary)
text = index.read_text(encoding='utf-8-sig')
old_index = next(line for line in text.splitlines() if line.startswith('- System Support combined delivery'))
save(index, text.replace(old_index, '- System Support combined delivery (9 Nov 2026, specs + integrated Plan approved; final Tasks/GO PATCH pending): [[plans/system-support-calendar-spec]]; tasks/support-calendar/plan.md + todo.md (T01-T16 unchecked). Workflow component T01-T11 retained; no runtime patch.', 1))

todo = (root / 'tasks/support-calendar/todo.md').read_text(encoding='utf-8')
expected = [f'T{i:02d}' for i in range(1, 17)]
if re.findall(r'^## (T\d+) - ', todo, re.M) != expected:
    raise RuntimeError('Combined task ordering mismatch')
if todo.count('- [ ]') != 48 or '- [x]' in todo.lower():
    raise RuntimeError('Unexpected acceptance/completion state')
for word in ['F01-F10', 'CAL01-CAL05', 'PRO01-PRO05', 'INT01-INT05', 'SC01-SC11', 'T01-T11', 'Tasks approval/GO PATCH']:
    if word not in todo:
        raise RuntimeError('Missing task coverage: ' + word)
for path, data in originals.items():
    if b'\r\n' in data and re.search(rb'(?<!\r)\n', path.read_bytes()):
        raise RuntimeError('Newline churn: ' + str(path))
result = {'docs_saved': True, 'docs_checks': 'pass', 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
print('Approved Plan recorded; T01-T16 drafted/unchecked; docs checks PASS.', flush=True)
try:
    manifest = json.loads((setup / 'manifest.json').read_text(encoding='utf-8-sig'))
    project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
    host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
    host = json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults = {v['id']: Path(v['root']) for v in manifest['vaults']}
    sources = {vaults[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']}
    changed = {note, checkpoint, index}
    if not changed.issubset(sources):
        raise RuntimeError('Exact continuity notes not registered')
    for path in sources:
        if hashlib.sha256(originals.get(path, path.read_bytes())).hexdigest() != host['source_hashes'].get(str(path)):
            raise RuntimeError('Prior/other semantic source drift: ' + str(path))
    shutil.copy2(host_path, backup / 'graphify-host-extraction.json')
    facts = [
        ('approval', 'John approved all four Support specs and integrated Plan on 9 November; final combined Tasks approval/GO PATCH pending'),
        ('tasks', 'Combined T01-T16 drafted, all unchecked and not started; workflow component T01-T11 preserved and incorporated, no workflow-only delivery'),
        ('scope', 'Approved combined local scope: workflow fixes/calendar/progress/intake, four calendar tables plus preference/workflow delta, twelve runtime/SQL files plus README/MANIFEST'),
        ('limits', 'Docs/status/coverage checks passed; runtime/DB/live untouched; three isolated check groups planned, no browser/device/deploy/commit'),
    ]
    for path in changed:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        start = next(i+1 for i, line in enumerate(lines) if line.startswith('## Integrated Support Plan approved; final Tasks') or line.startswith('- System Support combined delivery'))
        for suffix, label in facts:
            host['nodes'].append({'id': 'support_combined_tasks_20261109_' + path.stem.replace('-', '_') + '_' + suffix, 'label': label,
                'file_type': 'document', 'source_file': str(path), 'source_location': f'L{start}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    # Replace superseded current-gate facts, retain unrelated/historical source nodes.
    host['nodes'] = [n for n in host['nodes'] if not n['id'].startswith('support_integrated_20261109_')]
    ids = {n['id'] for n in host['nodes']}
    host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session extraction of Plan approval and final Tasks checkpoint; unchanged source facts reused only after matching baseline hashes.',
        'extracted_sources': [str(p) for p in changed]}
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        print('Graphify ' + action + ' starting.', flush=True)
        with (work / ('tasks-graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
            try:
                run = subprocess.run([sys.executable, str(setup / 'graphify_project.py'), action, 'ordesk', '--budget', '1000'], stdout=output, stderr=output, timeout=55)
                result[action] = 'pass' if run.returncode == 0 else 'failed'
            except subprocess.TimeoutExpired:
                result[action] = 'timeout_pending'
        print('Graphify ' + action + ': ' + result[action], flush=True)
        if result[action] != 'pass':
            break
except Exception as error:
    result['blocker'] = str(error)
(work / 'tasks-continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
