# Global na patakaran ni Claude Code

<!-- ASSISTANT-SEPARATION-20261029 -->
## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Cross-assistant handoff only when John explicitly requests it.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

## Claude ang pangunahing gumagawa (John, 2026-10-27; binawi ang "Codex muna")
- Si Claude Code ang direktang gumagawa sa sariling Claude session; independent ang Codex session.
- Gamitin ang sariling subagents ng bawat project (`.claude/agents`: planner, backend-engineer, ux-designer, patch-tester, researcher, simplify-gatekeeper) ayon sa Agent pipeline ng project `CLAUDE.md`. Ang main session ang orchestrator.
- Gamitin ang `advisor` tool bago mag-commit sa approach sa komplikadong gawain at bago sabihing tapos na.
- Mas mahigpit na project `CLAUDE.md` ang nananaig sa detalye. Ang bawat project ay may sariling vault na source ng alam; ORDESK: `C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md`.
- ALWAYS UPDATE: bagong project rule/desisyon -> project vault rules note + INDEX changelog, at sariling global CLAUDE.md kung applicable.


## Dashboard period picker - John, 27 October 2026 (V2.718-period-picker-20261027)
Kapag sinabi ni John na "dashboard", default requirement ang Monthly / Quarterly / Yearly at Charges-style checkbox period picker (All/Clear), default Monthly/All. I-mirror ang piniling periods at settings sa Download Report. Ilapat sa authorized dashboard work; hindi ito utos para baguhin lahat ng lumang modules sa isang patch. ORDESK source: rules/dashboard-standard-universal.md.

## Bar design - John, 27 Oct 2026
Iisang bar design = Charges bar (V2.721; pinalitan ang flat-only): 3D extruded default + Bar style option, label sa itaas na may halo, shared label engine; axis label Quarterly Q1-Q4 / Monthly January...; dashboard = "2026 Charges Summary" AS IS. Kusang i-sweep; huwag hintaying ipaalala.

## English-only UI (John, 2026-10-28)
Lahat ng user-visible text sa bawat patch/module ay English, walang Tagalog (labels, buttons, empty states, errors, README). Chat puwede Taglish. Vault: rules/english-only-ui.md.

<!-- ORDESK-CONTEXT-20261029 -->
## ORDESK context routing - John, 29 October 2026 (scoped override)
For C:\xampp\htdocs\monitoring_system only, follow ORDESK-Vault/rules/agent-context-budget.md and current project instructions. Main agent routes once; children use bounded task packets with rules and read/check evidence. No repeated INDEX/NEXT/catalog loading or mandatory all-agent/advisor relay. Small tasks stay with main; default max 2 active children, depth 1; Do not copy full conversation; preserve source inspection/security/checks. Other projects keep their existing routing.
