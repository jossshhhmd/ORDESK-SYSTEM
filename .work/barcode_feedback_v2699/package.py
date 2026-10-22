from pathlib import Path
import json,hashlib,zipfile,shutil
r=Path.cwd(); w=r/'.work/barcode_feedback_v2699'; plan=json.loads((w/'PACKAGE_PLAN.json').read_text()); folder=Path.home()/'Desktop'/plan['name']; files=plan['files']
for f in files:
 assert (r/f).read_bytes()!=(r/'_codex_backups/V2.699_20261022'/f).read_bytes(),f+' unchanged'
old=json.loads((Path.home()/'Desktop/PATCH_V2_698_Pouch_Receive_Feedback_Recovery/PATCH_MANIFEST.json').read_text(encoding='utf-8-sig'))
deps=[]
for d in old.get('unchanged_dependencies',[]):
 f=d['path']
 if f in files:continue
 h=hashlib.sha256((r/f).read_bytes()).hexdigest(); assert h==d['sha256'],f+' prerequisite drift'
 deps.append({'path':f,'sha256':h,'packaged':False,'match_prior_manifest':True})
# Current V2.698 changed helper, used by Receive, must also match its actual latest package.
with zipfile.ZipFile(Path.home()/'Desktop/PATCH_V2_698_Pouch_Receive_Feedback_Recovery.zip') as z:
 f='helpers/barcode_requests.php';h=hashlib.sha256((r/f).read_bytes()).hexdigest();assert h==hashlib.sha256(z.read(f)).hexdigest();deps.append({'path':f,'sha256':h,'packaged':False,'match_prior_package':True})
for f in files:
 target=folder/f;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(r/f,target)
readme='PATCH_V2_699_README.md';shutil.copy2(w/readme,folder/readme)
entries=[]
for f in files+[readme]:
 b=(folder/f).read_bytes();entries.append({'path':f,'action':'replace' if f in files else 'installation-guide','bytes':len(b),'sha256':hashlib.sha256(b).hexdigest()})
manifest={'patch':'V2.699','status':'local-applied-owner-runtime-and-live-acceptance-pending','prerequisites':'V2.698 application with V2.697 feature / V2.696 reference search; original V2.697 SQL only for feedback actions','new_sql':False,'cause':{'errno':1267,'sqlstate':'HY000','comparison':'pouch_dispatch_items.linked_request_no (utf8mb4_general_ci) = barcode_requests.request_no (utf8mb4_unicode_ci)','observed_by':'original Apache traces + installed read-only column metadata + PREPARE-only reproduction','hosting_inspected':False},'checks':{'php_lint':'PASS (9)','js_syntax':'PASS (1 changed asset + 7 static inline extracts)','literal_bindings':'PASS (46), dynamic bindings source-reviewed','generated_sql_prepare_parameters':'PASS (22, three metadata contexts; typed task/evidence projections used, no business EXECUTE)','runtime_application_browser_receive_upload_review_concurrency_visual':'NOT RUN','database_migrations_business_queries_mutation':'NOT RUN','deployment':'NOT DONE'},'known_v2698_baseline_matches':json.loads((w/'BASELINE.json').read_text()),'unchanged_dependencies':deps,'manifest_scope':'All ZIP files except PATCH_MANIFEST.json itself','files':entries}
(folder/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
zip_path=folder.with_suffix('.zip')
with zipfile.ZipFile(zip_path,'w',zipfile.ZIP_DEFLATED,compresslevel=9) as z:
 for f in files+[readme,'PATCH_MANIFEST.json']:z.write(folder/f,arcname=f)
with zipfile.ZipFile(zip_path) as z:
 assert z.testzip() is None
 names=z.namelist();assert len(names)==len(set(names))==17
 assert set(names)==set(files+[readme,'PATCH_MANIFEST.json'])
 for n in names:assert '\\' not in n and not n.startswith('/') and '..' not in Path(n).parts
 for e in entries:
  b=z.read(e['path']);assert len(b)==e['bytes'] and hashlib.sha256(b).hexdigest()==e['sha256']
  assert b==(folder/e['path']).read_bytes()
  if e['path'] in files:assert b==(r/e['path']).read_bytes()
assert '?v=2.699' in (folder/'sidebar.php').read_text(encoding='utf-8')
for f in ['pouch_delivery.php','stock_requests.php','helpers/barcode_feedback_view.php','notifications.php','sidebar.php']:
 assert '<!-- patch-v2.699 -->' in (folder/f).read_text(encoding='utf-8'),f
result={'status':'PASS','path':str(zip_path),'sha256':hashlib.sha256(zip_path.read_bytes()).hexdigest(),'bytes':zip_path.stat().st_size,'entries':names,'dependencies_verified':len(deps),'runtime':'UNRUN'}
(w/'PACKAGE_CHECK.json').write_text(json.dumps(result,indent=2));print(json.dumps(result,indent=2))
