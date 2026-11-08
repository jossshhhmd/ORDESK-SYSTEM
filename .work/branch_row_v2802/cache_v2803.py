from pathlib import Path
import hashlib, json, shutil, sys, zipfile

root = Path.cwd()
work = root / '.work/branch_row_v2802'
name = 'PATCH_V2_803_Branch_Overview_Cache_Refresh'
upload = 'UPLOAD_ONLY_V2_803_Branch_Overview_Cache_Refresh.zip'
stage = work / name
files = ['audit_calendar.php', 'tasks/calendar-kpi-ui/ui.test.cjs']
note = '''# V2.803 Branch Overview cache refresh
7 Nov 2026, Codex. John reports V2.802 upload produced unchanged rows; screenshot still shows zero inset. Live URL supplied by owner: https://ordesk.ocamposfinejewellery.com/audit_calendar.php?workspace=branches
Public HTTP verification (no browser): canonical CSS ?v=2.802 returns Cloudflare HIT, Age 1054, old SHA256 ebe62b5187c7c0bebae72244f781dfdf9686cb633392946d4a08edfe8b51cc35, Last-Modified 11:43:55 UTC. Unique query ?v=2.802-check-20261107-2012 returns MISS, SHA256 48153af2aaffa0fc30f16b5da04fb378efa eefd5fd1dd9ba12c8f477e4c27493 (remove space), Last-Modified 12:05:54 UTC; matches local V2.802 CSS exactly. Thus fixed CSS is uploaded, existing query still caches old bytes. V2.802 query had already been used in the earlier CSS investigation before the patch existed. HTTP evidence in .work/branch_row_v2802/live802.* and livefresh.*.
Authorized frontend-only correction: audit_calendar.php now requests canonical CSS ?v=2.803 and adds patch-v2.803-branch-overview-cache-refresh. Existing static UI test asset assertion updated. No CSS/backend/data/schema/permissions changes. Requires V2.802 CSS already uploaded (publicly verified); live PHP baseline not authenticated/verified.
Backup: _codex_backups/V2_803_Branch_Overview_Cache_Refresh_20261107/. Desktop full scoped package plus UPLOAD_ONLY_V2_803_Branch_Overview_Cache_Refresh.zip containing only audit_calendar.php. Owner uploads PHP at root; canonical CSS stays as uploaded. PASS php -l, node --check, existing static UI test, git diff --check and backup-relative diff. No browser/phone visual checks, deploy or commit. Graphify registration/semantic extraction/refresh/export pending after execution-policy block. Next: owner uploads PHP, confirms page source ?v=2.803 and sentinel, hard refreshes, accepts alignment visually.
'''.replace('48153af2aaffa0fc30f16b5da04fb378efa eefd5fd1dd9ba12c8f477e4c27493 (remove space)', '48153af2aaffa0fc30f16b5da04fb378efa eefd5fd1dd9ba12c8f477e4c27493'.replace(' ', ''))
if '--publish' in sys.argv:
    desktop = Path.home() / 'Desktop'
    for src in [stage, work / (name + '.zip'), work / upload]:
        dest = desktop / src.name
        assert not dest.exists(), 'Preserve previous deliveries'
        if src.is_dir():
            shutil.copytree(src, dest)
        else:
            shutil.copy2(src, dest)
            assert hashlib.sha256(src.read_bytes()).digest() == hashlib.sha256(dest.read_bytes()).digest()
    vault = desktop / 'ORDESK-Vault'
    (vault / 'plans/audit-calendar-branch-overview-cache-refresh-v2803.md').write_text(note, encoding='utf-8')
    additions = [(vault / 'NEXT.md', '\n## 7 Nov 2026 - V2.803 (Codex): Branch Overview cache refresh - LOCAL / DESKTOP PACKAGED\nOwner uploaded V2.802 but screenshot unchanged. Public HTTP proves ?v=2.802 serves old CSS (Cloudflare HIT); fresh query serves exact fixed V2.802 bytes (MISS). CSS upload confirmed, live visual outcome pending. V2.803 changes root PHP cache query + sentinel only at runtime; static UI assertion updated. Requires uploaded V2.802 CSS. Desktop UPLOAD_ONLY_V2_803_Branch_Overview_Cache_Refresh.zip contains only audit_calendar.php; full scoped package also available. PASS lint/JS syntax/static checks/diff; no browser/deploy/commit. Details [[plans/audit-calendar-branch-overview-cache-refresh-v2803]]. Graphify pending. Next: owner uploads root PHP, verifies ?v=2.803, refreshes and checks alignment.\n'), (vault / '00_INDEX.md', '\n- V2.803 cache refresh: [[plans/audit-calendar-branch-overview-cache-refresh-v2803]] (confirmed stale Cloudflare V2.802 CSS; PHP-only upload).\n')]
    for path, text in additions:
        data = path.read_bytes()
        if b'\r\n' in data:
            text = text.replace('\n', '\r\n')
        path.write_bytes(data + text.encode())
    print(desktop / upload)
else:
    backup = root / '_codex_backups/V2_803_Branch_Overview_Cache_Refresh_20261107'
    backup.mkdir(parents=True, exist_ok=False)
    manifest = {'patch': 'V2.803', 'requires': 'V2.802', 'files': []}
    for rel in files:
        path = root / rel
        data = path.read_bytes()
        dest = backup / rel
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(path, dest)
        old = b'audit_calendar_kpi_ui.css?v=2.802'
        assert data.count(old) == 1
        after = data.replace(old, b'audit_calendar_kpi_ui.css?v=2.803')
        if rel.endswith('.php'):
            marker = b'<!-- patch-v2.802-branch-overview-row-inset -->'
            assert after.count(marker) == 1
            after = after.replace(marker, marker + b'\n<!-- patch-v2.803-branch-overview-cache-refresh -->')
        assert data.count(b'\r\n') == after.count(b'\r\n')
        path.write_bytes(after)
        target = stage / rel
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(after)
        manifest['files'].append({'path': rel, 'before_sha256': hashlib.sha256(data).hexdigest(), 'after_sha256': hashlib.sha256(after).hexdigest()})
    (stage / 'MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n')
    (stage / 'README.txt').write_text('''V2.803 Branch Overview cache refresh
Kailangan muna: V2.802. Walang SQL.
Upload audit_calendar.php sa root lamang. I-backup muna ang live PHP; ihambing ang before_sha256 sa MANIFEST, huminto kapag hindi tugma. Pagkatapos, ihambing ang after_sha256.
tasks/calendar-kpi-ui/ui.test.cjs: development checkout lamang. README at MANIFEST: gabay, hindi upload.
Naka-upload na ang fixed CSS: fresh public query matches local V2.802 SHA256. Ang ?v=2.802 ay stale sa Cloudflare HIT kaya bagong query ?v=2.803 ang gamit.
Paano i-verify sa live: View Page Source -> canonical CSS ?v=2.803 at <!-- patch-v2.803-branch-overview-cache-refresh -->; tingnan ang Last Modified ng root PHP; Ctrl+F5. Kung lumang PHP link pa rin ang source, purge page cache sa CloudPanel/Cloudflare.
Rollback: ibalik ang sariling PHP backup. Walang deployment/commit dito. Browser/phone/live visual result hindi verified.
''', encoding='utf-8')
    for archive, entries in [(work / (name + '.zip'), sorted(p for p in stage.rglob('*') if p.is_file())), (work / upload, [stage / 'audit_calendar.php'])]:
        with zipfile.ZipFile(archive, 'x', zipfile.ZIP_DEFLATED) as z:
            for entry in entries:
                z.write(entry, entry.relative_to(stage).as_posix())
        with zipfile.ZipFile(archive) as z:
            assert z.testzip() is None
            assert all('\\' not in p for p in z.namelist())
            if archive.name == upload:
                assert z.namelist() == ['audit_calendar.php']
    print('Prepared V2.803 PHP-only cache refresh and scoped package.')
