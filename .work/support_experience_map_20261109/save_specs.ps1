$ErrorActionPreference = 'Stop'
$projectRoot = 'C:\xampp\htdocs\monitoring_system'
$vaultRoot = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$backupRoot = Join-Path $projectRoot '_codex_backups\Docs_Support_Experience_Specs_20261109'
$encoding = New-Object Text.UTF8Encoding($false)
New-Item -ItemType Directory -Path $backupRoot -Force | Out-Null
$mapPath = Join-Path $projectRoot 'CAPABILITY-MAP-support-experience.md'
$map = [IO.File]::ReadAllText($mapPath)
$original = 'Status: DRAFT - awaiting capability-map approval.'
$replacement = 'Status: APPROVED by John on 9 November 2026 ("approve ko jarvis"). Module specs DRAFT, approval pending.'
if ($map.Contains($original)) {
    Copy-Item -LiteralPath $mapPath -Destination (Join-Path $backupRoot 'CAPABILITY-MAP-support-experience.md')
    $map = $map.Replace($original, $replacement)
    $map = $map.Replace('- Approval requested: these module boundaries and build order. Acknowledge or correct the selected-day panel assumption before module specs are drafted.', '- Module boundaries, build order and selected-day-panel assumption approved. Drafts: SPEC-support-calendar-experience.md, SPEC-support-intake-experience.md, SPEC-support-progress-gantt.md. Review these three supplementary specs before technical planning; existing approved base specs/delivery history remain intact.')
    [IO.File]::WriteAllText($mapPath, $map, $encoding)
}
$note = @'

## Support experience map approved; module specs drafted - 9 November 2026, Codex
John approved CAPABILITY-MAP-support-experience.md (approve ko jarvis). Three supplementary module specs are DRAFT pending spec approval: SPEC-support-calendar-experience.md, SPEC-support-intake-experience.md, SPEC-support-progress-gantt.md. Existing approved base specs and V2.806 delivery history remain intact. Scope: framework-based Support calendar/day-panel UI; exact tentative start/end handoff, recoverable validation and allowlisted return context to existing intake; read-only Gantt of published focus/work with true stage counts and separate release evidence, accessible mobile/no-JS list. Existing Tailwind/daisyUI/Alpine reused; audit-only build output must not be repurposed. Frappe pin/license/read-only/scoped asset and bounded row pagination decisions await Plan. No schema/permission/owner/data changes or invented completion percentages. Source confirms full-page day selection, below-grid action and start-only URL prefill; live redirect/setup root cause remains unconfirmed. Docs source/structure/gate checks only; no runtime edits, builds, fixture/DB/browser/HTTP/phone/live tests, installs, ZIP/deploy/commit. Next approve three specs then technical Plan, then Tasks/GO PATCH. Graphify query/fresh semantic extraction/refresh/export remain pending; no freshness claim. Exact noteScopes: NEXT.md, plans/system-support-calendar-spec.md, 00_INDEX.md.
'@
foreach ($relativePath in @('NEXT.md', 'plans\system-support-calendar-spec.md', '00_INDEX.md')) {
    $targetPath = Join-Path $vaultRoot $relativePath
    $content = [IO.File]::ReadAllText($targetPath)
    if ($content.Contains('## Support experience map approved; module specs drafted - 9 November 2026, Codex')) { continue }
    $backupPath = Join-Path $backupRoot $relativePath
    New-Item -ItemType Directory -Path (Split-Path -Parent $backupPath) -Force | Out-Null
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $targetPath -Destination $backupPath }
    [IO.File]::AppendAllText($targetPath, $note.Replace("`n", "`r`n"), $encoding)
}
foreach ($relativePath in @('SPEC-support-calendar-experience.md','SPEC-support-intake-experience.md','SPEC-support-progress-gantt.md')) {
    $content = [IO.File]::ReadAllText((Join-Path $projectRoot $relativePath))
    if (!$content.Contains('DRAFT') -or !$content.Contains('## Objective') -or !$content.Contains('## ') -or !$content.Contains('php.exe')) { throw "Incomplete spec: $relativePath" }
}
Write-Output 'PASS: map approval recorded; three draft module specs checked; three vault notes updated with backups. No runtime changes.'
