<?php
/* V2.695: one applied dashboard scope, independent server preferences and inspectable durations. */
require_once __DIR__.'/dashboard_report_export.php';
$today=adir_today();
$records=$dashboardErrors?[]:adir_filtered_rows($conn,$dashboardScope);
$scopeCounts=array_fill_keys(['ACTIVE','RESIGN','AWOL','TRANSFER'],0);
$positions=[];foreach(aper_positions()as $p)$positions[$p]=0;$positions['Not Assigned']=0;
foreach($records as $r){if(isset($scopeCounts[$r['status']]))$scopeCounts[$r['status']]++;if($r['status']==='ACTIVE'){$name=trim((string)$r['position'])?:'Not Assigned';$positions[$name]=($positions[$name]??0)+1;}}
$positionRows=[];foreach($positions as $label=>$total)$positionRows[]=['label'=>$label,'total'=>$total];
$duration=adir_duration_details($records,$dashboardState['duration_metric'],$dashboardState['duration_sort'],$today);
$detailView=$dashboardState['detail_view'];
$detailRows=array_values(array_filter($duration['rows'],fn($r)=>$detailView==='all'||($detailView==='included'&&$r['elapsed_days']!==null)||($detailView==='excluded'&&$r['elapsed_days']===null)));
$scopeText=adir_scope_text($dashboardScope);
$metricLabel=$duration['label'];$sortLabel=adir_duration_sorts()[$dashboardState['duration_sort']];
$viewLabel=['summary'=>'Summary','all'=>'All Employees','included'=>'Included Employees','excluded'=>'Excluded Employees'][$detailView];
$ctx=['version'=>1,'module'=>'audit_directory','reportTitle'=>'Audit Directory · Manpower','workspace'=>'overview','workspaceName'=>'Dashboard','generatedBy'=>$_SESSION['full_name']??'Audit User','filters'=>[
 ['label'=>'Position','value'=>$dashboardScope['position']==='__unassigned__'?'Not Assigned':($dashboardScope['position']?:'All Positions')],['label'=>'Date Hired From','value'=>$dashboardScope['hired_from']?:'Any date'],['label'=>'Date Hired To','value'=>$dashboardScope['hired_to']?:'Any date'],['label'=>'As of','value'=>$today],['label'=>'Duration Metric','value'=>$metricLabel],['label'=>'Employee Details','value'=>$viewLabel],['label'=>'Duration Sort','value'=>$sortLabel]],'dataScope'=>$scopeText.'; cross-status Directory headcounts; ACTIVE Position breakdown; '.$metricLabel.' ('.$duration['population'].'); '.$viewLabel.'; '.$sortLabel];
$statusLabels=['ALL'=>'Total Employees','ACTIVE'=>'Active','RESIGN'=>'Resigned','AWOL'=>'AWOL','TRANSFER'=>'Transferred'];
$kpis=[];foreach($statusLabels as $status=>$label)$kpis[]=['label'=>$label,'employees'=>$status==='ALL'?array_sum($scopeCounts):$scopeCounts[$status],'status'=>$status];
$drillFilters=array_replace(adir_filter_defaults(),array_intersect_key($dashboardScope,['position'=>1,'hired_from'=>1,'hired_to'=>1]));
$model=['snapshot'=>true,'rows'=>array_map(fn($r)=>['label'=>$r['label'],'records'=>(int)$r['total']],$positionRows),'current'=>'Current employees','compare'=>false,'series'=>[['id'=>'snapshot','label'=>'Current employees','scope'=>'Current employees','prefix'=>'']]];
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
  </div><div class="dashboard-filter-actions"><button class="btn btn-primary" type="submit">Apply</button><a class="btn btn-light" href="audit_directory.php?view=dashboard&amp;reset_dashboard=1">Reset</a></div>
 </form>
</details>
<section class="panel ordesk-kpi-panel approved-kpi-panel directory-kpis"><h2>Manpower Summary</h2><div class="ordesk-kpi-grid approved-kpi-grid" data-label-plain>
 <?php foreach($kpis as $k):?><a class="ordesk-kpi-card directory-kpi directory-kpi-<?=strtolower($k['status'])?>" href="<?=adir_h(adir_url(adir_list_params(array_replace($drillFilters,['status'=>$k['status']]))))?>" aria-label="<?=adir_h($k['label'].': '.number_format($k['employees']).'. View employees.')?>"><span class="kpi-icon" aria-hidden="true"><?=sb_icon('users')?></span><div><span><?=adir_h($k['label'])?></span><strong><?=number_format($k['employees'])?></strong></div></a><?php endforeach;?>
 </div><table hidden data-export-only data-ordesk-table-snapshot="<?=adir_h(json_encode(['columns'=>[['key'=>'label','label'=>'Status'],['key'=>'employees','label'=>'Employees','numeric'=>true]],'rows'=>$kpis,'display'=>'total']))?>"></table>
</section>
<section class="panel overview-card cov-panel approved-trend-panel directory-position-card" data-directory-position data-charges-panel="personnel-positions" data-cov-default="horizontal" data-personnel-label="Position" data-position-links="<?=adir_h(json_encode($positionLinks))?>" data-personnel-snapshot="<?=adir_h(json_encode(['rows'=>array_map(fn($r)=>['label'=>$r['label'],'employees'=>$r['total']],$positionRows)]))?>">
 <div class="panel-head"><div><h2>Active Manpower by Position</h2><p class="sub">Active employees · <?=adir_h($scopeText)?></p></div>
<details class="cov-options" data-cov-options-ui="shared"><summary>Graph Options</summary><div class="cov-options-body">
<label class="cov-type-label">Chart Type<select data-cov-type><?php foreach(['bar'=>'Bar','horizontal'=>'Horizontal Bar','line'=>'Line','gauge'=>'Semi-donut','table'=>'Table']as $v=>$l):?><option value="<?=$v?>"><?=$l?></option><?php endforeach;?></select></label>
<label class="cov-type-label" data-cov-bar-style-host>Bar style<select data-cov-bar-style><option value="extruded">Extruded 3D</option><option value="deep">Deep block 3D</option><option value="floor">Floor grid 3D</option><option value="flat">Flat</option></select></label>
<label class="cov-type-label" data-cov-donut-style-host hidden>Donut style<select data-cov-donut-style><option value="tilt">Tilted 3D</option><option value="face">Face-on 3D</option><option value="deep">Deep block + floor 3D</option><option value="flat">Flat</option></select></label>
<div class="cov-label-controls"><span>Display</span><div role="group" aria-label="Display"><?php foreach(['total'=>'Total','percent'=>'%','both'=>'Total + %']as $v=>$l):?><button type="button" data-charges-display="<?=$v?>" aria-pressed="<?=$v==='total'?'true':'false'?>"><?=$l?></button><?php endforeach;?></div></div>
<div class="cov-label-controls"><span>Sort</span><div role="group" aria-label="Sort"><?php foreach(['default'=>'Default order','descending'=>'Highest first','ascending'=>'Lowest first']as $v=>$l):?><button type="button" data-cov-sort="<?=$v?>" aria-pressed="<?=$v==='default'?'true':'false'?>"><?=$l?></button><?php endforeach;?></div></div>
<div class="cov-label-controls" data-cov-hi-controls><span>Highlight highest</span><div role="group" aria-label="Highlight highest"><button type="button" data-cov-hi-btn="on" aria-pressed="true">ON</button><button type="button" data-cov-hi-btn="off" aria-pressed="false">OFF</button></div></div>
<details class="charges-colors"><summary>Colors</summary><div class="charges-color-popover"><label>Employees<input type="color" value="#8054cc" data-charges-color="records"></label><button type="button" data-charges-reset-colors>Reset colors</button></div></details>
<button type="button" class="cov-reset" data-cov-reset>Reset graph</button></div></details></div>

 <div class="cov-chart" data-cov-chart="<?=adir_h(json_encode($model))?>" data-cov-id="personnel-positions"><div class="cov-legend"></div><div data-cov-rows></div></div>
 <nav class="directory-position-links" data-export-only aria-label="View active employees by Position"><?php foreach($positionRows as $r):?><a href="<?=adir_h($positionLinks[$r['label']])?>"><?=adir_h($r['label'])?> <span>(<?=(int)$r['total']?>)</span></a><?php endforeach;?></nav>
 <noscript><table><thead><tr><th>Position</th><th>Total</th></tr></thead><tbody><?php foreach($positionRows as $r):?><tr><td><?=adir_h($r['label'])?></td><td><?=(int)$r['total']?></td></tr><?php endforeach;?></tbody><tfoot><tr><th>Grand total</th><th><?=$scopeCounts['ACTIVE']?></th></tr></tfoot></table></noscript>
 <?php if(!$scopeCounts['ACTIVE']):?><p class="empty">No active employees match these filters.</p><?php endif;?>
</section>
<section class="panel directory-duration-summary <?=$detailView==='summary'?'approved-kpi-panel':''?>">
 <div class="panel-head"><div><h2>Employment Duration</h2><p class="sub"><?=adir_h($metricLabel)?> · <?=adir_h($scopeText)?> · As of <?=adir_h(adir_date_text($today))?></p></div></div>
 <form method="get" class="directory-duration-controls"><input type="hidden" name="view" value="dashboard"><input type="hidden" name="dashboard_filters" value="1">
  <?php foreach(['position','hired_from','hired_to']as $key):?><input type="hidden" name="<?=$key?>" value="<?=adir_h($dashboardState[$key])?>"><?php endforeach;?>
  <div class="form-group"><label for="durationMetric">Metric</label><select name="duration_metric" id="durationMetric"><?php foreach(adir_metric_options()as $value=>$spec):?><option value="<?=$value?>" <?=$dashboardState['duration_metric']===$value?'selected':''?>><?=adir_h($spec[0])?></option><?php endforeach;?></select></div>
  <div class="form-group"><label for="durationSort">Sort By</label><select name="duration_sort" id="durationSort" data-dashboard-sort><?php foreach(adir_duration_sorts()as $value=>$label):?><option value="<?=$value?>" <?=$dashboardState['duration_sort']===$value?'selected':''?>><?=adir_h($label)?></option><?php endforeach;?></select></div>
  <div class="form-group"><label for="durationDetails">Employee Details</label><select name="detail_view" id="durationDetails"><?php foreach(['summary'=>'Summary','all'=>'All Employees','included'=>'Included Employees','excluded'=>'Excluded Employees']as $value=>$label):?><option value="<?=$value?>" <?=$detailView===$value?'selected':''?>><?=$label?></option><?php endforeach;?></select></div>
  <button class="btn btn-primary" type="submit">Apply</button>
 </form>
 <div class="directory-duration-stats approved-kpi-grid">
  <div class="ordesk-kpi-card"><div><span>Average Elapsed Days</span><strong><?=$duration['average']===null?'Not available':number_format($duration['average'],1)?></strong></div></div>
  <a class="ordesk-kpi-card" href="<?=adir_h(adir_dashboard_url($dashboardState,['detail_view'=>'included']))?>#durationEmployeeDetails"><div><span>Included Employees</span><strong><?=number_format($duration['included'])?></strong></div></a>
  <a class="ordesk-kpi-card" href="<?=adir_h(adir_dashboard_url($dashboardState,['detail_view'=>'excluded']))?>#durationEmployeeDetails"><div><span>Missing / Invalid Dates</span><strong><?=number_format($duration['excluded'])?></strong></div></a>
 </div>
 <p class="sub directory-duration-caption"><?=adir_h($viewLabel)?> · <?=adir_h($sortLabel)?> · <?=adir_h(['ACTIVE'=>'Active','RESIGN'=>'Resigned','TRANSFER'=>'Transferred'][$duration['population']])?></p>
 <table hidden data-export-only data-ordesk-table-snapshot="<?=adir_h(json_encode($durationSnapshot))?>"></table>
 <?php if($detailView!=='summary'):?>
 <div id="durationEmployeeDetails" tabindex="-1"><h3><?=adir_h($viewLabel)?> (<?=count($detailRows)?>)</h3>
 <?php if(!$detailRows):?><p class="empty">No employees in this view.</p><?php else:?>
 <div class="directory-table-shell"><table class="directory-duration-table"><thead><tr><th>Employee Code</th><th>Name</th><th>Position</th><th>Date Hired</th><th><?=$duration['event']==='resignation_date'?'Resignation Date':($duration['event']==='transfer_date'?'Transfer Date':'As of')?></th><th>Duration</th></tr></thead><tbody>
 <?php foreach($detailRows as $r):?><tr><td data-label="Employee Code"><?=adir_h($r['employee_code'])?></td><td data-label="Name"><?=adir_h($r['name'])?></td><td data-label="Position"><?=adir_h($r['position'])?></td><td data-label="Date Hired"><?=adir_h($r['date_hired'])?></td><td data-label="<?=$duration['event']==='resignation_date'?'Resignation Date':($duration['event']==='transfer_date'?'Transfer Date':'As of')?>"><?=adir_h($r['event_date'])?></td><td data-label="Duration"><?=adir_h($r['duration'])?><?php if($r['elapsed_days']===null):?><span class="directory-secondary"><?=adir_h($r['reason'])?></span><?php endif;?></td></tr><?php endforeach;?>
 </tbody></table></div><?php endif;?></div><?php endif;?>
</section></div>
<?php echo odr_register_html(ob_get_clean(),$ctx); ?>
