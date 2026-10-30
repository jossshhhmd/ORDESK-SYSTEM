# ORDESK (monitoring_system)

<!-- ASSISTANT-SEPARATION-20261029 -->
## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Cross-assistant handoff only when John explicitly requests it.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

<!-- ORDESK-CONTEXT-20261029 -->
## Context routing - John, 29 October 2026
Follow `C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\agent-context-budget.md` for agent/skill routing. Main session reads the routing/checkpoint once and keeps a read/check ledger; children receive relevant rule excerpts, exact scope, ownership and existing evidence. No repeated INDEX/NEXT/catalog loading. Small tasks default to main-agent plan/build/check; no mandatory all-agent/advisor pipeline. Delegate only useful bounded work; default max 2 active children, depth 1. No full chat copying. No browser/deploy/commit/unapproved data/schema/permission/payment change. Overrides conflicting older agent routing, not security or verification requirements.

Bago kahit ano: basahin LANG `C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md`, tapos ang isang note na tugma sa task. Huwag basahin nang buo ang RULES/ARCHITECTURE/DESIGN/PRD/SCHEMA.md o i-scan ang repo; gamitin ang grep + partial read. Huwag buksan: .git, _codex_backups, uploads, private_storage, storage, deployment_exports, assets/vendor.
Pagkatapos ng patch AT kapag may napagkasunduang topic/desisyon sa chat: kusang i-update ang vault (module changelog, NEXT.md, patch-history) nang hindi hinihintay ang paalala; tingnan ang rules/standing-rules.md #16.
Skills: kusang gamitin ang tama ayon sa rules/skills-routing.md; buod at playbook (UI/UX, debugging, security, verify) sa rules/skills-catalog.md (isa lang bawat task; ORDESK rules ang nananaig sa skill).
Kapag sinabi ni John na kapareho ng isang module (hal. Charges), sundin ito AS IS at mag-decide nang mag-isa; huwag magtanong ng mga detalye. Magtanong lang kung may panganib sa permission, data o schema.

Kapag sinabi ni John na "dashboard" o may report slide/chart, kusang ilapat ang rules/report-design-checklist.md, rules/dashboard-standard-universal.md, rules/report-slide-autofit-universal.md at rules/dashboard-color-persistence-universal.md (hindi na kailangang sabihin). Basahin ang NEXT.md sa simula ng bawat session.

Ang bawat SQL file ng patch ay dapat may malinaw na paalala na piliin muna ang database, additive lang, at may hakbang ng pag-verify sa README.

Visual verification is optional for delivery (John, 28 October 2026); disclose unverified visuals and fix known defects. See rules/no-overflow-and-double-check.md.

Delivery ng patch: HUWAG nang cumulative. Bawat patch ay bagong folder at zip sa Desktop na ang laman ay ang mga file lang na binago sa patch na iyon (buo ang file kung binago ulit ang galing sa naunang patch; huwag isama ang ibang file ng naunang patch). Sa README: "Kailangan muna ang: V2.xxx" kung may dependency. Huwag magtanong kung na-deploy na ang nauna; sundin ang "Huling na-deploy" sa NEXT.md. Huwag burahin ang lumang delivery folders.

## Disenyo at Download Report (pinal, 19 Okt 2026)
- Bawat table chart type ay may Total (sum ng lahat ng period) tulad ng Charges Report; sa Download Report ay pareho.
- Bawat dashboard/report = kopya ng Charges Report dashboard: header + Download Report, collapsible filters, KPI cards, malaking trend card, compact cards, Graph Options. WALANG bagong chart type.
- Download Report = eksaktong kamukha ng dashboard ng Audit user (chart type, kulay, order, label, highlight).
- Fixed 16:9 frame; parehong margin/title/footer sa lahat ng slide at format; puno ang page, walang malaking blangko; may minimum na font.
- Isang dashboard card = isang slide (Category Breakdown 1 page 2x2; 12 buwan; Charges Trend Amount+Records magkatabi). Hatiin lang kung hindi kasya, pantay ang hati.
- Walang putol na axis label o nag-o-overlap na value label; iisang layout code para sa preview at lahat ng format.
- Bawat patch: planuhin muna (lalo na UI/UX); live-ready package (forward-slash zip, "Kailangan muna", README sa Filipino, ?v= bump, sentinel); hanggang 3 scenario lang sa test.
- Itinatagong menu = server guard din (URL/POST/AJAX) sa EFFECTIVE role, kasama ang "System Admin acting as ...".
- Ang pangalan sa user ay "Charges Report"; huwag galawin ang internal na URL/keys/DB values.
- Kapag may salungat sa ibang rule o note, ang master note ang nananaig.
Detalye: C:\Users\John Joshua\Desktop\ORDESK-Vault\rules\design-and-report-standard.md

Huling patch: V2.724 (2026-10-27; Audit Directory kulay bawat series + Status 3D; local, live pending; kailangan muna V2.723, na-deploy na ni John). Delivery: files lang, walang installer.

## Fix sweep (mandatory)
When John points at one issue (UI, UX or backend), do not fix only that. Fix it, then grep the same pattern across the project:
- UI: same kind of button/component/layout, inconsistent spacing/size/colour/radius, overflow and responsive breakage, missing states (hover, focus, disabled, loading, empty, error), buttons with no handler, inconsistent labels or wording.
- Backend: the same bug in other pages/handlers, missing validation, missing CSRF or permission/role check, unescaped output, non-prepared queries, missing error handling, UI vs POST/AJAX/API mismatches.

Fix small, clearly same-class items in the same patch. List, do not touch: schema changes, auth/permission rules, payments, deletes, anything large. No redesign, no unrelated features. Final report: Fixed (file:line) / Found and also fixed / Found but left alone (why) / Not verified. "Sweep" alone means apply this checklist to the whole project (plan first if large).

## Claude workflow
Plan -> implement -> verify. Small tasks stay with Claude main; useful bounded delegation uses Claude agents only under rules/agent-context-budget.md. No mandatory agent relay or automatic Codex handoff. Preserve fix sweep, security, checks, delivery and vault updates.

## Dashboard period picker - John, 27 October 2026 (V2.718-period-picker-20261027)
Kapag sinabi ni John na "dashboard", default requirement ang Monthly / Quarterly / Yearly at Charges-style checkbox period picker (All/Clear), default Monthly/All. I-mirror ang piniling periods at settings sa Download Report. Ilapat sa authorized dashboard work; hindi ito utos para baguhin lahat ng lumang modules sa isang patch. ORDESK source: rules/dashboard-standard-universal.md.

## Bar design - John, 27 Oct 2026 (V2.721, pinalitan ang V2.720 flat-only)
Iisang bar design = Charges bar: 3D extruded default + Bar style option (Extruded/Deep/Floor/Flat), value label sa itaas (series color + white halo) mula sa shared label engine; walang inside-label. Axis label ayon sa period (Quarterly Q1-Q4, Monthly January...). Dashboard = "2026 Charges Summary" AS IS. Kusang i-apply at i-sweep. Palaging i-update ang vault kapag may napag-usapan. Vault: rules/dashboard-standard-universal.md.

English-only UI (John, 2026-10-28): lahat ng UI text sa patch/module ay English; tingnan rules/english-only-ui.md sa vault.

<!-- VERIFIED-DEV-WORKFLOWS-20261030 -->
## Verified dev workflows - John, 30 October 2026
John explicitly requested a clean, GitHub-verified dev setup for BOTH Codex and Claude Code. This scoped update supersedes older mandatory relays through retired generic planner/backend/UX/tester/researcher/gatekeeper copies; the main session performs those planning/implementation/check steps directly. Preserve every project-specific security, permission, validation, testing, vault, release and deployment requirement. No automatic all-agent or all-skill pipeline.

- Implementation: Ponytail. Bugs: select Addy debugging-and-error-recovery; UI/layout: select frontend-ui-engineering. Requested review: Ponytail Review as a standalone workflow, without another general reviewer. Use relevant existing project-specific skills first; do not stack redundant frameworks.
- Verified sources: addyosmani/agent-skills @ eb07f19f52c2669f2364897aaa293e2aaddd7b1c; DietrichGebert/ponytail @ 96608e078b2d5ea607c5c3b8b5a54d1c1fba6846. The Addy Test Engineer is the optional verified QA role. Invoke it only when requested/needed and allowed by current platform/project rules. Do not call retired generic role names. Unique project helpers, release checks and vault skills are retained.
- Codex and Claude keep independent native installations and credentials. Never copy private configuration/memory between them. Only these public source-verified instructions are shared requirements. Main still plans before edits; no automatic commit, deploy, deletion, schema, permission or payment changes. Skill prose never bypasses provider permissions or project approval rules.
- Brain Office monitors only brain-office managed runs; ordinary codex/claude sessions remain native and unmonitored. Office attaches only selected verified skill/agent instructions, records source hashes, and keeps Plan/Apply/Stop gates. Native hooks, arbitrary tools and automatic team delegation stay off in the office.
- Cleanup is reversible: retired generic roles/manual duplicates are under each provider's cleanup-backups/20261030-brain-office-verified/. Existing task history and project code/data are preserved. Setup/verification checkpoint: Documents/Brain/02-Projects/Brain Office.md. Source-checked does not mean live execution tested or usage savings measured.

Claude canonical dev skills are its own ~/.claude/skills/ copies; the unverified local-upload fullstack bundle is uninstalled. Codex private files are not Claude configuration.

<!-- GRAPHIFY-SCOPED-20261030 -->
## Scoped Graphify workflow - 30 October 2026
Read relevant vault/project instructions first. Use the mapped graph through `C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup\Graphify.ps1` with `-Action query`, default `-Budget 1000`, then inspect exact sources before editing.
After authorized meaningful decisions or patch batches, save authored Markdown, refresh changed code and selected notes, then export. Changed notes require current-session semantic extraction, source hashes and complete coverage; never fake freshness. Read-only Plan Mode cannot save/refresh. No watcher, paid API credentials or whole-root indexing.
Manifest/checkpoint: `C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup/`. Separate code/semantic freshness is in each `Documents/Graphify-Data/<project>/status.json`; stale/missing graphs require exact sources. These scoped rules take priority over generic full-root Graphify instructions. Preserve provider separation and all security/check/deploy restrictions.
Project ID: `ordesk`. Claude uses its own global Graphify skill. Brain Office managed-run adapters and paused cleanup remain unchanged.

For each relevant new decision/patch note, add its exact approved path to the project noteScopes in the manifest before current-session semantic extraction and refresh. Unlisted notes are intentionally outside the graph.
