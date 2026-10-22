from pathlib import Path
import hashlib
import json
import re
import shutil
import subprocess
import zipfile

ROOT = Path(r'C:\xampp\htdocs\monitoring_system')
WORK = ROOT / '.work/pouch_reference_v2696'
VAULT = Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')
DESKTOP = Path(r'C:\Users\John Joshua\Desktop')
NAME = 'PATCH_V2_696_Stock_Control_Pouch_Reference_Search'
FILES = ['assets/pouch_reference_search.js', 'helpers/pouch_contents.php', 'pouch_delivery.php']
BACKUP = ROOT / '_codex_backups/pouch_reference_v2696_20261022'

def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()

def verify(folder, archive):
    manifest = json.loads((folder / 'PATCH_MANIFEST.json').read_text(encoding='utf-8'))
    expected = set(FILES + ['PATCH_V2_696_README.md', 'PATCH_MANIFEST.json'])
    with zipfile.ZipFile(archive) as z:
        assert z.testzip() is None
        assert set(z.namelist()) == expected and len(z.namelist()) == len(expected)
        assert all('\\' not in n and not n.startswith('/') and '..' not in n.split('/') for n in z.namelist())
        for path in expected:
            assert z.read(path) == (folder / path).read_bytes()
        for row in manifest['files']:
            path = row['path']
            data = z.read(path)
            assert len(data) == row['bytes']
            assert hashlib.sha256(data).hexdigest() == row['sha256']
            assert data == (folder / path).read_bytes()
            if path in FILES:
                assert data == (ROOT / path).read_bytes()
    return sha(archive)

def prepare():
    for path in FILES:
        target = ROOT / path
        command = [r'C:\xampp\php\php.exe', '-l', str(target)] if path.endswith('.php') else ['node', '--check', str(target)]
        result = subprocess.run(command, capture_output=True, text=True)
        assert result.returncode == 0, result.stdout + result.stderr
    page = (ROOT / 'pouch_delivery.php').read_text(encoding='utf-8')
    inline = re.search(r'<script>\s*(function activatePouchTab[\s\S]*?)</script>', page).group(1)
    inline = re.sub(r'<\?php[\s\S]*?\?>', 'false', inline)
    inline_path = WORK / 'inline-syntax.js'
    inline_path.write_text(inline, encoding='utf-8')
    result = subprocess.run(['node', '--check', str(inline_path)], capture_output=True, text=True)
    assert result.returncode == 0, result.stderr
    before = (BACKUP / 'helpers/pouch_contents.php').read_text(encoding='utf-8')
    after = (ROOT / 'helpers/pouch_contents.php').read_text(encoding='utf-8')
    marker = '/* THE authoritative reader. No role is accepted as an argument by design. */'
    assert before.split(marker)[1] == after.split(marker)[1], 'Authoritative reader/actions changed'
    marker_before = '/* PATCH V2.696: read-only reference index.'
    assert before.split(marker)[0] == after.split(marker_before)[0], 'Existing content functions changed'
    assert 'assets/pouch_reference_search.js?v=2.696' in page and '<!-- patch-v2.696 -->' in page
    folder = WORK / NAME
    folder.mkdir(exist_ok=True)
    for path in FILES:
        target = folder / path
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(ROOT / path, target)
    readme = '''# PATCH V2.696 — Stock Control Pouch Reference Live Search

Kailangan muna: V2.683 (huling owner-confirmed live baseline sa NEXT), o mas bagong compatible Pouch Delivery runtime. Kailangan ang umiiral na V2.369-compatible Stock/Barcode links, V2.327/328 authoritative contents/snapshot fields, centralized effective-user Stock Control/manager checks at existing automatic page updater. Narito ang mga ito sa local baseline; HINDI ininspeksiyon ang hosting. Hindi kailangan ang unrelated V2.694/695 Audit patches.

Walang SQL, migration, inventory/status/quantity/notification/history write o bagong business action sa search. Existing page-load initialization/details behavior ay hindi binago. Walang unchanged dependency na napatunayang missing sa live; walang dependency resend.

## Naayos at eksaktong laman
- `assets/pouch_reference_search.js` — BAGONG asset sa `assets/`: ~300 ms literal case-insensitive live search, one character, reference-prefix comparison, clear, coherent counts/empty states, URL/tab/branch retention at existing live-page update support.
- `helpers/pouch_contents.php` — PALITAN sa `helpers/`: bounded 200-pouch read-only batches, dalawang SELECT bawat batch; canonical display reference/request number; stable-ID snapshot precedence, Draft live rows, walang reconciliation sa index. Existing authoritative details reader ay hindi binago.
- `pouch_delivery.php` — PALITAN sa project root: existing search inilabas sa ilalim ng Filters & Status Overview, bago ang tabs; label/icon/clear; authorized complete filtered dataset/index, Stock Control effective identity lamang (kasama Admin acting as Stock Control), manager oversight/genuine Admin/Branch/PMMD excluded.
- `PATCH_V2_696_README.md` — gabay lamang, huwag i-upload bilang runtime file.
- `PATCH_MANIFEST.json` — bytes at SHA-256 ng tatlong runtime files at README, baseline hashes/prerequisites; huwag i-upload bilang runtime file.

Walang ibang file, backups, database dump o credentials sa ZIP. Full changed files lamang, hindi cumulative/full system. Metadata search, other filters, active/archive separation, View Details contents, permissions at existing actions ay pinanatili. Global operational Incoming/Storage badges ay hindi search totals. Pouch History at separate Pouch Tracking ay hindi sakop.

## Backup-first upload — paisa-isa, sa kasalukuyang ORDESK web root
I-extract ang ZIP sa computer. Huwag i-upload ang parent PATCH folder bilang subfolder ng website. Itabi ang live backups sa pribadong recovery folder sa LABAS ng public web root; gamitin ang parehong relative folders. Huwag isama ang local backups sa upload.
1. Sa live `assets/pouch_reference_search.js`: kung mayroon na, i-download at i-backup muna ito. Kung wala, itala na bagong file. I-upload ang ZIP file `assets/pouch_reference_search.js` papunta sa live `assets/pouch_reference_search.js`.
2. I-download/i-backup ang live `helpers/pouch_contents.php`. Pagkatapos, i-overwrite ito gamit ang ZIP `helpers/pouch_contents.php` sa live `helpers/pouch_contents.php`.
3. I-download/i-backup ang live root `pouch_delivery.php`. Pagkatapos, i-overwrite ito gamit ang ZIP `pouch_delivery.php` sa live root `pouch_delivery.php` — HULI ito para handa muna ang helper at JS.
4. I-check ang bawat Last Modified, byte size at SHA-256 laban sa manifest. Kung may customized live version na iba sa expected baseline, itigil ang overwrite at ikumpara muna; huwag magdagdag ng ibang patch files.

Local originals: `_codex_backups/pouch_reference_v2696_20261022/pouch_delivery.php` at `_codex_backups/pouch_reference_v2696_20261022/helpers/pouch_contents.php`. Bagong JS file ito sa local baseline; walang lumang JS na bina-backup.

## Paano i-verify sa live — owner-run lamang, HINDI pa na-test
Sa effective Stock Control Delivery Workspace, View Page Source: hanapin `<!-- patch-v2.696 -->` at `assets/pouch_reference_search.js?v=2.696`. Suriin ang Last Modified ng tatlong files; hard refresh. Sa genuine Admin/Branch/PMMD/manager oversight, hindi inaasahan ang Stock Control sentinel/asset.
1. Type `1`, `12`, `124285`, `REF#124285`, `ref124285` (gamit ang totoong authorized data). Dapat pareho ang exact-reference variants, may ~300 ms automatic results, preserved leading zeros at literal `%`/`_`; one pouch row kahit maraming item matches. View Details: buong contents, kasama Additional Items at historical snapshots.
2. Panatilihin ang selected tab/branch at status/branch/date filters; mabilis na type, clear ×, zero matches, refresh at automatic data update. Accurate ang list/status/tab/branch filtered counts; selected empty branch/tab ay hindi lilipat; focus/caret/IME at advanced Apply ay preserved. Error state: previous results o explicitly unsearched list + retry; retry reloads the existing page with URL scope. Walang per-keystroke request.
3. Direct Stock Control at System Admin acting as Stock Control; pagkatapos other-role screens, active/archive separation, existing actions at desktop/mobile/keyboard appearance. Huwag magsagawa ng destructive action sa totoong data para lang sa verification.

## Verification limits
PASS: static code/diff review, dalawang `php -l`, bagong JS at extracted inline JS `node --check`, unchanged canonical reader comparison, ZIP forward-slash/member/CRC/bytes/SHA-256/local-file equality checks. Walang PHP application execution, DB query, local server, browser, functional test o visual test. Hindi pa verified ang actual runtime dataset/snapshot parity, performance, permissions in real sessions, focus/IME/live refresh, counts/empty/error flows, mobile/desktop o actions. Owner ang mag-u-upload at magte-test; HINDI pa deployed.

## Rollback
Ibalik MUNA ang live root `pouch_delivery.php` mula sa pre-upload LIVE backup; saka ibalik ang `helpers/pouch_contents.php` mula sa LIVE backup. Kung may lumang JS sa live, ibalik ang backup nito; kung bagong file lang, alisin ang `assets/pouch_reference_search.js` pagkatapos maibalik ang lumang page. Hard refresh at i-check ang Last Modified/source. Walang SQL/data rollback. Huwag gamitin ang local backup kapalit ng live backup kung magkaiba ang baseline.
'''
    (folder / 'PATCH_V2_696_README.md').write_text(readme, encoding='utf-8')
    dependencies = ['helpers/access.php', 'helpers/stock_requests.php', 'helpers/barcode_requests.php', 'assets/ordesk-live-notifications.js']
    manifest = {
        'patch': 'V2.696', 'status': 'local-applied-live-pending', 'date': '2026-10-22',
        'last_owner_confirmed_live': 'V2.683 (vault record; hosting not inspected)',
        'sql': False, 'additional_dependencies': [],
        'verification': {'static_review': 'completed', 'php_syntax': 'passed (2)', 'js_syntax': 'passed (asset + extracted inline)', 'application_browser_functional_visual_live': 'NOT RUN by owner instruction'},
        'baseline_unchanged_dependencies': [{'path': p, 'sha256': sha(ROOT / p), 'packaged': False} for p in dependencies],
        'baseline_replaced_files': [{'path': p, 'sha256': sha(BACKUP / p)} for p in FILES if (BACKUP / p).exists()],
        'files': [{'path': p, 'action': 'add' if p.startswith('assets/') else 'replace', 'bytes': (folder / p).stat().st_size, 'sha256': sha(folder / p)} for p in FILES] + [
            {'path': 'PATCH_V2_696_README.md', 'action': 'documentation', 'bytes': (folder / 'PATCH_V2_696_README.md').stat().st_size, 'sha256': sha(folder / 'PATCH_V2_696_README.md')}
        ]
    }
    (folder / 'PATCH_MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
    archive = WORK / (NAME + '.zip')
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as z:
        for path in FILES + ['PATCH_V2_696_README.md', 'PATCH_MANIFEST.json']:
            z.write(folder / path, arcname=path)
    digest = verify(folder, archive)
    stage_notes()
    print(json.dumps({'archive': str(archive), 'sha256': digest, 'members': FILES + ['PATCH_V2_696_README.md', 'PATCH_MANIFEST.json'], 'checks': 'syntax/static/package only; no application/browser tests'}, indent=2))

def stage_notes():
    summary = ('V2.696 (22 October 2026): applied locally with affected-file backups; Stock Control-only visible reference/pouch live search below Filters & Status Overview, ~300 ms/one-character/literal matching, optional REF prefix, Additional Item references, batched read-only canonical snapshot precedence, deduped rows, complete details, counts/empty states and search/tab/branch continuity through existing automatic page updates. Three runtime files only: `pouch_delivery.php`, `helpers/pouch_contents.php`, `assets/pouch_reference_search.js`; no SQL or dependency resend. Desktop ZIP: `C:\\Users\\John Joshua\\Desktop\\' + NAME + '.zip`. Static review, 2 PHP lint, asset/extracted-inline JS syntax and ZIP paths/CRC/bytes/SHA-256/final-local equality verified. Local application/browser/functional/visual/live checks NOT RUN by instruction; owner uploads/tests. LIVE PENDING; last owner-confirmed live remains V2.683. Reference: [[rules/live-search-standard]].')
    paths = ['NEXT.md', 'modules/pouch-delivery.md', 'plans/2026-10-22-stock-control-pouch-reference-search.md', 'reference/patch-history.md', 'rules/live-search-standard.md']
    staged = WORK / 'vault_updates'
    manifest = []
    for path in paths:
        source = VAULT / path
        text = source.read_text(encoding='utf-8')
        if path == 'NEXT.md':
            text = text.replace('## Current planning handoff - 22 October 2026', '## Current implementation handoff - 22 October 2026')
            text = re.sub(r'- Next requested feature:.*?\n', '- Current feature: Stock Control pouch reference live search is implemented locally as V2.696; Desktop ZIP prepared and static/syntax/package checks passed. No application/browser tests or hosting deployment. Plan: [[plans/2026-10-22-stock-control-pouch-reference-search]].\n', text, count=1)
            text = text.replace('no application work has been performed in this planning chat.', 'local implementation is now V2.696; owner live confirmation remains pending.')
            text = text.replace('Latest documented implementation remains V2.695 below (existing record; not reverified in this planning chat).', 'Latest implementation: V2.696 below (local applied, live pending). Earlier V2.695 record is retained.')
        elif path == 'modules/pouch-delivery.md':
            text = text.replace('- (wala pa)', '- ' + summary)
            text = text.replace('## Next feature - 22 October 2026 (planned, not implemented)', '## Reference search - V2.696 local applied, live pending')
            text = text.replace('Documentation only in this planning chat; application, tests and deployment unchanged.', 'Implemented locally as V2.696; only static/syntax/package checks performed; application/browser/live verification remains unrun.')
        elif path.startswith('plans/'):
            text = text.replace('status: planned-not-implemented', 'status: V2.696-local-applied-live-pending')
            text = text.replace('Plan and Codex prompt only in this chat.', 'Planning history (superseded by actual V2.696 implementation below).')
            text = text.replace('No application implementation has been performed in this planning chat.', 'Application implementation is now V2.696; the local-test and deployment restrictions remain in force.')
            text = text.replace('## Proposed behavior', '## Approved behavior (implemented locally as V2.696)')
            text = text.replace('Never mark this planning entry as a delivered patch.', 'Delivery status must follow the actual implementation entry below; live deployment requires owner confirmation.')
        elif path == 'rules/live-search-standard.md':
            text = text.replace('## First planned adoption', '## First adoption')
            text = text.replace('Status: planned, not implemented or deployed.', 'V2.696 is applied locally and packaged; static/syntax/package verification only. Application/browser/live checks are unrun and hosting deployment awaits owner confirmation. This remains the reference for future authorized search patches.')
        if path not in ['rules/live-search-standard.md', 'modules/pouch-delivery.md']:
            text += '\n\n## V2.696 — Stock Control pouch reference live search (22 October 2026)\n\n' + summary + '\n'
        target = staged / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_text(text, encoding='utf-8')
        backup = BACKUP / 'vault' / path
        backup.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(source, backup)
        manifest.append({'path': path, 'before_sha256': sha(source), 'after_sha256': sha(target)})
    (WORK / 'vault_updates.json').write_text(json.dumps(manifest, indent=2), encoding='utf-8')

def deliver():
    folder = WORK / NAME
    archive = WORK / (NAME + '.zip')
    verify(folder, archive)
    notes = json.loads((WORK / 'vault_updates.json').read_text(encoding='utf-8'))
    for row in notes:
        assert sha(VAULT / row['path']) == row['before_sha256'], 'Vault changed since staging: ' + row['path']
    destination = DESKTOP / NAME
    zip_destination = DESKTOP / (NAME + '.zip')
    assert not destination.exists() and not zip_destination.exists(), 'Desktop version already exists'
    shutil.copytree(folder, destination)
    shutil.copy2(archive, zip_destination)
    verify(destination, zip_destination)
    for row in notes:
        shutil.copy2(WORK / 'vault_updates' / row['path'], VAULT / row['path'])
        assert sha(VAULT / row['path']) == row['after_sha256']
    print(json.dumps({'desktop_zip': str(zip_destination), 'sha256': sha(zip_destination), 'vault_notes_updated': [r['path'] for r in notes], 'status': 'local-applied; NOT deployed'}, indent=2))

if __name__ == '__main__':
    import sys
    deliver() if '--deliver' in sys.argv else prepare()
