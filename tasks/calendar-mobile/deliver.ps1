$ErrorActionPreference = 'Stop'
$source = 'C:\xampp\htdocs\monitoring_system\.work\calendar_mobile_v2779\PATCH_V2_779_Calendar_Mobile'
$desktop = 'C:\Users\John Joshua\Desktop'
$folder = Join-Path $desktop 'PATCH_V2_779_Calendar_Mobile'
$zip = Join-Path $desktop 'PATCH_V2_779_Calendar_Mobile.zip'
if ((Test-Path -LiteralPath $folder) -or (Test-Path -LiteralPath $zip)) { throw 'Delivery destination already exists; no files copied.' }
Copy-Item -LiteralPath $source -Destination $folder -Recurse
Copy-Item -LiteralPath ($source + '.zip') -Destination $zip
Get-FileHash -LiteralPath $zip -Algorithm SHA256
