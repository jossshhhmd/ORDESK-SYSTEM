# Technical plan: Audit profile pictures

Status: FOR JOHN'S PLAN REVIEW. Spec approved by John, 6 November 2026.
Canonical destination: `tasks/audit-profile-photos/plan.md`, explicitly approved by John to preserve unrelated unfinished root plans.
Spec: `SPEC-audit-profile-photos.md`; shared copy [[plans/audit-profile-photos-spec]].
This phase creates documentation only. A separate task checklist follows plan approval; implementation follows its own authorization. No runtime/SQL/config changes now.

## Outcome and approved scope
An effective Audit TC can upload/replace another Directory employee's picture in View Profile, including personnel without logins. An eligible linked Audit STAFF/TC/MANAGER can update their own picture in Profile Settings. Managers retain Directory viewing but do not gain other-person photo writes. One immutable employee ID owns the picture; account links are not changed.
The same picture appears in the Directory card, full/drawer employee profile and own settings. Initials remain the fallback. JPG/JPEG, PNG and WebP input: maximum 2 MiB and 4096 pixels on either axis, explicit preview/Save/Cancel. No gallery, removal, crop editor, sidebar/team-card/export expansion, new dependency or redesign.

## Verified source and capability ledger
- Directory entry: `audit_directory.php`, existing personnel guard and details rendering; `helpers/audit_directory_cards.php` renders initials. `assets/audit_directory.css:132` already gives avatars a 54px circle.
- Existing drawer: `assets/audit_directory_insights.js:initDirectory` fetches `.directory-details` into its dialog. Document-level delegated photo listeners can handle injected forms without changing the dashboard/drawer bundle.
- Self entry: `profile.php` is the existing sidebar Edit Profile route. Its existing account/password POST handlers remain independent; do not route uploads through them.
- Identity/security: `helpers/access.php:ordesk_can_manage_audit_personnel` currently admits Audit TC/MANAGER; `helpers/personnel_access.php` enforces account/employment eligibility. `aper_profile_html` resolves the explicit link; `aper_link_exists` checks Employee Code consistency.
- Concurrency reference: `helpers/audit_account_linking.php:atl_confirm/atl_snapshot` locks employee, selected user and link rows. Photo saves must coordinate with that order rather than locking the link first.
- Upload reference: `helpers/upload.php:ordesk_validate_uploaded_file` is the existing general attachment validator. Add feature-specific image-only checks without changing this shared validator.
- Private storage/read reference: `helpers/barcode_feedback.php:bfi_storage` rejects website-root storage; `barcode_feedback_photo.php` checks authorization before serving a generated filename with private/no-store/nosniff headers. Do not reuse barcode data or permissions.
- Local read-only capability probe: PHP CLI 8.2.35, fileinfo and EXIF loaded, memory_limit=512M, post_max_size/upload_max_filesize=40M. GD is NOT enabled normally. `php -d extension=gd --ri gd` successfully loads the bundled GD with JPEG/PNG/WebP. This verifies CLI codec availability, not XAMPP Apache or hosting configuration. No php.ini was edited.
- Current target runtime files have no pre-existing tracked diff from this task; unrelated Calendar changes are preserved. Latest recorded app remains V2.787 local/Desktop packaged; hosting baseline/version unknown.

## Architecture and exact file boundary
| File | Change and responsibility |
|---|---|
| `audit_directory.php` | Load shared helper and scoped photo assets; obtain metadata for the current page/details; render profile picture and authorized TC form; add later release sentinel and asset versions. |
| `profile.php` | Render own linked photo and independent picture form or link/setup help; load scoped assets; keep existing name/email/password forms and non-Audit page behavior. |
| `helpers/audit_directory_cards.php` | Replace only the initials avatar contents with the common photo/fallback renderer; use the page metadata map, preserving layout/actions. |
| `helpers/audit_profile_photos.php` (new) | `aph_*` setup, link/target authorization, batch metadata lookup, private storage, validation/normalization, transactional save/logging and shared markup. No namespace collision found in targeted search. |
| `audit_profile_photo.php` (new) | One authenticated photo endpoint: GET/HEAD reads, POST save_self/save_employee; JSON for scoped JS and fixed validated redirects for ordinary forms. Other methods return 405. |
| `assets/audit_profile_photos.js` (new) | Delegated selection/submit/cancel/error/fallback listeners for existing and injected forms; multipart upload; update matching visible avatars only after success. |
| `assets/audit_profile_photos.css` (new) | Scoped circular images and bounded preview/forms/focus/status styles shared by both entry points. Preserve existing Directory avatar/card dimensions and settings layout. |
| `migrations/audit_profile_photos.sql` (new) | Add only the photo metadata table; no update/backfill/alter of existing personnel/account tables. Final release README names this exact SQL file. |

Total proposed delivery: 8 runtime/SQL files, 3 existing and 5 new. Actual upload package excludes fixtures and planning docs.
Unchanged reuse: access/personnel/link/upload/bootstrap helpers, existing Directory dashboard CSS/JS, sidebar, My Audit Team, reporting/export assets. No general helper refactor is required.
Planned fixture files: `tasks/audit-profile-photos/photos.test.php` and `tasks/audit-profile-photos/ui.test.cjs`; not created during this phase. Local fixture images are generated by GD, not obtained from real users.

## Persistent metadata and private storage
Create `audit_profile_photos` as InnoDB, keyed by `employee_id INT PRIMARY KEY` to match existing signed Directory IDs. Minimal columns: `stored_name CHAR(52) NOT NULL`, `sha256 CHAR(64) NOT NULL`, `version INT UNSIGNED NOT NULL`, `updated_at DATETIME NOT NULL`. Generated names are 48 lowercase hex characters plus `.jpg`; the canonical output MIME is always image/jpeg.
No image BLOB, original filename, account-owned duplicate, triggers, cascading foreign key or alteration of existing tables. Existing identity/import/employment operations do not overwrite photo metadata. The table records one current reference per employee; successful events go to existing `activity_logs` transactionally.
SQL must be additive/repeat-safe and fail clearly on an incompatible existing table, not silently accept the wrong schema. The runtime helper checks prerequisites without creating/altering tables or making unrelated Profile Settings unusable. Missing metadata setup shows initials plus a useful setup message to authorized uploaders.

Use optional `ORDESK_AUDIT_PROFILE_PHOTO_STORAGE` through existing `ordesk_env`, otherwise the established sibling `ordesk-private/<app-hash>/audit_profile_photos` pattern outside both the application directory and DOCUMENT_ROOT. Validate resolved existing parents, relative segments, symlinks/junctions and containment before writing/reading. Do not share the barcode subdirectory/configuration or accept client paths. No .env or hosting config edit is included.
The private directory must be writable by PHP without world-writable permissions. Setup failure is explicit. Do not fall back to public uploads when private storage is unavailable. Existing .htaccess defense may accompany the private directory, but privacy cannot depend on Apache rules because hosting may use Nginx.

## Server contracts and concurrency
1. GET/HEAD `audit_profile_photo.php?employee_id=<id>&v=<version>`: require an eligible logged-in effective Audit user. Authorized Directory TC/Manager may view existing personnel pictures; other Audit users may read only their explicitly linked employee's picture. Check access before file existence/metadata details. Return a generic unavailable response for missing/unauthorized targets, no raw filesystem path. Use image/jpeg, inline generated download name, private/no-store, nosniff and restrictive CSP; HEAD has no body. URL version is a display/cache token, never an authority or history selector.
2. POST `?action=save_self`: require CSRF, active effective Audit user and a current eligible, Employee-Code-consistent explicit link. Derive the target from the session/link; client employee IDs cannot select the target. Compare form-time employee/link epoch and photo version with fresh values to reject a stale form after relinking or replacement.
3. POST `?action=save_employee`: require CSRF and an active effective Audit TC; resolve the submitted positive target ID to a Directory employee. Audit Manager or standalone Admin cannot use this action merely because they can read the Directory. Acting-as follows effective-role scope; record actual actor/effective user. Honor existing read-only/view mode and employment gates.
4. Both save paths call the same helper. Recheck actor/effective-account eligibility, target and link inside the save transaction. Lock Directory employee first, then involved users in deterministic ID order, then relevant personnel links, then photo metadata. Compare expected `version` (zero when no prior metadata); stale requests return 409 without switching the reference. This serializes first uploads and replacements and coordinates with current relinking logic; bounded deadlock failure preserves the prior reference and asks for reload/retry.
5. JSON response contract: success includes `ok`, target employee ID, new versioned photo URL and safe user message; failure includes `ok=false` and safe message with an appropriate 400/403/409/413/415/503 response. No stack trace, SQL error, original filename, private path or other personnel data. Oversize body/upload error is handled explicitly even if PHP discarded the multipart fields.
6. Ordinary multipart forms use the same endpoint without JavaScript. Fixed destination rules permit only own `profile.php` or the authorized Directory details/list context through existing allowlisted context helpers. Never accept an arbitrary redirect URL. For AJAX, preserve the open drawer and refresh matching visible cards/summary after a successful save; on error leave the current image/form context in place.

## Image processing and failure safety
- First enforce one scalar uploaded file, actual upload provenance/status, actual nonzero bytes <=2 MiB, strict allowed extension+detected MIME, valid image dimensions <=4096 each and available decoder. Reuse the existing validator, then tighten its general attachment behavior. Refuse SVG/GIF/PDF or malformed/spoofed content.
- Confirm GD and mandatory JPEG encoder functions at runtime; accepted input codec support must be present. Decode the full image successfully; apply JPEG EXIF orientation when present, then center-fit/crop to a fixed 512x512 image on a white background and encode JPEG at quality 85. PNG/WebP transparency is flattened. Re-encoding removes embedded metadata. No client-provided crop coordinates or original byte serving.
- Check the available PHP memory budget before decoding large allowed dimensions; reject images that cannot be safely processed with a useful message. Bound the result and release GD resources on every path. Missing prerequisites never cause an unhandled fatal error or fake successful upload.
- Fully write/close the processed image under a fresh exclusive generated name in the private store, verify its byte/hash result, then perform the short DB transaction that switches metadata, increments version and inserts the required activity event. Log target employee, actor/effective IDs, prior/new version and time without bytes/private paths.
- A definite prepare/update/log/commit failure rolls back the reference so the old image remains usable. For an ambiguous commit outcome, reload the current reference before reporting whether the save succeeded; do not claim unchanged state when the DB cannot confirm it. The new immutable file stays available whichever transaction outcome occurred.
- No original upload is retained. Do not delete older saved or unreferenced generated files in this patch, including failed writes; this respects the no-deletion scope. Incomplete/unreferenced output remains private and never becomes the current picture. Disk usage from replaced/orphaned outputs is a documented limit for later approved retention work.

## Frontend integration and accessibility
Use small shared helper-rendered picture/forms with employee ID, current version, initials and same-origin endpoint URLs. Batch-read metadata once for current Directory page IDs, not one query per card. Self settings resolves its own link and uses the same renderer. If read/schema/file fails, keep existing initials without a broken icon or layout shift.
The new JS attaches to document-level `change`, `submit` and `click`, so forms copied into the existing drawer work without editing `assets/audit_directory_insights.js`. It handles only photo-form attributes. Revoke object URLs after selection replacement/cancel/save/drawer close; reset canceled forms to the saved image; disable Save while uploading and restore it on failure. Handle non-JSON/login/network failures with a safe retry message.
Only update saved-image sources after confirmed success, matching the returned employee ID across the open profile and visible grid/own summary. An unsaved preview is confined to the current form. Use delegated image failure handling for dynamically injected images. The non-JS upload, initials, links and separate account/password forms remain functional.
Maintain input labels/format help, visible focus, live status/error text, touch-sized actions, bounded preview and drawer Escape/focus return. Do not widen the Directory table or add a photo column.

## Dependency order and review checkpoints
One main session; no parallel agents needed. Order: prerequisite/schema contract -> shared processor/security/persistence -> endpoint with isolated core checks -> TC profile/card slice -> self-settings slice -> focused integration checks -> package/checkpoint. Shared helper and endpoint contract must be stable before frontend wiring.
Checkpoint A: verify local image processing and transaction/identity/failure contracts using isolated fixtures before wiring live-facing forms. Checkpoint B: review only the photo forms/cards/settings diff and the three bounded verification groups. Checkpoint C: exact baseline/hash/dependency/package review before manual owner upload. These are plan stages, not a task checklist or permission to run implementation.

## Verification: exactly three bounded groups
1. **Identity/access:** TC employee write and own linked Audit write; deny other-person staff, non-Audit, Manager other-person, standalone Admin, invalid CSRF, read-only and missing/mismatched links. Cover acting-as identity, stale link/version, first-save/concurrent replacement and authenticated GET/HEAD isolation.
2. **Images/persistence:** generated JPG/PNG/WebP; corrupt/spoofed/oversize/dimension/unsupported codec cases, EXIF/metadata normalization, unsafe paths and storage/DB/log failure preservation. Use a disposable isolated fixture DB only when testing true transactions/concurrency; never production/app tables. Run repeat-safe migration checks in that fixture.
3. **Integration/static:** shared IDs/URLs and delegated direct/drawer form wiring, saved-versus-preview/cancel/failure behavior, fallback and list context; unchanged account/password forms; syntax and exact package paths/hashes. Node assertions use the existing test environment or tiny scoped fakes without new dependencies; no browser or UI test session.

Planned functional commands after files exist:
```powershell
& 'C:\xampp\php\php.exe' -d extension=gd tasks/audit-profile-photos/photos.test.php
node tasks/audit-profile-photos/ui.test.cjs
& 'C:\xampp\php\php.exe' -l audit_directory.php
& 'C:\xampp\php\php.exe' -l profile.php
& 'C:\xampp\php\php.exe' -l helpers/audit_directory_cards.php
& 'C:\xampp\php\php.exe' -l helpers/audit_profile_photos.php
& 'C:\xampp\php\php.exe' -l audit_profile_photo.php
node --check assets/audit_profile_photos.js
git diff --check
git diff --stat
```
The fixture command must create/use only isolated allowlisted storage/DB paths and stop clearly if unavailable. Test teardown must not delete files/databases without separate authorization; retain the small fixture and stop any owned test process. Runtime must also fail safely when GD is absent. CLI `-d extension=gd` is a test-only invocation, not proof that Apache/hosting has GD enabled.

## Same-pattern sweep, delivery and rollback
Sweep once for initials/photo locations in the two requested entry points, direct/drawer form handling, link/role/CSRF mismatches, upload errors and stale image references. Fix only small in-scope photo issues. Record broader existing raw DB messages in Profile Settings, unrelated attachment hardening, account linking/schema/auth changes and other avatar locations without editing them.
Back up each changed existing file before implementation; preserve per-file line endings and unrelated working-tree changes. Use a release number determined from the then-current checkpoint, with caller asset version bumps and a source sentinel.
Produce a new latest-task-only Desktop folder and forward-slash ZIP containing exactly the eight runtime/SQL files plus Filipino README/hash manifest. README: select the correct DB, back up first, additive SQL and schema verification, private storage/GD configuration prerequisites, exact runtime dependency/before hashes, file destinations, source sentinel/version/Last Modified/hard refresh, owner upload steps and rollback. Do not package original images, credentials, fixture data or unchanged dependencies.
Rollback restores the three changed existing files from the actual hosting backup; retain new table/private files/new unused endpoint/assets unless John authorizes cleanup. Check prerequisite hashes before any manual upload; V2.787 alone is not a complete hosting baseline.

## Risks, open installation prerequisites and phase status
- **Local normal PHP lacks GD:** bundled CLI loading works, but actual XAMPP web PHP must enable it before local functional upload acceptance. No persistent config change is included. Hosting JPEG/PNG/WebP/GD, EXIF behavior, memory and writable private path remain unverified.
- **Identity/replacement races:** serialize on existing employee and account/link locks, compare versions and reject stale forms; test on isolated InnoDB. Do not silently remap or retry a different identity.
- **Private storage/DB failures:** never point metadata at an incomplete image; log and switch reference atomically. Private unreferenced outputs may accumulate because cleanup is deliberately outside scope.
- **Rendered UI/real uploads:** static and fixture checks do not verify actual desktop/phone layouts, effective-role HTTP sessions, hosting limits or production upload behavior. No browser, application DB, live storage or hosting probe was run in this phase.
Resolved: approved spec and separate plan folder. Proposed implementation decisions awaiting this plan review: new metadata table, shared read/write endpoint/helper/assets, 512px normalized JPEG output, version conflict handling and private-storage setup.
Next: John approves/changes this plan -> author a separate scoped task checklist -> later authorized implementation. No new application patch/package/version exists for profile pictures yet.
