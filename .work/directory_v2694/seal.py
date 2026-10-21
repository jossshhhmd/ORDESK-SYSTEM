from pathlib import Path
import json,hashlib,zipfile
R=Path.cwd();W=R/'.work/directory_v2694';D=Path('C:/Users/John Joshua/Desktop');P=D/'PATCH_V2_694_Audit_Directory_Filters_Tenure';Z=D/(P.name+'.zip');v=json.loads((W/'vault_status.json').read_text());assert not v['failures']and len(v['updated'])==6
p=P/'VERIFICATION.json';data=json.loads(p.read_text());data['actual_obsidian_updates']=v;p.write_text(json.dumps(data,indent=2),encoding='utf-8')
p=P/'PATCH_V2_694_README.md';s=p.read_text();s+='\n## Aktuwal na Obsidian update\nNa-update ang plans/audit-directory-filters-tenure.md, modules/system-admin-users.md, modules/audit-calendar.md, modules/access-security-core.md, reference/patch-history.md at NEXT.md. Walang routing change kaya hindi binago ang 00_INDEX.md. Local-complete/live-pending ang tala; confirmed-live V2.683 ay hindi pinalitan.\n';p.write_text(s,encoding='utf-8')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
m=json.loads((P/'PATCH_MANIFEST.json').read_text())
for f in m['files']:f.update(bytes=(P/f['path']).stat().st_size,sha256=sha(P/f['path']))
(P/'PATCH_MANIFEST.json').write_text(json.dumps(m,indent=2),encoding='utf-8')
with zipfile.ZipFile(Z,'w',zipfile.ZIP_DEFLATED)as z:
 for p in sorted(P.rglob('*')):
  if p.is_file():z.write(p,p.relative_to(P).as_posix())
with zipfile.ZipFile(Z)as z:
 assert z.testzip()is None and len(z.namelist())==10 and not any('\\'in x for x in z.namelist())
 for f in m['files']:assert hashlib.sha256(z.read(f['path'])).hexdigest()==f['sha256']
 for f in json.loads((W/'delivery.json').read_text())['application_files']:assert z.read(f)==(R/f).read_bytes()
old=json.loads((W/'delivery.json').read_text());previous=old['zip_sha256'];new=sha(Z);old['zip_sha256']=new;old['actual_obsidian_updates']=v;(W/'delivery.json').write_text(json.dumps(old,indent=2),encoding='utf-8')
# Only the approved plan contains the package checksum; retain accurate final bytes.
plan=D/'ORDESK-Vault/plans/audit-directory-filters-tenure.md';s=plan.read_text(encoding='utf-8');assert previous in s;plan.write_text(s.replace(previous,new),encoding='utf-8')
print(json.dumps({'zip':str(Z),'sha256':new,'entries':z.namelist(),'manifest':'PASS','source_bytes':'PASS','vault_updates':len(v['updated'])},indent=2))
