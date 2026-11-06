from pathlib import Path
import hashlib, json, re, shutil

R = Path(r'C:\xampp\htdocs\monitoring_system')
V = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
S = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
W = R / '.work/kpi_coverage_spec/plan-before'
W.mkdir(parents=True, exist_ok=True)
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
mp = S / 'manifest.json'
m = json.loads(mp.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
hp = Path(project['graphRoot']) / 'semantic/host-extraction.json'
h = json.loads(hp.read_text(encoding='utf-8-sig'))
summary = ('6 Nov 2026, Codex - KPI COMPUTATION SPEC APPROVED by John; TECHNICAL PLAN plus newly requested UI/UX redesign FOR REVIEW. '
           'John requests PLAN ONLY and will hand implementation to Claude Code; no Claude launch or runtime patch. '
           'Plan: complete authorized target roster including unscheduled branches, shared branch-period coverage, separate team repeat visits, '
           'coverage header + four redesigned cards + xN/date branch disclosures; personal Recorded visits remains separate at 16px/600. '
           'Source risk verified: abc catalog mixes historical/inactive codes and lacks effective-date status; acd includes H.O. departments. '
           'Authoritative active/historical inventory target roster must be established; otherwise coverage Unavailable, no guessed denominator. '
           'Canonical tasks/calendar-kpi-coverage-repeat-visits/plan.md; [[plans/audit-calendar-kpi-coverage-repeat-visits-plan]]. '
           'Proposed uploads two PHP files + compiled KPI CSS; no new dependency/SQL/permission/data/payment change. '
           'Latest actual app remains V2.793 local/Desktop packaged, hosting unknown. '
           'Source/docs review only, no tests/browser/DB/live acceptance. Next: John reviews plan/UI then Claude separate checklist/implementation gates.')
updates = []
for name, marker in [('NEXT.md', '## Latest actual state (updated 6 Nov 2026, Codex)'),
                     ('00_INDEX.md', '# ORDESK Vault - INDEX (basahin ito LANG muna)')]:
    p = V / name
    raw = p.read_bytes()
    assert h['source_hashes'][str(p)] == sha(p), 'Prior graph drift: ' + str(p)
    old = raw.decode('utf-8-sig')
    assert summary not in old and old.count(marker) == 1
    nl = '\r\n' if '\r\n' in old else '\n'
    at = old.splitlines().index(marker) + 1
    new = old.replace(marker, marker + nl + nl + '- **' + summary + '**', 1)
    updates.append((p, raw, new, at))
specnote = V / 'plans/audit-calendar-kpi-coverage-repeat-visits-spec.md'
assert h['source_hashes'][str(specnote)] == sha(specnote), 'Spec note drift'
plannote = V / 'plans/audit-calendar-kpi-coverage-repeat-visits-plan.md'
assert not plannote.exists(), 'Plan note already exists'
for p in [mp, hp, specnote]:
    shutil.copy2(p, W / p.name)
for p, raw, new, at in updates:
    (W / p.name).write_bytes(raw)
    p.write_bytes((b'\xef\xbb\xbf' if raw.startswith(b'\xef\xbb\xbf') else b'') + new.encode())
    key = str(p)
    for item in h['nodes'] + h['edges']:
        if item.get('source_file') == key:
            match = re.fullmatch(r'L(\d+)-L(\d+)', item.get('source_location', ''))
            if match:
                a, b = map(int, match.groups())
                item['source_location'] = f'L{a+2 if a>at else a}-L{b+2 if b>at else b}'
    h['nodes'].append(dict(id='coverage_plan_' + p.stem, label=summary, file_type='concept',
                           source_file=key, source_location=f'L{at+1}-L{at+2}', contributor='Codex'))
    h['source_hashes'][key] = sha(p)
    h['coverage'][key] = len(new.splitlines())
for source, dest, prefix in [(R/'SPEC-calendar-kpi-coverage-repeat-visits.md', specnote, 'coverage_spec_approved'),
                              (R/'tasks/calendar-kpi-coverage-repeat-visits/plan.md', plannote, 'coverage_plan')]:
    dest.write_bytes(source.read_bytes())
    key = str(dest)
    removed = {n['id'] for n in h['nodes'] if n.get('source_file') == key}
    h['nodes'] = [n for n in h['nodes'] if n.get('source_file') != key]
    h['edges'] = [e for e in h['edges'] if e.get('source_file') != key and e.get('source') not in removed and e.get('target') not in removed]
    lines = source.read_text(encoding='utf-8').splitlines()
    starts = [i for i, line in enumerate(lines) if line.startswith('#')]
    for n, a in enumerate(starts):
        b = starts[n+1] if n+1 < len(starts) else len(lines)
        h['nodes'].append(dict(id=f'{prefix}_{n}', label='\n'.join(lines[a:b]), file_type='document',
                               source_file=key, source_location=f'L{a+1}-L{b}', contributor='Codex'))
    h['coverage'][key] = len(lines)
    h['source_hashes'][key] = sha(dest)
    rel = dest.relative_to(V).as_posix()
    if rel not in scope['paths']:
        scope['paths'].append(rel)
    assert source.read_bytes() == dest.read_bytes()
h['session_extraction'] = dict(assistant='Codex', task='Approved KPI computation spec; technical and UI plan for Claude handoff',
    changed_sources=[str(p) for p, *_ in updates] + [str(specnote), str(plannote)],
    method='Current-session reviewed authored section extraction with exact hashes/full coverage; prior checkpoint extraction hash-verified and locations shifted for two inserted lines.')
mp.write_text(json.dumps(m, indent=2) + '\n', encoding='utf-8')
hp.write_text(json.dumps(h, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
print('PASS approved spec, plan/UI handoff, shared checkpoint/index and current-session selected-note extraction saved. No runtime edits.')
