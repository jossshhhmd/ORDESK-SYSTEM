from pathlib import Path
import json,zipfile,hashlib
root=Path.cwd();work=root/'.work/audit_link_v2705';d=json.loads((work/'delivery.json').read_text());folder=Path(d['folder']);p=folder/'VERIFICATION.json';v=json.loads(p.read_text());v['literal_readme_powershell_commands']='PASS - staging copy, hash/prerequisite checks, dry-run/apply/final hashes';v['cleanup']={'scratch_database_removed':True,'fixture_session_destroyed':True,'browser_closed':True,'loopback_test_server_stopped':True};p.write_text(json.dumps(v,indent=2),encoding='utf-8')
with zipfile.ZipFile(d['zip'],'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(folder.iterdir()):z.write(p,p.name)
with zipfile.ZipFile(d['zip']) as z:
 assert z.testzip() is None and len(z.namelist())==4
 for p in z.namelist():assert '\\' not in p and z.read(p)==(folder/p).read_bytes()
assert Path(d['patch']).read_bytes()==(folder/Path(d['patch']).name).read_bytes()
d['zip_sha256']=hashlib.sha256(Path(d['zip']).read_bytes()).hexdigest();(work/'delivery.json').write_text(json.dumps(d,indent=2),encoding='utf-8')
vault=Path.home()/'Desktop/ORDESK-Vault'
receipt='V2.705 final delivery receipt: Desktop/Codex/PATCH_V2_705_Audit_Account_Linking_Hotfix.zip (4 entries; SHA-256 '+d['zip_sha256']+'). Exact standalone patch retained. Forward/reverse/content/lint/repeat rejection, six overlapping V2.704 upload baseline comparisons, literal Filipino README PowerShell staging commands and final ZIP CRC/path/content checks PASS. Seven source tables remain fingerprint-identical; scratch DB/session removed and test browser/server stopped. Live baseline/deployment/Rosella acceptance remain UNVERIFIED; notifications ON HOLD.'
p=vault/'modules/audit-calendar.md';p.write_text(p.read_text(encoding='utf-8')+'\n'+receipt+'\n',encoding='utf-8',newline='\n')
p=vault/'NEXT.md';s=p.read_text(encoding='utf-8');at=s.index('\n## V2.704');p.write_text(s[:at]+'\n'+receipt+'\n'+s[at:],encoding='utf-8',newline='\n')
print(json.dumps(d))
