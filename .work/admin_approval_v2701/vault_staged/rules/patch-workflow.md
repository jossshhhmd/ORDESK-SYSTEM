---
tags: [workflow]
---
> **Nananaig ang [[rules/design-and-report-standard]] (19 Okt 2026)** kapag may salungat; detalye/kasaysayan ang note na ito.
# Patch workflow (mura sa tokens)
1. Basahin INDEX + 1 relevant note. 2. `grep -n` sa repo para hanapin ang eksaktong function/line; `sed -n` partial read lang.
3. Gawin ang pinakamaliit na fix; huwag mag-refactor.
4. Verify: `php -l <file>` sa bawat binagong PHP, `node --check <file>` sa bawat JS. Subukan sa browser (Preview & Download, filters, mobile).
5. Taasan ang `?v=` sa page na naglo-load ng binagong asset.
6. Mag-backup ng original sa `_codex_backups/<pangalan>_<petsa>/` bago palitan (ito ang ginagawa na ng project).
7. Sumulat ng `PATCH_V2_xxx_README.md` (template: [[templates/patch-readme-template]]).
8. Gumawa ng delivery folder sa Desktop para sa live server: [[rules/patch-delivery]].
9. I-update ang module note (changelog) + docs kung nagbago ang behavior.
Huwag mag-deploy o magbago ng live data maliban kung hiniling.

## Permanent owner workflow - 23 October 2026
After EVERY authorized ORDESK patch (bug/feature/security/UI/backend/schema/local/hosting hotfix preparation), automatically perform PATCH -> TEST -> UPDATE OBSIDIAN -> REPORT. Do not wait for another reminder. Start next session from the latest relevant checkpoint; read only scoped recent notes.
Reuse existing project/module/checkpoint notes; add one concise patch entry when useful, avoid duplicates. Record date/module/description/root cause/modified files/actual changes; syntax/functional/regression/security results and unperformed tests; exact deliverable, local/live status, required application and rollback; last completed work, remaining issues, next action and exact continuation files.
Local validation does not mean live deployment. If vault access fails, mark documentation PENDING and report it honestly; never claim a successful update. Preserve this workflow for future authorized patches. Explicit task delivery requirements (including unified-diff-only hotfixes) govern that task; do not resend whole files when the owner requires hunks only.
