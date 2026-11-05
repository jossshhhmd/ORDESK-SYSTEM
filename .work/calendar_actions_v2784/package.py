from pathlib import Path
import hashlib, json, shutil, zipfile

root=Path.cwd(); desktop=Path(r'C:\Users\John Joshua\Desktop')
name='PATCH_V2_784_Calendar_Activity_Actions'
target=desktop/name; archive=desktop/(name+'.zip')
if target.exists() or archive.exists(): raise SystemExit('Delivery path exists; refusing to overwrite.')
backup=root/'_codex_backups/V2_784_Calendar_Actions_20261105'
paths=['audit_calendar.php','audit_time_off.php','assets/audit_calendar.js','helpers/audit_calendar_daily.php','helpers/audit_calendar_requests.php','helpers/audit_calendar_corrections.php','migrations/audit_calendar_activity_corrections.sql']
prior=json.loads((root/'.work/calendar_ho_requests_v2783/PATCH_V2_783_Head_Office_RD_Leave/PATCH_MANIFEST.json').read_text(encoding='utf-8'))
prior_files={f['path']:f for f in prior['files']}
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
for path in paths[:5]:
    if sha(backup/path)!=prior_files[path]['sha256']:raise SystemExit('V2.783 baseline mismatch: '+path)
deps=[f for f in prior['files'] if f['path'] not in paths]
for f in deps:
    if sha(root/f['path'])!=f['sha256']:raise SystemExit('Dependency drift: '+f['path'])
target.mkdir(); files=[]
for path in paths:
    src=root/path; dst=target/path;dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(src,dst)
    files.append({'path':path,'action':'replace' if (backup/path).is_file() else 'add','bytes':dst.stat().st_size,'sha256':sha(dst),'before_sha256':sha(backup/path) if (backup/path).is_file() else None})
manifest={'patch':'V2.784','author':'Codex','date':'2026-11-05','status':'LOCAL / PACKAGED; hosting unverified',
    'prerequisite':'Exact V2.783 runtime and existing V2.777/V2.688 schema; apply V2.784 additive SQL first after backup.',
    'files':files,'unchanged_v2783_dependencies':[{'path':f['path'],'sha256':f['sha256']} for f in deps],
    'limits':['No browser/device/real role/live/restore acceptance.','Native original staff/date remains reserved after correction/removal.']}
(target/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
readme='''# PATCH V2.784 — Calendar Activity Actions

Kailangan muna: V2.783, kasama ang V2.777 daily at V2.688 personnel schema. I-compare ang SHA-256 ng bawat papalitang file at dependency sa PATCH_MANIFEST.json. Ang screenshot ng page o pagkakaroon ng ZIP ay hindi patunay ng eksaktong installed baseline. Kung hindi tugma o hindi tiyak, huwag mag-overwrite; i-verify muna ang hosting baseline.

## Ano ang binago
- TC lang (effective Audit TC) ang maaaring mag-edit ng petsa, staff at activity o mag-remove ng isang daily activity sa Calendar. May kumpirmasyon ang Remove. Sakop ang imported at native entries. Nananatili ang original import/request at correction history; walang automatic na pagbabago sa approval decision.
- Ang Add schedule > Head Office activity ay nagpapakita ng Date, Time at Staff sa parehong drawer. Ang dating Head Office links ay papunta rin sa drawer.
- Import Undo ay hihinto kung may corrected entries ang batch; ang re-import ng parehong original ay hindi tahimik na magbabalik ng inalis na entry. May server-side TC, CSRF, validation at conflict checks.

## Mahahalagang limitasyon
- Kapag native Head Office o approved-request entry ang inalis o inilipat, nananatiling reserved ang ORIHINAL na staff/date dahil sa umiiral na unique index. Hindi pa ito maaaring i-rebook sa parehong staff/date; humingi muna ng administrator review. Walang awtomatikong pagbura ng source/history.
- Ang approved RD/Leave request at decision ay nananatiling orihinal; ang correction ay sa Calendar activity. Maaaring hindi na magkatugma ang dating request at corrected Calendar entry; makikita ang corrected source label.
- Hindi pa na-test ang real browser/phone, actual account/acting-as, hosting, restore o live database. Ang isolated fixture checks ay hindi live acceptance.

## Mga file at saan ilalagay
- audit_calendar.php → project root (replace)
- audit_time_off.php → project root (replace)
- assets/audit_calendar.js → assets/ (replace)
- helpers/audit_calendar_daily.php → helpers/ (replace)
- helpers/audit_calendar_requests.php → helpers/ (replace)
- helpers/audit_calendar_corrections.php → helpers/ (new)
- migrations/audit_calendar_activity_corrections.sql → migrations/ (new; patakbuhin nang mano-mano sa tamang database)
- PATCH_MANIFEST.json at README na ito → dokumentasyon; hindi kailangang i-upload bilang runtime.

## Backup at manual upload
1. I-verify ang baseline hashes; gumawa at i-verify ang backup ng database at bawat live file na papalitan. Itala rin kung aling files ang bago. Walang automatic deploy sa package na ito.
2. SQL ay KAILANGAN at additive; hindi ito awtomatikong pinatakbo. Sa phpMyAdmin, piliin muna ang tamang ORDESK database sa kaliwa (para maiwasan ang #1046), pagkatapos Import ang migrations/audit_calendar_activity_corrections.sql. Kung walang CREATE privilege, huminto at ipaayos sa database administrator.
3. I-verify ang table gamit ang `SHOW TABLES LIKE 'audit_cal_activity_corrections';`, `DESCRIBE audit_cal_activity_corrections;` at `SHOW INDEX FROM audit_cal_activity_corrections;`. Siguruhing InnoDB at kumpleto ang columns/indexes na nasa SQL. Kung kulang o mali ang table, huwag ituloy ang upload. Kapag kulang ang setup, correction at kaugnay na calendar writes fail closed para hindi maitago ang history.
4. I-upload ang pitong files sa eksaktong relative paths sa itaas; palitan lamang ang matching files. I-hard refresh.

## Paano i-verify sa live
1. Calendar: View Page Source, hanapin `patch-v2.784-calendar-actions` at `assets/audit_calendar.js?v=2.784`; i-check ang Last Modified ng files at mag-hard refresh.
2. Gamit ang kontroladong test entry, buksan ang date at activity bilang TC; subukan ang edit at Remove confirmation. Subukan non-TC at System Admin acting as non-TC: dapat walang edit/remove at rejected ang direct POST. I-check ang sariling Calendar ng tamang staff at privacy.
3. Add schedule > Head Office: tiyaking form ay nasa parehong drawer; subukan valid at conflict. Suriin ang imported batch Undo/re-import at approved request history gamit ang kontroladong test data at database backup.

## Rollback
Ibalik nang magkakatugma ang lahat ng backed-up runtime files; huwag awtomatikong burahin ang bagong table o correction history. Kapag may na-save nang corrections, maaaring lumabas muli ang original entries sa lumang runtime, kaya itigil muna ang writes at ipa-review ang data bago rollback. I-verify ang restore at access pagkatapos.

Local check: PHP lint, JS syntax, DOM harness (hindi browser), 76 isolated MariaDB fixture assertions, migration repeat/preservation at ZIP/hash checks. Walang actual app/live database migration, live upload, deploy o commit. Local file backups: _codex_backups/V2_784_Calendar_Actions_20261105/.
'''
(target/('README_'+name+'.md')).write_text(readme,encoding='utf-8')
with zipfile.ZipFile(archive,'x',compression=zipfile.ZIP_DEFLATED) as z:
    for f in sorted(target.rglob('*')):
        if f.is_file():z.write(f,f.relative_to(target).as_posix())
with zipfile.ZipFile(archive) as z:
    if z.testzip() is not None:raise RuntimeError('ZIP CRC failed')
    expected={f.relative_to(target).as_posix() for f in target.rglob('*') if f.is_file()}
    if set(z.namelist())!=expected or any('\\' in n for n in z.namelist()):raise RuntimeError('ZIP paths mismatch')
    for f in files:
        if hashlib.sha256(z.read(f['path'])).hexdigest()!=f['sha256']:raise RuntimeError('ZIP hash mismatch '+f['path'])
receipt={'folder':str(target),'zip':str(archive),'zip_sha256':sha(archive),'entries':len(expected),'files':paths,'status':'LOCAL / PACKAGED; not deployed'}
(root/'.work/calendar_actions_v2784/package_receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
print(json.dumps(receipt,indent=2))
