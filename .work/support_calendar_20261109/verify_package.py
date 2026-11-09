from pathlib import Path
import hashlib,json,re,shutil,subprocess,zipfile
root=Path(__file__).resolve().parents[2];work=Path(__file__).parent
files=['system_support.php','system_support_file.php','sidebar.php','helpers/system_support.php','helpers/live_notifications.php','support_calendar.php','helpers/support_calendar.php','assets/support_calendar.css','assets/support_calendar.js','migrations/system_support_workflow_create.sql','migrations/system_support_workflow_upgrade.sql','migrations/system_support_calendar_create.sql']
baseline=json.loads((work/'baseline.json').read_text())
evidence={'syntax':{},'fixtures':{'group1':{'result':'PASS','assertions':26},'group2':{'result':'PASS','assertions':29},'group3':{'result':'PASS','assertions':32}},'fixture_revisions':{'group1':'1cfbb23d','group2':'1cfbb23d','group3':'6c927975'},'limits':['No browser/phone/HTTP/live tests','No app/live database reads or writes','Actual upload transport and abrupt cross-resource crash/ambiguous-commit transport not injected; bounded staged-file and SQL rollback cases were checked.']}
for rel in files+['tasks/support-calendar/check.php']:
    if rel.endswith('.php'):
        run=subprocess.run(['C:/xampp/php/php.exe','-l',str(root/rel)],capture_output=True,text=True)
        if run.returncode:raise RuntimeError(run.stdout+run.stderr)
        evidence['syntax'][rel]='PASS'
for rel in ['assets/support_calendar.js']:
    run=subprocess.run(['node','--check',str(root/rel)],capture_output=True,text=True)
    if run.returncode:raise RuntimeError(run.stderr)
    evidence['syntax'][rel]='PASS'
for rel in ['system_support.php','support_calendar.php']:
    # Remove server-side blocks before parsing the browser program. Injected JSON is a valid null expression here.
    source=(root/rel).read_text(encoding='utf-8-sig')
    for i,script in enumerate(re.findall(r'<script(?:\s[^>]*)?>(.*?)</script>',source,re.S)):
        script=re.sub(r'<\?php.*?\?>','null',script,flags=re.S)
        target=work/(Path(rel).stem+f'-inline-{i}.js');target.write_text(script,encoding='utf-8')
        run=subprocess.run(['node','--check',str(target)],capture_output=True,text=True)
        if run.returncode:raise RuntimeError(run.stderr)
        evidence['syntax'][str(target.relative_to(root))]='PASS'
for rel,before in baseline.items():
    backup=root/'_codex_backups/V2_805_Support_Calendar_20261109'/rel
    if hashlib.sha256(backup.read_bytes()).hexdigest()!=before:raise RuntimeError('Backup mismatch: '+rel)
    data=(root/rel).read_bytes()
    if b'\r\n' in backup.read_bytes() and re.search(rb'(?<!\r)\n',data):raise RuntimeError('CRLF churn: '+rel)
    if rel=='helpers/system_support.php' and b'?>' in data:raise RuntimeError('Helper closing tag/source-output risk')
run=subprocess.run(['git','diff','--check','--']+files,cwd=root,capture_output=True,text=True)
if run.returncode:raise RuntimeError(run.stdout+run.stderr)
stage=work/'PATCH_V2_805_Support_Calendar_FINAL'
if stage.exists():raise RuntimeError('Package staging exists; inspect before replacing')
stage.mkdir()
manifest=[]
for rel in files:
    target=stage/rel;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/rel,target)
    manifest.append({'path':rel,'before_sha256':baseline.get(rel),'after_sha256':hashlib.sha256(target.read_bytes()).hexdigest(),'bytes':target.stat().st_size})
(stage/'MANIFEST.json').write_text(json.dumps({'patch':'V2.805','baseline':'V2.804 + exact existing-file before hashes','files':manifest,'verification':evidence},indent=2)+'\n',encoding='utf-8')
readme='''PATCH V2.805 — Support Calendar + System Support fixes
Author: Codex, 9 Nobyembre 2026. LOCAL VERIFIED / HINDI PA DEPLOYED.

Kailangan muna: V2.804 local file baseline at existing System Support setup.
Huling explicit working-live acceptance: V2.803. Hindi verified ang V2.804 upload.
Huwag i-assume na tugma ang hosting. Ihambing muna ang bawat before_sha256
sa MANIFEST.json. Kapag may mismatch, STOP at ipa-reconcile; huwag patungan.

Laman: 12 runtime/SQL files + README.txt + MANIFEST.json. Hindi cumulative.
Destination ng buong file (relative sa ORDESK application root):
  root: system_support.php, system_support_file.php, sidebar.php, support_calendar.php
  helpers/: system_support.php, live_notifications.php, support_calendar.php
  assets/: support_calendar.css, support_calendar.js
  SQL/manual import only: migrations/system_support_workflow_create.sql,
    migrations/system_support_workflow_upgrade.sql, migrations/system_support_calendar_create.sql
Hindi kailangang i-upload ang SQL sa public website. Gamitin sa phpMyAdmin lamang.

Ano ang naayos:
  F01-F10 workflow: terminal POST guards, transactional receipts/version conflicts,
  retry/upload recovery, activity ordering, explicit same-ticket Reopen + reason,
  independent satisfaction rating, preserved input, paginated active requests/feedback,
  reviewed short-feedback conversion, stable notification reads/current action flags.
  Shared Month/Week/day calendar; owner-only draft/preview/publish/reschedule/cancel,
  focus/work, overlap override, ticket links/moves, safe progress/public corrections,
  distinct release evidence, tentative preferred versus confirmed support dates.

Backup/hash bago mag-install:
1. I-download at i-backup ang limang existing runtime files at database.
2. Sa PowerShell: Get-FileHash -Algorithm SHA256 -LiteralPath <downloaded-file>
   Ihambing sa before_sha256 (case-insensitive). Null = bagong file; kapag may
   existing file sa path na iyon, STOP at i-review muna, huwag blind overwrite.
3. Gamitin ang after_sha256 para i-check ang package at uploaded/downloaded bytes.
4. Panatilihin ang lumang backups at delivery ZIP. Walang auto rollback/import.

SQL — MAY SQL, manual at additive lamang:
1. Piliin muna ang tamang ORDESK database sa phpMyAdmin; mag-backup.
2. I-check ang SHOW TABLES, SHOW COLUMNS, SHOW INDEX at SHOW TABLE STATUS ng
   eight existing support tables. Kailangan InnoDB. Walang information_schema/grants.
3. Fresh install lamang: system_support_workflow_create.sql (8 support tables).
   Existing install: system_support_workflow_upgrade.sql; patakbuhin LAMANG ang
   kulang na ALTER statements. Huwag blindly ulitin o i-run ang parehong path.
   Expected delta: requests.workflow_version + preferred_start_date/end_date/note;
   history.submission_token/payload_hash + unique uq_ss_history_submission;
   support_ratings.rating_mode. LEGACY data/defaults preserved, walang backfill.
4. I-import system_support_calendar_create.sql. CREATE-only ito; i-verify ang
   SHOW CREATE TABLE/columns/indexes/engine ng config, entries, links, history.
   Partial/existing mismatched table: STOP; walang DROP/recreate/auto engine change.
5. I-verify MANUALLY ang totoong existing active John support-operator account.
   Huwag hulaan ang ID mula sa pangalan/email. Walang delegated MIS edit rights.
   Sa parehong napiling database, palitan ang __VERIFIED_ID__ bago patakbuhin:

   SELECT id,full_name,role,department,status FROM users WHERE id=__VERIFIED_ID__;
   SELECT * FROM system_support_calendar_config;

   Kapag wala pang config at confirmed ACTIVE/Admin-or-MIS support operator ang ID:
   INSERT INTO system_support_calendar_config
     (id,owner_user_id,public_owner_label,version,updated_at)
   SELECT 1,id,'John',0,NOW() FROM users WHERE id=__VERIFIED_ID__ AND status='ACTIVE'
     AND (UPPER(TRIM(role))='ADMIN' OR (UPPER(TRIM(role)) IN ('STAFF','MANAGER')
     AND UPPER(TRIM(department)) IN ('MIS','MANAGEMENT INFORMATION SYSTEM',
     'MANAGEMENT INFORMATION SYSTEMS')));

   I-verify na exactly one row, id=1 at tamang ID/public label. Kung may config na,
   huwag ulitin/blind-update o mag-remap; ipa-review kung hindi tugma.
6. Walang runtime CREATE/ALTER. Missing/inactive owner = calendar unavailable;
   ordinary support works kapag kumpleto ang workflow schema. Walang fake free/zero.

Manual upload at live verify (John):
1. Pagkatapos ng prerequisites/hash check, ilagay ang 9 PHP/CSS/JS files sa exact
   root/helpers/assets destinations sa itaas. Walang automatic deploy sa package.
2. View Page Source ng support_calendar.php: <!-- patch-v2.805-support-calendar -->,
   assets/support_calendar.css?v=2.805 at assets/support_calendar.js?v=2.805.
   Sentinel din sa system_support.php. Tingnan ang Last Modified/bytes/hash.
3. Hard refresh. Kung may CDN/cache, i-verify ang bagong bytes; huwag mag-assume.
4. Owner desktop/phone acceptance: own request with optional dates; same-token
   retry/feedback; operator resolve -> requester confirm -> independent rating/Reopen;
   owner private draft -> preview -> publish/overlap reason/move/cancel; ordinary
   viewer safe calendar only, private tickets/files inaccessible; requested versus
   confirmed dates distinct. These live checks have NOT been performed by Codex.

Local evidence at limits:
  PHP lint (7 runtime PHP + fixture runner), node syntax (calendar + inline JS),
  scoped diff/CRLF/backup/package hash checks; 3 isolated MariaDB groups PASS,
  87 assertions (26/29/32), including real owner lock contention/SQL rollback,
  staged-file recovery/hash rejection, lifecycle/privacy/projections/pagination.
  No browser/phone/HTTP tests; no application/live DB reads/writes/import;
  actual multipart upload transport, abrupt filesystem/DB crash and ambiguous
  network-commit injection are NOT verified. Local results are not live acceptance.

Recovery/risks:
  Private token-scoped staged files can remain after an interrupted save. Retry
  the SAME form/token; do not blindly resubmit with a fresh token on uncertain
  outcome. Never broadly delete existing user files. Explicit operator recovery
  may be needed; historical files/data are not automatically cleaned/remapped.
  Corrected public notes are suppressed in current app views; copies/screenshots
  already seen externally cannot be recalled. File storage needs normal Apache
  .htaccess deny support, write access and installed PHP/MySQLi/mbstring/fileinfo.
  Owner identity/hosting columns/baseline/performance/real-device layout unverified.
'''
(stage/'README.txt').write_bytes(readme.replace('\n','\r\n').encode('utf-8'))
archive=work/(stage.name+'.zip')
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED)as z:
    for p in stage.rglob('*'):
        if p.is_file():z.write(p,p.relative_to(stage).as_posix())
with zipfile.ZipFile(archive)as z:
    if len(z.namelist())!=14 or any('\\'in name for name in z.namelist()):raise RuntimeError('Unexpected ZIP paths/content')
    for item in manifest:
        if hashlib.sha256(z.read(item['path'])).hexdigest()!=item['after_sha256']:raise RuntimeError('ZIP hash mismatch')
evidence['package']='PASS: 14 entries, forward slash paths and exact SHA256'
(work/'verification.json').write_text(json.dumps(evidence,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'syntax_files':len(evidence['syntax']),'fixture_assertions':87,'zip_entries':14,'stage':str(stage),'zip':str(archive)},indent=2))
