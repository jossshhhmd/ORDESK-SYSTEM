from pathlib import Path
import shutil, zipfile, hashlib
root=Path.cwd(); desktop=Path.home()/'Desktop'; folder=desktop/'PATCH_V2_748_Inventory_Per_Staff'; zpath=folder.with_suffix('.zip')
if folder.exists() or zpath.exists(): raise SystemExit('Delivery already exists; not overwriting')
folder.mkdir(); (folder/'helpers').mkdir()
for name in ['audit_calendar.php','helpers/audit_calendar_xlsx.php']:
    shutil.copy2(root/name, folder/name)
readme='''PATCH V2.748 - Branch Inventory Monitoring per Staff

REVIEW ONLY. Kailangan muna: V2.747 at ang V2.746/V2.745/V2.744/V2.743 chain at kinakailangang SQL. Hindi pa verified ang aktuwal na hosting baseline; wala ring local V2.747 package na nahanap sa inaasahang Desktop path. I-verify muna bago mag-install.

Mga file at lokasyon sa server:
- audit_calendar.php -> system root/audit_calendar.php
- helpers/audit_calendar_xlsx.php -> system root/helpers/audit_calendar_xlsx.php
Walang bagong SQL. Walang asset na binago; walang bagong ?v= bump.
I-backup muna ang kasalukuyang dalawang file. Para sa rollback, ibalik ang parehong backup.

Paano i-verify sa live pagkatapos ng owner-controlled installation: View Page Source at hanapin ang patch-v2.748; suriin ang Last Modified ng dalawang file at mag-hard refresh. Subukan ang single/shared assignments, empty/inactive staff, filters/date/pagination at Excel staff sheets kasama ang Staff Activity. Ang name-only assignment na walang employee link ay kailangang i-review; walang awtomatikong pagtutugma.
PHP syntax at synthetic workbook fixture lang ang na-check. Hindi na-test ang browser, aktuwal na database/role flow, Excel UI, hosting baseline o deployment.
'''
(folder/'README_FILIPINO.txt').write_text(readme,encoding='utf-8')
with zipfile.ZipFile(zpath,'w',zipfile.ZIP_DEFLATED) as z:
    for file in sorted(folder.rglob('*')):
        if file.is_file(): z.write(file,file.relative_to(folder).as_posix())
with zipfile.ZipFile(zpath) as z:
    assert z.testzip() is None
    print('ZIP:',zpath,'CONTENTS:',z.namelist())
