# Plan: Sidebar profile photo + advanced Job Description card
Spec: SPEC-profile-photo-sidebar-jd.md (approved 2026-11-09, all defaults). Spec correction: `aper_employee_profile_html` is called only from `aper_profile_html` (Profile Settings); Audit Directory does NOT use it, so the redesign touches Profile Settings only.

## Components / order
1. Helper `aph_sidebar_photo_url()` in helpers/audit_profile_photos.php (no deps): returns '' unless `aph_is_audit()`; try `aph_self_employee($conn,$_SESSION['user_id'])` -> `aph_url(id)`; any Throwable -> ''. Uses `$GLOBALS['conn']`-style conn the same way sidebar already gets one; `require_once` guarded.
2. sidebar.php (depends on 1): line ~1930 avatar = `<img class="sb-avatar-img" src alt="" onerror="this.remove()">` + fallback icon kept underneath (icon rendered first, img absolutely positioned over it, so a failed/removed image shows the icon, no broken box). Add small inline CSS near `.sidebar .avatar` (position:relative; overflow:hidden; img inset 0, 100% size, object-fit:cover, border-radius:inherit) + `.ordesk-admin-sidebar` and collapsed variants need no extra rules (they size `.avatar`, img follows). Shape: circle in all variants (`border-radius:50%` on non-admin avatar only when it has the img, via `.avatar:has(.sb-avatar-img)`).
3. JD markup in helpers/audit_personnel.php `aper_employee_profile_html` (independent of 1-2): header, 4 fact tiles, numbered primary-function cards (strip leading `^\d+\.\s*`, collapse repeated spaces), duties = `<details>` accordion rows with Sections/Time Frame chips, count badge, `<input type=search>` with label, aria-live count, Expand/Collapse button, empty-state node `hidden`. Trim "Audit ". Keep the two fallback messages, restyled with same card classes. Everything escaped via `$h`.
4. CSS in assets/audit_profile_photos.css (`.jd-*`), remove old `.personnel-*` rules from profile.php (lines ~432-443) so styles live once; bump `?v=` in `aph_assets()` (same filenames).
5. JS block appended to assets/audit_profile_photos.js: delegated `input` on `[data-jd-search]` (filter rows by textContent lowercase, update count + empty state), click on `[data-jd-toggle]` (open/close all visible rows). No-JS: list is plain details.
6. Check script tasks/profile-photo-sidebar-jd/check.php (static, no DB/browser): temp store dir via `aph_store($override)`/aph_path override -> asserts url non-empty with file, '' without; JD render for fixture employee: escaped `<script>` in data, "1." prefix stripped, "32 duties"-style count equals fixture, fallback message when position unknown; grep sidebar.php for `sb-avatar-img` and `onerror`; cleans temp files.
7. Package to Desktop/Claude code/PATCH_V2_<next>_Profile_Photo_Sidebar_JD (+zip, README, MANIFEST), 5 files, no SQL. Check patch number first (V2.811 is latest local).

## Risks
- Sidebar runs on every page: helper must never throw or emit warnings (try/catch, '' fallback). Non-Audit users: early return, zero queries.
- `aph_is_audit()` uses effective department; in acting-as mode it returns the acted user's photo (intended per spec).
- `:has()` already used in the project CSS; acceptable.

## Verification (one batch at end)
`php -l sidebar.php helpers/audit_personnel.php helpers/audit_profile_photos.php profile.php` + `node --check assets/audit_profile_photos.js` + `php tasks/profile-photo-sidebar-jd/check.php`. No browser unless asked.
