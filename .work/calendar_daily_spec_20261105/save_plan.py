"""Persist the approved planning location and proposed technical plan; docs only."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

root = Path(__file__).resolve().parents[2]
work = Path(__file__).resolve().parent
vault = Path('C:/Users/John Joshua/Desktop/ORDESK-Vault')
setup = Path('C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup')
manifest_path = setup / 'manifest.json'
spec = root / 'SPEC-calendar-daily-activities.md'
shared_spec = vault / 'plans/audit-calendar-daily-activities-spec.md'
plan = root / 'tasks/calendar-daily-activities/plan.md'
todo = root / 'tasks/calendar-daily-activities/todo.md'
shared_plan = vault / 'plans/audit-calendar-daily-activities-plan.md'
shared_todo = vault / 'plans/audit-calendar-daily-activities-tasks.md'
next_file = vault / 'NEXT.md'
index = vault / '00_INDEX.md'
manifest = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
backup = work / 'plan_documentation_backup'
backup.mkdir(exist_ok=True)
legacy = root / 'tasks/plan.md'
digest = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
legacy_hash = digest(legacy)
for path in [spec, shared_spec, shared_plan, shared_todo, next_file, index, manifest_path, host_path]:
    if path.exists() and not (backup / path.name).exists():
        shutil.copy2(path, backup / path.name)

def replace(path, old, new):
    raw = path.read_bytes()
    if new.encode() in raw:
        return
    assert raw.count(old.encode()) == 1, (str(path), old)
    path.write_bytes(raw.replace(old.encode(), new.encode(), 1))

assert spec.read_bytes() == shared_spec.read_bytes()
for path in [spec, shared_spec]:
    replace(path, 'Phase: SPEC approved; technical planning requested. Application changes, schema/data execution and recovery remain unapproved.',
            'Phase: SPEC and separate plan location approved. Technical plan/tasks drafted for review; application changes and schema/data/recovery execution remain unapproved.')
    replace(path, '- Ask first: approve this spec before PLAN; separately approve implementation, any additive schema, identity mapping and recovery execution. Confirm a safe plan location if tasks/plan.md is still active for different work.',
            '- Ask first: review/approve the technical plan, implementation and additive schema/rollback design; confirm identity mappings and deliberate recovery/undo execution. Spec and separate tasks/calendar-daily-activities/ location are already approved.')
    replace(path, 'John has confirmed activity coverage and approved this spec. Technical planning is requested; saving it is pending his choice of location because tasks/plan.md belongs to different Dashboard work. Codex recommends tasks/calendar-daily-activities/plan.md and todo.md. Technical storage/schema and safe recovery/rollback design are pending PLAN; hosting baseline and actual committed import remain unverified. No patch number or release ZIP for this documentation-only task.',
            'John confirmed activity coverage, approved this spec and authorized the separate tasks/calendar-daily-activities/plan.md and todo.md location. Technical plan/tasks are saved for review: two additive daily tables, separate preview/commit path, reviewed identity mapping, coordinator/own-staff display and scoped rollback proposal. Plan/implementation/schema approval is pending; no application/schema/data execution, package or deployment. Existing tasks/plan.md is retained. Hosting baseline and actual committed import remain unverified; latest application patch remains V2.776.')

for source, target in [(plan, shared_plan), (todo, shared_todo)]:
    if target.exists() and target.read_bytes() != source.read_bytes():
        raise RuntimeError('Existing different plan/task note: ' + str(target))
    target.write_bytes(source.read_bytes())

old = next(line for line in next_file.read_text(encoding='utf-8-sig').splitlines() if line.startswith('- **5 Nov 2026 (Codex), daily Calendar activities'))
new = '- **5 Nov 2026 (Codex), daily Calendar activities - SPEC APPROVED, PLAN/TASKS FOR REVIEW:** John approved the all-nonblank daily-activity spec and separate tasks/calendar-daily-activities/ location. Plan: [[plans/audit-calendar-daily-activities-plan]]; checklist: [[plans/audit-calendar-daily-activities-tasks]]; spec: [[plans/audit-calendar-daily-activities-spec]] (repo SPEC-calendar-daily-activities.md). Proposed 5 tasks cover dedicated XLSX preview, two additive daily tables, safe daily-only commit/replay/conflict/scoped undo, coordinator Calendar and identity-scoped staff display, then 3 focused checks/package. Exact files and SQL/rollback approval boundaries are in the plan. Existing tasks/plan.md retained. Evidence reused: exact workbook/native parser 729 branch rows, all 56 November rows undated; DAILY SCHEDULE is ignored by inventory import. Diagnostic PHP lint previously PASS; current source/caller and planning-doc checks only. No app/schema/data changes, runtime tests, browser, DB queries/migration, recovery, package, dependencies or deployment this turn. Latest actual app patch remains V2.776 (Claude, recorded local/not live); live batch/hosting unverified. Pending: John reviews plan/tasks including schema and scoped daily rollback, then authorizes implementation; owner retains live SQL/import/undo control. TC KPI/chip-removal spec remains separate/unapproved.'
replace(next_file, old, new)
raw = index.read_bytes()
entry = '- 2026-11-05 (Codex, plan): Spec and separate plan location approved. [[plans/audit-calendar-daily-activities-plan]] and [[plans/audit-calendar-daily-activities-tasks]] saved for technical review; two-table additive schema and daily-only recovery/rollback are proposals, not executed. Existing Dashboard plan retained; no new application patch.'
if entry.encode() not in raw:
    nl = b'\r\n' if b'\r\n' in raw else b'\n'
    anchor = b'## Changelog ng INDEX' + nl
    assert raw.count(anchor) == 1
    index.write_bytes(raw.replace(anchor, anchor + entry.encode() + nl, 1))

raw = manifest_path.read_bytes()
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
anchor = b'"plans/audit-calendar-daily-activities-spec.md"'
for rel in ['plans/audit-calendar-daily-activities-plan.md', 'plans/audit-calendar-daily-activities-tasks.md']:
    if rel not in scope['paths']:
        assert raw.count(anchor) == 1
        raw = raw.replace(anchor, anchor + b', ' + json.dumps(rel).encode(), 1)
        scope['paths'].append(rel)
manifest_path.write_bytes(raw)
manifest = json.loads(raw.decode('utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
roots = {v['id']: Path(v['root']) for v in manifest['vaults']}
notes = sorted({roots[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']})
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
hashes = {str(p): digest(p) for p in notes}
changed = {p for p in notes if hashes[str(p)] != host.get('source_hashes', {}).get(str(p))}
assert changed <= {shared_spec, shared_plan, shared_todo, next_file}, changed
changed_names = {str(p) for p in changed}
removed = {n['id'] for n in host['nodes'] if n.get('source_file') in changed_names}
host['nodes'] = [n for n in host['nodes'] if n['id'] not in removed]
host['edges'] = [e for e in host['edges'] if e['source'] not in removed and e['target'] not in removed]

# Human-authored semantic facts, extracted from the complete changed notes this turn.
facts = {
    shared_spec: [
        ('Status:', 'John approved all nonblank daily activity and separate planning location; implementation remains unapproved'),
        ('## Objective', 'All daily staff text is visible on real dates and separate from inventory counts'),
        ('## Evidence and diagnosis', 'Exact workbook/native parser diagnosis: DAILY SCHEDULE ignored and November inventory rows undated'),
        ('## Confirmed requirements', 'Original labels/text retained; actual month blocks and verified Directory identities, no guessed mappings'),
        ('## Calendar behavior', 'Coordinator and own-staff display preserve inventory metrics and existing authorization'),
        ('## Import, persistence', 'Separate durable daily preview/recovery must protect inventories and linked history'),
        ('## Commands and verification', 'Three focused future scenarios; current diagnostic/source evidence does not verify hosting'),
        ('## Boundaries and risks', 'Review technical plan/schema/rollback before implementation or live execution'),
    ],
    shared_plan: [
        ('Author:', 'Codex technical plan is drafted for review; spec and separate location approved'),
        ('## Proposed backend', 'Separate daily-only native XLSX preview with confirmed or explicitly unresolved staff mappings'),
        ('## Proposed additive storage', 'Proposed two new InnoDB tables for daily batches and staff-date activities; existing tables unchanged'),
        ('## Commit, conflicts', 'Proposed append-only commit skips identical rows and blocks conflicts; explicit scoped undo uses inserted-row receipts'),
        ('## Proposed frontend', 'Daily source identities are displayed separately and cannot invoke inventory actions; own staff scope uses server identity'),
        ('## Dependency order', 'Five ordered implementation slices with backend and UI checkpoints; main agent execution'),
        ('## Verification:', 'Three focused workbook/persistence/Calendar scenarios; no browser or production checks'),
        ('## Exact anticipated', 'Seven required runtime/migration paths plus conditional Calendar CSS; existing importer/personnel/API reused'),
        ('## Release, risks', 'Schema and rollback design await approval; backup-first package and owner-controlled live SQL/import/undo'),
        ('## Planning-task completion', 'Only docs/source inspection completed; no runtime patch, tests, package or deployment'),
    ],
    shared_todo: [
        ('## Task 1:', 'Pending Task 1: native daily parser and preview with additive storage readiness'),
        ('## Task 2:', 'Pending Task 2: transactional daily-only commit, replay/conflict checks and narrowly scoped undo'),
        ('## Checkpoint after Tasks 1-2', 'Backend evidence and inventory/history preservation checkpoint'),
        ('## Task 3:', 'Pending Task 3: coordinator Calendar views, safe IDs, filters and inventory-only metrics'),
        ('## Task 4:', 'Pending Task 4: server-identity scoped own-staff activities including initial fallback and AJAX refresh'),
        ('## Checkpoint after Tasks 3-4', 'Coordinator/own-staff contract and handler/security sweep checkpoint'),
        ('## Task 5:', 'Pending Task 5: verify recorded checks and prepare a latest-task-only package'),
        ('## Final checkpoint', 'Final release evidence and owner-controlled installation/import remain required'),
    ],
    next_file: [
        ('- **5 Nov 2026', 'Daily-activity spec/location approved; technical plan and 5 tasks saved for review, no app or data change'),
        ('- **TC KPIs', 'TC KPIs and chip cleanup remain separate unapproved work'),
        ('- **V2.776', 'Latest actual application patch remains V2.776 by Claude, recorded local not live'),
        ('- **Last patch John', 'Last explicitly recorded complete patch upload remains V2.751; hosting baseline is unverified'),
        ('- **V2.773', 'Earlier dated patch evidence and local/live distinctions remain in the checkpoint'),
    ],
}
for path in sorted(changed):
    lines = path.read_text(encoding='utf-8-sig').splitlines()
    base = 'codex_plan_20261105_' + hashlib.sha256(str(path).encode()).hexdigest()[:14]
    host['nodes'].append(dict(id=base, label=path.stem, file_type='document', source_file=str(path), source_location=f'L1-L{len(lines)}', contributor='Codex'))
    for num, (marker, label) in enumerate(facts[path]):
        line = next(i + 1 for i, text in enumerate(lines) if text.startswith(marker))
        nid = base + '_' + str(num)
        host['nodes'].append(dict(id=nid, label=label, file_type='concept', source_file=str(path), source_location=f'L{line}'))
        host['edges'].append(dict(source=base, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, source_file=str(path), source_location=f'L{line}', weight=1))
host['source_hashes'] = hashes
host['coverage'] = {str(p): len(p.read_text(encoding='utf-8-sig').splitlines()) for p in notes}
host['session_extraction'] = {'author': 'Codex', 'date': '2026-11-05', 'changed_sources': sorted(changed_names), 'unchanged_sources': 'Retained only with matching source SHA256; changed notes read/authored fully this turn.'}
ids = {n['id'] for n in host['nodes']}
assert all(e['source'] in ids and e['target'] in ids for e in host['edges'])
assert spec.read_bytes() == shared_spec.read_bytes()
assert plan.read_bytes() == shared_plan.read_bytes()
assert todo.read_bytes() == shared_todo.read_bytes()
assert digest(legacy) == legacy_hash
assert todo.read_text().count('## Task ') == 5
assert '[x]' not in todo.read_text()
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
receipt = {'plan': str(plan), 'todo': str(todo), 'legacy_plan_unchanged_sha256': legacy_hash, 'shared_copies_match': True, 'task_count': 5, 'implementation': 'not authorized or started', 'changed_semantic_notes': sorted(changed_names), 'notes': len(notes)}
for action in ['refresh', 'export']:
    result = subprocess.run(['powershell.exe', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', str(setup / 'Graphify.ps1'), '-Project', 'ordesk', '-Action', action, '-Budget', '1000'], capture_output=True, text=True)
    (work / ('plan_graph_' + action + '.txt')).write_text(result.stdout + result.stderr, encoding='utf-8')
    print(action, result.returncode, flush=True)
    if result.returncode:
        receipt['graph_failure'] = action
        (work / 'plan_receipt.json').write_text(json.dumps(receipt, indent=2), encoding='utf-8')
        raise RuntimeError((result.stdout + result.stderr)[-1400:])
status = json.loads((Path(project['graphRoot']) / 'status.json').read_text(encoding='utf-8-sig'))
receipt['graph'] = {k: status[k]['state'] for k in ['code', 'semantic']}
receipt['refresh'] = status['refresh']
(work / 'plan_receipt.json').write_text(json.dumps(receipt, indent=2), encoding='utf-8')
print(json.dumps(receipt))
