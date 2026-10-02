<?php
/* V2.464: System Admin diagnostics and explicit prepared summaries; no Adjustment record mutations. */
$cli = PHP_SAPI === 'cli';
if ($cli && in_array('--help', $argv, true)) {
    echo "Read-only: php adjustment_performance_check.php [--year=2026]\n";
    echo "One plan: php adjustment_performance_check.php --year=2026 --plan=locations --movement=qty\n";
    echo "Plans: records, monthly, record_types, locations, companies, reasons, adjustment_types, warehouses, sources, monitor_stats, monitor_recent.\n";
    echo "Movement: qty or amount. Plan mode uses plain EXPLAIN; Prepare runs aggregates and saves summaries. No Adjustment records are changed.\n";
    echo "Prepare one default dashboard: php adjustment_performance_check.php --year=2026 --prepare=analysis\n";
    exit(0);
}
// Capture dependency/parse failures before they turn into an empty HTTP 500.
$armCheckPreparationStarted=false;
$armCheckBaseBuffer=ob_get_level();ob_start();
function arm_check_unavailable($stage,$e=null) {
    global $cli,$armCheckBaseBuffer,$armCheckPreparationStarted;
    $class=$e?get_class($e):'Fatal';
    $last=error_get_last();
    $location=$e?basename($e->getFile()).':'.$e->getLine():basename($last['file']??'shutdown').':'.intval($last['line']??0);
    error_log('[ORDESK V2.464 check] stage='.$stage.' class='.$class.' location='.$location);
    while(ob_get_level()>$armCheckBaseBuffer)ob_end_clean();
    $message='Performance Check is unavailable. Check the PHP error log for [ORDESK V2.464 check]. '
        .($armCheckPreparationStarted?'Check prepared status before retrying.':'No preparation was started.');
    if($cli){fwrite(STDERR,$message.PHP_EOL);exit(1);}
    if(!headers_sent()){http_response_code(503);header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: private, no-store');}
    echo '<!doctype html><html><head><meta charset="utf-8"><title>Performance Check unavailable</title></head><body><h1>Performance Check unavailable</h1><p>'.$message.'</p></body></html>';exit;
}
register_shutdown_function(function(){
    $error=error_get_last();
    if($error && in_array($error['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR],true))arm_check_unavailable('fatal');
});
$bootStage='bootstrap';
try {
    require_once __DIR__.'/helpers/bootstrap.php';
    if(!$cli)ordesk_start_session();
    $bootStage='database';require_once __DIR__.'/config/database.php';
    if(!$cli){
        $bootStage='authorization';
        require_once __DIR__.'/helpers/access.php';require_once __DIR__.'/helpers/security.php';require_once __DIR__.'/helpers/admin_user_control.php';
        ordesk_require_module_access('ADJUSTMENT_REPORT','Only System Admin can open Adjustment diagnostics.');
        $admin=strtoupper((string)($_SESSION['role']??''))==='ADMIN'
            || (function_exists('ordesk_admin_mode_active')&&ordesk_admin_mode_active()
                &&function_exists('ordesk_workspace_actor_is_system_admin')&&ordesk_workspace_actor_is_system_admin());
        if(!$admin)ordesk_forbidden('Only System Admin can open Adjustment diagnostics.');
        ordesk_require_module_manage_on_post('ADJUSTMENT_REPORT');require_csrf_for_post();
        if(!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)){http_response_code(405);exit('Use GET or POST.');}
        header('Cache-Control: private, no-store');
        $armCheckCsrfField=csrf_field(); // Persist a newly generated token before releasing the session lock.
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
    }
    // Diagnostics does not need the ledger/report engine or its additional dependencies.
    if(!function_exists('arm_h')){function arm_h($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}}
    if(!function_exists('arm_q')){function arm_q($conn,$value){return "'".mysqli_real_escape_string($conn,(string)$value)."'";}}
    if(!function_exists('arm_rows')){function arm_rows($conn,$sql){
        $r=mysqli_query($conn,$sql);if(!$r)throw new RuntimeException('Database read unavailable.');
        try{$rows=[];while(($row=mysqli_fetch_assoc($r))!==null&&$row!==false)$rows[]=$row;if($row===false)throw new RuntimeException('Database read incomplete.');return $rows;}
        finally{mysqli_free_result($r);}
    }}
    foreach(['adjustment_performance','adjustment_dashboard_summaries','adjustment_monitoring','adjustment_diagnostics','adjustment_dashboard_packs'] as $helper){
        $bootStage='helper:'.$helper;
        $path=__DIR__.'/helpers/'.$helper.'.php';
        if(!is_file($path))throw new RuntimeException('Required helper missing.');
        require_once $path;
    }
} catch(Throwable $e){arm_check_unavailable($bootStage,$e);}
$year = null;
$planKey = null;
$movement = 'qty';
$report = null;
$prepareWorkspace = null;
$prepared = null;
$packStatus = null;
$error = '';
try {
    if ($cli) {
        foreach (array_slice($argv,1) as $argument) {
            if (strpos($argument,'--year=')===0) $year=substr($argument,7);
            elseif (strpos($argument,'--plan=')===0) $planKey=substr($argument,7);
            elseif (strpos($argument,'--movement=')===0) $movement=substr($argument,11);
            elseif (strpos($argument,'--prepare=')===0) $prepareWorkspace=substr($argument,10);
            else throw new InvalidArgumentException('Unknown option. Use --help.');
        }
    } elseif ($_SERVER['REQUEST_METHOD']==='POST') {
        if(!in_array($_POST['action']??'', ['explain','prepare'],true))throw new InvalidArgumentException('Choose a listed action.');
        if($_POST['action']==='prepare')$prepareWorkspace=$_POST['workspace']??'';
        $year=$_POST['year']??null;
        $planKey=$_POST['action']==='explain'?($_POST['query']??''):null;
        $movement=$_POST['movement']??'qty';
    } else {
        $year=$_GET['year']??null;
    }
    if ($year!==null) arm_diag_year($year);
    if(!in_array($movement,['qty','amount'],true))throw new InvalidArgumentException('Choose Quantity or Amount.');
    if($prepareWorkspace!==null){
        if($planKey!==null)throw new InvalidArgumentException('Choose preparation or a query plan separately.');
        $prepareYear=arm_diag_year($year??'');
        arm_pack_selection($prepareYear,$prepareWorkspace);
        $armCheckPreparationStarted=true;
        $prepared=arm_pack_prepare($conn,$prepareYear,$prepareWorkspace);
    }
    $report=arm_diag_collect($conn,$year,$planKey,$movement);
    $packStatus=arm_pack_status($conn,$report['year']);
} catch (Throwable $e) {
    error_log('[ORDESK V2.464 check] stage=action class='.get_class($e).' location='.basename($e->getFile()).':'.$e->getLine());
    $error=$e instanceof InvalidArgumentException || $e instanceof ArmDashboardPackException?$e->getMessage():($prepared!==null?'Dashboard preparation was verified, but diagnostics could not be loaded. Reload the check page.':($prepareWorkspace!==null?'Preparation could not finish. Check storage permissions or retry after writes finish.':'Diagnostics could not be loaded. Check database availability and permissions.'));
    if (!$cli) http_response_code($e instanceof InvalidArgumentException?400:503);
}
if ($cli) {
    if ($error!=='') {fwrite(STDERR,$error.PHP_EOL);exit(1);}
    echo json_encode(['patch'=>'V2.464','php_version'=>PHP_VERSION,'diagnostics'=>$report,
        'prepared'=>$prepared,'prepared_status'=>$packStatus,
        'diagnostic_php_peak_bytes'=>memory_get_peak_usage(true)],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
    exit(0);
}
$labels=arm_diag_labels();
$selectedYear=$report['year']??(is_string($year)&&preg_match('/^(?:20[0-9]{2}|2100)$/D',$year)?intval($year):intval(date('Y')));
$specs=arm_perf_index_specs();
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Adjustment Performance Check</title>
<style>body{font:15px Arial,sans-serif;background:#f3f6fa;color:#183044;margin:0;padding:20px}main{max-width:1050px;margin:auto;background:#fff;padding:24px;border-radius:12px}h1{font-size:24px}h2{font-size:19px;margin-top:28px}table{border-collapse:collapse;width:100%;margin:12px 0}td,th{text-align:left;padding:9px;border-bottom:1px solid #ddd;overflow-wrap:anywhere}.table-wrap{overflow:auto}.note{font-size:13px;color:#526775}.error{padding:12px;background:#fdecec;color:#8a2020}.warning{padding:12px;background:#fff8e6}button,input,select{padding:9px;margin:4px;border:1px solid #b8c8d8;border-radius:6px}button{background:#175da8;color:white;cursor:pointer}.cards{display:flex;flex-wrap:wrap;gap:12px}.cards div{padding:12px;background:#f3f7fc;border-radius:8px}code{font-size:12px}</style></head>
<body><main><h1>Adjustment Performance Check — V2.464</h1>
<p><a href="adjustment_report.php">Adjustment Report</a> · <a href="adjustment_performance_setup.php">Performance Setup</a></p>
<p>Inspect saved summaries and indexes. Preparation runs only when you submit a Prepare action; it saves report summaries and never changes Adjustment records.</p>
<form method="get"><label>Reporting year <input type="number" name="year" min="2000" max="2100" value="<?php echo intval($selectedYear); ?>" required></label><button>Check status</button></form>
<?php if($error!==''): ?><p class="error" role="alert"><?php echo arm_h($error); ?></p><?php endif; ?>
<?php if($prepared!==null): ?><p role="status">Prepared <?php echo arm_h($prepared['workspace']); ?> / <?php echo intval($prepared['year']); ?>: <?php echo number_format($prepared['records']); ?> Posted records verified. Open that dashboard tab to check speed.</p><?php endif; ?>
<?php if($report): ?>
<h2>Prepare detailed dashboards</h2>
<p>Prepare each tab once for this year's default Posted/all-month view. Saved results are shared by Audit users and remain usable until the summary revision changes. After imports or record changes, prepare again. Other filters keep the existing live reporting path. Prepared packs are separate from the expiring cache shown below.</p>
<?php if(!$packStatus['available']): ?><p class="note">Prepared storage is not yet available. The first Prepare action creates only its small summary table.</p><?php endif; ?>
<table><thead><tr><th>Workspace</th><th>Prepared status</th><th>Action</th></tr></thead><tbody>
<?php $packRows=[];foreach($packStatus['rows'] as $row)$packRows[$row['workspace']]=$row;
foreach(['location_company'=>'Location & Company','analysis'=>'Analysis','management'=>'Management'] as $key=>$label):$saved=$packRows[$key]??null; ?>
<tr><td><?php echo arm_h($label); ?></td><td><?php echo !$saved?'Not prepared':(intval($saved['current_pack'])===1?'Current':'Stale — prepare again'); ?><?php if($saved): ?><br><small><?php echo arm_h($saved['prepared_at']); ?></small><?php endif; ?></td>
<td><form method="post"><?php echo $armCheckCsrfField; ?><input type="hidden" name="action" value="prepare"><input type="hidden" name="year" value="<?php echo intval($selectedYear); ?>"><input type="hidden" name="workspace" value="<?php echo arm_h($key); ?>"><button>Prepare <?php echo arm_h($label); ?></button></form></td></tr>
<?php endforeach; ?></tbody></table><p class="note">One preparation at a time. A cold preparation can take as long as the current report. Success is shown only after count and stored-result verification. A missing/stale pack uses existing reporting. Current status here is metadata; normal report reads also validate the stored payload.</p>
<?php foreach($report['issues'] as $issue): ?><p class="warning" role="status"><?php echo arm_h($issue); ?></p><?php endforeach; ?>
<div class="cards"><div>PHP: <b><?php echo arm_h(PHP_VERSION); ?></b></div><div>Database: <b><?php echo arm_h($report['clock']['db_version']??'Unavailable'); ?></b></div><div>Database date: <b><?php echo arm_h($report['clock']['db_date']??'Unavailable'); ?></b></div><div>Summary revision: <b><?php echo arm_h($report['revision']??'Unavailable'); ?></b></div></div>
<h2>Saved summary storage</h2>
<?php if($report['cacheSummary']!==null): ?><p><?php echo number_format(intval($report['cacheSummary']['current_entries'])); ?> current entries / <?php echo number_format(intval($report['cacheSummary']['entries'])); ?> stored entries; <?php echo number_format(intval($report['cacheSummary']['payload_bytes'])); ?> payload bytes.</p><?php else: ?><p>Summary storage unavailable.</p><?php endif; ?>
<p class="note">Current means the cache entry has the inspected revision and has not expired. This does not prove its business totals are correct. Dashboard rows below use the selected year's default Posted filters. Monitoring uses the current database month/all-year recent list.</p>
<div class="table-wrap"><table><thead><tr><th>Summary</th><th>Movement</th><th>Status</th><th>Expires at (DB time)</th><th>Payload bytes</th></tr></thead><tbody>
<?php foreach($report['coverage'] as $key=>$variants): foreach($variants as $variant): ?><tr><td><?php echo arm_h($labels[$key]); ?></td><td><?php echo arm_h($variant['mode']); ?></td><td><?php echo arm_h($variant['status']); ?></td><td><?php echo arm_h($variant['expires_at']??'—'); ?></td><td><?php echo $variant['bytes']===null?'—':number_format(intval($variant['bytes'])); ?></td></tr><?php endforeach; endforeach; ?>
</tbody></table></div><p class="note">Only the Quantity or Amount variant used by your dataset needs a current entry. An unused variant may be Not saved. Missing/expired results can be prepared in setup or on first access. This page reads metadata; it does not load cached report rows or test write permissions.</p>
<h2>Record indexes</h2><p class="note">Coverage checks full-column left prefixes from existing definitions. A matching index is not proof that the optimizer uses it.</p>
<div class="table-wrap"><table><thead><tr><th>Expected index fields</th><th>Definition coverage</th></tr></thead><tbody>
<?php foreach($specs as $columns): ?><tr><td><?php echo arm_h(implode(', ',$columns)); ?></td><td><?php echo $report['indexes']===null?'Unavailable':(arm_perf_has_index($report['indexes'],$columns)?'Present':'Missing'); ?></td></tr><?php endforeach; ?>
<tr><td>updated_at, id — optional recent-order candidate</td><td><?php echo $report['indexes']===null?'Unavailable':(arm_perf_has_index($report['indexes'],['updated_at','id'])?'Present':'Review plan first'); ?></td></tr>
</tbody></table></div>
<h2>Inventory publication</h2><p><?php echo $report['pending']===null?'Status unavailable.':(count($report['pending'])===0?'No known Inventory batch is COMMITTING.':(count($report['pending'])===6?'At least 6':'Up to '.count($report['pending'])).' active Inventory batch(es) found.'); ?></p>
<h2>Inspect one query plan</h2><p>Choose a fixed report query. Plain EXPLAIN shows the database's planned approach; estimated rows and plan request duration are not measured report execution time.</p>
<form method="post"><?php echo $armCheckCsrfField; ?><input type="hidden" name="action" value="explain"><input type="hidden" name="year" value="<?php echo intval($selectedYear); ?>"><select name="query">
<?php foreach($labels as $key=>$label): ?><option value="<?php echo arm_h($key); ?>" <?php echo $planKey===$key?'selected':''; ?>><?php echo arm_h($label); ?></option><?php endforeach; ?></select>
<select name="movement"><option value="qty" <?php echo $movement==='qty'?'selected':''; ?>>Quantity</option><option value="amount" <?php echo $movement==='amount'?'selected':''; ?>>Amount</option></select><button>Inspect selected plan</button></form>
<?php if($report['plan']!==null): $fields=['id','select_type','table','type','possible_keys','key','rows','filtered','Extra']; if(!array_key_exists('select_type',$report['plan'][0]))$fields=array_keys($report['plan'][0]); ?><div class="table-wrap"><table><thead><tr><?php foreach($fields as $field): ?><th><?php echo arm_h($field); ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach($report['plan'] as $row): ?><tr><?php foreach($fields as $field): ?><td><?php echo arm_h($row[$field]??'—'); ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<p class="note">Sorting or a scan in a plan is a candidate for investigation, not an automatic failure. No ANALYZE, index creation or query tuning runs here. Inspect one plan at a time.</p>
<h2>Diagnostic request measurements</h2><div class="table-wrap"><table><thead><tr><th>Check</th><th>Elapsed ms</th></tr></thead><tbody><?php foreach($report['timings'] as $timing): ?><tr><td><?php echo arm_h($timing['check']); ?></td><td><?php echo number_format($timing['ms'],2); ?></td></tr><?php endforeach; ?></tbody></table></div>
<p class="note">This request's PHP peak allocation: <?php echo number_format(memory_get_peak_usage(true)); ?> bytes. This is not total server RAM or dashboard/export memory. For live tab timing use the dashboard request's Server-Timing header.</p>
<?php endif; ?>
</main></body></html>
