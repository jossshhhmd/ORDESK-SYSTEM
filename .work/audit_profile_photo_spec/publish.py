from pathlib import Path
import datetime
import hashlib
import json
import shutil
import subprocess

ROOT = Path(r'C:\xampp\htdocs\monitoring_system')
VAULT = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
SETUP = Path(r'C:\Users\John Joshua\Documents\Brain\00-Inbox\Graphify-Setup')
WORK = ROOT / '.work/audit_profile_photo_spec'
STAMP = datetime.datetime.now().strftime('%Y%m%d_%H%M%S')
BACKUP = ROOT / '_codex_backups' / ('Audit_Profile_Photo_Spec_' + STAMP)


def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def save(path, content):
    path = Path(path)
    assert path.resolve().is_relative_to(VAULT.resolve())
    if path.exists():
        target = BACKUP / 'vault' / path.relative_to(VAULT)
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
        original = path.read_bytes()
        newline = '\r\n' if b'\r\n' in original else '\n'
        bom = b'\xef\xbb\xbf' if original.startswith(b'\xef\xbb\xbf') else b''
    else:
        newline, bom = '\n', b''
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(bom + content.replace('\r\n', '\n').replace('\n', newline).encode('utf-8'))


manifest_path = SETUP / 'manifest.json'
manifest = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
next_path = VAULT / 'NEXT.md'
for filename, digest in host['source_hashes'].items():
    if Path(filename) != next_path:
        assert sha(filename) == digest, 'Unreviewed selected-note drift: ' + filename

spec = (ROOT / 'SPEC-audit-profile-photos.md').read_text(encoding='utf-8')
spec_path = VAULT / 'plans/audit-profile-photos-spec.md'
save(spec_path, spec)
rule_path = VAULT / 'rules/audit-profile-photos.md'
save(rule_path, '''# Audit profile pictures - scope decision, 6 November 2026

Author: Codex. John confirmed Audit users only; requested TC upload in View Profile and self-upload in Account Settings.
Canonical draft: repo SPEC-audit-profile-photos.md; shared copy [[plans/audit-profile-photos-spec]].
Only the Audit-only scope and requested entry points are confirmed. All detailed spec defaults remain proposed: TC manages others, Manager self-only, explicit personnel link, employee-owned picture, formats/limits and private authorized delivery.
No automatic identity matching/remapping; no inference of another-person photo permissions from Directory read access.
Keep existing account-linking and effective-user security boundaries. No standalone Admin photo workflow or non-Audit self-upload in this scope.
State: Specify draft for approval. Plan -> Tasks -> Implement require later review. No app/schema/data/permission change or new patch/package now.
Latest recorded app remains V2.787 local/Desktop packaged, not deployed per NEXT; actual hosting baseline unknown.
''')
checkpoint = ('- **6 Nov 2026 (Codex), AUDIT PROFILE PICTURES - SPEC FOR REVIEW; NO APP PATCH.** '
              '[[plans/audit-profile-photos-spec]], repo `SPEC-audit-profile-photos.md`; scope decision [[rules/audit-profile-photos]]. '
              'John confirmed Audit users only; TC upload via View Profile and own upload via Profile Settings. '
              'Proposed defaults pending approval: TC manages others/Manager self-only, one employee-owned picture through explicit personnel links, JPG/PNG/WebP max2MiB/4096px, preview+Save/Cancel, private storage/authenticated reads and initials fallback. '
              'Existing sources: audit_directory.php, profile.php, helpers/audit_directory_cards.php, assets/audit_directory_insights.js, helpers/audit_personnel.php, helpers/upload.php, helpers/access.php; proposed helper/read route only in spec. '
              'Targeted source/link/role/upload inspection and scoped stale-graph query only; no app/test/SQL/data/permission/browser/package/deploy/commit change. '
              'Latest app remains V2.787 local/Desktop packaged (Claude), not deployed per recorded checkpoint; hosting baseline unknown. '
              'Next: John approves/changes spec -> separate technical plan; no plan/tasks/implementation yet. Graph receipt `.work/audit_profile_photo_spec/graph_receipt.json`.')
current = next_path.read_text(encoding='utf-8-sig')
marker = '## Latest actual state (updated 3 Nov 2026, Claude)'
assert marker in current and 'V2.787' in current
current = current.replace(marker, marker + '\n\n' + checkpoint, 1)
save(next_path, current)
index_path = VAULT / '00_INDEX.md'
index = index_path.read_text(encoding='utf-8-sig')
marker = '# ORDESK Vault - INDEX (basahin ito LANG muna)'
assert marker in index
entry = ('- 2026-11-06 (Codex): [[plans/audit-profile-photos-spec]] draft for approval; [[rules/audit-profile-photos]] records confirmed Audit-only scope. '
         'TC View Profile and own Profile Settings upload; detailed defaults pending, no app patch/plan/tasks/SQL. '
         'Latest actual app per NEXT is V2.787 local/package (Claude), not deployed; hosting unknown.')
save(index_path, index.replace(marker, marker + '\n\n' + entry, 1))
BACKUP.mkdir(parents=True, exist_ok=True)
shutil.copy2(manifest_path, BACKUP / 'manifest.json')
shutil.copy2(host_path, BACKUP / 'host-extraction.json')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
for relative in ['plans/audit-profile-photos-spec.md', 'rules/audit-profile-photos.md']:
    if relative not in scope['paths']:
        scope['paths'].append(relative)
manifest_path.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')

# Host-authored semantic summaries of all sections in the selected changed notes.
section_facts = {
    'Objective and confirmed scope': 'Audit-only picture capability has TC View Profile and self Profile Settings upload; spec approval is pending and implementation is not authorized.',
    'Assumptions and proposed defaults for approval': 'Proposed: effective Audit TC manages employees, linked Audit users manage self, Manager self-only; explicit Save/Cancel and JPG/PNG/WebP up to 2MiB and 4096px.',
    'Verified current behavior': 'Current cards/settings use initials; details are fetched into a dialog; personnel links resolve self identity; Directory admits TC and Manager while upload helper accepts broader attachments.',
    'User flow and UI requirements': 'Use the same picture in cards, direct/drawer profile and own settings; preserve list context and independent settings forms, accessible preview, initials fallback and link-help state.',
    'Ownership, access and persistence contract': 'Employee ID owns the photo; revalidate links and target authorization; private authenticated delivery, validated re-encoding, atomic replacement and actor/effective-user logging preserve the old picture on failure.',
    'Tech stack': 'Reuse PHP/MySQLi sessions and vanilla assets; hosting image codecs and private-storage capability remain unverified and need planning.',
    'Project structure and source boundaries': 'Existing Directory/settings/card/drawer assets are candidate surfaces; shared helper and image-read endpoint names are proposals, not created runtime files.',
    'Code style': 'Preserve line endings and targeted edits; reuse prepared queries/escaping with separate authorization before photo writes.',
    'Commands for later verification': 'The draft specifies exact later PHP/Node syntax and git diff commands; no runtime checks ran for the specification.',
    'Testing strategy: maximum three focused groups': 'Later isolated checks cover identity/access, image/failure/concurrency and integration wiring; browser and live acceptance remain unverified.',
    'Boundaries': 'Review plan/tasks/schema/storage/permission changes first; no auto identity matching, deletion, commit/deploy, non-Audit expansion or unrelated settings redesign.',
    'Success criteria': 'TC and own linked Audit uploads converge on one employee picture; reject unauthorized/invalid requests, preserve prior state on failure and document prerequisites.',
    'Open review items and checkpoint': 'Audit scope confirmed; detailed defaults await John. Latest recorded app V2.787 is local/package; hosting unknown. Next is spec review, then separate plan.',
}
changed = [spec_path, rule_path, next_path]
changed_names = {str(p) for p in changed}
removed = {n['id'] for n in host['nodes'] if n.get('source_file') in changed_names}
host['nodes'] = [n for n in host['nodes'] if n['id'] not in removed]
host['edges'] = [e for e in host['edges'] if e.get('source_file') not in changed_names and e['source'] not in removed and e['target'] not in removed]
assert not host.get('hyperedges')
for path in changed:
    filename = str(path)
    lines = path.read_text(encoding='utf-8-sig').splitlines()
    prefix = 'codex_photo_20261106_' + hashlib.sha256(filename.encode()).hexdigest()[:10]
    doc = prefix + '_doc'
    host['nodes'].append(dict(id=doc, label=path.stem, file_type='document', source_file=filename, source_location=f'L1-L{len(lines)}', contributor='Codex'))
    if path == spec_path:
        spans = [(i, section_facts[line[3:]]) for i, line in enumerate(lines) if line.startswith('## ') and line[3:] in section_facts]
        assert len(spans) == len(section_facts)
    elif path == rule_path:
        spans = [(0, 'John confirmed Audit-only photo upload intent; TC and self entry points are requested. Detailed permissions/storage defaults await spec review; latest application version remains V2.787 local, hosting unknown.')]
    else:
        spans = [(i, line.replace('**', '').lstrip('- ')[:900]) for i, line in enumerate(lines) if line.startswith('- **')]
        spans.insert(0, (0, 'NEXT is the shared current checkpoint; retained older patch evidence is not proof of deployment or latest status. Profile photo work is specification-only.'))
    for position, (start, fact) in enumerate(spans):
        end = spans[position + 1][0] if position + 1 < len(spans) else len(lines)
        nid = prefix + '_' + str(start + 1)
        location = f'L{start+1}-L{end}'
        host['nodes'].append(dict(id=nid, label=fact, file_type='concept', source_file=filename, source_location=location, contributor='Codex'))
        host['edges'].append(dict(source=doc, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=filename, source_location=location))
    host['source_hashes'][filename] = sha(path)
    host['coverage'][filename] = len(lines)
host['session_extraction'] = dict(assistant='Codex', date='2026-11-06', task='Audit profile photo specification', changed_sources=sorted(changed_names), unchanged_source_reuse='SHA256 verified; retain unchanged prior extraction')
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
receipt = dict(task='Audit profile pictures Specify', runtime_changed=False, saved=[str(p) for p in [spec_path, rule_path, next_path, index_path]], backup=str(BACKUP), commands={})
assert spec_path.read_text(encoding='utf-8') == spec
assert 'V2.787 (6 Nov 2026, Claude)' in next_path.read_text(encoding='utf-8-sig')
python = Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh', 'export']:
    result = subprocess.run([str(python), str(SETUP / 'graphify_project.py'), action, 'ordesk', '--budget', '1000'], capture_output=True, text=True, encoding='utf-8', errors='replace', timeout=180)
    (WORK / ('graph_' + action + '.log')).write_text(result.stdout + '\n' + result.stderr, encoding='utf-8')
    receipt['commands'][action] = result.returncode
    print(action, 'exit', result.returncode, flush=True)
(WORK / 'graph_receipt.json').write_text(json.dumps(receipt, indent=2) + '\n', encoding='utf-8')
print('Saved spec, scope rule, checkpoint and index; runtime unchanged.', flush=True)
