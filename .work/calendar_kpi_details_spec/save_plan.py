from pathlib import Path
import hashlib, json, shutil, subprocess, sys

ROOT = Path(r'C:\xampp\htdocs\monitoring_system')
WORK = ROOT / '.work/calendar_kpi_details_spec'
VAULT = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
SETUP = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
tasks_mode = '--tasks' in sys.argv
BACKUP = WORK / ('docs-before-tasks' if tasks_mode else 'docs-before-plan')
BACKUP.mkdir(exist_ok=True)
def sha(p): return hashlib.sha256(Path(p).read_bytes()).hexdigest()
def save(p, value):
    if p.exists(): shutil.copy2(p, BACKUP / p.name)
    newline = '\r\n' if p.exists() and b'\r\n' in p.read_bytes() else '\n'
    with p.open('w', encoding='utf-8', newline=newline) as f: f.write(value)

spec = VAULT / 'plans/audit-calendar-kpi-details-spec.md'
plan = VAULT / 'plans/audit-calendar-kpi-details-plan.md'
save(spec, (ROOT/'SPEC-calendar-kpi-details.md').read_text(encoding='utf-8'))
save(plan, (ROOT/'tasks/calendar-kpi-details/plan.md').read_text(encoding='utf-8'))
todo = VAULT / 'plans/audit-calendar-kpi-details-tasks.md'
if tasks_mode:
    save(todo, (ROOT/'tasks/calendar-kpi-details/todo.md').read_text(encoding='utf-8'))
status = ('6 Nov 2026 (Codex): Calendar clickable KPI details SPEC APPROVED by John; TECHNICAL PLAN FOR REVIEW. '
    '[[plans/audit-calendar-kpi-details-spec]] and [[plans/audit-calendar-kpi-details-plan]]; canonical '
    'SPEC-calendar-kpi-details.md and tasks/calendar-kpi-details/plan.md. Proposed four runtime files: '
    'helpers/audit_calendar.php, audit_calendar.php, assets/audit_calendar.css, assets/audit_calendar.js; '
    'shared server summary/count/detail membership, read-only GET panel, independent KPI pagination and page-wide focus. '
    '20 branch-periods/page with all contributing records; existing filter and V2.787 cadence unchanged. '
    'Schedule staff subsection is applied after cards; panel follows card scope. Reuse existing pn/rn assignment resolution. '
    'Three verification groups proposed; none executed this turn. No runtime/test patch, SQL, dependency, permission change, package or deployment. '
    'Latest actual app remains V2.789 local/Desktop packaged; hosting unknown. Prior spec graph refresh passed/export timed out; '
    'current graph outcome in .work/calendar_kpi_details_spec/plan_graph_receipt.json. '
    'Next: John reviews plan -> separate task checklist -> later implementation authorization. Existing unrelated work preserved.')
if tasks_mode:
    status = ('6 Nov 2026 (Codex): Calendar clickable KPI details SPEC AND PLAN APPROVED by John; TASK CHECKLIST FOR REVIEW. '
        '[[plans/audit-calendar-kpi-details-spec]], [[plans/audit-calendar-kpi-details-plan]], [[plans/audit-calendar-kpi-details-tasks]]. '
        'Canonical SPEC-calendar-kpi-details.md and tasks/calendar-kpi-details/{plan,todo}.md. '
        'Four pending sequential tasks: shared summary/paging, complete four-card panel, accessibility/security sweep, scoped package/handoff. '
        'Four planned runtime files unchanged: helpers/audit_calendar.php, audit_calendar.php, assets/audit_calendar.css/.js; two new isolated fixtures. '
        'Three verification groups proposed, not run. Approved design: read-only native GET inline panel, 20 branch-periods/page with all nested source rows; '
        'same evaluated summary/count/filter/cadence and existing effective-role access; no new endpoint/SQL/dependency. '
        'No runtime/test implementation, package, DB/schema/data/permission/payment change, browser, commit or deployment this turn. '
        'Latest actual app remains V2.789 local/Desktop packaged; hosting unknown. Earlier refresh passed/exports timed out; '
        'current graph outcome .work/calendar_kpi_details_spec/tasks_graph_receipt.json. '
        'Next: John reviews checklist and authorizes implementation. Existing unrelated work preserved.')
nxt = VAULT/'NEXT.md'
idx = VAULT/'00_INDEX.md'
for p in [nxt, idx]:
    text = p.read_text(encoding='utf-8-sig')
    marker = '## Calendar KPI details - 6 November 2026 (Codex)'
    assert text.count(marker) == 1
    start = text.index(marker)
    end = text.find('\n## ', start+len(marker))
    if end < 0: end = len(text)
    save(p, text[:start] + marker + '\n\n- ' + status + '\n' + text[end:])

manifest = SETUP/'manifest.json'
m = json.loads(manifest.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id']=='ordesk')
scope = next(s for s in project['noteScopes'] if s['vault']=='ordesk')
rel = 'plans/audit-calendar-kpi-details-plan.md'
if rel not in scope['paths']: scope['paths'].append(rel)
if tasks_mode and 'plans/audit-calendar-kpi-details-tasks.md' not in scope['paths']:
    scope['paths'].append('plans/audit-calendar-kpi-details-tasks.md')
save(manifest,json.dumps(m,ensure_ascii=False,indent=2)+'\n')
hp = Path(project['graphRoot'])/'semantic/host-extraction.json'
host = json.loads(hp.read_text(encoding='utf-8-sig'))
changed = [spec,plan,nxt,idx]
if tasks_mode: changed.append(todo)
plan_facts = {
    'Goal and scope':'Approved spec, plan awaiting review: four read-only KPI detail cards, 20 groups/page; preserve cadence, filters and access. No new API/SQL/data/permissions.',
    'Source evidence and important distinctions':'Shared cards precede Schedule staff subsection filtering. Preserve card filter scope; Calendar drawer is conditional; existing payload resolves linked/snapshot/legacy staff.',
    'Exact file responsibility':'Four planned runtime files: shared PHP helper, page template, scoped CSS and page-wide JS; two new isolated fixtures, two existing PHP regressions unchanged.',
    'Backend design':'Pure shared summary retains group identities, original members and tc counts; optional fourth acal_kpis argument preserves current callers. Same evaluated summary feeds card and category page. Validate category/page, sort/paginate groups, resolve visible records through existing pn/rn payload.',
    'Frontend and URL behavior':'Native GET card links with separate kpi_page; preserve validated filters/workspace/list state. Inline responsive section, nested source details, neutral missing values, no mutation/new report action. Page-wide JS focuses panel or Close target.',
    'Dependency order and checkpoints':'Sequential main-agent foundations then complete card-panel path then presentation/checks/package. Separate task checklist only after plan approval.',
    'Verification: three scenario groups, once':'Membership and legacy parity; filtered cadence/All-years/paging/input edge cases; isolated focus/template/escaping/access/static syntax and diff. No browser/HTTP/DB/live claims.',
    'Risks, sweep and delivery':'Refactor compatibility, grouped vs raw rows, in-request snapshot and large group source completeness. Sweep scoped callers; backup and allocate next patch only later. Four runtime files plus README/manifest, exact Calendar baseline hashes, no SQL/manual owner deployment.',
    'Current status / next gate':'Spec approved; plan for review, no implementation or package. Latest app V2.789 local packaged, hosting unknown; prior graph export timeout. Next human plan approval then checklist.'
}
if tasks_mode:
    plan_facts['Goal and scope'] = 'Spec and plan approved: four read-only KPI detail cards, 20 groups/page, unchanged cadence/filter/access. Checklist for review, no patch.'
    plan_facts['Dependency order and checkpoints'] = 'Plan approved. Four pending sequential tasks in scoped todo: shared membership, complete UI path, focus/security, package/handoff. Await checklist and implementation authorization.'
    plan_facts['Current status / next gate'] = 'Spec and plan approved, checklist for review. No implementation/package; latest actual V2.789 local packaged, hosting unknown.'
for p in changed:
    name = str(p)
    if p in [nxt,idx] and name not in host['source_hashes']: continue
    lines = p.read_text(encoding='utf-8-sig').splitlines()
    removed = {n['id'] for n in host['nodes'] if n.get('source_file')==name}
    host['nodes'] = [n for n in host['nodes'] if n['id'] not in removed]
    host['edges'] = [e for e in host['edges'] if e.get('source_file')!=name and e['source'] not in removed and e['target'] not in removed]
    prefix = 'codex_kpi_plan_' + hashlib.sha256(name.encode()).hexdigest()[:10]
    doc = prefix+'_doc'
    host['nodes'].append(dict(id=doc,label=p.stem,file_type='document',source_file=name,source_location=f'L1-L{len(lines)}',contributor='Codex'))
    starts = [(0, 'Calendar KPI details: approved spec and plan, pending task checklist; no runtime change.' if tasks_mode else 'Calendar KPI details: approved spec and draft technical plan; no runtime change.')]
    for i,line in enumerate(lines):
        if line.startswith('## '): starts.append((i,plan_facts.get(line[3:],line[3:])))
        elif p in [nxt,idx] and (line.startswith('- **') or line.startswith('- 2026-') or line.startswith('- 6 Nov')): starts.append((i,line.replace('**','').lstrip('- ')))
    for pos,(start,label) in enumerate(starts):
        end = starts[pos+1][0] if pos+1<len(starts) else len(lines)
        if p != plan: label += ' ' + ' '.join(line.strip() for line in lines[start:end] if line.strip() and not line.startswith('```'))
        nid = prefix+'_'+str(start)
        loc = f'L{start+1}-L{end}'
        host['nodes'].append(dict(id=nid,label=label,file_type='concept',source_file=name,source_location=loc,contributor='Codex'))
        host['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=loc))
    host['source_hashes'][name] = sha(p)
    host['coverage'][name] = len(lines)
drift = [n for n,h in host['source_hashes'].items() if not Path(n).exists() or sha(n)!=h]
host['session_extraction'] = dict(assistant='Codex',date='2026-11-06',task='KPI details approved plan and draft checklist' if tasks_mode else 'KPI details approved spec and technical plan',changed_sources=[str(p) for p in changed],unreviewed_drift=drift)
save(hp,json.dumps(host,ensure_ascii=False,indent=2)+'\n')
receipt = dict(task='checklist only' if tasks_mode else 'technical plan only',unreviewed_drift=drift,commands={})
receipt_prefix = 'tasks_graph' if tasks_mode else 'plan_graph'
python = Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
    try:
        r = subprocess.run([str(python),str(SETUP/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=45)
        receipt['commands'][action] = r.returncode
        (WORK/(receipt_prefix+'_'+action+'.log')).write_text(r.stdout+'\n'+r.stderr,encoding='utf-8')
    except subprocess.TimeoutExpired: receipt['commands'][action]='TIMEOUT'
    (WORK/(receipt_prefix+'_receipt.json')).write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
    print(action,receipt['commands'][action],flush=True)
print('Saved approved documents and checkpoint; no runtime changes.',flush=True)
