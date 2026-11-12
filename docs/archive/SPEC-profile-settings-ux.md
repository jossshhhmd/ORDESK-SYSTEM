# Spec: Profile Settings UI/UX cleanup (profile.php)

Status: DRAFT, waiting for John's approval. No code changed yet.
Source: screenshot 2026-11-09 131824 (Glaiza Francisco, Audit TC, Admin Access mode) + code read.

## Objective
Make Profile Settings clean, modern and quick to use. Today the page opens with a half-empty Profile Picture card and a long Job Description, and the actual account settings (name, email, password) are pushed far below.
Users: every ORDESK user; the Profile Picture and Job Description cards show only for linked Audit users (including admins acting as them).

## Findings (what I saw)
| # | Where | Problem | Evidence |
|---|---|---|---|
| F1 | Picture card | Native browser "Choose File / No file chosen" box looks unstyled, clashes with the rest of the page | helpers/audit_profile_photos.php:175 |
| F2 | Picture card | Cancel button is always visible even though nothing is chosen. Bug: `.btn{display:inline-flex}` in profile.php:297 overrides the `hidden` attribute | audit_profile_photos.php:180, profile.php:297-310 |
| F3 | Picture card | Save Picture is greyed out with no hint why (user must discover "choose a file first") | disabled submit, line 180 |
| F4 | Picture card | Dead space: form capped at 420px, so ~60% of the card is blank; extra empty block under the buttons (status line min-height + margins) | assets/audit_profile_photos.css:7,21 |
| F5 | Picture card | Tiny bold label "Profile picture" repeats the card heading; avatar is only 96px and name and code sit beside it with no grouping | line 174, css:5 |
| F6 | Job Description | "Position / Employee Code / Reports To / Section" are bold lines glued by `<br>`, same weight as the headings. Hard to scan. Employee Code repeats the picture card | audit_personnel.php:159-161 |
| F7 | Job Description | Full duties list (can be very long) is always open and pushes Account Information and Change Password off screen | audit_personnel.php:163-165 |
| F8 | Page order | Reference content (picture, job description) sits above the account forms, which are the page's main job | profile.php:453-455 |
| F9 | Header | Subtitle says only "name, email, and password" but the page also handles picture and job description | profile.php:446 |
| F10 | Right summary card | Shows a second large avatar plus name/email, duplicating the picture card | profile.php:514-517 |

## Proposed changes
1. **Picture card (F1-F5, F10)**: one compact row: 96px avatar | name + Employee Code | styled "Choose photo" button (label-for-input, native input visually hidden but still focusable and keyboard usable) with helper text. Selected-file name shown after choosing. Crop preview appears inline in the same card. Save Picture is hidden or disabled with helper text "Choose a photo first". Cancel appears only after a file is chosen (fix `[hidden]{display:none!important}` for `.aph-form .btn`). Remove duplicate "Profile picture" label (keep as visually-hidden label for screen readers) and the extra blank space.
2. **Job Description (F6, F7)**: key-value grid for Position, Employee Code, Reports To, Section (small grey label above value). Primary Functions stays visible. "Duties and Responsibilities" goes inside an inline expand/collapse (`<details>`, closed by default, shows the count e.g. "12 duties"). No drawers or overlays.
3. **Order (F8)**: Account Information and Change Password first, then Profile Picture and Job Description. Open question 1.
4. **Header (F9)**: "Update your account details and password. Role, department, branch and SC tag are controlled by Admin."
5. **Summary card (F10)**: keep the Role/Department/Branch info items; drop or shrink its large avatar when the picture card exists (open question 2).
6. **States**: keep the existing success/error banner; empty states for "No linked Audit Directory employee" get the same card style with a clear next step.

## Tech stack
PHP 8, MySQL (MariaDB), server-rendered pages, vanilla JS (`assets/audit_profile_photos.js`), page-local CSS in profile.php and `assets/audit_profile_photos.css`. No new dependency.

## Commands
- Syntax: `php -l profile.php`, `php -l helpers/audit_profile_photos.php`, `php -l helpers/audit_personnel.php`
- JS syntax: `node --check assets/audit_profile_photos.js` (only if edited)
- No browser or UI test (project rule); John tests on localhost.

## Project structure (files in scope)
- `profile.php` (card order, header text, summary card, `[hidden]` fix, JD styles at lines 432-437)
- `helpers/audit_profile_photos.php` (`aph_form_html`, markup only) + `assets/audit_profile_photos.css` (overwrite same name, bump `?v=` in `aph_assets()`)
- `assets/audit_profile_photos.js` only if the file-name display needs it
- `helpers/audit_personnel.php` (`aper_employee_profile_html`, markup only)
Shared callers to protect: `aph_form_html` is also used in audit_directory.php:275 (TC View Profile); `aper_employee_profile_html` may be reused by Audit Directory. Changes must look right in both.

## Code style
Match the existing file: PHP string-built HTML with `h()` escaping, BEM-less short class names (`aph-*`, `personnel-*`), CSS in the same file, no inline styles. English-only UI text. Example of the target markup:
```php
'<dl class="personnel-facts"><div><dt>Position</dt><dd>'.$h($e['position']?:'Not assigned').'</dd></div>...</dl>'
```

## Testing strategy
- `php -l` on every changed PHP file.
- Static check by grep: every old class/id still referenced by `audit_profile_photos.js` (`data-aph-form`, `data-aph-cancel`, `data-aph-reset`, `.aph-preview`, `[type=submit]`) still exists in the markup.
- Render `aper_employee_profile_html` and `aph_form_html` with a fixture row in a CLI script (no DB writes) to confirm output and escaping.
- John manually checks on localhost: desktop width, phone width, TC View Profile in Audit Directory, upload/crop/save/cancel flow, keyboard-only flow.

## Boundaries
- Always: English UI text; keep CSRF field, `enctype`, file type/size rules and server validation untouched; keep 44px tap targets and visible focus; overwrite the same CSS/JS filename and bump `?v=` (no `_v2800` copies); inline panels only.
- Ask first: moving cards in a way that changes other roles' pages; changing who may upload (e.g. admin acting as user); touching `audit_profile_photo.php` (server handler) or any schema.
- Never: commit, push, deploy, delete files, change permissions or DB without approval; remove or weaken validation; add fixed overlays/slide drawers; add dependencies.

## Success criteria
- With no file chosen: no visible Cancel; Save is clearly disabled with a visible hint.
- Picture card has no large empty area at 1366px and at 390px width.
- Native file input box no longer visible; the chooser is reachable by keyboard and screen reader.
- Job Description facts read as labelled pairs; duties are collapsed by default and open without page reload.
- Account Information and Change Password are visible without scrolling past the Job Description (order approved).
- TC View Profile in Audit Directory still works and looks consistent.
- All `php -l` pass; no JS selector lost.

## Open questions
1. Order: put Account Information / Change Password first (recommended), or keep Picture first?
2. Summary card on the right: remove the big avatar (recommended, picture card already shows it), or keep as is?
3. Duties: collapsed by default (recommended) or always open?
4. In Admin Access ("acting as") mode, should the admin be able to upload the user's photo? Currently allowed; I am not changing it unless you say so.
5. profile.php uses `margin-left:260px` while memory notes the sidebar is 293px; screenshot looks fine, so I leave it unless you see overlap.

## Assumptions
- Desktop-first but must hold at phone width; no new colors beyond the existing blue/grey tokens in profile.php.
- Only Audit-linked users see these two cards, so non-Audit users are unaffected.
- One capability, so no capability map.
