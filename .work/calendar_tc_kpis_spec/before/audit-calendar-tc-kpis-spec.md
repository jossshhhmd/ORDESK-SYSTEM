---
tags: [plan, spec, audit-calendar, tc]
status: spec drafted 4 Nov 2026 - NOT approved, no code changed
---
# Audit Calendar - TC view cleanup + TC KPIs (spec, awaiting approval)
Full spec: repo `.work/staff_calendar_v2765/SPEC-tc-cleanup-draft-v1.md` (root SPEC.md belongs to the Dashboard period-picker task).

## Request (John, from Team Coordinator, 4 Nov 2026)
- Schedule Monitoring: remove the staff chip row (names with counts under the blue banner). TC clicks View assignments on a person and sees only that person's schedule. Keep the banner + All staff button.
- Replace the 6 KPI cards with 4 TC KPIs on Calendar, Schedule Monitoring and Records (same strip everywhere; Dashboard report workspace untouched): Visited Branch, Remaining Branch for visit, Submitted Report (initial), Final/Close Report.

## Decisions
- Count distinct branches. Visited = count day passed. Remaining = planned + not yet scheduled, with sub-text "N planned - N not yet scheduled".
- Submitted (initial) = all slots with report_submitted_at (incl. later closed) - default, John to confirm with TC. One line in acal_kpis().
- No schema change. English-only UI. Bump asset ?v= (stale cache bit V2.765).

## Status
Spec only. Waiting for John's "approve" -> then plan -> build.
