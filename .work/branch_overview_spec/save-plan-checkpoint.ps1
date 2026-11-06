$ErrorActionPreference = 'Stop'
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$root = 'C:\xampp\htdocs\monitoring_system'
$utf8 = New-Object System.Text.UTF8Encoding($false)
$copies = @{
    'SPEC-calendar-branch-overview.md' = 'plans\audit-calendar-branch-overview-spec.md'
    'tasks\calendar-branch-overview\plan.md' = 'plans\audit-calendar-branch-overview-plan.md'
}
foreach ($key in $copies.Keys) {
    [System.IO.File]::WriteAllText((Join-Path $vault $copies[$key]), [System.IO.File]::ReadAllText((Join-Path $root $key)), $utf8)
}
$entry = '**6 Nov 2026, Codex - CURRENT BRANCH OVERVIEW HANDOFF: specification/layout accepted as planning basis; TECHNICAL PLAN FOR REVIEW for Claude Code.** John says generated mockup did not match actual styling and requires actual ORDESK UI/UX preserved exactly. Actual source/screenshot controls branding/shell/styles; mockup controls compact filters/cards/progress/unique-row table/history layout only. Canonical tasks/calendar-branch-overview/plan.md; [[plans/audit-calendar-branch-overview-plan]]. Proposed workspace=branches; unique Total/Visited/Remaining/Repeat-visited; Records-only coverage/KPI move while retaining personal Recorded visits and actions; legacy Calendar/Schedule unchanged. Expected four hosting files (audit_calendar.php, helpers/audit_calendar.php, sidebar.php, compiled KPI CSS); audit_calendar.js conditional, authored CSS/tests local. Important source facts: All-years currently Records-only; old detail pager is branch-period based; personal visits embedded in old detail block; KPI UI JS filename in initial spec corrected (nonexistent). Roster completeness is unresolved; no guessed denominator. No runtime edits/test/build/browser/DB/package/deploy. Latest actual patch remains V2.794 by Claude local/Desktop packaged, hosting unverified. No SQL/new dependencies/permission/data/payment changes planned. Graph stale/pending; extraction/refresh/export not completed. Next: John approves technical plan, then Claude prepares separate Tasks checklist for review before implementation; no GO PATCH implied.'
foreach ($name in @('NEXT.md', '00_INDEX.md')) {
    $path = Join-Path $vault $name
    $body = [System.IO.File]::ReadAllText($path)
    $marker = if ($name -eq 'NEXT.md') { '**6 Nov 2026, Codex - Branch Overview SPEC' } else { '**6 Nov 2026, Codex - Branch Overview SECOND MOCKUP' }
    $pos = $body.IndexOf($marker)
    if ($pos -lt 0) { throw "Checkpoint marker missing: $name" }
    [System.IO.File]::WriteAllText($path, $body.Insert($pos, $entry + "`r`n`r`n"), $utf8)
}
Write-Output 'Saved technical plan/spec mirrors and current handoff. Graph refresh pending.'
