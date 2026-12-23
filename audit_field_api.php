<?php
require_once __DIR__ . '/helpers/field_calendar_profile.php';
/* V2.704: authenticated, no-store field activity API. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
try {
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/audit_field_operations.php';
    if (!ordesk_is_logged_in()) af_error('Please sign in again before opening field activity.',401);
    if (!ordesk_can_access_module(fcal_profile()['module']) || !af_allowed()) af_error(''.fcal_profile()['label'].' staff or coordinator access required.',403);
    if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) af_error('Method not allowed.',405);
    foreach ($_SERVER['REQUEST_METHOD']==='POST' ? $_POST : $_GET as $value) {
        if (!is_string($value)) af_error('Invalid request input. Reload the assignment.');
    }
    if ($_SERVER['REQUEST_METHOD']==='GET') {
        foreach (['id','employee_id','before','page','year','month'] as $field) {
            if (isset($_GET[$field]) && filter_var($_GET[$field],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false) af_error('Invalid request number.');
        }
        if (isset($_GET['group']) && !in_array($_GET['group'],['today','upcoming','previous'],true)) af_error('Invalid schedule group.');
    }
    // Release the authenticated session lock before queries.
    if ($_SERVER['REQUEST_METHOD']==='POST' && !verify_csrf_token($_POST['csrf_token'] ?? null)) af_error('Security token expired. Reload this page before saving.',403);
    session_write_close();
    af_require_schema($conn);
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'output_save') $data = fo_save($conn,$_POST,$_FILES);
        elseif ($action === 'output_reopen') $data = fo_reopen($conn,$_POST);
        elseif ($action === 'daily_report') $data = afd_submit($conn,$_POST,$_FILES);
        elseif ($action === 'daily_reopen') $data = afd_reopen($conn,$_POST);
        elseif ($action === 'update') $data = af_update($conn,$_POST,$_FILES);
        elseif ($action === 'submit_report' || $action === 'progress_note') {
            af_reports_ready($conn);
            $data = af_staff_update($conn,$_POST,$_FILES,$action === 'submit_report' ? 'REPORT' : 'NOTE');
        } else af_error('Unknown action.');
    } else {
        $id = max(0,(int)($_GET['id'] ?? 0));
        switch ($_GET['action'] ?? 'list') {
            case 'list': $data=af_list($conn,$_GET); break;
            case 'month': $data=af_month($conn,(int)($_GET['year'] ?? 0),(int)($_GET['month'] ?? 0)); break;
            case 'event_picture': af_event_picture($conn,$id); exit;
            case 'daily_reports': $data=afd_list($conn,(string)($_GET['activity'] ?? ''),(string)($_GET['date'] ?? '')); break;
            case 'daily_status': $data=afd_status($conn,(string)($_GET['date'] ?? '')); break;
            case 'daily_picture': afd_picture($conn,$id); exit;
            case 'output': $data=fo_view($conn,(string)($_GET['key'] ?? ''),(string)($_GET['date'] ?? '')); break;
            case 'output_photo': fo_photo($conn,$id); exit;
            case 'attachment': af_reports_ready($conn); af_report_attachment($conn,$id); exit;
            case 'detail': $data=af_detail($conn,$id); break;
            case 'history': $data=af_history($conn,$id,max(0,(int)($_GET['employee_id'] ?? 0)),max(0,(int)($_GET['before'] ?? 0))); break;
            case 'diagnostics': $data=af_diagnostics($conn); break;
            case 'schedule_history': // V2.856
                if (!af_coordinator()) af_error('Only '.fcal_profile()['label'].' coordinators can view schedule history.',403);
                $data=ash_view($conn,(string)($_GET['kind'] ?? ''),$id); break;
            default: af_error('Unknown action.');
        }
    }
    echo json_encode(['ok'=>true,'data'=>$data],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    $code=in_array($e->getCode(),[401,403,404,405,409,422,503],true)?$e->getCode():500;
    http_response_code($code);
    if ($code===500) error_log('ORDESK field activity: '.$e->getMessage());
    echo json_encode(['ok'=>false,'message'=>$code===500?'Activity could not be loaded or saved. Reload and try again.':$e->getMessage()],JSON_INVALID_UTF8_SUBSTITUTE);
}
