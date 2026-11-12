# Spec: Support Calendar - fix overlaps on Admin Access screens (tentative V2.809)

Status: DRAFT v2 (scope narrowed by John, 9 Nov 2026), awaiting approval. No code, plan or package yet.

## Objective
John's screenshots (Admin Access acting as Glaiza Francisco, LIVE) show two layout bugs on the Support Calendar page. Fix only these, cleanly, no generic "AI-slop" styling.

### Bug A - top-left overlap (Image 7)
The red Admin Access banner (`sidebar.php` `.ordesk-admin-mode-bar`: `position:fixed; left:260px; z-index:10050`) sits on top of the page right beside the sidebar collapse button (`.sidebar-toggle`); calendar rows scroll underneath it and the first column ("26 Unavailable") is cut by it. Visually the banner/sidebar/toggle stack on each other instead of forming one clean header.
- Wanted: banner starts exactly at the sidebar's right edge, never covers the collapse button or sidebar header, and page content starts below it (no row hidden under it when scrolled to top).
- Root cause NOT yet confirmed: CSS says sidebar 260px = banner left 260px, but the screenshot shows the sidebar edge ~30px further right. First task is a headless reproduction at the same window size/zoom to find the real offset (another stylesheet width, scrollbar, or zoom).

### Bug B - day drawer broken (Image 8)
Clicking a day opens the selected-day drawer (`assets/support_calendar.css` `.sc-drawer`: `fixed; top:0; right:0; width:min(480px,100vw); overflow:auto; z-index:1100`). Problems seen:
1. Drawer top is under the Admin Access banner (z 10050) and the notification bell, so the sticky close button (X) is hidden and the bell floats over the drawer.
2. Content is wider than the drawer: "Request schedule for this d..." button is cut off and a horizontal scrollbar appears at the bottom of the drawer.
3. Heading/body text sits tight against the left blue edge; large empty area below.
- DECISION (John: "iwasan mo yung ganun slide", 100% zoom): NO slide-in drawer and NO phone bottom sheet. Replace with an INLINE "Selected day" panel placed directly under the month grid (same card width, normal page flow). No `position:fixed`, no backdrop, no animation, so nothing can overlap the Admin Access banner, bell or sidebar.
  - Click/tap/Enter on a day fills the panel and scrolls it into view (`scrollIntoView({block:'nearest'})`, no smooth animation, respects reduced motion); focus moves to the panel heading; a "Close" text button (or Esc) hides the panel and returns focus to the day cell.
  - Panel layout: date heading, one-line status, allocation list, then actions that wrap (`flex-wrap`, `min-width:0`, no horizontal scroll); "Request schedule for this day" is the single primary button.
  - Same panel on desktop and phone (one pattern); existing no-JS fallback `#day-list` stays valid.
  - Keyboard grid navigation, range select (drag/Shift) and filters keep working.

## Out of scope (John: "wala na yan sa sinasabi ko")
- In-app "Set calendar owner" form, owner-ID discussion, broad UI/UX audit of other Support pages, and rewording of per-cell "Unavailable". The cells keep the current text; the calendar still shows "Unavailable" until the owner config row exists (manual SQL by John; not changed here).
- Any SQL/schema/permission change. Audit, Charges and other modules untouched.

## Design rules (no AI-slop)
Use ORDESK's existing look (sidebar, current Support tokens, blue primary). No gradients/glow/glass, no decorative emoji/icon circles, no new theme. Layout fixes only: z-index/offset/overflow/spacing/wrap, plus honest copy where needed.

## Files (expected, <= 4)
`assets/support_calendar.css` (remove fixed drawer/backdrop styles, inline panel styles, wrap), `assets/support_calendar.js` (drawer open/close block ~lines 100-122 becomes inline panel show/hide + focus), `sidebar.php` only if the banner offset is the real cause (shared file -> ask-first note below), `support_calendar.php` for `?v=` bump. Same asset filenames overwritten + `?v=` bump (project rule).

## Commands
- `php -l support_calendar.php` (and any changed PHP)
- `node --check assets/support_calendar.js`; `node --test tasks/support-ui-upgrade/ui.test.cjs`
- `php tasks/support-calendar/check.php` (isolated fixture DB, drops itself)
- Local installed Edge headless screenshots, desktop 1535x800 and 390px, with the admin-mode bar rendered; screenshots deleted afterward.

## Testing (RED first)
- RED: node/CSS assertions: no `.sc-drawer`/`.sc-backdrop` with `position:fixed` and no slide keyframes (`sc-in`, `sc-up`) remain; panel is in normal flow, actions use `flex-wrap`/`min-width:0`; JS open/close moves focus; plus headless screenshot reproducing both bugs. Existing drawer tests in `ui.test.cjs` are updated to the new behavior (not deleted or weakened; same or higher assertion count).
- GREEN: same assertions pass, screenshots show no overlap/cut-off at both sizes, existing 15 node tests and 208 fixture assertions still pass (floor guard).

## Boundaries
- Always: English-only UI, keep drawer a11y (focus trap, Esc, aria), no changes to data/permissions.
- Ask first: editing shared `sidebar.php` (affects every module's banner/sidebar offset) - only if reproduction proves the banner offset is the cause; then smallest change, regression-checked on Audit pages source.
- Never: weaken tests, commit/deploy, leave screenshots or test DBs.

## Success criteria
1. At 1535x800 with Admin Access banner: banner and sidebar/collapse button do not overlap; first calendar row not hidden under the banner at scroll top.
2. Selecting a day shows an inline panel under the grid: no slide animation, no fixed/overlay element, nothing under the banner or bell, Close button + Esc work, focus returns to the day.
3. No horizontal scrollbar in the panel or page at desktop and 390px; "Request schedule for this day" fully readable.
4. Without the banner (normal user) layout is unchanged or better.
5. All existing checks pass.

## Answered
- Q1 Image 7 = banner/sidebar/collapse-button overlap (confirmed by John). Q2 Zoom = 100%.

## Open questions
- None blocking. Assumption: inline panel under the grid is acceptable instead of any overlay (tell me if you want it beside the grid on wide screens).
