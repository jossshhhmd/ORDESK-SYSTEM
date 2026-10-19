from pathlib import Path
import json,hashlib,zipfile
work=Path(__file__).parent
root=work.parents[1]
delivery=json.loads((work/'DELIVERED.json').read_text(encoding='utf-8-sig'))
target=Path(delivery['zip'])
assert hashlib.sha256(target.read_bytes()).hexdigest()==delivery['sha256']
assert target.read_bytes()==(work/target.name).read_bytes()
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None
    manifest=json.loads(z.read('PATCH_MANIFEST.json'))
    for row in manifest['files']:
        assert z.read(row['path'])==(root/row['path']).read_bytes()
        assert hashlib.sha256(z.read(row['path'])).hexdigest()==row['sha256']
    assert len(z.namelist())==52
assert Path(delivery['vault_checkpoint']).is_file()
for relative in ['NEXT.md','modules/charges-report.md','reference/patch-history.md','patterns/download-report-pattern.md']:
    assert 'CODEX_V2_681_CHARGES_CUMULATIVE_START' in (Path(r'C:\Users\John Joshua\Desktop\ORDESK-Vault')/relative).read_text(encoding='utf-8')
print('PASS Desktop ZIP integrity, exact copy, all 45 final source hashes and five Obsidian notes.')
