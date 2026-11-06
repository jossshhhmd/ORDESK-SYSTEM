from pathlib import Path
import json,hashlib,shutil,re
R=Path(r'C:\xampp\htdocs\monitoring_system'); W=R/'.work/visit_size_v2793'
V=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault'); S=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
mp=S/'manifest.json'; m=json.loads(mp.read_text(encoding='utf-8-sig'))
project=next(p for p in m['projects'] if p['id']=='ordesk')
scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
hp=Path(project['graphRoot'])/'semantic/host-extraction.json'; h=json.loads(hp.read_text(encoding='utf-8-sig'))
shutil.copy2(mp,W/'manifest-before.json'); shutil.copy2(hp,W/'semantic-before.json')
note=V/'plans/V2.793-recorded-visits-size.md'
for name in ['NEXT.md','00_INDEX.md']:
 p=V/name; before=W/'vault-before'/name; key=str(p)
 assert h['source_hashes'][key]==sha(before), 'Prior extraction drift: '+key
 old=before.read_text(encoding='utf-8-sig').splitlines(); lines=p.read_text(encoding='utf-8-sig').splitlines()
 marker='## Latest actual state (updated 6 Nov 2026, Codex)' if name=='NEXT.md' else '# ORDESK Vault - INDEX (basahin ito LANG muna)'
 at=old.index(marker)+1; delta=len(lines)-len(old)
 assert delta==2
 def shift(obj):
  match=re.fullmatch(r'L(\d+)-L(\d+)',obj.get('source_location',''))
  if match:
   a,b=map(int,match.groups()); obj['source_location']=f'L{a+delta if a>at else a}-L{b+delta if b>at else b}'
 for item in h['nodes']+h['edges']:
  if item.get('source_file')==key:shift(item)
 ident='v2793_'+name.replace('.','_')
 h['nodes'].append(dict(id=ident,label='V2.793 Codex: Recorded visits 28px to 16px/600; two-file Desktop package, V2.792 hash prerequisite; syntax/static/archive checks passed; browser and hosting unverified; manual owner upload next.',file_type='concept',source_file=key,source_location=f'L{at+1}-L{at+2}',contributor='Codex'))
 h['coverage'][key]=len(lines); h['source_hashes'][key]=sha(p)
key=str(note); count=len(note.read_text(encoding='utf-8-sig').splitlines())
h['nodes'].append(dict(id='v2793_visit_size',label='V2.793 recorded visits presentation patch: shared compiled CSS 16px weight 600, caller cache version and sentinel, source stylesheet/test update, byte-preserved backup, exact compiled delta and package verification. No count or data changes. Desktop ZIP contains two runtime files plus README/manifest; hosting unknown and manual application pending.',file_type='document',source_file=key,source_location=f'L1-L{count}',contributor='Codex'))
h['coverage'][key]=count;h['source_hashes'][key]=sha(note)
rel=note.relative_to(V).as_posix()
if rel not in scope['paths']:scope['paths'].append(rel)
h['session_extraction']={'assistant':'Codex','task':'V2.793 smaller recorded visits','changed_sources':[str(V/n) for n in ['NEXT.md','00_INDEX.md','plans/V2.793-recorded-visits-size.md']],'method':'Reviewed new authored content; retained prior exact-hash historical extraction and shifted source locations for two inserted checkpoint lines.'}
mp.write_text(json.dumps(m,indent=2)+'\n',encoding='utf-8'); hp.write_text(json.dumps(h,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print('PASS selected-note current-session extraction, exact prior hashes, coverage and manifest scope registration.')
