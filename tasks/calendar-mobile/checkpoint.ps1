$ErrorActionPreference = 'Stop'
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$note = Join-Path $vault 'plans\V2.779-calendar-mobile.md'
$next = Join-Path $vault 'NEXT.md'
$index = Join-Path $vault '00_INDEX.md'
if (Test-Path -LiteralPath $note) { throw 'Checkpoint note already exists; no files changed.' }
$nextText = [System.IO.File]::ReadAllText($next)
$indexText = [System.IO.File]::ReadAllText($index)
$anchor = '## Latest actual state (updated 3 Nov 2026, Claude)'
if (-not $nextText.Contains($anchor)) { throw 'Checkpoint anchor not found; no files changed.' }
$entry = '- **V2.779 (5 Nov 2026, Codex): LOCAL / PACKAGED, NOT LIVE.** [[plans/V2.779-calendar-mobile]]. Approved mobile Calendar spec and plan; phone Month defaults to full-date grid with activity counts and existing complete day drawer. Runtime: audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css. Desktop PATCH_V2_779_Calendar_Mobile folder + ZIP; exact V2.778 before-file hashes required. Focused Node, privacy/count tests, PHP/JS syntax and ZIP/hash checks pass. No browser/device/hosting acceptance; graph semantic refresh pending. Next: verify actual hosting baseline and backup, manual upload and owner acceptance.'
$detail = @'
# V2.779 Calendar mobile
Codex, 5 November 2026. John approved the spec and plan. Local/package only; not deployed.
Phone starts in Month; all dates including empty months are shown, with counts leading to the existing full day drawer. Calendar toolbar adapts. Existing views, filters and privacy retained by design; actual phone layout and interaction unverified.
Files: audit_calendar.php, assets/audit_calendar.js, assets/audit_calendar.css. No SQL/data/permission changes. Backup: _codex_backups/V2_779_Calendar_Mobile_20261105. Desktop PATCH_V2_779_Calendar_Mobile folder and ZIP; exact before hashes in manifest, V2.778-compatible baseline required; actual hosting baseline unknown.
Checks: Node mobile empty/busy/day detail PASS, V2.778 privacy and PHP count fixtures PASS, node --check, php -l, diff check, ZIP CRC and hash/copy checks PASS. No browser, real device, live permissions, production data or deployment checks. Current graph stale; semantic extraction/refresh/export pending.
Spec SPEC-audit-calendar-mobile.md; plan and tasks tasks/calendar-mobile/. Next: verify live baseline and backup before manual upload, then owner acceptance.
'@
$utf8 = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($note, $detail, $utf8)
[System.IO.File]::WriteAllText($next, $nextText.Replace($anchor, $anchor + "`r`n" + $entry + "`r`n"), $utf8)
$indexAnchor = '# ORDESK Vault - INDEX (basahin ito LANG muna)'
if (-not $indexText.Contains($indexAnchor)) { throw 'Index anchor not found; note and NEXT were written; update index manually.' }
[System.IO.File]::WriteAllText($index, $indexText.Replace($indexAnchor, $indexAnchor + "`r`n`r`n- 2026-11-05 (Codex): [[plans/V2.779-calendar-mobile]] local/package; live and phone visual acceptance unverified."), $utf8)
Write-Output 'Saved V2.779 checkpoint, NEXT and index.'
