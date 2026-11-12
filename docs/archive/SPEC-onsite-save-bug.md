# Spec: Audit Calendar – "Add schedule" save bounces back + garbled icons

## Objective
Fix two bugs seen after saving an On-site / Head Office "Add schedule" in General Audit Calendar (admin acting as Audit user):
1. **Save fails** – the page returns to the calendar with the red banner "Choose Regular, Special or Turnover Inventory." and the schedule is not saved.
2. **Garbled characters** – ‹ › (month prev/next), the search icon, ⌄ chevrons, em dashes and curly quotes show as `â€¹`, `â€º`, `âŒ•`, `âŒ„`, `â€”`, `â€œ`.

Users: Audit staff, Team Coordinators, admins who create schedules.

## Root cause (verified by reading code)
1. `audit_calendar.php:144` calls `aper_calendar_prepare()` first. At `helpers/audit_personnel.php:123` it requires `$post['inventory_type']` to be one of REGULAR / REGULAR INVENTORY / SPECIAL INVENTORY / TURNOVER INVENTORY. The new V2.842 form (`assets/audit_calendar.js:604-616`, `onsite_v2=1`) posts `visit_reason` (REGULAR / TURNOVER / SPECIAL / OTHER) and **no `inventory_type`**. The mapping visit_reason → type happens later in `acal_entry_from_post` (`helpers/audit_calendar.php:888-890`), too late. So every save of the new form throws, `save_entry` catch (`audit_calendar.php:204-207`) redirects with `add=1` and the flash error. "Others" would fail the allow-list even if the field existed.
2. The source file `audit_calendar.php` itself contains double-encoded UTF-8 (26 lines, same count in git HEAD): lines ~269, 418, 425, 492, 497, 599, 736, 755, 760, 816, 903, 920, 927-934, 945-947, 972-974, 1008, 1024. Other audit calendar files (JS/CSS/helpers) are clean.

3. **Head Office footer layout** – `assets/audit_calendar.js:598`: Cancel is left, `<span class="grow">` pushes Save to the far right, so the two buttons are far apart. On-site (`:616`) puts the spacer first, so Cancel + Save sit together at the right (the wanted look).

## Proposed fix (smallest)
0. Head Office footer (`audit_calendar.js:598`): move `<span class="grow"></span>` before Cancel so Cancel + Save assignment sit together on the right, same as On-site. Bump the `?v=` of `audit_calendar.js` (overwrite same filename, no copies).
1. In `aper_calendar_prepare`, skip the legacy `inventory_type` check when `!empty($post['onsite_v2'])` (reason already validated by `acal_clean_visit`). Legacy form (no `onsite_v2`) keeps the check.
2. Repair the double-encoded characters in `audit_calendar.php` only, by converting only the mojibake runs back to real UTF-8 (no other bytes touched, no BOM, keep line endings).

## Commands
- Check: `php -l audit_calendar.php helpers/audit_personnel.php` (one command)
- Task check: `php tasks/onsite-assignment-form/check.php` (one run; add one case for the onsite_v2 save without `inventory_type`)
- Grep proof: `grep -c 'â€\|âŒ' audit_calendar.php` → 0

## Project structure (touched)
- `helpers/audit_personnel.php` – one-line condition at line 123
- `audit_calendar.php` – encoding repair only
- `tasks/onsite-assignment-form/check.php` – one added assertion

## Code style
Match surrounding compact PHP; no new helpers. Example:
`if(empty($post['onsite_v2'])&&!in_array($post['inventory_type']??null,$allowed,true)&&(...))throw ...;`

## Testing strategy
Per verification budget: one batch only. Three scenarios, once: (a) On-site save with Regular reason saves and returns to calendar without banner; (b) reason "Others" with remarks saves; (c) legacy edit form without `onsite_v2` and without inventory type still gets the banner. No browser/screenshots (per John's patch preference) – John tests on localhost.

## Boundaries
- Always: php -l on changed files; keep English-only UI; patch = single ZIP on Desktop only when John says GO PATCH.
- Ask first: any schema change, other files' encoding sweep, commit/push.
- Never: weaken the legacy validation for non-onsite_v2 posts; touch the uncommitted work in other modified files beyond the two above; resend applied SQL.

## Success criteria
- Saving an On-site and a Head Office schedule from the new form no longer shows the "Choose Regular…" banner and the row appears on the calendar.
- No `â€`/`âŒ` strings remain in `audit_calendar.php`; ‹ › ⌕ ⌄ — “ ” render correctly.
- Legacy path still rejects a missing inventory type.

## Open Questions
1. Head Office save uses a different action (`create_ho_drawer`) – John, does the banner also appear for Head Office saves, or only On-site? (Code suggests only On-site/`save_entry`.)
2. Is a sweep for the same mojibake in other modules (outside `audit_calendar.php`) wanted now, or leave for a later patch? (Default: leave.)
3. Note: `audit_calendar.php`, `helpers/audit_calendar.php` etc. already have uncommitted edits from the onsite-assignment-form task – OK to add this fix on top of the same patch?
