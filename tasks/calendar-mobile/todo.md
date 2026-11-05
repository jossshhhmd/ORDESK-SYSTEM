# Audit Calendar mobile tasks — proposed

## 1. Full month and date details
Description: Make the phone Month view show every date, including empty months, and use the existing details for all entries.
- [ ] Phone starts on Month; dates and non-color-only activity counts are accessible, with all entries reachable.
- [ ] Existing desktop display, filters and privacy are retained.
- Verification: focused behavioral test fails before fix and passes after; privacy test; phone visual check only if authorized.
- Dependencies: plan approval and source/caller inspection; backup before edits.
- Likely files: `assets/audit_calendar.js`, `assets/audit_calendar.css`, focused test under `tasks/calendar-mobile/`. Scope: M.

## 2. Responsive controls
Description: Fit the calendar toolbar, views, rail and details to phone and tablet while preserving current actions.
- [ ] Controls wrap, remain readable and keyboard/touch reachable; no clipping or page-level horizontal scroll in target widths.
- [ ] Week, Agenda, Year, date navigation and filters keep their behavior.
- Verification: focused regression checks; rendered width/focus checks only if authorized.
- Dependencies: task 1. Likely files: `assets/audit_calendar.css`, `audit_calendar.php`, possibly `assets/audit_calendar.js`. Scope: M.

## Checkpoint after tasks 1–2
- [ ] Run applicable focused scenarios, JS/PHP syntax and inspect diff; report unverified visual/device checks.
- [ ] Review correctness, simplicity, architecture, security and performance; no unrelated simplification.

## 3. Release preparation
Description: Prepare a latest-only patch after checks and verify the required dependency against the actual baseline.
- [ ] Backups, sentinel, asset version, Filipino README, manifest and forward-slash ZIP follow project rules.
- [ ] No deployment or schema/data/permission changes; report actual checks and limits.
- Verification: package content/hash and lint checks as applicable; no claim of live acceptance.
- Dependencies: tasks 1–2 and checkpoint. Likely files: runtime files actually changed, package README/manifest. Scope: M.
