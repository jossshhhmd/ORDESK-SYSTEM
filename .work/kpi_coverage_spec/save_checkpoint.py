from pathlib import Path
import hashlib, json, re, shutil

R = Path(r'C:\xampp\htdocs\monitoring_system')
V = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
S = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
W = R / '.work/kpi_coverage_spec'
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
spec = R / 'SPEC-calendar-kpi-coverage-repeat-visits.md'
note = V / 'plans/audit-calendar-kpi-coverage-repeat-visits-spec.md'
mp = S / 'manifest.json'
m = json.loads(mp.read_text(encoding='utf-8-sig'))
project = next(p for p in m['projects'] if p['id'] == 'ordesk')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
hp = Path(project['graphRoot']) / 'semantic/host-extraction.json'
h = json.loads(hp.read_text(encoding='utf-8-sig'))
summary = ('6 Nov 2026, Codex - KPI coverage/repeat visits SPEC DRAFT FOR REVIEW, no runtime patch. '
           'John confirmed ALL active target branches plus respective Stock Control count even without schedule rows; '
           'repeat visits are TEAM visits including different auditors on separate dates. Ocampos monthly, SW quarterly. '
           'Example: 7 targets/all visited/OBIC x2 = 7/7 100%, 8 team visits, 1 repeat; six visited remains 6/7 85.71% despite revisit. '
           'Proposed date deduplication/completed-range eligibility pending spec review; authoritative historical target roster still to establish. '
           'Canonical SPEC-calendar-kpi-coverage-repeat-visits.md; [[plans/audit-calendar-kpi-coverage-repeat-visits-spec]]. '
           'Latest actual app remains V2.793 local/Desktop packaged, hosting unknown. No new package/dependency/SQL/data/permission/payment change. '
           'Checks: exact source/spec review only; no browser/DB/live/test execution. Next: spec approval, then separate plan/tasks gates.')
changes = []
for name, marker in [('NEXT.md', '## Latest actual state (updated 6 Nov 2026, Codex)'),
                     ('00_INDEX.md', '# ORDESK Vault - INDEX (basahin ito LANG muna)')]:
    p = V / name
    raw = p.read_bytes()
    assert summary.encode() not in raw, 'Checkpoint already saved'
    assert h['source_hashes'][str(p)] == sha(p), 'Prior extraction drift: ' + str(p)
    old = raw.decode('utf-8-sig')
    assert old.count(marker) == 1
    newline = '\r\n' if '\r\n' in old else '\n'
    at = old.splitlines().index(marker) + 1
    new = old.replace(marker, marker + newline + newline + '- **' + summary + '**', 1)
    changes.append((p, raw, new, at))
for p in [mp, hp]:
    shutil.copy2(p, W / (p.name + '.before'))
for p, raw, new, at in changes:
    (W / (p.name + '.before')).write_bytes(raw)
    p.write_bytes((b'\xef\xbb\xbf' if raw.startswith(b'\xef\xbb\xbf') else b'') + new.encode())
    key = str(p)
    for item in h['nodes'] + h['edges']:
        if item.get('source_file') != key:
            continue
        match = re.fullmatch(r'L(\d+)-L(\d+)', item.get('source_location', ''))
        if match:
            a, b = map(int, match.groups())
            item['source_location'] = f'L{a + 2 if a > at else a}-L{b + 2 if b > at else b}'
    h['nodes'].append(dict(id='coverage_spec_' + p.stem, label=summary, file_type='concept',
                           source_file=key, source_location=f'L{at+1}-L{at+2}', contributor='Codex'))
    h['source_hashes'][key] = sha(p)
    h['coverage'][key] = len(new.splitlines())
assert not note.exists(), 'Preserve existing note'
note.write_bytes(spec.read_bytes())
rel = note.relative_to(V).as_posix()
if rel not in scope['paths']:
    scope['paths'].append(rel)
lines = spec.read_text(encoding='utf-8').splitlines()
# Authored and reviewed sections are extracted independently with exact line ranges.
starts = [i for i, line in enumerate(lines) if line.startswith('#')]
for n, a in enumerate(starts):
    b = starts[n+1] if n+1 < len(starts) else len(lines)
    h['nodes'].append(dict(id=f'coverage_spec_section_{n}', label='\n'.join(lines[a:b]),
                           file_type='document', source_file=str(note),
                           source_location=f'L{a+1}-L{b}', contributor='Codex'))
h['coverage'][str(note)] = len(lines)
h['source_hashes'][str(note)] = sha(note)
h['session_extraction'] = dict(assistant='Codex', task='KPI coverage and repeat visits spec',
    changed_sources=[str(p) for p, *_ in changes] + [str(note)],
    method='Current-session authored section extraction, exact source hashes and full section coverage; retained unchanged historical extraction with verified prior hashes and shifted line locations.')
mp.write_text(json.dumps(m, indent=2) + '\n', encoding='utf-8')
hp.write_text(json.dumps(h, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
assert note.read_bytes() == spec.read_bytes()
print('PASS vault spec/checkpoint/index saved; selected-note scope, extraction, hashes and coverage saved. Refresh/export still required.')
