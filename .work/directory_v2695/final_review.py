from pathlib import Path
import difflib,json,re
R=Path.cwd();p=R/'assets/audit_directory.css';s=p.read_text(encoding='utf-8-sig').replace('.personnel-dashboard','.audit-directory-page .personnel-dashboard').replace('(max-width:1450px)','(max-width:1250px)')
s+='''
.audit-directory-page .personnel-dashboard a.directory-kpi{grid-template-rows:auto auto;row-gap:8px;align-content:center}
@media(max-width:520px){.audit-directory-page .personnel-dashboard a.directory-kpi{grid-template-columns:minmax(0,1fr)}.audit-directory-page .personnel-dashboard .directory-kpi>div>span{grid-column:1/-1}}
'''
p.write_text(s,encoding='utf-8')
files=['audit_directory.php','helpers/audit_directory_context.php','helpers/audit_directory_dashboard.php','assets/audit_directory.css','assets/audit_directory_dashboard.js','assets/dashboard_report_export.js'];B=R/'_codex_backups/V2.695_20261021'
reviews=[]
for f in files:
 before=(B/f).read_text(encoding='utf-8-sig')if(B/f).exists()else'';after=(R/f).read_text(encoding='utf-8-sig');diff=list(difflib.unified_diff(before.splitlines(),after.splitlines(),fromfile='before/'+f,tofile='after/'+f,lineterm=''))
 (R/'.work/directory_v2695'/('review_'+Path(f).name+'.diff')).write_text('\n'.join(diff),encoding='utf-8');reviews.append({'file':f,'added_lines':sum(x.startswith('+')and not x.startswith('+++')for x in diff),'removed_lines':sum(x.startswith('-')and not x.startswith('---')for x in diff)})
assert 'min-width:1500'not in s and 'overflow-x:hidden'not in s
assert '.audit-directory-page .personnel-dashboard .ordesk-kpi-grid{grid-template-columns:repeat(5' in s
assert not(R/'audit_directory.php').read_bytes().startswith(b'\xef\xbb\xbf')
assert 'dashboard_report_export.js?v=2.695'in(R/'audit_directory.php').read_text(encoding='utf-8')
print(json.dumps(reviews,indent=2))
