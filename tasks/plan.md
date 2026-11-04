# Plan: Audit Dashboard - remove summary bar + fix Quarterly checks
1. Reproduce Q-check bug: headless DOM check (jsdom/playwright, ordesk_ro=1) clicking Q1..Q4 in each panel; find which handler/re-render breaks. Verify: failing check captured.
2. Fix root cause once in shared picker code (js:676 / change handler / .gchk CSS). Verify: check passes for all 5 panels.
3. Move picker into KPI card header as compact Period popover (spec v3): wrap the KPI cards in one card with a slim header, mount `buildPer()` output in a `<details class="gopt">` button, delete the `#acalPerBar` section and bar CSS, add popover CSS reusing `.csw/.gchk`. Keep `PERS.kpi` and the syncContext row. Verify: no bar above cards, popover switches Monthly/Quarterly/Yearly, cards update, mobile width OK.
4. Run `php -l audit_calendar.php helpers/audit_calendar.php`, `node period.test.js`; update NEXT.md checkpoint.
Files: assets/audit_calendar.js, assets/audit_calendar.css, audit_calendar.php. Risk: saved `acal_rep_period2.kpi` in localStorage is ignored harmlessly.
