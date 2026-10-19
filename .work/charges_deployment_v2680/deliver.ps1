$ErrorActionPreference = 'Stop'
$taskRoot = 'C:\xampp\htdocs\monitoring_system\.work\charges_deployment_v2680'
$delivery = Get-Content -LiteralPath (Join-Path $taskRoot 'DELIVERY.json') -Raw | ConvertFrom-Json
$desktopRoot = [Environment]::GetFolderPath('Desktop')
if ([string]::IsNullOrWhiteSpace($desktopRoot)) {
    $desktopRoot = [Environment]::ExpandEnvironmentVariables((Get-ItemProperty -LiteralPath 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Explorer\User Shell Folders').Desktop)
}
if (-not (Test-Path -LiteralPath $desktopRoot -PathType Container)) { throw 'Actual Windows Desktop is unavailable.' }
$codexRoot = Join-Path $desktopRoot 'Codex'
if (-not (Test-Path -LiteralPath $codexRoot)) { New-Item -ItemType Directory -Path $codexRoot | Out-Null }
$zipPath = Join-Path $codexRoot 'ORDESK_PATCH_V2_680_CHARGES_REPORT_DEPLOYMENT_COMPLETE.zip'
if (Test-Path -LiteralPath $zipPath) {
    if ((Get-FileHash -LiteralPath $zipPath -Algorithm SHA256).Hash.ToLowerInvariant() -ne $delivery.sha256) {
        throw 'Different Desktop ZIP already exists; refusing to overwrite.'
    }
} else {
    Copy-Item -LiteralPath $delivery.zip -Destination $zipPath
}
if ((Get-FileHash -LiteralPath $zipPath -Algorithm SHA256).Hash.ToLowerInvariant() -ne $delivery.sha256) { throw 'Desktop ZIP hash mismatch.' }

$vaultRoot = Join-Path $desktopRoot 'ORDESK-Vault'
if (-not (Test-Path -LiteralPath (Join-Path $vaultRoot 'AGENTS.md'))) { throw 'Expected active ORDESK vault is unavailable.' }
$checkpointRelative = 'bug-log\2026-10-19-charges-deployment-v2680.md'
$checkpoint = @"
---
tags: [charges, export, deployment, checkpoint]
status: complete-deployment-bundle-delivered-live-read-access-unavailable
---
# V2.680 Charges deployment consistency checkpoint

- User now confirms actual Charges Report and downloads work on localhost. Active source remains C:\xampp\htdocs\monitoring_system; http://localhost/monitoring_system/audit_dashboard.php?workspace=overview. No application source edits in this task; quarterly IDs/colors and all completed export changes preserved byte-for-byte.
- Prior V2.679 ZIP SHA256: 653809682821b2da68ab159920580ff4005764d0ba2d38ae672150b577e82b6b. All five included source/guide files still match current localhost. No outdated included source. Its README explicitly required V2.678/earlier report dependencies; it was not standalone from last documented live V2.652.
- Confirmed packaging gaps relative to V2.652 (git a6dbae5): assets/charges_dashboard.js, assets/charges_overview.css, assets/dashboard_prefs.js, assets/dashboard_report_export.css, assets/kpi_peso.js, dashboard_prefs.php, helpers/dashboard_prefs.php, helpers/dashboard_report_export.php. Their actual live state is UNKNOWN.
- V2.680 package includes 45 installed files: Charges PHP/helpers/assets, authorization/preferences endpoint+helper, four export libraries+licenses and existing PRD/Architecture guides. Full exact destination list in UPLOAD_PATHS.txt; hashes in PATCH_MANIFEST.json and SHA256SUMS.txt. Ten shared core/sidebar prerequisites are unchanged since V2.652 and documented by hash, not overwritten. config/database.php, .env, account data, backups, tests, uploads, storage and optional historical reconciliation data excluded. No SQL required.
- Actual asset references preserved: charges_overview.js/dashboard_report_export.js ?v=2.679; charges_overview.css ?v=2.678; dashboard_report_export.css/dashboard_prefs.js ?v=2.675. Packaging version 2.680 does not imply rewritten asset versions. All 24 referenced static assets/vendor scripts returned localhost HTTP 200 and byte/hash match. Exact path case validated for Linux.
- Passed: 28 PHP/JS syntax checks across included files, ZIP integrity/path uniqueness, all 45 packaged installed files match current disk bytes/SHA256. Prior six-format-scenario/102-PDF-page V2.679 evidence retained; exports were not rerun for this packaging-only task. No live read/write action.
- Live access blocker: no live URL supplied at delivery time; connected browser inventory has zero browsers/apps; no hosting/SFTP/SSH/log connection available. Live source hashes, Console/Network, logs, PHP/dependency versions/permissions have NOT been verified. Packaging incompleteness is confirmed; actual live root cause is NOT confirmed. Last-known V2.652 is historical, not a claim about today's deployed files.
- ZIP: $zipPath
- ZIP bytes: $($delivery.bytes); SHA256: $($delivery.sha256).
- README: back up all destinations outside webroot; preserve exact relative paths/no folder flattening; assets/helpers/endpoints first and audit_dashboard.php last; keep environment config; hash-check uploaded files; purge the listed asset/vendor caches, Ctrl+F5 without clearing saved colors; conditional normal hosting OPcache refresh; full-file rollback. Absolute hosting document root not known; APPLICATION_ROOT is the existing folder containing audit_dashboard.php.
- Next action: John uploads complete V2.680 manually, compares deployed hashes, tests same applied settings and four formats. If mismatch persists after hashes match, provide live URL/read-only session or sanitized Console/Network and same-time PHP-FPM/Nginx errors. Do not rewrite working charts or modify production credentials/data based on guesses.
- Local audit/build scripts/evidence: .work/charges_deployment_v2680/ (DEPLOYMENT_AUDIT.json, VERIFICATION.json, build.py, audit_package.py, DELIVERY.json). Older ZIPs remain unchanged.
"@
$utf8 = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText((Join-Path $vaultRoot $checkpointRelative), $checkpoint, $utf8)
$start = '<!-- CODEX_V2_680_CHARGES_DEPLOYMENT_START -->'
$end = '<!-- CODEX_V2_680_CHARGES_DEPLOYMENT_END -->'
$block = @"
$start
## V2.680 - Complete Charges deployment bundle (19 Oct 2026)
- John confirms Charges Report/downloads work on localhost. Working source unchanged. V2.679's five source/guide files still hash-match; it omitted eight runtime dependencies changed since documented V2.652: charges_dashboard.js, charges_overview.css, dashboard_prefs.js, dashboard_report_export.css, kpi_peso.js, dashboard_prefs.php, helpers/dashboard_prefs.php and helpers/dashboard_report_export.php (asset files under assets/).
- Complete 45-file component bundle includes required Charges helpers/assets/endpoints, four export libraries and licenses; preserves current PHP asset references (2.679 JS / 2.678 Charges CSS / 2.675 shared CSS/preferences). No credentials/config/SQL or application source changes. 45 exact source hash matches, 24 localhost HTTP asset matches, 28 syntax checks, ZIP integrity/path-case checks passed. Exports not rerun for packaging only; prior V2.679 evidence retained.
- Desktop ZIP: $zipPath ($($delivery.bytes) bytes; SHA256 $($delivery.sha256)). README has exhaustive upload paths, backup/rollback, cache purge and post-upload SHA256 checks. Manually upload relative to live folder containing audit_dashboard.php; do not flatten folders.
- Packaging gap VERIFIED; live root cause UNCONFIRMED. No live URL/session/server logs available; connected browser inventory empty. No live writes. Historical live V2.652 remains unverified today; do not claim current deployment version. Next: manual upload + deployed hash comparison; if still different, inspect evidence from live Console/Network/logs before any code changes. See [[bug-log/2026-10-19-charges-deployment-v2680]].
$end
"@
foreach ($relative in @('NEXT.md', 'modules\charges-report.md', 'patterns\download-report-pattern.md', 'reference\patch-history.md')) {
    $notePath = Join-Path $vaultRoot $relative
    $text = [System.IO.File]::ReadAllText($notePath)
    if ($text.Contains($start)) {
        $pattern = '(?s)' + [regex]::Escape($start) + '.*?' + [regex]::Escape($end)
        $text = [regex]::Replace($text, $pattern, [System.Text.RegularExpressions.MatchEvaluator]{ param($m) $block })
    } else {
        $text = $text.TrimEnd() + "`r`n`r`n" + $block + "`r`n"
    }
    [System.IO.File]::WriteAllText($notePath, $text, $utf8)
}
[pscustomobject]@{ ZIP=$zipPath; Bytes=$delivery.bytes; SHA256=$delivery.sha256; Checkpoint=(Join-Path $vaultRoot $checkpointRelative); NotesUpdated=5 } | ConvertTo-Json
