from pathlib import Path
from hashlib import sha256
from zipfile import ZipFile, ZIP_DEFLATED
import json, shutil

root=Path.cwd()
stage=root/'.work/calendar_privacy_v2778/PATCH_V2_778_Calendar_Privacy'
stage.mkdir(parents=True, exist_ok=True)
files=['audit_calendar.php','assets/audit_calendar.js','assets/audit_calendar.css']
before=root/'_codex_backups/V2_778_Calendar_Privacy_20261105'
hashes={}
for name in files:
    src=root/name; dest=stage/name; dest.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(src,dest)
    hashes[name]={'sha256':sha256(src.read_bytes()).hexdigest(),'before_sha256':sha256((before/Path(name).name).read_bytes()).hexdigest()}
readme='''# V2.778 Calendar privacy at schedule counts

Kailangan muna: V2.777-compatible runtime at daily activities setup. Ihambing muna ang live files sa before_sha256 ng MANIFEST.json; kung iba ang baseline o may mas bagong pagbabago, huminto at ipa-review bago mag-overwrite.

Bago mag-upload, gumawa at i-verify ang backup ng tatlong existing live files at database. Walang SQL o data migration sa patch na ito.

Upload mula sa loob ng folder, panatilihin ang paths:
- audit_calendar.php -> application root
- assets/audit_calendar.js -> assets/
- assets/audit_calendar.css -> assets/

Itinatago ng Calendar ang destination sa mga view at tooltip hanggang buksan ang date. Ang daily at inventory counts sa Schedule Monitoring ay magkahiwalay; daily count ay confirmed staff mapping lamang at kasama ang Leave/Rest Day. Unlinked records ay hindi awtomatikong ina-assign. Ang daily count ay para sa kasalukuyang napiling year/period/search, hindi lamang sa buwan na nakabukas sa calendar.

Paano i-verify sa live: View Page Source hanapin <!-- patch-v2.778-calendar-privacy --> at assets/audit_calendar.js?v=2.778, assets/audit_calendar.css?v=2.778. Suriin ang Last Modified ng tatlong file at mag-hard refresh. I-check ang Month/Week/Agenda/Year, click date, staff-filtered View assignments at hiwalay na counts. Ang sentinel at hash ay hindi patunay ng kumpletong live behavior. Ibalik ang tatlong verified live backup files kung kailangan ng rollback.

Checks: synthetic privacy/date detail at PHP count/filter/unavailable fixture, JS syntax, PHP lint, diff check. Hindi na-test sa browser o live hosting/database; i-verify ng owner. Presentation privacy lamang ito, hindi server access control; makikita ang detalye kapag binuksan ang date.
'''
(stage/'README_FILIPINO.md').write_text(readme,encoding='utf-8')
(stage/'MANIFEST.json').write_text(json.dumps({'patch':'V2.778','requires':'V2.777 compatible','files':hashes},indent=2)+'\n',encoding='utf-8')
zip_path=stage.with_suffix('.zip')
with ZipFile(zip_path,'w',ZIP_DEFLATED) as z:
    for path in sorted(stage.rglob('*')):
        if path.is_file(): z.write(path,path.relative_to(stage).as_posix())
with ZipFile(zip_path) as z:
    if z.testzip(): raise RuntimeError('ZIP CRC error')
    print('\n'.join(z.namelist()))
print('ZIP SHA256',sha256(zip_path.read_bytes()).hexdigest())
