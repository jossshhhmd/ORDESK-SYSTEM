from pathlib import Path
import json,zipfile,hashlib,shutil,urllib.request,datetime
root=Path(__file__).resolve().parents[2];work=Path(__file__).parent
files=['audit_dashboard.php','assets/charges_overview.js','assets/dashboard_report_export.js','PRD.md','ARCHITECTURE.md']
cases=['default-final','line-final','horizontal-long-final','table-final-v2','empty-final-v2','large-final-v4']
results=[]
for name in cases:
    folder=work/name
    runtime=json.loads((folder/'runtime.json').read_text())
    assert not runtime['errors'] and not runtime['requests'],f'{name} has runtime errors'
    diagnostics=json.loads((folder/'fit-diagnostics.json').read_text())
    assert not any(d.get('warning') for d in diagnostics),f'{name} has layout warnings'
    with zipfile.ZipFile(folder/'actual-jpg.zip') as z:
        assert z.testzip() is None
        pages=len(z.namelist())
    results.append({'scenario':name,'pages':pages,'formats':['PDF','JPEG ZIP','PowerPoint','XLSX'],'data':'synthetic','authorization':'stubbed in browser fixture','console_errors':0,'failed_requests':0,'layout_warnings':0})
manifest=[];captured={}
for name in files:
    data=(root/name).read_bytes()
    captured[name]=data
    if name.startswith('assets/'):
        served=urllib.request.urlopen('http://localhost/monitoring_system/'+name+'?v=2.679').read()
        assert served==data,f'HTTP source mismatch {name}'
    manifest.append({'path':name,'action':'replace','bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()})
readme=f'''# ORDESK V2.679 - Charges Report export fix

Prerequisite: the current V2.678 localhost/report baseline, including its required earlier report assets. This is a changed-file patch, not a standalone upgrade from V2.652. The vault last confirms live V2.652; hosting was not accessed. Install the required previous baseline first if hosting is still there.

## Changes and causes
- Report-only edits previously switched to a separate renderer, while hidden tabs independently reread saved preferences and fetched later data. Preview now captures applied settings, filtered graph choices and URL, then replays them through the native engine in read-only tabs. Dashboard changes refresh inherited settings while intentional report overrides remain.
- XLSX rows previously ignored chart order and pivot column filters/header order; Both tables could have different filtered rows. Workbook rows now share native filtering and use separate metric sheets for Both tables. Share values are numeric percentages; Peso and company choices belong to the snapshot.
- Fixed chart space/font sizing after title/legend reflow. Dense Both plots use separate metric pages; ranking slices also pass through metric splitting. Both tables are separated before year/period/row pagination, preventing overlapping or mismatched second tables. Fallback KPI year captions and large values have separate line boxes.
- Quarterly datasets, Q1/Q2/Q3/Q4 plus year identification, and configured colors are retained. Both Branch/Section and Area/H.O use native chart rendering. Empty data uses an explicit no-activity message.
- Added visible applied-filter summary pages (long values continue); PDF/JPEG/PowerPoint reuse identical preview images. Reject stale, zero-sized, failed-image, empty-file and cancelled downloads; retain busy/duplicate-click protection and restore controls on errors.

## Included files
{chr(10).join('- '+name for name in files)}

No SQL, credentials, local configuration, vendor libraries, backup or test data are included. Existing financial calculations, account permissions and database schema are unchanged. The full shared exporter preserves existing local edits; other report modules were not runtime-tested in this task.

## Install manually
1. Back up these five files from hosting, preserving their relative paths.
2. Extract this ZIP. Open the ORDESK application root containing audit_dashboard.php.
3. Copy the three application files into the SAME paths; assets stays a folder. Copy the two updated project guides to the root. Do not flatten paths or replace unrelated folders. Do not upload the local .work or _codex_backups folders.
4. No SQL/import is required. Hard refresh with Ctrl+F5. The Charges page requests charges_overview.js and dashboard_report_export.js with ?v=2.679; existing CSS versions remain.
5. Sign in as Audit, open Charges Report -> Overview -> Download Report, apply your normal filters/customizations, update preview and inspect each selected format. Check separate quarter bars, quarter/year legends and your custom colors, including Branch/Section and Area/H.O.

## Rollback
Restore the five hosting backups to their original relative paths and hard refresh. No database rollback is needed. Local source backups are under _codex_backups/V2.679_charges_export_before and _codex_backups/V2.679_resume_before.

## Actual verification
- Active installation: C:\\xampp\\htdocs\\monitoring_system. Apache serves http://localhost/monitoring_system/ on port 80. Charges URL: http://localhost/monitoring_system/audit_dashboard.php?workspace=overview. Source HTTP bytes and packaged source hashes were checked against localhost.
- 15 data/settings cases passed: single/multiple/all quarters, two years, custom colors, records/both, line/horizontal/table, 45 entities, empty data, long names/large amounts, months, pivot filters/header sorting, independent Both-table filters. Screen-model and workbook values reconcile.
{chr(10).join('- '+r['scenario']+': '+str(r['pages'])+' PDF/JPEG/PPTX pages; XLSX; zero runtime/network/layout errors.' for r in results)}
- Actual browser downloads were saved, PDFs rendered, every representative page visually reviewed, JPEGs decoded at 2880x1620, and XLSX opened with openpyxl. All workbook headers/values/numeric totals were compared with the same snapshot. Formula-looking text remains literal; invalid XML control characters are removed; percentage formats verified. PDF/JPEG/PPTX contain byte-identical preview page images.
- Reliability checks passed for failed capture, stale colors/periods, double click, denied authorization, repeated changed-period downloads, closing during export, invalid image rejection, cleanup and restored controls.
- JS syntax and PHP lint passed. The 43-page large synthetic run took several minutes. No production deployment or data modification was performed.

## Limits / not verified
The actual Audit URL redirects to login and no accessible signed-in session or authorized test credentials were supplied. Browser export tests use actual localhost assets and synthetic data with stubbed authorization; they do not prove authenticated Audit permissions, real database filter results, or the user's exact report. No new screenshot attachments were available; three historical vault screenshots were inspected. PNG exists in the shared engine but is hidden in Charges; CSV is not offered. Desktop Excel/PowerPoint were not launched; XLSX parsing, package integrity and embedded image parity were verified. All combinations of real filters, extremely long reports, other report modules and preference persistence across real accounts remain unverified. A 256 MiB encoded-image budget rejects overly large selections explicitly instead of truncating them.

See VERIFICATION.json and PATCH_MANIFEST.json for concise results and source hashes.
'''
payload={'README.md':readme.encode('utf-8'),'PATCH_MANIFEST.json':json.dumps({'version':'2.679','files':manifest},indent=2).encode(),'VERIFICATION.json':json.dumps({'scenarios':results,'authenticated_Audit_verified':False,'native_office_apps_opened':False,'matrix_cases':15,'reliability_checks':json.loads((work/'reliability.json').read_text())['checks']},indent=2).encode()}
target=work/'ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip'
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
    for name in files:z.writestr(name,captured[name])
    for name,data in payload.items():z.writestr(name,data)
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None
    assert set(z.namelist())==set(files+list(payload))
    for row in manifest:
        assert z.read(row['path'])==(root/row['path']).read_bytes()
        assert hashlib.sha256(z.read(row['path'])).hexdigest()==row['sha256']
(work/'README.md').write_bytes(payload['README.md'])
(work/'PATCH_MANIFEST.json').write_bytes(payload['PATCH_MANIFEST.json'])
print(json.dumps({'zip':str(target),'bytes':target.stat().st_size,'files':len(files),'sha256':hashlib.sha256(target.read_bytes()).hexdigest(),'scenarios':results},indent=2))
