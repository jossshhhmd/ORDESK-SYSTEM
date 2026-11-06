from pathlib import Path
import datetime, hashlib, json, shutil, subprocess
ROOT=Path(r'C:\xampp\htdocs\monitoring_system'); VAULT=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault'); SETUP=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup'); WORK=ROOT/'.work/audit_profile_photo_spec'
BACKUP=ROOT/'_codex_backups'/('Photo_Centering_Tasks_'+datetime.datetime.now().strftime('%Y%m%d_%H%M%S'))
def sha(p): return hashlib.sha256(Path(p).read_bytes()).hexdigest()
def save(p, content):
    assert p.resolve().is_relative_to(VAULT.resolve())
    raw=p.read_bytes() if p.exists() else b''
    if p.exists():
        target=BACKUP/p.relative_to(VAULT); target.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(p,target)
    nl='\r\n' if b'\r\n' in raw else '\n'; p.parent.mkdir(parents=True,exist_ok=True)
    p.write_bytes((b'\xef\xbb\xbf' if raw.startswith(b'\xef\xbb\xbf') else b'')+content.replace('\r\n','\n').replace('\n',nl).encode('utf-8'))
spec=VAULT/'plans/audit-photo-centering-spec.md'; plan=VAULT/'plans/audit-photo-centering-plan.md'
save(spec,(ROOT/'SPEC-audit-photo-centering.md').read_text(encoding='utf-8')); save(plan,(ROOT/'tasks/audit-photo-centering/plan.md').read_text(encoding='utf-8'))
tasks=VAULT/'plans/audit-photo-centering-tasks.md'
save(tasks,(ROOT/'tasks/audit-photo-centering/todo.md').read_text(encoding='utf-8'))
nxt=VAULT/'NEXT.md'; content=nxt.read_text(encoding='utf-8-sig'); lines=content.splitlines()
found=[i for i,l in enumerate(lines) if l.startswith('- **6 Nov 2026 (Codex), AUDIT PHOTO CENTERING')]; assert len(found)==1
lines[found[0]]='- **6 Nov 2026 (Codex), AUDIT PHOTO CENTERING - SPEC/PLAN APPROVED; TASKS FOR REVIEW; NO APP PATCH.** John approved [[plans/audit-photo-centering-spec]] and [[plans/audit-photo-centering-plan]], explicitly photo-form-only rectangular preview removal. Checklist [[plans/audit-photo-centering-tasks]], canonical `tasks/audit-photo-centering/todo.md`: (1) backed-up crop-through-save slice in 3 runtime files plus isolated harness, (2) three bounded verification groups/sweep, (3) scoped Desktop package and handoff. Runtime scope helpers/audit_profile_photos.php, assets/audit_profile_photos.js/.css; existing per-input opt-out, circular drag/touch/keyboard/reset and exact square JPEG through existing POST. Global preview asset/endpoint/auth/storage unchanged. No tasks executed, runtime/app tests/SQL/package/deploy/commit this turn. Latest actual app V2.788 (Claude) local/package, recorded not deployed; hosting unknown. Next: John reviews checklist and authorizes implementation. Graph receipt `.work/audit_profile_photo_spec/centering_tasks_graph_receipt.json`.'
save(nxt,'\n'.join(lines)+'\n')
index=VAULT/'00_INDEX.md'; content=index.read_text(encoding='utf-8-sig'); lines=content.splitlines(); found=[i for i,l in enumerate(lines) if l.startswith('- 2026-11-06 (Codex): [[plans/audit-photo-centering-spec]]')]; assert len(found)==1
lines[found[0]]='- 2026-11-06 (Codex): [[plans/audit-photo-centering-spec]] + [[plans/audit-photo-centering-plan]] approved; [[plans/audit-photo-centering-tasks]] for review at `tasks/audit-photo-centering/todo.md`. Three tasks: crop/save, bounded checks, scoped package. Photo-form-only preview opt-out; no runtime patch. Latest app V2.788 local/package, hosting unknown.'
save(index,'\n'.join(lines)+'\n')
rule=VAULT/'rules/audit-profile-photos.md'; content=rule.read_text(encoding='utf-8-sig'); old='[[plans/audit-photo-centering-plan]] is for technical review, no tasks/implementation approval yet.'; assert old in content
content=content.replace(old,'John approved [[plans/audit-photo-centering-plan]]; [[plans/audit-photo-centering-tasks]] is the checklist for review. No implementation authorization or runtime patch yet.')
save(rule,content)
manifest_path=SETUP/'manifest.json'; manifest=json.loads(manifest_path.read_text(encoding='utf-8-sig')); project=next(p for p in manifest['projects'] if p['id']=='ordesk'); scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
BACKUP.mkdir(parents=True,exist_ok=True); shutil.copy2(manifest_path,BACKUP/'manifest.json')
relative='plans/audit-photo-centering-tasks.md'
if relative not in scope['paths']: scope['paths'].append(relative)
manifest_path.write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json'; host=json.loads(host_path.read_text(encoding='utf-8-sig')); shutil.copy2(host_path,BACKUP/'host-extraction.json')
changed=[spec,plan,tasks,nxt,rule]
summaries={
 'Result and architecture':'Reuse photo-form-only preview opt-out and one circular canvas; encode its exact square crop to the existing multipart POST, preserving server normalization.',
 'Exact file boundary':'Only shared photo helper, photo JS and photo CSS are proposed runtime edits, plus one isolated Node harness. Global file preview, endpoint and consumers are review-only.',
 'Frontend flow':'Delegated form-local state and generations control image decode, constrained pointer/keyboard crop, reset, exact square JPEG encode and one guarded native submission; no silent original fallback.',
 'Backend and security boundary':'Keep existing CSRF, effective-user authorization, image limits/GD normalization, private save/read, links and logs; no client crop coordinates or new schema/permissions.',
 'Dependency order and review checkpoints':'Check baseline then implement the connected markup/crop/save slice, verify lifecycle/security, and package sequentially in main session. Plan/tasks/implementation remain separate approval gates.',
 'Sweep list':'Review shared callers, preview selectors/handlers, reset and detached drawer lifecycle, keyboard/touch and fallback. Confirm global upload enhancer unchanged; record high-risk findings only.',
 'Verification: at most three scenario groups':'Isolated checks cover geometry, async/cancel/submit and shared-form/server regressions plus syntax/diff. No browser testing or implementation tests in this plan turn.',
 'Risks and mitigation':'Prevent preview/save mismatch and stale callbacks through common geometry and generations. Square images have no fixed-scale movement; real browser orientation/touch and hosting prerequisites remain owner acceptance.',
 'Delivery and status':'V2.788 is recorded local/package with hosting unknown. Later delivery uses backups, exact baseline hashes, three runtime files, README/manifest and ZIP; no SQL/deploy/commit.',
 'Next gate':'John approved the technical plan and photo-form-only opt-out. The scoped checklist awaits approval; no runtime patch or implementation authorization yet.',
}
task_summaries={
 'Task 1: Position and save the circular photo crop':'After checklist approval, back up/hash exact baseline and implement the connected shared photo crop/save flow in three runtime files plus one Node harness. Use photo-form-only opt-out; preserve existing endpoint/security and handle bounded geometry, async selection and native submission safely.',
 'Task 2: Verify the shared flow and scoped diff':'After Task 1, run three groups once per unchanged content: crop geometry, async/cancel/detached/submit failures, shared-form-only opt-out and server regressions. Check syntax/diff/line endings and global-preview hash; no browser/hosting acceptance claimed.',
 'Checkpoint: Before packaging':'Only package when focused checks pass, preview/export rectangles agree and global file-preview asset is unchanged; fix and rerun only affected checks on failure.',
 'Task 3: Deliver the scoped patch and continuity record':'After verification, deliver three runtime files plus Filipino README and manifest in a new Desktop folder/forward-slash ZIP with exact baseline hashes, asset sentinel/version and no SQL. Save actual checks and local/live limits to vault and Graphify; no deploy/commit.',
 'Current status and next action':'No tasks executed; no runtime/test/package/SQL change. V2.788 remains latest recorded app local/package, hosting unknown. John reviews checklist and authorizes implementation next.',
}
for path in changed:
    name=str(path); lines=path.read_text(encoding='utf-8-sig').splitlines(); prefix='codex_centering_plan_'+hashlib.sha256(name.encode()).hexdigest()[:10]; doc=prefix+'_doc'
    host['nodes']=[n for n in host['nodes'] if n.get('source_file')!=name]; host['edges']=[e for e in host['edges'] if e.get('source_file')!=name]
    host['nodes'].append(dict(id=doc,label=path.stem,file_type='document',source_file=name,source_location=f'L1-L{len(lines)}',contributor='Codex'))
    if path==plan:
        starts=[(0,'Audit photo centering technical plan is approved; separate checklist is for review, no runtime patch authorized.')]+[(i,summaries[l[3:]]) for i,l in enumerate(lines) if l.startswith('## ')]
    elif path==tasks:
        starts=[(0,'Scoped Audit photo centering task checklist is for John review; spec and plan approved, no tasks executed.')]+[(i,task_summaries[l[3:]]) for i,l in enumerate(lines) if l.startswith('## ')]
    else:
        # Current-session reviewed prose is retained as bounded section evidence, never assigned hashes without reading the source.
        starts=[(0,'Current reviewed '+path.stem+'; retain historical versus proposed and approved state as explicitly recorded.')]
        starts += [(i,l.replace('**','').lstrip('- ')) for i,l in enumerate(lines) if l.startswith('- **') or l.startswith('## ')]
    for pos,(start,label) in enumerate(starts):
        end=starts[pos+1][0] if pos+1<len(starts) else len(lines); loc=f'L{start+1}-L{end}'; nid=prefix+'_'+str(start)
        if path not in [plan,tasks]:
            body=' '.join(l.strip() for l in lines[start:end] if l.strip() and not l.startswith('```'))
            label=(label+' '+body)[:4200]
        host['nodes'].append(dict(id=nid,label=label,file_type='concept',source_file=name,source_location=loc,contributor='Codex'))
        host['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=loc))
    host['source_hashes'][name]=sha(path); host['coverage'][name]=len(lines)
drift=[f for f,h in host['source_hashes'].items() if not Path(f).exists() or sha(f)!=h]
host['session_extraction']=dict(assistant='Codex',date='2026-11-06',task='Approved photo centering plan and proposed checklist',changed_sources=[str(p) for p in changed],unreviewed_drift=drift)
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
receipt=dict(runtime_changed=False,spec_approved=True,plan_approved=True,tasks_created=True,tasks_approved=False,unreviewed_drift=drift,commands={})
python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
    r=subprocess.run([str(python),str(SETUP/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=55)
    (WORK/('centering_tasks_graph_'+action+'.log')).write_text(r.stdout+'\n'+r.stderr,encoding='utf-8'); receipt['commands'][action]=r.returncode; print(action,'exit',r.returncode,flush=True)
(WORK/'centering_tasks_graph_receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print('Saved approved plan, proposed checklist and shared checkpoint; no runtime patch.')
