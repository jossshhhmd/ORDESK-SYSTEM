from pathlib import Path
import hashlib
import json
import shutil
import zipfile
import subprocess

root = Path(__file__).resolve().parents[2]
work = root / '.work' / 'sentry_v2687'
name = 'PATCH_V2_687_Sentry_Monitoring'
stage = work / name
if stage.exists():
    raise RuntimeError('Staging directory already exists; refusing to overwrite')
sources = [Path(p) for p in ('login.php', 'helpers/bootstrap.php', 'helpers/sentry.php', 'config/sentry.php', 'SENTRY_SETUP.md')]
sources += sorted(p.relative_to(root) for p in (root / 'helpers/sentry-sdk').rglob('*') if p.is_file())
manifest = []
for rel in sources:
    src, dst = root / rel, stage / rel
    dst.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(src, dst)
    raw = dst.read_bytes()
    manifest.append({'path': rel.as_posix(), 'action': 'replace' if rel.as_posix() in ['login.php', 'helpers/bootstrap.php'] else 'add', 'bytes': len(raw), 'sha256': hashlib.sha256(raw).hexdigest()})

readme = '''# PATCH V2.687 - ORDESK Sentry PHP monitoring

Kailangan muna: Wala para sa Sentry; kumpleto ang SDK/dependencies sa package na ito.
Kailangan sa hosting: PHP 8.2+, curl, mbstring, JSON at outbound HTTPS sa Sentry.
Walang SQL. Walang pagbabago sa query, totals, filters, permissions o schema.
Ang Sentry plugin connection ay connected na; ang patch na ito ang application monitoring.

## Ano at saan ilalagay

- `helpers/bootstrap.php` - palitan sa helpers/; shared startup hook (upload HULI).
- `helpers/sentry.php` - bago sa helpers/; initialization, request transaction at scrubbing.
- `config/sentry.php` - bago sa config/; public ingest DSN, hindi account/API token.
- `helpers/sentry-sdk/` - buong folder sa helpers/; composer.json, composer.lock,
  .htaccess at lahat ng vendor runtime files at licenses. Kailangan ang LAHAT nito,
  kahit walang dating Sentry patch; huwag piliing DLL/JS o i-flatten ang folders.
- `login.php` - palitan sa root; HTML sentinel lang ang pagbabago.
- `SENTRY_SETUP.md` - documentation sa root; kumpletong options at test limitations.
- `PATCH_MANIFEST.json` at README - deployment guide; hindi kailangang i-serve sa web.

Ang manifest ang eksaktong listahan ng bawat runtime/document file at SHA256.
Walang dependency mula sa mas lumang ORDESK patch na kailangang idagdag para sa Sentry.
SDK pinned: sentry/sentry 4.34.0, may 9 production dependency packages.
Walang nabagong JS/CSS asset kaya walang naaangkop na ?v= bump.

## Backup at upload

1. I-backup muna ang kasalukuyang live helpers/bootstrap.php at login.php.
   Kung may dati nang config/sentry.php, helpers/sentry.php o sentry-sdk/, i-backup din.
2. I-extract ang ZIP sa computer. Relative sa root na may login.php ang paths.
   I-upload muna ang buong helpers/sentry-sdk/, config/sentry.php at helpers/sentry.php.
3. I-upload ang login.php at docs, tapos helpers/bootstrap.php HULI.
   Walang kailangan na composer install command sa live: preinstalled na ang runtime.
4. Default ingest project ay bliztsync/ordesk at release ordesk@2.687.
   Existing ORDESK_ENV ang environment; public host defaults to production.
   Hosting variables, hindi basta .env file, ang overrides sa SENTRY_SETUP.md.
5. Sa Nginx/CloudPanel, .htaccess ay hindi binabasa. Kung wala pang deny rule para sa
   helper/vendor directories, ipasama sa hosting configuration ang deny sa
   helpers/sentry-sdk/ ayon sa aktuwal na URL prefix. Hindi kailangang baguhin ang PHP handler.

## Paano i-verify sa live

- I-check ang Last Modified at SHA256 ng uploaded files laban sa PATCH_MANIFEST.json.
- Buksan ang login page, hard refresh (Ctrl+F5), View Page Source at hanapin ang
  `<!-- patch-v2.687: ORDESK PHP Sentry monitoring -->`.
- Sa response headers, `X-ORDESK-Sentry: patch-v2.687` ang startup marker.
  Ang sentinel/header ay installation marker lamang, hindi patunay ng event delivery.
- Walang JS/CSS na binago; walang bagong ?v= query na kailangang hanapin.
- Sa Sentry ORDESK project, piliin ang production environment para sa live errors.
  Walang permanenteng test route o debug trigger sa package.
  https://bliztsync.sentry.io/issues/?project=ordesk
- Kung walang monitoring header, tingnan ang server error log para sa missing
  PHP/extensions/runtime files o initialization failure; huwag baguhin ang business code.
- Maaaring patayin agad gamit ang hosting variable ORDESK_SENTRY_ENABLED=0.

## Verification at limitasyon

Tatlong scenario: disabled bootstrap; SDK init at request/message privacy;
actual localhost login-route exception -> Sentry issue ORDESK-1, readable file/line/source.
May dalawang occurrence sa iisang test scenario dahil kinumpirma ang ingest diagnostics.
https://bliztsync.sentry.io/issues/ORDESK-1
Transaction ingest returned HTTP 200; MCP span search had no result at verification time.
PHP syntax at Composer platform requirements passed. ZIP paths/hashes verified.
Hindi na-test: live hosting ingestion, authenticated business flows, actual AJAX/downloads,
browser JavaScript monitoring (walang JS SDK sa package), Linux hosting runtime.
Hindi awtomatikong nirereport ang caught exceptions na hindi muling ipinapasa sa SDK,
o pages/jobs na hindi naglo-load ng shared bootstrap.

## Rollback

Ibalik muna ang live backups ng helpers/bootstrap.php at login.php.
Alisin lamang ang bagong Sentry helper/config/runtime files kung wala pang dating setup;
kung may dati, ibalik ang kani-kanilang backup. Walang database rollback.
Local originals: _codex_backups/V2.687_sentry_20261020/.
Walang ginawang live deployment; si John ang mag-u-upload.
'''
(stage / 'PATCH_V2_687_README.md').write_text(readme, encoding='utf-8')
(stage / 'PATCH_MANIFEST.json').write_text(json.dumps({'patch': 'V2.687', 'files': manifest}, indent=2) + '\n', encoding='utf-8')
archive = work / (name + '.zip')
with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
    for p in sorted(stage.rglob('*')):
        if p.is_file(): z.write(p, p.relative_to(stage).as_posix())
with zipfile.ZipFile(archive) as z:
    assert z.testzip() is None
    assert all('\\' not in n and not n.startswith('/') and '..' not in Path(n).parts for n in z.namelist())
    assert len(z.namelist()) == len(manifest) + 2
    for entry in manifest:
        assert hashlib.sha256(z.read(entry['path'])).hexdigest() == entry['sha256']
        assert (root / entry['path']).read_bytes() == z.read(entry['path'])
    assert b'ORDESK_SENTRY_VERIFY' not in z.read('login.php')
    assert b'DebugFileLogger' not in z.read('helpers/sentry.php')
    count = len(z.namelist())
result = {'files': count, 'runtime_and_docs_files': len(manifest), 'sdk_files': sum(e['path'].startswith('helpers/sentry-sdk/') for e in manifest), 'zip_bytes': archive.stat().st_size, 'zip_sha256': hashlib.sha256(archive.read_bytes()).hexdigest()}
(work / 'package-verification.json').write_text(json.dumps(result, indent=2) + '\n')
print(json.dumps(result, indent=2))
