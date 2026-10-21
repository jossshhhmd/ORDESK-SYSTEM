from pathlib import Path
import json,hashlib,zipfile
R=Path.cwd();D=Path('C:/Users/John Joshua/Desktop');W=R/'.work/admin_link_v2693';P=D/'PATCH_V2_693_Admin_Audit_Account_Link';Z=D/(P.name+'.zip')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
(P/'helpers/audit_personnel.php').write_bytes((R/'helpers/audit_personnel.php').read_bytes())
m=json.loads((P/'PATCH_MANIFEST.json').read_text())
for f in m['files']:
 p=P/f['path'];f.update(bytes=p.stat().st_size,sha256=sha(p))
(P/'PATCH_MANIFEST.json').write_text(json.dumps(m,indent=2),encoding='utf-8')
with zipfile.ZipFile(Z,'w',zipfile.ZIP_DEFLATED)as z:
 for p in sorted(P.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(P).as_posix())
with zipfile.ZipFile(Z)as z:
 assert z.testzip()is None
 assert all('\\'not in n for n in z.namelist())
 for f in m['files']:assert hashlib.sha256(z.read(f['path'])).hexdigest()==f['sha256']
 assert len(z.namelist())==7
 for path in ['users.php','helpers/audit_personnel.php','helpers/audit_personnel_admin.php']:assert z.read(path)==(R/path).read_bytes()
d=json.loads((W/'delivery.json').read_text());d.update(zip_sha256=sha(Z),files=m['files']);(W/'delivery.json').write_text(json.dumps(d,indent=2),encoding='utf-8')
print(json.dumps({'zip':str(Z),'entries':zipfile.ZipFile(Z).namelist(),'sha256':sha(Z),'workspace_matches':True,'vault_updates':json.loads((W/'vault_status.json').read_text())['updated']}))
