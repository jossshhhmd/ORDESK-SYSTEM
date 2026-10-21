<?php
/* V2.688: employee counts only; no joins to accounts or Job Assignments. */
require_once __DIR__.'/dashboard_report_export.php';
$positionRows=aper_query($conn,"SELECT COALESCE(NULLIF(position,''),'Hindi pa assigned') label,COUNT(*) total FROM audit_directory WHERE status='ACTIVE' GROUP BY position ORDER BY total DESC,label");
$dashboardData=['positions'=>$positionRows,'statuses'=>array_map(fn($s)=>['label'=>$s,'total'=>$counts[$s]??0],['ACTIVE','RESIGN','AWOL','TRANSFER'])];
$ctx=['version'=>1,'module'=>'audit_directory','reportTitle'=>'Audit Directory · Manpower','workspace'=>'overview','workspaceName'=>'Dashboard','generatedBy'=>$_SESSION['full_name']??'Audit User','filters'=>[['label'=>'Scope','value'=>'All Directory employees; Active manpower by Position']],'dataScope'=>'One count per Directory employee, independent of login accounts and assignments.'];
ob_start(); ?>
<div class="dashboard-content personnel-dashboard">
<div class="section-title"><div><h2>Manpower Dashboard</h2><p class="meta">Directory employee records ang basehan; kasama ang walang ORDESK account.</p></div><button type="button" class="btn btn-primary" data-open-report data-report-entry="overview">Download Report</button></div>
<details class="panel"><summary>Scope and filters</summary><p>Lahat ng Directory employment status ay nasa summary. ACTIVE employees lang ang Position breakdown. <a href="audit_directory.php?view=list">Buksan ang Directory filters</a>.</p></details>
<section class="panel adjustment-kpi-panel"><h2>Manpower Summary</h2><div class="personnel-kpis adjustment-kpi-grid" data-label-plain>
<?php foreach(['Active Manpower'=>'ACTIVE','ACTIVE'=>'ACTIVE','RESIGN'=>'RESIGN','AWOL'=>'AWOL','TRANSFER'=>'TRANSFER'] as $label=>$status):?><article class="personnel-kpi adjustment-kpi"><div><span><?=adir_h($label)?></span><strong><?=number_format($counts[$status]??0)?></strong><small><?=$label==='Active Manpower'?'Directory employees':'Employment status'?></small></div></article><?php endforeach;?></div><p class="meta">Active Manpower at ACTIVE ay parehong bilang; hindi sila pinagsasama.</p></section>
<?php foreach(['positions'=>'Active Manpower per Position','statuses'=>'Employment Status Breakdown'] as $key=>$title):?>
<section class="panel" data-personnel-panel="<?=$key?>"><div class="section-title"><h2><?=adir_h($title)?></h2></div><details><summary>Graph Options</summary><div class="personnel-options">
<label>Chart type <select data-personnel-option="type"><option value="bar">Bar</option><option value="horizontal">Horizontal Bar</option><option value="line">Line</option><option value="gauge">Semi-donut</option><option value="table">Table</option></select></label>
<label>Order <select data-personnel-option="order"><option value="desc">Highest first</option><option value="asc">Lowest first</option><option value="name">Name</option></select></label>
<label>Color <input type="color" data-personnel-option="color" value="#4c80df"></label><button class="btn btn-light" type="button" data-personnel-reset>Reset to default</button></div></details>
<div data-personnel-plot></div><div class="table-wrap" data-personnel-table><table><thead><tr><th><?=$key==='positions'?'Position':'Status'?></th><th>Total</th></tr></thead><tbody><?php foreach($dashboardData[$key] as $r):?><tr><td><?=adir_h($r['label'])?></td><td><?=(int)$r['total']?></td></tr><?php endforeach;?></tbody><tfoot><tr><th>Total</th><th><?=array_sum(array_column($dashboardData[$key],'total'))?></th></tr></tfoot></table></div>
<?php if(!$dashboardData[$key]||array_sum(array_column($dashboardData[$key],'total'))===0):?><p class="empty">Wala pang Audit personnel. Mag-add o mag-import sa Audit Directory.</p><?php endif;?></section><?php endforeach;?></div>
<?php echo odr_register_html(ob_get_clean(),$ctx);?>
<script type="application/json" id="personnelDashboardData"><?=json_encode($dashboardData,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?></script>
