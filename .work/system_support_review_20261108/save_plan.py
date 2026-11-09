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
backup = root / '_codex_backups/Docs_Support_Workflow_Plan_20261108'
backup.mkdir(parents=True, exist_ok=True)
paths = [vault / 'plans/system-support-calendar-spec.md', vault / 'NEXT.md', vault / '00_INDEX.md']
originals = {str(p): p.read_bytes() for p in paths}
for path in paths:
    assert not (backup / path.name).exists(), 'Already saved; inspect before repeating'
    shutil.copy2(path, backup / path.name)

def write(path, text):
    newline = '\r\n' if b'\r\n' in originals[str(path)] else '\n'
    path.write_bytes(text.replace('\r\n', '\n').replace('\n', newline).encode('utf-8'))

task = paths[0].read_text(encoding='utf-8-sig')
changes = {
    'SPEC-support-workflow.md is now drafted, awaiting specification approval. No technical plan/task list or implementation approved.': 'John approved SPEC-support-workflow.md on 8 November 2026. Technical plan tasks/support-workflow/plan.md is drafted and awaits approval; no Tasks or implementation approved.',
    'Review/approve SPEC-support-workflow.md next, then create the technical plan in a later turn.': 'Review/approve tasks/support-workflow/plan.md next, then create the discrete Tasks checklist in a later turn.',
    'Next gate: approve the workflow spec, then Plan -> approval -> Tasks -> approval -> implementation. Other modules follow in map order.': 'Spec approved subsequently; current gate is technical Plan approval, then Tasks -> approval/GO PATCH -> implementation. Other modules follow in map order.',
}
for old, new in changes.items():
    assert old in task, 'Task note changed; review before editing'
    task = task.replace(old, new)
task += '''
## Workflow spec approved; technical plan drafted - 8 November 2026, Codex
John approved the complete support-workflow spec (approve na jarvis). Root spec and map now record that approval. Canonical technical plan tasks/support-workflow/plan.md awaits plan approval; no todo.md created and no runtime patch/SQL execution authorized by this phase.
Exact runtime footprint proposed: system_support.php, helpers/system_support.php, system_support_file.php, helpers/live_notifications.php, sidebar.php; new manual migrations/system_support_workflow_create.sql and system_support_workflow_upgrade.sql. Future tasks/support-workflow/check.php is development-only. No new runtime assets/dependencies/tables or reporting redesign.
Explicit additive upgrade approval item: requests.workflow_version; history.submission_token and payload_hash plus unique uq_ss_history_submission; ratings.rating_mode. Four columns/one index; no historical value rewrites. Rating mode distinguishes legacy answers from satisfaction-only data and prevents compatibility defaults being reported as a new Yes answer.
Design: one transaction owner, row lock + expected version, existing-history receipts and payload/upload hashes, daily sequence allocation within outer transaction, token-scoped file compensation/recovery, no false success on an uncertain commit, current-state guards and one operator panel. Normal reads do no schema DDL. Support-only stable notification keys recognize former per-status read aliases without resetting reads or changing other modules. Paginated requests/feedback and one pending-work definition; existing ADMIN/MIS membership/effective identity/private access preserved.
Verification contract: three isolated groups (lifecycle/access/conflicts; save/recovery/conversion; lists/notifications/UI source), all SC01-SC11 mapped. Plan structure/state/scope checks PASS; runtime diff empty. No DB/browser/HTTP tests in planning. Abrupt filesystem/DB interruption can require later token-scoped retry/manual recovery; do not claim atomic cross-resource crash guarantees. Hosting prerequisites/live performance/read compatibility remain unverified.
Next approve plan including exact additive SQL/compatibility/file footprint, then write Tasks and seek Tasks/GO PATCH approval. Approved later implementation runs main-only through checks/package/handoff without slice-by-slice permission prompts. App version/live evidence unchanged (V2.804 local packaged; owner-reported recovery SQL import; V2.804 upload/acceptance unknown; V2.803 last explicit working-live acceptance). Graphify result: .work/system_support_review_20261108/plan-continuity-result.json.
'''
write(paths[0], task)
write(paths[1], paths[1].read_text(encoding='utf-8-sig') + '''
## Support workflow technical plan - 8 November 2026, Codex
John approved SPEC-support-workflow.md. Canonical tasks/support-workflow/plan.md drafted, awaiting plan approval; no Tasks/runtime implementation. Proposes five PHP edits, two manual SQL files, four additive columns/one unique index; no new tables/dependencies. Transactions/version/history receipts, token-scoped recovery, rating mode, notification legacy-read aliases and paginated active work mapped to SC01-SC11/three check groups. See [[plans/system-support-calendar-spec]]. Docs-only checks PASS/runtime diff empty; no DB/browser/live edits, new version/package/deployment. Next approve Plan then Tasks/GO PATCH gate. App/live uncertainties retained. Scoped Graphify status from .work/system_support_review_20261108/plan-continuity-result.json.
''')
index = paths[2].read_text(encoding='utf-8-sig')
old = '- System Support cleanup and shared calendar (8 Nov 2026, map approved; workflow spec pending): [[plans/system-support-calendar-spec]]; root SPEC-support-workflow.md, CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. Same-ticket Reopen selected by John; no runtime patch.'
new = '- System Support cleanup and shared calendar (8 Nov 2026, spec approved; technical plan pending): [[plans/system-support-calendar-spec]]; tasks/support-workflow/plan.md, SPEC-support-workflow.md, CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. Same-ticket Reopen approved; no runtime patch.'
assert old in index
write(paths[2], index.replace(old, new))
result = {'docs_saved': True, 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
print('Saved spec approval and technical-plan checkpoint/index; no runtime/Tasks changes.', flush=True)
try:
    manifest = json.loads((setup / 'manifest.json').read_text(encoding='utf-8-sig'))
    project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
    host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
    host = json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults = {v['id']: Path(v['root']) for v in manifest['vaults']}
    sources = {vaults[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']}
    for source in sources:
        data = originals.get(str(source), source.read_bytes())
        assert hashlib.sha256(data).hexdigest() == host['source_hashes'].get(str(source)), 'Other/prior source drift; extraction pending'
    shutil.copy2(host_path, backup / 'graphify-host-extraction.json')
    changed = set(originals)
    host['nodes'] = [n for n in host['nodes'] if not (n.get('source_file') in changed and n['id'].startswith('support_spec_20261108_'))]
    ids = {n['id'] for n in host['nodes']}
    host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
    facts = [
        ('approval', 'John approved support-workflow spec; canonical technical plan pending approval; no Tasks/runtime implementation'),
        ('schema', 'Plan proposes four additive columns and one unique history-token index; no new tables or historical value rewrite'),
        ('behavior', 'Plan covers transactions/version/receipts, token recovery, rating mode, support-only legacy read aliases and pagination; three check groups'),
        ('limits', 'Docs only; no DB/browser/runtime/version/deployment change; next Plan approval then Tasks/GO PATCH'),
    ]
    for path in paths:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        start = next(i+1 for i, line in enumerate(lines) if line.startswith('## Workflow spec approved;') or line.startswith('## Support workflow technical plan') or line.startswith('- System Support cleanup and shared calendar'))
        for suffix, label in facts:
            host['nodes'].append({'id': 'support_plan_20261108_' + path.stem.replace('-', '_') + '_' + suffix,
                'label': label, 'file_type': 'document', 'source_file': str(path), 'source_location': f'L{start}-L{len(lines)}'})
        if path == paths[0]:
            host['nodes'].append({'id': 'support_plan_20261108_review_findings', 'label': 'F01-F10 remain unfixed source-review findings; prior three mock-SQL helper groups reproduced bugs',
                'file_type': 'document', 'source_file': str(path), 'source_location': f'L{lines.index("## Findings from current source")+1}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session semantic extraction of changed task/checkpoint/index and approval status; unchanged ranges/sources reused only after baseline SHA256 verification.',
        'extracted_sources': list(originals)}
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        print('Graphify ' + action + ' starting.', flush=True)
        with (work / ('plan-graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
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
(work / 'plan-continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
