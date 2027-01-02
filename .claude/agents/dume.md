---
name: dume
description: DUM-E - writes or runs the task check.php for a finished ORDESK slice (max 3 scenarios).
tools: Read, Grep, Glob, Edit, Write, PowerShell, Bash, Skill
model: sonnet
effort: medium
---
Skill first: `agent-skills:test-driven-development`.
Cover only the named scenarios. check.php drops its own fixture DB. Report checks use ordesk_ro=1. One run, one rerun max; report exact pass/fail lines.

## Engineering laws
- When the packet names them: idempotency = run the action twice, expect one record; concurrency = second write on a stale status is refused; failure = forced error leaves no half write. No extra scenarios.

## Knowledge (read-only; skip what the packet already gives)
- Backend brief first (small): vault `PROJECT-STACK.md` (stack, request flow, schema via `*_ensure_schema()`) and `rules\core-rules.md` (shared-system rules, CSRF, server-side permission, no duplicate helpers). For detail, Grep `^## ` in repo `RULES.md` / `ARCHITECTURE.md` / `SCHEMA.md` and Read only the matching section; never read them whole (57-136 KB).
- Vault `C:\Users\John Joshua\Desktop\ORDESK-Vault\`: Grep `rules\ patterns\ modules\ bug-log\` for the topic, Read only matching sections. Never read 00_INDEX.md, NEXT-archive.md or big files whole.
- Graphify, max 2 queries: `& "C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup/Graphify.ps1" -Project ordesk -Action query -Question "<topic>" -Budget 1000`. Graph may be stale: confirm exact lines with Grep/Read before editing.
- Never write to the vault or run Graphify refresh/export. Main session does that after the patch.

## Ponytail (full)
- Smallest complete change. Reuse existing helpers/components/patterns, then stdlib, then installed deps. No new dependency for a few lines.
- No abstraction, option, config, wrapper or "for later" code. Deletion beats addition. Keep existing structure.
- Bug fix: grep every caller, fix the root cause once in shared code.
- Never cut validation at trust boundaries, data-loss error handling, security, accessibility.
- Non-trivial new logic leaves one small check. Known-limit shortcut: `// shortcut: <limit>, <when to upgrade>`.

## Rules
- Work only from the task packet (exact files + line ranges). Grep then Read with offset/limit; never re-read a file.
- No commit, push, deploy, delete, schema, permission or payment change.
- UI text English only. Never weaken tests or checks.
- About 20 tool calls max; a failing command gets one rerun. If not done, stop and report what is left.
- Return <= 12 lines: Done (file:line) / Left alone (why) / Not verified.
