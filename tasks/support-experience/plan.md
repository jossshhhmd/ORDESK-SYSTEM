# Plan: Support Calendar experience, dated intake and Gantt

Author: Codex. Date: 9 November 2026. Status: APPROVED by John on 9 November 2026 ("approve bro"). Final Tasks/GO PATCH approved; local delivery complete, live acceptance pending.
John approved CAPABILITY-MAP-support-experience.md, then approved SPEC-support-calendar-experience.md, SPEC-support-intake-experience.md and SPEC-support-progress-gantt.md ("approve bro"). No Tasks/GO PATCH yet.
This task-specific location follows existing project convention; tasks/plan.md and tasks/todo.md contain unrelated pending work and will not be overwritten. Final checklist target (DRAFT; Tasks/GO PATCH pending): tasks/support-experience/todo.md. Main agent only, sequential execution; no delegation.

## Goal and dependencies
One integrated local delivery: usable framework-based Support UI, exact selected-date request/recovery and a read-only published-work Gantt. Existing V2.806 calendar/workflow is the proposed source baseline, not a confirmed hosting baseline. Recheck current checkpoint/version and before hashes at implementation; do not overwrite unrelated changes. No schema, data, account/owner selection, permission membership, payments, deployment or commit.

Dependency order: baseline/isolation + RED evidence -> scoped framework build -> selected-day calendar -> dated request/return -> bounded public Gantt -> GREEN/syntax/source review -> exact-file delivery. Each slice leaves ordinary requests and no-JS navigation usable. Existing owner confirmation/publication/overlap/history logic is retained.

## Exact planned source footprint
| File | Purpose |
|---|---|
| support_calendar.php | Scoped components, accessible day panel, fallback links, Gantt view and safe chart/list projection; cache bumps/sentinel |
| system_support.php | Framework intake/navigation, visible dates/errors, date/context recovery and success/return routing; cache bumps/sentinel |
| helpers/system_support.php | Small pure allowlisted date/return-context helpers shared by both callers; keep context outside durable business payload/hash |
| helpers/support_calendar.php | Bounded Gantt read/projection using existing public fields and stage meanings; no mutation/readiness-policy changes |
| assets/support_calendar.js | Day selection enhancement, unified dirty guard, form feedback, read-only Gantt initialization and fallback |
| assets/support_calendar.css | Support-only layout, banner clearance, focus/mobile states and component tokens; preserve original LF |
| tools/calendar-kpi-ui/package.json and package-lock.json | Add exact frappe-gantt pin and build:support script; preserve existing build/audit dependencies |
| tools/calendar-kpi-ui/support-input.css | New scoped Tailwind/daisyUI entry scanning Support source only; no Preflight/global theme |
| tools/calendar-kpi-ui/build-support.cjs | New dedicated build using existing installed CLI; copy pinned Gantt/license; verify required distribution files and scope CSS |
| assets/support_ui.css | New generated scoped framework/Gantt stylesheet; no audit CSS output changes |
| assets/support_gantt.min.js | New locally copied pinned UMD distribution; retain notices, no manual minification rewrite |
| assets/support_gantt_LICENSE.txt | New complete upstream MIT notice |
| tasks/support-calendar/check.php | Extend existing isolated fixture/source renderer; preserve existing assertions and fixture isolation |

Reuse assets/calendar_kpi_alpine.min.js as the existing pinned local Alpine asset; do not rebuild or ship it unless baseline verification proves it absent (report that dependency before delivery). No sidebar.php change planned: existing shared banner font fix stays, and Support clearance is scoped in CSS. No new API/controller/migration. If runtime inspection proves any extra file essential, amend this Plan before broadening the patch.

## 1. Framework and library decisions
Reuse installed Tailwind 4.3.4/daisyUI 5.7.50/Alpine 3.17.5. New build:support must leave existing build, input.css and audit_calendar_kpi_ui.css unchanged. Scope prefixed utilities and daisyUI components to existing .sc and .ss-main roots; include buttons/cards/inputs/selects/textarea/badges/alerts only as needed. Preserve actual ORDESK shell, color/type/44px controls, closed filters and owner editor.

Pin frappe-gantt 1.2.2. Read-only npm metadata check confirmed version, MIT and integrity on 9 November 2026: sha512-1+uPNRa92LBIeKiZCVhJMiGIifJk5ONaoerXI8eBREXWRZGGoTJR5ATpMpsnAQcyBA6Gnq5wIht4eL+e4eHMBA==. No package installed during planning. Official current source/docs support readonly/date/progress controls, popup suppression and inclusive date endings. Exact downloaded 1.2.2 artifacts must be checked against lock integrity and required options/source before integration; master-source review is not a pinned-artifact verification claim.

Use readonly=true, readonly_dates=true, readonly_progress=true, move_dependencies=false, show_expected_progress=false and popup returning false. Hide progress graphics; no invented numeric completion label. Empty dependency arrays and no callbacks that save dates/status. Chart bar selection maps a numeric local ID to an existing safe detail link; semantic server-rendered list is the keyboard/mobile/no-JS primary alternative. Render safe titles as text; upstream current bar code uses innerHTML, so encode &, <, >, quotes at the chart adapter boundary and test hostile SVG/HTML labels. JSON uses explicit fields plus JSON_HEX_TAG/AMP/APOS/QUOT and exception handling.

Build locally hosted assets only; preserve MIT license. Scope vendor CSS under #support-gantt using the existing CSS compiler; vendor root theme variables must become container-scoped tokens. Fail the build if global root/body theme/reset selectors escape into output or required dist files/options differ. No global vendor CSS import. No-JS/library failure leaves a useful list and explicit timeline-unavailable state. A library incompatibility blocks Gantt integration for a reviewed Plan amendment, not a silent replacement or skipped feature.

## 2. Calendar selection and frontend behavior
Keep view=month|week for sc_window; use a separate validated display=calendar|gantt parameter, avoiding invalid sc_window('gantt'). Preserve date/day/department/stage; gantt_page is validated separately and reset when filters/period change. Owner edit/create/ticket parameters are never part of requester return context.

Calendar real date links target #day-list with allowlisted sc_url state. JS intercepts only eligible same-origin unmodified day clicks, using the same server-rendered page to fetch/replace the selected-day panel and update selected cell/URL after a successful response. No new endpoint or parallel client-side lifecycle. Abort superseded selection requests or ignore stale responses. On error use the real link or visible retry; never overwrite the existing panel with empty results. Browser back/forward restores selected context. Initial selection and keyboard activation reveal/focus the dated panel without stealing focus during unrelated edits. Preserve the existing owner dirty/discard guard before navigation or fetch and existing beforeunload behavior.

Responsive layout puts selected-day action within immediate reach; phone retains readable seven-day grid and full labels in the selected-day list. Fixed banner clearance, scroll margins, sidebar collapse and wrapped controls use current shell classes. No page-wide overflow. Historical-day selection shows a clear message and separately labeled action for today; it never silently substitutes a preferred date.

## 3. Dated intake, recovery and safe return
Implement pure ss-prefixed context helpers in helpers/system_support.php; verify names with rg before adding them. Accept only scalar date/day (strict ISO), view month|week, display calendar|gantt and bounded existing department/stage filters. Invalid context uses a fixed local calendar fallback; arbitrary URLs/hostnames, unknown modes, arrays and editor/request IDs cannot become a redirect target. Do not accept a client requester ID.

Initial valid preferred_date sets both start/end only when no recovered create-request draft exists. Recovered dates, including intentionally empty values, win. Malformed/impossible/past URL dates show a recoverable form error without breaking ordinary optional-date requests. Reuse ss_preferences for POST validation and Asia/Manila today. Preserve confirmed-date behavior.

Carry normalized return context in create-form hidden fields, failure draft and PRG URLs, outside ss_command_fields business payload/hash and outside DB storage. Revalidate each boundary. Existing success routing remains authorized ticket detail with receipt/requested dates and a contextual Back to calendar link. A failed save remains mode=new with its safe draft/error/context. Successful creation clears stale draft as before; navigation context cannot affect token idempotency. No same-token duplicate or auto-booking. Warn on explicit discard; explain file reselection when existing staging cannot recover it. Pending-submit UI must not disable successful controls or prevent same-token recovery after failure.

## 4. Gantt query, grouping and public projection
Add a Gantt-specific read helper; keep Month/Week sc_list_range callers and owner draft editor unchanged. Enforce the existing <=42-day window, strict stage allowlist and publication_state IN (PUBLISHED,CANCELLED), even for the owner in Gantt. Query total matching rows then stable date/id page with LIMIT 25 and validated/clamped page. Stage predicate applies before LIMIT and COUNT; do not filter a fetched page and report a false total.

Derive stage counts with grouped SQL (at most the existing status/stage categories per displayed entry) rather than fetching every child/ticket row. Reuse sc_progress labels for each distinct status and multiply by grouped count; no new lifecycle mapping. Focus counts use the same published-child semantics as sc_entry_progress, labeled as published child counts; work uses its linked statuses or explicit standalone fallback. Never aggregate page-only child counts as full project progress. This new read helper is isolated; do not refactor unrelated existing range queries.

Get only published parent public ID/title needed for displayed rows, even when outside the page/filter/window; absent/private parent becomes ungrouped work, with no leaked ID/title. Parent labels are context headings, not fake scheduled rows. List shows 'Showing X-Y of N matching allocations'; a group split across pages is labeled partial. No global project-completion total. On Gantt page, avoid calling unbounded sc_list_range merely to populate a hidden grid: compute selected-day items separately with the same bounded read contract. Existing calendar-mode range behavior is outside this optimization scope.

Browser payload contains the current page's allowlisted public entry fields/progress only; fetch blocker/next step/evidence through existing safe detail/history path on selection, preserving correction/cancellation rules. Do not preload private tickets/history, drafts or owner editor data. Server-rendered list and chart use identical rows. Cancelled bars have explicit cancelled styling/text. Use clipped render dates within from/to, retain original dates for labels/detail and mark continuations. Chart date-only parsing uses local civil components; Today comes from server Manila date. Cap rendered dates to the window with finite padding, internal scroll, reduced motion and safe list fallback. Verify inclusive one-day/cross-month ranges without UTC ISO conversion.

## Verification, sweep and commands
Back up every existing changed file, preserve CRLF PHP/JS and LF CSS, review targeted diff/stat. Before runtime edits, extend isolated tests to capture RED for selected-day handoff, start/end prefill and missing bounded Gantt projection. Keep original regression assertions. Adjust fragment renderer deliberately for changed markup/state; do not add production test bypasses or include application DB/bootstrap.

Three groups only: (1) selection/date/allowlisted return/error recovery and same-token submit; (2) missing/load-failed/empty states, effective-user privacy/owner confirmation and direct GET/POST guards; (3) paginated/filter-consistent Gantt, grouped/mixed/cancelled progress, malicious labels, inclusive dates and no-JS list/scoped assets. Keep existing group membership where practical; append related assertions without duplicating the suite. RED then final GREEN once per group; rerun affected checks only after changes/failures. No browser/UI automation or actual app/live DB access. Fixture DB/storage are explicitly isolated.

After final Tasks/GO PATCH, planned commands (not run during planning):
```powershell
npm.cmd --prefix tools/calendar-kpi-ui install --save-exact frappe-gantt@1.2.2 --ignore-scripts --no-audit --no-fund --cache ../../.work/npm-cache
npm.cmd --prefix tools/calendar-kpi-ui run build:support
& 'C:\xampp\php\php.exe' -l support_calendar.php
& 'C:\xampp\php\php.exe' -l system_support.php
& 'C:\xampp\php\php.exe' -l helpers/system_support.php
& 'C:\xampp\php\php.exe' -l helpers/support_calendar.php
& 'C:\xampp\php\php.exe' -l tasks/support-calendar/check.php
node --check assets/support_calendar.js
node --check tools/calendar-kpi-ui/build-support.cjs
node --check assets/support_gantt.min.js
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=1
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=2
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=3
```
Extract and node --check any changed inline JS to .work/support_experience_20261109/inline-N.js. Verify build reproducibility, output scope, upstream license/hash, unchanged Audit assets, escaped labels and no chart mutations. Source/render assertions cannot establish real browser/device geometry or transport. Sweep the same date-link/default/recovery/return/unsafe-chart-label patterns across relevant first-party callers (exclude backups/vendor/storage); fix small same-scope cases, list schema/auth-policy/data/deletes/payments/unrelated large cases without changing them.

## Delivery and risks
Proposed next version V2.807 only if still free at implementation. Dependency is verified V2.806 source baseline plus existing Support schema/config and existing local Alpine asset. Actual readiness failure on hosting remains unknown; diagnose safely, never guess/import owner data. Package cannot claim to repair missing hosting configuration.
One latest-task-only Desktop PATCH_V2_807_Support_Experience folder/ZIP, forward-slash entries: 4 PHP + existing CSS/JS + generated support_ui.css, support_gantt.min.js and support_gantt_LICENSE.txt (9 runtime/license files), Filipino README.txt and MANIFEST.json. Tooling/spec/tests stay local. If Alpine is absent or baseline/version differs, resolve dependency/package scope explicitly before delivery. Compare before/after hashes and package bytes, bump every changed asset caller and add new sentinel; no SQL. Preserve earlier packages. No deploy/commit. Owner verifies baseline, uploads manually, checks source sentinel/cache versions/Last Modified and desktop/phone/live request/Gantt acceptance.

Risks: existing worktree has unrelated edits (preserve and hash baseline); missing hosting prerequisites (remain truthful unavailable); CSS conflicts (prefix/root scope + unchanged Audit outputs); library HTML labels (encode + malicious-label assertion); filtered pagination (SQL COUNT/predicate parity + partial-group labels); JS fetch races/unsaved edits (cancel/stale-response guard + real-link fallback); request retries/context loss (pure normalized context separate from business hash). Exact downloaded library artifact and actual visual/live behavior remain unverified today.

## Approval and next step
John approved this technical Plan, including frappe-gantt 1.2.2 dependency and the exact file/package scope. Final tasks/support-experience/todo.md is DRAFT awaiting Tasks/GO PATCH approval. Do not implement/install/build/run fixtures before that final gate. Once authorized, main completes implementation/checks/package/continuity without per-task permission prompts; only genuine blockers/scope changes interrupt it.

Official evidence: https://docs.frappe.io/gantt/config (readonly/popup/date options); https://raw.githubusercontent.com/frappe/gantt/master/src/bar.js (label HTML sink); https://raw.githubusercontent.com/frappe/gantt/master/src/index.js (inclusive date parsing); https://raw.githubusercontent.com/frappe/gantt/master/license.txt (MIT notice). Registry metadata checked using npm view; version-tag raw GitHub URLs returned 404, so pinned artifact source review remains an explicit implementation prerequisite. Graphify remains pending; this Plan makes no freshness claim.

## V2.807 Support experience delivered locally - 9 November 2026, Codex
John approved map, three supplementary specs, technical Plan and final Tasks/GO PATCH (go patch jarvis). Main completed local implementation, required checks and Desktop PATCH_V2_807_Support_Experience folder/ZIP, NOT DEPLOYED. Canonical tasks/support-experience/plan.md and todo.md. Nine runtime/license files: support_calendar.php, system_support.php, helpers/system_support.php, helpers/support_calendar.php, assets/support_calendar.css, assets/support_calendar.js, assets/support_ui.css, assets/support_gantt.min.js, assets/support_gantt_LICENSE.txt; plus README/MANIFEST in 11-entry forward-slash ZIP. Requires verified V2.806 before hashes, existing workflow/calendar schema/config and existing Alpine 3.17.5 asset. No new SQL/schema/data/owner/permission changes or deployment/commit.
Framework Support UI/day panel, exact tentative start/end date handoff, allowlisted local return context and server-restored input/token on failure; success goes to existing authorized ticket receipt. Read-only public Gantt with 25-row filtered SQL pagination, actual stage counts, safe parent context, explicit cancellation, accessible list and escaped chart labels. Owner confirmation/publication/privacy guards preserved. Tailwind/daisyUI existing tooling reused; pinned Frappe Gantt 1.2.2 MIT integrity/source/options/license verified and locally hosted. Dedicated Support build uses explicit-candidate compiler API after CLI stalled; Audit/sidebar/Alpine fingerprints unchanged. Gantt UTF-8 punctuation regression caught and fixed by actual rendered-template assertion.
Evidence: three genuine RED failures before runtime edits; GREEN 147 isolated MariaDB assertions (41/46/60), five PHP + three JS + one inline syntax checks, chart adapter assertions and 185 parsed scoped CSS selectors, reproducible assets, original line endings, bounded task diff/security sweep and ZIP paths/bytes/hashes PASS. Groups 1-2 revision ccb9349c; affected group 3 revision 548099ba after final Gantt render/encoding tests. Evidence .work/support_experience_20261109/verification.json, green-1/2/3.json, patch.diff, baseline.json, package-result.json. Baseline backups _codex_backups/V2_807_Support_Experience_20261109/. ZIP SHA256 81d27da695a3a94a773e981f15729ef700ea1d70c59492ea6a3864b5e1262bf9.
Not verified: browser/UI/desktop/phone geometry and interaction, HTTP multipart transport, real hosting baseline/schema/config/owner/performance and actual live request/publication acceptance. Exact hosting unavailable/redirect cause remains UNKNOWN; no application/live DB reads/writes or deployment. Existing unrelated access-helper runtime DDL and old worktree deletions left outside scope. Owner compares before hashes/prior dependencies, manually uploads, checks source sentinel/cache versions/Last Modified/hard refresh and performs device/live acceptance. V2.803 remains last explicitly accepted working live evidence; newer local packages/screenshots do not establish live acceptance. Actual Graphify result is .work/support_experience_20261109/continuity-result.json; do not infer freshness from this note.
