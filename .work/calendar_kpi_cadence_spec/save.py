from pathlib import Path
import hashlib, json, shutil, subprocess, sys

root = Path.cwd()
work = root / '.work/calendar_kpi_cadence_spec'
vault = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
setup = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
manifest = setup / 'manifest.json'
target = vault / 'plans/audit-calendar-kpi-cadence-spec.md'
next_file, index = vault / 'NEXT.md', vault / '00_INDEX.md'
spec = root / 'SPEC-calendar-kpi-cadence.md'
clarify = '--clarify-companies' in sys.argv
reconcile = '--record-reconciliation' in sys.argv
summary = '--spec-review-summary' in sys.argv
plan_mode = '--save-plan' in sys.argv
backup = work / ('docs-before-plan' if plan_mode else 'docs-before-review-summary' if summary else 'docs-before-reconciliation' if reconcile else 'docs-before-company-clarification' if clarify else 'docs-before')
backup.mkdir(exist_ok=True)
sha = lambda p: hashlib.sha256(Path(p).read_bytes()).hexdigest()

def save(path, text):
    if path.exists():
        shutil.copy2(path, backup / path.name)
        raw = path.read_bytes()
        newline = '\r\n' if b'\r\n' in raw else '\n'
    else:
        newline = '\n'
    path.write_bytes(text.replace('\r\n', '\n').replace('\n', newline).encode('utf-8'))

assert ('SPEC APPROVED' if plan_mode else 'SPEC FOR REVIEW') in spec.read_text(encoding='utf-8')
save(target, spec.read_text(encoding='utf-8'))
entry = ('- **6 Nov 2026 (Codex), Calendar KPI cadence SPEC FOR REVIEW; NO APP PATCH.** '
         '[[plans/audit-calendar-kpi-cadence-spec]]; repo `SPEC-calendar-kpi-cadence.md`. '
         'John confirms Ocampos including Stock Control monthly; SW including Stock Control quarterly and branch-period examples. '
         'Current V2.786 acal_kpis collapses all periods by branch. Charges catalog confirms ALMANDITE/ARTCHIC/CRYSSOBERYL/Ocampo subsidiaries and distinct SM-OCAMPOS/SM-SW (both 2LOG INC); company alone cannot resolve cadence. '
         'Proposed for review: all four shared cards by branch-year-month/quarter, represented obligations only, unresolved metadata disclosed, selected-month quarterly handling. '
         'Exact source/caller inspection only; no app changes/tests/browser/DB/package/deploy; screenshot does not establish hosting hash/version. '
         'Latest actual patch stays V2.786 local/Desktop packaged, hosting unknown; V2.785 broader plan incomplete. '
         'No new Excel needed for grouping/spec; latest matching workbook/export needed for numeric reconciliation or changed mappings. '
         'Next: approve/revise spec, then technical plan/tasks in later phases. Graph receipt: `.work/calendar_kpi_cadence_spec/graph_receipt.json`.\n\n')
text = next_file.read_text(encoding='utf-8-sig')
marker = '- **V2.786 (5 Nov 2026, Codex)'
if plan_mode:
    start = text.index('- **6 Nov 2026 (Codex), Calendar KPI cadence SPEC FOR REVIEW;')
    end = text.index('\n\n', start)
    entry = ('- **6 Nov 2026 (Codex), Calendar cadence SPEC APPROVED; TECHNICAL PLAN FOR REVIEW; NO APP PATCH.** '
             'John approved the computation-only spec and requested planning. [[plans/audit-calendar-kpi-cadence-spec]], [[plans/audit-calendar-kpi-cadence-plan]], [[plans/audit-calendar-kpi-cadence-reconciliation]]. '
             'Canonical plan `tasks/calendar-kpi-cadence/plan.md`; spec `SPEC-calendar-kpi-cadence.md`. Root unfinished tasks and V2.786 execution record preserved. '
             'Plan: all companies, Ocampos+respective Stock Control monthly/SW+respective Stock Control quarterly; existing4cards. Two expected runtime files: helpers/audit_calendar.php and audit_calendar.php; pure scoped fixture paths in plan, no CSS/JS/SQL/new endpoint planned. '
             'Proposed for review: KPI-only cadence period scope, resolved company/group/branch/year/period identity, optional helper context, unchanged legacy slot metrics and scope, existing-footnote exclusions, mapping authority and no guessed periods. '
             'ACTUAL system HOSTING: https://ordesk.ocamposfinejewellery.com/audit_calendar.php; screenshot2026/all699slots/cards67/1/2/54, no direct hosting read/hash acceptance. '
             'Exact Excel evidence in note:742source/729parsed/694active;13monthless,35inactive, company/period exceptions and absent initial-submission column. Local723-row diagnostic is separate, NOT hosting baseline. '
             'Next: review technical plan -> separate scoped task checklist -> implementation on later authorization; actual hosting export/event reconciliation required before final accurate totals, not before planning. '
             'This turn docs/source inspection only; no app/test/data/schema/permission/payment/browser/package/deploy/commit change. Latest actual local app remains V2.786 Desktop packaged, hosting version unknown; V2.785 broader edit plan incomplete. '
             'Existing read-only evidence reused; graph receipt `.work/calendar_kpi_cadence_spec/graph_receipt.json`.')
    save(next_file, text[:start] + entry + text[end:])
    save(vault / 'plans/audit-calendar-kpi-cadence-plan.md', (root / 'tasks/calendar-kpi-cadence/plan.md').read_text(encoding='utf-8'))
elif summary:
    marker = '- **6 Nov 2026 (Codex), Calendar KPI cadence SPEC FOR REVIEW;'
    start = text.index(marker)
    end = text.index('\n\n', start)
    old = text[start:end]
    review = ' Current prompt: John asks for the concrete spec so planning can follow; eight-point approval summary added to spec. PROPOSED review sequence: approve spec -> technical plan INCLUDING hosting reconciliation -> tasks/implementation per later authorization; actual hosting export required before final numeric acceptance, not before writing the plan. No spec approval inferred from this question, no technical plan/code started.'
    assert 'eight-point approval summary' not in old
    save(next_file, text[:start] + old + review + text[end:])
elif reconcile:
    start = text.index('- **6 Nov 2026 (Codex), Calendar KPI cadence SPEC FOR REVIEW; NO APP PATCH.**')
    end = text.index('\n\n', start)
    entry = ('- **6 Nov 2026 (Codex), Calendar KPI cadence SPEC FOR REVIEW; READ-ONLY EXCEL DIAGNOSIS, NO APP PATCH.** '
             '[[plans/audit-calendar-kpi-cadence-spec]], [[plans/audit-calendar-kpi-cadence-reconciliation]]; repo `SPEC-calendar-kpi-cadence.md`. '
             'John confirms ALL companies/subsidiaries; Ocampos+respective Stock Control monthly, SW+respective Stock Control quarterly; existing four cards only, computation correction. '
             'ACTUAL SYSTEM IS HOSTING: https://ordesk.ocamposfinejewellery.com/audit_calendar.php (John + screenshot). Screenshot 2026/all: 699 slots, cards 67/1/2/54. Hosting rows/code hashes NOT read. '
             'Exact Downloads #02_CALENDAR  (1) (1).xlsx SHA in note: 742 source rows, 13 company labels; native parser reads729, skips13 monthless; 35 inactive excluded leaves694 active. '
             'Company/period exceptions and absent initial submission column need reconciliation. Separate local723-row read-only diagnostic is NOT actual hosting baseline. '
             'PASS diagnostic PHP lint, workbook hash unchanged, local read-only snapshot,260 independent numeric-date checks and counting conservation; NO app change/import/DB write/schema/browser/hosting query/package/deploy. '
             'Latest app remains V2.786 local/Desktop packaged, hosting version unknown; V2.785 broader edit plan incomplete. '
             'Continue `.work/calendar_kpi_cadence_spec/` diagnostics and spec; next actual hosting inventory export plus submission evidence -> compare -> spec review -> later plan/tasks/implementation. URL alone insufficient; no credentials requested. '
             'Graph receipt `.work/calendar_kpi_cadence_spec/graph_receipt.json`.')
    save(next_file, text[:start] + entry + text[end:])
    save(vault / 'plans/audit-calendar-kpi-cadence-reconciliation.md', (work / 'RECONCILIATION.md').read_text(encoding='utf-8'))
elif clarify:
    old = 'John confirms Ocampos including Stock Control monthly; SW including Stock Control quarterly and branch-period examples.'
    new = old + ' John clarified ALL companies/subsidiaries in both groups, not a four-company shortlist; four refers to KPI cards. Preserve each company/branch identity and use full applicable Charges/master mapping.'
    assert old in text and new not in text
    save(next_file, text.replace(old, new, 1))
else:
    assert marker in text and 'Calendar KPI cadence SPEC FOR REVIEW' not in text
    save(next_file, text.replace(marker, entry + marker, 1))
text = index.read_text(encoding='utf-8-sig')
marker = '- 2026-11-05 (Codex):'
assert marker in text
if plan_mode:
    start = text.index('- 2026-11-06 (Codex):')
    end = text.index('\n\n', start)
    save(index, text[:start] + '- 2026-11-06 (Codex): [[plans/audit-calendar-kpi-cadence-spec]] approved; [[plans/audit-calendar-kpi-cadence-plan]] technical plan for review, scoped `tasks/calendar-kpi-cadence/plan.md`. Existing four cards only; all companies Ocampos monthly/SW quarterly. Expected two PHP runtime files; no SQL/data/layout patch now. Hosting reconciliation included before numeric acceptance; local DB is separate. Latest actual app remains V2.786 local/package, hosting version unknown.' + text[end:])
elif summary:
    start = text.index('- 2026-11-06 (Codex):')
    end = text.index('\n\n', start)
    save(index, text[:end] + ' Eight-point computation-only spec summary now for approval; technical plan may include outstanding hosting reconciliation; no plan/code started.' + text[end:])
elif reconcile:
    start = text.index('- 2026-11-06 (Codex):')
    end = text.index('\n\n', start)
    save(index, text[:start] + '- 2026-11-06 (Codex): [[plans/audit-calendar-kpi-cadence-spec]] + [[plans/audit-calendar-kpi-cadence-reconciliation]]: exact Excel inspected; actual system is HOSTING, local DB is separate. 742 source rows ->729 parsed ->694 active vs699 screenshot slots; incomplete periods/company conflicts pending hosting export. Existing four cards only; all companies, monthly Ocampos/quarterly SW. No app/data patch; latest actual local app remains V2.786.' + text[end:])
elif clarify:
    old = 'monthly Ocampos / quarterly SW including respective Stock Control; Charges grouping inspected'
    assert old in text
    save(index, text.replace(old, 'ALL companies/subsidiaries, monthly Ocampos / quarterly SW including respective Stock Control; four means KPI cards, no company shortlist; Charges grouping inspected', 1))
else:
    save(index, text.replace(marker, '- 2026-11-06 (Codex): [[plans/audit-calendar-kpi-cadence-spec]] spec for review: monthly Ocampos / quarterly SW including respective Stock Control; Charges grouping inspected, no runtime change. Latest app remains V2.786; hosting unverified.\n\n' + marker, 1))
print('Saved spec, NEXT and INDEX; no application changes.', flush=True)

config = json.loads(manifest.read_text(encoding='utf-8-sig'))
project = next(p for p in config['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
rel = 'plans/audit-calendar-kpi-cadence-spec.md'
shutil.copy2(manifest, backup / 'manifest.json')
if rel not in scope['paths']:
    scope['paths'].append(rel)
if reconcile and 'plans/audit-calendar-kpi-cadence-reconciliation.md' not in scope['paths']:
    scope['paths'].append('plans/audit-calendar-kpi-cadence-reconciliation.md')
if plan_mode and 'plans/audit-calendar-kpi-cadence-plan.md' not in scope['paths']:
    scope['paths'].append('plans/audit-calendar-kpi-cadence-plan.md')
manifest.write_text(json.dumps(config, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
shutil.copy2(host_path, backup / 'host-extraction.json')
changed = {str(target), str(next_file)}
if reconcile:
    changed.add(str(vault / 'plans/audit-calendar-kpi-cadence-reconciliation.md'))
if plan_mode:
    changed.add(str(vault / 'plans/audit-calendar-kpi-cadence-plan.md'))
if str(index) in host['source_hashes']:
    changed.add(str(index))
for file, digest in host['source_hashes'].items():
    if file not in changed:
        assert sha(file) == digest, 'Unreviewed selected note drift: ' + file
        assert host['coverage'][file] == len(Path(file).read_text(encoding='utf-8-sig').splitlines())
removed = {n['id'] for n in host['nodes'] if n.get('source_file') in changed}
host['nodes'] = [n for n in host['nodes'] if n['id'] not in removed]
host['edges'] = [e for e in host['edges'] if e.get('source_file') not in changed and e['source'] not in removed and e['target'] not in removed]
assert not host.get('hyperedges')
for filename in sorted(changed):
    path = Path(filename)
    lines = path.read_text(encoding='utf-8-sig').splitlines()
    prefix = 'codex_20261106_cadence_' + hashlib.sha256(filename.encode()).hexdigest()[:12]
    doc = prefix + '_doc'
    def node(nid, label, location, kind='concept'):
        return dict(id=nid, label=label, file_type=kind, source_file=filename, source_location=location, contributor='Codex')
    host['nodes'].append(node(doc, path.stem, 'L1-L' + str(len(lines)), 'document'))
    # Extract the actual per-section requirements and status facts, with source spans.
    starts = [i for i, line in enumerate(lines) if line.startswith('#') or line.startswith('- **') or line.startswith('- 2026-')]
    for pos, start in enumerate(starts):
        end = starts[pos + 1] if pos + 1 < len(starts) else len(lines)
        body = ' '.join(s.strip() for s in lines[start:end] if s.strip())
        if not body:
            continue
        nid = prefix + '_' + str(start + 1)
        host['nodes'].append(node(nid, body.replace('**', '').lstrip('#- ')[:700], f'L{start+1}-L{end}'))
        host['edges'].append(dict(source=doc, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=filename, source_location=f'L{start+1}-L{end}'))
    host['source_hashes'][filename] = sha(path)
    host['coverage'][filename] = len(lines)
host['session_extraction'] = dict(assistant='Codex', date='2026-11-06', changed_sources=sorted(changed), unchanged_source_reuse='Exact SHA256 and coverage verified; existing extraction retained')
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
python = Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
receipt = {'task': 'Calendar KPI cadence technical plan' if plan_mode else 'Calendar KPI cadence specification', 'runtime_changed': False, 'saved': [str(target), str(next_file), str(index)], 'commands': {}}
if plan_mode:
    receipt['saved'].append(str(vault / 'plans/audit-calendar-kpi-cadence-plan.md'))
for action in ['refresh', 'export']:
    try:
        result = subprocess.run([str(python), str(setup / 'graphify_project.py'), action, 'ordesk', '--budget', '1000'], capture_output=True, text=True, encoding='utf-8', errors='replace', timeout=180)
        (work / ('graph_' + action + '.log')).write_text(result.stdout + '\n' + result.stderr, encoding='utf-8')
        receipt['commands'][action] = result.returncode
        print(action, 'exit', result.returncode, flush=True)
    except subprocess.TimeoutExpired:
        receipt['commands'][action] = 'timeout; graph outcome unverified'
        break
    if result.returncode:
        break
(work / 'graph_receipt.json').write_text(json.dumps(receipt, indent=2) + '\n', encoding='utf-8')
print(json.dumps(receipt), flush=True)
