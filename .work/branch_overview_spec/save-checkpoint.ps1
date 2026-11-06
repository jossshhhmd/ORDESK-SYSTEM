$ErrorActionPreference = 'Stop'
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$spec = 'C:\xampp\htdocs\monitoring_system\SPEC-calendar-branch-overview.md'
$note = Join-Path $vault 'plans\audit-calendar-branch-overview-spec.md'
$entry = '**6 Nov 2026, Codex - Branch Overview SPEC DRAFT FOR REVIEW, no runtime patch.** John reports screenshot still repeats branches and requests a separate sidebar page from Records. Verified V2.794 source still counts branch-periods. Proposed new Audit Calendar > Branch Overview: one row/count per canonical branch, All/SW/Ocampos and time filters, four unique-branch cards (Total/Visited/Remaining/Repeat-visited), per-period inventory/report history inside branch details. Proposed Records-only move of coverage/KPI/details; preserve personal visits/actions and other workspaces. At-least-once visit percentage is distinct from period-obligation completion. Roster completeness remains a blocker: schedule-derived targets cannot prove wholly absent branches. Canonical SPEC-calendar-branch-overview.md; [[plans/audit-calendar-branch-overview-spec]]. Assumptions/cards/default/move pending approval. Latest actual patch remains V2.794 by Claude, local/Desktop packaged; hosting version unverified. Checks: exact source/docs and supplied screenshot only; no runtime tests/browser/DB/live acceptance. No package/SQL/dependency/data/permission change. Graph query warned stale/pending; current-session semantic refresh/export pending. Next: John reviews spec; separate Plan then Tasks gates, no GO PATCH.'
$utf8 = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($note, [System.IO.File]::ReadAllText($spec), $utf8)
foreach ($name in @('NEXT.md', '00_INDEX.md')) {
    $path = Join-Path $vault $name
    $body = [System.IO.File]::ReadAllText($path)
    $marker = if ($name -eq 'NEXT.md') { '## Latest actual state' } else { '- **6 Nov 2026' }
    $pos = $body.IndexOf($marker)
    if ($pos -lt 0) { throw "Checkpoint marker missing: $name" }
    $updated = $body.Insert($pos, $entry + "`r`n`r`n")
    [System.IO.File]::WriteAllText($path, $updated, $utf8)
}
Write-Output 'Saved spec mirror and checkpoint/index; V2.794 actual patch retained. Graph semantic refresh/export pending.'
