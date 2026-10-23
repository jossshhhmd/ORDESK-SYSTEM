from pathlib import Path
import json,hashlib,zipfile,shutil
w=Path('.work/audit_field_v2704');r=json.loads((w/'delivery.json').read_text(encoding='utf-8'));folder=Path(r['folder']);d=folder.parent
vpath=folder/'VERIFICATION.json';v=json.loads(vpath.read_text(encoding='utf-8'));v['packaging']['literal_readme_powershell_commands']='PASS';v['test_cleanup']=json.loads((w/'cleanup.json').read_text(encoding='utf-8'));v['test_cleanup']['loopback_server_and_browser']='STOPPED';vpath.write_text(json.dumps(v,ensure_ascii=False,indent=2),encoding='utf-8')
shutil.copyfile(vpath,d/'ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023_VERIFICATION.json')
with zipfile.ZipFile(r['zip'],'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(folder.iterdir()):z.write(p,p.name)
with zipfile.ZipFile(r['zip']) as z:
 assert len(z.namelist())==4 and z.testzip() is None
 for n in z.namelist():assert '\\' not in n and z.read(n)==(folder/n).read_bytes()
manifest=json.loads((folder/'BASELINE_AND_MANIFEST.json').read_text(encoding='utf-8'))
for entry in manifest['paths']:assert hashlib.sha256(Path(entry['path']).read_bytes()).hexdigest()==entry['after_sha256'],entry['path']
assert (d/'ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch').read_bytes()==(folder/'ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch').read_bytes()
# Latest-only diff: no unrelated pre-existing source changes or documentation hunks.
patch=(folder/'ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch').read_text(encoding='utf-8')
assert patch.count('diff --git ')==8
for marker in ['ORDESK_DB_PASS','password_hash','_fixture_session','barcode_feedback.php']:
 assert marker not in patch,marker
r['zip_sha256']=hashlib.sha256(Path(r['zip']).read_bytes()).hexdigest();r['zip_bytes']=Path(r['zip']).stat().st_size;r['literal_readme_commands']='PASS';r['cleanup']='PASS';(w/'delivery.json').write_text(json.dumps(r,indent=2),encoding='utf-8')
vault=Path.home()/'Desktop/ORDESK-Vault'
p=vault/'modules/audit-calendar.md';s=p.read_text(encoding='utf-8');s=s.replace('Delivery being finalized:','Delivery verified (forward/content/reverse/lint/ZIP and literal README PowerShell commands PASS):',1)
s+='\n\nV2.704 delivery receipt: `'+r['zip']+'` — '+str(r['zip_bytes'])+' bytes; SHA-256 `'+r['zip_sha256']+'`. Exactly four ZIP entries: '+', '.join('`'+x+'`' for x in r['zip_entries'])+'. Standalone patch and same four-artifact folder retained in Desktop/Codex. Eight exact code/migration paths only; latest-task diff, no older/full application/unrelated change. Literal Filipino README staging/hash/dry-run/apply/result-check commands executed successfully on copied before-files; reverse restored baseline, repeated apply rejected, reconstructed PHP/JS lint passed. ZIP CRC/forward paths/content and final source hashes PASS. Synthetic upload and scratch database removed, fixture session destroyed, test server/browser stopped. Local feature and checkpoint saved; actual production baseline/deployment and real-account acceptance remain pending. Notification feature remains ON HOLD.\n'
p.write_text(s,encoding='utf-8',newline='\n')
p=vault/'NEXT.md';s=p.read_text(encoding='utf-8');s=s.replace('Desktop/Codex V2.704 diff-only delivery is being finalized;','Desktop/Codex V2.704 diff-only delivery is VERIFIED and saved as `PATCH_V2_704_Audit_Field_Operations_Mobile.zip` (four artifacts; exact standalone patch: `ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch`);',1)
s=s.replace('No production action. Notifications remain ON HOLD in [[modules/notifications]].','Literal README staging/apply/hash commands and forward/reverse/repeated-apply checks PASS; ZIP CRC/path/content checks PASS. Synthetic data/test upload removed and server/browser stopped. No production action. Notifications remain ON HOLD in [[modules/notifications]].',1);p.write_text(s,encoding='utf-8',newline='\n')
# Root documentation appends preserve every pre-existing byte-normalized section.
for name in ['ARCHITECTURE.md','DESIGN.md','SCHEMA.md','RULES.md']:
 old=Path('_codex_backups/V2.704_20261023',name).read_text(encoding='utf-8');new=Path(name).read_text(encoding='utf-8');assert new.startswith(old),name
print(json.dumps({'zip':r['zip'],'bytes':r['zip_bytes'],'sha256':r['zip_sha256'],'verified_code_paths':8,'zip_entries':r['zip_entries'],'vault_notes':['modules/audit-calendar.md','NEXT.md','modules/notifications.md'],'status':'LOCAL IMPLEMENTED; PRODUCTION UNVERIFIED / NOT DEPLOYED'},indent=2))
