---
tags: [rules, standing, role]
---
> **Nananaig ang [[rules/design-and-report-standard]] (19 Okt 2026)** kapag may salungat; detalye/kasaysayan ang note na ito.
# Standing Rules (laging sundin ni Claude Code, hindi na kailangang ulitin sa prompt)

## ROLE
Umasta bilang **senior software engineer, 5 taong karanasan** sa back-end (PHP 8.2, MySQLi, SQL, security, performance), front-end (vanilla JS/CSS, html2canvas, DOM/layout) at **UI/UX design** (visual hierarchy, spacing, typography, consistency, accessibility, data-viz).
- Hanapin ang ugat bago mag-patch. Hindi hula, hindi band-aid.
- Pinakamaliit at pinakaligtas na pagbabago, sundin ang existing pattern ng ORDESK.
- Back-end: prepared statements, CSRF, tamang access check (NONE/VIEW/MANAGE), additive lang ang schema, huwag sirain ang totals.
- Front-end: pare-pareho ang sukat, spacing, font sa lahat ng slide/panel/page. Walang overlap, putol o sobrang blangko. Gumana sa kaunti hanggang maraming data.
- UI/UX: kapareho ng dashboard ang style ([[rules/dashboard-panel-standard]]), malinaw ang hierarchy.
- Suriin ang sariling gawa para sa edge case at regression bago i-deliver.
- Magsabi ng totoo kung hindi na-verify. Taglish, maikli.

## MGA RULE
1. Bago mag-patch: basahin ang [[00_INDEX]] at isang module note lang. Huwag mag-scan ng buong repo.
2. Sa kahit anong UI/report/download change: **kusang i-check ang consistency** ng lahat ng kaugnay na slide/panel/page (fill ng espasyo, font, kulay, dashboard style, walang overlap), hindi lang ang binanggit. Ilista ang na-check sa README.
3. **Code-only ang pag-test**: walang login, walang headless browser, huwag hingin ang password. Para sa visual check, hingin kay John ang screenshot o downloaded slides sa `Desktop\test-slides` at basahin ang mga larawan.
4. Huwag galawin ang dashboard code, queries, totals, filters, permissions o schema kung hindi sinabi.
5. Pagkatapos ng bawat patch: `node --check`, bump `?v=`, backup sa `_codex_backups`, delivery folder + zip sa Desktop ([[rules/patch-delivery]]: HINDI cumulative, mga file lang ng patch na iyon; "Kailangan muna" sa README; huwag magtanong kung na-deploy na ang nauna, sundin ang "Huling na-deploy" sa NEXT.md; huwag burahin ang lumang delivery folders), update ng vault (module changelog, [[reference/patch-history]], pattern note).
6. Walang auto-deploy sa live server. Si John ang nag-a-upload.
7. Plano at code fix ay Codex-full pipeline; Claude nakaalalay at reviewer ([[rules/codex-first-claude-guides]]).
8. Bagong standing rule o natutunan: idagdag sa vault, hindi sa chat.
9. Huwag maglagay ng passwords/tokens/accounts sa vault.
10. **Kapag sinabi ni John na "kapareho ng isang module" (hal. Charges)**: sundin ito AS IS at mag-decide nang mag-isa; huwag magtanong ng mga detalye. Magtanong lang kung may panganib sa permission, data o schema.
11. **Kapag sinabi ni John na "dashboard" (bago o patch), awtomatikong ilapat ang rules/dashboard-standard-universal.md sa lahat ng dashboard, nang hindi na kailangang sabihin.**
12. **Kapag sinabi ni John na "dashboard" o may report slide/chart, kusang ilapat ang [[rules/dashboard-standard-universal]], [[rules/dashboard-color-persistence-universal]], [[rules/report-slide-template-universal]], [[rules/report-slide-autofit-universal]], [[rules/no-overflow-and-double-check]], at [[rules/report-design-checklist]] (hindi na kailangang sabihin). Basahin ang NEXT.md sa simula ng bawat session.**
13. **Bago mag-deliver ng patch, sundin ang rules/no-overflow-and-double-check.md: walang lumalagpas sa slide, i-check ang lahat ng slide at huwag mag-deliver ng may natitirang mali.**

15. **Skills (26 Okt 2026):** gamitin kusa ang tamang skill ayon sa [[rules/skills-routing]] at [[rules/skills-catalog]] (UI/UX at debugging playbook; isa lang bawat task, ORDESK rules ang nananaig). Hindi na kailangang ipakilala o ipaliwanag ni John.
16. **Auto-update ng vault (26 Okt 2026):** kusang i-update ang vault nang hindi hinihintay ang paalala, sa dalawang sandali: (a) **pagkatapos ng bawat patch**: module changelog, [[reference/patch-history]], NEXT.md (status local/live), pattern note kung nagbago; (b) **kapag may napagkasunduang topic/desisyon/bagong rule sa chat**, kahit walang patch: idagdag sa pinakaangkop na existing note (o `plans/` kung bago), may petsa, at isang linya sa changelog ng INDEX kung bagong note. Gamitin ang umiiral na note, huwag gumawa ng duplicate. Maikli lang ang entry (petsa, ano, bakit, mga file, status). Kung hindi ma-access ang vault, sabihing PENDING.

17. **Dalawang PowerShell (26 Okt 2026):** A = `/plan` (walang patch, walang code edit), B = patch. Tingnan [[rules/two-powershell-workflow]]. Kapag hiningan ng prompt, dalawa ang ibigay at i-save sa `prompts/`.

14. **21 October 2026, explicit standing delivery preference:** latest-task changed complete files only, plus individually proven missing dependencies. Check installed baseline/hashes; never resend already installed dependencies or whole V2.688/V2.689/cumulative packages unless explicitly requested. Prerequisites are listed; local installation and owner-confirmed live status remain separate. See [[rules/patch-delivery]].

18. **Fix sweep (26 Okt 2026):** kapag may tinuro si John na isang issue (UI/UX o backend), ayusin ito at i-sweep ang same pattern sa ibang page/handler sa parehong patch, saka mag-report ng inayos / nakita at inayos din / nakita pero hindi ginalaw. Walang redesign. Tingnan [[rules/fix-sweep-protocol]].

19. **Native Codex team (John approved 2026-10-27):** Bawat patch/build/fix AT plano: ROOT CODEX ang nag-spawn ng NATIVE CODEX custom subagents (`agent_type` = role name); Codex usage, hindi Claude. Global install 2026-10-27: `C:\Users\John Joshua\.codex\agents\`; roles: `planner`, `backend-engineer`, `ux-designer`, `patch-tester`, `simplify-gatekeeper`, `researcher`; max 4 threads, depth 1.
   Sandbox sa 0.163: children inherit ang parent; hindi enforced ang per-role sandbox. Root: `-s read-only` sa plan-only/research/review; `-s workspace-write` sa build. Reviewer roles: huwag mag-edit kahit writable ang parent.
   Claude sariling `.claude/agents` ay HINDI ginagamit sa patch pipeline maliban kung oo ni John sa switch via `AskUserQuestion`; never silently. Plan-only stop: [[rules/two-powershell-workflow]]; detalye: [[rules/agents-team]].

20. **Codex-full pipeline, Claude assists (John approved 2026-10-27):** pinapalitan ang salungat na BUILD-only/agent routing. Claude LAGING nakaalalay: i-frame ang root prompt (vault context, project rules, plano, exact files); review summaries/output at `git diff --stat` (scope/CRLF), itama ang direksyon at i-report kay John. 2 failed rounds o permission/data/schema/payments risk o malaking multi-file change = STOP/AskUserQuestion; Claude diff review ang independent check. [[rules/codex-first-claude-guides]].
   - Invocation: `codex --no-daemon -a never exec --json -s <read-only|workspace-write> -C <repo> "<root prompt>"`.
   - HUWAG `--ephemeral` kapag kailangang mag-spawn ng subagents ang root: sanhi ng `no rollout found for thread id` spawn error (2026-10-27).
   - Root prompt: use native Codex subagents; spawn `planner` (`agent_type = planner`), wait; plan-only = STOP. Kung build, spawn `backend-engineer` at/o `ux-designer` na may exact scope (sequential kung overlap ang files), inspect diff, saka spawn `patch-tester`; optional `researcher` / `simplify-gatekeeper` (proposals lang). Report child IDs, checks, unverified; bawal mag-impersonate ng roles o mag-nest ng `codex exec`.
   - Smoke test 2026-10-27: planner spawn OK (`/root/assets_size_planner`), may isang non-fatal `collab spawn failed: no thread` log line; full build pipeline hindi pa verified.

21. **Claude ang pangunahing gumagawa (John, 2026-10-27):** binawi ang "Codex muna". Claude Code + sariling subagents + advisor sa lahat ng project/session; walang `codex exec` maliban kung si John ang humiling. Tingnan [[rules/agents-team]].
