from pathlib import Path
import hashlib, json, shutil, subprocess, os

root=Path.cwd(); work=root/'.work/stock_mail_v2751'
desktop=Path(r'C:\Users\John Joshua\Desktop')
vault=desktop/'ORDESK-Vault'
name='PATCH_V2_751_Stock_Manager_Notifications'
stage=work/name; archive=work/(name+'.zip')
for destination in [desktop/name,desktop/(name+'.zip')]:
    if destination.exists(): raise RuntimeError('Delivery exists; refusing overwrite: '+str(destination))

backup=root/'_codex_backups/V2.751_20261030/vault'
def append_note(relative, text):
    path=vault/relative
    before=path.read_bytes()
    saved=backup/relative; saved.parent.mkdir(parents=True,exist_ok=True)
    if not saved.exists(): saved.write_bytes(before)
    newline='\r\n' if b'\r\n' in before else '\n'
    assert '## V2.751 - Stock Control to Manager notifications' not in before.decode('utf-8-sig'), 'Already updated '+relative
    path.write_bytes(before+('\n\n'+text.strip()+'\n').replace('\n',newline).encode('utf-8'))

note_relative='plans/V2.751-stock-manager-notifications.md'
note=vault/note_relative
if note.exists(): raise RuntimeError('Task note exists')
note.write_bytes((work/'V2.751-stock-manager-notifications.md').read_bytes())
summary='''## V2.751 - Stock Control to Manager notifications
30 October 2026: local checked; NOT DEPLOYED. Separate configured Gmail recipient, existing pending bell plus stable own-approval confirmation, shared post-commit create/full-partial approval mail (including Telegram), safe SMTP failure, one attempt/no retry. Login/permissions/schema unchanged. Seven runtime lint and three isolated database-mock/loopback-STARTTLS groups passed; actual Gmail/DB/browser/Telegram/hosting unverified. Desktop PATCH_V2_751_Stock_Manager_Notifications folder + ZIP (11 entries); no SQL/secrets. Compare before hashes with live before upload; last confirmed-live status unchanged. Requirements, exact files, backup, evidence, rollback and owner next step: [[plans/V2.751-stock-manager-notifications]].'''
for relative in ['modules/stock-requests-inventory.md','modules/notifications.md','NEXT.md','00_INDEX.md','reference/patch-history.md']:
    append_note(relative,summary)

shutil.copytree(stage,desktop/name)
shutil.copy2(archive,desktop/archive.name)
for p in stage.rglob('*'):
    if p.is_file(): assert p.read_bytes()==(desktop/name/p.relative_to(stage)).read_bytes()
assert archive.read_bytes()==(desktop/archive.name).read_bytes()

setup=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
manifest_path=setup/'manifest.json'
manifest=json.loads(manifest_path.read_text(encoding='utf-8-sig'))
saved=root/'_codex_backups/V2.751_20261030/graphify-manifest.json'; saved.write_bytes(manifest_path.read_bytes())
project=next(p for p in manifest['projects'] if p['id']=='ordesk')
scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
assert note_relative not in scope['paths']
scope['paths'].append(note_relative)
manifest_path.write_text(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')

# Current session authored and fully covered this new note; existing approved notes are unchanged.
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json'
host=json.loads(host_path.read_text(encoding='utf-8-sig'))
shutil.copy2(host_path,root/'_codex_backups/V2.751_20261030/graphify-host-extraction.json')
for source, expected in host['source_hashes'].items():
    assert hashlib.sha256(Path(source).read_bytes()).hexdigest()==expected, 'Prior semantic source changed; do not fake freshness: '+source
source=str(note); lines=note.read_text(encoding='utf-8-sig').splitlines()
host['source_hashes'][source]=hashlib.sha256(note.read_bytes()).hexdigest()
host.setdefault('coverage',{})[source]=len(lines)
nodes=[
    ('ordesk_v2751','Stock Control manager notifications','document',1,len(lines)),
    ('ordesk_v2751_delivery','Configured Gmail recipient independent of login','concept',5,6),
    ('ordesk_v2751_hooks','Post-commit email and stable approval confirmation','concept',8,14),
    ('ordesk_v2751_checks','Synthetic STARTTLS checks pass; Gmail and hosting unverified','concept',22,28),
    ('ordesk_v2751_limits','Owner installation; one attempt without automatic retry','rationale',30,len(lines)),
]
for ident,label,kind,start,end in nodes:
    assert 1<=start<=end<=len(lines)
    host['nodes'].append({'id':ident,'label':label,'file_type':kind,'source_file':source,'source_location':f'L{start}-L{end}'})
for ident,*_ in nodes[1:]:
    host['edges'].append({'source':'ordesk_v2751','target':ident,'relation':'documents','weight':1.0,'confidence':'EXTRACTED','source_file':source})
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
python=Path(os.environ['APPDATA'])/'uv/tools/graphifyy/Scripts/python.exe'
for action in ['refresh','export']:
    result=subprocess.run([str(python),str(setup/'graphify_project.py'),action,'ordesk'],text=True,capture_output=True,encoding='utf-8',errors='replace')
    (work/('graphify-'+action+'.log')).write_text(result.stdout+'\n'+result.stderr,encoding='utf-8')
    if result.returncode: raise RuntimeError('Graphify '+action+' failed; see local log')
status=json.loads((Path(project['graphRoot'])/'status.json').read_text(encoding='utf-8-sig'))
assert status['refresh']=='fresh' and status['code']['state']=='fresh' and status['semantic']['state']=='fresh'
print(json.dumps({'desktop_zip':str(desktop/archive.name),'vault_note':str(note),'graphify':'fresh and exported','sha256':hashlib.sha256(archive.read_bytes()).hexdigest()},indent=2))
