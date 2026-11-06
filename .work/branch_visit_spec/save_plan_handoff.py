from pathlib import Path
import hashlib, json, shutil, sys

R = Path(r'C:\xampp\htdocs\monitoring_system')
V = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
S = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
tasks_phase = '--tasks' in sys.argv
W = R / ('.work/branch_visit_spec/tasks-handoff' if tasks_phase else '.work/branch_visit_spec/plan-handoff')
W.mkdir(parents=True, exist_ok=True)
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
spec = V / 'plans/audit-calendar-branch-visit-counts-spec.md'
plan = V / 'plans/audit-calendar-branch-visit-counts-plan.md'
summary = ('6 Nov 2026, Codex: John APPROVED the Records personal recorded-visit spec and requested a technical plan. '
           'He explicitly requests Frontend UI Engineering and all UI frameworks; use the existing Tailwind/daisyUI/Alpine panel stack, no new dependency inferred. '
           'PLAN FOR REVIEW: tasks/calendar-branch-visits/plan.md, mirrored at [[plans/audit-calendar-branch-visit-counts-plan]]. '
           'Records-only prepared source read plus pure date aggregation, personal effective identity, period totals/latest date/native disclosure; preserve team KPIs and current permissions. '
           'Proposed 3 hosting files: audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar_kpi_ui.css; authored tools/calendar-kpi-ui/input.css and scoped tests stay local. '
           'Current non-coordinator access is My Schedule only; no permission change authorized. Historical unlinked assignments/source failure must show Unavailable. '
           'No runtime/SQL/package/deploy; latest actual app remains V2.791 local/Desktop packaged, hosting hashes unverified. '
           'Source/static plan review only; browser/real DB/hosting not checked. Next: plan approval, then separate task-checklist approval before patch.')
mirrors = {spec: R / 'SPEC-calendar-branch-visit-counts.md', plan: R / 'tasks/calendar-branch-visits/plan.md'}
heading = 'Approved visit-count spec and plan review'
if tasks_phase:
    mirrors[V / 'plans/audit-calendar-branch-visit-counts-tasks.md'] = R / 'tasks/calendar-branch-visits/todo.md'
    heading = 'Approved visit-count plan and task checklist review'
    summary = ('6 Nov 2026, Codex: John APPROVED the technical plan; spec remains approved. '
               'Task checklist FOR REVIEW at tasks/calendar-branch-visits/todo.md, mirrored at [[plans/audit-calendar-branch-visit-counts-tasks]]. '
               'Three ordered tasks: personal prepared source read/date aggregation; Records card UI with Frontend UI Engineering and existing Tailwind/daisyUI/Alpine; review/checks/scoped package and handoff. '
               'Exactly three scenario groups. Expected hosting files audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar_kpi_ui.css; authored styles/tests remain local. '
               'No runtime edits, SQL, new dependencies, permission changes, package or deploy. Latest actual app remains V2.791 local/Desktop packaged; hosting hashes unverified. '
               'Current non-coordinator Records access unchanged; schedule-based counts are not attendance and ambiguous linkage yields Unavailable. '
               'Checks: source-based checklist review only; no browser/real DB/hosting testing. Next: checklist approval authorizes scoped implementation.')
changed = list(mirrors) + [V / 'NEXT.md', V / '00_INDEX.md']
for p in changed:
    if p.exists():
        dst = W / p.relative_to(V)
        dst.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(p, dst)
for target, source in mirrors.items():
    target.write_bytes(source.read_bytes())
for p in changed[len(mirrors):]:
    with p.open('a', encoding='utf-8', newline='') as f:
        f.write('\r\n## ' + heading + ' — 6 November 2026 (Codex)\r\n\r\n' + summary + '\r\n')
mp = S / 'manifest.json'
m = json.loads(mp.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
shutil.copy2(mp, W / 'manifest-before.json')
for p in changed:
    rel = p.relative_to(V).as_posix()
    if rel not in scope['paths']:
        scope['paths'].append(rel)
mp.write_text(json.dumps(m, indent=2) + '\n', encoding='utf-8')
hp = Path(project['graphRoot']) / 'semantic/host-extraction.json'
h = json.loads(hp.read_text(encoding='utf-8-sig'))
shutil.copy2(hp, W / 'host-extraction-before.json')
for p in changed:
    name = str(p)
    lines = p.read_text(encoding='utf-8-sig').splitlines()
    base = ('visit_tasks_' if tasks_phase else 'visit_plan_') + hashlib.sha256(name.encode()).hexdigest()[:12]
    if p in mirrors:
        ids = {n['id'] for n in h['nodes'] if n.get('source_file') == name}
        h['nodes'] = [n for n in h['nodes'] if n['id'] not in ids]
        h['edges'] = [e for e in h['edges'] if e.get('source_file') != name and e['source'] not in ids and e['target'] not in ids]
        starts = [0] + [i for i,l in enumerate(lines) if l.startswith('## ')]
        spans = [(a, starts[i+1] if i+1 < len(starts) else len(lines)) for i,a in enumerate(starts)]
    else:
        spans = [(len(lines)-3, len(lines))]
    doc = base + '_doc'
    h['nodes'].append(dict(id=doc, label=p.stem, file_type='document', source_file=name, source_location=f'L1-L{len(lines)}', contributor='Codex'))
    for i,(a,b) in enumerate(spans):
        # Current-session reviewed section extraction, complete source coverage and exact locations.
        content = ' '.join(l.strip() for l in lines[a:b] if l.strip())
        nid = base + '_' + str(i)
        loc = f'L{a+1}-L{b}'
        h['nodes'].append(dict(id=nid, label=content, file_type='concept', source_file=name, source_location=loc, contributor='Codex'))
        h['edges'].append(dict(source=doc, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=name, source_location=loc))
    h['source_hashes'][name] = sha(p)
    h['coverage'][name] = len(lines)
h['session_extraction'] = dict(assistant='Codex', task=heading, changed_sources=[str(p) for p in changed], unreviewed_drift=[f for f,v in h['source_hashes'].items() if not Path(f).exists() or sha(Path(f)) != v])
hp.write_text(json.dumps(h, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
for target, source in mirrors.items():
    assert target.read_bytes() == source.read_bytes()
print('Saved approved phase, review artifact, checkpoints and selected-note semantic extraction; no runtime patch.')
