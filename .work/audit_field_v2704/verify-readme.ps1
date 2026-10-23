$stage = 'C:\xampp\htdocs\monitoring_system\.work\audit_field_v2704\readme-stage-jfzl387b'
$package = Join-Path ([Environment]::GetFolderPath('Desktop')) 'Codex\PATCH_V2_704_Audit_Field_Operations_Mobile'
$patch = Join-Path $package 'ORDESK_AUDIT_FIELD_OPERATIONS_MOBILE_20261023.patch'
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
        if (Test-Path -LiteralPath $path) { throw "STOP: new path already exists: $path" }
    } else {
        if ((Normalized-Hash $path) -ne $entry.before_lf_sha256) { throw "STOP: baseline mismatch: $path" }
        $text = [IO.File]::ReadAllText($path).Replace("`r`n", "`n").Replace("`r", "`n")
        [IO.File]::WriteAllText($path, $text, $utf8)
    }
}
foreach ($entry in $m.unchanged_prerequisites_not_bundled) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.lf_sha256) { throw "STOP: prerequisite differs: $($entry.path); review actual live code" }
}
git -C $stage init --quiet
if ($LASTEXITCODE -ne 0) { throw 'STOP: staging repository setup failed' }
git -C $stage config core.autocrlf false
git -C $stage apply --check $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch dry-run failed' }
git -C $stage apply $patch
if ($LASTEXITCODE -ne 0) { throw 'STOP: patch apply failed' }
foreach ($entry in $m.paths) {
    if ((Normalized-Hash (Join-Path $stage $entry.path)) -ne $entry.after_lf_sha256) { throw "STOP: result mismatch: $($entry.path)" }
}
Write-Output 'README_LITERAL_COMMANDS_PASS'
