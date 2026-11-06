# Tasks: Records personal branch visit counts

6 November 2026 — Codex.
Spec and technical plan: APPROVED by John. This task checklist: FOR REVIEW.
Implementation has not started. Main agent only. No browser testing, deploy, commit, deletion, SQL or permission changes.

## 1. Personal visit data and aggregation
- [ ] Read exact targets/callers; capture baseline hashes and back up existing targets before editing. Reuse effective af_identity and prepared aper_query; do not alter identity/access rules.
- [ ] Add the bounded read for visible Records branch/period windows, independent of status filters/pagination/imported year. Select only own physical assignment rows and minimal legacy-ambiguity evidence.
- [ ] Aggregate distinct normalized branch/start dates, retain source ids, count multi-day inventory once after end < today, allocate by actual start date, and return totals/latest/date rows plus explicit availability.
- [ ] Add synthetic tests for counting, periods and personal identity/availability; never match historical names or turn a read failure into zero.
  - Files: helpers/audit_calendar.php; tasks/calendar-branch-visits/visits.test.php.
  - Acceptance: same-day records deduplicate; reporting/other staff do not count; future/ongoing/invalid/reversed dates exclude; incomplete linkage/source reads yield Unavailable; existing KPI helper behavior unchanged.
  - Verify: PHP syntax; focused synthetic tests in the three groups below; prepared query values and bounded source scope reviewed.

## 2. Readable Records card UI
- [ ] Read/back up existing files; resolve personal identity once for an open Records panel and render the approved count, explicit period, secondary context and latest date. Preserve other workspace views and existing report statuses.
- [ ] Add native View visit dates with deduplicated dates/source ids, honest schedule-based scope note, zero and unavailable states. Extend existing Alpine bulk expand/collapse to cover the new disclosure.
- [ ] Apply Frontend UI Engineering with the existing Tailwind/daisyUI/Alpine stack: project tokens, compact hierarchy, wrapping/stacked phone layout, 44px disclosure target and visible focus. No new dependencies or client data fetch.
- [ ] Update existing panel test fixtures/contracts, retain old assertions, compile scoped CSS, bump its caller version and add the assigned patch sentinel. Confirm the build leaves Alpine/lockfile/license byte-identical.
  - Files: audit_calendar.php; tools/calendar-kpi-ui/input.css; assets/audit_calendar_kpi_ui.css; tasks/calendar-kpi-ui/ui.test.php; tasks/calendar-kpi-ui/ui.test.cjs.
  - Acceptance: counts readable without expansion; historical periods explicit; date details accessible through native controls without JS; Calendar/Schedule Monitoring behavior unchanged; output escaped; no private dataset in page source.
  - Verify: PHP/JS syntax, static render/CSS/handler assertions and existing detail/cadence regressions under the three groups below. No visual, keyboard-device or screen-reader claims from static tests.

## 3. Review, scoped package and shared continuity
- [ ] Sweep the approved caller/style/handler/fixture patterns once; review every changed diff and line endings. Fix only directly related small issues; list auth/schema/data or large findings without changing them.
- [ ] Run the commands in the approved plan, grouped below, once. Repeat only for a correction/new unresolved failure. Record actual passes, failures and unverified limits.
- [ ] Select a free patch version; stage exactly the expected three runtime files, Filipino README and hash manifest in a new Desktop folder/forward-slash ZIP. No cumulative files. Require V2.791-compatible exact before/dependency hashes and stop on owner baseline mismatch.
- [ ] Verify ZIP paths/hashes and runtime file list; document owner source/sentinel/cache-bump/manual-upload verification and rollback from backups. No automatic deploy or commit.
- [ ] Mark completed checklist items using evidence, update the spec/plan as necessary, shared task note/NEXT/index, selected-note scope and current-session semantic extraction; run scoped Graphify refresh/export.
  - Files: this todo; scoped delivery script/README/manifest and final task receipt; shared vault task/checkpoint/index notes. Runtime changes only if an actual verification failure requires correction within approved scope.
  - Acceptance: reviewable local package with no SQL; known limits explicit; latest application version advances only after actual patch work, with local versus live state recorded honestly.
  - Verify: syntax/diff checks, archive path/CRC/hash checks and source/semantic freshness receipt. Hosting/browser/device/real-DB acceptance stays unverified.

## Maximum three scenario groups for the whole patch
1. Visit identity: same-day duplicate companies/source ids, distinct repeat dates, continuous multi-day inventory and stable team KPI totals.
2. Periods/scope: current and historical month/quarter/year boundaries, import-label mismatch, invalid/reversed/future/ongoing dates, zero state and filter/page independence.
3. Security/rendering: own physical versus reporting/other staff, Admin acting as effective user, ambiguous/missing linkage and source failure, escaping, native details/bulk/focus compatibility and existing regressions.

## Approval boundary and known limits
Approve this checklist to authorize the scoped implementation above. Use Frontend UI Engineering plus Tailwind/daisyUI/Alpine as John requested; no framework installation is needed. Current Records access restrictions remain unchanged. Recorded inventory schedules do not certify physical attendance; historical linkage gaps may show Unavailable. Browser/device/real DB/hosting checks are not authorized here.
