# CLAUDE.md (ORDESK / monitoring_system)

## Token budget (mandatory)
- Basahin lang ang `C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md` at ang huling ~3 entries ng `C:\Users\John Joshua\Desktop\ORDESK-Vault\reference\patch-history.md` isang beses kada session. Huwag basahin nang buo ang malalaking log o progress file; Grep ang kailangan o basahin ang huling entries.
- Huwag magbasa ng buong code file. Grep muna, tapos Read na may offset/limit.
- Huwag i-re-read ang file na nabasa na sa session na ito.
- Ang maliliit na fix, UI tweak at docs ay gagawin ng main session, hindi ng subagent.
- Subagent lang para sa: migration/schema, permissions, payments/payroll rules, data deletion, o multi-file na trabaho. Max 2 sabay, depth 1, at bigyan ng task packet (exact file paths + line ranges + ang mga linyang kailangan) para hindi na sila mag-explore ulit.
- Walang automatic multi-skill o multi-agent pipeline. Mag-invoke lang ng skill kapag talagang bagay sa task.
- Isang review lang sa dulo, at kapag hiningi lang.

## Workflow
- Implementation: ponytail. Bugs: debugging-and-error-recovery. UI: frontend-ui-engineering.
- Plan muna bago mag-edit kapag ang task ay malaki o may risk. Direkta na kapag maliit.
- Huwag mag-commit, push, deploy, mag-delete, magbago ng schema/permission/payment nang walang pahintulot ko.
- Huwag i-weaken ang tests/checks para pumasa ang change.

## Agent flow (John, 2026-11-12) — exception sa "walang automatic pipeline"
Kapag tinawag ni John ang `ordesk-spec` (o "spec <topic>"), main ang nag-o-orchestrate; subagents ay hindi makapag-spawn ng iba.
1. `ordesk-spec` -> ipakita ang SPEC + Open questions -> STOP, hintayin ang "approve".
2. Pagka-approve, tuloy-tuloy na walang bagong tawag ni John: `ordesk-plan` -> `ordesk-build` (backend) at/o `ordesk-ui` (UI) -> `ordesk-test` -> `ordesk-security` -> `ordesk-constraints` -> `ordesk-simplify`.
   Security FAIL na may HIGH/MED -> balik sa build/ui para ayusin -> test + security ulit (isang beses lang). Kung FAIL pa rin, stop at i-report kay John. LOW = ilista sa report, tuloy ang chain.
3. Bawat step: main ang gagawa ng task packet mula sa return ng nakaraang step (<=400 words). Isang agent lang bawat step (build+ui pwedeng sabay, max 2).
4. Hihinto lang kapag: may failure pagkatapos ng isang rerun, may Open question na kailangan si John, o may schema/permission/payment/delete na kailangan ng approval.
5. Sa dulo: isang `php -l` batch, update NEXT.md, maikling report. Walang commit/deploy.
Maliit na task (1-2 file) = main lang, kahit tinawag ang spec; sabihin kay John na nilaktawan ang pipeline.

## Checks bago ibalik ang trabaho
- Run: `php -l <bawat PHP file na binago>`

## Continuity
- Pagkatapos ng patch o desisyon na nagbabago ng status, mag-update ng isang maliit na checkpoint note (NEXT.md): petsa, ano ang ginawa, exact files, checks na tinakbo, local vs live status, next step. Walang pagbabago = walang sulat.
- Huwag mag-assume ng approval o deployment, at huwag mag-save ng secrets.

## Style
- Chat sa Taglish; UI text sa English lang.
- Maikli ang final report: Fixed (file:line) / Found but left alone (bakit) / Not verified.

## Verification budget (John, 2026-11-09; same pace as HRIS)
- Walang tuloy-tuloy na verify loop. Isang batch lang sa dulo: `php -l` sa lahat ng binagong PHP file sa ISANG command, at ISANG check script run (kung may task check.php). Kapag pumasa, tapos na.
- Walang screenshot o browser/headless render maliban kung hinihingi ko. Kung kailangan, isang pass lang (max 3 scenario), tapos burahin ang screenshot.
- Pagsamahin ang magkakaugnay na shell command sa isang call; huwag mag-Bash ng isang file bawat call.
- Kapag may failure: ayusin, tapos isang rerun lang. Huwag mag-loop ng 3+ rerun; i-report kung ano ang natitira.
- Isang topic kada session: spec -> /clear -> plan+build -> /clear -> constraints+simplify. Auto-compact ay naka-cap sa 150k (global settings).

## Impact heads-up (John, 2026-11-12)
Bawat spec/plan/patch: bago mag-edit, Grep ang lahat ng gumagamit ng babaguhin (callers, CSS/JS, layout, role menus, tabs, DB column) at ilista sa simula + sa report ang `Heads up: area -> bakit pwedeng masira -> checked/fixed/not checked`. Hal. sidebar fix = check din collapsed/mobile, banner/margins, role-hidden items + tabs, lahat ng page na pareho ang layout. Maliit na sira = ayusin sa parehong patch; risky = itanong. Mag-suggest din ng bug-preventing improvements (suggestion lang). Vault: rules/impact-heads-up.md.
UI patch/spec: bago mag-edit, ipakita ang ASCII preview ng magiging itsura (desktop + mobile kung nagbago layout) + 1-3 "Better idea" na mas advance sa hiningi ni John (may recommended). Default = idea ni John kapag walang pinili; walang screenshot maliban kung hiningi.
Usage = #1 priority (John, 2026-11-12): heads-up = targeted Grep lang (max ~5 items, walang full-file read); preview = max ~15 lines ASCII; better idea = max 3, isang linya bawat isa kung kaya. Maliit na fix = walang preview/idea maliban kung UI layout ang nagbago.
Small details (John, 2026-11-12): hindi lang ang literal na sinabi ni John. Habang nasa area/file na ginagalaw, ayusin na rin sa parehong patch ang maliliit na kita (typo, non-English text, misaligned/overflow, missing empty/loading/error state, maling label, missing validation/escape). Sa area lang na binabasa na (walang extra na search); ilista sa report bilang "Also fixed". Risky (permission/data/schema/payment/workflow) = itanong pa rin.
