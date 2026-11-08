# Technical plan: Branch Overview row alignment and History polish

Author: Codex, 7 November 2026. Status: APPROVED by John ("approve ko na bro i patch ko na sa claude code toh").
Approved spec: ../../SPEC-calendar-branch-overview-row-alignment.md.
Task checklist: todo.md, prepared for review in John's Claude Code session. Codex performs documentation handoff only; no runtime edits, patch assignment or package. Use this scoped task directory, consistent with the existing Branch Overview plans, to preserve unrelated tasks/plan.md and tasks/todo.md.

## Goal and verified baseline
Polish only the marked list in workspace=branches. Keep compact V2.798 typography, data, disclosure and shell. Recorded V2.798 is local; hosting baseline and delivery contents remain unverified.

Current source already shares --bo-cols across .bo-head and .bo-sum. However, its base rules, container rules and later compact overrides define different insets. Header final horizontal padding is 16px; summary is 16px left/14px right within a bordered row. Code is a start-aligned badge; History is an end-aligned pill. This is a source-level layout risk, not a browser-confirmed root cause.

Current layout uses a 1040px container threshold, 12px desktop gaps, an 80px Code track and a 104px History track at a 16px root font. Normal compact summary vertical padding is 8px at desktop. History minimum is 36px desktop/44px base, but desktop touch input currently receives the smaller target. Preserve counts, bar/chips and full expanded identity.

## Files and responsibility
| File | Planned change | Delivery |
|---|---|---|
| tools/calendar-kpi-ui/input.css | Targeted .bo list/header/summary inset, badge and History rules; responsive/touch corrections | Local authored source |
| assets/audit_calendar_kpi_ui.css | Rebuild from authored source | Upload |
| audit_calendar.php | CSS cache version and new sentinel; list markup only if inspected cascade requires it | Upload |
| tasks/calendar-kpi-ui/ui.test.cjs | Minimal compiled-layout, isolation, target-size and version assertions | Local verification |
| tasks/calendar-branch-overview/render.test.php | Only extend existing fixtures if necessary to protect longer-code/full-history contracts | Conditional local verification |

Backend: no helpers/audit_calendar.php, endpoint, SQL, permission, roster, count or status changes. No sidebar, global shell, coverage/KPI/filter/pagination redesign. No new JavaScript/dependency.

## Layout decisions
1. Keep the existing eight-column custom property and native details structure. Define shared inline inset and column gap once under .bo-list, consumed by header and summaries. Account for the row's 1px outer border in header alignment; give both the same effective content origin and width. Keep the colored 3px inset rail with a clear internal gap.
2. Adjust existing compact selectors directly, rather than append another competing override block. Keep intentional base/container/mobile distinctions. Sweep their earlier declarations so the final cascade has one clear effective value for each changed property at each layout.
3. Code badge: preserve bold blue identity; center content vertically/horizontally inside the badge, retain a consistent starting position and allow longer codes to wrap without entering the company track. Use min-width:0/max-width:100% and natural growth where required. No hard-coded branch exceptions or clipping.
4. History: use its existing final track, consistent approximately 88px control width bounded by available width, modest rounded corners and restrained border/background. Keep visible label/chevron and branch-specific screen-reader text. Maintain focus-visible on summary, differentiated open styling and chevron rotation. Do not insert a button, handler or manually managed expanded state.
5. Keep 36px minimum History height for desktop mouse layouts, 44px for stacked layouts and for touch-capable input even in the desktop container. Ordinary rows should remain around 52-60px where text fits; touch/long content can grow. No fixed row height.
6. Keep the 1040px threshold provisionally. Recalculate the actual track minimum including gaps, insets and borders after any size adjustment; raise it only if needed to prevent overflow. Use content width, not viewport guesses. Below the fitting threshold retain labeled stacked fields and existing full-name wrapping. At 360px keep History within the card and every field visible.
7. Expanded content stays under its summary. No open-state border-width or track changes; preserve dates, source references and status content. Keep reduced-motion behavior.

## Dependencies and implementation order
Approved spec -> plan approval -> scoped Tasks review -> GO PATCH -> baseline snapshot/backup -> complete layout slice -> generated asset/cache reference -> focused verification -> scoped package/checkpoint.

The layout slice covers the header, Code, repeated rows and History together so they share one geometry. Source CSS precedes compilation; final asset/version precedes regression checks and packaging. Everything is small and coupled enough for the main agent; no parallel agents needed. Do not issue a Tasks checklist until this plan is approved.

## Risks and mitigation
- Existing uncommitted changes: compare fresh source against this plan before editing, back up current files, preserve prior work and actual line endings. Use a patch-specific before/after diff; whole-working-tree diff alone cannot isolate this change.
- CSS cascade and shared selectors: inspect related .bo declarations, containing .mk rules and summary/strong defaults before patching. Keep new behavior .bo-scoped; list unrelated findings without redesigning other panels.
- Narrow/long content: calculate minimum widths and preserve natural wrapping/stacking. Do not solve overflow by shrinking all text or hiding fields.
- Touch and accessibility: keep native keyboard disclosure, focus and 44px touch targets; no duplicate interactive element. Static checks cannot establish actual visual or assistive-technology behavior.
- Build side effects: build.cjs also writes assets/calendar_kpi_alpine.min.js. Hash it before/after, exclude if unchanged; investigate unexpected differences before including anything outside scope.
- Hosting mismatch: do not choose the next patch number or dependency from stale filenames. Verify current checkpoint/version collisions and before hashes at GO PATCH; do not claim upload/live success.

## Verification checkpoints
Before editing: inspect exact touched files and caller, record hashes/line endings, back up every changed source/runtime/test file. Validate scope and no new business logic.
After the complete layout slice: inspect effective CSS cascade and width budget; build once, then run the checks below once against final contents. Maximum three scenario groups: mixed short/long desktop content; closed/open/focus contracts; narrow/touch and existing empty/unavailable contracts. Reuse existing suites without expanding their fixture matrix unnecessarily.

```powershell
& 'C:\xampp\php\php.exe' -l audit_calendar.php
npm.cmd --prefix tools/calendar-kpi-ui run build
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node --check tasks/calendar-kpi-ui/ui.test.cjs
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css tasks/calendar-kpi-ui/ui.test.cjs tasks/calendar-branch-overview/render.test.php
git diff --stat -- audit_calendar.php tools/calendar-kpi-ui/input.css assets/audit_calendar_kpi_ui.css tasks/calendar-kpi-ui/ui.test.cjs tasks/calendar-branch-overview/render.test.php
```
Lint the PHP render test too if changed. Read the actual targeted before/after diff. No browser/UI/DB test is authorized; desktop/phone visual acceptance remains John's separate check.

Before handoff: latest-task-only Desktop folder/ZIP with forward-slash paths, expected upload files audit_calendar.php and assets/audit_calendar_kpi_ui.css, Filipino README, exact dependency, before/after hashes, no SQL, sentinel/cache and live verification instructions. Authored CSS/tests remain local as in prior packages. No commit, deletion or deploy. Packaging is future implementation work.

## Current evidence and next gate
Approved spec and current CSS/markup/build/test sources inspected. No runtime edit, build, lint, test or package was performed during planning. Shared checkpoint must record spec approved/plan review pending while retaining latest actual application version. Graphify query previously failed on PowerShell execution policy; note registration, current-session semantic extraction and refresh/export remain pending, with no freshness claim.
Update: John approved this technical plan and selected his Claude Code session for patching. Scoped checklist is now at todo.md for review there; checklist approval and GO PATCH remain to be recorded in that session. Codex has not launched Claude, edited runtime files or transferred private configuration/history.
