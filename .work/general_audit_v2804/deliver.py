from pathlib import Path
import hashlib,json,shutil,zipfile,datetime,subprocess,sys
root=Path.cwd();work=root/'.work/general_audit_v2804';desktop=Path.home()/'Desktop';vault=desktop/'ORDESK-Vault'
name='PATCH_V2_804_General_Audit_Calendar';stage=work/name
# A delivery rerun resumes only its previously timed-out graph export; never overwrite a package or notes.
receipt=work/'graphify-result.json'
if receipt.exists() and json.loads(receipt.read_text()).get('export',{}).get('state')=='timeout':
    setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup'
    with (work/'graphify-export-retry.log').open('w',encoding='utf-8') as log:
        result=subprocess.run([sys.executable,str(setup/'graphify_project.py'),'export','ordesk','--budget','1000'],stdout=log,stderr=log)
    data=json.loads(receipt.read_text());data['export']={'exit_code':result.returncode,'log':str(work/'graphify-export-retry.log')};receipt.write_text(json.dumps(data,indent=2)+'\n')
    print('Graphify export retry','PASS' if result.returncode==0 else 'FAILED',flush=True)
    raise SystemExit(result.returncode)
# Correct the column count in the reference README; application artifact bytes stay unchanged.
readme=stage/'README.md';readme.write_text(readme.read_text(encoding='utf-8').replace('may 12 columns','may 11 columns'),encoding='utf-8')
zip_path=work/(name+'.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED) as z:
    for f in sorted(stage.rglob('*')):
        if f.is_file():z.write(f,f.relative_to(stage).as_posix())
dest=desktop/name;zip_dest=desktop/(name+'.zip')
assert not dest.exists() and not zip_dest.exists(),'Existing Desktop delivery; do not overwrite'
shutil.copytree(stage,dest);shutil.copy2(zip_path,zip_dest)
backup=root/'_codex_backups/V2_804_General_Audit_Calendar_20261108/continuity';backup.mkdir(parents=True,exist_ok=False)
for rel in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']:
    p=backup/rel;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(vault/rel,p)
for rel in ['SPEC-general-audit-calendar.md','tasks/general-audit-calendar/plan.md','tasks/general-audit-calendar/todo.md']:
    p=backup/'workspace'/rel;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/rel,p)
app_files=[f['path'] for f in json.loads((stage/'MANIFEST.json').read_text())['files']]
entry='''
## 8 Nov 2026 - Codex V2.804: General Audit Calendar implemented / packaged, NOT DEPLOYED
John authorized Tasks/GO PATCH in this session, including approved additive-table scope. Complete authorized H.O./on-site employee-keyed instruction flow, distinct activity types/duties, retry/corrections, own list/month/daily projection and scoped drawer/Tailwind+daisyUI styles. Calendar-only summaries/KPI details removed (stale kpi URL included); filters folded; Branch Overview link, header progress/rail/other views retained. One canonical CSS filename, four callers ?v=2.804; sentinel patch-v2.804-general-audit-calendar. No dependency upgrade; Alpine unchanged.
Package: Desktop/PATCH_V2_804_General_Audit_Calendar folder + ZIP; 13 runtime/SQL files + README + MANIFEST, forward slashes, before/after SHA256. Requires V2.803 file baseline and existing V2.688/V2.777/V2.783/V2.784 setup. Before hashes describe local baseline; hosting hashes not verified. Backup _codex_backups/V2_804_General_Audit_Calendar_20261108. New table SQL is a manual artifact only; no app/live SQL execution.
Checks PASS: changed PHP lint/JS syntax, isolated MariaDB three groups including 105-staff H.O./sections/replay/rollback/corrections, real branch entry/save/duties/legacy and own list/month/daily/direct-ID identity, static form/escaping/modal/CSRF-source/build contracts, stale-kpi Calendar template rendering, existing KPI+Branch Overview regression, scoped diff/newlines, unchanged Alpine, ZIP hashes/paths. Fixture auth is controlled input, not authenticated HTTP. Initial fixture bootstrap and forged-identity test setup failures corrected before final passing checks.
NOT verified: browser/phone/focus/visual behavior, HTTP CSRF/auth integration, hosting hashes/migration/upload or independent live KPI accuracy. No deploy/commit; prior owner-confirmed live remains V2.803. Current local application DB metadata lacks native/daily setup; complete prerequisite SQL readiness must be verified before using new forms. Fixture DBs were random/disposable and cleaned up; no application data copied/written.
Runtime/SQL exact files: '''+', '.join(app_files)+'''.
Local source/check files: tools/calendar-kpi-ui/input.css; tasks/calendar-kpi-ui/ui.test.cjs; tasks/general-audit-calendar/instructions.test.php; instructions.test.cjs. Canonical spec/plan/todo updated. Graphify changed-source registration and genuine extraction are performed by this delivery; refresh/export result is in .work/general_audit_v2804/graphify-result.json and mapped status.json. Do not infer freshness from old pending headings.
Next: John verifies prerequisite hashes/setup, manually migrates/uploads, then desktop/phone/live acceptance. App/live SQL execution still manual/separately authorized.
'''
def append(path,text):
    b=path.read_bytes();path.write_bytes(b+text.replace('\n','\r\n' if b'\r\n' in b else '\n').encode())
append(vault/'plans/general-audit-calendar-spec.md',entry)
append(vault/'00_INDEX.md','\n## CURRENT 8 Nov 2026 - Codex V2.804, LOCAL VERIFIED / DESKTOP PACKAGED\nGeneral Audit Calendar implemented after GO PATCH. See [[plans/general-audit-calendar-spec]] and [[NEXT]]. 13 runtime/SQL files + README/MANIFEST; requires V2.803 and existing DB setup. App/live SQL and upload not executed; owner live stays V2.803. Browser/phone/HTTP integration unverified. Graphify result: mapped status.json.\n')
# Keep startup checkpoint compact; append its old bytes unchanged to the archive without scanning history.
checkpoint=vault/'NEXT.md';archive=vault/'NEXT-archive.md'
if archive.exists():shutil.copy2(archive,backup/'NEXT-archive.md')
with archive.open('ab') as f:f.write(b'\r\n## Moved from NEXT.md on 8 Nov 2026 - V2.804\r\n'+checkpoint.read_bytes())
current='''---
tags: [handoff, status, next]
---
# NEXT - current checkpoint
History moved unchanged to [[NEXT-archive]] (8 Nov 2026). Do not read history whole; grep exact patch.

## Current local patch - 8 Nov 2026, Codex V2.804
John gave GO PATCH for approved General Audit Calendar Spec/Plan/Tasks. Implemented and Desktop packaged, NOT DEPLOYED. Task facts/exact files: [[plans/general-audit-calendar-spec]]. Canonical: SPEC-general-audit-calendar.md; tasks/general-audit-calendar/plan.md and todo.md.
- H.O. four sections/all eligible personnel, on-site 1-3/duties, required employee-keyed instructions, own list/month/daily reflection and correction/retry preservation.
- Scoped Tailwind/daisyUI overlay/review/focus/dirty-discard controls. Calendar summary/KPI details removed only on Calendar; compact folded filters/Branch Overview link; views/progress/rail retained. Canonical CSS and three other asset callers ?v=2.804, sentinel patch-v2.804-general-audit-calendar. Framework versions unchanged; Alpine hash unchanged.
- Desktop PATCH_V2_804_General_Audit_Calendar folder + ZIP: 13 runtime/SQL files + README + MANIFEST. Requires V2.803 file baseline and existing personnel/daily/native/corrections setup. Local before/after hashes; hosting baseline unverified. Backup _codex_backups/V2_804_General_Audit_Calendar_20261108/.
- PASS PHP/JS syntax, three isolated MariaDB fixture groups, static UI/security-source/build/template and existing KPI/Branch Overview regression, diff/newlines, Alpine and ZIP hashes/paths. No browser/phone/HTTP integration test.
- New migrations/audit_calendar_assignment_instructions.sql is manual/additive. No application/live DB migration/data writes, deployment or commit. Local application DB prerequisites incomplete; verify setup before using forms. No live KPI accuracy audit.

## Last live acceptance
V2.803: John confirmed ALL GOOD on 7 Nov (V2.802 CSS + V2.803 cache query). This does not mean V2.804 is live. See [[plans/audit-calendar-branch-overview-cache-refresh-v2803]].

## Next / Graphify
John compares baseline hashes, verifies prerequisite setup, manually migrates/uploads, then desktop/phone/live acceptance. Graphify exact scopes/extraction run after saving this checkpoint; freshness/export comes from mapped status.json and .work/general_audit_v2804/graphify-result.json. Older pending headings are historical.
Standing rules: main only; no browser test/deploy/commit/unapproved schema/data/permissions; latest-task-only package. Read this checkpoint + one matching task note once; reuse evidence.
'''
checkpoint.write_bytes(current.replace('\n','\r\n').encode())
assert checkpoint.stat().st_size<3300
# Mark documentation gates fulfilled; preserve previous historical decisions in the task note.
for rel in ['SPEC-general-audit-calendar.md','tasks/general-audit-calendar/plan.md','tasks/general-audit-calendar/todo.md']:
    p=root/rel;b=p.read_bytes();text=b.decode().replace('\r\n','\n')
    if rel.endswith('todo.md'):
        text=text.replace('This checklist: FOR REVIEW / awaiting GO PATCH.','This checklist: APPROVED by John, 8 November 2026; implemented as V2.804.').replace('- [ ]','- [x]')
        text=text.replace('No runtime edits or migration execution authorized by this checklist alone.','Runtime implementation authorized by John GO PATCH; application/live migration execution remains manual.')
    text+='\n## Implementation checkpoint - 8 November 2026\nJohn authorized GO PATCH. V2.804 implemented and locally checked; Desktop package available. See .work/general_audit_v2804/checks.log, package README/MANIFEST and vault plans/general-audit-calendar-spec.md. Earlier pending gate descriptions above are historical, superseded by this approval. Application/live SQL and upload not executed. Browser/phone/authenticated HTTP unverified. Graphify extraction/refresh/export result is recorded separately; do not claim pending items complete from checkbox alone.\n'
    p.write_bytes(text.replace('\n','\r\n' if b'\r\n' in b else '\n').encode())
# Incremental shared semantic extraction: only matching-hash sources may reuse previous records.
setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup';manifest_path=setup/'manifest.json';m=json.loads(manifest_path.read_text(encoding='utf-8-sig'));project=next(p for p in m['projects'] if p['id']=='ordesk')
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'))
shutil.copy2(manifest_path,backup/'graphify-manifest.json');shutil.copy2(host_path,backup/'host-extraction.json')
scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
if 'plans/general-audit-calendar-spec.md' not in scope['paths']:scope['paths'].append('plans/general-audit-calendar-spec.md')
manifest_path.write_text(json.dumps(m,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
vaults={v['id']:Path(v['root']) for v in m['vaults']};sources=sorted({vaults[s['vault']]/rel for s in project['noteScopes'] for rel in s['paths']})
hashes={str(p):hashlib.sha256(p.read_bytes()).hexdigest() for p in sources};changed={s for s,h in hashes.items() if host.get('source_hashes',{}).get(s)!=h}
allowed={str(vault/p) for p in ['NEXT.md','00_INDEX.md','plans/general-audit-calendar-spec.md']}
assert changed<=allowed,'Unexpected changed graph source; do not claim extraction'
host['nodes']=[n for n in host['nodes'] if n.get('source_file') not in changed];host['edges']=[e for e in host['edges'] if e.get('source_file') not in changed]
for source in sorted(changed):
    path=Path(source);lines=path.read_text(encoding='utf-8-sig').splitlines();doc='v2804_'+path.stem.replace('-','_');key=next(i+1 for i,l in enumerate(lines) if 'V2.804' in l)
    host['nodes'].append({'id':doc,'label':path.stem+' - General Audit Calendar V2.804 checkpoint','file_type':'document','source_file':source,'source_location':f'L{key}'})
    facts=['John authorized General Audit Calendar GO PATCH; V2.804 is local verified and packaged, not deployed','H.O. sections and on-site duties use required employee-keyed instructions projected to each own calendar','V2.804 requires V2.803 and existing DB setup; additive SQL is manual and was not executed on application/live','Browser, phone and authenticated HTTP remain unverified; live owner acceptance remains V2.803']
    for index,label in enumerate(facts):
        node=doc+'_fact_'+str(index);host['nodes'].append({'id':node,'label':label,'file_type':'concept','source_file':source,'source_location':f'L{key}-L{len(lines)}'})
        host['edges'].append({'source':doc,'target':node,'relation':'documents','confidence':'EXTRACTED','confidence_score':1,'weight':1,'source_file':source,'source_location':f'L{key}'})
    host.setdefault('coverage',{})[source]=len(lines)
ids={n['id'] for n in host['nodes']};host['edges']=[e for e in host['edges'] if e['source'] in ids and e['target'] in ids]
host['source_hashes']=hashes;host['session_extraction']={'author':'Codex','date':datetime.datetime.now(datetime.timezone.utc).isoformat(),'method':'Current-session manually authored semantic facts for inspected/updated checkpoint, task note and index. Older sources reused only when SHA256 matches. Coverage is source line count, not a claim of exhaustive facts.','extracted_sources':sorted(changed),'unchanged_sources_reused':len(sources)-len(changed)};host['usage_measured']=False
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print('Desktop folder/ZIP delivered; compact Obsidian checkpoint/task/index and genuine incremental Graphify extraction saved.',flush=True)
results={}
for action in ['refresh','export','status']:
    try:
        result=subprocess.run([sys.executable,str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=55)
        (work/('graphify-'+action+'.log')).write_text(result.stdout+result.stderr,encoding='utf-8');results[action]={'exit_code':result.returncode,'log':str(work/('graphify-'+action+'.log'))}
        print('Graphify',action,'PASS' if result.returncode==0 else 'PENDING/FAILED',flush=True)
    except subprocess.TimeoutExpired:
        results[action]={'state':'timeout','limit_seconds':55};print('Graphify',action,'TIMEOUT; no freshness claim',flush=True)
    if action=='refresh' and (results[action].get('exit_code',1)!=0):break
(work/'graphify-result.json').write_text(json.dumps(results,indent=2)+'\n')
with zipfile.ZipFile(zip_dest) as z:
    assert len(z.namelist())==15 and all('\\' not in n for n in z.namelist())
    for item in json.loads((dest/'MANIFEST.json').read_text())['files']:assert hashlib.sha256(z.read(item['path'])).hexdigest()==item['after_sha256']
print('Final Desktop ZIP paths/hashes verified:',zip_dest,flush=True)
