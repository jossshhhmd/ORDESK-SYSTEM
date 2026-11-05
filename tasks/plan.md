# Plan: Audit Dashboard - remove summary bar + fix Quarterly checks
1. Reproduce Q-check bug: headless DOM check (jsdom/playwright, ordesk_ro=1) clicking Q1..Q4 in each panel; find which handler/re-render breaks. Verify: failing check captured.
2. Fix root cause once in shared picker code (js:676 / change handler / .gchk CSS). Verify: check passes for all 5 panels.
3. Move picker into KPI card header as compact Period popover (spec v3): wrap the KPI cards in one card with a slim header, mount `buildPer()` output in a `<details class="gopt">` button, delete the `#acalPerBar` section and bar CSS, add popover CSS reusing `.csw/.gchk`. Keep `PERS.kpi` and the syncContext row. Verify: no bar above cards, popover switches Monthly/Quarterly/Yearly, cards update, mobile width OK.
4. Run `php -l audit_calendar.php helpers/audit_calendar.php`, `node period.test.js`; update NEXT.md checkpoint.
Files: assets/audit_calendar.js, assets/audit_calendar.css, audit_calendar.php. Risk: saved `acal_rep_period2.kpi` in localStorage is ignored harmlessly.

## Plan: Mobile sidebar overlay (5 Nov 2026, Codex; spec approved, plan pending review)
- Spec: `.work/mobile_sidebar_overlay_spec/SPEC.md`; V2.780 local/package baseline, hosting unverified.
- Dependency: existing sidebar mobile open state -> backdrop and sidebar stacking -> notification layers. Single frontend slice; no backend, schema or permission change; no parallel work needed.
- Back up `sidebar.php`; preserve its existing changes. Inside its mobile media query, ensure backdrop is above notification root/panel/toasts and sidebar above backdrop, with mobile sidebar `z-index` important so the existing important rule cannot override it. Keep desktop stacking and closed-menu notification behavior.
- Check same-pattern overlays and stacking contexts; inspect diff, run `C:\xampp\php\php.exe -l sidebar.php`. Up to three acceptance scenarios: menu interaction; dismiss and notifications; desktop. Phone/browser checks remain owner acceptance under project no-browser rule.
- Risk: other page-level stacking contexts or live baseline may differ; do not claim actual device/live success. Package changed file only with sentinel and verified prerequisite hashes, per project delivery rules.
- Checkpoint: plan approval before task execution; backup, patch, lint and packaging sequential.
