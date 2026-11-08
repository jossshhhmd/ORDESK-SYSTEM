<!-- ORDESK-CONTEXT-20261029 -->
# Agent context budget - John, 29 October 2026

Layunin: bawasan ang paulit-ulit na reads at context copying. Ito ang current ORDESK routing policy; supersedes older mandatory all-agent/advisor pipeline and repeated INDEX reads. Existing security, planning, testing and delivery safeguards stay in force.

<!-- ASSISTANT-SEPARATION-20261029 -->
## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Shared project documentation and reading are automatic; launching another provider still requires John's explicit request.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

## Main session
- Codex handles Codex sessions; Claude handles Claude sessions independently. No automatic support/reviewer or cross-assistant fallback; shared vault handoff is automatic; launching another provider requires John's explicit request. Huwag mag-launch ng second orchestrator o nested codex exec.
- Main agent lang ang mag-route: INDEX routing section -> current NEXT checkpoint -> isang relevant note. Hanapin ang heading gamit ang rg; partial read lang, hindi buong changelog/history. Additional rule sections only when required by task.
- Keep a short read/check ledger in working context: path + section + finding + checked revision/content. Reuse within the task; reread only when changed, missing evidence, user correction, or stale after another edit.
- Plan -> implement -> verify stays mandatory for code changes; roles may be performed by the main agent. Questions, docs/config and small isolated fixes default to zero subagents. No automatic six-agent relay.
- Delegate only a bounded independent task that adds value, or when John explicitly asks. Default max 2 active children, depth 1; reuse a relevant agent. Planner/researcher only for real uncertainty; tester for useful independent validation; gatekeeper only when needed, proposals only.
- Codex spawn: explicitly use fork_turns="none" when available and send the packet below. Inherited platform/project instructions still apply. If no context-isolation control exists, do not claim it is disabled; prefer main-agent execution for small work.
- One owner per file; do not revert other work. Main agent integrates, packages and updates vault once. No child spawning more children.

## Task packet (target <= 400 words, grow only for necessary evidence)
```text
Task / role / exact goal:
Allowed files and ownership; read-only or edit:
Relevant rule excerpts and source path/heading:
Current facts (file:symbol/line), approved decisions, unknowns:
Already read / checked (revision or content state, result):
Do not repeat / forbidden scope:
Expected output and max 3 relevant checks:
You are not alone in this workspace; preserve others' changes.
```
- Include required security constraints: effective-role server guards, CSRF, validation, escaped output, prepared queries as applicable. No browser, deploy, commit or unapproved data/schema/permission/payment changes.
- Send facts/excerpts, not whole conversation, vault, catalog, logs or repository. Parent must include enough rules for safe execution; packet is not a security override.

## Child read and return contract
- Use packet first. Do not reopen INDEX, NEXT, memory registry, skill catalog or all role files already covered by packet. Read only assigned current source sections before editing; summaries do not replace source inspection.
- Missing concrete detail: one targeted rg/read or ask parent for the missing item. Expand only a proven dependency; no duplicate research or repo-wide scan.
- Return <= 12 lines by default: finding/change, file:symbol/line, checks with PASS/FAIL/NOT RUN, risks, remaining work. Include exact failure excerpt if needed; no raw full logs or copied instructions.
- Fix sweep: parent assigns same-pattern search once; children do not each repeat the entire sweep. Escalate high-risk/large findings without editing them.
- Checks run once per unchanged relevant content; rerun only affected checks after edits or failures. Never call an unrun check passed.

## Skills
- Router is an index, not an instruction to load everything. Use only available skills that match the task; explicitly invoked and platform-required skills still apply.
- Normally one relevant skill for a narrow task. Additional skills only for a distinct required deliverable; do not load catalog/playbooks by default.
- Read selected SKILL.md once per active task/context; follow required references only. Parent shares relevant constraints with child; don't reload the same skill unless required by platform or missing instructions.
- Vault does not install or activate a skill. Claude-only skill names are not proof they exist in Codex. No new external skill installation in this change.

## Checkpoint in NEXT / task note
Keep the active task checkpoint short: goal, exact files/symbols, decisions, read/check ledger, completed/remaining, blockers, next action. Link history instead of pasting it. Keep existing patch/live evidence intact. New session or context loss: refresh this checkpoint and changed source, do not pretend to remember unseen content.

## Limits and verification
These are workflow instructions, not a hard token cap or removal of system/tool/project context. No measured usage reduction is claimed. This configuration change has static checks only; future task behavior and account usage remain unmeasured.
Official reference: https://learn.chatgpt.com/docs/agent-configuration/subagents (bounded delegation; each child consumes its own tokens).

## Automatic Obsidian and Graphify checkpoint - John, 30 October 2026
- Automatically save authorized plan/decision checkpoints, patch results and owner-confirmed live evidence to the relevant existing Obsidian task/module note and NEXT; no reminder needed. Record actual checks, unknowns, exact continuation files and pending work; distinguish owner-reported upload from observed live behavior.
- After authored notes/code change, refresh and export the approved mapped Graphify scope. Add each relevant new decision/patch note's exact path to noteScopes before current-session semantic extraction; maintain complete coverage and source hashes. Never claim freshness on failure; report the pending layer.
- Start from the compact checkpoint and a bounded graph query, then inspect only exact affected current sources/dependencies before editing. No routine whole-repository reread. Graph summaries do not replace source/security checks or current-file drift checks.
- Read-only Plan Mode cannot write/refresh; preserve that restriction and record the pending checkpoint when authorized writing resumes. Never store secrets or other assistant-private configuration in notes/graphs. No measured token savings or automatic deployment is claimed.

<!-- SHARED-PROJECT-HANDOFF-20261031 -->
## Automatic shared project continuity - John, 31 October 2026
Use shared project vault facts automatically so John can switch Codex/Claude when usage runs out; no separate handoff request is needed. This supersedes earlier explicit-request-only wording for shared documentation and reading. Never launch the other provider or read its private configuration, memory, credentials or chat history.
At session start, read the current checkpoint and relevant rules. Search all dated/version headings in NEXT.md (or the project status/log equivalent), then read the referenced task note before identifying the latest patch. The first entry is not proof of recency. Preserve conflicting evidence.
After authorized meaningful decisions/patch batches, update the current checkpoint and index: evidenced assistant author, date/version, request/decisions, exact files, package/dependencies, checks/limits, local versus owner-reported/verified live status, blockers and next action. Unknown author/deployment stays unknown; backup names and ZIPs are not proof.
Keep history and one clearly identified current checkpoint. Follow project security, backup, checks, scoped Graphify and manual deployment rules. Brain Office paused work and manual provider-run gates remain unchanged.

Current shared rule: [[rules/shared-project-handoff]].

<!-- DELEGATION-TIERS-20261103 -->
## Delegation tiers (hybrid) - John, 3 November 2026 (go: "magamit sila ng tama lahat")
Refines the sections above; does not remove any limit (max 2 active children, depth 1, one owner per file, no commit/deploy/browser/unapproved data-schema-permission-payment change). Claude session only; Codex keeps its own agents.

**Main reads once, children never re-read.** Main does: graphify `-Action query` (Budget 1000) + NEXT checkpoint + one task note + plan. Main saves the packet as `plans/Vxxx-packet.md` in the vault (Obsidian = shared memory), then spawns from it. Children read the packet and ONLY their assigned source files; no INDEX/NEXT/graphify/catalog, no asking John again.

| Task | Who |
|---|---|
| Q&A, docs, 1-2 file fix, <~50 lines | Main only, zero children |
| 3+ files, or backend + UI split, or a new module | Main plans -> 1 implementer child (`general-purpose`, edit) -> 1 checker (`test-engineer`, read-only + harness) |
| Big sweep / many modules | Split per module, max 2 active, disjoint file ownership |
| Many-file lookup, unknown location | `Explore` (read-only), then main decides |
| Permission, upload, auth, evidence, role-guard change | + `security-auditor` (read-only) on the diff before delivery |
| Requested review | `ponytail-review` (standalone) only |
| Perf complaint | `web-performance-auditor` |

**Packet must include:** goal, allowed files + owner, exact file:symbol facts, approved decisions, security constraints (effective-role guard, CSRF, validation, escaped output, prepared queries), rule excerpts (English-only UI, dashboard standard if dashboard), already-read ledger, max 3 checks, output <= 12 lines. A vague packet is the main risk: children guess and work is redone.

**Main always owns:** diff review (read every changed file), fix sweep search (once), patch folder + README + zip, vault/NEXT/Graphify checkpoint. Child "PASS" is not accepted unless the check output is shown; unrun = NOT RUN.
**Cost note:** delegation does not itself save usage (each child pays its own context). It is used for size/independence; savings come from packet reuse and no repeated reads. Unmeasured.

<!-- CODEX-USAGE-20261107 -->
## Codex usage alignment - John, 7 Nov 2026
Codex only; supersedes duplicate Codex routing/continuity prose. Owner requested comparison to Claude Code configuration and cleanup. Compared instruction/settings structure only; no Claude config edits or private memory/history/credentials read.
- Global/project AGENTS setup history consolidated; active safety, security, planning, lint, backups, scoped delivery, UI/report rules retained. Current checkpoint + one task note; partial reads, reuse evidence, zero children for small tasks. No automatic skill or review pipeline. Checkpoint/Graphify only when meaningful state changes; no change = no rewrite/refresh.
- Model remains gpt-6.1-sol/medium; Ponytail full and installed plugins remain enabled. Ponytail startup also injects a codebase map containing .work/backup helpers; observed additional context, left unchanged because provider-specific hook environment behavior was not verified. Do not alter shared Ponytail defaults or plugin cache to fix Codex alone.
- Raw global+project instruction bytes before: 23879 (Claude comparison 6534); size reduction is not measured quota savings. App code/data/permissions/deployment unchanged. Latest application remains V2.801, owner-reported upload; live CSS hash matched previously, authenticated PHP/UI baseline unverified.
- Backup/staging/check report: monitoring_system/.work/codex_usage_20261107 and _codex_backups/codex_usage_20261107/. Static preservation and diff checks only; fresh-session context/quota not measured. Graphify query ran but reports stale/pending; genuine extraction/refresh/export remains pending, never claim fresh.
