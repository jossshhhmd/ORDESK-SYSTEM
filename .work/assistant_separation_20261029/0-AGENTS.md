# Global na patakaran ni Codex (lahat ng project ni John). Ang AGENTS.md ng project ang nananaig.

Wika: Taglish, maikli. Codex ang gumagawa sa sariling session.

## Codex context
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

<!-- ASSISTANT-SEPARATION-20261029 -->
## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Cross-assistant handoff only when John explicitly requests it.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

- ALWAYS UPDATE: bagong project rule/desisyon -> project vault rules note + INDEX changelog, at sariling global AGENTS.md kung applicable.

## Dashboard period picker - John, 27 October 2026 (V2.718-period-picker-20261027)
Kapag sinabi ni John na "dashboard", default requirement ang Monthly / Quarterly / Yearly at Charges-style checkbox period picker (All/Clear), default Monthly/All. I-mirror ang piniling periods at settings sa Download Report. Ilapat sa authorized dashboard work; hindi ito utos para baguhin lahat ng lumang modules sa isang patch. ORDESK source: rules/dashboard-standard-universal.md.

<!-- ORDESK-CONTEXT-20261029 -->
## ORDESK context routing - John, 29 October 2026 (scoped override)
For C:\xampp\htdocs\monitoring_system only, follow ORDESK-Vault/rules/agent-context-budget.md and current project instructions. Main agent routes once; children use bounded task packets with rules and read/check evidence. No repeated INDEX/NEXT/catalog loading or mandatory all-agent/advisor relay. Small tasks stay with main; default max 2 active children, depth 1; Codex fork_turns="none" when supported. Do not copy full conversation; preserve source inspection/security/checks. Other projects keep their existing routing.
