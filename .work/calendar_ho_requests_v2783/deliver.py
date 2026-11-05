from pathlib import Path
import json, hashlib, shutil, re, subprocess, datetime, sys

root=Path(__file__).resolve().parents[2]
work=Path(__file__).resolve().parent
desktop=Path(r'C:\Users\John Joshua\Desktop')
vault=desktop/'ORDESK-Vault'
receipt=json.loads((work/'package_receipt.json').read_text())
name=receipt['name'];stage=Path(receipt['stage']);archive=Path(receipt['archive'])
target=desktop/name;zip_target=desktop/(name+'.zip')
assert target.parent==desktop and zip_target.parent==desktop
assert not target.exists() and not zip_target.exists(),'Preserve any existing delivery'
def sha(path):return hashlib.sha256(Path(path).read_bytes()).hexdigest()
assert sha(archive)==receipt['zip_sha256']
manifest=json.loads((stage/'PATCH_MANIFEST.json').read_text())
for entry in manifest['files']:assert sha(root/entry['path'])==entry['sha256'],'Runtime drift before delivery'
shutil.copytree(stage,target);shutil.copy2(archive,zip_target)
assert sha(zip_target)==receipt['zip_sha256']
for entry in manifest['files']:assert sha(target/entry['path'])==entry['sha256']
print('Desktop folder and ZIP saved and hash-verified.',flush=True)

backup=root/'_codex_backups/V2_783_Head_Office_RD_Leave_20261105/shared_docs'
def backup_file(path):
    path=Path(path)
    if path.exists():
        dest=backup/(hashlib.sha256(str(path).encode()).hexdigest()[:12]+'_'+path.name)
        dest.parent.mkdir(parents=True,exist_ok=True);assert not dest.exists();shutil.copy2(path,dest)
def write(path,text):
    path=Path(path);backup_file(path);path.parent.mkdir(parents=True,exist_ok=True)
    raw=path.read_bytes() if path.exists() else b''
    nl='\r\n' if b'\r\n' in raw else '\n'
    path.write_bytes(text.replace('\r\n','\n').replace('\n',nl).encode('utf-8'))

copies={
 'SPEC-calendar-manual-ho.md':'plans/audit-calendar-manual-ho-spec.md',
 'CAPABILITY-calendar-ho-requests.md':'plans/audit-calendar-ho-requests-capability-map.md',
 'SPEC-audit-time-off-requests.md':'plans/audit-time-off-requests-spec.md',
 'tasks/calendar-ho-requests/plan.md':'plans/audit-calendar-ho-requests-plan.md',
 'tasks/calendar-ho-requests/todo.md':'plans/audit-calendar-ho-requests-tasks.md',
}
for src,dest in copies.items():write(vault/dest,(root/src).read_text(encoding='utf-8'))

patch_note='''# V2.783 - Head Office and Audit RD/Leave requests
Codex, 5 November 2026. IMPLEMENTED LOCAL / DESKTOP PACKAGED; NOT DEPLOYED. John approved H.O (Head Office), capability map, detailed RD/Leave spec and then authorized patch implementation. Scoped tasks/calendar-ho-requests/ preserves other unfinished task files.

## Behavior
- Manual Head Office: authorized coordinator, date + selected ACTIVE staff + optional time; Add schedule links to dedicated form, H.O branch saves rejected.
- Audit staff/team: own full-day RD/Leave, inclusive today/future range up to31days, required reason; personal request/status/history.
- Effective Audit TC only decides; required rejection reason, optional approval remarks, no self-approval including real actor/effective acting-as identity. Sole TC needs another authorized TC; Admin/Audit Manager receive no new decision bypass.
- Pending/Rejected remain private request records. Approval + decision history + dated native activities are atomic and retry-safe. Private reasons stay out of ordinary Calendar payloads. Native activities preserve inventory KPIs/report progress and workbook receipt/Undo ownership.
- Daily/import/manual inventory affected writes use one transactional Calendar mutex. Occupied daily dates or verified dated physical/reporting assignments block new writes with conflict dates, without overwriting. Month-only assignments are advisory. Legacy names without reviewed employee-ID assignments are not identities: TC must review unresolved inventory schedules separately. No automatic identity matching/backfill, cancellation/edit/delete, notifications, balances or payroll.

## Exact files and dependencies
'''+''.join('- '+p+'\n' for p in receipt['files'])+'''
Desktop: PATCH_V2_783_Head_Office_RD_Leave folder and .zip; 12 entries including README.txt and PATCH_MANIFEST.json. Archive SHA256: '''+receipt['zip_sha256']+'''.
Requires V2.782-compatible runtime, existing V2.777 daily/V2.688 personnel schemas and exact manifest before/dependency hashes; actual hosting baseline unknown. Do not infer deployment from this ZIP. SQL supplied only: migrations/audit_calendar_manual_requests.sql adds audit_cal_write_guard, audit_cal_native_daily and audit_cal_time_off_requests. Owner must back up/select intended DB and verify full InnoDB schema/indexes before upload; no app/live migration was executed.

## Evidence and limits
PASS: six PHP/two JS syntax checks; three isolated MariaDB10.4.32 groups with53assertions; concurrent HO/decision replay, actual public daily import commit/receipt Undo, partial-HO rollback and injected late-approval storage-failure rollback; source/diff/line-ending review, ZIP CRC/forward-slash/hash checks. Fixture role/module adapters; no real permission claim. Fixture port33318 stopped, retained .work/calendar_ho_requests_v2783/db_fixture; runtime backups _codex_backups/V2_783_Head_Office_RD_Leave_20261105. Before/after manifest and test receipt in .work/calendar_ho_requests_v2783/.
NOT VERIFIED: browser/device/layout, HTTP/login/session and real staff/TC/acting-as permission acceptance, actual application/live DB migration/import, hosting/upload, restore/rollback. No deploy or commit. Existing imports may intentionally occupy requested dates; no override is provided.

## Next action
Owner verifies exact hosting baseline/backups, manually runs additive selected-DB SQL/uploads matched files, hard refreshes and checks source sentinel patch-v2.783-head-office-requests and changed JS/CSS ?v=2.783. Up to3owner acceptance groups: HeadOffice/conflict; own staff requests/privacy; TC decisions/self-approval/Calendar projection. Rollback restores matched runtime backups; preserve native tables/data and review visibility before reverting after new requests.
Graphify: current-session authored semantic delta and scoped refresh/export attempted after these notes are saved. Exact result is .work/calendar_ho_requests_v2783/delivery_receipt.json and mapped graph status.json; no freshness claim without success.
'''
release_rel='plans/V2.783-head-office-rd-leave.md'
write(vault/release_rel,patch_note)
checkpoint='- **V2.783 (5 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED; NOT DEPLOYED.** [[plans/V2.783-head-office-rd-leave]]. John approved H.O + RD/Leave specs/map and authorized patch. Manual Head Office; own staff RD/Leave -> exact Audit TC approve/reject; only approved daily Calendar entries, atomic/retry-safe, no self-approval/acting-as bypass, private reasons and separate inventory metrics. 10 runtime/SQL files + README/manifest in Desktop PATCH_V2_783_Head_Office_RD_Leave folder/ZIP; requires exact before/dependency hashes, V2.782-compatible runtime and V2.777/V2.688 schemas. New additive SQL supplied, not applied to app/live DB. PASS: PHP/JS, 53 isolated assertions plus actual receipt Undo/late rollback/concurrency, diff/line endings and ZIP/hash checks. Fixture stopped/data retained. No browser/device/HTTP/real-role/live/restore/deploy/commit acceptance; hosting baseline unknown. Legacy unlinked inventory names need TC review, occupied imported dates intentionally block requests, sole TC cannot self-approve. Exact continuation/files/checks/rollback in note and tasks/calendar-ho-requests/. Prior unrelated tasks preserved. Graph delta/refresh/export result: .work/calendar_ho_requests_v2783/delivery_receipt.json and mapped status.json. Next: owner baseline/backups, selected-DB additive SQL/manual upload and max3acceptance groups.'
next_path=vault/'NEXT.md';text=next_path.read_text(encoding='utf-8-sig')
pattern=r'(?m)^- \*\*H\.O \+ RD/Leave \(5 Nov 2026, Codex\):.*$'
assert len(re.findall(pattern,text))==1
write(next_path,re.sub(pattern,checkpoint,text))
index=vault/'00_INDEX.md';text=index.read_text(encoding='utf-8-sig');anchor='# ORDESK Vault - INDEX (basahin ito LANG muna)';assert anchor in text
write(index,text.replace(anchor,anchor+'\n\n- 2026-11-05 (Codex): [[plans/V2.783-head-office-rd-leave]] local/Desktop packaged. Head Office + Audit RD/Leave -> TC; additive SQL supplied only; hosting/real-role/browser unverified. Exact Graphify outcome in delivery receipt.',1))
module=vault/'modules/audit-calendar.md';text=module.read_text(encoding='utf-8-sig');anchor='## Changelog (dagdagan pagkatapos ng bawat patch)';assert anchor in text
write(module,text.replace(anchor,anchor+'\n- V2.783 (5 Nov 2026, Codex): manual Head Office + own Audit RD/Leave requests, TC-only decisions/native daily projection, conflict/replay/privacy guards. Local/Desktop packaged; additive SQL not applied to app/live, real-role/browser/hosting unverified. [[plans/V2.783-head-office-rd-leave]].',1))
history=vault/'reference/patch-history.md';text=history.read_text(encoding='utf-8-sig');anchor='# Patch history index (V2.4xx - V2.6xx)';assert anchor in text
write(history,text.replace(anchor,anchor+'\n\n## V2.783 - Head Office and Audit RD/Leave (5 November 2026, Codex)\nLocal/Desktop packaged, not deployed. 10 runtime/SQL files + README/manifest, exact baseline required. H.O/manual daily; own staff request -> exact Audit TC approve/reject; isolated checks PASS, browser/live/real-role unverified. [[plans/V2.783-head-office-rd-leave]].',1))
print('Shared specifications, current checkpoint, index, module and patch history saved.',flush=True)

# Current-session semantic extraction for all changed selected notes; unchanged
# prior extractions are reused only after exact source hash/coverage verification.
setup=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
manifest_path=setup/'manifest.json';config=json.loads(manifest_path.read_text(encoding='utf-8-sig'))
project=next(p for p in config['projects'] if p['id']=='ordesk')
scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
selected=list(copies.values())+[release_rel]
for path in selected:
    if path not in scope['paths']:scope['paths'].append(path)
backup_file(manifest_path);manifest_path.write_text(json.dumps(config,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json'
host=json.loads(host_path.read_text(encoding='utf-8-sig'))
changed=[next_path]+[vault/p for p in selected]
changed_names={str(p) for p in changed}
for file,h in host['source_hashes'].items():
    if file not in changed_names:
        assert sha(file)==h,'Unreviewed changed selected note: '+file
        assert host['coverage'].get(file)==len(Path(file).read_text(encoding='utf-8-sig').splitlines()),'Prior coverage mismatch'
removed={n['id'] for n in host['nodes'] if n.get('source_file') in changed_names}
host['nodes']=[n for n in host['nodes'] if n['id'] not in removed]
host['edges']=[e for e in host['edges'] if e.get('source_file') not in changed_names and e['source'] not in removed and e['target'] not in removed]
assert not host.get('hyperedges'), 'Review nonempty hyperedge provenance before replacement'
concepts={
 'NEXT.md':['V2.783 local/Desktop packaged; no deployment','Manual Head Office and TC-reviewed RD/Leave','Exact hosting baseline and owner migration required'],
 'audit-calendar-manual-ho-spec.md':['Head Office means H.O','Authorized coordinator creates manual daily work','Separate inventory metrics and workbook provenance','V2.783 implemented locally'],
 'audit-calendar-ho-requests-capability-map.md':['calendar-daily-entry provider','audit-time-off-requests consumer','Provider before requests build order','Approved requests alone project to Calendar'],
 'audit-time-off-requests-spec.md':['Own Audit staff RD/Leave requests','Full-day inclusive today/future range up to31days','Exact Audit TC decisions and actor-aware self-approval prevention','Private reasons and immutable requester history','Atomic approval and native daily provenance','Conflicts preserve imported and dated inventory data'],
 'audit-calendar-ho-requests-plan.md':['Separate native storage and additive migration','Transactional Calendar write mutex','Exact TC approval guard','Server-rendered Head Office and request page','Shared daily readers and honest source labels','Scoped verification and owner deployment'],
 'audit-calendar-ho-requests-tasks.md':['Scoped completed local implementation tasks','Head Office provider before request workflow','Verification and changed-file-only package'],
 'V2.783-head-office-rd-leave.md':['V2.783 implemented local/Desktop packaged; not deployed','Head Office and own RD/Leave to TC workflow','Three additive native tables; SQL supplied only','53 isolated assertions plus real receipt Undo and late rollback','Hosting hashes and owner acceptance required','Legacy unlinked inventory assignments need TC review']
}
for path in changed:
    content=path.read_text(encoding='utf-8-sig');lines=content.splitlines();prefix='codex_20261105_'+hashlib.sha256(str(path).encode()).hexdigest()[:14]
    location='L1-L'+str(len(lines));doc=prefix+'_document'
    title=next((x.lstrip('# ').strip() for x in lines if x.startswith('# ')),path.stem)
    def node(nid,label,where=location):return {'id':nid,'label':label,'file_type':'document','source_file':str(path),'source_location':where,'author':'Codex','captured_at':'2026-11-05'}
    host['nodes'].append(node(doc,title))
    for i,label in enumerate(concepts[path.name]):
        nid=prefix+'_concept_'+str(i);host['nodes'].append(node(nid,label))
        host['edges'].append({'source':doc,'target':nid,'relation':'specifies' if path.name!='NEXT.md' else 'records','confidence':'EXTRACTED','confidence_score':1,'weight':1,'source_file':str(path),'source_location':location})
    if path==next_path:
        for i,line in enumerate(lines,1):
            if line.startswith('- **'):
                nid=prefix+'_checkpoint_'+str(i)
                label=line[4:].split('**')[0].strip()[:240]
                host['nodes'].append(node(nid,label,'L'+str(i)))
                host['edges'].append({'source':doc,'target':nid,'relation':'records','confidence':'EXTRACTED','confidence_score':1,'weight':1,'source_file':str(path),'source_location':'L'+str(i)})
    host['source_hashes'][str(path)]=sha(path);host['coverage'][str(path)]=len(lines)
host['usage_measured']=False
host['extraction_note']='Current-session authored semantic delta: complete changed-selected-note coverage/source hashes. Unchanged selected-note extractions retained only after exact hash and line-coverage checks; no fake all-sources-new claim.'
host['session_extraction']={'assistant':'Codex','date':'2026-11-05','changed_sources':[str(p) for p in changed],'unchanged_source_reuse':'exact hash and coverage verified','complete_changed_coverage':True}
backup_file(host_path);host_path.write_text(json.dumps(host,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print('Registered six exact note paths and saved genuine changed-note semantic delta; unchanged sources hash-verified.',flush=True)

python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
assert python.exists()
commands={}
for action in ['refresh','export']:
    # Same scoped adapter as Graphify.ps1; direct invocation avoids PS execution-policy failure.
    run=subprocess.run([str(python),str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace')
    (work/('graph_'+action+'.log')).write_text(run.stdout+'\n'+run.stderr,encoding='utf-8')
    commands[action]={'returncode':run.returncode,'log':str(work/('graph_'+action+'.log'))}
    print('Graph '+action+' exit '+str(run.returncode),flush=True)
status_path=Path(project['graphRoot'])/'status.json';status=json.loads(status_path.read_text())
result={'patch':'V2.783','desktop_folder':str(target),'desktop_zip':str(zip_target),'zip_sha256':sha(zip_target),'entry_count':receipt['entry_count'],'shared_note':str(vault/release_rel),'shared_backup':str(backup),'application_live_db_writes':False,'deployed':False,'graph_commands':commands,'graph_status':{'refresh':status.get('refresh'),'code':status.get('code',{}).get('state'),'semantic':status.get('semantic',{}).get('state'),'reason':status.get('semantic',{}).get('reason')},'semantic_delta_sources':[str(p) for p in changed]}
(work/'delivery_receipt.json').write_text(json.dumps(result,indent=2,ensure_ascii=False),encoding='utf-8')
print(json.dumps(result,indent=2),flush=True)
