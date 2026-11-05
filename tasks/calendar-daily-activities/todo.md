# Tasks: Audit Calendar daily activities

Author: Codex, 5 November 2026. Approved and implemented locally as V2.777; package prepared, live acceptance pending.
Spec approved: SPEC-calendar-daily-activities.md. Plan: tasks/calendar-daily-activities/plan.md.
John approved implementation after plan review. Completed criteria below refer to local source/fixture/synthetic evidence; real hosting schema/data/restore/browser acceptance has not been run.

## Task 1: Preview daily staff activities
**Description:** Add the dedicated native daily-sheet parser and additive schema/readiness so the coordinator can upload a workbook and review its daily cells/mappings without committing activities or replacing inventory data.

**Acceptance criteria:**
- [x] All 12 month blocks and exact November fixtures parse correctly; one original nonblank staff/day cell = one activity; malformed dates/text and missing cached formula values are reported without guessed dates.
- [x] Preview accounts for cells/months and unresolved mappings; candidate IDs require confirmation, historical/unresolved labels remain inspectable, and inventory import is clearly separate.
- [x] Two additive tables/indexes have rerunnable SQL and explicit readiness checks; absent/partial schema is explained without auto-migration and without breaking inventory views.

**Verification:** `verify.php --scenario workbook` (scenario 1); targeted PHP lint; inspect additive SQL/readiness and upload/role/CSRF paths. No production migration. Build: not applicable. Manual browser: owner acceptance later, not run by Codex.
**Dependencies:** Approved technical plan including schema design; backup plan confirmed before implementation.
**Files likely touched:** `helpers/audit_calendar_daily.php` (new), `migrations/audit_calendar_daily_activities.sql` (new), `audit_calendar.php`, `.work/calendar_daily_activities/verify.php` (new).
**Estimated scope:** Medium, 4 files.

## Task 2: Commit and undo daily-only imports safely
**Description:** Implement the preview-to-commit transaction and narrowly scoped undo receipt so the already imported workbook can deliberately add daily activities without replacing inventory data.

**Acceptance criteria:**
- [x] Absent activities insert, identical replays skip, and changed text/mapping/source-identity conflicts block the whole transaction; unique indexes protect concurrent uploads; server revalidates preview/mappings/roles/CSRF.
- [x] Failed/stale/repeated requests cannot partially commit or alter inventory/manual/assignment/field/report records; all-unresolved/invalid handling follows the reviewed preview contract.
- [x] Explicit daily-only undo removes only unchanged rows inserted by that batch using its receipt; skipped rows remain, changed/dependent records block undo, and inventory import/undo never processes daily batches.

**Verification:** `verify.php --scenario recovery` (scenario 2), against explicitly disposable DB fixtures only: transaction failures/concurrency/replay/rollback plus before/after fingerprints and security rejects. PHP lint. Build: not applicable. No production recovery/undo.
**Dependencies:** Task 1; explicit approval of scoped rollback/delete design. Fixture execution requires an authorized disposable database; stop/report if unavailable.
**Files likely touched:** `helpers/audit_calendar_daily.php`, `audit_calendar.php`, `.work/calendar_daily_activities/verify.php`.
**Estimated scope:** Medium, 3 files.

## Checkpoint after Tasks 1-2
- [x] Preview, duplicates, conflicts, identity decisions and transaction/rollback checks pass in the two focused backend scenarios.
- [x] No inventory/history fingerprint changes; daily schema/commit semantics match the approved plan.
- [x] Review evidence before connecting UI; failures or unavailable fixtures are recorded, not bypassed.

## Task 3: Display activities in the coordinator Calendar
**Description:** Supply daily entries separately from inventory payloads and render both in the existing Calendar date/staff flow, preserving inventory-only rails and counters.

**Acceptance criteria:**
- [x] Month/Week/Agenda/Year/day details show correct staff/date/activity with original text/source, escaped labels and existing keyboard/focus/+N more behavior; numeric inventory and namespaced daily IDs cannot collide.
- [x] Date/staff/text filters work; inventory-only filter behavior is explained; daily entries never expose inventory edit/report actions or inflate inventory KPIs, Today/late-report or unscheduled counts.
- [x] Empty states, staff counts and accessible labels describe activities versus inventories accurately; cache bump and sentinel are present for changed assets/callers.

**Verification:** Prepare scenario 3 in `.work/calendar_daily_activities/calendar.test.cjs` plus coordinator/own-staff payload assertions in the same focused contract; run it once after Task 4 completes the UI paths. Targeted PHP/JS lint and diff review now. No browser or screenshot acceptance claimed.
**Dependencies:** Tasks 1-2 and backend checkpoint.
**Files likely touched:** `audit_calendar.php`, `helpers/audit_calendar_daily.php`, `assets/audit_calendar.js`, optional `assets/audit_calendar.css`, `.work/calendar_daily_activities/calendar.test.cjs` (new).
**Estimated scope:** Medium, at most 5 files.

## Task 4: Show verified staff their own daily activities
**Description:** Reuse existing field-view identity and monthly/list loaders so staff see read-only daily text alongside their inventory assignments, including initial fallback and AJAX refresh.

**Acceptance criteria:**
- [x] af_list/af_month return daily activity in a separate property scoped solely to the server's af_identity; client employee IDs cannot broaden scope, and unresolved labels never leak to staff-owned responses.
- [x] Both initial server view and month/refresh JS show the same daily text with no field-update/report controls; existing inventory groups/totals and assignment links remain valid.
- [x] Missing daily schema produces an availability message while existing assignments remain usable; caller cache versions match changed assets.

**Verification:** Complete and run scenario 3, covering server-scoped own-staff responses and rendering/fallback alongside the coordinator assertions; PHP lint per caller, JS syntax check. No new API endpoint or permission-rule change.
**Dependencies:** Task 3; reuse the daily query helper and immutable identity contract already established in Tasks 1-2.
**Files likely touched:** `helpers/audit_field_operations.php`, `helpers/audit_field_view.php`, `assets/audit_field_operations.js`, `audit_calendar.php`, `.work/calendar_daily_activities/calendar.test.cjs`.
**Estimated scope:** Medium, 5 files.

## Checkpoint after Tasks 3-4
- [x] Coordinator and own-staff source/date/text/identity behavior passes the shared rendering scenario; the backend fixture checks include direct URL/GET/POST scope rejects.
- [x] Caller sweep covers byId/Number(id), card/day details, inventory actions, empty states, rails, counts, filters and refresh/fallback; report/export payloads remain inventory-only.
- [x] Required PHP/JS lint and focused diff review pass; browser/live/restore/real DB limits remain explicit.

## Task 5: Verify the bounded change and prepare delivery
**Description:** Confirm recorded results for the three focused scenarios, review the final diff/security/callers, and create the latest-task-only upload package with documented prerequisites and owner-controlled SQL/recovery steps. Do not rerun unchanged passing checks.

**Acceptance criteria:**
- [x] Three focused scenarios and applicable PHP/JS lint pass; missing fixture/hosting evidence is disclosed and not presented as verified; no unapproved schema/data/permission/payment change is executed.
- [x] Changed-file backups exist; Desktop package contains only the actual new/changed runtime files plus Filipino README and manifest, forward-slash ZIP paths, correct cache/sentinel and additive SQL instructions.
- [x] Vault checkpoint, spec/plan/task status and scoped Graphify extraction/export reflect the actual patch/version, package/dependencies, checks, live status and next owner action; no commit/deploy.

**Verification:** Exact PHP/Node commands in plan.md; `git diff --stat` and focused diff; ZIP path/content/hash checks. Owner manual acceptance: select database after verified backup, inspect SQL setup, install patch, preview mappings/daily coverage, deliberately commit daily import and inspect the actual Calendar. No automatic browser or production execution.
**Dependencies:** Tasks 1-4 and checkpoints; verify real baseline/next patch number before packaging. Do not rerun already-passing scenarios without a new change/failure to justify it.
**Files likely touched:** A bounded package builder under `.work/calendar_daily_activities/`, generated README/manifest, task checklist/checkpoint notes. Runtime corrections return to the relevant earlier task.
**Estimated scope:** Small/Medium delivery slice; package is generated from the reviewed changed-file manifest.

## Final checkpoint
- [x] All approved acceptance criteria have actual evidence; no outstanding failures are hidden.
- [x] Latest actual application patch and deployment status are recorded separately from this documentation task.
- [x] Owner has the exact package, prerequisite/SQL/backup steps and honest unverified checks; live import/undo remains deliberate and manual.

## Owner live acceptance still pending
- [ ] Verify hosting baseline/dependencies and backup, apply additive SQL manually, upload the patch, confirm real Directory mappings and inspect Calendar/own-staff behavior. Browser/live/import/undo/restore acceptance is not inferred from local checks.
