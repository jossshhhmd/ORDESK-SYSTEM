<?php
/* V2.467: Explicit Monitoring index/preparation; retains earlier maintenance actions. */
$cli = PHP_SAPI === 'cli';
if ($cli && in_array('--help', $argv, true)) {
    echo "Usage: php adjustment_performance_setup.php [--apply] [--warm] [--clear]\n";
    echo "No options: read-only index status. --apply: support tables and missing indexes.\n";
    echo "--warm: prepare monthly/type summaries for available years. --clear: invalidate summaries.\n";
    echo "Detailed tab: php adjustment_performance_setup.php --warm-dashboard --year=2026 --workspace=analysis\n";
    echo "Workspaces: location_company, analysis, management. Prepare one tab per command.\n";
    echo "Monitoring: --warm-monitoring verifies saved current-month stats and recent 15 entries.\n";
    exit(0);
}
require_once __DIR__ . '/helpers/bootstrap.php';
if (!$cli) ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/adjustment_report.php';
require_once __DIR__ . '/helpers/adjustment_dashboard_summaries.php';
require_once __DIR__ . '/helpers/adjustment_monitoring.php';
require_once __DIR__ . '/helpers/adjustment_inventory_ledger.php';
if (!$cli) {
    require_once __DIR__ . '/helpers/access.php';
    require_once __DIR__ . '/helpers/security.php';
    require_once __DIR__ . '/helpers/admin_user_control.php';
    ordesk_require_module_access('ADJUSTMENT_REPORT', 'Only System Admin can prepare Adjustment performance.');
    $admin = strtoupper((string) ($_SESSION['role'] ?? '')) === 'ADMIN'
        || (function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active()
            && function_exists('ordesk_workspace_actor_is_system_admin')
            && ordesk_workspace_actor_is_system_admin());
    if (!$admin) ordesk_forbidden('Only System Admin can prepare Adjustment performance.');
    ordesk_require_module_manage_on_post('ADJUSTMENT_REPORT');
    require_csrf_for_post();
}

function arm_setup_add_index($conn, $name, $columns)
{
    $existing = arm_perf_existing_indexes($conn);
    if (arm_perf_has_index($existing, $columns)) return $name . ': equivalent full-column index already present.';
    if (isset($existing[$name])) throw new RuntimeException($name . ' exists with a different definition. Review it manually; nothing was dropped.');
    $quoted = array_map(function ($column) { return '`' . $column . '`'; }, $columns);
    if (!mysqli_query($conn, 'ALTER TABLE audit_adjustment_records ADD INDEX `' . $name . '` (' . implode(',', $quoted) . ')')) {
        throw new RuntimeException('Unable to create ' . $name . ': ' . mysqli_error($conn));
    }
    if (!arm_perf_has_index(arm_perf_existing_indexes($conn), $columns)) {
        throw new RuntimeException('Index verification failed for ' . $name . '.');
    }
    return $name . ': created and verified.';
}

function arm_setup_warm_year($conn, $year)
{
    $year = intval($year);
    if ($year < 2000 || $year > 2100) throw new RuntimeException('Choose a valid reporting year.');
    if (!arm_perf_ready($conn)) throw new RuntimeException('Summary storage is unavailable. Check database permissions.');
    $where = "1=1 AND r.report_year={$year} AND r.record_status='POSTED' AND " . arm_perf_visibility_sql();
    // Failed queries must stop maintenance, rather than reporting a healthy zero result.
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $monthly = arm_perf_rows($conn, arm_perf_monthly_sql($where));
        $types = arm_perf_rows($conn, arm_perf_type_sql($where));
    } finally {
        mysqli_report(MYSQLI_REPORT_OFF);
    }
    $records = 0;
    foreach ($monthly as $month) $records += intval($month['records']);
    $typeRecords = 0;
    foreach ($types as $type) $typeRecords += intval($type['records']);
    if ($records !== $typeRecords) throw new RuntimeException('Year/type counts differ. Data may have changed during preparation; retry after writes finish.');
    return $year . ': prepared monthly/type summaries for ' . number_format($records) . ' posted rows.';
}

$messages = [];
$error = '';
$specs = arm_perf_index_specs();
$monitoringIndex='idx_arm_perf_updated';
$specs[$monitoringIndex]=['updated_at','id'];
try {
    if ($cli) {
        if (in_array('--apply', $argv, true)) {
            set_time_limit(0);
            if (!arm_perf_ready($conn)) throw new RuntimeException('Unable to initialize summary storage.');
            $messages[] = 'Summary storage ready.';
            foreach ($specs as $name => $columns) $messages[] = arm_setup_add_index($conn, $name, $columns);
        }
        if (in_array('--clear', $argv, true)) {
            arm_perf_invalidate($conn);
            $messages[] = 'Summary revision invalidated. Adjustment records were preserved.';
        }
        if (in_array('--warm-dashboard', $argv, true)) {
            $year = 0;
            $workspace = '';
            foreach ($argv as $argument) {
                if (preg_match('/^--year=([0-9]{4})$/D', $argument, $match)) $year = intval($match[1]);
                if (preg_match('/^--workspace=(location_company|analysis|management)$/D', $argument, $match)) $workspace = $match[1];
            }
            set_time_limit(0);
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            try {
                $prepared = arm_dashboard_prepare_workspace($conn, $year, $workspace);
                $messages[] = $year . ' / ' . $workspace . ': saved detailed summaries for '
                    . number_format($prepared['records']) . ' posted rows. Groups: '
                    . implode(', ', $prepared['groups']) . '.';
            } finally {
                mysqli_report(MYSQLI_REPORT_OFF);
            }
        }
        if (in_array('--warm-monitoring', $argv, true)) {
            set_time_limit(0);
            $prepared=arm_monitoring_prepare($conn);
            $messages[]='Monitoring: saved and verified current month '.$prepared['year'].'-'.sprintf('%02d',$prepared['month']).' and '.$prepared['recent'].' recent entries.';
        }
        if (in_array('--warm', $argv, true)) {
            set_time_limit(0);
            foreach (arm_available_years($conn) as $row) $messages[] = arm_setup_warm_year($conn, $row['report_year']);
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        set_time_limit(300);
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'initialize') {
            if (!arm_perf_ready($conn)) throw new RuntimeException('Unable to initialize summary storage. Check database permissions.');
            $messages[] = 'Summary storage ready. No Adjustment records were changed.';
        } elseif ($action === 'index') {
            $name = (string) ($_POST['index'] ?? '');
            if (!isset($specs[$name])) throw new RuntimeException('Invalid index selection.');
            $messages[] = arm_setup_add_index($conn, $name, $specs[$name]);
        } elseif ($action === 'warm') {
            $messages[] = arm_setup_warm_year($conn, $_POST['year'] ?? 0);
        } elseif ($action === 'warm_dashboard') {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            try {
                $year = intval($_POST['year'] ?? 0);
                $workspace = (string) ($_POST['workspace'] ?? '');
                $prepared = arm_dashboard_prepare_workspace($conn, $year, $workspace);
                $messages[] = $year . ' / ' . $workspace . ': saved detailed summaries for '
                    . number_format($prepared['records']) . ' posted rows. Groups: '
                    . implode(', ', $prepared['groups']) . '.';
            } finally {
                mysqli_report(MYSQLI_REPORT_OFF);
            }
        } elseif ($action === 'warm_monitoring') {
            $prepared=arm_monitoring_prepare($conn);
            $messages[]='Monitoring: saved and verified current month '.$prepared['year'].'-'.sprintf('%02d',$prepared['month']).' and '.$prepared['recent'].' recent entries.';
        } elseif ($action === 'clear') {
            arm_perf_invalidate($conn);
            $messages[] = 'Summary revision invalidated. Adjustment records were preserved.';
        } else {
            throw new RuntimeException('Unknown maintenance action.');
        }
    }
    $existing = arm_perf_existing_indexes($conn);
} catch (Throwable $e) {
    $error = $e->getMessage();
    $existing = [];
}
if ($cli) {
    foreach ($messages as $message) echo $message . PHP_EOL;
    if ($error !== '') { fwrite(STDERR, $error . PHP_EOL); exit(1); }
    foreach ($specs as $name => $columns) {
        echo $name . ': ' . (arm_perf_has_index($existing, $columns) ? 'ready' : 'missing') . PHP_EOL;
    }
    exit(0);
}
$years = arm_available_years($conn);
$monitoringPackStatus=arm_monitoring_pack_status($conn);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Adjustment Performance Setup</title><style>
body{font:15px Arial,sans-serif;background:#f3f6fa;color:#183044;margin:0;padding:24px}main{max-width:880px;margin:auto;background:white;padding:24px;border-radius:12px}h1{font-size:24px}table{border-collapse:collapse;width:100%;margin:16px 0}th,td{text-align:left;padding:10px;border-bottom:1px solid #ddd}button,select{padding:9px;margin:4px;border:1px solid #b8c8d8;border-radius:6px}button{cursor:pointer;background:#175da8;color:white}form{display:inline-block}.ok{padding:10px;background:#ecf8ee}.error{padding:10px;background:#fdecec;color:#8a2020}small{color:#526775}
</style></head><body><main><h1>Adjustment Performance Setup — V2.467</h1>
<p><a href="adjustment_report.php">Back to Adjustment Report</a></p>
<p>Initialize summaries, add missing indexes one at a time, then prepare each reporting year. These actions preserve Adjustment records and import history.</p>
<?php foreach ($messages as $message): ?><p class="ok"><?php echo arm_h($message); ?></p><?php endforeach; ?>
<?php if ($error !== ''): ?><p class="error"><?php echo arm_h($error); ?></p><?php endif; ?>
<form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="initialize"><button>1. Initialize summary storage</button></form>
<h2>2. Verify record indexes</h2><p>Run setup when no import is active. Large index builds can take time. CLI is preferable if the browser/proxy times out; reload here to check whether an index finished before retrying.</p>
<table><thead><tr><th>Index fields</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach ($specs as $name => $columns): $present=arm_perf_has_index($existing,$columns); ?><tr>
<td><?php echo arm_h(implode(', ',$columns)); ?></td><td><?php echo $present?'Ready':'Missing'; ?></td><td>
<?php if (!$present): ?><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="index"><input type="hidden" name="index" value="<?php echo arm_h($name); ?>"><button>Create index</button></form><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table>
<h2>3. Prepare monthly and Type summaries</h2>
<form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="warm"><select name="year" required>
<?php foreach ($years as $row): ?><option value="<?php echo intval($row['report_year']); ?>"><?php echo intval($row['report_year']); ?></option><?php endforeach; ?></select><button>Prepare selected year</button></form>
<p><small>New filter combinations prepare their own exact summaries on first access. Posting, edits, voids, resets, and import commit steps invalidate older summaries automatically.</small></p>
<h2>4. Prepare detailed dashboard tabs</h2>
<p>Choose a year and one tab. Run when imports and edits have finished. This prepares the default Posted view for that tab without changing Adjustment records. Other filters prepare their own results on first access.</p>
<form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="warm_dashboard"><select name="year" required>
<?php foreach ($years as $row): ?><option value="<?php echo intval($row['report_year']); ?>"><?php echo intval($row['report_year']); ?></option><?php endforeach; ?></select>
<select name="workspace"><option value="location_company">Location &amp; Company</option><option value="analysis">Analysis</option><option value="management">Management</option></select><button>Prepare selected tab</button></form>
<p><small>Preparation can take time on a large dataset. Saved results use the existing one-hour lifetime and write invalidation. Repeat preparation after they expire or data changes. If the request times out, revisit the tab to check before retrying.</small></p>
<h2 id="monitoring-setup">5. Adjustment Monitoring</h2>
<p>Prepared Monitoring: <b><?php echo !$monitoringPackStatus['available']?'Unavailable':(!$monitoringPackStatus['row']?'Not prepared':(intval($monitoringPackStatus['row']['current_pack'])===1?'Current':'Stale — prepare again')); ?></b></p>
<p>In section 2, create the missing <b>updated_at, id</b> index once. Then prepare Monitoring below. Existing equivalent indexes are retained. Index creation can take time; reload status before retrying after a timeout.</p>
<form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="warm_monitoring"><button>Prepare Monitoring</button></form>
<p><small>This prepares only the current database month and latest 15 visible entries. It does not change records or invalidate the prepared Dashboard packs. Prepared Monitoring has no hourly expiry. Prepare again after record/import changes or at a new database month. Missing/stale packs use the existing live cache path. Current status is metadata; normal reads also validate the stored result.</small></p>
<p><small>For V2.464 durable detailed Dashboard packs, use <a href="adjustment_performance_check.php">Performance Check</a>. Section 4 above prepares the older one-hour cache.</small></p>
<h2>Refresh after direct database changes</h2>
<form method="post"><?php echo csrf_field(); ?><input type="hidden" name="action" value="clear"><button>Invalidate saved summaries</button></form>
<p><small>Use this after external SQL changes. Then prepare the affected year above.</small></p>
<p>CLI alternative from the ORDESK directory: <code>php adjustment_performance_setup.php --apply --warm</code></p>
</main></body></html>
