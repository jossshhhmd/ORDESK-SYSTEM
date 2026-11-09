$ErrorActionPreference = 'Stop'
$projectRoot = 'C:\xampp\htdocs\monitoring_system'
$vaultRoot = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$backupRoot = Join-Path $projectRoot '_codex_backups\Docs_Support_Experience_Tasks_20261109'
$encoding = New-Object Text.UTF8Encoding($false)
New-Item -ItemType Directory -Path $backupRoot -Force | Out-Null
$replacements = @{
    'tasks\support-experience\plan.md' = @(
        @('Status: DRAFT awaiting Plan approval.', 'Status: APPROVED by John on 9 November 2026 ("approve bro"). Final Tasks/GO PATCH pending.'),
        @('Final checklist target after Plan approval:', 'Final checklist target (DRAFT; Tasks/GO PATCH pending):'),
        @('Approve this technical Plan, including frappe-gantt 1.2.2 dependency and the exact file/package scope. Then draft tasks/support-experience/todo.md for final Tasks/GO PATCH approval.', 'John approved this technical Plan, including frappe-gantt 1.2.2 dependency and the exact file/package scope. Final tasks/support-experience/todo.md is DRAFT awaiting Tasks/GO PATCH approval.')
    )
    'CAPABILITY-MAP-support-experience.md' = @(
        ,@('tasks/support-experience/plan.md DRAFT awaiting Plan approval.', 'tasks/support-experience/plan.md APPROVED by John ("approve bro"); tasks/support-experience/todo.md DRAFT awaiting final Tasks/GO PATCH.')
    )
    'SPEC-support-calendar-experience.md' = @(
        ,@('Technical Plan DRAFT awaiting approval.', 'Technical Plan APPROVED; final tasks/support-experience/todo.md DRAFT awaiting Tasks/GO PATCH.')
    )
    'SPEC-support-intake-experience.md' = @(
        ,@('Technical Plan DRAFT awaiting approval.', 'Technical Plan APPROVED; final tasks/support-experience/todo.md DRAFT awaiting Tasks/GO PATCH.')
    )
    'SPEC-support-progress-gantt.md' = @(
        ,@('Technical Plan DRAFT awaiting approval.', 'Technical Plan APPROVED; final tasks/support-experience/todo.md DRAFT awaiting Tasks/GO PATCH.')
    )
}
foreach ($relativePath in $replacements.Keys) {
    $targetPath = Join-Path $projectRoot $relativePath
    $before = [IO.File]::ReadAllText($targetPath)
    $after = $before
    foreach ($pair in $replacements[$relativePath]) { $after = $after.Replace($pair[0], $pair[1]) }
    if ($after -ceq $before) { throw "Expected approval update missing: $relativePath" }
    $backupPath = Join-Path $backupRoot $relativePath
    New-Item -ItemType Directory -Path (Split-Path -Parent $backupPath) -Force | Out-Null
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $targetPath -Destination $backupPath }
    [IO.File]::WriteAllText($targetPath, $after, $encoding)
}
$todo = [IO.File]::ReadAllText((Join-Path $projectRoot 'tasks/support-experience/todo.md'))
$tasks = [regex]::Matches($todo, '(?m)^- \[ \] T(\d{2}) ')
if ($tasks.Count -ne 15 -or [regex]::IsMatch($todo, '(?m)^- \[[xX]\]')) { throw 'Expected exactly 15 unchecked tasks.' }
for ($taskIndex = 0; $taskIndex -lt $tasks.Count; $taskIndex++) {
    if ([int]$tasks[$taskIndex].Groups[1].Value -ne $taskIndex + 1) { throw 'Unexpected task order.' }
}
foreach ($required in @('Status: DRAFT','awaiting final Tasks/GO PATCH approval','TDD','T15')) {
    if ($required -eq 'TDD') { if (!$todo.Contains('RED') -or !$todo.Contains('GREEN')) { throw 'Missing RED/GREEN gate.' } }
    elseif (!$todo.Contains($required)) { throw "Missing task gate: $required" }
}
$note = @'

## Support experience technical Plan approved; final Tasks drafted - 9 November 2026, Codex
John approved tasks/support-experience/plan.md (approve bro); map and all three supplementary module specs already approved. Final tasks/support-experience/todo.md is DRAFT: T01-T15 unchecked/NOT STARTED, awaiting Tasks/GO PATCH. Main sequential execution after final gate through local verification/exact-file packaging/handoff without per-task prompts. Scope: framework Support UI/day panel, dated intake/context/error/retry flow and read-only bounded/public Gantt. Pin frappe-gantt 1.2.2; preserve existing owner/privacy/schema/permissions/data and Audit/sidebar assets. Baseline/backups/isolation then meaningful RED, pinned asset verification/build, capability slices, scoped sweep, three GREEN groups/syntax/build checks, tentative V2.807 nine runtime/license files + README/MANIFEST, continuity/handoff. No SQL/deploy/commit or app/live DB/browser/device/HTTP tests. Docs gate/count/order/unchecked-state checks only; no runtime edits/install/build/fixtures/package. Exact pinned artifact source, hosting setup/redirect root cause and visual/live acceptance remain unverified. Next John's final Tasks/GO PATCH. Graphify query/semantic extraction/refresh/export pending; no freshness claim. Exact noteScopes NEXT.md, plans/system-support-calendar-spec.md, 00_INDEX.md.
'@
foreach ($relativePath in @('NEXT.md','plans\system-support-calendar-spec.md','00_INDEX.md')) {
    $targetPath = Join-Path $vaultRoot $relativePath
    $content = [IO.File]::ReadAllText($targetPath)
    if ($content.Contains('## Support experience technical Plan approved; final Tasks drafted - 9 November 2026, Codex')) { continue }
    $backupPath = Join-Path $backupRoot $relativePath
    New-Item -ItemType Directory -Path (Split-Path -Parent $backupPath) -Force | Out-Null
    if (!(Test-Path -LiteralPath $backupPath)) { Copy-Item -LiteralPath $targetPath -Destination $backupPath }
    [IO.File]::AppendAllText($targetPath, $note.Replace("`n", "`r`n"), $encoding)
}
Write-Output 'PASS: Plan approval recorded; T01-T15 ordered/unchecked; final gate explicit; three vault notes updated with backups. No runtime changes.'
