# Plan: Profile Settings UI/UX cleanup
Spec: SPEC-profile-settings-ux.md (approved by John 2026-11-09). Open questions resolved to the recommended defaults:
Q1 Account first | Q2 remove big avatar in summary card for Audit-linked users | Q3 duties collapsed | Q4 admin upload unchanged | Q5 margin-left untouched.

## Order of work (one session, main only, 0 subagents)
1. helpers/audit_profile_photos.php: `aph_form_html` markup (hidden native input + "Choose photo" label button, file-name span, hint, no duplicate label) and `aph_assets()` ?v= bump.
2. assets/audit_profile_photos.css: `[hidden]` fix for `.aph-form .btn`, visually-hidden input + focus ring on label, hint shown only while preview is hidden, drop 420px cap and empty status block.
3. assets/audit_profile_photos.js: show chosen file name in `[data-aph-fname]`; restore default text on reset. No selector removed.
4. helpers/audit_personnel.php `aper_employee_profile_html`: `<dl class="personnel-facts">` + `<details>` for duties with count.
5. profile.php: header text; define `$aphE` before the grid; move picture card + Job Description after the grid; summary avatar only when no `$aphE`; `.personnel-facts` / `details` CSS next to existing `.personnel-*` rules.
6. Check: one `php -l` batch, `node --check` on JS, one grep for JS selectors still in markup, one CLI render of both helpers with a fixture (no DB writes).

## Protected callers
`aph_form_html` also used in audit_directory.php:275 (TC View Profile). Markup keeps data-aph-form / data-aph-cancel / data-aph-reset / data-aph-crop / data-aph-position / .aph-preview / .aph-status / [type=submit].
