<?php
/** No summary queries, writes or export jobs. Existing module permissions + CSRF. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok'=>false,'message'=>'Use the dashboard report action.']); exit; }
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/dashboard_report_export.php';
try {
    if (empty($_SESSION['user_id']) || !is_string($_POST['csrf_token']??null) || !verify_csrf_token($_POST['csrf_token'])) throw new RuntimeException('Your session changed. Reload the dashboard.');
    $context=odr_validate_request($_POST,$_SESSION);
    $role=strtoupper(trim((string)($_SESSION['role']??'')));
    $department=strtoupper(trim((string)($_SESSION['department']??'')));
    if ($context['module']==='adjustment' && !($role==='ADMIN' || (in_array(ordesk_effective_role($role),['STAFF','MANAGER'],true) && ($department==='AUDIT' || ordesk_parent_manager_covers(['AUDIT']))))) throw new RuntimeException('Your account does not have Adjustment report access.');
    $module=$context['module']==='audit_directory'?'AUDIT_DIRECTORY':($context['module']==='admin_office_directory'?'ADMIN_OFFICE_DIRECTORY':($context['module']==='mis_directory'?'MIS_DIRECTORY':($context['module']==='charges'?'CHARGES_DASHBOARD':($context['module']==='dorm'?'DORM':($context['module']==='audit_calendar'?'AUDIT_CALENDAR':($context['module']==='mis_calendar'?'MIS_CALENDAR':($context['module']==='admin_calendar'?'ADMIN_CALENDAR':'ADJUSTMENT_REPORT')))))));
    if (!ordesk_can_access_module($module) || ($module==='CHARGES_DASHBOARD' && !ordesk_can_manage_module($module))) throw new RuntimeException('Your account does not have report export access.');
    echo json_encode(['ok'=>true]);
} catch (RuntimeException $e) {
    http_response_code(403); echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);
}
