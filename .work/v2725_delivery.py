from pathlib import Path
import hashlib, json, zipfile, shutil
root = Path(r'C:\xampp\htdocs\monitoring_system')
desktop = Path(r'C:\Users\John Joshua\Desktop')
vault = desktop / 'ORDESK-Vault'
name = 'PATCH_V2_725_Audit_Calendar_Schedule_Layout'
out = desktop / name
out.mkdir(exist_ok=False)
files = ['audit_calendar.php', 'assets/audit_calendar.css']
manifest = {}
for f in files:
    target = out / f
    target.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(root / f, target)
    data = target.read_bytes()
    manifest[f] = {'bytes': len(data), 'sha256': hashlib.sha256(data).hexdigest()}
(out / 'PATCH_MANIFEST.json').write_text(json.dumps(manifest, indent=2), encoding='utf-8')
(out / 'README_FILIPINO.md').write_text('''# V2.725 Audit Calendar Schedule Layout

Kailangan muna: kasalukuyang Audit Calendar V2.705; kumpirmahin ang aktwal na live baseline bago mag-upload.
Walang SQL. I-backup muna ang kasalukuyang live files. I-upload ang assets/audit_calendar.css sa assets/, saka audit_calendar.php sa root ng ORDESK. Huwag i-overwrite kung may hindi naisamang mas bagong live changes; ihambing muna ang files.

Paano i-verify sa live: tingnan ang Last Modified ng parehong file; sa View Page Source hanapin ang patch-v2.725 at audit_calendar.css?v=2.725; mag-hard refresh at tingnan ang Schedule table, Status at View/Edit sa desktop at mobile. Para mag-rollback, ibalik ang parehong na-backup na files at hard refresh.

PHP lint passed. Hindi nasubukan ang browser, mobile, zoom, o live behavior.
''', encoding='utf-8')
with zipfile.ZipFile(desktop / (name + '.zip'), 'x', zipfile.ZIP_DEFLATED) as z:
    for p in sorted(out.rglob('*')):
        if p.is_file(): z.write(p, p.relative_to(out).as_posix())
with zipfile.ZipFile(desktop / (name + '.zip')) as z:
    assert z.testzip() is None
entry = '''\n## V2.725 - Audit Calendar Schedule table layout - 28 October 2026 (Codex)\nJohn: ayusin ang putol na kanang columns sa Branch Inventory Schedule; iwasan ang ganitong UI overflow at itala ang bawat hiniling na system change at patch sa Obsidian para mabasa ni Claude. Local implementation: fixed-layout columns, compact spacing at wrapping; narrow screen may horizontal scroll. Files: audit_calendar.php (sentinel at CSS version), assets/audit_calendar.css. PHP lint PASS; browser/mobile/zoom/live hindi verified. Desktop PATCH_V2_725_Audit_Calendar_Schedule_Layout folder + ZIP, 2 runtime files + README + manifest, walang SQL; baseline V2.705 and actual hosting compatibility unverified. Live deployment pending. Backup both live files, upload CSS then PHP; rollback both backups. Next: owner checks desktop/mobile and live after manual deployment.\n'''
for rel in ['NEXT.md', 'modules/audit-calendar.md']:
    p = vault / rel
    with p.open('a', encoding='utf-8', newline='') as f: f.write(entry)
with (vault / 'rules/patch-workflow.md').open('a', encoding='utf-8', newline='') as f:
    f.write('\n## Owner instruction - 28 October 2026\nSa bawat prompt na may hiniling na system change, itala ang requirement, decisions, implementation status at latest patch handoff sa kaugnay na Obsidian notes at NEXT.md para maipagpatuloy ni Claude Code. Iwasan ang putol o nakatagong table columns; panatilihing nababasa at accessible sa desktop at mobile.\n')
with (vault / '00_INDEX.md').open('a', encoding='utf-8', newline='') as f:
    f.write('\n- 2026-10-28: V2.725 Audit Calendar Schedule table layout; bawat system-change prompt at patch ay itatala para sa Claude handoff. [[NEXT]] [[rules/patch-workflow]]\n')
print('Delivered', out, 'and ZIP; vault updated; ZIP integrity PASS')
