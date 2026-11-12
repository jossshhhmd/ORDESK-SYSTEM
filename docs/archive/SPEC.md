# Spec: Project Gantt redesign (System Support Calendar)

Single capability, so no capability map. Scope: Project Gantt tab only.

## Objective
Make the read-only "Published work timeline" clear and modern. Users: Support staff and department heads viewing published work in System Support > Calendar > Project Gantt.

Problems seen (screenshot 2026-11-10):
1. Month header clipped ("NOV…"). The chart opens at the left and the current day is off-screen, with no hint to scroll.
2. Six fixed columns (Task/Department/Start/Due/Days/Stage) take about 600px, so the day grid gets under half the width and the chart is cramped.
3. Three stacked header rows (month, week, day letter) look heavy. Day cells carry no date numbers.
4. Two intro paragraphs plus "Showing 1-1 of 1 matching allocations. Groups can continue..." are noisy wording.
5. The "Read only" pill looks like a button. The header, the "Show as list" disclosure and the status line crowd the chart. With one row, the card is mostly empty.
6. Bars have no label or tooltip, and the Department column repeats the group header.

## Acceptance criteria (the target)
- A. On open, the chart scrolls so Today (or the range start if Today is out of range) is visible. Month and week headers are never clipped: sticky month label inside its span.
- B. Compact left pane: Task (title + department/stage as a small subline), Start-Due, Days. Sticky horizontally. Department column removed, since groups already show it. Stage is a colored chip on the bar or subline.
- C. Header reduced to two rows: month+week band, then day number + weekday initial. Today column highlighted with a "Today" marker line. Weekends muted.
- D. Bars are rounded, show the title or the stage label when wide enough, and have a `title` tooltip with full dates and stages. Done, in progress, mixed and cancelled keep the current colours plus a small legend.
- E. One-line summary replaces the intro text: "1 work item · 09-12 Nov 2026". "Read only" becomes a quiet text label, not a pill. Paging note shown only when pages > 1.
- F. Empty-space fix: the chart fills the card width. Row height 40px or more. Few rows do not leave a large blank area (compact min-height).
- G. The accessible list stays (aria-hidden table + "Show as list"), with unchanged behavior. Clicking a bar or title still opens the work detail through `[data-work-link]`.
- H. Responsive at 360-1440px: no page-level horizontal scroll; only the chart scrolls inside its card. On phones the left pane shrinks to the title only.
- I. English-only UI; matches the Charges/dashboard look (existing `.sc` tokens). No drawers or overlays.

## Tech stack
PHP 8 (XAMPP), vanilla JS (no build step), plain CSS. No new dependencies.

## Commands
- Lint: `php -l support_calendar.php` (also any other PHP file changed)
- JS check: `node --check assets/support_calendar.js`
- Run: http://localhost/monitoring_system/support_calendar.php?display=gantt
- Per project rules: one batch check at the end; no screenshots unless requested.

## Project structure (touched files only)
- `support_calendar.php:122-137`: Gantt section markup (heading, summary text, toggles)
- `assets/support_calendar.js:267-321`: `initGantt()` table builder
- `assets/support_calendar.css:75-86`: `.sc-gt` styles (+ line 22/29 container rules)
- `helpers/support_calendar.php`: no change expected (data shape stays the same)

## Code style
Keep the existing compact style: `make(tag, cls, text)` helper, civil-UTC date math, `.sc-gt` / `gt-*` class prefix, CSS in one-line rules. Example:
```js
const bar = make('span', 'gt-bar ' + tone, r.public_title);
bar.title = `${fmt(s)} to ${fmt(e)} · ${stages.join(', ')}`;
```
Overwrite the same asset filenames and bump the `?v=` query (no `_v2800` copies).

## Testing strategy
No test framework in this area. Checks: `php -l`, `node --check`. Manual (user, localhost): 3 scenarios only, namely 1 row, many rows grouped across 3 departments, and a range where Today is out of view. Mobile width check once.

## Boundaries
- Always: English-only text; keep the accessible list and `aria-hidden` table pattern; keep Manila-safe civil-UTC date math; escape all output (`ss_h`); bump the asset `?v=`.
- Ask first: any change to `helpers/support_calendar.php` or SQL/data shape; adding libraries; changing the Calendar tab or other tabs.
- Never: commit/push/deploy; change schema or permissions; drawers or fixed overlays; edit ownership/edit actions; remove the list fallback.

## Success criteria
A-I above hold; `php -l` and `node --check` pass; no console errors in the user's localhost test.

## Open questions
1. Row grouping: keep department group headers (recommended), or one flat list sorted by start date?
2. Default zoom: day columns of ~28px with horizontal scroll (recommended), or fit-to-width (very small for a month)?
3. Show stage text inside the bar (recommended when wide) or only in the left pane?
4. OK to remove the Department column and the "Keyboard shortcuts" disclosure staying as is (not touched)?
