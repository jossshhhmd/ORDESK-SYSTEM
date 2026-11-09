$ErrorActionPreference = 'Stop'
$projectRoot = 'C:\xampp\htdocs\monitoring_system'
$vaultRoot = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$backupRoot = Join-Path $projectRoot '_codex_backups\Docs_Support_Experience_Plan_20261109'
$encoding = New-Object Text.UTF8Encoding($false)
New-Item -ItemType Directory -Path $backupRoot -Force | Out-Null
$specs = @('SPEC-support-calendar-experience.md','SPEC-support-intake-experience.md','SPEC-support-progress-gantt.md')
foreach ($relativePath in $specs) {
    $targetPath = Join-Path $projectRoot $relativePath
    $content = [IO.File]::ReadAllText($targetPath)
    $updated = [regex]::Replace($content, '(?m)^Status: DRAFT;[^\r\n]*', 'Status: APPROVED by John on 9 November 2026 ("approve bro"). Technical Plan DRAFT awaiting approval.')
    if ($updated -ceq $content -and !$content.Contains('Status: APPROVED')) { throw "Unexpected spec state: $relativePath" }
    if ($updated -cne $content) {
        $backupPath = Join-Path $backupRoot $relativePath
        if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $targetPath -Destination $backupPath }
        [IO.File]::WriteAllText($targetPath, $updated, $encoding)
    }
}
$mapPath = Join-Path $projectRoot 'CAPABILITY-MAP-support-experience.md'
$map = [IO.File]::ReadAllText($mapPath)
$mapUpdated = $map.Replace('Module specs DRAFT, approval pending.', 'All three supplementary module specs APPROVED by John ("approve bro"); tasks/support-experience/plan.md DRAFT awaiting Plan approval.')
if ($mapUpdated -cne $map) {
    $backupPath = Join-Path $backupRoot 'CAPABILITY-MAP-support-experience.md'
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $mapPath -Destination $backupPath }
    [IO.File]::WriteAllText($mapPath, $mapUpdated, $encoding)
}
$plan = [IO.File]::ReadAllText((Join-Path $projectRoot 'tasks/support-experience/plan.md'))
foreach ($required in @('Status: DRAFT','## Exact planned source footprint','## Verification','## Approval','frappe-gantt 1.2.2','No Tasks/GO PATCH yet.')) {
    if (!$plan.Contains($required)) { throw "Missing plan requirement: $required" }
}
if (Test-Path -LiteralPath (Join-Path $projectRoot 'tasks/support-experience/todo.md')) { throw 'Final task list unexpectedly exists; inspect its approval state.' }
$note = @'

## Support experience specs approved; technical Plan drafted - 9 November 2026, Codex
John approved all three supplementary specs (approve bro): SPEC-support-calendar-experience.md, SPEC-support-intake-experience.md, SPEC-support-progress-gantt.md. Canonical technical Plan tasks/support-experience/plan.md is DRAFT awaiting Plan approval; Tasks/GO PATCH follows. Task-specific location preserves unrelated pending root tasks. Main only, sequential integrated delivery. Planned footprint: four PHP, existing CSS/JS, dedicated Support framework build entry/script and package/lock, three generated local framework/Gantt/license assets, existing isolated fixture runner. Reuse existing local Alpine; no sidebar/audit output/schema/owner/permission/data changes. Frappe Gantt 1.2.2 MIT/integrity confirmed by read-only npm metadata; no install. Current upstream source/config reviewed for readonly, inclusive dates and innerHTML label sink; exact downloaded pin remains prerequisite. Plan includes safe escaping, 25-row filtered SQL pagination, partial group labeling, read-only public projection/list fallback, dated intake/allowlisted return context and preserved retries. Tentative V2.807 requires verified V2.806 baseline; nine runtime/license files + README/MANIFEST, no SQL. Docs gate/structure/source checks only; no runtime edits/build/fixture/DB/browser/HTTP/device/live test, dependency install, package/deploy/commit. Live unavailable/redirect cause remains unconfirmed. Next Plan approval then final checklist tasks/support-experience/todo.md. Graphify exact scopes NEXT.md, plans/system-support-calendar-spec.md, 00_INDEX.md remain pending semantic extraction/refresh/export; no freshness claim.
'@
foreach ($relativePath in @('NEXT.md','plans\system-support-calendar-spec.md','00_INDEX.md')) {
    $targetPath = Join-Path $vaultRoot $relativePath
    $content = [IO.File]::ReadAllText($targetPath)
    if ($content.Contains('## Support experience specs approved; technical Plan drafted - 9 November 2026, Codex')) { continue }
    $backupPath = Join-Path $backupRoot $relativePath
    New-Item -ItemType Directory -Path (Split-Path -Parent $backupPath) -Force | Out-Null
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $targetPath -Destination $backupPath }
    [IO.File]::AppendAllText($targetPath, $note.Replace("`n", "`r`n"), $encoding)
}
Write-Output 'PASS: three specs approved; Plan structure/gate checked; map and three vault notes updated with backups. No runtime changes.'
