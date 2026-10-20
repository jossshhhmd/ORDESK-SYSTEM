from pathlib import Path
import shutil, json, hashlib, zipfile, sys

work=Path(__file__).resolve().parent
root=work.parents[1]
stage=work/'PATCH_V2_687'
sources=[
 'AGENTS.md','CLAUDE.md','adjustment_report.php','audit_dashboard.php','audit_calendar.php','dorm.php',
 'assets/dashboard_table_totals.js','assets/adjustment_overview.js','assets/adjustment_overview.css',
 'assets/charges_overview.js','assets/charges_overview.css','assets/dashboard_report_export.js',
 'helpers/adjustment_dashboard_view.php',
 # Explicit runtime/style dependencies; included even though unchanged in this patch.
 'assets/dashboard_report_export.css','helpers/adjustment_overview.php',
 'helpers/adjustment_download_report.php','helpers/dashboard_report_export.php'
]
dependencies=sources[-4:]
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()

if '--deliver' in sys.argv:
    manifest=json.loads((stage/'PATCH_MANIFEST.json').read_text(encoding='utf-8'))
    for item in manifest['files']:
        assert sha(stage/item['path'])==item['sha256'],item['path']
    for file in sources: assert sha(root/file)==sha(stage/file),f'Source drift: {file}'
    desktop=Path(r'C:\Users\John Joshua\Desktop')
    target=desktop/'PATCH_V2_687'
    target_zip=desktop/'PATCH_V2_687.zip'
    assert not target.exists() and not target_zip.exists(),'Refusing to overwrite an existing delivery'
    shutil.copytree(stage,target)
    shutil.copy2(work/'PATCH_V2_687.zip',target_zip)
    with zipfile.ZipFile(target_zip) as z:
        assert z.testzip() is None
        assert all('\\' not in name for name in z.namelist())
        assert sorted(z.namelist())==sorted(p.relative_to(target).as_posix() for p in target.rglob('*') if p.is_file())
        for name in z.namelist(): assert hashlib.sha256(z.read(name)).hexdigest()==sha(target/name)
    print(json.dumps({'folder':str(target),'zip':str(target_zip),'files':sum(p.is_file() for p in target.rglob('*')),'zipBytes':target_zip.stat().st_size,'verified':True}))
    sys.exit()

stage.mkdir(exist_ok=True)
for file in sources:
    dest=stage/file;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(root/file,dest)
for source,dest in [('audit.md','AUDIT_V2_687.md'),('VAULT_NOTE_V2_687.md','VAULT_NOTE_V2_687.md')]:shutil.copy2(work/source,stage/dest)

readme='''# PATCH V2.687 — TABLE TOTAL RULE

Kailangan muna: V2.683 (huling kumpirmadong live baseline sa NEXT.md).
Walang SQL. Walang pagbabago sa database/query, stored figures o bagong chart type. Hindi awtomatikong dine-deploy sa live.

## Naayos
Iisang shared helper ang signed totals at footer ng lahat ng 10 Adjustment Table chart card; selected periods/years lang ang sum at hiwalay ang Qty/SKU/Records. Negative values ay kasama. May Total bawat metric, existing year subtotals/change ay hindi dinodoble. % Total ay formula ng Charges: signed row total / sum ng absolute row totals × 100.
May footer na rin ang Monthly/Quarterly Calculation (Records at Positive/Negative/Net, bawat column hiwalay). Charges annual Table path lang ang may bagong Total/footer; existing period pivot computations ay hindi binago. Saved Adjustment sort at uppercase header measurement ay tugma na sa report copy/capture.
Ang XLSX ay kumukuha ng parehong table columns, values, shares, order at grand total. Ang Preview/PPTX/PDF/JPG/PNG ay gumagamit ng existing shared 16:9 layout/capture; min font/gate ay pinanatili. Hatiin lamang kung hindi kasya. Detalyadong bago/pagkatapos: AUDIT_V2_687.md.

## Mga file at eksaktong patutunguhan
Project root ang folder na kinaroroonan ng `adjustment_report.php` sa live, hindi ang parent ng web root.

| File sa package | Ilalagay sa live | Dahilan |
|---|---|---|
'''
reasons={
 'AGENTS.md':'Isang linyang TABLE TOTAL rule; project instructions',
 'CLAUDE.md':'Isang linyang TABLE TOTAL rule; project instructions',
 'adjustment_report.php':'Helper load, asset ?v=2.687, sentinel; compatible sa V2.683 access helper',
 'audit_dashboard.php':'Charges helper load/cache/sentinel; compatible sa V2.683 access helper',
 'audit_calendar.php':'Shared exporter cache/sentinel',
 'dorm.php':'Shared Adjustment helper/cache/sentinel',
 'assets/dashboard_table_totals.js':'BAGONG shared signed sum/share/footer/snapshot helper',
 'assets/adjustment_overview.js':'Lahat ng Table card, 12 monthly columns at saved sort',
 'assets/adjustment_overview.css':'Charges Total/footer palette, bold/right/nowrap',
 'assets/charges_overview.js':'Annual Table gap lang: Total/footer; hindi period pivot',
 'assets/charges_overview.css':'Annual Total/footer palette',
 'assets/dashboard_report_export.js':'Table/XLSX parity, footer, uppercase heading capture',
 'helpers/adjustment_dashboard_view.php':'Calculation table footer',
 'assets/dashboard_report_export.css':'UNCHANGED dependency: existing shared 16:9/table layout',
 'helpers/adjustment_overview.php':'UNCHANGED dependency: panel/period payload at Graph Options',
 'helpers/adjustment_download_report.php':'UNCHANGED dependency: Adjustment report context',
 'helpers/dashboard_report_export.php':'UNCHANGED dependency: shared manifest/context/preferences integration'
}
for file in sources:readme+=f'| `{file}` | `{file}` (parehong relative path mula project root) | {reasons[file]} |\n'
readme+='''
Huwag i-flatten ang `helpers/` o `assets/`. Kasama ang apat na UNCHANGED dependency sa itaas para kumpleto ang table/report integration; hindi ito cumulative bundle ng buong system. Existing V2.683 core/role/security helpers, module data helpers, dashboard prefs at report vendor libraries ay prerequisite. Walang bagong library dependency. Ang V2.686 effective-role helper ay optional sa dalawang PHP caller: gamitin kapag installed, kung wala ay existing effective session role; hindi kailangang isama o baguhin ang access.php/TC modules.

May hiwalay nang lumang `PATCH_V2_687_Sentry_Monitoring` sa Desktop; hindi ito bahagi ng TABLE TOTAL package at hindi ito pinalitan. Parehong version ang hiniling ni John; magkaibang package ang mga ito.

## Backup, upload at rollback
1. Bago mag-upload, i-backup ang bawat existing source file sa itaas, pareho ang folder paths. I-record ang bagong `assets/dashboard_table_totals.js` para sa rollback. Local originals: `_codex_backups/V2.687_table_totals_20261020/`.
2. I-upload ang sources sa talahanayan nang magkakasama; helper at assets muna, PHP callers sa huli. `README`, `AUDIT`, `VAULT_NOTE`, `PATCH_MANIFEST`, `ZIP_CONTENTS` at `EVIDENCE/` ay dokumentasyon/evidence; huwag ilagay bilang public application pages.
3. Sa rollback, ibalik ang backed-up source files at lumang asset versions; alisin lang ang bagong helper kung wala nang page na tumatawag dito. Walang SQL rollback.

## Paano i-verify sa live
- Tingnan ang Last Modified ng lahat ng uploaded source file at ikumpara ang SHA256/bytes sa PATCH_MANIFEST.json. Hindi sapat na version comment lang.
- Buksan ang Adjustment Dashboard at Charges Dashboard bilang parehong Audit user at parehong applied filters. Sa View Page Source, hanapin `<!-- patch-v2.687 -->`, `assets/dashboard_table_totals.js?v=2.687`, at binagong JS/CSS `?v=2.687`. Dorm/Calendar ay may parehong sentinel/shared exporter cache version.
- Mag-hard refresh matapos mapatunayang uploaded na ang tamang files. Quarterly Company Qty 2026: Total = sum ng nakikitang Q1/Q2/Q3; isama ang Q4 kapag pinili, hindi kapag nakatago. Ihambing ang 3 row at footer sa manual sum.
- Monthly 2 taon at single year: tingnan ang Total bawat metric/year at footer; sa %/Total + %, huwag pagsamahin ang period percentages. Gamitin ang existing Sort at ikumpara ang Preview at Downloads. Sa malapad na card, tingnan lahat ng continuation at ang huling Total column.

## Verification at hindi na-test
PHP lint: 8 PHP file; node --check: 4 JS file, pasado. Source audit: lahat ng 10 Adjustment Table card + Calculation; Charges annual/pivot paths. Browser data scenarios LANG: (a) Company Quarterly side-by-side Qty, 2026/Q1-Q3; (b) Locations monthly side-by-side 2026+2025, 12 buwan; (c) Type single-year, Total + %. Tig-3 manual row sums, footer at sort passed. A=1 slide, B=3 balanced column continuations, C=1 slide. Lahat ng 5 final slide ay visually reviewed; walang natirang clipped header/number/overlap sa mga screenshot. Hindi binago ang gate o stage size. Parehong 3 scenario lang ang inulit para sa nakitang fixture/layout at percentage-conversion fixes.
Scenario A: aktuwal na PDF, PPTX, JPG, PNG, XLSX downloads; B/C: XLSX at PNG. XLSX values/footer/order/share at finite-number checks ay nasa EVIDENCE/artifact-verification.json. PDF at PPTX embedded image ay exact match ng cached JPG; PNG ay may tunay na PNG signature. Walang hiwalay na PDF rasterization o native PowerPoint/Excel app opening. Bawat ibang format sa B/C ay shared capture path/source-reviewed, hindi hiwalay na na-download.
Synthetic read-only fixture ito, hindi tunay na authenticated Audit session; authorization response ay stubbed at empty-workspace polling lang ng fixture ang pinaikli. Walang account/database write. Hindi nasubukan ang tunay na data/live hosting, Charges annual runtime, Dorm runtime, 3+ taon at lahat ng null/hidden/empty cases. Hindi deployment proof ang syntax/fixture checks.

## Vault
Walang write access ang session sa ORDESK-Vault. Kasama ang `VAULT_NOTE_V2_687.md` para sa dashboard-standard, report-design-checklist, master/universal pointers, patch-history, 00_INDEX, NEXT at Adjustment module changelog. AGENTS.md at CLAUDE.md ng project ay na-update. Huling na-deploy sa live ay V2.683 pa rin, hindi V2.687.

Eksaktong archive entries: `ZIP_CONTENTS.txt`; bytes at SHA256 ng bawat entry maliban sa manifest mismo: `PATCH_MANIFEST.json`. Walang backups, credentials, test routes o fixture source sa package.
'''
(stage/'README_FILIPINO.md').write_text(readme,encoding='utf-8')

evidence=['dashboard-a.png','dashboard-b.png','dashboard-c.png','slide-a-1.jpg','slide-b-1.jpg','slide-b-2.jpg','slide-b-3.jpg','slide-c-1.jpg','verification.json','artifact-verification.json','actual-a-pdf.pdf','actual-a-pptx.pptx','actual-a-jpg.jpg','actual-a-png.png','actual-a-xlsx.xlsx','actual-b-xlsx.xlsx','actual-c-xlsx.xlsx']
(stage/'EVIDENCE').mkdir(exist_ok=True)
for file in evidence:shutil.copy2(work/file,stage/'EVIDENCE'/file)
names=sorted([p.relative_to(stage).as_posix() for p in stage.rglob('*') if p.is_file()]+['ZIP_CONTENTS.txt','PATCH_MANIFEST.json'])
assert len(names)==len(set(names))
(stage/'ZIP_CONTENTS.txt').write_text('\n'.join(names)+'\n',encoding='utf-8')
manifest={'patch':'V2.687 TABLE TOTAL','baseline':'V2.683','sql':False,'dependencies':dependencies,'sourceFiles':sources,'vaultApplied':False,'backup':'_codex_backups/V2.687_table_totals_20261020','manifestSelfHashExcluded':True,'files':[]}
for name in names:
    if name=='PATCH_MANIFEST.json':continue
    file=stage/name
    manifest['files'].append({'path':name,'bytes':file.stat().st_size,'sha256':sha(file),'deploy':name in sources,'unchangedDependency':name in dependencies})
(stage/'PATCH_MANIFEST.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8')
archive=work/'PATCH_V2_687.zip'
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
    for name in names:z.write(stage/name,name)
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    assert z.namelist()==names
    assert all('\\' not in name and not name.startswith('/') for name in names)
    for file in sources:assert z.read(file)==(root/file).read_bytes()
print(json.dumps({'staged':str(stage),'zip':str(archive),'entries':len(names),'sourceFiles':len(sources),'zipBytes':archive.stat().st_size,'sha256':sha(archive),'verified':True}))
