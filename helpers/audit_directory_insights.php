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
<section class="panel directory-tenure-card" data-directory-tenure data-period-model="<?=adir_h(json_encode($historyModel))?>" data-tenure-records="<?=adir_h(json_encode($tenurePayload))?>" data-today="<?=$today?>" data-position-groups="<?=adir_h(json_encode((object)$positionGroups))?>" data-profile-url="<?=adir_h(adir_url(['view'=>'details']))?>">
 <div class="panel-head"><div><h2>Employment Duration</h2><p class="sub">Tenure distribution and employee details</p></div>
  <div class="cov-head-actions"><details class="cov-options adir-tenure-options" data-cov-options-ui="shared"><summary aria-label="Graph Options for Employment Duration">Graph Options</summary><div class="cov-options-body"><div data-tenure-go></div><div class="adir-gfoot"><button class="btn btn-light" type="button" data-tenure-reset>Reset graph</button><button class="btn btn-primary" type="button" data-tenure-done>Done</button></div></div></details><button class="btn btn-light" type="button" data-tenure-download>Download CSV</button></div>
 </div>
 <!-- One control bar: the period controls are mounted here by JS; search + Filters are moved into the same strip. -->
 <div class="adir-period-toolbar adir-tenure-controlbox" data-tenure-periods></div>
 <div class="adir-tenure-bar-end" data-tenure-bar-end><input type="search" data-tenure-setting="search" placeholder="Search name or code" maxlength="80" aria-label="Search employees by name or code"><button type="button" class="adir-tc-btn" data-tenure-filters-toggle aria-expanded="false" aria-controls="adirTenureFilters">Filters<span class="adir-tc-badge" data-tenure-filter-count hidden></span></button></div>
 <div class="adir-tenure-filters" id="adirTenureFilters" data-tenure-filters hidden>
  <div class="adir-tenure-controls">
   <label>Employment Status<select data-tenure-setting="status"><option value="ALL">All Employees</option><?php foreach(adir_status_labels() as $status=>$label):?><option value="<?=$status?>"><?=$label?></option><?php endforeach;?><option value="LEFT">Left (Resigned, AWOL, Terminated)</option></select></label>
   <label>Year hired<select data-tenure-setting="year"><option value="">All Years</option><?php foreach($hireYears as $year):?><option value="<?=$year?>"><?=$year?></option><?php endforeach;?></select></label>
   <div class="adir-tool adir-position-tool" data-tenure-positions></div>
  </div>
  <div class="dashboard-filter-actions"><button class="btn btn-light" type="button" data-tenure-reset-filters>Reset filters</button></div>
 </div>
 <div class="adir-tenure-quick adir-tenure-caption"><p data-tenure-caption aria-live="polite"></p><button type="button" class="adir-tc-btn adir-tc-btn-sm" data-tenure-how-toggle aria-expanded="false" aria-controls="adirTenureHow">How tenure is calculated</button></div>
 <div class="adir-tenure-quick adir-tenure-how" id="adirTenureHow" data-tenure-how hidden></div>
 <?php /* Full scope text: CSV "Filters" column + Download Report subtitle; shown only in report mode. */ ?>
 <p class="sub adir-tenure-scope" data-tenure-summary></p>
 <div class="adir-tenure-bars" data-tenure-chart role="group" aria-label="Tenure distribution"></div>
 <div data-tenure-values></div>
 <div class="adir-tenure-details"><h3>Employee details</h3>
  <div class="adir-tenure-dtools"><p data-tenure-dcaption></p><label>Sort<select data-tenure-setting="sort" aria-label="Sort employee details by"><option value="longest">Longest Employment Duration</option><option value="shortest">Shortest Employment Duration</option><option value="name_asc">Employee Name A&ndash;Z</option><option value="name_desc">Employee Name Z&ndash;A</option></select></label><label>Show<select data-tenure-pagesize aria-label="Employees per page"><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></label></div>
  <div class="adir-tenure-list" data-tenure-list role="region" tabindex="-1" aria-label="Employee details"></div>
  <?php /* Full table (all columns + snapshot) for Download Report only; hidden on screen. */ ?>
  <div class="adir-tenure-table" data-tenure-table aria-hidden="true"></div>
 </div>
 <noscript><p class="empty">Enable JavaScript to filter employment duration and download details.</p></noscript>
</section>
