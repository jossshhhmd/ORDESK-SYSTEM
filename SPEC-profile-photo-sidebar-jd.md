# Spec: Sidebar profile photo + advanced Job Description card

Date: 2026-11-09. Follows V2.811 (Profile Settings UX, local, not deployed). Check the next free patch number before naming the package.

## Objective
1. **Sidebar photo.** The picture an Audit user saved under Profile Settings > Profile Picture must also show in the circular avatar of the left sidebar profile card (today it always shows the generic person icon, `sidebar.php:1930`). No photo, or the image fails to load: keep the current icon.
2. **Job Description UI.** Replace the plain facts + bullet list + native `<details>` in the Job Description card with a more advanced, modern layout (see Design). Content is unchanged: it still comes from `config/audit_job_descriptions.json`.

User: Audit staff (self view in Profile Settings). The same renderer is also used for another employee's profile in Audit Directory (`aper_employee_profile_html`), so the redesign must work in both.

## Assumptions (correct me now or I proceed)
1. Photos exist only for Audit Directory employees. They are stored by `helpers/audit_profile_photos.php` and served through `audit_profile_photo.php?employee_id=` with a version query. The sidebar picture appears only for Audit users linked to a Directory employee. Other departments keep the icon.
2. The photo must be visible on every page that includes `sidebar.php`, not only on profile.php. The sidebar therefore must not depend on profile.php assets.
3. The sidebar also has a collapsed state (105px, avatar only) and an admin-access variant (`.ordesk-admin-sidebar`, round 48px avatar). The photo must work in all three. In "acting as" mode the photo shown is that of the effective user (it follows `$_SESSION`).
4. The Job Description card stays one card under Profile Picture, English-only text, no slide drawers or overlays (inline panels only).
5. No SQL, no schema change, no new dependency, no external fonts or libraries.
6. No browser or screenshot test unless you ask. Checks are `php -l` plus one static check script.

## Design: Job Description card
- **Header band:** title "Job Description", position as a large title, small chips for Section and Reports To. Employee Code stays visible as a monospace-style chip.
- **Fact tiles:** Position / Employee Code / Reports To / Section as 4 compact tiles with a small label and a bold value (responsive: 4 → 2 → 1 columns).
- **Primary Functions:** numbered cards with a number badge. This removes the double marker "• 1." seen in the screenshot (the source text already has "1. " in front, so the renderer strips the leading "N. " and the badge shows the number). Collapses the doubled spaces in the source text ("procedures" had two spaces).
- **Duties and Responsibilities:** a real inline section, not a drawer: a count badge (32 duties), a live search box (filters on duty text and section), a "Expand all / Collapse all" toggle, and each duty as an accordion row (native `<details>`, keyboard friendly). Each row shows the duty title, and inside it the Sections Involved and Time Frame as small labeled chips. Group by the letter prefix only if the data has one (otherwise a flat list).
- **States:** a "No duties match your search" empty state; the existing "No linked Audit Directory employee" and "No Job Description for this Position" messages get the same card styling.
- **Accessibility:** search input has a visible label, results count in an `aria-live="polite"` region, 44px touch targets, focus-visible outlines, readable contrast, works without JS (all duties simply stay open/closed natively).
- Trailing space in the source section name ("Audit ") is trimmed on display.
- Style: consistent with the existing card system and the Charges-style look (blue `#2453a5` accent, same radius and border as `.card`), no AI-slop gradients or glow.

## Commands
```
php -l sidebar.php helpers/audit_personnel.php helpers/audit_profile_photos.php profile.php audit_directory.php
php tasks/profile-photo-sidebar-jd/check.php     # one static check script (written in the build step; no DB, no browser)
```

## Project Structure (files expected to change)
```
sidebar.php                     → avatar shows photo (+ small inline CSS: img fill, collapsed + admin variants)
helpers/audit_profile_photos.php→ small helper for the current user's photo URL (reuses aph_self_employee/aph_url)
helpers/audit_personnel.php     → aper_employee_profile_html markup redesign
assets/audit_profile_photos.css → JD styles (already loaded on profile.php and audit_directory.php)
assets/audit_profile_photos.js  → JD search + expand/collapse (small block)
```
Same CSS/JS file names are overwritten and the `?v=` is bumped (no `_v2800`-style copies). Old `.personnel-*` rules in profile.php are removed or moved so the CSS exists once.

## Code Style
PHP: existing compact helper style, every output goes through `htmlspecialchars` (`$h`). Example of what stays:
```php
$fact = fn($k,$v) => '<div><dt>'.$k.'</dt><dd>'.$h($v).'</dd></div>';
```
CSS: namespaced classes (`.aph-*` / `.jd-*`), no `!important` except where the sidebar already forces it. JS: plain vanilla, no framework.

## Testing Strategy
- `php -l` on every changed PHP file in ONE command.
- One check script that includes the helpers with a fixture employee and asserts: JD HTML contains escaped data, strips the "N. " prefix, shows the right duty count, the no-job-description fallback still renders; the sidebar avatar markup renders `<img>` when a photo file exists and the icon when not (using the helper's `$override` store path, test files deleted afterwards).
- Not verified without a browser: visual layout, search/expand behaviour on a phone, the collapsed sidebar look. These are listed as "not verified" in the report unless you ask for one pass (max 3 scenarios).

## Boundaries
- Always: escape output, keep English-only UI, keep authorization as is (photo URL comes from the session user's own linked employee, never from client input), overwrite same asset names + bump `?v=`.
- Ask first: any change to how photos are stored or who may read them (`audit_profile_photo.php`), schema/SQL, new dependencies, committing or deploying.
- Never: show someone else's photo in the sidebar, load photo assets from outside the project, weaken the existing checks, commit or push.

## Success Criteria
1. An Audit user with a saved photo sees it, round and cropped to fill, in the sidebar avatar on Profile Settings and on at least Home/Audit Calendar (any page that includes `sidebar.php`).
2. A user without a photo, a non-Audit user, or a failed image load sees the current icon, never a broken-image box.
3. Collapsed sidebar and the admin "acting as" sidebar show the photo correctly (circle, no overflow).
4. Job Description shows the 4 facts, numbered primary functions without the double "• 1.", and the duties list with count, search and expand/collapse.
5. The same renderer works in Audit Directory View Profile and in the two fallback messages.
6. `php -l` and the check script pass; no SQL, no new files besides the check script and the patch package.
7. One extra DB lookup at most per page load for Audit users only. Non-Audit users add zero queries.

## Open Questions (defaults in bold, reply only to change)
1. Sidebar lookup: **run the 2-query lookup per request for Audit users only** (simple, always fresh after upload) vs. cache the employee id in the session (faster, may go stale if the link changes).
2. Duties: **flat accordion list with search + expand/collapse** vs. also grouping by section.
3. Should the Profile Picture card and the Job Description card be merged into one profile header (photo on the left, name/position beside it), or stay two cards as now? **Default: stay two cards.**
4. Photo shape in the sidebar: **circle** (matches the admin sidebar variant and your arrow) vs. the current rounded square.

## Next step
Waiting for your approval of this spec (or changes). Then: plan → build → test → constraints → simplify, one phase per approval.
