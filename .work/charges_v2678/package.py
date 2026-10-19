from hashlib import sha256
from pathlib import Path
import json
import shutil
import zipfile


workspace = Path(__file__).resolve().parents[2]
work = Path(__file__).resolve().parent
name = 'ORDESK_PATCH_V2_678_CHARGES_QUARTERLY_CHART_COLOR_FIX'
package = work / name
archive = work / f'{name}.zip'
files = [
    'audit_dashboard.php',
    'assets/charges_overview.js',
    'assets/charges_overview.css',
    'assets/dashboard_report_export.js',
]

manifest = {'version': 'V2.678', 'baseline': 'active localhost after V2.677', 'files': {}}
for relative in files:
    source = workspace / relative
    destination = package / relative
    destination.parent.mkdir(parents=True, exist_ok=True)
    shutil.copy2(source, destination)
    digest = sha256(source.read_bytes()).hexdigest()
    if sha256(destination.read_bytes()).hexdigest() != digest:
        raise RuntimeError(f'Copy mismatch: {relative}')
    manifest['files'][relative] = digest

(package / 'PATCH_MANIFEST.json').write_text(json.dumps(manifest, indent=2) + '\n', encoding='utf-8')
with zipfile.ZipFile(archive, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zip_file:
    for relative in files + ['README.md', 'PATCH_MANIFEST.json']:
        zip_file.write(package / relative, relative)

with zipfile.ZipFile(archive) as zip_file:
    if sorted(zip_file.namelist()) != sorted(files + ['README.md', 'PATCH_MANIFEST.json']):
        raise RuntimeError('Archive contains unexpected files')
    for relative in files:
        if sha256(zip_file.read(relative)).hexdigest() != manifest['files'][relative]:
            raise RuntimeError(f'Archive mismatch: {relative}')
        if sha256((workspace / relative).read_bytes()).hexdigest() != manifest['files'][relative]:
            raise RuntimeError(f'Installed file changed during packaging: {relative}')

print(archive)
print(f'{len(files)} installed source files matched their ZIP entries')
