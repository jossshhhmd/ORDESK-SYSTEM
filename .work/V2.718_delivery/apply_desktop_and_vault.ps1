# Patakbuhin ni John sa normal na PowerShell pagkatapos suriin ang package.
# Delivery/documentation copy lang; HINDI ito deployment.
$ErrorActionPreference = 'Stop'
$stageRoot = $PSScriptRoot
$repoRoot = Split-Path (Split-Path $stageRoot -Parent) -Parent
$desktopRoot = 'C:\Users\John Joshua\Desktop'
$vaultRoot = Join-Path $desktopRoot 'ORDESK-Vault'
$packageName = 'PATCH_V2_718_Audit_Directory_Period_Picker'
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Add-NoteOnce([string]$Path, [string]$Content, [string]$Marker) {
    $existing = if (Test-Path -LiteralPath $Path) { [IO.File]::ReadAllText($Path) } else { '' }
    if ($existing.Contains($Marker)) { return }
    if (Test-Path -LiteralPath $Path) {
        $backupName = $Path.Replace(':', '').Replace('\', '__').Replace('/', '__')
        $backupDirectory = Join-Path $stageRoot 'docs_before_apply'
        New-Item -ItemType Directory -Force -Path $backupDirectory | Out-Null
        $backupPath = Join-Path $backupDirectory $backupName
        if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $Path -Destination $backupPath }
    }
    $newline = if ($existing.Contains("`r`n")) { "`r`n" } else { "`n" }
    $addition = $Content.Replace("`r`n", "`n").Replace("`n", $newline)
    New-Item -ItemType Directory -Force -Path (Split-Path $Path) | Out-Null
    [IO.File]::AppendAllText($Path, $newline + $newline + $addition.Trim() + $newline, $utf8)
}
$sourcePackage = Join-Path $stageRoot $packageName
if (!(Test-Path -LiteralPath (Join-Path $sourcePackage 'PATCH_MANIFEST.json'))) { throw 'Walang prepared package.' }
$manifest = Get-Content -Raw -LiteralPath (Join-Path $sourcePackage 'PATCH_MANIFEST.json') | ConvertFrom-Json
foreach ($file in $manifest.files) {
    $actual = (Get-FileHash -LiteralPath (Join-Path $sourcePackage $file.path) -Algorithm SHA256).Hash
    if ($actual -ne $file.sha256) { throw ('Package hash mismatch: ' + $file.path) }
}
$targetPackage = Join-Path $desktopRoot $packageName
if (Test-Path -LiteralPath $targetPackage) {
    foreach ($file in @($manifest.files.path) + @('README.txt', 'PATCH_MANIFEST.json')) {
        $sourceHash = (Get-FileHash -LiteralPath (Join-Path $sourcePackage $file) -Algorithm SHA256).Hash
        $targetFile = Join-Path $targetPackage $file
        if (!(Test-Path -LiteralPath $targetFile) -or (Get-FileHash -LiteralPath $targetFile -Algorithm SHA256).Hash -ne $sourceHash) {
            throw ('May ibang Desktop package: ' + $targetPackage + '. Walang in-overwrite.')
        }
    }
}
else { Copy-Item -LiteralPath $sourcePackage -Destination $targetPackage -Recurse }
$sourceZip = Join-Path $stageRoot ($packageName + '.zip')
$targetZip = $targetPackage + '.zip'
if (Test-Path -LiteralPath $targetZip) {
    if ((Get-FileHash -LiteralPath $sourceZip -Algorithm SHA256).Hash -ne (Get-FileHash -LiteralPath $targetZip -Algorithm SHA256).Hash) {
        throw ('May ibang Desktop ZIP: ' + $targetZip + '. Walang in-overwrite.')
    }
}
else { Copy-Item -LiteralPath $sourceZip -Destination $targetZip }
$plan = [IO.File]::ReadAllText((Join-Path $stageRoot 'vault_updates/plans/V2.718-audit-directory-period-picker.md'))
Add-NoteOnce (Join-Path $vaultRoot 'plans/V2.718-audit-directory-period-picker.md') $plan 'V2.718 - Audit Directory period picker'
$updates = @(
    @('NEXT.md', 'NEXT.md.txt'),
    @('reference/patch-history.md', 'patch-history.md.txt'),
    @('00_INDEX.md', 'INDEX-changelog.md.txt'),
    @('rules/dashboard-standard-universal.md', 'dashboard-standard.md.txt'),
    @('rules/standing-rules.md', 'standing-rules.md.txt')
)
foreach ($update in $updates) {
    $content = [IO.File]::ReadAllText((Join-Path $stageRoot ('vault_updates/' + $update[1])))
    Add-NoteOnce (Join-Path $vaultRoot $update[0]) $content 'V2.718-period-picker-20261027'
}
$standingRule = @'
## Dashboard period picker - John, 27 October 2026 (V2.718-period-picker-20261027)
Kapag sinabi ni John na "dashboard", default requirement ang Monthly / Quarterly / Yearly at Charges-style checkbox period picker (All/Clear), default Monthly/All. I-mirror ang piniling periods at settings sa Download Report. Ilapat sa authorized dashboard work; hindi ito utos para baguhin lahat ng lumang modules sa isang patch. ORDESK source: rules/dashboard-standard-universal.md.
'@
$ruleTargets = @(
    (Join-Path $env:USERPROFILE '.claude/CLAUDE.md'),
    (Join-Path $env:USERPROFILE '.codex/AGENTS.md'),
    (Join-Path $repoRoot 'CLAUDE.md'),
    (Join-Path $repoRoot 'AGENTS.md')
)
foreach ($target in $ruleTargets) { Add-NoteOnce $target $standingRule 'V2.718-period-picker-20261027' }
'Na-copy sa Desktop: ' + $targetPackage
'Na-apply ang vault notes at standing rule. Walang deployment; huling confirmed live version ay hindi binago.'
