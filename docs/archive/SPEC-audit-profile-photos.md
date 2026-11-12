# Spec: Audit profile pictures

Status: SPEC APPROVED by John, 6 November 2026. Technical plan is for review.
Author/date: Codex, 6 November 2026.
Capability: `audit-profile-photos` (one shared picture with two upload entry points).

## Objective and confirmed scope
Add an optional profile picture for Audit personnel. John requested TC-managed upload in View Profile and self-upload in Account Settings; John explicitly confirmed Audit users only. The picture replaces the initials in the Directory card and appears on the employee profile and linked user's Profile Settings summary.

John approved this specification on 6 November 2026 and authorized the separate plan folder. Plan is the current phase; task checklist and implementation require subsequent review. No application code, SQL execution or persistent configuration change is authorized by spec approval alone.

## Approved requirements and defaults
- TC means effective role `TC`, department `AUDIT`.
- An authorized Audit TC can upload/replace a picture for an existing Directory employee, including an employee without a login account, within the existing Directory management scope.
- Audit users (STAFF, TC and MANAGER) can upload/replace only their own picture through Profile Settings when they have a valid explicit personnel link.
- New ability to change another person's picture is TC-only. Existing Manager Directory access remains; Manager photo management is not inferred from that access. A Manager can change their own linked picture.
- System Admin acting as a user follows that effective user's scope; view-only sessions cannot upload. Record both actual actor and effective user. Do not grant standalone System Admin a new photo-management workflow.
- JPG/JPEG, PNG and WebP; maximum 2 MiB per file and 4096 pixels per dimension. One current picture per employee. No crop editor, galleries, removal button or approval queue.
- Changes persist only after explicit Save Picture. A selection preview and Cancel leave the current saved picture intact.

## Verified current behavior
- `helpers/audit_directory_cards.php:9` renders initials via `adir_initials`, without a stored photo.
- `audit_directory.php` has authenticated personnel management, CSRF-protected POST actions and a `view=details` employee profile.
- `assets/audit_directory_insights.js:initDirectory` fetches `.directory-details` into the existing profile dialog. Both dialog and direct details URL must support the picture form.
- `profile.php` is the existing Profile Settings route, reached by the sidebar Edit Profile item. It scopes its user to `$_SESSION['user_id']`, supports name/email/password forms, and currently renders an initial in `.big-avatar`.
- `helpers/audit_personnel.php:aper_profile_html` resolves the account through `audit_personnel_links`; `audit_personnel_links` has unique employee/user relationships in the schema contract.
- `helpers/access.php:ordesk_can_manage_audit_personnel` currently allows effective Audit TC and MANAGER. New photo writes need their own explicit target authorization; existing Directory read access alone is insufficient.
- `helpers/upload.php:ordesk_validate_uploaded_file` already checks upload status, upload provenance, byte size, extension/MIME and image headers. It also accepts non-image attachments, so this feature needs a strict image-only allowlist and mandatory decoding checks.
- `barcode_feedback_photo.php` demonstrates authenticated image delivery from private storage with no-store and nosniff headers. Reuse the established approach, without coupling profile pictures to barcode permissions/data.
- Targeted source search found no existing `avatar`, `profile_photo`, `profile_picture`, `photo_path` or `picture_path` data implementation to reuse. No application DB or hosting inspection was performed.

## User flow and UI requirements
1. Directory: preserve the existing card layout, status badge, name, Employee Code and actions. Render a small circular photo using a consistent square source and object-fit cover; otherwise show the current initials. Any existing table profile/avatar location uses the same picture without widening the table or adding a new photo column.
2. View Profile: show the employee's picture, name and Employee Code together. For an authorized TC, show a labeled file input, accepted formats/size, preview, Save Picture and Cancel. The control works in both the existing drawer and direct profile page. Preserve list search, sorting, pagination and return context after save.
3. Profile Settings: eligible Audit users see the same picture and a separate picture form. Name/email/password forms continue independently. The server determines the employee from the effective session user; submitted employee/user IDs cannot choose another person.
4. After a successful save, the profile and visible card/summary show the new image without a stale cached version. A later authenticated page load shows that same current image.
5. No valid personnel link: display initials and a clear message directing staff to TC/Manager account linking, or privileged personnel to System Admin User Control. No name/email matching, automatic link or account creation.
6. Responsive and accessible: labeled input, keyboard-operable actions, visible focus, clear success/error status, bounded preview, and existing dialog Escape/focus return. Photo failure falls back to initials without a broken-image icon.
7. Sidebar avatar changes, My Audit Team card changes, reports/exports and broader Account Settings redesign are outside this patch. Existing initials there can remain.

## Ownership, access and persistence contract
- Canonical photo ownership is the immutable Directory employee ID, independent of whether a login exists. Account Settings resolves that employee via the existing explicit link and consistent Employee Code. It must never create a second account-owned copy.
- Missing, conflicting or stale links block self-upload with a useful message. Revalidate identity/authorization at save time. Concurrent relinking or photo replacement must not attach an image to the wrong employee or corrupt the current reference.
- TC target IDs must resolve to a real allowed Directory employee. Self-upload uses the active authenticated Audit user's own eligible personnel record only. Preserve existing employment/session eligibility rules.
- Image reads require login and target-level authorization: existing authorized Directory viewers can read Directory pictures; linked Audit users can read their own. Non-Audit users and unrelated staff cannot enumerate other employees' pictures through a direct URL.
- POST and any AJAX request enforce CSRF, effective role, target ownership and view-only restrictions on the server. Hiding an upload control is insufficient.
- Store uploaded/processed bytes outside the public website folder under server-generated names. Do not expose filesystem paths or original filenames in URLs or messages. Use the existing authenticated delivery pattern and path allowlisting.
- Require actual successful image decoding; re-encode the accepted image into a bounded thumbnail and discard embedded metadata. Reject SVG/GIF/PDF, mismatched or corrupt images, oversize dimensions, upload errors and unsupported codecs. No arbitrary remote-image URL input.
- Save a valid image completely before switching the current metadata reference. If processing, storage, DB or required audit logging fails, the prior picture remains usable. The technical plan must specify atomic reference updates and concurrent-save behavior.
- Record target employee ID, actor/effective-user IDs, time and successful replacement in the existing activity log conventions. Do not store image bytes/base64 or sensitive filesystem paths in logs.
- Persistent metadata may require additive SQL; exact schema and storage configuration are a Plan-phase decision requiring review. No schema execution/backfill/link remapping in this phase. Missing installation prerequisites produce a clear unavailable state, not a broken page or fake saved result.
- No cleanup/deletion of existing files is authorized by this spec. Replacement changes the current reference; old private files remain until a separately approved retention/cleanup decision.

## Tech stack
Existing PHP 8.2/MySQLi application, MySQL/MariaDB schema conventions, vanilla JavaScript/CSS and session authentication. No new dependency or framework. Image-processing capability and hosting writable private storage must be verified during planning; do not assume GD/WebP/EXIF support on hosting.

## Project structure and source boundaries
Existing entry points/rendering: `audit_directory.php`, `profile.php`, `helpers/audit_directory_cards.php`, `assets/audit_directory_insights.js`, `assets/audit_directory.css`.
Existing contracts to inspect/reuse: `helpers/audit_personnel.php`, `helpers/audit_personnel_schema.php`, `helpers/access.php`, `helpers/personnel_access.php`, `helpers/upload.php`, `helpers/admin_user_control.php`, `helpers/audit_account_linking.php`, `barcode_feedback_photo.php`.
Proposed new file names for later Plan review: `helpers/audit_profile_photos.php` for shared photo behavior; `audit_profile_photo.php` for authenticated reads. A scoped fixture file and an additive migration, only if required, will receive exact paths in the plan. These files are not created now.
Canonical spec: `SPEC-audit-profile-photos.md`; shared review copy: `ORDESK-Vault/plans/audit-profile-photos-spec.md`. Existing `SPEC.md` and unrelated `tasks/` work remain untouched.

## Code style
Preserve existing per-file line endings and make targeted edits. Reuse prepared-query and escaping helpers, session identity, CSRF fields and existing dialog behavior. Example of the current linked-personnel lookup style:

```php
$e=aper_query($conn,'SELECT d.* FROM audit_directory d JOIN audit_personnel_links l ON l.employee_id=d.id WHERE l.user_id=?',[$userId])[0]??null;
```

Authorization is validated separately before any write; never trust a client-supplied identity or rely on this lookup alone for upload permissions.

## Commands for later verification
Run only for files actually changed/created; these are proposed checks, not tests run for this draft:

```powershell
& 'C:\xampp\php\php.exe' -l audit_directory.php
& 'C:\xampp\php\php.exe' -l profile.php
& 'C:\xampp\php\php.exe' -l helpers/audit_directory_cards.php
& 'C:\xampp\php\php.exe' -l helpers/audit_profile_photos.php
& 'C:\xampp\php\php.exe' -l audit_profile_photo.php
node --check assets/audit_directory_insights.js
git diff --check
git diff --stat
```

Dev serving uses the existing XAMPP setup; no frontend build command or new server is required. The plan must provide the exact fixture-test command after choosing the test file.

## Testing strategy: maximum three focused groups
1. Identity/access: TC target update, own linked Audit user update, unlinked/conflicting link denial; deny non-Audit, other-person staff, invalid CSRF and view-only; effective-role and relinking isolation.
2. Image/persistence: valid supported formats; spoofed/corrupt/oversize input; decoder/storage/DB/log failure preserves the old picture; concurrent replacement/reference consistency and authenticated image delivery.
3. Source/integration: shared picture identity across card/details/own settings, drawer/direct-page form wiring, fallbacks, separate existing settings forms and preserved list context. Syntax checks on every changed PHP/JS file plus diff review. Static/fixture checks cannot prove rendered behavior.

Use isolated fixtures and small assertions for new security/non-trivial logic; do not write to the application/live database. No browser/UI testing unless John explicitly requests it later. Real upload/role/device/hosting acceptance remains owner work unless separately authorized.

## Boundaries
- Always: source inspection before edits; explicit effective-user checks; image validation; prepared queries; escaped output; existing personnel links; backups; scoped same-pattern sweep; truthful local/live status; checkpoint/Graphify updates.
- Review first: technical plan, task checklist, additive schema/storage choice, any broadened permission, new dependency, retention/deletion policy, or expansion beyond Audit.
- Never: auto-match or remap identities; execute schema/data changes in this phase; edit vendor/private assistant settings; expose raw upload paths; alter payments; auto-deploy, commit or delete files.
- Later implementation requires a latest-task-only Desktop folder/forward-slash ZIP with Filipino README, exact prerequisites, backup/hash manifest, SQL disclosure, sentinel and changed-asset version bumps. Do not reserve a patch version before implementation or claim compatibility from V2.787 alone.

## Success criteria
- TC can save an optional picture from View Profile; an eligible linked Audit user can save their own through Profile Settings.
- One employee-owned photo supplies the Directory card, direct/drawer profile and own settings, including personnel without login accounts managed by TC.
- Unauthorized writes/reads and invalid images are rejected server-side, with no change to existing identities or saved picture on failure.
- Missing pictures/files fall back to initials; desktop/mobile controls remain readable and usable within the current design.
- Exact runtime/schema/storage dependencies, meaningful checks and manual hosting limits are documented before packaging.

## Approval receipt and checkpoint
John approved this full spec and its defaults on 6 November 2026: Audit-only, TC management of others (Manager self-only), formats/limits, private authorized storage/reads, employee-owned persistence, replacement-only UI and explicit Save/Cancel. He also approved `tasks/audit-profile-photos/plan.md` as the separate plan destination; unrelated root tasks remain intact.
Latest recorded application patch: V2.787 (Claude, 6 November 2026), local/Desktop packaged and not deployed per NEXT. Hosting baseline unknown; this is not a new application patch. Existing Calendar working-tree changes are unrelated and preserved.
Checks this phase: targeted source/role/link/upload/drawer inspection and scoped Graphify query; graph reported stale/pending so exact source was authoritative. No runtime lint, upload/DB/browser/hosting tests or application change.
Current phase: technical plan for review at `tasks/audit-profile-photos/plan.md`, shared as [[plans/audit-profile-photos-plan]]. New plan decisions require review before a separate task checklist and implementation. Local CLI GD is not normally enabled; bundled GD loaded successfully for a read-only capability probe. Apache/hosting image processing and writable private storage remain unverified. No runtime/SQL/config changes.
