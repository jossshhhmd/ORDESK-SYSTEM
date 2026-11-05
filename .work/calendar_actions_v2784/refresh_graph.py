from pathlib import Path
import hashlib,json,shutil,subprocess
root=Path.cwd();work=root/'.work/calendar_actions_v2784';vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
setup=Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup');manifest=setup/'manifest.json'
sha=lambda p:hashlib.sha256(Path(p).read_bytes()).hexdigest()
config=json.loads(manifest.read_text(encoding='utf-8-sig'));project=next(x for x in config['projects'] if x['id']=='ordesk')
scope=next(x for x in project['noteScopes'] if x['vault']=='ordesk');new_rel='plans/V2.784-calendar-activity-actions.md'
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json';host=json.loads(host_path.read_text(encoding='utf-8-sig'))
changed=[vault/'NEXT.md',vault/new_rel];changed_names={str(p) for p in changed}
for file,h in host['source_hashes'].items():
    if file not in changed_names:
        if sha(file)!=h or host['coverage'].get(file)!=len(Path(file).read_text(encoding='utf-8-sig').splitlines()):raise RuntimeError('Unreviewed selected source drift: '+file)
removed={n['id'] for n in host['nodes'] if n.get('source_file') in changed_names}
host['nodes']=[n for n in host['nodes'] if n['id'] not in removed]
host['edges']=[e for e in host['edges'] if e.get('source_file') not in changed_names and e['source'] not in removed and e['target'] not in removed]
if host.get('hyperedges'):raise RuntimeError('Unexpected hyperedges')
for path in changed:
    lines=path.read_text(encoding='utf-8-sig').splitlines();prefix='codex_20261105_'+hashlib.sha256(str(path).encode()).hexdigest()[:14]
    doc=prefix+'_document';title=next((x.lstrip('# ').strip() for x in lines if x.startswith('# ')),path.stem)
    def node(nid,label,loc):return {'id':nid,'label':label,'file_type':'document','source_file':str(path),'source_location':loc,'author':'Codex','captured_at':'2026-11-05'}
    host['nodes'].append(node(doc,title,'L1-L'+str(len(lines))))
    for i,line in enumerate(lines,1):
        clean=line.strip()
        if not clean or clean=='---' or clean.startswith('<!--') or clean.startswith('tags:'):continue
        label=clean.lstrip('#-* ').replace('**','')[:240];nid=prefix+'_line_'+str(i)
        host['nodes'].append(node(nid,label,'L'+str(i)))
        host['edges'].append({'source':doc,'target':nid,'relation':'records','confidence':'EXTRACTED','confidence_score':1,'weight':1,'source_file':str(path),'source_location':'L'+str(i)})
    host['source_hashes'][str(path)]=sha(path);host['coverage'][str(path)]=len(lines)
host['usage_measured']=False
host['extraction_note']='Current-session authored extraction for changed selected notes; all unchanged selected note hashes and line counts checked.'
host['session_extraction']={'assistant':'Codex','date':'2026-11-05','changed_sources':[str(p) for p in changed],'unchanged_source_reuse':'exact hash and coverage verified','complete_changed_coverage':True}
if new_rel not in scope['paths']:scope['paths'].append(new_rel)
shutil.copy2(manifest,work/'graph_manifest_before.json');shutil.copy2(host_path,work/'graph_host_before.json')
manifest.write_text(json.dumps(config,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
host_path.write_text(json.dumps(host,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
python=Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe');commands={}
for action in ['refresh','export']:
    run=subprocess.run([str(python),str(setup/'graphify_project.py'),action,'ordesk','--budget','1000'],capture_output=True,text=True,encoding='utf-8',errors='replace')
    (work/('graph_'+action+'.log')).write_text(run.stdout+'\n'+run.stderr,encoding='utf-8')
    commands[action]={'returncode':run.returncode,'log':str(work/('graph_'+action+'.log'))}
    print(action,'exit',run.returncode,flush=True)
status_path=Path(project['graphRoot'])/'status.json';status=json.loads(status_path.read_text())
result={'patch':'V2.784','commands':commands,'semantic_sources':[str(p) for p in changed], 'status':{'refresh':status.get('refresh'),'code':status.get('code',{}).get('state'),'semantic':status.get('semantic',{}).get('state'),'reason':status.get('semantic',{}).get('reason')}}
(work/'graph_receipt.json').write_text(json.dumps(result,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps(result,indent=2))
