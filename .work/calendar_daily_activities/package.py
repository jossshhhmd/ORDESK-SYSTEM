"""Build the explicit latest-task-only delivery; never deploy or execute its SQL."""
import hashlib
import json
from pathlib import Path
import shutil
import sys
import zipfile

root=Path(__file__).resolve().parents[2]
work=Path(__file__).resolve().parent
name='PATCH_V2_777_Audit_Calendar_Daily_Activities'
stage=work/name
files=['audit_calendar.php','assets/audit_calendar.js','assets/audit_calendar.css','assets/audit_field_operations.js','helpers/audit_field_operations.php','helpers/audit_field_view.php','helpers/audit_calendar_daily.php','helpers/audit_calendar_daily_view.php','migrations/audit_calendar_daily_activities.sql']
modified=files[:6]
baseline=root/'_codex_backups/V2_777_Daily_Activities_20261105'
sha=lambda path:hashlib.sha256(path.read_bytes()).hexdigest()
dependencies=['helpers/audit_calendar.php','helpers/audit_personnel.php','helpers/audit_branch_catalog.php','helpers/audit_field_reports.php','assets/audit_field_operations.css']
manifest={'patch':'V2.777','date':'2026-11-05','author':'Codex','dependency':'V2.776-compatible existing runtime/personnel/field schema; hosting baseline UNVERIFIED','files':[{'path':rel,'bytes':(root/rel).stat().st_size,'sha256':sha(root/rel),'baseline_sha256':sha(baseline/rel) if rel in modified else None} for rel in files],'unchanged_local_dependencies':[{'path':rel,'sha256':sha(root/rel)} for rel in dependencies],'sql':'Two additive daily-only tables. Manual selected-database apply after verified backup; not run on hosting.','checks':'See README; workbook, isolated DB/concurrency/security and synthetic Calendar/own-scope contracts passed; PHP/JS lint passed. No browser/hosting/live import/restore checks.'}
readme='''# V2.777 - Daily activities sa Audit Calendar
Petsa: 5 Nobyembre 2026. Gumawa: Codex. Para sa manual upload lamang; walang automatic deployment.

## Kailangan muna / baseline
Kailangan muna: V2.776-compatible ORDESK runtime at existing Audit Personnel/Field Operations setup (V2.688/V2.704 at mga naunang applied update).
Hindi verified ang kasalukuyang hosting baseline. Huling buong patch upload na tahasang recorded sa shared checkpoint: V2.751; hindi ito patunay na pareho na ang live at local files.
Bago mag-upload, ihambing ang live existing files sa baseline_sha256 ng MANIFEST.json at tiyaking compatible ang unchanged_local_dependencies. Kung iba/may mas bagong edits o kulang na dependency, HUMINTO at ipa-check muna ang eksaktong hosting files; huwag basta i-overwrite o mag-assume na installed ang lumang patches.
Hindi cumulative ang ZIP na ito. Buong laman ng bawat file na binago sa task na ito ang kasama; walang ipinagpalagay na missing dependency na idinagdag.

## Ano ang naayos
May hiwalay na Import daily activities para basahin ang DAILY SCHEDULE sheet: branch visit/reporting, H.O, RD, leave, holiday at lahat ng nonblank text. Isang source cell = isang staff/date activity; orihinal na text at source label/cell ang itinatago.
Calendar Month/Week/Agenda/Year at sariling staff schedule ay may read-only daily activity cards/details. Ang inventory events, KPI/report totals, late-report at Not yet scheduled counts ay hiwalay. Hindi ginagawang inventory visit ang RD o H.O.
Sa eksaktong #02_CALENDAR  (1).xlsx na na-check: 2,542 activities, 12 buwan. Hindi kasama ang workbook o personal data sa ZIP.

## Eksaktong upload files at destination
I-extract sa computer; i-upload mula sa loob ng patch folder papunta sa ORDESK application root, panatilihin ang subfolders:
- audit_calendar.php -> root/audit_calendar.php
- assets/audit_calendar.js -> assets/
- assets/audit_calendar.css -> assets/
- assets/audit_field_operations.js -> assets/
- helpers/audit_field_operations.php -> helpers/
- helpers/audit_field_view.php -> helpers/
- helpers/audit_calendar_daily.php -> helpers/ (bago)
- helpers/audit_calendar_daily_view.php -> helpers/ (bago; hiwalay na import UI)
- migrations/audit_calendar_daily_activities.sql -> migrations/ (bago)
README_FILIPINO.md at MANIFEST.json ay gabay/hash record; hindi kailangang i-upload sa public site. Walang config/database.php, credentials, tests, fixtures, uploads o installer na kasama.

## Backup at manual installation
1. I-verify muna ang baseline/dependencies sa itaas. Gumawa at i-verify ang backup ng live database at anim na existing files na papalitan; magtabi ng rollback copy sa labas ng public site. Kopya ng local before-files ay nasa workspace _codex_backups/V2_777_Daily_Activities_20261105, hindi sa ZIP.
2. Sa phpMyAdmin, PILIIN MUNA ang tamang live ORDESK database. Import migrations/audit_calendar_daily_activities.sql pagkatapos ng verified backup. Dalawang bagong InnoDB tables lang: audit_cal_daily_batches at audit_cal_daily_activities. Walang existing inventory/personnel table na binabago. Rerunnable ang CREATE IF NOT EXISTS; hindi nito nire-repair ang unknown partial schema.
3. Suriin ang SHOW COLUMNS / SHOW INDEX results sa SQL at engines sa phpMyAdmin. Kailangang kumpleto ang columns, AUTO_INCREMENT IDs at unique indexes. Kapag may setup-unavailable notice, huminto at ipa-check; huwag mag-reset ng existing tables.
4. I-upload ang siyam na runtime/SQL files sa tamang paths. Hindi pa nito ipinapasok ang daily data.
5. Mag-hard refresh. Pagkatapos lang nito gawin ang deliberate daily import sa susunod na seksyon. Walang automatic re-import/backfill o live SQL na pinatakbo ni Codex.

## Paano ibalik ang daily schedule mula sa na-import nang workbook
1. Bilang authorized Audit Coordinator/System Admin sa tamang effective workspace, buksan Audit Calendar > Import Excel > Import daily activities. HUWAG gamitin ang Delete Imported Audit Data o ang lumang Commit Import para sa recovery na ito.
2. Piliin ang orihinal na Excel, pindutin Read daily activities. Tingnan ang months, nonblank count, validation errors at source preview. Gamit ang eksaktong na-check na file, inaasahan ang 2,542 activities sa 2026-01 hanggang 2026-12.
3. Kumpirmahin ang Directory employee para sa bawat source label. Suggestions lang ang exact-name candidates; walang automatic select/fuzzy identity. I-check ang Employee Code at tunay na tao, lalo na ang spelling variants tulad ng ANNE/ANNIE, MARJORE/MARJORIE at maikling lumang pangalan. Hindi nito binabago ang account links o Directory employment.
4. Kung walang verified historical match, iwanang Unresolved at tahasang i-acknowledge. Coordinator lang ang makakakita ng ganoong activity; hindi ito ibibigay sa isang staff account na hinulaan lang.
5. Pindutin Commit daily activities kapag tama ang preview/mappings. Identical entries skip; changed text/identity or duplicate staff/date conflicts block the whole transaction. Walang silent overwrite o partial import. Parehong mapping ang gamitin sa repeat upload; huwag palitan nang basta-basta ang existing mapping.
6. Sa Calendar, piliin Year 2026 / November. Halimbawa Nov 5: Glaiza H.O 8-5; Hayden/Marjore LZRO; Anne/Janelle MANI. Nakikita rin ang RD/H.O/leave. Staff filter at sariling My Audit Schedule ay sumusunod lang sa confirmed immutable identity.
7. Year/month/staff/text filters ang gamit sa daily activity. Inventory-only area/company/type/status filters ay para sa inventory. Daily cards ay read-only; walang inventory/report/field-status action sa kanila.

## Paano i-verify sa live
- View Page Source: hanapin <!-- patch-v2.777-daily-activities --> at assets/audit_calendar.css?v=2.777, assets/audit_calendar.js?v=2.777, assets/audit_field_operations.js?v=2.777.
- Suriin ang Last Modified at tamang destination ng lahat ng siyam na files; hard refresh / clear cached asset kung kailangan.
- I-check ang November/date/staff sa aktuwal na Calendar at sariling staff account; mag-check ng expected source text/details. Dapat hindi madagdagan ang inventory KPI/report totals dahil lang sa daily import.
- Hindi browser/live acceptance proof ang sentinel, ZIP hash o PHP lint; ikaw pa ang magve-verify ng actual hosting behavior.

## Undo / rollback
- Para bawiin ang isang daily import, sa Daily import history piliin ang tamang batch at i-type UNDO DAILY IMPORT. Deliberate coordinator action ito pagkatapos ng verified backup. Ang unchanged daily rows na TUNAY na INSERTED ng batch lang ang aalisin; hindi ang skipped older rows, inventories, assignments, field events o reports.
- Kung nabago ang receipt rows o may bagong dependency, blocked ang Undo; huwag piliting mag-delete o mag-reset. Ipa-review ang records/backup.
- File rollback: ibalik ang anim na before-files mula sa verified hosting backup at hard refresh. Hindi kailangang DROP ang dalawang additive tables. Ang DB restore o manual schema/data deletion ay hiwalay na owner-controlled action; huwag gawin nang awtomatiko.

## Actual checks at limits
PASS: RED-first native workbook parser tests (2,542 activities/12 months, exact November examples, invalid dates/formula/structure/text); isolated MariaDB recovery/security/schema readiness and real two-process concurrent commits under MYSQLI_REPORT_OFF; original inventory sentinel unchanged; receipt-only undo/replay/conflicts. Fixture database lang ang ginamit, hindi application DB.
PASS: synthetic Node VM/DOM coordinator views, day/details/+N, inventory-count isolation, escaped text/IDs, own monthly refresh; actual PHP own-scope reads reject spoofed staff and exclude unresolved identities; escaped server fallback and empty period-intersection correction; syntax checks at focused diff review.
Code simplification: hiwalay na display events/import helper at shared own-daily composer; bounded classification query at one receipt query, walang bagong dependency/unrelated refactor. Five-axis review covered correctness/readability/architecture/security/performance; identified fixes were rechecked.
HINDI VERIFIED: actual browser/layout/focus/mobile, live permissions/hosting baseline, production SQL/import/undo, backup restore at owner acceptance. Walang deploy/commit.
Found but left alone: legacy inventory-only behavior kapag disjoint ang month/quarter filters; daily entries are fixed, pero hindi ginalaw ang existing inventory/report count semantics sa scoped patch na ito. Separate follow-up iyon.
Limit: saved Excel formula values ang binabasa; missing/error caches block commit, hindi ito Excel recalculation. Daily sheet/shared text bawat isa hanggang 16MiB uncompressed, 50,000 activities; mas malaking workbook needs explicit review.
'''
stage.mkdir(exist_ok=False)
for rel in files:
    dest=stage/rel;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/rel,dest)
(stage/'README_FILIPINO.md').write_text(readme,encoding='utf-8')
(stage/'MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
archive=work/(name+'.zip')
expected=set(files+['README_FILIPINO.md','MANIFEST.json'])
with zipfile.ZipFile(archive,'x',zipfile.ZIP_DEFLATED) as z:
    for rel in sorted(expected):z.write(stage/rel,arcname=rel)
with zipfile.ZipFile(archive) as z:
    assert set(z.namelist())==expected and z.testzip() is None
    assert all('\\' not in n and not n.startswith('/') and '..' not in Path(n).parts for n in z.namelist())
    for entry in manifest['files']:assert hashlib.sha256(z.read(entry['path'])).hexdigest()==entry['sha256']
receipt={'patch':'V2.777','folder':str(stage),'zip':str(archive),'zip_sha256':sha(archive),'zip_entries':sorted(expected),'runtime_count':len(files),'hosting_baseline':'UNVERIFIED','deployed':False}
if '--deliver' in sys.argv:
    desktop=Path('C:/Users/John Joshua/Desktop');delivered=desktop/name;delivered_zip=desktop/archive.name
    if delivered.exists() or delivered_zip.exists():raise RuntimeError('Never overwrite an existing delivery')
    shutil.copytree(stage,delivered);shutil.copy2(archive,delivered_zip)
    assert sha(delivered_zip)==sha(archive)
    for rel in expected:assert sha(delivered/rel)==sha(stage/rel)
    receipt.update(folder=str(delivered),zip=str(delivered_zip))
(work/'package_receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print(json.dumps(receipt))
