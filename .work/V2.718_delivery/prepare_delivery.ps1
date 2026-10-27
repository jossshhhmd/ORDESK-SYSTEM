$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path (Split-Path $PSScriptRoot -Parent) -Parent
$stageRoot = $PSScriptRoot
$packageName = 'PATCH_V2_718_Audit_Directory_Period_Picker'
$packageRoot = Join-Path $stageRoot $packageName
$runtimeFiles = @('assets/audit_directory_insights.js', 'assets/audit_directory.css', 'helpers/audit_directory_insights.php', 'helpers/audit_directory_dashboard.php', 'audit_directory.php', 'assets/dashboard_report_export.js')
New-Item -ItemType Directory -Force -Path $packageRoot | Out-Null
$manifest = foreach ($relative in $runtimeFiles) {
    $source = Join-Path $repoRoot $relative
    $destination = Join-Path $packageRoot $relative
    New-Item -ItemType Directory -Force -Path (Split-Path $destination) | Out-Null
    Copy-Item -LiteralPath $source -Destination $destination
    [ordered]@{ path = $relative; bytes = (Get-Item -LiteralPath $source).Length; sha256 = (Get-FileHash -LiteralPath $source -Algorithm SHA256).Hash.ToLowerInvariant() }
}
$utf8 = New-Object System.Text.UTF8Encoding($false)
[IO.File]::WriteAllText((Join-Path $packageRoot 'PATCH_MANIFEST.json'), (([ordered]@{ patch = 'V2.718'; prerequisite = 'V2.714 including its earlier Directory prerequisites'; sql = $false; files = @($manifest) } | ConvertTo-Json -Depth 6) + "`r`n"), $utf8)
Copy-Item -LiteralPath (Join-Path $stageRoot 'README_FILIPINO.txt') -Destination (Join-Path $packageRoot 'README.txt')
$zipPath = Join-Path $stageRoot ($packageName + '.zip')
& 'C:\Windows\System32\tar.exe' -a -cf $zipPath -C $packageRoot assets helpers audit_directory.php README.txt PATCH_MANIFEST.json
if ($LASTEXITCODE -ne 0) { throw 'Hindi nagawa ang ZIP.' }
Add-Type -AssemblyName System.IO.Compression.FileSystem
$archive = [IO.Compression.ZipFile]::OpenRead($zipPath)
try {
    foreach ($entry in $archive.Entries) {
        if ($entry.FullName.Contains('\')) { throw ('Backslash ZIP path: ' + $entry.FullName) }
        if ($entry.FullName.EndsWith('/')) { continue }
        $localPath = Join-Path $packageRoot $entry.FullName
        if (!(Test-Path -LiteralPath $localPath -PathType Leaf)) { throw ('Unexpected entry: ' + $entry.FullName) }
        $stream = $entry.Open()
        $sha = [Security.Cryptography.SHA256]::Create()
        try { $actual = ([BitConverter]::ToString($sha.ComputeHash($stream))).Replace('-', '').ToLowerInvariant() }
        finally { $stream.Dispose(); $sha.Dispose() }
        if ($actual -ne (Get-FileHash -LiteralPath $localPath -Algorithm SHA256).Hash.ToLowerInvariant()) { throw ('ZIP hash mismatch: ' + $entry.FullName) }
    }
    'Verified ZIP entries:'
    $archive.Entries.FullName
}
finally { $archive.Dispose() }
'Package: ' + $zipPath
