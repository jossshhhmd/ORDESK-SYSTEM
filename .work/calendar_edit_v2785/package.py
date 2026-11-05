from pathlib import Path
import hashlib,json,zipfile,shutil
root=Path.cwd();desktop=Path(r'C:\Users\John Joshua\Desktop');name='PATCH_V2_785_Calendar_Edit';dest=desktop/name;assert not dest.exists();dest.mkdir()
files=['audit_calendar.php','assets/audit_calendar.js'];backup=root/'_codex_backups/V2_785_Calendar_Edit_20261105';sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
entries=[]
for f in files:
 p=dest/f;p.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/f,p);entries.append(dict(path=f,bytes=p.stat().st_size,sha256=sha(p),before_sha256=sha(backup/f)))
(dest/'PATCH_MANIFEST.json').write_text(json.dumps({'patch':'V2.785','prerequisite':'V2.784 exact runtime/schema; hosting unverified','files':entries,'status':'Scoped implementation; broader approved plan incomplete'},indent=2))
(dest/'README.md').write_text('''# V2.785 Calendar Edit
Kailangan muna: V2.784 runtime at kumpletong V2.784 correction schema. Walang bagong SQL. Hosting baseline hindi verified; compare before_sha256 sa manifest bago upload.

## Kasama
- audit_calendar.php -> root
- assets/audit_calendar.js -> assets/
- README.md at PATCH_MANIFEST.json -> documentation lamang.

Edit ng daily activity: buong existing Branch inventory drawer, may petsa/staff preset at Daily / Head Office tab para sa original daily fields. Branch conversion may confirmation, TC/server validation, stale revision check at atomic rollback. Nananatili ang original source at correction history; source/target link nasa audit_cal_logs action ACTIVITY_CONVERT. Native original staff/date reservation nananatili. Reimport/Undo protections ng V2.784 ginagamit pa rin.

## Hindi pa kumpleto sa mas malawak na plano
Inventory -> daily/H.O conversion hindi enabled dahil may dependent field/report histories. Daily/H.O tab gumagamit pa rin ng date/staff/activity fields; hindi pa structured time/multiple-staff edit. Server validation failure keeps original data but does not restore all unsaved form fields. Hindi ito full completion ng approved bidirectional conversion plan.

## Backup / upload / rollback
Gumawa at i-verify muna ang live DB at dalawang file backup. Compare baseline hashes. Upload lamang ang dalawang runtime file sa paths sa itaas; walang automatic deployment. Rollback ng runtime gamit ang matching backups; huwag basta ibalik ang old behavior pagkatapos may successful conversion nang walang data/history review. Original daily source ay may REMOVE correction; huwag mag-delete ng correction para lang maibalik.

## Paano i-verify sa live
View Page Source: patch-v2.785-calendar-edit at assets/audit_calendar.js?v=2.785. Check Last Modified at hard refresh.
1. Edit imported daily activity: branch/date/type/team form, switch Daily / Head Office, Cancel leaves stored data unchanged.
2. Confirm conversion: one inventory, original source/history retained, ACTIVITY_CONVERT log.
3. Invalid/conflicting/stale save or unauthorized actor: original and target stay consistent.

Checks: PHP/JS syntax, synthetic renderer suite PASS; isolated MariaDB fixture 84 assertions incl actual save transaction conversion/rollback/stale/TC checks PASS. No browser/device/real HTTP/hosting/restore testing. Fixture server stopped; data retained. Graphify refresh pending. Existing Git diff includes earlier work; scoped backup diff reviewed separately.
''',encoding='utf-8')
archive=desktop/(name+'.zip');assert not archive.exists()
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
 for p in dest.rglob('*'):
  if p.is_file():z.write(p,p.relative_to(dest).as_posix())
with zipfile.ZipFile(archive) as z:
 assert z.testzip() is None
 for f in entries:assert hashlib.sha256(z.read(f['path'])).hexdigest()==f['sha256']
print(str(archive));print(sha(archive))
v=desktop/'ORDESK-Vault';note=v/'plans/V2.785-calendar-edit.md';note.write_text('''# V2.785 Calendar Edit — scoped implementation
Codex, 5 November 2026. LOCAL / DESKTOP PACKAGED; not deployed. Broader approved plan remains INCOMPLETE.
Runtime: audit_calendar.php and assets/audit_calendar.js only. Backups _codex_backups/V2_785_Calendar_Edit_20261105; matching before hashes in manifest. Desktop PATCH_V2_785_Calendar_Edit folder/ZIP, 4 entries incl Filipino README and manifest. Requires exact V2.784 runtime/schema; no new SQL, no app/live data writes.
Daily Edit opens full branch schedule form; Daily/H.O tab retains original activity editing. Atomic daily -> inventory transaction keeps source and correction history, prepared source-target log; stale and non-TC rejected, failed target rolled back. Current drawer drafts retained across tabs; original native staff/date remains reserved.
PASS: PHP/JS syntax, bounded synthetic renderer tests, 84 isolated MariaDB assertions including actual save handler conversion/rollback/stale/permission and prior workflows. Fixture port33318 stopped/data retained. Backup diff and package CRC/hash checked; source LF preserved. No browser/phone/HTTP/real account/hosting/restore/deploy/commit acceptance. Hosting baseline unknown.
Not completed: inventory -> daily/H.O archival design; structured time/multiple-staff daily edit; full failed POST field restoration. Do not report approved plan fully complete. Next: finish those requirements and current-session scoped semantic Graphify update/refresh/export (pending); owner retains live deployment control.
''',encoding='utf-8')
p=v/'NEXT.md';s=p.read_text(encoding='utf-8-sig');marker='## Latest actual state (updated 3 Nov 2026, Claude)';s=s.replace(marker,marker+'\n\n- **V2.785 (5 Nov 2026, Codex): LOCAL / PACKAGED, scoped implementation; approved full plan INCOMPLETE.** [[plans/V2.785-calendar-edit]]. Daily -> branch edit and atomic conversion; original daily editing via tab. Two runtime files; exact V2.784 prerequisite, no new SQL. 84 isolated assertions plus DOM and lint PASS. No browser/live acceptance. Reverse conversion, structured daily editor and failed POST restoration remain; Graphify pending.');s=s.replace('spec and plan approved; implementation not yet started.','spec and plan approved; V2.785 scoped implementation, full plan incomplete.');p.write_text(s,encoding='utf-8')
p=v/'00_INDEX.md';s=p.read_text(encoding='utf-8-sig');s=s.replace('# ORDESK Vault - INDEX (basahin ito LANG muna)','# ORDESK Vault - INDEX (basahin ito LANG muna)\n\n- 2026-11-05 (Codex): [[plans/V2.785-calendar-edit]] scoped local/package, full approved plan incomplete. Two runtime files, no new SQL; lint/DOM/84 isolated assertions pass. Hosting/browser unverified; Graphify pending.');p.write_text(s,encoding='utf-8')
