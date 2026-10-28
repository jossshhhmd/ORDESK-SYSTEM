from pathlib import Path
import hashlib, json, shutil, zipfile, os
sql_src=Path('output/PATCH_V2_738_Audit_Inventory_Auto/sql/V2_738_report_submitted_at.sql')
files=['audit_calendar.php','helpers/audit_calendar.php','helpers/audit_field_reports.php','assets/audit_calendar.css','assets/audit_calendar.js']
name='PATCH_V2_738_Audit_Inventory_Auto'
readme='''PATCH V2.738 - Branch Inventory Monitoring: kusang report date at closed date

Kailangan muna ang: V2.737 (Branch Inventory Monitoring), na-deploy na.

MAHALAGA: may SQL ang patch na ito (additive lang, walang binubura). Ligtas i-upload ang code kahit hindi pa napapatakbo ang SQL; gagana ang page at magfa-fallback sa audit_cal_staff_updates. Para ma-save ang report_submitted_at sa row, patakbuhin ang SQL.

Mga binago:
- Kapag nag-submit ng REPORT ang staff, kusang isinusulat ang report_submitted_at sa inventory row (isang beses lang) at may History Log.
- Kapag nag-close ang Audit TC, kung blanko ang petsa = petsa ngayon (hindi na kailangang i-type). Hindi napapalitan ang petsang naka-save na.
- Branch Inventory Monitoring: naka-sort ayon sa Inventory Date; default na may petsa lang, may toggle "Ipakita ang wala pang date".
- Column na "Status" ay "Branch status", at may bagong "Audit status" (PLANNED / REPORTING / REPORT SUBMITTED / CLOSED / LATE).
- Bagong button na "Export Excel (CSV)" na may 13 columns ng Excel (Audit TC lang).

HAKBANG:
1. I-backup ang live: audit_calendar.php, helpers/audit_calendar.php, helpers/audit_field_reports.php, assets/audit_calendar.css, assets/audit_calendar.js.
2. Sa phpMyAdmin, PILIIN MUNA ANG TAMANG DATABASE ng live, tapos i-run ang sql/V2_738_report_submitted_at.sql (additive, idempotent; puwedeng ulitin).
3. Verify ng SQL: ang huling SELECT ng file ay dapat magpakita ng report_submitted_at | datetime | YES.
4. I-upload ang mga file ayon sa folder: assets/ (css, js), helpers/ (dalawang php), at audit_calendar.php sa root.
5. View Page Source ng Audit Calendar: hanapin ang patch-v2.738 at ?v=2.738 sa css/js. Mag-hard refresh.
6. Subukan (3 scenario): (a) mag-submit ng report ang staff, may report_submitted_at sa row; (b) mag-close ang Audit TC nang blanko ang petsa, dapat petsa ngayon ang ma-save; (c) i-click ang Export Excel (CSV), 13 columns, M/D/YYYY.
7. Rollback: ibalik ang limang backup file. Puwedeng iwan ang bagong column (hindi nakakasira).

Hindi pa verified: browser/visual (125% zoom at phone), aktuwal na submit/close laban sa live DB, pagpapatakbo ng SQL sa MySQL, at "System Admin acting as" sa runtime. Lumipas ang php -l at node --check. Ang mga lumang Area na halo (VISAYAS, MM3, OFJI) ay hindi binago; kailangan ng mapping mula kay John bago ayusin.
'''
for dest_root in (Path('output')/name, Path(os.path.expanduser('~/Desktop'))/name):
    if dest_root.exists():
        for p in sorted(dest_root.rglob('*'), reverse=True):
            if p.is_file() and p.suffix!='.sql' or (p.is_file() and p.parent.name!='sql'): p.unlink()
    for f in files:
        d=dest_root/f; d.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(f,d)
    d=dest_root/'sql'/sql_src.name; d.parent.mkdir(parents=True,exist_ok=True)
    if d.resolve()!=sql_src.resolve(): shutil.copy2(sql_src,d)
    (dest_root/'README_FILIPINO.txt').write_text(readme,encoding='utf-8')
    allf=files+['sql/'+sql_src.name]
    (dest_root/'MANIFEST.json').write_text(json.dumps({f:hashlib.sha256((dest_root/f).read_bytes()).hexdigest() for f in allf},indent=2),encoding='utf-8')
    z=str(dest_root)+'.zip'
    with zipfile.ZipFile(z,'w',zipfile.ZIP_DEFLATED) as zf:
        for p in sorted(dest_root.rglob('*')):
            if p.is_file(): zf.write(p,p.relative_to(dest_root).as_posix())
    with zipfile.ZipFile(z) as zf:
        assert zf.testzip() is None
        print(z); print('\n'.join(zf.namelist()))
