$actualLiveBackup = 'C:\xampp\htdocs\monitoring_system\_codex_backups\V2.706_20261023' # Actual downloaded hosting files, untouched.
$delivery = 'C:/Users/John Joshua/Desktop/Codex/PATCH_V2_706_Audit_Directory_UIUX_COMPLETE'
$patch = Join-Path $delivery 'ORDESK_AUDIT_DIRECTORY_UIUX_COMPLETE_20261023.patch'
$manifest = Get-Content -Raw -LiteralPath (Join-Path $delivery 'PATCH_MANIFEST.json') | ConvertFrom-Json
$stage = Join-Path $env:TEMP ('ORDESK-V2706-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $stage -ErrorAction Stop | Out-Null
$utf8 = [System.Text.UTF8Encoding]::new($false)
foreach ($file in $manifest.files) {
    $destination = Join-Path $stage $file.path
    if ($file.new) {
        if (Test-Path -LiteralPath (Join-Path $actualLiveBackup $file.path)) { throw "Existing new-file path: $($file.path). Review partial installation." }
        continue
    }
    $source = Join-Path $actualLiveBackup $file.path
    if (!(Test-Path -LiteralPath $source)) { throw "Missing actual hosting before-file: $($file.path)" }
    New-Item -ItemType Directory -Force -Path (Split-Path $destination) | Out-Null
    $text = [System.IO.File]::ReadAllText($source).Replace("`r`n", "`n")
    [System.IO.File]::WriteAllText($destination, $text, $utf8) # STAGING ONLY; original live backup untouched.
    $hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $destination).Hash.ToLowerInvariant()
    if ($hash -ne $file.before_lf_sha256) { Write-Warning "Custom/unknown baseline: $($file.path). Preserve and review its unrelated differences." }
}
git -C $stage init --quiet
git -C $stage config core.autocrlf false
git -C $stage add --all # Baseline index for reviewing this task's changed hunks only; no commit/login needed.
git -C $stage apply --check --whitespace=error-all $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: baseline conflict/missing prerequisite. Never force.' }
git -C $stage apply --whitespace=error-all $patch
if ($LASTEXITCODE -ne 0) { throw 'Patch failed; do not upload.' }
foreach ($file in $manifest.files) {
    $target = Join-Path $stage $file.path
    if ($target.EndsWith('.php')) { php -l $target; if ($LASTEXITCODE -ne 0) { throw "PHP failed: $target" } }
    if ($target.EndsWith('.js')) { node --check $target; if ($LASTEXITCODE -ne 0) { throw "JS failed: $target" } }
    $hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $target).Hash.ToLowerInvariant()
    if ($hash -ne $file.after_lf_sha256) { Write-Warning "After-file includes baseline differences: $($file.path). Review and locally test before upload." }
}
git -C $stage apply --reverse --check $patch
if ($LASTEXITCODE -ne 0) { throw 'Applied hunks could not be verified; do not upload.' }
Write-Host "Review/lint/UAT the generated files in $stage before manual upload."
Set-Content -LiteralPath 'C:\xampp\htdocs\monitoring_system\.work\audit_directory_v2706\readme-stage.txt' -Value $stage
