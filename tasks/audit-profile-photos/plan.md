# Technical plan (REVISED v2): Audit profile pictures

Status: FOR JOHN'S PLAN REVIEW. Spec approved by John, 6 November 2026. This revision (Claude, 6 Nov 2026) simplifies v1 (Codex). v1 had 8 files, a new DB table, version/409 locking and a JSON API; v2 removes those.
Spec: `SPEC-audit-profile-photos.md`. No runtime/SQL/config change is made by this document. A separate task checklist and an explicit go-ahead from John come before any patch.

## Outcome (unchanged from spec)
- Effective Audit TC uploads/replaces another Directory employee's picture in View Profile (including employees without login).
- Linked Audit STAFF/TC/MANAGER uploads their own picture in Profile Settings. Manager has no other-person writes.
- One picture per employee ID. Shown in Directory card, profile (drawer + direct page) and own settings; initials are the fallback.
- JPG/PNG/WebP, explicit preview + Save + Cancel, no gallery/removal/crop/sidebar/export changes.

## Changes from v1 (and why)
| # | v1 | v2 | Why |
|---|---|---|---|
| 1 | New `audit_profile_photos` table + migration SQL | **No DB table, no SQL.** File is `<private-store>/<employee_id>.jpg` | Metadata only held a name, hash and version. File mtime does the same job. Removes schema approval, migration, hosting SQL step. |
| 2 | Version compare, 409, multi-table lock order, ambiguous-commit logic | **Last write wins.** Atomic `rename()` of a fully written temp file over the target | For an avatar, a lost race is harmless. Readers never see a half-written file. |
| 3 | JSON/AJAX contract + non-JS form | **One path: plain multipart POST + redirect** to an allowlisted context. Small JS only for preview, Cancel, client-side downscale | Half the server surface and no second contract. |
| 4 | 2 MiB / 4096px raw limit only | Server limits unchanged (2 MiB, 4096px). **JS downsizes to max 1024px JPEG in a canvas before upload** | Phone photos (3-8 MB, 8000px+) would otherwise be rejected. Also cuts server memory use. Raw uploads without JS still obey the limits. |
| 5 | Custom `ORDESK_AUDIT_PROFILE_PHOTO_STORAGE` env + hardening | Mirror `helpers/barcode_feedback.php:bfi_storage` (sibling `ordesk-private/<hash>/audit_profile_photos`, outside the app and DOCUMENT_ROOT); no new env var | Reuse the established pattern. |
| 6 | `sha256`, fixture DB for concurrency, `ui.test.cjs` | Dropped. **One PHP test file** | Nothing left to race or test in a DB. |
| 7 | (not covered) | **Explicit non-Audit regression check for `profile.php`** | Every role uses that page. |

## Needs John's decision (deviates from approved spec text)
- **Replacement overwrites the previous file** (spec said old files remain until a retention decision). Reason: one file per employee needs no table. Alternative: keep v1's versioned files plus a table. Default in this plan: overwrite. A TC/self can still replace the picture, but the old image is not recoverable.
- **Client-side downscale** is added behavior (spec approved limits stay).

## File boundary (7 files, no SQL)
| File | Change |
|---|---|
| `helpers/audit_profile_photos.php` (new) | `aph_*`: store path resolve/containment, GD capability check, read authorization, write authorization (TC target / self via link), validate + normalize (EXIF orient, center-crop 512x512, white background, JPEG q85, metadata dropped), temp write + rename, activity log, shared photo/fallback markup, form markup. |
| `audit_profile_photo.php` (new) | GET/HEAD read (auth first, generic 404/403, image/jpeg, private no-store, nosniff, CSP) and POST `save_self` / `save_employee` (CSRF, role, target, view-only), then redirect. Other methods 405. |
| `audit_directory.php` | Load helper + assets; render picture and TC form in View Profile; allowed redirect context; sentinel and asset versions. |
| `helpers/audit_directory_cards.php` | Replace only the initials avatar content with the shared renderer (fallback initials). |
| `profile.php` | Own picture + separate form, or link/setup message. Existing name/email/password forms untouched; no change for non-Audit users. |
| `assets/audit_profile_photos.js` (new) | Delegated listeners (works inside the existing drawer without editing `audit_directory_insights.js`): preview, Cancel, canvas downscale, disable Save while submitting, image onerror -> initials. |
| `assets/audit_profile_photos.css` (new) | Scoped circular image, bounded preview, focus and status styles. Directory 54px avatar unchanged. |

## Contracts
**Read:** require login and effective Audit. Directory TC/Manager may read any existing employee picture; other Audit users only their own linked employee. Authorization is decided before touching the file. `?v=<filemtime>` is only a cache-buster.
**Write (both actions):** POST only, CSRF, active effective Audit user, not view-only.
- `save_self`: employee derived server-side from the session user through the explicit link, with Employee-Code consistency (`aper_link_exists`). Link is re-resolved at save time. Client-sent IDs are ignored.
- `save_employee`: effective role TC only; target ID must be an existing Directory employee. Manager and standalone Admin are denied. Acting-as follows the effective user; log both actor and effective user.
**Image pipeline:** one scalar upload, real upload provenance, size 1 byte..2 MiB, extension + detected MIME in {jpeg, png, webp}, dimensions <=4096, memory check before decoding, full decode, normalize, write to a temp file in the store with an exclusive name, verify, then insert the `activity_logs` row, then `rename()` over `<employee_id>.jpg`. If any step before the rename fails, the old picture is untouched. If rename fails after the log row, write a best-effort failure log and show an error. No original upload is kept. Orphan temp files are not deleted by this patch (no-deletion rule).
**Missing prerequisites:** GD (JPEG encode + needed decoders) or writable private store missing -> picture hidden-safe (initials) plus a clear "not available on this server" message to uploaders. No fatal, no fake success.

## Dependency order and checkpoints
0. **Gate (before any code): confirm GD + JPEG + WebP and a writable private folder on hosting, and enable `extension=gd` in local XAMPP php.ini.** John action, because no php.ini edit is made by me. If hosting has no GD, stop and re-plan (no pure-PHP fallback is proposed).
1. Helper + endpoint + isolated checks (Checkpoint A).
2. TC card/profile slice, then self-settings slice (Checkpoint B: review only the photo diff).
3. Package + checkpoint (Checkpoint C: hashes and prerequisites).
One main session, no subagents.

## Verification (two groups, one test file `tasks/audit-profile-photos/photos.test.php`)
1. **Identity/access:** TC saves for employee; linked Audit user saves own; deny other-person staff, non-Audit, Manager other-person, standalone Admin, invalid CSRF, view-only, missing/mismatched link; acting-as identity; GET/HEAD isolation; client-supplied employee ID ignored on `save_self`.
2. **Images/storage:** generated JPG/PNG/WebP accepted; corrupt, spoofed extension, SVG/GIF/PDF, oversize bytes, oversize dimensions, EXIF orientation, metadata stripped; path traversal/symlink rejected; failure before rename keeps the old file; GD-absent path returns the unavailable state.
Plus static checks: `php -l` on every changed/new PHP file, `node --check assets/audit_profile_photos.js`, `git diff --check`, and a `profile.php` non-Audit source check. Command: `& 'C:\xampp\php\php.exe' -d extension=gd tasks/audit-profile-photos/photos.test.php`. The test uses a temp store only; no app DB, no browser.
Limits stated up front: rendered layout, real phone uploads, Apache GD and hosting behavior stay owner verification.

## Delivery and rollback
Back up each changed existing file first; preserve line endings and unrelated working-tree changes (the Calendar edits). Release number comes from the then-current checkpoint (latest recorded V2.787, local only). Desktop latest-task-only folder + forward-slash ZIP: 7 files, Filipino README with hash manifest, GD and private-storage prerequisites, sentinel/version/hard-refresh steps, owner upload steps. **No SQL step.** Rollback: restore the 3 existing files; new files and stored pictures can stay.

## Risks
- GD availability on hosting (gate 0) is the main risk.
- Overwrite means no history of previous pictures (decision above).
- Rendered UI and real uploads are unverified until John tests locally.
- Existing raw DB messages in `profile.php` and shared `helpers/upload.php` hardening are out of scope; record only.
