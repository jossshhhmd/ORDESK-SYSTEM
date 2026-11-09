$ErrorActionPreference = 'Stop'
$vaultRoot = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$backupRoot = 'C:\xampp\htdocs\monitoring_system\_codex_backups\Docs_Support_Experience_Map_20261109'
$paths = @('NEXT.md', 'plans\system-support-calendar-spec.md', '00_INDEX.md')
$note = @'

## Support experience capability map - 9 November 2026, Codex
John requested framework-based Support UI/UX, selected-date request creation and a Gantt project tracker, then explicitly invoked spec-driven-development. CAPABILITY-MAP-support-experience.md is DRAFT pending module-map approval before module specs/Plan/Tasks/code. Retains stable ids support-calendar -> support-intake -> support-progress; scope assumes System Support only. Existing Tailwind/daisyUI/Alpine tooling verified; Frappe Gantt is a candidate only, no install. Current calendar cells navigate back to calendar with day selection; live redirect cause and unavailable setup remain unconfirmed. Proposed selected-day panel/action, exact date prefill/recovery, existing owner confirmation, public read-only Gantt with real stages/counts and restricted private tickets. No runtime/schema/data/permission/owner changes, tests, browser/DB/live access, ZIP/deploy/commit. V2.806 local delivery/live uncertainty unchanged. Next approve/correct map and selected-day-panel assumption. Graphify query retry pending; semantic refresh/export pending, no freshness claim. Exact changed noteScopes: NEXT.md, plans/system-support-calendar-spec.md, 00_INDEX.md.
'@
New-Item -ItemType Directory -Path $backupRoot -Force | Out-Null
foreach ($relativePath in $paths) {
    $targetPath = Join-Path $vaultRoot $relativePath
    $backupPath = Join-Path $backupRoot $relativePath
    if (!(Test-Path -LiteralPath $targetPath)) { throw "Missing continuity file: $relativePath" }
    if ([IO.File]::ReadAllText($targetPath).Contains('## Support experience capability map - 9 November 2026, Codex')) { continue }
    New-Item -ItemType Directory -Path (Split-Path -Parent $backupPath) -Force | Out-Null
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $targetPath -Destination $backupPath }
    [IO.File]::AppendAllText($targetPath, $note.Replace("`n", "`r`n"), (New-Object Text.UTF8Encoding($false)))
}
Write-Output 'Saved pending-map continuity to three exact vault notes; Graphify freshness remains pending.'
