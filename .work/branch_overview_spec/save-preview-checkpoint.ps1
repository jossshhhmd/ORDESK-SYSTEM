$ErrorActionPreference = 'Stop'
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$entry = '**6 Nov 2026, Codex - Branch Overview SECOND MOCKUP, preserve existing ORDESK design.** John accepted the first mockup direction and requests another using the current application styling as-is. Preserve original sidebar/profile, medium-blue navigation, brick-red acting-as strip, restrained pastel KPI cards and existing typography/borders; change only Branch Overview content structure. Imagegen concept uses illustrative seven-branch data and unique rows with expanded visit history. This acknowledges visual direction, not implementation approval; Plan/Tasks remain pending. No runtime code, package, SQL, dependencies, permissions or deployment change. Canonical SPEC-calendar-branch-overview.md; [[plans/audit-calendar-branch-overview-spec]]. Latest actual patch remains V2.794 by Claude local/Desktop packaged; hosting unknown. No browser/DB/device tests; graph semantic refresh/export still pending. Next: John reviews second visual before technical Plan.'
$utf8 = New-Object System.Text.UTF8Encoding($false)
foreach ($name in @('NEXT.md', '00_INDEX.md')) {
    $path = Join-Path $vault $name
    $body = [System.IO.File]::ReadAllText($path)
    $marker = if ($name -eq 'NEXT.md') { '## Latest actual state' } else { '**6 Nov 2026, Codex - Branch Overview SPEC' }
    $pos = $body.IndexOf($marker)
    if ($pos -lt 0) { throw "Checkpoint marker missing: $name" }
    [System.IO.File]::WriteAllText($path, $body.Insert($pos, $entry + "`r`n`r`n"), $utf8)
}
$note = Join-Path $vault 'plans\audit-calendar-branch-overview-spec.md'
[System.IO.File]::AppendAllText($note, "`r`n`r`n## Visual review before Plan`r`n" + $entry + "`r`n", $utf8)
Write-Output 'Saved visual-preview checkpoint; no runtime patch.'
