$ErrorActionPreference = 'Stop'
$stage = 'C:\xampp\htdocs\monitoring_system\.work\codex_usage_20261107'
$backup = 'C:\xampp\htdocs\monitoring_system\_codex_backups\codex_usage_20261107'
if (Test-Path -LiteralPath $backup) { throw 'Backup already exists; do not overwrite.' }
[IO.Directory]::CreateDirectory($backup) | Out-Null
$targets = Get-Content -LiteralPath (Join-Path $stage 'targets.json') -Raw | ConvertFrom-Json
foreach ($item in $targets) { Copy-Item -LiteralPath $item.target -Destination (Join-Path $backup $item.source) }
foreach ($item in $targets) {
    Copy-Item -LiteralPath (Join-Path $stage $item.source) -Destination $item.target
    if ((Get-FileHash -LiteralPath $item.target).Hash -ne (Get-FileHash -LiteralPath (Join-Path $stage $item.source)).Hash) { throw "Copy mismatch: $($item.source)" }
}
'Applied 5 backed-up instruction/vault files; hashes PASS.'
