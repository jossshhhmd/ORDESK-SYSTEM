"""Record the completed local patch and refresh approved code/selected-note graphs."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

root=Path(__file__).resolve().parents[2]
work=Path(__file__).resolve().parent
vault=Path('C:/Users/John Joshua/Desktop/ORDESK-Vault')
setup=Path('C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup')
receipt=json.loads((work/'package_receipt.json').read_text())
assert Path(receipt['zip']).is_file() and receipt['runtime_count']==9 and not receipt['deployed']
sha=lambda p:hashlib.sha256(p.read_bytes()).hexdigest()
assert sha(Path(receipt['zip']))==receipt['zip_sha256']
spec=root/'SPEC-calendar-daily-activities.md';plan=root/'tasks/calendar-daily-activities/plan.md';todo=root/'tasks/calendar-daily-activities/todo.md'
shared_spec=vault/'plans/audit-calendar-daily-activities-spec.md';shared_plan=vault/'plans/audit-calendar-daily-activities-plan.md';shared_todo=vault/'plans/audit-calendar-daily-activities-tasks.md'
patch=vault/'plans/V2.777-audit-calendar-daily-activities.md'
next_file=vault/'NEXT.md';index=vault/'00_INDEX.md';manifest_path=setup/'manifest.json'
manifest=json.loads(manifest_path.read_text(encoding='utf-8-sig'));project=next(p for p in manifest['projects'] if p['id']=='ordesk')
host_path=Path(project['graphRoot'])/'semantic/host-extraction.json'
backup=work/'release_documentation_backup';backup.mkdir(exist_ok=True)
for p in [spec,plan,todo,shared_spec,shared_plan,shared_todo,next_file,index,manifest_path,host_path,patch]:
    if p.exists() and not (backup/p.name).exists():shutil.copy2(p,backup/p.name)

def replace(p,old,new):
    raw=p.read_bytes()
    assert raw.count(old.encode())==1,(str(p),old[:80])
    p.write_bytes(raw.replace(old.encode(),new.encode(),1))

replace(spec,'Phase: SPEC and separate plan location approved. Technical plan/tasks drafted for review; application changes and schema/data/recovery execution remain unapproved.',
    'Phase: John approved specification, technical plan and implementation. Implemented locally as V2.777 and packaged; no production schema/data/recovery execution or deployment.')
replace(spec,'Latest actual application patch remains V2.776 (Claude, 4 November, recorded local/not live).',
    'Latest actual application patch: V2.777 (Codex, 5 November 2026), local/packaged, NOT deployed. Prior local baseline V2.776; hosting baseline unverified.')
replace(spec,'- Ask first: review/approve the technical plan, implementation and additive schema/rollback design; confirm identity mappings and deliberate recovery/undo execution. Spec and separate tasks/calendar-daily-activities/ location are already approved.',
    '- Approved: spec, separate plan location, technical design and local implementation/package. Owner still confirms real staff mappings, verified hosting backups and deliberate live SQL/import/undo; none executed by Codex.')
old=next(line for line in spec.read_text().splitlines() if line.startswith('John confirmed activity coverage,'))
replace(spec,old,'John approved all nonblank activity coverage, separate plan location and implementation. V2.777 is implemented locally and packaged on Desktop as PATCH_V2_777_Audit_Calendar_Daily_Activities.zip (9 runtime/SQL files + Filipino README + manifest). Actual checks: native workbook2542/12months, isolated MariaDB replay/conflict/schema/concurrency/security, synthetic Calendar and actual own-scope PHP/fallback, syntax and five-axis review. Browser/hosting/production SQL/import/undo/restore and real Directory mapping acceptance remain unverified. Existing tasks/plan.md retained. See shared plans/V2.777-audit-calendar-daily-activities.md and package receipt for exact evidence/dependencies; no deploy/commit.')
replace(plan,'Author: Codex, 5 November 2026. Status: DRAFT technical plan and tasks, awaiting John\'s review.',
    'Author: Codex, 5 November 2026. Status: approved by John and IMPLEMENTED locally as V2.777; packaged, not live.')
replace(plan,'Approved: SPEC-calendar-daily-activities.md and this separate plan location. Implementation, migration, data recovery and deployment are not approved by that location decision.',
    'John subsequently approved the technical plan and implementation, including additive SQL and scoped daily rollback code. Only isolated fixture SQL/data were exercised. Real hosting schema/import/undo and deployment remain owner-controlled and unexecuted.')
replace(plan,'Latest actual application patch stays V2.776, recorded local/not live. Existing tasks/plan.md and other pending specs are retained.',
    'Latest actual application patch is V2.777 (Codex), local/packaged not live; baseline V2.776 remains a dependency, hosting compatibility unverified. Existing tasks/plan.md and other pending specs are retained.')
replace(plan,'- Review needed now: technical plan/tasks, two additive tables, the separate daily-only import path and tightly scoped daily rollback design. Implementation begins only after that approval. A separate manual live import/undo remains the owner\'s decision.',
    '- Technical plan and implementation were approved and completed. A separate manual live SQL/import/undo remains the owner\'s decision after verified baseline/backups; no production execution by Codex.')
replace(plan,'Source and caller inspection completed; spec and location approval recorded. Plan and task list authored; no runtime implementation, tests, DB queries/migrations, recovery, browser, package, commit or deployment performed in this task. Shared checkpoint and selected-note semantic extraction/Graphify receipt are recorded by the documentation save step.',
    'Implementation completed: five slices, 9 runtime/SQL files, 3 focused RED/GREEN scenario groups, PHP/JS lint, targeted diff and independent five-axis recheck. Import UI was extracted into helpers/audit_calendar_daily_view.php to keep the existing page small; no extra feature. Native workbook2542 activities/12months; fixture-only DB/schema/real concurrent commits under MYSQLI_REPORT_OFF; actual own-scope/fallback and synthetic four-view/refresh checks. Package and exact limits: shared plans/V2.777-audit-calendar-daily-activities.md and .work/calendar_daily_activities/package_receipt.json. Main did not access application DB or execute hosting operations; fixture server stopped, data retained. No browser/commit/deploy. Legacy inventory-only disjoint-period behavior remains a separate follow-up.')
replace(todo,'Author: Codex, 5 November 2026. Technical plan/tasks awaiting approval.',
    'Author: Codex, 5 November 2026. Approved and implemented locally as V2.777; package prepared, live acceptance pending.')
replace(todo,'No implementation task below is complete. Approval to save this separate location is not approval to run schema/data changes.',
    'John approved implementation after plan review. Completed criteria below refer to local source/fixture/synthetic evidence; real hosting schema/data/restore/browser acceptance has not been run.')
raw=todo.read_bytes();todo.write_bytes(raw.replace(b'- [ ]',b'- [x]'))
with todo.open('a',encoding='utf-8') as f:f.write('\n## Owner live acceptance still pending\n- [ ] Verify hosting baseline/dependencies and backup, apply additive SQL manually, upload the patch, confirm real Directory mappings and inspect Calendar/own-staff behavior. Browser/live/import/undo/restore acceptance is not inferred from local checks.\n')
for source,target in [(spec,shared_spec),(plan,shared_plan),(todo,shared_todo)]:target.write_bytes(source.read_bytes())

patch_text=f'''---
tags: [patch, audit-calendar, daily-activities, handoff]
---
# V2.777 - Audit Calendar daily activities
Author: Codex. Date: 5 November 2026. Status: IMPLEMENTED LOCAL, packaged, NOT deployed.
John approved the spec, separate planning location, technical plan and implementation/hosting package. Owner retains live migration/import/undo control. Prior baseline: V2.776 recorded local/not live; hosting baseline unverified. Last explicitly recorded full patch upload remains V2.751 (later email behavior evidence does not establish a full hosting baseline).

## Request and diagnosis
Already imported #02_CALENDAR  (1).xlsx daily staff schedules were missing from the live November Calendar screenshot. Exact file/native inventory parser: 729 branch rows, all56 November undated; DAILY SCHEDULE was ignored. Original SHA256: 2ed6b2111242203d8c5dd6c741b8e5ad2fda0be9a4d145d20b537009a5ab8bcd. John requires ALL nonblank daily text, including branch/reporting, H.O, RD, leave and holiday, separate from inventory counts.

## Implemented behavior
- Separate daily-only native XLSX preview/commit and two additive InnoDB tables; no inventory replacement. Mapping candidates require explicit confirmation; acknowledged unresolved staff remain coordinator-visible only. Original label/text/date/source cell retained; no branch/status inference or account relinking.
- Identical replay skips, text/identity conflicts block the entire transaction. Batch/unique locks protect concurrent inserts. Explicit receipt-only Undo removes only this batch's unchanged inserted daily rows, preserving skipped rows and inventories/history. Missing/partial schema fails closed for daily features while inventory views remain usable.
- Coordinator Month/Week/Agenda/Year, source details, mapped staff filters, daily-only year selection and own immutable-identity staff calendar/fallback/refresh show activities read-only. Daily IDs cannot reach inventory edit/report/field actions. Inventory KPI/export/late/unscheduled metrics remain inventory-only.
- Own-scope reads ignore client staff IDs; returned daily text is escaped in actual PHP fallback and synthetic JS renderer. Disjoint daily month/quarter selection stays empty; fallback shows raw original label and whitespace.
- Simplification: separate import view helper, display-only combined events, shared own-daily composer, bounded classification query and one receipt query. No dependency or unrelated refactor.

## Exact runtime / SQL files
{chr(10).join('- '+p for p in ['audit_calendar.php','assets/audit_calendar.js','assets/audit_calendar.css','assets/audit_field_operations.js','helpers/audit_field_operations.php','helpers/audit_field_view.php','helpers/audit_calendar_daily.php (new)','helpers/audit_calendar_daily_view.php (new)','migrations/audit_calendar_daily_activities.sql (new)'])}
The separate import-view helper is a scoped file-layout refinement of the approved plan, avoiding excessive page growth. No existing shared inventory/personnel/API helper or permission rule was changed.

## Package and dependency
Desktop folder: {receipt['folder']}
Desktop ZIP: {receipt['zip']}
ZIP SHA256: {receipt['zip_sha256']}
ZIP exactly11 entries: 9 runtime/SQL files above, README_FILIPINO.md and MANIFEST.json. Latest-task-only, full changed files, forward-slash paths verified; no workbook, credentials, test/DB fixtures or installer.
Kailangan muna: V2.776-compatible existing runtime/personnel/field setup. MANIFEST includes before-file hashes and unchanged dependency hashes; hosting must be checked before upload. Unverified prior dependencies were not bundled. Existing before-files backup: _codex_backups/V2_777_Daily_Activities_20261105/. Local source/ZIP and delivered copies hashes match. SQL is manual, selected-database and backup-first, additive/rerunnable with table/index verification; not executed against application/live DB.
Cache/sentinel: Calendar JS/CSS and field JS ?v=2.777; <!-- patch-v2.777-daily-activities -->. README gives destination, baseline, backup, SQL, preview/mapping/recovery, live-source/Last Modified/hard-refresh and scoped rollback steps.

## Actual checks and evidence
- RED-first workbook check failed before daily helper; own monthly response initially failed missing activities; frontend month renderer initially failed missing daily text. Then GREEN.
- Scenario1 native parser: 2542 activities/12months, exact Nov5 F101/F103-F106, text whitespace, invalid Nov31/block/formula checks. Evidence .work/calendar_daily_activities/backend_workbook_green.log.
- Scenario2 isolated MariaDB only: codex_daily_v2777 on port33317, datadir .work/calendar_daily_activities/db_fixture verified; MYSQLI_REPORT_OFF; commit/repeat/conflict/unresolved/role/manage/identity/schema readiness/discard/receipt-only unchanged/changed/skipped Undo; inventory sentinel unchanged. Actual two-process race: one inserted2, one blocked, exactly2 persisted; rollback and public undo verified. Evidence backend_recovery_green.log and backend_review.md. No real application DB queried or migrated.
- Scenario3 synthetic Node VM/DOM actual four coordinator renderers/+N/day/details/keyboard/numeric inventory paths/count isolation/own AJAX; actual PHP af_month/af_list scoped fixture query, spoofed employee rejects, unresolved excludes, raw source/text/search/year and escaped fallback. Actual page period-selection block exercised for disjoint/compatible scopes. Evidence calendar.test.cjs, frontend-checks.txt, own_scope.php and own-scope-payload.json. No browser.
- All5 changed production PHP sources lint PASS; both changed JS syntax PASS; targeted git diff --check PASS; original line endings preserved (existing mixed LF/CRLF). Explicit SQL checked in isolated fixture, including malformed VARCHAR(1)/missing AUTO_INCREMENT readiness rejection. ZIP paths/count/CRC/source SHA and delivered copies verified.
- Independent five-axis review found period-intersection, fallback provenance/spacing, partial-schema and production SQL error-copy issues; all corrected/rechecked, no remaining blocker identified. Fix sweep covered all Calendar views, ID/action lookups, caller cache, empty/notice states, filters, staff counts and inventory-only rails. Review performed by Codex main/own worker, no other provider launched.

## Limits and next owner action
NOT verified: real browser/layout/focus/mobile, actual HTTP permission/POST/AJAX round trips, hosting baseline/upload, production SQL/import/undo/restore and full original-workbook commit against real confirmed Directory mappings. No hosting deployment or git commit. Temporary fixture server stopped; isolated files/schema/history retained, no cleanup deletion.
Found but left alone: legacy inventory-only disjoint month/quarter behavior, because changing inventory/report counts would exceed this scoped daily patch. TC KPI/chip cleanup remains separately unapproved. Daily XML/shared strings bounded16MiB, activity limit50000; saved formula values only, no recalculation claim.
Next: John checks hosting baseline/dependencies against MANIFEST, verifies backup, applies selected-database additive SQL and uploads files manually, then previews/confirms real staff identities and deliberately commits daily activities. Owner verifies November/own-staff Calendar and inventory totals. No further local implementation work pending unless acceptance reveals an issue.

## Continuation files
Approved spec: repo SPEC-calendar-daily-activities.md / [[plans/audit-calendar-daily-activities-spec]]. Plan/tasks: tasks/calendar-daily-activities/plan.md and todo.md / [[plans/audit-calendar-daily-activities-plan]] / [[plans/audit-calendar-daily-activities-tasks]]. Package receipt: .work/calendar_daily_activities/package_receipt.json. Older tasks/plan.md retained; do not conflate with this task.
'''
if patch.exists():raise RuntimeError('Existing patch note must not be replaced silently')
patch.write_text(patch_text,encoding='utf-8')
old=next(line for line in next_file.read_text(encoding='utf-8-sig').splitlines() if line.startswith('- **5 Nov 2026 (Codex), daily Calendar activities'))
new='- **V2.777 (5 Nov 2026, Codex): IMPLEMENTED LOCAL / PACKAGED, NOT LIVE.** [[plans/V2.777-audit-calendar-daily-activities]]. John approved daily activities implementation and hosting package. Native DAILY SCHEDULE2542 activities/12months, separate preview/confirmed-or-unresolved mapping/commit/conflict/receipt-only Undo; coordinator and own-staff display preserve inventory metrics/history. Exact9 runtime/SQL files and dependencies in note; Desktop PATCH_V2_777_Audit_Calendar_Daily_Activities folder + ZIP (11entries incl Filipino README/manifest), prerequisite V2.776-compatible runtime; hosting baseline unverified. PASS: native workbook, isolated MariaDB production-style real concurrency/security/schema/replay/undo, synthetic Calendar+actual own-scope PHP/fallback, PHP/JS lint, diff, independent five-axis review and ZIP/hash checks. No browser, app/live DB writes, upload, commit or deploy. Fixture server stopped/data retained. Pending owner: baseline/backups, manual selected-DB additive SQL/upload, real mappings/daily import/live acceptance. Legacy inventory disjoint-period follow-up and TC KPI/chip spec untouched. Plans/tasks updated; existing tasks/plan.md retained.'
replace(next_file,old,new)
raw=index.read_bytes();nl=b'\r\n' if b'\r\n' in raw else b'\n';anchor=b'## Changelog ng INDEX'+nl
entry='- 2026-11-05 (Codex): [[plans/V2.777-audit-calendar-daily-activities]] implemented local and packaged;9 runtime/SQL files + README/manifest. Three bounded checks, lint, independent review and ZIP/hash PASS; manual live SQL/upload/import/acceptance pending, hosting baseline unverified. No deploy/app DB writes.'
assert raw.count(anchor)==1;index.write_bytes(raw.replace(anchor,anchor+entry.encode()+nl,1))
raw=manifest_path.read_bytes();scope=next(s for s in project['noteScopes'] if s['vault']=='ordesk');rel='plans/V2.777-audit-calendar-daily-activities.md'
if rel not in scope['paths']:
    anchor=b'"plans/audit-calendar-daily-activities-spec.md"';assert raw.count(anchor)==1
    raw=raw.replace(anchor,anchor+b', '+json.dumps(rel).encode(),1);manifest_path.write_bytes(raw)
manifest=json.loads(raw.decode('utf-8-sig'));project=next(p for p in manifest['projects'] if p['id']=='ordesk')
roots={v['id']:Path(v['root']) for v in manifest['vaults']};notes=sorted({roots[s['vault']]/r for s in project['noteScopes'] for r in s['paths']})
host=json.loads(host_path.read_text(encoding='utf-8-sig'));hashes={str(p):sha(p) for p in notes};changed={p for p in notes if hashes[str(p)]!=host.get('source_hashes',{}).get(str(p))}
assert changed<={shared_spec,shared_plan,shared_todo,patch,next_file},changed
removed={n['id'] for n in host['nodes'] if n.get('source_file') in {str(p) for p in changed}}
host['nodes']=[n for n in host['nodes'] if n['id'] not in removed];host['edges']=[e for e in host['edges'] if e['source'] not in removed and e['target'] not in removed]
facts={
    shared_spec:[('Phase:','Specification and implementation approved, V2.777 implemented local and packaged, no live schema/data/deploy'),('## Objective','All nonblank daily activities stay separate from inventory metrics'),('## Evidence and diagnosis','Native old import ignored DAILY SCHEDULE; workbook2542 daily cells now supported'),('## Boundaries and risks','Owner controls real mapping, hosting baseline/backups, SQL/import/undo and acceptance')],
    shared_plan:[('Author:','Technical plan approved and implemented as V2.777'),('## Proposed additive storage','Two additive daily-only InnoDB tables implemented, no existing table alterations'),('## Commit, conflicts','Transactional daily commit skips identical and blocks conflicts; scoped receipt-only Undo'),('## Proposed frontend','Coordinator and own immutable-identity activity display isolated from inventory actions and counts'),('## Verification:','Three focused scenario groups passed, with real fixture concurrency and synthetic/own-scope contracts'),('## Planning-task completion','Exact9 runtime files plus separate import view refinement; hosting acceptance pending')],
    shared_todo:[('Author:','Five local implementation tasks completed under approved plan, not deployed'),('## Task 1:','Parser/preview/additive readiness complete'),('## Task 2:','Commit/replay/conflict/rollback guards complete with isolated evidence'),('## Task 3:','Coordinator four-view daily display and inventory isolation complete'),('## Task 4:','Own verified identity, fallback and AJAX display complete'),('## Task 5:','Latest-task-only Desktop folder and ZIP prepared and hash verified'),('## Owner live acceptance','Live baseline, backups, SQL, upload, actual mappings and acceptance remain unchecked')],
    patch:[('Author:','Codex V2.777 implemented5Nov2026 local packaged not deployed'),('## Request and diagnosis','Daily sheet ignored by legacy inventory import; all activities explicitly requested'),('## Implemented behavior','Separate daily tables/import, explicit mappings and safe transactions/Undo; read-only coordinator and own staff cards'),('## Exact runtime','Nine runtime/SQL files; separate view helper avoids growing existing page'),('## Package and dependency','Desktop V2.77711entry package with manifest/Filipino README; prerequisiteV2.776compatible, hosting baseline unverified'),('## Actual checks','RED/GREEN workbook2542/12months, isolated production-style concurrency/security/schema, synthetic UI and actual own-scope PHP; lint/review/ZIP PASS'),('## Limits and next','No browser/hosting/appDB/deploy/commit; owner performs baseline/backup/SQL/upload/mapping/import/live acceptance'),('## Continuation','Shared spec/plan/task notes, exact receipt and legacy plan preserved')],
    next_file:[('- **V2.777','Latest actual patch V2.777 by Codex local packaged notlive; owner hosting acceptance pending'),('- **V2.776','Previous V2.776 by Claude remains local baseline evidence'),('- **Last patch John','Last explicitly recorded full patch upload remains V2.751; full hosting baseline unverified'),('- **TC KPIs','TC KPI/chip-removal spec remains separately unapproved')]
}
for p in sorted(changed):
    lines=p.read_text(encoding='utf-8-sig').splitlines();base='codex_release_20261105_'+hashlib.sha256(str(p).encode()).hexdigest()[:14]
    host['nodes'].append(dict(id=base,label=p.stem,file_type='document',source_file=str(p),source_location=f'L1-L{len(lines)}',contributor='Codex'))
    for i,(marker,label) in enumerate(facts[p]):
        line=next(n+1 for n,s in enumerate(lines) if s.startswith(marker));nid=base+'_'+str(i)
        host['nodes'].append(dict(id=nid,label=label,file_type='concept',source_file=str(p),source_location=f'L{line}'))
        host['edges'].append(dict(source=base,target=nid,relation='documents',confidence='EXTRACTED',confidence_score=1,source_file=str(p),source_location=f'L{line}',weight=1))
host['source_hashes']=hashes;host['coverage']={str(p):len(p.read_text(encoding='utf-8-sig').splitlines()) for p in notes}
host['session_extraction']={'author':'Codex','date':'2026-11-05','changed_sources':sorted(map(str,changed)),'coverage':'Current-session authored/read complete changed notes; prior extraction retained only for unchanged SHA256 sources.'}
ids={n['id'] for n in host['nodes']};assert all(e['source'] in ids and e['target'] in ids for e in host['edges'])
for a,b in [(spec,shared_spec),(plan,shared_plan),(todo,shared_todo)]:assert a.read_bytes()==b.read_bytes()
host_path.write_text(json.dumps(host,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
for action in ['refresh','export']:
    result=subprocess.run(['powershell.exe','-NoProfile','-ExecutionPolicy','Bypass','-File',str(setup/'Graphify.ps1'),'-Project','ordesk','-Action',action,'-Budget','1000'],capture_output=True,text=True)
    (work/('release_graph_'+action+'.txt')).write_text(result.stdout+result.stderr,encoding='utf-8');print(action,result.returncode,flush=True)
    if result.returncode:raise RuntimeError((result.stdout+result.stderr)[-1600:])
status=json.loads((Path(project['graphRoot'])/'status.json').read_text(encoding='utf-8-sig'))
result={'patch':'V2.777','note':str(patch),'package':receipt['zip'],'sha256':receipt['zip_sha256'],'graph':{k:status[k]['state'] for k in ['code','semantic']},'refresh':status['refresh'],'deployed':False}
(work/'release_receipt.json').write_text(json.dumps(result,indent=2)+'\n',encoding='utf-8');print(json.dumps(result))
