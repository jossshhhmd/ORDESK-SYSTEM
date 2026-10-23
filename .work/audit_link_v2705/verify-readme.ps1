$ErrorActionPreference='Stop'
$stage = 'C:\xampp\htdocs\monitoring_system\.work\audit_link_v2705\readme-stage-xvx7n40f'
$package = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Codex\PATCH_V2_705_Audit_Account_Linking_Hotfix'
$patch = Join-Path $package 'ORDESK_AUDIT_ACCOUNT_LINKING_HOTFIX_20261023.patch'
$m = Get-Content -Raw -LiteralPath (Join-Path $package 'BASELINE_AND_MANIFEST.json') | ConvertFrom-Json
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Normalized-Hash([string]$path) {
    $text = [IO.File]::ReadAllText($path).Replace("`r`n", "`n").Replace("`r", "`n")
    $hash = [Security.Cryptography.SHA256]::Create()
    try { ([BitConverter]::ToString($hash.ComputeHash($utf8.GetBytes($text)))).Replace('-', '').ToLowerInvariant() }
    finally { $hash.Dispose() }
}
foreach ($entry in $m.paths) {
    $path = Join-Path $stage $entry.path
    if ($entry.change -eq 'new') {
        if (Test-Path -LiteralPath $path) { throw "STOP: new path exists: $path" }
    } else {
        if ((Normalized-Hash $path) -ne $entry.before_lf_sha256) { throw "STOP: baseline differs: $path" }
        $text = [IO.File]::ReadAllText($path).Replace("`r`n", "`n").Replace("`r", "`n")
        [IO.File]::WriteAllText($path, $text, $utf8)
    }
}
foreach ($entry in $m.unchanged_prerequisites_not_bundled) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.lf_sha256) { throw "STOP: prerequisite differs: $($entry.path)" }
}
git -C $stage init --quiet
if ($LASTEXITCODE -ne 0) { throw 'STOP: staging init failed' }
git -C $stage config core.autocrlf false
git -C $stage apply --check $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch dry-run failed' }
git -C $stage apply $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch apply failed' }
foreach ($entry in $m.paths) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.after_lf_sha256) { throw "STOP: result differs: $($entry.path)" }
}
