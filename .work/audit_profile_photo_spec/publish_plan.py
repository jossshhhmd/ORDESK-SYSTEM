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
BACKUP = ROOT / '_codex_backups' / ('Audit_Profile_Photo_Plan_' + datetime.datetime.now().strftime('%Y%m%d_%H%M%S'))
SPEC = ROOT / 'SPEC-audit-profile-photos.md'
PLAN = ROOT / 'tasks/audit-profile-photos/plan.md'


def sha(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def save(path, content):
    path = Path(path)
    assert path.resolve().is_relative_to(VAULT.resolve()) or path in [SPEC, PLAN]
    original = path.read_bytes() if path.exists() else b''
    if original:
        relative = ('vault' / path.relative_to(VAULT)) if path.is_relative_to(VAULT) else ('repo' / path.relative_to(ROOT))
        target = BACKUP / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, target)
    newline = '\r\n' if b'\r\n' in original else '\n'
    bom = b'\xef\xbb\xbf' if original.startswith(b'\xef\xbb\xbf') else b''
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(bom + content.replace('\r\n', '\n').replace('\n', newline).encode('utf-8'))


manifest_path = SETUP / 'manifest.json'
manifest = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
host = json.loads(host_path.read_text(encoding='utf-8-sig'))
for filename, digest in host['source_hashes'].items():
    assert sha(filename) == digest, 'Unreviewed selected-note drift: ' + filename
assert not PLAN.exists(), 'Do not overwrite an existing plan.'
spec = SPEC.read_text(encoding='utf-8-sig')
edits = {
    "Status: DRAFT FOR JOHN'S APPROVAL - Specify phase only.": 'Status: SPEC APPROVED by John, 6 November 2026. Technical plan is for review.',
    'No application code, SQL execution, technical implementation plan or task checklist is authorized by this draft. Approval proceeds to Plan, then Tasks, then Implement, with separate reviews.': 'John approved this specification on 6 November 2026 and authorized the separate plan folder. Plan is the current phase; task checklist and implementation require subsequent review. No application code, SQL execution or persistent configuration change is authorized by spec approval alone.',
    '## Assumptions and proposed defaults for approval': '## Approved requirements and defaults',
    '## Open review items and checkpoint': '## Approval receipt and checkpoint',
    'Confirmed by John: Audit-only scope; TC-managed and own-account upload intent. Proposed defaults awaiting spec approval: TC-only management of others (Manager self-only), formats/limits, private storage/read scope, employee-owned persistence, replacement-only UI and explicit Save/Cancel.': 'John approved this full spec and its defaults on 6 November 2026: Audit-only, TC management of others (Manager self-only), formats/limits, private authorized storage/reads, employee-owned persistence, replacement-only UI and explicit Save/Cancel. He also approved `tasks/audit-profile-photos/plan.md` as the separate plan destination; unrelated root tasks remain intact.',
    'Next action: John reviews this spec. Upon approval, prepare a separate technical plan; do not begin Plan/Tasks/Implement now.': 'Current phase: technical plan for review at `tasks/audit-profile-photos/plan.md`, shared as [[plans/audit-profile-photos-plan]]. New plan decisions require review before a separate task checklist and implementation. Local CLI GD is not normally enabled; bundled GD loaded successfully for a read-only capability probe. Apache/hosting image processing and writable private storage remain unverified. No runtime/SQL/config changes.',
}
for before, after in edits.items():
    assert spec.count(before) == 1, 'Expected unique spec text: ' + before
    spec = spec.replace(before, after, 1)
save(SPEC, spec)
spec_note = VAULT / 'plans/audit-profile-photos-spec.md'
save(spec_note, spec)
plan = (WORK / 'plan-draft.md').read_text(encoding='utf-8')
save(PLAN, plan)
plan_note = VAULT / 'plans/audit-profile-photos-plan.md'
save(plan_note, plan)
rule = VAULT / 'rules/audit-profile-photos.md'
rule_text = rule.read_text(encoding='utf-8-sig')
rule_text = rule_text.replace('Canonical draft:', 'Approved specification:')
rule_text = rule_text.replace('Only the Audit-only scope and requested entry points are confirmed. All detailed spec defaults remain proposed:', 'John approved the full spec on 6 November 2026, including:')
rule_text = rule_text.replace('State: Specify draft for approval. Plan -> Tasks -> Implement require later review. No app/schema/data/permission change or new patch/package now.', 'State: spec approved; technical plan [[plans/audit-profile-photos-plan]] for review. John approved the separate path `tasks/audit-profile-photos/plan.md`. Plan -> Tasks -> Implement require separate review. Metadata table, shared endpoint/assets and normalized image details are plan proposals. No app/schema/data/config/permission change or new patch/package now.')
save(rule, rule_text)
next_path = VAULT / 'NEXT.md'
current = next_path.read_text(encoding='utf-8-sig')
lines = current.splitlines()
matching = [i for i, line in enumerate(lines) if 'AUDIT PROFILE PICTURES - SPEC FOR REVIEW' in line]
assert len(matching) == 1
lines[matching[0]] = ('- **6 Nov 2026 (Codex), AUDIT PROFILE PICTURES - SPEC APPROVED; PLAN FOR REVIEW; NO APP PATCH.** '
    '[[plans/audit-profile-photos-spec]] and [[plans/audit-profile-photos-plan]]; canonical `SPEC-audit-profile-photos.md` and `tasks/audit-profile-photos/plan.md`. '
    'John approved full Audit-only spec/defaults and separate folder; root unfinished plans/checklists preserved. TC manages others via View Profile; linked Audit users self-upload via Profile Settings; Manager self-only. '
    'Proposed plan: 8 runtime/SQL paths (audit_directory.php, profile.php, helpers/audit_directory_cards.php; new helpers/audit_profile_photos.php, audit_profile_photo.php, assets/audit_profile_photos.js, assets/audit_profile_photos.css, migrations/audit_profile_photos.sql); employee-keyed metadata, private storage, shared GET/HEAD/POST endpoint, 512px normalized JPEG, locked link/version conflict handling and required log. '
    'Verified read-only local PHP8.2.35/fileinfo/EXIF, GD disabled normally but bundled GD CLI load supports JPEG/PNG/WebP. No Apache/hosting/GD/config/storage/DB/browser/upload verification or app/SQL/permission change; latest recorded app remains V2.787 local/Desktop packaged (Claude), not deployed; hosting unknown. '
    'Next: review plan -> separate scoped task checklist -> later authorized implementation. Scope rule [[rules/audit-profile-photos]]; graph receipt `.work/audit_profile_photo_spec/plan_graph_receipt.json`.')
save(next_path, '\n'.join(lines) + '\n')
index_path = VAULT / '00_INDEX.md'
index = index_path.read_text(encoding='utf-8-sig')
lines = index.splitlines()
matching = [i for i, line in enumerate(lines) if line.startswith('- 2026-11-06 (Codex): [[plans/audit-profile-photos-spec]]')]
assert len(matching) == 1
lines[matching[0]] = ('- 2026-11-06 (Codex): [[plans/audit-profile-photos-spec]] approved; [[plans/audit-profile-photos-plan]] for technical review, at John-approved `tasks/audit-profile-photos/plan.md`. '
    '8 runtime/SQL paths proposed; one employee photo, private storage, TC/own upload and version conflicts. Bundled GD CLI works but normal PHP GD disabled; Apache/hosting unverified. No app/SQL/config patch or task checklist; latest app V2.787 local/package, hosting unknown. [[rules/audit-profile-photos]].')
save(index_path, '\n'.join(lines) + '\n')
BACKUP.mkdir(parents=True, exist_ok=True)
shutil.copy2(manifest_path, BACKUP / 'manifest.json')
shutil.copy2(host_path, BACKUP / 'host-extraction.json')
scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
if 'plans/audit-profile-photos-plan.md' not in scope['paths']:
    scope['paths'].append('plans/audit-profile-photos-plan.md')
manifest_path.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')

facts = {
    'Outcome and approved scope': 'Approved Audit-only TC-managed/own-linked uploads share employee identity; Manager self-only; initials fallback, explicit save and existing 2MiB/4096px format bounds.',
    'Verified source and capability ledger': 'Source review found existing role/link/drawer/private-read patterns; PHP CLI GD disabled normally, bundled temporary GD load supports JPEG/PNG/WebP; Apache/hosting unverified.',
    'Architecture and exact file boundary': 'Plan proposes eight runtime/SQL files: three existing entry/render files plus helper, GET/HEAD/POST endpoint, scoped JS/CSS and migration. Existing dashboard assets stay unchanged.',
    'Persistent metadata and private storage': 'Plan proposes minimal employee-keyed InnoDB metadata and a validated private directory outside app/document root; no existing-table alteration, auto schema execution or account remapping.',
    'Server contracts and concurrency': 'Authenticated reads and CSRF save_self/save_employee share an endpoint; derive self from session, require TC for others, lock identity/link/photo rows and reject stale versions with 409.',
    'Image processing and failure safety': 'Validate provenance/type/size/dimensions, decode/reorient and normalize to 512px JPEG; write immutable bytes before metadata/log transaction; confirm ambiguous outcomes and retain old/unreferenced private files.',
    'Frontend integration and accessibility': 'Shared scoped photo forms use delegated listeners for drawer injection, isolated preview/Cancel, multipart saves, visible-avatar refresh, fallback and accessible bounded controls.',
    'Dependency order and review checkpoints': 'One main session; foundations precede endpoint and TC/self slices, then bounded verification and packaging; separate task checklist awaits plan approval.',
    'Verification: exactly three bounded groups': 'Later isolated identity/access, image/persistence and integration/static groups use exact PHP/Node commands; no browser or application/live DB testing.',
    'Same-pattern sweep, delivery and rollback': 'Sweep in-scope patterns only, back up and preserve line endings, ship only eight runtime/SQL files plus README/manifest; owner verifies exact baseline and manually uploads.',
    'Risks, open installation prerequisites and phase status': 'GD activation in web PHP, private write path and hosting baseline remain open; concurrency and failure safety require fixtures; no runtime/config/schema change occurred during planning.',
    'Objective and confirmed scope': 'Full Audit photo spec approved by John; separate plan folder approved; task checklist and implementation remain later review gates.',
    'Approved requirements and defaults': 'Approved: TC manages other employees, linked Audit users self-upload, Manager self-only, JPG/PNG/WebP <=2MiB/4096px, explicit preview Save/Cancel and private authorization.',
    'Verified current behavior': 'Cards/settings currently use initials; details fetched into a dialog; explicit personnel links and existing general upload/private delivery patterns are authoritative.',
    'User flow and UI requirements': 'One picture serves Directory cards, direct/drawer profile and own settings, with link-help/fallback, preserved list context and independent settings forms.',
    'Ownership, access and persistence contract': 'Employee owns picture; revalidate links/role on save, authenticate reads, normalize uploads, switch reference/log atomically and retain private prior files without automatic deletion.',
    'Tech stack': 'Reuse PHP/MySQLi session application and vanilla assets with no dependency addition; normal web/hosting image-processing support needs verification.',
    'Project structure and source boundaries': 'Spec identifies existing entry/render/security contracts and proposed photo helper/route, preserving unrelated specs and unfinished tasks.',
    'Code style': 'Targeted edits preserve line endings and reuse prepared-query/escaping patterns; identity lookup does not substitute for write authorization.',
    'Commands for later verification': 'Exact PHP/Node syntax and git diff checks are documented for later changed runtime files; no functional checks were run for the spec.',
    'Testing strategy: maximum three focused groups': 'Three later groups cover identity/access, image/failure/concurrency and integration/static; fixtures do not prove rendered/live behavior.',
    'Boundaries': 'Review plan/tasks and schema/storage choices; never auto-match identities, deploy/commit/delete, expose private paths or expand beyond Audit.',
    'Success criteria': 'TC and own Audit uploads converge on one employee-owned picture; invalid/unauthorized requests fail safely with initials fallback and documented prerequisites.',
    'Approval receipt and checkpoint': 'John approved the full spec and separate plan path; technical plan now for review, no task checklist/implementation; latest actual app V2.787 local, hosting unknown.',
}
changed = [spec_note, plan_note, rule, next_path]
names = {str(p) for p in changed}
removed = {n['id'] for n in host['nodes'] if n.get('source_file') in names}
host['nodes'] = [n for n in host['nodes'] if n['id'] not in removed]
host['edges'] = [e for e in host['edges'] if e.get('source_file') not in names and e['source'] not in removed and e['target'] not in removed]
assert not host.get('hyperedges')
for path in changed:
    filename = str(path)
    lines = path.read_text(encoding='utf-8-sig').splitlines()
    prefix = 'codex_photo_plan_20261106_' + hashlib.sha256(filename.encode()).hexdigest()[:10]
    doc = prefix + '_doc'
    host['nodes'].append(dict(id=doc, label=path.stem, file_type='document', source_file=filename, source_location=f'L1-L{len(lines)}', contributor='Codex'))
    if path in [spec_note, plan_note]:
        starts = [(i, facts[line[3:]]) for i, line in enumerate(lines) if line.startswith('## ')]
    elif path == rule:
        starts = [(0, 'Full Audit-only photo spec and defaults approved by John; separate plan path approved, technical plan review pending. No new app patch, SQL/config/permission change or deployment.')]
    else:
        starts = [(0, 'Shared current checkpoint distinguishes approved photo specification and proposed plan from latest actual application V2.787; older patch history is preserved and is not proof of live deployment.')]
        starts += [(i, line.replace('**', '').lstrip('- ')[:1200]) for i, line in enumerate(lines) if line.startswith('- **')]
    for pos, (start, fact) in enumerate(starts):
        end = starts[pos+1][0] if pos+1 < len(starts) else len(lines)
        nid = prefix + '_' + str(start+1)
        location = f'L{start+1}-L{end}'
        host['nodes'].append(dict(id=nid, label=fact, file_type='concept', source_file=filename, source_location=location, contributor='Codex'))
        host['edges'].append(dict(source=doc, target=nid, relation='documents', confidence='EXTRACTED', confidence_score=1, weight=1, source_file=filename, source_location=location))
    host['source_hashes'][filename] = sha(path)
    host['coverage'][filename] = len(lines)
host['session_extraction'] = dict(assistant='Codex', date='2026-11-06', task='Approved Audit profile spec and proposed technical plan', changed_sources=sorted(names), unchanged_source_reuse='Exact SHA256 verified; retained prior unchanged extraction')
host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
assert SPEC.read_bytes() == spec_note.read_bytes()
assert PLAN.read_bytes() == plan_note.read_bytes()
receipt = dict(task='Audit profile photos Plan', runtime_changed=False, spec_approved=True, plan_approved=False, tasks_created=False, saved=[str(SPEC), str(PLAN), *[str(p) for p in changed], str(index_path)], backup=str(BACKUP), commands={})
python = Path(r'C:\Users\John Joshua\AppData\Roaming\uv\tools\graphifyy\Scripts\python.exe')
for action in ['refresh', 'export']:
    result = subprocess.run([str(python), str(SETUP / 'graphify_project.py'), action, 'ordesk', '--budget', '1000'], capture_output=True, text=True, encoding='utf-8', errors='replace', timeout=180)
    (WORK / ('plan_graph_' + action + '.log')).write_text(result.stdout + '\n' + result.stderr, encoding='utf-8')
    receipt['commands'][action] = result.returncode
    print(action, 'exit', result.returncode, flush=True)
(WORK / 'plan_graph_receipt.json').write_text(json.dumps(receipt, indent=2) + '\n', encoding='utf-8')
print('Saved approved spec, proposed plan and shared checkpoint; no runtime/config/DB change.', flush=True)
