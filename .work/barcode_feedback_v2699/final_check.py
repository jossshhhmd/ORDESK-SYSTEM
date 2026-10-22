from pathlib import Path
import zipfile,json,hashlib
r=Path.cwd();f=Path.home()/'Desktop/PATCH_V2_699_Barcode_Feedback_SQL_Recovery.zip';p=Path.home()/'Desktop/PATCH_V2_699_Barcode_Feedback_SQL_Recovery'
with zipfile.ZipFile(f) as z:
 assert z.testzip() is None
 m=json.loads(z.read('PATCH_MANIFEST.json'))
 for e in m['files']:
  b=z.read(e['path']);assert hashlib.sha256(b).hexdigest()==e['sha256'] and len(b)==e['bytes']
  if e['action']=='replace':assert b==(r/e['path']).read_bytes()
 assert len(z.namelist())==17
 assert all('\\' not in n for n in z.namelist())
print('FINAL: 17 ZIP entries, all manifest/source bytes and paths PASS; hosting/runtime pending.')
