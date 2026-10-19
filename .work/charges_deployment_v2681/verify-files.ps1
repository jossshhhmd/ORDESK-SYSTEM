param(
    [Parameter(Mandatory=$true)][string]$Root,
    [switch]$CheckBaselineCore
)
$ErrorActionPreference='Stop'
$resolvedRoot=(Resolve-Path -LiteralPath $Root).Path
$manifest=Get-Content -LiteralPath (Join-Path $PSScriptRoot 'PATCH_MANIFEST.json') -Raw | ConvertFrom-Json
$failed=0
foreach($entry in $manifest.files){
    $target=Join-Path $resolvedRoot $entry.path
    if(!(Test-Path -LiteralPath $target -PathType Leaf)){
        Write-Output ('MISSING '+$entry.path); $failed++; continue
    }
    $actual=(Get-FileHash -LiteralPath $target -Algorithm SHA256).Hash.ToLowerInvariant()
    if($actual -ne $entry.sha256){Write-Output ('DIFFERENT '+$entry.path); $failed++}
}
if($CheckBaselineCore){
    foreach($entry in $manifest.baseline_core){
        $target=Join-Path $resolvedRoot $entry.path
        if(!(Test-Path -LiteralPath $target -PathType Leaf)){
            Write-Output ('MISSING CORE '+$entry.path); $failed++; continue
        }
        $bytes=[System.IO.File]::ReadAllBytes($target)
        $text=[System.Text.Encoding]::UTF8.GetString($bytes).Replace("`r`n","`n")
        $sha=[System.Security.Cryptography.SHA256]::Create()
        try{$hash=[BitConverter]::ToString($sha.ComputeHash([System.Text.Encoding]::UTF8.GetBytes($text))).Replace('-','').ToLowerInvariant()}finally{$sha.Dispose()}
        if($hash -ne $entry.normalized_lf_sha256){Write-Output ('DIFFERENT CORE '+$entry.path); $failed++}
    }
}
if($failed){Write-Output ("FAILED: $failed missing or different files."); exit 1}
Write-Output ('PASS: all '+$manifest.files.Count+' deployment files match SHA256.')
if($CheckBaselineCore){Write-Output ('PASS: '+$manifest.baseline_core.Count+' core prerequisites match V2.652, allowing only CRLF/LF differences.')}
exit 0
