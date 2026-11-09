from pathlib import Path
import datetime, hashlib, json, shutil, subprocess, sys, zipfile

root=Path(__file__).resolve().parents[2];work=Path(__file__).parent
name='PATCH_V2_806_Support_Calendar_Fix';stage=work/name;archive=work/(name+'.zip')
desktop=Path.home()/'Desktop';vault=desktop/'ORDESK-Vault';setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup'
backup=root/'_codex_backups/V2_806_Support_Calendar_Fix_20261109'
result={'desktop':'pending','docs':'pending','semantic':'pending','refresh':'not_run','export':'not_run'}
verification=json.loads((work/'verification.json').read_text())
assert verification['result']=='PASS'
for p in [desktop/name,desktop/(name+'.zip')]:
    if p.exists():raise RuntimeError('Desktop target exists; inspect, do not overwrite: '+str(p))
assert hashlib.sha256(archive.read_bytes()).hexdigest()==verification['zip_sha256']
shutil.copytree(stage,desktop/name);shutil.copy2(archive,desktop/archive.name)
assert (desktop/archive.name).read_bytes()==archive.read_bytes()
with zipfile.ZipFile(desktop/archive.name) as z:
    assert len(z.namelist())==7
    for rel in z.namelist():assert z.read(rel)==(desktop/name/rel).read_bytes()
result['desktop']='verified'
print('Desktop folder and ZIP copied; seven entries/bytes verified.',flush=True)

evidence='''
## V2.806 Support Calendar correction delivered - 9 November 2026, Codex
John approved the revised spec, technical Plan and final Tasks/GO PATCH (approve jarvvis). Main implemented and Desktop packaged PATCH_V2_806_Support_Calendar_Fix, LOCAL VERIFIED / NOT DEPLOYED. Canonical scope: SPEC-support-calendar-availability-font.md; tasks/support-calendar-availability-font/plan.md and todo.md.
Five runtime files only: support_calendar.php, helpers/support_calendar.php, system_support.php, sidebar.php, assets/support_calendar.css. Actual Month/Week date grid survives unavailable setup; truthful failed-load versus empty state; selected-day Request schedule with open, strictly validated/recovered preferred dates; existing cross-department public commitments and owner-confirmed allocation/private-ticket guards retained; safe operator-only readiness reasons, shared sans-serif banner and scoped heading/sidebar clearance. No new JS/dependency/schema/permission/owner/data changes.
TDD RED reproduced missing grid, collapsed selected-date controls and failed load appearing empty before runtime edits. GREEN: 114 isolated MariaDB assertions (36/39/39), real helpers and rendered PHP fragments; groups 1-2 revision fc487353, group 3 c3c22722 after CSS line-ending normalization. Test harness extraction/date issues were corrected before GREEN. PHP lint (4 runtime + runner), 4 inline JS syntax checks, scoped diff review, original PHP CRLF/CSS LF and package bytes/hashes/7 forward-slash ZIP entries PASS. Backup _codex_backups/V2_806_Support_Calendar_Fix_20261109/; evidence .work/support_calendar_fix_20261109/verification.json and patch.diff.
Desktop folder+ZIP contains 5 runtime files plus Filipino README.txt/MANIFEST.json. Requires V2.805 FINAL exact before hashes and existing workflow/calendar prerequisites; all five local runtime baselines matched V2.805 FINAL. No new SQL; read-only hosting prerequisite checklist supplied. No deployment/commit, application/live DB reads/writes, browser/HTTP/phone tests, real owner selection or hosting baseline/functional acceptance. Exact live missing prerequisite remains UNKNOWN; visible date grid does not repair absent hosting schema/config or prove availability. Next owner checks baseline, uploads manually and reports safe operator setup reason/read-only evidence to resolve live blocker; then verifies actual request/publication flow. V2.803 remains last explicit working-live acceptance; newer screenshot is issue evidence, not acceptance. Graphify actual freshness/export result: .work/support_calendar_fix_20261109/continuity-result.json; never infer freshness from this note.
'''
def write_doc(p,s):
    raw=p.read_bytes();b=backup/('vault' if vault in p.parents else 'docs')/p.relative_to(vault if vault in p.parents else root)
    if b.exists():raise RuntimeError('Continuity backup exists: '+str(b))
    b.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,b)
    nl='\r\n' if b'\r\n' in raw else '\n'
    p.write_bytes(s.replace('\r\n','\n').replace('\n',nl).encode('utf-8'))

todo=root/'tasks/support-calendar-availability-font/todo.md'
text=todo.read_text().replace('Implementation in progress; checkboxes record verified completion.','Local implementation, verification, exact-file packaging and handoff completed; live setup/acceptance remains pending.')
assert text.count('- [ ] T')==12 and text.count('- [x] T')==1
text=text.replace('- [ ] T','- [x] T')
write_doc(todo,text+evidence)
for rel in ['SPEC-support-calendar-availability-font.md','tasks/support-calendar-availability-font/plan.md']:
    p=root/rel;write_doc(p,p.read_text()+evidence)
note=vault/'plans/system-support-calendar-spec.md';checkpoint=vault/'NEXT.md';index=vault/'00_INDEX.md'
for p in [note,checkpoint]:write_doc(p,p.read_text(encoding='utf-8-sig')+evidence)
index_entry='\n- Support Calendar V2.806 correction (9 Nov 2026, GO PATCH / LOCAL VERIFIED / Desktop packaged, NOT DEPLOYED): [[plans/system-support-calendar-spec]]; tasks/support-calendar-availability-font/todo.md complete. 5 runtime + README/MANIFEST, requires V2.805 FINAL; TDD RED/GREEN 114 assertions + PHP/JS/hash checks. Exact live schema/owner blocker and browser/phone acceptance remain unverified.\n'
write_doc(index,index.read_text(encoding='utf-8-sig')+index_entry)
result['docs']='saved'
print('Tasks completion and exact local/live limits saved in canonical docs and vault.',flush=True)

try:
    mapped=json.loads((setup/'manifest.json').read_text(encoding='utf-8-sig'));project=next(p for p in mapped['projects'] if p['id']=='ordesk')
    host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults={v['id']:Path(v['root']) for v in mapped['vaults']}
    sources={vaults[s['vault']]/rel for s in project['noteScopes'] for rel in s['paths']};changed={note,checkpoint,index}
    if not changed.issubset(sources):raise RuntimeError('Changed notes are not in exact noteScopes')
    for p in sources:
        if p in changed:
            old=root/'_codex_backups/Docs_Support_Calendar_Availability_Font_20261109'/p.relative_to(vault).as_posix().replace('/','_')
            if not old.exists() or hashlib.sha256(old.read_bytes()).hexdigest()!=host['source_hashes'].get(str(p)) or not p.read_bytes().startswith(old.read_bytes()):
                raise RuntimeError('Changed source is not append-only from verified extracted baseline: '+str(p))
        elif hashlib.sha256(p.read_bytes()).hexdigest()!=host['source_hashes'].get(str(p)):
            raise RuntimeError('Unrelated source drift: '+str(p))
    shutil.copy2(host_path,backup/'graphify-host-extraction.json')
    facts=[('approval','John approved clarified scheduling spec, Plan and Tasks GO PATCH; V2.806 correction implemented locally and Desktop packaged, not deployed'),('flow','V2.806 restores truthful always-visible date grid and selected-day request preferences; existing cross-department public schedule, owner confirmation and private-ticket access preserved'),('visual','V2.806 shared acting-as banner has explicit sans-serif font/control inheritance; calendar fixed-banner and sidebar-width clearance corrected'),('checks','TDD RED preceded runtime edits; GREEN 114 isolated assertions (36/39/39), PHP and four inline JS syntax checks, source diff/newlines and seven-entry ZIP bytes/hashes passed'),('setup','V2.806 requires verified V2.805 FINAL runtime and calendar/workflow setup; no new SQL or real owner mutation; exact hosting prerequisite unknown, read-only checklist supplied'),('limits','Local evidence does not prove live calendar availability; no browser HTTP phone or production DB test, deployment or live acceptance; owner must verify hosting and published schedule/request flow')]
    histories=[('## Support Calendar availability/font spec -','Historical 9 November screenshot diagnosis produced draft calendar visibility/banner font spec; later clarified and superseded by approved V2.806 correction'),('## Shared scheduling clarification + TDD -','John clarified actual shared cross-department scheduling and required TDD before ZIP; tentative request and owner confirmation retained'),('## Calendar correction spec approved; Plan drafted -','Revised scheduling spec was approved and technical correction Plan drafted; Plan gate later superseded by approval and completed V2.806'),('## Calendar correction Plan approved; final Tasks -','John approved correction Plan; final T01-T13 initially awaited GO PATCH, subsequently approved and locally completed')]
    for p in changed:
        lines=p.read_text(encoding='utf-8-sig').splitlines()
        if p==index:
            start=next(i+1 for i,l in enumerate(lines) if l.startswith('- Support Calendar V2.806 correction'))
            records=[('delivery','V2.806 Support Calendar correction locally verified and Desktop packaged; 114 TDD assertions, five runtime files plus README/MANIFEST; requires V2.805 FINAL and live owner/schema acceptance pending',start,len(lines))]
        else:
            start=next(i+1 for i,l in enumerate(lines) if l.startswith('## V2.806 Support Calendar correction delivered'))
            records=[(suffix,label,start,len(lines)) for suffix,label in facts]
            for k,(prefix,label) in enumerate(histories):
                loc=next(i+1 for i,l in enumerate(lines) if l.startswith(prefix))
                records.append(('history_'+str(k),label,loc,min(loc+1,len(lines))))
        for suffix,label,first,last in records:
            host['nodes'].append({'id':'support_fix_v2806_'+p.stem.replace('-','_')+'_'+suffix,'label':label,'file_type':'document','source_file':str(p),'source_location':f'L{first}-L{last}'})
        host['coverage'][str(p)]=len(lines)
    host['source_hashes']={str(p):hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction']={'author':'Codex','date':datetime.datetime.now(datetime.timezone.utc).isoformat(),'method':'Current-session semantic extraction of pending append-only spec/Plan/Tasks history and approved V2.806 implementation/evidence/limits; old facts retained only after exact archived-prefix hash match; unrelated scopes reused only after current hash match.','extracted_sources':[str(p) for p in changed]}
    host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    result['semantic']='current_session_extracted'
    for action in ['refresh','export']:
        print('Graphify '+action+' starting.',flush=True)
        with (work/('graphify-'+action+'.log')).open('w',encoding='utf-8') as out:
            try:
                run=subprocess.run([sys.executable,str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],stdout=out,stderr=out,timeout=55)
                result[action]='pass' if run.returncode==0 else 'failed'
            except subprocess.TimeoutExpired:result[action]='timeout_pending'
        print('Graphify '+action+': '+result[action],flush=True)
        if result[action]!='pass':break
except Exception as e:result['blocker']=str(e)
(work/'continuity-result.json').write_text(json.dumps(result,indent=2)+'\n')
print(json.dumps(result),flush=True)
