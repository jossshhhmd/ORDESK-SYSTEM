from pathlib import Path
import hashlib, json, re, subprocess, urllib.request, zipfile

ROOT = Path(__file__).resolve().parents[2]
WORK = Path(__file__).parent
DESKTOP = Path(r'C:\Users\John Joshua\Desktop')
OLD = DESKTOP / 'Codex/ORDESK_PATCH_V2_679_CHARGES_REPORT_EXPORT_FIX.zip'
def sha(data): return hashlib.sha256(data).hexdigest()
def read(name): return (ROOT / name).read_bytes()

page = read('audit_dashboard.php').decode('utf-8')
assets = re.findall(r'(?:src|href)="(assets/[^"?]+)(\?v=[^"]+)?"', page)
core = ['helpers/bootstrap.php','helpers/access.php','helpers/security.php','sidebar.php',
        'helpers/goldsmith.php','helpers/admin_user_control.php',
        'assets/ordesk-file-preview.css','assets/ordesk-live-notifications.css',
        'assets/ordesk-live-notifications.js','assets/ordesk-file-preview.js']
helpers = re.findall(r"require_once __DIR__ \. '/(helpers/[^']+)'", page)
vendors = ['assets/vendor/report/' + name for name in
           ['html2canvas-1.4.1.min.js','jszip-3.10.1.min.js','pdf-lib-1.17.1.min.js','pptxgenjs-4.0.1.min.js']]
licenses = ['assets/vendor/report/' + name for name in
            ['html2canvas-LICENSE.txt','jszip-LICENSE.txt','pdf-lib-LICENSE.txt','PPTXGENJS-LICENSE.txt']]
files = sorted(set(['audit_dashboard.php','dashboard_report_authorize.php','dashboard_prefs.php',
                    'helpers/dashboard_prefs.php','helpers/charges_entry_catalog.php',
                    'PRD.md','ARCHITECTURE.md'] + [p for p in helpers if p not in core] +
                   [p for p,query in assets] + vendors + licenses))
for p in files:
    assert (ROOT/p).is_file(), p
    # Enforce exact case even on Windows, for Linux/CloudPanel destinations.
    directory = ROOT
    for part in Path(p).parts:
        assert part in [child.name for child in directory.iterdir()], f'Case mismatch: {p}'
        directory /= part

with zipfile.ZipFile(OLD) as old:
    assert old.testzip() is None
    # README/manifest are delivery metadata, not deployed application sources.
    old_sources = ['audit_dashboard.php','assets/charges_overview.js',
                   'assets/dashboard_report_export.js','PRD.md','ARCHITECTURE.md']
    comparison = [{'path':n,'zip_sha256':sha(old.read(n)), 'localhost_sha256':sha(read(n)),
                   'matches':old.read(n)==read(n)} for n in old_sources]
    missing = [p for p in files if p not in old.namelist()]

def changed(p):
    result = subprocess.run(['git','diff','--quiet','a6dbae5','--',p],cwd=ROOT,capture_output=True)
    assert result.returncode in (0,1), (p,result.stderr.decode(errors='replace'))
    return result.returncode == 1

changed_runtime = [p for p in files if p.endswith(('.php','.js','.css')) and changed(p)]
assert all(not changed(p) for p in core), 'Core prerequisite drift needs review'
http = []
for p, query in assets + [(p,'') for p in vendors]:
    url = 'http://localhost/monitoring_system/' + p + query
    with urllib.request.urlopen(url,timeout=20) as response:
        data = response.read()
        http.append({'path':p,'url':url,'status':response.status,
                     'mime':response.headers.get('Content-Type'), 'bytes':len(data),
                     'sha256':sha(data),'matches_disk':data==read(p)})
assert all(r['matches_disk'] for r in http)

audit = {'version':'2.680','purpose':'Charges deployment dependency closure; no application code edits',
 'old_zip':str(OLD),'old_zip_sha256':sha(OLD.read_bytes()),'old_zip_comparison':comparison,
 'files_to_package':files,'missing_from_old_zip':missing,
 'changed_runtime_since_documented_V2_652':changed_runtime,
 'changed_runtime_missing_from_old_zip':[p for p in changed_runtime if p in missing],
 'localhost_asset_http':http,
 'base_application_prerequisites':[{'path':p,'sha256':sha(read(p)),
    'unchanged_since_documented_V2_652':True,'packaged':False} for p in core],
 'excluded_environment_files':['config/database.php','.env','config/*','uploads/*','storage/*',
     'private_storage/*','helpers/audit_reconciliation_v336_data.php'],
 'live_read_access':'No live URL or signed-in browser/server connection available at audit time',
 'live_cause_confirmed':False,
 'user_confirmation':'User reports actual Charges Report and downloads now work on localhost',
 'previous_export_checks':'V2.679 checkpoint: controlled outputs, 6 scenarios/102 PDF pages, PDF/JPEG/PPTX/XLSX; not rerun for packaging-only delivery'}
(WORK/'DEPLOYMENT_AUDIT.json').write_text(json.dumps(audit,indent=2),encoding='utf-8')
print(json.dumps({'old_source_comparison':comparison,'package_files':len(files),
 'missing_runtime_changes':audit['changed_runtime_missing_from_old_zip'],
 'http_assets_checked':len(http),'core_prerequisites_unchanged':len(core),
 'report':str(WORK/'DEPLOYMENT_AUDIT.json')},indent=2))
