$ErrorActionPreference = 'Stop'
$base = 'C:\xampp\htdocs\monitoring_system\.work\mobile_sidebar_calendar'
$desktop = 'C:\Users\John Joshua\Desktop'
$name = 'PATCH_V2_780_Mobile_Navigation'
$folder = Join-Path $desktop $name
$zip = Join-Path $desktop ($name + '.zip')
if ((Test-Path -LiteralPath $folder) -or (Test-Path -LiteralPath $zip)) { throw 'Delivery already exists; refusing to overwrite.' }
Copy-Item -LiteralPath (Join-Path $base $name) -Destination $folder -Recurse
Copy-Item -LiteralPath (Join-Path $base ($name + '.zip')) -Destination $zip
if ((Get-FileHash -LiteralPath $zip).Hash -ne (Get-FileHash -LiteralPath (Join-Path $base ($name + '.zip'))).Hash) { throw 'ZIP copy hash mismatch.' }
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$note = Join-Path $vault 'plans\V2.780-mobile-navigation.md'
if (Test-Path -LiteralPath $note) { throw 'Vault note already exists; refusing to overwrite.' }
$entry = @'
# V2.780 mobile navigation and Audit Field Calendar
Codex, 5 November 2026. John approved global mobile sidebar and phone calendar; future UI work must consider mobile and desktop and polished UX. Shared sidebar now uses a mobile Menu panel; Audit Field has compact counts and date details. Screenshot was the Audit Field calendar, not V2.779's calendar. Files: sidebar.php, audit_calendar.php, assets/audit_field_operations.css, assets/audit_field_operations.js. Local only; no live verification or deployment. Desktop PATCH_V2_780_Mobile_Navigation folder and ZIP; compare all MANIFEST before hashes against hosting before upload; V2.779-compatible baseline and preceding V2.777/V2.778 changes required. No SQL. Backup _codex_backups/V2_780_Mobile_Navigation_20261105. Focused synthetic count/details and markup PASS, php -l, node --check, privacy/count checks and ZIP hash/CRC PASS. No browser/device/real role/hosting acceptance. Graph semantic extraction/refresh pending. Next: verify baseline, visual and role flows, then owner-managed upload.
'@
[IO.File]::WriteAllText($note, $entry + "`r`n", [Text.UTF8Encoding]::new($false))
$next = Join-Path $vault 'NEXT.md'
$content = [IO.File]::ReadAllText($next)
$anchor = '## Latest actual state (updated 3 Nov 2026, Claude)'
if (-not $content.Contains($anchor)) { throw 'NEXT anchor missing; update manually.' }
$bullet = "`r`n- **V2.780 (5 Nov 2026, Codex): LOCAL / PACKAGED; live unverified.** [[plans/V2.780-mobile-navigation]]. Shared mobile sidebar and Audit Field month counts/details; exact live before-hash comparison required. No browser/device or role acceptance; Graphify pending."
$content = $content.Replace($anchor, $anchor + "`r`n" + $bullet)
[IO.File]::WriteAllText($next, $content, [Text.UTF8Encoding]::new($false))
$index = Join-Path $vault '00_INDEX.md'
$indexContent = [IO.File]::ReadAllText($index)
$indexContent = $indexContent.Replace('# ORDESK Vault - INDEX (basahin ito LANG muna)', "# ORDESK Vault - INDEX (basahin ito LANG muna)`r`n`r`n- 2026-11-05 (Codex): [[plans/V2.780-mobile-navigation]] local/package; real phone and hosting unverified.")
[IO.File]::WriteAllText($index, $indexContent, [Text.UTF8Encoding]::new($false))
Write-Output 'Desktop package copied and vault checkpoint saved; Graphify refresh remains pending.'
