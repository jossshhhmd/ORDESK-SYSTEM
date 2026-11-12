# Capability Map: Support UI/UX Upgrade (advanced + interactive)

Status: MAP APPROVED by John (9 Nov 2026: "1. pwede bro 2. oo pwede hati hati ... full patch ... test mo na din lahat 3. kung ano mas better"). Module specs DRAFT awaiting approval. No code edits until specs -> plan -> tasks are approved.

## 0. Approved decisions
- D1 Support Dashboard redesign is IN scope -> new module `support-dashboard` (Universal Dashboard Standard applies).
- D2 Work is split per module, but John receives ONE full live-upload patch containing every module, fully tested (agent-skills:test = TDD RED -> GREEN) before delivery.
- D3 Desktop: right-side drawer for day panel / work detail; phone: bottom sheet (Claude's pick, John delegated).
- D4 (proposed, needs John's OK) Live only has V2.803 confirmed. The full patch will therefore be CUMULATIVE from the V2.803 baseline: all V2.804-V2.807 runtime files + this upgrade + missing-only SQL scripts, so one upload brings live fully up to date.
Baseline: V2.807 local code (support_calendar.php, system_support.php, assets/support_calendar.css/js, assets/support_ui.css). V2.807 is NOT live-verified yet.

## 1. What the current UI does (source-checked)

| # | Finding | Where |
|---|---|---|
| F1 | Almost every interaction is a full page reload (month/week nav, Calendar/Gantt switch, filters, every pagination). | support_calendar.php:104-109, 129 |
| F2 | Calendar cells show a count + 2 plain titles; no today marker, no stage/department color, every pill looks the same. | support_calendar.php:113, css `.sc-cell-title` |
| F3 | Selected-day list sits ABOVE the grid; work detail renders at the BOTTOM of the page, far from the click. | support_calendar.php:107, 111, 132 |
| F4 | Filters hidden in a collapsed `<details>`; Department is free text (typos give empty results). | support_calendar.php:106 |
| F5 | Requests are one day at a time; no range selection on the grid. | support_calendar.php:107, 113 |
| F6 | Owner editor is one long form: 5 actions in one select, about 15 fields always visible, preview needs a server round trip. | support_calendar.php:136-144 |
| F7 | Ticket linking uses a 6-row multi-select plus a separate search form that reloads and can lose edits. | support_calendar.php:141, 145 |
| F8 | Gantt has no zoom (Day/Week/Month), and its list duplicates the chart below. | support_calendar.php:117-129 |
| F9 | Release evidence and stages are text boxes, not a visual progress stepper. | support_calendar.php:134-135 |
| F10 | System Support: duplicate "New Request" (header button and tab), plain tables, inline styles, no status chips/search on lists, plain conversation. | system_support.php:248-260, 295-362 |

## 2. Proposed modules

| Module id | Responsibility | Depends on |
|---|---|---|
| support-ui-kit | Shared tokens: stage/status color map, icon set (inline SVG), toast, skeleton, side drawer / mobile bottom sheet, empty-state block, reduced-motion rules. | - |
| support-calendar-interact | Today marker, colored stage chips in cells, day panel as side drawer, drag/shift-click date range leading to Request schedule (start/end), keyboard nav (arrows, T, N, Esc), filter chip bar with Department dropdown from real values, in-place month/week/filter navigation (falls back to links without JS), Gantt Day/Week/Month zoom. | support-ui-kit |
| support-work-detail | Work detail opens in the drawer next to the click; visual stage stepper and release-evidence timeline (Local prepared, Uploaded, Live accepted); public updates as a timeline. | support-ui-kit |
| support-editor-ux | Owner editor: action-first layout that shows only that action's fields, client-side live preview (server confirm stays), inline ticket search with chips (no reload, no lost edits), unsaved-change guard kept. | support-ui-kit, support-work-detail |
| support-tickets-ux | System Support pages: one New Request entry, status chips plus search/filter on My/All Requests, ticket progress stepper, chat-style conversation, cleaned inline styles. | support-ui-kit |
| support-dashboard | Support Dashboard = Charges-style panels with per-panel Monthly/Quarterly/Yearly period picker, Charges bar, Download Report on Overview. | support-ui-kit |

Build order: support-ui-kit -> support-calendar-interact, support-work-detail, support-tickets-ux, support-dashboard -> support-editor-ux
Delivery: one cumulative full patch (tentative V2.808) after all modules pass (D2, D4).

## Shared spec sections (every SPEC-support-*.md inherits these)
**Tech stack:** PHP 8 (XAMPP), MariaDB 10.4, existing Tailwind 4.3.4 / daisyUI 5.7.50 / Alpine 3.17.5 (`assets/calendar_kpi_alpine.min.js`), Frappe Gantt 1.2.2 (already local), existing dashboard engine (`assets/charges_*`, `dashboard_prefs.js`, `dashboard_report_export.js`, `dashboard_options_compact.*`). No new dependency.
**Commands:**
```
& 'C:\xampp\php\php.exe' -l <each changed PHP>
node --check assets/support_calendar.js            (and each changed JS)
npm.cmd --prefix tools/calendar-kpi-ui run build:support
& 'C:\xampp\php\php.exe' tasks/support-calendar/check.php --group=1|2|3
```
**Structure:** pages `support_calendar.php`, `system_support.php`; logic `helpers/support_calendar.php`, `helpers/system_support.php`; assets `assets/support_*.css|js` (overwrite same names, bump `?v=`); tests extend `tasks/support-calendar/check.php`; docs in `tasks/support-ui-upgrade/`.
**Code style:** match the existing file. Server renders full HTML first; JS only enhances (`data-sc-*` hooks), e.g.
```php
<a class="sc-day" data-sc-day="<?php echo ss_h($key); ?>" href="<?php echo ss_h(sc_url(['day'=>$key])); ?>">
```
```js
document.addEventListener('click', e => { const a = e.target.closest('[data-sc-day]'); if (!a || e.metaKey) return; /* enhance; link still works without JS */ });
```
Escape every output with `ss_h`; never use innerHTML with data (textContent / template clones).
**Testing (agent-skills:test):** for each module, write failing assertions first (RED), then the minimal change (GREEN). Levels: isolated MariaDB fixtures + rendered PHP fragment assertions (markup, aria, escaping, no-JS fallback, privacy); JS logic as pure functions checked with node; build output selector scope check. Max 3 fixture groups. Visual/browser check: see open question Q-B.
**Boundaries:** see section 3.

## 3. Fixed boundaries (all modules)
- Always: English-only UI; reuse the existing Tailwind/daisyUI/Alpine/Frappe Gantt assets; the page works without JS (progressive enhancement); WCAG keyboard/focus/aria; 44px tap targets; `prefers-reduced-motion`; overwrite same asset names + bump `?v=`; php -l + JS syntax + isolated fixtures; Desktop patch folder.
- Ask first: any new dependency/CDN, any new endpoint returning JSON, Support Dashboard changes (would trigger the Monthly/Quarterly/Yearly dashboard standard).
- Never: schema/permission/owner/data changes, weaken privacy (private ticket text stays private), remove existing server-side validation/CSRF/version checks, deploy/commit.

## 4. Open questions (answered 1-3; see section 0)
- Q-A: APPROVED (John, 9 Nov: "okay yan") - D4 cumulative full patch from V2.803 baseline.
- Q-B: APPROVED with limit (John, 9 Nov: "ikaw bahala ... d na kakatatas sa local storage ko") - use the already-installed Microsoft Edge in headless mode (no Playwright/browser download, no npm install), read-only pages, screenshots only in the session scratchpad and deleted after review; nothing new kept on John's disk. Also no browser localStorage use by the feature (filters live in the URL only).
