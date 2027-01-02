# CLAUDE.md (ORDESK / monitoring_system)
Global `~/.claude/CLAUDE.md` covers token budget, skills, agent model choice and English-only UI. Only ORDESK specifics here.

## Context
- Checkpoint: `C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md` + last ~3 entries of `...\ORDESK-Vault\reference\patch-history.md`, once per session (code tasks only). Grep big logs/INDEX/NEXT-archive.md; never read them whole.
- Keep NEXT.md ~3 KB: on every update move the older entry to NEXT-archive.md.

## Workflow
- Plan muna kapag malaki o may risk. Direkta kapag maliit.
- Huwag mag-commit, push, deploy, mag-delete, magbago ng schema/permission/payment nang walang pahintulot ko.
- Huwag i-weaken ang tests/checks para pumasa ang change.

## Agent flow (John, 2026-11-12; clear checkpoints 2026-11-13) — exception sa "walang automatic pipeline"
Team (John, 2026-11-19; main = JARVIS): Vision=spec, Homer=plan, Veronica=build (backend), Karen=ui (frontend-ui-engineering + impeccable), Dum-E=test (`dume`), Friday=bug triage/debug, Ultron=security, Edith=constraints, Jocasta=simplify. Lahat ng nag-e-edit = Ponytail (full).
Model: sonnet default (Vision/Homer din); main nagpapasa ng `model: opus` sa Vision/Homer kapag schema/permission/payment/auth/delete o bagong page/redesign. Friday diagnose = opus; Friday FIX = `model: sonnet` (malinaw na ang plano).

## Bug / screenshot flow (John, 2026-11-19) — Friday muna, walang diretsong patch
Bug report o screenshot -> `friday` DIAGNOSE (read-only: cause file:line, fix plan, heads-up, questions) -> ipakita kay John -> STOP. Pagka-"go": small (1-2 file) = main ang mag-aayos; multi-file = `friday` na may `FIX APPROVED` packet. Exception ito sa "small = main lang".

Kapag tinawag ni John ang `vision` (o "spec <topic>"), main ang nag-o-orchestrate; subagents ay hindi makapag-spawn ng iba.
1. `vision` -> ipakita ang SPEC + Open questions -> STOP, hintayin ang explicit na "approve" ("okay na" sa open questions ay HINDI approval).
2. Pagka-approve, tuloy-tuloy sa loob ng bawat session (3 session, may `/clear` sa pagitan para hindi humaba ang context):
   - Session A: spec -> approve -> `homer` (PLAN-*.md) -> STOP. Sabihin kay John: "/clear, tapos `build <topic>`".
   - Session B: basahin lang SPEC + PLAN file -> `veronica` (backend) at/o `karen` (UI) -> `dume` -> STOP. Sabihin: "/clear, tapos `finish <topic>`".
   - Session C: `ultron` -> `edith` -> `jocasta` (+ step 5).
   Continuity = SPEC/PLAN files + `tasks/<topic>/` + NEXT.md, hindi chat history.
   Security FAIL na may HIGH/MED -> balik sa build/ui para ayusin -> test + security ulit (isang beses lang). Kung FAIL pa rin, stop at i-report kay John. LOW = ilista sa report, tuloy ang chain.
3. Bawat step: main ang gagawa ng task packet mula sa return ng nakaraang step. Isang agent lang bawat step (build+ui pwedeng sabay, max 2).
4. Hihinto lang kapag: may failure pagkatapos ng isang rerun, may Open question na kailangan si John, o may schema/permission/payment/delete na kailangan ng approval.
5. Sa dulo: isang `php -l` batch, update NEXT.md, maikling report. Walang commit/deploy.
Maliit na task (1-2 file) = main lang, kahit tinawag ang spec; sabihin kay John na nilaktawan ang pipeline. Agent model = global rule.

## Checks (ISANG batch lang, John 2026-11-09)
- `php -l` sa lahat ng binagong PHP file sa ISANG command + ISANG check script run (kung may task check.php). Pumasa = tapos.
- Failure: ayusin, isang rerun lang; i-report ang natitira. Walang verify loop.
- Walang screenshot o browser/headless render maliban kung hinihingi ko (max 3 scenario, burahin pagkatapos).
- Pagsamahin ang magkakaugnay na shell command sa isang call.
- Isang topic kada session: spec+plan -> /clear -> build+test -> /clear -> security+constraints+simplify.

## Mockup = build AS IS (John, 2026-12-18)
Approved mockup = exactly what John sees in the build (nav, header, tables, popups, labels). Compare render vs mockup before reporting; no substitutes. Lists: 20 rows/page + Next. Never self-decide changes: suggest only, build after approval; agent packets say AS IS, gaps = questions. Vault: rules/mockup-is-build-as-is.md.

## UI patch gate (John, 2026-11-27: "wala na tayong slop UI/UX")
- Bago mag-CSS: basahin vault `rules/ui-global-overrides.md` (ordesk-ui.css `!important` na rules sa GET-form buttons, th/td, input/label, `.ap-page .card`) at i-prefix ang page class.
- Walang slide/horizontal-scroll tabs, drawers o scrollbar sa loob ng card; tabs = wrap. Status card click ay hindi "filter". Label = totoong pangalan, hindi account code.
- Bago mag-report/ZIP ng UI patch: i-render ang totoong page (desktop + mobile, max 2 shots) gamit ang vault `tools/ui-render/`, TITIGNAN, ayusin, saka ZIP; burahin ang shots + scratch DB. Exception ito sa "walang screenshot maliban kung hinihingi ko" (approved ni John 2026-11-27). Backend/maliit na non-UI fix = walang render.

## Impact heads-up (John, 2026-11-12)
Bawat spec/plan/patch: bago mag-edit, Grep ang gumagamit ng babaguhin (callers, CSS/JS, layout, role menus, tabs, DB column) at ilista sa simula + report: `Heads up: area -> bakit pwedeng masira -> checked/fixed/not checked` (max ~5, targeted Grep lang). Hal. sidebar fix = check din collapsed/mobile, banner/margins, role-hidden items + tabs, lahat ng page na pareho ang layout. Maliit na sira = ayusin sa parehong patch; risky = itanong. Mag-suggest ng bug-preventing improvements (suggestion lang). Vault: rules/impact-heads-up.md.
UI patch/spec: ASCII preview (max ~15 lines, desktop + mobile kung nagbago layout) + max 3 one-line "Better idea" (may recommended). Default = idea ni John. Maliit na fix = walang preview/idea maliban kung nagbago ang layout.
Small details: habang nasa area/file na, ayusin na rin ang maliliit na kita (typo, non-English text, overflow, missing empty/loading/error state, maling label, missing validation/escape). Walang extra na search; ilista bilang "Also fixed". Risky (permission/data/schema/payment/workflow) = itanong.

## Engineering laws (John, 2026-12-26)
Bawat spec/patch/review (main din): trade-offs, failure handling, idempotency, concurrency, observability, backward compatibility, tech debt, graceful degradation. Vault: rules/engineering-laws.md.

## Style
- Chat sa Taglish. Final report: Fixed (file:line) / Also fixed / Found but left alone (bakit) / Not verified.

## Save everything (John, 2026-11-20)
Bawat usapan/ayos (kahit walang patch): desisyon, mockup choice, trigger phrase, open question -> Obsidian vault (NEXT.md/patch-history/rules) bago ang final reply. Vault lang = main brain; Graphify refresh hindi kailangan (John, 2026-11-20). Huwag iasa sa chat; ina-/clear ni John.
