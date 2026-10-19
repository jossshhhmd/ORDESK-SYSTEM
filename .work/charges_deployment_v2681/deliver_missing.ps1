$ErrorActionPreference='Stop'
$name='ORDESK_PATCH_V2_681_CHARGES_MISSING_ONLY.zip'
$source=Join-Path $PSScriptRoot $name
$target=Join-Path (Join-Path ([Environment]::GetFolderPath('Desktop')) 'Codex') $name
if(Test-Path -LiteralPath $target){throw 'Delivery already exists; refusing to overwrite.'}
Copy-Item -LiteralPath $source -Destination $target
if((Get-FileHash -LiteralPath $source).Hash -ne (Get-FileHash -LiteralPath $target).Hash){throw 'Delivery hash mismatch.'}
$note=@'

## V2.681 missing-only delivery variant (user requested fewer files)
- User requested only missing files instead of the full cumulative bundle. Delivered Desktop Codex/ORDESK_PATCH_V2_681_CHARGES_MISSING_ONLY.zip: the eight changed dependencies absent from V2.679 plus README/manifest only. Exact bytes match cumulative V2.681 and active localhost. No code or live changes; no repeated runtime tests for packaging.
- Requires V2.679 already installed on documented V2.652 application core with existing component prerequisites. Not needed if complete V2.680 or cumulative V2.681 was already installed. Actual live installed state remains unverified. Full bundle retained unchanged; missing-only is the requested delivery variant.
'@
foreach($relative in @('bug-log\2026-10-19-charges-deployment-v2681.md','NEXT.md','modules\charges-report.md')){
    $path=Join-Path 'C:\Users\John Joshua\Desktop\ORDESK-Vault' $relative
    [IO.File]::AppendAllText($path,"`r`n"+$note+"`r`n",[Text.UTF8Encoding]::new($false))
}
Get-Item -LiteralPath $target | Select-Object FullName,Length
