$ErrorActionPreference = 'Stop'
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$entry = @'
**7 Nov 2026, Codex - CURRENT BRANCH OVERVIEW UI POLISH: SPEC APPROVED; TECHNICAL PLAN FOR REVIEW.** John approved SPEC-calendar-branch-overview-ui-polish.md and requested Plan only. Canonical `C:/xampp/htdocs/monitoring_system/tasks/calendar-branch-overview-ui-polish/plan.md`; [[plans/audit-calendar-branch-overview-ui-polish-plan]]. Proposed .bo-scoped shared grid/available-width responsive cards, readable visits/reports, native visible History/full-company details, filter/card/pager spacing. Two expected upload files: audit_calendar.php + assets/audit_calendar_kpi_ui.css; authored source/tests local, no JS/backend/sidebar change. Existing build rewrites Alpine: compare hashes, exclude unchanged output. Spec approved; Plan review pending, then separate Tasks/GO PATCH. Latest actual app remains V2.795 by Claude local/Desktop packaged; hosting version/hashes unverified. Existing roster/repeat semantics preserved. Source/docs inspected; no runtime edits/build/tests/browser/DB/package/deploy. Graph query attempted again using powershell -File, blocked by execution policy; selected-note registration/current-session semantic extraction/refresh/export pending. No dependency/SQL/data/permission/payment changes. Next: John reviews plan; prepare Tasks only after approval.
'@
$note = Join-Path $vault 'plans\audit-calendar-branch-overview-ui-polish-plan.md'
if (Test-Path -LiteralPath $note) { throw 'Plan handoff exists; inspect before replacing.' }
$backup = 'C:\xampp\htdocs\monitoring_system\_codex_backups\branch_overview_ui_plan_20261107'
New-Item -ItemType Directory -Path $backup -Force | Out-Null
foreach ($name in @('NEXT.md', '00_INDEX.md')) {
    $path = Join-Path $vault $name
    Copy-Item -LiteralPath $path -Destination (Join-Path $backup $name)
    $old = [IO.File]::ReadAllText($path)
    if ($name -eq 'NEXT.md') {
        $pattern = '(?m)^- \*\*Pending \(Codex, 7 Nov\):\*\*[^\r\n]*'
        if (-not [regex]::IsMatch($old, $pattern)) { throw 'Missing current UI task line.' }
        $line = '- **Codex, 7 Nov - UI polish SPEC APPROVED; PLAN FOR REVIEW:** `tasks/calendar-branch-overview-ui-polish/plan.md`; [[plans/audit-calendar-branch-overview-ui-polish-plan]]. Two upload files proposed (PHP + compiled CSS), .bo-scoped rows/cards/native History; no backend/JS change. Separate Tasks/GO PATCH pending. Source/docs only; no runtime edit/build/test/browser/DB/package. Graph query blocked by execution policy; noteScopes/semantic refresh/export pending.'
        $updated = [regex]::Replace($old, $pattern, $line)
        $updated = $updated.Replace('approves or edits the polish spec.', 'reviews the UI polish technical plan, then separate Tasks gate.')
    } else {
        $title = '# ORDESK Vault - INDEX (basahin ito LANG muna)'
        if (-not $old.Contains($title)) { throw 'Missing index title.' }
        $brief = '**7 Nov 2026, Codex:** Branch Overview UI polish spec approved; technical plan for review at tasks/calendar-branch-overview-ui-polish/plan.md and [[plans/audit-calendar-branch-overview-ui-polish-plan]]. Latest app V2.795 unchanged; no runtime patch/tests/package. Plan -> Tasks -> GO PATCH pending; Graphify blocked/pending.'
        $updated = $old.Replace($title, $title + "`r`n`r`n" + $brief)
    }
    [IO.File]::WriteAllText($path, $updated, [Text.UTF8Encoding]::new($false))
}
$specNote = Join-Path $vault 'plans\audit-calendar-branch-overview-ui-polish-spec.md'
Copy-Item -LiteralPath $specNote -Destination (Join-Path $backup 'spec-note.md')
$oldNote = [IO.File]::ReadAllText($specNote)
[IO.File]::WriteAllText($specNote, "# Approval update - 7 November 2026`r`n`r`n" + $entry + "`r`n`r`n## Previous draft record`r`n" + $oldNote, [Text.UTF8Encoding]::new($false))
[IO.File]::WriteAllText($note, "# Branch Overview UI polish - technical plan for review`r`n`r`n" + $entry + "`r`n", [Text.UTF8Encoding]::new($false))
Write-Output 'Saved spec approval, technical plan handoff and shared checkpoint/index. Graphify pending.'
