# Tasks: Branch Overview page UI/UX refinement

Author: Codex, 7 November 2026. Status: IMPLEMENTED as V2.801 by Claude, 7 Nov 2026 (John approved tasks). Tasks 1-7 done locally; requires V2.800; LF files (not CRLF); Graphify refresh pending. No commit/deploy.
Spec: ../../SPEC-calendar-branch-overview-layout-filters.md (approved).
Plan: plan.md (approved by John: "approve ko na bro").
Main session only. Scope and security boundaries in the approved plan apply to every item. Do not change backend/data/permissions/schema/payments, shared shell, old assets or unrelated working-tree edits. No browser tests, commit, deletion or deployment.

## 1. Establish the patch baseline
- [ ] Inspect current exact PHP/CSS/build/test files and active asset caller; check latest checkpoint/version collisions before selecting a patch number/dependency.
- [ ] Record before hashes, existing changes and line endings; back up every file to be edited under _codex_backups/<patch>_<date>/. Record new files separately.
- [ ] Run the scoped pattern sweep once: .bo and influencing shared selectors, spacing/overflow, disclosure handlers/labels, focus, breakpoints and escaping. List broader/high-risk findings without editing them.

Acceptance: current baseline and approved file scope are explicit; V2.800 source marker is not treated as proof of package/live status. Existing work preserved.
Verification: read caller/source and backup hashes; future patch diff uses this snapshot. No runtime change in this item.
Files: approved plan's file table, read-only; patch-local backup/hash evidence only.
Depends on: Tasks approval and implementation authorization.

## 2. Make versioned CSS reproducible
- [ ] Add the approved optional --css-copy argument to build.cjs; validate the exact filename pattern before build, reject malformed/unknown/missing arguments and paths, and copy only freshly generated canonical CSS beneath assets.
- [ ] Keep no-argument build behavior; extend existing ui.test.cjs with small assertions for argument validation and active stylesheet/canonical byte equality. Avoid a new helper framework or exported abstraction solely for tests.

Acceptance: versioned output cannot silently drift from authored CSS; invalid arguments fail before generating assets. Existing Alpine handling stays intact.
Verification: inspect validation/control flow; final syntax/build/assert checks are consolidated in Task 6. Negative argument checks must not trigger compilation or overwrite assets.
Files: tools/calendar-kpi-ui/build.cjs, tasks/calendar-kpi-ui/ui.test.cjs.
Depends on: 1.

## 3. Deliver the compact heading and folded filters
- [ ] Keep heading and escaped applied scope/search visible; put existing GET controls inside native details.bo-filters without initial open.
- [ ] Add scoped spacing/focus/open-state styling; preserve field names, selected values, action, hidden workspace, Reset URL and multiselect helper/handlers. Do not clip popup menus or put controls inside summary.
- [ ] Add minimal assertions in the existing render test for disclosure structure and escaped visible applied search.

Acceptance: filters start folded on every reload; opening/closing never submits or resets selections; active scope is understandable while folded.
Verification: inspect generated markup through the existing isolated render harness and targeted CSS contracts in final Task 6. The multiselect stub cannot prove checkbox interaction; retain that limitation.
Files: audit_calendar.php, tools/calendar-kpi-ui/input.css, tasks/calendar-branch-overview/render.test.php.
Depends on: 2.

## 4. Refine coverage and the four KPI cards
- [ ] Apply consistent page gutters/panel padding and remove directly related duplicate margins; refine percentage/supporting values without introducing charts or repeating large scope headings.
- [ ] Use responsive four/two/one KPI columns, balanced readable typography and distinct selected/focus/hover states without hover movement. Preserve all values, descriptions and links.

Acceptance: existing coverage/KPI meanings and actions remain identical; one coherent page rhythm and non-color-only selected state.
Verification: inspect unchanged expressions/URLs and scoped cascade; final render/CSS checks under Task 6.
Files: audit_calendar.php, tools/calendar-kpi-ui/input.css, tasks/calendar-kpi-ui/ui.test.cjs only as assertions require.
Depends on: 3.

## 5. Refine branch rows, expanded History and pagination
- [ ] Align eight header/row tracks and insets; preserve rail gap, wrap-safe codes/company text, inventory/status values and consistently sized History cue. Stack Initial/Final chips in the narrow desktop report column.
- [ ] Calculate the actual minimum track/gap/inset/border budget; retain/raise container threshold as needed. Preserve labeled stacked cards, natural row height, focus/open/reduced-motion states and 44px touch targets.
- [ ] Add only needed scoped hooks for History period cards/reference wrapping and footer pagination. Preserve dates/statuses, URLs/anchors, 20/page and existing query state.

Acceptance: all data/actions retained; compact readable desktop layout and complete narrow layout with no deliberately hidden fields or page-wide horizontal scroll workaround.
Verification: record width calculation, review markup/CSS and extend only necessary existing render/style assertions. Final static verification in Task 6; rendered appearance remains owner acceptance.
Files: audit_calendar.php, tools/calendar-kpi-ui/input.css, tasks/calendar-branch-overview/render.test.php, tasks/calendar-kpi-ui/ui.test.cjs.
Depends on: 4.

## 6. Build and verify the completed patch
- [ ] Select the collision-free actual asset suffix/version from Task 1, set PHP link/cache bump and new sentinel, build canonical CSS plus its versioned copy with the approved command, and verify byte equality. Hash Alpine before/after and exclude unchanged output; investigate unexpected changes.
- [ ] Run PHP lint on changed PHP, node --check on changed JS, existing render/style checks and the small build-argument checks. Group coverage into the three scenarios below; do not broaden/repeat unchanged successful checks.
- [ ] Read patch-specific diff, check line endings/scoped isolation, git diff --check and --stat. Failures must be resolved and affected checks rerun before delivery.

Acceptance: generated stylesheet actually consumed by PHP matches source build; applicable checks pass and all limitations are reported.
Files: audit_calendar.php, assets/audit_calendar_kpi_ui.css, assets/audit_calendar_kpi_ui_v<selected-patch>.css; approved source/test files only if a check exposes an in-scope defect.
Depends on: 5.

Three scenario groups, once against final content:
1. Desktop/full-page contracts: hierarchy, four unchanged KPI links/values, aligned row tracks, long identity/reference content, report/inventory/history/pagination and existing empty/unavailable/conflict/escaping assertions.
2. Folded-filter/asset contracts: initially closed native disclosure, controls outside summary, preserved GET state, escaped visible search, active CSS byte equality and valid/invalid build-copy arguments.
3. Responsive/accessibility contracts: calculated container fit, labeled stacking and responsive grids, wrapping, coarse targets, visible focus/selected/open states and reduced motion.

Commands (from project root; use the literal selected filename in the build command once Task 1 assigns it):
```powershell
npm.cmd --prefix tools/calendar-kpi-ui run build -- --css-copy audit_calendar_kpi_ui_v<selected-patch>.css
& 'C:\xampp\php\php.exe' -l audit_calendar.php
& 'C:\xampp\php\php.exe' -l tasks/calendar-branch-overview/render.test.php
node --check tools/calendar-kpi-ui/build.cjs
node --check tasks/calendar-kpi-ui/ui.test.cjs
& 'C:\xampp\php\php.exe' tasks/calendar-branch-overview/render.test.php
node tasks/calendar-kpi-ui/ui.test.cjs
git diff --check
git diff --stat
```
The build filename is an intentional placeholder until version assignment. No browser/phone/DB/hosting checks are implied by static PASS results.

## 7. Package and persist the handoff
- [ ] Produce latest-task-only Desktop folder/ZIP with forward-slash paths: audit_calendar.php, its new versioned CSS, Filipino README and manifest. Keep authored CSS/build/tests/canonical output local; do not include unchanged Alpine or old assets.
- [ ] Document exact dependency and upload paths, before/after hashes, backup/mismatch-stop instructions, no SQL, sentinel/?v=, View Page Source/Last Modified/hard-refresh steps and owner desktop/phone acceptance.
- [ ] Update shared task note/NEXT/INDEX with actual author/version/files/checks/package/dependencies, local versus live status and next action. Register approved exact note paths and perform genuine selected-note extraction/Graphify refresh/export when permitted; report any failure/pending layer.

Acceptance: package contents/hashes are verified, patch remains local and live status is not inferred. No commit/deploy/deletion.
Verification: inspect ZIP entry paths and bytes against final files; check README/manifest and checkpoint consistency. External Desktop/vault/Graphify writes use required filesystem approvals.
Files: new delivery folder/ZIP, patch manifest/README and existing shared task/checkpoint notes; no further application changes.
Depends on: 6 passing.

## Approval checkpoint
Spec and Plan approved. This Tasks checklist awaits John's review and GO PATCH. No application code edit, build, tests or package was performed while preparing it. No extra implementation permission prompts are needed after John approves these tasks and authorizes the patch, except actual platform filesystem/network approval requirements.
