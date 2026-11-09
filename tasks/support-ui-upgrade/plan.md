# Implementation Plan: Support UI/UX Upgrade (tentative V2.808, cumulative)

Status: APPROVED + GO PATCH (John, 9 Nov 2026). Q1 yes (operator-gated dashboard_prefs allowlist), Q2 yes.
Sources: CAPABILITY-MAP-support-ui-upgrade.md (shared stack/commands/style/testing/boundaries) + SPEC-support-{ui-kit,calendar-interact,work-detail,tickets-ux,dashboard,editor-ux}.md.
Build skills (John, 9 Nov): agent-skills build (incremental) + test (TDD RED->GREEN) + constraints + code-simplify. Main session only; no subagents unless a task proves multi-file risky.

## Overview
One upgrade, six modules, delivered as ONE cumulative live-upload patch from the V2.803 live baseline (includes V2.804-V2.807 + this upgrade + missing-only SQL), fully tested locally first.

## Baseline (verified 9 Nov)
Local runtime files equal the latest packages: 7 Support files = V2.807 package; sidebar.php = V2.806; system_support_file.php + helpers/live_notifications.php = V2.805 FINAL. Audit V2.804 files are re-hashed in T01.

## Architecture decisions
- AD1 Progressive enhancement: PHP renders full pages exactly like today; JS (`data-sc-*` hooks) adds drawer, in-place swap, range select, keyboard, live preview. Every JS feature falls back to existing links/forms.
- AD2 In-place navigation = fetch the same PHP page (`X-Requested-With: fetch`), take the `[data-sc-region]` element, swap it. No new JSON endpoint, no new controller.
- AD3 One status/stage map in `helpers/system_support.php` (`ss_chip(kind, value)`) + CSS custom properties in `assets/support_ui.css`. Every page uses it.
- AD4 Drawer = one JS function `scDrawer(open|close)` over server-rendered `<section>` content (same fragment as no-JS section), focus trap + return focus.
- AD5 Support Dashboard reuses the existing Charges/dashboard engine files unchanged (`charges_*`, `dashboard_prefs.js`, `dashboard_report_export.js`, `dashboard_options_compact.*`); aggregates come from a new read-only helper function with bound parameters.
- AD6 Pure JS logic (range select, focus grid, field visibility map, chip sync, period buckets) lives in small functions exported for node's built-in test runner (`node --test`, no install).
- AD7 Visual check without login or DB writes: a local render script builds each page from isolated fixtures into static HTML in the session scratchpad; installed Edge headless screenshots it at 1440px and 390px; files deleted after review. No downloads, no installs.
- AD8 Assets overwrite the same names and bump `?v=2.808`; build via existing `npm.cmd --prefix tools/calendar-kpi-ui run build:support` (no new packages).

## Files (expected footprint)
Upgrade: support_calendar.php, system_support.php, helpers/support_calendar.php, helpers/system_support.php, assets/support_calendar.css, assets/support_calendar.js, assets/support_ui.css (+ dashboard_prefs.php only if Q1 = yes).
Tests: tasks/support-calendar/check.php (extend, 3 groups), tasks/support-ui-upgrade/ui.test.mjs (new), tasks/support-ui-upgrade/render.php (new, local-only visual harness, not shipped).
Cumulative package adds unchanged-by-us V2.804-V2.807 files: audit_calendar.php, assets/audit_calendar.css|js, audit_calendar_kpi_ui.css, audit_field_operations.js, helpers/audit_calendar*.php (4), audit_field_operations.php, audit_field_view.php, audit_personnel.php, sidebar.php, system_support_file.php, helpers/live_notifications.php, assets/support_gantt.min.js + LICENSE, and SQL: audit_calendar_assignment_instructions.sql (owner reports already imported), system_support_workflow_create.sql, system_support_workflow_upgrade.sql, system_support_calendar_create.sql (missing-only, run in README order).

## Task list (details + acceptance in todo.md)
Phase 0 Foundation: T01 baseline/backup/constraints, T02 RED tests
Phase 1 ui-kit: T03 status map + chips, T04 drawer/toast/skeleton/empty
- Checkpoint A
Phase 2 Calendar + detail: T05 grid visuals, T06 day drawer + in-place nav, T07 filter chip bar, T08 range select + keyboard, T09 Gantt zoom/list toggle, T10 work detail drawer + steppers
- Checkpoint B (first Edge screenshots)
Phase 3 Tickets + dashboard: T11 tabs + lists, T12 ticket detail + new request, T13 dashboard aggregates, T14 dashboard panels
- Checkpoint C
Phase 4 Editor: T15 action-first + live preview, T16 inline ticket search chips
Phase 5 Finish: T17 constraints + code-simplify, T18 full GREEN + visual, T19 cumulative package, T20 continuity
- Checkpoint D: John reviews package README

## Risks and mitigations
| Risk | Impact | Mitigation |
|---|---|---|
| Live has only V2.803; V2.804-807 SQL may be partly missing | High | Missing-only SQL in README order + read-only pre-check queries; app already shows "setup unavailable" safely |
| Charges engine coupled to Charges data shape | High | T13/T14 early in Phase 3; adapter feeds the engine its existing data shape; if impossible, stop and ask (no engine fork) |
| In-place swap breaks scripts or focus | Med | Swap only `[data-sc-region]`; re-init hooks; fallback to full navigation on any error |
| Cumulative package overwrites newer live edits | Med | README lists V2.803 before-hashes per file; John compares before upload |
| Large patch, many changes | Med | Thin slices; tests after each task; checkpoints |
| Edge headless screenshot needs logged-in page | Low | AD7 static fixture render, no login/DB |

## Decisions (9 Nov)
- Q2 APPROVED (John: "oo ganyan gusto ko") - shared engine localStorage cache allowed on Support Dashboard only.
- Q1 Claude recommends YES (operator-gated allowlist entry, no schema); awaiting John's confirmation with GO PATCH.

## Open questions (original wording)
- Q1 Support Dashboard Graph Options saving: allow adding `system_support` to the preferences endpoint allowlist in `dashboard_prefs.php`, gated to support operators (no schema change, existing table)? It is a small access-rule change, so I'm asking. If no, panel settings reset on reload (period default Monthly/All).
- Q2 The shared dashboard engine keeps a few KB settings cache in browser localStorage (same as Charges/Audit dashboards). OK to keep that shared behavior for the Support Dashboard only? (Calendar features use none.)
