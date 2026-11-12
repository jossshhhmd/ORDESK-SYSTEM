# Spec: support-ui-kit
Status: DRAFT (9 Nov 2026, Claude). Inherits Shared sections from CAPABILITY-MAP-support-ui-upgrade.md.

## Objective
One shared visual/interaction kit so every Support screen looks modern and consistent. Used by all other modules.

## Scope
1. **Status/stage color map**: one table (PHP + CSS custom properties) for ticket statuses (Needs Review, In Progress, Waiting for User, Resolved, Reopened, Rejected) and work stages (Under Review ... Completed, Cancelled). Each = color + icon + label; color never the only signal.
2. **Icons**: small inline SVG set (calendar, clock, check, alert, user, filter, chevron, close, plus). No icon font/CDN.
3. **Toast**: `aria-live="polite"` region; server flash messages (success/error) render as toast with JS, plain alert without JS. Auto-hide 5s for success, errors stay until closed.
4. **Skeleton**: shimmer placeholder used while in-place loads run.
5. **Drawer / bottom sheet**: one component. Desktop right drawer (max 480px), phone (<760px) bottom sheet. Focus trap, Esc/close button/backdrop close, focus returns to trigger, `role="dialog"` + `aria-labelledby`, URL stays shareable (content also reachable as normal page section without JS).
6. **Empty state block**: icon + title + one action.
7. **Motion**: 150-220ms fade/slide; none under `prefers-reduced-motion`.

## Files (expected)
`assets/support_ui.css`, `assets/support_calendar.js` (kit functions), `helpers/system_support.php` (color map helper), build entry in `tools/calendar-kpi-ui`.

## Success criteria
- Every status/stage shown anywhere resolves through the one map (fixture test lists all values -> class + label; unknown value -> neutral "Unknown", never blank).
- Drawer: keyboard open/close/trap/return focus logic covered by node test of the pure focus helper; no-JS render contains the same content as a normal section.
- Toast and drawer markup pass rendered-fragment assertions (roles, labels, escaping).
- Contrast of each chip text/background >= 4.5:1 (checked by a small script).
- Build output stays scoped to `.sc` / `.ss-main` (no global selectors).

## Out of scope
New colors for other ORDESK modules; dark mode.
