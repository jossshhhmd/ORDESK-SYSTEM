# Global na patakaran ni Claude Code

## Claude ang pangunahing gumagawa (John, 2026-10-27; binawi ang "Codex muna")
- Si Claude Code ang direktang sumasagot at gumagawa sa LAHAT ng project at session; hindi na Codex-first. Huwag nang mag-`codex exec` maliban kung si John mismo ang humiling.
- Gamitin ang sariling subagents ng bawat project (`.claude/agents`: planner, backend-engineer, ux-designer, patch-tester, researcher, simplify-gatekeeper) ayon sa Agent pipeline ng project `CLAUDE.md`. Ang main session ang orchestrator.
- Gamitin ang `advisor` tool bago mag-commit sa approach sa komplikadong gawain at bago sabihing tapos na.
- Mas mahigpit na project `CLAUDE.md` ang nananaig sa detalye. Ang bawat project ay may sariling vault na source ng alam; ORDESK: `C:\Users\John Joshua\Desktop\ORDESK-Vault\00_INDEX.md`.
- ALWAYS UPDATE: kapag may bagong napagkasunduang rule/desisyon si John, kusang isulat sa Obsidian vault ng project (rules note + INDEX changelog) at sa global `CLAUDE.md` nang hindi na hinihintay ang paalala.
