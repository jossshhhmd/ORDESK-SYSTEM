from pathlib import Path
from hashlib import sha256
import zipfile,json
root=Path(__file__).resolve().parents[2]
target=Path(r'C:\Users\John Joshua\Desktop\Codex\ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip')
source=root/'.work/charges_v2679'/target.name
expected={'audit_dashboard.php','assets/charges_overview.js','assets/dashboard_report_export.js','PRD.md','ARCHITECTURE.md'}
assert target.read_bytes()==source.read_bytes()
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None
    manifest=json.loads(z.read('PATCH_MANIFEST.json'))
    assert {row['path'] for row in manifest['files']}==expected
    assert set(z.namelist())==expected|{'README.md','PATCH_MANIFEST.json','VERIFICATION.json'}
    for row in manifest['files']:
        data=z.read(row['path']);assert data==(root/row['path']).read_bytes()
        assert len(data)==row['bytes'];assert sha256(data).hexdigest()==row['sha256']
    results=json.loads(z.read('VERIFICATION.json'))['scenarios']
    assert len(results)==6;assert sum(r['pages'] for r in results)==102
print(json.dumps({'desktop_zip':str(target),'bytes':target.stat().st_size,'sha256':sha256(target.read_bytes()).hexdigest(),'source_files_match_localhost':5,'archive_entries':8,'verified_scenarios':6,'inspected_pdf_pages':102},indent=2))
