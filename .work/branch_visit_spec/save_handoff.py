from pathlib import Path
import hashlib, json, shutil

R = Path(r'C:\xampp\htdocs\monitoring_system')
V = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
S = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
W = R / '.work/branch_visit_spec'
W.mkdir(exist_ok=True)
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
note = V / 'plans/audit-calendar-branch-visit-counts-spec.md'
summary = ('6 Nov 2026, Codex — SPEC DRAFT ONLY: John requests easier repeat-visit identification in Records and delegates readable presentation. '
           'Recommendation: personal Recorded visits with explicit month/quarter/year, latest date and date disclosure; distinct inventory start dates, continuous multi-day inventory once. '
           'Current Visited uses elapsed inventory end date, not attendance. Personal scope/counting source are proposed, not approved. '
           'Canonical SPEC-calendar-branch-visit-counts.md; vault [[plans/audit-calendar-branch-visit-counts-spec]]. '
           'No runtime/SQL/package/deploy. Latest actual app remains V2.791 local/Desktop packaged; screenshot accepted by owner, exact hosting baseline unverified. '
           'Source inspection only; browser/DB/hosting not checked. Next: spec approval, then separate plan/tasks gates.')
changed = [note, V / 'NEXT.md', V / '00_INDEX.md']
for p in changed:
    if p.exists():
        dst = W / 'docs-before' / p.relative_to(V)
        dst.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(p, dst)
note.write_bytes((R / 'SPEC-calendar-branch-visit-counts.md').read_bytes())
for p in changed[1:]:
    with p.open('a', encoding='utf-8', newline='') as f:
        f.write('\r\n## Records branch visit count spec — 6 November 2026 (Codex)\r\n\r\n' + summary + '\r\n')
mfile = S / 'manifest.json'
m = json.loads(mfile.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
shutil.copy2(mfile, W / 'manifest-before.json')
for p in changed:
    rel = p.relative_to(V).as_posix()
    if rel not in scope['paths']:
        scope['paths'].append(rel)
mfile.write_text(json.dumps(m, indent=2) + '\n', encoding='utf-8')
hp = Path(project['graphRoot']) / 'semantic/host-extraction.json'
h = json.loads(hp.read_text(encoding='utf-8-sig'))
shutil.copy2(hp, W / 'host-extraction-before.json')
# New source-backed decisions are extracted here; unchanged prior sections retain their existing extraction.
facts = [
    ('Scope and approval', 'Draft only for the shared Records branch cards; readable presentation delegated to Codex. Personal scope and counting rules await spec approval. No plan/tasks/runtime patch approved.'),
    ('Readable presentation', 'Recommend a primary recorded-visit count for the card period, secondary month or quarter context, explicit years, last recorded date and inspectable visit dates. Historical periods must be explicit; mobile stacks lines.'),
    ('Visit identity', 'One normalized branch, effective physical auditor and distinct inventory start date is one recorded visit. Same-day multiple records deduplicate; continuous multi-day inventory counts once after its end date passes.'),
    ('Data boundaries', 'Elapsed inventory schedules do not certify attendance. Exclude future/ongoing/invalid dates and reporting-only assignments. Unresolved identity/source failures show Unavailable. Keep daily activities, field events, team KPIs and report states separate.'),
    ('Continuation', 'Latest application remains V2.791 local/Desktop packaged with hosting hashes unverified. Next gate is human spec review; later plan must verify source scope and retain at most three focused scenario groups. No browser or DB verification in this spec task.')
]
for p in changed:
    name = str(p)
    lines = p.read_text(encoding='utf-8-sig').splitlines()
    base = 'visit_spec_' + hashlib.sha256(name.encode()).hexdigest()[:12]
    if p == note:
        ids = {n['id'] for n in h['nodes'] if n.get('source_file') == name}
        h['nodes'] = [n for n in h['nodes'] if n['id'] not in ids]
        h['edges'] = [e for e in h['edges'] if e.get('source_file') != name and e['source'] not in ids and e['target'] not in ids]
        selected = facts
        loc = f'L1-L{len(lines)}'
    else:
        selected = [('Current request checkpoint', summary)]
        loc = f'L{len(lines)-2}-L{len(lines)}'
    doc = base + '_doc'
    h['nodes'].append(dict(id=doc, label=p.stem + ' branch visit spec update', file_type='document', source_file=name, source_location=loc, contributor='Codex'))
    for i, (label, fact) in enumerate(selected):
        nid = base + '_' + str(i)
        h['nodes'].append(dict(id=nid, label=label + ': ' + fact, file_type='concept', source_file=name, source_location=loc, contributor='Codex'))
        h['edges'].append(dict(source=doc, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=name, source_location=loc))
    h['source_hashes'][name] = sha(p)
    h['coverage'][name] = len(lines)
h['session_extraction'] = dict(assistant='Codex', task='Branch visit counts draft specification', changed_sources=[str(p) for p in changed], unreviewed_drift=[f for f,v in h['source_hashes'].items() if not Path(f).exists() or sha(Path(f)) != v])
hp.write_text(json.dumps(h, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
assert note.read_bytes() == (R / 'SPEC-calendar-branch-visit-counts.md').read_bytes()
print('Saved spec mirror, shared checkpoints, approved note scope and current-session semantic extraction. No runtime files changed.')
