# Spec: Support Calendar availability and admin banner font

Author: Codex, 9 November 2026
Status: APPROVED by John on 9 November 2026 (approve bro), including clarified scheduling and TDD requirements. Technical Plan approval is next; no runtime implementation authorized yet.

## Assumptions
- John expects a visible calendar on Support Calendar, including when initial setup is incomplete.
- Existing Month/Week navigation and the approved owner-only editing/private ticket rules remain in force.
- The admin acting-as banner should use the existing shared sans-serif font stack, with readable spacing.

## Objective
Keep the calendar recognizable and truthful during unavailable setup, explain the next setup step safely, and make the shared admin banner typography consistent. This is a focused correction to the existing V2.805 screen; no new support capability or redesign.

## Verified findings
- support_calendar.php:87 places the entire calendar behind a successful sc_readiness() result. Failure shows only the setup-unavailable card.
- helpers/support_calendar.php:5-23 checks four tables, required columns, InnoDB engines, two unique indexes, config row id=1, an existing ACTIVE support operator owner and a nonblank public label. Any failure returns null; the screenshot cannot identify which prerequisite failed on hosting.
- The V2.805 SQL deliberately does not seed an owner; deployment README requires deliberate verified owner setup. No production schema/configuration was inspected in this review.
- sidebar.php:1874 styles the shared admin banner without a font-family. The sidebar font at line 1603 applies only to sidebar descendants; the calendar font applies only inside .sc. The banner therefore inherits the document/browser font on this page.
- The screenshot shows the top kicker/header area obscured by the fixed banner. Existing desktop banner clearance targets .main and .admin-control-main, while this screen uses .sc.

## Requirements and success criteria
1. A signed-in user sees the selected Month/Week calendar structure even when setup is unavailable. Navigation remains usable and dates remain accurate.
2. An unavailable calendar states that allocations cannot be loaded and the displayed date grid does not establish availability. Never say "no scheduled work", show fabricated allocations, or interpret failure as an empty loaded schedule. A configured calendar with zero published entries retains its legitimate empty state.
3. Missing setup preserves server-side write restrictions. Do not query missing calendar tables for entries, history, tickets or progress. No draft or private ticket details become public.
4. Ordinary users receive a concise safe explanation and existing support-request route. Setup diagnostics distinguish prerequisites only for an already-authorized support operator; do not expose database errors, account lists, private names or configuration identifiers to ordinary viewers. Query failures remain unavailable rather than being reported as confirmed missing schema.
5. Existing valid setup continues to show real published allocations, filters, day details and safe progress. Owner-only editor behavior remains unchanged.
6. The shared acting-as banner text, pill and buttons use the established Inter/system/Segoe UI/Arial sans-serif stack. Preserve its live color, controls, CSRF forms and effective-session behavior.
7. The Support Calendar heading clears the fixed banner on desktop/mobile with either sidebar width. Preserve current mobile navigation and existing page styling.

## Tech stack
Existing PHP/mysqli, scoped CSS and vanilla JavaScript. No dependency installation or framework upgrade.

## Commands
Run from C:\xampp\htdocs\monitoring_system after a future approved implementation:
```powershell
& 'C:\xampp\php\php.exe' -l support_calendar.php
& 'C:\xampp\php\php.exe' -l helpers/support_calendar.php
& 'C:\xampp\php\php.exe' -l sidebar.php
node --check assets/support_calendar.js
git diff --check -- support_calendar.php helpers/support_calendar.php sidebar.php assets/support_calendar.css assets/support_calendar.js
git diff --stat -- support_calendar.php helpers/support_calendar.php sidebar.php assets/support_calendar.css assets/support_calendar.js
```
Only run applicable syntax checks on changed files. Isolated test runner commands will be fixed in the approved technical Plan after its fixture interface is inspected; no guessed command or production DB test.

## Project structure and likely footprint
- support_calendar.php: availability presentation, navigation, entry-query guards.
- helpers/support_calendar.php: existing readiness boundary; only extend if safe diagnostic differentiation needs it.
- assets/support_calendar.css: scoped unavailable presentation and fixed-banner clearance.
- sidebar.php: shared banner font; limited sweep of the same shared selector and descendants.
- assets/support_calendar.js: inspect consumers; modify only if unavailable navigation requires it.
- tasks/support-calendar/: reuse existing isolated verification approach after inspection.
- This root spec and existing vault task/checkpoint/index: shared continuity.
Exact edits, test command and package dependency/version belong to the next technical Plan.

## Code style
Keep existing helpers, escaping, naming and CRLF; targeted edits only. Example from the current renderer:
```php
<?php if($error): ?>
<div class="sc-alert" role="alert"><?php echo ss_h($error); ?></div>
<?php endif; ?>
```
Reuse sc_window/sc_url and existing markup where suitable; no second date engine or new UI library.

## Testing strategy
At most three isolated groups, once after implementation:
1. Unavailable prerequisites and query errors: visible truthful date grid, safe diagnostics, no unsafe data queries or writes.
2. Valid setup: empty versus published schedule, ordinary effective user versus verified owner, existing private/draft boundaries.
3. Source/syntax checks: shared font coverage, fixed-banner clearance rules, asset caller/version and sentinel, bounded CRLF diff/package paths.
No browser testing under current project instructions. Source checks cannot establish visual acceptance; desktop/phone appearance remains unverified unless John explicitly authorizes it later.

## Boundaries
- Always: preserve validation, login/CSRF/effective identity, escaped output, prepared queries, private projections and fail-closed writes; back up changed files; inspect matching callers; deliver only this patch's files after implementation authorization.
- Ask first: schema/data/owner configuration changes, permission changes, new dependencies or broader redesign. Any live setup must use verified facts and explicit approval; never guess an owner ID.
- Never: deploy/commit, execute migrations, auto-seed ownership, expose raw SQL errors/private tickets, or claim live readiness from the screenshot.

## Open questions and approval gate
- Exact failed live prerequisite remains unknown; it needs read-only hosting evidence before giving a specific SQL/setup repair. This does not block specifying the UI correction.
- No product choice is required beyond approving/correcting the assumptions and criteria above.
- After spec approval: technical Plan, then Tasks, then GO PATCH. Do not implement in the spec-writing turn.

## Owner clarification and TDD requirement - 9 November 2026
John clarified the target: a functioning shared scheduling calendar, where department users can see his commitments across departments and request dates so they can plan. Merely rendering an unavailable/empty date grid is not completion. He explicitly requested test-driven-development before delivery/ZIP.

### Revised success criteria (take precedence over fallback-only interpretations)
- The normal path displays John's real published commitments across departments by default. Department filtering is optional; it must not silently hide other departments' commitments.
- Selecting a calendar day exposes a clear Request schedule action carrying that selected date to the existing support-request form. Preferred-date controls are visible/expanded when opened through this action, with the chosen date retained on validation failure.
- Users submit their own department request with preferred date/range and details. Reuse existing effective-user identity, ticket and private conversation; no duplicate booking store or public exposure of submitted ticket text.
- Assumption retained from the approved intake spec: requested dates are tentative until John confirms and publishes an allocation. Pending requests do not reserve slots or imply confirmation. Users cannot edit John's or another department's commitments.
- Once John publishes the safe department/title/date allocation, other departments can see it in the shared calendar and the requester sees confirmed dates separately from requested dates.
- Setup failure remains truthful and guarded, but delivery must identify the actual missing hosting prerequisite before claiming the live calendar is working. A source-only fallback fix cannot establish this. Provide a safe read-only prerequisite checklist/diagnostic; repair owner/schema/data only with verified facts and explicit authorization.
- Include the shared banner font and header clearance corrections already specified above.

### TDD delivery contract
Before runtime changes, inspect and reuse the existing isolated Support Calendar test runner. Add a behavior regression that fails for the reported unavailable-calendar/date-request path, confirm RED for the intended reason, then implement and confirm GREEN. Reuse the existing support fixture suite for regressions; cap verification at three grouped scenarios under project rules:
1. Truthful unavailable grid/readiness, valid empty calendar and real cross-department published commitments; no private/draft leak.
2. Select date -> request preference -> owner-confirmed allocation -> public schedule/requester confirmed dates; unauthorized edits remain rejected and failed input remains available.
3. Shared banner font/clearance source checks plus applicable syntax, scoped diff and package integrity checks.
Record failures and passing evidence before producing the final ZIP; do not label source checks as browser/hosting proof. No browser tests, production DB changes or deployment are authorized by requesting TDD.

Likely additional inspected/editable footprint: system_support.php for calendar-origin preferred-date form visibility/retention, plus existing support test fixtures. Exact files and executable test commands belong to the technical Plan. No new schema or permission policy is proposed.

Gate: this clarification revises the draft success criteria. Request approval of the revised spec before technical Plan; do not start implementation or package a fix in this spec-writing turn.
## Approval recorded - 9 November 2026
John approved the revised spec. Canonical correction Plan: tasks/support-calendar-availability-font/plan.md (draft). Prior draft-gate wording above is historical. Existing V2.805 specs/implementation remain the baseline; this correction does not authorize live schema/owner changes or deployment.

## V2.806 Support Calendar correction delivered - 9 November 2026, Codex
John approved the revised spec, technical Plan and final Tasks/GO PATCH (approve jarvvis). Main implemented and Desktop packaged PATCH_V2_806_Support_Calendar_Fix, LOCAL VERIFIED / NOT DEPLOYED. Canonical scope: SPEC-support-calendar-availability-font.md; tasks/support-calendar-availability-font/plan.md and todo.md.
Five runtime files only: support_calendar.php, helpers/support_calendar.php, system_support.php, sidebar.php, assets/support_calendar.css. Actual Month/Week date grid survives unavailable setup; truthful failed-load versus empty state; selected-day Request schedule with open, strictly validated/recovered preferred dates; existing cross-department public commitments and owner-confirmed allocation/private-ticket guards retained; safe operator-only readiness reasons, shared sans-serif banner and scoped heading/sidebar clearance. No new JS/dependency/schema/permission/owner/data changes.
TDD RED reproduced missing grid, collapsed selected-date controls and failed load appearing empty before runtime edits. GREEN: 114 isolated MariaDB assertions (36/39/39), real helpers and rendered PHP fragments; groups 1-2 revision fc487353, group 3 c3c22722 after CSS line-ending normalization. Test harness extraction/date issues were corrected before GREEN. PHP lint (4 runtime + runner), 4 inline JS syntax checks, scoped diff review, original PHP CRLF/CSS LF and package bytes/hashes/7 forward-slash ZIP entries PASS. Backup _codex_backups/V2_806_Support_Calendar_Fix_20261109/; evidence .work/support_calendar_fix_20261109/verification.json and patch.diff.
Desktop folder+ZIP contains 5 runtime files plus Filipino README.txt/MANIFEST.json. Requires V2.805 FINAL exact before hashes and existing workflow/calendar prerequisites; all five local runtime baselines matched V2.805 FINAL. No new SQL; read-only hosting prerequisite checklist supplied. No deployment/commit, application/live DB reads/writes, browser/HTTP/phone tests, real owner selection or hosting baseline/functional acceptance. Exact live missing prerequisite remains UNKNOWN; visible date grid does not repair absent hosting schema/config or prove availability. Next owner checks baseline, uploads manually and reports safe operator setup reason/read-only evidence to resolve live blocker; then verifies actual request/publication flow. V2.803 remains last explicit working-live acceptance; newer screenshot is issue evidence, not acceptance. Graphify actual freshness/export result: .work/support_calendar_fix_20261109/continuity-result.json; never infer freshness from this note.
