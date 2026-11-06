from pathlib import Path
import datetime, hashlib, json, shutil, subprocess

ROOT = Path(r'C:\xampp\htdocs\monitoring_system')
VAULT = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
SETUP = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
WORK = ROOT / '.work/audit_profile_photo_spec'
BACKUP = ROOT / '_codex_backups' / ('Photo_Centering_Spec_' + datetime.datetime.now().strftime('%Y%m%d_%H%M%S'))
def sha(p): return hashlib.sha256(Path(p).read_bytes()).hexdigest()
def save(p, text):
    assert p.resolve().is_relative_to(VAULT.resolve())
    raw = p.read_bytes() if p.exists() else b''
    if p.exists():
        b = BACKUP / p.relative_to(VAULT); b.parent.mkdir(parents=True, exist_ok=True); shutil.copy2(p, b)
    nl = '\r\n' if b'\r\n' in raw else '\n'
    p.parent.mkdir(parents=True, exist_ok=True)
    p.write_bytes((b'\xef\xbb\xbf' if raw.startswith(b'\xef\xbb\xbf') else b'') + text.replace('\r\n','\n').replace('\n',nl).encode('utf-8'))

spec = VAULT / 'plans/audit-photo-centering-spec.md'
save(spec, (ROOT / 'SPEC-audit-photo-centering.md').read_text(encoding='utf-8'))
nxt = VAULT / 'NEXT.md'
checkpoint = '- **6 Nov 2026 (Codex), AUDIT PHOTO CENTERING - SPEC DRAFT FOR REVIEW; NO APP PATCH.** [[plans/audit-photo-centering-spec]], canonical `SPEC-audit-photo-centering.md`. John requests removal of rectangular selected-file preview and user centering of the remaining circular photo. Proposed: scoped existing preview opt-out; drag/touch + keyboard position, Reset position, save the actual crop, same TC/self shared form; no zoom/rotation or edit of stored original. No plan/tasks/runtime edits yet. Sources: helpers/audit_profile_photos.php, assets/audit_profile_photos.js/.css, audit_profile_photo.php, assets/ordesk-file-preview.js; consumers audit_directory.php/profile.php/cards. Latest actual app remains V2.788 (Claude) local/Desktop packaged, recorded not deployed; screenshot is not hosting version evidence. Read-only source inspection only; no browser/tests/config/data/schema/permission change. Next: John reviews spec -> later separate plan -> tasks -> implementation. Graph receipt `.work/audit_profile_photo_spec/centering_graph_receipt.json`.'
text = nxt.read_text(encoding='utf-8-sig'); marker = '## Latest actual state (updated 3 Nov 2026, Claude)'
assert marker in text and 'V2.788' in text
save(nxt, text.replace(marker, marker+'\n\n'+checkpoint,1))
index = VAULT / '00_INDEX.md'; text = index.read_text(encoding='utf-8-sig'); marker = '# ORDESK Vault - INDEX (basahin ito LANG muna)'
assert marker in text
save(index, text.replace(marker, marker+'\n\n- 2026-11-06 (Codex): [[plans/audit-photo-centering-spec]] draft for review: remove duplicate rectangular photo preview; position and save circular crop. No implementation/plan/tasks; latest app V2.788 local/package, hosting unverified.\n',1))
rule = VAULT / 'rules/audit-profile-photos.md'
save(rule, rule.read_text(encoding='utf-8-sig')+'\n## Follow-up request: photo centering (6 November 2026, Codex)\nJohn requests removal of the duplicate rectangular preview and user centering in the circular photo. [[plans/audit-photo-centering-spec]] is a new draft, not approved yet; prior no-crop scope awaits this explicit extension approval. Latest actual app is V2.788 per NEXT (Claude local/package, recorded not deployed); earlier V2.787/no-app statements above are historical pre-implementation evidence. No runtime or permission change this turn.\n')

receipt = dict(runtime_changed=False, spec_approved=False, saved=[str(p) for p in [spec,nxt,index,rule]], commands={})
manifest_path = SETUP/'manifest.json'; manifest = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id']=='ordesk')
scope = next(s for s in project['noteScopes'] if s['vault']=='ordesk')
BACKUP.mkdir(parents=True,exist_ok=True); shutil.copy2(manifest_path,BACKUP/'manifest.json')
if 'plans/audit-photo-centering-spec.md' not in scope['paths']: scope['paths'].append('plans/audit-photo-centering-spec.md')
manifest_path.write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
host_path = Path(project['graphRoot'])/'semantic/host-extraction.json'
host = json.loads(host_path.read_text(encoding='utf-8-sig')); shutil.copy2(host_path,BACKUP/'host-extraction.json')
# Current-session extraction of the inspected changed notes; retain other notes only with exact source hashes.
changed = [spec,nxt,rule]
facts = {
 'Objective':'Remove the duplicate rectangular photo preview; use the circular preview to choose the saved crop.',
 'Assumptions for approval':'Proposed centering means repositioning before explicit Save, for TC and self forms; no zoom, rotation or editing a stored source.',
 'Verified baseline and sources':'V2.788 is recorded local/package, hosting unknown. Shared preview opt-out exists; current client and server automatically center-crop.',
 'Required behavior and success criteria':'Single circular editor with constrained mouse/touch/keyboard positioning and reset. Persist the same crop; invalidate stale async selection, retain saved image on Cancel/failure and preserve security.',
 'Tech stack and project structure':'Reuse PHP/MySQLi, vanilla JS/CSS, Canvas, shared photo forms and current endpoint without new schema/dependency; separate later plan and tasks.',
 'Code style':'Preserve line endings and aph conventions; use existing data-ordesk-file-preview opt-out and delegated form lookup.',
 'Commands for the later implementation':'Listed PHP/JS syntax, GD regression and scoped Git checks are future implementation commands, not spec-turn test results.',
 'Testing strategy':'Three bounded groups cover crop geometry, asynchronous selection lifecycle, and shared-form/server regressions; browser acceptance remains unverified.',
 'Boundaries':'Preserve security and private storage, backups/checks/package requirements; require separate SDD approvals; no deploy/commit/global preview change or extra features.',
 'Open approval points':'John must approve proposed before-Save positioning, no zoom/rotation and both photo entry points before planning.'
}
for p in changed:
    filename=str(p); lines=p.read_text(encoding='utf-8-sig').splitlines()
    host['nodes']=[n for n in host['nodes'] if n.get('source_file')!=filename]
    host['edges']=[e for e in host['edges'] if e.get('source_file')!=filename]
    prefix='codex_centering_'+hashlib.sha256(filename.encode()).hexdigest()[:10]; doc=prefix+'_doc'
    host['nodes'].append(dict(id=doc,label=p.stem,file_type='document',source_file=filename,source_location=f'L1-L{len(lines)}',contributor='Codex'))
    if p==spec:
        starts=[(0,'New photo centering specification is a draft; no application patch or later SDD phase authorized.')]+[(i,facts[l[3:]]) for i,l in enumerate(lines) if l.startswith('## ')]
    else:
        starts=[(0,'Shared evidence preserves historical approved photo work; latest actual patch is recorded V2.788 local/package, hosting unknown; new crop extension is draft-only.')]
        starts += [(i,l.replace('**','').lstrip('- ')) for i,l in enumerate(lines) if l.startswith('- **') or l.startswith('## ')]
        if p==rule: starts.append((len(lines)-3,'New photo centering request is pending spec approval; earlier no-crop and pre-V2.788 statements are historical.'))
    starts=sorted(dict(starts).items())
    for pos,(start,fact) in enumerate(starts):
        end=starts[pos+1][0] if pos+1<len(starts) else len(lines); loc=f'L{start+1}-L{end}'; nid=prefix+'_'+str(start)
        host['nodes'].append(dict(id=nid,label=fact,file_type='concept',source_file=filename,source_location=loc,contributor='Codex'))
        host['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=filename,source_location=loc))
    host['source_hashes'][filename]=sha(p); host['coverage'][filename]=len(lines)
drift=[f for f,h in host['source_hashes'].items() if not Path(f).exists() or sha(f)!=h]
host['session_extraction']=dict(assistant='Codex',date='2026-11-06',task='Photo centering draft spec',changed_sources=[str(p) for p in changed],unreviewed_drift=drift)
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
receipt['unreviewed_drift']=drift
python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
    r=subprocess.run([str(python),str(SETUP/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=55)
    (WORK/('centering_graph_'+action+'.log')).write_text(r.stdout+'\n'+r.stderr,encoding='utf-8');receipt['commands'][action]=r.returncode
    print(action,'exit',r.returncode,flush=True)
(WORK/'centering_graph_receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print('Saved specification/checkpoint. Unreviewed graph source drift:',len(drift))
