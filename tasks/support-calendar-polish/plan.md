# Plan: Support Calendar overlap fix (V2.809 tentative) - DRAFT, awaiting Plan approval
Spec: SPEC-support-calendar-polish.md (approved 9 Nov 2026). Main only, no subagents, one frontend skill max.

## Findings (source-checked)
- assets/support_calendar.js:98-123 `openDrawer/closeDrawer` is GENERIC: it turns any server-rendered `<section>` (day list #day-list, plus editor/other sections opened via `open=` id, lines 160-182, 428) into a fixed dialog with `sc-backdrop`, `sc-drawer-close`, `body.sc-drawer-lock`.
- assets/support_calendar.css:47,61,64-68: `.sc-drawer{position:fixed;top:0;right:0;width:min(480px,100vw);overflow:auto;z-index:1100;animation sc-in}`, phone bottom sheet (`sc-up`), `.sc-js #day-list:not(.sc-drawer){display:none}`.
- sidebar.php:1874 `.ordesk-admin-mode-bar{position:fixed;left:260px;z-index:10050}`; `.sidebar{width:260px;z-index:1000}` (1040-1053). Banner never reserves layout space and sits above drawer + bell => Bug B items 1-2. Bug A offset cause unconfirmed.
- No existing test references drawer/backdrop (check.php 0, ui.test.cjs 0), so new assertions are additions; nothing to weaken.

## Approach (smallest)
1. Bug B: stop being a drawer. In JS, `openDrawer` keeps the section in normal flow: no `sc-drawer` fixed class, no backdrop element, no body lock; instead add class `sc-panel-open` (visible state), prepend a text "Close" button, `scrollIntoView({block:'nearest'})` (behavior auto), focus section heading (tabindex -1). `closeDrawer` hides it again and returns focus to trigger. Esc handler (line 125-127) kept. Rename functions to openPanel/closePanel; keep call sites 160-182/428 working.
2. CSS: delete fixed drawer, backdrop, phone sheet, `sc-in`/`sc-up`, drawer-lock; `.sc-js #day-list:not(.sc-panel-open){display:none}` (same hide rule, new class); panel = normal card, action rows `display:flex;flex-wrap:wrap;gap`, children `min-width:0`, `overflow-wrap:anywhere`; close button text style, >=44px target on phone.
3. Bug A: T02 reproduces with Edge headless (1535x800, 100%, admin-mode bar on). Likely fix in CSS only: reserve space below the banner for page content and align banner `left` to the real sidebar edge. Touch shared sidebar.php ONLY if the reproduction proves the offset there (ask-first note; John to confirm before edit).
4. Bump `?v=2.808 -> 2.809` for support_calendar.css/js in support_calendar.php:95,151 and system_support.php:244,246 (same filenames overwritten).

## Footprint
support_calendar.php, system_support.php (version query only), assets/support_calendar.css, assets/support_calendar.js (+ sidebar.php only if proven). Tests: tasks/support-ui-upgrade/ui.test.cjs (add), tasks/support-calendar/check.php (add rendered-fragment asserts if needed; keep 208 floor). No SQL/schema/permission/dependency.

## Risks
- Other sections using openDrawer (editor/forms) change from overlay to inline: T01 lists each trigger and checks them in screenshots.
- Dirty-form discard/Escape logic near lines 125-182 must keep working (existing node tests).
- Cumulative package: V2.808 package is not live yet; V2.809 must ship cumulative from V2.803 again (same file set + these edits) unless John says V2.808 is uploaded.

## Verification
php -l changed PHP; node --check JS; node --test ui.test.cjs (15 + new); php tasks/support-calendar/check.php (>=208); Edge headless desktop 1535x800 + 390px reviewed then deleted; no browser login, no deploy/commit.
