# Spec: Audit profile picture centering

Status: APPROVED BY JOHN, 6 November 2026. Author: Codex.
Phase: Spec, plan and checklist approved; V2.789 implemented locally/Desktop packaged, not deployed.
John's explicit clarification: remove the rectangular file preview only from this Audit profile-picture upload flow, never from uploads globally. Both existing callers use the same photo form.

## Objective
Remove the duplicate rectangular Selected file preview card from Audit profile photo uploads and let the user position the chosen image in the remaining circular preview before explicitly saving it.

## Assumptions for approval
- Center means repositioning the image inside the circular frame, not moving the frame or buttons on the page.
- Positioning happens after file selection and before Save Picture. Editing an already saved photo requires selecting the source file again.
- Apply the same shared form behavior to TC View Profile (drawer and direct page) and linked Audit users' own Profile Settings.
- No zoom or rotation in this request. Use the largest square that fits the source; allow movement along any axis with available image overflow.

## Verified baseline and sources
- NEXT records V2.788 (Claude) as local/Desktop packaged, not deployed; actual hosting baseline is unverified. The screenshot demonstrates the duplicate UI but does not prove deployment version.
- assets/ordesk-file-preview.js: shouldSkip already supports data-ordesk-file-preview="off". Use this existing scoped opt-out; other upload previews keep their behavior.
- helpers/audit_profile_photos.php: aph_form_html serves both upload entry points; aph_assets provides the shared asset URLs and sentinel; aph_process currently center-crops every upload to 512px JPEG.
- assets/audit_profile_photos.js currently downsizes the whole image, replaces the file input and shows an object-fit circular preview. It has no user-controlled crop.
- audit_profile_photo.php provides existing authenticated GET/HEAD and CSRF-protected multipart POST, authorizes the effective user and saves privately through the helper.
- audit_directory.php and profile.php consume the shared form; helpers/audit_directory_cards.php consumes the shared avatar renderer. Inspect these consumers again if their source changes before implementation.

## Required behavior and success criteria
1. Selecting a valid JPG, PNG or WebP shows exactly one circular crop editor. The rectangular Selected file preview, its metadata and Open full preview link are absent from these photo forms.
2. Start at the existing centered square crop. The user can drag with mouse or touch to choose the visible part; movement stops at the image boundary so there are no empty gaps. A square image has no movement available at this fixed scale.
3. Provide visible English guidance, keyboard arrow positioning and a Reset position control. Focus indication and accessible labeling identify the editor; controls are usable on narrow screens and do not interfere with scrolling outside the editor.
4. Save Picture stores the selected square crop, not merely a CSS offset. The circular preview and saved avatar show the same image region; all existing avatar consumers use the saved crop. Keep the existing 512px normalized JPEG and private save/read contract.
5. A new file resets position; Cancel clears the pending selection and leaves the saved image intact. Rapid reselection cannot allow an old decode/encode callback to replace the current image. Save stays unavailable until preparation succeeds and during saving.
6. Invalid files, encoding or upload failures show an understandable error. If the browser cannot produce/submit the positioned image, do not silently save a different crop. Keep server validation, CSRF, effective-role checks, self-link resolution, limits and logging.

## Tech stack and project structure
Existing PHP 8.2/MySQLi, vanilla JS/CSS, browser Canvas and Pointer Events; no new dependency or schema.
- helpers/audit_profile_photos.php: shared form/assets and existing image processing.
- assets/audit_profile_photos.js and assets/audit_profile_photos.css: shared interaction and styling.
- audit_profile_photo.php: existing upload endpoint; source/security review boundary, change only if the later approved plan requires it.
- audit_directory.php, profile.php, helpers/audit_directory_cards.php: consumers to sweep for consistency; no independent redesign.
- tasks/audit-profile-photos/photos.test.php: existing server regression checks.
- SPEC-audit-photo-centering.md: approved canonical spec; vault plans/audit-photo-centering-spec.md: shared copy. Later plan/tasks must use their own scope without overwriting unfinished photo or Calendar work.

## Code style
Match existing aph_* PHP helpers and delegated, form-scoped JS; preserve existing file line endings and edit targeted sections only.
Existing opt-out pattern to reuse:
```html
data-ordesk-file-preview="off"
```
Existing form lookup style:
```js
function form(el) { return el && el.closest ? el.closest('[data-aph-form]') : null; }
```

## Commands for the later implementation
Run from C:\xampp\htdocs\monitoring_system, only for files actually changed:
```powershell
& 'C:\xampp\php\php.exe' -l helpers/audit_profile_photos.php
& 'C:\xampp\php\php.exe' -l audit_profile_photo.php
node --check assets/audit_profile_photos.js
& 'C:\xampp\php\php.exe' -d extension=gd tasks/audit-profile-photos/photos.test.php
git diff --stat
git diff -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css audit_profile_photo.php
```
No build step or server startup required for this specification. No checks above were run as implementation validation in this spec-only turn.

## Testing strategy
Maximum three scenario groups, once per unchanged implementation; no browser/UI testing under current project rules:
1. Isolated crop calculations: portrait, landscape and square inputs, center/reset/edge clamps and identical preview-to-output source region.
2. Selection lifecycle: new selection and Cancel invalidate stale async work; failed conversion cannot submit an unpositioned original.
3. Shared-form/static and existing PHP regression checks: opt-out scoped to photo form, both callers use it, permission/validation/save behavior retained, syntax and focused diff checks pass.
Use one small assert-based harness for new crop/lifecycle logic; exact path belongs in the later plan. Manual browser/phone acceptance by John remains explicitly unverified unless separately requested and allowed.

## Boundaries
- Always: preserve auth/CSRF/private storage/limits/logging, inspect exact files before editing, scoped duplicate-pattern sweep, backup changed files, lint and review diff; create latest-task-only Desktop package with README, hashes, asset version bump and sentinel after an authorized patch.
- Ask first: approve this spec, then separately review the technical plan and task checklist before implementation; schema/data/permission changes, new dependency or extra photo capabilities.
- Never: deploy, commit, delete project files, change other upload widgets globally, automatically replace a saved photo on file selection, introduce a gallery/rotation/zoom feature, or claim live/UI verification from static checks.

## Approval and next gate
John approved this spec and technical plan and explicitly reinforced the photo-form-only preview opt-out. Checklist and implementation approved; local V2.789 delivers the scoped requirements, browser/live acceptance unverified.
