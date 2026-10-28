from pathlib import Path
import shutil, datetime
root=Path(r'C:\Users\John Joshua\Desktop')
source=Path('output/PATCH_V2_737_Audit_Inventory_Monitoring')
target=root/source.name
if target.exists() or (root/(source.name+'.zip')).exists(): raise RuntimeError('Delivery destination already exists')
shutil.copytree(source,target)
shutil.copy2(str(source)+'.zip',root/(source.name+'.zip'))
vault=root/'ORDESK-Vault'
entry='\n## V2.737 - Branch Inventory Monitoring (28 October 2026)\nJohn requested an ORDESK system-based table in the style of the Branch Inventory Monitoring sheet, without Excel. Local Schedule table shows monitoring columns, assigned staff activity and TC report submission; existing records remain the source. Runtime: audit_calendar.php and assets/audit_calendar.css; no SQL. Requires V2.736 and V2.725 baselines and their dependencies. PHP lint blocked by Windows Application Control, including escalated retry; browser, role flows, live data and deployment unverified. Review package only; do not deploy until lint and baseline checks pass.\n'
for path in (vault/'NEXT.md',vault/'modules'/'audit-calendar.md'):
    with path.open('a',encoding='utf-8',newline='') as f: f.write(entry)
print(str(target))
