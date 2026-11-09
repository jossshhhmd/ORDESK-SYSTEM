# Constraints: Support UI/UX Upgrade (V2.808)

Last reviewed: 2026-11-09 by Claude (decisions from John in CAPABILITY-MAP-support-ui-upgrade.md / plan.md; no re-interview).
Scope: this patch only. Rule: John's storage limit = no new installs/downloads, so every check below uses tools already on the machine (php, node, existing build, installed Edge).

## Floor (always, blocks the task)
- No weakened/removed existing assertions in tasks/support-calendar/check.php (count may only grow; was 147).
- No new `@`-error suppression in PHP, no empty `catch {}` / `catch (_) {}` except the documented optional storage pattern already in dashboard_prefs.js.
- No TODO/stub in place of an implementation.
- No secrets, no raw SQL interpolation of request input (bound params only).
- Server validation, CSRF, expected_version, submission_token, privacy projection unchanged.
- This file is not loosened to make a change pass.

## Enforced with numbers
| Dimension | Rule | Checked by | Runs at |
|---|---|---|---|
| PHP syntax | 0 errors | `php -l <each changed PHP>` | every edit |
| JS syntax | 0 errors | `node --check <each changed JS>` | every edit |
| Fixture tests | 100% pass, assertions >= 147 + new | `php tasks/support-calendar/check.php --group=1|2|3` | task end |
| JS logic | 100% pass | `node --test tasks/support-ui-upgrade/ui.test.mjs` | task end |
| Escaping | every new dynamic output through `ss_h`/`intval`; no `innerHTML` with data | grep in floor check + `<script>` payload assertions | task end |
| Contrast (external: WCAG 2.x formula) | chip/text pairs >= 4.5:1 | node contrast assertion in ui.test.mjs | task end |
| No-JS fallback | every new JS action has a working href/form in server HTML | rendered-fragment assertions | task end |
| CSS scope | built CSS selectors scoped to `.sc`/`.ss-main`/`#support-gantt` | existing build:support scope check | build |
| Asset version | every changed asset referenced with `?v=2.808` | grep in package step | package |
| Inline styles | 0 `style=` in changed Support markup | grep | task end |
| Visual (external: real browser) | desktop 1440 + phone 390 render with no horizontal overflow, readable | installed Edge headless screenshots, reviewed then deleted | checkpoints B/C, T18 |
| Accessibility | dialogs have role/label, focus trap + return, keyboard reachable, reduced motion | fragment assertions + node focus tests | task end |

## Measured, not enforced
| Metric | Today | Direction |
|---|---|---|
| support_calendar.js size | 108 lines | grows only with spec features; code-simplify pass at T17 |
| Fixture assertions | 147 | must not fall |

## Not enforced (and why)
- axe-core/Lighthouse: would need npm install (blocked by John's storage limit). Covered partially by fragment a11y assertions + Edge visual check.

## Floor check command (diff-scoped, T17 + before package)
```
git diff -U0 -- support_calendar.php system_support.php helpers/support_calendar.php helpers/system_support.php assets/support_*.js assets/support_*.css dashboard_prefs.php | grep -nE '^\+.*(innerHTML\s*=|@\$|catch\s*\(\w*\)\s*\{\s*\}|TODO|style=")'
```
Expect no output (any hit is reviewed and fixed, not excepted).

## Exceptions
None.
