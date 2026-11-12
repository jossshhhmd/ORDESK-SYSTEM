# Todo: On-site assignment form

- [x] T0 John approves migration columns + PMBBD-WH code (blocking for T1 file only)
- [x] T1 Write migrations/V2_8xx_audit_cal_onsite_visit.sql (not run). Files: migrations/. Verify: file reviewed.
- [x] T2 Widen `acal_branch_suggestions()` to the catalog + PMBBD-WH, with group. Files: helpers/audit_calendar.php. Verify: php -l.
- [x] T3 Server save: reason, checklist, times validation + column guard. Files: audit_calendar.php, helpers/audit_calendar.php. Verify: php -l + task check.
- [x] T4 JS: shared header/tabs, When-first order, locked Location combobox, Reason + Checklist, rename Branch code to Location code. Files: assets/audit_calendar.js (+css if needed). Verify: node --check.
- [x] T5 Show times/reason/checklist on card, preview, review. Files: JS, helpers. Verify: task check.
- [x] T6 New test group (tab labels equal, location lock, reason/checklist round trip, old rows). Files: tasks/general-audit-calendar/instructions.test.php.
- [x] T7 Batch checks once, constraints, simplify, vault NEXT.md update (after status change only).
