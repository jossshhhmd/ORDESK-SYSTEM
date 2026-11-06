from pathlib import Path
import hashlib, json, shutil, zipfile

R = Path(r'C:\xampp\htdocs\monitoring_system')
W = R / '.work/branch_visits_v2792'
V = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
S = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
stage = W / 'PATCH_V2_792_Records_Branch_Visits'
D = Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_792_Records_Branch_Visits')
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
receipt = json.loads((W / 'stage_receipt.json').read_text())
assert sha(stage.with_suffix('.zip')) == receipt['zip_sha256']
assert not D.exists() and not D.with_suffix('.zip').exists(), 'Desktop destination already exists; stop for review'
manifest = json.loads((stage / 'PATCH_MANIFEST.json').read_text())
for f in manifest['runtime_files']:
    assert sha(R / f['path']) == f['after_sha256'] == sha(stage / f['path'])
# The original helper is preserved verbatim outside the single inserted feature block.
helper = (R / 'helpers/audit_calendar.php').read_bytes()
start = helper.index(b'/* V2.792: personal recorded inventory visits')
end = helper.index(b"if (!function_exists('acal_kpis'))", start)
assert helper[:start] + helper[end:] == (R / '_codex_backups/V2_792_Branch_Visits_20261106/helpers/audit_calendar.php').read_bytes()
shutil.copytree(stage, D)
shutil.copy2(stage.with_suffix('.zip'), D.with_suffix('.zip'))
assert sha(D.with_suffix('.zip')) == receipt['zip_sha256']
with zipfile.ZipFile(D.with_suffix('.zip')) as z:
    assert z.testzip() is None and set(z.namelist()) == set(receipt['entries'])
    for f in receipt['entries']: assert z.read(f) == (D / f).read_bytes() == (stage / f).read_bytes()

status = ('V2.792 (6 Nov 2026, Codex): IMPLEMENTED LOCAL / DESKTOP PACKAGED, NOT DEPLOYED. '
          'John approved spec, plan, checklist and GO PATCH for readable Records personal recorded visits using Frontend UI Engineering plus existing Tailwind/daisyUI/Alpine. '
          'Visible month/quarter count, latest start date and native visit-date/source-id disclosure; one start date/continuous range once, effective physical auditor only. '
          'Prepared bounded source independent of card filters/import labels; ambiguous history/missing identity/read failure yields Unavailable. '
          'Three runtime files; no SQL/data/permission/payment changes. '
          '43 personal assertions, 169 cadence/detail assertions, 3 rendered panel groups, 21 focus cases, CSS/bulk/syntax/diff/newline/dependency and ZIP checks PASS. '
          'Initial lazy normalizer dependency fixed and failed checks rerun PASS. '
          'Browser/phone/keyboard/screen-reader/axe/HTTP/real DB/query performance/hosting/restore unverified. '
          'Desktop/Codex/PATCH_V2_792_Records_Branch_Visits folder/ZIP; exact local V2.791 before baseline verified, hosting hashes unknown. '
          'Next: owner hash comparison/backup/manual upload/visual and live-data acceptance.')

def save(p, content):
    if p.exists():
        root = V if p.is_relative_to(V) else R
        dst = W / 'completion-before' / ('vault' if root == V else 'repo') / p.relative_to(root)
        assert not dst.exists(), 'Do not overwrite completion backup'
        dst.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(p, dst)
    p.parent.mkdir(parents=True, exist_ok=True)
    newline = '\r\n' if p.exists() and b'\r\n' in p.read_bytes() else '\n'
    p.write_bytes(content.replace('\r\n', '\n').replace('\n', newline).encode('utf-8'))

spec = R / 'SPEC-calendar-branch-visit-counts.md'
t = spec.read_text(encoding='utf-8-sig')
t = t.replace('Phase: Technical plan APPROVED by John, 6 November 2026. Task checklist is for review; implementation awaits its approval.', 'Phase: Spec, plan and checklist approved; GO PATCH authorized. Implemented locally as V2.792 on 6 November 2026; hosting acceptance unverified.')
t = t.replace('## Assumptions for review', '## Approved assumptions').replace('canonical draft;', 'canonical spec;')
t = t[:t.index('## Current evidence and next step')] + '## Current evidence and next step\n' + status + '\n'
save(spec, t)
plan = R / 'tasks/calendar-branch-visits/plan.md'
t = plan.read_text(encoding='utf-8-sig').replace('Status: APPROVED by John, 6 November 2026. Task checklist: tasks/calendar-branch-visits/todo.md, for separate review before implementation.', 'Status: APPROVED and IMPLEMENTED LOCAL as V2.792, 6 November 2026. Checklist approved and completed; hosting unverified.')
t = t.replace('Next gate: John reviews tasks/calendar-branch-visits/todo.md. After checklist approval, patch using the requested Frontend UI Engineering skill plus Tailwind/daisyUI/Alpine.', 'Completed locally as V2.792 after checklist approval and GO PATCH. Next: owner baseline comparison, backups/manual upload and visual/live-data acceptance. No deployment by Codex.')
save(plan, t + '\n## Completion evidence\n' + status + '\n')
todo = R / 'tasks/calendar-branch-visits/todo.md'
t = todo.read_text(encoding='utf-8-sig').replace('This task checklist: FOR REVIEW.', 'Task checklist: APPROVED; completed locally as V2.792.').replace('Implementation has not started.', 'Implementation and local/Desktop package completed; hosting unverified.').replace('- [ ]', '- [x]')
t = t.replace('Approve this checklist to authorize the scoped implementation above.', 'John approved this checklist and authorized the scoped implementation with GO PATCH.')
save(todo, t + '\n## Actual completion evidence\n' + status + '\n\nHosting ZIP entries: audit_calendar.php, helpers/audit_calendar.php, assets/audit_calendar_kpi_ui.css, README.md, PATCH_MANIFEST.json. Receipt: .work/branch_visits_v2792/stage_receipt.json; exact task diff: .work/branch_visits_v2792/task.diff.\n')

changed = []
for target, source in [(V / 'plans/audit-calendar-branch-visit-counts-spec.md', spec), (V / 'plans/audit-calendar-branch-visit-counts-plan.md', plan), (V / 'plans/audit-calendar-branch-visit-counts-tasks.md', todo)]:
    save(target, source.read_text(encoding='utf-8-sig'))
    changed.append(target)
note = V / 'plans/V2.792-records-branch-visits.md'
save(note, '# V2.792 — Records personal recorded visits\n\n' + status + '\n\n## Source changes\n- audit_calendar.php: Records-only effective af_identity read, visible-group personal source, counts/latest/disclosure, Alpine bulk selector, sentinel and CSS ?v=2.792.\n- helpers/audit_calendar.php: acal_visit_window, acal_recorded_visit_source, acal_recorded_visits. Physical assignment EXISTS, prepared values and conservative legacy ambiguity; no writes or existing KPI changes.\n- assets/audit_calendar_kpi_ui.css from tools/calendar-kpi-ui/input.css: scoped count hierarchy, wrapping and native disclosure focus.\n- Local tests: tasks/calendar-branch-visits/visits.test.php; updated tasks/calendar-kpi-ui/ui.test.php/ui.test.cjs. Existing cadence/detail/focus regression outputs recorded in this session.\n\n## Constraints and scope sweep\nCurrent non-coordinator Audit access is My Schedule only; permission changes left alone. Counts reflect elapsed inventory schedules, not confirmed attendance. Last recorded visit is within the primary card period. Daily activities and field events stay separate. No additional unrelated small defect found; only new helper callers/shared bulk selector/fixtures required adjustment. Existing global CSS/application JS, Alpine, licence, lockfile and identity/permission helpers remain hash-identical. Original PHP page LF, helper CRLF retained.\n\n## Checks and limits\n43 personal assertions in 3 groups, prepared reader executed with a query stub (not real SQL/DB), 169 cadence/detail assertions, 3 panel render groups, 21 focus cases, compiled framework/bulk checks, PHP/JS syntax, targeted diff/newlines/unchanged hashes and ZIP CRC/path/hash PASS. Initial missing normalizer was a lazy include; explicit catalog require added and failing checks rerun PASS. Baseline package found in Desktop root after previously recorded Codex path was absent; exact V2.791 manifest before hashes match. No browser/phone/real role/HTTP/DB/query-performance/hosting or restore acceptance.\n\n## Package and owner apply\n' + str(D.with_suffix('.zip')) + '\n\nZIP SHA256: ' + receipt['zip_sha256'] + '\n\n' + (stage / 'README.md').read_text(encoding='utf-8') + '\n\n## Continuation\nOwner compares hosting before/dependency hashes, backups and manually uploads only the 3 runtime files. Stop on mismatch. No live deployment is claimed. Graph receipt .work/branch_visits_v2792/graph_receipt.json records refresh/export result after selected-note extraction.\n')
changed.append(note)
rule = V / 'rules/audit-calendar-recorded-visits.md'
save(rule, '# Records recorded-visit counts — scoped approved rule, 6 November 2026\n\nApproved spec/plan/checklist: [[plans/audit-calendar-branch-visit-counts-spec]], [[plans/audit-calendar-branch-visit-counts-plan]], [[plans/audit-calendar-branch-visit-counts-tasks]]. Implemented locally: [[plans/V2.792-records-branch-visits]].\n\nPersonal recorded inventory visits are distinct normalized branch/start dates for the verified effective physical auditor; same-day duplicate records and one continuous date range count once after the end date passes. Actual start date sets the month/quarter. Card filters select visible branches; personal totals cover their full labelled period. Reporting-only assignments do not count. Unknown account/history/source is Unavailable, never remapped or guessed zero. This is not attendance confirmation.\n\nRecords scope only; current access/permissions, team KPI/report definitions and separate daily activities/field evidence unchanged. Use the established Tailwind/daisyUI/Alpine panel and Frontend UI Engineering guidance. No global framework rollout authorized.\n')
changed.append(rule)
for name in ['NEXT.md', '00_INDEX.md']:
    p = V / name
    t = p.read_text(encoding='utf-8-sig')
    marker = '## Latest actual state (updated 3 Nov 2026, Claude)' if name == 'NEXT.md' else '# ORDESK Vault - INDEX (basahin ito LANG muna)'
    assert marker in t, 'Checkpoint insertion marker changed'
    heading = '## Latest actual state (updated 6 Nov 2026, Codex)' if name == 'NEXT.md' else marker
    t = t.replace(marker, heading + '\n\n- **' + status + '** [[plans/V2.792-records-branch-visits]] [[rules/audit-calendar-recorded-visits]]', 1)
    save(p, t)
    changed.append(p)
p = V / 'modules/audit-calendar.md'
save(p, p.read_text(encoding='utf-8-sig') + '\n## V2.792 — Records recorded visits, 6 November 2026 (Codex)\n' + status + ' [[plans/V2.792-records-branch-visits]] [[rules/audit-calendar-recorded-visits]]\n')
changed.append(p)

mp = S / 'manifest.json'
m = json.loads(mp.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
shutil.copy2(mp, W / 'manifest-before-completion.json')
for p in changed:
    rel = p.relative_to(V).as_posix()
    if rel not in scope['paths']: scope['paths'].append(rel)
mp.write_text(json.dumps(m, indent=2) + '\n', encoding='utf-8')
hp = Path(project['graphRoot']) / 'semantic/host-extraction.json'
h = json.loads(hp.read_text(encoding='utf-8-sig'))
shutil.copy2(hp, W / 'host-extraction-before-completion.json')
for p in changed:
    name = str(p)
    ids = {n['id'] for n in h['nodes'] if n.get('source_file') == name}
    h['nodes'] = [n for n in h['nodes'] if n['id'] not in ids]
    h['edges'] = [e for e in h['edges'] if e.get('source_file') != name and e['source'] not in ids and e['target'] not in ids]
    lines = p.read_text(encoding='utf-8-sig').splitlines()
    base = 'v2792_' + hashlib.sha256(name.encode()).hexdigest()[:12]
    doc = base + '_doc'
    h['nodes'].append(dict(id=doc, label=p.stem, file_type='document', source_file=name, source_location=f'L1-L{len(lines)}', contributor='Codex'))
    starts = sorted(set([0] + [i for i,l in enumerate(lines) if l.startswith('## ') or l.startswith('- **')]))
    for i,a in enumerate(starts):
        b = starts[i+1] if i+1 < len(starts) else len(lines)
        nid, loc = base + '_' + str(i), f'L{a+1}-L{b}'
        # Current-session reviewed source sections, with exact provenance and full coverage.
        h['nodes'].append(dict(id=nid, label=' '.join(l.strip() for l in lines[a:b] if l.strip()), file_type='concept', source_file=name, source_location=loc, contributor='Codex'))
        h['edges'].append(dict(source=doc, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=name, source_location=loc))
    h['source_hashes'][name] = sha(p)
    h['coverage'][name] = len(lines)
h['session_extraction'] = dict(assistant='Codex', task='V2.792 Records recorded visits', changed_sources=[str(p) for p in changed], unreviewed_drift=[f for f,v in h['source_hashes'].items() if not Path(f).exists() or sha(Path(f)) != v])
hp.write_text(json.dumps(h, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
out = {'desktop_zip': str(D.with_suffix('.zip')), 'zip_sha256': receipt['zip_sha256'], 'changed_notes': [str(p) for p in changed], 'semantic_unreviewed_drift': h['session_extraction']['unreviewed_drift'], 'runtime_files': receipt['entries'], 'commands': {}}
(W / 'graph_receipt.json').write_text(json.dumps(out, indent=2) + '\n', encoding='utf-8')
print('PASS Desktop copy/hash/ZIP verification, scoped helper diff, completed checklist, vault/checkpoint/rule note and selected-note extraction. Refresh/export next.')
