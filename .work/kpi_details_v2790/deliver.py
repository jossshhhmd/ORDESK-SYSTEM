from pathlib import Path
import hashlib,json,shutil,zipfile,subprocess
R=Path(r'C:\xampp\htdocs\monitoring_system'); W=R/'.work/kpi_details_v2790'; V=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault'); S=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
files=['audit_calendar.php','helpers/audit_calendar.php','assets/audit_calendar.css','assets/audit_calendar.js']
B=R/'_codex_backups/V2_790_KPI_Details_20261106'; D=Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_790_Calendar_KPI_Details')
def sha(p):return hashlib.sha256(p.read_bytes()).hexdigest()
assert not D.exists(), 'Delivery already exists; inspect first'
D.mkdir(parents=True)
manifest={'version':'V2.790','requires':'Exact before hashes; V2.787-compatible Calendar runtime; hosting unverified','files':[]}
for f in files:
 p=R/f; b=B/f; target=D/f;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,target)
 assert (b'\r\n' in p.read_bytes())==(b'\r\n' in b.read_bytes()),f
 manifest['files'].append({'path':f,'before_sha256':sha(b),'after_sha256':sha(p)})
readme='''# V2.790 Calendar KPI Details
Kailangan muna: V2.787-compatible Calendar at eksaktong before_sha256 sa manifest.json. Hindi sapat ang version number: ihambing bawat hosting file. STOP kapag mismatch; huwag piliting overwrite.
Backup muna ng apat na hosting files sa hiwalay na folder bago manual upload. Walang SQL o bagong dependency.
Ilagay sa root: audit_calendar.php. Sa helpers/: audit_calendar.php. Sa assets/: audit_calendar.css at audit_calendar.js.
Clickable ang apat na cards; inline read-only details, 20 branch-periods/page, expandable inventory records. Same filters/count computation. Kasama lahat ng nested source records.
Verify sa live pagkatapos ng sariling upload: View Page Source at hanapin patch-v2.790-kpi-details, audit_calendar.css?v=2.790 at audit_calendar.js?v=2.790. Tingnan Last Modified at mag-hard refresh.
I-check ang count vs details, filters/pagination/Close at desktop/phone keyboard behavior sa Calendar, Schedule Monitoring at Records. Existing server access ang sinusunod.
Rollback: ibalik ang apat na eksaktong before-backup files nang sabay at hard refresh. Walang DB rollback.
Local PASS: PHP/JS syntax, 101 legacy KPI assertions, 154 cadence assertions plus 15 detail assertions, 21 isolated focus cases and template contracts. Archive/hash/newline checks passed.
Hindi na-test: browser/visual/device, real-role HTTP, actual DB/hosting totals, hosting baseline, upload o restore. Hindi deployed. May existing unrelated working-tree changes; baseline files preserved.
'''
(D/'README.md').write_text(readme,encoding='utf-8');(D/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
z=D.with_suffix('.zip')
assert not z.exists()
with zipfile.ZipFile(z,'w',zipfile.ZIP_DEFLATED) as archive:
 for f in files+['README.md','manifest.json']:archive.write(D/f,f)
with zipfile.ZipFile(z) as archive:
 assert set(archive.namelist())==set(files+['README.md','manifest.json'])
 for f in files:assert hashlib.sha256(archive.read(f)).hexdigest()==sha(R/f)
status='V2.790 (6 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. John approved spec/plan/tasks and authorized patch. Four runtime files implement shared branch-period summary, clickable cards, read-only paginated source details and focus handling. No SQL, endpoint or permission change. 101 legacy KPI + 154 cadence + 15 detail assertions and 21 isolated focus cases/template contracts pass; PHP/JS syntax and ZIP/hash/newline checks pass. Browser/device/HTTP/real DB/hosting/restore unverified. Desktop/Codex/PATCH_V2_790_Calendar_KPI_Details folder/ZIP, exactly four runtime files plus README.md/manifest.json. Requires exact manifest before hashes with V2.787-compatible Calendar. Owner baseline/backups/manual upload next. Graph receipt .work/kpi_details_v2790/graph_receipt.json.'
def save(p,t):
 if p.exists():
  dest=W/'docs-before'/p.name;dest.parent.mkdir(exist_ok=True);shutil.copy2(p,dest)
 nl='\r\n' if p.exists() and b'\r\n' in p.read_bytes() else '\n'
 with p.open('w',encoding='utf-8',newline=nl) as out:out.write(t)
changed=[]
for local,dest in [('SPEC-calendar-kpi-details.md','plans/audit-calendar-kpi-details-spec.md'),('tasks/calendar-kpi-details/plan.md','plans/audit-calendar-kpi-details-plan.md'),('tasks/calendar-kpi-details/todo.md','plans/audit-calendar-kpi-details-tasks.md')]:
 p=R/local;t=p.read_text(encoding='utf-8');t=t.replace('- [ ]','- [x]') if local.endswith('todo.md') else t
 t+='\n\n## V2.790 implementation receipt — current status\n'+status+'\nEarlier approval-gate wording above is historical; implementation is now authorized and locally completed.\n'
 save(p,t);save(V/dest,t);changed.append(V/dest)
note=V/'plans/V2.790-calendar-kpi-details.md';save(note,'# V2.790 Calendar KPI details\n\n'+status+'\n\n## Files and scope\n'+'\n'.join('- '+f for f in files)+'\n\n## Verification limits\n'+readme+'\n\n## Backup and continuation\nBackup: _codex_backups/V2_790_KPI_Details_20261106. Tests: tasks/calendar-kpi-details/details.test.php and details.test.cjs. Existing regression callers preserved. Scoped sweep found shared card block; all three workspaces covered. No broader permission/schema/data/payment/delete changes. Next: owner hosting acceptance.\n');changed.append(note)
for name in ['NEXT.md','00_INDEX.md']:
 p=V/name;t=p.read_text(encoding='utf-8-sig'); marker='## Latest actual state' if name=='NEXT.md' else '# ORDESK Vault - INDEX'
 i=t.find('\n',t.index(marker))+1;t=t[:i]+'\n- **'+status+'** [[plans/V2.790-calendar-kpi-details]]\n'+t[i:]
 if name=='NEXT.md':
  a=t.index('## Calendar KPI details -');t=t[:a]+'## Calendar KPI details - 6 November 2026 (Codex)\n\n'+status+'\n'
 save(p,t);changed.append(p)
mfile=S/'manifest.json';m=json.loads(mfile.read_text(encoding='utf-8-sig'));project=next(p for p in m['projects'] if p['id']=='ordesk');scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
rel='plans/V2.790-calendar-kpi-details.md'
if rel not in scope['paths']:scope['paths'].append(rel)
save(mfile,json.dumps(m,indent=2)+'\n')
hp=Path(project['graphRoot'])/'semantic/host-extraction.json';h=json.loads(hp.read_text(encoding='utf-8-sig'))
for p in changed:
 name=str(p)
 if p.name=='00_INDEX.md' and name not in h['source_hashes']:continue
 ids={n['id'] for n in h['nodes'] if n.get('source_file')==name};h['nodes']=[n for n in h['nodes'] if n['id'] not in ids];h['edges']=[e for e in h['edges'] if e.get('source_file')!=name and e['source'] not in ids and e['target'] not in ids]
 lines=p.read_text(encoding='utf-8-sig').splitlines();prefix='v2790_'+hashlib.sha256(name.encode()).hexdigest()[:12];doc=prefix+'_doc'
 h['nodes'].append(dict(id=doc,label=p.stem,file_type='document',source_file=name,source_location=f'L1-L{len(lines)}',contributor='Codex'))
 starts=sorted(set([0]+[i for i,l in enumerate(lines) if l.startswith('## ') or l.startswith('- **')]))
 for j,a in enumerate(starts):
  b=starts[j+1] if j+1<len(starts) else len(lines);nid=prefix+'_'+str(a);loc=f'L{a+1}-L{b}'
  h['nodes'].append(dict(id=nid,label=' '.join(lines[a:b]),file_type='concept',source_file=name,source_location=loc,contributor='Codex'))
  h['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=loc))
 h['source_hashes'][name]=sha(p);h['coverage'][name]=len(lines)
drift=[f for f,v in h['source_hashes'].items() if not Path(f).exists() or sha(Path(f))!=v];h['session_extraction']=dict(assistant='Codex',task='V2.790 implementation',changed_sources=[str(p) for p in changed],unreviewed_drift=drift);save(hp,json.dumps(h,ensure_ascii=False,indent=2)+'\n')
receipt={'package':str(z),'unreviewed_drift':drift,'commands':{}}
python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
 try:
  r=subprocess.run([str(python),str(S/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=55);receipt['commands'][action]=r.returncode;(W/(action+'.log')).write_text(r.stdout+r.stderr,encoding='utf-8')
 except subprocess.TimeoutExpired:receipt['commands'][action]='TIMEOUT'
 (W/'graph_receipt.json').write_text(json.dumps(receipt,indent=2),encoding='utf-8');print(action,receipt['commands'][action],flush=True)
print(status,flush=True)
