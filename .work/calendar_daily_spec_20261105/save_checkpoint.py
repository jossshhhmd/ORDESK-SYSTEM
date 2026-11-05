"""Save the requested spec/checkpoint and refresh only the approved mapped graph."""
import hashlib
import json
from pathlib import Path
import shutil
import subprocess
import sys

root = Path(__file__).resolve().parents[2]
work = Path(__file__).resolve().parent
vault = Path('C:/Users/John Joshua/Desktop/ORDESK-Vault')
setup = Path('C:/Users/John Joshua/Documents/Brain/00-Inbox/Graphify-Setup')
manifest_path = setup / 'manifest.json'
spec = root / 'SPEC-calendar-daily-activities.md'
target = vault / 'plans/audit-calendar-daily-activities-spec.md'
next_file = vault / 'NEXT.md'
index = vault / '00_INDEX.md'
manifest = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
backup = work / 'documentation_backup'
backup.mkdir(exist_ok=True)
for p in [target, next_file, index, manifest_path, host_path]:
    if p.exists() and not (backup / p.name).exists():
        shutil.copy2(p, backup / p.name)

if target.exists() and target.read_bytes() != spec.read_bytes():
    raise RuntimeError('Existing different spec: do not overwrite')
target.write_bytes(spec.read_bytes())

def insert_after(path, anchor, text, unique):
    raw = path.read_bytes()
    if unique.encode() in raw:
        return
    newline = '\r\n' if b'\r\n' in raw else '\n'
    needle = (anchor + newline).encode()
    if raw.count(needle) != 1:
        raise RuntimeError('Ambiguous checkpoint anchor: ' + str(path))
    new = raw.replace(needle, needle + text.replace('\n', newline).encode() + newline.encode(), 1)
    path.write_bytes(new)

insert_after(next_file, '## Latest actual state (updated 3 Nov 2026, Claude)',
    '- **5 Nov 2026 (Codex), daily Calendar activities - SPEC ONLY, awaiting approval:** John reports imported Excel daily schedules missing from the live November grid. Exact Downloads workbook dry-run: parser reads BRANCH INVENTORY SCHEDULE only (729 rows; all 56 November rows undated), ignores DAILY SCHEDULE; that sheet contains dated November staff activities. John confirmed ALL nonblank activity, including branch/reporting, H.O, leave, RD and holiday, separate from inventory counts. Spec: [[plans/audit-calendar-daily-activities-spec]]; repo `SPEC-calendar-daily-activities.md`; evidence `.work/calendar_daily_spec_20261105/inspection.json`, parser diagnostic PHP lint PASS. No app/data/schema changes, package or new dependencies; V2.776 remains latest actual patch, recorded local/not live. Live batch/DB/hosting not checked; no browser test. Pending: approve/revise spec, then Planning and Task Breakdown (storage/schema, verified identity mapping and safe daily-only recovery/rollback; check existing tasks/plan.md before saving a different plan). TC KPI/chip spec remains unapproved.\n',
    '5 Nov 2026 (Codex), daily Calendar activities')
insert_after(index, '## Changelog ng INDEX',
    '- 2026-11-05 (Codex): [[plans/audit-calendar-daily-activities-spec]] drafted from exact Excel/native-parser diagnosis. DAILY SCHEDULE ignored; November branch inventory rows undated. All daily activity requested; spec approval pending before planning. No application patch/data/schema/release or deployment change; NEXT retains V2.776 as latest recorded patch.\n',
    '2026-11-05 (Codex): [[plans/audit-calendar-daily-activities-spec]]')

raw_manifest = manifest_path.read_bytes()
anchor = b'"plans/audit-calendar-tc-kpis-spec.md"'
for relative in ['plans/audit-calendar-daily-activities-spec.md', 'NEXT.md']:
    scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
    if relative not in scope['paths']:
        if raw_manifest.count(anchor) != 1:
            raise RuntimeError('Ambiguous manifest anchor')
        raw_manifest = raw_manifest.replace(anchor, anchor + b', ' + json.dumps(relative).encode(), 1)
        scope['paths'].append(relative)
manifest_path.write_bytes(raw_manifest)
manifest = json.loads(raw_manifest.decode('utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
roots = {v['id']: Path(v['root']) for v in manifest['vaults']}
notes = sorted({roots[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']})
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
hashes = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in notes}
changed = {p for p in notes if host.get('source_hashes', {}).get(str(p)) != hashes[str(p)]}
allowed_changed = {target, next_file, vault / 'rules/dashboard-standard-universal.md', vault / 'plans/audit-calendar-tc-kpis-spec.md'}
if changed - allowed_changed:
    raise RuntimeError('Unreviewed changed notes need extraction: ' + str(changed - allowed_changed))
removed_ids = {n['id'] for n in host['nodes'] if n.get('source_file') in {str(p) for p in changed}}
host['nodes'] = [n for n in host['nodes'] if n['id'] not in removed_ids]
host['edges'] = [e for e in host['edges'] if e['source'] not in removed_ids and e['target'] not in removed_ids]

# Current-session authored semantic extraction: these claims were read and reviewed above.
claims = {
    target: [
        ('coverage', 'All nonblank staff activities, including branch visits, reporting, H.O, leave, RD and holiday', '## Objective'),
        ('cause', 'Native importer ignores DAILY SCHEDULE; all November inventory rows are undated', '## Evidence and diagnosis'),
        ('dates', 'Monthly blocks and day-number columns determine exact activity dates', '## Confirmed requirements'),
        ('identity', 'Verified immutable Directory identity; unresolved spelling and historical names require review', '- Existing personnel links'),
        ('counts', 'Daily activities stay separate from inventory metrics and records', '- Daily activities must not'),
        ('recovery', 'Daily-only preview and recovery must preserve inventories, manual edits and history', '## Import, persistence'),
        ('boundary', 'Spec approval precedes planning; schema and recovery execution remain unapproved', '## Boundaries and risks'),
        ('checks', 'Workbook/native parser diagnosis and diagnostic lint only; no live DB/browser checks', '## Commands and verification'),
    ],
    next_file: [
        ('active', 'Codex daily Calendar activity spec awaiting approval; no application patch or data change', '- **5 Nov 2026'),
        ('latest', 'Latest recorded actual patch V2.776 by Claude, local not live', '- **V2.776'),
        ('live', 'Last explicitly recorded full patch upload V2.751; later pending email delivery also reported', '- **Last patch John'),
        ('pending', 'TC KPIs and chip removal remain an unapproved spec', '- **TC KPIs'),
        ('history', 'Older local patch and verification status retained; latest state is not inferred from list order', '- **V2.773'),
    ],
    vault / 'rules/dashboard-standard-universal.md': [
        ('period', 'Each dashboard panel has its own Monthly Quarterly Yearly period controls', '## Period is PER PANEL'),
        ('design', 'Charges Summary card anatomy, series colors and label design are required', '## Dashboard ='),
        ('export', 'Overview is the Download Report entry point; shared report engine preserved', '## 1. Download Report'),
        ('scope', 'Dashboard rules apply within authorized scope without permission or schema changes', '## 3.'),
    ],
    vault / 'plans/audit-calendar-tc-kpis-spec.md': [
        ('pending', 'TC Calendar cleanup and KPI replacement are drafted but not approved or implemented', 'status:'),
        ('kpi', 'Proposed distinct-branch visit remaining submitted and closed KPIs across TC workspaces', '## Request'),
        ('next', 'Wait for John approval before planning and building; dashboard workspace excluded', '## Status'),
    ],
}
for p in sorted(changed):
    lines = p.read_text(encoding='utf-8-sig').splitlines()
    base = 'codex_20261105_' + hashlib.sha256(str(p).encode()).hexdigest()[:14]
    doc = dict(id=base, label=p.stem, file_type='document', source_file=str(p), source_location=f'L1-L{len(lines)}', author='Codex' if p in {target, next_file} else None)
    host['nodes'].append(doc)
    for suffix, label, marker in claims[p]:
        line = next(i + 1 for i, text in enumerate(lines) if text.startswith(marker))
        node_id = base + '_' + suffix
        host['nodes'].append(dict(id=node_id, label=label, file_type='concept', source_file=str(p), source_location=f'L{line}'))
        host['edges'].append(dict(source=base, target=node_id, relation='documents', confidence='EXTRACTED', confidence_score=1, source_file=str(p), source_location=f'L{line}', weight=1))
host['source_hashes'] = hashes
host['coverage'] = {str(p): len(p.read_text(encoding='utf-8-sig').splitlines()) for p in notes}
host['session_extraction'] = {'author': 'Codex', 'date': '2026-11-05', 'changed_sources': [str(p) for p in sorted(changed)], 'unchanged_sources': 'Existing semantic extraction retained only where source SHA256 is unchanged.'}
ids = {n['id'] for n in host['nodes']}
assert all(e['source'] in ids and e['target'] in ids for e in host['edges'])
assert target.read_bytes() == spec.read_bytes()
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
print(json.dumps({'saved_spec': str(target), 'checkpoint': str(next_file), 'semantic_changed_notes': len(changed), 'mapped_notes': len(notes)}))
for action in ['refresh', 'export']:
    result = subprocess.run(['powershell.exe', '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', str(setup / 'Graphify.ps1'), '-Project', 'ordesk', '-Action', action, '-Budget', '1000'], capture_output=True, text=True)
    (work / ('graph_' + action + '.txt')).write_text(result.stdout + result.stderr, encoding='utf-8')
    print(action + ': exit=' + str(result.returncode))
    if result.returncode:
        print((result.stdout + result.stderr)[-1800:])
        sys.exit(result.returncode)
status = json.loads((Path(project['graphRoot']) / 'status.json').read_text(encoding='utf-8-sig'))
print(json.dumps({k: status.get(k) for k in ['refresh', 'export']}))
print(json.dumps({k: status.get(k, {}).get('state') for k in ['code', 'semantic']}))
