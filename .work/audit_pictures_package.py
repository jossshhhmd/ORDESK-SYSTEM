from pathlib import Path
import shutil,hashlib,json,zipfile
root=Path.cwd(); desktop=Path(r'C:\Users\John Joshua\Desktop'); out=desktop/'PATCH_V2_743_Audit_Field_Pictures'
if out.exists() or out.with_suffix('.zip').exists(): raise RuntimeError('Delivery already exists')
files=['audit_calendar.php','audit_field_api.php','helpers/audit_field_operations.php','helpers/audit_field_reports.php','helpers/audit_field_view.php','assets/audit_field_operations.js','assets/audit_field_operations.css','migrations/V2_743_audit_field_event_pictures.sql']
out.mkdir()
for f in files:
 dst=out/f;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/f,dst)
manifest={f:{'sha256':hashlib.sha256((root/f).read_bytes()).hexdigest(),**({'baseline_sha256':hashlib.sha256((root/'_codex_backups/V2.743_20261029'/f).read_bytes()).hexdigest()} if not f.startswith('migrations/') else {})} for f in files}
(out/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
(out/'README_FILIPINO.md').write_text('''# V2.743 Audit Field Activity Pictures

Kailangan muna: V2.742 at lahat ng prerequisites nito, kabilang ang V2.704 field events at V2.736 staff reports. Local V2.742 lamang ang napatunayan; hindi pa verified ang actual live baseline. Ihambing ang SHA-256 ng bawat actual live file sa `baseline_sha256` sa PATCH_MANIFEST.json. Kung may hindi tugma, huwag i-overwrite; suriin at i-reconcile muna. Hindi ito cumulative.

1. I-backup ang pitong kasalukuyang live files at ang napiling ORDESK database.
2. Piliin muna ang tamang ORDESK database; import ang additive `migrations/V2_743_audit_field_event_pictures.sql`. I-verify ang `SHOW CREATE TABLE audit_cal_field_event_pictures` at InnoDB bago mag-upload ng code. Walang existing events na babaguhin.
3. Upload sa parehong relative path: `helpers/audit_field_operations.php`, `helpers/audit_field_reports.php`, `helpers/audit_field_view.php`, `audit_field_api.php`, `assets/audit_field_operations.js`, `assets/audit_field_operations.css`; huli ang root `audit_calendar.php`.
4. I-verify sa View Page Source ang `patch-v2.743` at `?v=2.743`, tingnan ang Last Modified, at hard refresh. Pagkatapos ay subukan ang apat na status na may picture, retry, authorized TC/history, camera/gallery, optional progress/report at phone layout.
5. Rollback: ibalik ang pitong actual live backup files. Panatilihin ang additive picture table at records; huwag burahin ang evidence. Walang automatic deployment.

PHP/JS syntax checks pumasa sa local. Actual live files/schema, authenticated roles, uploads, retry/concurrency, real phone at visual tests ay hindi pa verified. Hanggang 5 MB ang server upload; compressor target ay hanggang ~1 MB, hindi garantisadong 0.6 MB minimum.
''',encoding='utf-8')
with zipfile.ZipFile(out.with_suffix('.zip'),'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(out.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(out.with_suffix('.zip')) as z:
 assert z.testzip() is None
 assert all('\\' not in n for n in z.namelist())
 for f in files: assert z.read(f)==(root/f).read_bytes()
 print('ZIP:',out.with_suffix('.zip'))
 print('Entries:', ', '.join(z.namelist()))
