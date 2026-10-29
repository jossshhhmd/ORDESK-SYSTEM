from pathlib import Path
import json, shutil, sys, hashlib

ROOT = Path(r'C:\xampp\htdocs\monitoring_system')
VAULT = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
HOME = Path(r'C:\Users\John Joshua')
WORK = ROOT / '.work/context_routing_20261029'
BACKUP = ROOT / '_codex_backups/context_routing_20261029'
TAG = 'ORDESK-CONTEXT-20261029'
LINK = 'rules/agent-context-budget.md'
changes = []

def read(path):
    return path.read_bytes().decode('utf-8-sig').replace('\r\n', '\n')

def change(path, transform):
    old = read(path)
    if TAG in old:
        return
    new = transform(old)
    if old == new:
        raise RuntimeError(f'No change: {path}')
    changes.append((path, new))

def after_title(old, block):
    lines = old.splitlines(True)
    for i, line in enumerate(lines):
        if line.startswith('# '):
            return ''.join(lines[:i+1]) + '\n' + block + '\n' + ''.join(lines[i+1:])
    raise RuntimeError('Missing title')

policy = '''<!-- ORDESK-CONTEXT-20261029 -->
# Agent context budget - John, 29 October 2026

Layunin: bawasan ang paulit-ulit na reads at context copying. Ito ang current ORDESK routing policy; supersedes older mandatory all-agent/advisor pipeline and repeated INDEX reads. Existing security, planning, testing and delivery safeguards stay in force.

## Main session
- Codex ang pangunahing gumagawa sa current Codex session; Claude support/fallback ayon sa authorized handoff. Huwag mag-launch ng second orchestrator o nested codex exec.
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
'''

changes.append((VAULT / LINK, policy))
pointer = '''<!-- ORDESK-CONTEXT-20261029 -->
## Context routing - John, 29 October 2026
Current policy: [[rules/agent-context-budget]]. Main agent routes once; children use a compact task packet, not repeated INDEX/NEXT/catalog reads. Small tasks: main agent; no mandatory all-agent/advisor relay. Code planning/security/checks remain required. This policy supersedes older conflicting agent/skill routing below.
'''
project_pointer = '''<!-- ORDESK-CONTEXT-20261029 -->
## Context routing - John, 29 October 2026
Follow `C:\\Users\\John Joshua\\Desktop\\ORDESK-Vault\\rules\\agent-context-budget.md` for agent/skill routing. Main session reads the routing/checkpoint once and keeps a read/check ledger; children receive relevant rule excerpts, exact scope, ownership and existing evidence. No repeated INDEX/NEXT/catalog loading. Small tasks default to main-agent plan/build/check; no mandatory all-agent/advisor pipeline. Delegate only useful bounded work; default max 2 active children, depth 1. Codex: `fork_turns="none"` when supported; no full chat copying. No browser/deploy/commit/unapproved data/schema/permission/payment change. Overrides conflicting older agent routing, not security or verification requirements.
'''
for name in ('AGENTS.md', 'CLAUDE.md'):
    change(ROOT / name, lambda old: after_title(old, project_pointer))

child = '''<!-- ORDESK-CONTEXT-20261029 -->
## Compact task contract (takes priority over older read-routing below)
For ORDESK, use the parent's bounded packet: goal, exact files/ownership, applicable rule excerpts, findings, read/check ledger and expected result. Do not reread INDEX/NEXT/memory/catalog or reload a skill already covered by the packet. Read the assigned current source before edits; use targeted search only for a missing concrete dependency. Ask parent if required scope/rules are missing. No child agents, nested orchestrator, full-context copy or duplicate sweep/checks. Return <=12 lines with file references, evidence, risks and unverified items. Preserve others' work. Full policy is in ORDESK-Vault/rules/agent-context-budget.md; parent supplies relevant excerpts, not a mandatory extra read.
'''
for name in ('planner', 'researcher', 'backend-engineer', 'ux-designer', 'patch-tester', 'simplify-gatekeeper'):
    path = ROOT / f'.claude/agents/{name}.md'
    def role_change(old):
        end = old.index('\n---\n', 4) + 5
        return old[:end] + '\n' + child + '\n' + old[end:]
    change(path, role_change)
    path = HOME / f'.codex/agents/{name}.toml'
    def toml_change(old):
        anchor = "developer_instructions = '''\n"
        if anchor not in old:
            raise RuntimeError('Missing developer instructions')
        return old.replace(anchor, anchor + child + '\n', 1)
    change(path, toml_change)

for name in ('rules/agents-team.md', 'rules/skills-routing.md', 'rules/standing-rules.md'):
    change(VAULT / name, lambda old: after_title(old, pointer))
change(VAULT / '00_INDEX.md', lambda old: after_title(old, '''<!-- ORDESK-CONTEXT-20261029 -->
Current agent/skill routing (29 October 2026): [[rules/agent-context-budget]]. Main-only routing, compact child packets, reuse read/check evidence; older mandatory all-agent and repeated-read instructions are superseded. Historical changelog below remains history.
''').replace('## Changelog ng INDEX\n', '## Changelog ng INDEX\n- 2026-10-29: John requested lower-usage agent/skill setup; [[rules/agent-context-budget]] is current. Agent profiles and project/global pointers synchronized; configuration only, no runtime patch or deployment.\n', 1))
change(VAULT / 'NEXT.md', lambda old: old.replace('---\n\n', '''---

<!-- ORDESK-CONTEXT-20261029 -->
## Current workflow checkpoint - 29 October 2026
- Goal: lower repeated context reads for agents/skills; [[rules/agent-context-budget]] is the routing authority.
- Changed: project AGENTS/CLAUDE, six Claude and six Codex role profiles, vault routing notes, scoped global pointers. No application code/SQL/deployment; existing patch/live statuses below unchanged.
- Decisions: main-agent default for small tasks, useful bounded delegation only, compact packet with rules/evidence, isolated child history when supported, reuse read/check ledger; no all-agent relay.
- Read: routing + current checkpoint, agent/skill rules, role profiles; no application/module scan. Static configuration verification is recorded in .work/context_routing_20261029/report.json after apply.
- Remaining: observe next real task and actual usage; no savings percentage or runtime behavior claimed. Next action: route the next authorized task once and reuse evidence.

''', 1))
global_block = '''
<!-- ORDESK-CONTEXT-20261029 -->
## ORDESK context routing - John, 29 October 2026 (scoped override)
For C:\\xampp\\htdocs\\monitoring_system only, follow ORDESK-Vault/rules/agent-context-budget.md and current project instructions. Main agent routes once; children use bounded task packets with rules and read/check evidence. No repeated INDEX/NEXT/catalog loading or mandatory all-agent/advisor relay. Small tasks stay with main; default max 2 active children, depth 1; Codex fork_turns="none" when supported. Do not copy full conversation; preserve source inspection/security/checks. Other projects keep their existing routing.
'''
for path in (HOME / '.codex/AGENTS.md', HOME / '.claude/CLAUDE.md'):
    change(path, lambda old: old.rstrip() + '\n' + global_block)

mode = sys.argv[1] if len(sys.argv) > 1 else '--preview'
if mode == '--preview':
    print('\n'.join(str(p) for p, _ in changes))
    sys.exit()
if mode not in ('--apply-local', '--apply-external'):
    raise RuntimeError('Unknown mode')
applied = []
for i, (path, new) in enumerate(changes):
    local = path.is_relative_to(ROOT)
    if local != (mode == '--apply-local'):
        continue
    if path.exists():
        backup = BACKUP / ('local' if local else 'external') / str(path).replace(':', '').replace('\\', '/')
        backup.parent.mkdir(parents=True, exist_ok=True)
        if not backup.exists():
            shutil.copy2(path, backup)
        raw = path.read_bytes()
        bom = raw.startswith(b'\xef\xbb\xbf')
        newline = '\r\n' if b'\r\n' in raw else '\n'
    else:
        path.parent.mkdir(parents=True, exist_ok=True)
        bom, newline = False, '\r\n'
    data = new.replace('\n', newline).encode('utf-8')
    if bom:
        data = b'\xef\xbb\xbf' + data
    path.write_bytes(data)
    applied.append(str(path))
WORK.mkdir(parents=True, exist_ok=True)
(WORK / (mode[2:] + '.json')).write_text(json.dumps(applied, indent=2), encoding='utf-8')
print(json.dumps({'mode': mode, 'files': len(applied), 'backup': str(BACKUP)}))
