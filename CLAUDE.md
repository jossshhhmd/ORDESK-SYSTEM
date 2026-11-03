# ORDESK (monitoring_system)

Trimmed 2026-11-03 (usage reduction). Rules duplicated in the global ~/.claude/CLAUDE.md (separate assistants, verified dev workflows, Graphify, shared continuity, dashboard period picker, bar design, English-only UI) are NOT repeated here. Full original: ~/.claude/cleanup-backups/20261103-only-addy-ponytail/project-CLAUDE.md.bak

## Startup and token budget (John, 3 Nov 2026; overrides global startup/checkpoint wording)
- Startup = `C:\Users\John Joshua\Desktop\ORDESK-Vault\NEXT.md` (~3 KB) + ONE matching plan/spec note. Then grep + partial read.
- Never read whole: 00_INDEX.md, NEXT-archive.md, memory files, RULES/ARCHITECTURE/DESIGN/PRD/SCHEMA.md, or big sources (jobs_ticketing.php, reports.php, dashboard_report_export.js, admin_supplies.php = 250-600 KB). Don't scan the repo.
- Never open: .git, _codex_backups, uploads, private_storage, storage, deployment_exports, assets/vendor.
- Checkpoint = edit the "Latest actual state" bullets in NEXT.md only when a patch, decision or status changed. No change = no write, no Graphify refresh. Keep NEXT.md under ~3 KB; history goes to NEXT-archive.md.
- After a patch or an agreed decision, update the vault (module changelog, NEXT.md, patch-history) without being reminded (rules/standing-rules.md #16).
- Routing: `rules/agent-context-budget.md` (read once, keep a read/check ledger). Skills: `rules/skills-routing.md`, `rules/skills-catalog.md` (one per task; ORDESK rules win).
- No browser/deploy/commit/unapproved data/schema/permission/payment change.
- Latest live-reported patch: V2.751; newer local work (V2.758/V2.759) is in NEXT.md. Do not restate it here.

## Delegation tiers (hybrid) - John, 3 November 2026
Small (1-2 files, Q&A, docs) = main only. 3+ files / backend+UI / new module = main reads graphify + NEXT + one note once, saves a task packet (`plans/Vxxx-packet.md` in vault), then 1 implementer (`general-purpose`) + 1 checker (`test-engineer`); security-touching changes add read-only `security-auditor`; unknown location = `Explore`; requested review = `ponytail-review`. Children use the packet + assigned files only. Max 2 active, depth 1, one owner per file. Main reviews every diff, does the fix sweep, packages, updates vault.

## Claude workflow
Plan -> implement -> verify. Preserve fix sweep, security, checks, delivery and vault updates.
When John says "same as a module (e.g. Charges)", follow it AS IS and decide alone; ask only if there is permission, data or schema risk.

## Fix sweep (mandatory)
When John points at one issue (UI, UX or backend), fix it, then grep the same pattern across the project:
- UI: same kind of button/component/layout, inconsistent spacing/size/colour/radius, overflow and responsive breakage, missing states (hover, focus, disabled, loading, empty, error), buttons with no handler, inconsistent labels.
- Backend: same bug in other pages/handlers, missing validation, missing CSRF or permission/role check, unescaped output, non-prepared queries, missing error handling, UI vs POST/AJAX/API mismatches.

Fix small, clearly same-class items in the same patch. List, do not touch: schema changes, auth/permission rules, payments, deletes, anything large. No redesign, no unrelated features. Final report: Fixed (file:line) / Found and also fixed / Found but left alone (why) / Not verified. "Sweep" alone = whole project (plan first if large).

## Dashboards and reports
- Word "dashboard" or a report slide/chart: auto-apply vault rules/report-design-checklist.md, dashboard-standard-universal.md, report-slide-autofit-universal.md, dashboard-color-persistence-universal.md.
- Design standard (final, 19 Oct 2026; master note wins on conflict): vault rules/design-and-report-standard.md. Key points: every table chart has a Total; every dashboard/report is a copy of the Charges Report dashboard (no new chart types); Download Report looks exactly like the Audit user's dashboard; fixed 16:9 frame, no overflow/overlapping labels, one layout code for preview and all formats; one dashboard card = one slide.
- Hidden menu = server guard too (URL/POST/AJAX) on the EFFECTIVE role, including "System Admin acting as ...".
- User-facing name is "Charges Report"; never touch internal URLs/keys/DB values.
- Visual verification is optional (John, 28 Oct 2026); disclose unverified visuals and fix known defects (rules/no-overflow-and-double-check.md).

## Patch delivery
- Not cumulative. Each patch = new folder and zip on the Desktop containing only the files changed in that patch (whole file if changed again). README says "Kailangan muna ang: V2.xxx" if dependent. Follow "Huling na-deploy" in NEXT.md; don't ask if the previous was deployed. Don't delete old delivery folders.
- Live-ready package: forward-slash zip, README in Filipino, ?v= bump, sentinel. Max 3 test scenarios. Plan first (especially UI/UX).
- Every SQL file: clear note to select the database first, additive only, verify step in the README.

## Graphify
Project ID: `ordesk`. Query via `C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup\Graphify.ps1` (`-Action query`, `-Budget 1000`). Details in the global CLAUDE.md.
