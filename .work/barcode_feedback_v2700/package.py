from pathlib import Path
import json,hashlib,shutil,zipfile,subprocess
root=Path.cwd(); w=root/'.work/barcode_feedback_v2700'; desktop=Path.home()/'Desktop'
name='PATCH_V2_700_Barcode_Feedback_Setup_Photos'; dest=desktop/name
files=json.loads((w/'FILES.json').read_text())+['migrations/V2_697_barcode_installation_feedback.sql']
readme='PATCH_V2_700_README.md'
# Final syntax checks, after all edits.
results={}
for n in files:
 if n.endswith('.php'):
  r=subprocess.run(['C:/xampp/php/php.exe','-l',str(root/n)],capture_output=True,text=True); assert r.returncode==0,r.stdout+r.stderr; results[n]=r.stdout.strip()
r=subprocess.run(['C:/Program Files/nodejs/node.exe','--check',str(root/'assets/barcode_feedback.js')],capture_output=True,text=True); assert r.returncode==0,r.stderr; results['assets/barcode_feedback.js']='PASS'
(w/'SYNTAX.json').write_text(json.dumps(results,indent=2))
assert not dest.exists(); dest.mkdir()
for n in files:
 target=dest/n; target.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(root/n,target)
# Remove optional UTF-8 BOM from prose only.
(dest/readme).write_text((w/readme).read_text(encoding='utf-8-sig'),encoding='utf-8',newline='\n')
prior=json.loads((desktop/'PATCH_V2_699_Barcode_Feedback_SQL_Recovery/PATCH_MANIFEST.json').read_text())
unchanged=[]
for item in prior['unchanged_dependencies']+prior['files']:
 n=item['path']
 if n not in files and (root/n).is_file():
  assert hashlib.sha256((root/n).read_bytes()).hexdigest()==item['sha256'],n
  unchanged.append({'path':n,'sha256':item['sha256'],'packaged':False})
manifest={'patch':'V2.700','status':'local-setup-and-code-applied-owner-upload-acceptance-pending','prerequisites':'V2.699 application baseline with existing V2.697 feature; original V2.697 SQL only if setup missing','sql':{'new_migration':False,'existing_prerequisite':'migrations/V2_697_barcode_installation_feedback.sql','sha256':'dbf2e596442138836cfe7e2d6243559d0c9b96aabb0c480f35ed20bb84e8fe4d','local_missing_before':True,'local_applied':True,'hosting_inspected':False},'checks':{'php_lint':'PASS (3)','js_syntax':'PASS (1)','schema_and_sql_prepare':'PASS','verified_backup_export':'PASS; not restore-tested','authorized_local_recovery':'1 task, repeat 0; original receipt/pouch/request unchanged','static_source_review':'PASS','actual_upload_application_browser_review_concurrency':'NOT RUN','hosting_deployment':'NOT DONE'},'baseline':json.loads((w/'BASELINE.json').read_text()),'unchanged_dependencies':unchanged,'manifest_scope':'All ZIP entries except PATCH_MANIFEST.json itself','files':[]}
for n in files+[readme]:
 data=(dest/n).read_bytes(); manifest['files'].append({'path':n,'action':'existing-prerequisite-import-if-missing' if n.endswith('.sql') else ('installation-guide' if n==readme else ('documentation' if n.endswith('.md') else 'replace')),'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
(dest/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8')
zip_path=desktop/(name+'.zip')
with zipfile.ZipFile(zip_path,'w',compression=zipfile.ZIP_DEFLATED) as z:
 for n in files+[readme,'PATCH_MANIFEST.json']: z.write(dest/n,arcname=n)
with zipfile.ZipFile(zip_path) as z:
 assert z.testzip() is None
 assert set(z.namelist())==set(files+[readme,'PATCH_MANIFEST.json'])
 assert len(z.namelist())==10 and all('\\' not in n and not n.startswith('/') for n in z.namelist())
 for item in manifest['files']:
  data=z.read(item['path']); assert len(data)==item['bytes'] and hashlib.sha256(data).hexdigest()==item['sha256']
 for n in files: assert z.read(n)==(root/n).read_bytes()
out={'status':'PASS','zip':str(zip_path),'sha256':hashlib.sha256(zip_path.read_bytes()).hexdigest(),'bytes':zip_path.stat().st_size,'entries':files+[readme,'PATCH_MANIFEST.json'],'unchanged_dependencies_verified':len(unchanged),'checks':'CRC/forward-slash paths/allowlist/bytes/SHA256/final-local equality'}
(w/'PACKAGE_CHECK.json').write_text(json.dumps(out,indent=2)); print(json.dumps(out,indent=2))
