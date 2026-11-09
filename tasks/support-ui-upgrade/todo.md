# Todo: Support UI/UX Upgrade (tentative V2.808, cumulative)
Status: DONE locally (V2.808 packaged on Desktop, NOT DEPLOYED); T12 grouped new-request steps NOT done - Plan approved + GO PATCH (John, 9 Nov: "q1 okay goo q2 copy jarvis goo patch na"). Plan: tasks/support-ui-upgrade/plan.md.
Verify commands (all tasks): `php -l` each changed PHP; `node --check` each changed JS; `node --test tasks/support-ui-upgrade/ui.test.mjs`; `php tasks/support-calendar/check.php --group=N` (affected group).

## Phase 0: Foundation
- [x] T01 Baseline, backup, constraints (S)
  - Acceptance: hashes of all cumulative files recorded vs V2.804-807 packages; backup `_codex_backups/V2_808_Support_UI_Upgrade_20261109/`; `tasks/support-ui-upgrade/CONSTRAINTS.md` written (agent-skills:constraints: a11y AA, no-JS fallback, privacy, no weakened checks, asset scope, footprint).
  - Verify: baseline.json saved; constraints file lists measurable thresholds.
- [x] T02 RED tests (M) - check.php groups + ui.test.mjs + render.php
  - Acceptance: new assertions for every spec success criterion exist and FAIL for the right reason; existing 147 assertions still pass.
  - Verify: red-1/2/3.json + node output saved.

## Phase 1: support-ui-kit
- [x] T03 Status/stage map + `ss_chip` + CSS tokens (S) - helpers/system_support.php, assets/support_ui.css
  - Acceptance: every status/stage -> class+icon+label; unknown -> "Unknown"; contrast >= 4.5:1.
- [x] T04 Drawer/bottom sheet, toast, skeleton, empty state (M) - assets/support_calendar.js, support_ui.css
  - Acceptance: focus trap/return/Esc pure helpers pass node tests; reduced-motion respected; no-JS identical content.
### Checkpoint A: tests green for T03-T04, build:support clean, scope check passes.

## Phase 2: support-calendar-interact + support-work-detail
- [x] T05 Grid visuals: today marker, colored chips, +N more, weekend/past shading (S)
- [x] T06 Day panel drawer + in-place nav/skeleton/pushState/back (M)
  - Acceptance: any fetch error -> normal navigation; URL shareable.
- [x] T07 Filter chip bar + Department dropdown (published only) (S) - helpers/support_calendar.php
  - Acceptance: drafts/private departments never listed; filters in URL only.
- [x] T08 Date range select (drag/Shift+click/Shift+arrows) + keyboard shortcuts + help (M)
  - Acceptance: range lands on intake with exact start/end; past dates rejected; shortcuts off while typing.
- [x] T09 Gantt Day/Week/Month zoom + list toggle (S)
- [x] T10 Work detail drawer + stage stepper + evidence timeline + updates timeline (M)
  - Acceptance: real counts only; unknown evidence = "Unknown"; owner-only edit button; escaping.
### Checkpoint B: groups 1-3 + node green; first Edge screenshots desktop/phone reviewed then deleted.

## Phase 3: support-tickets-ux + support-dashboard
- [x] T11 Tabs (single New Request) + lists chips/search/status filter/mobile cards (M) - system_support.php, support_ui.css, support_calendar.js
- [~] T12 (stepper/chat/chips/inline styles DONE; grouped new-request steps NOT done) Ticket detail stepper + chat conversation + grouped new request form + inline styles removed (M)
  - Acceptance: existing submit/reply/upload retry assertions unchanged and green.
- [x] T13 (Option A chosen by John) Dashboard aggregates helper Monthly/Quarterly/Yearly (S) - helpers/system_support.php
  - Acceptance: totals = raw counts; future excluded; zeros kept; operator-only; bound params.
- [x] T14 Dashboard panels on Charges engine + per-panel period + Download Report on Overview + KPI strip (M) (+ dashboard_prefs.php if Q1 yes)
### Checkpoint C: all groups + node green; screenshots of dashboard/tickets reviewed then deleted.

## Phase 4: support-editor-ux
- [x] T15 Action-first editor + sections + live preview (M)
  - Acceptance: full-form POST still saves as today; preview escapes HTML; server Preview->Confirm kept.
- [x] T16 Inline ticket search fragment + chips synced to request_ids[] (S)
  - Acceptance: no navigation, form values preserved; owner-visible tickets only.

## Phase 5: Finish
- [x] T17 agent-skills:constraints diff check + agent-skills:code-simplify pass (S)
  - Acceptance: no weakened checks/suppressions; simplifications keep all tests green.
- [x] T18 Full GREEN: 3 groups + node + php -l + node --check + build:support scope + Edge desktop/phone screenshots (then deleted) (S)
- [x] T19 Cumulative package `PATCH_V2_808_Support_UI_Upgrade` folder + ZIP on Desktop: all runtime files since V2.803, SQL missing-only + read-only pre-checks, Filipino README (upload order, V2.803 before-hashes, rollback), MANIFEST with SHA-256 (M)
  - Acceptance: ZIP forward-slash paths, hashes = local, every asset `?v=2.808`.
- [x] T20 Continuity: NEXT.md, patch-history, Graphify scoped refresh (XS)
### Checkpoint D: John reviews README, uploads, tests live.
