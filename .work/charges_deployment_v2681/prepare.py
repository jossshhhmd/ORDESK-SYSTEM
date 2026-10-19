from pathlib import Path
import hashlib,json,re,subprocess,zipfile,urllib.request,urllib.error

ROOT=Path(__file__).resolve().parents[2]
WORK=Path(__file__).parent
OLD=ROOT/'.work/charges_deployment_v2680'
BASE='a6dbae52a4b6b213c5c39300e0b9581b2d428531'
sha=lambda data:hashlib.sha256(data).hexdigest()
normalized=lambda data:data.replace(b'\r\n',b'\n')
audit=json.loads((OLD/'DEPLOYMENT_AUDIT.json').read_text())
files=audit['files_to_package']
comparison=[]
desktop=Path(r'C:\Users\John Joshua\Desktop\Codex')
for version,name in [('2.679','ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip'),('2.680','ORDESK_PATCH_V2_680_CHARGES_REPORT_DEPLOYMENT_COMPLETE.zip')]:
    with zipfile.ZipFile(desktop/name) as z:
        assert z.testzip() is None
        manifest=json.loads(z.read('PATCH_MANIFEST.json'))
        entries=manifest['files']
        if isinstance(entries,dict): entries=[{'path':p} for p in entries]
        paths=[entry['path'] for entry in entries]
        rows=[{'path':p,'zip_sha256':sha(z.read(p)),'local_sha256':sha((ROOT/p).read_bytes()),'equal':z.read(p)==(ROOT/p).read_bytes()} for p in paths]
        assert all(r['equal'] for r in rows)
        comparison.append({'version':version,'zip_sha256':sha((desktop/name).read_bytes()),'files':rows,'absent_component_files':[p for p in files if p not in paths]})

baseline=WORK/'baseline'
baseline.mkdir(exist_ok=True)
changes=[]
prereqs=[]
for p in files+[x['path'] for x in audit['base_application_prerequisites']]:
    original=subprocess.run(['git','show',BASE+':'+p],cwd=ROOT,capture_output=True)
    target=baseline/p
    target.parent.mkdir(parents=True,exist_ok=True)
    if original.returncode==0: target.write_bytes(original.stdout)
    current=(ROOT/p).read_bytes()
    if p in files:
        changes.append({'path':p,'action':'replace' if original.returncode==0 else 'add','baseline_sha256':sha(original.stdout) if original.returncode==0 else None,'final_sha256':sha(current),'changed':original.returncode!=0 or normalized(original.stdout)!=normalized(current)})
        target.write_bytes(current)
        assert target.read_bytes()==current
    else:
        assert original.returncode==0 and normalized(original.stdout)==normalized(current),p
        prereqs.append({'path':p,'sha256':sha(current),'baseline_blob_sha256':sha(original.stdout),'matches_baseline_except_line_endings':True})

refs=re.findall(r'(?:src|href)="(assets/[^"?]+)(\?v=[^"]+)?"',(ROOT/'audit_dashboard.php').read_text(encoding='utf-8'))
vendors=[p for p in files if p.startswith('assets/vendor/report/') and p.endswith('.js')]
http=[]
for p,q in refs+[(p,'') for p in vendors]:
    for label,prefix in [('active',''),('baseline-overlay','.work/charges_deployment_v2681/baseline/')]:
        url='http://localhost/monitoring_system/'+prefix+p+q
        with urllib.request.urlopen(url,timeout=20) as r:
            data=r.read()
            http.append({'copy':label,'path':p,'status':r.status,'mime':r.headers.get('Content-Type'),'sha256':sha(data),'matches_local':data==(ROOT/p).read_bytes()})
assert all(x['matches_local'] for x in http)

routes=[]
for path in ['audit_dashboard.php?workspace=overview','audit_dashboard.php?workspace=branch_company','dashboard_report_authorize.php','dashboard_prefs.php']:
    try:
        r=urllib.request.urlopen('http://localhost/monitoring_system/'+path,timeout=20)
    except urllib.error.HTTPError as e: r=e
    with r:
        data=r.read()
        routes.append({'path':path,'status':r.status,'final_path':r.url.split('/monitoring_system/')[-1],'content_type':r.headers.get('Content-Type'),'cache_control':r.headers.get('Cache-Control'),'body_bytes':len(data),'json_body':json.loads(data) if 'application/json' in r.headers.get('Content-Type','') else None})

dependencies=[]
for p in files:
    if not p.endswith('.php'): continue
    text=(ROOT/p).read_text(encoding='utf-8')
    for relative in re.findall(r"(?:require_once|require|include_once|include)\s+__DIR__\s*\.\s*'([^']+)'",text):
        dep=((ROOT/p).parent/relative.lstrip('/')).resolve().relative_to(ROOT).as_posix()
        dependencies.append({'source':p,'dependency':dep,'packaged':dep in files,'local_exists':(ROOT/dep).is_file(),'environment':dep.startswith('config/')})
        if not dep.startswith('config/'):
            assert dep in files or dep in [x['path'] for x in prereqs],dep
for p in files:
    directory=ROOT
    for part in Path(p).parts:
        assert part in [child.name for child in directory.iterdir()],p
        directory/=part

# Reuse the completed representative harness against the patched baseline assets.
fixture=baseline/'qa/fixture.html'
fixture.parent.mkdir(exist_ok=True)
fixture.write_text((ROOT/'.work/charges_v2679/fixture.html').read_text(encoding='utf-8').replace('../../assets/','../assets/'),encoding='utf-8')
browser=(ROOT/'.work/charges_v2679/browser.cjs').read_text(encoding='utf-8')
browser=browser.replace("const base='http://localhost/monitoring_system/'","const base='http://localhost/monitoring_system/.work/charges_deployment_v2681/baseline/'")
browser=browser.replace("base+'.work/charges_v2679/fixture.html?'","base+'qa/fixture.html?'")
(WORK/'browser.cjs').write_text(browser,encoding='utf-8')

result={'version':'2.681','baseline_commit':BASE,'baseline_label':'documented V2.652 application core','zip_comparisons':comparison,'baseline_overlay':changes,'unchanged_core_prerequisites':prereqs,'static_dependencies':dependencies,'http_assets':http,'unauthenticated_routes':routes,'application_edits':0,'authenticated_audit_session_available':False,'live_url_available':False,'screenshots_attached_this_turn':False}
(WORK/'AUDIT.json').write_text(json.dumps(result,indent=2),encoding='utf-8')
print(json.dumps({'compared_zips':[{'version':x['version'],'matched':len(x['files']),'absent':len(x['absent_component_files'])} for x in comparison],'baseline_overlay_files':len(changes),'changed_since_baseline':[x['path'] for x in changes if x['changed']],'asset_responses':len(http),'routes':routes,'dependency_edges':len(dependencies)},indent=2))
