<?php
/* V2.707: the Employee Status Report draws $historyModel (helpers/audit_directory_history.php),
 * the same model as the KPI cards, the period values table, CSV and Download Report. */
$tenurePayload = [];
$hireYears = [];
foreach (adir_unique_people($records) as $person) {
    $tenurePayload[] = array_intersect_key($person, array_flip(['id','employee_code','full_name','position','status','date_hired','resignation_date','transfer_date','awol_date','termination_date']));
    if (adir_status_date($person, 'ACTIVE')) $hireYears[(int)substr($person['date_hired'], 0, 4)] = true;
}
$hireYears = array_keys($hireYears); sort($hireYears);
?>
<section class="panel overview-card directory-status-card" data-directory-status data-status-model="<?=adir_h(json_encode($historyModel))?>" data-backfill-url="audit_directory.php?view=backfill">
 <div class="panel-head"><div><h2>Employee Status Report</h2><div class="sub" data-status-summary aria-live="polite"></div></div>
  <div class="cov-head-actions"><details class="cov-options adir-status-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for Employee Status Report">Graph Options</summary><div class="cov-options-body"><div data-go></div><div class="adir-gfoot"><button class="btn btn-light" type="button" data-status-reset>Reset graph</button><button class="btn btn-primary" type="button" data-status-done>Done</button></div></div></details></div>
 </div>
 <div class="adir-status-toolbar" data-status-toolbar></div>
 <p class="adir-status-definition" data-status-definition></p>
 <div class="adir-status-box" data-status-chart role="img" aria-label="Employee status chart"></div>
 <p class="adir-availability" data-status-availability hidden></p>
 <div data-status-values></div>
 <button class="btn btn-light adir-status-csv" type="button" data-status-download>Download Filtered CSV</button>
 <noscript><p class="empty">Enable JavaScript to view the employee status report.</p></noscript>
</section>
<section class="panel directory-tenure-card" data-directory-tenure data-tenure-records="<?=adir_h(json_encode($tenurePayload))?>" data-today="<?=$today?>">
 <div class="panel-head"><div><h2>Employment Duration</h2><p class="sub">Tenure distribution and employee details</p></div><button class="btn btn-light" type="button" data-tenure-download>Download Filtered CSV</button></div>
 <div class="adir-tenure-controls">
  <label>Employment Status<select data-tenure-setting="status"><option value="ALL">All Employees</option><?php foreach(adir_status_labels() as $status=>$label):?><option value="<?=$status?>"><?=$label?></option><?php endforeach;?></select></label>
  <label>Sort By<select data-tenure-setting="sort"><option value="longest">Longest Employment Duration</option><option value="shortest">Shortest Employment Duration</option><option value="name_asc">Employee Name A–Z</option><option value="name_desc">Employee Name Z–A</option></select></label>
  <label>As-of Date<input type="date" data-tenure-setting="asOf" value="<?=$today?>" max="<?=$today?>"></label>
  <label>Position<select data-tenure-setting="position"><option value="">All Positions</option><?php foreach(array_unique(array_map(fn($r)=>$r['position']?:'Not Assigned',$records)) as $p):?><option value="<?=adir_h($p)?>"><?=adir_h($p)?></option><?php endforeach;?></select></label>
  <label>Hire Year<select data-tenure-setting="year"><option value="">All Years</option><?php foreach($hireYears as $year):?><option value="<?=$year?>"><?=$year?></option><?php endforeach;?></select></label>
  <label>Search Employee<input type="search" data-tenure-setting="search" placeholder="Employee name or code" maxlength="80"></label>
 </div>
 <p class="sub" data-tenure-summary aria-live="polite"></p>
 <div class="adir-tenure-bars" data-tenure-chart role="img" aria-label="Tenure distribution"></div>
 <div class="adir-tenure-table" data-tenure-table></div>
 <noscript><p class="empty">Enable JavaScript to filter employment duration and download details.</p></noscript>
</section>
