<?php
/* V2.695: one applied dashboard scope, independent server preferences and inspectable durations.
 * V2.707: Charges KPI cards and the Headcount / Movement history model. */
require_once __DIR__.'/dashboard_report_export.php';
$today=adir_today();
$records=$dashboardErrors?[]:adir_filtered_rows($conn,$dashboardScope);
$scopeCounts=array_fill_keys(['ACTIVE','RESIGN','AWOL','TERMINATED','TRANSFER'],0);
$positions=[];foreach(aper_positions()as $p)$positions[$p]=0;$positions['Not Assigned']=0;
foreach($records as $r){if(isset($scopeCounts[$r['status']]))$scopeCounts[$r['status']]++;if($r['status']==='ACTIVE'){$name=trim((string)$r['position'])?:'Not Assigned';$positions[$name]=($positions[$name]??0)+1;}}
$positionRows=[];foreach($positions as $label=>$total)$positionRows[]=['label'=>$label,'total'=>$total];
$duration=adir_duration_details($records,$dashboardState['duration_metric'],$dashboardState['duration_sort'],$today);
$detailView=$dashboardState['detail_view'];
$detailRows=array_values(array_filter($duration['rows'],fn($r)=>$detailView==='all'||($detailView==='included'&&$r['elapsed_days']!==null)||($detailView==='excluded'&&$r['elapsed_days']===null)));
$scopeText=adir_scope_text($dashboardScope);
$metricLabel=$duration['label'];$sortLabel=adir_duration_sorts()[$dashboardState['duration_sort']];
$viewLabel=['summary'=>'Summary','all'=>'All Employees','included'=>'Included Employees','excluded'=>'Excluded Employees'][$detailView];
$ctx=['version'=>1,'module'=>adir_profile()['prefs_key'],'reportTitle'=>adir_profile()['label'].' Directory · Manpower','workspace'=>'overview','workspaceName'=>'Dashboard','generatedBy'=>$_SESSION['full_name']??'Audit User','filters'=>[
 ['label'=>'Position','value'=>$dashboardScope['position']==='__unassigned__'?'Not Assigned':($dashboardScope['position']?:'All Positions')],['label'=>'Date Hired From','value'=>$dashboardScope['hired_from']?:'Any date'],['label'=>'Date Hired To','value'=>$dashboardScope['hired_to']?:'Any date'],['label'=>'As of','value'=>$today],['label'=>'Duration Metric','value'=>$metricLabel],['label'=>'Employee Details','value'=>$viewLabel],['label'=>'Duration Sort','value'=>$sortLabel]],'dataScope'=>$scopeText.'; cross-status Directory headcounts; ACTIVE Position breakdown; '.$metricLabel.' ('.$duration['population'].'); '.$viewLabel.'; '.$sortLabel];
$statusLabels=['ALL'=>'Total Employees','ACTIVE'=>'Active','RESIGN'=>'Resigned','AWOL'=>'AWOL','TERMINATED'=>'Terminated','TRANSFER'=>'Transferred'];
// V2.707: KPI, chart, table and report read one history model.
$historyModel=adir_history_model($conn,$records,$today);
$kpis=[];foreach($statusLabels as $status=>$label)$kpis[]=['label'=>$label,'employees'=>(int)$historyModel['kpi'][$status],'status'=>$status];
$kpiTones=['ALL'=>'total','ACTIVE'=>'employee','RESIGN'=>'other','AWOL'=>'account','TERMINATED'=>'lost','TRANSFER'=>'sr'];
$kpiIcons=['ALL'=>'<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M3.5 19c.7-3.3 2.6-5 5.5-5s4.8 1.7 5.5 5M14 15c2.8-.7 5.2.7 6.5 4"/>','ACTIVE'=>'<circle cx="10" cy="8" r="3.5"/><path d="M3.5 20c.8-3.6 3-5.5 6.5-5.5 1.6 0 2.9.4 4 1.1M15 18l2 2 4-4.5"/>','RESIGN'=>'<path d="M14 4h4a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-4M10 16l-4-4 4-4M6 12h10"/>','AWOL'=>'<path d="M12 3 2.5 20h19zM12 10v5M12 18h.01"/>','TERMINATED'=>'<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>','TRANSFER'=>'<path d="M4 8h13l-3-3M20 16H7l3 3"/>'];
$drillFilters=array_replace(adir_filter_defaults(),array_intersect_key($dashboardScope,['position'=>1,'hired_from'=>1,'hired_to'=>1]));
$positionLinks=[];foreach($positionRows as $r)$positionLinks[$r['label']]=adir_url(adir_list_params(array_replace($drillFilters,['status'=>'ACTIVE','position'=>$r['label']==='Not Assigned'?'__unassigned__':$r['label']])));
$durationColumns=[['key'=>'label','label'=>'Metric'],['key'=>'average','label'=>'Average Elapsed Days','numeric'=>true],['key'=>'included','label'=>'Included Employees','numeric'=>true],['key'=>'excluded','label'=>'Excluded Employees','numeric'=>true],['key'=>'employee_code','label'=>'Employee Code'],['key'=>'name','label'=>'Name'],['key'=>'position','label'=>'Position'],['key'=>'date_hired','label'=>'Date Hired'],['key'=>'event_date','label'=>$duration['event']==='resignation_date'?'Resignation Date':($duration['event']==='transfer_date'?'Transfer Date':'As of')],['key'=>'duration','label'=>'Duration'],['key'=>'elapsed_days','label'=>'Elapsed Days','numeric'=>true],['key'=>'reason','label'=>'Availability']];
$durationSnapshot=['columns'=>$durationColumns,'rows'=>array_merge([['label'=>$metricLabel,'average'=>$duration['average'],'included'=>$duration['included'],'excluded'=>$duration['excluded']]],array_map(fn($r)=>['label'=>$metricLabel]+$r,$detailRows)),'display'=>'total'];
ob_start(); ?>
<div class="dashboard-content personnel-dashboard" data-workspace="overview">
<div class="section-title"><div><h2>Manpower Overview</h2><p class="meta">As of <?=adir_h(adir_date_text($today))?></p></div><button type="button" class="btn btn-primary" data-open-report data-report-entry="overview" <?=$dashboardErrors?'disabled':''?>>Download Report</button></div>
<details class="panel filter-shell directory-dashboard-filter" <?=$dashboardErrors?'open':''?>>
 <summary><span><b>Filters</b><small><?=adir_h($scopeText)?></small></span><span class="filter-summary-action">Show / Hide</span></summary>
 <form method="get"><input type="hidden" name="view" value="dashboard"><input type="hidden" name="dashboard_filters" value="1">
  <?php foreach(['duration_metric','duration_sort','detail_view']as $key):?><input type="hidden" name="<?=$key?>" value="<?=adir_h($dashboardState[$key])?>"><?php endforeach;?>
  <div class="dashboard-filter-grid">
   <div class="form-group"><label for="dashboardPosition">Position</label><select name="position" id="dashboardPosition"><option value="">All Positions</option><option value="__unassigned__" <?=$dashboardState['position']==='__unassigned__'?'selected':''?>>Not Assigned</option><?php foreach(array_diff($positionOptions,['__unassigned__'])as $p):?><option value="<?=adir_h($p)?>" <?=$dashboardState['position']===$p?'selected':''?>><?=adir_h($p)?></option><?php endforeach;?></select></div>
   <div class="form-group"><label for="dashboardHiredFrom">Date Hired From</label><input id="dashboardHiredFrom" type="date" name="hired_from" value="<?=adir_h($dashboardState['hired_from'])?>"></div>
   <div class="form-group"><label for="dashboardHiredTo">Date Hired To</label><input id="dashboardHiredTo" type="date" name="hired_to" value="<?=adir_h($dashboardState['hired_to'])?>"></div>
  </div><div class="dashboard-filter-actions"><button class="btn btn-primary" type="submit">Apply</button><a class="btn btn-light" href="<?=adir_h(adir_profile()['route'])?>?view=dashboard&amp;reset_dashboard=1">Reset</a></div>
 </form>
</details>
<section class="panel kpi-panel approved-kpi-panel ordesk-kpi-panel directory-kpis">
 <div class="adir-kpi-head"><p class="cov-kpi-heading">Current employees · As of <?=adir_h(adir_date_text($today))?></p>
 <details class="cov-options adir-kpi-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for current employees">Graph Options</summary><div class="cov-options-body">
  <label class="cov-type-label">Color preset<select data-kpi-preset><option value="default">ORDESK Default</option><option value="evergreen">Evergreen</option><option value="soft">Soft Professional</option></select></label>
  <div class="adir-color-list"><span>Colors</span><?php foreach($statusLabels as $key=>$label):?><label><input type="color" data-kpi-color="<?=$key?>" aria-label="<?=adir_h($label)?> color"><?=adir_h($label)?></label><?php endforeach;?></div>
  <div class="adir-gfoot"><button type="button" class="btn btn-light" data-kpi-reset>Restore defaults</button><button type="button" class="btn btn-primary" data-kpi-done>Done</button></div>
 </div></details></div>
 <div class="kpi-grid approved-kpi-grid ordesk-kpi-grid">
 <?php foreach($kpis as $k):$share=$historyModel['total']?$k['employees']/$historyModel['total']*100:0;?><article class="kpi <?=$kpiTones[$k['status']]?> ordesk-kpi-card adir-kpi-card" data-kpi-card="<?=$k['status']?>"><span class="kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><?=$kpiIcons[$k['status']]?></svg></span><div><span><?=adir_h($k['label'])?></span><strong><?=number_format($k['employees'])?></strong><small><?=$k['status']==='ALL'?'All statuses':number_format($share,1).'% of total'?><span class="adir-kpi-link"> · <a href="<?=adir_h(adir_url(adir_list_params(array_replace($drillFilters,['status'=>$k['status']]))))?>" aria-label="<?=adir_h('View '.$k['label'].' employees')?>">View list</a></span></small></div></article><?php endforeach;?>
 </div><table hidden data-export-only data-ordesk-table-snapshot="<?=adir_h(json_encode(['columns'=>[['key'=>'label','label'=>'Status'],['key'=>'employees','label'=>'Employees','numeric'=>true]],'rows'=>$kpis,'display'=>'total']))?>"></table>
</section>
<?php include __DIR__.'/audit_directory_insights.php'; ?>
<section class="panel overview-card cov-panel directory-position-card" data-directory-position data-position-model="<?=adir_h(json_encode($historyModel))?>" data-today="<?=$today?>" data-cov-default="bar" data-personnel-label="Position" data-position-links="<?=adir_h(json_encode($positionLinks))?>" data-personnel-snapshot="<?=adir_h(json_encode(['rows'=>array_map(fn($r)=>['label'=>$r['label'],'employees'=>$r['total']],$positionRows)]))?>">
 <div class="panel-head"><div><h2>Active Manpower by Position</h2><p class="sub">Active employees · <?=adir_h($scopeText)?></p></div>
<div class="cov-head-actions"><button class="btn btn-light" type="button" data-position-download>Download Filtered CSV</button>
<details class="cov-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for Active Manpower by Position">Graph Options</summary><div class="cov-options-body">
<?php /* V2.713: the groups below become Graph Options accordions in assets/audit_directory_insights.js (buildOptionSections); [data-cov-reset] stays a direct child of the body. */ ?>
<div data-adir-section="Chart">
<label class="cov-type-label">Chart Type<select data-cov-type><?php foreach(['bar'=>'Bar','horizontal'=>'Horizontal Bar','line'=>'Line','gauge'=>'Semi-donut','table'=>'Table']as $v=>$l):?><option value="<?=$v?>"><?=$l?></option><?php endforeach;?></select></label>
<label class="cov-type-label" data-cov-donut-style-host hidden>Donut style<select data-cov-donut-style><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>
<label class="cov-type-label" data-cov-bar-style-host>Bar style<select data-cov-bar-style aria-label="Bar style for Active Manpower by Position"><option value="extruded" selected>Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>
</div>
<div data-adir-section="Display">
<div class="cov-label-controls"><span>Display</span><div role="group" aria-label="Display"><?php foreach(['total'=>'Total','percent'=>'%','both'=>'Total + %']as $v=>$l):?><button type="button" data-charges-display="<?=$v?>" aria-pressed="<?=$v==='total'?'true':'false'?>"><?=$l?></button><?php endforeach;?></div></div>
</div>
<div data-adir-section="Colors">
<?php /* V2.724: Bar / Line colour each position (filled by assets/audit_directory_insights.js); the single Employees colour stays for Horizontal Bar and Semi-donut. */ ?>
<div class="adir-color-list" data-position-colors><span>Position colors</span></div>
<div class="adir-color-list" data-position-period-color hidden><span>Bar colors</span><label>Employees<input type="color" value="#8054cc" data-charges-color="records"></label></div>
<button type="button" class="adir-color-reset" data-charges-reset-colors>Reset colors</button>
</div>
<div data-adir-section="Sort &amp; Highlight">
<div class="cov-label-controls"><span>Sort</span><div role="group" aria-label="Sort"><?php foreach(['default'=>'Default order','descending'=>'Highest first','ascending'=>'Lowest first']as $v=>$l):?><button type="button" data-cov-sort="<?=$v?>" aria-pressed="<?=$v==='default'?'true':'false'?>"><?=$l?></button><?php endforeach;?></div></div>
<div class="cov-label-controls" data-cov-hi-controls><span>Highlight highest</span><div role="group" aria-label="Highlight highest"><button type="button" data-cov-hi-btn="on" aria-pressed="true">ON</button><button type="button" data-cov-hi-btn="off" aria-pressed="false">OFF</button></div></div>
</div>
<button type="button" class="cov-reset" data-cov-reset>Reset graph</button></div></details></div></div>

 <div class="adir-period-toolbar" data-position-periods></div>
 <div class="cov-chart" data-position-chart role="group" aria-label="Active manpower by Position"></div>
 <nav class="directory-position-links" data-export-only aria-label="View active employees by Position"><?php foreach($positionRows as $r):?><a href="<?=adir_h($positionLinks[$r['label']])?>"><?=adir_h($r['label'])?> <span>(<?=(int)$r['total']?>)</span></a><?php endforeach;?></nav>
 <noscript><table><thead><tr><th>Position</th><th>Total</th></tr></thead><tbody><?php foreach($positionRows as $r):?><tr><td><?=adir_h($r['label'])?></td><td><?=(int)$r['total']?></td></tr><?php endforeach;?></tbody><tfoot><tr><th>Grand total</th><th><?=$scopeCounts['ACTIVE']?></th></tr></tfoot></table></noscript>
 <?php if(!$scopeCounts['ACTIVE']):?><p class="empty">No active employees match these filters.</p><?php endif;?>
</section>
</div>
<?php $ctx['filters']=array_slice($ctx['filters'],0,4);$ctx['dataScope']=$scopeText.'; Headcount = Active at each period end plus those who left within the period; Movement = dated hires and exits in each period; undated changes are listed as No date recorded';echo odr_register_html(ob_get_clean(),$ctx); ?>
