---
tags: [index, router]
---
# ORDESK Vault - INDEX (basahin ito LANG muna)

**7 Nov 2026, Codex configuration only:** Usage cleanup authorized; compact global/project rules, selective reads, no automatic pipeline; model/Ponytail/plugins retained. [[rules/agent-context-budget#Codex usage alignment - John, 7 Nov 2026]]. App remains V2.801; see newer dated entries in [[NEXT]]. Fresh-session/quota and Graphify refresh unverified/pending.

**7 Nov 2026, Codex:** Branch Overview UI polish spec approved; technical plan for review at tasks/calendar-branch-overview-ui-polish/plan.md and [[plans/audit-calendar-branch-overview-ui-polish-plan]]. Latest app V2.795 unchanged; no runtime patch/tests/package. Plan -> Tasks -> GO PATCH pending; Graphify blocked/pending.
Older checkpoints, changelogs and dated entries: [[reference/INDEX-archive]] (grep only, never read whole). Current status: [[NEXT]].

## Separate assistants - John, 29 October 2026
- Codex and Claude are independent assistants. Codex uses global/project AGENTS.md and its own memory, agents and skills; Claude uses global/project CLAUDE.md and its own memory, agents and skills. Neither loads the other's private configuration or memory by default.
- Share only relevant project facts, approved requirements and patch/live status through the vault. Older same-brain, cross-memory, mandatory support/reviewer and automatic cross-assistant fallback instructions are superseded. Shared project documentation and reading are automatic; launching another provider still requires John's explicit request.
- Each assistant handles its own session. For ORDESK, small tasks stay with the main assistant under rules/agent-context-budget.md. Security, source inspection, planning, checks and delivery requirements remain in force.

Current agent/skill routing (29 October 2026): [[rules/agent-context-budget]]. Main-only routing, compact child packets, reuse read/check evidence; older mandatory all-agent and repeated-read instructions are superseded. Historical changelog below remains history.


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
| Pouch Branch Receive blocked / receipt review / barcode feedback flow (V2.708) | [[plans/V2.708-pouch-branch-receive-fix]] |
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
| Independent Codex / Claude sessions; shared project facts only | [[rules/agent-context-budget]] |
| **Standing rules + role ni Claude Code (basahin muna)** | [[rules/standing-rules]] |
| Paano i-deliver ang patch (folder sa Desktop para sa live server) | [[rules/patch-delivery]] |
| Dev skill selection, only when needed | [[rules/skills-routing]]; project checklists in [[rules/skills-catalog]] only for a specific gap |
| Anong agent ang gagamitin (researcher, ux-designer, backend-engineer, patch-tester) at daloy | [[rules/agents-team]] |
| Mga plano ng susunod na patch | `plans/` (hal. [[plans/V2.654-download-slide-fill]]) |
| Audit Directory dashboard Headcount / Movement, status ledger, Backfill Dates (V2.707) | [[plans/V2.707-audit-directory-dashboard-history]] |
| Catch-up ng Codex patches 20-23 Okt (V2.687 TABLE TOTAL-V2.706) | [[plans/2026-10-23-catch-up]] |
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


## 7 Nov 2026 - Codex: new screenshot row-alignment spec (pending review)
See [[plans/audit-calendar-branch-overview-row-alignment-spec]]. Canonical draft: SPEC-calendar-branch-overview-row-alignment.md. Latest application remains V2.798 recorded local; no runtime change. Spec -> Plan -> Tasks -> GO PATCH pending for this follow-up. Graphify execution-policy blocked; extraction/refresh/export pending.

## 7 Nov 2026 - Codex: row-alignment spec approved; plan review pending
John approved the new screenshot spec. Technical plan: tasks/calendar-branch-overview-row-alignment/plan.md; [[plans/audit-calendar-branch-overview-row-alignment-spec]]. Tasks/GO PATCH pending. Latest actual application remains recorded V2.798 local, hosting unverified. No runtime change or checks/package. Graphify extraction/refresh/export pending after execution-policy block.

## 7 Nov 2026 - Codex: row-alignment plan approved; Claude Code handoff
John approved spec and plan and selected Claude Code for patching. tasks/calendar-branch-overview-row-alignment/todo.md prepared for review there; task approval/GO PATCH to be recorded there. [[plans/audit-calendar-branch-overview-row-alignment-spec]]. V2.798 recorded local remains latest runtime; Codex documentation only, no launch/runtime/tests/package/deploy. Graphify registration/extraction/refresh/export pending (execution-policy block).

## 7 Nov 2026 - Codex: latest request, alignment + collapsible filters SPEC DRAFT
John supplied two screenshots; draft [[plans/audit-calendar-branch-overview-layout-filters-spec]] / SPEC-calendar-branch-overview-layout-filters.md. Proposed Code/History alignment and filters folded by default with scope visible. Spec approval pending; Plan/Tasks/implementation not started. Source additionally contains V2.800 CSS-cachebust marker and versioned CSS link, beyond recorded V2.799; author/package/checks/live status unknown. Latest recorded runtime package stays V2.799; no runtime edits/checks/package here. Graphify query blocked by script execution policy; registration/extraction/refresh/export pending. Next: John reviews spec and assumptions.
## 7 Nov 2026 - Codex: scope clarified, entire Branch Overview UI/UX
John clarified almost all visible Branch Overview elements should be improved. Revised draft SPEC-calendar-branch-overview-layout-filters.md now covers heading/folded filters, coverage, four KPIs, list header/rows/status chips, expanded History and pagination, desktop/mobile and accessible states. Shared shell/global toolbar excluded by proposed boundary; data/actions unchanged. Revised spec approval pending, then Plan -> Tasks -> implementation; no runtime edits/tests/package/deploy. Runtime evidence unchanged: V2.799 recorded package; V2.800 cachebust source marker/link present with authorship/checks/live unknown. Graphify registration/extraction/refresh/export remains pending after execution-policy block. Next: John reviews revised whole-page spec.
## 7 Nov 2026 - Codex: whole-page spec APPROVED, technical PLAN for review
John approved SPEC-calendar-branch-overview-layout-filters.md and requested the technical plan. Saved tasks/calendar-branch-overview-layout-filters/plan.md. Full Branch Overview presentation: folded native filters, compact heading/scope, coverage/four KPIs, shared row geometry/status chips, History/pagination and responsive/focus states. Frontend only; no backend/helper/global-shell changes. Plan includes optional validated build.cjs --css-copy so active versioned stylesheet matches canonical build, and assertions for that contract. Exact future patch/version/dependency selected after baseline verification; no version reserved. Plan approval pending, then separate Tasks and implementation gate. No runtime edit/build/lint/tests/browser/package/commit/deploy. V2.799 remains latest recorded runtime package; V2.800 cachebust source evidence has unknown author/package/check/live status. Graphify noteScopes/extraction/refresh/export remains pending after execution-policy block. Next: John reviews technical plan.
## 7 Nov 2026 - Codex: whole-page technical PLAN APPROVED; Tasks ready
John approved tasks/calendar-branch-overview-layout-filters/plan.md (approve ko na bro). Plan marked approved; tasks/calendar-branch-overview-layout-filters/todo.md now prepared for separate Tasks review/GO PATCH. Seven ordered items: current baseline/backups, validated CSS-copy build, folded heading/filters, coverage/KPIs, list/History/pagination, final build/static checks (three groups), scoped package/checkpoint. Main only; approved frontend scope/security preserved. No runtime edits/build/tests/package/commit/deploy. Latest recorded runtime remains V2.799 package; V2.800 source marker/link authorship/checks/package/live unknown. Graphify registration/extraction/refresh/export pending after earlier execution-policy block. Next: John reviews checklist and authorizes implementation.
## 7 Nov 2026 - Codex: live Branch Overview CSS diagnosis
See [[plans/audit-calendar-branch-overview-live-css-diagnosis]]. Public V2.801 CSS matches local byte-for-byte; affected authenticated HTML/reference unverified. No new patch; pending live source stylesheet link. Graphify pending.
