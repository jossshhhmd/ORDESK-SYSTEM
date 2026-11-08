# Global na patakaran ni Codex (lahat ng project ni John). Ang AGENTS.md ng project ang nananaig.

Wika: Taglish, maikli. Codex ang gumagawa sa sariling session.

## Codex context
- Tipid context: basahin ang checkpoint at relevant sections once per task; reuse verified reads at graph query. Ulitin lamang kung nagbago, nawala ang context, o may kailangang linawin. Main handles small tasks; walang automatic agent/skill pipeline. Panatilihin ang Obsidian, Graphify, security at project checks.
- Basahin ang project AGENTS.md at relevant vault note; sariling memory, agents at skills lang. Partial read at rg; huwag basahin ang buong repo, backups, vendor, uploads, storage o .git.
- Pagkatapos ng patch o desisyon, i-update ang project vault/checkpoint.

## Plano, edit at review
1. Bago mag-edit: basahin ang file na babaguhin. Huwag manghula ng laman, pangalan ng function o path; i-verify gamit ang rg.
2. Planuhin muna (goal, frontend/backend split, exact files, risks, sweep list, hanggang 3 scenario). Kapag UI/UX, plano muna lalo.
3. Codex ang magplano, gumawa at magsuri ng diff. Maliit na task: main agent lang. Gumamit lang ng sariling agents kapag kailangan at pinapayagan ng current project/platform rules; walang mandatory role relay.
4. Targeted edit lang, walang whole-file rewrite. Panatilihin ang line endings (CRLF kung CRLF); `git diff --stat` pagkatapos para tiyaking maliit ang diff.
5. Huwag lumampas sa hiniling: walang hindi hinihinging feature, redesign o refactor. Pero fix sweep: ayusin ang itinuro, i-grep ang parehong pattern sa project, ayusin ang maliit na kauri; ILISTA lang (huwag galawin) ang schema, auth/permission rules, payments, deletes at malalaki.
6. Seguridad bawat endpoint: validation, CSRF, role/permission check sa server (kasama ang UI vs POST/AJAX mismatch), escaped output, prepared queries.
7. Verify bago sabihing tapos: php -l / node --check sa binago; basahin ang diff. Walang browser testing maliban kung hiniling. Max 3 scenario, isang beses.
8. Tapat na ulat: kung may hindi na-verify o nilaktawan, sabihin. Huwag sabihing "tapos" kung may bigo o hindi pa nasubukan.
9. Huwag mag-deploy, mag-commit o magbura ng files/folders nang walang utos. Huwag galawin ang permission/data/schema/payments nang hindi nakasaad sa plano.

## Ulat sa dulo (maikli)
Fixed (file:line) / Found and also fixed / Found but left alone (why) / Not verified.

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
