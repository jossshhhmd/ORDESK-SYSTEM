<?php
/* V2.594: Automatic preparation worker. One bounded step per call; safe to call from the dashboard or cron.
 * Browser: POST with CSRF token (Adjustment Report access). CLI: php adjustment_prepare_worker.php
 * Never edits Adjustment records; it only saves verified summaries through arm_dims_prepare. */
$cli = PHP_SAPI === 'cli';
$requestedYears = null;
try {
    require_once __DIR__ . '/helpers/bootstrap.php';
    if (!$cli) ordesk_start_session();
    require_once __DIR__ . '/config/database.php';
    if (!$cli) {
        require_once __DIR__ . '/helpers/access.php';
        require_once __DIR__ . '/helpers/security.php';
        require_once __DIR__ . '/helpers/admin_user_control.php';
        ordesk_require_module_access('ADJUSTMENT_REPORT', 'Only Audit and System Admin accounts can open Adjustment Report.');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            exit('Use POST.');
        }
        require_csrf_for_post();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        // Release the session lock so other pages stay responsive while preparation runs.
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $rawYears = $_POST['years'] ?? '';
        if ($rawYears !== '') {
            $requestedYears = [];
            foreach (explode(',', (string) $rawYears) as $value) {
                if (!preg_match('/^[0-9]{4}$/D', trim($value)) || intval($value) < 2000 || intval($value) > 2100) {
                    http_response_code(400);
                    exit('{"status":"error","message":"Invalid year."}');
                }
                $requestedYears[] = intval($value);
            }
            if (count($requestedYears) > 10) {
                http_response_code(400);
                exit('{"status":"error","message":"Too many years."}');
            }
        }
    }
    foreach (['adjustment_report', 'adjustment_dashboard_summaries', 'adjustment_dimensions', 'adjustment_auto_prepare'] as $helper) {
        require_once __DIR__ . '/helpers/' . $helper . '.php';
    }
    if (!function_exists('arm_perf_ready')) require_once __DIR__ . '/helpers/adjustment_performance.php';
    // Finish the preparation even if the browser tab is closed; the single-flight lock still applies.
    ignore_user_abort(true);
    mysqli_report(MYSQLI_REPORT_OFF);
    $catalog = arm_dims_catalog($conn);
    if ($cli) {
        // Cron: keep stepping until everything is ready or a step cannot continue.
        for ($i = 0; $i < 12; $i++) {
            $step = arm_auto_prepare_step($conn, $catalog, null);
            echo json_encode($step) . PHP_EOL;
            if (!in_array($step['status'], ['prepared'], true)) break;
        }
        exit(0);
    }
    $admin = strtoupper((string) ($_SESSION['role'] ?? '')) === 'ADMIN'
        || (function_exists('ordesk_admin_mode_active') && ordesk_admin_mode_active()
            && function_exists('ordesk_workspace_actor_is_system_admin') && ordesk_workspace_actor_is_system_admin());
    $step = arm_auto_prepare_step($conn, $catalog, $requestedYears, $admin && ($_POST['force'] ?? '') === '1');
    $step['can_force'] = (bool) $admin;
    echo json_encode($step);
} catch (Throwable $e) {
    error_log('[ORDESK V2.594] Worker failed: ' . $e->getMessage());
    if (!$cli) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo '{"status":"unavailable","message":"Preparation is temporarily unavailable."}';
    } else {
        fwrite(STDERR, 'Worker failed.' . PHP_EOL);
        exit(1);
    }
}
