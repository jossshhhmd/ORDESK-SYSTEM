# Branch Overview row alignment - implementation checklist

7 November 2026, authored by Codex. Spec and plan approved by John. John selected Claude Code for patching; this checklist is prepared for review there. Task approval and GO PATCH have not been separately recorded. No runtime patch performed by Codex.

References: ../../SPEC-calendar-branch-overview-row-alignment.md and plan.md. Use own provider instructions and shared project facts only. Do not load the other assistant's private memory/configuration/history. Do not launch another provider automatically.

## 1. Establish safe patch baseline
- [ ] Read the approved spec/plan, current project rules/checkpoint and exact touched source. Check version collisions and preserve existing uncommitted changes; recorded V2.798 local is not proof of hosting baseline.
- [ ] Capture before hashes/line endings and back up every file to be edited under the patch-specific _codex_backups directory. Record the Alpine generated asset hash before build.
- Acceptance: exact patch scope and prerequisite are identified without changing data, schema, permissions or application behavior.
- Verify: inspect source, current checkpoint, targeted git status and backup/hash inventory.
- Files: approved .bo CSS source, audit_calendar.php, compiled asset and only relevant existing tests; no runtime edit during this baseline step.
- Depends on: checklist approval and GO PATCH in the implementing session.

## 2. Deliver the complete list alignment slice
- [ ] Apply shared effective header/summary insets and gaps accounting for row borders; keep Code badge clear of status rail, centered internally and safe for long codes. Edit existing scoped rules without layering another override block.
- [ ] Align restrained History controls within their last column; preserve native summary, accessible label/focus/open/reduced-motion behavior. Keep 36px mouse/44px touch targets and natural compact row growth.
- [ ] Preserve labeled stacked layout at constrained content widths, all counts/status/history fields and existing query state. Inspect related .bo/.mk/summary/strong cascade; report unrelated/high-risk findings without expanding scope.
- Acceptance: all approved alignment, responsive and disclosure source contracts are covered; no backend, shell, coverage/KPI/filter or business-rule change.
- Verify: inspect effective cascade and calculated track width budget, plus patch-specific before/after diff. Visual behavior remains owner verification.
- Files: tools/calendar-kpi-ui/input.css; audit_calendar.php only if required markup correction is justified.
- Depends on: 1.

## 3. Integrate assets and verify final contents
- [ ] Add the chosen patch's cache version/sentinel in audit_calendar.php, rebuild assets/audit_calendar_kpi_ui.css from source, compare Alpine hash and exclude unchanged unrelated output.
- [ ] Update only necessary existing assertions; preserve functional/escaping checks. Run plan.md commands once on final contents, lint changed PHP/JS, and inspect targeted diff/stat for scope and line-ending churn.
- Acceptance: required lint/build/render/shared UI checks pass; any unexpected build output or failure is resolved or explicitly blocks handoff. No weakened tests or claim of browser verification.
- Verify: maximum three scenario groups from the plan: mixed short/long fields; native closed/open/focus; narrow/touch plus preserved states. No browser/UI/DB tests under current rules.
- Files: audit_calendar.php, compiled CSS, tasks/calendar-kpi-ui/ui.test.cjs and conditionally tasks/calendar-branch-overview/render.test.php.
- Depends on: 2.

## 4. Package and record evidence
- [ ] Create latest-task-only Desktop folder and ZIP using forward-slash archive paths; expected upload files audit_calendar.php and assets/audit_calendar_kpi_ui.css. Do not include unchanged Alpine/vendor output.
- [ ] Include Filipino README, exact dependency, file destinations, no-SQL statement, before/after hashes and View Source/cache/sentinel/hard-refresh/live verification instructions. Update shared task note, NEXT and index with actual author/checks/package and unverified visual/hosting status.
- [ ] Perform approved scoped Graphify registration/current-session extraction/refresh/export if accessible; report blockers and stale layers honestly. No execution-policy bypass or fabricated freshness.
- Acceptance: package contents/hash manifest match the checked files; authored CSS/tests remain local; no commit, deploy or deletion.
- Verify: inspect ZIP entries/hashes and final diff. Keep runtime outcome separate from documentation and owner-reported deployment.
- Files: patch delivery artifacts and shared checkpoint notes, after runtime verification.
- Depends on: 3.

## Handoff checkpoint
- Spec: approved. Plan: approved. Tasks: ready for review in Claude Code. GO PATCH: to be recorded there.
- Latest recorded runtime: V2.798 by Claude, local; conflicting packaging statements and unverified hosting baseline retained.
- Codex checks this phase: documentation/source inspection only. No build/lint/tests/browser/DB/package/commit/deployment.
- Graphify: prior query blocked by PowerShell execution policy; selected-note registration/extraction/refresh/export pending.
