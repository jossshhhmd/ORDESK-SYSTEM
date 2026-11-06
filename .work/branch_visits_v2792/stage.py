from pathlib import Path
import difflib, hashlib, json, shutil, zipfile

R = Path(r'C:\xampp\htdocs\monitoring_system')
W = R / '.work/branch_visits_v2792'
B = R / '_codex_backups/V2_792_Branch_Visits_20261106'
D = W / 'PATCH_V2_792_Records_Branch_Visits'
runtime = ['audit_calendar.php', 'helpers/audit_calendar.php', 'assets/audit_calendar_kpi_ui.css']
local = ['tools/calendar-kpi-ui/input.css', 'tasks/calendar-kpi-ui/ui.test.php', 'tasks/calendar-kpi-ui/ui.test.cjs']
before = json.loads((W / 'before.json').read_text())
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
assert not D.exists(), 'Existing stage must be reviewed, not overwritten'
for f, expected in before['unchanged'].items():
    assert sha(R / f) == expected, f + ' unexpected dependency change'
diff = []
for f in runtime + local:
    original, current = (B / f).read_bytes(), (R / f).read_bytes()
    assert original != current, f + ' should have a scoped change'
    assert (current.count(b'\r\n') == current.count(b'\n')) if before['files'][f]['crlf'] else b'\r' not in current, f + ' line ending churn'
    diff.extend(difflib.unified_diff(original.decode().replace('\r\n', '\n').splitlines(True), current.decode().replace('\r\n', '\n').splitlines(True), fromfile='before/' + f, tofile='after/' + f))
(W / 'task.diff').write_bytes(''.join(diff).encode())
prior = Path(r'C:\Users\John Joshua\Desktop\Codex\PATCH_V2_791_Calendar_KPI_UI')
if not prior.exists(): prior = Path(r'C:\Users\John Joshua\Desktop\PATCH_V2_791_Calendar_KPI_UI')
pm = json.loads((prior / 'manifest.json').read_text(encoding='utf-8-sig'))
expected = {x['path']: x.get('after_sha256') or x.get('sha256') for x in pm['files'] + pm['unchanged_dependencies']}
for f in runtime:
    assert sha(B / f) == expected[f], f + ' differs from recorded V2.791 local baseline'
manifest = {'version': 'V2.792', 'author': 'Codex', 'status': 'LOCAL / PACKAGED; NOT DEPLOYED',
    'requires': 'V2.791-compatible Calendar; exact before and unchanged dependency hashes. Hosting not verified.',
    'sql': False, 'runtime_files': [],
    'unchanged_dependencies': [{'path': f, 'sha256': digest} for f, digest in before['unchanged'].items() if not f.startswith('tools/')],
    'libraries': {'tailwindcss': '4.3.4', 'daisyui': '5.7.50', 'alpinejs': '3.17.5'},
    'checks': {'personal_visits': '43 assertions / 3 groups PASS; synthetic prepared-read stub, no DB', 'cadence_details': '169 assertions PASS', 'panel_render': '3 groups PASS', 'focus': '21 cases PASS', 'compiled_css_bulk': 'PASS', 'php_js_syntax': 'PASS', 'line_endings_dependencies': 'PASS', 'initial_failure': 'Normalizer was lazy-loaded; explicit existing catalog dependency added; failed checks rerun PASS'},
    'not_verified': ['browser/phone/keyboard/screen-reader/axe', 'HTTP/real DB/hosting hashes/performance', 'manual upload/live acceptance/restore'],
    'backup': str(B)}
D.mkdir()
for f in runtime:
    dest = D / f
    dest.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(R / f, dest)
    manifest['runtime_files'].append({'path': f, 'bytes': dest.stat().st_size, 'before_sha256': sha(B / f), 'after_sha256': sha(dest)})
readme = '''# V2.792 — Recorded branch visits sa Records

Kailangan muna: V2.791-compatible Audit Calendar at eksaktong before_sha256 at unchanged_dependencies sa PATCH_MANIFEST.json. Hindi sapat ang version label. Local baseline verified sa V2.791 package; HINDI verified ang hosting baseline. STOP kapag may hash mismatch at ipa-reconcile muna ang source.

## Eksaktong upload
- audit_calendar.php -> root
- helpers/audit_calendar.php -> helpers/
- assets/audit_calendar_kpi_ui.css -> assets/
- README.md at PATCH_MANIFEST.json -> delivery reference lamang; hindi kailangan i-public upload.
Walang SQL, migration, data write, bagong dependency, permission o payment change. Walang deployment na ginawa ni Codex. Latest-task-only ito; hindi cumulative.

## Naidagdag
Sa Records branch details: personal Recorded visits para sa labelled month/quarter, secondary period count, Last recorded visit at View visit dates na may source inventory ids. Iisang start date = isang visit kahit maraming company/records. Isang continuous multi-day inventory = isang visit pagkatapos lumipas ang end date. Actual start date ang month/quarter, hindi imported period/year label. Independent ang personal counts sa card filters/status/pagination; ang filters ay pumipili pa rin ng visible branch cards. Team KPIs at report statuses hindi binago.
Verified effective user's physical assignments lang, kasama ang System Admin acting as that linked user. Reporting-only/hindi sariling assignments hindi kasama. Nawawalang account link, hindi linked na historical physical assignment o query failure = Unavailable, hindi guessed zero. Walang team-count fallback. Current non-coordinator Audit access remains My Schedule only; walang permission grant sa Records.
Base sa lumipas na inventory schedules ang count, HINDI confirmed actual attendance. Future/ongoing/invalid dates hindi kasama; current-day end date hindi pa elapsed. Historical cards may explicit month/quarter/year. Unlinked history can make only the affected period Unavailable.
Tailwind 4.3.4, daisyUI 5.7.50, Alpine 3.17.5 reused. Existing Alpine Expand/Collapse includes visit dates; native details works without JS. Scoped compiled CSS lang; walang Node/npm/CDN/build na kailangan sa hosting.

## Backup, hash check at manual apply
1. I-download/backup muna ang tatlong hosting files at ihambing sa before_sha256 gamit ang Get-FileHash -Algorithm SHA256 <downloaded-file>. Ihambing din ang unchanged_dependencies. STOP sa mismatch; huwag i-overwrite ang bagong hosting work.
2. Kapag eksaktong tugma: manual upload ang helpers/audit_calendar.php at CSS, saka audit_calendar.php. Walang SQL na irurun. Huwag mag-delete ng files o palitan ang DB.
3. Rollback: restore nang sabay ang sariling backup ng parehong tatlong files. Walang data restore/migration undo. Hindi na-test ang hosting restore.

## Paano i-verify sa live — owner, hanggang 3 grupo
1. Records -> open KPI details: View Page Source para sa patch-v2.792-branch-visits at audit_calendar_kpi_ui.css?v=2.792; tingnan Last Modified at hard refresh. Gamitin ang verified linked effective account; kung wala, dapat Unavailable.
2. Ihambing ang distinct start dates/source ids sa selected branch. Same-day duplicate records at continuous range once lang; check monthly/quarterly/historical labels at future/ongoing exclusion. Team KPI unchanged; source/filter scope note visible.
3. Desktop/phone: primary count, secondary context, latest date, native disclosure, keyboard focus at Expand/Collapse page; compare own physical vs reporting-only and Unavailable vs zero. Owner pa ang visual at live-data acceptance.

## Lokal na ebidensya at limitasyon
PASS PHP lint (runtime/tests), node --check, 43 personal assertions in 3 scenario groups with prepared-read stub, 169 existing cadence/detail assertions, 3 panel-render groups, compiled CSS/isolation/bulk checks at 21 focus cases. Initial missing normalizer dependency in isolated test fixed, failed checks rerun PASS. Scoped diff/newline/dependency hashes at ZIP CRC/path/hash checks PASS.
HINDI ginawa: browser/real phone, keyboard/screen-reader/axe, HTTP, real DB query/performance, hosting hash/upload/deployment, live acceptance o restore. Synthetic SQL stub at static markup ay hindi proof ng real SQL execution o visual acceptance.
Local authored source: tools/calendar-kpi-ui/input.css; tests: tasks/calendar-branch-visits/visits.test.php at updated tasks/calendar-kpi-ui/ui.test.php/ui.test.cjs. Hindi kasama ang build source/tests/node_modules sa hosting ZIP.
'''
(D / 'README.md').write_text(readme, encoding='utf-8')
(D / 'PATCH_MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
z = D.with_suffix('.zip')
assert not z.exists()
with zipfile.ZipFile(z, 'w', zipfile.ZIP_DEFLATED) as archive:
    for p in D.rglob('*'):
        if p.is_file(): archive.write(p, p.relative_to(D).as_posix())
with zipfile.ZipFile(z) as archive:
    assert archive.testzip() is None
    assert set(archive.namelist()) == set(runtime + ['README.md', 'PATCH_MANIFEST.json'])
    assert all('\\' not in p for p in archive.namelist())
    for f in runtime: assert hashlib.sha256(archive.read(f)).hexdigest() == sha(R / f)
(W / 'stage_receipt.json').write_text(json.dumps({'zip': str(z), 'zip_sha256': sha(z), 'entries': runtime + ['README.md', 'PATCH_MANIFEST.json'], 'baseline': 'Exact local V2.791 before hashes PASS; hosting unverified', 'checks': manifest['checks']}, indent=2) + '\n', encoding='utf-8')
print('PASS scoped changes/newlines/dependency hashes, exact local V2.791 baseline and 5-entry ZIP CRC/paths/hashes.')
