from pathlib import Path
import hashlib,json,subprocess,zipfile,re,urllib.request,urllib.error

ROOT=Path(__file__).resolve().parents[2]
WORK=Path(__file__).parent
audit=json.loads((WORK/'AUDIT.json').read_text())
files=[r['path'] for r in audit['baseline_overlay']]
sha=lambda b:hashlib.sha256(b).hexdigest()
captured={p:(ROOT/p).read_bytes() for p in files}

# Reproduce the older incremental delivery on just the identified baseline.
mixed=WORK/'incomplete-v2679'
for p in files:
    result=subprocess.run(['git','show',audit['baseline_commit']+':'+p],cwd=ROOT,capture_output=True)
    if result.returncode==0:
        target=mixed/p;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(result.stdout)
with zipfile.ZipFile(Path(r'C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip')) as z:
    for row in json.loads(z.read('PATCH_MANIFEST.json'))['files']:
        target=mixed/row['path'];target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(z.read(row['path']))
reproduction=[]
for p in ['assets/dashboard_prefs.js','assets/charges_overview.css','assets/dashboard_report_export.css']:
    try:r=urllib.request.urlopen('http://localhost/monitoring_system/.work/charges_deployment_v2681/incomplete-v2679/'+p,timeout=20)
    except urllib.error.HTTPError as error:r=error
    with r:
        data=r.read();reproduction.append({'path':p,'status':r.status,'matches_working':r.status==200 and data==captured[p]})
assert reproduction[0]['status']==404 and all(not r['matches_working'] for r in reproduction)
audit['partial_V2_652_plus_V2_679_reproduction']=reproduction
(WORK/'AUDIT.json').write_text(json.dumps(audit,indent=2),encoding='utf-8')

checks=[]
for p in files:
    command=([r'C:\xampp\php\php.exe','-l',str(ROOT/p)] if p.endswith('.php') else [r'C:\Program Files\nodejs\node.exe','--check',str(ROOT/p)] if p.endswith('.js') else None)
    if command:
        result=subprocess.run(command,capture_output=True)
        assert result.returncode==0,(p,result.stderr,result.stdout)
        checks.append({'path':p,'passed':True,'check':'php -l' if p.endswith('.php') else 'node --check'})
runtime=json.loads((WORK/'runtime.json').read_text())
fits=json.loads((WORK/'fit-diagnostics.json').read_text())
assert not runtime['errors'] and not runtime['requests'] and all(not r['warning'] for r in fits)
core=[{**r,'normalized_lf_sha256':sha((ROOT/r['path']).read_bytes().replace(b'\r\n',b'\n'))} for r in audit['unchanged_core_prerequisites']]
manifest={'version':'2.681','baseline_commit':audit['baseline_commit'],'baseline':'V2.652 application core only; unknown/custom live versions not certified','application_source_changed':False,'files':[{**r,'destination':'APPLICATION_ROOT/'+r['path'],'bytes':len(captured[r['path']]),'sha256':sha(captured[r['path']])} for r in audit['baseline_overlay']],'baseline_core':core}
verification={'version':'2.681','local_php':subprocess.check_output([r'C:\xampp\php\php.exe','-r','echo PHP_VERSION;']).decode(),'syntax':checks,'actual_controlled_downloads':['PDF','JPEG ZIP','PPTX','XLSX'],'pages_rendered_and_visually_reviewed':9,'download_assertions':'All workbook headers/rows/numeric values reconcile to snapshot; all visual image bytes reconcile to preview','runtime':runtime,'fit':fits,'quarter_regression':'Existing local harness passed 2/16 entities, eight quarter/year series, custom colors, no-record/zero distinction','authenticated_audit_verified':False,'baseline_database_application_verified':False,'baseline_component_overlay_verified':True,'live_verified':False,'application_source_edits':0,'source_hash_match_count':len(files),'static_http_byte_matches':len(audit['http_assets'])}
(WORK/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
(WORK/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
(WORK/'SHA256SUMS.txt').write_text(''.join(sha(data)+'  '+p+'\n' for p,data in captured.items()),encoding='utf-8')
(WORK/'UPLOAD_PATHS.txt').write_text('\n'.join(p+' -> APPLICATION_ROOT/'+p for p in files)+'\n',encoding='utf-8')
(WORK/'VERIFY_DEPLOYMENT.ps1').write_bytes((WORK/'verify-files.ps1').read_bytes())
for label,directory,expected in [('patched-baseline',WORK/'baseline',0),('working-localhost',ROOT,0),('incomplete-V2.679',mixed,1)]:
    command=['powershell','-NoProfile','-ExecutionPolicy','Bypass','-File',str(WORK/'VERIFY_DEPLOYMENT.ps1'),'-Root',str(directory)]
    if expected==0: command.append('-CheckBaselineCore')
    result=subprocess.run(command,capture_output=True)
    assert result.returncode==expected,(label,result.stdout,result.stderr)
    verification.setdefault('file_verifier_runs',[]).append({'copy':label,'expected_exit':expected,'actual_exit':result.returncode,'output':result.stdout.decode(errors='replace')})
(WORK/'VERIFICATION.json').write_text(json.dumps(verification,indent=2),encoding='utf-8')
metadata=['README.md','PATCH_MANIFEST.json','AUDIT.json','VERIFICATION.json','SHA256SUMS.txt','UPLOAD_PATHS.txt','VERIFY_DEPLOYMENT.ps1']
target=WORK/'ORDESK_PATCH_V2_681_CHARGES_CUMULATIVE_VERIFIED.zip'
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
    for p,data in captured.items():z.writestr(p,data)
    for p in metadata:z.writestr(p,(WORK/p).read_bytes())
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None and len(z.namelist())==len(set(z.namelist()))==len(files)+len(metadata)
    assert set(z.namelist())==set(files+metadata)
    for p in files:assert z.read(p)==captured[p]==(ROOT/p).read_bytes()
    assert not any(p.startswith(('.','/','config/')) or '..' in p.split('/') for p in z.namelist())
    assert not any(re.search(r'(^|/)(?:backup|test|storage|uploads|private_storage|config)(?:/|$)',p,re.I) for p in z.namelist())
delivery={'version':'2.681','zip':str(target),'sha256':sha(target.read_bytes()),'bytes':target.stat().st_size,'source_files':len(files),'syntax_checks':len(checks),'source_edits':0}
(WORK/'DELIVERY.json').write_text(json.dumps(delivery,indent=2),encoding='utf-8')
print(json.dumps(delivery,indent=2))
