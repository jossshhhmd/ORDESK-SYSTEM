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
backup = root / '_codex_backups/Docs_Support_Calendar_Scope_20261108'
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
old = 'John approved the support-workflow spec and technical plan on 8 November 2026. Checklist tasks/support-workflow/todo.md is drafted (T01-T11 unchecked), awaiting Tasks approval/GO PATCH. No runtime implementation started.'
new = 'John approved the support-workflow spec/plan, then explicitly clarified that calendar + progress + preferred-date requests + needed fixes must be delivered together. The workflow-only task list is retained (T01-T11 unchecked), not a standalone GO PATCH target. New calendar/progress/intake specs await joint review before integrated Plan/final Tasks. No runtime implementation started.'
assert old in task
task = task.replace(old, new)
old_next = 'Review/approve tasks/support-workflow/todo.md / GO PATCH next, then execute T01-T11 through verification/package/handoff without per-task approval prompts.'
assert old_next in task
task = task.replace(old_next, 'Review the added SPEC-support-calendar.md, SPEC-support-progress.md and SPEC-support-intake.md together, then integrate the approved cleanup into one technical Plan/final Tasks and full delivery.')
task += '''
## Full calendar delivery clarification - 8 November 2026, Codex
John asked whether the calendar was included and explicitly requested it together with all needed bug fixes. The previous checklist covered only workflow cleanup; this is now corrected in delivery routing. One combined patch/package must include all four stable module ids: support-workflow, support-calendar, support-progress, support-intake. Earlier workflow spec/plan approvals remain valid; do not ask to reapprove them or ship cleanup alone. The unchecked workflow checklist is retained for integration, not discarded.
New draft specs: SPEC-support-calendar.md (CAL01-CAL05), SPEC-support-progress.md (PRO01-PRO05), SPEC-support-intake.md (INT01-INT05). Root capability map indexes them. Joint expanded-spec review is current gate; no new capability map approval, integrated technical Plan, final combined Tasks or runtime implementation yet.
Draft product defaults surfaced: one explicitly designated existing primary owner (John), no guessed account ID or automatic MIS edit delegation; all authenticated users view published safe entries and may submit own requests. Owner-only whole-day focus/work allocations, Month/Week/Today + mobile day/list, explicit preview/publication/cancellation/history/version and overlap override. Draft/private details stay restricted and Audit Calendar unchanged.
Progress projects linked ticket states and counts mixed focus-week work; standalone work has explicit owner stages. No invented percentage, date-based completion or independent linked-ticket lifecycle. Deliberate public updates/blockers/next step; local prepared/owner-reported uploaded/live accepted remain distinct explicit evidence. Intake extends the same support form with optional tentative preferred dates; actual confirmation/reschedule is owner-only, with consistent link/history/notification records and no duplicate booking queue.
Needed fixes stay F01-F10 plus small approved equivalents found by the mandatory sweep; unrelated permission/schema/payments/deletes/large findings are listed for explicit scope review. No claim that every unknown system bug has been discovered. Existing four-column workflow SQL approval does not cover additional calendar storage; integrated Plan must expose exact additive calendar/preferences footprint for review.
Docs checks PASS: three draft specs/six required areas/15 criteria, combined routing and T01-T11 retained; runtime diff empty. No runtime/SQL/DB/browser/HTTP change, new app version/package/deploy/commit. App/live evidence unchanged; old workflow-only Tasks gate is superseded by this combined-delivery clarification. Next joint expanded-spec review, integrated Plan, final Tasks/GO PATCH, then main completes authorized implementation/checks/package/handoff without per-slice prompts. Graphify exact-note result: .work/system_support_review_20261108/calendar-scope-continuity-result.json.
'''
write(paths[0], task)
write(paths[1], paths[1].read_text(encoding='utf-8-sig') + '''
## Combined calendar + fixes delivery - 8 November 2026, Codex
John explicitly wants the calendar/progress/preferred-date requests and needed support fixes together. Earlier workflow-only Tasks gate is superseded; workflow spec/plan approvals and unchecked T01-T11 retained for integration. New draft SPEC-support-calendar.md, SPEC-support-progress.md and SPEC-support-intake.md await joint review; then one integrated Plan/final Tasks/full patch. Owner-only editor/default, all-user safe calendar/request access, Month/Week/mobile, truthful progress and private ticket boundaries specified. No runtime/SQL/DB/browser change, package/version/deploy/commit. Docs checks PASS/runtime diff empty. See [[plans/system-support-calendar-spec]]. Current app/live uncertainty unchanged. Exact-note Graphify result: .work/system_support_review_20261108/calendar-scope-continuity-result.json.
''')
index = paths[2].read_text(encoding='utf-8-sig')
old_index = '- System Support cleanup and shared calendar (8 Nov 2026, spec/plan approved; Tasks/GO PATCH pending): [[plans/system-support-calendar-spec]]; tasks/support-workflow/todo.md + plan.md, SPEC-support-workflow.md, CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. T01-T11 unchecked; no runtime patch.'
new_index = '- System Support full calendar + fixes delivery (8 Nov 2026, workflow approvals retained; calendar/progress/intake specs pending): [[plans/system-support-calendar-spec]]; SPEC-support-calendar.md, SPEC-support-progress.md, SPEC-support-intake.md + capability map. Cleanup T01-T11 retained for integrated Plan/Tasks; no runtime patch.'
assert old_index in index
write(paths[2], index.replace(old_index, new_index))
result = {'docs_saved': True, 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
print('Saved combined calendar/fixes scope and expanded specs; no runtime implementation.', flush=True)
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
    host['nodes'] = [n for n in host['nodes'] if not (n.get('source_file') in changed and n['id'].startswith('support_tasks_20261108_'))]
    ids = {n['id'] for n in host['nodes']}
    host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
    facts = [
        ('scope', 'John requires one full delivery: calendar + progress + preferred-date intake + F01-F10; workflow-only task gate superseded'),
        ('approval', 'Workflow spec/plan approvals and unchecked T01-T11 retained; three added module specs await joint review then integrated Plan/Tasks'),
        ('calendar', 'Draft sole designated owner edits whole-day Month/Week focus/work schedule; all authenticated users view safe published summaries and request support'),
        ('progress', 'Draft public progress projects linked lifecycle/mixed counts; release evidence explicit; preferred dates stay tentative; private tickets restricted'),
        ('limits', 'Docs-only checks pass; no runtime/SQL/DB/browser/package/version/deploy change; additional schema needs integrated Plan review'),
    ]
    for path in paths:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        start = next(i+1 for i, line in enumerate(lines) if line.startswith('## Full calendar delivery clarification') or line.startswith('## Combined calendar + fixes delivery') or line.startswith('- System Support full calendar + fixes delivery'))
        for suffix, label in facts:
            host['nodes'].append({'id': 'support_full_scope_20261108_' + path.stem.replace('-', '_') + '_' + suffix,
                'label': label, 'file_type': 'document', 'source_file': str(path), 'source_location': f'L{start}-L{len(lines)}'})
        if path == paths[0]:
            host['nodes'].append({'id': 'support_full_scope_20261108_review_findings', 'label': 'F01-F10 remain unfixed review findings with prior isolated mock-SQL reproduction; no exhaustive unknown-bug claim',
                'file_type': 'document', 'source_file': str(path), 'source_location': f'L{lines.index("## Findings from current source")+1}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session extraction of full-delivery clarification and expanded-spec checkpoint; unchanged source facts reused only on matching baseline SHA256.',
        'extracted_sources': list(originals)}
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        print('Graphify ' + action + ' starting.', flush=True)
        with (work / ('calendar-scope-graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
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
(work / 'calendar-scope-continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
