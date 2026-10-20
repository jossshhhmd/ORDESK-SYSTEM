$ErrorActionPreference = 'Stop'
$root = 'C:\xampp\htdocs\monitoring_system'
$work = Join-Path $root '.work\sentry_v2687'
$name = 'PATCH_V2_687_Sentry_Monitoring'
$desktop = 'C:\Users\John Joshua\Desktop'
$folder = Join-Path $desktop $name
$archive = Join-Path $desktop ($name + '.zip')
if ((Test-Path -LiteralPath $folder) -or (Test-Path -LiteralPath $archive)) {
    throw 'Desktop destination already exists; refusing to overwrite an existing delivery.'
}
Copy-Item -LiteralPath (Join-Path $work $name) -Destination $folder -Recurse
Copy-Item -LiteralPath (Join-Path $work ($name + '.zip')) -Destination $archive
if ((Get-FileHash -LiteralPath $archive).Hash -ne (Get-FileHash -LiteralPath (Join-Path $work ($name + '.zip'))).Hash) {
    throw 'Desktop ZIP hash mismatch'
}
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$backup = Join-Path $root '_codex_backups\V2.687_sentry_20261020\vault'
foreach ($rel in @('NEXT.md', 'modules\access-security-core.md', 'reference\patch-history.md')) {
    $source = Join-Path $vault $rel
    if (Test-Path -LiteralPath $source) {
        $target = Join-Path $backup $rel
        New-Item -ItemType Directory -Path (Split-Path -Parent $target) -Force | Out-Null
        Copy-Item -LiteralPath $source -Destination $target
    }
}
$line = '- V2.687 (20 Okt 2026): Sentry PHP monitoring sa shared bootstrap, isolated SDK 4.34.0 + dependencies, public DSN config, release/environment, request/message scrubbing at sampled request transactions. MCP-confirmed localhost error ORDESK-1, readable login.php line/source; test trigger/debug logger removed. Desktop PATCH_V2_687_Sentry_Monitoring + .zip (346 files; 339 SDK files; Kailangan muna: Wala; walang SQL). PHP/platform/ZIP checks passed. Live hosting, authenticated flows, AJAX/downloads at browser JS capture hindi na-test; transaction ingest 200 pero MCP spans wala pang result. Walang live deploy. See [[plans/V2.687-sentry-monitoring]].'
[System.IO.File]::AppendAllText((Join-Path $vault 'NEXT.md'), "`r`n## V2.687 Sentry PHP monitoring (20 Okt 2026)`r`n$line`r`n", $utf8)
[System.IO.File]::AppendAllText((Join-Path $vault 'modules\access-security-core.md'), "`r`n$line`r`n", $utf8)
[System.IO.File]::AppendAllText((Join-Path $vault 'reference\patch-history.md'), "`r`n$line`r`n", $utf8)
$plan = @'
---
tags: [plan, sentry, monitoring]
---
# V2.687 Sentry PHP monitoring

User approved continuing ORDESK error monitoring and keeping the plugin connection.
Project bliztsync/ordesk created; plugin already authenticated.

Installed isolated PHP SDK 4.34.0 under helpers/sentry-sdk/ (339 files including manifest/lock/access guard/vendor), config/sentry.php (public ingest DSN; no account token), helpers/sentry.php (init/privacy/request transactions), shared helpers/bootstrap.php hook and login.php sentinel. Root SENTRY_SETUP.md documents coverage and hosting overrides. No JS/CSS changes or SQL.

Defaults: existing app environment, release ordesk@2.687, all eligible PHP errors, request transaction sample rate production 0.1/local 1.0, PII false and request/body/header/query/cookie/user/argument removal. Basic error-message scrubbing. Config source excerpts removed. Missing SDK/PHP/extensions or init failure logs and skips monitoring; no response body output. Hosting overrides must be real environment variables, not an unparsed .env file.

Verified 3 scenarios: disabled bootstrap no output/no SDK; actual bootstrap init/options + synthetic privacy; temporary real login.php exception before session/DB -> https://bliztsync.sentry.io/issues/ORDESK-1, readable file/line/source. Two test events because ingest diagnostics repeated the same failing route; temporary trigger/logger removed. Transaction ingest HTTP 200, but MCP spans did not yet return results. PHP syntax and Composer platform requirements passed; ZIP entry paths/hashes matched source.

Delivery: Desktop PATCH_V2_687_Sentry_Monitoring folder + ZIP, 346 files, 339 SDK files. README and PATCH_MANIFEST.json enumerate destinations and hashes. Upload dependencies/helper/config first, bootstrap last. PHP 8.2+, curl/mbstring/JSON and outbound HTTPS required. Public ingest DSN already configured; no Composer on live needed.

Not tested: live/Linux host ingestion, authenticated workflows, actual AJAX/downloads, browser JavaScript monitoring (not installed). No permanent debug route, no DB test data or live writes. John uploads manually; last-confirmed live patch unchanged. Backups under _codex_backups/V2.687_sentry_20261020/.
'@
$planPath = Join-Path $vault 'plans\V2.687-sentry-monitoring.md'
if (Test-Path -LiteralPath $planPath) { throw 'Vault note already exists' }
[System.IO.File]::WriteAllText($planPath, $plan, $utf8)
Get-Item -LiteralPath $folder,$archive | Select-Object FullName,Length
