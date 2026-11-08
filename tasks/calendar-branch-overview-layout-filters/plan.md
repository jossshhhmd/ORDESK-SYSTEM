# Technical plan: Branch Overview page UI/UX refinement

Author: Codex, 7 November 2026. Status: APPROVED by John ("approve ko na bro").
Approved spec: ../../SPEC-calendar-branch-overview-layout-filters.md.
Use this scoped task directory, following the existing Branch Overview task convention; preserve unrelated tasks/plan.md and tasks/todo.md. Checklist: todo.md, now prepared for separate Tasks review. Main session handles this bounded page change.

## Goal and boundaries
Refine all Branch Overview content in workspace=branches: heading/folded filters, coverage, four KPI cards, branch list, expanded History and pagination. Existing ORDESK shell, shared global toolbar and all business calculations/actions stay unchanged. Frontend: PHP presentation, scoped CSS and generated asset wiring. Backend: no endpoint/helper/query/schema/data/permission/payment changes. No new dependency or JavaScript interaction is needed for folding.

## Verified baseline and dependencies
- audit_calendar.php uses assets/audit_calendar_kpi_ui_v2800.css?v=2.800 and a V2.800 cachebust sentinel. Recorded V2.799 package remains the last documented runtime package; V2.800 author/package/check/live status unknown. Recheck before naming the future patch; no patch number reserved here.
- Branch Overview markup is around lines 902-990; native details.bo-row/summary.bo-sum already provides History. Current filters are an always-visible form inside section.panel.filters.
- tools/calendar-kpi-ui/input.css contains the .bo rules and compact overrides. Current minimum desktop track sum is 57.5rem plus 84px gaps, 32px insets and 2px border (1038px at a 16px root). Existing container threshold is 1080px; preserve unless recalculated content needs more room.
- assets/audit_calendar.css applies shared .mk .filters flex/wrap styles and global filter-grid/KPI breakpoints. Override only within .bo, with sufficient specificity, rather than changing these shared rules.
- build.cjs compiles input.css to assets/audit_calendar_kpi_ui.css and also regenerates calendar_kpi_alpine.min.js. It currently does not update the versioned v2800 stylesheet consumed by PHP.
- ui.test.cjs reads the canonical compiled CSS, not the active versioned file. render.test.php evaluates the real Branch Overview block with isolated fixtures; its multiselect stub does not verify actual checkbox behavior.

## Exact files
| File | Responsibility | Delivery |
|---|---|---|
| audit_calendar.php | Branch Overview presentation, folded filter wrapper, applied search summary, scoped hooks, future sentinel/CSS link | Upload |
| tools/calendar-kpi-ui/input.css | Edit existing .bo layout rules and add only necessary scoped page/disclosure/history styles | Local source |
| tools/calendar-kpi-ui/build.cjs | Keep canonical output; when --css-copy is supplied, copy the just-built CSS to one validated assets/audit_calendar_kpi_ui_v<digits>.css filename | Local build source |
| assets/audit_calendar_kpi_ui.css | Canonical generated output used by existing local checks | Local generated artifact |
| assets/audit_calendar_kpi_ui_v<patch>.css | Byte-identical versioned build copy consumed by updated PHP link; select actual suffix after baseline/version check | Upload |
| tasks/calendar-branch-overview/render.test.php | Minimal disclosure, escaped summary, preserved data/actions markup assertions | Local checks |
| tasks/calendar-kpi-ui/ui.test.cjs | Assert active CSS link resolves to canonical bytes; scoped layout, state and target-size contracts; build-copy validation check if required | Local checks |

Do not modify sidebar.php, helpers/audit_calendar.php, assets/audit_calendar.css, assets/audit_calendar.js or the old v2800 file. If inspection proves a change beyond this table necessary, update the plan before expanding scope.

## Presentation decisions
1. Header/filter slice: keep Branch Overview heading outside the disclosure; place a concise applied group/year/period/branch-count summary below it, with escaped active search where present. Put the existing GET form inside native details.bo-filters, initially without open. Its summary contains only Filters label/chevron, with visible focus and open-state styling. No nested button/link/form controls in summary, no manual aria-expanded synchronization, no storage preference. Apply/Reset reload with filters folded. Keep original names, values, action, hidden workspace and existing multiselect helper/handlers. No custom clipping/overflow that cuts off multiselect menus.
2. Page rhythm: use 16px section gaps, 12-16px panel padding, restrained one-pixel borders and consistent approximately 12px panel radii. Remove .bo-specific duplicate margins that create stacked gaps. Use existing blue/white/neutral palette; avoid new gradients, large shadows or hover movement. Keep normal body/value text around 13-14px and secondary labels at least 12px; heading around 22px. Do not shrink content to force a fit.
3. Coverage/KPI slice: make coverage percentage the strongest value, with visited/target/team visits as supporting text. Avoid another large repeated scope heading; scope is available in the page header. Four equal KPI cards on wide screens, two columns at intermediate widths, one when content cannot fit. Keep values, labels, descriptions and URLs. Use existing aria-current plus border/weight treatment so selection is not color-only; no decorative lift on hover. Minimum 44px actionable touch areas and visible focus.
4. List geometry: keep eight shared header/row tracks and common inline inset, allowing for the row border. Clear gap between Code badge and colored rail; natural wrapping for longer codes. Company/area use available space. Dates/counts keep clear hierarchy. Retain compact natural row height (about 52-60px where it fits); never set a fixed height. Keep consistent History width around 88px, at least 36px mouse/44px coarse-pointer height, and branch-specific screen-reader text.
5. Report/inventory treatment: use readable Initial/Final chips stacked inside their desktop report column rather than forcing both into the current narrow track. Keep inventory text/segments and zero/unavailable meanings. Recalculate track minimum with the final font/gap/inset values, including both axes of borders; keep or raise container threshold accordingly. Below the fitting width use existing labeled stacked cards, not page-wide horizontal scroll or hidden fields.
6. History/pagination slice: retain native row disclosure; add scoped hooks as needed to existing full identity, period cards, dates/references/status blocks. History uses aligned padding and a quiet background; period-card grid responds to available content width instead of viewport alone. Reference text can wrap. Keep empty/unavailable/conflict messages readable. Align page count and previous/next actions in one footer; wrap naturally on narrow screens. Preserve hrefs, anchors, 20/page and all query state.
7. Build/asset contract: add an optional --css-copy filename argument to existing build.cjs. Validate the filename against ^audit_calendar_kpi_ui_v[0-9]+\.css$ before invoking the build; reject unknown/missing arguments and paths. Resolve only beneath assets; copy the generated canonical CSS after compilation. Existing npm run build remains valid. Future patch calls npm.cmd --prefix tools/calendar-kpi-ui run build -- --css-copy audit_calendar_kpi_ui_v<patch>.css. PHP and tests must reference/verify that copy. This small build change prevents hand-edited or stale versioned CSS. Hash Alpine before/after; exclude it if unchanged and investigate unexpected drift.

## Dependency graph and delivery slices
Approved spec -> plan review -> separate Tasks review/implementation authorization -> current baseline/hashes/backups -> validated CSS asset wiring -> folded filter/header slice -> coverage/KPI slice -> list/History/pagination slice -> final build/checks -> scoped package/checkpoint.

Each presentation slice includes its markup and authored CSS together. The asset wiring comes first so generated output reaches the actual PHP caller. Future Tasks should keep each item within roughly five files and give its own acceptance/verification step; do not generate that checklist in this phase. One final build and focused verification run after the complete change avoids repeated tests on unchanged content.

## Fix sweep and security
Before edits, search .bo markup/styles plus shared selectors affecting .bo for competing spacing, font sizes, overflow, focus, summary handlers/labels and breakpoint rules. Consolidate only directly related .bo declarations rather than accumulating conflicting overrides. Check non-branch workspaces remain outside selectors. Broader shared helper accessibility concerns are findings to list, not permission to alter all multiselects.

Keep all existing effective-role server guards, validation and prepared queries. GET disclosure work adds no write endpoint or CSRF requirement; preserve existing POST/AJAX guards elsewhere. Escape any added applied-search/scope output with acal_h. Native details exposes its state; avoid stale manually assigned expanded attributes.

## Risks and controls
- Existing dirty checkout/prior work: inspect current sources again at implementation, snapshot exact before hashes and back up every changed file; preserve CRLF. Review patch-specific before/after diffs, not just a cumulative working-tree diff.
- Shared CSS specificity and container fit: scoped overrides, common geometry and calculated width budget; no fixed heights, hidden overflow or text shrinking as a workaround.
- Asset cache/stale build: versioned copy produced from the build, active-link existence and byte equality checks, future cache bump/sentinel. No claim that screenshot proves V2.799 failed.
- Disclosure/menu interaction: no overflow clipping; keep nested multiselects outside filter summary and retain their existing handlers. Isolated render fixtures cannot prove actual browser behavior.
- Incomplete hosting baseline: select dependency using verified current files and package manifest before hashes. Stop deployment instructions at a mismatch; do not infer live installation from a screenshot/ZIP name.

## Verification, maximum three scenario groups
1. Desktop page: render/CSS contracts for complete hierarchy, four unchanged KPI links/values, eight matching tracks, long code/company/reference content, report/inventory values, History and pagination; retain escaping and unavailable/empty/conflict assertions.
2. Filter/disclosure and asset contract: no initial open attribute; controls outside summary; unchanged GET names/action, applied search escaped/visible while folded. Verify active versioned CSS equals canonical output. Small assert-based check for valid copy filename plus invalid/path/missing argument rejection if build argument parsing is introduced.
3. Responsive/accessibility contracts: container width budget, narrow labeled stacking, KPI/filter/history grids, wrapping, visible focus, selected/open states, coarse targets and reduced motion. Static checks establish source contracts, not rendered keyboard/touch/visual correctness.

Commands after implementation, once final output is ready (replace the version suffix with the selected actual patch):
```powershell
npm.cmd --prefix tools/calendar-kpi-ui run build -- --css-copy audit_calendar_kpi_ui_v<patch>.css
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l tasks/calendar-branch-overview/render.test.php
node --check tools/calendar-kpi-ui/build.cjs
node --check tasks/calendar-kpi-ui/ui.test.cjs
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check
git diff --stat
```
The placeholder build command is a template, not an executable command until the version is selected. No browser/UI testing unless John explicitly requests it; owner desktop/phone visual acceptance remains necessary. No DB test is required for this presentation-only change.

## Delivery and current evidence
Later authorized patch: new Desktop folder/ZIP with forward-slash paths; upload only audit_calendar.php and its newly referenced generated versioned CSS, plus Filipino README/manifest. Record exact prior dependency, per-file before/after hashes, no SQL, source sentinel/?v=, backup/hard refresh/View Page Source/Last Modified verification. Keep build source/tests in checkout; retain old assets/packages. No deploy/commit/deletion.

Planning evidence: exact PHP/CSS/build/test sections inspected; spec approval recorded. No application code edits, build/lint/tests/package/browser/deploy in this turn. Graphify query earlier failed under PowerShell execution policy; selected-note registration/current-session extraction/refresh/export remains pending with no freshness claim. Update shared task note/NEXT/INDEX without replacing the latest actual runtime patch with this documentation task.

Next gate: John reviews todo.md and authorizes implementation. Spec and plan are approved; no runtime implementation has started.
