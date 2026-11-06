from pathlib import Path
import hashlib, json, shutil, subprocess

ROOT = Path(r'C:\xampp\htdocs\monitoring_system')
WORK = ROOT / '.work/calendar_kpi_details_spec'
VAULT = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
SETUP = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
BACKUP = WORK / 'docs-before'
BACKUP.mkdir(exist_ok=True)
def sha(p): return hashlib.sha256(Path(p).read_bytes()).hexdigest()
def write(p, text):
    newline = '\r\n' if p.exists() and b'\r\n' in p.read_bytes() else '\n'
    with p.open('w', encoding='utf-8', newline=newline) as f: f.write(text)

note = VAULT / 'plans/audit-calendar-kpi-details-spec.md'
if note.exists(): raise RuntimeError('Spec already exists; inspect before replacing')
write(note, (ROOT / 'SPEC-calendar-kpi-details.md').read_text(encoding='utf-8'))
summary = ('6 Nov 2026 (Codex): Calendar clickable KPI details SPEC FOR REVIEW, not approved. '
    '[[plans/audit-calendar-kpi-details-spec]]; canonical SPEC-calendar-kpi-details.md. '
    'John requests all four circled cards clickable to show contributing entries. Proposed inline read-only panel, '
    '20 branch-period summaries/page and nested source records, matching V2.787 cadence/filter scope. '
    'No runtime changes, package, tests, browser or deployment this turn. Latest actual app remains V2.789 local/Desktop packaged; '
    'hosting unknown. Existing dirty work preserved. Next: John approves spec -> separate Plan -> Tasks -> implementation gates. '
    'Exact continuation: audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar.css/.js, existing KPI fixtures. '
    'Graph outcome: .work/calendar_kpi_details_spec/graph_receipt.json.')
changed = [note]
prior = {}
for filename in ['NEXT.md', '00_INDEX.md']:
    p = VAULT / filename
    prior[str(p)] = (sha(p), len(p.read_text(encoding='utf-8-sig').splitlines()))
    shutil.copy2(p, BACKUP / filename)
    old = p.read_text(encoding='utf-8-sig')
    write(p, old.rstrip() + '\n\n## Calendar KPI details - 6 November 2026 (Codex)\n\n- ' + summary + '\n')
    changed.append(p)
manifest = SETUP / 'manifest.json'
shutil.copy2(manifest, BACKUP / 'manifest.json')
m = json.loads(manifest.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
rel = 'plans/audit-calendar-kpi-details-spec.md'
if rel not in scope['paths']: scope['paths'].append(rel)
write(manifest, json.dumps(m, ensure_ascii=False, indent=2) + '\n')
hp = Path(project['graphRoot']) / 'semantic/host-extraction.json'
host = json.loads(hp.read_text(encoding='utf-8-sig'))
shutil.copy2(hp, BACKUP / 'host-extraction.json')
facts = {
    'Objective and assumptions for review': 'Draft single capability: four existing KPI cards open an inline read-only detail panel in Calendar, Schedule Monitoring and Records. John has not approved the proposed defaults.',
    'User experience and success criteria': 'Exact card membership, branch-period summaries, 20/page and expandable source records; preserve all filters and monthly Ocampos/quarterly SW cadence, exclusions and overlapping submission/closure semantics. Empty state, keyboard, close focus and mobile readability required.',
    'Tech stack and source structure': 'Existing PHP/MySQL and vanilla JS/CSS only; exact runtime files and fixture design deferred to Plan. Calendar-specific drawer cannot be assumed available in Records.',
    'Commands': 'Existing PHP KPI and cadence suites, changed PHP/JS syntax checks and targeted git diff; no build/install or browser run.',
    'Code style': 'Reuse acal helpers, escaped output, existing validation and actual line endings with targeted edits; no private daily text.',
    'Testing strategy: maximum three scenario groups': 'Three groups: membership reconciliation, filter/page scope and static interaction/security. Real DB, HTTP roles, browser and hosting acceptance unverified.',
    'Boundaries and risks': 'Preserve effective-role server access; read-only inputs validated and escaped. No schema/data/permission/payment/dependency/deploy/commit/deletion changes. Backup and scoped package only on later authorized implementation. Same evaluated snapshot for panel and count.',
    'Open questions / proposed defaults': 'John reviews inline panel, 20 summaries/page and listed fields; no screenshot totals hard-coded.',
    'Current evidence and next gate': 'Exact sources inspected; latest actual V2.789 local packaged, hosting unknown. Spec only; stop before Plan and preserve unrelated dirty work.'
}
for p in changed:
    name = str(p)
    lines = p.read_text(encoding='utf-8-sig').splitlines()
    prefix = 'codex_kpi_details_' + hashlib.sha256(name.encode()).hexdigest()[:10]
    doc = prefix + '_doc'
    if p != note:
        if name not in host['source_hashes']: continue
        digest, count = prior[name]
        if host['source_hashes'][name] != digest: continue
        spans = [(count, summary)]
    else:
        starts = [(i, line[3:]) for i, line in enumerate(lines) if line.startswith('## ')]
        spans = [(0, 'Draft clickable Calendar KPI specification, pending human approval.')]
        spans += [(i, facts[title]) for i, title in starts]
    host['nodes'].append(dict(id=doc,label=p.stem,file_type='document',source_file=name,source_location=f'L1-L{len(lines)}',contributor='Codex'))
    for pos, (start, label) in enumerate(spans):
        end = spans[pos+1][0] if pos+1 < len(spans) else len(lines)
        nid = prefix + '_' + str(start)
        location = f'L{start+1}-L{end}'
        host['nodes'].append(dict(id=nid,label=label,file_type='concept',source_file=name,source_location=location,contributor='Codex'))
        host['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=location))
    host['source_hashes'][name] = sha(p)
    host['coverage'][name] = len(lines)
drift = [n for n,h in host['source_hashes'].items() if not Path(n).exists() or sha(n) != h]
host['session_extraction'] = dict(assistant='Codex',date='2026-11-06',task='Calendar KPI details draft specification',changed_sources=[str(p) for p in changed],unreviewed_drift=drift)
write(hp, json.dumps(host,ensure_ascii=False,indent=2)+'\n')
receipt = dict(task='spec only',unreviewed_drift=drift,commands={})
python = Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
    try:
        r = subprocess.run([str(python),str(SETUP/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=40)
        receipt['commands'][action] = r.returncode
        (WORK / ('graph_'+action+'.log')).write_text(r.stdout+'\n'+r.stderr,encoding='utf-8')
    except subprocess.TimeoutExpired: receipt['commands'][action] = 'TIMEOUT'
    (WORK/'graph_receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
    print(action,receipt['commands'][action],flush=True)
print('Spec and shared checkpoint saved; no runtime patch.',flush=True)
