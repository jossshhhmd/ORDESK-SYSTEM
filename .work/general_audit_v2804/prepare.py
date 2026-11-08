from pathlib import Path
import hashlib,json,shutil
root=Path.cwd()
files=['audit_calendar.php','helpers/audit_calendar.php','helpers/audit_calendar_requests.php','helpers/audit_personnel.php','helpers/audit_calendar_corrections.php','helpers/audit_field_operations.php','helpers/audit_field_view.php','assets/audit_calendar.js','assets/audit_calendar.css','assets/audit_field_operations.js','tools/calendar-kpi-ui/input.css','assets/audit_calendar_kpi_ui.css']
backup=root/'_codex_backups/V2_804_General_Audit_Calendar_20261108'
assert not backup.exists(), 'Backup already exists; do not overwrite baseline'
hashes={}
for name in files:
    src=root/name; dst=backup/name
    dst.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(src,dst)
    hashes[name]=hashlib.sha256(src.read_bytes()).hexdigest()
hashes['assets/calendar_kpi_alpine.min.js']=hashlib.sha256((root/'assets/calendar_kpi_alpine.min.js').read_bytes()).hexdigest()
(root/'.work/general_audit_v2804/before.json').write_text(json.dumps(hashes,indent=2))
print('Backed up',len(files),'files; captured Alpine hash')
