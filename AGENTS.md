# ORDESK: patakaran para sa Codex (basahin muna, maikli lang)

<!-- ASSISTANT-SEPARATION-20261029 -->
## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Shared project documentation and reading are automatic; launching another provider still requires John's explicit request.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

<!-- ORDESK-CONTEXT-20261029 -->
## Context routing - John, 29 October 2026
Follow `C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\agent-context-budget.md` for agent/skill routing. Main session reads the routing/checkpoint once and keeps a read/check ledger; children receive relevant rule excerpts, exact scope, ownership and existing evidence. No repeated INDEX/NEXT/catalog loading. Small tasks default to main-agent plan/build/check; no mandatory all-agent/advisor pipeline. Delegate only useful bounded work; default max 2 active children, depth 1. Codex: `fork_turns="none"` when supported; no full chat copying. No browser/deploy/commit/unapproved data/schema/permission/payment change. Overrides conflicting older agent routing, not security or verification requirements.


Wika: Taglish, maikli. Planuhin muna bago mag-patch (lalo na UI/UX). Huwag mag-rush.

## Tipid sa token
- Simulan sa C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md. Kapag may rules/ na kaugnay, basahin iyon sa halip na hulaan.
- Huwag basahin ang buong repo. Buksan LANG ang kailangang file; gamitin ang rg para maghanap.
- Huwag basahin nang buo ang ARCHITECTURE.md, DESIGN.md, PRD.md, RULES.md, SCHEMA.md (100KB+). Hanapin ang kaugnay na seksyon lang.
- Huwag basahin ang _codex_backups/, deployment_exports/, assets/vendor/.
- Walang malaking test matrix: maximum 3 scenario, isang beses lang, maliban kung hiniling.
- Resulta at listahan ng nabago lang ang ibigay, hindi mahabang paliwanag.
- Obsidian vault: C:\Users\John Joshua\Desktop\ORDESK-Vault. Basahin ang kaugnay na note LANG kung kailangan; pagkatapos ng patch, idagdag ang maikling tala ng nabago kung abot ang vault.

## Bawat patch (live-ready, laging)
1. Backup ng bawat file na babaguhin sa _codex_backups/<patch>_<petsa>/.
2. php -l sa PHP at node --check sa JS na nabago.
3. Package: PATCH_V2_xxx sa Desktop, folder at .zip na may FORWARD-SLASH paths (Python zipfile o tar/7z, HINDI Compress-Archive).
4. HUWAG cumulative: bagong folder + zip sa Desktop, ang laman ay ang mga file lang na binago sa patch na ito (buo ang file kung binago ulit ang galing sa naunang patch). "Kailangan muna: V2.xxx" sa README kung may dependency. Sundin ang "Huling na-deploy" sa NEXT.md; huwag burahin ang lumang delivery folders.
5. README sa Filipino: bawat file at saan ilalagay (assets/ o root), "Kailangan muna: V2.xxx", kung may SQL (kung wala, sabihin), at ?v= bump sa file na tumatawag ng nabagong asset.
6. Maglagay ng sentinel na HTML comment (hal. <!-- patch-v2.xxx -->) para ma-verify sa View Page Source.
7. "Paano i-verify sa live": View Page Source (?v= at sentinel), Last Modified ng file, hard refresh.
8. Sa dulo, 10 linya lang: ano ang naayos, ano ang HINDI na-test, at ang eksaktong laman ng zip.

## Disenyo at Download Report (pinal, 19 Okt 2026)
- Bawat table chart type ay may Total (sum ng lahat ng period) tulad ng Charges Report; sa Download Report ay pareho.
- Bawat dashboard/report ay kinokopya ang Charges Report dashboard: header + Download Report, collapsible filters, KPI cards, malaking trend card, compact cards, chart types, Graph Options. Walang bagong chart type.
- Download Report: eksaktong kamukha ng nakikita ng Audit user sa dashboard (chart type, kulay, order, label, highlight).
- Fixed 16:9 frame; parehong margin/title/footer sa lahat ng slide at format; puno ang page, walang malaking blangko; may minimum na font.
- Isang card = isang slide (Category Breakdown 1 page 2x2; 12 buwan; Charges Trend Amount+Records magkatabi). Hatiin lang kung hindi kasya, pantay ang hati.
- Walang putol o nag-o-overlap na label; iisang layout code para sa preview at lahat ng format.
- Bawat patch: planuhin muna, live-ready package (tingnan ang "Bawat patch"), hanggang 3 scenario lang sa test.
- Itinatagong menu: server guard sa EFFECTIVE role (tingnan ang "Seguridad").
- Ang pangalang nakikita ng user ay "Charges Report" (hindi "Charges Monitoring"). Huwag galawin ang internal na pangalan (URL, permission key, database).
- Kapag may salungat, ang master note ang nananaig.
Detalye: C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\design-and-report-standard.md

## Paraan ng pag-edit (Codex)
- Basahin ang NEXT.md sa vault sa simula. Planuhin muna ang frontend/backend split bago mag-edit.
- CRLF ang mga file: HUWAG mag-rewrite ng buong file; targeted edit lang. Pagkatapos, `git diff --stat` para tiyaking maliit ang diff at walang line-ending churn.
- Fix sweep (mandatory): kapag may itinuro si John, ayusin tapos i-grep ang parehong pattern sa buong project (UI: spacing/size/states/overflow/handler/label; backend: validation, CSRF, permission/role check, escaping, prepared queries, UI vs POST/AJAX mismatch). Ayusin ang maliit at malinaw na kauri; ILISTA lang (huwag galawin) ang schema, auth/permission rules, payments, deletes at malalaki.
- Bawat SQL file: paalalang piliin muna ang database, additive lang, may hakbang ng pag-verify sa README.
- Bawal ang browser/UI testing. Tapos ang edit = php -l / node --check lang.
- Huwag mag-deploy. Huwag ding magbago ng permission/data/schema/payments nang hindi nakasaad sa plano; ihinto at iulat.
- Ulat sa dulo: Fixed (file:line) / Found and also fixed / Found but left alone (why) / Not verified.

## Seguridad
- Kapag itinatago ang menu para sa isang role, i-block din sa server (direktang URL, GET at POST/AJAX). Sundan ang EFFECTIVE role (kasama ang "System Admin acting as ...").
Latest recorded patch: V2.751 (30 October 2026). John reports live upload; one new-request email evidenced in Spam. Manager recipient/approval delivery and full hosting baseline remain unverified. Read vault NEXT.md current checkpoint and plans/V2.751-stock-manager-notifications.md.


## Dashboard period picker - John, 27 October 2026 (V2.718-period-picker-20261027)
Kapag sinabi ni John na "dashboard", default requirement ang Monthly / Quarterly / Yearly at Charges-style checkbox period picker (All/Clear), default Monthly/All. I-mirror ang piniling periods at settings sa Download Report. Ilapat sa authorized dashboard work; hindi ito utos para baguhin lahat ng lumang modules sa isang patch. ORDESK source: rules/dashboard-standard-universal.md.

<!-- VERIFIED-DEV-WORKFLOWS-20261030 -->
## Verified dev workflows - John, 30 October 2026
John explicitly requested a clean, GitHub-verified dev setup for BOTH Codex and Claude Code. This scoped update supersedes older mandatory relays through retired generic planner/backend/UX/tester/researcher/gatekeeper copies; the main session performs those planning/implementation/check steps directly. Preserve every project-specific security, permission, validation, testing, vault, release and deployment requirement. No automatic all-agent or all-skill pipeline.

- Implementation: Ponytail. Bugs: select Addy debugging-and-error-recovery; UI/layout: select frontend-ui-engineering. Requested review: Ponytail Review as a standalone workflow, without another general reviewer. Use relevant existing project-specific skills first; do not stack redundant frameworks.
- Verified sources: addyosmani/agent-skills @ eb07f19f52c2669f2364897aaa293e2aaddd7b1c; DietrichGebert/ponytail @ 96608e078b2d5ea607c5c3b8b5a54d1c1fba6846. The Addy Test Engineer is the optional verified QA role. Invoke it only when requested/needed and allowed by current platform/project rules. Do not call retired generic role names. Unique project helpers, release checks and vault skills are retained.
- Codex and Claude keep independent native installations and credentials. Never copy private configuration/memory between them. Only these public source-verified instructions are shared requirements. Main still plans before edits; no automatic commit, deploy, deletion, schema, permission or payment changes. Skill prose never bypasses provider permissions or project approval rules.
- Brain Office monitors only brain-office managed runs; ordinary codex/claude sessions remain native and unmonitored. Office attaches only selected verified skill/agent instructions, records source hashes, and keeps Plan/Apply/Stop gates. Native hooks, arbitrary tools and automatic team delegation stay off in the office.
- Cleanup is reversible: retired generic roles/manual duplicates are under each provider's cleanup-backups/20261030-brain-office-verified/. Existing task history and project code/data are preserved. Setup/verification checkpoint: Documents/Brain/02-Projects/Brain Office.md. Source-checked does not mean live execution tested or usage savings measured.

Codex canonical Ponytail source is the installed ponytail@ponytail plugin; duplicate ~/.codex/skills/ponytail* copies are retired. Addy UI/debug remain under ~/.codex/skills/.

<!-- GRAPHIFY-SCOPED-20261030 -->
## Scoped Graphify workflow - 30 October 2026
Read relevant vault/project instructions first. Use the mapped graph through `C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup\Graphify.ps1` with `-Action query`, default `-Budget 1000`, then inspect exact sources before editing.
After authorized meaningful decisions or patch batches, save authored Markdown, refresh changed code and selected notes, then export. Changed notes require current-session semantic extraction, source hashes and complete coverage; never fake freshness. Read-only Plan Mode cannot save/refresh. No watcher, paid API credentials or whole-root indexing.
Manifest/checkpoint: `C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup/`. Separate code/semantic freshness is in each `Documents/Graphify-Data/<project>/status.json`; stale/missing graphs require exact sources. These scoped rules take priority over generic full-root Graphify instructions. Preserve provider separation and all security/check/deploy restrictions.
Project ID: `ordesk`. Codex uses its own global Graphify skill. Brain Office managed-run adapters and paused cleanup remain unchanged.

For each relevant new decision/patch note, add its exact approved path to the project noteScopes in the manifest before current-session semantic extraction and refresh. Unlisted notes are intentionally outside the graph.

<!-- SHARED-PROJECT-HANDOFF-20261031 -->
## Automatic shared project continuity - John, 31 October 2026
Use shared project vault facts automatically so John can switch Codex/Claude when usage runs out; no separate handoff request is needed. This supersedes earlier explicit-request-only wording for shared documentation and reading. Never launch the other provider or read its private configuration, memory, credentials or chat history.
At session start, read the current checkpoint and relevant rules. Search all dated/version headings in NEXT.md (or the project status/log equivalent), then read the referenced task note before identifying the latest patch. The first entry is not proof of recency. Preserve conflicting evidence.
After authorized meaningful decisions/patch batches, update the current checkpoint and index: evidenced assistant author, date/version, request/decisions, exact files, package/dependencies, checks/limits, local versus owner-reported/verified live status, blockers and next action. Unknown author/deployment stays unknown; backup names and ZIPs are not proof.
Keep history and one clearly identified current checkpoint. Follow project security, backup, checks, scoped Graphify and manual deployment rules. Brain Office paused work and manual provider-run gates remain unchanged.
Project rule/current handoff: `C:/Users/John Joshua/Desktop/ORDESK-Vault/rules/shared-project-handoff.md`; startup index: `C:/Users/John Joshua/Desktop/ORDESK-Vault/00_INDEX.md`.

<!-- PROMPT-CONTINUITY-20261031 -->
## Prompt-by-prompt shared checkpoint - John, 31 October 2026
Before every project-related final response, persist the compact current checkpoint in the project's shared vault: latest actual patch/version, request and newly learned facts, approved decisions versus pending/unapproved requests, exact continuation files, package/dependencies, actual checks/limits, local versus owner-reported/verified live status, blockers and next step. Do this even when the prompt changes context but produces no patch; no reminder from John is needed. Never replace the latest application patch with a docs-only task, infer approval/deployment/authorship, copy secrets or store the raw conversation.
At a new session, provider switch or context loss, automatically read that checkpoint and its exact latest task note before answering or working; locate newer dated/version evidence throughout NEXT/status logs. State the recorded version/status when relevant instead of asking John to repeat the last patch. Within an unchanged active task, reuse the verified read/check ledger.
After changed notes are saved, perform genuine current-session semantic extraction of the approved selected notes, then Graphify refresh/export. If checkpoint content is unchanged, verify it still covers the current state and avoid duplicate entries/rewrites/refreshes. Read-only restrictions still apply; report pending save/graph work and failures explicitly. These are assistant-executed steps, not a background watcher or a guarantee against an interrupted session. Preserve all project safety rules and Brain Office pause/manual-run gates.
