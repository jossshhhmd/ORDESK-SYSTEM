$ErrorActionPreference = 'Stop'
$vault = 'C:\Users\John Joshua\Desktop\ORDESK-Vault'
$entry = @'
**7 Nov 2026, Codex - CURRENT UI POLISH REQUEST: SPEC DRAFT FOR REVIEW.** John accepts the improved Branch Overview and requests further UI/UX polish using spec-driven-development. Canonical `C:/xampp/htdocs/monitoring_system/SPEC-calendar-branch-overview-ui-polish.md`. Proposed existing ORDESK identity, aligned readable rows, clearer visit/report counts, visible native History disclosure and labeled mobile layout; no calculation/backend/shell change. Spec approval pending, then separate Plan/Tasks/GO PATCH gates. Latest actual app remains V2.795 by Claude, local/Desktop packaged per checkpoint; hosting version/hashes unverified. User screenshot shows the page but does not establish deployment. Existing repeat-date semantics and schedule-derived roster limits left pending. Source/screenshot/docs inspected only; no runtime edits/build/tests/browser/DB/package/deploy. Graph query failed because PowerShell script execution is disabled; noteScopes/semantic extraction/refresh/export pending. No dependency/SQL/data/permission/payment change. Next: John reviews the spec and density/style direction.
'@
$note = Join-Path $vault 'plans\audit-calendar-branch-overview-ui-polish-spec.md'
if (Test-Path -LiteralPath $note) { throw 'Task note already exists; inspect before replacing.' }
$backup = 'C:\xampp\htdocs\monitoring_system\_codex_backups\branch_overview_ui_spec_20261107'
New-Item -ItemType Directory -Path $backup -Force | Out-Null
foreach ($name in @('NEXT.md', '00_INDEX.md')) {
    $path = Join-Path $vault $name
    Copy-Item -LiteralPath $path -Destination (Join-Path $backup $name)
    $old = [IO.File]::ReadAllText($path)
    $marker = if ($name -eq 'NEXT.md') { '## Latest actual state' } else { '<!-- SHARED-PROJECT-HANDOFF-20261031 -->' }
    $at = $old.IndexOf($marker)
    if ($at -lt 0) { throw "Missing insertion marker in $name" }
    $updated = $old.Insert($at, $entry + "`r`n`r`n")
    [IO.File]::WriteAllText($path, $updated, [Text.UTF8Encoding]::new($false))
}
[IO.File]::WriteAllText($note, "# Branch Overview UI polish - spec draft`r`n`r`n" + $entry + "`r`n", [Text.UTF8Encoding]::new($false))
Write-Output 'Saved task note and checkpoint/index; runtime version unchanged; Graphify pending.'
