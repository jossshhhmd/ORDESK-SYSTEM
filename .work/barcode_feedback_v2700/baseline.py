import json,zipfile,hashlib,pathlib,shutil
root=pathlib.Path.cwd(); desktop=pathlib.Path.home()/'Desktop'; work=root/'.work/barcode_feedback_v2700'
out={}
for ver in ['699']:
 zpath=next(desktop.glob(f'PATCH_V2_{ver}_*.zip'))
 with zipfile.ZipFile(zpath) as z:
  for info in z.infolist():
   n=info.filename
   if n.endswith(('.php','.js','.css','.sql')) and n not in out:
    out[n]={'baseline':ver,'equal':(root/n).exists() and hashlib.sha256((root/n).read_bytes()).hexdigest()==hashlib.sha256(z.read(n)).hexdigest()}
manifest=json.loads((desktop/'PATCH_V2_699_Barcode_Feedback_SQL_Recovery/PATCH_MANIFEST.json').read_text()); out.update({x['path']:{'baseline':'699 dependency manifest','equal':hashlib.sha256((root/x['path']).read_bytes()).hexdigest()==x['sha256']} for x in manifest['unchanged_dependencies']}); assert all(x['equal'] for x in out.values()),out
(work/'BASELINE.json').write_text(json.dumps(out,indent=2))
files=['helpers/barcode_feedback.php','helpers/barcode_feedback_view.php','assets/barcode_feedback.js','assets/barcode_feedback.css','stock_requests.php','RULES.md','DESIGN.md']
backup=root/'_codex_backups/V2.700_20261022'
for n in files:
 p=backup/n; p.parent.mkdir(parents=True,exist_ok=True); assert not p.exists(); shutil.copy2(root/n,p)
(work/'FILES.json').write_text(json.dumps(files))
print('Baseline: all',len(out),'latest runtime/SQL hashes match V2.697-699. Before-files backed up:',len(files))
