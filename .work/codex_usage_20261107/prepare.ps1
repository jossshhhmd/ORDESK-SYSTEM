$ErrorActionPreference = 'Stop'
$root = 'C:\xampp\htdocs\monitoring_system'
$stage = Join-Path $root '.work\codex_usage_20261107'
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Save-Stage($name, $content) {
    [IO.File]::WriteAllText((Join-Path $stage $name), ($content -replace "`r?`n", "`r`n"), $utf8)
}
$globalPath = 'C:\Users\John Joshua\.codex\AGENTS.md'
$projectPath = Join-Path $root 'AGENTS.md'
$global = [IO.File]::ReadAllText($globalPath)
$project = [IO.File]::ReadAllText($projectPath)
$globalMarker = '<!-- ASSISTANT-SEPARATION-20261029 -->'
if (($global.Split(@($globalMarker), [StringSplitOptions]::None)).Count -ne 2) { throw 'Global marker changed.' }
$compact = @'
## Independent assistants and skills
- Codex uses its own instructions, memory and credentials. Share project facts through the vault; never launch/read the other provider by default. John's explicit request may authorize a scoped configuration comparison. Do not change Claude configuration in a Codex cleanup.
- Ponytail plugin is canonical, automatic full mode stays enabled. Implementation: Ponytail; bugs: debugging-and-error-recovery; UI: frontend-ui-engineering; requested review: Ponytail Review. Other installed skills only when relevant/requested; no catalog/meta-router or automatic pipeline. Do not reload active hook instructions or compatibility copies.
- Brain Office stays paused with its existing manual gates; do not change adapters, hashes or provider setup. Historical installation receipts are not runtime requirements.

## Usage budget - John, 7 Nov 2026
- Instructions already injected into this session are already read. Start from the compact project checkpoint, then one matching task note; rg headings/ranges instead of reading INDEX/history/full files. Reuse read/check evidence until content changes or context is lost. Do not scan unrelated projects or history to find duplicates.
- Small fixes, Q&A, docs/config: main only. No automatic delegation based on file count. Delegate only when explicitly requested or a current applicable rule requires it and platform rules allow it; max 2 children, depth 1, fork_turns="none", <=400-word packets and <=12-line returns. No copied full conversation or repeated exploration.
- Plan/check once at the size of the task; keep output bounded. No extra review workflow unless requested. Never reduce security, accessibility, approval gates, required checks or scoped delivery to save tokens.

## Shared continuity and Graphify
- Automatically read/update shared project facts, without provider-private history. Check dated/version headings before identifying latest patch. Unknown approval/author/deployment stays unknown; docs/config work does not replace latest application version.
- When status/decisions change, save one compact checkpoint + relevant task/rule note and INDEX link: author/date, approved/pending scope, exact files, dependencies/package, actual checks/limits, local vs reported/verified live, blocker/next step. Unchanged status = no rewrite or refresh. Never store secrets/raw chat.
- Scoped Graphify: C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup/Graphify.ps1 -Project <mapped-id> -Action query -Question <task> -Budget 1000; inspect exact sources before editing. After changed notes/code: register exact noteScopes, genuine current-session semantic extraction with hashes/coverage, refresh then export. Never fake freshness; report pending layers. No watcher, paid API keys, whole-root indexing or writes in read-only mode.
- New project-wide decisions go to vault rules + INDEX; global rules only when applicable. ORDESK routing: rules/agent-context-budget.md, project ID ordesk. Historical setup receipts remain in existing vault/Brain notes and the cleanup backup; do not preload them.

## Dashboard period picker
Authorized dashboard work uses Monthly/Quarterly/Yearly, Charges checkbox periods (All/Clear), default Monthly/All; mirror selection/settings in Download Report. ORDESK rules/dashboard-standard-universal.md; do not retrofit unrelated modules.
'@
$global = $global.Substring(0, $global.IndexOf($globalMarker)) + $compact + "`r`n"
$project = [regex]::Replace($project, '(?s)<!-- ASSISTANT-SEPARATION-20261029 -->.*?(?=Wika:)', @'
## Context and skills
Global Codex safety, independent-provider and scoped continuity rules apply. Read the current vault NEXT checkpoint and one relevant task note once; rg dated/version headings for newer evidence. Instructions already injected are already read. Reuse source/check evidence; no full logs, catalogs or repeated INDEX/NEXT reads.
Small tasks stay with main; no automatic agent/skill pipeline or second review. Routing details only when needed: rules/agent-context-budget.md. Ponytail full stays active; use task-matching skills only. Brain Office stays paused; no provider configuration changes unless requested.

'@)
$project = $project.Replace('- Simulan sa C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md. Kapag may rules/ na kaugnay, basahin iyon sa halip na hulaan.', '- Simulan sa C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md (current checkpoint). Isang matching task note; rg lamang sa INDEX/history at relevant rules. Huwag ulitin ang nabasa na sa unchanged task.')
$project = [regex]::Replace($project, '(?m)^Latest recorded patch: V2\.751[^\r\n]*', 'Latest application/version/live evidence: vault NEXT.md, including newer dated headings; no hardcoded version here.')
$project = [regex]::Replace($project, '(?s)<!-- VERIFIED-DEV-WORKFLOWS-20261030 -->.*?(?=## Shared context and Graphify)', '')
Save-Stage 'global-AGENTS.md' $global
Save-Stage 'project-AGENTS.md' $project
$note = @'

<!-- CODEX-USAGE-20261107 -->
## Codex usage alignment - John, 7 Nov 2026
Codex only; supersedes duplicate Codex routing/continuity prose. Owner requested comparison to Claude Code configuration and cleanup. Compared instruction/settings structure only; no Claude config edits or private memory/history/credentials read.
- Global/project AGENTS setup history consolidated; active safety, security, planning, lint, backups, scoped delivery, UI/report rules retained. Current checkpoint + one task note; partial reads, reuse evidence, zero children for small tasks. No automatic skill or review pipeline. Checkpoint/Graphify only when meaningful state changes; no change = no rewrite/refresh.
- Model remains gpt-6.1-sol/medium; Ponytail full and installed plugins remain enabled. Ponytail startup also injects a codebase map containing .work/backup helpers; observed additional context, left unchanged because provider-specific hook environment behavior was not verified. Do not alter shared Ponytail defaults or plugin cache to fix Codex alone.
- Raw global+project instruction bytes before: 23879 (Claude comparison 6534); size reduction is not measured quota savings. App code/data/permissions/deployment unchanged. Latest application remains V2.801, owner-reported upload; live CSS hash matched previously, authenticated PHP/UI baseline unverified.
- Backup/staging/check report: monitoring_system/.work/codex_usage_20261107 and _codex_backups/codex_usage_20261107/. Static preservation and diff checks only; fresh-session context/quota not measured. Graphify query ran but reports stale/pending; genuine extraction/refresh/export remains pending, never claim fresh.
'@
$rulesPath = 'C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\agent-context-budget.md'
Save-Stage 'agent-context-budget.md' ([IO.File]::ReadAllText($rulesPath) + $note + "`r`n")
$nextPath = 'C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md'
Save-Stage 'NEXT.md' ([IO.File]::ReadAllText($nextPath) + "`r`n## 7 Nov 2026 - Codex usage alignment (configuration only)`r`nJohn authorized Codex cleanup to match Claude's selective-read workflow. Global/project AGENTS consolidated; safety/checks/delivery preserved. Model gpt-6.1-sol/medium, Ponytail full, plugins unchanged; no Claude edits. Details/check limits/backups: [[rules/agent-context-budget#Codex usage alignment - John, 7 Nov 2026]]. No app patch/package/deploy; latest app remains V2.801 and existing live-evidence limits above. Fresh-session/quota unmeasured; Graphify stale/pending, extraction/refresh/export pending. Next: new Codex session in this project to evaluate loaded context and equivalent-task usage.`r`n")
$indexPath = 'C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md'
$index = [IO.File]::ReadAllText($indexPath)
$heading = '# ORDESK Vault - INDEX (basahin ito LANG muna)'
if (-not $index.Contains($heading)) { throw 'INDEX heading changed.' }
$index = $index.Replace($heading, $heading + "`r`n`r`n**7 Nov 2026, Codex configuration only:** Usage cleanup authorized; compact global/project rules, selective reads, no automatic pipeline; model/Ponytail/plugins retained. [[rules/agent-context-budget#Codex usage alignment - John, 7 Nov 2026]]. App remains V2.801; see newer dated entries in [[NEXT]]. Fresh-session/quota and Graphify refresh unverified/pending.")
Save-Stage '00_INDEX.md' $index
$targets = @(
    @{source='global-AGENTS.md';target=$globalPath},
    @{source='project-AGENTS.md';target=$projectPath},
    @{source='agent-context-budget.md';target=$rulesPath},
    @{source='NEXT.md';target=$nextPath},
    @{source='00_INDEX.md';target=$indexPath}
)
$targets | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $stage 'targets.json') -Encoding UTF8
foreach ($item in $targets) {
    $new = [IO.File]::ReadAllText((Join-Path $stage $item.source))
    if ($new -match '(?<!\r)\n') { throw 'Unexpected LF-only line.' }
    [pscustomobject]@{file=$item.source;before=(Get-Item -LiteralPath $item.target).Length;after=(Get-Item -LiteralPath (Join-Path $stage $item.source)).Length}
}
foreach ($term in @('CSRF','prepared queries','php -l','node --check','schema/payments','Graphify','Ponytail')) {
    if (-not $global.Contains($term)) { throw "Missing global safeguard: $term" }
}
foreach ($term in @('FORWARD-SLASH','EFFECTIVE role','16:9','sentinel','CRLF','Bawal ang browser','Kailangan muna:','Download Report')) {
    if (-not $project.Contains($term)) { throw "Missing project safeguard: $term" }
}
'Preservation checks PASS; staged only.'
