from pathlib import Path
def edit(p,fn):
 s=Path(p).read_text(encoding='utf-8');Path(p).write_text(fn(s),encoding='utf-8')
def rep(s,a,b):
 if a not in s:raise ValueError('Missing '+a[:100])
 return s.replace(a,b)
def directory(s):
 start=s.index("ordesk_require_login();");end=s.index('require_csrf_for_post();',start)
 s=s[:start]+"ordesk_require_audit_personnel();\n"+s[end:]
 s=s.replace("($_GET['view'] ?? 'list')","($_GET['view'] ?? 'dashboard')").replace("['list', 'form', 'import']","['dashboard', 'list', 'form', 'import', 'export']")
 s=s.replace("$view = 'list';","$view = 'dashboard';")
 s=s.replace("['ACTIVE', 'RESIGN', 'ALL']","['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER', 'ALL']")
 s=s.replace("['ACTIVE', 'RESIGN'] as $s","['ACTIVE', 'RESIGN', 'AWOL', 'TRANSFER'] as $s")
 s=s.replace("['ACTIVE' => 'Active', 'RESIGN' => 'Resign', 'ALL' => 'All']","['ACTIVE' => 'ACTIVE', 'RESIGN' => 'RESIGN', 'AWOL' => 'AWOL', 'TRANSFER' => 'TRANSFER', 'ALL' => 'All']")
 s=s.replace('Status Note (Resign only)','Remarks').replace('maxlength="60" placeholder="e.g. FORCE RESIGN"','maxlength="1000" placeholder="Remarks for any employment status"')
 s=s.replace("($f === 'status_remarks' ? 'Status note'", "($f === 'status_remarks' ? 'Remarks'")
 s=s.replace('patch-v2.686','patch-v2.688').replace('audit_directory V2.686','audit_directory V2.688')
 s=s.replace('<link rel="stylesheet" href="assets/dorm.css?v=2.626">','''<link rel="stylesheet" href="assets/dorm.css?v=2.626">
<link rel="stylesheet" href="assets/audit_personnel.css?v=2.688">
<link rel="stylesheet" href="assets/dashboard_report_export.css?v=2.687">''')
 s=s.replace('Visible to the Audit Team Coordinator only.','Managed by authorized Audit TC / Audit Manager.').replace('TEAM COORDINATOR','AUDIT PERSONNEL')
 s=s.replace('<div class="tabs">','''<div class="tabs">
        <a class="tab <?php echo $view === 'dashboard' ? 'active' : ''; ?>" href="audit_directory.php">Dashboard</a>''',1)
 s=s.replace('href="audit_directory.php">Directory</a>','href="audit_directory.php?view=list">Directory</a>')
 s=s.replace('    </div></div><span class="pill blue">','''        <a class="tab" href="audit_team.php">My Audit Team</a>
    </div></div><span class="pill blue">''')
 s=s.replace("<?php if ($view === 'list'): ?>","<?php if ($view === 'dashboard'): include __DIR__.'/helpers/audit_directory_dashboard.php'; ?>\n<?php elseif ($view === 'list'): ?>",1)
 s=s.replace('resigned. Resigned staff stay hidden until you choose Resign or All.', 'RESIGN. AWOL at TRANSFER ay may sariling status filter.')
 s=s.replace('<form method="get" class="records-filter">','<a class="btn btn-light" href="audit_directory.php?view=export">Export Directory CSV</a><form method="get" class="records-filter"><input type="hidden" name="view" value="list">')
 s=s.replace("($counts['ACTIVE'] + $counts['RESIGN'])",'array_sum($counts)')
 s=s.replace('<th>Name</th><th>Mobile</th>', '<th>Name</th><th>Position / Job Assignment</th><th>Mobile</th>')
 s=s.replace("            <td><?php echo $r['mobile_number']", "            <td><?php echo adir_h($r['position'] ?: 'Not assigned'); ?><div class=\"sub\"><?php echo adir_h(aper_jobs()[$r['job_assignment']]['label'] ?? 'Not assigned'); ?></div></td>\n            <td><?php echo $r['mobile_number']")
 s=s.replace("adir_h($r['status_remarks'] !== '' ? $r['status_remarks'] : $r['status'])", "adir_h($r['status'])")
 s=s.replace("</span><?php if ($r['resignation_date']):", "</span><div class=\"personnel-remarks sub\"><?php echo adir_h($r['status_remarks']); ?></div><?php if ($r['resignation_date']):")
 s=s.replace('<div class="form-group"><label>Status *</label>', '''<div class="form-group"><label>Position</label><select name="position"><option value="">Not assigned</option><?php foreach(aper_positions() as $p):?><option value="<?=adir_h($p)?>" <?=$fieldValue('position')===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select></div>
            <div class="form-group"><label>Job Assignment</label><select name="job_assignment"><option value="">Not assigned</option><?php foreach(aper_jobs() as $k=>$j):?><option value="<?=adir_h($k)?>" <?=$fieldValue('job_assignment')===$k?'selected':''?>><?=adir_h($j['position'].' · '.$j['label'])?></option><?php endforeach;?></select></div>
            <div class="form-group"><label>Status *</label>''')
 s=s.replace('<label>Status</label><select name="status">','<label>Status</label><select name="status">')
 # Import preview shows assignment + remarks in the existing details column.
 s=s.replace("$d = $r['data']; ?>", "$d = $r['data']; $r['notes'][]='Position: '.($d['position']?:'keep existing / not assigned').'; Job Assignment: '.(aper_jobs()[$d['job_assignment']]['label']??'keep existing / not assigned').'; Remarks: '.($d['status_remarks']?:'keep existing'); ?>")
 s=s.replace('href="audit_directory.php">Cancel</a>', 'href="audit_directory.php?view=list">Cancel</a>')
 s=s.replace('<script src="assets/dorm.js?v=2.623" defer></script>', '''<script type="application/json" id="personnelJobs"><?=json_encode(aper_jobs(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
<script src="assets/dorm.js?v=2.623" defer></script>
<script src="assets/dashboard_prefs.js?v=2.675" defer></script>
<script src="assets/audit_personnel.js?v=2.688" defer></script>
<?php if($view==='dashboard'):?><script src="assets/dashboard_report_export.js?v=2.687" defer></script><?php endif;?>''')
 target='/* ---------------------------------------------------------------- page data */'
 s=rep(s,target,'''// V2.688: full Directory export, no account creation and no list-limit truncation.
if($view==='export') {
    adir_log($conn,'EXPORT','AUDIT DIRECTORY','Exported Directory CSV.');
    header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="Audit_Directory.csv"');header('Cache-Control: no-store');
    $out=fopen('php://output','w');fwrite($out,"\\xEF\\xBB\\xBF");fputcsv($out,array_values(adir_fields()));
    $result=mysqli_query($conn,'SELECT * FROM audit_directory ORDER BY employee_code');
    while($record=mysqli_fetch_assoc($result)) {
        $values=[];foreach(adir_fields() as $field=>$label){$v=(string)($record[$field]??'');if($field==='job_assignment')$v=aper_jobs()[$v]['label']??$v;if(preg_match('/^[=+@-]/',$v))$v="'".$v;$values[]=$v;}fputcsv($out,$values);
    }fclose($out);exit;
}
'''+target)
 return s
edit('audit_directory.php',directory)
def sidebar(s):
 s=s.replace('function_exists("ordesk_is_audit_tc") && ordesk_is_audit_tc()', 'function_exists("ordesk_can_manage_audit_personnel") && ordesk_can_manage_audit_personnel()')
 # Hide catalog entry in custom navigation, use the same dropdown in each applicable branch.
 s=rep(s,'$moduleKey = strtoupper((string)$moduleKey);','$moduleKey = strtoupper((string)$moduleKey);\n            if($moduleKey === "AUDIT_DIRECTORY") continue;')
 import re
 block='''<?php if ($sb_is_audit_tc): ?>
        <!-- patch-v2.688 -->
        <details class="side-dropdown" <?php echo (sb_is_page('audit_directory.php')||sb_is_page('audit_team.php'))?'open':''; ?>>
          <summary><span class="nav-left"><?php echo sb_icon('users'); ?><span class="nav-text">Audit Directory</span></span><span class="chev">&#8964;</span></summary>
          <div class="side-submenu">
            <a href="audit_directory.php" class="<?php echo sb_is_page('audit_directory.php') && ($_GET['view']??'dashboard')==='dashboard'?'active':''; ?>">Dashboard</a>
            <a href="audit_directory.php?view=list" class="<?php echo sb_is_page('audit_directory.php') && ($_GET['view']??'dashboard')!=='dashboard'?'active':''; ?>">Directory</a>
            <a href="audit_team.php" class="<?php echo sb_active('audit_team.php'); ?>">My Audit Team</a>
          </div>
        </details>
        <?php endif; ?>'''
 pattern=r'<\?php if \(\$sb_is_audit_tc\):.*?<\?php endif; \?>'
 s,n=re.subn(pattern,lambda m:block,s,flags=re.S)
 if n!=2:raise ValueError('dropdown blocks '+str(n))
 return s
edit('sidebar.php',sidebar)
edit('helpers/dashboard_report_export.php',lambda s:rep(s,"    if ($module === 'dorm')", "    if ($module === 'audit_directory') return ['overview'];\n    if ($module === 'dorm')"))
edit('dashboard_report_authorize.php',lambda s:rep(s,"$module=$context['module']==='charges'", "$module=$context['module']==='audit_directory'?'AUDIT_DIRECTORY':($context['module']==='charges'").replace(":'ADJUSTMENT_REPORT'));", ":'ADJUSTMENT_REPORT')));"))
edit('dashboard_prefs.php',lambda s:rep(s,"$access = ['adjustment'", "$access = ['audit_directory' => 'AUDIT_DIRECTORY', 'adjustment'"))
