from pathlib import Path
import datetime,hashlib,json,shutil,subprocess,sys,zipfile
root=Path(__file__).resolve().parents[2];work=Path(__file__).parent
vault=Path.home()/'Desktop/ORDESK-Vault';desktop=Path.home()/'Desktop';setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup'
name='PATCH_V2_805_Support_Calendar_FINAL';stage=work/name;archive=work/(name+'.zip')
evidence=json.loads((work/'verification.json').read_text());manifest=json.loads((stage/'MANIFEST.json').read_text())
if any(g['result']!='PASS' for g in evidence['fixtures'].values()):raise RuntimeError('Failed fixture group')
for f in manifest['files']:
    if hashlib.sha256((root/f['path']).read_bytes()).hexdigest()!=f['after_sha256']:raise RuntimeError('Runtime drift after package: '+f['path'])
target=desktop/name;zip_target=desktop/archive.name
if target.exists() or zip_target.exists():raise RuntimeError('Desktop delivery already exists; do not overwrite')
shutil.copytree(stage,target);shutil.copy2(archive,zip_target)
if hashlib.sha256(archive.read_bytes()).hexdigest()!=hashlib.sha256(zip_target.read_bytes()).hexdigest():raise RuntimeError('Desktop ZIP mismatch')
with zipfile.ZipFile(zip_target)as z:
    if len(z.namelist())!=14 or any('\\'in p for p in z.namelist()):raise RuntimeError('Bad Desktop ZIP')
    for f in manifest['files']:
        if hashlib.sha256(z.read(f['path'])).hexdigest()!=f['after_sha256'] or hashlib.sha256((target/f['path']).read_bytes()).hexdigest()!=f['after_sha256']:raise RuntimeError('Desktop runtime mismatch')
print('Desktop folder/ZIP verified: 12 runtime/SQL + README/MANIFEST.',flush=True)
backup=root/'_codex_backups/V2_805_Support_Calendar_20261109/docs_final';originals={}
def save(path,text):
    if path not in originals:
        originals[path]=path.read_bytes();base=vault if vault in path.parents else root;dest=backup/('vault'if base==vault else'project')/path.relative_to(base)
        if dest.exists():raise RuntimeError('Continuity backup exists; inspect before rerun')
        dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest)
    nl='\r\n'if b'\r\n'in originals[path]else'\n';path.write_bytes(text.replace('\r\n','\n').replace('\n',nl).encode('utf-8'))
status='''
## V2.805 FINAL verified delivery - 9 November 2026, Codex
John authorized final Tasks/GO PATCH (okay go na jarvis kung ano na next step). Main implemented the combined approved workflow/calendar/progress/intake scope. LOCAL VERIFIED and Desktop FINAL packaged, NOT DEPLOYED. Exact files/checks/limits are in .work/support_calendar_20261109/PATCH_V2_805_Support_Calendar_FINAL/MANIFEST.json and README.txt; tasks/support-calendar/todo.md records completion. Use FINAL only; the initial same-task package is superseded and retained, not deleted. Final source review corrected department parameter binding and draft reads across explicit owner identity boundaries; affected group 3 rerun passed.
Twelve runtime/SQL files: five existing PHP, support_calendar.php + helpers/support_calendar.php, scoped CSS/JS and three manual SQL scripts. Four new calendar tables, preference fields and earlier workflow delta; SQL prepared only, no app/live migration or real owner selection. Requires V2.804 file baseline/exact before hashes plus existing support setup. Missing calendar config is explicit unavailable, ordinary support works only with complete workflow schema. No new dependencies, permission-membership changes, historical remap, deployment or commit.
PHP lint: 7 runtime PHP + fixture runner PASS. Node: calendar asset + extracted inline scripts PASS. Three isolated MariaDB 10.4 fixture groups PASS, 87 assertions (26/29/32), groups 1-2 revision 1cfbb23d and affected group 3 revision 6c927975: lifecycle/ownership/conflicts, owner lock contention, durable retries/rollback/staged-file recovery, links/moves/parent constraints/corrections/privacy, department filtering and real pagination/static notification/UI guards. Initial PHP-closing-tag regression was caught and fixed before packaging. Bounded diff/CRLF/backup/ZIP hashes/14 forward-slash entries PASS. New JS Escape/dirty-discard adjustment syntax verified; no additional fixture run needed for that source-only change.
Not verified: browser/phone/HTTP multipart transport, abrupt cross-resource crash or ambiguous network-commit injection, hosting baseline/schema/owner/performance and live acceptance. No application/live DB reads or writes; only explicitly isolated fixture schemas/storage. Private uncommitted token files can remain for same-token retry/manual recovery. Global access helper runtime DDL and unrelated existing .work deletions were left untouched as out of scope. Public correction cannot recall external copies.
Desktop PATCH_V2_805_Support_Calendar_FINAL folder + ZIP: twelve files + Filipino README/MANIFEST. Next John compares hosting before hashes, verifies missing-only manual SQL and actual owner ID, imports/uploads himself and performs desktop/phone/live acceptance. V2.804 upload/acceptance still unknown; V2.803 remains last explicit working-live acceptance. Graphify exact-note result: .work/support_calendar_20261109/delivery-continuity-result.json; report pending layers honestly.
'''
p=root/'tasks/support-calendar/todo.md';s=p.read_text(encoding='utf-8-sig');s=s.replace('Tasks status: DRAFT, awaiting Tasks approval/GO PATCH. Implementation: NOT STARTED. Every item below is unchecked.','Tasks/GO PATCH: APPROVED by John on 9 November 2026. Implementation: LOCAL VERIFIED / DESKTOP PACKAGED, NOT DEPLOYED. Acceptance items record local evidence; live/device limits remain explicit.',1);s=s.replace('- [ ]','- [x]');save(p,s+status)
p=root/'tasks/support-calendar/plan.md';s=p.read_text(encoding='utf-8-sig').replace('No runtime implementation authorization yet.','Final Tasks/GO PATCH authorized by John on 9 November 2026; implemented locally and Desktop packaged in V2.805.',1);save(p,s+status)
for rel in ['tasks/support-workflow/todo.md','tasks/support-workflow/plan.md','CAPABILITY-MAP-system-support.md','SPEC-support-workflow.md','SPEC-support-calendar.md','SPEC-support-progress.md','SPEC-support-intake.md']:
    p=root/rel;s=p.read_text(encoding='utf-8-sig')
    if rel=='tasks/support-workflow/todo.md':s=s.replace('- [ ]','- [x]')
    save(p,s+status)
note=vault/'plans/system-support-calendar-spec.md';checkpoint=vault/'NEXT.md';index=vault/'00_INDEX.md'
for p in [note,checkpoint]:save(p,p.read_text(encoding='utf-8-sig')+status)
s=index.read_text(encoding='utf-8-sig');old=next(l for l in s.splitlines()if l.startswith('- System Support V2.805'));save(index,s.replace(old,'- System Support V2.805 FINAL (9 Nov 2026, GO PATCH implemented / LOCAL VERIFIED / Desktop packaged, NOT DEPLOYED): [[plans/system-support-calendar-spec]]; tasks/support-calendar/todo.md. FINAL ZIP only, 12 runtime/SQL + README/MANIFEST; 87 isolated assertions + syntax/hash checks; manual SQL/owner setup and live/device acceptance pending.',1))
result={'desktop_package':'verified','docs_saved':True,'semantic':'pending','refresh':'not_run','export':'not_run'}
try:
    mapped=json.loads((setup/'manifest.json').read_text(encoding='utf-8-sig'));project=next(p for p in mapped['projects']if p['id']=='ordesk');host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'));vaults={v['id']:Path(v['root'])for v in mapped['vaults']};sources={vaults[s['vault']]/rel for s in project['noteScopes']for rel in s['paths']};changed={note,checkpoint,index}
    if not changed.issubset(sources):raise RuntimeError('Exact note scopes are not registered')
    for p in sources:
        if hashlib.sha256(originals.get(p,p.read_bytes())).hexdigest()!=host['source_hashes'].get(str(p)):raise RuntimeError('Other/prior source drift: '+str(p))
    shutil.copy2(host_path,backup/'graphify-host-extraction.json')
    host['nodes']=[n for n in host['nodes']if not n['id'].startswith(('support_combined_tasks_20261109_','support_delivery_v2805_'))]
    facts=[('approval','John approved final combined Tasks/GO PATCH on 9 November; V2.805 implemented locally and Desktop FINAL packaged, not deployed; initial same-task package superseded'),('scope','V2.805 combines workflow F01-F10, owner-only safe shared calendar, progress/release evidence and preferred-date intake; twelve runtime/SQL files plus README/MANIFEST'),('checks','87 isolated MariaDB fixture assertions and PHP/JS syntax, diff/CRLF and FINAL Desktop ZIP path/hash verification passed; browser/HTTP/phone/live unverified'),('setup','SQL and verified actual owner selection remain manual; requires V2.804 baseline/exact hashes, no application/live DB writes or owner ID inference'),('limits','Token-scoped interrupted file recovery can need manual review; live V2.804 upload unknown and last explicit working-live acceptance V2.803')]
    for p in changed:
        lines=p.read_text(encoding='utf-8-sig').splitlines();start=next(i+1 for i,l in enumerate(lines)if l.startswith('## V2.805 FINAL verified delivery')or l.startswith('- System Support V2.805'))
        for suffix,label in facts:host['nodes'].append({'id':'support_delivery_v2805_'+p.stem.replace('-','_')+'_'+suffix,'label':label,'file_type':'document','source_file':str(p),'source_location':f'L{start}-L{len(lines)}'})
        host['coverage'][str(p)]=len(lines)
    ids={n['id']for n in host['nodes']};host['edges']=[e for e in host['edges']if e['source']in ids and e['target']in ids];host['source_hashes']={str(p):hashlib.sha256(p.read_bytes()).hexdigest()for p in sources};host['session_extraction']={'author':'Codex','date':datetime.datetime.now(datetime.timezone.utc).isoformat(),'method':'Current-session exact-note extraction of GO PATCH, implementation, package evidence and explicit limits; unchanged sources reused only after baseline hash match.','extracted_sources':[str(p)for p in changed]};host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8');result['semantic']='current_session_extracted'
    for action in ['refresh','export']:
        print('Graphify '+action+' starting.',flush=True)
        with(work/('delivery-graphify-'+action+'.log')).open('w',encoding='utf-8')as output:
            try:run=subprocess.run([sys.executable,str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],stdout=output,stderr=output,timeout=55);result[action]='pass'if run.returncode==0 else'failed'
            except subprocess.TimeoutExpired:result[action]='timeout_pending'
        print('Graphify '+action+': '+result[action],flush=True)
        if result[action]!='pass':break
except Exception as e:result['blocker']=str(e)
(work/'delivery-continuity-result.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8')
print(json.dumps(result),flush=True)
