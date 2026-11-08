from pathlib import Path
import hashlib, json, shutil, sys, zipfile

root = Path.cwd()
work = root / '.work/branch_row_v2802'
name = 'PATCH_V2_802_Branch_Overview_Row_Inset'
stage = work / name
files = ['audit_calendar.php', 'assets/audit_calendar_kpi_ui.css', 'tools/calendar-kpi-ui/input.css', 'tasks/calendar-kpi-ui/ui.test.cjs']
before = json.loads((work / 'before.json').read_text())
note = '''# V2.802 Branch Overview row inset
7 Nov 2026, Codex. John requested the screenshot-marked Code/row edge alignment fix; direct fix authorized.
Cause: legacy assets/audit_calendar.css:840 `.mk .tc-details summary` (0,2,1) overrode `.bo .bo-sum` (0,2,0), resetting inline padding to zero and desktop block padding to 12px. Both base and desktop selectors now use `.mk .bo .bo-sum` (0,3,0). Header and row 16px insets align again by CSS cascade; actual rendering remains unverified.
Files: tools/calendar-kpi-ui/input.css, compiled assets/audit_calendar_kpi_ui.css, audit_calendar.php (?v=2.802 and patch-v2.802-branch-overview-row-inset), tasks/calendar-kpi-ui/ui.test.cjs. Frontend only. No backend/data/schema/permissions/payments changes. Existing unrelated work preserved. Sweep: same summary pattern scoped across source/asset callers; compact and desktop variants fixed, no other equivalent collision found.
Requires V2.801. Local backup: _codex_backups/V2_802_Branch_Overview_Row_Inset_20261107/. Package: Desktop/PATCH_V2_802_Branch_Overview_Row_Inset folder and ZIP; 4 changed files plus README and MANIFEST. Upload only root PHP and assets CSS; authored CSS/test are development files. Manifest includes before/after SHA256. Stop on baseline mismatch.
PASS: CSS build, PHP lint, JS syntax, existing static UI checks plus two inset assertions, git diff --check; scoped backup diff verified, line endings preserved, compiled CSS differs only by two selector prefixes, Alpine hash unchanged. Git HEAD diff includes pre-existing work; patch measured against backup.
NOT verified: browser/phone/hosting visual result or live baseline/upload. No deploy/commit. Graphify query blocked by PowerShell execution policy; exact noteScope is plans/audit-calendar-branch-overview-row-inset-v2802.md, registration/current-session semantic extraction/refresh/export pending. Next: owner compares baseline hashes, uploads PHP + canonical CSS, verifies sentinel/?v= and hard refreshes; checks desktop Code/header/History insets and phone cards.
'''
checkpoint = '''
## 7 Nov 2026 - V2.802 (Codex): Branch Overview row inset - LOCAL / DESKTOP PACKAGED, NOT DEPLOYED
John requested screenshot-marked Code/row-edge fix. Legacy `.mk .tc-details summary` overrode row padding; base + desktop `.bo-sum` selectors now scoped under `.mk .bo`, restoring intended 16px inset. Requires V2.801. Files: audit_calendar.php (?v=2.802, sentinel patch-v2.802-branch-overview-row-inset), authored + compiled CSS, static UI test. Backup _codex_backups/V2_802_Branch_Overview_Row_Inset_20261107/. Desktop PATCH_V2_802_Branch_Overview_Row_Inset folder + ZIP, forward-slash paths, before/after manifest. PASS build/lint/JS syntax/static UI/diff, Alpine unchanged. NOT verified browser/phone/live; no deploy/commit. Graphify policy-blocked, extraction/refresh/export pending. Details [[plans/audit-calendar-branch-overview-row-inset-v2802]]. Next: owner baseline hash check, upload PHP + canonical CSS, hard refresh and visual acceptance.
'''

if '--publish' in sys.argv:
    desktop = Path.home() / 'Desktop'
    target = desktop / name
    archive = desktop / (name + '.zip')
    assert not target.exists() and not archive.exists(), 'Do not overwrite existing delivery'
    shutil.copytree(stage, target)
    shutil.copy2(work / (name + '.zip'), archive)
    vault = desktop / 'ORDESK-Vault'
    (vault / 'plans/audit-calendar-branch-overview-row-inset-v2802.md').write_text(note, encoding='utf-8')
    for path, addition in [(vault / 'NEXT.md', checkpoint), (vault / '00_INDEX.md', '\n- V2.802 row inset fix: [[plans/audit-calendar-branch-overview-row-inset-v2802]] (Codex, 7 Nov 2026; local package, live visual acceptance pending).\n')]:
        data = path.read_bytes()
        newline = '\r\n' if b'\r\n' in data else '\n'
        path.write_bytes(data + addition.replace('\n', newline).encode('utf-8'))
    assert hashlib.sha256(archive.read_bytes()).digest() == hashlib.sha256((work / (name + '.zip')).read_bytes()).digest()
    print('Published Desktop folder/ZIP and project vault note/checkpoint/index.')
    print(archive)
else:
    stage.mkdir(exist_ok=False)
    manifest = {'patch': 'V2.802', 'requires': 'V2.801', 'files': []}
    for rel in files:
        dest = stage / rel
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(root / rel, dest)
        manifest['files'].append({'path': rel, 'before_sha256': before[rel], 'after_sha256': hashlib.sha256(dest.read_bytes()).hexdigest()})
    (stage / 'MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
    (stage / 'README.txt').write_text('''PATCH V2.802 - Branch Overview row inset
Kailangan muna: V2.801. Walang SQL.
Ayos: Code badge at History ay may tamang pagitan sa row border at aligned sa header; compact at desktop padding ay hindi na natatalo ng legacy summary CSS.

Mga file at paglalagyan:
1. audit_calendar.php -> root ng ORDESK.
2. assets/audit_calendar_kpi_ui.css -> assets/, parehong filename, overwrite; huwag palitan ang pangalan.
3. tools/calendar-kpi-ui/input.css -> kaparehong path sa development checkout lamang.
4. tasks/calendar-kpi-ui/ui.test.cjs -> kaparehong path sa development checkout lamang.
5. README.txt at MANIFEST.json -> gabay, hindi kailangang i-upload.

Bago mag-upload:
- I-backup ang kasalukuyang root PHP at assets CSS. Ihambing ang SHA256 sa before_sha256 ng MANIFEST.json (PowerShell: Get-FileHash -Algorithm SHA256 -LiteralPath <file>).
- Kapag hindi tugma ang baseline, huminto muna; huwag ipatong sa hindi kilalang version.
- I-upload ang #1 at #2 lamang; buong file ang ipalit. Ihambing sa after_sha256 pagkatapos.

Paano i-verify sa live:
- View Page Source sa Branch Overview: assets/audit_calendar_kpi_ui.css?v=2.802 at sentinel <!-- patch-v2.802-branch-overview-row-inset -->.
- Tingnan ang Last Modified ng dalawang uploaded file; hard refresh (Ctrl+F5). Kung stale pa rin, i-purge ang kaukulang CloudPanel/Cloudflare cache.
- Desktop: Code badge may 16px inset at naka-align sa Code heading; History may right inset; header/row columns pareho.
- Phone: walang dikit sa gilid, labeled cards at History disclosure ay gumagana pa rin.

Rollback: ibalik ang sariling backup ng dalawang upload file nang sabay; hard refresh.
PASS lokal: build, php -l, node --check, static UI assertions, scoped diff/line endings, git diff --check; Alpine unchanged.
Hindi nasubukan: browser/phone/live hosting. Walang deployment o commit. Graphify pending dahil sa execution policy.
''', encoding='utf-8')
    archive = work / (name + '.zip')
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as z:
        for src in sorted(stage.rglob('*')):
            if src.is_file():
                z.write(src, src.relative_to(stage).as_posix())
    with zipfile.ZipFile(archive) as z:
        assert z.testzip() is None
        assert len(z.namelist()) == 6
        assert all('\\' not in item and not item.startswith('/') for item in z.namelist())
        for item in manifest['files']:
            assert hashlib.sha256(z.read(item['path'])).hexdigest() == item['after_sha256']
        print('\n'.join(z.namelist()))
    print('Staged and verified ZIP, manifest and continuity text; ready to publish.')
