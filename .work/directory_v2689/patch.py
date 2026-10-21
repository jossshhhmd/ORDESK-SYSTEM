from pathlib import Path
import json,re,shutil,hashlib,zipfile,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parents[2]; WORK=Path(__file__).resolve().parent
BACK=ROOT/'_codex_backups/V2.689_20261021'
changed=[]
def write(rel,text):
 p=ROOT/rel
 if p.exists():
  b=BACK/rel;b.parent.mkdir(parents=True,exist_ok=True)
  if not b.exists():shutil.copy2(p,b)
 p.parent.mkdir(parents=True,exist_ok=True);p.write_text(text,encoding='utf-8');changed.append(rel)
def edit(rel,subs):
 text=(ROOT/rel).read_text(encoding='utf-8-sig')
 for a,b in subs:
  assert a in text,(rel,a[:100]);text=text.replace(a,b)
 write(rel,text)
write('.work/directory_v2689/.htaccess','Require all denied\n')
empty='No audit personnel yet. Add or import employees in Audit Directory.'
for rel in ['helpers/audit_directory_dashboard.php','helpers/audit_personnel.php','audit_team.php','audit_calendar.php','assets/audit_calendar.js']:
 text=(ROOT/rel).read_text(encoding='utf-8-sig')
 subs={
 'Wala pang Audit personnel. Mag-add o mag-import sa Audit Directory.':empty,
 'Walang unlinked employee. Mag-add o mag-import sa Audit Directory.':'No unlinked employees. Add or import employees in Audit Directory.',
 'Wala pang Audit personnel accounts.':'No audit personnel accounts yet.',
 'Wala pang linked Audit Directory employee. Ipa-link ang Employee Code sa My Audit Team.':'No linked Audit Directory employee. Ask your Audit Team Coordinator or Audit Manager to link your Employee Code in My Audit Team.',
 'Hindi pa assigned':'Not assigned',
 'Wala pang Job Assignment. Ipa-update sa Audit TC / Audit Manager.':'No Job Assignment yet. Ask your Audit Team Coordinator or Audit Manager to update your Directory record.',
 'Kailangan muna ang V2.688 migration. Patakbuhin ang migrations/V2_688_audit_personnel.php --apply sa CLI matapos ang backup.':'Audit personnel setup is incomplete. Ask the system administrator to back up the selected database and import migrations/V2_688_audit_personnel_update.sql in phpMyAdmin.',
 }
 for a,b in subs.items():text=text.replace(a,b)
 write(rel,text)
# Source workbook is read-only: compare every sourced JD value, never import its personnel sheet.
source=Path(r'C:\Users\John Joshua\Downloads\#04_DIRECTORY.xlsx'); z=zipfile.ZipFile(source)
ns={'m':'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
ss=[''.join(t.itertext()) for t in ET.fromstring(z.read('xl/sharedStrings.xml')).findall('m:si',ns)]
wb=ET.fromstring(z.read('xl/workbook.xml'));rels={r.attrib['Id']:r.attrib['Target'] for r in ET.fromstring(z.read('xl/_rels/workbook.xml.rels'))}
sh=next(s for s in wb.find('m:sheets',ns) if s.attrib['name']=='JOB DESCRIPTION');t=rels[sh.attrib['{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id']];t=t.lstrip('/') if t.startswith('/') else 'xl/'+t
cells={c.attrib['r']:(ss[int(c.find('m:v',ns).text)] if c.attrib.get('t')=='s' else ''.join(c.itertext())) for c in ET.fromstring(z.read(t)).findall('.//m:c',ns) if c.find('m:v',ns)is not None or c.find('m:is',ns)is not None}
jobs=json.loads((ROOT/'config/audit_job_descriptions.json').read_text(encoding='utf-8'))
for key,cols,start in [('coordinator','ABC',11),('inventory','EFG',12),('adjustment','IJK',12),('staff','MNO',11)]:
 a,b,c=cols;j=jobs['assignments'][key]
 assert j['position']==cells[a+'1'].split(':',1)[1].strip()
 assert j['reports_to']==cells[a+'2'].split(':',1)[1].strip() and j['section']==cells[a+'3'].split(':',1)[1].strip()
 assert j['primary_functions']==[cells[a+str(r)] for r in range(6,9)]
 assert j['duties']==[{'row':r,'duty':cells.get(a+str(r),''),'sections':cells.get(b+str(r),''),'time_frame':cells.get(c+str(r),'')} for r in range(start,46) if any(cells.get(col+str(r),'') for col in cols)]
(WORK/'jd_verification.json').write_text(json.dumps({'source_sha256':hashlib.sha256(source.read_bytes()).hexdigest(),'source_unchanged':True,'exact_source_blocks':{k:len(j['duties']) for k,j in jobs['assignments'].items()}},indent=2))
# Missing setup is actionable and English. No page-load DDL or automatic data reset.
edit('audit_directory.php',[("http_response_code(500);\n    exit('Unable to open the Audit Directory.');","http_response_code(503);\n    exit('Audit Directory setup is incomplete. Ask the system administrator to verify the installed files and import migrations/V2_688_audit_personnel_update.sql into the selected database after a backup.');"),
 ('<th>Position / Job Assignment</th><th>Mobile</th>','<th>Position / Job Assignment</th><th>Mobile</th>'),
 ("<td><?php echo $d['mobile_number']", "<td><?=adir_h($d['position'] ?: 'Not assigned')?><div class=\"sub\"><?=adir_h(aper_jobs()[$d['job_assignment']]['label'] ?? 'Not assigned')?></div></td>\n            <td><?php echo $d['mobile_number']"),
 ("adir_h($d['status_remarks'] !== '' ? $d['status_remarks'] : ($d['status'] ?: '—'))", "adir_h($d['status'] ?: 'Keep existing')"),
 ('<html><head>','<html lang="en"><head>')])
edit('audit_team.php',[('<html><head>','<html lang="en"><head>')])
# Parse errors shown to users must not disclose DB internals.
edit('audit_directory.php',[("adir_flash('error', $e->getMessage());","adir_flash('error', $e instanceof mysqli_sql_exception ? 'Unable to save the Directory change. Check duplicate Employee Codes or contact the system administrator.' : $e->getMessage());")])
# Reuse the Charges renderer and styles rather than the one-off manpower SVG implementation.
edit('assets/charges_overview.js',[
 ("const key = `ordesk.charges.visual.v519:${account}:${panel.dataset.chargesPanel}`;","const key = `ordesk.charges.visual.v519:${account}:${panel.dataset.chargesPanel}`;\n        const snapshot = model.snapshot === true;"),
 ("const metricName = metric => metric === 'amount' ? 'Amount' : 'Records';","const metricName = metric => snapshot ? 'Employees' : metric === 'amount' ? 'Amount' : 'Records';"),
 ('function render() {',"function render() {\n            if (snapshot) { state.metric = 'records'; state.peso = 'off'; state.rowMode = 'total'; }"),
 ("model.graphChoices?.kind==='group'?'Share within each period':'Share within each year'","snapshot ? 'Share of current employees' : model.graphChoices?.kind==='group'?'Share within each period':'Share within each year'"),
 ("'Selected years: '","(snapshot ? 'Snapshot: ' : 'Selected years: ')"),
 ("            panel.dataset.covAppliedSettings = JSON.stringify(state);","            panel.dataset.covAppliedSettings = JSON.stringify(state);\n            if (snapshot) panel.dataset.personnelSnapshot = JSON.stringify({rows:model.rows.map(r=>({label:r.label,employees:r.records})),settings:state});")])
# Existing standalone personnel JS only manages the dependent Position/Assignment selects.
old=(ROOT/'assets/audit_personnel.js').read_text(encoding='utf-8'); keep=old[:old.index("    const node = document.getElementById('personnelDashboardData')")]+"})();\n"
write('assets/audit_personnel.js',keep.replace('V2.688: saved Graph Options, one employee per count; shared report engine copies the visible card.','V2.689: Position and Job Assignment are independent of system permissions.'))
# Export employee snapshots in the displayed order, preserving total semantics and KPI alias.
edit('assets/dashboard_report_export.js',[("        const choice = {\n            metric: panel.dataset.summaryMetric", "        if (context.module === 'audit_directory' && panel.dataset.personnelSnapshot) {\n            const snap = JSON.parse(panel.dataset.personnelSnapshot);\n            const setting = snap.settings || {};\n            let rows = snap.rows.slice();\n            if (setting.sort === 'descending') rows.sort((a,b)=>b.employees-a.employees);\n            if (setting.sort === 'ascending') rows.sort((a,b)=>a.employees-b.employees);\n            const total = rows.reduce((sum,r)=>sum+r.employees,0);\n            block.columns = [{key:'label',label:panel.dataset.personnelLabel || 'Indicator'}, {key:'employees',label:'Employees',numeric:true}];\n            block.rows = rows;\n            if (!snap.kpi) block.rows.push({label:'Total',employees:total});\n            block.display = setting.display || 'total';\n            if (setting.display && setting.display !== 'total') {\n                block.columns[1].percentKey = 'share';\n                block.rows.forEach(row=>row.share=total ? row.employees/total*100 : 0);\n            }\n            block.subtitle = snap.kpi ? 'Active Manpower and ACTIVE describe the same employees; indicators are not additive.' : 'Current employee snapshot; one count per employee. Chart: '+(setting.type || 'bar')+'; Display: '+block.display;\n            return block;\n        }\n        const choice = {\n            metric: panel.dataset.summaryMetric")])
write('helpers/audit_directory_dashboard.php',r'''<?php
/* V2.689: current employee snapshot, rendered with the existing Charges graph engine. */
require_once __DIR__.'/dashboard_report_export.php';
$positionRows=aper_query($conn,"SELECT COALESCE(NULLIF(position,''),'Not assigned') label,COUNT(*) total FROM audit_directory WHERE status='ACTIVE' GROUP BY position ORDER BY total DESC,label");
$dashboardData=['positions'=>$positionRows,'statuses'=>array_map(fn($s)=>['label'=>$s,'total'=>$counts[$s]??0],['ACTIVE','RESIGN','AWOL','TRANSFER'])];
$ctx=['version'=>1,'module'=>'audit_directory','reportTitle'=>'Audit Directory · Manpower','workspace'=>'overview','workspaceName'=>'Dashboard','generatedBy'=>$_SESSION['full_name']??'Audit User','filters'=>[['label'=>'Scope','value'=>'Current Directory employees; ACTIVE employees by Position']],'dataScope'=>'One count per Directory employee. Active Manpower equals ACTIVE. No historical headcounts or period totals.'];
$kpis=[];foreach(['Active Manpower'=>'ACTIVE','ACTIVE'=>'ACTIVE','RESIGN'=>'RESIGN','AWOL'=>'AWOL','TRANSFER'=>'TRANSFER']as $label=>$status)$kpis[]=['label'=>$label,'employees'=>(int)($counts[$status]??0)];
ob_start(); ?>
<div class="dashboard-content personnel-dashboard" data-workspace="overview">
<div class="section-title"><div><h2>Manpower Dashboard</h2><p class="meta">Current Audit Directory employees, including employees without an ORDESK account.</p></div><button type="button" class="btn btn-primary" data-open-report data-report-entry="overview">Download Report</button></div>
<details class="panel"><summary>Scope and filters</summary><p>Employment status includes all Directory employees. Position breakdown includes ACTIVE employees only. This is a current snapshot; no historical trend is available.</p><a class="btn btn-light" href="audit_directory.php?view=list">Open Directory filters</a></details>
<section class="panel ordesk-kpi-panel" data-personnel-snapshot="<?=adir_h(json_encode(['kpi'=>true,'rows'=>$kpis]))?>"><h2>Manpower Summary</h2><div class="ordesk-kpi-grid" data-label-plain>
<?php foreach($kpis as $k):?><article class="ordesk-kpi-card"><div><span><?=$k['label']?></span><strong><?=number_format($k['employees'])?></strong><small><?=$k['label']==='Active Manpower'?'Directory employees':'Employment status'?></small></div></article><?php endforeach;?></div><p class="meta">Active Manpower and ACTIVE represent the same employees and must not be added together.</p></section>
<?php foreach(['positions'=>'Active Manpower by Position','statuses'=>'Employment Status Breakdown']as $key=>$title):
 $model=['snapshot'=>true,'rows'=>array_map(fn($r)=>['label'=>$r['label'],'records'=>(int)$r['total']],$dashboardData[$key]),'current'=>'Current employees','compare'=>false,'series'=>[['id'=>'snapshot','label'=>'Current employees','scope'=>'Current employees','prefix'=>'']]];
 $snap=['rows'=>array_map(fn($r)=>['label'=>$r['label'],'employees'=>(int)$r['total']],$dashboardData[$key])];?>
<section class="panel overview-card cov-panel <?=$key==='positions'?'approved-trend-panel':''?>" data-charges-panel="personnel-<?=$key?>" data-cov-default="bar" data-personnel-label="<?=$key==='positions'?'Position':'Status'?>" data-personnel-snapshot="<?=adir_h(json_encode($snap))?>">
<div class="panel-head"><div><h2><?=adir_h($title)?></h2><p class="sub">Current snapshot · <?=$key==='positions'?'ACTIVE employees only':'All employment statuses'?></p></div>
<details class="cov-options" data-cov-options-ui="shared"><summary>Graph Options</summary><div class="cov-options-body">
<label class="cov-type-label">Chart Type<select data-cov-type><?php foreach(['bar'=>'Bar','horizontal'=>'Horizontal Bar','line'=>'Line','gauge'=>'Semi-donut','table'=>'Table']as $v=>$l):?><option value="<?=$v?>"><?=$l?></option><?php endforeach;?></select></label>
<label class="cov-type-label" data-cov-bar-style-host>Bar style<select data-cov-bar-style><option value="extruded">Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>
<label class="cov-type-label" data-cov-donut-style-host hidden>Donut style<select data-cov-donut-style><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>
<div class="cov-label-controls"><span>Display</span><div role="group" aria-label="Display"><?php foreach(['total'=>'Total','percent'=>'%','both'=>'Total + %']as $v=>$l):?><button type="button" data-charges-display="<?=$v?>" aria-pressed="<?=$v==='total'?'true':'false'?>"><?=$l?></button><?php endforeach;?></div></div>
<div class="cov-label-controls"><span>Sort</span><div role="group" aria-label="Sort"><?php foreach(['default'=>'Default order','descending'=>'Highest first','ascending'=>'Lowest first']as $v=>$l):?><button type="button" data-cov-sort="<?=$v?>" aria-pressed="<?=$v==='default'?'true':'false'?>"><?=$l?></button><?php endforeach;?></div></div>
<div class="cov-label-controls" data-cov-hi-controls><span>Highlight highest</span><div role="group" aria-label="Highlight highest"><button type="button" data-cov-hi-btn="on" aria-pressed="true">ON</button><button type="button" data-cov-hi-btn="off" aria-pressed="false">OFF</button></div></div>
<details class="charges-colors"><summary>Colors</summary><div class="charges-color-popover"><label>Employees<input type="color" value="#8054cc" data-charges-color="records"></label><button type="button" data-charges-reset-colors>Reset colors</button></div></details>
<button type="button" class="cov-reset" data-cov-reset>Reset graph</button></div></details></div>
<div class="cov-chart" data-cov-chart="<?=adir_h(json_encode($model))?>" data-cov-id="personnel-<?=$key?>"><div class="cov-legend"></div><div data-cov-rows></div></div>
<noscript><div class="table-wrap"><table><thead><tr><th><?=$key==='positions'?'Position':'Status'?></th><th>Employees</th></tr></thead><tbody><?php foreach($dashboardData[$key]as $r):?><tr><td><?=adir_h($r['label'])?></td><td><?=(int)$r['total']?></td></tr><?php endforeach;?></tbody><tfoot><tr><th>Total</th><th><?=array_sum(array_column($dashboardData[$key],'total'))?></th></tr></tfoot></table></div></noscript>
<?php if(!array_sum(array_column($dashboardData[$key],'total'))):?><p class="empty">No audit personnel yet. Add or import employees in Audit Directory.</p><?php endif;?>
<p class="charges-basis">One count per employee. The Total is this snapshot's headcount, not a sum across periods.</p></section><?php endforeach;?></div>
<?php echo odr_register_html(ob_get_clean(),$ctx);?>
<script type="application/json" id="personnelDashboardData"><?=json_encode($dashboardData,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
''')
# Shared dashboard CSS and renderer dependencies, all already established ORDESK files.
edit('audit_directory.php',[
 ('<link rel="stylesheet" href="assets/audit_personnel.css?v=2.688">','<link rel="stylesheet" href="assets/dashboard_kpi.css?v=2.689">\n<link rel="stylesheet" href="assets/charges_dashboard.css?v=2.689">\n<link rel="stylesheet" href="assets/charges_overview.css?v=2.689">\n<link rel="stylesheet" href="assets/charges_graph_options.css?v=2.689">\n<link rel="stylesheet" href="assets/audit_personnel.css?v=2.689">'),
 ("<?php if($view==='dashboard'):?><script", "<?php if($view==='dashboard'):?><script src=\"assets/dashboard_table_totals.js?v=2.689\" defer></script><script src=\"assets/charges_overview.js?v=2.689\" defer></script><script")])
write('assets/audit_personnel.css',r'''/* V2.689: use Charges dashboard typography/components, with scoped personnel form layouts. */
.personnel-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
.personnel-grid>.panel{min-width:0}.personnel-grid .form-group{margin:14px 0}
.personnel-remarks{white-space:pre-wrap;overflow-wrap:anywhere;max-width:300px}
.personnel-dashboard.dashboard-content{display:grid;grid-template-columns:minmax(0,1fr)}
.personnel-dashboard .ordesk-kpi-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr))}
.personnel-dashboard .ordesk-kpi-card>div>span{grid-column:1/-1}
.personnel-dashboard table th,.personnel-dashboard table td{white-space:normal}
.personnel-dashboard .section-title{display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:12px}
.personnel-dashboard .panel-head{display:flex;justify-content:space-between}
@media(max-width:900px){.personnel-grid{grid-template-columns:1fr}}
''')
# Assets changed in this patch: bump every existing application caller, preserving unrelated work.
for rel in ['audit_directory.php','audit_team.php','audit_calendar.php','profile.php','audit_dashboard.php','adjustment_report.php','dorm.php']:
 text=(ROOT/rel).read_text(encoding='utf-8-sig')
 text=text.replace('patch-v2.688','patch-v2.689').replace('audit_directory V2.688','audit_directory V2.689')
 text=re.sub(r'(assets/(?:audit_personnel\.(?:js|css)|audit_calendar\.js|charges_overview\.js|dashboard_report_export\.js)\?v=)[\d.]+',r'\g<1>2.689',text)
 if 'patch-v2.689' not in text:text=text.replace('<head>','<head><!-- patch-v2.689 -->',1)
 write(rel,text)
(WORK/'changed.json').write_text(json.dumps(sorted(set(changed)-{'.work/directory_v2689/.htaccess'}),indent=2))
print('Edited',len(set(changed)),'files; JD source comparison PASS')
