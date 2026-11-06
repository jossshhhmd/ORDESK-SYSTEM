from pathlib import Path
import datetime, hashlib, json, shutil, subprocess, zipfile

ROOT=Path(r'C:\xampp\htdocs\monitoring_system'); WORK=ROOT/'.work/photo_centering_v2789'
VAULT=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault'); SETUP=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
NAME='PATCH_V2_789_Audit_Photo_Centering'; OUT=Path(r'C:\Users\John Joshua\Desktop\Codex')/NAME
BACKUP=ROOT/'_codex_backups/V2_789_Audit_Photo_Centering_20261106'
FILES=['helpers/audit_profile_photos.php','assets/audit_profile_photos.js','assets/audit_profile_photos.css']
baseline=json.loads((WORK/'baseline.json').read_text()); sha=lambda p:hashlib.sha256(Path(p).read_bytes()).hexdigest()
if (WORK/'delivery_receipt.json').exists() and (WORK/'graph_receipt.json').exists():
    graph=json.loads((WORK/'graph_receipt.json').read_text())
    assert graph['commands'].get('export')=='TIMEOUT', 'Resume only the timed-out graph export'
    python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
    result=subprocess.run([str(python),str(SETUP/'graphify_project.py'),'export','ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=180)
    (WORK/'graph_export_retry.log').write_text(result.stdout+'\n'+result.stderr,encoding='utf-8')
    graph['commands']['export_retry']=result.returncode
    (WORK/'graph_receipt.json').write_text(json.dumps(graph,indent=2)+'\n',encoding='utf-8')
    print('Export retry:',result.returncode,flush=True)
    raise SystemExit(result.returncode)
assert not OUT.exists() and not OUT.with_suffix('.zip').exists(), 'Never overwrite earlier delivery'
for f in baseline:
    if f not in FILES: assert sha(ROOT/f)==baseline[f]['sha256'], 'Unexpected dependency drift: '+f
for f in FILES: assert sha(BACKUP/f)==baseline[f]['sha256'], 'Backup mismatch'
OUT.mkdir(parents=True)
records=[]
for f in FILES:
    dst=OUT/f; dst.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(ROOT/f,dst)
    records.append(dict(path=f,action='replace',bytes=dst.stat().st_size,before_sha256=baseline[f]['sha256'],sha256=sha(dst)))
manifest=dict(patch='V2.789',author='Codex',date='2026-11-06',requires='V2.788 exact compatible hashes',sql=False,hosting_baseline_verified=False,files=records,
              unchanged_dependencies=[dict(path=f,sha256=baseline[f]['sha256']) for f in baseline if f not in FILES])
(OUT/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
table='\n'.join('| '+x['path']+' | '+x['before_sha256']+' | '+x['sha256']+' |' for x in records)
readme='''# V2.789 - Audit profile picture centering

Kailangan muna: V2.788 Audit Profile Photos, tugma sa exact before/dependency hashes sa manifest.json. Tugma ang local baseline sa naunang V2.788 Desktop package; HINDI pa verified ang hosting baseline. Kapag may hash mismatch, STOP: huwag i-overwrite; i-reconcile muna ang installed files.
Walang SQL, bagong dependency, config o permission change. Hindi ito deployed.

## Ano ang naayos
Sa shared Audit profile-picture form LANG inalis ang rectangular Selected file preview. May isang circular crop editor: drag/touch o arrow keys (Shift = mas malaking galaw), Reset position, Save Picture at Cancel. Ang piniling crop mismo ang ise-save. Pareho sa TC View Profile (drawer/direct page) at sariling Audit Profile Settings. Ibang upload previews ay nananatili.
Square images ay centered na at walang pan room sa fixed scale; walang zoom/rotation. Para baguhin ang na-save nang crop, piliin ulit ang source file. Hindi iniimbak ang original photo.

## Eksaktong laman / saan ilalagay
- helpers/audit_profile_photos.php -> helpers/ sa project root
- assets/audit_profile_photos.js -> assets/
- assets/audit_profile_photos.css -> assets/
- README.md at manifest.json -> instructions/evidence lamang; huwag i-upload sa app

## Backup at upload
1. I-download at i-backup muna ang tatlong existing hosting files at unchanged dependency files. Ihambing ang SHA256 sa manifest bago mag-upload. Halimbawa sa downloaded file: Get-FileHash -Algorithm SHA256 -LiteralPath '<downloaded-file>'.
2. Kung eksaktong compatible, i-upload ang tatlong runtime files sa parehong relative folders. I-upload ang JS/CSS bago ang helper para available na ang bagong assets kapag tinawag. Walang automatic deployment mula sa package na ito.
3. Panatilihin ang dating V2.788 PHP GD/JPEG/WebP at writable private-store prerequisites. Hindi binago ang php.ini o hosting configuration.

## Paano i-verify sa live (owner)
View Page Source sa Audit Directory/Profile: hanapin patch-v2.789-photo-centering at assets/audit_profile_photos.js?v=2.789 / .css?v=2.789. Tingnan ang Last Modified ng tatlong files at mag-hard refresh. Nananatili ang dating V2.788 sentinel bilang base capability marker.
Piliin ang portrait/landscape image, i-position sa bilog, Save, saka tingnan ang avatar; Cancel ay hindi dapat magpalit ng saved photo. Tingnan din na may preview pa rin ang ibang upload forms. Owner acceptance ito; HINDI ko pinatakbo ang browser/live tests.

## Lokal na checks / limitasyon
PASS: PHP/JS syntax; 3 isolated Node groups (crop geometry, async/cancel/failure/submit, scoped shared-form/server/global-preview regressions); existing PHP GD suite 28 pass / 0 fail. Initial PHP run had session-path warning; clean rerun used a writable workspace session folder. Targeted diff/line endings checked, global preview/endpoint/callers unchanged by hash.
Hindi verified: browser/rendered desktop/phone UI, actual image encoder/pointer behavior, real HTTP/DB save, Apache/hosting GD/private store, hosting upload/restore/live acceptance. Synthetic checks are not proof of browser or live behavior.

## Hashes (bago -> package)
| File | Before SHA256 | Package SHA256 |
|---|---|---|
'''+table+'''

## Rollback
Ibalik ang tatlong compatible pre-upload backups sa parehong folders at hard refresh. Walang SQL rollback. Ang photo na na-save habang ginagamit ang patch ay hindi awtomatikong maibabalik sa dating photo; reselect/reupload ang source kung kailangan. Local source backups: _codex_backups/V2_789_Audit_Photo_Centering_20261106/.
'''
(OUT/'README.md').write_text(readme,encoding='utf-8')
expected=set(FILES+['README.md','manifest.json'])
with zipfile.ZipFile(OUT.with_suffix('.zip'),'x',zipfile.ZIP_DEFLATED) as z:
    for f in sorted(expected): z.write(OUT/f,f)
with zipfile.ZipFile(OUT.with_suffix('.zip')) as z:
    assert set(z.namelist())==expected and all('\\' not in n for n in z.namelist())
    assert z.testzip() is None
    for f in FILES: assert hashlib.sha256(z.read(f)).hexdigest()==sha(ROOT/f)==sha(OUT/f)
receipt=dict(patch='V2.789',folder=str(OUT),zip=str(OUT.with_suffix('.zip')),zip_sha256=sha(OUT.with_suffix('.zip')),entries=sorted(expected),runtime_files=records,package_verified=True,
             checks=dict(node_groups=3,php_regressions_passed=28,php_regressions_failed=0,php_js_syntax='PASS',diff_newlines='PASS',global_preview_unchanged=True),deployed=False)
(WORK/'delivery_receipt.json').write_text(json.dumps(receipt,indent=2)+'\n')
print('Package verified:',OUT.with_suffix('.zip'),flush=True)

def save(p,text):
    raw=p.read_bytes() if p.exists() else b''
    if p.exists():
        target=BACKUP/'docs'/('vault' if p.is_relative_to(VAULT) else 'workspace')/p.relative_to(VAULT if p.is_relative_to(VAULT) else ROOT)
        target.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(p,target)
    nl='\r\n' if b'\r\n' in raw else '\n';p.parent.mkdir(parents=True,exist_ok=True)
    p.write_bytes((b'\xef\xbb\xbf' if raw.startswith(b'\xef\xbb\xbf') else b'')+text.replace('\r\n','\n').replace('\n',nl).encode('utf-8'))

todo=ROOT/'tasks/audit-photo-centering/todo.md';text=todo.read_text(encoding='utf-8').replace('Status: FOR JOHN\'S REVIEW. Codex, 6 November 2026.','Status: APPROVED AND IMPLEMENTED LOCALLY, V2.789. Codex, 6 November 2026.').replace('No runtime patch authorized yet.','John authorized implementation; V2.789 is local/Desktop packaged, not deployed.').replace('- [ ]','- [x]')
text=text[:text.index('## Current status and next action')]+'''## Current status and next action
John approved the checklist and requested implementation. Tasks 1-3 complete locally: 3 runtime files, isolated Node harness, syntax/diff/newline/hash checks and 28 existing PHP assertions pass. Desktop/Codex/PATCH_V2_789_Audit_Photo_Centering folder/ZIP verified (3 runtime + README/manifest), requires exact V2.788-compatible baseline; no SQL or deployment. Initial PHP session-path warning resolved by writable workspace session path. Browser/phone/real HTTP/DB/hosting/restore acceptance unverified. Owner checks baseline/backups/manual upload next. Actual graph outcome: .work/photo_centering_v2789/graph_receipt.json; no freshness claim unless refresh/export pass.
''';save(todo,text)
spec=ROOT/'SPEC-audit-photo-centering.md';text=spec.read_text(encoding='utf-8').replace('Phase: Specify and technical plan approved; scoped task checklist for review. Application patch still requires later approval.','Phase: Spec, plan and checklist approved; V2.789 implemented locally/Desktop packaged, not deployed.').replace('Scoped task checklist is next for review; no runtime patch is approved yet.','Checklist and implementation approved; local V2.789 delivers the scoped requirements, browser/live acceptance unverified.');save(spec,text)
plan=ROOT/'tasks/audit-photo-centering/plan.md';text=plan.read_text(encoding='utf-8').replace("Scoped checklist: tasks/audit-photo-centering/todo.md, for John's review. No application edits or implementation authorization yet.",'Scoped checklist approved; implementation completed locally as V2.789. See todo.md for actual checks, package and limits.');text=text[:text.index('## Next gate')]+'''## Implementation checkpoint
Spec/plan/checklist and implementation were approved by John. V2.789 local/Desktop packaged; scoped Node groups, 28 PHP regressions, syntax/diff/hash checks pass. No SQL/deploy; owner browser/phone/hosting acceptance remains unverified. See todo.md and vault plans/V2.789-audit-photo-centering.md.
''';save(plan,text)

note=VAULT/'plans/V2.789-audit-photo-centering.md'
patch_note='''# V2.789 - Audit photo centering

Author: Codex, 6 November 2026. John approved SDD spec, plan, checklist and implementation. LOCAL / DESKTOP PACKAGED; NOT DEPLOYED. Hosting baseline unknown.

## Requirement and scope
Remove rectangular Selected file preview only from shared Audit photo uploads; keep every other global preview. Drag/touch/keyboard positioning in the remaining circle, Reset position, Save exact crop and Cancel. Both TC View Profile (drawer/direct) and linked Audit self-settings share the form. No zoom/rotation; square sources have no pan room, previously saved crops need source reselection.

## Exact changes and dependencies
helpers/audit_profile_photos.php: aph_form_html opts out with data-ordesk-file-preview="off", accessible 512px canvas and controls; aph_assets adds patch-v2.789-photo-centering and ?v=2.789.
assets/audit_profile_photos.js: one form-local crop source, clamped pointer/keyboard geometry, generation by state identity, stale/detached guards, Cancel/reset, safe JPEG/File encode then guarded native POST. No original-file fallback on conversion failure. Existing avatar fallback retained.
assets/audit_profile_photos.css: scoped circle, touch action, grab/focus/control layout.
No endpoint, security/permission, schema, data migration, SQL or config changes. Global preview, endpoint and consumer hashes unchanged. Exact before-hashes match V2.788 Desktop package; hosting compatibility unverified. Backup: _codex_backups/V2_789_Audit_Photo_Centering_20261106/.

## Checks and review evidence
PASS: 3 isolated Node scenario groups (geometry/reset/direction/clamps; async selection/Cancel/detach/encode failure/guarded submit; scoped form/callers/global-preview and server-function immutability). PHP GD suite: 28 pass / 0 fail. Initial session.save_path permission warning; clean rerun with workspace sessions. PHP lint and both JS syntax checks pass; baseline-to-working diffs reviewed and LF preserved. Diff: helper +6/-4, JS +105/-26, CSS +7/-2. Tests: tasks/audit-photo-centering/centering.test.cjs; work receipts in .work/photo_centering_v2789/.
Sweep found duplicate preview only through generic enhancer: reused its existing per-input opt-out. Fixed stale async result and original-file fallback locally in the shared photo flow. Larger/permission/schema/payment/delete findings: none identified in the scoped review; no broad security audit claimed.

## Package and owner acceptance
Desktop/Codex/PATCH_V2_789_Audit_Photo_Centering folder + ZIP. Exactly helpers/audit_profile_photos.php, assets/audit_profile_photos.js, assets/audit_profile_photos.css, README.md, manifest.json. Archive entries, forward slashes, source/folder/ZIP hashes verified. Requires exact compatible V2.788 before/dependency hashes, backup first, manual upload by John. README has placement, sentinel/version/Last Modified/hard refresh and rollback instructions; no SQL.
NOT verified: rendered browser/desktop/phone, actual pointer/touch/image encoding, HTTP/real-role/DB save, Apache/hosting GD/private store, actual hosting baseline/upload/restore/live acceptance. Existing GD/private-store prerequisites remain. Local synthetic checks are not live acceptance.

## Continuation
Code/package work complete locally. Next: owner verifies baseline hashes, backs up hosting files, manually uploads and accepts UI/save behavior. No deploy/commit. Shared spec/plan/tasks updated. Graph receipt .work/photo_centering_v2789/graph_receipt.json records actual refresh/export outcome.
''';save(note,patch_note)
copies=[(spec,'plans/audit-photo-centering-spec.md'),(plan,'plans/audit-photo-centering-plan.md'),(todo,'plans/audit-photo-centering-tasks.md')]
for src,dst in copies:save(VAULT/dst,src.read_text(encoding='utf-8'))
nxt=VAULT/'NEXT.md';text=nxt.read_text(encoding='utf-8-sig');lines=text.splitlines();found=[i for i,l in enumerate(lines) if l.startswith('- **6 Nov 2026 (Codex), AUDIT PHOTO CENTERING')];assert len(found)==1
lines[found[0]]='- **V2.789 (6 Nov 2026, Codex): AUDIT PHOTO CENTERING - LOCAL / DESKTOP PACKAGED; NOT DEPLOYED.** [[plans/V2.789-audit-photo-centering]]. Spec/plan/checklist/implementation approved. Photo-form-only preview opt-out, circle drag/touch/keyboard/reset and exact crop JPEG save; 3 runtime files, global preview/endpoint/auth/storage unchanged, no SQL. Desktop/Codex/PATCH_V2_789_Audit_Photo_Centering folder/ZIP (3 runtime + README/manifest); exact V2.788-compatible before-hashes match local prior package; hosting unknown. PASS 3 isolated Node groups, 28 PHP regressions, syntax/diff/LF/hash/archive checks; initial session warning resolved by workspace test sessions. No browser/phone/HTTP/real DB/hosting/upload/restore acceptance. Owner baseline/backups/manual upload next. Scoped todo complete; receipt .work/photo_centering_v2789/graph_receipt.json.';save(nxt,'\n'.join(lines)+'\n')
index=VAULT/'00_INDEX.md';text=index.read_text(encoding='utf-8-sig');lines=text.splitlines();found=[i for i,l in enumerate(lines) if l.startswith('- 2026-11-06 (Codex): [[plans/audit-photo-centering-spec]]')];assert len(found)==1
lines[found[0]]='- 2026-11-06 (Codex): [[plans/V2.789-audit-photo-centering]] local/Desktop packaged; approved SDD crop implemented in 3 runtime files. Preview opt-out only for Audit photo form, global previews unchanged. Three Node groups/28 PHP regressions/lint/package checks pass; browser/hosting unverified. [[plans/audit-photo-centering-tasks]] completed.';save(index,'\n'.join(lines)+'\n')
rule=VAULT/'rules/audit-profile-photos.md';text=rule.read_text(encoding='utf-8-sig');old='John approved [[plans/audit-photo-centering-plan]]; [[plans/audit-photo-centering-tasks]] is the checklist for review. No implementation authorization or runtime patch yet.';assert old in text
save(rule,text.replace(old,'John approved the plan, checklist and implementation; [[plans/V2.789-audit-photo-centering]] delivers local/package crop positioning. Only the shared Audit photo picker opts out; global upload previews remain. No SQL/permission change or deployment; browser/hosting acceptance unverified.'))
appended=[]
for relative in ['modules/system-admin-users.md','reference/patch-history.md']:
    p=VAULT/relative;prior=p.read_text(encoding='utf-8-sig');appended.append((p,sha(p),len(prior.splitlines())))
    save(p,prior+'\n\n## V2.789 - 6 November 2026 (Codex)\n[[plans/V2.789-audit-photo-centering]]: Audit photo-only preview opt-out + circular positioning/saved crop; 3 runtime files, no SQL. Local/Desktop packaged, 3 Node groups + 28 PHP regressions/lint/hash checks pass. Browser/hosting unverified; not deployed.\n')

# Extract current-session changed note sections; preserve other sources only by exact hash.
manifest_path=SETUP/'manifest.json';m=json.loads(manifest_path.read_text(encoding='utf-8-sig'));project=next(p for p in m['projects'] if p['id']=='ordesk');scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
shutil.copy2(manifest_path,BACKUP/'graph-manifest-before.json')
if 'plans/V2.789-audit-photo-centering.md' not in scope['paths']:scope['paths'].append('plans/V2.789-audit-photo-centering.md')
manifest_path.write_text(json.dumps(m,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'));shutil.copy2(host_path,BACKUP/'host-before.json')
for p,prior_hash,prior_lines in appended:
    name=str(p)
    if name not in host['source_hashes']:continue
    if host['source_hashes'][name]!=prior_hash:continue
    total=len(p.read_text(encoding='utf-8-sig').splitlines());prefix='codex_v2789_append_'+hashlib.sha256(name.encode()).hexdigest()[:10];doc=prefix+'_doc';nid=prefix+'_entry';loc=f'L{prior_lines+1}-L{total}'
    host['nodes'].append(dict(id=doc,label='V2.789 appended module/history evidence',file_type='document',source_file=name,source_location=loc,contributor='Codex'))
    host['nodes'].append(dict(id=nid,label='Codex V2.789 adds Audit-photo-only opt-out and exact circular crop save in three runtime files, no SQL. Local/Desktop packaged; three Node groups and 28 PHP regressions/lint/hash checks pass. Hosting/browser unverified, not deployed.',file_type='concept',source_file=name,source_location=loc,contributor='Codex'))
    host['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=loc))
    host['source_hashes'][name]=sha(p);host['coverage'][name]=total
changed=[note,nxt,rule,*[VAULT/dst for _,dst in copies]]
facts={
 'Requirement and scope':'John approved photo-form-only duplicate preview removal and before-Save circle positioning for TC/self; no zoom or rotation, square images have no movement.',
 'Exact changes and dependencies':'Three runtime files implement scoped opt-out, accessible crop canvas, event geometry/lifecycle and exact JPEG submit; server/global preview immutable. Before-hashes match V2.788 package, hosting unknown.',
 'Checks and review evidence':'Three synthetic Node groups and 28 PHP regressions plus syntax/diff/newline/hash checks pass; session-path warning resolved by isolated writable sessions. Sweep fixes stale callbacks and unsafe original fallback.',
 'Package and owner acceptance':'Desktop/Codex V2.789 ZIP/folder has exactly three runtime files, README and manifest; forward-slash entries and hashes verified. Browser/phone/actual HTTP/DB/hosting/upload/restore unverified.',
 'Continuation':'Local work complete; owner checks hosting baseline and backup then manual upload/acceptance. No deployment or commit. Graph receipt is authoritative for refresh/export.'
}
for path in changed:
    name=str(path);lines=path.read_text(encoding='utf-8-sig').splitlines();prefix='codex_v2789_'+hashlib.sha256(name.encode()).hexdigest()[:10];doc=prefix+'_doc'
    host['nodes']=[n for n in host['nodes'] if n.get('source_file')!=name];host['edges']=[e for e in host['edges'] if e.get('source_file')!=name]
    host['nodes'].append(dict(id=doc,label=path.stem,file_type='document',source_file=name,source_location=f'L1-L{len(lines)}',contributor='Codex'))
    starts=[(0,'V2.789 current photo-centering handoff: SDD and implementation approved, local/package complete; hosting and browser unverified.')]
    for i,line in enumerate(lines):
        if line.startswith('## '):starts.append((i,facts.get(line[3:],line[3:])))
        elif path==nxt and line.startswith('- **'):starts.append((i,line.replace('**','').lstrip('- ')))
    for pos,(start,label) in enumerate(starts):
        end=starts[pos+1][0] if pos+1<len(starts) else len(lines);loc=f'L{start+1}-L{end}';nid=prefix+'_'+str(start)
        if path!=note:label=(label+' '+' '.join(l.strip() for l in lines[start:end] if l.strip() and not l.startswith('```')))[:6000]
        host['nodes'].append(dict(id=nid,label=label,file_type='concept',source_file=name,source_location=loc,contributor='Codex'))
        host['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=loc))
    host['source_hashes'][name]=sha(path);host['coverage'][name]=len(lines)
drift=[f for f,h in host['source_hashes'].items() if not Path(f).exists() or sha(f)!=h]
host['session_extraction']=dict(assistant='Codex',date='2026-11-06',task='V2.789 photo crop implementation',changed_sources=[str(p) for p in changed],unreviewed_drift=drift)
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
graph=dict(patch='V2.789',unreviewed_drift=drift,commands={});python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
    try:
        r=subprocess.run([str(python),str(SETUP/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=55)
        graph['commands'][action]=r.returncode;(WORK/('graph_'+action+'.log')).write_text(r.stdout+'\n'+r.stderr,encoding='utf-8')
    except subprocess.TimeoutExpired:graph['commands'][action]='TIMEOUT'
    print(action,graph['commands'][action],flush=True)
(WORK/'graph_receipt.json').write_text(json.dumps(graph,indent=2)+'\n',encoding='utf-8')
print('Vault/checkpoint saved; package complete; graph receipt saved.',flush=True)
