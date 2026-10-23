---
tags: [index, router]
---
# ORDESK Vault - INDEX (basahin ito LANG muna)

Project: `C:\xampp\htdocs\monitoring_system` (PHP 8.2 + MySQLi, XAMPP, vanilla JS/CSS, walang framework; Git branch `develop` -> PR sa `main`).
Layunin: dito nakatira ang "alam" tungkol sa system para hindi i-scan ng Claude Code ang buong repo (1,500+ file entries, 600KB na PHP) tuwing session.

## Routing table - ano ang babasahin kada task
| Task | Basahin |
|---|---|
| **MASTER: disenyo, Download Report, patch, guard, pangalan (nananaig kapag may salungat)** | [[rules/design-and-report-standard]] |
| Kahit anong patch | [[rules/design-and-report-standard]] (C) + [[rules/core-rules]] + [[rules/patch-workflow]] |
| Download Report (Charges/Adjustment/Dorm/Audit Calendar) | [[patterns/download-report-pattern]] |
| Bagong chart panel / Graph Options | [[rules/dashboard-panel-standard]] |
| **Dashboard / report slide / chart (awtomatiko)** | [[rules/design-and-report-standard]] muna, tapos detalye: [[rules/dashboard-standard-universal]] + [[rules/dashboard-color-persistence-universal]] + [[rules/report-slide-template-universal]] + [[rules/report-slide-autofit-universal]] + [[rules/no-overflow-and-double-check]] + [[rules/report-design-checklist]] |
| Adjustment Report | [[modules/adjustment-report]] |
| Charges / Audit dashboard / Charges Monitoring | [[modules/charges-report]] |
| Audit findings/import/reconciliation | [[modules/audit-findings]] |
| Audit Calendar | [[modules/audit-calendar]] |
| Dorm | [[modules/dorm]] |
| Jobs / Quotation / BackJob | [[modules/jobs-ticketing]] + [[modules/goldsmith-accomplishments]] |
| Pouch Delivery / PMMD | [[modules/pouch-delivery]] |
| Search bars / type-to-search / reference search | [[rules/live-search-standard]]; current Stock Control plan: [[plans/2026-10-22-stock-control-pouch-reference-search]]; [[prompts/CODEX-STOCK-CONTROL-POUCH-REFERENCE-SEARCH]] |
| Stock Requests / Inventory / Barcode | [[modules/stock-requests-inventory]] |
| Barcode installation feedback after pouch receipt (V2.697 local, live pending) | [[plans/2026-10-22-barcode-installation-feedback]]; [[modules/stock-requests-inventory]] |
| Installation Feedback Admin approval / acting-as hotfix (V2.701 local; V2.700 owner-confirmed live) | [[plans/2026-10-23-admin-approval-impersonation-hotfix]]; [[rules/patch-workflow]] |
| Reimbursements | [[modules/stock-reimbursements]] |
| Admin Office Supplies | [[modules/admin-office-supplies]] |
| Billing / BSR / Booklet / Sales Payment Approval | [[modules/billing-bsr-booklet-card]] |
| HR | [[modules/hr-requests-inventory]] |
| Creatives / Marketing | [[modules/creatives-marketing]] |
| Display Assets | [[modules/display-assets]] |
| Secure Storage / uploads | [[modules/secure-storage]] |
| System Support | [[modules/system-support]] |
| Users / Admin / maintenance / deployment tools | [[modules/system-admin-users]] |
| Team Coordinator (TC), Audit Directory, My Audit Team, manpower/profile JD | [[modules/system-admin-users]] (current import rule); [[plans/V2.692-audit-directory-personal-information-import]] (latest import fix); [[plans/V2.690-audit-position-auto-jd]] (latest); [[plans/V2.689-audit-personnel-consolidation]] (previous runtime); [[plans/V2.686-team-coordinator-audit-directory]] (origin) |
| Reports (reports.php) | [[modules/reports]] |
| Home / Sidebar / Login / Profile | [[modules/home-sidebar-auth]] |
| Notifications | [[modules/notifications]] |
| Telegram | [[modules/telegram-integrations]] |
| Access, permissions, CSRF, module keys | [[modules/access-security-core]] |
| Table/column tanong | [[reference/schema-map]] (tapos `grep` sa SCHEMA.md) |
| "Anong patch ang gumawa ng X?" | [[reference/patch-history]] |
| Lumang guides / manuals | [[reference/legacy-guides]] |
| Stack at folder structure | [[PROJECT-STACK]] |
| Patch README | [[templates/patch-readme-template]] |
| **Standing rules + role ni Claude Code (basahin muna)** | [[rules/standing-rules]] |
| Paano i-deliver ang patch (folder sa Desktop para sa live server) | [[rules/patch-delivery]] |
| Mga plano ng susunod na patch | `plans/` (hal. [[plans/V2.654-download-slide-fill]]) |
| Bug na parang nakita na | [[bug-log/README]] |

## Token-saving rules para kay Claude Code
1. INDEX -> isang note -> target files. Huwag basahin nang buo ang RULES/ARCHITECTURE/DESIGN/PRD/SCHEMA.md (82-130KB bawat isa). `grep -n "V2.xxx"` o keyword, tapos `sed -n a,bp`.
2. Huwag i-list ang buong repo; gamitin ang file maps sa module notes.
3. Huwag buksan: `.git/`, `_codex_backups/`, `uploads/`, `private_storage/`, `storage/`, `deployment_exports/`, `assets/vendor/`.
4. Malalaking file (grep muna, partial read lang): `jobs_ticketing.php` 634KB, `reports.php` 361KB, `admin_supplies.php` 327KB, `pouch_delivery.php` 254KB, `adjustment_report.php` 227KB, `sidebar.php` 169KB, `assets/dashboard_report_export.js` 171KB, `charges_overview.js` 130KB, `adjustment_overview.js` 97KB.
5. Kapag "gawin mo na kapareho ng X": hanapin ang X sa `patterns/` o module note; doon nakalista ang eksaktong files/lines.
6. Pagkatapos ng patch: isang linya sa Changelog ng module note + update ng pattern kung nagbago.
7. Huwag maglagay ng passwords/tokens/accounts sa vault.
8. Workflow: **plano** sa chat/Obsidian (`plans/`), **code fix** sa Claude Code, **delivery folder** sa Desktop ([[rules/patch-delivery]]), tapos update ng vault.

## Dashboard (awtomatiko)
Kapag sinabi ni John na "dashboard" o may report slide/chart, kusang ilapat ang rules/dashboard-standard-universal.md, rules/dashboard-color-persistence-universal.md, rules/report-slide-template-universal.md, rules/report-slide-autofit-universal.md, rules/no-overflow-and-double-check.md at rules/report-design-checklist.md (hindi na kailangang sabihin). Basahin ang NEXT.md sa simula ng bawat session.

Bago mag-deliver ng patch, sundin ang rules/no-overflow-and-double-check.md: walang lumalagpas sa slide, i-check ang lahat ng slide at huwag mag-deliver ng may natitirang mali.

## Open Download Report fit issue (16 Okt 2026)
Before any report slide patch, read [[bug-log/2026-10-16-download-report-underfill]] and [[rules/report-slide-template-universal]]. CMD Codex task: [[prompts/CODEX-FIX-DOWNLOAD-REPORT-FULL-PAGE]]. Read Obsidian first; inspect outside files only for missing current detail, then save durable findings back here.

## Changelog ng INDEX
- 2026-10-19: Idinagdag ang master note [[rules/design-and-report-standard]] (disenyo = kopya ng Charges Report, Download Report rules 0-6, live-ready patch, guard sa EFFECTIVE role, "Charges Report"). Nananaig ito sa ibang rules/ note; may banner ang 11 lumang note.

## Audit Directory UI routing — 21 October 2026
For Audit Directory UI/UX, manpower KPIs, real dashboard filters, employee duration details and Directory sorting, read [[rules/audit-directory-ui-standard]] alongside the master design rule. Owner-approved specification; implementation pending.
