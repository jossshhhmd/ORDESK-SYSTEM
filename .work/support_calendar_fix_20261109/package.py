from pathlib import Path
import hashlib, json, shutil, zipfile, subprocess

root=Path(__file__).resolve().parents[2];work=Path(__file__).parent
name='PATCH_V2_806_Support_Calendar_Fix';stage=work/name
files=['support_calendar.php','helpers/support_calendar.php','system_support.php','sidebar.php','assets/support_calendar.css']
baseline=json.loads((work/'baseline.json').read_text())
groups=[]
for group in [1,2,3]:
    result=json.loads((work/f'green-group-{group}.json').read_text())
    assert result['exit_code']==0 and not result['stderr'], result
    groups.append(json.loads(result['stdout']))
assert sum(g['assertions'] for g in groups)==114
for group,reason in [(1,'unavailable setup still renders actual month dates'),(2,'calendar-selected preference controls are open'),(3,'failed schedule load cannot claim empty success')]:
    assert 'FAIL: '+reason in (work/f'red-group-{group}.log').read_text(encoding='utf-16'), 'Missing RED evidence'
if stage.exists():raise RuntimeError('Stage already exists; inspect before rebuilding')
stage.mkdir()
manifest={'patch':'V2.806','baseline':'V2.805 FINAL runtime and existing workflow/calendar prerequisites; verify all before_sha256 values before upload','deployment':'NOT DEPLOYED','sql':'No new SQL; live prerequisite/owner setup not verified or changed','files':[],'checks':{'tdd':'RED reproduced before runtime edits; GREEN 114 assertions across three isolated groups','groups':groups,'syntax':'5 PHP including fixture runner; 4 inline JS syntax checks with PHP values substituted','line_endings':'Original CRLF in PHP, original LF in CSS preserved','browser_http_device_live':'NOT VERIFIED'}}
for f in files:
    p=root/f;data=p.read_bytes();dest=stage/f;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(p,dest)
    manifest['files'].append({'path':f,'before_sha256':baseline[f]['sha256'],'after_sha256':hashlib.sha256(data).hexdigest(),'bytes':len(data)})
readme='''PATCH V2.806 - Support Calendar at admin banner
May-akda: Codex, 9 Nobyembre 2026. LOCAL VERIFIED / HINDI DEPLOYED.
Kailangan muna: V2.805 FINAL, kasama ang kumpletong workflow/calendar prerequisites.
WALANG BAGONG SQL sa patch na ito. Hindi nito awtomatikong nililikha ang tables,
pinipili ang calendar owner, o inaayos ang kulang na hosting schema/config.

Eksaktong i-upload (5 runtime files; buong files, panatilihin ang paths):
  support_calendar.php          -> ORDESK root/support_calendar.php
  system_support.php            -> ORDESK root/system_support.php
  sidebar.php                   -> ORDESK root/sidebar.php
  helpers/support_calendar.php  -> ORDESK root/helpers/support_calendar.php
  assets/support_calendar.css   -> ORDESK root/assets/support_calendar.css
README.txt at MANIFEST.json ay gabay lang; hindi kailangan sa public website.
Walang test runner, lumang SQL, JS, ibang patch o credentials sa ZIP.

Ano ang binago:
- Actual Month/Week calendar dates at selected-day Request schedule action.
- Published commitments across departments sa default view; explicit filters retained.
- Piniling petsa nasa bukas na preferred-date fields; recovered range/private note
  hindi natatabunan ng URL defaults. Real dates validated; output escaped.
- Tentative ang request hanggang kumpirmahin/i-publish ng configured owner.
  Existing owner-only linking, private tickets at confirmed-date display retained.
- Truthful unavailable state: hindi zero/free schedule ang failed/missing data.
- Operator-only safe setup reason; no raw SQL/account identity in ordinary view.
- Sans-serif ang shared acting-as banner, may scoped calendar heading clearance
  at sidebar-width/mobile breakpoint correction.

Bago mag-upload:
1. I-backup ang limang existing hosting files at database.
2. I-download ang hosting copies; ikumpara ang SHA256 sa before_sha256 ng MANIFEST.
   PowerShell: Get-FileHash -Algorithm SHA256 -LiteralPath '<downloaded file>'
   Kapag hindi tugma: STOP at i-review ang hosting version. Huwag blind overwrite.
3. Kung hindi pa V2.805 FINAL ang hosting, sundin muna ang tamang prior package;
   hindi cumulative ang V2.806. Huwag i-import muli ang buong lumang SQL blindly.
4. I-upload ang limang files sa eksaktong destinations sa itaas.
5. Ikumpara ang downloaded uploaded files sa after_sha256; mag-hard refresh.

Kapag may Schedule unavailable pa rin:
Hindi ibig sabihin nito na libre si John. May hiwalay na hosting setup/read blocker.
Buksan ang calendar gamit ang tunay na ADMIN/MIS support-operator workspace.
Kung System Admin acting as ordinary department user, bumalik muna sa authorized
workspace para sa setup reason. Walang bagong permission grant sa patch.

Safe reason codes:
  MISSING_TABLE   - may kulang na calendar table
  MISSING_COLUMNS - may kulang na required columns
  INVALID_ENGINE  - hindi InnoDB ang isang calendar table
  INVALID_INDEX   - may kulang/incompatible na required unique index
  MISSING_CONFIG  - wala pang config row id=1 para sa calendar owner
  INVALID_OWNER   - wala/inactive/hindi eligible operator ang configured owner
  MISSING_LABEL   - blank ang public owner label
  QUERY_FAILED    - hindi na-verify ang setup; maaaring DB/metadata access issue
Kung workflow unavailable, requests are blocked hanggang ma-verify ang V2.805
workflow prerequisites. Kung setup passes pero data load fails, huwag ituring
na empty success; tingnan ang server error log nang pribado.

Read-only hosting checks (phpMyAdmin; PILIIN MUNA ANG TAMANG DATABASE):
SHOW TABLE STATUS WHERE Name IN ('system_support_calendar_config',
 'system_support_calendar_entries','system_support_calendar_links',
 'system_support_calendar_history');
Expected: apat na tables, lahat InnoDB. Kung kulang, STOP at i-report ang missing
table; gamitin lang ang reviewed prior V2.805 manual setup, huwag guess/create.

Sa bawat EXISTING table sa itaas, patakbuhin ang sumusunod (palitan ang table):
SHOW COLUMNS FROM system_support_calendar_config;
SHOW INDEX FROM system_support_calendar_config;
Ulitin para sa entries, links at history. I-compare ang columns sa V2.805 schema
at helpers/support_calendar.php readiness list. Expected unique indexes:
  links.uq_sc_request: request_id lamang, Non_unique=0
  history.uq_sc_history_token: submission_token lamang, Non_unique=0

Kung existing at compatible na ang config table:
SELECT id,owner_user_id,public_owner_label FROM system_support_calendar_config
 WHERE id=1;
Kung walang row: MISSING_CONFIG. Walang owner ID na hinulaan sa patch na ito.
Kung may row, authorized administrator lamang ang mag-verify nang pribado ng
referenced existing users.id, status=ACTIVE at existing support-operator eligibility.
Huwag mag-share ng raw account list/password/email o magpalit ng owner blindly.
Walang INSERT/ALTER/CREATE/DELETE ang read-only checklist na ito.
Huwag sabihing live-ready hangga't hindi identified/resolved ang actual blocker.

Paano i-verify sa live (manual acceptance):
1. View Page Source ng support_calendar.php: hanapin
   assets/support_calendar.css?v=2.806 at <!-- patch-v2.806-support-calendar-fix -->.
   Check Last Modified ng limang hosting files sa File Manager, then hard refresh.
2. Ordinary department workspace: kita ang Month/Week dates at published schedule
   across departments. Pili ng day -> Request schedule for this day; bukas ang
   preferred-date fields at tama ang petsa. Submit is tentative, hindi reservation.
3. Verified owner workspace: review/link/publish an approved safe allocation;
   other departments see only its safe public summary; requester sees confirmed
   dates separately. Private ticket content stays restricted. Verify banner font
   and heading on desktop/phone. Kung setup/data unavailable, warning remains
   honest; do not mark functionality accepted until blocker is resolved.

Aktuwal na local verification:
- TDD RED: tatlong reported defects reproduced BEFORE runtime changes.
- GREEN: 114 isolated MariaDB assertions (36/39/39), kasama ang rendered PHP view
  fragments, real request/publication helpers, privacy, retry/conflict regressions.
- PHP lint (4 runtime PHP + test runner), 4 inline JS syntax checks, scoped diff,
  original line endings at ZIP forward-slash paths/bytes/hashes checked.
- No browser, phone, HTTP integration, production DB read/write, hosting baseline,
  real owner setup, deployment or live acceptance performed by Codex.
- Test fixtures are isolated local databases/storage, retained; no app data changed.

Rollback: ibalik lamang ang limang backed-up hosting files kung kailangan.
Walang schema rollback dahil walang bagong schema/data mutation sa patch.
'''
(stage/'README.txt').write_text(readme,encoding='utf-8',newline='\r\n')
(stage/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n')
archive=work/(name+'.zip')
if archive.exists():raise RuntimeError('ZIP exists; inspect first')
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(stage.rglob('*')):
        if p.is_file():z.write(p,p.relative_to(stage).as_posix())
with zipfile.ZipFile(archive) as z:
    assert set(z.namelist())==set(files+['README.txt','MANIFEST.json'])
    assert all('\\' not in n and not n.startswith('/') and '..' not in n.split('/') for n in z.namelist())
    for f in files:assert z.read(f)==(root/f).read_bytes()==(stage/f).read_bytes()
report={'package':name,'files':files,'entries':7,'zip_sha256':hashlib.sha256(archive.read_bytes()).hexdigest(),'checks':manifest['checks'],'result':'PASS'}
(work/'verification.json').write_text(json.dumps(report,indent=2)+'\n')
print('PASS: staged exact five runtime files + README/MANIFEST; ZIP paths/bytes/hashes verified; 114 GREEN assertions.')
print(str(archive))
