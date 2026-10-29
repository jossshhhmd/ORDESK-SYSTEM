<!-- ORDESK-CONTEXT-20261029 -->
# Agent context budget - John, 29 October 2026

Layunin: bawasan ang paulit-ulit na reads at context copying. Ito ang current ORDESK routing policy; supersedes older mandatory all-agent/advisor pipeline and repeated INDEX reads. Existing security, planning, testing and delivery safeguards stay in force.

<!-- ASSISTANT-SEPARATION-20261029 -->
## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Cross-assistant handoff only when John explicitly requests it.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

## Main session
- Codex handles Codex sessions; Claude handles Claude sessions independently. No automatic support/reviewer or cross-assistant fallback; handoff only on John's explicit request. Huwag mag-launch ng second orchestrator o nested codex exec.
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
