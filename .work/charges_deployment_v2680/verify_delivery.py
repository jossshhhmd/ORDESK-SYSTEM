from pathlib import Path
import hashlib,json,zipfile

root=Path(__file__).resolve().parents[2]
work=Path(__file__).parent
delivery=json.loads((work/'DELIVERY.json').read_text())
desktop=Path(r'C:\Users\John Joshua\Desktop')
target=desktop/'Codex/ORDESK_PATCH_V2_680_CHARGES_REPORT_DEPLOYMENT_COMPLETE.zip'
assert hashlib.sha256(target.read_bytes()).hexdigest()==delivery['sha256']
assert target.read_bytes()==Path(delivery['zip']).read_bytes()
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None
    manifest=json.loads(z.read('PATCH_MANIFEST.json'))
    assert len(manifest['files'])==45
    for row in manifest['files']:
        data=z.read(row['path'])
        assert data==(root/row['path']).read_bytes()
        assert hashlib.sha256(data).hexdigest()==row['sha256']
    assert len(z.namelist())==51==len(set(z.namelist()))
vault=desktop/'ORDESK-Vault'
for relative in ['NEXT.md','modules/charges-report.md','patterns/download-report-pattern.md','reference/patch-history.md']:
    text=(vault/relative).read_text(encoding='utf-8')
    assert text.count('<!-- CODEX_V2_680_CHARGES_DEPLOYMENT_START -->')==1
    assert str(target) in text
checkpoint=(vault/'bug-log/2026-10-19-charges-deployment-v2680.md').read_text(encoding='utf-8')
assert delivery['sha256'] in checkpoint and str(target) in checkpoint
print(json.dumps({'desktop_zip':str(target),'sha256':delivery['sha256'],
 'all_45_files_match_current_localhost':True,'entries':51,'zip_integrity':'passed',
 'notes_verified':5,'application_code_edits_this_task':0,'live_cause_confirmed':False},indent=2))
