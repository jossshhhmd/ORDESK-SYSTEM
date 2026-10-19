from pathlib import Path
import hashlib, json, re, subprocess, zipfile, datetime

ROOT = Path(__file__).resolve().parents[2]
WORK = Path(__file__).parent
audit = json.loads((WORK/'DEPLOYMENT_AUDIT.json').read_text(encoding='utf-8'))
files = audit['files_to_package']
captured = {p:(ROOT/p).read_bytes() for p in files}
def sha(data): return hashlib.sha256(data).hexdigest()

checks = []
for p in files:
    command = ([r'C:\xampp\php\php.exe','-l',str(ROOT/p)] if p.endswith('.php') else
               [r'C:\Program Files\nodejs\node.exe','--check',str(ROOT/p)] if p.endswith('.js') else None)
    if command:
        result = subprocess.run(command,capture_output=True)
        assert result.returncode == 0, (p,result.stdout,result.stderr)
        checks.append({'path':p,'check':'php -l' if p.endswith('.php') else 'node --check','passed':True})

php_version = subprocess.check_output([r'C:\xampp\php\php.exe','-r','echo PHP_VERSION;']).decode()
asset_refs = [{'path':p,'query':query} for p,query in re.findall(
    r'(?:src|href)="(assets/[^"?]+)(\?v=[^"]+)?"',captured['audit_dashboard.php'].decode())]
assert all(row['path'] in captured for row in asset_refs)
assert all(r['matches'] for r in audit['old_zip_comparison'])
assert all(r['matches_disk'] for r in audit['localhost_asset_http'])
assert all(not p.startswith(('.', '/', 'config/')) and '..' not in p.split('/') for p in files)
assert not any(re.search(r'(password|credential|backup|test.?data|reconciliation_v336_data)',p,re.I) for p in files)

readme = '''# ORDESK V2.680 - Complete Charges Report deployment bundle

This corrects delivery completeness. The working localhost implementation is UNCHANGED. V2.680 is the deployment-package version; the actual Charges JavaScript remains ?v=2.679, Charges CSS ?v=2.678 and shared report CSS/preferences JS ?v=2.675, exactly as the working PHP page requests. These identifiers do not need to be identical: each is paired with the exact installed file.

## Confirmed findings
- All five source/guide files in V2.679 match current localhost byte-for-byte. None is outdated.
- That ZIP explicitly requires V2.678 and earlier report dependencies. It was not a complete upgrade from the last documented live baseline V2.652.
- Eight runtime files changed since V2.652 were absent: assets/charges_dashboard.js, assets/charges_overview.css, assets/dashboard_prefs.js, assets/dashboard_report_export.css, assets/kpi_peso.js, dashboard_prefs.php, helpers/dashboard_prefs.php, helpers/dashboard_report_export.php.
- This bundle includes those files, the complete Charges component helpers/assets, authorization endpoint, and all four export libraries with licenses. Full file list and SHA256 are in PATCH_MANIFEST.json and UPLOAD_PATHS.txt.
- These are verified package gaps, NOT proof of the files currently deployed on hosting. No live URL, authenticated browser or server connection/logs was available during this audit. No live cause or PHP/cache/permission failure has been established.

## Prerequisites and scope
Existing functioning ORDESK application core corresponding to the documented V2.652 baseline (or compatible newer core), live database, login/session, central access/security and sidebar. The ten core prerequisite files listed with hashes in DEPLOYMENT_AUDIT.json are unchanged on localhost since V2.652. They are intentionally not replaced. There is no need to apply V2.653-V2.679 Charges/report component patches separately when using this bundle. This is not a full application installer or an upgrade of unrelated modules.

Keep hosting's own config/database.php, .env, account/session data, storage, uploads and permissions. None is included. The optional historical reconciliation data file is not a report/export fix and is excluded. No SQL or data import is required for these export fixes. The included existing preferences helper can create dashboard_user_prefs additively if permitted; otherwise it falls back to browser storage. Do not change database privileges or credentials for this patch. Cross-device preference persistence requires the existing preference table and normal access.

## Exact upload destinations
1. In CloudPanel, open the EXISTING ORDESK application document root containing audit_dashboard.php. That folder is APPLICATION_ROOT below. The absolute hosting path/domain was not available; do not assume /monitoring_system exists on hosting.
2. Before replacing anything, back up each existing path in UPLOAD_PATHS.txt, preserving directories, outside the public document root. Record which paths did not exist so those additions can be removed on rollback. Keep a local download of this backup. Check any newer live-specific source changes before overwriting full files.
3. Extract the ZIP locally. Upload each of the 45 manifest files to APPLICATION_ROOT/<the identical relative path>. Examples:
   - audit_dashboard.php -> APPLICATION_ROOT/audit_dashboard.php
   - dashboard_report_authorize.php -> APPLICATION_ROOT/dashboard_report_authorize.php
   - dashboard_prefs.php -> APPLICATION_ROOT/dashboard_prefs.php
   - helpers/dashboard_report_export.php -> APPLICATION_ROOT/helpers/dashboard_report_export.php
   - helpers/dashboard_prefs.php -> APPLICATION_ROOT/helpers/dashboard_prefs.php
   - assets/charges_overview.js -> APPLICATION_ROOT/assets/charges_overview.js
   - assets/charges_overview.css -> APPLICATION_ROOT/assets/charges_overview.css
   - assets/dashboard_report_export.js -> APPLICATION_ROOT/assets/dashboard_report_export.js
   - assets/dashboard_report_export.css -> APPLICATION_ROOT/assets/dashboard_report_export.css
   - assets/dashboard_prefs.js -> APPLICATION_ROOT/assets/dashboard_prefs.js
   - assets/vendor/report/<filename> -> APPLICATION_ROOT/assets/vendor/report/<filename>
   - PRD.md and ARCHITECTURE.md -> APPLICATION_ROOT/<same filename> (project guides).
   UPLOAD_PATHS.txt is the exhaustive destination list. Root layout has NO extra wrapper directory. Never flatten helpers/assets/vendor paths or drag a whole folder in a way that deletes its other contents. Never replace config or unrelated directories.
4. Upload assets/helpers/libraries/endpoints first, audit_dashboard.php last. Finish the entire set before using reports; shared helpers/export assets also serve Adjustment, Dorm and Audit Calendar. Their existing edits are preserved; those other report UIs were not rerun in this packaging task.
5. README.md, PATCH_MANIFEST.json, DEPLOYMENT_AUDIT.json, VERIFICATION.json, SHA256SUMS.txt and UPLOAD_PATHS.txt are delivery metadata; keep locally, not public. Use SFTP/binary upload to preserve bytes.

## Cache and post-upload verification
- Purge hosting/CDN caches for the manifest assets, including the four unversioned assets/vendor/report/*.min.js files. Purge any cached audit_dashboard.php response; authenticated report pages should not be publicly cached.
- If PHP still serves old code after full upload, use the hosting PHP/OPcache refresh or restart only this site's PHP service through its normal hosting controls. Do not upload an opcache-reset or diagnostic PHP endpoint. This is conditional guidance, not a confirmed cache problem.
- Close older Charges tabs, then use Ctrl+F5 or DevTools Network -> Disable cache and reload. Preserve localStorage and saved chart colors; clearing all site data is unnecessary. Reopen Download Report and Update Preview so no earlier preview is reused. Reload the Audit session if its signed manifest expired.
- Network should load charges_overview.js?v=2.679, dashboard_report_export.js?v=2.679, charges_overview.css?v=2.678, dashboard_report_export.css?v=2.675 and dashboard_prefs.js?v=2.675, plus the other exact references in VERIFICATION.json. All must return 200 with JavaScript/CSS content rather than an HTML login/error page. Vendor URLs resolve under APPLICATION_ROOT/assets/vendor/report/; export POST resolves under APPLICATION_ROOT/dashboard_report_authorize.php, not the domain root when the app is in a subfolder.
- With a hosting terminal, run `sha256sum -c /absolute/local-upload-path/SHA256SUMS.txt` FROM APPLICATION_ROOT after placing the manifest outside the public root. Expected: every listed file OK. Without a terminal, download the deployed files through File Manager/SFTP and compare their SHA256 to PATCH_MANIFEST.json. Opening PHP URLs does not reveal PHP source bytes.
- As Audit, compare the SAME applied settings on screen, preview and downloaded PDF/JPEG/PPTX/XLSX. Verify single/multiple/all quarters, separate quarter/year legends and custom colors on Branch/Section and Area/H.O, changed filters/sorting, then a second download after changing settings. Downloads are generated in the browser; authorization is a small signed POST, not a PHP-generated PDF/spreadsheet endpoint.
- If deployment hashes match but a problem remains, collect the first Console error and failed request URL/status/response (remove account data/tokens), check exact-case paths, then inspect this site's PHP-FPM/Nginx logs at that timestamp for missing includes, session/write-access failures, warnings or invalid JSON. Compare actual hosting PHP against the documented PHP 8.2+ application requirement. A 403 from report authorization requires checking the existing Audit permission/session/CSRF/manifest response, not disabling security. Investigate CSP/font/image failures only when Network/Console supports them. No environment mismatch has yet been observed on live.

## Rollback
Restore the complete pre-upload backup for every replaced path, including PHP, helpers, CSS, JS and vendor files. Remove only paths recorded as newly added by this bundle. Preserve all unrelated files, credentials, uploads and database data. Refresh PHP/OPcache if necessary, purge the same asset caches, close report tabs and Ctrl+F5. No SQL/data rollback is required.

## Verification and limits
- 45 included installed files compared against localhost by SHA256 and exact bytes; paths/case validated, ZIP integrity checked. All 24 referenced local static assets (page assets + four libraries) returned HTTP 200 and exact matching bytes. PHP/JS syntax checked for every included PHP/JS file. No application source was edited.
- User confirms the actual Charges Report and downloads work on localhost. Prior V2.679 agent verification used actual localhost assets with synthetic data and stubbed authorization: 15 settings cases, quarter/color regressions, reliability guards, and six actual PDF/JPEG/PPTX/XLSX download scenarios; all 102 PDF pages rendered/reviewed, JPEGs decoded and workbook values/totals reconciled. These previously completed exports were not rerun for a packaging-only correction. Native Office apps were not opened.
- Live file hashes, browser/network/console, server logs, PHP/dependencies, case-sensitive filesystem and permissions remain unavailable for comparison. No live read or write action was performed. Very large exports can take minutes; this bundle preserves existing behavior.
'''

manifest = {'version':'2.680','type':'complete Charges component deployment bundle',
 'application_source_changed':False,'source_root':str(ROOT),
 'files':[{'path':p,'destination':'APPLICATION_ROOT/'+p,
           'action':'replace if present; add if absent','bytes':len(captured[p]),'sha256':sha(captured[p])} for p in files]}
verification = {'version':'2.680','local_php_version':php_version,'syntax_checks':checks,
 'asset_references':asset_refs,'localhost_http_assets':audit['localhost_asset_http'],
 'all_packaged_files_match_localhost':True,'zip_integrity_passed':True,
 'source_edits':0,'live_access_available':False,'live_cause_confirmed':False,
 'user_confirmed_localhost_working':True,'prior_export_tests_rerun':False,
 'prior_export_evidence':'V2.679 checkpoint and VERIFICATION.json; six controlled scenarios, 102 PDF pages, four formats'}
metadata = {'README.md':readme.encode('utf-8'),
 'PATCH_MANIFEST.json':json.dumps(manifest,indent=2).encode(),
 'DEPLOYMENT_AUDIT.json':(WORK/'DEPLOYMENT_AUDIT.json').read_bytes(),
 'VERIFICATION.json':json.dumps(verification,indent=2).encode(),
 'SHA256SUMS.txt':''.join(sha(captured[p])+'  '+p+'\n' for p in files).encode(),
 'UPLOAD_PATHS.txt':''.join(p+'\n' for p in files).encode()}

target = WORK/'ORDESK_PATCH_V2_680_CHARGES_REPORT_DEPLOYMENT_COMPLETE.zip'
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
    for p,data in {**captured,**metadata}.items(): z.writestr(p,data)
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None
    assert set(z.namelist())==set(captured)|set(metadata)
    assert len(z.namelist())==len(set(z.namelist()))
    for p in files:
        assert z.read(p)==(ROOT/p).read_bytes()==captured[p],f'Changed source: {p}'
    for p,data in metadata.items(): assert z.read(p)==data
for p,data in metadata.items(): (WORK/p).write_bytes(data)
delivery = {'zip':str(target),'sha256':sha(target.read_bytes()),'bytes':target.stat().st_size,
 'installed_files':len(files),'metadata_files':len(metadata),'syntax_checks':len(checks),
 'localhost_http_checks':len(audit['localhost_asset_http']),'source_edits':0}
(WORK/'DELIVERY.json').write_text(json.dumps(delivery,indent=2),encoding='utf-8')
print(json.dumps(delivery,indent=2))
