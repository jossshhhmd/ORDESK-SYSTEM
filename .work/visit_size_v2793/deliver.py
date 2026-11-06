from pathlib import Path
import hashlib, json, shutil, zipfile
R=Path(r'C:\xampp\htdocs\monitoring_system')
W=R/'.work/visit_size_v2793'
B=R/'_codex_backups/V2_793_Visit_Size_20261106'
V=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
D=Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_793_Recorded_Visits_Size')
sha=lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
runtime=['audit_calendar.php','assets/audit_calendar_kpi_ui.css']
old=(B/runtime[1]).read_bytes()
new=(R/runtime[1]).read_bytes()
assert old.count(b'font-size:28px}')==1
assert old.replace(b'font-size:28px}', b'font-size:16px;font-weight:600}')==new, 'Unexpected compiled CSS changes'
for f in runtime+['tools/calendar-kpi-ui/input.css','tasks/calendar-kpi-ui/ui.test.cjs']:
 assert (R/f).read_bytes().count(b'\r\n') == (B/f).read_bytes().count(b'\r\n'), 'newline change'
assert not D.exists() and not D.with_suffix('.zip').exists()
D.mkdir(parents=True)
for f in runtime:
 p=D/f
 p.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(R/f,p)
manifest={'version':'2.793','requires':'V2.792-compatible baseline; STOP on before hash mismatch','runtime_files':[{'path':f,'bytes':(R/f).stat().st_size,'before_sha256':sha(B/f),'after_sha256':sha(R/f)} for f in runtime], 'unchanged_dependencies':[{'path':f,'sha256':sha(R/f)} for f in ['helpers/audit_calendar.php','assets/audit_calendar.css','assets/audit_calendar.js','assets/calendar_kpi_alpine.min.js']]}
(D/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
(D/'README.md').write_text('''# V2.793 - Mas maliit na Recorded visits
Kailangan muna: V2.792-compatible baseline. Ihambing ang hosting files sa before_sha256 at unchanged_dependencies sa PATCH_MANIFEST.json; STOP kapag hindi tugma. Local baseline lamang ang verified, hosting unknown.

Upload: audit_calendar.php -> root; assets/audit_calendar_kpi_ui.css -> assets/.
README.md at PATCH_MANIFEST.json ay reference lamang.
Recorded visits value (kasama ang Unavailable): 28px -> 16px, weight 600. Pareho sa desktop/mobile at shared cards. Walang SQL, backend/count/data/permission/payment change.
Backup muna ng dalawang hosting files. Rollback: ibalik ang matching backup pair, hard refresh. Local backup: _codex_backups/V2_793_Visit_Size_20261106/.
Paano i-verify sa live: Last Modified ng dalawang files; View Page Source sa Records details: patch-v2.793-visit-size at audit_calendar_kpi_ui.css?v=2.793. Hard refresh; tingnan ang mas maliit na value sa desktop at phone.
PASS: php -l, node --check, existing compiled UI/bulk checks, exact compiled CSS delta, newline/diff and ZIP/hash checks.
Hindi na-test: browser/phone/hosting/live data. Hindi deployed ni Codex. Styling lang ito; hindi nito nilulutas ang historical linking o Unavailable source.
''',encoding='utf-8')
with zipfile.ZipFile(D.with_suffix('.zip'),'w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(D.rglob('*')):
  if p.is_file(): z.write(p,p.relative_to(D).as_posix())
with zipfile.ZipFile(D.with_suffix('.zip')) as z:
 assert z.testzip() is None and len(z.namelist())==4
 for name in z.namelist(): assert '\\' not in name and z.read(name)==(D/name).read_bytes()
status='V2.793 (6 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. John requested a smaller Recorded visits value after screenshot feedback. Scoped shared value 28px -> 16px/600, asset ?v=2.793 and sentinel. Two runtime files; source CSS/test version updated locally. No count/backend/data/schema/permission/payment changes. PHP lint, Node syntax, existing compiled UI/bulk checks, exact CSS delta, newline/diff and ZIP/hash checks PASS. Browser/phone/hosting/live data unverified. Requires V2.792-compatible exact before/dependency hashes; hosting baseline unknown. Next: owner backup/hash comparison/manual upload/visual acceptance.'
note=V/'plans/V2.793-recorded-visits-size.md'
assert not note.exists()
note.write_text('# V2.793 - Recorded visits size\n\n'+status+'\n\n## Files\n- audit_calendar.php:346 and 656: asset bump and sentinel.\n- assets/audit_calendar_kpi_ui.css:2, from tools/calendar-kpi-ui/input.css:41: shared main visit value 16px/600, formerly 28px/bold.\n- tasks/calendar-kpi-ui/ui.test.cjs:19: latest asset/sentinel contract.\n\n## Scope and evidence\nShared selector sweep covers all branch cards and mobile. Secondary counts already 13px; other Unavailable displays are normal body text. No related size change needed. Existing Unavailable semantics and historical linking left alone as business/data work outside requested sizing. Source/output rebuild exact byte delta verified. Original LF/CRLF preserved; existing uncommitted work retained.\n\n## Delivery\n'+str(D.with_suffix('.zip'))+'\nZIP SHA256: '+sha(D.with_suffix('.zip'))+'\nContents: audit_calendar.php, assets/audit_calendar_kpi_ui.css, README.md, PATCH_MANIFEST.json.\nBackup: '+str(B)+'\nNo deployment/commit/browser tests. Graph query/refresh outcome recorded separately in workspace; never infer graph freshness from saved notes.\n',encoding='utf-8')
for name,marker in [('NEXT.md','## Latest actual state (updated 6 Nov 2026, Codex)'),('00_INDEX.md','# ORDESK Vault - INDEX (basahin ito LANG muna)')]:
 p=V/name
 dst=W/'vault-before'/name
 dst.parent.mkdir(parents=True,exist_ok=True)
 shutil.copy2(p,dst)
 raw=p.read_bytes()
 assert raw.count(marker.encode())==1
 nl='\r\n' if b'\r\n' in raw else '\n'
 raw=raw.replace(marker.encode(),(marker+nl+nl+'- **'+status+'** [[plans/V2.793-recorded-visits-size]]').encode(),1)
 p.write_bytes(raw)
print('PASS exact CSS/newline/package verification; Desktop ZIP and shared checkpoint saved: '+str(D.with_suffix('.zip')))
