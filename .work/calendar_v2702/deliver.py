from pathlib import Path
import hashlib, json, shutil, zipfile, subprocess

root=Path(__file__).resolve().parents[2]
work=Path(__file__).parent
vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
desktop=Path(r'C:\Users\John Joshua\Desktop')
name='PATCH_V2_702_Audit_Calendar_Assigned_Staff'
out=desktop/name
archive=desktop/(name+'.zip')
files=['audit_calendar.php','helpers/audit_calendar.php','assets/audit_calendar.js','assets/audit_calendar.css','ARCHITECTURE.md','DESIGN.md']
dependencies=['helpers/audit_personnel.php','helpers/audit_personnel_schema.php','helpers/personnel_access.php','helpers/audit_branch_catalog.php']
sha=lambda data:hashlib.sha256(data).hexdigest()
php=json.loads((work/'php_results.json').read_text())
js=json.loads((work/'js_results.json').read_text())
assert len(php['scenarios'])==2 and all(x['result']=='PASS' for x in php['scenarios']) and js['result']=='PASS'
assert not out.exists() and not archive.exists()
assert all((root/p).is_file() for p in files+dependencies)
# Current runtime dependencies were present and untouched before this task (clean Git status).
status=subprocess.run(['git','status','--porcelain','--',*dependencies],cwd=root,capture_output=True,text=True,check=True)
assert not status.stdout.strip(), status.stdout

readme='''# PATCH V2.702 — Audit Calendar Assigned Staff
Petsa: 23 Oktubre 2026. Naka-apply sa localhost; HINDI pa naka-deploy sa hosting.

Kailangan muna: V2.689 Audit Calendar/personnel runtime at V2.688 personnel schema (marker 2688), kasama ang kasalukuyang aprubadong shared access helpers. Panatilihin ang mas bagong personnel fixes.
Ang V2.700 ay owner-confirmed para sa Barcode Feedback; hindi ito patunay ng eksaktong Audit Calendar/personnel baseline sa hosting. Lokal lamang ang dependency/schema verification. Hindi patunay ng kulang na dependency ang hindi pa nasisilip na hosting.
Walang bagong SQL. Huwag mag-import ng lumang SQL o mag-reset ng roster para sa display fix na ito. Kung wala ang prerequisite, i-install muna ang aprubadong personnel package/schema; huwag piliting patakbuhin ang patch nang kulang ang setup.

## Naayos
Staff names mula sa tunay na physical/reporting assignments ang pangunahing event label sa Month, Week, Agenda at opened-day list. Pinagsasama at dini-deduplicate ang assigned names; Unassigned kapag walang assignment. Nananatili ang status/type colors, multi-day indicators at +N more. Year density overview opens the same staff-first day list.
Gamit ang explicit assignment name snapshots; exact ACTIVE Directory ID lamang ang fallback kapag blanko ang snapshot. Historical imported schedule names ay pinapanatili; walang name-based account matching, bagong assignment, account/role change o database write.
Sa click details: Branch name, Branch code, Assigned staff, Physical count at Reporting. Optional full branch names ay galing lamang sa existing branch master sources ng Audit catalog. Kapag wala o conflicting ang name, Not available ang ipinapakita; walang imbentong expansion ng VENI/ORMI/etc.
Local evidence: 723 schedules, 261 may saved personnel names, walang ID-linked assignment at walang exact Glaiza Francisco AUDIT account sa lokal na snapshot. Wala ring branch-name master/column sa local DB. Hindi hinuhulaan ang account ni Glaiza o full branch names; kailangan ang totoong data sa hosting para makumpirma ang mga iyon.

## Eksaktong files at destinasyon
Lahat ng destination ay relative sa kasalukuyang ORDESK project root. Huwag gumawa ng panibagong monitoring_system folder sa loob nito.
1. helpers/audit_calendar.php -> helpers/audit_calendar.php (assignment/branch display payload)
2. assets/audit_calendar.js -> assets/audit_calendar.js (event labels at details)
3. assets/audit_calendar.css -> assets/audit_calendar.css (wrapping ng staff names)
4. audit_calendar.php -> audit_calendar.php sa root (cache versions at sentinel)
5. ARCHITECTURE.md -> ARCHITECTURE.md sa root (scoped architecture note)
6. DESIGN.md -> DESIGN.md sa root (scoped display standard)
7. PATCH_V2_702_README.md -> deployment guide; hindi kailangang i-upload
8. PATCH_MANIFEST.json -> hash manifest; hindi kailangang i-upload
Walang unchanged dependency na isinama: helpers/audit_personnel.php, helpers/audit_personnel_schema.php, helpers/personnel_access.php at helpers/audit_branch_catalog.php ay present at clean sa inspected localhost; SHA-256 nasa manifest. Walang individually proven missing hosting dependency; hindi ni-resend ang lumang batches.

## Backup at upload — mano-mano, isa-isang file
1. Siguraduhin ang prerequisite sa hosting at ikumpara ang kasalukuyang files kung may mas bagong changes. Huwag patungan nang tahimik ang bagong host changes.
2. Bago mag-upload, i-download ang kasalukuyang anim na destination files bilang recovery copy sa pribadong lugar. Panatilihin ang relative folders at petsa. Huwag maglagay ng backup o ZIP sa public web root.
3. Copy/Paste helpers/audit_calendar.php sa helpers/; overwrite ang parehong file lamang.
4. Copy/Paste assets/audit_calendar.js sa assets/; overwrite ang parehong file lamang.
5. Copy/Paste assets/audit_calendar.css sa assets/; overwrite ang parehong file lamang.
6. Copy/Paste audit_calendar.php sa root; overwrite pagkatapos ng helper/assets.
7. Copy/Paste ARCHITECTURE.md at DESIGN.md sa kani-kanilang root destination, isa-isa.
8. Kung may shell: php -l audit_calendar.php, php -l helpers/audit_calendar.php at node --check assets/audit_calendar.js kung available ang Node.
Lokal na before-files: _codex_backups/V2.702_20261023/ (hindi laman ng ZIP).

## Paano i-verify sa live (hanggang 3 grupo)
1. File Manager: Last Modified/bytes ng bawat pinalitang file, at SHA-256 laban sa manifest kung may shell. Sa audit_calendar.php?workspace=calendar&year=2026, View Page Source: hanapin <!-- patch-v2.702 -->, assets/audit_calendar.js?v=2.702 at assets/audit_calendar.css?v=2.702. Hard refresh pagkatapos makumpirmang tama ang uploaded files at source/cache versions.
2. Sa awtorisadong Glaiza Audit session, tingnan ang isang totoong assigned schedule sa Month/Week/Agenda. Dapat staff names ang lead label; click -> tamang branch name/code at lahat ng assigned physical/reporting staff. Kung Not available ang full branch name, i-check ang totoong branch master data; huwag ipalit ang company o imbentong pangalan. Year -> day list uses the same names.
3. Tingnan ang unassigned at multi-day schedules, +N more, staff filters at mobile Agenda. I-verify ang existing read-only/manage rights at normal save/import flow sa aprubadong test schedule; walang role/identity/assignment rewrite ang patch. Huwag gumawa ng dummy assignment sa totoong schedule para lang mapalabas ang pangalan.

## Aktuwal na validation at limitasyon
PASS: php -l sa dalawang changed PHP; node --check sa changed JS.
PASS scenario 1: real localhost read-only payload, 723 schedules, historical text fields/name parsing retained, walong original tables hash-preserved.
PASS scenario 2: isolated synthetic DB, assignment snapshots/former staff/exact-ID fallback, legacy aliases, unassigned, real master-name read, conflicting-name refusal at stable ID filters. Scratch DB removed.
PASS scenario 3: actual Calendar JS closure sa Node na may synthetic DOM; 28 assertions sa Month/Week/Agenda/day lists, click handler/details, escaping, mobile Agenda default, multi-day, ID filter, static guard/cache/wrapping checks. Dalawang test-harness setup corrections (selected week at dispatch ng lahat ng click listeners) bago final pass; walang application code change mula sa failure na iyon. Hindi inulit ang passed database scenarios.
HINDI NA-TEST: real Glaiza login/account permissions sa hosting, browser-rendered geometry/screenshots/desktop/mobile appearance, real hosting branch-name source/assignments, live upload/execution, interactive save/import at report/download regression. Existing guards retained by source review; hindi ito full authorization penetration/runtime test. Walang browser o tunay na account login na ginawa.
Hindi binago ang schema, stored schedule/assignment data, Schedule/Report calculations, totals, filters, permissions, notifications, sidebar, uploads, save/import o account links. Display payload lamang ang may dagdag na read queries; hindi ito query-free CSS-only patch.

## Rollback
Ibalik ang anim na naka-backup na hosting files sa parehong destinations, assets/helpers muna at caller pagkatapos. Hard refresh pagkatapos ma-verify ang lumang cache version sa source. Walang database rollback/migration dahil walang binagong business data/schema.
'''
out.mkdir()
manifest={'patch':'V2.702','status':'localhost applied; live pending','prerequisite':'V2.689 Calendar/personnel runtime + V2.688 schema marker 2688; current approved shared helpers','sql':'none','files':[],'inspected_local_dependencies':[],'verification':{'php_checks':php['checks'],'js_checks':js['checks'],'scenarios':3,'browser_visual_verified':False,'glaiza_live_account_verified':False}}
for rel in files:
    data=(root/rel).read_bytes();dest=out/rel;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(data)
    manifest['files'].append({'path':rel,'action':'replace','bytes':len(data),'sha256':sha(data)})
for rel in dependencies:
    data=(root/rel).read_bytes()
    manifest['inspected_local_dependencies'].append({'path':rel,'bytes':len(data),'sha256':sha(data),'included':False,'evidence':'present and clean Git status; hosting not inspected'})
(out/'PATCH_V2_702_README.md').write_text(readme,encoding='utf-8',newline='\n')
(out/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2),encoding='utf-8',newline='\n')
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED)as z:
    for p in sorted(out.rglob('*')):
        if p.is_file():z.write(p,p.relative_to(out).as_posix())
with zipfile.ZipFile(archive)as z:
    assert z.testzip() is None
    assert len(z.namelist())==8
    assert all('\\' not in p and not p.startswith('/') and '..' not in p.split('/') for p in z.namelist())
    for rel in files:assert z.read(rel)==(root/rel).read_bytes()
    for item in manifest['files']:assert sha(z.read(item['path']))==item['sha256'] and len(z.read(item['path']))==item['bytes']
    contents=z.namelist()

entry='''## V2.702 - Audit Calendar assigned staff display (23 October 2026)
Localhost applied; LIVE DEPLOYMENT PENDING. Root cause: Month/Week chips and Agenda/day-list lead text rendered branch_code although saved physical/reporting names were already available. Staff-first labels now use explicit assignment snapshots, exact ACTIVE employee-ID fallback for blank snapshots, and preserved historical imported names; no guessed employee/account links. Click details show Branch name/code, all Assigned staff, Physical count and Reporting. Full branch names come only from the established optional Audit master-table sources; absent/conflicting names read Not available. Month names wrap; Year density behavior and status/type/multi-day/+N more/ID filters remain.
Runtime: audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css; scoped ARCHITECTURE.md and DESIGN.md updated. Sentinel patch-v2.702; JS/CSS ?v=2.702. No SQL/schema/business-data/permission/save/import/report change, only additional display reads. Prerequisite: V2.689 Calendar/personnel runtime + V2.688 schema marker 2688 and installed shared helpers. Four current dependencies present/clean, hashed in manifest and omitted; no missing hosting dependency proven or cumulative resend.
PASS: 2 PHP lint, JS node check; three focused groups: real read-only payload and 8 table hashes (723 schedules, 261 with names), isolated synthetic assignment/history/master/fallback/filter fixtures (scratch removed), actual Calendar closure in Node synthetic DOM (28 assertions: text/click/details/escaping/mobile default/multi-day/filters + static cache/guards/wrapping). PHP groups 2191 assertions. JS harness corrected selected week and full click-listener dispatch before final pass; passed DB groups not repeated. No browser geometry/screenshots, real Glaiza login/account/live permissions, actual hosting names/assignments/upload, interactive save/import or report/download runtime validation. Local has no exact Glaiza Francisco AUDIT account, no assignment links and no full branch-name source; not evidence of missing hosting data. Existing snapshots remain authoritative; missing names are not fabricated.
Delivery: Desktop/PATCH_V2_702_Audit_Calendar_Assigned_Staff folder + .zip; exactly audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css, ARCHITECTURE.md, DESIGN.md, PATCH_V2_702_README.md, PATCH_MANIFEST.json. ZIP CRC/forward-slash paths/hash/bytes/final-local equality verified. Before-files: _codex_backups/V2.702_20261023/. Owner applies backup-first assets/helper then caller, follows Filipino README live checks and confirms deployment separately; rollback restores six files, no DB down migration. Last confirmed-live state is unchanged (V2.700 confirmation concerns Barcode Feedback). Next: owner verifies hosting prerequisite and real Glaiza staff/branch data and browser view; exact continuation files are the four Calendar runtime files above. Do not equate local/Node passes with real browser or live acceptance.
'''
vault_files={'modules/audit-calendar.md': '\n- V2.702 (23 Okt 2026): staff-first Month/Week/Agenda/day event labels from actual ID snapshots or historical saved names; clicked details include branch name/code and all physical/reporting staff; absent/conflicting full branch names remain Not available. JS/CSS ?v=2.702 + sentinel. 3 focused local groups PASS (2191 PHP + 28 Node assertions), 8 tables/723 schedules preserved; no Glaiza/browser/live/save-import/download runtime verification. Four changed Calendar runtime files + ARCHITECTURE/DESIGN, latest-only Desktop PATCH_V2_702_Audit_Calendar_Assigned_Staff + ZIP (8 entries), no SQL, V2.689 runtime/V2.688 schema prerequisite. See [[NEXT]] V2.702 checkpoint.\n'}
backup=root/'_codex_backups/V2.702_20261023/vault'
for rel in ['modules/audit-calendar.md','NEXT.md','reference/patch-history.md']:
    p=vault/rel;assert p.is_file()
    dest=backup/rel;dest.parent.mkdir(parents=True,exist_ok=True);assert not dest.exists();shutil.copy2(p,dest)
    raw=p.read_text(encoding='utf-8-sig');assert '## V2.702 - Audit Calendar assigned staff display' not in raw
    if rel in vault_files:updated=raw+vault_files[rel]
    elif rel=='NEXT.md':
        marker='## V2.701 - Admin Installation Feedback review hotfix'
        assert raw.count(marker)==1
        updated=raw.replace(marker,entry+'\n'+marker)
    else:
        end=raw.find('\n# ')
        assert end>=0
        pos=raw.find('\n',end+1)
        updated=raw[:pos+1]+'\n'+entry+'\n'+raw[pos+1:]
    p.write_text(updated,encoding='utf-8',newline='\n')
    assert 'V2.702' in p.read_text(encoding='utf-8')
summary={'zip':str(archive),'bytes':archive.stat().st_size,'sha256':sha(archive.read_bytes()),'contents':contents,'vault_updated':['modules/audit-calendar.md','NEXT.md','reference/patch-history.md'],'unchanged_dependency_resend':False}
(work/'delivery.json').write_text(json.dumps(summary,indent=2),encoding='utf-8')
print(json.dumps(summary,indent=2))
