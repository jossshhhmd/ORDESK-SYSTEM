from pathlib import Path
import hashlib,json,zipfile
root=Path(__file__).resolve().parents[2]
work=Path(__file__).parent
files=['assets/charges_dashboard.js','assets/charges_overview.css','assets/dashboard_prefs.js','assets/dashboard_report_export.css','assets/kpi_peso.js','dashboard_prefs.php','helpers/dashboard_prefs.php','helpers/dashboard_report_export.php']
sha=lambda data:hashlib.sha256(data).hexdigest()
full=work/'ORDESK_PATCH_V2_681_CHARGES_CUMULATIVE_VERIFIED.zip'
target=work/'ORDESK_PATCH_V2_681_CHARGES_MISSING_ONLY.zip'
with zipfile.ZipFile(full) as z:
    captured={p:z.read(p) for p in files}
assert all(data==(root/p).read_bytes() for p,data in captured.items())
readme='''# V2.681 — Eight missing files only

Requires the V2.679 Charges patch already installed on the documented V2.652 application baseline, with existing core/export libraries intact. This ZIP adds ONLY the eight changed dependencies absent from V2.679. It is not a replacement for installing V2.679 itself. Unknown/custom live baselines remain unverified.

If the complete V2.680 or cumulative V2.681 bundle was already uploaded successfully, these files are already included; no additional upload is needed.

Back up each existing destination outside the public webroot. Record newly added files for rollback. Upload the eight files below relative to the EXISTING application folder containing audit_dashboard.php, preserving assets/ and helpers/. Do not upload README.md or PATCH_MANIFEST.json. No configuration, database or SQL is included.

'''+''.join('- '+p+' -> APPLICATION_ROOT/'+p+'\n' for p in files)+'''
After upload, reload Charges Overview as the same Audit/manage user and verify the expected dashboard and PDF/JPEG/PPTX/XLSX downloads. Preserve saved chart settings. If old bytes remain, refresh only the affected asset cache. Live cause and deployed success remain unverified without live evidence.

Rollback: restore the eight backed-up paths and remove only additions recorded before upload. Preserve all other files/data.

Verification: all eight source files match the previously verified V2.681 cumulative ZIP AND current working localhost byte-for-byte. This subset has no new code changes; earlier syntax, baseline-overlay and controlled download verification still apply. Downloads were not rerun for this subset packaging. No live changes performed.
'''
manifest={'version':'2.681','variant':'missing dependencies only','requires':'V2.679 Charges installed on documented V2.652 core with original component prerequisites intact','files':[{'path':p,'destination':'APPLICATION_ROOT/'+p,'bytes':len(data),'sha256':sha(data)} for p,data in captured.items()]}
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED,compresslevel=6) as z:
    for p,data in captured.items():z.writestr(p,data)
    z.writestr('README.md',readme)
    z.writestr('PATCH_MANIFEST.json',json.dumps(manifest,indent=2))
with zipfile.ZipFile(target) as z:
    assert z.testzip() is None and len(z.namelist())==10
    for p,data in captured.items():assert z.read(p)==data==(root/p).read_bytes()
print(json.dumps({'zip':str(target),'source_files':8,'bytes':target.stat().st_size,'sha256':sha(target.read_bytes())}))
