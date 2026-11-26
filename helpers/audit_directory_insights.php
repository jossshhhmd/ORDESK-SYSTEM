<?php
/* V2.707: the Employee Status Report draws $historyModel (helpers/audit_directory_history.php),
 * the same model as the KPI cards, the period values table, CSV and Download Report. */
$tenurePayload = [];
$hireYears = [];
$tenureLedger = adir_ledger_rows($conn, array_column(adir_unique_people($records), 'id'));
foreach (adir_unique_people($records) as $person) {
    $entry = array_intersect_key($person, array_flip(['id','employee_code','full_name','position','status','date_hired','resignation_date','transfer_date','awol_date','termination_date']));
    $entry['episodes'] = adir_status_episodes($person, $tenureLedger[(int)$person['id']] ?? []);
    $tenurePayload[] = $entry;
    if (adir_status_date($person, 'ACTIVE')) $hireYears[(int)substr($person['date_hired'], 0, 4)] = true;
}
$hireYears = array_keys($hireYears); sort($hireYears);
/* V2.712: Position mixes (e.g. Audit Clerk (All)); map exposed as data-position-groups.
 * V2.713: the Positions checkbox list is built in assets/audit_directory_insights.js from the records and this map. */
$positionGroups = [];
foreach ((array)($historyModel['positions'] ?? []) as $row) if (!empty($row['group'])) $positionGroups[$row['name']] = array_values($row['members']);
?>
<section class="panel overview-card directory-status-card" data-directory-status data-status-model="<?=adir_h(json_encode($historyModel))?>" data-backfill-url="<?=adir_h(adir_profile()['route'])?>?view=backfill">
 <div class="panel-head"><div><h2>Employee Status Report</h2><div class="sub" data-status-summary aria-live="polite"></div></div>
  <div class="cov-head-actions"><button class="btn btn-light" type="button" data-status-download>Download Filtered CSV</button><details class="cov-options adir-status-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for Employee Status Report">Graph Options</summary><div class="cov-options-body"><div data-go></div><div class="adir-gfoot"><button class="btn btn-light" type="button" data-status-reset>Reset graph</button><button class="btn btn-primary" type="button" data-status-done>Done</button></div></div></details></div>
 </div>
 <div class="adir-status-toolbar" data-status-toolbar></div>
 <p class="adir-status-definition" data-status-definition></p>
 <div class="adir-status-box" data-status-chart role="img" aria-label="Employee status chart"></div>
 <p class="adir-availability" data-status-availability hidden></p>
 <div data-status-values></div>
 <noscript><p class="empty">Enable JavaScript to view the employee status report.</p></noscript>
</section>
<section class="panel directory-tenure-card" data-directory-tenure data-period-model="<?=adir_h(json_encode($historyModel))?>" data-tenure-records="<?=adir_h(json_encode($tenurePayload))?>" data-today="<?=$today?>" data-position-groups="<?=adir_h(json_encode((object)$positionGroups))?>">
 <div class="panel-head"><div><h2>Employment Duration</h2><p class="sub">Tenure distribution and employee details</p></div>
  <div class="cov-head-actions"><button class="btn btn-light" type="button" data-tenure-download>Download Filtered CSV</button><details class="cov-options adir-tenure-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for Employment Duration">Graph Options</summary><div class="cov-options-body"><div data-tenure-go></div><div class="adir-gfoot"><button class="btn btn-light" type="button" data-tenure-reset>Reset graph</button><button class="btn btn-primary" type="button" data-tenure-done>Done</button></div></div></details></div>
 </div>
 <div class="adir-period-toolbar" data-tenure-periods></div>
 <div class="adir-tenure-quick"><label class="adir-tenure-search">Search Employee<input type="search" data-tenure-setting="search" placeholder="Employee name or code" maxlength="80"></label></div>
 <details class="filter-shell adir-tenure-filters" data-tenure-filters>
  <summary><span><b>Filters</b><small data-tenure-filter-text></small></span><span class="filter-summary-action">Show / Hide</span></summary>
  <div class="adir-tenure-controls">
   <label>Employment Status<select data-tenure-setting="status"><option value="ALL">All Employees</option><?php foreach(adir_status_labels() as $status=>$label):?><option value="<?=$status?>"><?=$label?></option><?php endforeach;?><option value="LEFT">Left (Resigned, AWOL, Terminated)</option></select></label>
   <label>Year hired<select data-tenure-setting="year"><option value="">All Years</option><?php foreach($hireYears as $year):?><option value="<?=$year?>"><?=$year?></option><?php endforeach;?></select></label>
   <div class="adir-tool adir-position-tool" data-tenure-positions></div>
  </div>
  <div class="dashboard-filter-actions"><button class="btn btn-light" type="button" data-tenure-reset-filters>Reset filters</button></div>
 </details>
 <p class="sub" data-tenure-summary aria-live="polite"></p>
 <div class="adir-tenure-bars" data-tenure-chart role="group" aria-label="Tenure distribution"></div>
 <div data-tenure-values></div>
 <div class="adir-tenure-details"><h3>Employee details</h3><div class="adir-tenure-table" data-tenure-table role="region" tabindex="0" aria-label="Employee details"></div></div>
 <noscript><p class="empty">Enable JavaScript to filter employment duration and download details.</p></noscript>
</section>
