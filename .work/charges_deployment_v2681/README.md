# ORDESK V2.681 — Verified cumulative Charges deployment

This is a cumulative Charges dashboard/download deployment for the documented **V2.652 application core, git a6dbae52a4b6b213c5c39300e0b9581b2d428531**. It includes the current Charges/report implementation through V2.679 and all 45 component files from V2.680. Do not install earlier Charges patches separately. An unknown or independently modified hosting version is not a supported baseline: compare its core and local changes first. This is not a full ORDESK installer or a cumulative upgrade of unrelated modules.

## Findings and scope

- Working root: `C:\xampp\htdocs\monitoring_system`; Overview entry: `http://localhost/monitoring_system/audit_dashboard.php?workspace=overview`. Branch/Area charts: the same page with `workspace=branch_company`. `charges_monitoring.php` is the separate records screen, although its sidebar label also says Charges Report.
- No screenshot attachment was available in this turn. Identification follows the checkpoint and current implementation; an exact visual match to the user's screenshots is still unverified.
- V2.679's five packaged source/guide files all match working localhost. That incremental ZIP requires V2.678 and earlier dependencies. Compared with V2.652 it omits eight changed runtime dependencies: `assets/charges_dashboard.js`, `assets/charges_overview.css`, `assets/dashboard_prefs.js`, `assets/dashboard_report_export.css`, `assets/kpi_peso.js`, `dashboard_prefs.php`, `helpers/dashboard_prefs.php`, `helpers/dashboard_report_export.php`.
- V2.680 already includes these dependencies. Its **45/45 source files still match localhost** and the dependency audit found no additional missing component file. V2.681 retains those exact working bytes and adds baseline-overlay/download evidence, explicit baseline constraints, and a read-only deployed-file verifier. No newly confirmed application code defect justified changing working charts.
- A partial V2.652 + V2.679 deployment is reproduced in the audit: the new PHP page requests an absent preferences script and the earlier CSS/helper files remain old. This demonstrates a mixed-version deployment hazard; it does not establish which files are actually on hosting.
- Actual live cause remains unconfirmed: no live URL, authenticated session, deployed sources or hosting error logs were available. Browser inventory was empty. Neither browser cache nor PHP/permissions/data differences have been proven responsible. No production connection, source write or database operation was performed.

## Preserved fixes and dependencies

Includes the current V2.653–V2.679 Charges/shared report component changes: report frame/fit/pagination, persistent graph preferences, nonfatal layout handling, quarterly series and custom colors, native snapshot replay, current filters/sorts, numeric Excel percentages, separate Both metric sheets, and stale/cancel safeguards. Existing Adjustment edits in the shared exporter remain byte-identical. Adjustment/Dorm/Calendar pages and their separate frontend assets are not upgraded by this component bundle; their UI flows were not tested here.

`audit_dashboard.php` loads the Charges overview, year/group/chart helpers and dataset, company scorecards, shared export helper and signed report registration. `helpers/charges_monitoring.php` also loads `helpers/charges_entry_catalog.php`. Preferences use `dashboard_prefs.php` + `helpers/dashboard_prefs.php` + `assets/dashboard_prefs.js`. Export authorization uses `dashboard_report_authorize.php`, shared access/security/session helpers, CSRF and a session-signed manifest. PDF/JPEG/PPTX/XLSX are generated in the browser with local html2canvas 1.4.1, JSZip 3.10.1, PDF-lib 1.17.1 and PptxGenJS 4.0.1; libraries and licenses are included.

Core prerequisites remain hosting's own functioning V2.652 login/session, `helpers/bootstrap.php`, access/security, sidebar and database configuration. Ten unchanged core files have reference hashes in the manifest; no core/config/credentials are overwritten. Existing sidebar/auth dependencies remain part of the installed application baseline.

## Roles, settings and database

Compare the same effective account permissions, workspace, applied filters and Graph Options on both systems. Audit/System Admin have MANAGE access and report export. Approved ADL/HR/MIS/Billing users have VIEW access; download controls are intentionally absent for them. The Download Report entry is on Overview only. Do not weaken these checks to make a button appear.

Per-user `audit_dashboard_preferences.visible_widgets_json` can hide individual dashboard panels. Check Management → Customize Dashboard for the same user, particularly `kpis`, `quarterly`, `categories`, `branches` and `companies`, without resetting saved settings indiscriminately. Branch/Area charts live under Branch & Company; Company KPI Cards also belong there. Compare year/quarter/month, category, area, branch and company filters and the actual available data.

Existing Charges tables and `audit_dashboard_preferences` belong to the V2.652 database baseline. `dashboard_user_prefs` stores graph settings; the included existing helper creates it additively if permitted and falls back to browser storage if unavailable. A missing preference store does not by itself prove the dashboard should disappear. **No schema discrepancy was verified; no SQL or migration is included or required by this package.** Never copy the localhost database or config to production, reset preferences, or grant new privileges on speculation. Existing initialization code is unchanged.

## Upload and backup

1. Identify the existing hosting folder containing `audit_dashboard.php`; call it `APPLICATION_ROOT`. The absolute hosting document root is unknown. Do not assume the localhost `/monitoring_system` prefix exists on hosting.
2. Confirm the V2.652 baseline or review deployed source differences before replacing newer/custom code. Download the ten core prerequisites as well if using the baseline verifier below.
3. Back up **every destination in UPLOAD_PATHS.txt**, preserving paths, outside the public webroot. Record which files were absent before installation so additions can be removed on rollback. Keep a local copy.
4. Extract this ZIP locally. Upload each manifest file to the identical path under APPLICATION_ROOT. `UPLOAD_PATHS.txt` lists **all 45 exact destinations**, including every vendor/license file. `PATCH_MANIFEST.json` contains action, bytes and SHA256 for each. There is no wrapper directory. Do not flatten folders, overwrite the entire assets/helpers directory, or delete its other contents.
5. Upload assets, libraries, helpers and endpoints first; upload `audit_dashboard.php` last. Complete the set before opening reports. For shared assets, close other report tabs during installation.
6. Keep `README.md`, `UPLOAD_PATHS.txt`, `PATCH_MANIFEST.json`, `SHA256SUMS.txt`, `AUDIT.json`, `VERIFICATION.json`, and `VERIFY_DEPLOYMENT.ps1` locally; **do not upload these delivery metadata files**.

Examples: `assets/charges_overview.js` → `APPLICATION_ROOT/assets/charges_overview.js`; `helpers/dashboard_report_export.php` → `APPLICATION_ROOT/helpers/dashboard_report_export.php`; `dashboard_report_authorize.php` → `APPLICATION_ROOT/dashboard_report_authorize.php`. The exhaustive file-by-file mapping is in UPLOAD_PATHS.txt.

## Read-only file verification

Download the installed manifest files through SFTP/File Manager into a local mirror, preserving folders. From Windows PowerShell, run the verifier located beside this README:

```powershell
& '.\VERIFY_DEPLOYMENT.ps1' -Root 'C:\path\to\downloaded-live-files'
```

Expected: `PASS: all 45 deployment files match SHA256.` The verifier reads only local files and has no network, configuration or database access. To also check the ten baseline core prerequisites, download them into the same mirror and add `-CheckBaselineCore`. Core checks allow CRLF/LF differences; deployment files require exact bytes. A mismatch means inspect the difference, not overwrite unknown custom core code. These ten checks establish component prerequisites, not the entire deployed application or database version.

If hosting has a terminal, run `sha256sum -c /outside-webroot/path/SHA256SUMS.txt` from APPLICATION_ROOT. Keep the checksum file outside the public root. PHP HTTP responses cannot be compared with source-file hashes; use SFTP/File Manager for PHP sources.

## Versions and refresh

Working references are preserved: `charges_overview.js?v=2.679`, `dashboard_report_export.js?v=2.679`, `charges_overview.css?v=2.678`, `dashboard_report_export.css?v=2.675`, `dashboard_prefs.js?v=2.675`. V2.681 is a delivery version, not a new renderer version. No stale-asset defect was demonstrated for the complete bundle, so no speculative asset change/bump was made. A successful upload must return the exact new asset bytes under these URLs.

After upload, close old report tabs, reload with Network → Disable cache / Ctrl+F5, and create a fresh preview. Preserve saved colors/localStorage. Purge an existing CDN/site asset cache only if it serves different bytes after upload; refresh this site's normal PHP/OPcache service only if PHP still serves old code. Do not upload a diagnostic/reset endpoint. No cache action is presented as the confirmed fix.

## Verification in this run

- Both prior ZIPs opened and hash-compared: V2.679 5/5 and V2.680 45/45 match current source; no wrong-directory or outdated packaged source was found.
- Reconstructed the 45 component files and ten core prerequisites from the identified V2.652 git baseline, then overlaid this bundle. All final component bytes match working localhost. This is a **component/baseline overlay test**, not a full database-backed application deployment.
- All 24 static assets/libraries served HTTP 200 with matching bytes on both active localhost and the isolated patched-baseline copy (48 responses); paths and exact case checked. Nested application-relative library URLs were exercised by actual downloads.
- PHP/JS syntax checked for every included PHP/JS file. Actual Overview/Branch URLs redirect to login in the available unauthenticated context. GET on authorization/preferences correctly returns 405 JSON/no-store.
- On the patched-baseline copy, the existing controlled UI harness generated/downloaded PDF, JPEG ZIP, PPTX and XLSX using real installed assets and synthetic three-branch/Q1+Q2 data. Authorization was explicitly stubbed. Nine PDF pages were rendered and visually inspected; PDF/JPEG/PPTX image bytes match the preview, all JPEGs decode at 2880×1620; every workbook header/row/numeric cell agrees with the captured snapshot. Zero console errors, failed requests or reported layout warnings.
- Pages reviewed: applied filters, KPI, Trend, Category, SW/Ocampos, Summary, Area/H.O, Branch/Section, and the no-company-activity state. Actual production names, dense production continuations and native Office rendering remain unverified. Prior V2.679 large/multi-year output evidence remains in its checkpoint and was not repeated in full.
- Native Branch/Area quarter regressions rerun on current localhost: 2/16 entities, eight separate quarter/year datasets, custom colors, missing-record markers and numeric zero all pass. Full quarterly/color/export source bytes are preserved.
- ZIP contents and extracted-copy hashes checked against final working files; credentials, configuration, backups, logs, test fixtures, synthetic outputs and SQL excluded.

## Post-upload checklist

- Compare installed hashes first; verify the exact requested page is `audit_dashboard.php`, with Overview for downloads and Branch & Company for Branch/Area panels.
- Use the same Audit/System Admin effective access, widget visibility and applied report filters/settings as localhost. Confirm the expected dashboard and Overview download button appear.
- In Network verify asset/vendor requests return 200 JavaScript/CSS, never an HTML login/error page. In Console record the first error if any. For preview/download, `POST dashboard_report_authorize.php` must return 200 JSON `{"ok":true}`; the final binary download is generated in the browser. A 403 requires inspecting session/CSRF/manifest/permissions, not disabling them.
- Download PDF/JPEG/PPTX/XLSX, open each, compare titles, filters, quarters, values and custom colors with the screen. Change a quarter/color/sort and download again; verify updated content. Check all dense continuations in real data and briefly check other report modules sharing the exporter.
- If hashes match but behavior differs, obtain the exact live URL/screenshot, sanitized first failed request URL/status/headers/body and Console error, effective role/widget settings, deployed PHP version/extensions, and PHP-FPM/Nginx errors from the same timestamp. Check case-sensitive paths, readable source/static files and writable existing session/temp locations only against observed errors. Existing app stack is PHP 8.2 + MySQLi; no live PHP/library/filesystem mismatch was observed because hosting access was unavailable.

## Rollback

Restore the complete pre-upload set of PHP, helpers, JavaScript, CSS and vendor files from the path-preserving backup. Remove only files recorded as newly added. Preserve all unrelated files, hosting configuration, accounts, uploads and database data. Refresh only caches still serving replaced bytes, close old report tabs and reload. No database rollback is needed.

Live is **not verified resolved** until the deployed dashboard and actual downloads pass the checklist.
