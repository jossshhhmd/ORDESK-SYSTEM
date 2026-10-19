$ErrorActionPreference='Stop'
$work=$PSScriptRoot
$info=Get-Content -LiteralPath (Join-Path $work 'DELIVERY.json') -Raw | ConvertFrom-Json
$desktop=[Environment]::GetFolderPath('Desktop')
$destinationFolder=Join-Path $desktop 'Codex'
if(!(Test-Path -LiteralPath $destinationFolder -PathType Container)){throw 'Actual Desktop Codex folder does not exist.'}
$destination=Join-Path $destinationFolder 'ORDESK_PATCH_V2_681_CHARGES_CUMULATIVE_VERIFIED.zip'
if(Test-Path -LiteralPath $destination){throw 'New delivery ZIP already exists; refusing to overwrite.'}
$expected=$info.sha256
$actual=(Get-FileHash -LiteralPath $info.zip -Algorithm SHA256).Hash.ToLowerInvariant()
if($actual -ne $expected){throw 'Workspace ZIP hash mismatch.'}
Copy-Item -LiteralPath $info.zip -Destination $destination
if((Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash.ToLowerInvariant() -ne $expected){throw 'Desktop ZIP hash mismatch.'}

$vault='C:\Users\John Joshua\Desktop\ORDESK-Vault'
$marker='<!-- CODEX_V2_681_CHARGES_CUMULATIVE_START -->'
$summary=@'
<!-- CODEX_V2_681_CHARGES_CUMULATIVE_START -->
## V2.681 - Verified cumulative Charges deployment (19 Oct 2026)
- Continued directly from V2.680 checkpoint. V2.679 5/5 and V2.680 45/45 packaged sources hash-match current localhost. No additional missing component dependency or new application-code defect was confirmed; working source remains unchanged.
- Supported component baseline: V2.652 application core, git a6dbae52a4b6b213c5c39300e0b9581b2d428531; unknown/custom live versions are not certified. Reconstructed 45 component files + ten unchanged core prerequisites from baseline and applied current component files in isolated .work/charges_deployment_v2681/baseline. Core comparisons allow CRLF/LF only; deployment source hashes are exact.
- Reproduced V2.652 + incremental V2.679 hazard: dashboard_prefs.js HTTP 404, charges_overview.css and dashboard_report_export.css return older bytes. This is local evidence of an incomplete deployment, not proof of hosting's installed state. The eight changed dependencies missing from V2.679 are already included by V2.680 and retained by V2.681.
- Passed this run: 48 HTTP asset byte matches (24 active + 24 isolated overlay), 28 syntax checks, exact-case/dependency/ZIP checks; actual PDF/JPEG/PPTX/XLSX downloads on patched-baseline localhost with synthetic data and stubbed authorization. All nine PDF pages rendered/visually inspected; PDF/JPEG/PPTX bytes match preview and XLSX values match snapshot; zero console/network/layout errors. Native 2/16-entity quarterly/color/no-record/numeric-zero regression rerun passes. Full earlier 102-page matrix not repeated.
- Desktop ZIP: C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_681_CHARGES_CUMULATIVE_VERIFIED.zip. Includes 45 source/guide files + seven metadata files, exact upload mapping, strict baseline, backups/rollback, read-only VERIFY_DEPLOYMENT.ps1 and evidence. No source/config/DB/role changes, SQL, test data, backups or credentials in delivery. Preserves 2.679 JS, 2.678 Charges CSS, 2.675 shared CSS/preferences URLs; no confirmed cache contributor warrants a code/version bump.
- No screenshot attachments/live URL/read session/logs supplied in this turn; browser inventory empty; actual Audit URLs redirect to login. Exact screenshot identity and real Audit role/data/settings parity remain unverified. Current hosting version unknown; do not mark deployed or resolved. User manually uploads and checks deployed hashes plus same-role Overview/Branch dashboards and all four formats. See [[bug-log/2026-10-19-charges-deployment-v2681]].
<!-- CODEX_V2_681_CHARGES_CUMULATIVE_END -->
'@
$checkpoint=@'
---
tags: [charges, deployment, export, checkpoint]
status: cumulative-package-verified-live-evidence-unavailable
---
# V2.681 Charges localhost/live deployment checkpoint

Read this before repeating deployment investigation. Prior checkpoint: [[2026-10-19-charges-deployment-v2680]].

User requested next cumulative delivery, real local downloads, baseline-copy testing and a vault update. Those instructions override historical noncumulative/no-browser guidelines for this task. No production writes authorized or performed.

Working source root: C:\xampp\htdocs\monitoring_system. Overview: http://localhost/monitoring_system/audit_dashboard.php?workspace=overview. Branch/Area: workspace=branch_company. The separate charges_monitoring.php records page can share the Charges Report label. Screenshots were not attached/visible in this turn, so exact screenshot matching remains pending.

Actual live URL/session, deployed source hashes, Console/Network/download failures, server logs, effective roles, widget preferences, schema and PHP/filesystem details are missing. Browser inventory contains no available browser/app session. Both real local Audit routes redirect to login. Do not claim live cause confirmed, equivalent authenticated users tested, or a production fix verified.

Evidence/work scripts: .work/charges_deployment_v2681/prepare.py, AUDIT.json, build.py, VERIFICATION.json; representative downloads/rendered images in that same workspace; isolated overlay at baseline/. No config/database file was copied into baseline; it is a component test, not an authenticated DB-backed application clone. Existing fixture supplies synthetic data and stubs authorization. No account/DB/settings writes.

Supported baseline is only the documented V2.652 core at a6dbae52a4b6b213c5c39300e0b9581b2d428531. Included current component sources contain prior related V2.653-V2.679 fixes; no need to install them separately for this component. Unknown newer/custom live code needs comparison. This does not update unrelated module controllers.

V2.679's five sources and V2.680's 45 sources all hash-match working localhost. V2.680 has no additional missing dependency found. There was no evidence-based reason to alter working application logic. V2.681 adds independently verified component-baseline overlay, actual downloads and a local read-only verifier to the cumulative package; source bytes stay identical to working/V2.680 files.

Partial V2.652 + V2.679 reproduction gives HTTP 404 for assets/dashboard_prefs.js and old 200 bodies for charges_overview.css/dashboard_report_export.css. Eight runtime content changes missing from V2.679 are assets/charges_dashboard.js, assets/charges_overview.css, assets/dashboard_prefs.js, assets/dashboard_report_export.css, assets/kpi_peso.js, dashboard_prefs.php, helpers/dashboard_prefs.php, helpers/dashboard_report_export.php. This proves an incremental-package dependency hazard, not the live installed state.

Verification: all 45 source files exact-match disk/ZIP/overlay; ten core prerequisites match baseline after line-ending normalization; 48 static HTTP byte matches; 28 PHP/JS lint checks; 27 literal PHP dependency edges reviewed; exact-case paths. Actual four-format download output: 9 PDF pages at 960x540 PDF points, JPEG images 2880x1620, PDF/JPEG/PPTX image-byte parity, XLSX headers/rows/numeric values reconcile to captured snapshot. All nine PDF pages rendered with PDFium and visually inspected. No console/network/layout errors. Existing native quarterly/color regression passes 2/16 entities, eight quarter/year series, missing vs numeric-zero behavior. Previous full V2.679 matrix retained, not rerun. Other module runtime and native Office unverified.

README supplies all upload steps and baseline limits. UPLOAD_PATHS.txt maps each of 45 files to APPLICATION_ROOT/<identical path>; absolute hosting root unknown. Preserve existing config/data, back up destinations outside webroot, upload assets/helpers first and audit_dashboard.php last, download deployed source mirror and run VERIFY_DEPLOYMENT.ps1 locally. Verifier tested against active localhost and patched baseline (PASS), partial update (expected FAIL). No SQL/schema migration absent verified live difference. Asset queries preserved because complete-bundle stale assets were not confirmed.

Remaining after manual upload: source hashes, same Audit/manage account and saved widget/filter/Graph Options, correct workspace/route, asset MIME/status, 200 JSON authorization POST, actual downloaded PDF/JPEG/PPTX/XLSX and updated settings on repeat download. If mismatch persists with matching source, obtain sanitized Console/Network and same-time PHP-FPM/Nginx logs; inspect concrete permission/PHP/session/path/schema issues. Do not disable auth or reset settings on speculation.
'@
$checkpointPath=Join-Path $vault 'bug-log\2026-10-19-charges-deployment-v2681.md'
if(Test-Path -LiteralPath $checkpointPath){throw 'Checkpoint already exists; refusing to overwrite.'}
$checkpoint += "`r`n`r`nZIP: $destination`r`nBytes: $($info.bytes)`r`nSHA256: $expected`r`n"
[IO.File]::WriteAllText($checkpointPath,$checkpoint,[Text.UTF8Encoding]::new($false))
foreach($relative in @('NEXT.md','modules\charges-report.md','reference\patch-history.md','patterns\download-report-pattern.md')){
    $path=Join-Path $vault $relative
    $existing=[IO.File]::ReadAllText($path)
    if(!$existing.Contains($marker)){
        [IO.File]::AppendAllText($path,"`r`n`r`n"+$summary+"`r`n",[Text.UTF8Encoding]::new($false))
    }
}
$confirmation=[ordered]@{zip=$destination;sha256=$expected;bytes=(Get-Item -LiteralPath $destination).Length;vault_checkpoint=$checkpointPath;vault_updated=$true}
$confirmation | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $work 'DELIVERED.json') -Encoding UTF8
$confirmation | ConvertTo-Json
