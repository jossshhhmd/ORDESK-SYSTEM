# Tasks: Audit photo centering

Status: APPROVED AND IMPLEMENTED LOCALLY, V2.789. Codex, 6 November 2026.
Approved: SPEC-audit-photo-centering.md and tasks/audit-photo-centering/plan.md.
Task-list target: this scoped file. Root tasks/todo.md and other unfinished work are preserved.
Scope: only the shared Audit profile-picture input opts out of the rectangular file preview. Other upload previews stay enabled. John authorized implementation; V2.789 is local/Desktop packaged, not deployed.

## Task 1: Position and save the circular photo crop
- [x] Implement the approved crop-through-save flow in the shared photo form.
  - Files: helpers/audit_profile_photos.php, assets/audit_profile_photos.js, assets/audit_profile_photos.css; isolated harness tasks/audit-photo-centering/centering.test.cjs. Four files, one connected slice, main session only.
  - Before edits: inspect then-current exact sources/callers, source/security review paths in the approved plan, NEXT and version collisions; record hashes and newline styles; back up the three runtime files under _codex_backups/<patch>_<date>/. Record the global assets/ordesk-file-preview.js hash as a regression guard. Do not overwrite another dirty-tree change or infer the hosting baseline.
  - Acceptance: only aph_form_html's photo input gets data-ordesk-file-preview="off"; one labeled circular canvas supports mouse/touch and keyboard movement, bounded crop, center reset and narrow-screen/focus states in both existing callers.
  - Acceptance: encode exactly the displayed square crop into JPEG for the existing POST; Cancel/reselection/detached drawer invalidate old async work, failed conversion cannot submit a different crop, and one guarded native submission preserves validation.
  - Acceptance: keep existing avatar fallback, image/server validation, private storage, effective-user permissions, CSRF and logging; no endpoint/global-preview/schema/data/config/dependency change.
  - Verify: geometry and lifecycle groups in the Node harness; commands are run at the Task 2 checkpoint once per unchanged implementation. Inspect the shared template and its two callers during the scoped sweep.
  - Dependency: John approves this checklist before any runtime edits.

## Task 2: Verify the shared flow and scoped diff
- [x] Run the approved checks and review the entire patch diff.
  - Files: tasks/audit-photo-centering/centering.test.cjs plus the three runtime paths from Task 1 if a focused correction is needed; existing PHP suite is executed without rewriting it.
  - Acceptance: three scenario groups pass: (1) portrait/landscape/square crop geometry including reset, direction and clamps; (2) rapid selection, Cancel during decode/encode, detached form, failed DataTransfer/encoding and single native submit; (3) shared-form-only opt-out, both callers, unchanged global-preview hash and existing server regressions.
  - Acceptance: PHP/JS syntax, scoped diff/whitespace and newline inspection pass; sweep all .aph-preview selectors, relevant handlers and callers once. List larger/auth/schema/payment/delete findings without editing them.
  - Acceptance: report browser/phone, real upload/DB, Apache/hosting GD/private-store and live baseline as unverified. Do not expand testing beyond the three groups unless new failures/changes require it.
  - Verify from repository root:
    ```powershell
    node --check assets/audit_profile_photos.js
    node --check tasks/audit-photo-centering/centering.test.cjs
    node tasks/audit-photo-centering/centering.test.cjs
    & 'C:\xampp\php\php.exe' -l helpers/audit_profile_photos.php
    & 'C:\xampp\php\php.exe' -d extension=gd tasks/audit-profile-photos/photos.test.php
    git diff --check -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css
    git diff --stat -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css
    git diff -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css
    ```
  - Dependency: Task 1. No browser/UI testing under current rules.

## Checkpoint: Before packaging
- [x] Task 2 passes; crop preview/export share one rectangle, only the photo picker opts out, and global preview asset hash is unchanged. If a check fails, correct the scoped cause and rerun only affected checks before packaging.

## Task 3: Deliver the scoped patch and continuity record
- [x] Create the latest-task-only Desktop folder/ZIP and update the shared handoff.
  - Package paths: helpers/audit_profile_photos.php, assets/audit_profile_photos.js, assets/audit_profile_photos.css, README.md and manifest.json. Tests/specs/work scripts are local evidence, not runtime upload contents.
  - Acceptance: select an unused patch number at implementation time; bump shared asset URLs and sentinel in aph_assets. README in Filipino names root/assets placement, exact compatible V2.788 dependency/before-hashes, no SQL, backup/manual upload/rollback instructions and View Source/sentinel/?v=/Last Modified/hard-refresh verification.
  - Acceptance: folder and ZIP contain exactly the three changed runtime files plus README/manifest; archive paths use forward slashes. Validate paths, hashes and source/package identity; no cumulative extras or deleted older delivery folders.
  - Acceptance: update this checklist with actual check results and vault task note/NEXT/INDEX, then genuine selected-note semantic extraction/Graphify refresh/export. Keep latest app version separate from docs-only phases and local/package separate from owner-reported or verified live status. Do not deploy or commit.
  - Verify: inspect ZIP entries and manifest/source SHA256, delivery paths and graph receipt; concise final reports changed file:line, sweep findings and unverified limits.
  - Dependency: Task 2 checkpoint. Desktop/vault writes may need sandbox permission; this does not authorize deployment.

## Current status and next action
John approved the checklist and requested implementation. Tasks 1-3 complete locally: 3 runtime files, isolated Node harness, syntax/diff/newline/hash checks and 28 existing PHP assertions pass. Desktop/Codex/PATCH_V2_789_Audit_Photo_Centering folder/ZIP verified (3 runtime + README/manifest), requires exact V2.788-compatible baseline; no SQL or deployment. Initial PHP session-path warning resolved by writable workspace session path. Browser/phone/real HTTP/DB/hosting/restore acceptance unverified. Owner checks baseline/backups/manual upload next. Actual graph outcome: .work/photo_centering_v2789/graph_receipt.json; no freshness claim unless refresh/export pass.
