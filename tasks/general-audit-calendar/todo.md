# Tasks: General Audit Calendar

Author: Codex, 8 November 2026.
Spec and technical Plan: APPROVED by John. This checklist: APPROVED by John, 8 November 2026; implemented as V2.804.
Sources: `SPEC-general-audit-calendar.md`, `tasks/general-audit-calendar/plan.md`.
Owner: Codex main session only. Runtime implementation authorized by John GO PATCH; application/live migration execution remains manual.

## 1. Verify baseline, backups and isolated verification setup
Dependencies: none. Files: exact target files listed in the approved Plan; backup/manifest and task-local fixture setup.
- [x] Check current target hashes/dirty files and latest patch/version evidence; preserve unrelated work. Stop on an unexplained prerequisite mismatch.
- [x] Back up each existing target before edits; record new files as additions. Verify ID types, engines and existing indexes read-only before drafting the additive migration.
- [x] Establish disposable isolated-DB fixtures that refuse the normal app/live database; verify test commands and cleanup ownership before execution. No app/live migration.
Acceptance: reproducible before-hashes, safe fixture target and exact change boundary. If fixtures are unavailable, report the limitation rather than claim behavioral verification.

## 2. Add instruction storage and shared validation
Dependencies: 1. Files: new `migrations/audit_calendar_assignment_instructions.sql`, new `helpers/audit_calendar_instructions.php`.
- [x] Define the approved one-table additive schema, unique source/employee key, attribution, section allowlist, bounded required plain-text remarks and complete readiness checks.
- [x] Implement only the shared validation/read/write helpers needed by both flows; use prepared queries and employee-keyed maps, reject unselected/forged instruction IDs.
- [x] Preserve old-table data and legacy reads; fail explicitly on missing/partial instruction setup for structured creation. No automatic migration/backfill.
Acceptance: schema/helper contracts ready for both schedule types; migration initial/rerun/partial setup verification is part of scenario group 1, not an extra test matrix.

## 3. Complete H.O. creation and instruction persistence
Dependencies: 2. Files: `helpers/audit_calendar_requests.php`, `helpers/audit_calendar_corrections.php`, H.O. handler/form portions of `audit_calendar.php` and `assets/audit_calendar.js`.
- [x] Add SM OFJI / SM SW / SW PROD / All sections; checkbox selection through the eligible roster, Select all/Clear/count, and required labelled remarks per person. Do not cap the roster at 3/10/100; detect incomplete transport input explicitly.
- [x] Save compact section/time labels plus employee-specific instructions in the existing transaction/mutex; recheck active staff/conflicts and compare the whole instruction map on operation-key retries.
- [x] Preserve validation drafts and cancel behavior; no partial staff save or changed-remarks retry accepted.
Acceptance: a saved H.O. assignment retains its section and different per-person instructions without changing daily/inventory reporting boundaries. Verify in final scenario group 1.

## 4. Complete branch creation and personnel duties
Dependencies: 2 and established common form contracts from 3. Files: `helpers/audit_personnel.php`, `helpers/audit_calendar.php`, branch handler/server form portions of `audit_calendar.php`, branch portions of `assets/audit_calendar.js`.
- [x] Use 1-3 distinct active staff checkboxes, count, duty selection and required instructions for each selected employee; validate the drawer and alternate server form identically.
- [x] Map Inventory/Reporting/both to existing memberships and save instructions atomically with inventory/membership/conflict guards. Preserve reporting-only and name-length validation.
- [x] Save distinct Turnover/Special/Regular labels; recognize turnover in existing SPECIAL aggregation. Preserve legacy combined types, old shared remarks and >3-person rows on unrelated edits.
Acceptance: membership and instructions match the selected employee IDs; zero/four-person and malformed/incomplete submissions fail without partial writes. Verify in final scenario group 2.

## 5. Complete personal views, correction compatibility and scoped UI
Dependencies: 3-4. Files: `helpers/audit_field_operations.php`, `helpers/audit_field_view.php`, `helpers/audit_calendar_corrections.php`, relevant payload/render/form portions of `helpers/audit_calendar.php`, `audit_calendar.php`, `assets/audit_calendar.js`, `assets/audit_calendar.css`, `assets/audit_field_operations.js`.
Additional owner-authorized styling files: `tools/calendar-kpi-ui/input.css` and rebuilt `assets/audit_calendar_kpi_ui.css`; reuse installed Tailwind/daisyUI with a separate scheduling scope and keep existing JS as the sole state owner.
- [x] Batch-load coordinator instructions only for authorized manager views; own list/month/detail/daily responses include the matching employee's instruction without shipping other people's instruction maps. Preserve existing team names/status access.
- [x] Preserve instructions through edits/corrections; new/reassigned employees require explicit instructions, removed membership/activity stops exposure, and original reservations/history remain intact. Source conversion requires an explicit branch instruction map.
- [x] Rename the matching Coordinator Calendar label, retain day details and date-first choices, stable employee-keyed drafts, touch/focus/error states and wrapping. Keep global shell/KPI/report/export design unchanged; bump changed-asset queries in verified `audit_calendar.php` callers and add sentinel.
Acceptance: saved work instructions reach the correct personal calendar without leaking or changing report completion. Verify in final groups 1-3; no browser testing.
Calendar-only presentation acceptance: remove Inventory coverage, four cadence KPI cards, explanatory/exclusion notes and expanded KPI details (including stale kpi URLs). Keep compact collapsible filters, date/view controls, header progress and right rail; link to Branch Overview. Do not change other workspace summaries or shared computations. Include scoped render assertions in existing group 3.
UI acceptance: closing overlay exposes full-width calendar without an empty second column; preserve calendar state, restore trigger focus, trap modal focus/Escape and guard dirty discard. Roomy desktop form/full-screen phone, sticky actions, distinct per-person rows and review/error states. Keep existing mobile header; on-site has no ambiguous Select all. All new styles stay in the scheduling scope.

## 6. Verify and inspect the complete diff
Dependencies: 3-5. Files: new `tasks/general-audit-calendar/instructions.test.php`, new `tasks/general-audit-calendar/instructions.test.cjs`; changed runtime sources.
- [x] Implement focused fixtures/static assertions and execute the approved maximum three groups once: H.O./schema/replay/corrections; branch/duties/legacy; access/projections/KPI/report/import regression.
- [x] Run PHP lint on every changed PHP file and `node --check` on both changed runtime JS files and new JS checks. Run `git diff --check` / scoped `git diff --stat`; inspect each targeted diff and CRLF preservation.
- [x] Sweep matching labels/forms/handlers/own projections/conversion/type consumers; fix small authorized equivalents and list larger/schema/auth/delete findings separately. Report any failure honestly; no broad test matrix or browser/device tests.
Acceptance: necessary checks pass with evidence, or a specific unresolved blocker is reported before delivery claims. Test commands and isolated-DB safeguards follow the approved Plan.
Run the existing scoped CSS build once after final source edits, verify canonical CSS/query versions and compare Alpine before/after hashes. Include overlay/modal/style-scope static contracts in group 3; real visual/keyboard/device behavior remains owner-unverified without browser testing.

## 7. Package and save continuity
Dependencies: 6. Files: final changed runtime files and migration; new delivery README/manifest; vault checkpoint/task note/INDEX; exact Graphify note scopes.
- [x] Choose patch number/prerequisite from verified current state. Create a new Desktop folder + forward-slash ZIP containing only this patch's changed runtime files and required migration/docs; include before/after hashes, dependency and Filipino file-placement instructions. No deployment/commit/deletion.
- [x] Document selected-DB backup/manual migration steps, schema verification, upload order, sentinel/asset versions/Last Modified/hard-refresh and owner desktop/phone/live acceptance. Migration execution on app/live is not implied by GO PATCH.
- [x] Update this checklist, checkpoint/task note/INDEX and genuine current-session scoped Graphify extraction/refresh/export. If blocked, explicitly report pending layers and exact final ZIP contents/check limits.
Acceptance: scoped package is reviewable and latest-task-only; local checks and owner/live checks remain clearly distinguished.

## Gate
John reviews this checklist and authorizes GO PATCH before item 1 execution or runtime changes. Once authorized, complete the whole approved scope through verification, packaging and handoff without repeated routine approvals; use platform escalation only when required for protected paths/actions. No additional approval of the already-approved Spec/Plan is needed.

Not yet performed: implementation, SQL/DB fixture execution, lint/runtime/browser tests, package/deploy/commit. Graphify continuity freshness remains pending from the earlier phase.

## Implementation checkpoint - 8 November 2026
John authorized GO PATCH. V2.804 implemented and locally checked; Desktop package available. See .work/general_audit_v2804/checks.log, package README/MANIFEST and vault plans/general-audit-calendar-spec.md. Earlier pending gate descriptions above are historical, superseded by this approval. Application/live SQL and upload not executed. Browser/phone/authenticated HTTP unverified. Graphify extraction/refresh/export result is recorded separately; do not claim pending items complete from checkbox alone.
