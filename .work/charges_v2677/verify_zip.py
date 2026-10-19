import hashlib
import json
import sys
import zipfile

archive = sys.argv[1]
with zipfile.ZipFile(archive) as bundle:
    names = set(bundle.namelist())
    expected = {
        'README.md',
        'PATCH_MANIFEST.json',
        'audit_dashboard.php',
        'assets/charges_overview.js',
        'assets/charges_overview.css',
        'assets/dashboard_report_export.js',
    }
    assert names == expected, (names, expected)
    entries = json.loads(bundle.read('PATCH_MANIFEST.json'))
    for entry in entries:
        data = bundle.read(entry['path'])
        assert len(data) == entry['bytes'], entry['path']
        assert hashlib.sha256(data).hexdigest() == entry['sha256'], entry['path']
print('ZIP contents and four manifest hashes: passed')
