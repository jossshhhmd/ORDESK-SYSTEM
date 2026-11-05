# Calendar privacy and schedule counts — implementation plan

Approved by John 5 November 2026; local implementation only. Existing tasks/plan.md retained.

1. Inspect Calendar renderers, date drawer and focused staff routing. Hide destination in unopened Month/Week/Agenda/Year including tooltip and accessible labels; show Leave/Rest Day, preserve original detail on date open. Remove staff chip row while preserving URL filters.
2. Schedule Monitoring: show separate linked inventory count and mapped daily activity count under the same selected year/period/search as the destination Calendar. Include RD/Leave; missing daily schema must not look like zero. Do not infer or mutate identities, inventory or KPI counts.
3. Back up changed files; use existing synthetic harness for RED/GREEN. Verify three scenarios: privacy/details and keyboard, filtered identity/counts, missing schema/unchanged inventory. Lint modified PHP/JS, review targeted diff and build non-cumulative backup-first package.

Likely files: assets/audit_calendar.js, audit_calendar.php, possibly CSS; tests in .work. Risks: arbitrary activity text contains destinations; allowlist safe statuses instead of detecting branches, retain safe H.O only if known. Existing 318 unlinked rows remain unresolved. No schema, permission, data, live deployment or browser testing. Hosting baseline must be checked against V2.777.
