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
