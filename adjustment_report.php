<?php
/* PATCH V2 478: Separate period Qty/SKU labels; preserve existing source totals and summaries. */
/* PATCH V2 477: Overview cleanup — remove record clutter and move % beside movement values. */
/* PATCH V2 475: Remove duplicate Overview display control and add Total SKU to Adjustment Summary buckets. */
/* PATCH V2 471: Company/Category dashboards and prepared Year/Quarter checkboxes. */
/* PATCH V2 470: Overview Reason/Adjustment Type charts from current Analysis summaries. */
/* PATCH V2 469: Dashboard filter display labels only; retains V2.468 prepared reads. */
/* PATCH V2 468: Prepared Overview/Trends on first full Dashboard access. */
/* PATCH V2 467: Prepared Monitoring read path and Admin load details. */
/* PATCH V2 466: Narrow Monitoring recent query, explicit setup link and stage timings. */
/* PATCH V2 464: Use prepared revision-bound summaries on default detailed dashboards. */
/* PATCH V2 463: Narrow available-year reads, reuse first-open results, Admin check link and stage timings. */
/* PATCH V2 461: Cache Monitoring summaries/recent entries; retains V2.454-V2.460 improvements. */
$armTabRequestStarted = microtime(true);
$armOpenLastMark = $armTabRequestStarted;
$armOpenTimings = [];
function arm_open_mark($label) {
    global $armOpenLastMark, $armOpenTimings;
    $now = microtime(true);
    $armOpenTimings[$label] = round(($now-$armOpenLastMark)*1000, 2);
    $armOpenLastMark = $now;
}
/* PATCH V2 453: Stability rollback — remove V2.445–V2.452 detailed cache state machine and restore proven V2.443 large-dataset safe-load behavior. */
/* PATCH V2 443: Large-dataset safe-load performance for Adjustment Report. */
/* PATCH V2 438: Inventory quantity movement dashboard for quantity-only ledgers. */
/* PATCH V2 437: Resumable chunked Inventory import to prevent web-server timeouts. */
/* PATCH V2 436: Deployment-safe hotfix for Inventory Adjustment helper loading. */
/* PATCH V2 435: Clean-slate Inventory Adjustment / Inventory Worksheet import and record visibility. */
/* PATCH V2 433: Adjustment Report Dashboard aligned to the Charges Monitoring workspace pattern. */
/* PATCH V2 432: Adjustment Report Dashboard quarter filtering. */
/* PATCH V2 378: Audit Adjustment Report / Monitoring module. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
arm_open_mark('session');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/upload.php';
require_once __DIR__ . '/helpers/adjustment_report.php';
require_once __DIR__ . '/helpers/adjustment_dashboard_summaries.php';
require_once __DIR__ . '/helpers/adjustment_dashboard_packs.php';
require_once __DIR__ . '/helpers/adjustment_tabs.php';
require_once __DIR__ . '/helpers/adjustment_download_report.php';
require_once __DIR__ . '/helpers/adjustment_dimensions.php';

$inventoryLedgerHelperPath = __DIR__ . '/helpers/adjustment_inventory_ledger.php';

if (!is_file($inventoryLedgerHelperPath)) {
    error_log(
        'ORDESK Adjustment Report deployment error: missing helper file at '
        . $inventoryLedgerHelperPath
    );

    http_response_code(500);
    exit(
        'ORDESK deployment incomplete: missing '
        . 'helpers/adjustment_inventory_ledger.php.'
    );
}

require_once $inventoryLedgerHelperPath;
require_once __DIR__ . '/helpers/admin_user_control.php';

ordesk_require_module_access('ADJUSTMENT_REPORT', 'Only Audit and System Admin accounts can open Adjustment Report.');
ordesk_require_module_manage_on_post('ADJUSTMENT_REPORT');
require_csrf_for_post();

$userId = intval($_SESSION['user_id'] ?? 0);
$userEmail = trim((string)($_SESSION['email'] ?? ''));
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
$isAudit = ($role === 'ADMIN') || (in_array($role, ['STAFF','MANAGER'], true) && $department === 'AUDIT');
if (!$isAudit) ordesk_forbidden('Only Audit and System Admin accounts can open Adjustment Report.');
$isSystemAdminActor = ($role === 'ADMIN') || (function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active() && function_exists('ordesk_workspace_actor_is_system_admin') && ordesk_workspace_actor_is_system_admin());

// V2.443: Never run schema/index maintenance on every page load.
// With hundreds of thousands of Adjustment rows, an ALTER/INDEX retry can hold
// the request long enough to trigger a reverse-proxy timeout. Only initialize
// when the required tables/Inventory columns are actually missing.
try {
    $adjustmentSchemaReady = arm_table_exists($conn, 'audit_adjustment_records')
        && arm_table_exists($conn, 'audit_adjustment_import_batches')
        && arm_table_exists($conn, 'audit_adjustment_import_rows')
        && ail_column_exists($conn, 'audit_adjustment_records', 'source_record_type')
        && ail_column_exists($conn, 'audit_adjustment_records', 'document_number')
        && ail_column_exists($conn, 'audit_adjustment_records', 'item_code')
        && ail_column_exists($conn, 'audit_adjustment_records', 'category_1');

    if (!$adjustmentSchemaReady) {
        arm_ensure_schema($conn);
        ail_ensure_schema($conn);
    }
} catch (Throwable $e) {
    http_response_code(500);
    exit(
        ordesk_is_production()
            ? 'Unable to initialize Adjustment Report.'
            : arm_h($e->getMessage())
    );
}

arm_open_mark('access_schema');

function arm_flash($type,$message){$_SESSION['arm_flash_'.$type]=(string)$message;}
function arm_take_flash($type){$k='arm_flash_'.$type;$m=(string)($_SESSION[$k]??'');unset($_SESSION[$k]);return$m;}
function arm_redirect($params=[]){global $conn;arm_perf_finish_write($conn);$u='adjustment_report.php';if($params)$u.='?'.http_build_query($params);header('Location: '.$u);exit;}
function arm_snapshot($row){return is_array($row)?json_encode($row,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;}

function arm_dashboard_movement_value($value, $quantityMode)
{
    return $quantityMode
        ? arm_num($value)
        : arm_money($value);
}
function arm_get_record($conn,$id){$id=intval($id);$r=arm_rows($conn,"SELECT r.* FROM audit_adjustment_records r WHERE r.id={$id} AND ".arm_perf_visibility_sql()." LIMIT 1");return$r[0]??null;}
function arm_filter_values($raw,$canon=true){if($raw===null||$raw==='')return[];if(!is_array($raw))$raw=[$raw];$out=[];foreach($raw as $v){if(is_array($v))continue;$v=trim((string)$v);if($v==='')continue;$v=$canon?arm_canon($v):$v;if($v!=='')$out[]=$v;}return array_values(array_unique($out));}
function arm_filter_in_sql($conn,$column,$values){$values=array_values(array_filter((array)$values,function($v){return $v!==''&&$v!==null;}));if(!$values)return'';$quoted=[];foreach($values as $v)$quoted[]=is_int($v)||ctype_digit((string)$v)?(string)intval($v):arm_q($conn,$v);return $column.' IN ('.implode(',',$quoted).')';}
function arm_filter_summary($options,$selected,$allLabel,$plural){$selected=array_map('strval',(array)$selected);if(!$selected||count($selected)>=count($options))return$allLabel;$labels=[];foreach($options as $k=>$label)if(in_array((string)$k,$selected,true))$labels[]=$label;if(count($labels)<=2)return implode(', ',$labels);return count($labels).' '.$plural.' Selected';}
function arm_quarter_months($quarter){$quarter=intval($quarter);if($quarter<1||$quarter>4)return[];$start=(($quarter-1)*3)+1;return[$start,$start+1,$start+2];}
function arm_multiselect($name,$label,$options,$selected,$allLabel,$plural,$search=''){ $summary=arm_filter_summary($options,$selected,$allLabel,$plural);$sel=array_fill_keys(array_map('strval',(array)$selected),true);$allChecked=count($options)>0&&count($sel)===count($options);echo '<div class="form-group ms-field" data-filter-name="'.arm_h($name).'" data-all-label="'.arm_h($allLabel).'" data-plural="'.arm_h($plural).'"><label>'.arm_h($label).'</label><div class="ms-wrap"><button type="button" class="ms-trigger"><span class="ms-summary">'.arm_h($summary).'</span><span>⌄</span></button><div class="ms-menu">';if($search!=='')echo '<input class="ms-search" type="search" placeholder="'.arm_h($search).'">';echo '<label class="ms-option ms-select-all"><input type="checkbox" data-select-all '.($allChecked?'checked':'').'><span>Select All</span></label><div class="ms-options">';foreach($options as $value=>$text){$key=(string)$value;echo '<label class="ms-option ms-value" data-search="'.arm_h(strtolower((string)$text)).'"><input type="checkbox" name="'.arm_h($name).'[]" value="'.arm_h($key).'" '.(isset($sel[$key])?'checked':'').'><span>'.arm_h($text).'</span></label>'; }echo '</div><div class="ms-empty" hidden>No matching options.</div></div></div></div>'; }
function arm_filter_state($conn)
{
    $year = intval($_GET['year'] ?? 0);
    $month = intval($_GET['month'] ?? 0);
    $quarter = intval($_GET['quarter'] ?? 0);

    if ($quarter < 1 || $quarter > 4) {
        $quarter = 0;
    }

    $company = arm_canon($_GET['company'] ?? '');
    $location = arm_canon($_GET['location'] ?? '');
    $warehouse = arm_canon($_GET['warehouse'] ?? '');
    $reason = arm_canon($_GET['reason'] ?? '');
    $type = arm_canon($_GET['type'] ?? '');
    $source = arm_canon($_GET['source'] ?? '');
    $recordType = arm_canon($_GET['record_type'] ?? '');
    $status = arm_canon($_GET['status'] ?? '');
    $quality = arm_canon($_GET['quality'] ?? '');
    $search = trim((string) ($_GET['q'] ?? ''));
    $searchMode = arm_perf_search_mode($_GET['search_mode'] ?? 'code');

    $months = array_values(
        array_filter(
            array_map(
                'intval',
                arm_filter_values($_GET['months'] ?? [], false)
            ),
            function ($value) {
                return ($value >= 1 && $value <= 12) || $value === -1;
            }
        )
    );

    if (!$months && $month !== 0) {
        $months = [$month];
    }

    // V432: Quarter is the parent reporting period. If a selected month falls outside
    // the quarter, discard that conflicting month instead of returning a misleading
    // empty dashboard. No remaining month selection means the whole quarter.
    if ($quarter) {
        $allowedQuarterMonths = arm_quarter_months($quarter);
        $months = array_values(
            array_filter(
                $months,
                function ($selectedMonth) use ($allowedQuarterMonths) {
                    return in_array(
                        intval($selectedMonth),
                        $allowedQuarterMonths,
                        true
                    );
                }
            )
        );
    }

    $companies = array_values(
        array_filter(
            arm_filter_values($_GET['companies'] ?? []),
            function ($value) {
                return in_array($value, ['SW', 'OCAMPOS'], true);
            }
        )
    );

    if (!$companies && in_array($company, ['SW', 'OCAMPOS'], true)) {
        $companies = [$company];
    }

    $locations = arm_filter_values($_GET['locations'] ?? []);
    if (!$locations && $location !== '') {
        $locations = [$location];
    }

    $warehouses = arm_filter_values($_GET['warehouses'] ?? []);
    if (!$warehouses && $warehouse !== '') {
        $warehouses = [$warehouse];
    }

    $reasons = arm_filter_values($_GET['reasons'] ?? []);
    if (!$reasons && $reason !== '') {
        $reasons = [$reason];
    }

    $types = arm_filter_values($_GET['types'] ?? []);
    if (!$types && $type !== '') {
        $types = [$type];
    }

    $sources = array_values(
        array_filter(
            arm_filter_values($_GET['sources'] ?? []),
            function ($value) {
                return in_array(
                    $value,
                    ['EXCEL_IMPORT', 'SYSTEM_ENTRY', 'BULK_ENTRY'],
                    true
                );
            }
        )
    );

    if (
        !$sources
        && in_array($source, ['EXCEL_IMPORT', 'SYSTEM_ENTRY', 'BULK_ENTRY'], true)
    ) {
        $sources = [$source];
    }

    $recordTypes = arm_filter_values($_GET['record_types'] ?? []);
    if (!$recordTypes && $recordType !== '') {
        $recordTypes = [$recordType];
    }

    $where = ['1=1'];

    if ($year >= 2000 && $year <= 2100) {
        $where[] = 'r.report_year=' . $year;
    }

    if ($quarter) {
        $quarterMonths = arm_quarter_months($quarter);
        $where[] = 'r.report_month BETWEEN '
            . intval($quarterMonths[0])
            . ' AND '
            . intval($quarterMonths[2]);
    }

    if ($months) {
        $mappedMonths = [];
        $hasUnmapped = false;

        foreach ($months as $selectedMonth) {
            if ($selectedMonth === -1) {
                $hasUnmapped = true;
            } else {
                $mappedMonths[] = $selectedMonth;
            }
        }

        $monthConditions = [];

        if ($mappedMonths) {
            $monthConditions[] = 'r.report_month IN ('
                . implode(',', array_map('intval', $mappedMonths))
                . ')';
        }

        if ($hasUnmapped) {
            $monthConditions[] = 'r.report_month=0';
        }

        if ($monthConditions) {
            $where[] = '(' . implode(' OR ', $monthConditions) . ')';
        }
    }

    $multiSelectFilters = [
        ['r.company', $companies],
        ['r.transacting_location', $locations],
        ['r.warehouse', $warehouses],
        ['r.adjustment_reason', $reasons],
        ['r.adjustment_type', $types],
        ['r.source_type', $sources],
        ['r.source_record_type', $recordTypes],
    ];

    foreach ($multiSelectFilters as $filterSpec) {
        $condition = arm_filter_in_sql(
            $conn,
            $filterSpec[0],
            $filterSpec[1]
        );

        if ($condition !== '') {
            $where[] = $condition;
        }
    }

    if (in_array($status, ['DRAFT', 'POSTED', 'VOIDED'], true)) {
        $where[] = 'r.record_status=' . arm_q($conn, $status);
    }

    if (in_array($quality, ['VALID', 'WARNING', 'UNMAPPED', 'ERROR'], true)) {
        $where[] = 'r.data_quality_status=' . arm_q($conn, $quality);
    }

    if ($search !== '') {
        $where[] = arm_perf_search_sql($conn, $search, $searchMode);
    }

    $where[] = arm_perf_visibility_sql();
    $w = $where;

    return compact(
        'year',
        'month',
        'quarter',
        'company',
        'location',
        'warehouse',
        'reason',
        'type',
        'source',
        'recordType',
        'status',
        'quality',
        'search',
        'searchMode',
        'months',
        'companies',
        'locations',
        'warehouses',
        'reasons',
        'types',
        'sources',
        'recordTypes',
        'w'
    );
}

$view=strtolower(trim((string)($_GET['view']??'dashboard')));
if(!in_array($view,['dashboard','monitoring','records','entry','bulk','import','detail'],true))$view='dashboard';

$armDashboardFragment = isset($_GET['ajax']) && $_GET['ajax'] === 'workspace';
if ($armDashboardFragment) {
    if (!arm_tabs_valid_request($_SERVER['REQUEST_METHOD'], $_GET)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        echo '{"error":"Invalid dashboard tab request."}';
        exit;
    }
    // Authentication/admin-mode checks have finished. This read does not
    // consume flash messages or write session state after closing it.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
}
define('ORDESK_ADJUSTMENT_TAB_VIEW', true);

// Log only slow full dashboard or Monitoring GETs; no query text, user identity or connection details.
$armOpenProfile = !$armDashboardFragment && in_array($view,['dashboard','monitoring'],true)
    && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['export']);
if ($armOpenProfile) {
    register_shutdown_function(function() {
        global $armOpenTimings, $armTabRequestStarted, $view;
        arm_open_mark('render');
        $total = round((microtime(true)-$armTabRequestStarted)*1000, 2);
        if ($total >= 3000) error_log(($view==='monitoring'?'[ORDESK V2.466 monitoring-open] ':'[ORDESK V2.463 dashboard-open] ') . json_encode([
            'total_ms'=>$total, 'stages_ms'=>$armOpenTimings
        ], JSON_UNESCAPED_SLASHES));
    });
}



// V2.454: A revision before and after writes prevents old summaries surviving retries/errors.
$performanceMutationActions = ['save_entry','save_bulk','commit_import','rollback_import',
    'reset_excel_imports','reset_all_adjustments','post_record','void_record'];
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array(trim((string) ($_POST['action'] ?? '')), $performanceMutationActions, true)) {
    arm_perf_invalidate($conn);
    $GLOBALS['arm_perf_mutation_active'] = true;
    register_shutdown_function(function () use ($conn) { arm_perf_finish_write($conn); });
}

/* PATCH V2 437: Short resumable AJAX steps for 1M+ row Inventory workbooks. */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && trim((string) ($_POST['action'] ?? '')) === 'inventory_async_step'
) {
    header('Content-Type: application/json; charset=utf-8');

    // Release the PHP session lock before long workbook/database work so other
    // ORDESK tabs remain usable while this background-style step is running.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $batchId = intval($_POST['batch_id'] ?? 0);
    $lockAcquired = false;

    try {
        $batchRow = ail_get_batch($conn, $batchId);

        if (!$batchRow || !ail_is_inventory_batch_row($batchRow)) {
            throw new Exception('Inventory import batch not found.');
        }

        $lockAcquired = ail_async_acquire_lock($conn, $batchId);

        if (!$lockAcquired) {
            echo json_encode(
                [
                    'ok' => true,
                    'batch_id' => $batchId,
                    'status' => strtoupper((string) ($batchRow['status'] ?? '')),
                    'phase' => 'BUSY',
                    'processed' => 0,
                    'estimated_total' => 0,
                    'percent' => 0,
                    'sheet' => '',
                    'sheet_index' => 0,
                    'sheet_count' => 0,
                    'message' => 'Another Inventory processing step is finishing. Retrying safely.',
                    'done' => false,
                ],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
            exit;
        }

        // Re-read after acquiring the lock so a second tab never works from stale state.
        $batchRow = ail_get_batch($conn, $batchId);
        $status = strtoupper((string) ($batchRow['status'] ?? ''));

        if ($status === 'PROCESSING') {
            $batchRow = ail_upgrade_stuck_processing_batch($conn, $batchRow);
            $result = ail_process_async_preview_step($conn, $batchId);
        } elseif ($status === 'COMMITTING') {
            // Hidden row chunks do not change published report totals. The final
            // publication step still invalidates summaries before and after writes.
            if (arm_perf_commit_publishes($batchRow)) {
                arm_perf_invalidate($conn);
                $GLOBALS['arm_perf_mutation_active'] = true;
                register_shutdown_function(function () use ($conn) { arm_perf_finish_write($conn); });
            }
            $result = ail_process_async_commit_step(
                $conn,
                $batchId,
                $userId,
                $userEmail
            );
        } elseif (in_array($status, ['PREVIEW', 'COMMITTED'], true)) {
            $result = [
                'ok' => true,
                'batch_id' => $batchId,
                'status' => $status,
                'phase' => $status === 'COMMITTED' ? 'DONE' : 'PREVIEW_READY',
                'processed' => 0,
                'estimated_total' => 0,
                'percent' => 100,
                'sheet' => '',
                'sheet_index' => 0,
                'sheet_count' => 0,
                'message' => $status === 'COMMITTED'
                    ? 'Inventory import completed.'
                    : 'Inventory preview is ready.',
                'done' => true,
            ];
        } elseif ($status === 'FAILED') {
            $failedState = ail_async_batch_state($batchRow, 'committed_metrics_json');
            throw new Exception((string) ($failedState['message'] ?? 'Inventory import failed.') . ' Reopen the import page to review and rebuild the preview.');
        } else {
            throw new Exception('Inventory batch is not in a resumable processing state.');
        }

        arm_perf_finish_write($conn);
        echo json_encode(
            $result,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    } catch (Throwable $e) {
        arm_perf_finish_write($conn);
        http_response_code(500);
        echo json_encode(
            [
                'ok' => false,
                'message' => $e->getMessage(),
            ],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    } finally {
        if ($lockAcquired) {
            ail_async_release_lock($conn, $batchId);
        }
    }

    exit;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    $action=trim((string)($_POST['action']??''));
    try{
        if($action==='save_entry'){
            $saveMode=strtoupper(trim((string)($_POST['save_mode']??'POSTED')));$isDraft=$saveMode==='DRAFT';[$p,$errors]=arm_record_from_form($_POST,!$isDraft);if($errors)throw new Exception(implode(' ',$errors));$p['record_status']=$isDraft?'DRAFT':'POSTED';$identity=arm_import_identity($p);$recordId=intval($_POST['record_id']??0);$existing=$recordId>0?arm_get_record($conn,$recordId):null;if($recordId>0&&(!$existing||$existing['record_status']!=='DRAFT'||$existing['source_type']!=='SYSTEM_ENTRY'))throw new Exception('Only your System Entry Draft can be edited here.');if($identity!==''&&!$isDraft){$sql='SELECT record_no FROM audit_adjustment_records WHERE record_status<>\'VOIDED\' AND import_identity='.arm_q($conn,$identity);if($recordId>0)$sql.=' AND id<>'.$recordId;$sql.=' LIMIT 1';$dupe=arm_rows($conn,$sql);if($dupe)throw new Exception('Possible duplicate found: '.$dupe[0]['record_no'].'. Review the existing record before posting.');}
            if($recordId>0){$old=$existing;arm_update_system_record($conn,$recordId,$p,$userId,$userEmail,$identity,arm_import_hash($p));$id=$recordId;$recordNo=$existing['record_no'];arm_log($conn,$id,$isDraft?'DRAFT_UPDATED':'ENTRY_POSTED',$isDraft?'Draft updated.':'Draft completed and posted to official totals.',$userId,$userEmail,$old,$p);}else{[$id,$recordNo]=arm_insert_record($conn,$p,'SYSTEM_ENTRY',$userId,$userEmail,['import_identity'=>$identity,'import_hash'=>arm_import_hash($p)]);arm_log($conn,$id,$isDraft?'DRAFT_CREATED':'ENTRY_POSTED','Adjustment entry created in ORDESK.',$userId,$userEmail,null,$p);}arm_flash('success',$recordNo.' saved successfully.');arm_redirect(['view'=>'detail','id'=>$id]);
        }
        if($action==='save_bulk'){
            $json=(string)($_POST['bulk_json']??'');$items=json_decode($json,true);if(!is_array($items)||!$items)throw new Exception('Add at least one Bulk Entry row.');if(count($items)>100)throw new Exception('Bulk Entry supports up to 100 rows per batch.');$parsed=[];$allErrors=[];foreach($items as $idx=>$item){[$p,$errors]=arm_record_from_form($item,true);if($errors)$allErrors[]='Row '.($idx+1).': '.implode(' ',$errors);else{$p['record_status']='POSTED';$parsed[]=$p;}}if($allErrors)throw new Exception(implode(' ',$allErrors));
            $seen=[];foreach($parsed as $i=>$p){$identity=arm_import_identity($p);if($identity!==''&&isset($seen[$identity]))throw new Exception('Rows '.($seen[$identity]+1).' and '.($i+1).' appear to be duplicates.');$seen[$identity]=$i;if($identity!==''){$dupe=arm_rows($conn,'SELECT record_no FROM audit_adjustment_records WHERE record_status<>\'VOIDED\' AND import_identity='.arm_q($conn,$identity).' LIMIT 1');if($dupe)throw new Exception('Row '.($i+1).' matches existing '.$dupe[0]['record_no'].'.');}}
            mysqli_begin_transaction($conn);try{$count=0;foreach($parsed as $p){[$id,$recordNo]=arm_insert_record($conn,$p,'BULK_ENTRY',$userId,$userEmail,['import_identity'=>arm_import_identity($p),'import_hash'=>arm_import_hash($p)]);arm_log($conn,$id,'BULK_ENTRY_POSTED','Posted through Bulk Entry.',$userId,$userEmail,null,$p);$count++;}mysqli_commit($conn);}catch(Throwable$e){mysqli_rollback($conn);throw$e;}arm_flash('success',number_format($count).' validated Bulk Entries were posted.');arm_redirect(['view'=>'monitoring']);
        }
        if ($action === 'upload_import') {
            [$original, $stored, $local] = ail_save_import_upload();

            if (ail_is_inventory_workbook($local)) {
                $batch = ail_create_async_import_batch(
                    $conn,
                    $original,
                    $stored,
                    $local,
                    $userId,
                    $userEmail
                );

                arm_flash(
                    'success',
                    'Inventory workbook uploaded successfully. ORDESK will now validate the large workbook in resumable chunks with live progress.'
                );
            } else {
                $batch = arm_create_import_batch(
                    $conn,
                    $original,
                    $stored,
                    $local,
                    'AUTO',
                    $userId,
                    $userEmail
                );

                arm_flash(
                    'success',
                    'Workbook read successfully. Official yearly sources were detected automatically. Review reconciliation before commit.'
                );
            }

            arm_redirect([
                'view' => 'import',
                'batch' => $batch,
            ]);
        }

        if ($action === 'rebuild_import_preview'){
            $oldBatchId=intval($_POST['batch_id']??0);$rows=arm_rows($conn,"SELECT * FROM audit_adjustment_import_batches WHERE id={$oldBatchId} LIMIT 1");$old=$rows[0]??null;
            if(!$old)throw new Exception('Import batch not found.');
            if(strtoupper((string)($old['status']??''))!=='PREVIEW')throw new Exception('Only an uncommitted PREVIEW batch can be rebuilt.');
            $rel=ltrim((string)($old['stored_file_path']??''),'/');$local=$rel!==''?realpath(__DIR__.'/'.$rel):false;
            if(!$local||!is_file($local))throw new Exception('The stored Excel workbook for this preview is no longer available. Upload the workbook again.');
            $oldMetrics=json_decode((string)($old['source_metrics_json']??''),true);$targetYears=[];
            if(is_array($oldMetrics)&&!empty($oldMetrics['years'])){foreach(array_keys((array)$oldMetrics['years']) as $y){$y=intval($y);if($y>=2000&&$y<=2100)$targetYears[]=$y;}}
            $targetYears=array_values(array_unique($targetYears));sort($targetYears,SORT_NUMERIC);
            if (ail_is_inventory_batch_row($old)) {
                ail_restart_async_preview($conn, $oldBatchId);

                arm_flash(
                    'success',
                    'Inventory preview restarted. ORDESK will resume validation in short chunks without a long-running request.'
                );

                arm_redirect([
                    'view' => 'import',
                    'batch' => $oldBatchId,
                ]);
            } else {
                $newBatch = arm_create_import_batch(
                    $conn,
                    (string) $old['original_file_name'],
                    (string) $old['stored_file_path'],
                    $local,
                    'REBUILD',
                    $userId,
                    $userEmail,
                    $targetYears
                );
            }
            mysqli_query($conn,"UPDATE audit_adjustment_import_batches SET status='SUPERSEDED' WHERE id={$oldBatchId} AND status='PREVIEW'");
            arm_flash('success','Import preview rebuilt using the latest reconciliation rules. Review the refreshed month/year results, then commit when all rows are MATCHED.');
            arm_redirect(['view'=>'import','batch'=>$newBatch]);
        }
        if($action==='repair_missing_years'){
            $missing=arm_missing_reporting_years($conn);if(!$missing)throw new Exception('No missing reporting years were detected.');$wb=arm_latest_stored_workbook($conn);if(!$wb)throw new Exception('No stored Adjustment workbook is available for recovery. Upload the workbook again.');
            $sources=arm_workbook_official_sources($wb['local_path']);$sourceYears=[];foreach($sources as $src)$sourceYears[intval($src['source_year']??0)]=true;$unavailable=array_values(array_filter($missing,function($y)use($sourceYears){return empty($sourceYears[intval($y)]);}));if($unavailable)throw new Exception('The latest stored workbook does not contain official source sheets for: '.implode(', ',$unavailable).'.');
            $batch=arm_create_import_batch($conn,$wb['original_file_name'],$wb['stored_file_path'],$wb['local_path'],'RECOVERY',$userId,$userEmail,$missing);arm_flash('success','Recovery preview created for missing reporting years: '.implode(', ',$missing).'. Review the reconciliation, then commit.');arm_redirect(['view'=>'import','batch'=>$batch]);
        }
        if ($action === 'commit_import') {
            $batch = intval($_POST['batch_id'] ?? 0);
            $batchRow = ail_get_batch($conn, $batch);

            if (ail_is_inventory_batch_row($batchRow)) {
                ail_begin_async_commit(
                    $conn,
                    $batch,
                    $userId,
                    $userEmail
                );

                arm_flash(
                    'success',
                    'Inventory commit started. Keep this page open while ORDESK saves the records in resumable chunks.'
                );
            } else {
                $stats = arm_commit_import_batch(
                    $conn,
                    $batch,
                    $userId,
                    $userEmail
                );

                arm_flash(
                    'success',
                    'Safe import completed: '
                    . number_format($stats['new'])
                    . ' new, '
                    . number_format($stats['updated'])
                    . ' updated, '
                    . number_format($stats['unchanged'])
                    . ' unchanged.'
                );
            }

            arm_redirect([
                'view' => 'import',
                'batch' => $batch,
            ]);
        }

        if ($action === 'rollback_import') {
            if (!$isSystemAdminActor) {
                throw new Exception(
                    'Only System Admin can rollback a committed Adjustment import batch.'
                );
            }

            $batch = intval($_POST['batch_id'] ?? 0);
            $batchRow = ail_get_batch($conn, $batch);

            if (ail_is_inventory_batch_row($batchRow)) {
                $rollback = ail_rollback_import_batch(
                    $conn,
                    $batch,
                    $userId,
                    $userEmail
                );
            } else {
                $rollback = arm_rollback_import_batch(
                    $conn,
                    $batch,
                    $userId,
                    $userEmail
                );
            }

            arm_flash(
                'success',
                'Import rollback complete: '
                . number_format($rollback['removed'])
                . ' inserted records removed, '
                . number_format($rollback['restored'])
                . ' updated records restored.'
            );

            arm_redirect([
                'view' => 'import',
                'batch' => $batch,
            ]);
        }

        if ($action === 'reset_excel_imports'){
            $confirm=trim((string)($_POST['reset_confirm']??''));if($confirm!=='DELETE IMPORTED DATA')throw new Exception('Type DELETE IMPORTED DATA to confirm the reset.');
            $s=arm_reset_excel_import_data($conn,$userId,$userEmail);arm_flash('success','Imported Excel data reset: '.number_format($s['records_removed']).' imported records and '.number_format($s['batches_removed']).' import batches removed. New Entry and Bulk Entry records were kept.');arm_redirect(['view'=>'import']);
        }
        if ($action === 'reset_all_adjustments') {
            if (!$isSystemAdminActor) {
                throw new Exception('Only System Admin can delete all Adjustment data.');
            }

            $confirmation = trim((string) ($_POST['reset_confirm'] ?? ''));

            if ($confirmation !== 'DELETE ALL ADJUSTMENT DATA') {
                throw new Exception(
                    'Type DELETE ALL ADJUSTMENT DATA to confirm the clean slate.'
                );
            }

            $resetSummary = ail_reset_all_adjustment_data(
                $conn,
                $userId,
                $userEmail
            );

            arm_flash(
                'success',
                'Adjustment clean slate completed: '
                . number_format($resetSummary['records_removed'])
                . ' records and '
                . number_format($resetSummary['batches_removed'])
                . ' import batches removed.'
            );

            arm_redirect(['view' => 'import']);
        }

        if ($action === 'post_record'){
            $id=intval($_POST['record_id']??0);$r=arm_get_record($conn,$id);if(!$r||$r['record_status']!=='DRAFT')throw new Exception('Draft record not found.');$required=['adjustment_posted_date'=>'Posted Date','company'=>'Company','transacting_location'=>'Transacting Branch / Location','warehouse'=>'Warehouse To Adjust','findings_of'=>'Findings Of','area_section'=>'Area / Section','adjustment_reason'=>'Reason','adjustment_type'=>'Adjustment Type','ref_code'=>'Ref Code','ref_no'=>'Ref No.'];$missing=[];foreach($required as $k=>$label)if(trim((string)($r[$k]??''))==='')$missing[]=$label;if($r['sku_count']===null)$missing[]='No. of SKUs';if($r['item_qty']===null)$missing[]='Item Qty';if($r['total_amount']===null)$missing[]='Total Amount';if($missing)throw new Exception('Complete the Draft before posting: '.implode(', ',$missing).'.');$identity=arm_import_identity($r);if($identity!==''){$dupe=arm_rows($conn,'SELECT record_no FROM audit_adjustment_records WHERE id<>'.$id.' AND record_status<>\'VOIDED\' AND import_identity='.arm_q($conn,$identity).' LIMIT 1');if($dupe)throw new Exception('Possible duplicate found: '.$dupe[0]['record_no'].'.');}mysqli_query($conn,"UPDATE audit_adjustment_records SET record_status='POSTED',import_identity=".($identity!==''?arm_q($conn,$identity):'NULL').",import_hash=".arm_q($conn,arm_import_hash($r)).",updated_by={$userId},updated_by_email=".arm_q($conn,$userEmail).",updated_at=NOW() WHERE id={$id}");arm_log($conn,$id,'POSTED','Draft posted to official Adjustment totals.',$userId,$userEmail);arm_flash('success','Adjustment posted.');arm_redirect(['view'=>'detail','id'=>$id]);
        }
        if($action==='void_record'){
            $id=intval($_POST['record_id']??0);$reason=trim((string)($_POST['void_reason']??''));if($reason==='')throw new Exception('Void reason is required.');$r=arm_get_record($conn,$id);if(!$r||$r['record_status']==='VOIDED')throw new Exception('Record not available.');mysqli_query($conn,"UPDATE audit_adjustment_records SET record_status='VOIDED',updated_by={$userId},updated_by_email=".arm_q($conn,$userEmail).",updated_at=NOW() WHERE id={$id}");arm_log($conn,$id,'VOIDED',$reason,$userId,$userEmail,$r,null);arm_flash('success','Adjustment record voided with history preserved.');arm_redirect(['view'=>'detail','id'=>$id]);
        }
    }catch(Throwable $e){arm_flash('error',$e->getMessage());$fallback=['view'=>$view];if(isset($_POST['batch_id']))$fallback['batch']=intval($_POST['batch_id']);if(isset($_POST['record_id'])){$fallback=['view'=>'detail','id'=>intval($_POST['record_id'])];}arm_redirect($fallback);}
}

$dashboardAvailableYears = null;
$filters = arm_filter_state($conn);
// Resolve the dashboard's default year before both totals and export use its filters.
if ($view === 'dashboard') {
    if ($filters['year'] < 2000 || $filters['year'] > 2100) {
        $dashboardAvailableYears = arm_available_years($conn);
        $_GET['year'] = intval($dashboardAvailableYears[0]['report_year'] ?? date('Y'));
    }
    $_GET['status'] = 'POSTED';
    $filters = arm_filter_state($conn);
}

$armCompanyCatalog = null;
if ($view === 'dashboard' || !empty($_GET['export'])) {
    try {
        $armCompanyCatalog = arm_dims_catalog($conn);
        if ($view === 'dashboard') {
            if (($_GET['period_mode']??'')==='multi' && empty($_GET['years'])) {
                $dashboardAvailableYears = $dashboardAvailableYears ?? arm_available_years($conn);
            }
            $filters = arm_dims_filters($conn,$filters,$_GET,$dashboardAvailableYears??[],$armCompanyCatalog);
        }
    } catch (Throwable $e) {
        http_response_code($e instanceof InvalidArgumentException?400:503);
        exit(arm_h($e instanceof InvalidArgumentException?$e->getMessage():'Company master or Dashboard filters could not be read. Contact System Admin.'));
    }
}

// Lightweight live suggestions for the universal ORDESK smart-search pattern.
if (isset($_GET['ajax']) && $_GET['ajax'] === 'suggest') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');

    $query = trim((string) ($_GET['q'] ?? ''));
    $results = [];
    // Free the session while the database looks up suggestions.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (strlen($query) >= 3 && arm_perf_search_mode($_GET['search_mode'] ?? 'code') === 'code') {
        $suggestFilters = $filters;
        $suggestWhere = implode(' AND ', $suggestFilters['w']);
        $rows = arm_rows($conn,
            'SELECT ' . arm_perf_list_fields() . '
             FROM audit_adjustment_records r WHERE ' . $suggestWhere . '
             ORDER BY r.adjustment_posted_date DESC,r.id DESC LIMIT 8');

        foreach ($rows as $row) {
            $title = $row['source_no']
                ?: ($row['document_number']
                    ?: ($row['item_code']
                        ?: ($row['ref_no']
                            ?: ($row['ref_code'] ?: $row['record_no']))));

            $subtitle = trim(
                ail_display_type($row['source_record_type'])
                . ' • '
                . ($row['transacting_location'] ?: '-')
                . ' • '
                . ($row['item_code'] ?: ($row['adjustment_reason'] ?: '-'))
            );

            $results[] = [
                'id' => intval($row['id']),
                'title' => $title,
                'subtitle' => $subtitle,
                'status' => $row['record_status'],
                'amount' => $row['total_amount'] === null
                    ? null
                    : (float) $row['total_amount'],
            ];
        }
    }

    echo json_encode(
        ['results' => $results],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}


arm_open_mark('default_year');

if (!empty($_GET['export']) && $_GET['export'] === 'xlsx') {
    require_once __DIR__ . '/helpers/adjustment_export.php';
    $exportLock = null;
    $exportRows = null;
    $exportFile = null;
    $exportStarted = microtime(true);
    try {
        if (!class_exists('ZipArchive')) {
            throw new ArmExportException('Excel export requires the PHP ZIP extension. Please contact the administrator.');
        }
        // One large export per database; another click gets a quick retry message.
        $databaseResult = mysqli_query($conn, 'SELECT DATABASE() AS db');
        if ($databaseResult === false) { throw new ArmExportException('Unable to prepare the export database connection.'); }
        $databaseName = mysqli_fetch_assoc($databaseResult)['db'] ?? '';
        mysqli_free_result($databaseResult);
        $lockName = 'arm_export_' . sha1((string) $databaseName);
        $lockResult = mysqli_query($conn, 'SELECT GET_LOCK(' . arm_q($conn, $lockName) . ',0) AS acquired');
        if ($lockResult === false) { throw new ArmExportException('Unable to prepare the export lock. Please contact the administrator.'); }
        $lockRow = mysqli_fetch_assoc($lockResult);
        mysqli_free_result($lockResult);
        if (!isset($lockRow['acquired'])) {
            throw new ArmExportException('Unable to acquire the export lock. Please contact the administrator.');
        }
        if (intval($lockRow['acquired']) !== 1) {
            throw new ArmExportException('Another adjustment export is being prepared. Please retry after it finishes.', 429);
        }
        $exportLock = $lockName;
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        @set_time_limit(0);
        $headers = [
            'Year',
            'Month',
            'Created Date',
            'Posted Date',
            'Record Type',
            'No.',
            'Document Number',
            'Subsidiary',
            'Company',
            'SW/Ocampos',
            'Location',
            'Adjustment Reason',
            'Adjustment Type',
            'Item',
            'Category 1',
            'Alliance Reference Code',
            'Ref No.',
            'Quantity',
            'Total Amount',
            'Memo',
            'Status',
            'Data Quality',
            'Source',
        ];

        $companyExportExpression=arm_dims_company_sql($conn,$armCompanyCatalog);
        $businessExportExpression=arm_dims_group_sql();
        $exportSql = "SELECT
            report_year,
            report_month,
            adjustment_created_date,
            adjustment_posted_date,
            source_record_type,
            source_no,
            document_number,
            company_raw,
            {$companyExportExpression} company,
            {$businessExportExpression} business_group,
            transacting_location,
            adjustment_reason,
            adjustment_type,
            item_code,
            category_1,
            ref_code,
            ref_no,
            item_qty,
            total_amount,
            memo,
            record_status,
            data_quality_status,
            source_type
         FROM audit_adjustment_records r
         WHERE " . implode(' AND ', $filters['w']) . "
         ORDER BY report_year DESC, report_month DESC, id DESC";
        // No further connection queries until this unbuffered result is consumed.
        $exportRows = arm_export_database_rows($conn, $exportSql);
        $exportFile = arm_export_build_xlsx($headers, $exportRows, [0, 17, 18]);
        unset($exportRows);
        mysqli_query($conn, 'DO RELEASE_LOCK(' . arm_q($conn, $exportLock) . ')');
        $exportLock = null;
        error_log('[ORDESK V2.455 export] rows=' . $exportFile['rows'] . ' sheets=' . $exportFile['sheets']
            . ' seconds=' . round(microtime(true) - $exportStarted, 2) . ' php_peak_bytes=' . memory_get_peak_usage(true));
        arm_export_download($exportFile['path'], 'ORDESK-Adjustment-Report-' . date('Ymd-His') . '.xlsx');
    } catch (Throwable $e) {
        error_log('[ORDESK V2.455 export] failed class=' . get_class($e) . ' code=' . $e->getCode());
        if (!headers_sent()) {
            http_response_code($e instanceof ArmExportException && $e->getCode() === 429 ? 429 : 500);
            header('Content-Type: text/plain; charset=UTF-8');
            header('Cache-Control: private, no-store');
            echo $e instanceof ArmExportException ? $e->getMessage() : 'Export could not finish. Please retry or contact the administrator.';
            echo "\nReturn to Adjustment Report and retry the export. No records were changed.";
        }
    } finally {
        // Destroy an interrupted generator before issuing another connection query.
        unset($exportRows);
        if ($exportLock !== null) {
            try { mysqli_query($conn, 'DO RELEASE_LOCK(' . arm_q($conn, $exportLock) . ')'); } catch (Throwable $ignored) {}
        }
        if ($exportFile !== null && is_file($exportFile['path'])) { @unlink($exportFile['path']); }
    }
    exit;
}


$publicationNoticeBatches = [];
if (in_array($view, ['dashboard', 'records', 'monitoring'], true)) {
    $publicationNoticeBatches = arm_perf_active_inventory_batches($conn);
}
$success = $armDashboardFragment ? '' : arm_take_flash('success');
$error = $armDashboardFragment ? '' : arm_take_flash('error');
$fixed = arm_fixed_options();
// Finish session writes before a potentially slow read-only dashboard request.
if($view==='dashboard'&&$_SERVER['REQUEST_METHOD']==='GET'&&session_status()===PHP_SESSION_ACTIVE){csrf_token();session_write_close();}

// V2.442: Keep expensive database work scoped to the page that actually needs it.
// Large Adjustment datasets can contain close to one million rows, so dashboard,
// records, monitoring, and import queries must not all run on every request.
$years = [];
$locations = [];
$warehouses = [];
$recordTypeOptions = [];
$missingImportYears = [];
$repairWorkbook = null;
$monitorStats = [];
$monitorRows = [];
$monitorLoadError = '';
$monitorUsesQuantityMovement = false;
$recordRows = [];
$totalRecords = 0;
$pages = 1;
$page = 1;
$perPage = 15;
$offset = 0;
$hasMoreRecords = false;
$hasPreviousRecords = false;
$nextRecordCursor = '';
$previousRecordCursor = '';
$editEntry = null;
$detail = null;
$logs = [];
$batchId = intval($_GET['batch'] ?? 0);
$importBatch = null;
$importRows = [];
$importSheetSummary = [];
$recentBatches = [];
$importResetSummary = [
    'records' => 0,
    'batches' => 0,
    'years_label' => 'None',
];
$allAdjustmentSummary = ['records' => 0];

if (!$armDashboardFragment && in_array($view, ['dashboard', 'records'], true)) {
    $recordTypeOptions = ail_record_type_options($conn);
    $years = $dashboardAvailableYears ?? arm_available_years($conn);
    $locations = arm_master_options($conn, 'TRANSACTING_LOCATION', '');
    $warehouses = arm_master_options($conn, 'WAREHOUSE', '');
}

arm_open_mark('filter_options');

if ($view === 'records') {
    $recordTypeOptions = ail_record_type_options($conn);

    $perPage = intval($_GET['per_page'] ?? 15);
    if (!in_array($perPage, [15, 25, 50], true)) {
        $perPage = 15;
    }

    $recordWhere = implode(' AND ', $filters['w']);
    $cursorScope = hash('sha256', $recordWhere . '|' . $perPage);
    $recordCursor = arm_perf_cursor_decode($_GET['cursor'] ?? '', $cursorScope);
    $previousDirection = $recordCursor && ($_GET['nav'] ?? '') === 'prev';
    $page = $recordCursor ? max(1, min(1000000, intval($_GET['page'] ?? 1))) : 1;
    $offset = ($page - 1) * $perPage;
    $seekWhere = $recordWhere;
    if ($recordCursor) {
        $seekWhere .= ' AND ' . arm_perf_cursor_sql($conn, $recordCursor, $previousDirection);
    }
    $recordFetchLimit = $perPage + 1;
    $recordOrder = $previousDirection ? 'ASC' : 'DESC';
    $recordRows = arm_rows($conn,
        'SELECT ' . arm_perf_list_fields() . '
         FROM audit_adjustment_records r WHERE ' . $seekWhere . '
         ORDER BY r.adjustment_posted_date ' . $recordOrder . ',r.id ' . $recordOrder . '
         LIMIT ' . $recordFetchLimit);
    $extraRecord = count($recordRows) > $perPage;
    if ($extraRecord) array_pop($recordRows);
    if ($previousDirection) {
        $recordRows = array_reverse($recordRows);
        $hasPreviousRecords = $extraRecord;
        $hasMoreRecords = count($recordRows) > 0;
    } else {
        $hasPreviousRecords = $recordCursor !== null;
        $hasMoreRecords = $extraRecord;
    }
    if ($recordRows) {
        $previousRecordCursor = arm_perf_cursor_encode($recordRows[0], $cursorScope);
        $nextRecordCursor = arm_perf_cursor_encode($recordRows[count($recordRows)-1], $cursorScope);
    }
    $totalRecords = null;
    $pages = null;
}

if ($view === 'entry' && intval($_GET['id'] ?? 0) > 0) {
    $editEntry = arm_get_record($conn, intval($_GET['id']));

    if (
        !$editEntry
        || $editEntry['record_status'] !== 'DRAFT'
        || $editEntry['source_type'] !== 'SYSTEM_ENTRY'
    ) {
        $editEntry = null;
    }
}

if ($view === 'detail') {
    $detail = arm_get_record($conn, intval($_GET['id'] ?? 0));

    if (!$detail) {
        arm_flash('error', 'Adjustment record not found.');
        arm_redirect(['view' => 'records']);
    }

    $logs = arm_rows(
        $conn,
        'SELECT * FROM audit_adjustment_logs WHERE record_id=' . intval($detail['id'])
        . ' ORDER BY created_at DESC, id DESC'
    );
}

if ($view === 'monitoring') {
    require_once __DIR__ . '/helpers/adjustment_monitoring.php';
    try {
        $monitorData = arm_monitoring_load($conn);
        if(!headers_sent())header('X-ORDESK-Monitoring-Source: '.$monitorData['source']);
        $monitorStats = $monitorData['stats'];
        $monitorRows = $monitorData['recent'];
        if($armOpenProfile)foreach($monitorData['timings'] as $stage=>$ms)$armOpenTimings['monitor_'.$stage]=$ms;
    } catch (Throwable $e) {
        error_log('[ORDESK V2.461 monitoring] unavailable class=' . get_class($e));
        $monitorLoadError = 'Monitoring data could not be loaded. Reload this page or contact the administrator.';
    }

    $monitorUsesQuantityMovement =
        intval($monitorStats['amount_rows'] ?? 0) === 0
        && intval($monitorStats['qty_rows'] ?? 0) > 0;

    $monitorStats['net'] = $monitorUsesQuantityMovement
        ? (float) ($monitorStats['qty_net'] ?? 0)
        : (float) ($monitorStats['amount_net'] ?? 0);
}

if ($view === 'dashboard') {
    $workspace = strtolower(trim((string) ($_GET['workspace'] ?? 'overview')));
    if (!in_array($workspace, ['overview', 'trends', 'location_company', 'analysis', 'management'], true)) {
        $workspace = 'overview';
    }

    $trendPeriod = strtolower(trim((string) ($_GET['trend_period'] ?? 'monthly')));
    if (!in_array($trendPeriod, ['monthly', 'quarterly'], true)) {
        $trendPeriod = 'monthly';
    }

    $dashboardYear = $filters['year'] >= 2000
        ? $filters['year']
        : intval($years[0]['report_year'] ?? date('Y'));

    $dashboardParts = $filters['w'];
    $dashboardWhere = implode(' AND ', $dashboardParts);
    $dashboardCacheable = $filters['search'] === '';
    try {
        $dimensionBundle = arm_dims_bundle($conn,$filters,$armCompanyCatalog,$workspace);
        $dashboardDataSource=$dimensionBundle!==null?'prepared':'standard';
        if($dimensionBundle===null){$dimensionBundle=arm_mix_live_bundle($conn,$filters,$armCompanyCatalog,$workspace);if($dimensionBundle!==null)$dashboardDataSource='filtered-summary';}
    } catch(Throwable $e) {
        error_log('[ORDESK V2.472 filtered-report] '.$e->getMessage());
        http_response_code(503);header('Cache-Control: private, no-store');
        exit('Report data could not be read consistently. Reload and apply the filters again. If this continues, contact System Admin.');
    }
    $dashboardRecordShares=$dimensionBundle['record_shares']??null;
    // V2.482: Existing prepared facts supply all SKU cards; no additional source query.
    $skuMovementStats=$dimensionBundle['sku_movements']??null;
    $skuInvalidRows=intval($dimensionBundle['sku_invalid_rows']??0);
    $dashboardPack = null;
    if ($dimensionBundle !== null) {
        $dashboardPack = ['monthly'=>$dimensionBundle['monthly'],'types'=>$dimensionBundle['types'],
            'breakdowns'=>$dimensionBundle['breakdowns'],'analysis_breakdowns'=>[
                'allReasons'=>$dimensionBundle['breakdowns']['allReasons'],'allTypes'=>$dimensionBundle['breakdowns']['allTypes']]];
    } elseif (count($filters['years'])===1 && !$filters['businessGroups'] && !$filters['categories'] && arm_pack_default_filters($filters)){
        $dashboardPack = in_array($workspace,arm_pack_workspaces(),true)
            ? arm_pack_read($conn,intval($dashboardYear),$workspace)
            : arm_pack_read_core($conn,intval($dashboardYear),$workspace==='overview');
    }
    $dashboardPreparedComplete = $dimensionBundle !== null;
    if(!headers_sent())header('X-ORDESK-Dashboard-Source: '.$dashboardDataSource);

    $recordTypeTotals = $workspace === 'overview'
        ? ($dashboardPack !== null ? $dashboardPack['types'] : arm_perf_rows($conn, arm_perf_type_sql($dashboardWhere), $dashboardCacheable)) : [];

    // V2.443: Overview/Trends use one monthly aggregate scan for both KPI and
    // trend data. This avoids scanning the same large year twice.
    $trend = [];
    $monthlyMovementRows = [];

    // V2.459: Every tab reuses the same exact-filter monthly summary.
    $monthlyMovementRows = $dashboardPack !== null ? $dashboardPack['monthly'] : arm_perf_rows(
        $conn, arm_perf_monthly_sql($dashboardWhere), $dashboardCacheable
    );

    $movementStats = [
        'records' => 0,
        'numeric_amount_rows' => 0,
        'numeric_qty_rows' => 0,
        'amount_positive' => 0.0,
        'amount_negative' => 0.0,
        'amount_net' => 0.0,
        'qty_positive' => 0.0,
        'qty_negative' => 0.0,
        'qty_net' => 0.0,
        'sku_total' => 0.0,
        'qty_total' => 0.0,
        'warnings' => 0,
        'errors' => 0,
    ];

    foreach ($monthlyMovementRows as $monthlyMovementRow) {
        foreach (['records', 'numeric_amount_rows', 'numeric_qty_rows', 'warnings', 'errors'] as $key) {
            $movementStats[$key] += intval($monthlyMovementRow[$key] ?? 0);
        }

        foreach (
            [
                'amount_positive',
                'amount_negative',
                'amount_net',
                'qty_positive',
                'qty_negative',
                'qty_net',
                'sku_total',
                'qty_total',
            ] as $key
        ) {
            $movementStats[$key] += (float) ($monthlyMovementRow[$key] ?? 0);
        }
    }


    $dashboardUsesQuantityMovement =
        intval($movementStats['numeric_amount_rows'] ?? 0) === 0
        && intval($movementStats['numeric_qty_rows'] ?? 0) > 0;

    $kpis = [
        'records' => intval($movementStats['records'] ?? 0),
        'numeric_amount_rows' => intval($movementStats['numeric_amount_rows'] ?? 0),
        'positive' => $dashboardUsesQuantityMovement
            ? (float) ($movementStats['qty_positive'] ?? 0)
            : (float) ($movementStats['amount_positive'] ?? 0),
        'negative' => $dashboardUsesQuantityMovement
            ? (float) ($movementStats['qty_negative'] ?? 0)
            : (float) ($movementStats['amount_negative'] ?? 0),
        'net' => $dashboardUsesQuantityMovement
            ? (float) ($movementStats['qty_net'] ?? 0)
            : (float) ($movementStats['amount_net'] ?? 0),
        'sku_total' => (float) ($movementStats['sku_total'] ?? 0),
        'qty_total' => (float) ($movementStats['qty_total'] ?? 0),
        'warnings' => intval($movementStats['warnings'] ?? 0),
        'errors' => intval($movementStats['errors'] ?? 0),
    ];

    $movementExpression = $dashboardUsesQuantityMovement
        ? 'r.item_qty'
        : 'r.total_amount';
    $movementNetLabel = $dashboardUsesQuantityMovement ? 'Net Qty' : 'Net Amount';
    $movementPositiveLabel = $dashboardUsesQuantityMovement ? 'Positive Qty' : 'Positive';
    $movementNegativeLabel = $dashboardUsesQuantityMovement ? 'Negative Qty' : 'Negative';
    $movementSubtitle = $dashboardUsesQuantityMovement
        ? 'Signed quantity movement from the Inventory source'
        : 'Positive + negative amount';
    $movementUnitDescription = $dashboardUsesQuantityMovement
        ? 'quantity movement'
        : 'amount movement';

    $trend = [];
    $trendMap = [];
    $trendDisplayMonths = [];
    $trendSeries = [];
    $trendSeriesMax = 1;
    $allLocations = [];
    $companyTotals = [];
    $allReasons = [];
    $allTypes = [];
    $warehouseTotals = [];
    $sourceTotals = [];

    if (in_array($workspace, ['overview', 'trends'], true)) {
        foreach ($monthlyMovementRows as $monthlyMovementRow) {
            $trendRow = [
                'report_month' => intval($monthlyMovementRow['report_month'] ?? 0),
                'records' => intval($monthlyMovementRow['records'] ?? 0),
                'sku_total' => (float) ($monthlyMovementRow['sku_total'] ?? 0),
                'qty_total' => (float) ($monthlyMovementRow['qty_total'] ?? 0),
                'numeric_qty_rows' => intval($monthlyMovementRow['numeric_qty_rows'] ?? 0),
                'positive' => $dashboardUsesQuantityMovement
                    ? (float) ($monthlyMovementRow['qty_positive'] ?? 0)
                    : (float) ($monthlyMovementRow['amount_positive'] ?? 0),
                'negative' => $dashboardUsesQuantityMovement
                    ? (float) ($monthlyMovementRow['qty_negative'] ?? 0)
                    : (float) ($monthlyMovementRow['amount_negative'] ?? 0),
                'net' => $dashboardUsesQuantityMovement
                    ? (float) ($monthlyMovementRow['qty_net'] ?? 0)
                    : (float) ($monthlyMovementRow['amount_net'] ?? 0),
            ];

            $trend[] = $trendRow;
            $trendMap[$trendRow['report_month']] = $trendRow;
        }

        foreach ($filters['months'] as $selectedMonth) {
            $selectedMonth = intval($selectedMonth);
            if ($selectedMonth >= 1 && $selectedMonth <= 12) {
                $trendDisplayMonths[] = $selectedMonth;
            }
        }

        $trendDisplayMonths = array_values(array_unique($trendDisplayMonths));
        sort($trendDisplayMonths);

        if (!$trendDisplayMonths && $filters['quarter']) {
            $trendDisplayMonths = arm_quarter_months($filters['quarter']);
        }

        if (!$trendDisplayMonths) {
            $trendDisplayMonths = range(1, 12);
        }

        if ($trendPeriod === 'quarterly') {
            $quarters = [];

            if ($filters['quarter']) {
                $quarters = [intval($filters['quarter'])];
            } elseif ($filters['months']) {
                foreach ($filters['months'] as $selectedMonth) {
                    $selectedMonth = intval($selectedMonth);
                    if ($selectedMonth >= 1 && $selectedMonth <= 12) {
                        $quarters[] = (int) ceil($selectedMonth / 3);
                    }
                }
                $quarters = array_values(array_unique($quarters));
                sort($quarters);
            }

            if (!$quarters) {
                $quarters = [1, 2, 3, 4];
            }

            foreach ($quarters as $quarter) {
                $bucket = [
                    'records' => 0,
                    'sku_total' => 0.0,
                    'qty_total' => 0.0,
                    'numeric_qty_rows' => 0,
                    'positive' => 0.0,
                    'negative' => 0.0,
                    'net' => 0.0,
                ];

                foreach (arm_quarter_months($quarter) as $monthNumber) {
                    $trendRow = $trendMap[$monthNumber] ?? [];
                    $bucket['records'] += intval($trendRow['records'] ?? 0);
                    $bucket['sku_total'] += (float) ($trendRow['sku_total'] ?? 0);
                    $bucket['qty_total'] += (float) ($trendRow['qty_total'] ?? 0);
                    $bucket['numeric_qty_rows'] += intval($trendRow['numeric_qty_rows'] ?? 0);
                    $bucket['positive'] += (float) ($trendRow['positive'] ?? 0);
                    $bucket['negative'] += (float) ($trendRow['negative'] ?? 0);
                    $bucket['net'] += (float) ($trendRow['net'] ?? 0);
                }

                $trendSeries[] = [
                    'label' => 'Q' . $quarter,
                    'full_label' => 'Q' . $quarter,
                    'records' => $bucket['records'],
                    'sku_total' => $bucket['sku_total'],
                    'qty_total' => $bucket['qty_total'],
                    'numeric_qty_rows' => $bucket['numeric_qty_rows'],
                    'positive' => $bucket['positive'],
                    'negative' => $bucket['negative'],
                    'net' => $bucket['net'],
                ];
            }
        } else {
            foreach ($trendDisplayMonths as $monthNumber) {
                $trendRow = $trendMap[$monthNumber] ?? [];
                $trendSeries[] = [
                    'label' => strtoupper(substr(arm_month_name($monthNumber), 0, 3)),
                    'full_label' => arm_month_name($monthNumber),
                    'records' => intval($trendRow['records'] ?? 0),
                    'sku_total' => (float) ($trendRow['sku_total'] ?? 0),
                    'qty_total' => (float) ($trendRow['qty_total'] ?? 0),
                    'numeric_qty_rows' => intval($trendRow['numeric_qty_rows'] ?? 0),
                    'positive' => (float) ($trendRow['positive'] ?? 0),
                    'negative' => (float) ($trendRow['negative'] ?? 0),
                    'net' => (float) ($trendRow['net'] ?? 0),
                ];
            }
        }

        foreach ($trendSeries as $trendSeriesRow) {
            $trendSeriesMax = max($trendSeriesMax, abs((float) $trendSeriesRow['net']));
        }
    }

    if ($workspace === 'overview') {
        // Default Overview reuses one current Analysis payload: monthly, Type,
        // Reason and Adjustment Type all share its year, visibility and revision.
        // Exact filtered/unprepared selections keep the existing cached SQL rules.
        foreach (arm_dashboard_breakdown_sql('analysis', $dashboardWhere, $movementExpression) as $name => $sql) {
            ${$name} = isset($dashboardPack['analysis_breakdowns'])
                ? $dashboardPack['analysis_breakdowns'][$name]
                : arm_perf_rows($conn, $sql, $dashboardCacheable);
        }
    }

    if (in_array($workspace, ['location_company', 'analysis', 'management'], true)) {
        foreach (arm_dashboard_breakdown_sql($workspace, $dashboardWhere, $movementExpression) as $name => $sql) {
            if ($name==='companyTotals') continue; // Corporate Company is resolved below; avoid the old SW/Ocampos aggregate.
            // Names are fixed by the helper, never taken from request parameters.
            ${$name} = $dashboardPack !== null ? $dashboardPack['breakdowns'][$name] : arm_perf_rows($conn, $sql, $dashboardCacheable);
        }
    }

    $allianceSummary=['rows'=>[],'has_next'=>false,'page'=>1,'code'=>''];
    $allianceCode=''; // V2.500: Reason graph displays all matching prefixes; search UI removed.
    if(strlen($allianceCode)>128)$allianceCode=substr($allianceCode,0,128);
    $alliancePage=is_scalar($_GET['alliance_page']??null)?max(1,min(10000,intval($_GET['alliance_page']))):1;
    // V2.512: Overview preview shares the existing Analysis prefix query/cache.
    if(in_array($workspace,['overview','analysis'],true)){
        require_once __DIR__.'/helpers/adjustment_alliance_summary.php';
        $allianceSummary=arm_alliance_page($conn,$dashboardWhere,$allianceCode,$alliancePage);
    }
    $categoryTotals=[];$businessGroupTotals=[];
    if ($dimensionBundle !== null) {
        foreach ($dimensionBundle['breakdowns'] as $name=>$rows) ${$name}=$rows;
        $inventoryCategoryOptions=$dimensionBundle['category_options'];
    } else {
        $needed=in_array($workspace,['overview','location_company'],true)?['companyTotals','categoryTotals','businessGroupTotals']:['categoryTotals'];
        foreach ($needed as $name) ${$name}=arm_perf_rows($conn,arm_dims_breakdown_sql($conn,$name,$dashboardWhere,$armCompanyCatalog,$dashboardUsesQuantityMovement),$dashboardCacheable);
        $inventoryCategoryOptions=array_column($categoryTotals,'label');
    }
    $inventoryCategoryOptions=array_values(array_unique(array_merge($inventoryCategoryOptions,$filters['categories'])));
    sort($inventoryCategoryOptions);
    $categoryMax=1;$businessGroupMax=1;
    foreach($categoryTotals as $row)$categoryMax=max($categoryMax,abs((float)$row['total']));
    foreach($businessGroupTotals as $row)$businessGroupMax=max($businessGroupMax,abs((float)$row['total']));
    $dashboardYearLabel=implode(' / ',array_reverse($filters['years']));
    $dashboardQuarterLabel=$filters['quarters']?implode(', ',array_map(function($q){return 'Q'.$q;},$filters['quarters'])):'All';
    $trendPeriodLabel = $dashboardYearLabel . ($filters['quarters']?' '.$dashboardQuarterLabel:'');
    $trendColumnCount = max(1, count($trendDisplayMonths));
    $dashboardMonthLabel = 'All';

    if (count($filters['monthSelections']) === 1) {
        $selectedMonth = intval($filters['monthSelections'][0]);
        $dashboardMonthLabel = $selectedMonth === -1
            ? 'Unmapped Month'
            : arm_month_name($selectedMonth);
    } elseif (count($filters['monthSelections']) > 1) {
        $dashboardMonthLabel = count($filters['monthSelections']) . ' Months';
    }

    // Year/Quarter display labels were resolved from all checkbox selections above.

    $dashboardQueryBase = [
        'view' => 'dashboard',
        'year' => $dashboardYear,
        'quarter' => 0,
        'period_mode' => 'multi',
        'years' => $filters['years'],
        'quarters' => $filters['quarters'],
        'business_groups' => $filters['businessGroups'],
        'categories' => $filters['categories'],
        'q' => $filters['search'],
        'search_mode' => $filters['searchMode'],
        'record_types' => $filters['recordTypes'],
        'status' => $filters['status'],
        'quality' => $filters['quality'],
        'months' => $filters['monthSelections'],
        'companies' => $filters['companies'],
        'locations' => $filters['locations'],
        'warehouses' => $filters['warehouses'],
        'reasons' => $filters['reasons'],
        'types' => $filters['types'],
        'sources' => $filters['sources'],
        'trend_period' => $trendPeriod,
        'alliance_code' => $allianceCode,
        'alliance_page' => $allianceSummary['page'],
    ];

    $workspaceItems = [
        'overview' => ['Overview', 'home'],
        'trends' => ['Trends', 'chart'],
        'location_company' => ['Location & Company', 'building'],
        'analysis' => ['Analysis', 'grid'],
        'management' => ['Management', 'pie'],
    ];

    $locationMax = 1;
    foreach ($allLocations as $row) {
        $locationMax = max($locationMax, abs((float) $row['total']));
    }

    $companyMax = 1;
    foreach ($companyTotals as $row) {
        $companyMax = max($companyMax, abs((float) $row['total']));
    }

    $reasonMax = 1;
    foreach ($allReasons as $row) {
        $reasonMax = max($reasonMax, abs((float) $row['total']));
    }

    $typeMax = 1;
    foreach ($allTypes as $row) {
        $typeMax = max($typeMax, abs((float) $row['total']));
    }

    $warehouseMax = 1;
    foreach ($warehouseTotals as $row) {
        $warehouseMax = max($warehouseMax, abs((float) $row['total']));
    }

    $sourceMax = 1;
    foreach ($sourceTotals as $row) {
        $sourceMax = max($sourceMax, abs((float) $row['total']));
    }
}

if ($armDashboardFragment) {
    ob_start();
    include __DIR__ . '/helpers/adjustment_dashboard_view.php';
    $armTabHtml = ob_get_clean();
    $armTabPayload = json_encode([
        'patch' => 'V2.460', 'workspace' => $workspace,
        'html' => $armTabHtml, 'publication' => arm_tabs_publication_html($publicationNoticeBatches),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('Server-Timing: ordesk_tab;dur=' . number_format((microtime(true)-$armTabRequestStarted)*1000, 2, '.', ''));
    if ($armTabPayload === false) {
        http_response_code(500);
        echo '{"error":"Unable to render dashboard tab."}';
    } else {
        echo $armTabPayload;
    }
    exit;
}

if ($view === 'import') {
    // V2.443: Avoid full-table COUNT/DISTINCT scans just to open Import Excel.
    // The import screen needs to be operational immediately; exact deletion
    // counts are determined by the delete action itself, not by initial page load.
    $availableImportYearRows = arm_available_years($conn);
    $availableImportYears = [];
    foreach ($availableImportYearRows as $availableImportYearRow) {
        $availableImportYears[intval($availableImportYearRow['report_year'] ?? 0)] = true;
    }

    $missingImportYears = [];
    foreach (arm_import_expected_years() as $expectedYear) {
        $expectedYear = intval($expectedYear);
        if ($expectedYear >= 2000 && !isset($availableImportYears[$expectedYear])) {
            $missingImportYears[] = $expectedYear;
        }
    }

    $repairWorkbook = arm_latest_stored_workbook($conn);
    $recentBatches = arm_rows(
        $conn,
        'SELECT * FROM audit_adjustment_import_batches ORDER BY id DESC LIMIT 12'
    );

    if ($batchId) {
        $batchRows = arm_rows(
            $conn,
            "SELECT * FROM audit_adjustment_import_batches WHERE id={$batchId} LIMIT 1"
        );
        $importBatch = $batchRows[0] ?? null;

        if ($importBatch) {
            $importRows = arm_rows(
                $conn,
                "SELECT *
                 FROM audit_adjustment_import_rows
                 WHERE batch_id={$batchId}
                 ORDER BY FIELD(validation_status,'ERROR','WARNING','VALID','IMPORTED'),
                          source_sheet,
                          source_row
                 LIMIT 200"
            );

            $importSheetSummary = arm_rows(
                $conn,
                "SELECT
                    source_sheet,
                    COUNT(*) AS total_rows,
                    SUM(validation_status='ERROR') AS error_rows,
                    SUM(validation_status='WARNING') AS warning_rows,
                    SUM(import_action IN ('NEW','SOURCE_DUPLICATE')) AS new_rows,
                    SUM(import_action='SOURCE_DUPLICATE') AS source_duplicate_rows,
                    SUM(import_action='UPDATE') AS update_rows,
                    SUM(import_action='UNCHANGED') AS unchanged_rows,
                    SUM(validation_status='IMPORTED') AS imported_rows
                 FROM audit_adjustment_import_rows
                 WHERE batch_id={$batchId}
                 GROUP BY source_sheet
                 ORDER BY source_sheet"
            );
        }
    }

    $importResetSummary = [
        'records' => null,
        'batches' => null,
        'years_label' => 'Deferred for large-dataset performance',
    ];
    $allAdjustmentSummary = ['records' => null];
}

$inventoryBatchMode = $importBatch
    ? ail_is_inventory_batch_row($importBatch)
    : false;

if ($inventoryBatchMode) {
    $inventorySourceMetrics = json_decode(
        (string) ($importBatch['source_metrics_json'] ?? ''),
        true
    ) ?: [];

    $importSheetSummary = [];

    foreach ((array) ($inventorySourceMetrics['sheets'] ?? []) as $sheetName => $sheetSummary) {
        $sheetRecordCount = intval($sheetSummary['records'] ?? 0);

        $importSheetSummary[] = [
            'source_sheet' => $sheetName,
            'total_rows' => $sheetRecordCount,
            'error_rows' => intval($sheetSummary['errors'] ?? 0),
            'warning_rows' => intval($sheetSummary['warnings'] ?? 0),
            'new_rows' => $sheetRecordCount,
            'source_duplicate_rows' => 0,
            'update_rows' => 0,
            'unchanged_rows' => 0,
            'imported_rows' => $importBatch['status'] === 'COMMITTED'
                ? $sheetRecordCount
                : 0,
        ];
    }
}

$inventoryAsyncStatus = $inventoryBatchMode
    ? strtoupper((string) ($importBatch['status'] ?? ''))
    : '';
$inventoryAsyncActive = in_array(
    $inventoryAsyncStatus,
    ['PROCESSING', 'COMMITTING'],
    true
);
$inventoryAsyncState = [];

if ($inventoryAsyncActive) {
    $inventoryAsyncField = $inventoryAsyncStatus === 'COMMITTING'
        ? 'committed_metrics_json'
        : 'source_metrics_json';
    $inventoryAsyncState = json_decode(
        (string) ($importBatch[$inventoryAsyncField] ?? ''),
        true
    ) ?: [];
}
arm_open_mark('report_data');
if ($armOpenProfile && !headers_sent()) {
    $parts = [];
    foreach ($armOpenTimings as $label=>$duration) $parts[] = 'ordesk_' . $label . ';dur=' . number_format($duration,2,'.','');
    $parts[] = 'ordesk_before_html;dur=' . number_format((microtime(true)-$armTabRequestStarted)*1000,2,'.','');
    header('Server-Timing: ' . implode(',',$parts));
}
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Adjustment Report | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608">
<link rel="stylesheet" href="assets/adjustment_download_report.css?v=2.517">
<style>
*{box-sizing:border-box;font-family:Inter,"Segoe UI",Arial,sans-serif}html,body{max-width:100%;overflow-x:hidden}body{margin:0;background:#f4f7fb;color:#17376c}.main{margin-left:260px;padding:28px}.hero,.panel{background:#fff;border:1px solid #e0e8f7;border-radius:18px;box-shadow:0 8px 24px rgba(18,61,120,.06);padding:20px;margin-bottom:18px}.hero{display:flex;justify-content:space-between;gap:18px;align-items:flex-start}.hero h1{margin:0;color:#174793;font-size:28px}.hero p{margin:7px 0 0;color:#6b7890;font-weight:600}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-top:15px}.tab,.btn{border:0;border-radius:10px;padding:10px 13px;font-weight:800;text-decoration:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px}.tab{background:#eef4ff;color:#2453a5}.tab.active,.btn-primary{background:#245ac4;color:#fff}.btn-success{background:#16864a;color:#fff}.btn-danger{background:#c93636;color:#fff}.btn-warning{background:#d97706;color:#fff}.btn-light{background:#eef3fb;color:#254b8f}.btn-sm{padding:7px 10px;font-size:12px}.alert{padding:13px 15px;border-radius:12px;margin-bottom:14px;font-weight:800}.alert.success{background:#e2f8ea;color:#157541}.alert.error{background:#ffe4e4;color:#ac2424}.grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:12px}.dashboard-kpis{margin-bottom:18px}.stat{background:#fff;border:1px solid #e0e8f7;border-radius:17px;padding:15px 13px;min-width:0;min-height:118px;display:flex;flex-direction:column;justify-content:center}.stat span{display:block;color:#6b7890;font-weight:800;font-size:11px;line-height:1.25;text-transform:uppercase;min-height:28px}.stat strong{display:block;max-width:100%;margin-top:7px;font-size:clamp(16px,1.15vw,21px);line-height:1.08;letter-spacing:-.55px;color:#174793;white-space:nowrap;overflow:visible;text-overflow:clip;font-variant-numeric:tabular-nums}.stat small{display:block;margin-top:7px;color:#7a879a;font-size:10.5px;font-weight:750}.stat.positive strong{color:#16864a}.stat.negative strong{color:#b42318}.dashboard-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;align-items:end}.dashboard-filter-grid .search-wide{grid-column:span 2}.dashboard-filter-actions{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-top:12px;flex-wrap:wrap}.dashboard-year-note{display:inline-flex;align-items:center;gap:6px;color:#607089;font-size:11px;font-weight:750}.trend-value{display:block;font-size:9.5px;font-weight:900;color:#315786;white-space:nowrap;margin-bottom:4px}.trend-records{display:block;font-size:9px;color:#8490a2;font-weight:750;margin-top:2px}.section-title{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:14px}.section-title h2{margin:0;color:#174793;font-size:20px}.meta{color:#6b7890;font-size:12px;font-weight:650;margin-top:4px}.filter-bar{display:grid;grid-template-columns:minmax(250px,2fr) repeat(7,minmax(112px,1fr));gap:9px;align-items:end}.filter-bar input,.filter-bar select,input,select,textarea{width:100%;border:1px solid #ced9ea;border-radius:9px;padding:10px;background:#fff;color:#203b68;min-height:40px}.form-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}.form-group label{display:block;font-size:11px;font-weight:900;color:#4b5c75;margin-bottom:6px;text-transform:uppercase}.wide{grid-column:1/-1}.two{grid-column:span 2}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.table-wrap{overflow:hidden;border:1px solid #e0e8f7;border-radius:14px}table{width:100%;border-collapse:collapse;table-layout:fixed}th{background:#edf4ff;color:#244e96;font-size:10.5px;text-transform:uppercase;text-align:left;padding:10px}td{padding:11px 10px;border-bottom:1px solid #edf1f7;vertical-align:middle;color:#33445f;font-size:12.5px;overflow:hidden;text-overflow:ellipsis}td strong,td .one{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}.sub{font-size:11px;color:#78869a;margin-top:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.pill{display:inline-flex;padding:5px 8px;border-radius:999px;font-size:10.5px;font-weight:900;white-space:nowrap}.pill.green{background:#dcf7e8;color:#13733c}.pill.orange{background:#fff0d4;color:#a45b00}.pill.red{background:#ffe2e2;color:#a82121}.pill.blue{background:#e4efff;color:#1851a4}.pill.gray{background:#edf0f5;color:#5e6879}.records-table .c-ref{width:14%}.records-table .c-type{width:15%}.records-table .c-location{width:14%}.records-table .c-item{width:18%}.records-table .c-reason{width:15%}.records-table .c-qty{width:10%}.records-table .c-state{width:9%}.records-table .c-action{width:5%;text-align:center}.footer{display:flex;justify-content:space-between;gap:12px;align-items:center;margin-top:13px}.pagination{display:flex;gap:5px;align-items:center}.pagination a{padding:7px 10px;border-radius:8px;background:#eef4ff;color:#2453a5;text-decoration:none;font-weight:800;font-size:12px}.pagination a.active{background:#245ac4;color:#fff}.smart-search{position:relative}.suggestions{position:absolute;left:0;right:0;top:44px;background:#fff;border:1px solid #d5e1f1;border-radius:12px;box-shadow:0 12px 30px rgba(18,61,120,.15);z-index:30;display:none;max-height:320px;overflow:auto}.suggestions.open{display:block}.suggestion{display:block;padding:10px 12px;border-bottom:1px solid #eef2f7;text-decoration:none;color:#17376c}.suggestion:last-child{border-bottom:0}.suggestion b{display:block}.suggestion span{display:block;color:#748196;font-size:11px;margin-top:3px}.rank-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}.mini-list{display:grid;gap:5px}.mini-row{display:grid;grid-template-columns:1fr auto;gap:10px;padding:9px 0;border-bottom:1px solid #edf1f7}.trend{display:grid;grid-template-columns:repeat(12,minmax(0,1fr));gap:7px;align-items:end;min-height:210px;padding-top:16px}.monthbar{text-align:center}.barwrap{height:150px;display:flex;align-items:flex-end;justify-content:center}.bar{width:70%;min-height:4px;border-radius:7px 7px 2px 2px;background:#2d67c7}.bar.neg{background:#c55353}.monthbar small{display:block;font-weight:800;color:#6b7890;margin-top:6px}.quality-strip{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.quality-box{border:1px solid #dce6f5;border-radius:13px;padding:12px;background:#f8fbff}.quality-box b{display:block;font-size:18px;color:#174793}.quality-box span{font-size:11px;color:#667085;font-weight:700}.import-steps{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.step{border:1px solid #dce6f5;border-radius:13px;padding:12px}.step b{color:#174793}.upload{border:1.5px dashed #91afe1;background:#f8fbff;border-radius:14px;padding:16px}.recon{display:grid;grid-template-columns:repeat(6,1fr);gap:8px}.recon div{background:#f6f9fe;border-radius:11px;padding:10px}.recon label{display:block;font-size:10px;color:#76849a;font-weight:900;text-transform:uppercase}.recon strong{display:block;margin-top:5px;color:#174793}.recon.ok{border:1px solid #bfe6ce;background:#f0fbf5;padding:10px;border-radius:13px}.bulk-wrap{overflow:auto;border:1px solid #dce6f5;border-radius:13px}.bulk-table{min-width:1800px;table-layout:auto}.bulk-table th{position:sticky;top:0}.bulk-table input,.bulk-table select{min-width:120px;padding:8px}.bulk-table .wide-in{min-width:180px}.detail-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}.detail-box{background:#f6f9fe;border:1px solid #e0e8f7;border-radius:12px;padding:12px}.detail-box label{display:block;font-size:10px;color:#748196;text-transform:uppercase;font-weight:900}.detail-box b{display:block;margin-top:5px;overflow-wrap:anywhere}.timeline{display:grid;gap:0}.timeline-item{padding:0 0 14px 20px;border-left:2px solid #dce6f5;position:relative;margin-left:6px}.timeline-item:before{content:"";position:absolute;left:-6px;top:2px;width:10px;height:10px;border-radius:50%;background:#2d67c7}.empty{text-align:center;padding:25px;color:#748196;font-weight:800}.source-note{background:#fff7df;border:1px solid #efdaa0;border-radius:12px;padding:12px;color:#805700;font-weight:700}.lock-list{display:flex;gap:7px;flex-wrap:wrap}.lock-chip{padding:6px 9px;border-radius:999px;background:#fff0d4;color:#9a5a00;font-size:11px;font-weight:900}.sheet-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.sheet-card{border:1px solid #dce6f5;border-radius:12px;padding:12px;background:#f8fbff;min-width:0}.sheet-card b{display:block;color:#174793;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.month-calc-table td,.month-calc-table th{white-space:nowrap}.money-pos{color:#13733c;font-weight:800}.money-neg{color:#b42318;font-weight:800}.company-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.company-card{border:1px solid #dce6f5;border-radius:14px;padding:14px;background:#f8fbff}.company-card span{display:block;color:#6b7890;font-size:11px;font-weight:900;text-transform:uppercase}.company-card .company-split{display:flex;gap:10px;flex-wrap:wrap;margin-top:8px;padding-top:8px;border-top:1px solid #e6edf8}.company-card .company-split em{font-style:normal;font-size:10.5px;font-weight:800}.compact-empty{padding:14px 4px;text-align:left;font-size:12px}.company-card strong{display:block;color:#174793;font-size:20px;margin-top:6px}.company-card small{display:block;color:#6b7890;font-weight:700;margin-top:4px}
.ms-field{position:relative;min-width:0}.ms-wrap{position:relative}.ms-trigger{width:100%;min-height:40px;border:1px solid #ced9ea;border-radius:9px;padding:0 10px;background:#fff;color:#203b68;font-weight:800;display:flex;align-items:center;justify-content:space-between;gap:8px;cursor:pointer;text-align:left}.ms-summary{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.ms-menu{display:none;position:absolute;z-index:1000;top:calc(100% + 6px);left:0;width:max(100%,285px);max-width:min(360px,calc(100vw - 32px));background:#fff;border:1px solid #d5e1f1;border-radius:12px;box-shadow:0 18px 40px rgba(24,58,112,.18);padding:8px}.ms-field.open .ms-menu{display:block}.ms-field.open .ms-trigger{border-color:#7ca7e4;box-shadow:0 0 0 3px rgba(48,108,199,.08)}.ms-search{width:100%;height:34px!important;min-height:34px!important;margin-bottom:7px;padding:0 9px!important}.ms-option{display:flex!important;align-items:center;gap:8px;padding:8px 7px;border-radius:8px;color:#354f73!important;font-size:11px!important;font-weight:750!important;text-transform:none!important;cursor:pointer;margin:0!important}.ms-option:hover{background:#f3f7fd}.ms-option.quarter-hidden{display:none!important}.ms-option input{width:15px!important;height:15px!important;min-height:0!important;margin:0;accent-color:#245ac4}.ms-select-all{border-bottom:1px solid #edf1f7;font-weight:900!important;color:#234e8c!important}.ms-options{max-height:220px;overflow:auto}.ms-empty{padding:14px 8px;text-align:center;color:#7a889c;font-size:10px;font-weight:800}.filter-apply{display:flex;align-items:end}.filter-apply .btn{width:100%;min-height:40px}

/* V433 — Adjustment dashboard uses the same visual grammar as Charges Monitoring. */
.approved-adjustment-hero{padding:20px 22px;margin-bottom:16px;align-items:flex-start}.approved-adjustment-hero h1{font-size:28px;letter-spacing:-.5px;color:#154692}.approved-adjustment-hero p{font-size:13px}.hero-copy{min-width:0}.hero-side{max-width:520px;display:flex;flex-direction:column;align-items:flex-end;gap:10px}.hero-info{display:flex;align-items:flex-start;gap:9px;max-width:410px;background:#edf5ff;border-radius:14px;padding:11px 13px;color:#466384;font-size:10.5px;font-weight:750;line-height:1.4}.hero-info-icon{width:20px;height:20px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;background:#2e6fce;color:#fff;font-size:12px;font-weight:900}.workspace-tabs{display:flex;align-items:stretch;gap:6px;border-bottom:1px solid #dce6f5;margin:0 4px 14px;overflow-x:auto;scrollbar-width:thin}.workspace-tab{height:48px;display:inline-flex;align-items:center;gap:8px;padding:0 16px;text-decoration:none;color:#4d6485;font-size:11px;font-weight:850;white-space:nowrap;border-bottom:2px solid transparent}.workspace-tab.active{color:#1764ce;border-bottom-color:#1764ce;background:#f5f9ff}.workspace-icon{width:18px;height:18px;display:inline-flex;align-items:center;justify-content:center}.workspace-icon svg,.kpi-icon svg{width:100%;height:100%;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}.filter-shell{padding:0!important;margin-bottom:16px!important;overflow:visible!important;position:relative;z-index:20}.filter-shell>summary{list-style:none;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:12px;padding:11px 14px;color:#27518d}.filter-shell>summary::-webkit-details-marker{display:none}.filter-shell>summary span:first-child{display:flex;align-items:center;gap:10px;min-width:0}.filter-shell>summary b{font-size:11px}.filter-shell>summary small{color:#7b8798;font-size:9.5px;font-weight:750;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.filter-summary-action{font-size:9.5px;font-weight:900;color:#1764ca}.filter-shell[open]>summary{border-bottom:1px solid #e5ecf6}.filter-shell .dashboard-filter-grid{padding:14px}.filter-shell .dashboard-filter-actions{padding:0 14px 14px}.adjustment-dashboard{display:flex;flex-direction:column;gap:14px}.adjustment-dashboard>.panel,.adjustment-dashboard .overview-lower>.panel,.adjustment-dashboard .workspace-two-column>.panel{margin-bottom:0;box-shadow:none;border-radius:16px;padding:16px}.adjustment-kpi-panel{padding:12px!important}.adjustment-kpi-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px}.adjustment-kpi{min-width:0;min-height:94px;border:1px solid #e0e9f6;border-radius:14px;padding:12px;display:flex;align-items:center;gap:11px}.adjustment-kpi>div{min-width:0}.adjustment-kpi .kpi-icon{width:36px;height:36px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;padding:8px}.adjustment-kpi span:not(.kpi-icon){display:block;color:#36557f;font-size:9px;text-transform:uppercase;font-weight:900}.adjustment-kpi strong{display:block;margin-top:7px;color:#173e7b;font-size:clamp(15px,1.05vw,18px);line-height:1.05;white-space:nowrap;letter-spacing:-.25px}.adjustment-kpi small{display:block;margin-top:5px;color:#718098;font-size:10px;font-weight:750}.adjustment-kpi.records{background:#f3f8ff}.adjustment-kpi.records .kpi-icon{background:#e1edff;color:#1764d2}.adjustment-kpi.net{background:#f4f8ff}.adjustment-kpi.net .kpi-icon{background:#e6efff;color:#2c65bf}.adjustment-kpi.positive{background:#f3fbf7}.adjustment-kpi.positive .kpi-icon{background:#e3f6eb;color:#16884c}.adjustment-kpi.negative{background:#fff5f5}.adjustment-kpi.negative .kpi-icon{background:#ffe6e7;color:#d43e49}.adjustment-kpi.sku{background:#f8f5ff}.adjustment-kpi.sku .kpi-icon{background:#eee7ff;color:#7745c8}.adjustment-kpi.qty{background:#fffaf0}.adjustment-kpi.qty .kpi-icon{background:#fff0cc;color:#d39200}.adjustment-kpi.positive strong{color:#16864a}.adjustment-kpi.negative strong{color:#b42318}.approved-adjustment-trend{min-height:330px}.panel-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:13px}.panel-head h2{margin:0;color:#174793;font-size:18px}.panel-head .sub{margin-top:4px;color:#6b7890;font-size:11px;font-weight:650}.trend-panel-head{align-items:flex-start}.trend-toolbar{display:flex;align-items:center;gap:12px;flex-wrap:wrap;justify-content:flex-end}.trend-control{display:flex;align-items:center;gap:7px}.trend-control-label{font-size:10px;font-weight:900;color:#284e84;white-space:nowrap}.trend-switch{display:inline-flex;padding:2px;border:1px solid #dbe5f2;background:#f5f8fc;border-radius:9px;gap:3px}.trend-switch a{display:inline-flex;align-items:center;justify-content:center;padding:7px 11px;border-radius:7px;text-decoration:none;color:#4a6485;font-size:10px;font-weight:900;white-space:nowrap}.trend-switch a.active{background:#1767d5;color:#fff}.approved-bars{height:230px;display:grid;align-items:end;gap:8px;padding:18px 4px 0}.approved-bars .bar-col{text-align:center;min-width:0}.approved-bars .bar-value{display:block;font-size:9px;font-weight:900;color:#224d8c;white-space:nowrap;margin-bottom:5px}.approved-bars .bar-stick{width:58%;margin:0 auto;background:#4d82dd;border-radius:5px 5px 1px 1px;min-height:7px}.approved-bars .bar-stick.neg{background:#c55353}.approved-bars .bar-label{display:block;margin-top:7px;font-size:9px;font-weight:900;color:#385983}.approved-bars .bar-label small{display:block;margin-top:3px;color:#7c899b;font-size:8px;font-weight:750}.overview-lower,.workspace-two-column{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.overview-card{min-height:260px}.view-all{display:inline-flex;align-items:center;gap:6px;color:#1764c8;text-decoration:none;font-size:10px;font-weight:900;padding:7px 10px;border:1px solid #d9e6f6;border-radius:9px}.view-all:hover{background:#f1f6fd}.rank-table,.breakdown-table{display:grid;gap:0}.rank-row{display:grid;grid-template-columns:52px minmax(80px,1fr) 72px 110px minmax(100px,1fr);gap:10px;align-items:center;min-height:34px;padding:6px 8px;border-bottom:1px solid #edf1f7;font-size:10px;color:#415c81}.rank-row strong{text-align:right;color:#183f7d;white-space:nowrap}.rank-head,.breakdown-head{background:#f4f7fc;border-radius:7px;text-transform:uppercase;color:#718099;font-size:8px;font-weight:900}.rank-pill{width:24px;height:24px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:900;background:#e8f1fd;color:#285caa}.rank-1{background:#fff1bf;color:#8f6500}.rank-2{background:#edf2f7;color:#627187}.rank-3{background:#f7e6d4;color:#8d5a27}.progress-track{display:block;height:8px;background:#edf3fb;border-radius:99px;overflow:hidden}.progress-track i{display:block;height:100%;background:#4b83df;border-radius:99px}.breakdown-row{display:grid;grid-template-columns:minmax(130px,1.4fr) 70px 112px minmax(115px,1fr);gap:10px;align-items:center;min-height:39px;padding:7px 8px;border-bottom:1px solid #edf1f7;font-size:10px;color:#456084}.breakdown-name{font-weight:850;color:#284e84}.breakdown-row strong{color:#173f7c;white-space:nowrap}.share-cell{display:grid;grid-template-columns:42px minmax(60px,1fr);gap:7px;align-items:center}.share-cell b{font-size:9px;color:#60728e}.full-breakdown-panel{align-self:start}.full-breakdown-list{max-height:620px;overflow:auto;padding-right:4px}.hbar-row{display:grid;grid-template-columns:minmax(120px,170px) minmax(0,1fr) minmax(92px,110px);gap:10px;align-items:center;min-height:34px}.hbar-name{font-size:11px;font-weight:850;color:#2c4d7d;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.25}.hbar-name small{display:block;margin-top:2px;color:#8a96a8;font-size:8px;font-weight:700}.hbar-track{height:10px;background:#edf3fb;border-radius:999px;overflow:hidden}.hbar-fill{height:100%;background:#3772d8;border-radius:999px}.hbar-value{font-size:10px;font-weight:850;color:#31527f;text-align:right;white-space:nowrap}.full-list-count{display:inline-flex;align-items:center;justify-content:center;border:1px solid #dce7f5;background:#f6f9fe;color:#44678f;border-radius:999px;padding:5px 8px;font-size:9px;font-weight:900;white-space:nowrap}.management-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.summary-box{border:1px solid #e0e9f5;border-radius:13px;padding:12px;min-width:0}.summary-box span{display:block;color:#718099;font-size:9px;text-transform:uppercase;font-weight:900}.summary-box b{display:block;margin-top:6px;color:#174793;font-size:16px;overflow-wrap:anywhere}.summary-box small{display:block;color:#75839a;font-size:10px;margin-top:4px;font-weight:700}.full-company-summary{grid-template-columns:repeat(2,minmax(0,1fr))}
@media(max-width:1320px){.adjustment-kpi-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.hero-side{max-width:520px}}
@media(max-width:1000px){.approved-adjustment-hero{align-items:flex-start}.hero-side{max-width:100%;width:100%;align-items:flex-start}.overview-lower,.workspace-two-column{grid-template-columns:1fr}.trend-panel-head{flex-direction:column}.trend-toolbar{justify-content:flex-start}.rank-row{grid-template-columns:44px minmax(80px,1fr) 64px 96px minmax(80px,1fr)}}
@media(max-width:700px){.adjustment-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.approved-adjustment-hero h1{font-size:24px}.trend-toolbar{width:100%}.trend-control{width:100%;align-items:flex-start;flex-direction:column}.trend-switch{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}.trend-switch a{width:100%}.rank-row{grid-template-columns:34px minmax(72px,1fr) 62px 90px}.rank-row>span:last-child{display:none}.breakdown-row{grid-template-columns:minmax(120px,1fr) 60px 96px}.breakdown-row>span:last-child{display:none}.filter-shell>summary small{display:none}.management-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.full-company-summary{grid-template-columns:1fr}}
@media(max-width:480px){.adjustment-kpi-grid{grid-template-columns:1fr}.workspace-tab{padding:0 13px}.approved-bars{overflow-x:auto}.hero-actions{width:100%}.hero-actions .btn{flex:1}.management-grid{grid-template-columns:1fr}.rank-row{grid-template-columns:34px minmax(70px,1fr) 84px}.rank-row>span:nth-child(3){display:none}.breakdown-row{grid-template-columns:minmax(100px,1fr) 92px}.breakdown-row>span:nth-child(2){display:none}}

@media(max-width:1350px){.grid{grid-template-columns:repeat(3,1fr)}.dashboard-filter-grid{grid-template-columns:repeat(3,1fr)}.dashboard-filter-grid .search-wide{grid-column:span 2}.filter-bar{grid-template-columns:repeat(4,1fr)}.filter-bar .smart-search{grid-column:span 2}.rank-grid{grid-template-columns:1fr}.recon{grid-template-columns:repeat(3,1fr)}}
@media(max-width:980px){.main{margin-left:0;padding:16px}.hero{flex-direction:column}.grid,.quality-strip{grid-template-columns:repeat(2,1fr)}.dashboard-filter-grid{grid-template-columns:repeat(2,1fr)}.sheet-grid,.company-summary{grid-template-columns:1fr 1fr}.filter-bar,.form-grid,.detail-grid{grid-template-columns:1fr 1fr}.trend{grid-template-columns:repeat(6,1fr)}.records-table thead{display:none}.records-table,.records-table tbody,.records-table tr,.records-table td{display:block;width:100%!important}.records-table tr{padding:10px;border-bottom:1px solid #e8eef7}.records-table td{border:0;padding:5px 8px;text-align:left!important}.records-table td:before{content:attr(data-label);font-size:10px;font-weight:900;color:#75839a;text-transform:uppercase;display:block;margin-bottom:2px}.footer{flex-direction:column;align-items:flex-start}.import-steps{grid-template-columns:1fr 1fr}}
@media(max-width:600px){.grid,.quality-strip,.filter-bar,.form-grid,.detail-grid,.import-steps,.recon,.sheet-grid,.company-summary,.dashboard-filter-grid{grid-template-columns:1fr}.dashboard-filter-grid .search-wide{grid-column:auto}.filter-bar .smart-search,.two,.wide{grid-column:auto}.trend{grid-template-columns:repeat(3,1fr)}}
.actions .btn[disabled]{opacity:.52;cursor:not-allowed;box-shadow:none;filter:grayscale(.15)}
.overview-analysis .panel-head>div{min-width:0}.overview-analysis .sub{white-space:normal}.overview-analysis .view-all{flex:0 0 auto}.overview-analysis .hbar-row{grid-template-columns:minmax(90px,1fr) minmax(0,1fr) minmax(70px,110px)}

/* V2.474: Self-contained display script. */
/* V2.473: Display controls change already-rendered record values only. */
.adjustment-display-bar,.adjustment-kpi-toolbar{display:flex;justify-content:flex-end}
.adjustment-kpi-toolbar{margin-bottom:10px}
.adjustment-display-switch{display:inline-flex;gap:3px;padding:2px;border:1px solid #dbe5f2;border-radius:9px;background:#f5f8fc}
.adjustment-display-switch button{border:0;border-radius:7px;padding:7px 10px;background:transparent;color:#4a6485;font-size:10px;font-weight:900;font-family:inherit;cursor:pointer;min-height:32px;white-space:nowrap}
.adjustment-display-switch button.active{background:#1767d5;color:white}
.adjustment-display-switch button:focus-visible{outline:2px solid #174793;outline-offset:2px}
.adjustment-record-value{display:inline}
.adjustment-kpi strong>.adjustment-record-value,.summary-box b>.adjustment-record-value{display:inline;font:inherit;color:inherit;text-transform:none}
.adjustment-kpi strong{white-space:normal;line-height:1.15}
@media(max-width:700px){.adjustment-record-display .adjustment-display-switch{width:100%;display:grid;grid-template-columns:repeat(3,minmax(0,1fr))}.adjustment-display-bar .adjustment-record-display{width:100%}}

/* V2.477: Overview keeps counts simple and places % beside movement values only. */
.approved-adjustment-trend{min-height:370px}
.approved-bars{height:270px;padding-bottom:10px}
.approved-bars .bar-label{min-height:48px;line-height:1.15}
.approved-bars .bar-value{font-size:8px;letter-spacing:-.08px}
.approved-bars .bar-value .adjustment-record-value{display:inline-block;max-width:100%;white-space:nowrap;font:inherit;color:inherit}
.trend-bucket-metric{display:block;margin-top:3px;min-width:0;color:#7c899b;font-size:8px;font-weight:750;line-height:1.15}
.trend-bucket-metric-label{display:block;color:#60728e;font-size:7px;font-weight:900;text-transform:uppercase;letter-spacing:.02em}
.overview-analysis .hbar-name small{white-space:normal;line-height:1.2}
.overview-analysis .hbar-row{grid-template-columns:minmax(90px,1fr) minmax(0,1fr) minmax(118px,138px)}
.overview-analysis .hbar-value .adjustment-record-value{display:inline-block;max-width:100%;white-space:nowrap;font:inherit;color:inherit}
.overview-lower .rank-row{grid-template-columns:42px minmax(100px,1fr) 76px 132px minmax(82px,1fr)}
.overview-lower .breakdown-row{grid-template-columns:minmax(130px,1.35fr) 76px 132px minmax(105px,1fr)}
.overview-lower .rank-row strong .adjustment-record-value,.overview-lower .breakdown-row strong .adjustment-record-value{display:inline-block;white-space:nowrap;font:inherit;color:inherit}
.share-cell-bar-only{grid-template-columns:minmax(60px,1fr)}
@media(max-width:1180px){
    .approved-bars{height:285px}
    .overview-lower .rank-row{grid-template-columns:40px minmax(90px,1fr) 70px 122px minmax(76px,1fr);gap:7px}
    .overview-lower .breakdown-row{grid-template-columns:minmax(115px,1.25fr) 70px 122px minmax(95px,1fr);gap:7px}
}
@media(max-width:1000px){
    .overview-lower .rank-row{grid-template-columns:42px minmax(100px,1fr) 76px 132px minmax(90px,1fr)}
    .overview-lower .breakdown-row{grid-template-columns:minmax(130px,1.4fr) 76px 132px minmax(105px,1fr)}
}
@media(max-width:700px){
    .approved-adjustment-trend{min-height:390px}
    .approved-bars{height:295px;gap:5px}
    .approved-bars .bar-value{font-size:7.5px}
    .trend-bucket-metric{font-size:7.5px}
    .overview-lower .rank-row,.overview-lower .breakdown-row{grid-template-columns:1fr;gap:4px;padding:9px}
    .overview-lower .rank-head,.overview-lower .breakdown-head{display:none}
    .overview-analysis .hbar-row{grid-template-columns:1fr;gap:6px;padding:6px 0}
    .overview-analysis .hbar-value{text-align:left}
    .overview-lower .share-cell{grid-template-columns:minmax(80px,1fr)}
}

/* V2.479: One aligned period grid; shared Qty/SKU rows instead of repeated tiny labels. */
.adjustment-summary-scroll{overflow-x:auto;scrollbar-width:thin;padding:8px 0 5px;border-radius:10px}
.summary-period-grid{display:grid;grid-template-columns:72px repeat(var(--summary-periods),minmax(88px,1fr));grid-template-rows:235px 34px 40px 40px;column-gap:0;min-width:0}
.summary-period-plot{display:flex;flex-direction:column;justify-content:flex-end;align-items:center;min-width:0;padding:0 6px;border-bottom:1px solid #dce6f3}
.summary-period-value{display:block;margin-bottom:8px;font-size:11px;font-weight:850;line-height:1.3;color:#26538f;text-align:center;white-space:nowrap;font-variant-numeric:tabular-nums}
.summary-period-value .adjustment-record-value{display:block;font:inherit;color:inherit;white-space:nowrap}
.summary-period-value .summary-movement-share{display:block;margin-top:3px;color:#6c7f98;font-size:10px;font-weight:650}
.summary-period-bar{width:48%;max-width:46px;min-width:22px;flex-shrink:0;background:#4d82dd;border-radius:5px 5px 0 0}
.summary-period-plot.negative .summary-period-bar{background:#c55353}
.summary-period-plot.negative .summary-period-value,.summary-period-cell.negative strong{color:#b33d43}
.summary-grid-axis{grid-column:1;grid-row:1;border-bottom:1px solid #dce6f3}
.summary-period-heading,.summary-grid-label,.summary-period-cell{display:flex;align-items:center;min-width:0;border-bottom:1px solid #e4ebf5}
.summary-period-heading{justify-content:center;font-size:11px;font-weight:850;color:#365983;background:#f8fafd;letter-spacing:.03em}
.summary-grid-label{justify-content:flex-start;padding:0 10px;font-size:10px;font-weight:850;color:#536d90;white-space:nowrap}
.summary-label-period{background:#f8fafd}
.summary-period-cell{justify-content:center;padding:0 4px;border-left:1px solid #e8edf5;font-size:11px;font-variant-numeric:tabular-nums;white-space:nowrap}
.summary-period-cell strong{font-size:inherit;font-weight:750;color:#365b8c;white-space:nowrap}
.summary-qty-cell{background:#f1f6fd}
.summary-sku-cell{background:#f8f5fe}
.summary-sku-cell strong{color:#72519d}
/* V2.483: Stack Summary SKU totals and percentages within the shared row. */
.summary-sku-cell .summary-movement-share{display:block;margin-top:2px;color:#827199;font-size:9px;font-weight:650;line-height:1.15;text-align:center}
.adjustment-summary-key{margin:12px 0 0;font-size:10px;color:#718098;line-height:1.4}
@media(max-width:700px){.summary-period-grid{grid-template-columns:66px repeat(var(--summary-periods),minmax(88px,1fr))}.approved-adjustment-trend .trend-panel-head{flex-direction:column}.approved-adjustment-trend .trend-toolbar{justify-content:flex-start;gap:10px}}
/* V2.481: Quantity row and separate SKU row under Records. */
.adjustment-sku-grid{margin-top:10px}
.adjustment-kpi.sum{background:#f4f8ff}
.adjustment-kpi.sum .kpi-icon{background:#e6efff;color:#2c65bf}
/* V2.484: Separate metric and format controls; purple SKU bars and selected-row cue. */
[data-adjustment-summary][data-summary-metric="sku"] .summary-period-bar{background:#8056cd}
[data-adjustment-summary][data-summary-metric="sku"] .summary-period-value{color:#72519d}
[data-adjustment-summary] .summary-period-plot.negative .summary-period-bar{background:#c55353}
[data-adjustment-summary] .summary-period-plot.negative .summary-period-value{color:#b33d43}
.summary-metric-control .adjustment-display-switch button.active[data-adjustment-graph-metric="sku"]{background:#8056cd;color:#fff}
.summary-grid-label.is-selected-summary-row{box-shadow:inset 3px 0 #1767d5;color:#174793}
.summary-grid-label.summary-sku-cell.is-selected-summary-row{box-shadow:inset 3px 0 #8056cd;color:#72519d}
.summary-qty-cell .summary-movement-share{display:block;margin-top:2px;font-size:9px;font-weight:650;line-height:1.15;text-align:center;color:#718098}
.summary-period-bar{transition:height 160ms ease,background-color 160ms ease}
@media(prefers-reduced-motion:reduce){.summary-period-bar{transition:none}}
@media(max-width:700px){.summary-metric-control .adjustment-display-switch{width:100%;display:grid;grid-template-columns:repeat(2,minmax(0,1fr))}}
/* V2.485: Paired Qty/SKU bars, readable period width and explicit independent-scale legend. */
.summary-primary-series,.summary-secondary-series{height:100%;min-width:0;width:100%;display:flex;flex-direction:column;justify-content:flex-end;align-items:center}
[data-adjustment-summary] [hidden]{display:none!important}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-grid{grid-template-columns:72px repeat(var(--summary-periods),minmax(168px,1fr))}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-plot{flex-direction:row;align-items:flex-end;gap:8px}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-bar{width:54%;max-width:36px}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-value{font-size:10px}
[data-adjustment-summary][data-summary-metric="both"] .summary-secondary-series .summary-period-bar{background:#8056cd}
[data-adjustment-summary][data-summary-metric="both"] .summary-secondary-series .summary-period-value{color:#72519d}
[data-adjustment-summary][data-summary-metric="both"] .summary-secondary-series.negative .summary-period-bar{background:#c55353}
[data-adjustment-summary][data-summary-metric="both"] .summary-secondary-series.negative .summary-period-value{color:#b33d43}
.summary-series-label{font-size:9px;color:#718098;font-weight:750;line-height:1.2;margin-bottom:3px}
.summary-both-legend{display:flex;align-items:center;flex-wrap:wrap;gap:8px 16px;margin-bottom:8px;font-size:10px;color:#536d90}
.summary-both-legend>span{display:inline-flex;align-items:center;gap:5px;font-weight:850}
.summary-both-legend i{width:8px;height:8px;border-radius:2px;background:#4d82dd}.summary-both-legend i.legend-sku{background:#8056cd}
.summary-both-legend small{font-weight:650;color:#718098}
@media(max-width:700px){.summary-metric-control .adjustment-display-switch{grid-template-columns:repeat(3,minmax(0,1fr))}}
/* V2.486: All periods laid out within the panel; smaller screens wrap complete period cards. */
[data-adjustment-summary] .adjustment-summary-scroll{overflow:visible;max-width:100%;padding-bottom:0}
[data-adjustment-summary] .summary-period-grid,[data-adjustment-summary][data-summary-metric="both"] .summary-period-grid{grid-template-columns:60px repeat(var(--summary-periods),minmax(0,1fr));grid-template-rows:auto;gap:0;width:100%;min-width:0}
.summary-period-card,.summary-axis{display:grid;grid-template-rows:235px 34px 44px 44px;min-width:0}
.summary-axis .summary-grid-axis{grid-column:auto;grid-row:auto}
.summary-period-card .summary-period-plot{padding:0 3px}
.summary-period-card .summary-period-heading{letter-spacing:0}
.summary-period-card .summary-period-cell{padding:0 2px;min-width:0;text-align:center}
.summary-period-card .summary-period-cell strong{font-size:10px;min-width:0;overflow-wrap:anywhere;white-space:normal}
.summary-inline-label{display:none}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-plot{gap:4px}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-plot .summary-period-value{display:none}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-plot .summary-series-label{font-size:8px}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-bar{max-width:22px;width:65%}
@media(max-width:1400px){
 [data-adjustment-summary] .summary-period-grid,[data-adjustment-summary][data-summary-metric="both"] .summary-period-grid{grid-template-columns:repeat(6,minmax(0,1fr));gap:14px 8px}
 .summary-axis{display:none}
 .summary-period-card{border:1px solid #e2eaf5;border-radius:9px;overflow:hidden}
 .summary-inline-label{display:block;font-size:9px;color:#718098;font-weight:750;margin-right:5px}
 .summary-period-card .summary-period-cell{justify-content:space-between;padding:0 6px}
 .summary-period-card .summary-period-cell strong{font-size:11px;text-align:right}
}
@media(max-width:1000px){[data-adjustment-summary] .summary-period-grid,[data-adjustment-summary][data-summary-metric="both"] .summary-period-grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:600px){[data-adjustment-summary] .summary-period-grid,[data-adjustment-summary][data-summary-metric="both"] .summary-period-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:370px){[data-adjustment-summary] .summary-period-grid,[data-adjustment-summary][data-summary-metric="both"] .summary-period-grid{grid-template-columns:minmax(0,1fr)}}
/* V2.488: Compact unit labels above bars; keep exact values in rows below. */
[data-adjustment-summary][data-summary-metric="both"] .summary-series-label{font-size:8px;line-height:1.4;padding:1px 3px;border-radius:4px;background:#eef4ff;color:#26538f;margin-bottom:5px;white-space:nowrap}
[data-adjustment-summary][data-summary-metric="both"] .summary-secondary-series .summary-series-label{background:#f4efff;color:#72519d}
[data-adjustment-summary][data-summary-metric="both"] .summary-period-plot.negative .summary-primary-series .summary-series-label{background:#fff0f1;color:#b33d43}
/* V2.490: Continuous Reason Summary chart and aligned rows, matching Adjustment Summary. */
:is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-card,:is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-axis{grid-template-rows:235px 72px 44px 44px;border:0;border-radius:0;overflow:visible}
:is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-heading{white-space:normal;overflow-wrap:anywhere;line-height:1.35;padding:4px;font-size:10px;display:flex;align-items:center;justify-content:center}
:is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-label-period{font-size:9px}
@media(max-width:1400px){
 :is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-grid,:is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-summary-metric="both"] .summary-period-grid{gap:24px 0}
 :is([data-summary-domain="reason"],[data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-cell{border-right:1px solid #e5ebf5}
}
.alliance-navigation{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:12px 0}
.alliance-search{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin:0}
.alliance-search input[type="text"]{width:220px;max-width:100%}
.alliance-code-label{font-family:ui-monospace,Consolas,monospace;font-size:10px;overflow-wrap:anywhere}
.alliance-details{margin-top:12px}
.alliance-details table{width:100%;table-layout:fixed}
.alliance-details td{overflow-wrap:anywhere}
/* V2.497: All Alliance prefixes in one panel; up to 18 fit together on wide desktop. */
:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-value{font-size:10px}
:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-alliance-many="true"] .summary-period-grid,:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-alliance-many="true"][data-summary-metric="both"] .summary-period-grid{grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:20px 0}
:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-alliance-many="true"] .summary-axis{display:none}
:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-alliance-many="true"] .summary-inline-label{display:block;font-size:9px;color:#718098;font-weight:750;margin-right:4px}
:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-alliance-many="true"] .summary-period-cell{justify-content:space-between;padding:0 5px}
:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-alliance-many="true"] .summary-period-cell strong{text-align:right}
@media(max-width:1400px){
 :is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-grid,:is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"])[data-summary-metric="both"] .summary-period-grid{grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:20px 0}
 :is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-axis{display:none}
 :is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-inline-label{display:block;font-size:9px;color:#718098;font-weight:750;margin-right:4px}
 :is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-cell{justify-content:space-between;padding:0 5px}
 :is([data-summary-domain="alliance"],[data-summary-domain="category"],[data-summary-domain="company"]) .summary-period-cell strong{text-align:right}
}
/* V2.501: Category names stay on one line, fully visible within their column. */
[data-summary-domain="category"] .summary-period-heading{white-space:nowrap;overflow-wrap:normal;word-break:normal;padding:2px;font-size:8px;overflow:hidden}
[data-summary-domain="category"] .summary-category-label{display:inline-block;flex:none;white-space:nowrap;transform-origin:center;line-height:1.35}
/* V2.502: Full corporate names in the Company graph, with shared aligned rows. */
[data-summary-domain="company"] .summary-period-card,[data-summary-domain="company"] .summary-axis{grid-template-rows:235px 104px 44px 44px}
[data-summary-domain="company"] .summary-period-heading{white-space:normal;overflow-wrap:anywhere;font-size:10px;line-height:1.35;padding:4px}
/* V2.504: Company-only typography and reserved label space, without changing data. */
[data-summary-domain="company"] .summary-period-card,[data-summary-domain="company"] .summary-axis{grid-template-rows:235px 92px 48px 48px}
[data-summary-domain="company"] .summary-period-heading.company-name-cell{flex-direction:column;justify-content:center;gap:5px;padding:10px 3px;white-space:normal;overflow-wrap:normal;word-break:normal;text-align:center;border-top:1px solid #e0e8f4;border-right:1px solid #e8edf5;background:#f7f9fc;line-height:1.4}
[data-summary-domain="company"] .company-name-primary{display:block;max-width:100%;font-size:10px;font-weight:750;line-height:1.35;color:#25456e;white-space:nowrap;overflow-wrap:normal;letter-spacing:-.1px}
[data-summary-domain="company"] .company-name-secondary{display:block;max-width:100%;font-size:9px;font-weight:600;line-height:1.5;color:#5e7088;overflow-wrap:normal}
[data-summary-domain="company"] .summary-period-cell{border-right:1px solid #e8edf5}
[data-summary-domain="company"] .summary-period-cell strong{font-size:10.5px;font-weight:700;font-variant-numeric:tabular-nums;line-height:1.45}
[data-summary-domain="company"] .summary-period-value{font-size:11px;font-weight:750;font-variant-numeric:tabular-nums}
[data-summary-domain="company"] .summary-label-period{font-size:10px;font-weight:700;color:#5e7088}
[data-summary-domain="company"] .summary-movement-share{font-size:9px;font-weight:500}
[data-summary-domain="company"] .adjustment-summary-key{font-size:10px;font-weight:500;line-height:1.6;color:#62758e;margin-top:14px}
@media(max-width:1400px){[data-summary-domain="company"] .company-name-primary{font-size:12px}[data-summary-domain="company"] .company-name-secondary{font-size:10px}}
/* V2.505: Standalone lists fill the flex dashboard; location rows use the space. */
.adjustment-dashboard > .full-breakdown-panel{align-self:stretch;width:100%;min-width:0;box-sizing:border-box}
.locations-performance .panel-head{align-items:center;gap:12px;margin-bottom:16px}
.locations-performance .panel-head h2{font-size:20px;line-height:1.35;margin-bottom:4px}
.locations-performance .panel-head .sub{font-size:12px;font-weight:500;line-height:1.5}
.locations-performance .full-list-count{font-size:11px;font-weight:650;padding:6px 10px}
.locations-performance .location-list-head,.locations-performance .hbar-row{display:grid;grid-template-columns:minmax(120px,1fr) 110px minmax(120px,2fr) 150px;gap:20px;align-items:center}
.locations-performance .location-list-head{margin-right:20px;padding:10px 14px;background:#f1f5fb;border-radius:8px 8px 0 0;font-size:11px;font-weight:650;color:#5a6c85}
.locations-performance .location-list-head span:last-child{text-align:right}
.locations-performance .location-performance-list{max-height:620px;overflow-x:hidden;overflow-y:auto;padding-right:4px;scrollbar-gutter:stable;outline-offset:4px}
.locations-performance .hbar-row{min-height:46px;padding:9px 14px;border-bottom:1px solid #edf1f7}
.locations-performance .hbar-row:nth-child(even){background:#fafbfd}
.locations-performance .hbar-name{font-size:12px;font-weight:700;line-height:1.5;white-space:normal;overflow-wrap:anywhere}
.locations-performance .location-records{font-size:11px;font-weight:500;color:#667991;font-variant-numeric:tabular-nums}
.locations-performance .hbar-track{height:9px}
.locations-performance .hbar-fill.location-negative{background:#c55353}
.locations-performance .hbar-value{font-size:12px;font-weight:650;line-height:1.5;font-variant-numeric:tabular-nums}
.locations-performance .location-inline-label{display:none}
@media(max-width:850px){.locations-performance .location-list-head,.locations-performance .hbar-row{grid-template-columns:minmax(90px,1fr) 80px minmax(60px,1fr) 110px;gap:12px}}
@media(max-width:600px){.locations-performance .panel-head{align-items:flex-start;flex-wrap:wrap}.locations-performance .panel-head>div{min-width:0;flex:1 1 190px}.locations-performance .panel-head h2{font-size:18px}.locations-performance .location-list-head{display:none}.locations-performance .hbar-row{grid-template-columns:minmax(0,1fr) 115px;grid-template-areas:"name value" "records records" "bar bar";gap:5px 12px;padding:12px 8px}.locations-performance .hbar-name{grid-area:name}.locations-performance .hbar-value{grid-area:value}.locations-performance .location-records{grid-area:records}.locations-performance .hbar-track{grid-area:bar;margin-top:3px}.locations-performance .location-inline-label{display:inline;font-size:10px;font-weight:500;margin-right:6px}.locations-performance .location-performance-list{padding-right:0}}
/* V2.505: Compact list controls with optional percentage guidance. */
.adjustment-view-tools{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;min-width:0;padding:2px 0}
.adjustment-view-tools .adjustment-display-bar{margin:0;flex:0 0 auto}
.adjustment-percentage-help{min-width:0;color:#64748b;font-size:12px;font-weight:500;line-height:1.5}
.adjustment-percentage-help summary{cursor:pointer;padding:8px 4px;min-height:34px;box-sizing:border-box;color:#526783;font-size:12px;font-weight:600}
.adjustment-percentage-help summary:focus-visible{outline:2px solid #2563eb;outline-offset:2px;border-radius:4px}
.adjustment-percentage-help p{max-width:70ch;margin:4px 0 0;padding:10px 12px;background:#f1f5fb;border-radius:8px;font-size:12px;font-weight:400;line-height:1.6}
@media(max-width:600px){.adjustment-view-tools{flex-wrap:wrap;gap:6px}.adjustment-view-tools .adjustment-display-bar{max-width:100%}.adjustment-percentage-help{flex:1 1 100%}}
/* V2.505: Company-only period selectors and aligned summary. */
.company-period-options{margin:4px 0 14px;display:flex;flex-direction:column;gap:8px}
.company-period-buttons{display:flex;flex-wrap:wrap;gap:5px}.company-period-buttons[hidden]{display:none}
.company-period-buttons button{border:1px solid #dce6f4;border-radius:7px;background:#f6f9fd;color:#526783;font-family:inherit;font-size:11px;font-weight:600;line-height:1.3;padding:8px 11px;cursor:pointer;min-height:34px}
.company-period-buttons button.active{color:#fff;background:#2168d5;border-color:#2168d5}.company-period-buttons button:focus-visible{outline:2px solid #2563eb;outline-offset:2px}
.company-period-caption{font-size:11px;font-weight:500;color:#718098}
.company-summary-panel{width:100%;min-width:0;box-sizing:border-box}.company-summary-head,.company-summary-row{display:grid;grid-template-columns:minmax(0,2fr) repeat(3,minmax(80px,1fr));gap:16px;padding:12px 14px;align-items:center}
.company-summary-head{background:#f1f5fb;border-radius:8px 8px 0 0;font-size:11px;color:#64748b;font-weight:650}.company-summary-row{border-bottom:1px solid #edf1f7;font-size:12px;font-variant-numeric:tabular-nums}.company-summary-row:nth-child(even){background:#fafbfd}.company-summary-name{font-size:12px;font-weight:650;line-height:1.5;overflow-wrap:anywhere}.company-summary-row>span,.company-summary-head>span:not(:first-child){text-align:right}.company-summary-row small{display:none}.company-summary-row [data-company-summary-sku]{color:#7955b5}.company-summary-row .negative{color:#c55353}
@media(max-width:600px){.company-summary-head{display:none}.company-summary-row{grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;padding:14px 8px}.company-summary-name{grid-column:1/-1}.company-summary-row>span{text-align:left;font-size:11px}.company-summary-row small{display:block;color:#718098;font-size:10px;margin-bottom:4px}.company-period-buttons button{padding:8px 10px}}
/* V2.508: Company Summary gets aligned horizontal comparison bars. */
.company-summary-panel .panel-head{display:block}.company-summary-panel .panel-head>div{width:100%;min-width:0}.company-summary-panel .panel-head .sub{white-space:normal;overflow-wrap:break-word;font-size:11px;font-weight:500;line-height:1.5}
.company-summary-head,.company-summary-row{grid-template-columns:minmax(150px,2fr) 76px minmax(140px,2fr) 120px 100px;gap:18px}
.company-summary-head [data-company-summary-movement-label]{text-align:left!important}
.company-summary-bars{min-width:0;display:flex;flex-direction:column;gap:9px}
.company-summary-bar-series{display:grid;grid-template-columns:28px minmax(0,1fr);align-items:center;gap:6px}
.company-summary-bar-series[hidden]{display:none}
.company-summary-bar-series small{display:block;font-size:9px;font-weight:600;color:#718098;line-height:1.4;margin:0}
.company-summary-bar-track{height:9px;background:#edf3fc;border-radius:999px;overflow:hidden}
.company-summary-bar-track i{display:block;height:100%;border-radius:999px;background:#3674dc}
.company-summary-bar-track i.negative{background:#c55353}
.company-summary-bar-track i[data-company-summary-bar="sku"]{background:#8057cc}
@media(max-width:1200px){.company-summary-head,.company-summary-row{grid-template-columns:minmax(120px,2fr) 60px minmax(80px,1.5fr) 95px 80px;gap:12px}}
@media(max-width:600px){.company-summary-row{grid-template-columns:repeat(3,minmax(0,1fr));grid-template-areas:"name name name" "bars bars bars" "records qty sku";gap:12px}.company-summary-name{grid-area:name}.company-summary-bars{grid-area:bars}.company-summary-row>span:nth-child(2){grid-area:records}.company-summary-row>span:nth-child(4){grid-area:qty}.company-summary-row>span:nth-child(5){grid-area:sku}}
/* V2.509: Location-only Qty / SKU bars and Display controls. */
.locations-performance .location-heading{min-width:0;flex:1 1 220px}
.locations-performance .panel-head{flex-wrap:wrap;align-items:flex-start}
.locations-performance .trend-toolbar{max-width:100%;flex-wrap:wrap;gap:10px}
.locations-performance .location-list-head,.locations-performance .hbar-row{grid-template-columns:minmax(110px,1fr) 80px minmax(120px,2fr) 130px 110px;gap:20px}
.locations-performance .location-list-head span:nth-last-child(-n+2){text-align:right}
.location-movement-bars{min-width:0;display:flex;flex-direction:column;gap:8px}
.location-bar-series{display:grid;grid-template-columns:28px minmax(0,1fr);gap:6px;align-items:center}
.location-bar-series[hidden]{display:none}
.locations-performance .location-bar-series .hbar-track{grid-area:auto;margin-top:0}
.location-bar-series small{font-size:9px;font-weight:600;color:#718098;line-height:1.4}
.locations-performance [data-location-bar="sku"]{background:#8057cc}
.locations-performance .location-sku-value{color:#7955b5}
.locations-performance .location-qty-value.negative{color:#c55353}
.locations-performance .location-controls-note{font-size:11px;font-weight:400;line-height:1.6;color:#718098;margin:12px 0 0;white-space:normal}
.locations-performance [data-location-value] .summary-movement-share{display:block;margin-top:3px;font-size:10px;font-weight:500;color:#718098}
@media(max-width:1200px){.locations-performance .location-list-head,.locations-performance .hbar-row{grid-template-columns:minmax(80px,1fr) 60px minmax(60px,1.5fr) 90px 80px;gap:12px}.locations-performance .hbar-value{font-size:11px}}
@media(max-width:600px){.locations-performance .location-list-head{display:none}.locations-performance .hbar-row{grid-template-columns:repeat(2,minmax(0,1fr));grid-template-areas:"name name" "records records" "bars bars" "qty sku";gap:9px 12px}.locations-performance .location-movement-bars{grid-area:bars}.locations-performance .location-qty-value{grid-area:qty;text-align:left}.locations-performance .location-sku-value{grid-area:sku;text-align:left}.locations-performance .hbar-value .location-inline-label{display:block;margin:0 0 4px;color:#718098}.locations-performance .hbar-name{grid-area:name}.locations-performance .location-records{grid-area:records}}
#reason-of-adjustment-analysis{scroll-margin-top:84px}
/* V2.513: Compact, independent per-panel color choices. */
.palette-panel .panel-head{flex-wrap:wrap;gap:12px;align-items:flex-start}
.palette-panel .panel-head>div:not(.trend-toolbar){min-width:0;flex:1 1 180px}
.palette-panel .trend-toolbar{max-width:100%;flex-wrap:wrap}
.chart-color-menu{color:#526783;max-width:100%;flex:0 0 auto;font-size:11px;line-height:1.5}
.chart-color-menu summary{cursor:pointer;border:1px solid #dce6f4;border-radius:8px;background:#f5f8fd;padding:8px 11px;font-weight:650;min-height:34px;box-sizing:border-box;white-space:nowrap}
.chart-color-menu summary:focus-visible{outline:2px solid #2563eb;outline-offset:2px}
.chart-color-menu[open]{flex:1 1 100%;width:100%;padding:10px;background:#f7f9fd;border:1px solid #e0e8f7;border-radius:10px}
.chart-color-menu[open] summary{display:list-item;width:max-content;background:#fff}
.chart-color-fields{display:flex;align-items:flex-end;flex-wrap:wrap;gap:12px;margin-top:12px}
.chart-color-field{display:flex;flex-direction:column;gap:5px;flex:1 1 110px;max-width:180px;font-size:11px;font-weight:600;color:#526783}
.chart-color-field input{cursor:pointer;width:100%;height:34px;min-width:0;border:1px solid #dce6f4;border-radius:6px;background:#fff;padding:3px}
.chart-color-reset{border:1px solid #dce6f4;border-radius:7px;background:#fff;color:#365b8c;padding:8px 12px;min-height:34px;font-family:inherit;font-size:11px;font-weight:600;cursor:pointer}
.chart-color-note{flex:1 1 100%;margin:0;color:#718098;font-size:10px;font-weight:400;line-height:1.5}
@media(max-width:600px){.chart-color-field{flex-basis:100px}.palette-panel .panel-head>div:not(.trend-toolbar){flex-basis:100%}.chart-color-menu{margin-left:0}}
/* V2.515: Dashboard customization belongs to Management. */
#adjustmentDashboardCustomizer{scroll-margin-top:90px}
.dashboard-layout-customizer fieldset{min-width:0;border:0;border-top:1px solid #e6edf7;margin:0;padding:16px 0}
.dashboard-layout-customizer legend{font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#516684;padding-bottom:6px}
.dash-style-options{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:8px}
.dash-layout-choice{display:block;min-width:0;position:relative;cursor:pointer;margin:0!important}
.dash-layout-choice input{position:absolute;opacity:0;width:1px;height:1px}
.dash-layout-choice span{display:flex;align-items:center;justify-content:center;min-height:40px;padding:10px;border:1px solid #dce6f5;border-radius:9px;text-align:center;color:#34577e;font-size:12px;font-weight:600;line-height:1.4}
.dash-style-options .dash-layout-choice span{min-height:66px}
.dash-layout-choice input:checked+span{background:#eff6ff;color:#174793;border-color:#2563eb;box-shadow:inset 0 0 0 1px #2563eb}
.dash-layout-choice input:focus-visible+span{outline:2px solid #2563eb;outline-offset:3px}
.dash-widget-options,.dash-layout-columns{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.dash-layout-toggle{display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid #dce6f5;border-radius:9px;padding:12px;color:#34577e;font-size:12px;font-weight:600;cursor:pointer;margin:0!important}
.dash-layout-toggle input{width:16px;height:16px;accent-color:#2563eb}
.dash-layout-segments{display:flex;flex-wrap:wrap;gap:6px}.dash-layout-segments .dash-layout-choice{flex:1 1 70px}
.dash-layout-actions{display:grid;gap:8px}.dash-layout-actions .btn{width:100%;justify-content:center}
.dash-widget-hidden{display:none!important}
#adjustmentDashboardContent .overview-lower[hidden],#adjustmentDashboardContent .workspace-two-column[hidden]{display:none!important}
#adjustmentDashboardContent[data-dash-size="small"] section[data-dash-widget]{padding:12px}
#adjustmentDashboardContent[data-dash-size="large"] section[data-dash-widget]{padding:24px}
#adjustmentDashboardContent[data-dash-size="full"] section[data-dash-widget]{grid-column:1/-1;padding:24px}
#adjustmentDashboardContent[data-dash-size="full"] .overview-lower,#adjustmentDashboardContent[data-dash-size="full"] .workspace-two-column{grid-template-columns:1fr}
#adjustmentDashboardContent[data-dash-style="executive"] section[data-dash-widget] h2{font-size:21px}
#adjustmentDashboardContent[data-dash-style="visual"] section[data-dash-widget]{box-shadow:0 6px 18px rgba(36,76,135,.08);border-top-width:3px}
#adjustmentDashboardContent[data-dash-style="compact"] section[data-dash-widget]{padding:12px;margin-bottom:10px}
#adjustmentDashboardContent[data-dash-style="compact"] .hbar-row{min-height:30px}
#adjustmentDashboardContent[data-dash-style="branch_focus"] [data-dash-widget="locations"],#adjustmentDashboardContent[data-dash-style="branch_focus"] [data-dash-widget="business_group"]{border:2px solid #6699dd;background:#fafdff}
#adjustmentDashboardContent[data-dash-style="audit_matrix"] .summary-period-cell{border:1px solid #e0e8f5}
#adjustmentDashboardContent[data-dash-style="audit_matrix"] .hbar-row:nth-child(even){background:#f4f7fd}
#adjustmentDashboardContent[data-dash-chart="table"] .summary-period-card,#adjustmentDashboardContent[data-dash-chart="table"] .summary-axis{grid-template-rows:0 72px 44px 44px}
#adjustmentDashboardContent[data-dash-chart="table"] .summary-period-plot,#adjustmentDashboardContent[data-dash-chart="table"] .summary-grid-axis{visibility:hidden;overflow:hidden;height:0;min-height:0;padding:0;border:0}
#adjustmentDashboardContent[data-dash-chart="table"] .summary-both-legend,#adjustmentDashboardContent[data-dash-chart="table"] .hbar-track,#adjustmentDashboardContent[data-dash-chart="table"] .progress-track,#adjustmentDashboardContent[data-dash-chart="table"] [data-company-summary-bar-series]{visibility:hidden}
@media(max-width:1100px){.dash-style-options{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:650px){.dash-style-options{grid-template-columns:repeat(2,minmax(0,1fr))}.dash-widget-options,.dash-layout-columns{grid-template-columns:1fr}#adjustmentDashboardContent section[data-dash-widget]{padding:12px!important}}

</style></head><body>
<?php include __DIR__ . '/sidebar.php'; arm_open_mark('sidebar'); ?>
<div class="main">
<div id="adjustmentPublicationNotice"><?php echo arm_tabs_publication_html($publicationNoticeBatches); ?></div>
<?php if($view!=='detail'): ?>
<?php if($view!=='dashboard'): ?><div class="hero"><div><h1>Adjustment Report</h1><p>Accurate Adjustment Monitoring for Audit — historical Excel reconciliation plus future system entries in one canonical dataset.</p><div class="tabs"><a class="tab <?php echo $view==='dashboard'?'active':''; ?>" href="adjustment_report.php?view=dashboard">Dashboard</a><a class="tab <?php echo $view==='monitoring'?'active':''; ?>" href="adjustment_report.php?view=monitoring">Adjustment Monitoring</a><a class="tab <?php echo $view==='records'?'active':''; ?>" href="adjustment_report.php?view=records">Records</a><a class="tab <?php echo $view==='entry'?'active':''; ?>" href="adjustment_report.php?view=entry">New Entry</a><a class="tab <?php echo $view==='bulk'?'active':''; ?>" href="adjustment_report.php?view=bulk">Bulk Entry</a><a class="tab <?php echo $view==='import'?'active':''; ?>" href="adjustment_report.php?view=import">Import Excel</a></div></div><span class="pill blue">AUDIT WORKSPACE</span></div><?php endif; ?>
<?php endif; ?>
<?php if($success!==''):?><div class="alert success"><?php echo arm_h($success);?></div><?php endif;?><?php if($error!==''):?><div class="alert error"><?php echo arm_h($error);?></div><?php endif;?>

<?php if($view==='dashboard'): ?>
<?php if($isSystemAdminActor && $armOpenProfile): ?><details class="panel"><summary>Dashboard first-open details</summary>
<div class="meta">Initial full-page data source: <?php echo arm_h($dashboardDataSource); ?>. These timings belong to this first page request; later tab requests have separate timings. Server queue/network time is not included.</div>
<?php foreach($armOpenTimings as $stage=>$ms): ?><div><?php echo arm_h($stage); ?>: <?php echo number_format($ms,2); ?> ms</div><?php endforeach; ?>
</details><?php endif; ?>
<header class="hero approved-adjustment-hero">
    <div class="hero-copy"><h1>Adjustment Report Dashboard</h1><p>Monitor and analyze adjustment activity, net movement, locations, companies, reasons, and operational indicators.</p></div>
    <div class="hero-side"><div class="hero-info"><span class="hero-info-icon" aria-hidden="true">i</span><span>Detailed trends, location / company breakdown, adjustment analysis and management summaries are available in dedicated tabs.</span></div><div class="hero-actions"><a class="btn btn-light" href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge($dashboardQueryBase,['workspace'=>'management']))); ?>#adjustmentDashboardCustomizer">Customize Dashboard</a><?php if ($isSystemAdminActor && is_file(__DIR__ . '/adjustment_performance_check.php')): ?><a class="btn btn-light" href="adjustment_performance_check.php?year=<?php echo intval($dashboardYear); ?>">Performance Check</a><a class="btn btn-light" href="adjustment_dashboard_setup.php?year=<?php echo intval($dashboardYear); ?>">Dashboard Setup</a><?php endif; ?><a class="btn btn-light" href="adjustment_report.php?view=records">Open Records</a><div class="adjustment-report-download">
                    <button class="btn btn-primary" type="button" id="adjustmentDownloadReport" aria-expanded="false" aria-controls="adjustmentReportMenu" aria-haspopup="true">
                        Download Report <span aria-hidden="true">▾</span>
                    </button>
                    <div class="adjustment-report-menu" id="adjustmentReportMenu" hidden>
                        <p class="meta" data-report-workspace-label style="padding:4px 10px">Current workspace</p>
                        <details class="report-section-picker">
                            <summary>Include sections <span data-report-selection-count></span></summary>
                            <div class="report-selection-actions">
                                <button type="button" data-report-select="all">Select all</button>
                                <button type="button" data-report-select="none">Clear</button>
                            </div>
                            <div data-report-section-list></div>
                        </details>
                        <button type="button" data-report-format="png">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="2"/><path d="m3 17 5-5 4 4 4-6 5 7"/></svg>
                            <span><strong>PNG Image</strong><small>Presentation-ready pages · ZIP for long reports</small></span>
                        </button>
                        <button type="button" data-report-format="pdf">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 3h10l4 4v14H5zM14 3v5h5M8 12h8M8 16h8"/></svg>
                            <span><strong>PDF Report</strong><small>Print-ready report with page numbers</small></span>
                        </button>
                        <button type="button" data-report-format="xlsx">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M3 15h18M10 4v16"/></svg>
                            <span><strong>Excel Data</strong><small>Editable workspace summary data</small></span>
                        </button>
                    </div>
                </div></div>
<p class="adjustment-report-status" id="adjustmentReportStatus" role="status" aria-live="polite"></p>
    </div>
</header>
<nav class="workspace-tabs" id="adjustmentWorkspaceTabs" aria-label="Adjustment Report workspace">
<?php foreach($workspaceItems as $workspaceKey=>$workspaceMeta):$workspaceUrl='adjustment_report.php?'.http_build_query(array_merge($dashboardQueryBase,['workspace'=>$workspaceKey]));?>
<a class="workspace-tab <?php echo $workspace===$workspaceKey?'active':'';?>" href="<?php echo arm_h($workspaceUrl);?>"><span class="workspace-icon" aria-hidden="true"><?php if($workspaceMeta[1]==='home'):?><svg viewBox="0 0 24 24"><path d="M3 11.5 12 4l9 7.5v8a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg><?php elseif($workspaceMeta[1]==='chart'):?><svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg><?php elseif($workspaceMeta[1]==='building'):?><svg viewBox="0 0 24 24"><path d="M4 21h16M6 21V5l6-2v18M12 8h6v13M8 8h1M8 12h1M8 16h1M15 11h1M15 15h1"/></svg><?php elseif($workspaceMeta[1]==='grid'):?><svg viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 10h16M10 4v16"/></svg><?php else:?><svg viewBox="0 0 24 24"><path d="M12 3v9h9A9 9 0 1 1 12 3z"/><path d="M15 3.5A8.5 8.5 0 0 1 20.5 9H15z"/></svg><?php endif;?></span><span><?php echo arm_h($workspaceMeta[0]);?></span></a>
<?php endforeach;?>
</nav>
<details class="filter-panel filter-shell"><summary><span><b>Filters</b><small><?php echo arm_h($dashboardYearLabel);?> • <?php echo arm_h($dashboardMonthLabel);?> • <?php echo arm_h($dashboardQuarterLabel);?></small></span><span class="filter-summary-action">Show / Hide</span></summary>
<form method="GET" class="dashboard-filter-grid" id="adjustmentDashboardFilters"><input type="hidden" name="view" value="dashboard"><input type="hidden" name="workspace" value="<?php echo arm_h($workspace);?>"><input type="hidden" name="trend_period" value="<?php echo arm_h($trendPeriod);?>"><div class="form-group search-wide"><label>Search</label><div class="smart-search"><input id="smartSearch" name="q" value="<?php echo arm_h($filters['search']);?>" placeholder="Search using the selected mode..."><div id="suggestions" class="suggestions"></div></div></div><div class="form-group"><label>Search Mode</label><select name="search_mode" aria-label="Search mode"><option value="code" <?php echo $filters['searchMode']==='code'?'selected':'';?>>Reference / document / item prefix</option><option value="text" <?php echo $filters['searchMode']==='text'?'selected':'';?>>Contains text (location, reason, memo...)</option></select></div><?php $dashYearOptions=[];foreach($years as $y)$dashYearOptions[intval($y['report_year'])]=strval($y['report_year']);foreach($filters['years'] as $y)$dashYearOptions[$y]=strval($y);krsort($dashYearOptions);
echo '<input type="hidden" name="year" value="'.intval($dashboardYear).'">';echo '<input type="hidden" name="period_mode" value="multi">';
arm_multiselect('years','Year',arm_mix_option_labels('years',$dashYearOptions,$dashboardRecordShares,$filters['years']),$filters['years'],'All','Years');
arm_multiselect('quarters','Quarter',arm_mix_option_labels('quarters',[1=>'Q1',2=>'Q2',3=>'Q3',4=>'Q4'],$dashboardRecordShares,$filters['years']),$filters['quarters'],'All','Quarters'); ?><?php $monthOptions=[];for($m=1;$m<=12;$m++)$monthOptions[$m]=arm_month_name($m);$monthOptions[-1]='Unmapped Month';arm_multiselect('months','Month',arm_mix_option_labels('months',$monthOptions,$dashboardRecordShares,$filters['years']),$filters['monthSelections'],'All','Months');$corpOptions=[];foreach(array_merge($armCompanyCatalog['names'],['UNMAPPED']) as $v)$corpOptions[$v]=$v;
arm_multiselect('companies','Company',arm_mix_option_labels('companies',$corpOptions,$dashboardRecordShares,$filters['years']),$filters['companies'],'All','Companies','Search Company...');
arm_multiselect('business_groups','SW/Ocampos',arm_mix_option_labels('business_groups',['SW'=>'SW','OCAMPOS'=>'OCAMPOS','UNMAPPED'=>'UNMAPPED'],$dashboardRecordShares,$filters['years']),$filters['businessGroups'],'All','Groups');
$catOptions=[];foreach($inventoryCategoryOptions as $v)$catOptions[$v]=$v;
arm_multiselect('categories','Inventory Category',arm_mix_option_labels('categories',$catOptions,$dashboardRecordShares,$filters['years']),$filters['categories'],'All','Categories','Search category...');$locOpts=[];foreach($locations as $v)$locOpts[$v]=$v;arm_multiselect('locations','Transacting Location',arm_mix_option_labels('locations',$locOpts,$dashboardRecordShares,$filters['years']),$filters['locations'],'All','Locations','Search locations...');$whOpts=[];foreach($warehouses as $v)$whOpts[$v]=$v;arm_multiselect('warehouses','Warehouse',arm_mix_option_labels('warehouses',$whOpts,$dashboardRecordShares,$filters['years']),$filters['warehouses'],'All','Warehouses','Search warehouses...');$reasonOpts=[];foreach($fixed['REASON'] as $v)$reasonOpts[arm_canon($v)]=$v;foreach(array_keys($dashboardRecordShares['counts']['reasons']??[]) as $v)if($v!=='')$reasonOpts[$v]=$v;arm_multiselect('reasons','Reasons of Adjustment',arm_mix_option_labels('reasons',$reasonOpts,$dashboardRecordShares,$filters['years']),$filters['reasons'],'All','Reasons','Search reasons...');$typeOpts=[];foreach($fixed['ADJUSTMENT_TYPE'] as $v)$typeOpts[arm_canon($v)]=$v;foreach(array_keys($dashboardRecordShares['counts']['types']??[]) as $v)if($v!=='')$typeOpts[$v]=$v;arm_multiselect('types','Adjustment Type',arm_mix_option_labels('types',$typeOpts,$dashboardRecordShares,$filters['years']),$filters['types'],'All','Types','Search types...');$recordTypeLabels=[];foreach($recordTypeOptions as $v)$recordTypeLabels[$v]=ail_display_type($v);arm_multiselect('record_types','Record Type',arm_mix_option_labels('record_types',$recordTypeLabels,$dashboardRecordShares,$filters['years']),$filters['recordTypes'],'All','Record Types');arm_multiselect('sources','Source',arm_mix_option_labels('sources',['EXCEL_IMPORT'=>'Excel Import','SYSTEM_ENTRY'=>'New Entry','BULK_ENTRY'=>'Bulk Entry'],$dashboardRecordShares,$filters['years']),$filters['sources'],'All','Sources');?><div class="filter-apply"><button class="btn btn-primary" type="submit">Apply Filters</button></div></form><p class="meta">% of records in the current applied results. — means outside the selected years or percentages unavailable; prepare each selected year in Dashboard Setup. Percentages update after Apply Filters; empty results: 0.00%.</p><div class="dashboard-filter-actions"><span class="dashboard-year-note">Available reporting years: <?php echo $years?arm_h(implode(', ',array_map(function($r){return intval($r['report_year']);},$years))):'-';?></span><a class="btn btn-light btn-sm" href="adjustment_report.php?view=dashboard&year=<?php echo intval($dashboardYear);?>">Reset</a></div></details>

<?php include __DIR__ . '/helpers/adjustment_dashboard_view.php'; ?>
<?php endif; ?>

<?php if($view==='monitoring'): ?>
<?php if($isSystemAdminActor && $armOpenProfile): ?><details class="panel"><summary>Monitoring load details</summary>
<div class="meta">Data source: <?php echo arm_h($monitorData['source']??'unavailable'); ?>. Request stages in milliseconds; server queue/network time is not included.</div>
<?php foreach($armOpenTimings as $stage=>$ms): ?><div><?php echo arm_h($stage); ?>: <?php echo number_format($ms,2); ?> ms</div><?php endforeach; ?>
</details><?php endif; ?>

<?php if ($monitorLoadError !== ''): ?><div class="flash error" role="alert"><?php echo arm_h($monitorLoadError); ?></div><?php endif; ?>
<div class="panel"><div class="section-title"><div><h2>Adjustment Monitoring</h2><div class="meta">Daily Audit workspace for current entries, corrections, and source activity.</div></div><div class="actions" style="margin-top:0"><?php if($isSystemAdminActor): ?><a class="btn btn-light" href="adjustment_performance_setup.php#monitoring-setup">Monitoring Setup</a><?php endif; ?><a class="btn btn-primary" href="adjustment_report.php?view=entry">+ New Entry</a><a class="btn btn-light" href="adjustment_report.php?view=bulk">Bulk Entry</a><a class="btn btn-light" href="adjustment_report.php?view=import">Import Excel</a></div></div><div class="grid" style="grid-template-columns:repeat(4,1fr)"><div class="stat"><span>This Month</span><strong><?php echo $monitorLoadError !== '' ? '—' : number_format((int)($monitorStats['total']??0));?></strong></div><div class="stat">
    <span><?php echo $monitorLoadError !== '' ? 'Net Movement' : ($monitorUsesQuantityMovement ? 'Net Qty' : 'Net Amount'); ?></span>
    <strong>
        <?php echo $monitorLoadError !== '' ? '—' : arm_h(arm_dashboard_movement_value(
            $monitorStats['net'] ?? 0,
            $monitorUsesQuantityMovement
        )); ?>
    </strong>
</div><div class="stat"><span>Needs Review</span><strong><?php echo $monitorLoadError !== '' ? '—' : number_format((int)($monitorStats['review']??0));?></strong></div><div class="stat"><span>Posted Entries</span><strong><?php echo $monitorLoadError !== '' ? '—' : number_format((int)($monitorStats['posted']??0));?></strong></div></div></div>
<div class="panel"><div class="section-title"><div><h2>Recent Adjustment Entries</h2><div class="meta">Newest system and imported activity.</div></div><a class="btn btn-light" href="adjustment_report.php?view=records">Open All Records</a></div><?php echo $monitorLoadError !== '' ? '<div class="empty">Recent entries unavailable.</div>' : arm_render_records_table($monitorRows);?></div>
<?php endif; ?>

<?php if($view==='records'): ?>
<div class="panel"><div class="section-title"><div><h2>Adjustment Records</h2><div class="meta">Universal ORDESK compact list: smart search, automatic filters, pagination, and dedicated details.</div></div><div class="actions" style="margin-top:0"><a class="btn btn-primary" href="adjustment_report.php?view=entry">New Entry</a><a class="btn btn-success" href="adjustment_report.php?<?php echo arm_h(http_build_query(array_merge($_GET,['export'=>'xlsx'])));?>">Export Excel</a></div></div>
<form method="GET" class="filter-bar auto-filter">
    <input type="hidden" name="view" value="records">

    <div class="smart-search">
        <input
            id="smartSearch"
            name="q"
            value="<?php echo arm_h($filters['search']); ?>"
            placeholder="Search using the selected mode..."
        >
        <div id="suggestions" class="suggestions"></div>
    </div>

    <select name="search_mode" aria-label="Search mode"><option value="code" <?php echo $filters['searchMode']==='code'?'selected':'';?>>Reference / document / item prefix</option><option value="text" <?php echo $filters['searchMode']==='text'?'selected':'';?>>Contains text (location, reason, memo...)</option></select>

    <select name="year">
        <option value="0">All Years</option>
        <?php foreach ($years as $yearRow): ?>
            <option
                value="<?php echo intval($yearRow['report_year']); ?>"
                <?php echo $filters['year'] == intval($yearRow['report_year']) ? 'selected' : ''; ?>
            >
                <?php echo intval($yearRow['report_year']); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="month">
        <option value="0">All Months</option>
        <?php for ($monthOption = 1; $monthOption <= 12; $monthOption++): ?>
            <option
                value="<?php echo $monthOption; ?>"
                <?php echo $filters['month'] === $monthOption ? 'selected' : ''; ?>
            >
                <?php echo arm_h(arm_month_name($monthOption)); ?>
            </option>
        <?php endfor; ?>
        <option value="-1" <?php echo $filters['month'] === -1 ? 'selected' : ''; ?>>
            Unmapped Month
        </option>
    </select>

    <select name="company">
        <option value="">All Companies</option>
        <option <?php echo $filters['company'] === 'SW' ? 'selected' : ''; ?>>SW</option>
        <option <?php echo $filters['company'] === 'OCAMPOS' ? 'selected' : ''; ?>>OCAMPOS</option>
    </select>

    <select name="location">
        <option value="">All Locations</option>
        <?php foreach ($locations as $locationOption): ?>
            <option
                value="<?php echo arm_h($locationOption); ?>"
                <?php echo $filters['location'] === $locationOption ? 'selected' : ''; ?>
            >
                <?php echo arm_h($locationOption); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="record_type">
        <option value="">All Record Types</option>
        <?php foreach ($recordTypeOptions as $recordTypeOption): ?>
            <option
                value="<?php echo arm_h($recordTypeOption); ?>"
                <?php echo $filters['recordType'] === $recordTypeOption ? 'selected' : ''; ?>
            >
                <?php echo arm_h(ail_display_type($recordTypeOption)); ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="status">
        <option value="">All Statuses</option>
        <?php foreach (['DRAFT', 'POSTED', 'VOIDED'] as $statusOption): ?>
            <option <?php echo $filters['status'] === $statusOption ? 'selected' : ''; ?>>
                <?php echo $statusOption; ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="quality">
        <option value="">All Quality</option>
        <?php foreach (['VALID', 'WARNING', 'ERROR'] as $qualityOption): ?>
            <option <?php echo $filters['quality'] === $qualityOption ? 'selected' : ''; ?>>
                <?php echo $qualityOption; ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="per_page">
        <option value="15" <?php echo $perPage === 15 ? 'selected' : ''; ?>>15 / page</option>
        <option value="25" <?php echo $perPage === 25 ? 'selected' : ''; ?>>25 / page</option>
        <option value="50" <?php echo $perPage === 50 ? 'selected' : ''; ?>>50 / page</option>
    </select>
    <button class="btn btn-primary" type="submit">Search</button>
</form>
</div>
<div class="panel">
    <?php echo arm_render_records_table($recordRows); ?>
    <div class="footer">
        <div class="meta">
            <?php if ($recordRows): ?>
                Showing <?php echo number_format(count($recordRows)); ?> records
                • Page <?php echo number_format($page); ?>
            <?php else: ?>
                No records on this page.
            <?php endif; ?>
        </div>
        <div class="pagination">
            <?php $firstPageQuery=$_GET;unset($firstPageQuery['cursor'],$firstPageQuery['nav'],$firstPageQuery['page']); ?>
            <a href="adjustment_report.php?<?php echo arm_h(http_build_query($firstPageQuery)); ?>">First</a>
            <?php if ($hasPreviousRecords && $previousRecordCursor!==''): ?>
                <?php $qq = array_merge($_GET, ['page' => max(1,$page - 1),'cursor'=>$previousRecordCursor,'nav'=>'prev']); ?>
                <a href="adjustment_report.php?<?php echo arm_h(http_build_query($qq)); ?>">‹ Previous</a>
            <?php endif; ?>

            <a class="active" href="javascript:void(0)" aria-current="page">
                <?php echo number_format($page); ?>
            </a>

            <?php if ($hasMoreRecords): ?>
                <?php $qq = array_merge($_GET, ['page' => $page + 1,'cursor'=>$nextRecordCursor,'nav'=>'next']); ?>
                <a href="adjustment_report.php?<?php echo arm_h(http_build_query($qq)); ?>">Next ›</a>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if($view==='entry'): ?>
<div class="panel"><div class="section-title"><div><h2><?php echo $editEntry?'Edit Adjustment Draft':'New Adjustment Entry';?></h2><div class="meta">Future entries are encoded directly in ORDESK. Posted Month is automatically derived from Posted Date.</div></div><a class="btn btn-light" href="adjustment_report.php?view=records">Cancel</a></div><form method="POST"><?php echo csrf_field();?><input type="hidden" name="action" value="save_entry"><input type="hidden" name="record_id" value="<?php echo intval($editEntry['id']??0);?>"><div class="form-grid"><div class="form-group"><label>Adjustment Posted Date *</label><input type="date" name="adjustment_posted_date" value="<?php echo arm_h($editEntry['adjustment_posted_date']??'');?>" required></div><div class="form-group"><label>Adjustment Created Date</label><input type="date" name="adjustment_created_date" value="<?php echo arm_h($editEntry['adjustment_created_date']??'');?>"></div><div class="form-group"><label>Company *</label><select name="company" required><option value="">Select company...</option><option <?php echo (($editEntry['company']??'')==='SW')?'selected':'';?>>SW</option><option <?php echo (($editEntry['company']??'')==='OCAMPOS')?'selected':'';?>>OCAMPOS</option></select></div><div class="form-group"><label>Transacting Branch / Location *</label><input name="transacting_location" value="<?php echo arm_h($editEntry['transacting_location']??'');?>" list="locationList" required placeholder="Search or enter approved location"></div><div class="form-group"><label>Warehouse To Adjust *</label><input name="warehouse" value="<?php echo arm_h($editEntry['warehouse']??'');?>" list="warehouseList" required placeholder="Search warehouse"></div><div class="form-group"><label>Findings Of *</label><select name="findings_of" required><option value="">Select...</option><?php foreach($fixed['FINDINGS_OF'] as $v):?><option <?php echo (($editEntry['findings_of']??'')===arm_canon($v))?'selected':'';?>><?php echo arm_h($v);?></option><?php endforeach;?></select></div><div class="form-group"><label>Area / Section *</label><select name="area_section" required><option value="">Select...</option><?php foreach($fixed['AREA_SECTION'] as $v):?><option <?php echo (($editEntry['area_section']??'')===arm_canon($v))?'selected':'';?>><?php echo arm_h($v);?></option><?php endforeach;?></select></div><div class="form-group"><label>Reason of Adjustment *</label><select name="adjustment_reason" required><option value="">Select...</option><?php foreach($fixed['REASON'] as $v):?><option <?php echo (($editEntry['adjustment_reason']??'')===arm_canon($v))?'selected':'';?>><?php echo arm_h($v);?></option><?php endforeach;?></select></div><div class="form-group"><label>Adjustment Type *</label><select name="adjustment_type" required><option value="">Select...</option><?php foreach($fixed['ADJUSTMENT_TYPE'] as $v):?><option <?php echo (($editEntry['adjustment_type']??'')===arm_canon($v))?'selected':'';?>><?php echo arm_h($v);?></option><?php endforeach;?></select></div><div class="form-group"><label>Ref Code *</label><input name="ref_code" value="<?php echo arm_h($editEntry['ref_code']??'');?>" required></div><div class="form-group"><label>Ref No. *</label><input name="ref_no" value="<?php echo arm_h($editEntry['ref_no']??'');?>" required></div><div class="form-group"><label>No. of SKUs *</label><input type="number" step="0.000001" min="0" name="sku_count" value="<?php echo arm_h($editEntry['sku_count']??'');?>" required></div><div class="form-group"><label>Item Qty *</label><input type="number" step="0.000001" name="item_qty" value="<?php echo arm_h($editEntry['item_qty']??'');?>" required></div><div class="form-group"><label>Total Amount *</label><input type="number" step="0.01" name="total_amount" value="<?php echo arm_h($editEntry['total_amount']??'');?>" required placeholder="Negative values are allowed"></div><div class="form-group two"><label>Remarks</label><textarea name="remarks" placeholder="Optional audit note"><?php echo arm_h($editEntry['remarks']??'');?></textarea></div></div><div class="actions"><button class="btn btn-light" name="save_mode" value="DRAFT" formnovalidate>Save Draft</button><button class="btn btn-primary" name="save_mode" value="POSTED">Post Entry</button></div></form></div>
<datalist id="locationList"><?php foreach(arm_master_options($conn,'TRANSACTING_LOCATION') as $v):?><option value="<?php echo arm_h($v);?>"><?php endforeach;?></datalist><datalist id="warehouseList"><?php foreach(arm_master_options($conn,'WAREHOUSE') as $v):?><option value="<?php echo arm_h($v);?>"><?php endforeach;?></datalist>
<?php endif; ?>

<?php if($view==='bulk'): ?>
<div class="panel"><div class="section-title"><div><h2>Bulk Entry</h2><div class="meta">All-or-nothing posting. Paste tab-separated Excel rows or add rows manually, validate, then post.</div></div><div class="actions" style="margin-top:0"><button type="button" class="btn btn-light" id="addBulkRow">+ Add Row</button><button type="button" class="btn btn-light" id="addTenRows">Add 10 Rows</button><button type="button" class="btn btn-light" id="pasteRows">Paste from Excel</button></div></div><form method="POST" id="bulkForm"><?php echo csrf_field();?><input type="hidden" name="action" value="save_bulk"><input type="hidden" name="bulk_json" id="bulkJson"><div class="bulk-wrap"><table class="bulk-table" id="bulkTable"><thead><tr><th>#</th><th>Posted Date</th><th>Company</th><th>Branch / Location</th><th>Warehouse</th><th>Findings</th><th>Area/Section</th><th>Reason</th><th>Type</th><th>Ref Code</th><th>Ref No.</th><th>SKUs</th><th>Qty</th><th>Amount</th><th></th></tr></thead><tbody></tbody></table></div><div class="actions"><button class="btn btn-primary" type="submit">Validate & Post All Entries</button></div></form><textarea id="pasteBuffer" style="display:none"></textarea></div>
<?php endif; ?>

<?php if($view==='import'): ?>
<div class="panel"><div class="section-title"><div><h2>Import Excel</h2><div class="meta">Upload the Adjustment Report workbook once. ORDESK reads the official yearly sources in the workbook together and reconciles each year/month before commit.</div></div></div>
<?php if ($isSystemAdminActor): ?>
    <div
        class="source-note"
        style="margin-bottom:14px;border-color:#d92d20;background:#fff1f1"
    >
        <div
            style="display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap"
        >
            <div>
                <b>Clean Slate — Delete ALL Adjustment Data</b>
                <div class="meta" style="margin-top:4px">
                    Use this before loading the new Inventory Adjustment workbook. This removes ALL Adjustment records, Excel imports, New Entry/Bulk Entry records, import history, and record-derived Adjustment masters.
                </div>
                <div class="meta" style="margin-top:5px">
                    Current Adjustment records:
                    <b><?php echo $allAdjustmentSummary['records'] === null ? 'Count deferred' : number_format((int) $allAdjustmentSummary['records']); ?></b>
                </div>
            </div>

            <form
                method="POST"
                class="actions"
                style="margin:0"
                onsubmit="return confirm('This will permanently delete ALL Adjustment data. Continue?');"
            >
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="reset_all_adjustments">
                <input
                    name="reset_confirm"
                    required
                    placeholder="Type DELETE ALL ADJUSTMENT DATA"
                    autocomplete="off"
                    style="min-width:270px"
                >
                <button class="btn btn-danger" type="submit">
                    Delete ALL Adjustment Data
                </button>
            </form>
        </div>
    </div>
<?php endif; ?>
<div class="source-note" style="margin-bottom:14px;border-color:#ef9a9a;background:#fff4f4"><div style="display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap"><div><b>Reset Imported Excel Data</b><div class="meta" style="margin-top:4px">Use this only when you want to start the Excel import from a clean state. This removes Excel-imported Adjustment records and import batches only. New Entry and Bulk Entry records are kept.</div><div class="meta" style="margin-top:5px">Large-dataset mode: exact imported record/batch counts are deferred until an explicit action so this page can open quickly.</div></div><form method="POST" class="actions" style="margin:0" onsubmit="return confirm('Delete ALL Excel-imported Adjustment data and import history? New Entry and Bulk Entry records will NOT be deleted.');"><?php echo csrf_field();?><input type="hidden" name="action" value="reset_excel_imports"><input name="reset_confirm" required placeholder="Type DELETE IMPORTED DATA" autocomplete="off" style="min-width:220px"><button class="btn btn-danger" type="submit">Delete Imported Data</button></form></div></div>
<?php if($missingImportYears):?><div class="source-note" style="margin-bottom:14px;border-color:#f0c36a;background:#fff8df"><b>Missing reporting years detected:</b> <?php echo arm_h(implode(', ',$missingImportYears));?>. <?php if($repairWorkbook):?>You can rebuild only the missing years, or use Reset Imported Excel Data above to clear old Excel imports and start fresh.<form method="POST" style="display:inline-block;margin-left:10px" onsubmit="return confirm('Create a recovery preview for <?php echo arm_h(implode(', ',$missingImportYears));?> from the latest stored workbook?');"><?php echo csrf_field();?><input type="hidden" name="action" value="repair_missing_years"><button class="btn btn-light" type="submit">Repair Missing Years</button></form><?php else:?>Upload the workbook again to restore them.<?php endif;?></div><?php else:?><div class="source-note" style="margin-bottom:14px;border-color:#9bd9ad;background:#effbf2"><b>Reporting years complete:</b> 2024, 2025, and 2026 are available in posted Adjustment records.</div><?php endif;?>
<div class="import-steps">
    <div class="step">
        <b>1. Upload Workbook</b>
        <div class="meta">XLSX up to 100 MB. The new Inventory workbook is supported.</div>
    </div>
    <div class="step">
        <b>2. Auto Detect Source</b>
        <div class="meta">
            ORDESK recognizes 2022-2024, 2025 and 2026 Inventory sheets and preserves Inventory Worksheet vs Inventory Adjustment.
        </div>
    </div>
    <div class="step">
        <b>3. Validate &amp; Reconcile</b>
        <div class="meta">
            Date, source type, item, quantity, category and source references are validated and reconciled by year/month.
        </div>
    </div>
    <div class="step">
        <b>4. Commit Safely</b>
        <div class="meta">
            The 1M+ row Inventory workbook uses a streamlined bulk importer instead of staging every row as JSON.
        </div>
    </div>
</div>

<form method="POST" enctype="multipart/form-data" class="upload">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="upload_import">

    <div class="form-grid">
        <div class="form-group two">
            <label>Adjustment Report XLSX *</label>
            <input type="file" name="import_file" accept=".xlsx" required>
        </div>

        <div class="form-group two">
            <label>Automatic Source Detection</label>
            <input value="All official yearly worksheets in this workbook" readonly>
        </div>
    </div>

    <div class="source-note" style="margin-top:12px">
        <b>New Inventory workbook rule:</b>
        ORDESK imports the 2022-2024, 2025 and 2026 sheets together. Columns preserved include Subsidiary, Location, Date, Type, No., Document Number, Adjustment Reason, Item, Quantity, Alliance Reference Code, Memo and Category 1. Legacy Adjustment Monitoring workbooks remain supported.
    </div>

    <div class="actions">
        <button class="btn btn-primary">Upload & Process Workbook</button>
    </div>
</form>
</div>
<?php if ($importBatch): ?>
    <?php
    $sourceM = json_decode(
        (string) $importBatch['source_metrics_json'],
        true
    ) ?: arm_metrics_init();

    $previewM = json_decode(
        (string) $importBatch['preview_metrics_json'],
        true
    ) ?: arm_metrics_init();

    if (
        $inventoryBatchMode
        && $inventoryAsyncStatus === 'PROCESSING'
        && is_array($sourceM['metrics'] ?? null)
    ) {
        // During resumable preview, the current running totals live inside the
        // processing state. Show those totals instead of misleading zero cards.
        $sourceM = $sourceM['metrics'];
        $previewM = $sourceM;
    }

    $reconciled = arm_metrics_equal($sourceM, $previewM);
    $inventoryNeedsControlRebuild = $inventoryBatchMode && $importBatch['status'] === 'PREVIEW'
        && (intval($sourceM['inventory_controls_version'] ?? 0) !== 1 || !is_array($sourceM['inventory_controls'] ?? null));
    $blocking = $inventoryBatchMode
        ? intval($sourceM['errors'] ?? 0)
        : 0;

    if (!$inventoryBatchMode) {
        foreach ($importRows as $importRow) {
            $isBlockingValidation = $importRow['validation_status'] === 'ERROR';
            $isBlockingAction = in_array(
                $importRow['import_action'],
                ['DUPLICATE', 'POSSIBLE_DUPLICATE'],
                true
            );

            if ($isBlockingValidation || $isBlockingAction) {
                $blocking++;
            }
        }
    }
    ?>

    <div class="panel">
        <div class="section-title">
            <div>
                <h2>Import Batch #<?php echo intval($importBatch['id']); ?></h2>
                <div class="meta">
                    <?php echo arm_h($importBatch['original_file_name']); ?> • Automatic workbook import
                </div>
            </div>

            <?php
            $batchStatusClass = $importBatch['status'] === 'COMMITTED'
                ? 'green'
                : ($importBatch['status'] === 'ROLLED_BACK' ? 'gray' : 'blue');
            ?>
            <span class="pill <?php echo $batchStatusClass; ?>">
                <?php echo arm_h($importBatch['status']); ?>
            </span>
        </div>

        <?php if ($inventoryBatchMode): ?>
            <div
                class="source-note"
                style="margin-bottom:14px;border-color:#9bc4ff;background:#f2f7ff"
            >
                <b>Inventory Ledger Mode:</b>
                Inventory Worksheet and Inventory Adjustment are preserved as separate record types. Commit requires a clean Adjustment dataset, so use <b>Delete ALL Adjustment Data</b> before committing if old records still exist.
            </div>

            <?php if ($inventoryAsyncActive): ?>
                <?php
                $inventoryProgressProcessed = intval(
                    $inventoryAsyncState['processed_records']
                        ?? $inventoryAsyncState['inserted']
                        ?? 0
                );
                $inventoryProgressEstimated = max(
                    1,
                    intval($inventoryAsyncState['estimated_total'] ?? 0)
                );
                $inventoryProgressPercent = min(
                    99.8,
                    ($inventoryProgressProcessed / $inventoryProgressEstimated) * 100
                );
                $inventoryProgressSources = (array) ($inventoryAsyncState['sources'] ?? []);
                $inventoryProgressSheetIndex = intval($inventoryAsyncState['sheet_index'] ?? 0);
                $inventoryProgressSheet = $inventoryProgressSources[$inventoryProgressSheetIndex]['name'] ?? '';
                ?>

                <div
                    id="inventoryAsyncProgress"
                    data-batch-id="<?php echo intval($importBatch['id']); ?>"
                    data-csrf="<?php echo arm_h(csrf_token()); ?>"
                    style="margin-bottom:14px;padding:15px;border:1px solid #b9d3f7;border-radius:13px;background:#f8fbff"
                >
                    <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap">
                        <div>
                            <b id="inventoryProgressTitle" style="color:#174793">
                                <?php
                                echo $inventoryAsyncStatus === 'COMMITTING'
                                    ? 'Saving Inventory Records'
                                    : 'Reading Inventory Workbook';
                                ?>
                            </b>
                            <div id="inventoryProgressMessage" class="meta" style="margin-top:5px">
                                Processing in short resumable batches. Keep this page open; a temporary request failure will retry from the last saved position.
                            </div>
                        </div>

                        <span class="pill blue" id="inventoryProgressPercent">
                            <?php echo number_format($inventoryProgressPercent, 1); ?>%
                        </span>
                    </div>

                    <div
                        style="height:10px;background:#e7eef8;border-radius:999px;overflow:hidden;margin-top:12px"
                    >
                        <div
                            id="inventoryProgressBar"
                            style="height:100%;width:<?php echo number_format($inventoryProgressPercent, 2, '.', ''); ?>%;background:#2f6fd2;border-radius:999px;transition:width .25s ease"
                        ></div>
                    </div>

                    <div
                        id="inventoryProgressDetail"
                        class="meta"
                        style="margin-top:8px"
                    >
                        <?php
                        echo number_format($inventoryProgressProcessed)
                            . ' of approximately '
                            . number_format($inventoryProgressEstimated)
                            . ' rows';
                        if ($inventoryProgressSheet !== '') {
                            echo ' • ' . arm_h($inventoryProgressSheet);
                        }
                        ?>
                    </div>

                    <button
                        type="button"
                        class="btn btn-light btn-sm"
                        id="inventoryProgressRetry"
                        style="display:none;margin-top:10px"
                    >
                        Retry Processing
                    </button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($importSheetSummary): ?>
            <div class="sheet-grid" style="margin-bottom:14px">
                <?php foreach ($importSheetSummary as $sheetSummary): ?>
                    <div class="sheet-card">
                        <b>✓ <?php echo arm_h($sheetSummary['source_sheet']); ?></b>
                        <div class="meta">
                            <?php echo number_format((int) $sheetSummary['total_rows']); ?> transaction rows •
                            <?php echo number_format((int) $sheetSummary['new_rows']); ?> new •
                            <?php echo number_format((int) $sheetSummary['update_rows']); ?> update •
                            <?php echo number_format((int) $sheetSummary['warning_rows']); ?> warnings
                            <?php if (intval($sheetSummary['source_duplicate_rows'] ?? 0) > 0): ?>
                                • <?php echo number_format((int) $sheetSummary['source_duplicate_rows']); ?> exact source duplicate preserved
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="recon <?php echo $reconciled ? 'ok' : ''; ?>">
            <div>
                <label>Records</label>
                <strong><?php echo number_format($sourceM['records'] ?? 0); ?></strong>
            </div>
            <div>
                <label>Numeric Amount Rows</label>
                <strong><?php echo number_format($sourceM['numeric_amount_rows'] ?? 0); ?></strong>
            </div>
            <div>
                <label>Positive</label>
                <strong><?php echo arm_money($sourceM['positive'] ?? 0); ?></strong>
            </div>
            <div>
                <label>Negative</label>
                <strong><?php echo arm_money($sourceM['negative'] ?? 0); ?></strong>
            </div>
            <div>
                <label>Net</label>
                <strong><?php echo arm_money($sourceM['net'] ?? 0); ?></strong>
            </div>
            <div>
                <label>SKUs / Qty</label>
                <strong>
                    <?php echo arm_num($sourceM['sku_total'] ?? 0); ?> /
                    <?php echo arm_num($sourceM['qty_total'] ?? 0); ?>
                </strong>
            </div>
        </div>

        <div class="meta" style="margin-top:10px">
            Placeholder rows excluded: <?php echo number_format($sourceM['placeholders'] ?? 0); ?> •
            Source vs ORDESK Preview:
            <b><?php echo $reconciled ? 'MATCHED' : 'NOT RECONCILED'; ?></b> •
            Blocking issues: <?php echo number_format($blocking); ?>
        </div>
<div class="table-wrap" style="margin-top:14px"><table><thead><tr><th>Year</th><th>Reporting Month</th><th>Source Records</th><th>Preview Records</th><th>Positive</th><th>Negative</th><th>Source Net</th><th>Preview Net</th><th>Status</th></tr></thead><tbody><?php $yearKeys=array_values(array_unique(array_merge(array_map('intval',array_keys((array)($sourceM['years']??[]))),array_map('intval',array_keys((array)($previewM['years']??[]))))));sort($yearKeys);foreach($yearKeys as $yr):$sy=$sourceM['years'][$yr]??[];$py=$previewM['years'][$yr]??[];$monthKeys=array_values(array_unique(array_merge(array_map('intval',array_keys((array)($sy['months']??[]))),array_map('intval',array_keys((array)($py['months']??[]))))));sort($monthKeys);foreach($monthKeys as $mo):$sm=$sy['months'][$mo]??[];$pm=$py['months'][$mo]??[];$monthOk=arm_metrics_compare_bucket($sm,$pm);?><tr><td><b><?php echo intval($yr);?></b></td><td><?php echo $mo===0?'Unmapped Month':arm_h(arm_month_name($mo));?></td><td><?php echo number_format($sm['records']??0);?></td><td><?php echo number_format($pm['records']??0);?></td><td><?php echo arm_money($sm['positive']??0);?></td><td><?php echo arm_money($sm['negative']??0);?></td><td><?php echo arm_money($sm['net']??0);?></td><td><?php echo arm_money($pm['net']??0);?></td><td><span class="pill <?php echo $monthOk?'green':'red';?>"><?php echo $monthOk?'MATCHED':'DIFFERENCE';?></span></td></tr><?php endforeach;endforeach;if(!$yearKeys):?><tr><td colspan="9" class="empty">No year/month source metrics.</td></tr><?php endif;?></tbody></table></div>
<?php if ($inventoryBatchMode && $importBatch['status'] === 'FAILED'): ?>
    <?php $failedImportState = ail_async_batch_state($importBatch, 'committed_metrics_json'); ?>
    <div class="alert error" style="margin-top:14px"><?php echo arm_h($failedImportState['message'] ?? 'Inventory import failed.'); ?></div>
    <form method="POST" class="actions" onsubmit="return confirm('Rebuild this failed preview from the stored workbook?');">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="rebuild_import_preview">
        <input type="hidden" name="batch_id" value="<?php echo intval($importBatch['id']); ?>">
        <button class="btn btn-primary">Rebuild Preview</button>
    </form>
<?php endif; ?>
<?php if ($inventoryBatchMode && intval($sourceM['inventory_controls_version'] ?? 0) === 1 && is_array($sourceM['inventory_controls'] ?? null)): ?>
    <h3 style="margin-top:18px">Inventory Quantity Controls</h3>
    <div class="meta">Preview quantities at the existing six-decimal storage precision, verified against database totals before completion.</div>
    <div class="table-wrap" style="margin-top:10px"><table><thead><tr><th>Year / Month</th><th>Type</th><th>Records</th><th>Numeric Qty Rows</th><th>Blank Qty Rows</th><th>Positive Qty</th><th>Negative Qty</th><th>Net Qty</th></tr></thead><tbody>
    <?php $quantityControlRows = $sourceM['inventory_controls']; ksort($quantityControlRows, SORT_STRING); ?>
    <?php foreach (array_slice($quantityControlRows, 0, 200, true) as $controlKey => $controlBucket): ?>
        <?php if (!is_array($controlBucket)) { continue; } ?>
        <?php $controlParts = explode('|', $controlKey, 2); ?>
        <tr><td><?php echo arm_h($controlParts[0]); ?></td><td><?php echo arm_h(ail_display_type($controlParts[1] ?? '')); ?></td>
        <td><?php echo number_format(intval($controlBucket['records'] ?? 0)); ?></td><td><?php echo number_format(intval($controlBucket['numeric_qty_rows'] ?? 0)); ?></td><td><?php echo number_format(intval($controlBucket['blank_qty_rows'] ?? 0)); ?></td>
        <td><?php echo arm_h(ail_controls_decimal($controlBucket['positive_units'] ?? null)); ?></td><td><?php echo arm_h(ail_controls_decimal($controlBucket['negative_units'] ?? null)); ?></td><td><?php echo arm_h(ail_controls_decimal($controlBucket['net_units'] ?? null)); ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php if (count($quantityControlRows) > 200): ?><div class="meta">Showing the first 200 groups. Completion checks include every group.</div><?php endif; ?>
<?php endif; ?>
<?php if ($importBatch['status'] === 'PREVIEW'): ?>
    <?php if (!$reconciled || $blocking > 0 || $inventoryNeedsControlRebuild): ?>
        <div class="alert error" style="margin-top:14px">
            <b>Commit is currently unavailable.</b>
            <?php if ($inventoryNeedsControlRebuild): ?>
                Rebuild Preview to prepare the current year/month/Type quantity controls from the stored workbook.
            <?php endif; ?>
            <?php if (!$reconciled): ?>
                At least one year/month does not reconcile with the Excel source.
            <?php endif; ?>
            <?php if ($blocking > 0): ?>
                <?php echo number_format($blocking); ?> blocking row(s) still need review.
            <?php endif; ?>
            Rows marked as exact source duplicates are preserved automatically and are not blocking.
            <br>
            <span class="meta">
                If this preview was created before the latest import fix, rebuild it so the stored source/preview totals are recalculated with the current rules.
            </span>
        </div>
    <?php endif; ?>

    <div class="actions">
        <?php if (!$reconciled || $blocking > 0 || $inventoryNeedsControlRebuild): ?>
            <form
                method="POST"
                onsubmit="return confirm('Rebuild this preview from the same stored Excel workbook using the latest import rules?');"
            >
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="rebuild_import_preview">
                <input
                    type="hidden"
                    name="batch_id"
                    value="<?php echo intval($importBatch['id']); ?>"
                >
                <button class="btn btn-primary" type="submit">Rebuild Preview</button>
            </form>

            <button
                class="btn btn-light"
                type="button"
                disabled
                title="Commit is enabled only after every year/month is matched."
            >
                Commit Reconciled Import
            </button>
        <?php else: ?>
            <form
                method="POST"
                onsubmit="return confirm('Commit this reconciled Adjustment import?');"
            >
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="commit_import">
                <input
                    type="hidden"
                    name="batch_id"
                    value="<?php echo intval($importBatch['id']); ?>"
                >
                <button class="btn btn-success">Commit Reconciled Import</button>
            </form>
        <?php endif; ?>
    </div>
<?php elseif ($importBatch['status'] === 'COMMITTED' && $isSystemAdminActor): ?>
    <form
        method="POST"
        class="actions"
        onsubmit="return confirm('Rollback this entire Adjustment import batch?');"
    >
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="rollback_import">
        <input
            type="hidden"
            name="batch_id"
            value="<?php echo intval($importBatch['id']); ?>"
        >
        <button class="btn btn-danger">Rollback Batch</button>
    </form>
<?php endif; ?>
</div>
<div class="panel">
    <div class="section-title">
        <div>
            <h2>Preview / Issues</h2>
            <div class="meta">First 200 rows, with exact source row and action.</div>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th style="width:8%">Row</th>
                    <th style="width:12%">Action</th>
                    <th style="width:12%">Quality</th>
                    <th style="width:22%">Ref / Location</th>
                    <th style="width:16%">Amount</th>
                    <th>Message</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($importRows as $importRow): ?>
                    <?php
                    $previewPayload = json_decode(
                        (string) $importRow['payload_json'],
                        true
                    ) ?: [];

                    $previewQualityClass = $importRow['validation_status'] === 'ERROR'
                        ? 'red'
                        : ($importRow['validation_status'] === 'WARNING' ? 'orange' : 'green');
                    ?>
                    <tr>
                        <td><?php echo intval($importRow['source_row']); ?></td>
                        <td>
                            <span class="pill blue">
                                <?php echo arm_h($importRow['import_action']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="pill <?php echo $previewQualityClass; ?>">
                                <?php echo arm_h($importRow['validation_status']); ?>
                            </span>
                        </td>
                        <td>
                            <strong>
                                <?php
                                echo arm_h(
                                    ($previewPayload['ref_no'] ?? '')
                                    ?: ($previewPayload['ref_code'] ?? '-')
                                );
                                ?>
                            </strong>
                            <div class="sub">
                                <?php
                                echo arm_h(
                                    ($previewPayload['company'] ?? '-')
                                    . ' • '
                                    . ($previewPayload['transacting_location'] ?? '-')
                                );
                                ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($previewPayload['total_amount'] === null): ?>
                                <?php if ($inventoryBatchMode): ?>
                                    <span class="pill gray">No amount in source</span>
                                <?php else: ?>
                                    <span class="pill orange">Excluded: text/problem</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php echo arm_h(arm_money($previewPayload['total_amount'])); ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo arm_h($importRow['validation_message']); ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$importRows): ?>
                    <tr>
                        <td colspan="6" class="empty">No preview rows.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif;?>
<div class="panel"><h2>Recent Import Batches</h2><div class="mini-list"><?php foreach($recentBatches as $b):?><div class="mini-row"><div><a href="adjustment_report.php?view=import&batch=<?php echo intval($b['id']);?>"><b>#<?php echo intval($b['id']);?> • Workbook Import</b></a><div class="meta"><?php echo arm_h($b['original_file_name']);?> • <?php echo arm_h($b['created_at']);?></div></div><span class="pill <?php echo $b['status']==='COMMITTED'?'green':'blue';?>"><?php echo arm_h($b['status']);?></span></div><?php endforeach;if(!$recentBatches):?><div class="empty">No imports yet.</div><?php endif;?></div></div>
<?php endif; ?>

<?php if($view==='detail'&&$detail):$back=$_GET;$back['view']='records';unset($back['id']);?>
<div class="hero"><div><a href="adjustment_report.php?<?php echo arm_h(http_build_query($back));?>" style="text-decoration:none;font-weight:800;color:#2453a5">← Back to Adjustment Records</a><h1 style="margin-top:12px"><?php echo arm_h($detail['record_no']);?></h1><p><?php echo arm_h(($detail['company']?:'-').' • '.($detail['transacting_location']?:'-').' • '.arm_month_name($detail['report_month']).' '.$detail['report_year']);?></p></div><div><span class="pill <?php echo $detail['record_status']==='POSTED'?'green':($detail['record_status']==='VOIDED'?'red':'orange');?>"><?php echo arm_h($detail['record_status']);?></span> <span class="pill <?php echo $detail['data_quality_status']==='VALID'?'green':'orange';?>"><?php echo arm_h($detail['data_quality_status']);?></span></div></div>
<div class="panel">
    <div class="section-title">
        <div>
            <h2>Adjustment Details</h2>
            <div class="meta">
                Complete information stays on this dedicated page; the list remains compact and easy to scan.
            </div>
        </div>
    </div>

    <div class="detail-grid">
        <?php
        $boxes = [
            'Posted Month' => arm_month_name($detail['report_month']) . ' ' . $detail['report_year'],
            'Created Date' => $detail['adjustment_created_date'] ?: '-',
            'Posted Date' => $detail['adjustment_posted_date'] ?: '-',
            'Record Type' => ail_display_type($detail['source_record_type'] ?? ''),
            'Source No.' => ($detail['source_no'] ?? '') ?: '-',
            'Document Number' => ($detail['document_number'] ?? '') ?: '-',
            'Findings Of' => $detail['findings_of'] ?: '-',
            'Area / Section' => $detail['area_section'] ?: '-',
            'Subsidiary / Raw Company' => $detail['company_raw'] ?: '-',
            'Company' => $detail['company'] ?: '-',
            'Transacting Branch / Location' => $detail['transacting_location'] ?: '-',
            'Warehouse To Adjust' => $detail['warehouse'] ?: '-',
            'Reason' => $detail['adjustment_reason'] ?: '-',
            'Adjustment Type' => $detail['adjustment_type'] ?: '-',
            'Item' => ($detail['item_code'] ?? '') ?: '-',
            'Category 1' => ($detail['category_1'] ?? '') ?: '-',
            'Alliance Reference Code' => $detail['ref_code'] ?: '-',
            'Ref No.' => $detail['ref_no'] ?: '-',
            'No. of SKUs' => arm_num($detail['sku_count']),
            'Item Qty' => arm_num($detail['item_qty']),
            'Total Amount' => $detail['total_amount'] === null
                ? 'No amount in source workbook'
                : arm_money($detail['total_amount']),
            'Memo' => ($detail['memo'] ?? '') ?: ($detail['remarks'] ?: '-'),
            'Source' => $detail['source_type'],
        ];
        ?>

        <?php foreach ($boxes as $label => $value): ?>
            <div class="detail-box">
                <label><?php echo arm_h($label); ?></label>
                <b><?php echo arm_h($value); ?></b>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($detail['quality_message']): ?>
        <div class="source-note" style="margin-top:12px">
            <?php echo arm_h($detail['quality_message']); ?>
        </div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="section-title">
        <div>
            <h2>Source Traceability</h2>
            <div class="meta">
                Raw source values remain preserved even when canonical values are used for analytics.
            </div>
        </div>
    </div>

    <div class="detail-grid">
        <div class="detail-box">
            <label>Raw Record Type</label>
            <b><?php echo arm_h(($detail['source_record_type_raw'] ?? '') ?: '-'); ?></b>
        </div>
        <div class="detail-box">
            <label>Raw Company</label>
            <b><?php echo arm_h($detail['company_raw'] ?: '-'); ?></b>
        </div>
        <div class="detail-box">
            <label>Raw Location</label>
            <b><?php echo arm_h($detail['transacting_location_raw'] ?: '-'); ?></b>
        </div>
        <div class="detail-box">
            <label>Raw Amount</label>
            <b><?php echo arm_h($detail['total_amount_raw'] ?: '-'); ?></b>
        </div>
        <div class="detail-box">
            <label>Amount Cell Kind</label>
            <b><?php echo arm_h($detail['amount_kind']); ?></b>
        </div>
        <div class="detail-box">
            <label>Source File</label>
            <b><?php echo arm_h($detail['source_file'] ?: '-'); ?></b>
        </div>
        <div class="detail-box">
            <label>Source Sheet</label>
            <b><?php echo arm_h($detail['source_sheet'] ?: '-'); ?></b>
        </div>
        <div class="detail-box">
            <label>Source Row</label>
            <b><?php echo intval($detail['source_row']) ?: '-'; ?></b>
        </div>
        <div class="detail-box">
            <label>Remarks</label>
            <b><?php echo arm_h($detail['remarks'] ?: '-'); ?></b>
        </div>
    </div>
</div>
<div class="panel"><div class="section-title"><div><h2>History</h2><div class="meta">Changes are retained instead of silently overwriting the audit trail.</div></div></div><div class="timeline"><?php foreach($logs as $l):?><div class="timeline-item"><b><?php echo arm_h($l['action']);?></b><div class="meta"><?php echo arm_h($l['details']);?> • <?php echo arm_h($l['user_email']);?> • <?php echo arm_h($l['created_at']);?></div></div><?php endforeach;if(!$logs):?><div class="empty">No manual history entries yet.</div><?php endif;?></div><?php if($detail['record_status']==='DRAFT'):?><form method="POST" class="actions"><?php echo csrf_field();?><input type="hidden" name="action" value="post_record"><input type="hidden" name="record_id" value="<?php echo intval($detail['id']);?>"><a class="btn btn-light" href="adjustment_report.php?view=entry&id=<?php echo intval($detail['id']);?>">Edit Draft</a><button class="btn btn-primary">Post Draft</button></form><?php elseif($detail['record_status']==='POSTED'):?><form method="POST" class="actions" onsubmit="return confirm('Void this Adjustment record while preserving history?');"><?php echo csrf_field();?><input type="hidden" name="action" value="void_record"><input type="hidden" name="record_id" value="<?php echo intval($detail['id']);?>"><input name="void_reason" required placeholder="Void reason" style="max-width:420px"><button class="btn btn-danger">Void Record</button></form><?php endif;?></div>
<?php endif; ?>
</div>
<?php if ($view === 'dashboard'): ?><script src="assets/adjustment_download_report.js?v=2.517" defer></script><script src="assets/adjustment_tabs.js?v=2.460" defer></script><script>
/* V2.474: Embedded so a missing external display file cannot disable the buttons. */
/* V2.473: Record display uses existing values; no request or aggregation. */
(function () {
  'use strict';
  const modes = new Set(['total', 'percent', 'both']);
  const storageKey = 'ordesk.adjustment.recordDisplay.v2.473';
  let mode = 'total';
  const metricStorageKey = 'ordesk.adjustment.summaryMetric.v2.484';
  const metrics = new Set(['qty', 'sku', 'both']);
  let metric = 'qty';
  try {
    const savedMetric = window.sessionStorage.getItem(metricStorageKey);
    if (metrics.has(savedMetric)) metric = savedMetric;
  } catch (_) { /* Graph selection still works without browser storage. */ }
  try {
    const saved = window.sessionStorage.getItem(storageKey);
    if (modes.has(saved)) mode = saved;
  } catch (_) { /* Display still works when browser storage is unavailable. */ }
  // V2.497: Choices belong to each graph, retained independently after tab replacement.
  const chartChoices = new Map();
  function chartChoice(summary) {
    const key = summary.dataset.summaryDomain || 'summary';
    if (!chartChoices.has(key)) {
      const choice = {metric:key === 'summary' ? metric : 'qty', display:key === 'summary' ? mode : 'total'};
      try {
        const saved = JSON.parse(window.sessionStorage.getItem('ordesk.adjustment.chart.v2.497.' + key) || 'null');
        if (saved && metrics.has(saved.metric)) choice.metric = saved.metric;
        if (saved && modes.has(saved.display)) choice.display = saved.display;
      } catch (_) {}
      chartChoices.set(key, choice);
    }
    return chartChoices.get(key);
  }
  function saveChart(summary) {
    const key = summary.dataset.summaryDomain || 'summary';
    try { window.sessionStorage.setItem('ordesk.adjustment.chart.v2.497.' + key, JSON.stringify(chartChoice(summary))); } catch (_) {}
  }
  function dashboard() { return document.getElementById('adjustmentDashboardContent'); }
  function summaryText(value, total, percent, available = true, displayMode = mode) {
    if (!available) { value.textContent = '—'; return; }
    if (displayMode === 'both') {
      const share = document.createElement('small');
      share.className = 'summary-movement-share';
      share.textContent = '(' + percent + ')';
      value.replaceChildren(document.createTextNode(total), share);
    } else value.textContent = displayMode === 'percent' ? percent : total;
  }
  // V2.501: Fit only category names; preserve full text and native title tooltip.
  let categoryFitFrame = 0;
  function fitCategoryLabels() {
    const root = dashboard();
    if (!root) return;
    root.querySelectorAll('[data-summary-domain="category"] .summary-period-heading').forEach(label => {
      let text = label.querySelector('.summary-category-label');
      if (!text) {
        text = document.createElement('span');
        text.className = 'summary-category-label';
        text.textContent = label.textContent;
        label.replaceChildren(text);
      }
      const available = label.clientWidth - 4;
      if (available <= 0) return;
      text.style.transform = 'none';
      text.style.fontSize = '10px';
      let width = text.getBoundingClientRect().width;
      if (width > available) {
        text.style.fontSize = Math.max(8, 10 * available / width) + 'px';
        width = text.getBoundingClientRect().width;
      }
      text.style.transform = 'scaleX(' + Math.min(1, available / Math.max(1, width)) + ')';
    });
  }
  function scheduleCategoryLabels() {
    cancelAnimationFrame(categoryFitFrame);
    categoryFitFrame = requestAnimationFrame(fitCategoryLabels);
  }
  const categoryObserved = new WeakSet();
  const categoryResize = typeof ResizeObserver === 'function' ? new ResizeObserver(scheduleCategoryLabels) : null;
  window.addEventListener('resize', scheduleCategoryLabels);
  if (document.fonts) document.fonts.ready.then(scheduleCategoryLabels);
  // V2.507: Each Company period mode keeps its own multi-selection.
  function companyPeriodSelection(summary) {
    const quarterly=summary.dataset.companyPeriodMode==='quarterly';
    const key=quarterly?'companySelectedQuarters':'companySelectedMonths';
    const maximum=quarterly?4:12;
    const selected=new Set((summary.dataset[key]||'').split(',').filter(v=>/^\d+$/.test(v)).map(Number).filter(v=>v>=1&&v<=maximum));
    return {key, quarterly, selected};
  }
  function applyCompanyPeriod(summary, displayMode) {
    if(summary.dataset.summaryDomain !== 'company' || !summary.dataset.companyMonths || summary.dataset.companyMonths === 'null') return;
    let periods;try { periods=JSON.parse(summary.dataset.companyMonths); } catch (_) { return; }
    const {selected, quarterly}=companyPeriodSelection(summary);
    const selectionMode=summary.dataset.companyPeriodMode || 'monthly';
    const totals=new Map();let skuBase=0;
    Object.entries(periods).forEach(([m, rows])=>{
      const month=Number(m);
      if(selected.size && (month<1 || !selected.has(quarterly?Math.ceil(month/3):month)))return;
      rows.forEach(row=>{const t=totals.get(row.label)||{qty:0,sku:0,records:0,qtyRows:0};t.qty+=Number(row.qty_total)||0;t.sku+=Number(row.sku_total)||0;t.records+=Number(row.records)||0;t.qtyRows+=Number(row.numeric_qty_rows)||0;totals.set(row.label,t);skuBase+=Number(row.sku_total)||0;});
    });
    const qtyBase=[...totals.values()].reduce((n,t)=>n+Math.abs(t.qty),0);
    const num=n=>n.toLocaleString('en-US',{maximumFractionDigits:2});
    const pct=(n,base)=>(base>0?100*n/base:0).toFixed(2)+'%';
    summary.querySelectorAll('[data-summary-graph-period]').forEach(plot=>{
      const t=totals.get(plot.dataset.periodTitle)||{qty:0,sku:0,records:0,qtyRows:0};
      ['qty','sku'].forEach(key=>{plot.dataset[key]=String(t[key]);plot.dataset[key+'Total']=num(t[key]);plot.dataset[key+'Percent']=pct(t[key],key==='qty'?qtyBase:skuBase);plot.dataset[key+'Available']=key==='qty' && t.records>0 && !t.qtyRows?'0':'1';
        const cell=plot.closest('.summary-period-card').querySelector('[data-summary-'+key+'-total]');if(cell){cell.dataset['summary'+(key==='qty'?'Qty':'Sku')+'Total']=String(t[key]);const value=cell.querySelector('[data-adjustment-summary-value]');if(value){value.dataset.total=plot.dataset[key+'Available']==='0'?'—':num(t[key]);value.dataset.percent=plot.dataset[key+'Available']==='0'?'—':plot.dataset[key+'Percent'];}}});
    });
    const root=dashboard();root.querySelectorAll('[data-company-summary-name]').forEach(row=>{const t=totals.get(row.dataset.companySummaryName)||{qty:0,sku:0,records:0,qtyRows:0};row.querySelector('[data-company-summary-records]').textContent=num(t.records);
      ['qty','sku'].forEach(key=>{const value=row.querySelector('[data-company-summary-'+key+']');summaryText(value,num(t[key]),pct(t[key],key==='qty'?qtyBase:skuBase),key!=='qty'||!t.records||t.qtyRows>0,displayMode);value.classList.toggle('negative',t[key]<0);});});
    summary.querySelectorAll('button[data-company-period]').forEach(b=>{const token=b.dataset.companyPeriod;const active=token==='all'?selected.size===0:selected.has(Number(token.slice(1)))&&token[0]===(quarterly?'q':'m');b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    summary.querySelectorAll('[data-company-period-mode]').forEach(b=>{const active=b.dataset.companyPeriodMode===selectionMode;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    summary.querySelectorAll('[data-company-period-list]').forEach(list=>list.hidden=list.dataset.companyPeriodList!==selectionMode);
    const caption=summary.querySelector('[data-company-period-caption]');
    const labels=[...selected].sort((a,b)=>a-b).map(v=>quarterly?'Q'+v:new Date(2000,v-1,1).toLocaleString('en-US',{month:'short'}));
    if(caption)caption.textContent=(labels.length?labels.join(' + '):'All applied periods')+' · Click periods to add/remove · Company graph and Summary only';
  }
  function renderCompanySummaryBars(summary) {
    if(summary.dataset.summaryDomain!=='company')return;
    const plots=[...summary.querySelectorAll('[data-summary-graph-period]')];
    const byName=new Map(plots.map(plot=>[plot.dataset.periodTitle,plot]));
    const metric=chartChoice(summary).metric;
    const maxima={qty:Math.max(1,...plots.map(p=>Math.abs(Number(p.dataset.qty)||0))),sku:Math.max(1,...plots.map(p=>Math.abs(Number(p.dataset.sku)||0)))};
    const root=dashboard();const heading=root.querySelector('[data-company-summary-movement-label]');if(heading)heading.textContent='Movement · '+(metric==='both'?'Qty / SKU':metric==='sku'?'SKU':'Qty');
    root.querySelectorAll('[data-company-summary-name]').forEach(row=>{
      const plot=byName.get(row.dataset.companySummaryName);if(!plot)return;
      ['qty','sku'].forEach(key=>{const series=row.querySelector('[data-company-summary-bar-series="'+key+'"]');const bar=row.querySelector('[data-company-summary-bar="'+key+'"]');if(!series||!bar)return;
        series.hidden=metric!=='both'&&metric!==key;
        const available=plot.dataset[key+'Available']!=='0';const value=available?(Number(plot.dataset[key])||0):0;
        bar.style.width=(100*Math.abs(value)/maxima[key])+'%';bar.classList.toggle('negative',value<0);
        bar.title=(key==='sku'?'SKU ':'Qty ')+(available?plot.dataset[key+'Total']:'—');
      });
    });
  }
  // V2.510: Horizontal panels share rendering, but keep separate chart domains/state.
  function renderHorizontalBreakdown(summary) {
    const choice=chartChoice(summary);summary.dataset.recordDisplay=choice.display;summary.dataset.summaryMetric=choice.metric;
    const rows=[...summary.querySelectorAll('[data-location-row]')];
    const available=(row,key)=>row.dataset['location'+(key==='qty'?'Qty':'Sku')+'Available']!=='0';
    const raw=(row,key)=>available(row,key)?Number(row.dataset['location'+(key==='qty'?'Qty':'Sku')])||0:0;
    const qtyBase=rows.reduce((n,r)=>n+Math.abs(raw(r,'qty')),0),skuBase=rows.reduce((n,r)=>n+raw(r,'sku'),0);
    const maxima={qty:Math.max(1,...rows.map(r=>Math.abs(raw(r,'qty')))),sku:Math.max(1,...rows.map(r=>Math.abs(raw(r,'sku'))))};
    summary.querySelectorAll('[data-adjustment-graph-metric]').forEach(b=>{const active=b.dataset.adjustmentGraphMetric===choice.metric;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    summary.querySelectorAll('[data-adjustment-display-mode]').forEach(b=>{const active=b.dataset.adjustmentDisplayMode===choice.display;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});
    const heading=summary.querySelector('[data-location-movement-heading]');if(heading)heading.textContent='Movement · '+(choice.metric==='both'?'Qty / SKU':choice.metric==='sku'?'SKU':'Qty');
    rows.forEach(row=>['qty','sku'].forEach(key=>{
      const value=raw(row,key),isAvailable=available(row,key),base=key==='qty'?qtyBase:skuBase;
      let ratio=base>0?100*value/base:0;if(Math.abs(ratio)<0.005)ratio=0;
      const total=row.dataset['location'+(key==='qty'?'Qty':'Sku')+'Total'];
      const output=row.querySelector('[data-location-value="'+key+'"]');summaryText(output,total,ratio.toFixed(2)+'%',isAvailable,choice.display);
      if(key==='qty')output.parentElement.classList.toggle('negative',value<0);
      const series=row.querySelector('[data-location-series="'+key+'"]');series.hidden=choice.metric!=='both'&&choice.metric!==key;
      const bar=row.querySelector('[data-location-bar="'+key+'"]');bar.style.width=(100*Math.abs(value)/maxima[key])+'%';bar.title=(key==='qty'?'Qty ':'SKU ')+(isAvailable?total:'—');
    }));
  }
  function renderGraph(root) {
    if (categoryResize && !categoryObserved.has(root)) { categoryResize.observe(root); categoryObserved.add(root); }
    scheduleCategoryLabels();
    root.querySelectorAll('[data-adjustment-summary]').forEach(summary => {
      if(['locations','business_group'].includes(summary.dataset.summaryDomain)){renderHorizontalBreakdown(summary);return;}
      const choice = chartChoice(summary);
      const metric = choice.metric;
      const mode = choice.display;
      summary.dataset.recordDisplay = mode;
      applyCompanyPeriod(summary, mode);
      renderCompanySummaryBars(summary);
      summary.querySelectorAll('[data-adjustment-summary-value]').forEach(value => summaryText(value, value.dataset.total, value.dataset.percent, true, mode));
      summary.querySelectorAll('[data-adjustment-graph-metric]').forEach(button => {
        const active = button.dataset.adjustmentGraphMetric === metric;
        button.classList.toggle('active', active);button.setAttribute('aria-pressed', String(active));
      });
      summary.querySelectorAll('[data-adjustment-display-mode]').forEach(button => {
        const active = button.dataset.adjustmentDisplayMode === mode;
        button.classList.toggle('active', active);button.setAttribute('aria-pressed', String(active));
      });
      summary.dataset.summaryMetric = metric;
      const legend = summary.querySelector('[data-summary-both-legend]');
      if (legend) legend.hidden = metric !== 'both';
      const plots = Array.from(summary.querySelectorAll('[data-summary-graph-period]'));
      const primaryMetric = metric === 'both' ? 'qty' : metric;
      const available = (plot, key = primaryMetric) => key === 'sku' ? plot.dataset.skuAvailable !== '0' : plot.dataset.qtyAvailable !== '0';
      const rawValue = (plot, key = primaryMetric) => available(plot, key) ? Number(plot.dataset[key]) || 0 : 0;
      const maximum = Math.max(1, ...plots.map(plot => Math.abs(rawValue(plot))));
      const skuMaximum = Math.max(1, ...plots.map(plot => Math.abs(rawValue(plot, 'sku'))));
      plots.forEach(plot => {
        const raw = rawValue(plot);
        const total = plot.dataset[primaryMetric + 'Total'];
        const percent = plot.dataset[primaryMetric + 'Percent'];
        const label = primaryMetric === 'sku' ? 'Total SKU' : 'Net Qty';
        const value = plot.querySelector('[data-adjustment-graph-value]');
        const bar = plot.querySelector('.summary-primary-series .summary-period-bar');
        if (value) summaryText(value, total, percent, available(plot), mode);
        if (bar) {
          bar.style.height = Math.max(7, Math.round(Math.abs(raw) / maximum * 175)) + 'px';
          bar.title = plot.dataset.periodTitle + ' • ' + label + ' ' + total + ' • ' + percent;
        }
        const secondary = plot.querySelector('.summary-secondary-series');
        const primaryLabel = plot.querySelector('[data-summary-primary-label]');
        if (primaryLabel) primaryLabel.hidden = metric !== 'both';
        if (secondary) {
          secondary.hidden = metric !== 'both';
          const skuRaw = rawValue(plot, 'sku');
          secondary.classList.toggle('negative', skuRaw < 0);
          const skuValue = secondary.querySelector('[data-adjustment-secondary-value]');
          const skuBar = secondary.querySelector('.summary-period-bar');
          if (skuValue) summaryText(skuValue, plot.dataset.skuTotal, plot.dataset.skuPercent, available(plot, 'sku'), mode);
          if (skuBar) {
            skuBar.style.height = Math.max(7, Math.round(Math.abs(skuRaw) / skuMaximum * 175)) + 'px';
            skuBar.title = plot.dataset.periodTitle + ' • Total SKU ' + plot.dataset.skuTotal + ' • ' + plot.dataset.skuPercent;
          }
        }
        plot.classList.toggle('negative', raw < 0);
        plot.setAttribute('aria-label', plot.dataset.periodTitle + ' ' + label + ' ' + total + ' (' + percent + ')' + (metric === 'both' ? ' • Total SKU ' + plot.dataset.skuTotal + ' (' + plot.dataset.skuPercent + ')' : ''));
      });
      summary.querySelectorAll('[data-summary-row-label]').forEach(label => label.classList.toggle('is-selected-summary-row', metric === 'both' || label.dataset.summaryRowLabel === metric));
      const reasonDomain = summary.dataset.summaryDomain === 'reason';
      const description = summary.querySelector('[data-summary-metric-description]');
      if (description) description.textContent = metric === 'both' ? 'Qty and SKU by period · separate series scales' : metric === 'sku' ? 'SKU count by period · current filtered records' : 'Net Qty by period · signed inventory quantity';
      const percentageDescription = summary.querySelector('[data-summary-percentage-description]');
      if (percentageDescription) percentageDescription.textContent = metric === 'both' ? 'Qty % uses absolute net period Qty; SKU % uses filtered Total SKUs. Each series uses its own scale.' : metric === 'sku' ? 'SKU % uses period SKU count divided by Total SKUs in the current filtered results.' : 'Qty % uses signed period Qty divided by absolute net Qty across displayed periods.';
      if (summary.dataset.summaryDomain === 'alliance') {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by Alliance prefix · separate scales · current filters' : metric === 'sku' ? 'SKU count by Alliance prefix · current filters' : 'Net Qty by Alliance prefix · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Qty % = signed prefix Qty / positive plus absolute negative Qty in all filtered records. SKU % = prefix SKU / filtered Total SKUs. Percentages use all filtered records; each series uses its own scale.';
      }
      if (summary.dataset.summaryDomain === 'company') {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by company · separate scales · current filters' : metric === 'sku' ? 'SKU count by company · current filters' : 'Net Qty by company · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Qty % uses signed company Qty divided by absolute net Qty across companies. SKU % uses company SKU count divided by Total SKUs in the selected Company period. Each series uses its own scale.';
      }
      if (summary.dataset.summaryDomain === 'category') {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by inventory category · separate scales · current filters' : metric === 'sku' ? 'SKU count by inventory category · current filters' : 'Net Qty by inventory category · current filters';
        if (percentageDescription) percentageDescription.textContent = 'Qty % uses signed category Qty divided by absolute net Qty across categories. SKU % uses category SKU count divided by filtered Total SKUs. Each series uses its own scale.';
      }
      if (reasonDomain) {
        if (description) description.textContent = metric === 'both' ? 'Qty and SKU by reason · separate series scales · current filters' : metric === 'sku' ? 'SKU count by reason · current filters' : 'Net Qty by reason · signed inventory quantity · current filters';
        if (percentageDescription) percentageDescription.textContent = metric === 'both' ? 'Qty % uses signed reason Qty divided by absolute net Qty across reasons; SKU % uses filtered Total SKUs. Each series uses its own scale.' : metric === 'sku' ? 'SKU % uses reason SKU count divided by Total SKUs in the current filtered results.' : 'Qty % uses signed reason Qty divided by absolute net Qty across displayed reasons.';
      }
    });
  }
  // V2.513: Colors are cosmetic, per user/browser/workspace/panel.
  const paletteDefaults={positive:'#4d82dd',negative:'#c55353',sku:'#8056cd'};
  const panelPalettes=new Map(),paletteOriginals=new WeakMap();
  const paletteHex=v=>typeof v==='string'&&/^#[0-9a-f]{6}$/i.test(v);
  const paletteBars='.summary-period-bar, .hbar-fill, .progress-track > i, [data-company-summary-bar]';
  function paletteKey(panel,root){
    const title=panel.querySelector('h2')?.textContent.trim()||'Graph';
    return 'ordesk.adjustment.colors.v2.513.'+root.dataset.paletteOwner+'.'+root.dataset.workspace+'.'+(panel.dataset.summaryDomain||panel.id||title);
  }
  function panelPalette(key){
    if(!panelPalettes.has(key)){let saved=null;try{const data=JSON.parse(localStorage.getItem(key)||'null');if(data&&Object.keys(paletteDefaults).every(k=>paletteHex(data[k])))saved=data;}catch(_){}panelPalettes.set(key,saved);}
    return panelPalettes.get(key);
  }
  function paletteSeries(bar,panel){
    if(bar.classList.contains('legend-sku')||bar.dataset.companySummaryBar==='sku'||bar.dataset.locationBar==='sku'||bar.closest('.summary-secondary-series'))return 'sku';
    if(bar.classList.contains('legend-qty'))return 'positive';
    if(bar.classList.contains('summary-period-bar')){
      if(panel.dataset.summaryMetric==='sku')return 'sku';
      return bar.closest('.summary-period-plot')?.classList.contains('negative')?'negative':'positive';
    }
    if(bar.dataset.companySummaryBar==='qty')return bar.classList.contains('negative')?'negative':'positive';
    if(bar.dataset.locationBar==='qty'){const row=bar.closest('[data-location-row]');return Number(row?.dataset.locationQty)<0?'negative':'positive';}
    return bar.dataset.graphSign==='negative'?'negative':'positive';
  }
  function colorPanel(panel,palette){
    panel.querySelectorAll(paletteBars+', .legend-qty, .legend-sku').forEach(bar=>{
      if(!paletteOriginals.has(bar))paletteOriginals.set(bar,{value:bar.style.getPropertyValue('background'),priority:bar.style.getPropertyPriority('background')});
      if(palette){bar.style.setProperty('background',palette[paletteSeries(bar,panel)],'important');}
      else {const original=paletteOriginals.get(bar);if(original.value)bar.style.setProperty('background',original.value,original.priority);else bar.style.removeProperty('background');}
    });
  }
  function renderChartColors(root){
    root.querySelectorAll('section.panel').forEach(panel=>{
      if(!panel.querySelector(paletteBars))return;
      const head=panel.querySelector('.panel-head');if(!head)return;
      panel.classList.add('palette-panel');const key=paletteKey(panel,root);panel.dataset.colorPanelKey=key;
      let menu=panel.querySelector('.chart-color-menu');
      if(!menu){
        menu=document.createElement('details');menu.className='chart-color-menu';
        const summary=document.createElement('summary');summary.textContent='Colors';summary.setAttribute('aria-label','Customize '+(panel.querySelector('h2')?.textContent.trim()||'graph')+' colors');menu.append(summary);
        const fields=document.createElement('div');fields.className='chart-color-fields';
        const hasSku=!!panel.querySelector('[data-summary-graph-period], [data-location-bar="sku"], [data-company-summary-bar="sku"]');
        Object.entries({positive:'Positive Qty / Movement',negative:'Negative Qty / Movement',sku:'SKU'}).forEach(([series,labelText])=>{
          if(series==='sku'&&!hasSku)return;
          const label=document.createElement('label');label.className='chart-color-field';const text=document.createElement('span');text.textContent=labelText;
          const input=document.createElement('input');input.type='color';input.dataset.chartColorSeries=series;input.setAttribute('aria-label',labelText+' color');label.append(text,input);fields.append(label);
        });
        const reset=document.createElement('button');reset.type='button';reset.className='chart-color-reset';reset.dataset.chartColorReset='true';reset.textContent='Reset colors';fields.append(reset);
        const note=document.createElement('p');note.className='chart-color-note';note.textContent='For this graph only. Saved for your account in this browser.';fields.append(note);menu.append(fields);
        (head.querySelector('.trend-toolbar')||head).append(menu);
      }
      const palette=panelPalette(key);menu.querySelectorAll('[data-chart-color-series]').forEach(input=>input.value=(palette||paletteDefaults)[input.dataset.chartColorSeries]);colorPanel(panel,palette);
    });
  }
  document.addEventListener('input',event=>{
    const input=event.target;if(!input.matches?.('input[data-chart-color-series]')||!paletteHex(input.value))return;
    const panel=input.closest('.palette-panel'),root=dashboard();if(!panel||!root||!root.contains(panel))return;
    const key=paletteKey(panel,root),palette={...(panelPalette(key)||paletteDefaults),[input.dataset.chartColorSeries]:input.value};
    panelPalettes.set(key,palette);try{localStorage.setItem(key,JSON.stringify(palette));}catch(_){}colorPanel(panel,palette);
  });
  document.addEventListener('click',event=>{
    const button=event.target.closest?.('button[data-chart-color-reset]');if(!button)return;
    const panel=button.closest('.palette-panel'),root=dashboard();if(!panel||!root||!root.contains(panel))return;
    const key=paletteKey(panel,root);panelPalettes.set(key,null);try{localStorage.removeItem(key);}catch(_){}
    panel.querySelectorAll('[data-chart-color-series]').forEach(input=>input.value=paletteDefaults[input.dataset.chartColorSeries]);colorPanel(panel,null);
  });

  const dashWidgets=['type_summary','kpi','summary','type','reason','category','company','company_summary','locations','business_group','calculation','management','warehouse','source'];
  const dashDefaults={style:'analytics',chart:'bar',size:'medium',widgets:dashWidgets.slice()};
  let dashLayout=null;
  function dashLayoutKey(root){return 'ordesk.adjustment.dashboard.layout.v2.515.'+(root.dataset.paletteOwner||'0');}
  function cleanDashLayout(raw){raw=raw&&typeof raw==='object'?raw:{};return {style:['executive','analytics','visual','compact','branch_focus','audit_matrix'].includes(raw.style)?raw.style:'analytics',chart:raw.chart==='table'?'table':'bar',size:['small','medium','large','full'].includes(raw.size)?raw.size:'medium',widgets:Array.isArray(raw.widgets)?dashWidgets.filter(k=>raw.widgets.includes(k)):dashWidgets.slice()};}
  function dashWidgetKey(panel){
    if(panel.classList.contains('adjustment-kpi-panel'))return 'kpi';
    if(panel.hasAttribute('data-adjustment-summary')){const d=panel.dataset.summaryDomain;return ({reason:'type',alliance:'reason',category:'category',company:'company',locations:'locations',business_group:'business_group'})[d]||'summary';}
    const title=panel.querySelector('h2')?.textContent.trim()||'';
    if(/Calculation$/.test(title))return 'calculation';
    return ({'Type Summary':'type_summary','Type of Adjustment':'type','Reason of Adjustment':'reason','Reasons of Adjustment':'reason','Inventory Category Breakdown':'category','Company Performance':'company','Company Summary':'company_summary','Transacting Location Performance':'locations','All Transacting Locations':'locations','SW/Ocampos':'business_group','SW/Ocampos Breakdown':'business_group','Management Summary':'management','Warehouse Summary':'warehouse','Source Summary':'source'})[title]||null;
  }
  function applyDashLayout(root){
    root.dataset.dashStyle=dashLayout.style;root.dataset.dashChart=dashLayout.chart;root.dataset.dashSize=dashLayout.size;
    root.querySelectorAll('section.panel').forEach(panel=>{const key=dashWidgetKey(panel);if(!key)return;panel.dataset.dashWidget=key;panel.classList.toggle('dash-widget-hidden',!dashLayout.widgets.includes(key));});
    root.querySelectorAll('.overview-lower,.workspace-two-column').forEach(group=>{const panels=[...group.querySelectorAll('section.panel')];group.hidden=panels.length>0&&panels.every(panel=>panel.classList.contains('dash-widget-hidden'));});
  }
  function populateDashLayout(form){['style','chart','size'].forEach(k=>form.querySelectorAll('[name="dash_'+k+'"]').forEach(el=>el.checked=el.value===dashLayout[k]));form.querySelectorAll('[name="dash_widgets"]').forEach(el=>el.checked=dashLayout.widgets.includes(el.value));}
  function renderDashboardLayout(root){
    if(!dashLayout){let saved=null;try{saved=JSON.parse(localStorage.getItem(dashLayoutKey(root))||'null');}catch(e){}dashLayout=cleanDashLayout(saved);}
    applyDashLayout(root);
    const form=root.querySelector('#adjustmentLayoutForm');if(!form||form.dataset.layoutBound)return;
    form.dataset.layoutBound='1';populateDashLayout(form);
    const status=form.querySelector('#adjustmentLayoutStatus');
    function read(){return cleanDashLayout({style:form.querySelector('[name="dash_style"]:checked')?.value,chart:form.querySelector('[name="dash_chart"]:checked')?.value,size:form.querySelector('[name="dash_size"]:checked')?.value,widgets:[...form.querySelectorAll('[name="dash_widgets"]:checked')].map(el=>el.value)});}
    form.addEventListener('change',()=>{dashLayout=read();applyDashLayout(root);status.textContent='Preview updated. Save My Dashboard to keep these choices across dashboard tabs.';});
    form.addEventListener('submit',e=>{e.preventDefault();dashLayout=read();applyDashLayout(root);try{localStorage.setItem(dashLayoutKey(root),JSON.stringify(dashLayout));status.textContent='Dashboard saved. These preferences apply across your dashboard tabs in this browser.';}catch(err){status.textContent='Preferences applied for this page. Browser storage is unavailable, so they could not be saved.';}});
    form.querySelector('#adjustmentResetLayout').addEventListener('click',()=>{dashLayout=cleanDashLayout(dashDefaults);populateDashLayout(form);applyDashLayout(root);try{localStorage.removeItem(dashLayoutKey(root));status.textContent='Default layout restored. Your individual graph colors and data controls are preserved.';}catch(err){status.textContent='Defaults restored for this page. Browser storage is unavailable.';}});
  }

  function render() {
    const root = dashboard();
    if (!root) return;
    root.dataset.recordDisplay = mode;
    root.querySelectorAll('[data-adjustment-record-value]').forEach(value => {
      if (value.closest('[data-adjustment-summary]')) return;
      const total = value.dataset.total;
      const percent = value.dataset.percent;
      // Summary columns keep large totals and percentages on separate lines.
      if (mode === 'both' && value.hasAttribute('data-adjustment-summary-value')) {
        const share = document.createElement('small');
        share.className = 'summary-movement-share';
        share.textContent = '(' + percent + ')';
        value.replaceChildren(document.createTextNode(total), share);
      } else {
        value.textContent = mode === 'percent' ? percent : mode === 'both' ? total + ' (' + percent + ')' : total;
      }
    });
    root.querySelectorAll('[data-adjustment-display-mode]').forEach(button => {
      if (button.closest('[data-adjustment-summary]')) return;
      const active = button.dataset.adjustmentDisplayMode === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    renderGraph(root);
    renderChartColors(root);
    renderDashboardLayout(root);
  }
  const root = dashboard();
  if (!root) return;
  document.addEventListener('click', event => {
    const current = dashboard();
    const periodButton=event.target.closest ? event.target.closest('button[data-company-period], button[data-company-period-mode]') : null;
    if(periodButton && current && current.contains(periodButton)){const company=periodButton.closest('[data-summary-domain="company"]');if(!company)return;
      if(periodButton.dataset.companyPeriodMode){company.dataset.companyPeriodMode=periodButton.dataset.companyPeriodMode;}
      else {
        const {key, quarterly, selected}=companyPeriodSelection(company);
        const token=periodButton.dataset.companyPeriod;
        if(token==='all')selected.clear();
        else {
          const number=Number(token.slice(1));
          if(token[0]!==(quarterly?'q':'m')||!Number.isInteger(number)||number<1||number>(quarterly?4:12))return;
          if(selected.has(number))selected.delete(number);else selected.add(number);
        }
        company.dataset[key]=[...selected].sort((a,b)=>a-b).join(',');
      }
      render();return;
    }
    const metricButton = event.target.closest ? event.target.closest('[data-adjustment-graph-metric]') : null;
    if (metricButton && current && current.contains(metricButton) && metrics.has(metricButton.dataset.adjustmentGraphMetric)) {
      const summary = metricButton.closest('[data-adjustment-summary]');
      if (!summary) return;
      chartChoice(summary).metric = metricButton.dataset.adjustmentGraphMetric;
      saveChart(summary);
      render();
      return;
    }
    const button = event.target.closest ? event.target.closest('[data-adjustment-display-mode]') : null;
    if (!button || !current || !current.contains(button) || !modes.has(button.dataset.adjustmentDisplayMode)) return;
    const summary = button.closest('[data-adjustment-summary]');
    if (summary) {
      chartChoice(summary).display = button.dataset.adjustmentDisplayMode;
      saveChart(summary);render();return;
    }
    mode = button.dataset.adjustmentDisplayMode;
    try { window.sessionStorage.setItem(storageKey, mode); } catch (_) {}
    render();
  });
  // Shared tab navigation replaces this root; preserve the choice on the new content.
  if (window.MutationObserver && root.parentElement) {
    const observer = new window.MutationObserver(changes => {
      if (changes.some(change => Array.from(change.addedNodes).some(node => node.id === 'adjustmentDashboardContent'))) render();
    });
    observer.observe(root.parentElement, { childList: true });
  }
  render();
}());

</script><?php endif; ?>
<script>
(function(){
  const forms=document.querySelectorAll('.auto-filter');forms.forEach(form=>{form.querySelectorAll('select').forEach(el=>el.addEventListener('change',()=>{const p=form.querySelector('[name=page]');if(p)p.value=1;form.submit();}));const input=form.querySelector('input[name=q]');if(input){let t;input.addEventListener('input',()=>{clearTimeout(t);if(form.querySelector('[name=search_mode]')?.value==='text')return;t=setTimeout(()=>form.submit(),850);});}});
  const msFields=[...document.querySelectorAll('.ms-field')];const closeMs=(except)=>msFields.forEach(f=>{if(f!==except)f.classList.remove('open')});const updateMs=(f)=>{const rows=[...f.querySelectorAll('.ms-value')],selectable=rows.filter(r=>!r.querySelector('input').disabled),visible=selectable.filter(r=>!r.classList.contains('search-hidden')&&!r.classList.contains('quarter-hidden')),checked=selectable.filter(r=>r.querySelector('input').checked),all=f.querySelector('[data-select-all]'),sum=f.querySelector('.ms-summary');if(all){all.checked=selectable.length>0&&checked.length===selectable.length;all.indeterminate=checked.length>0&&checked.length<selectable.length;}if(sum){const labels=checked.map(r=>r.querySelector('span').textContent.trim());sum.textContent=!labels.length||labels.length===selectable.length?(f.dataset.allLabel||'All'):(labels.length<=2?labels.join(', '):labels.length+' '+(f.dataset.plural||'Items')+' Selected');}const empty=f.querySelector('.ms-empty');if(empty)empty.hidden=visible.length>0;};msFields.forEach(f=>{const trigger=f.querySelector('.ms-trigger'),all=f.querySelector('[data-select-all]'),search=f.querySelector('.ms-search');trigger&&trigger.addEventListener('click',e=>{e.stopPropagation();const open=!f.classList.contains('open');closeMs(f);f.classList.toggle('open',open);if(open&&search)search.focus();});all&&all.addEventListener('change',()=>{[...f.querySelectorAll('.ms-value input')].filter(cb=>!cb.disabled).forEach(cb=>cb.checked=all.checked);updateMs(f);});[...f.querySelectorAll('.ms-value input')].forEach(cb=>cb.addEventListener('change',()=>updateMs(f)));search&&search.addEventListener('input',()=>{const term=search.value.trim().toLowerCase();[...f.querySelectorAll('.ms-value')].forEach(r=>r.classList.toggle('search-hidden',term!==''&&!(r.dataset.search||'').includes(term)));updateMs(f);});updateMs(f);});document.addEventListener('click',e=>{if(!e.target.closest('.ms-field'))closeMs()});document.addEventListener('keydown',e=>{if(e.key==='Escape')closeMs()});
  const quarterField=document.querySelector('.ms-field[data-filter-name="quarters"]'),monthField=document.querySelector('.ms-field[data-filter-name="months"]');if(quarterField&&monthField){const syncQuarterMonths=()=>{const qs=[...quarterField.querySelectorAll('.ms-value input:checked')].map(cb=>parseInt(cb.value,10));[...monthField.querySelectorAll('.ms-value')].forEach(row=>{const cb=row.querySelector('input'),m=parseInt(cb.value||'0',10),allowed=!qs.length||(m>0&&qs.includes(Math.ceil(m/3)));row.classList.toggle('quarter-hidden',!allowed);cb.disabled=!allowed;if(!allowed)cb.checked=false;});updateMs(monthField);};quarterField.addEventListener('change',syncQuarterMonths);syncQuarterMonths();}
  const s=document.getElementById('smartSearch'),box=document.getElementById('suggestions');
  if(s&&box){let timer,controller,sequence=0;
    s.addEventListener('input',()=>{clearTimeout(timer);sequence++;if(controller)controller.abort();
      const q=s.value.trim(),requestSequence=sequence;box.classList.remove('open');box.innerHTML='';
      if(q.length<3||s.form.querySelector('[name=search_mode]')?.value==='text')return;
      timer=setTimeout(async()=>{controller=new AbortController();
        try{const params=new URLSearchParams(new FormData(s.form));params.set('ajax','suggest');params.set('q',q);
          params.delete('cursor');params.delete('nav');params.delete('page');
          const response=await fetch('adjustment_report.php?'+params.toString(),{signal:controller.signal,headers:{'X-Requested-With':'fetch'}});
          if(!response.ok)return;const result=await response.json();if(requestSequence!==sequence)return;
          box.innerHTML=(result.results||[]).map(x=>'<a class="suggestion" href="adjustment_report.php?view=detail&id='+x.id+'"><b>'+esc(x.title)+'</b><span>'+esc(x.subtitle)+' • '+esc(x.status)+'</span></a>').join('');
          box.classList.toggle('open',(result.results||[]).length>0);
        }catch(error){if(error.name!=='AbortError'&&requestSequence===sequence)box.classList.remove('open');}
      },400);
    });document.addEventListener('click',event=>{if(!event.target.closest('.smart-search'))box.classList.remove('open');});
  }
  function esc(v){return String(v??'').replace(/[&<>'"]/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[m]));}

  // PATCH V2 437: Process 1M+ row Inventory workbooks through short, resumable
  // requests so the browser never waits on one long PHP/Nginx request.
  const inventoryProgress = document.getElementById('inventoryAsyncProgress');

  if (inventoryProgress) {
    const batchId = inventoryProgress.dataset.batchId || '';
    const csrfToken = inventoryProgress.dataset.csrf || '';
    const title = document.getElementById('inventoryProgressTitle');
    const message = document.getElementById('inventoryProgressMessage');
    const percentLabel = document.getElementById('inventoryProgressPercent');
    const bar = document.getElementById('inventoryProgressBar');
    const detail = document.getElementById('inventoryProgressDetail');
    const retryButton = document.getElementById('inventoryProgressRetry');
    let stopped = false;
    let consecutiveFailures = 0;
    let inFlight = false;
    let lastFailure = '';

    function setInventoryProgress(result) {
      const percent = Math.max(0, Math.min(100, Number(result.percent || 0)));
      const processed = Number(result.processed || 0);
      const estimated = Number(result.estimated_total || 0);
      const status = String(result.status || '').toUpperCase();
      const sheet = String(result.sheet || '');

      if (bar) {
        bar.style.width = percent.toFixed(2) + '%';
      }

      if (percentLabel) {
        percentLabel.textContent = percent.toFixed(1) + '%';
      }

      if (title) {
        title.textContent = status === 'COMMITTING'
          ? 'Saving Inventory Records'
          : 'Reading Inventory Workbook';
      }

      if (message && result.message) {
        message.textContent = result.message;
      }

      if (detail) {
        let text = processed.toLocaleString() + ' rows processed';

        if (estimated > 0) {
          text += ' of approximately ' + estimated.toLocaleString();
        }

        if (sheet) {
          text += ' • ' + sheet;
        }

        detail.textContent = text;
      }
    }

    async function runInventoryStep() {
      if (stopped || inFlight) {
        return;
      }

      inFlight = true;
      if (retryButton) {
        retryButton.disabled = true;
        retryButton.style.display = 'none';
      }

      const controller = new AbortController();
      const timeoutId = window.setTimeout(() => controller.abort(), 70000);
      const body = new URLSearchParams();

      body.set('action', 'inventory_async_step');
      body.set('batch_id', batchId);
      body.set('csrf_token', csrfToken);

      try {
        const response = await fetch('adjustment_report.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            'X-Requested-With': 'fetch'
          },
          body: body.toString(),
          signal: controller.signal,
          credentials: 'same-origin'
        });

        const result = await response.json();

        if (!response.ok || !result.ok) {
          throw new Error(result.message || 'Inventory processing request failed.');
        }

        consecutiveFailures = 0;
        lastFailure = '';
        if (String(result.phase || '').toUpperCase() === 'BUSY') {
          if (message) message.textContent = result.message || 'Another request is finishing. Retrying safely.';
          window.setTimeout(runInventoryStep, 1500);
          return;
        }
        setInventoryProgress(result);

        if (result.done) {
          window.setTimeout(() => window.location.reload(), 700);
          return;
        }

        window.setTimeout(runInventoryStep, 180);
      } catch (error) {
        consecutiveFailures++;
        lastFailure = error && error.name === 'AbortError'
          ? 'The request timed out.'
          : String(error && error.message || 'Connection interrupted.');

        if (message) {
          message.textContent = consecutiveFailures < 4
            ? lastFailure + ' Retrying from the last saved position…'
            : lastFailure + ' Processing paused. Click Retry Processing to read the last saved position.';
        }

        if (consecutiveFailures < 4) {
          window.setTimeout(runInventoryStep, Math.min(7200, 1800 * Math.pow(2, consecutiveFailures - 1)));
          return;
        }

        stopped = true;
        if (retryButton) {
          retryButton.style.display = 'inline-flex';
        }
      } finally {
        window.clearTimeout(timeoutId);
        inFlight = false;
        if (retryButton) retryButton.disabled = false;
      }
    }

    if (retryButton) {
      retryButton.addEventListener('click', () => {
        stopped = false;
        consecutiveFailures = 0;
        runInventoryStep();
      });
    }

    runInventoryStep();
  }

  // PATCH V2 434: Preserve the approved one-line KPI design while keeping
  // long counts/amounts fully visible inside the card at every responsive width.
  let adjustmentKpiFitFrame=0;
  function fitAdjustmentKpiValues(){
    document.querySelectorAll('.adjustment-kpi-grid .adjustment-kpi strong').forEach(value=>{
      value.style.removeProperty('font-size');
      value.style.removeProperty('letter-spacing');
      const available=value.clientWidth;if(!available)return;
      let size=parseFloat(getComputedStyle(value).fontSize)||18,guard=0;
      while(value.scrollWidth>available&&size>9.5&&guard<40){size=Math.max(9.5,size-.5);value.style.fontSize=size.toFixed(1)+'px';guard++;}
      if(value.scrollWidth>available){value.style.letterSpacing='-.65px';while(value.scrollWidth>available&&size>8.5&&guard<60){size=Math.max(8.5,size-.5);value.style.fontSize=size.toFixed(1)+'px';guard++;}}
    });
  }
  function scheduleAdjustmentKpiFit(){if(adjustmentKpiFitFrame)cancelAnimationFrame(adjustmentKpiFitFrame);adjustmentKpiFitFrame=requestAnimationFrame(fitAdjustmentKpiValues);}
  scheduleAdjustmentKpiFit();window.addEventListener('resize',scheduleAdjustmentKpiFit,{passive:true});if(document.fonts&&document.fonts.ready)document.fonts.ready.then(scheduleAdjustmentKpiFit);
  const body=document.querySelector('#bulkTable tbody');if(body){const findings=<?php echo json_encode($fixed['FINDINGS_OF']);?>,areas=<?php echo json_encode($fixed['AREA_SECTION']);?>,reasons=<?php echo json_encode($fixed['REASON']);?>,types=<?php echo json_encode($fixed['ADJUSTMENT_TYPE']);?>;let n=0;const opts=a=>'<option value=""></option>'+a.map(v=>'<option>'+esc(v)+'</option>').join('');function addRow(values=[]){n++;const tr=document.createElement('tr');tr.innerHTML='<td class="rowno">'+n+'</td><td><input type="date" data-k="adjustment_posted_date" required></td><td><select data-k="company"><option></option><option>SW</option><option>OCAMPOS</option></select></td><td><input class="wide-in" data-k="transacting_location"></td><td><input class="wide-in" data-k="warehouse"></td><td><select data-k="findings_of">'+opts(findings)+'</select></td><td><select data-k="area_section">'+opts(areas)+'</select></td><td><select class="wide-in" data-k="adjustment_reason">'+opts(reasons)+'</select></td><td><select class="wide-in" data-k="adjustment_type">'+opts(types)+'</select></td><td><input data-k="ref_code"></td><td><input data-k="ref_no"></td><td><input type="number" step="0.000001" data-k="sku_count"></td><td><input type="number" step="0.000001" data-k="item_qty"></td><td><input type="number" step="0.01" data-k="total_amount"></td><td><button type="button" class="btn btn-light btn-sm rm">×</button></td>';body.appendChild(tr);tr.querySelector('.rm').onclick=()=>{tr.remove();renumber();};if(values.length){const keys=['adjustment_posted_date','company','transacting_location','warehouse','findings_of','area_section','adjustment_reason','adjustment_type','ref_code','ref_no','sku_count','item_qty','total_amount'];keys.forEach((k,i)=>{const el=tr.querySelector('[data-k="'+k+'"]');if(el&&values[i]!==undefined)el.value=values[i];});}}
  function renumber(){[...body.rows].forEach((r,i)=>r.querySelector('.rowno').textContent=i+1);n=body.rows.length;}document.getElementById('addBulkRow').onclick=()=>addRow();document.getElementById('addTenRows').onclick=()=>{for(let i=0;i<10;i++)addRow();};document.getElementById('pasteRows').onclick=async()=>{let text='';try{text=await navigator.clipboard.readText();}catch(e){text=prompt('Paste tab-separated rows from Excel:')||'';}if(!text.trim())return;text.trim().split(/\r?\n/).forEach(line=>{let c=line.split('\t');if(c.length>=16){c=[c[3],c[6],c[7],c[8],c[4],c[5],c[9],c[10],c[11],c[12],c[13],c[14],c[15]];}else if(c.length>=15){c=[c[2],c[5],c[6],c[7],c[3],c[4],c[8],c[9],c[10],c[11],c[12],c[13],c[14]];}addRow(c);});};document.getElementById('bulkForm').addEventListener('submit',e=>{const rows=[...body.rows].map(r=>{const o={};r.querySelectorAll('[data-k]').forEach(el=>o[el.dataset.k]=el.value);return o;}).filter(o=>Object.values(o).some(v=>String(v).trim()!==''));if(!rows.length){e.preventDefault();alert('Add at least one row.');return;}document.getElementById('bulkJson').value=JSON.stringify(rows);});addRow();}
})();
</script></body></html>
<?php
function arm_render_records_table($rows)
{
    ob_start();
    ?>
    <div class="table-wrap">
        <table class="records-table">
            <thead>
                <tr>
                    <th class="c-ref">Ref / Date</th>
                    <th class="c-type">Type / Document</th>
                    <th class="c-location">Company / Location</th>
                    <th class="c-item">Item / Category</th>
                    <th class="c-reason">Reason / Alliance</th>
                    <th class="c-qty">Qty / Amount</th>
                    <th class="c-state">Status / Quality</th>
                    <th class="c-action">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $referenceTitle = $row['source_no']
                        ?: ($row['ref_no'] ?: $row['ref_code']);
                    $referenceDisplay = $row['source_no']
                        ?: ($row['ref_no']
                            ?: ($row['ref_code'] ?: $row['record_no']));
                    $postedDate = $row['adjustment_posted_date']
                        ?: arm_month_name($row['report_month']) . ' ' . $row['report_year'];
                    $statusClass = $row['record_status'] === 'POSTED'
                        ? 'green'
                        : ($row['record_status'] === 'VOIDED' ? 'red' : 'orange');
                    $qualityClass = $row['data_quality_status'] === 'VALID'
                        ? 'green'
                        : 'orange';
                    ?>
                    <tr>
                        <td data-label="Ref / Date">
                            <strong title="<?php echo arm_h($referenceTitle); ?>">
                                <?php echo arm_h($referenceDisplay); ?>
                            </strong>
                            <div class="sub">
                                <?php echo arm_h($postedDate . ' • ' . $row['record_no']); ?>
                            </div>
                        </td>

                        <td data-label="Type / Document">
                            <strong>
                                <?php echo arm_h(ail_display_type($row['source_record_type'] ?? '')); ?>
                            </strong>
                            <div
                                class="sub"
                                title="<?php echo arm_h($row['document_number'] ?? ''); ?>"
                            >
                                <?php echo arm_h(($row['document_number'] ?? '') ?: '-'); ?>
                            </div>
                        </td>

                        <td data-label="Company / Location">
                            <strong><?php echo arm_h($row['company'] ?: '-'); ?></strong>
                            <div class="sub">
                                <?php
                                echo arm_h(
                                    ($row['transacting_location'] ?: '-')
                                    . ' • '
                                    . (($row['company_raw'] ?? '') ?: '-')
                                );
                                ?>
                            </div>
                        </td>

                        <td data-label="Item / Category">
                            <strong title="<?php echo arm_h($row['item_code'] ?? ''); ?>">
                                <?php echo arm_h(($row['item_code'] ?? '') ?: '-'); ?>
                            </strong>
                            <div class="sub">
                                <?php echo arm_h(($row['category_1'] ?? '') ?: '-'); ?>
                            </div>
                        </td>

                        <td data-label="Reason / Alliance">
                            <strong><?php echo arm_h($row['adjustment_reason'] ?: '-'); ?></strong>
                            <div class="sub">
                                <?php echo arm_h($row['ref_code'] ?: '-'); ?>
                            </div>
                        </td>

                        <td data-label="Qty / Amount">
                            <strong>Qty <?php echo arm_num($row['item_qty']); ?></strong>
                            <div class="sub">
                                <?php
                                echo $row['total_amount'] === null
                                    ? 'No amount'
                                    : arm_h(arm_money($row['total_amount']));
                                ?>
                            </div>
                        </td>

                        <td data-label="Status / Quality">
                            <span class="pill <?php echo $statusClass; ?>">
                                <?php echo arm_h($row['record_status']); ?>
                            </span>
                            <span class="pill <?php echo $qualityClass; ?>">
                                <?php echo arm_h($row['data_quality_status']); ?>
                            </span>
                        </td>

                        <td data-label="Action" class="c-action">
                            <a
                                class="btn btn-light btn-sm"
                                href="adjustment_report.php?view=detail&id=<?php echo intval($row['id']); ?>"
                            >
                                View
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$rows): ?>
                    <tr>
                        <td colspan="8" class="empty">No adjustment records found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php

    return ob_get_clean();
}
?>
