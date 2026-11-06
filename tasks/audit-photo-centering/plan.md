# Technical plan: Audit photo centering

Status: APPROVED BY JOHN, 6 November 2026. Author: Codex.
Spec: approved SPEC-audit-photo-centering.md. John explicitly confirmed removing the rectangular file preview only here, never globally.
Separate scope follows the approved spec; existing root tasks/plan.md, tasks/todo.md and other task folders stay intact. Scoped checklist approved; implementation completed locally as V2.789. See todo.md for actual checks, package and limits.

## Result and architecture
Use the existing shared Audit picture form and multipart POST. Add the existing per-input preview opt-out only to its photo picker. Draw one movable square crop into a canvas shown with a circular CSS mask. Serialize that same crop into a square JPEG before the existing form submits. Existing server normalization and private save/read contracts remain sufficient: a square upload has no further positional crop to lose.

## Exact file boundary
| File | Proposed responsibility |
|---|---|
| helpers/audit_profile_photos.php | Targeted aph_form_html markup: data-ordesk-file-preview="off" on this photo input, labeled/focusable crop canvas, concise guidance, Reset position. Update aph_assets version and sentinel for the eventual patch. No image/security/storage function changes. |
| assets/audit_profile_photos.js | Shared delegated selection, crop rendering, mouse/touch/keyboard movement, reset, safe async JPEG preparation and existing form submission; retain avatar error fallback. |
| assets/audit_profile_photos.css | Scoped circular canvas, touch-action and grab/focus states, helper/control spacing and narrow-screen fit. Preserve existing avatar styling. |
| tasks/audit-photo-centering/centering.test.cjs | One isolated Node assert harness for geometry, lifecycle and shared-form/global-preview regression checks; no browser or new dependency. |

Source/security review only: audit_profile_photo.php, audit_directory.php, profile.php, helpers/audit_directory_cards.php, assets/audit_directory_insights.js, assets/ordesk-file-preview.js and existing tasks/audit-profile-photos/photos.test.php. Neither global preview asset nor existing consumers need edits: both upload paths already render aph_form_html and load aph_assets. Inspect exact content again if it changes before implementation.

## Frontend flow
1. Keep delegated listeners for drawer-injected forms. Use per-form WeakMap state: selection generation, source image, crop x/y, source square side, dragging/pointer state and submission phase. Cancel/new selection invalidate all prior asynchronous work; clean up object URLs on decode, failure/reset and detached form cleanup.
2. On selection, disable Save and clear the prior pending editor immediately. Keep Cancel available while loading. Validate supported image type, decode with the existing browser image path, then downscale the full oriented image to max 1024px on its longest side before retaining the working source. Reject corrupt/unsupported images with existing status UI. Do not silently submit an original when positioning/export fails.
3. Let working width/height be W/H, square side S=min(W,H), initial origin ((W-S)/2,(H-S)/2). Clamp source origin to x in [0,W-S], y in [0,H-S]. Render with the same drawImage(source,x,y,S,S,...) rectangle used for export. The CSS circle is a display mask; the stored file stays square as before. Square sources have no available movement and guidance explains this.
4. Dragging moves the image with the pointer: source origin changes by negative pointer delta times S/display-size. Use Pointer Events and pointer capture; cancel/release capture safely. Arrow keys move the image in the labeled direction; Shift+Arrow gives a larger step. Reset position restores the centered origin. Scope touch-action:none to the editor so scrolling elsewhere still works.
5. Draw into a 512x512 canvas styled at the current 128px preview size, bounded by available width. Use a white base for transparency, JPEG encoding at current quality, and existing <=2MiB limit. Labels, instructions, visible focus, role/status output and 44px action targets keep keyboard/touch access deliberate. Canvas must be exposed as an interactive labeled control, with instructions and position feedback, not an unlabeled image.
6. On Save, intercept only this form, freeze editing/disable Save and encode the latest crop. Capture the generation and confirm the form/selection are still current before setting a File through DataTransfer. Use an explicit ready-to-submit guard with requestSubmit to let native validation and the existing POST proceed once; no AJAX/new route. On encoding/File assignment failure, show error and restore editable state without saving a different crop. Do not change the picker until the prepared crop is ready. Cancel/reselection before preparation completes must invalidate it.
7. Non-JS uploads retain the existing server center-crop path; user-controlled positioning requires JS. A JS-enabled browser lacking required crop/submission capabilities gets a clear error, not a false saved-position promise.

## Backend and security boundary
POST remains audit_profile_photo.php -> require_csrf_for_post -> aph_authorize_save -> aph_process -> aph_save -> existing redirect. No crop coordinates or new permission decisions are accepted from the client. Client JPEG remains untrusted; existing real-upload/type/size/dimension/GD checks and normalization still apply. Existing actor/effective-user logging, personnel link resolution, private storage and atomic replacement stay in place. No SQL, data migration, permission/schema/config change or dependency.

## Dependency order and review checkpoints
Baseline/source drift and before-hashes -> shared markup plus crop-through-save vertical slice -> focused regressions/diff -> scoped package/checkpoint.
- First checkpoint: helper/JS/CSS agree on markup and the preview/export rectangle; shared selector opt-out affects only the Audit photo input. Implement these together so the editor is never shipped without its submission path.
- Second checkpoint: stale decode/encode, Cancel, failed conversion and native submission are covered, plus existing server regressions. Only after these checks pass, package the three changed runtime files.
- Documentation and read-only fixture preparation could be independent, but one main session handles this small shared-state change; no agent delegation needed. Runtime edits and their checks stay sequential.
- This plan approval precedes a separate scoped task checklist; implementation starts only after its later authorization.

## Sweep list
Verify both aph_form_html callers (TC drawer/direct profile, Audit self-settings), all .aph-preview selectors and form handlers, native file-input reset, drawer replacement and detached-form callback behavior, keyboard/touch states and avatar error fallback. Confirm unrelated file-input enhancement still uses the unchanged global shouldSkip/enhance path. Fix small in-scope equivalents through the shared form once; record larger/auth/schema/payment/delete findings without editing them.

## Verification: at most three scenario groups
1. Geometry: portrait/landscape/square, center/reset, pointer/keyboard direction, edge clamps and identical preview/export source rectangle.
2. Lifecycle: rapid A->B selection, Cancel during decode/encode, detached drawer, failed export/DataTransfer and one guarded valid submission; no stale/original fallback upload.
3. Integration/static: shared photo markup alone opts out; both callers remain shared; global preview file hash unchanged; run existing PHP photo regression suite, syntax and scoped diff/line-ending checks.

Commands after implementation, from repo root:
```powershell
node --check assets/audit_profile_photos.js
node --check tasks/audit-photo-centering/centering.test.cjs
node tasks/audit-photo-centering/centering.test.cjs
& 'C:\xampp\php\php.exe' -l helpers/audit_profile_photos.php
& 'C:\xampp\php\php.exe' -d extension=gd tasks/audit-profile-photos/photos.test.php
git diff --check -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css
git diff --stat -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css
git diff -- helpers/audit_profile_photos.php assets/audit_profile_photos.js assets/audit_profile_photos.css
```
No browser/UI tests under current rules. Node harness cannot prove real pointer capture, touch feel, browser image orientation or rendered layout; owner desktop/phone acceptance remains unverified. No implementation tests were run in this planning turn.

## Risks and mitigation
- Mismatched preview/save or server recentering: square JPEG from exactly the rendered rectangle; existing 512px normalization cannot shift its crop.
- Async callbacks/submission restore an older selection: generation checks at every decode/encode boundary; freeze edits on submit and explicit submission phase guard.
- Different image decoding/orientation in real browsers: use one decoded working image for preview/export; existing server handles normalized JPEG. Manual phone acceptance remains necessary.
- Fixed-scale square has no pan room: explain this; no unrequested zoom. Repositioning after save requires reselecting a source because the current store retains only normalized output.
- Hosting GD/private-store availability remains V2.788's existing prerequisite. Do not change php.ini or hosting settings in this patch.

## Delivery and status
Latest recorded actual app: V2.788 (Claude), local/Desktop packaged, recorded not deployed; screenshot does not establish hosting version. Choose the next patch number only after a collision/baseline check at implementation time. Back up each runtime file before targeted edits, retain line endings and unrelated dirty-tree work. Package only the three changed runtime files plus Filipino README/hash manifest in a new Desktop folder and forward-slash ZIP. Require exact compatible V2.788 before-hashes, no SQL; include asset version/sentinel/Last Modified/hard-refresh verification and rollback using backups. No commit/deploy or live claims.

## Implementation checkpoint
Spec/plan/checklist and implementation were approved by John. V2.789 local/Desktop packaged; scoped Node groups, 28 PHP regressions, syntax/diff/hash checks pass. No SQL/deploy; owner browser/phone/hosting acceptance remains unverified. See todo.md and vault plans/V2.789-audit-photo-centering.md.
