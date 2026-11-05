from pathlib import Path
import json, shutil
root=Path.cwd();work=root/'.work/calendar_actions_v2784';vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
receipt=json.loads((work/'package_receipt.json').read_text(encoding='utf-8'))
note=vault/'plans/V2.784-calendar-activity-actions.md'
if note.exists():raise RuntimeError('V2.784 note already exists')
backups=work/'vault_before';backups.mkdir(exist_ok=True)
def edit(relative,fn):
    path=vault/relative;raw=path.read_bytes();out=backups/relative;out.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(path,out)
    data=raw.decode('utf-8');nl='\r\n' if '\r\n' in data else '\n';new=fn(data.replace('\r\n','\n'));path.write_bytes(new.replace('\n',nl).encode('utf-8'))
files=', '.join(receipt['files'])
text=f'''# V2.784 Calendar activity actions
Codex, 5 November 2026. LOCAL / DESKTOP PACKAGED; NOT DEPLOYED. John approved TC-only edit/remove, including imported activities, same-drawer Head Office and additive correction-history SQL. Screenshot shows Head Office UI on live, but exact installed version and hosting hashes are not verified.

## Behavior and constraints
- Effective Audit TC can edit date, staff and text or confirm removal of an individual daily activity. Correction events preserve original imported/native rows and actor/effective identities. Calendar and own-staff views project the latest correction; validation, CSRF, locking, stale-revision and conflict guards apply. Imported Undo is blocked for corrected batches; re-import of an unchanged source does not restore a removed item. Approved request and decision history remain original and may differ from corrected Calendar activity.
- Add schedule Head Office selector opens the existing date, time and staff flow inside the drawer; server reuses acn_create_ho. Existing links route to the drawer. Source and asset sentinel: patch-v2.784-calendar-actions, audit_calendar.js?v=2.784.
- Known limit: original native Head Office/approved request staff-date stays reserved after moving/removing its projected activity because of existing unique indexes; explicit 409, no silent overwrite. Requires an archival-safe rebooking design to change. Old imported original rows also remain authoritative to import receipts.

## Exact delivery and dependencies
- Changed files: {files}. Plus Filipino README and PATCH_MANIFEST.json in Desktop PATCH_V2_784_Calendar_Activity_Actions folder and ZIP; SHA256 {receipt['zip_sha256']}. Archive has 9 entries, forward-slash paths and CRC/hash verification.
- Requires exact V2.783 runtime and V2.777/V2.688 schemas. Five before-file hashes and unchanged dependencies locally match V2.783 manifest; hosting baseline unknown. SQL migrations/audit_calendar_activity_corrections.sql adds a single InnoDB history table, delivered only; no app/live database migration or automatic deployment. Back up first, select the intended DB, apply and verify SQL before runtime upload, then manual live checks. Runtime backups _codex_backups/V2_784_Calendar_Actions_20261105/.

## Evidence and next action
- PASS: five changed PHP lints, JS syntax, targeted source/diff review, fake-DOM renderer and TC button/drawer assertions (not browser), 76 isolated MariaDB fixture assertions across existing workflows and corrections, actual corrected Undo rejection and re-import, role adapters including admin acting as staff, private reason exclusion, changed-staff own projection, native reservation; additive migration rerun retained all correction rows. PHP/DB fixture is separate port33318 and stopped; fixture data retained. ZIP CRC, forward-slash, bytes/hashes verified.
- NOT VERIFIED: actual HTTP/CSRF with logged-in sessions, real role/acting-as, browser/phone layout, live DB/schema, upload/hosting hashes, production restore or deployment. Fix sweep: direct old H.O links routed to drawer; same-pattern SQL/auth/schema broader changes excluded. No commit, deployment or application/live DB data write.
- Next: owner verifies actual hosting baseline/backups, runs selected-DB additive SQL, uploads listed files, validates sentinel/version and up to three live acceptance groups. Rollback restores matching runtime backups; preserve correction history and review reappearance of original rows before returning to old runtime. Graphify result in .work/calendar_actions_v2784/graph_receipt.json when available; freshness is not implied by saved notes.
'''
note.write_text(text,encoding='utf-8')
def update_next(s):
    lines=s.splitlines();matches=[i for i,x in enumerate(lines) if x.startswith('- **In progress (5 Nov 2026, Codex):**')]
    if len(matches)!=1:raise RuntimeError('current checkpoint drift')
    lines[matches[0]]='- **V2.784 (5 Nov 2026, Codex): LOCAL / DESKTOP PACKAGED; NOT DEPLOYED.** [[plans/V2.784-calendar-activity-actions]]. TC-only daily edit/remove incl. imported; Head Office form in drawer. Original/actor history preserved; corrected-batch Undo blocked and same-source re-import does not restore removal. Seven changed runtime/SQL paths + README/manifest; requires exact V2.783 baseline and selected-DB additive SQL after verified backup. 76 isolated fixture assertions, DOM harness, PHP/JS lint, migration repeat and ZIP checks PASS. Native source staff/date remains reserved after moving/removal. No browser, real-role/HTTP, live DB, hosting, upload or restore acceptance. Exact paths, package, limits and next step in note. Graphify pending/result in .work/calendar_actions_v2784/graph_receipt.json.'
    return '\n'.join(lines)+'\n'
edit('NEXT.md',update_next)
def add_after_heading(s, heading, entry):
    if s.count(heading)!=1:raise RuntimeError('heading drift '+heading)
    return s.replace(heading,heading+'\n\n'+entry,1)
edit('00_INDEX.md',lambda s:add_after_heading(s,'# ORDESK Vault - INDEX (basahin ito LANG muna)','- 2026-11-05 (Codex): [[plans/V2.784-calendar-activity-actions]] local/Desktop packaged; TC daily corrections, H.O drawer; additive SQL supplied only. Native old staff/date remains reserved; hosting/browser/real-role unverified.'))
edit('modules/audit-calendar.md',lambda s:add_after_heading(s,'## Changelog (dagdagan pagkatapos ng bawat patch)','- V2.784 (5 Nov 2026, Codex): TC daily correction/removal incl. imports and H.O drawer; SQL supplied only, 76 fixture assertions, DOM and lint pass; native source staff/date remains reserved, hosting/browser/real-role unverified. [[plans/V2.784-calendar-activity-actions]].'))
edit('reference/patch-history.md',lambda s:add_after_heading(s,'# Patch history index (V2.4xx - V2.6xx)','## V2.784 - Calendar activity actions (5 November 2026, Codex)\nLocal/Desktop packaged, not deployed; TC corrections, H.O drawer, additive history SQL; native source date reservation and live acceptance pending. [[plans/V2.784-calendar-activity-actions]].'))
print('Saved shared note, NEXT, index, module and patch-history; prior files copied to '+str(backups))
