from pathlib import Path
import json,shutil,zipfile,hashlib

root=Path.cwd()
vault=Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
out=Path(r'C:\Users\John Joshua\Desktop\Codex')
name='ORDESK_AUDIT_CALENDAR_EVENT_LABEL_HOTFIX_20261023'
package='PATCH_V2_703_Audit_Calendar_Event_Label_Hotfix'
backup=root/'_codex_backups/V2.703_20261023/vault'
checkpoint='''## V2.703 - Audit Calendar event-label hotfix (23 October 2026)
LOCAL HOTFIX APPLIED/TESTED; PRODUCTION DEPLOYMENT AND LIVE VERIFICATION PENDING. Supersedes V2.702 full-name resolution and compact-label behavior; V2.702 history below remains dated evidence. Previous four local Calendar files exactly matched the delivered V2.702 manifest before edits, and that checkpoint records live deployment pending. The pre-V2.702 formatter directly used branch `r.b` as Month/Week/Agenda/day primary text. A live branch-only result cannot come from the inspected V2.702 name-first formatter, even with missing assignments; actual hosting directory/version/asset body/cache cause is UNDETERMINED because no live URL, hosting file download or hosting session was available. Do not assume cache or claim a confirmed deployment failure.

Remaining local code cause corrected: short assignment snapshots could override existing linked Directory full names; full-name lookup now joins each exact assignment employee_id to audit_directory.id (including historical/inactive display), with assignment snapshot fallback if record/name is unavailable. No guessed short-name/account link, current-user substitution or data rewrite. Legacy unlinked names remain recorded evidence; missing surnames cannot be fabricated. Blank linked assignments cannot resurrect unrelated legacy text. Canonical names/title, full primary name +N more for Month/Week, all names in Agenda/day details, Unassigned Auditor fallback, Year hover/day drilldown, Today/undated-tray staff labels; details retain branch name/code, all physical/reporting staff, company/date/status/deadlines/remarks. Optional missing branch full names remain Not available.

Changed runtime: audit_calendar.php (sentinel patch-v2.703, JS/CSS ?v=2.703), helpers/audit_calendar.php (acal_calendar_payload exact-ID full-name join + names/title), assets/audit_calendar.js (row names, eventLabel/compactLabel/chip/listEvent/weekView/yearView/rail/openRow), assets/audit_calendar.css (wrapping and readable horizontally scrollable narrow Month grid; mobile Agenda default retained). Browser testing found and fixed phone Month crowding. No SQL, business writes/backfill, role/guard, Add/Edit/Import handlers, KPI/status/deadline/filter change. Four before-files: _codex_backups/V2.703_20261023/. Shared personnel/access dependencies were inspected unchanged and omitted.

PASS: 2 PHP lint, JS node check, diff whitespace; 3 focused groups: actual read-only DB/payload preservation and temporary exact-ID full-name fixtures (1485 PHP assertions), plus actual Calendar markup/CSS/JS in headed Chrome isolated loopback UI harness (105 checks). Month/Week/Agenda/Year day drilldown/mobile, all seven synthetic October dates, same-auditor/day distinct schedule IDs/branches, complete clicked team/company/remarks, long names/escaping/unassigned/overflow and ID filter verified; screenshots visually reviewed. Eight original tables fingerprint-identical; temporary tables removed. Normal application URL redirects to login; no real login or injected application session. Data limitation: 723 real schedules, 261 saved legacy-name schedules; Directory and ID assignments empty, 56 October rows undated/unassigned. Real January saved names and branch clicks verified; actual full surnames and real October 5/6/8/12/13/15/24 cannot be verified locally. Real Glaiza/acting session, authenticated full app, Save/Add/Edit/Import/download and production/cache behavior remain UNVERIFIED.

Delivery: Desktop/Codex/ORDESK_AUDIT_CALENDAR_EVENT_LABEL_HOTFIX_20261023.patch (four related runtime paths, changed hunks only, pre-V2.702 inspected baseline), plus _FROM_V2702.patch for the exact original V2.702 baseline; choose ONE by git apply --check. _README.md contains exact PowerShell actual-live backup -> isolated staging LF normalize -> baseline dry-run -> apply/lint/final-hash checks -> manual helper/assets/caller-last upload. _MANIFEST.json contains both before/after hashes and verification. Same four artifacts are in Desktop/Codex/PATCH_V2_703_Audit_Calendar_Event_Label_Hotfix folder + forward-slash ZIP; no complete source files, SQL, credentials, data dumps, tests or unrelated changes. Both diff variants checked/applied/content-compared/reverse-checked/reversed to identical LF before-files; repeated apply rejected. Actual live compatibility remains unverified until downloaded hosting files pass dry-run and target hash checks; never force conflicts.

Application/rollback: see the adjacent delivery README (no separate duplicate plan). Confirm actual document root first; download/keep untouched four live before-files, select matching diff in staging, verify final hashes, upload helpers/audit_calendar.php then assets/audit_calendar.js/.css then root audit_calendar.php. Verify Last Modified, source sentinel/?v=, actual JSON and asset response, then actual October events/clicked branch/team in all views and real Glaiza acting context. Only refresh OPcache/CDN when correct file hashes still yield stale output; hard refresh after version bump, never delete saved filters or data. Rollback restores the actual-live four-file backup with caller last, or reverse-check/reverse the exact selected diff in untouched staging; no DB rollback. REMAINING ACTION: owner/hosting operator obtains the actual baseline, applies/uploads manually and verifies real rendered October output. No deployment performed or production-updated claim.

'''
nextpath=vault/'NEXT.md'
nexttext=nextpath.read_text(encoding='utf-8')
assert '## V2.703 - Audit Calendar event-label hotfix' not in nexttext
anchor='## V2.702 - Audit Calendar assigned staff display (23 October 2026)'
assert nexttext.count(anchor)==1
for rel in ['NEXT.md','modules/audit-calendar.md','reference/patch-history.md']:
    dest=backup/rel;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(vault/rel,dest)
nextpath.write_text(nexttext.replace(anchor,checkpoint+anchor,1),encoding='utf-8',newline='\n')
module=vault/'modules/audit-calendar.md'
module.write_text(module.read_text(encoding='utf-8')+'\n- V2.703 (23 October 2026): exact assigned employee-ID Directory full names, canonical event titles, compact +N more and Unassigned Auditor; all Calendar/day/mobile paths and existing branch/team drawer. 1485 PHP + 105 real-browser harness checks PASS; real January legacy names verified, requested October real records unavailable locally. Eight tables preserved. Four-runtime-path diff-only hotfix, pre-V2.702 and exact V2.702 variants; Desktop/Codex patch/README/manifest + PATCH_V2_703 folder/ZIP. PRODUCTION/GLAIZA/actual October names UNVERIFIED. Details/application/rollback/remaining owner action: [[NEXT]] V2.703 checkpoint.\n',encoding='utf-8',newline='\n')
history=vault/'reference/patch-history.md'
h=history.read_text(encoding='utf-8')
assert h.count(anchor)==1
h=h.replace(anchor,'## V2.703 - Audit Calendar event-label hotfix (23 October 2026)\nFour related runtime paths, diff-only delivery in Desktop/Codex; exact-ID full names, compact team count, shared labels/details/mobile fix. Three focused groups PASS (1485 PHP + 105 headed-browser harness checks); real October/full surnames/Glaiza/hosting remain unverified. Actual-live baseline dry-run and manual upload required. Single full checkpoint and rollback/application guidance: [[NEXT]] V2.703; adjacent hotfix README/manifest. No SQL, no data write, no production deployment.\n\n'+anchor,1)
history.write_text(h,encoding='utf-8',newline='\n')

manifestpath=out/(name+'_MANIFEST.json')
manifest=json.loads(manifestpath.read_text(encoding='utf-8'))
manifest['guide']={'filename':name+'_README.md','sha256':hashlib.sha256((out/(name+'_README.md')).read_bytes()).hexdigest()}
manifest['delivery_files']=[name+'.patch',name+'_FROM_V2702.patch',name+'_README.md',name+'_MANIFEST.json']
manifestpath.write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf-8',newline='\n')
folder=out/package
archive=out/(package+'.zip')
assert not folder.exists() and not archive.exists()
folder.mkdir()
for f in manifest['delivery_files']:shutil.copy2(out/f,folder/f)
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED)as z:
    for f in manifest['delivery_files']:z.write(folder/f,arcname=f)
with zipfile.ZipFile(archive)as z:
    assert z.testzip() is None
    assert sorted(z.namelist())==sorted(manifest['delivery_files'])
    assert all('\\' not in f and z.read(f)==(out/f).read_bytes() for f in z.namelist())
print(json.dumps({'archive':str(archive),'bytes':archive.stat().st_size,'sha256':hashlib.sha256(archive.read_bytes()).hexdigest(),'contents':manifest['delivery_files'],'vault_updated':['NEXT.md','modules/audit-calendar.md','reference/patch-history.md'],'runtime_paths':len(manifest['target_files']),'production_deployed':False},indent=2))
