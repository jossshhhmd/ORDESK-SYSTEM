from pathlib import Path
import datetime
import hashlib
import json
import shutil
import subprocess
import sys

root = Path(__file__).resolve().parents[2]
vault = Path.home() / 'Desktop/ORDESK-Vault'
setup = Path.home() / 'Documents/Brain/00-Inbox/Graphify-Setup'
work = root / '.work/system_support_review_20261108'
backup = root / '_codex_backups/Docs_System_Support_Review_20261108'
backup.mkdir(parents=True, exist_ok=True)

note = '''---
tags: [support, calendar, review, spec, pending]
---
# System Support cleanup and shared calendar - 8 November 2026

Author: Codex. Docs/review only; no new application version/package. Current app remains V2.804 local packaged; recovery SQL import owner-reported successful. V2.804 runtime upload/acceptance unknown; last explicit working-live acceptance V2.803.

## Scope and approval
John accepted the shared calendar/progress/request direction, then requested full existing System Support review and inclusion of bugs/redundant flows in the scope. Initial assumptions: John approves his confirmed schedule; users request preferred dates; all authenticated accounts see a safe shared schedule, while private tickets remain restricted. Exact schedule-editor delegation remains open.

Revised capability map awaiting approval: support-workflow -> support-calendar -> support-progress -> support-intake. Existing module ids retained; support-workflow is a new prerequisite. Stable root artifacts: CAPABILITY-MAP-system-support.md and REVIEW-system-support.md. Not an approved technical plan or permission to patch. After map approval, create SPEC-support-workflow.md, then spec/plan/tasks approval gates per module. No spec/technical task list written yet.

## Findings from current source
F01: CLOSED/REJECTED replies hidden in UI but accepted by backend.
F02: parent saves before attachments; failed upload/retry can leave partial/duplicate work.
F03: stale tabs can overwrite status/assignment; state writes do not compare current revision.
F04: historical support alerts keep actionable flags after closure; event keys depend on current ticket status and can reset read identity.
F05: ordinary replies do not touch parent updated_at, so active work can stay buried.
F06: duplicated resolution confirmation versus rating Yes/No has inconsistent closure/reopen results.
F07: error redirects discard typed input; browser back-button submit reset is only a risk, not reproduced.
F08: All/My Requests and Feedback have hard caps without next pages.
F09: accepted short feedback such as Bug cannot convert because ticket description requires five characters.
F10: latest-20 dashboard queue includes closed work, hiding older active requests.
Redundancy proposals: one work-request entry, optional separate product feedback, one resolution path, one operator panel, one full initial description, and calendar linked to existing tickets. Preserve history, ratings, private notes, ADMIN/MIS authority and effective-session behavior; no automatic historical data/status remap.

## Sources, verification, limits
Reviewed system_support.php, helpers/system_support.php, system_support_file.php; relevant blocks/callers in sidebar.php, helpers/access.php, helpers/upload.php and helpers/live_notifications.php. Existing module note modules/system-support.md reused. Full source cases and proposed smallest fixes in root REVIEW-system-support.md.
Three isolated PHP scenario groups PASS/reproduced defects: terminal replies plus missing parent touch; negative rating on CLOSED without reopening; short feedback conversion validation. Used real helper bodies, mocked SQL/history/notifications and mysqli unloaded. No app/live DB connection or writes, browser/device/HTTP test, deployment, commit, schema/access change, or runtime edits. Source review does not prove production frequency/scale.
Legacy GET schema setup, internal-message attachment boundary without current producer, and concurrency/failure injection beyond these helpers are listed limitations; no demonstrated current attachment disclosure or hosting setup outage. Scoped runtime diff --stat empty. Unrelated pre-existing working-tree deletions/private-provider config were not changed.

## Next
Approve revised capability map, then specify support-workflow first. Highest-priority findings F01-F04 precede calendar integration; include F05-F10 and scoped responsive/accessibility cleanup in the spec. Graphify exact selected note extraction/refresh/export results live in .work/system_support_review_20261108/continuity-result.json; never infer freshness from this note. The preceding mapped query timed out and source inspection was used.
'''
checkpoint = '''
## System Support/calendar review - 8 November 2026, Codex
John accepted shared calendar direction and requested existing support cleanup review. Docs only: CAPABILITY-MAP-system-support.md + REVIEW-system-support.md; revised map support-workflow -> support-calendar -> support-progress -> support-intake awaits approval. F01-F10 include terminal POST replies, partial upload/retry, stale writes/notifications, activity order, resolution/rating, lost form input, pagination, feedback conversion and inactive queue. See [[plans/system-support-calendar-spec]]. Three isolated mock-SQL helper groups reproduced defects; no DB/browser/HTTP/runtime changes. No new app version/package; prior V2.804/V2.803 live uncertainties retained. Next approve revised map, then SPEC-support-workflow.md and normal spec/plan/tasks gates. Graphify freshness from .work/system_support_review_20261108/continuity-result.json only.
'''
index = '\n- System Support cleanup and shared calendar (8 Nov 2026, revised scope pending): [[plans/system-support-calendar-spec]]; root CAPABILITY-MAP-system-support.md + REVIEW-system-support.md. No runtime patch.\n'

def save(path, content, append=False):
    if path.exists():
        target = backup / path.name
        if not target.exists():
            shutil.copy2(path, target)
        before = path.read_bytes()
    else:
        before = b''
    newline = '\r\n' if b'\r\n' in before or not before else '\n'
    payload = content.replace('\n', newline).encode('utf-8')
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_bytes(before + payload if append else payload)

note_path = vault / 'plans/system-support-calendar-spec.md'
assert not note_path.exists(), 'Review existing task note before replacing it'
save(note_path, note)
save(vault / 'NEXT.md', checkpoint, True)
save(vault / '00_INDEX.md', index, True)
print('Saved task note/checkpoint/index; runtime unchanged.', flush=True)

result = {'docs_saved': True, 'semantic': 'pending', 'refresh': 'not_run', 'export': 'not_run'}
try:
    manifest_path = setup / 'manifest.json'
    manifest = json.loads(manifest_path.read_text(encoding='utf-8-sig'))
    project = next(p for p in manifest['projects'] if p['id'] == 'ordesk')
    host_path = Path(project['graphRoot']) / 'semantic/host-extraction.json'
    host = json.loads(host_path.read_text(encoding='utf-8-sig'))
    vaults = {v['id']: Path(v['root']) for v in manifest['vaults']}
    prior_sources = {vaults[s['vault']] / rel for s in project['noteScopes'] for rel in s['paths']}
    allowed_changed = {str(vault / rel) for rel in ['NEXT.md', '00_INDEX.md']}
    unexpected = [str(p) for p in prior_sources
                  if hashlib.sha256(p.read_bytes()).hexdigest() != host['source_hashes'].get(str(p))
                  and str(p) not in allowed_changed]
    assert not unexpected, 'Other semantic sources changed; scoped extraction left pending'
    # Appended checkpoint/index retain prior facts only if their pre-append bytes match the extraction.
    for name in ['NEXT.md', '00_INDEX.md']:
        assert hashlib.sha256((backup / name).read_bytes()).hexdigest() == host['source_hashes'].get(str(vault / name)), 'Prior checkpoint/index extraction stale'
    for p, name in [(manifest_path, 'graphify-manifest.json'), (host_path, 'graphify-host-extraction.json')]:
        if not (backup / name).exists():
            shutil.copy2(p, backup / name)
    scope = next(s for s in project['noteScopes'] if s['vault'] == 'ordesk')
    scope['paths'].append('plans/system-support-calendar-spec.md')
    sources = prior_sources | {note_path}
    for path in [vault / 'NEXT.md', vault / '00_INDEX.md', note_path]:
        lines = path.read_text(encoding='utf-8-sig').splitlines()
        if path == note_path:
            facts = [
                ('scope', 'John requested System Support cleanup before shared calendar; revised four-module map awaits approval', '## Scope and approval'),
                ('defects', 'F01-F10: lifecycle/save-retry/concurrency/notification/activity/resolution/form/pagination/conversion/queue defects', '## Findings from current source'),
                ('checks', 'Three isolated real-helper mock-SQL groups reproduced bugs; no live DB, browser, runtime patch or deployment', '## Sources, verification, limits'),
                ('next', 'Next gate is revised map approval, then SPEC-support-workflow.md; personal schedule-editor policy remains open', '## Next'),
            ]
        else:
            facts = [('checkpoint', 'System Support review docs only; revised map pending; V2.804/V2.803 live uncertainties retained',
                      '## System Support/calendar review' if path.name == 'NEXT.md' else '- System Support cleanup and shared calendar')]
        for suffix, label, heading in facts:
            start = next(i+1 for i, line in enumerate(lines) if line.startswith(heading))
            host['nodes'].append({'id': 'support_review_20261108_' + path.stem.replace('-', '_') + '_' + suffix,
                                  'label': label, 'file_type': 'document', 'source_file': str(path),
                                  'source_location': f'L{start}-L{len(lines)}'})
        host['coverage'][str(path)] = len(lines)
    host['source_hashes'] = {str(p): hashlib.sha256(p.read_bytes()).hexdigest() for p in sources}
    host['session_extraction'] = {'author': 'Codex', 'date': datetime.datetime.now(datetime.timezone.utc).isoformat(),
        'method': 'Current-session semantic extraction of entire new task note and appended checkpoint/index; unchanged source facts reused only after SHA256 match.',
        'extracted_sources': [str(note_path), str(vault / 'NEXT.md'), str(vault / '00_INDEX.md')]}
    manifest_path.write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    host_path.write_text(json.dumps(host, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    result['semantic'] = 'current_session_extracted'
    for action in ['refresh', 'export']:
        with (work / ('graphify-' + action + '.log')).open('w', encoding='utf-8') as output:
            try:
                run = subprocess.run([sys.executable, str(setup / 'graphify_project.py'), action, 'ordesk', '--budget', '1000'],
                                     stdout=output, stderr=output, timeout=40)
                result[action] = 'pass' if run.returncode == 0 else 'failed'
            except subprocess.TimeoutExpired:
                result[action] = 'timeout_pending'
        print('Graphify ' + action + ': ' + result[action], flush=True)
        if result[action] != 'pass':
            break
except Exception as error:
    result['blocker'] = str(error)
    print('Graphify pending: ' + str(error), flush=True)
(work / 'continuity-result.json').write_text(json.dumps(result, indent=2) + '\n', encoding='utf-8')
print(json.dumps(result), flush=True)
