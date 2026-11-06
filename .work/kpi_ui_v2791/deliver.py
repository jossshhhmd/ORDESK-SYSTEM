from pathlib import Path
import hashlib,json,shutil,zipfile,subprocess
R=Path(r'C:\xampp\htdocs\monitoring_system'); W=R/'.work/kpi_ui_v2791'
V=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault'); S=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
D=Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_791_Calendar_KPI_UI')
files=['audit_calendar.php','assets/audit_calendar_kpi_ui.css','assets/calendar_kpi_alpine.min.js','assets/calendar_kpi_ui.LICENSE.txt']
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert not D.exists(),'Delivery already exists'
prior=Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_790_Calendar_KPI_Details')
if not prior.exists(): prior=Path(r'C:\Users\John Joshua\Desktop\PATCH_V2_790_Calendar_KPI_Details')
assert sha(R/'_codex_backups/V2_791_KPI_UI_20261106/audit_calendar.php')==sha(prior/'audit_calendar.php'),'Unexpected before baseline'
deps=['helpers/audit_calendar.php','assets/audit_calendar.css','assets/audit_calendar.js']
for f in deps: assert sha(R/f)==sha(prior/f),f+' dependency drift'
D.mkdir(parents=True)
manifest={'version':'V2.791','requires':'V2.790-compatible Calendar; exact before/dependency hashes; owner reports existing panel live, hosting hashes unverified', 'libraries':{'tailwindcss':'4.3.4','daisyui':'5.7.50','alpinejs':'3.17.5'},'files':[],'unchanged_dependencies':[{'path':f,'sha256':sha(R/f)} for f in deps]}
for f in files:
 p=R/f; dest=D/f; dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
 b=R/'_codex_backups/V2_791_KPI_UI_20261106'/f
 manifest['files'].append({'path':f,'before_sha256':sha(b) if b.exists() else None,'new_file':not b.exists(),'after_sha256':sha(p)})
readme='''# V2.791 Calendar KPI UI
Kailangan muna: V2.790-compatible Calendar at eksaktong audit_calendar.php before_sha256 at unchanged_dependencies sa manifest.json. Hindi sapat ang version label. STOP kapag may mismatch; ipa-reconcile muna ang hosting source. Owner-reported live ang dating panel; hindi pa nabasa o na-hash ang hosting.

## Laman at upload
- audit_calendar.php -> root
- assets/audit_calendar_kpi_ui.css -> assets/
- assets/calendar_kpi_alpine.min.js -> assets/
- assets/calendar_kpi_ui.LICENSE.txt -> assets/
- README.md at manifest.json -> delivery references; hindi kailangan sa public hosting.
Bagong assets ang tatlo: tiyaking walang ibang existing file na kapangalan. Kung mayroon, STOP at ihambing muna. Walang SQL, migration, data, permission o payment change.
Backup muna ng hosting audit_calendar.php. Ihambing SHA256 bago upload gamit ang Get-FileHash -Algorithm SHA256 <downloaded-file>. Ihambing rin ang 3 unchanged dependencies; hindi sila kasama sa ZIP dahil hindi binago. Upload muna ang bagong assets, saka ang PHP. Walang Node/npm/CDN requirement sa hosting.

## Pagbabago
Shared details ng Visited / Remaining / Submitted / Closed: branch cards, cycle badges, hiwalay na Visit/Initial/Final status, inventory details, responsive layout at Expand page/Collapse page. Existing filters, 20/page, data computation at URL/focus behavior retained. Gamitin ang existing Search filter sa itaas para maghanap sa buong dataset; walang page-only search.
Tailwind 4.3.4 + daisyUI 5.7.50 compiled locally, no Preflight/global daisyUI theme; prefixed classes. Alpine 3.17.5 loads only with an active KPI panel. Kapag walang JS, native details at pagination gumagana; bulk toolbar hidden.

## Paano i-verify sa live (owner)
1. Records -> Visited Branch: View Page Source, hanapin patch-v2.791-kpi-ui, audit_calendar_kpi_ui.css?v=2.791 at calendar_kpi_alpine.min.js?v=3.17.5. Tingnan Last Modified at hard refresh.
2. Tingnan ang desktop/phone layout, status labels, native details, Expand/Collapse page at keyboard focus/Close.
3. Check retained filters/count vs detail membership, Previous/Next at zero-result panel. Walang browser/live acceptance na ginawa ni Codex.
Rollback: restore ang sariling backup na audit_calendar.php; puwedeng iwan ang unused added assets. Walang data restore o file deletion na kailangan.

## Lokal na checks at limits
PASS PHP/JS syntax, 3 rendered panel cases, compiled CSS isolation/bulk handler checks, existing 154 cadence + 15 detail assertions at 21 focus cases, scoped diff/LF/ZIP/hash checks. No browser/phone/HTTP/real DB/hosting/deployment/restore test. Modern CSS browser compatibility at actual visual acceptance remain for owner verification.
Local build source: tools/calendar-kpi-ui/{input.css,build.cjs,package.json,package-lock.json,README.md}; tests: tasks/calendar-kpi-ui/ui.test.php and ui.test.cjs. Hindi kasama ang node_modules/build source/tests sa hosting ZIP.
Sources: https://tailwindcss.com/docs/preflight ; https://daisyui.com/docs/config/ ; https://alpinejs.dev/essentials/installation .
'''
(D/'README.md').write_text(readme,encoding='utf-8');(D/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
z=D.with_suffix('.zip')
assert not z.exists()
with zipfile.ZipFile(z,'w',zipfile.ZIP_DEFLATED) as a:
 for p in D.rglob('*'):
  if p.is_file(): a.write(p,p.relative_to(D).as_posix())
with zipfile.ZipFile(z) as a:
 assert a.testzip() is None
 assert len(a.namelist())==6 and all('\\' not in n for n in a.namelist())
 for f in files: assert hashlib.sha256(a.read(f)).hexdigest()==sha(R/f)
assert (R/'audit_calendar.php').read_bytes().count(b'\r')==0
status='V2.791 (6 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED, NOT DEPLOYED by Codex. John authorized the screenshot panel redesign and Tailwind/daisyUI/Alpine integration. Shared four-card details now use branch cards, cycle/status badges, native source expanders, page bulk expand/collapse and responsive styling. Four upload files, no SQL/backend/count/permission/data/payment change. PHP/JS syntax, 3 panel render cases, CSS/bulk-handler checks, 169 cadence/detail assertions and 21 focus cases pass; diff/LF/ZIP/hash checks pass. Browser/phone/HTTP/real DB/hosting/restore unverified. John reports the previous current panel live; exact hosting version/hashes remain unverified. Desktop/Codex/PATCH_V2_791_Calendar_KPI_UI folder/ZIP; requires V2.790 before/dependency hashes. Next: owner hash comparison/backup/manual upload/visual acceptance.'
def save(p,t):
 if p.exists():
  out=W/'docs-before'/p.name;out.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,out)
 nl='\r\n' if p.exists() and b'\r\n' in p.read_bytes() else '\n'
 with p.open('w',encoding='utf-8',newline=nl) as stream:stream.write(t)
changed=[]
note=V/'plans/V2.791-calendar-kpi-ui.md'
save(note,'# V2.791 Calendar KPI UI\n\n'+status+'\n\n## Authorized design and implementation\nFrontend only: audit_calendar.php, assets/audit_calendar_kpi_ui.css, assets/calendar_kpi_alpine.min.js and assets/calendar_kpi_ui.LICENSE.txt. Build source tools/calendar-kpi-ui and tests tasks/calendar-kpi-ui. Existing .mk styling preserved; actual original PHP is LF and remains LF. All four categories share one block; no duplicate implementation. Scope sweep found only this shared template and existing styles; existing search/pagination reused. No new endpoint or raw client HTML. Dynamic values remain escaped.\n\n## Dependencies and delivery\nTailwind 4.3.4, daisyUI 5.7.50, Alpine 3.17.5 pinned in local lockfile. Scoped prefixed compiled CSS without Preflight/global theme; local conditional Alpine; no hosting build/CDN required. Backup _codex_backups/V2_791_KPI_UI_20261106/audit_calendar.php. New assets did not exist before this task. Exact runtime dependencies/hash receipts in package manifest.\n\n## Checks and limits\n'+readme+'\n\n## Graph semantic facts\nUser authorized this UI/framework patch. V2.791 depends on V2.790. Original panel is owner-reported live; current source hashes are not hosting evidence. No broader framework rollout was requested.\n');changed.append(note)
for name in ['NEXT.md','00_INDEX.md']:
 p=V/name;t=p.read_text(encoding='utf-8-sig');marker='## Latest actual state' if name=='NEXT.md' else '# ORDESK Vault - INDEX';i=t.index('\n',t.index(marker))+1
 save(p,t[:i]+'\n- **'+status+'** [[plans/V2.791-calendar-kpi-ui]]\n'+t[i:]);changed.append(p)
p=V/'modules/audit-calendar.md';t=p.read_text(encoding='utf-8-sig');save(p,t+'\n- '+status+' [[plans/V2.791-calendar-kpi-ui]]\n');changed.append(p)
mfile=S/'manifest.json';m=json.loads(mfile.read_text(encoding='utf-8-sig'));project=next(p for p in m['projects'] if p['id']=='ordesk');scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk')
for rel in ['plans/V2.791-calendar-kpi-ui.md','00_INDEX.md','modules/audit-calendar.md']:
 if rel not in scope['paths']:scope['paths'].append(rel)
save(mfile,json.dumps(m,indent=2)+'\n')
hp=Path(project['graphRoot'])/'semantic/host-extraction.json';h=json.loads(hp.read_text(encoding='utf-8-sig'))
for p in changed:
 name=str(p);ids={n['id'] for n in h['nodes'] if n.get('source_file')==name};h['nodes']=[n for n in h['nodes'] if n['id'] not in ids];h['edges']=[e for e in h['edges'] if e.get('source_file')!=name and e['source'] not in ids and e['target'] not in ids]
 lines=p.read_text(encoding='utf-8-sig').splitlines();prefix='v2791_'+hashlib.sha256(name.encode()).hexdigest()[:12];doc=prefix+'_doc'
 h['nodes'].append(dict(id=doc,label=p.stem,file_type='document',source_file=name,source_location=f'L1-L{len(lines)}',contributor='Codex'))
 # Current-session extraction: retain complete source-backed section facts and locations.
 starts=sorted(set([0]+[i for i,l in enumerate(lines) if l.startswith('## ') or l.startswith('- **') or l.startswith('- V2.')]))
 for j,a in enumerate(starts):
  b=starts[j+1] if j+1<len(starts) else len(lines);nid=prefix+'_'+str(a);loc=f'L{a+1}-L{b}'
  h['nodes'].append(dict(id=nid,label=' '.join(lines[a:b]),file_type='concept',source_file=name,source_location=loc,contributor='Codex'))
  h['edges'].append(dict(source=doc,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,weight=1,source_file=name,source_location=loc))
 h['source_hashes'][name]=sha(p);h['coverage'][name]=len(lines)
h['session_extraction']={'assistant':'Codex','task':'V2.791 scoped KPI UI','changed_sources':[str(p) for p in changed],'unreviewed_drift':[f for f,v in h['source_hashes'].items() if not Path(f).exists() or sha(Path(f))!=v]}
save(hp,json.dumps(h,ensure_ascii=False,indent=2)+'\n')
receipt={'package':str(z),'files':files,'commands':{},'unreviewed_drift':h['session_extraction']['unreviewed_drift']}
python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh','export']:
 try:
  run=subprocess.run([str(python),str(S/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace',timeout=55);receipt['commands'][action]=run.returncode;(W/(action+'.log')).write_text(run.stdout+run.stderr,encoding='utf-8')
 except subprocess.TimeoutExpired:receipt['commands'][action]='TIMEOUT'
 (W/'graph_receipt.json').write_text(json.dumps(receipt,indent=2),encoding='utf-8');print(action,receipt['commands'][action],flush=True)
print('PASS package integrity, baseline/dependency hashes, LF; '+str(z),flush=True)
