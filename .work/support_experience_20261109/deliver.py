from edit import *
import datetime, subprocess, sys, zipfile

name='PATCH_V2_807_Support_Experience';stage=WORK/name;archive=WORK/(name+'.zip')
desktop=Path.home()/'Desktop';vault=desktop/'ORDESK-Vault';setup=Path.home()/'Documents/Brain/00-Inbox/Graphify-Setup'
result={'desktop':'pending','docs':'pending','semantic':'pending','refresh':'not_run','export':'not_run'}
package=json.loads((WORK/'package-result.json').read_text())
assert hashlib.sha256(archive.read_bytes()).hexdigest()==package['zip_sha256']
assert not (desktop/name).exists() and not (desktop/archive.name).exists(),'Do not overwrite prior Desktop delivery'
shutil.copytree(stage,desktop/name);shutil.copy2(archive,desktop/archive.name)
with zipfile.ZipFile(desktop/archive.name) as z:
    assert len(z.namelist())==11
    for rel in z.namelist():assert z.read(rel)==(desktop/name/rel).read_bytes()
result['desktop']='copied_and_hash_verified'
print('Desktop package copied; eleven entries/bytes verified.',flush=True)

evidence='''
## V2.807 Support experience delivered locally - 9 November 2026, Codex
John approved map, three supplementary specs, technical Plan and final Tasks/GO PATCH (go patch jarvis). Main completed local implementation, required checks and Desktop PATCH_V2_807_Support_Experience folder/ZIP, NOT DEPLOYED. Canonical tasks/support-experience/plan.md and todo.md. Nine runtime/license files: support_calendar.php, system_support.php, helpers/system_support.php, helpers/support_calendar.php, assets/support_calendar.css, assets/support_calendar.js, assets/support_ui.css, assets/support_gantt.min.js, assets/support_gantt_LICENSE.txt; plus README/MANIFEST in 11-entry forward-slash ZIP. Requires verified V2.806 before hashes, existing workflow/calendar schema/config and existing Alpine 3.17.5 asset. No new SQL/schema/data/owner/permission changes or deployment/commit.
Framework Support UI/day panel, exact tentative start/end date handoff, allowlisted local return context and server-restored input/token on failure; success goes to existing authorized ticket receipt. Read-only public Gantt with 25-row filtered SQL pagination, actual stage counts, safe parent context, explicit cancellation, accessible list and escaped chart labels. Owner confirmation/publication/privacy guards preserved. Tailwind/daisyUI existing tooling reused; pinned Frappe Gantt 1.2.2 MIT integrity/source/options/license verified and locally hosted. Dedicated Support build uses explicit-candidate compiler API after CLI stalled; Audit/sidebar/Alpine fingerprints unchanged. Gantt UTF-8 punctuation regression caught and fixed by actual rendered-template assertion.
Evidence: three genuine RED failures before runtime edits; GREEN 147 isolated MariaDB assertions (41/46/60), five PHP + three JS + one inline syntax checks, chart adapter assertions and 185 parsed scoped CSS selectors, reproducible assets, original line endings, bounded task diff/security sweep and ZIP paths/bytes/hashes PASS. Groups 1-2 revision ccb9349c; affected group 3 revision 548099ba after final Gantt render/encoding tests. Evidence .work/support_experience_20261109/verification.json, green-1/2/3.json, patch.diff, baseline.json, package-result.json. Baseline backups _codex_backups/V2_807_Support_Experience_20261109/. ZIP SHA256 81d27da695a3a94a773e981f15729ef700ea1d70c59492ea6a3864b5e1262bf9.
Not verified: browser/UI/desktop/phone geometry and interaction, HTTP multipart transport, real hosting baseline/schema/config/owner/performance and actual live request/publication acceptance. Exact hosting unavailable/redirect cause remains UNKNOWN; no application/live DB reads/writes or deployment. Existing unrelated access-helper runtime DDL and old worktree deletions left outside scope. Owner compares before hashes/prior dependencies, manually uploads, checks source sentinel/cache versions/Last Modified/hard refresh and performs device/live acceptance. V2.803 remains last explicitly accepted working live evidence; newer local packages/screenshots do not establish live acceptance. Actual Graphify result is .work/support_experience_20261109/continuity-result.json; do not infer freshness from this note.
'''

def update(path,content):
    raw=path.read_bytes()
    relative=path.relative_to(vault if vault in path.parents else ROOT)
    dest=BACKUP/('vault' if vault in path.parents else 'docs')/relative
    assert not dest.exists(),'Continuity backup exists: '+str(dest)
    dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,dest)
    newline='\r\n' if b'\r\n' in raw else '\n'
    path.write_bytes(content.replace('\r\n','\n').replace('\n',newline).encode('utf-8'))

todo=ROOT/'tasks/support-experience/todo.md';text=todo.read_bytes().decode()
assert text.count('- [ ] T')==15
text=text.replace('Status: DRAFT - all tasks NOT STARTED; awaiting final Tasks/GO PATCH approval.','Status: APPROVED by John (go patch jarvis). Local implementation/checks/Desktop packaging completed; hosting/device/live acceptance pending.')
update(todo,text.replace('- [ ] T','- [x] T')+evidence)
plan=ROOT/'tasks/support-experience/plan.md';text=plan.read_bytes().decode().replace('Final Tasks/GO PATCH pending.','Final Tasks/GO PATCH approved; local delivery complete, live acceptance pending.')
update(plan,text+evidence)
for rel in ['CAPABILITY-MAP-support-experience.md','SPEC-support-calendar-experience.md','SPEC-support-intake-experience.md','SPEC-support-progress-gantt.md']:
    path=ROOT/rel;text=path.read_bytes().decode()
    text=text.replace('DRAFT awaiting final Tasks/GO PATCH.','APPROVED; V2.807 local delivery complete, live acceptance pending.').replace('DRAFT awaiting Tasks/GO PATCH.','APPROVED; V2.807 local delivery complete, live acceptance pending.')
    update(path,text+evidence)
changed={vault/'NEXT.md',vault/'plans/system-support-calendar-spec.md',vault/'00_INDEX.md'}
for path in changed:update(path,path.read_text(encoding='utf-8-sig')+evidence)
result['docs']='saved'
print('Approved task completion and honest local/live evidence saved to project docs and three exact vault notes.',flush=True)

try:
    mapped=json.loads((setup/'manifest.json').read_text(encoding='utf-8-sig'));project=next(p for p in mapped['projects'] if p['id']=='ordesk')
    vaults={v['id']:Path(v['root']) for v in mapped['vaults']}
    sources={vaults[scope['vault']]/rel for scope in project['noteScopes'] for rel in scope['paths']}
    assert changed.issubset(sources),'Exact changed noteScopes are not registered'
    host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'))
    verified_prefixes={}
    for path in sources:
        old_hash=host['source_hashes'].get(str(path))
        if path not in changed:
            assert hashlib.sha256(path.read_bytes()).hexdigest()==old_hash,'Unrelated semantic source drift: '+str(path)
            continue
        for folder in ['Docs_Support_Experience_Map_20261109','Docs_Support_Experience_Specs_20261109','Docs_Support_Experience_Plan_20261109','Docs_Support_Experience_Tasks_20261109']:
            candidate=ROOT/'_codex_backups'/folder/path.relative_to(vault)
            if candidate.exists() and hashlib.sha256(candidate.read_bytes()).hexdigest()==old_hash and path.read_bytes().startswith(candidate.read_bytes()):
                verified_prefixes[path]=candidate;break
        assert path in verified_prefixes,'Cannot prove append-only extracted prefix: '+str(path)
    shutil.copy2(host_path,BACKUP/'graphify-host-extraction.json')
    facts=[('delivery','V2.807 Support experience is locally verified and Desktop packaged, not deployed; requires verified V2.806 baseline and existing workflow/calendar/Alpine setup'),('flow','Approved framework Support UI reveals selected-day panel and exact tentative start/end; server-restored form/token and allowlisted local return preserve failures/retries and authorized ticket receipt'),('gantt','Read-only published project Gantt uses 25-row SQL pagination, actual grouped stage counts, safe parent context, cancelled labels and accessible list; chart labels escaped, no invented percentages or private draft/ticket payload'),('checks','RED before runtime changes; GREEN 147 isolated assertions in three groups; PHP/JS/inline syntax, reproducible assets, 185 scoped CSS selectors, unchanged Audit/sidebar/Alpine and eleven-entry ZIP bytes/hashes passed'),('limits','Browser/device/HTTP/app/live DB and hosting readiness/redirect cause/live acceptance unverified; owner must check before hashes, manually upload and accept; no SQL/owner/permission/data mutation or deployment')]
    history_prefixes=['## Support experience capability map -','## Support experience map approved; module specs drafted -','## Support experience specs approved; technical Plan drafted -','## Support experience technical Plan approved; final Tasks drafted -']
    for path in changed:
        lines=path.read_text(encoding='utf-8-sig').splitlines();start=next(i+1 for i,line in enumerate(lines) if line.startswith('## V2.807 Support experience delivered locally'))
        for suffix,label in facts:
            host['nodes'].append({'id':'support_experience_v2807_'+path.stem.replace('-','_')+'_'+suffix,'label':label,'file_type':'document','source_file':str(path),'source_location':f'L{start}-L{len(lines)}'})
        for index,prefix in enumerate(history_prefixes):
            match=next((i+1 for i,line in enumerate(lines) if line.startswith(prefix)),None)
            if match:host['nodes'].append({'id':'support_experience_v2807_'+path.stem.replace('-','_')+'_history_'+str(index),'label':'Historical Support experience map/spec/Plan/Tasks approval checkpoint, superseded by approved GO PATCH and locally verified V2.807 delivery; no live acceptance implied','file_type':'document','source_file':str(path),'source_location':f'L{match}-L{min(match+1,len(lines))}'})
        host['coverage'][str(path)]=len(lines)
    host['source_hashes']={str(path):hashlib.sha256(path.read_bytes()).hexdigest() for path in sources}
    host['session_extraction']={'author':'Codex','date':datetime.datetime.now(datetime.timezone.utc).isoformat(),'method':'Genuine current-session extraction of verified V2.807 implementation/evidence/limits and approval checkpoint history; older semantics retained only after exact backup-prefix hash match, unchanged sources reused only on exact current hash match.','extracted_sources':[str(path) for path in changed]}
    host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
    result['semantic']='current_session_extracted_with_verified_prefixes'
    for action in ['refresh','export']:
        print('Graphify '+action+' starting.',flush=True)
        with (WORK/('graphify-'+action+'.log')).open('w',encoding='utf-8') as output:
            try:
                run=subprocess.run([sys.executable,str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],stdout=output,stderr=output,timeout=50)
                result[action]='pass' if run.returncode==0 else 'failed_pending'
            except subprocess.TimeoutExpired:result[action]='timeout_pending'
        print('Graphify '+action+': '+result[action],flush=True)
except Exception as error:
    result['semantic_error']=str(error)
(WORK/'continuity-result.json').write_text(json.dumps(result,indent=2),encoding='utf-8')
print(json.dumps(result),flush=True)
