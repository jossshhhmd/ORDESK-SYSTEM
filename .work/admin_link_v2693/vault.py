from pathlib import Path
import json
V=Path('C:/Users/John Joshua/Desktop/ORDESK-Vault')
note='plans/V2.693-admin-audit-account-link.md'
text='''---
tags: [patch, audit, personnel, admin, security, profile]
patch: V2.693
date: 2026-10-21
---
# V2.693 — Privileged Audit TC/Manager employee links

Local completion only. User confirms the target account is on LIVE, not localhost. Actual live account identity, Directory 14570 Position, link and profile remain PENDING manual authorized action after deployment. No production deployment, login, import, account change or automatic linking. Last owner-confirmed deployment remains V2.683; current hosting baseline not inspected.

## Privileged-linking rule
Use existing User Control (`users.php`) account row → Edit → Link Audit Directory, exclusively from a genuine active System Admin workspace. Effective session role must be ADMIN and both `ordesk_admin_actor` and `ordesk_admin_mode` must be empty; DB administrator account must still be ACTIVE/ADMIN. System Admin acting as TC/Manager/Staff must return to System Admin first. Custom USER_CONTROL permissions never grant this privileged action. TC/Manager My Audit Team remains Staff/AUDIT-only; no global role guard weakened.

Target must be an existing AUDIT TC or MANAGER account, selected by explicit immutable user ID; employee lookup is by exact saved Employee Code, never name. Review shows account ID/name/login email/role/department/access and Directory code/name/Position/employment status. CSRF is required for POST. Ten-minute server-session review is bound to administrator and account, one-use after confirmation; current details are reread/locked and stale reviews rejected. No linking during GET, installation or migration.

Both privileged and ordinary Staff linking use shared constraints/store logic. Transaction locks employee then target account, checks both sides of stable audit_personnel_links and all users Employee Codes, retains existing unique constraints. No overwrite, unlink or reassignment. Identical repeat is idempotent. Account role, department, credentials and permissions are preserved. ACTIVE employee never auto-activates an inactive account. Non-ACTIVE employee requires explicit disable acknowledgment, then preserves existing access disable/epoch/session rules. Position correction is explicit in the review and atomic with linking, using the existing Directory update logic; never inferred from role.

Four approved Positions and full JD config are unchanged. Existing profile.php already uses effective session user_id, including Open Workspace acting mode. Shared profile renderer shows complete Position JD; unlinked TC/Manager message now directs to System Admin User Control. No Calendar, manpower, import, JD content, schema or migration changes. Minimal privileged audit actions carry administrator/account/employee IDs and code; no contact data, credentials or duties added to privileged logs.

## Delivery / installed baseline
Desktop PATCH_V2_693_Admin_Audit_Account_Link folder + forward-slash ZIP. Exactly three application files: users.php, helpers/audit_personnel.php, new helpers/audit_personnel_admin.php. Docs: PATCH_V2_693_README.md, PATCH_MANIFEST.json (bytes/SHA-256), BASELINE.json, VERIFICATION.json. Installed prerequisite: V2.692 personnel baseline with V2.690/V2.691, V2.689/V2.686 prerequisites and schema 2688. Nine applicable published dependency hashes matched currently installed files; other unchanged core dependencies exist and are recorded by current hash. No individually proven missing dependency, no unchanged resend/cumulative package, no SQL. No JS/CSS asset change; no ?v= bump needed. Users and linked-profile HTML sentinel patch-v2.693; users build meta V2.693.

Pre-review backup: _codex_backups/V2.693_review_20261021/ (preserves existing in-progress local code, not a clean pre-task snapshot). Published V2.686 users / V2.691 shared helper used for final scope diff. Separate live backup is mandatory before manual upload.

## Verification — three focused scenarios
1. PASS: actual User Control GET/review is non-mutating; existing synthetic AUDIT TC and Manager links confirmed; actual profile.php renders complete JD (all duty/section/time-frame content) in direct and effective acting sessions; four Position names/config unchanged.
2. PASS: direct and AJAX GET/POST privileged requests rejected for TC/Manager/Staff/MIS and acting sessions (including ADMIN-shaped session with actor); CSRF failures rejected; ordinary My Audit Team Staff creation/link/deactivate/reactivate succeeds and privileged targets stay rejected.
3. PASS: conflicting account/employee/codes rejected; repeat identical link unchanged; missing Position explicitly corrected; inactive account stays inactive; non-ACTIVE employee acknowledgment required, access disabled and existing session revoked. Two separate Admin processes racing to link one account to different employees produced one winner, one stale/conflict rejection and one stable link. Role/department/credentials preserved; minimal ID/code audit logs verified.

PHP lint PASS (3); node --check PASS on existing inline users JS (no changed JS asset). Scratch DB cloned only installed schema, no real account records copied; original users/Directory/links/activity logs/Calendar fingerprints unchanged; scratch DB removed; no migration. Test-harness setup issues corrected before final three-scenario run. No browser/mobile visual check, real login credentials, hosting/deployed baseline or actual live Glaiza identity/Position/link/profile verification.

## Pending production action — owner only
Verify prerequisite installation and upload only three app files after backup. Genuine System Admin → User Control → verify existing Glaiza account's exact ID/login email and AUDIT TC/Manager identity → Edit → Link Audit Directory → Employee Code 14570 → Review Employee. Verify employee identity/status and Position Audit Team Coordinator; if missing/incorrect, explicitly select the authorized correction. Confirm identity and any non-ACTIVE disable consequence, then Confirm Position and Link. Verify full JD in Profile including System Admin acting as Glaiza. Do not create a second account, change role or use name alone. Keep live deployment/link pending until separately confirmed.
'''
p=V/note
assert not p.exists(),'Existing patch note must not be overwritten'
p.write_text(text,encoding='utf-8')
entry='\n- V2.693 (21 Okt 2026): local System Admin User Control → explicit AUDIT TC/Manager Directory link review/confirm; genuine active Admin workspace only, acting sessions rejected; shared one-to-one/Employee Code conflicts + idempotency + transaction/CSRF/minimal logs; explicit Position correction, no activation, non-ACTIVE disable preserved. Three isolated actual-endpoint/profile/Staff/conflict/race scenarios + 3 PHP lint/inline JS syntax PASS. Three changed complete app files only; no SQL/assets/unchanged dependency resend; requires installed V2.692 personnel baseline/schema 2688. Desktop PATCH_V2_693_Admin_Audit_Account_Link + ZIP. Original data unchanged; scratch DB removed. Browser/live/Glaiza identity/Position/link/profile pending. User confirms account exists on live; no production action; confirmed-live V2.683 unchanged. See [[plans/V2.693-admin-audit-account-link]].\n'
updates={
 'modules/system-admin-users.md':'\n## Privileged TC/Manager employee linking — V2.693\nUser Control owns privileged existing AUDIT TC/Manager linking. Genuine active ADMIN session only; any acting workspace must return to System Admin. Exact account ID/login email and employee code review, explicit Position correction, CSRF + expiring confirmation, shared stable link constraints/transaction and minimal ID/code logging. Ordinary My Audit Team remains Staff-only. No automatic live setup; see [[plans/V2.693-admin-audit-account-link]].\n'+entry,
 'modules/access-security-core.md':'\n## Privileged personnel linking — V2.693\n`helpers/audit_personnel_admin.php` authorizes only effective ADMIN with no actor/mode plus current ACTIVE ADMIN DB account; USER_CONTROL custom access and Admin actor privilege cannot bypass this. All link GET/POST/AJAX in users.php guard server-side, POST requires CSRF and identity review. Shared store enforces one-to-one/code uniqueness and row locks; existing TC Staff-only authorization unchanged.\n'+entry,
 'modules/home-sidebar-auth.md':'\n## TC/Manager linked profile JD — V2.693\nExisting profile.php continues to read effective session user_id, never administrator actor. Shared helper renders full unchanged Position JD after manual User Control linking; unlinked TC/Manager directs to System Admin. No profile.php or JD config resend; published prerequisite hashes verified. Actual live target remains pending.\n'+entry,
 'reference/patch-history.md':entry,
 'NEXT.md':'\n## V2.693 — System Admin Audit account link (local complete; live pending)\n'+entry+'\nNext: owner verifies installed V2.692 personnel prerequisite, backs up and uploads the three V2.693 application files. Return to genuine System Admin → User Control → exact existing Glaiza account ID/login email → Edit → Link Audit Directory → code 14570 → Review → confirm/correct authorized Directory Position Audit Team Coordinator → Confirm Position and Link → Profile and acting-mode JD verification. Account is on LIVE per user; local identity absent. Actual live identity/Position/link and deployment are unverified; no automatic linking or role/activation changes.\n'
}
for path,append in updates.items():
 p=V/path;before=p.read_bytes();assert b'V2.693'not in before,'Duplicate update '+path
 with p.open('ab')as f:f.write(append.encode('utf-8'))
 assert p.read_bytes().startswith(before)and'V2.693'in p.read_text(encoding='utf-8-sig')
Path('.work/admin_link_v2693/vault_status.json').write_text(json.dumps({'updated':[note,*updates],'actual_vault':str(V),'last_confirmed_live_unchanged':True,'local_completion_only':True},indent=2),encoding='utf-8')
print('Updated actual vault plan, personnel/admin/security/profile notes, patch history and NEXT.md.')
