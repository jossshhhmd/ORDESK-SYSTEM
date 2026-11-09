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
work = Path(__file__).parent
backup = root / '_codex_backups/Docs_Support_Integrated_Plan_20261109'
backup.mkdir(parents=True, exist_ok=True)
originals = {}

def save(path, text):
    if path not in originals:
        originals[path] = path.read_bytes()
        target = backup / ('vault' if vault in path.parents else 'project') / path.relative_to(vault if vault in path.parents else root)
        if target.exists():
            raise RuntimeError('Backup already exists; inspect before rerun: ' + str(target))
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
    nl = '\r\n' if b'\r\n' in originals[path] else '\n'
    path.write_bytes(text.replace('\r\n', '\n').replace('\n', nl).encode('utf-8'))

def replace(path, old, new):
    text = path.read_text(encoding='utf-8-sig')
    if old not in text:
        raise RuntimeError('Expected text missing in ' + str(path))
    save(path, text.replace(old, new, 1))

for name in ['calendar', 'progress', 'intake']:
    p = root / ('SPEC-support-' + name + '.md')
    text = p.read_text(encoding='utf-8-sig')
    lines = text.splitlines(keepends=True)
    status = next(line for line in lines if line.startswith('Status: DRAFT'))
    text = text.replace(status, 'Status: APPROVED by John on 9 November 2026 ("approve ko na bro")  \n', 1)
    text += '\n## Approval recorded - 9 November 2026\nJohn approved this spec jointly with the calendar/progress/intake requirements. Canonical combined technical Plan: tasks/support-calendar/plan.md (DRAFT, awaiting Plan approval). Earlier draft-review wording is historical; owner-only editing and safe shared access are approved product rules. No runtime edits/SQL execution authorized yet; final combined Tasks/GO PATCH follow Plan approval.\n'
    save(p, text)

route = '\n## Current integrated delivery gate - 9 November 2026\nJohn approved SPEC-support-calendar.md, SPEC-support-progress.md and SPEC-support-intake.md. Workflow approvals and T01-T11 remain intact. tasks/support-calendar/plan.md is the canonical combined technical Plan, awaiting approval; then final combined tasks/support-calendar/todo.md and Tasks/GO PATCH. Historical draft/spec-review and workflow-only execution instructions above do not override this gate. No runtime implementation started.\n'
for rel in ['CAPABILITY-MAP-system-support.md', 'SPEC-support-workflow.md', 'tasks/support-workflow/plan.md', 'tasks/support-workflow/todo.md']:
    p = root / rel
    save(p, p.read_text(encoding='utf-8-sig') + route)

summary = '''
## Integrated Support Plan - 9 November 2026, Codex
John approved the three calendar/progress/intake specs (approve ko na bro); workflow spec/plan approvals retained. Canonical tasks/support-calendar/plan.md drafted, awaiting integrated Plan approval. Final combined Tasks/GO PATCH still pending; workflow T01-T11 remain unchecked and must not ship alone.
Exact proposal: five existing PHP edits + support_calendar.php/helpers/support_calendar.php + scoped CSS/JS + three manual SQL files (12 runtime/SQL files before README/MANIFEST). Four new calendar tables (config/entries/links/history), three preference fields plus earlier approved workflow four fields/one index. One current allocation per ticket; explicit verified owner setup, serialized owner overlap checks, safe public projection, immutable private history/public correction events, separate release evidence. No guessed owner ID/new dependencies or permission-membership changes.
Three isolated verification groups planned; this turn docs/status/footprint/newline checks only. No runtime/SQL/DB/browser/HTTP edits/tests, application version/package/deploy/commit. Existing V2.804 local-package/live-upload uncertainty and last V2.803 explicit live acceptance remain unchanged. Backup: _codex_backups/Docs_Support_Integrated_Plan_20261109/. Next approve integrated Plan including new schema/footprint, then final combined Tasks. Exact-note Graphify results: .work/support_calendar_20261109/continuity-result.json.
'''
note = vault / 'plans/system-support-calendar-spec.md'
save(note, note.read_text(encoding='utf-8-sig') + summary)
checkpoint = vault / 'NEXT.md'
save(checkpoint, checkpoint.read_text(encoding='utf-8-sig') + summary)
index = vault / '00_INDEX.md'
old_line = next(line for line in index.read_text(encoding='utf-8-sig').splitlines() if line.startswith('- System Support full calendar + fixes delivery'))
replace(index, old_line, '- System Support combined delivery (9 Nov 2026, all four specs approved; integrated Plan pending): [[plans/system-support-calendar-spec]]; tasks/support-calendar/plan.md. Workflow approvals/T01-T11 retained; final combined Tasks/GO PATCH pending; no runtime patch.')

plan = (root / 'tasks/support-calendar/plan.md').read_text(encoding='utf-8')
required = ['system_support_calendar_config', 'system_support_calendar_entries', 'system_support_calendar_links', 'system_support_calendar_history', 'preferred_start_date', 'preferred_end_date', 'preferred_date_note', 'F01-F10', 'CAL05', 'PRO05', 'INT05', 'twelve files', 'awaiting integrated Plan approval']
for phrase in required:
    if phrase not in plan:
        raise RuntimeError('Missing Plan contract: ' + phrase)
for name in ['calendar', 'progress', 'intake']:
    if 'Status: APPROVED by John on 9 November 2026' not in (root / ('SPEC-support-' + name + '.md')).read_text(encoding='utf-8'):
        raise RuntimeError('Approval not recorded: ' + name)
todo = (root / 'tasks/support-workflow/todo.md').read_text(encoding='utf-8')
if '- [x]' in todo.lower() or (root / 'tasks/support-calendar/todo.md').exists():
    raise RuntimeError('Unexpected task completion or premature final Tasks')
result = {'docs_saved': True, 'docs_checks': 'pass', 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
print('Saved approved specs and integrated draft Plan; docs checks PASS.', flush=True)
try:
    manifest = json.loads((setup / 'manifest.json').read_text(encoding='utf-8-sig'))
    project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
    host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
    host = json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults = {v['id']: Path(v['root']) for v in manifest['vaults']}
    sources = {vaults[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']}
    changed = {note, checkpoint, index}
    if not changed.issubset(sources):
        raise RuntimeError('Exact continuity notes not registered in noteScopes')
    for source in sources:
        if hashlib.sha256(originals.get(source, source.read_bytes())).hexdigest() != host['source_hashes'].get(str(source)):
            raise RuntimeError('Unrelated/prior semantic source drift: ' + str(source))
    shutil.copy2(host_path, backup / 'graphify-host-extraction.json')
    # Retire only obsolete summary facts; preserve unrelated and historical source nodes.
    host['nodes'] = [n for n in host['nodes'] if not n['id'].startswith('support_full_scope_20261108_')]
    facts = [
        ('approval', 'All four Support specs approved; workflow Plan retained; integrated Plan awaits approval, final combined Tasks and GO PATCH pending'),
        ('storage', 'Integrated proposal: four calendar tables, three request preference columns plus approved workflow delta; no runtime SQL executed'),
        ('security', 'One verified effective calendar owner; shared allowlisted published summaries; private tickets restricted; one allocation per ticket'),
        ('delivery', 'One combined workflow calendar progress intake patch proposed: twelve runtime/SQL files, no dependency; three isolated check groups planned'),
        ('limits', 'Docs-only approval/Plan/status checks pass; runtime and live untouched, V2.804 upload acceptance unknown; next integrated Plan approval'),
    ]
    for path in changed:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        start = next(i + 1 for i, line in enumerate(lines) if line.startswith('## Integrated Support Plan -') or line.startswith('- System Support combined delivery'))
        for suffix, label in facts:
            host['nodes'].append({'id': 'support_integrated_20261109_' + path.stem.replace('-', '_') + '_' + suffix, 'label': label,
                'file_type': 'document', 'source_file': str(path), 'source_location': f'L{start}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    ids = {n['id'] for n in host['nodes']}
    host['edges'] = [e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session extraction of approved combined specs and integrated technical proposal from exact changed notes; prior facts retained only after baseline hash match.',
        'extracted_sources': [str(p) for p in changed]}
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        print('Graphify ' + action + ' starting.', flush=True)
        with (work / ('graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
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
(work / 'continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
