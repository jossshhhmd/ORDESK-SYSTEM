from pathlib import Path
import hashlib, json, shutil, zipfile, os
files=['audit_calendar.php','assets/audit_calendar.css']
name='PATCH_V2_741_Audit_Inventory_Table_Polish'
readme='''PATCH V2.741 - Branch Inventory Monitoring table UI/UX polish

Kailangan muna ang: V2.740 (Audit Inventory Sort Pages).
Walang SQL. Walang bagong DB column. Presentation lang.

Mga binago:
- Header ng table: light blue (kapareho ng ibang table ng system), hindi na dark navy.
- 14 columns -> 11. Ang Area, Outlet type at Branch status ay nasa maliit na linya sa ilalim ng Branch.
- Ang "View / Edit" ay buo na (nasa loob ng Activity / report cell), hindi na putol.
- Activity / report: pill, Report submitted (may dot), at bawat tao sa sariling linya.
- Row separators, zebra at hover. Ang "Live system records" ay nasa ilalim ng title.

HAKBANG:
1. I-backup ang live: audit_calendar.php, assets/audit_calendar.css.
2. I-upload ang dalawang file sa parehong path.
3. View Page Source ng Audit Calendar: hanapin ang patch-v2.741 at audit_calendar.css?v=2.741. Hard refresh.
4. Subukan (3 scenario): (a) desktop: light blue header, buo ang View / Edit; (b) row na maraming tao sa Activity: nababasa, walang overlap; (c) 1100px pababa: may horizontal scroll, walang overlap.
5. Rollback: ibalik ang dalawang backup file.

Hindi pa verified: browser/visual (lapad sa 125% zoom, phone). Lumipas ang php -l.
'''
for dest_root in (Path('output')/name, Path(os.path.expanduser('~/Desktop'))/name):
    if dest_root.exists(): shutil.rmtree(dest_root)
    for f in files:
        d=dest_root/f; d.parent.mkdir(parents=True,exist_ok=True); shutil.copy2(f,d)
    (dest_root/'README_FILIPINO.txt').write_text(readme,encoding='utf-8')
    (dest_root/'MANIFEST.json').write_text(json.dumps({f:hashlib.sha256((dest_root/f).read_bytes()).hexdigest() for f in files},indent=2),encoding='utf-8')
    z=str(dest_root)+'.zip'
    with zipfile.ZipFile(z,'w',zipfile.ZIP_DEFLATED) as zf:
        for p in sorted(dest_root.rglob('*')):
            if p.is_file(): zf.write(p,p.relative_to(dest_root).as_posix())
    with zipfile.ZipFile(z) as zf:
        assert zf.testzip() is None
        print(z, zf.namelist())
