<?php
/* PATCH V2 361: Shared System Support workspace for System Admin + MIS Support Team, with ticket assignment. */
/* PATCH V2 341: ORDESK System Support — simple support requests, feedback, conversation, ratings, and admin queue. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/system_support.php';
require_once __DIR__ . '/helpers/support_calendar.php';

ordesk_require_login();
require_csrf_for_post();
if (!ss_ensure_schema($conn)) {
    http_response_code(503);
    die('System Support is temporarily unavailable.');
}

$userId = intval($_SESSION['user_id'] ?? 0);
$isAdmin = ss_is_admin();
$isSupportOperator = ss_is_support_operator();

function ss_redirect($url) {
    header('Location: ' . $url);
    exit;
}

function ss_request_list($conn, $isAdmin, $userId, $filters = [], $limit = 100) {
    $sql = "SELECT r.*,u.full_name requester_name,u.email requester_email,u.department requester_department,u.branch requester_branch,u.role requester_role,
                   au.full_name assigned_name,au.email assigned_email
            FROM system_support_requests r
            LEFT JOIN users u ON u.id=r.requester_user_id
            LEFT JOIN users au ON au.id=r.assigned_to_user_id
            WHERE 1=1";
    $types = '';
    $params = [];
    if (!$isAdmin) {
        $sql .= ' AND r.requester_user_id=?';
        $types .= 'i'; $params[] = $userId;
    }
    if (!empty($filters['pending_only'])) $sql .= " AND r.status IN ('NEEDS_REVIEW','PLANNED','IN_PROGRESS','DEFERRED')";
    $search = trim((string)($filters['search'] ?? ''));
    if ($search !== '') {
        $like = '%' . $search . '%';
        $sql .= ' AND (r.ticket_no LIKE ? OR r.subject LIKE ? OR u.full_name LIKE ?)';
        $types .= 'sss'; array_push($params, $like, $like, $like);
    }
    foreach ([
        'request_type' => 'r.request_type', 'status' => 'r.status', 'impact' => 'r.impact',
        'module_area' => 'r.module_area', 'department' => 'u.department', 'branch' => 'u.branch'
    ] as $key => $column) {
        $value = trim((string)($filters[$key] ?? ''));
        if ($value !== '') { $sql .= " AND $column=?"; $types .= 's'; $params[] = $value; }
    }
    $filterUser = intval($filters['user_id'] ?? 0);
    if ($isAdmin && $filterUser > 0) { $sql .= ' AND r.requester_user_id=?'; $types .= 'i'; $params[] = $filterUser; }
    $dateFrom = trim((string)($filters['date_from'] ?? ''));
    $dateTo = trim((string)($filters['date_to'] ?? ''));
    if ($dateFrom !== '') { $sql .= ' AND DATE(r.created_at)>=?'; $types .= 's'; $params[] = $dateFrom; }
    if ($dateTo !== '') { $sql .= ' AND DATE(r.created_at)<=?'; $types .= 's'; $params[] = $dateTo; }
    $page=max(1,(int)($_GET['list_page']??1));
    $countSql=preg_replace('/^SELECT .*?FROM system_support_requests/s','SELECT COUNT(*) n FROM system_support_requests',$sql);
    $GLOBALS['ss_list_total']=(int)ss_rows($conn,$countSql,$params)[0]['n'];
    $page=min($page,max(1,(int)ceil($GLOBALS['ss_list_total']/25)));
    $GLOBALS['ss_list_page']=$page;
    $sql .= ' ORDER BY r.updated_at DESC,r.id DESC LIMIT 25 OFFSET '.(($page-1)*25);
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return [];
    if ($types !== '') mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $rows = [];
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    mysqli_stmt_close($stmt);
    return $rows;
}

function ss_select_options($conn, $column) {
    $allowed = ['department','branch'];
    if (!in_array($column, $allowed, true)) return [];
    $rows = [];
    $res = mysqli_query($conn, "SELECT DISTINCT `$column` value FROM users WHERE `$column` IS NOT NULL AND TRIM(`$column`)<>'' ORDER BY `$column`");
    while ($res && ($row = mysqli_fetch_assoc($res))) {
        $v = trim((string)($row['value'] ?? ''));
        if ($v !== '') $rows[] = $v;
    }
    return array_values(array_unique($rows));
}

function ss_all_users($conn) {
    $rows = [];
    $res = mysqli_query($conn, "SELECT id,full_name,email,department,branch FROM users WHERE status='ACTIVE' ORDER BY full_name,email");
    while ($res && ($row = mysqli_fetch_assoc($res))) $rows[] = $row;
    return $rows;
}

function ss_form_identity($request=null) {
    static $token=null; if($token===null)$token=ss_new_form_token('command');
    return '<input type="hidden" name="submission_token" value="'.ss_h($token).'"><input type="hidden" name="expected_version" value="'.intval($request['workflow_version']??0).'">';
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action=ss_text($_POST['action']??'',40);
    $returnContext=$action==='create_request'?ss_calendar_context($_POST['calendar']??[]):[];
    $contextQuery=$returnContext?'&'.http_build_query(['calendar'=>$returnContext]):'';
    try {
        $out=ss_command($conn,$action,$_POST);
        unset($_SESSION['ss_draft']);
        ss_flash('success','Saved successfully.');
        $id=$action==='create_request'?(int)$out[0]:($action==='convert_feedback'?(int)$out:(int)($_POST['request_id']??0));
        ss_redirect($id?'system_support.php?mode=detail&request_id='.$id.$contextQuery:'system_support.php?mode=feedback');
    } catch (Throwable $e) {
        error_log('Support save: '.$e->getMessage());
        ss_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():($e instanceof RuntimeException&&str_contains($e->getMessage(),'outcome uncertain')?$e->getMessage():'Unable to complete the save. Your input is retained; retry this form.'));
        try { $draft=ss_command_fields($action,$_POST);$draft['submission_token']=ss_text($_POST['submission_token']??'',64);$_SESSION['ss_draft']=['time'=>time(),'action'=>$action,'fields'=>$draft,'calendar'=>$returnContext]; } catch(Throwable $ignored) {}
        $id=(int)($_POST['request_id']??0);
        ss_redirect($id?'system_support.php?mode=detail&request_id='.$id:($action==='create_request'?'system_support.php?mode=new'.$contextQuery:'system_support.php?mode=feedback'));
    }
}

$mode = strtolower(trim((string)($_GET['mode'] ?? '')));
$requestId = intval($_GET['request_id'] ?? 0);
if ($requestId > 0) $mode = 'detail';
if ($mode === '') $mode = $isSupportOperator ? 'dashboard' : 'my';

$allowedSupportModes = ['dashboard','all','new','my','feedback','detail'];
$allowedUserModes = ['new','my','feedback','detail'];
if ($isSupportOperator && !in_array($mode, $allowedSupportModes, true)) $mode = 'dashboard';
if (!$isSupportOperator && !in_array($mode, $allowedUserModes, true)) $mode = 'my';

$success = ss_get_flash('success');
$error = ss_get_flash('error');
$currentModule = ss_detect_current_module($_GET['module'] ?? '');
$currentPagePath = ss_detect_page_path($_GET['page'] ?? '');
$request = null;
$messages = [];
$history = [];
$requestAttachments = [];
$messageAttachments = [];
$ratingRow = null;
if ($mode === 'detail') {
    $request = ss_get_request($conn, $requestId);
    if (!$request) { http_response_code(404); include __DIR__ . '/404.php'; exit; }
    ss_require_request_access($request);
    if ($isSupportOperator) { ss_mark_admin_viewed($conn, $request); $request = ss_get_request($conn, $requestId); }
    $messages = ss_get_messages($conn, $requestId, $isSupportOperator);
    $history = ss_get_history($conn, $requestId, $isSupportOperator);
    $allAttachments = ss_get_attachments($conn, $requestId, 0, 0);
    foreach ($allAttachments as $a) {
        $mid = intval($a['message_id'] ?? 0);
        if ($mid > 0) $messageAttachments[$mid][] = $a; else $requestAttachments[] = $a;
    }
    $rs = mysqli_prepare($conn, "SELECT * FROM support_ratings WHERE request_id=? LIMIT 1");
    mysqli_stmt_bind_param($rs, 'i', $requestId); mysqli_stmt_execute($rs);
    $rr = mysqli_stmt_get_result($rs); $ratingRow = $rr ? mysqli_fetch_assoc($rr) : null; mysqli_stmt_close($rs);
}

$requestRows = [];
$filters = [];
if ($mode === 'all' && $isSupportOperator) {
    foreach (['search','request_type','module_area','department','branch','status','impact','user_id','date_from','date_to'] as $key) $filters[$key] = $_GET[$key] ?? '';
    $requestRows = ss_request_list($conn, true, $userId, $filters, 300);
} elseif ($mode === 'dashboard' && $isSupportOperator) {
    $requestRows = ss_request_list($conn, true, $userId, ['pending_only'=>true], 20);
} elseif ($mode === 'my') {
    $requestRows = ss_request_list($conn, false, $userId, [], 200);
}

$feedbackRows=[];
if ($mode==='feedback') {
    $where=$isSupportOperator?'1=1':'f.user_id=?';$params=$isSupportOperator?[]:[$userId];
    $feedbackTotal=(int)ss_rows($conn,"SELECT COUNT(*) n FROM system_feedback f WHERE $where",$params)[0]['n'];
    $feedbackPage=max(1,min((int)($_GET['list_page']??1),max(1,(int)ceil($feedbackTotal/25))));
    $offset=($feedbackPage-1)*25;
    $feedbackRows=ss_rows($conn,"SELECT f.*,u.full_name,u.email,u.department,u.branch,r.ticket_no converted_ticket_no FROM system_feedback f LEFT JOIN users u ON u.id=f.user_id LEFT JOIN system_support_requests r ON r.id=f.converted_request_id WHERE $where ORDER BY f.created_at DESC,f.id DESC LIMIT 25 OFFSET $offset",$params);
}

$feedbackAttachments=[];
if($feedbackRows){$ids=array_map('intval',array_column($feedbackRows,'id'));$ph=implode(',',array_fill(0,count($ids),'?'));foreach(ss_rows($conn,"SELECT * FROM system_support_attachments WHERE feedback_id IN ($ph) ORDER BY id",$ids)as$a)$feedbackAttachments[(int)$a['feedback_id']][]=$a;}
$newRequestToken = $mode === 'new' ? ss_new_form_token('new_request') : '';
$feedbackToken = $mode === 'feedback' && !$isSupportOperator ? ss_new_form_token('feedback') : '';
$replyToken = $mode === 'detail' ? ss_new_form_token('reply_' . intval($requestId)) : '';

$savedDraft=$_SESSION['ss_draft']??null;
if($savedDraft && (time()-(int)$savedDraft['time']>43200)){$savedDraft=null;unset($_SESSION['ss_draft']);}
if($savedDraft){$a=$savedDraft['action'];$f=$savedDraft['fields'];$scope=$a==='create_request'?'new_request':($a==='reply'?'reply_'.intval($f['request_id']??0):($a==='submit_feedback'?'feedback':($a==='convert_feedback'?'convert_'.intval($f['feedback_id']??0):'command')));if(!ss_form_token_valid($scope,$f['submission_token']??'',false)&&!ss_rows($conn,'SELECT id FROM system_support_history WHERE submission_token=? AND actor_user_id=?',[$f['submission_token']??'', $userId]))unset($savedDraft['fields']['submission_token']);}

$preferredStart='';$preferredEnd='';$preferredNote='';
[$preferredStart,$preferredEnd,$preferredNote,$preferenceError]=ss_calendar_preferences($_GET,$savedDraft);
$calendarContext=ss_calendar_context($_GET['calendar']??[]);
if($mode==='new'&&$savedDraft&&$savedDraft['action']==='create_request')$calendarContext=ss_calendar_context($savedDraft['calendar']??$calendarContext);
if($preferenceError!==''&&$error==='')$error=$preferenceError;
$preferencesOpen=$preferredStart!==''||$preferredEnd!==''||$preferredNote!=='';
$requestDraft=$savedDraft&&$savedDraft['action']==='create_request'?$savedDraft['fields']:[];
if($mode==='new'&&!empty($requestDraft['submission_token']))$newRequestToken=$requestDraft['submission_token'];

$types = ss_request_types(); $statuses = ss_statuses(); $impacts = ss_impacts(); $priorities = ss_priorities(); $feedbackCategories = ss_feedback_categories();
$moduleOptions = ss_module_options();
$departments = $isSupportOperator ? ss_select_options($conn, 'department') : [];
/* V2.810: filing for a department and Schedule now are operator-only and degrade cleanly while the SQL or calendar setup is missing. */
$deptReady = $isSupportOperator && ss_has_for_department($conn);
$fileDepartments = ($deptReady && $mode === 'new') ? ss_department_options($conn) : [];
$scheduleReady = false; $scheduleHint = '';
if ($mode === 'new' && $isSupportOperator) { $calendarConfig = sc_readiness($conn, $calendarWhy); $scheduleReady = $calendarConfig && sc_is_owner($calendarConfig); $scheduleHint = $calendarConfig ? 'Only the configured calendar owner can schedule now.' : 'The Support Calendar setup is incomplete, so Schedule now is unavailable.'; }
/* V2.818: availability mini calendar on the request form; any failure just hides it. */
$availability = null; $availFrom = date('Y-m-01');
if ($mode === 'new') { try { if (($calendarConfig ?? null) ?: sc_readiness($conn)) $availability = sc_availability($conn, $availFrom, date('Y-m-t', strtotime($availFrom . ' +5 months'))); } catch (Throwable $availError) { error_log('Support availability: ' . $availError->getMessage()); } }
$branches = $isSupportOperator ? ss_select_options($conn, 'branch') : [];
$allUsers = $isSupportOperator ? ss_all_users($conn) : [];
$supportOperators = $isSupportOperator ? ss_support_operator_users($conn) : [];

$adminCounts = [];
if ($isSupportOperator) {
    foreach (['NEEDS_REVIEW','IN_PROGRESS','WAITING_FOR_USER','RESOLVED'] as $s) $adminCounts[$s] = ss_count($conn, "SELECT COUNT(*) total FROM system_support_requests WHERE status=?", 's', $s);
}
$userCounts = [];
if (true) {
    $userCounts['OPEN'] = ss_count($conn, "SELECT COUNT(*) total FROM system_support_requests WHERE requester_user_id=? AND status NOT IN ('CLOSED','REJECTED')", 'i', $userId);
    $userCounts['WAITING'] = ss_count($conn, "SELECT COUNT(*) total FROM system_support_requests WHERE requester_user_id=? AND status='WAITING_FOR_USER'", 'i', $userId);
    $userCounts['RESOLVED'] = ss_count($conn, "SELECT COUNT(*) total FROM system_support_requests WHERE requester_user_id=? AND status='RESOLVED'", 'i', $userId);
}
$feedbackStats = [];
if ($isSupportOperator) {
    $res = mysqli_query($conn, "SELECT COUNT(*) total,COALESCE(AVG(rating),0) avg_rating,SUM(rating<=2) low_ratings,SUM(converted_request_id IS NOT NULL) converted,SUM(category='UI_UX') ui_ux,SUM(category='FEATURE_IDEA') feature_ideas,SUM(category='WORKFLOW') workflow FROM system_feedback");
    $feedbackStats = $res ? (mysqli_fetch_assoc($res) ?: []) : [];
}

$dashModels = []; $dashPrefs = [];
if ($mode === 'dashboard' && $isSupportOperator) {
    require_once __DIR__ . '/helpers/dashboard_prefs.php';
    $dashModels = ss_dashboard_models($conn);
    foreach (dpref_load($conn, $userId) as $prefKey => $prefValue) if (str_starts_with($prefKey, 'ordesk:support-dashboard:')) $dashPrefs[$prefKey] = $prefValue;
}

$pageTitle = 'System Support';
if ($mode === 'new') $pageTitle = 'New Support Request';
if ($mode === 'my') $pageTitle = 'My Requests';
if ($mode === 'feedback') $pageTitle = 'Feedback & Suggestions';
if ($mode === 'dashboard') $pageTitle = 'Support Dashboard';
if ($mode === 'all') $pageTitle = 'All Support Requests';
if ($mode === 'detail' && $request) $pageTitle = (string)$request['ticket_no'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo ss_h($pageTitle); ?> | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#17365f;font-family:Inter,Arial,sans-serif}.ss-main{margin-left:260px;min-height:100vh;padding:28px}.ss-wrap{max-width:1240px;margin:0 auto}.ss-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}.ss-head h1{margin:0;color:#174c96;font-size:28px;line-height:1.15}.ss-head p{margin:7px 0 0;color:#667b96;font-size:13px}.ss-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}.ss-tab{display:inline-flex;align-items:center;text-decoration:none;border:1px solid #d9e4f1;background:#fff;color:#416181;border-radius:10px;padding:9px 12px;font-size:12px;font-weight:800}.ss-tab.active{background:#1766cf;border-color:#1766cf;color:#fff}.ss-alert{border-radius:12px;padding:12px 14px;margin:0 0 14px;font-size:13px;font-weight:700}.ss-alert.success{background:#eaf9f0;border:1px solid #bde6cb;color:#24744a}.ss-alert.error{background:#fff0f0;border:1px solid #f1c1c1;color:#a13737}.ss-card{background:#fff;border:1px solid #dce6f2;border-radius:18px;box-shadow:0 8px 24px rgba(25,57,92,.06);padding:18px;margin-bottom:16px}.ss-card h2,.ss-card h3{margin:0 0 5px;color:#174c96}.ss-muted{color:#73859a;font-size:12px;line-height:1.45}.ss-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.ss-grid-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.ss-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.ss-stat{background:#fff;border:1px solid #dce6f2;border-radius:15px;padding:15px}.ss-stat span{display:block;color:#71839b;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.04em}.ss-stat strong{display:block;margin-top:5px;font-size:25px;color:#17365f}.ss-field{display:grid;gap:6px}.ss-field label,.ss-label{color:#405a78;font-size:11px;font-weight:900;text-transform:uppercase;letter-spacing:.04em}.ss-input,.ss-select,.ss-textarea{width:100%;border:1px solid #cfdceb;border-radius:10px;background:#fff;color:#17365f;padding:11px 12px;font:inherit;font-size:13px;outline:none}.ss-input:focus,.ss-select:focus,.ss-textarea:focus{border-color:#4a8ee6;box-shadow:0 0 0 3px rgba(74,142,230,.12)}.ss-textarea{min-height:120px;resize:vertical}.ss-type-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px}.ss-type{position:relative}.ss-type input{position:absolute;opacity:0;pointer-events:none}.ss-type label{display:flex;min-height:72px;align-items:center;justify-content:center;text-align:center;border:1px solid #d7e2ef;border-radius:12px;padding:10px;color:#46627f;font-size:12px;font-weight:850;cursor:pointer;background:#fff}.ss-type input:checked+label{border-color:#1766cf;background:#eef5ff;color:#1456ae;box-shadow:inset 0 0 0 1px #1766cf}.ss-impact-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.ss-impact{position:relative}.ss-impact input{position:absolute;opacity:0}.ss-impact label{display:block;text-align:center;border:1px solid #d7e2ef;border-radius:10px;padding:11px 8px;font-size:12px;font-weight:800;cursor:pointer}.ss-impact input:checked+label{border-color:#1766cf;background:#eef5ff;color:#1456ae}.ss-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;border-radius:10px;padding:10px 14px;font-size:12px;font-weight:900;cursor:pointer;text-decoration:none}.ss-btn.primary{background:#1766cf;color:#fff}.ss-btn.green{background:#168b50;color:#fff}.ss-btn.light{background:#eef4fb;color:#24558c}.ss-btn.danger{background:#fff0f0;color:#a53636}.ss-btn:disabled{opacity:.65;cursor:not-allowed}.ss-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.ss-table-wrap{overflow:auto}.ss-table{width:100%;border-collapse:collapse;min-width:760px}.ss-table th{padding:10px 9px;text-align:left;color:#708198;font-size:10px;text-transform:uppercase;letter-spacing:.05em;border-bottom:1px solid #dce6f2}.ss-table td{padding:12px 9px;border-bottom:1px solid #edf2f7;font-size:12px;vertical-align:top}.ss-table a{color:#1766cf;font-weight:850;text-decoration:none}.ss-pill{display:inline-flex;border-radius:999px;padding:5px 8px;font-size:10px;font-weight:900}.ss-pill.neutral{background:#edf2f7;color:#52677e}.ss-pill.info{background:#eaf3ff;color:#225da5}.ss-pill.success{background:#e7f7ee;color:#24744a}.ss-pill.warning{background:#fff5df;color:#97650c}.ss-pill.danger{background:#fff0f0;color:#a13737}.ss-empty{text-align:center;padding:34px 14px;color:#7a8da4}.ss-empty strong{display:block;color:#49637e;margin-bottom:5px}.ss-request-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.ss-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}.ss-info-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}.ss-info{background:#f7f9fc;border:1px solid #e3eaf2;border-radius:10px;padding:10px}.ss-info span{display:block;color:#7b8ba0;font-size:10px;font-weight:800;text-transform:uppercase}.ss-info b{display:block;margin-top:4px;font-size:12px}.ss-desc{white-space:pre-wrap;line-height:1.55;font-size:13px;color:#40566f;margin-top:14px}.ss-thread{display:grid;gap:10px}.ss-message{border:1px solid #e0e8f1;background:#fff;border-radius:14px;padding:13px}.ss-message.admin{border-left:4px solid #1766cf}.ss-message.internal{border-left:4px solid #9c6d16;background:#fffaf0}.ss-message-head{display:flex;justify-content:space-between;gap:10px;margin-bottom:7px;font-size:11px;color:#73859a}.ss-message-head b{color:#2b4c70}.ss-message-body{white-space:pre-wrap;font-size:13px;line-height:1.5}.ss-attachment-list{display:flex;gap:7px;flex-wrap:wrap;margin-top:9px}.ss-file{display:inline-flex;text-decoration:none;background:#edf4fc;color:#245a94;border-radius:8px;padding:7px 9px;font-size:11px;font-weight:800}.ss-history{display:grid;gap:0}.ss-history-row{display:grid;grid-template-columns:16px 1fr;gap:9px;padding:9px 0;border-bottom:1px solid #edf2f7}.ss-history-dot{width:9px;height:9px;border-radius:50%;background:#6e9bd3;margin-top:4px}.ss-history-row b{font-size:12px}.ss-history-row small{display:block;color:#7c8ea4;margin-top:3px}.ss-admin-layout{display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:16px}.ss-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.ss-choice{display:grid;grid-template-columns:1fr 1fr;gap:8px}.ss-choice button{width:100%}.ss-rating{display:flex;flex-direction:row-reverse;justify-content:flex-end;gap:2px}.ss-rating input{position:absolute;opacity:0}.ss-rating label{font-size:30px;color:#cbd5e1;cursor:pointer;line-height:1}.ss-rating input:checked~label,.ss-rating label:hover,.ss-rating label:hover~label{color:#f0ad20}.ss-distinction{display:grid;grid-template-columns:1fr 1fr;gap:12px}.ss-distinction>div{border:1px solid #dce6f2;border-radius:13px;padding:13px;background:#f9fbfd}.ss-distinction b{display:block;color:#24558c;margin-bottom:4px}.ss-extra[hidden]{display:none!important}.ss-sticky-submit{display:flex;justify-content:flex-end;margin-top:14px}.ss-feedback-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.ss-feedback-card{border:1px solid #e0e8f1;border-radius:13px;padding:13px;background:#fff}.ss-feedback-card p{white-space:pre-wrap;color:#425b75;font-size:12px;line-height:1.45}.ss-feedback-card .top{display:flex;justify-content:space-between;gap:8px}.ss-stars{color:#e2a421;font-weight:900}.ss-section-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:12px}.ss-help{font-size:11px;color:#7f91a7;margin-top:4px}.ss-file-input{padding:10px;border:1px dashed #b8c9dc;border-radius:10px;background:#f9fbfd}.ss-note{background:#f7f9fc;border:1px solid #e2e9f1;border-radius:10px;padding:10px;font-size:11px;color:#657b95}.ss-summary-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.ss-feedback-stat{font-size:24px;font-weight:900;color:#174c96}.ss-inline-form{margin:0}.ss-danger-text{color:#a13737}.ss-userline{color:#60748b;font-size:11px}.ss-page-note{margin-top:5px;color:#8595a8;font-size:10px;word-break:break-all}@media(max-width:1100px){.ss-type-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-admin-layout{grid-template-columns:1fr}.ss-info-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-feedback-grid{grid-template-columns:1fr 1fr}}@media(max-width:760px){.ss-main{margin-left:0;padding:72px 12px 90px}.ss-head{display:block}.ss-tabs{margin-top:12px}.ss-grid,.ss-grid-3,.ss-filter-grid,.ss-info-grid,.ss-stats,.ss-feedback-grid,.ss-distinction{grid-template-columns:1fr}.ss-type-grid{grid-template-columns:1fr 1fr}.ss-impact-grid{grid-template-columns:1fr}.ss-card{padding:14px;border-radius:14px}.ss-sticky-submit{position:sticky;bottom:8px;background:rgba(244,247,251,.94);padding:8px 0}.ss-sticky-submit .ss-btn{width:100%;min-height:46px}.ss-request-top{display:block}.ss-request-top .ss-actions{margin-top:10px}}
</style>
<style>
/* patch-v2.810-support-request-form: sections, cards, drop area, operator panel. No fixed overlays. */
.ss-new .ss-step{border-top:1px solid #e3ebf5;padding:18px 0 6px;margin-top:8px}
.ss-new form>.ss-step:first-of-type{border-top:0;padding-top:6px}
.ss-sh{display:flex;align-items:center;gap:10px;margin-bottom:12px}
.ss-sn{display:inline-grid;place-items:center;width:26px;height:26px;border-radius:50%;background:#1766cf;color:#fff;font-size:12px;font-weight:900;flex:none}
.ss-stitle{margin:0;font-size:15px;line-height:1.3;color:#174c96}
.ss-req{color:#a13737;font-weight:900}
.ss-mb{margin-bottom:8px}.ss-mt{margin-top:12px}.ss-section-gap{margin:18px 0 8px}
.ss-new .ss-input,.ss-new .ss-select{min-height:44px}
.ss-new .ss-short{min-height:72px}
.ss-new .ss-btn{min-height:44px}
.ss-new .ss-input:focus-visible,.ss-new .ss-select:focus-visible,.ss-new .ss-textarea:focus-visible{outline:2px solid #1766cf;outline-offset:1px}
.ss-new .ss-input[aria-invalid="true"],.ss-new .ss-textarea[aria-invalid="true"],.ss-new .ss-select[aria-invalid="true"]{border-color:#c24242;background:#fffafa}
.ss-new .ss-type-grid{grid-template-columns:repeat(4,minmax(0,1fr))}
.ss-new .ss-type:last-child{grid-column:span 2}
.ss-new .ss-type label,.ss-new .ss-impact label{position:relative;display:flex;flex-direction:column;align-items:flex-start;justify-content:flex-start;gap:4px;min-height:84px;padding:12px 34px 12px 14px;text-align:left;border-radius:12px;transition:border-color .15s,box-shadow .15s,background-color .15s}
.ss-new .ss-impact label{min-height:76px}
.ss-new .ss-type label:hover,.ss-new .ss-impact label:hover{border-color:#8db4e6}
.ss-new .ss-type strong,.ss-new .ss-impact strong{font-size:13px;color:#174c96;line-height:1.25}
.ss-type-hint{display:block;font-size:11.5px;font-weight:600;color:#566c86;line-height:1.35}
.ss-new .ss-type input:checked+label,.ss-new .ss-impact input:checked+label{border-color:#1766cf;background:#eef5ff;box-shadow:inset 0 0 0 1px #1766cf}
.ss-new .ss-type input:checked+label::after,.ss-new .ss-impact input:checked+label::after{content:"\2713";position:absolute;top:10px;right:12px;width:20px;height:20px;border-radius:50%;background:#1766cf;color:#fff;font-size:12px;line-height:20px;text-align:center}
.ss-new .ss-type input:focus-visible+label,.ss-new .ss-impact input:focus-visible+label,.ss-pill-opt input:focus-visible+span{outline:3px solid #7fb0f3;outline-offset:2px}
.ss-new .ss-type input,.ss-new .ss-impact input{width:1px;height:1px}
.ss-fhelp,.ss-new .ss-help{font-size:11.5px;color:#617790;line-height:1.45}
.ss-ferr{color:#a13737;font-size:12px;font-weight:700;margin-top:4px}
.ss-form-errors{border:1px solid #f1c1c1;background:#fff0f0;color:#8f2f2f;border-radius:12px;padding:12px 14px;margin:0 0 14px;font-size:13px}
.ss-form-errors strong{display:block;margin-bottom:4px}
.ss-form-errors ul{margin:0;padding-left:18px}.ss-form-errors a{color:#8f2f2f;font-weight:800}
.ss-form-errors:focus,.ss-alert.error:focus{outline:3px solid #e9a3a3;outline-offset:2px}
.ss-drop{position:relative;display:flex;align-items:center;min-height:96px;border:1.5px dashed #9db8d8;border-radius:14px;background:#f9fbfd;transition:border-color .15s,background-color .15s}
.ss-drop:hover,.ss-drop.is-over,.ss-drop:focus-within{border-color:#1766cf;background:#eef5ff}
.ss-drop:focus-within{outline:3px solid #7fb0f3;outline-offset:2px}
.ss-drop input[type=file]{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer}
.ss-drop label{display:flex;flex-direction:column;gap:4px;width:100%;padding:18px;text-align:center;font-size:13px;color:#46627f;pointer-events:none}
.ss-drop label strong{color:#1766cf}
.ss-drop label span{font-size:11.5px;color:#617790}
.ss-file-list{list-style:none;margin:10px 0 0;padding:0;display:grid;gap:6px}
.ss-file-list li{display:flex;align-items:center;justify-content:space-between;gap:10px;border:1px solid #dce6f2;border-radius:10px;background:#fff;padding:8px 10px;font-size:12px}
.ss-file-list .ss-file-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:800;color:#2b4c70}
.ss-file-list .ss-file-size{color:#71839b;white-space:nowrap}
.ss-file-list button{min-height:36px;min-width:64px}
.ss-operator{border:1px solid #cfe0f5;background:#f3f8ff;border-radius:14px;padding:12px 16px 16px;margin:0 0 6px}
.ss-operator legend{padding:0 6px;font-size:11px;font-weight:900;text-transform:uppercase;letter-spacing:.04em;color:#405a78}
.ss-pillrow{display:flex;gap:8px;flex-wrap:wrap}
.ss-pill-opt{position:relative;display:inline-flex}
.ss-pill-opt input{position:absolute;opacity:0;width:1px;height:1px}
.ss-pill-opt span{display:inline-flex;align-items:center;min-height:44px;padding:0 16px;border:1px solid #cfdceb;border-radius:999px;background:#fff;font-size:13px;font-weight:800;color:#46627f;cursor:pointer}
.ss-pill-opt input:checked+span{background:#1766cf;border-color:#1766cf;color:#fff}
.ss-dept-box{margin-top:12px;display:grid;gap:12px}
.ss-dept-box[hidden],.ss-sched-fields[hidden],.ss-form-errors[hidden],.ss-ferr[hidden]{display:none!important}
.ss-sched{border-top:1px solid #d6e4f6;padding-top:12px}
.ss-sched-fields{margin-top:12px}
.ss-check{display:flex;align-items:flex-start;gap:10px;font-size:13px;color:#2b4c70;cursor:pointer;min-height:44px}
.ss-check input{width:20px;height:20px;margin-top:1px;flex:none}
.ss-for-dept{margin-top:3px;color:#225da5;font-size:11px;font-weight:800}
.ss-submit-help{margin-right:auto;align-self:center}
.ss-new .ss-sticky-submit{gap:14px}
@media(max-width:1100px){.ss-new .ss-type-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.ss-new .ss-impact-grid{grid-template-columns:1fr}.ss-new .ss-sticky-submit{flex-direction:column-reverse;align-items:stretch}.ss-submit-help{margin:0}.ss-sh{align-items:flex-start}}
@media(prefers-reduced-motion:reduce){.ss-new *{transition:none!important}}
</style>
<style>
/* patch-v2.814-support-detail-ux: ticket detail layout, side panel, modern dropdowns. Inline only, no overlays. */
.ss-head{padding-right:72px}.ss-request-module{border:1px solid #174c96!important;background:#fff!important;color:#174c96!important}@media(max-width:760px){.ss-head{padding-right:0}.ss-head>div:first-child{padding-right:64px}.ss-head-actions{flex-direction:column;align-items:stretch;margin-top:12px}}
.ss-head h1{font-size:24px;letter-spacing:.2px}
.ss-main .ss-select{appearance:none;-webkit-appearance:none;width:100%;min-height:44px;padding:0 40px 0 14px;border:1px solid #cfdceb;border-radius:10px;background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23225da5' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") no-repeat right 14px center;color:#17365f;font:600 14px Inter,Arial,sans-serif;cursor:pointer;transition:border-color .15s,box-shadow .15s}
.ss-main .ss-select:hover{border-color:#8fb2de}
.ss-main .ss-select:focus-visible{outline:0;border-color:#1766cf;box-shadow:0 0 0 3px rgba(23,102,207,.18)}
.ss-main .ss-select option{font-weight:600;color:#17365f}
.ss-aside{display:grid;gap:16px;align-content:start}
.ss-aside .ss-card{margin:0;padding:18px}
.ss-aside h3{margin:0 0 12px;font-size:15px;color:#174c96;display:flex;align-items:center;gap:8px}
.ss-aside h3::before{content:"";width:4px;height:16px;border-radius:2px;background:#1766cf}
.ss-aside p{margin:0 0 8px;font-size:13px;line-height:1.5;color:#2b4c70}
.ss-aside label{display:block;margin:14px 0 6px;font-size:11px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#52698a}
.ss-aside .ss-field{margin:0}.ss-aside .ss-field:first-of-type label{margin-top:0}
.ss-aside .ss-field label{margin-top:14px}
.ss-aside .ss-field:first-of-type label{margin-top:0}
.ss-aside .ss-textarea,.ss-main .ss-thread+form .ss-textarea,.ss-main #conversation .ss-textarea{width:100%;min-height:96px;padding:10px 12px;border:1px solid #cfdceb;border-radius:10px;background:#fff;color:#17365f;font:500 14px/1.45 Inter,Arial,sans-serif;resize:vertical}
.ss-aside .ss-textarea:focus-visible,#conversation .ss-textarea:focus-visible{outline:0;border-color:#1766cf;box-shadow:0 0 0 3px rgba(23,102,207,.18)}
.ss-aside button.ss-btn{width:100%;margin-top:16px;min-height:44px}
.ss-aside p a{display:flex;align-items:center;justify-content:center;min-height:44px;border:1px solid #cfdceb;border-radius:10px;background:#f4f8fd;color:#174c96;font-size:13px;font-weight:800;text-decoration:none}
.ss-aside p a:hover{background:#e8f1fc;border-color:#8fb2de}
.ss-aside p a:focus-visible{outline:2px solid #1766cf;outline-offset:2px}
.ss-aside .ss-history{display:grid;gap:0;margin-top:0}
.ss-aside .ss-history-row{display:flex;gap:10px;padding:10px 0;border-top:1px solid #e8eef6}
.ss-aside .ss-history-row:first-child{border-top:0;padding-top:0}
.ss-aside .ss-history-row b{display:block;font-size:13px;color:#17365f}
.ss-aside .ss-history-row small{display:block;margin-top:2px;font-size:12px;line-height:1.4;color:#667b96;overflow-wrap:anywhere}
#conversation .ss-file-input{width:100%;padding:10px;border:1px dashed #a9c3e4;border-radius:10px;background:#f7faff;font-size:13px;color:#2b4c70}
#conversation .ss-file-input::file-selector-button{margin-right:12px;padding:8px 14px;border:0;border-radius:8px;background:#e3eefb;color:#174c96;font-weight:800;cursor:pointer}
#conversation .ss-file-input::file-selector-button:hover{background:#d3e4f8}
#conversation label{display:block;margin-bottom:6px;font-size:11px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#52698a}
.ss-admin-layout .ss-card h3{font-size:16px}
.ss-desc{white-space:pre-line;overflow-wrap:anywhere;line-height:1.55}
</style>
<link rel="stylesheet" href="assets/support_ui.css?v=2.808">
<link rel="stylesheet" href="assets/support_calendar.css?v=2.818">
<script defer src="assets/calendar_kpi_alpine.min.js?v=3.17.5"></script>
<script defer src="assets/support_calendar.js?v=2.809"></script>
</head>
<body>
<!-- patch-v2.805-support-calendar -->
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="ss-main" data-support-workspace>
<div class="ss-wrap">
<header class="ss-head">
  <div><h1><?php echo ss_h($pageTitle); ?></h1><p>Get help, request an improvement, or share feedback without needing technical details.</p></div>
  <?php if ($mode !== 'new'): ?><div class="ss-actions ss-head-actions"><?php if (($_SESSION['role'] ?? '') !== 'ADMIN'): ?><a class="sup-btn ss-btn light ss-request-module" href="system_support.php?mode=new&amp;request=module">Request Module</a><?php endif; ?><a class="sup-btn ss-btn primary" href="system_support.php?mode=new">New Request</a></div><?php endif; ?>
</header>
<nav class="ss-tabs" aria-label="System Support navigation"><a class="ss-tab" href="support_calendar.php">Support Calendar</a><?php if($isSupportOperator): ?><a class="ss-tab" href="system_support.php?mode=my">My Requests</a><?php endif; ?>
<?php if ($isSupportOperator): ?>
  <a class="ss-tab <?php echo $mode==='dashboard'?'active':''; ?>" href="system_support.php?mode=dashboard">Support Dashboard</a>
  <a class="ss-tab <?php echo $mode==='all'?'active':''; ?>" href="system_support.php?mode=all">All Requests</a>
  <a class="ss-tab <?php echo $mode==='feedback'?'active':''; ?>" href="system_support.php?mode=feedback">Feedback & Suggestions</a>
<?php else: ?>
  <a class="ss-tab <?php echo $mode==='my'?'active':''; ?>" href="system_support.php?mode=my">My Requests</a>
  <a class="ss-tab <?php echo $mode==='feedback'?'active':''; ?>" href="system_support.php?mode=feedback">Feedback & Suggestions</a>
<?php endif; ?>
</nav>
<?php if($calendarContext): ?><p class="ss-context"><a class="sup-btn ss-btn" href="<?php echo ss_h(ss_calendar_return($calendarContext)); ?>">&#8592; Back to selected calendar day</a> <span class="ss-muted">Requested dates stay tentative until confirmed.</span></p><?php endif; ?>
<?php if ($success!==''): ?><div class="ss-alert success"><?php echo ss_h($success); ?></div><?php endif; ?>
<?php if ($error!==''): ?><div class="ss-alert error" id="support-errors" role="alert" tabindex="-1"><strong>Please review your request.</strong> <?php echo ss_h($error); ?></div><?php endif; ?>

<?php if ($mode === 'new'): ?>
<?php /* ss-new-form:start */ ?>
<?php
$typeCards=[
  'SYSTEM_PROBLEM'=>['Something is broken or behaves wrongly','Example: Approve button is not working','What happened, what you expected, and any message you saw.'],
  'NEW_FEATURE'=>['A new page, option or tool','Example: Add a filter to the audit report','What you want to do and who would use it.'],
  'UI_LAYOUT'=>['Something is hard to read or use','Example: Make the branch table easier to read','Which page, and what feels confusing or cramped.'],
  'ACCESS_PERMISSION'=>['You need access to a page or action','Example: Access to the Charges report','Which page or action, and why you need it.'],
  'REPORT_DATA'=>['A report or an export of data','Example: Monthly stock report for Q3','Which data, which period, and the format you need.'],
  'DATA_CORRECTION'=>['A saved record needs fixing','Example: Fix the date on a branch visit','Which record, what is wrong, and what it should be.'],
  'OTHER'=>['Anything that does not fit above','Example: Question about the branch schedule','Describe it in your own words.'],
];
$impactCards=['MINOR'=>['Can wait','No rush. I can work around it.'],'NORMAL'=>['Slows my work','I can still work, but it is slower.'],'BLOCKING'=>['I cannot work','I am blocked until this is fixed.']];
/* Request Module button: Access / Permission, module and subject prefilled; the user types the reason. */
$askModule=($_GET['request']??'')==='module'&&!$requestDraft;
$selType=$requestDraft['request_type']??($askModule?'ACCESS_PERMISSION':'SYSTEM_PROBLEM');if(!isset($typeCards[$selType]))$selType='SYSTEM_PROBLEM';
$selImpact=$requestDraft['impact']??'NORMAL';if(!isset($impactCards[$selImpact]))$selImpact='NORMAL';
$selModule=$requestDraft['module_area']??($askModule&&($_GET['module']??'')===''?'Stock Requests':$currentModule);if(!in_array($selModule,$moduleOptions,true))$selModule='Other';
$filingDept=($requestDraft['filing_for']??'')==='department';$scheduleOn=($requestDraft['schedule_now']??'')==='1';
?>
<section class="sup-card ss-card ss-new">
  <div class="ss-section-head"><div><h2>Tell us what you need</h2><div class="ss-muted">Most requests take less than a minute. Fields marked <span class="ss-req">*</span> are required.</div></div></div>
  <form method="post" enctype="multipart/form-data" data-support-submit data-support-request data-ss-form>
    <?php foreach($calendarContext as$key=>$value): ?><input type="hidden" name="calendar[<?php echo ss_h($key); ?>]" value="<?php echo ss_h($value); ?>"><?php endforeach; ?>
    <?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="create_request"><input type="hidden" name="submission_token" value="<?php echo ss_h($newRequestToken); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=new"><input type="hidden" name="page_path" value="<?php echo ss_h($requestDraft['page_path']??$currentPagePath); ?>">
    <div class="ss-form-errors" id="ss-client-errors" role="alert" tabindex="-1" hidden></div>

    <?php if($isSupportOperator): ?>
    <fieldset class="ss-operator">
      <legend>Filing for</legend>
      <div class="ss-pillrow">
        <label class="ss-pill-opt"><input type="radio" name="filing_for" value="myself" <?php echo $filingDept?'':'checked'; ?>><span>Myself</span></label>
        <?php if($deptReady): ?><label class="ss-pill-opt"><input type="radio" name="filing_for" value="department" <?php echo $filingDept?'checked':''; ?>><span>A department</span></label><?php endif; ?>
      </div>
      <?php if(!$deptReady): ?><p class="ss-help">To file a request for a department, run <code>migrations/system_support_request_department.sql</code> in the application database first.</p><?php else: ?>
      <div class="ss-dept-box" data-dept-box <?php echo $filingDept?'':'hidden'; ?>>
        <div class="ss-field"><label for="for-department">Department <span class="ss-req">*</span></label>
          <select class="ss-select" id="for-department" name="for_department"><option value="">Choose a department</option><?php foreach($fileDepartments as$d): ?><option value="<?php echo ss_h($d); ?>" <?php echo ($requestDraft['for_department']??'')===$d?'selected':''; ?>><?php echo ss_h($d); ?></option><?php endforeach; ?></select>
          <div class="ss-help">The department sees the schedule on the Support Calendar. They do not see this ticket.</div></div>
        <?php if($scheduleReady): ?>
        <div class="ss-sched">
          <label class="ss-check"><input type="checkbox" name="schedule_now" value="1" data-sched-toggle <?php echo $scheduleOn?'checked':''; ?>><span><strong>Schedule it now</strong> and show it on the Support Calendar</span></label>
          <div class="ss-sched-fields" data-sched-fields <?php echo $scheduleOn?'':'hidden'; ?>>
            <div class="ss-grid">
              <div class="ss-field"><label for="sched-start">Start date <span class="ss-req">*</span></label><input class="ss-input" type="date" id="sched-start" name="sched_start" value="<?php echo ss_h($requestDraft['sched_start']??''); ?>"></div>
              <div class="ss-field"><label for="sched-end">End date <span class="ss-muted">Optional</span></label><input class="ss-input" type="date" id="sched-end" name="sched_end" value="<?php echo ss_h($requestDraft['sched_end']??''); ?>"></div>
            </div>
            <div class="ss-field ss-mt"><label for="sched-title">Calendar title <span class="ss-req">*</span></label><input class="ss-input" id="sched-title" name="sched_title" maxlength="160" value="<?php echo ss_h($requestDraft['sched_title']??''); ?>"><div class="ss-help">The department can read this title and note. Keep private details out.</div></div>
            <div class="ss-field ss-mt"><label for="sched-note">Public note <span class="ss-muted">Optional</span></label><textarea class="ss-textarea ss-short" id="sched-note" name="sched_note" maxlength="5000"><?php echo ss_h($requestDraft['sched_note']??''); ?></textarea></div>
            <div class="ss-field ss-mt"><label for="sched-reason">Overlap reason <span class="ss-muted">Optional</span></label><input class="ss-input" id="sched-reason" name="sched_reason" maxlength="500" value="<?php echo ss_h($requestDraft['sched_reason']??''); ?>"><div class="ss-help">Only needed when these dates overlap another published item.</div></div>
            <label class="ss-check ss-mt"><input type="checkbox" name="sched_draft" value="1" <?php echo ($requestDraft['sched_draft']??'')==='1'?'checked':''; ?>><span>Keep as draft. The department cannot see it yet.</span></label>
            <p class="ss-note ss-mt" data-sched-preview aria-live="polite"></p>
          </div>
        </div>
        <?php else: ?><p class="ss-help"><?php echo ss_h($scheduleHint); ?></p><?php endif; ?>
      </div>
      <?php endif; ?>
    </fieldset>
    <?php endif; ?>

    <section class="ss-step" aria-labelledby="ss-h1">
      <div class="ss-sh"><span class="ss-sn" aria-hidden="true">1</span><h3 class="ss-stitle" id="ss-h1">What do you need?</h3></div>
      <div class="ss-type-grid" role="radiogroup" aria-labelledby="ss-h1">
        <?php foreach($typeCards as $value=>[$hint,$subjectExample,$helpText]): ?><div class="ss-type"><input type="radio" id="type-<?php echo ss_h($value); ?>" name="request_type" value="<?php echo ss_h($value); ?>" data-subject-ph="<?php echo ss_h($subjectExample); ?>" data-help="<?php echo ss_h($helpText); ?>" <?php echo $value===$selType?'checked':''; ?>><label for="type-<?php echo ss_h($value); ?>"><strong><?php echo ss_h($types[$value]??$value); ?></strong><span class="ss-type-hint"><?php echo ss_h($hint); ?></span></label></div><?php endforeach; ?>
      </div>
    </section>

    <section class="ss-step" aria-labelledby="ss-h2">
      <div class="ss-sh"><span class="ss-sn" aria-hidden="true">2</span><h3 class="ss-stitle" id="ss-h2">Details</h3></div>
      <div class="ss-grid">
        <div class="ss-field"><label for="subject">Subject <span class="ss-req">*</span></label><input class="ss-input" id="subject" name="subject" value="<?php echo ss_h($requestDraft['subject']??($askModule?'Module request: '.$selModule:'')); ?>"<?php if($askModule): ?> data-module-request<?php endif; ?> maxlength="180" required placeholder="<?php echo ss_h($typeCards[$selType][1]); ?>" aria-describedby="subject-help"><div class="ss-help" id="subject-help">A few words that name the problem or the need.</div></div>
        <div class="ss-field"><label for="module_area">Module / area</label><select class="ss-select" id="module_area" name="module_area"><?php foreach($moduleOptions as $m): ?><option value="<?php echo ss_h($m); ?>" <?php echo $m===$selModule?'selected':''; ?>><?php echo ss_h($m); ?></option><?php endforeach; ?></select><div class="ss-help">Filled in from the page you came from. Change it if needed.</div></div>
      </div>
      <div class="ss-field ss-mt"><label for="description">Describe what you need <span class="ss-req">*</span></label><textarea class="ss-textarea" id="description" name="description" required placeholder="Briefly describe the problem or improvement you need." aria-describedby="description-help"><?php echo ss_h($requestDraft['description']??''); ?></textarea><div class="ss-help" id="description-help"><b>Helpful to include:</b> <span data-help-text><?php echo ss_h($typeCards[$selType][2]); ?></span></div></div>
      <div class="ss-extra ss-mt" data-extra="SYSTEM_PROBLEM"><div class="ss-field"><label for="extra_when_happened">When did this happen? <span class="ss-muted">Optional</span></label><input class="ss-input" id="extra_when_happened" name="extra_when_happened" value="<?php echo ss_h($requestDraft['extra_when_happened']??''); ?>" maxlength="160" placeholder="Example: This morning after opening the Audit Dashboard"></div></div>
      <div class="ss-extra ss-mt" data-extra="ACCESS_PERMISSION" <?php echo $selType!=='ACCESS_PERMISSION'?'hidden':''; ?>><div class="ss-field"><label for="extra_permission_needed">What access do you need? <span class="ss-muted">Optional</span></label><textarea class="ss-textarea" id="extra_permission_needed" name="extra_permission_needed" placeholder="Tell us which page or action you need access to."><?php echo ss_h($requestDraft['extra_permission_needed']??''); ?></textarea></div></div>
      <div class="ss-extra ss-mt" data-extra="REPORT_DATA" <?php echo $selType!=='REPORT_DATA'?'hidden':''; ?>><div class="ss-field"><label for="extra_report_data_needed">What report or data do you need? <span class="ss-muted">Optional</span></label><textarea class="ss-textarea" id="extra_report_data_needed" name="extra_report_data_needed" placeholder="Briefly describe the report or data you need."><?php echo ss_h($requestDraft['extra_report_data_needed']??''); ?></textarea></div></div>
    </section>

    <section class="ss-step" aria-labelledby="ss-h3">
      <div class="ss-sh"><span class="ss-sn" aria-hidden="true">3</span><h3 class="ss-stitle" id="ss-h3">Urgency and timing</h3></div>
      <div class="ss-label ss-mb" id="ss-impact-label">How is this affecting your work?</div>
      <div class="ss-impact-grid" role="radiogroup" aria-labelledby="ss-impact-label"><?php foreach($impactCards as $value=>[$impactTitle,$impactHint]): ?><div class="ss-impact"><input type="radio" name="impact" id="impact-<?php echo ss_h($value); ?>" value="<?php echo ss_h($value); ?>" <?php echo $value===$selImpact?'checked':''; ?>><label for="impact-<?php echo ss_h($value); ?>"><strong><?php echo ss_h($impactTitle); ?></strong><span class="ss-type-hint"><?php echo ss_h($impactHint); ?></span></label></div><?php endforeach; ?></div>
      <div class="ss-label ss-section-gap" id="ss-dates-label">When do you need this? <span class="ss-muted">Optional</span></div>
      <div class="ss-grid" role="group" aria-labelledby="ss-dates-label"><div class="ss-field"><label for="preferred-start">Preferred start</label><input class="ss-input" type="date" id="preferred-start" name="preferred_start_date" value="<?php echo ss_h($preferredStart); ?>"></div><div class="ss-field"><label for="preferred-end">Preferred end <span class="ss-muted">Optional</span></label><input class="ss-input" type="date" id="preferred-end" name="preferred_end_date" value="<?php echo ss_h($preferredEnd); ?>"></div></div>
      <div class="ss-help">Leave both empty if there is no specific date. One date means around that day. Add an end date for a range. This is a preference only. The calendar owner confirms the schedule.</div>
      <?php if($availability!==null): ?><div class="ss-avail" id="ss-avail" data-from="<?php echo ss_h($availFrom); ?>" data-items="<?php echo ss_h(json_encode($availability)); ?>" hidden><div class="ss-avail-head"><strong data-title aria-live="polite"></strong><button type="button" class="ss-btn" data-prev>Previous</button><button type="button" class="ss-btn" data-next>Next</button></div><div class="ss-avail-legend"><span class="ss-avail-tag busy">Scheduled</span><span class="ss-avail-tag req">Requested, not yet confirmed</span><span>No mark means free</span></div><div class="ss-avail-grid ss-avail-week" aria-hidden="true"><span>Mon</span><span>Tue</span><span>Wed</span><span>Thu</span><span>Fri</span><span>Sat</span><span>Sun</span></div><div class="ss-avail-grid" data-grid></div><p class="ss-help" data-note aria-live="polite">Click a day to set Preferred start, then a later day to set Preferred end.</p></div><?php endif; ?>
      <div class="ss-field ss-mt"><label for="preferred-note">Scheduling note <span class="ss-muted">Private, optional</span></label><textarea class="ss-textarea ss-short" id="preferred-note" name="preferred_date_note" maxlength="5000"><?php echo ss_h($preferredNote); ?></textarea></div>
    </section>

    <section class="ss-step" aria-labelledby="ss-h4">
      <div class="ss-sh"><span class="ss-sn" aria-hidden="true">4</span><h3 class="ss-stitle" id="ss-h4">Attachments <span class="ss-muted">Optional</span></h3></div>
      <div class="ss-drop" data-drop>
        <input id="support-attachments" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx" aria-describedby="attachments-help">
        <label for="support-attachments"><strong>Choose files</strong> or drop them here<span id="attachments-help">Up to 5 files: images, PDF, Word or Excel. 10 MB each.</span></label>
      </div>
      <div class="ss-ferr" data-file-error role="alert" hidden></div>
      <ul class="ss-file-list" data-file-list aria-live="polite"></ul>
    </section>

    <?php if ($currentPagePath!==''): ?><div class="ss-page-note">Current page captured automatically: <?php echo ss_h($requestDraft['page_path']??$currentPagePath); ?></div><?php endif; ?>
    <div class="ss-sticky-submit"><span class="ss-help ss-submit-help">If sending fails, your text and dates are kept. Select attachments again before retrying.</span><button class="sup-btn ss-btn primary" type="submit" data-submit-button>Submit Request</button></div>
  </form>
</section>
<?php /* ss-new-form:end */ ?>
<?php endif; ?>

<?php if ($mode === 'my'): ?>
<div class="ss-stats"><div class="ss-stat"><span>Open</span><strong><?php echo intval($userCounts['OPEN']??0); ?></strong></div><div class="ss-stat"><span>Waiting for Me</span><strong><?php echo intval($userCounts['WAITING']??0); ?></strong></div><div class="ss-stat"><span>Resolved</span><strong><?php echo intval($userCounts['RESOLVED']??0); ?></strong></div></div>
<section class="sup-card ss-card"><div class="ss-section-head"><div><h2>My Requests</h2><div class="ss-muted">Track your requests and reply when more information is needed.</div></div></div>
<div class="ss-table-wrap"><table class="ss-table"><thead><tr><th>Ticket</th><th>Type</th><th>Subject</th><th>Status</th><th>Submitted</th><th>Action</th></tr></thead><tbody>
<?php if(!$requestRows): ?><tr><td colspan="6"><div class="ss-empty"><strong>No support requests yet</strong>Need help or want something improved? <a href="system_support.php?mode=new">Submit a request.</a></div></td></tr><?php else: foreach($requestRows as $r): ?>
<tr><td><b><?php echo ss_h($r['ticket_no']); ?></b></td><td><?php echo ss_h(ss_label($types,$r['request_type'])); ?></td><td><?php echo ss_h($r['subject']); ?><?php if(!empty($r['for_department'])): ?><div class="ss-for-dept">For: <?php echo ss_h($r['for_department']); ?></div><?php endif; ?></td><td><?php echo ss_chip($r['status'],ss_status_action_label($r['status'])); ?></td><td><?php echo ss_h(ss_datetime($r['created_at'])); ?></td><td><a href="system_support.php?mode=detail&request_id=<?php echo intval($r['id']); ?>">Open</a></td></tr>
<?php endforeach; endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($mode === 'dashboard' && $isSupportOperator): ?>
<div class="ss-stats"><div class="ss-stat"><span>Needs Review</span><strong><?php echo intval($adminCounts['NEEDS_REVIEW']??0); ?></strong></div><div class="ss-stat"><span>In Progress</span><strong><?php echo intval($adminCounts['IN_PROGRESS']??0); ?></strong></div><div class="ss-stat"><span>Waiting for User</span><strong><?php echo intval($adminCounts['WAITING_FOR_USER']??0); ?></strong></div><div class="ss-stat"><span>Resolved</span><strong><?php echo intval($adminCounts['RESOLVED']??0); ?></strong></div></div>
<div data-ordesk-report-root data-report-context="<?php echo ss_h(json_encode(['module'=>'system_support'])); ?>" data-report-csrf="<?php echo ss_h(csrf_token()); ?>" data-dash-prefs="<?php echo ss_h(json_encode($dashPrefs ?: new stdClass())); ?>">
<?php foreach ($dashModels as $panelId => $panelModel): ?>
<section class="sup-card ss-card sd-panel" data-sd-panel="<?php echo ss_h($panelId); ?>" data-sd-model="<?php echo ss_h(json_encode($panelModel, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>" aria-labelledby="sd-title-<?php echo ss_h($panelId); ?>"><div class="ss-section-head"><div><h2 id="sd-title-<?php echo ss_h($panelId); ?>"><?php echo ss_h($panelModel['title']); ?></h2><div class="ss-muted"><?php echo ss_h($panelModel['sub']); ?></div></div></div>
<div data-sd-body><?php if (empty($panelModel['available'])): ?><div class="ss-empty"><strong>Data unavailable</strong>This panel could not be loaded. The queue below still works.</div><?php else: $shown = array_values(array_filter($panelModel['modes']['monthly'], fn($p) => !$p['future'])); ?><div class="ss-table-wrap"><table class="ss-table sd-values"><caption class="sc-sr-only">Period values for <?php echo ss_h($panelModel['title']); ?>, monthly</caption><thead><tr><th scope="col">Period</th><?php foreach ($panelModel['series'] as $series): ?><th scope="col"><?php echo ss_h($series['label']); ?></th><?php endforeach; ?><th scope="col">Total</th></tr></thead><tbody><?php foreach ($shown as $period): ?><tr><th scope="row"><?php echo ss_h($period['label']); ?></th><?php foreach ($panelModel['series'] as $series): ?><td><?php echo intval($period['values'][$series['key']] ?? 0); ?></td><?php endforeach; ?><td><?php echo intval(array_sum($period['values'])); ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></div></section>
<?php endforeach; ?>
</div>
<div class="ss-grid"><section class="sup-card ss-card"><h2>Support Queue</h2><div class="ss-muted">Shared queue for System Admin and MIS Support.</div><div class="ss-table-wrap ss-mt"><table class="ss-table"><thead><tr><th>Ticket</th><th>Requester</th><th>Subject</th><th>Status</th><th>Assigned To</th><th>Impact</th></tr></thead><tbody><?php foreach($requestRows as $r): ?><tr><td><a href="system_support.php?mode=detail&request_id=<?php echo intval($r['id']); ?>"><?php echo ss_h($r['ticket_no']); ?></a></td><td><?php echo ss_h($r['requester_name']?:$r['requester_email']); ?><div class="ss-userline"><?php echo ss_h($r['requester_department']?:$r['requester_branch']); ?></div></td><td><?php echo ss_h($r['subject']); ?><?php if(!empty($r['for_department'])): ?><div class="ss-for-dept">For: <?php echo ss_h($r['for_department']); ?></div><?php endif; ?></td><td><?php echo ss_chip($r['status'],ss_status_action_label($r['status'])); ?></td><td><?php echo ss_h($r['assigned_name']??'Unassigned'); ?></td><td><?php echo ss_h(ss_label($impacts,$r['impact'])); ?></td></tr><?php endforeach; ?></tbody></table></div><div class="ss-mt"><a class="sup-btn ss-btn light" href="system_support.php?mode=all">View All Requests</a></div></section>
<section class="sup-card ss-card"><h2>Feedback Snapshot</h2><div class="ss-muted">Simple ORDESK experience feedback.</div><div class="ss-grid ss-mt"><div><div class="ss-label">Average System Rating</div><div class="ss-feedback-stat"><?php echo number_format((float)($feedbackStats['avg_rating']??0),1); ?> / 5</div></div><div><div class="ss-label">Total Feedback</div><div class="ss-feedback-stat"><?php echo intval($feedbackStats['total']??0); ?></div></div><div><div class="ss-label">Low Ratings</div><div class="ss-feedback-stat"><?php echo intval($feedbackStats['low_ratings']??0); ?></div></div><div><div class="ss-label">Converted to Requests</div><div class="ss-feedback-stat"><?php echo intval($feedbackStats['converted']??0); ?></div></div></div><div class="ss-mt"><a class="sup-btn ss-btn light" href="system_support.php?mode=feedback">Open Feedback</a></div></section></div>
<?php endif; ?>

<?php if ($mode === 'all' && $isSupportOperator): ?>
<section class="sup-card ss-card"><div class="ss-section-head"><div><h2>Search & Filters</h2><div class="ss-muted">Filter the support queue without changing ticket data.</div></div></div><form method="get"><input type="hidden" name="mode" value="all"><div class="ss-filter-grid">
<div class="ss-field"><label>Search</label><input class="ss-input" name="search" value="<?php echo ss_h($filters['search']??''); ?>" placeholder="Ticket, subject, requester"></div>
<div class="ss-field"><label>Request Type</label><select class="ss-select" name="request_type"><option value="">All Types</option><?php foreach($types as $v=>$l): ?><option value="<?php echo ss_h($v); ?>" <?php echo ($filters['request_type']??'')===$v?'selected':''; ?>><?php echo ss_h($l); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>Module</label><select class="ss-select" name="module_area"><option value="">All Modules</option><?php foreach($moduleOptions as $m): ?><option value="<?php echo ss_h($m); ?>" <?php echo ($filters['module_area']??'')===$m?'selected':''; ?>><?php echo ss_h($m); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>Status</label><select class="ss-select" name="status"><option value="">All Statuses</option><?php foreach($statuses as $v=>$l): ?><option value="<?php echo ss_h($v); ?>" <?php echo ($filters['status']??'')===$v?'selected':''; ?>><?php echo ss_h($l); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>Department</label><select class="ss-select" name="department"><option value="">All Departments</option><?php foreach($departments as $v): ?><option value="<?php echo ss_h($v); ?>" <?php echo ($filters['department']??'')===$v?'selected':''; ?>><?php echo ss_h($v); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>Branch</label><select class="ss-select" name="branch"><option value="">All Branches</option><?php foreach($branches as $v): ?><option value="<?php echo ss_h($v); ?>" <?php echo ($filters['branch']??'')===$v?'selected':''; ?>><?php echo ss_h($v); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>User</label><select class="ss-select" name="user_id"><option value="">All Users</option><?php foreach($allUsers as $u): ?><option value="<?php echo intval($u['id']); ?>" <?php echo intval($filters['user_id']??0)===intval($u['id'])?'selected':''; ?>><?php echo ss_h($u['full_name']?:$u['email']); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>Impact</label><select class="ss-select" name="impact"><option value="">All Impact</option><?php foreach($impacts as $v=>$l): ?><option value="<?php echo ss_h($v); ?>" <?php echo ($filters['impact']??'')===$v?'selected':''; ?>><?php echo ss_h($l); ?></option><?php endforeach; ?></select></div>
<div class="ss-field"><label>Date From</label><input class="ss-input" type="date" name="date_from" value="<?php echo ss_h($filters['date_from']??''); ?>"></div><div class="ss-field"><label>Date To</label><input class="ss-input" type="date" name="date_to" value="<?php echo ss_h($filters['date_to']??''); ?>"></div>
</div><div class="ss-actions ss-mt"><button class="sup-btn ss-btn primary" type="submit">Apply Filters</button><a class="sup-btn ss-btn light" href="system_support.php?mode=all">Reset</a></div></form></section>
<section class="sup-card ss-card"><div class="ss-section-head"><div><h2>All Requests</h2><div class="ss-muted"><?php echo count($requestRows); ?> request(s) shown.</div></div></div><div class="ss-table-wrap"><table class="ss-table"><thead><tr><th>Ticket</th><th>Requester</th><th>Type / Module</th><th>Subject</th><th>Status</th><th>Assigned To</th><th>Impact</th><th>Updated</th></tr></thead><tbody><?php if(!$requestRows): ?><tr><td colspan="8"><div class="ss-empty">No requests match the current filters.</div></td></tr><?php else: foreach($requestRows as $r): ?><tr><td><a href="system_support.php?mode=detail&request_id=<?php echo intval($r['id']); ?>"><?php echo ss_h($r['ticket_no']); ?></a></td><td><?php echo ss_h($r['requester_name']?:$r['requester_email']); ?><div class="ss-userline"><?php echo ss_h(trim(($r['requester_department']?:'') . ' ' . ($r['requester_branch']?:''))); ?></div></td><td><?php echo ss_h(ss_label($types,$r['request_type'])); ?><div class="ss-userline"><?php echo ss_h($r['module_area']); ?></div></td><td><?php echo ss_h($r['subject']); ?><?php if(!empty($r['for_department'])): ?><div class="ss-for-dept">For: <?php echo ss_h($r['for_department']); ?></div><?php endif; ?></td><td><?php echo ss_chip($r['status'],ss_status_action_label($r['status'])); ?></td><td><?php echo ss_h($r['assigned_name']??'Unassigned'); ?></td><td><?php echo ss_h(ss_label($impacts,$r['impact'])); ?></td><td><?php echo ss_h(ss_datetime($r['updated_at'])); ?></td></tr><?php endforeach; endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($mode === 'feedback'): ?>
<?php if (!$isSupportOperator): ?>
<section class="sup-card ss-card"><div class="ss-distinction"><div><b>Something is broken or needs action</b><span class="ss-muted">Use a New System Support Request so the Support Team can follow up and track the work.</span><div class="ss-mt"><a class="sup-btn ss-btn light" href="system_support.php?mode=new">New Request</a></div></div><div><b>Want to share an idea or opinion?</b><span class="ss-muted">Use Feedback & Suggestions. It does not automatically become a development ticket.</span></div></div></section>
<section class="sup-card ss-card"><h2>Feedback & Suggestions</h2><div class="ss-muted">Share what would make ORDESK better. This usually takes less than one minute.</div><form method="post" enctype="multipart/form-data" data-support-submit class="ss-mt"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="submit_feedback"><input type="hidden" name="submission_token" value="<?php echo ss_h($feedbackToken); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=feedback"><input type="hidden" name="page_path" value="<?php echo ss_h($currentPagePath); ?>">
<div class="ss-field"><label>How would you rate your ORDESK experience?</label><div class="ss-rating"><?php for($i=5;$i>=1;$i--): ?><input id="sys-rating-<?php echo $i; ?>" type="radio" name="rating" value="<?php echo $i; ?>" <?php echo $i===5?'checked':''; ?>><label for="sys-rating-<?php echo $i; ?>" title="<?php echo $i; ?> stars">★</label><?php endfor; ?></div></div>
<div class="ss-grid ss-mt"><div class="ss-field"><label>What would you like to share?</label><select class="ss-select" name="category" required><?php foreach($feedbackCategories as $v=>$l): ?><option value="<?php echo ss_h($v); ?>"><?php echo ss_h($l); ?></option><?php endforeach; ?></select></div><div class="ss-field"><label>Module <span class="ss-muted">Optional</span></label><input class="ss-input" name="module_area" list="support-modules-feedback" value="<?php echo ss_h($currentModule==='Other'?'':$currentModule); ?>"><datalist id="support-modules-feedback"><?php foreach($moduleOptions as $m): ?><option value="<?php echo ss_h($m); ?>"><?php endforeach; ?></datalist></div></div>
<div class="ss-field ss-mt"><label>Feedback</label><textarea class="ss-textarea" name="feedback_text" required placeholder="Tell us what would make ORDESK better."></textarea></div><div class="ss-field ss-mt"><label>Attachment <span class="ss-muted">Optional</span></label><input class="ss-file-input" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div><div class="ss-sticky-submit"><button class="sup-btn ss-btn primary" type="submit" data-submit-button>Submit Feedback</button></div></form></section>
<section class="sup-card ss-card"><h3>Your Recent Feedback</h3><?php if(!$feedbackRows): ?><div class="ss-empty"><strong>No feedback submitted yet</strong>Your ideas are always welcome.</div><?php else: ?><div class="ss-feedback-grid ss-mt"><?php foreach($feedbackRows as $f): ?><article class="ss-feedback-card"><div class="top"><span class="ss-stars"><?php echo str_repeat('★',intval($f['rating'])); ?></span><small><?php echo ss_h(ss_datetime($f['created_at'])); ?></small></div><b><?php echo ss_h(ss_label($feedbackCategories,$f['category'])); ?></b><p><?php echo ss_h($f['feedback_text']); ?></p><?php if(!empty($f['converted_ticket_no'])): ?><span class="ss-pill info">Converted: <?php echo ss_h($f['converted_ticket_no']); ?></span><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section>
<?php else: ?>
<div class="ss-stats"><div class="ss-stat"><span>Average System Rating</span><strong><?php echo number_format((float)($feedbackStats['avg_rating']??0),1); ?></strong></div><div class="ss-stat"><span>Total Feedback</span><strong><?php echo intval($feedbackStats['total']??0); ?></strong></div><div class="ss-stat"><span>UI / UX Feedback</span><strong><?php echo intval($feedbackStats['ui_ux']??0); ?></strong></div><div class="ss-stat"><span>Feature Ideas</span><strong><?php echo intval($feedbackStats['feature_ideas']??0); ?></strong></div><div class="ss-stat"><span>Workflow Suggestions</span><strong><?php echo intval($feedbackStats['workflow']??0); ?></strong></div><div class="ss-stat"><span>Low Ratings</span><strong><?php echo intval($feedbackStats['low_ratings']??0); ?></strong></div><div class="ss-stat"><span>Converted to Requests</span><strong><?php echo intval($feedbackStats['converted']??0); ?></strong></div></div>
<section class="sup-card ss-card"><h2>Feedback & Suggestions</h2><div class="ss-muted">Review user experience feedback. System Admin can convert useful items into tracked support requests.</div><?php if(!$feedbackRows): ?><div class="ss-empty">No feedback submitted yet.</div><?php else: ?><div class="ss-feedback-grid ss-mt"><?php foreach($feedbackRows as $f): $fa=($feedbackAttachments[intval($f['id'])]??[]); ?><article class="ss-feedback-card"><div class="top"><span class="ss-stars"><?php echo str_repeat('★',intval($f['rating'])); ?></span><small><?php echo ss_h(ss_datetime($f['created_at'])); ?></small></div><b><?php echo ss_h(ss_label($feedbackCategories,$f['category'])); ?></b><div class="ss-userline"><?php echo ss_h($f['full_name']?:$f['email']); ?><?php echo !empty($f['module_area'])?' · '.ss_h($f['module_area']):''; ?></div><p><?php echo ss_h($f['feedback_text']); ?></p><?php if($fa): ?><div class="ss-attachment-list"><?php foreach($fa as $a): ?><a class="ss-file" href="system_support_file.php?id=<?php echo intval($a['id']); ?>" target="_blank"><?php echo ss_h($a['original_name']); ?></a><?php endforeach; ?></div><?php endif; ?><div class="ss-mt"><?php if(intval($f['converted_request_id'])>0): ?><a class="sup-btn ss-btn light" href="system_support.php?mode=detail&request_id=<?php echo intval($f['converted_request_id']); ?>">Open <?php echo ss_h($f['converted_ticket_no']); ?></a><?php elseif($isAdmin): ?><form method="post" class="ss-inline-form"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="convert_feedback"><input type="hidden" name="submission_token" value="<?php echo ss_h(ss_new_form_token('convert_'.intval($f['id']))); ?>"><details><summary>Review conversion fields</summary><label>Subject<input class="ss-input" name="subject" minlength="4" maxlength="180" required value="<?php echo ss_h(mb_substr($f['feedback_text']??$r['feedback_text']??'',0,180)); ?>"></label><label>Description<textarea class="ss-textarea" name="description" minlength="5" required><?php echo ss_h($f['feedback_text']??$r['feedback_text']??''); ?></textarea></label><label>Request type<select name="request_type"><?php foreach($types as $type=>$label): ?><option value="<?php echo ss_h($type); ?>"><?php echo ss_h($label); ?></option><?php endforeach; ?></select></label><input type="hidden" name="impact" value="NORMAL"><input type="hidden" name="module_area" value="Other"></details><input type="hidden" name="feedback_id" value="<?php echo intval($f['id']); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=feedback"><button class="sup-btn ss-btn primary" type="submit">Convert to Support Request</button></form><?php else: ?><span class="ss-muted">System Admin can convert this feedback into a tracked request.</span><?php endif; ?></div></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
<?php endif; ?>

<?php if ($mode === 'detail' && $request): ?>
<div class="ss-admin-layout">
<div>
<section class="sup-card ss-card"><div class="ss-request-top"><div><div class="ss-summary-row"><?php echo ss_chip($request['status'],ss_status_action_label($request['status'])); ?><span class="ss-pill neutral"><?php echo ss_h(ss_label($types,$request['request_type'])); ?></span><span class="ss-pill neutral"><?php echo ss_h(ss_label($impacts,$request['impact'])); ?></span></div><h2 class="ss-mt"><?php echo ss_h($request['subject']); ?></h2><ol class="ss-stepper" aria-label="Request progress"><?php foreach(ss_steps($request['status']) as [$stepLabel,$stepState]): ?><li class="<?php echo ss_h($stepState); ?>" <?php echo in_array($stepState,['current','branch'],true)?'aria-current="step"':''; ?>><?php echo ss_h($stepLabel); ?></li><?php endforeach; ?></ol></div><?php if(!$isSupportOperator): ?><a class="sup-btn ss-btn light" href="system_support.php?mode=my">Back to My Requests</a><?php else: ?><a class="sup-btn ss-btn light" href="system_support.php?mode=all">Back to All Requests</a><?php endif; ?></div>
<div class="ss-info-grid"><div class="ss-info"><span>Requested By</span><b><?php echo ss_h($request['requester_name']?:$request['requester_email']); ?></b><?php if(!empty($request['for_department'])): ?><div class="ss-for-dept">For: <?php echo ss_h($request['for_department']); ?> &middot; filed by <?php echo ss_h($request['requester_name']?:$request['requester_email']); ?></div><?php endif; ?></div><div class="ss-info"><span>Department / Branch</span><b><?php echo ss_h($request['requester_department']?:($request['requester_branch']?:'-')); ?></b></div><div class="ss-info"><span>Module</span><b><?php echo ss_h($request['module_area']); ?></b></div><div class="ss-info"><span>Submitted</span><b><?php echo ss_h(ss_datetime($request['created_at'])); ?></b></div><?php if($isSupportOperator): ?><div class="ss-info"><span>Assigned To</span><b><?php echo ss_h($request['assigned_name']??'Shared Queue / Unassigned'); ?></b></div><?php endif; ?></div>
<div class="ss-desc"><?php echo ss_h($request['description']); ?></div>
<?php if(!empty($request['extra_when_happened'])): ?><div class="ss-note ss-mt"><b>When this happened:</b> <?php echo ss_h($request['extra_when_happened']); ?></div><?php endif; ?>
<?php if(!empty($request['extra_permission_needed'])): ?><div class="ss-note ss-mt"><b>Access needed:</b><br><?php echo nl2br(ss_h($request['extra_permission_needed'])); ?></div><?php endif; ?>
<?php if(!empty($request['extra_report_data_needed'])): ?><div class="ss-note ss-mt"><b>Report / data needed:</b><br><?php echo nl2br(ss_h($request['extra_report_data_needed'])); ?></div><?php endif; ?>
<?php if(!empty($request['page_path'])): ?><div class="ss-page-note">Captured page: <?php echo ss_h($request['page_path']); ?></div><?php endif; ?>
<?php if($requestAttachments): ?><div class="ss-attachment-list"><?php foreach($requestAttachments as $a): ?><a class="ss-file" href="system_support_file.php?id=<?php echo intval($a['id']); ?>" target="_blank"><?php echo ss_h($a['original_name']); ?></a><?php endforeach; ?></div><?php endif; ?>
</section>

<?php if(!$isSupportOperator && strtoupper($request['status'])==='RESOLVED'): ?><section class="sup-card ss-card"><h3>Was your request resolved?</h3><div class="ss-muted">Please confirm before the request is permanently closed.</div><div class="ss-choice ss-mt"><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="resolution"><label for="resolution-reason">Reason if still an issue</label><textarea class="ss-textarea" id="resolution-reason" name="reason" maxlength="5000"></textarea><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="resolution_action" value="confirm"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><button class="sup-btn ss-btn green" type="submit">Confirm Resolved</button></form><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="resolution"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="resolution_action" value="reopen"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><button class="sup-btn ss-btn danger" type="submit">Still Having an Issue</button></form></div></section><?php endif; ?>

<section class="sup-card ss-card" id="conversation"><div class="ss-section-head"><div><h3>Conversation</h3><div class="ss-muted">Reply here instead of creating another request.</div></div></div><div class="ss-thread"><p class="ss-muted">Request submitted; original description is above.</p><?php foreach($messages as $m): ?><div class="ss-message <?php echo ss_user_record_is_support_operator(['role'=>$m['sender_role']??'','department'=>$m['sender_department']??''])?'admin':''; ?> <?php echo intval($m['is_internal'])===1?'internal':''; ?> <?php echo intval($m['sender_user_id']??0)===$userId?'mine':''; ?>"><div class="ss-message-head"><b><?php echo ss_h($m['sender_name']?:'User'); ?><?php echo intval($m['is_internal'])===1?' · Internal':''; ?></b><span><?php echo ss_h(ss_datetime($m['created_at'])); ?></span></div><div class="ss-message-body"><?php echo ss_h($m['message_text']); ?></div><?php if(!empty($messageAttachments[intval($m['id'])])): ?><div class="ss-attachment-list"><?php foreach($messageAttachments[intval($m['id'])] as $a): ?><a class="ss-file" href="system_support_file.php?id=<?php echo intval($a['id']); ?>" target="_blank"><?php echo ss_h($a['original_name']); ?></a><?php endforeach; ?></div><?php endif; ?></div><?php endforeach; ?></div>
<?php if(!in_array(strtoupper((string)$request['status']),['CLOSED','REJECTED'],true)): ?><form method="post" enctype="multipart/form-data" data-support-submit class="ss-mt"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="reply"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="submission_token" value="<?php echo ss_h($replyToken); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><div class="ss-field"><label>Reply</label><textarea class="ss-textarea" name="message_text" required placeholder="Write a short reply..."></textarea></div><div class="ss-grid ss-mt"><div class="ss-field"><label>Attachment <span class="ss-muted">Optional</span></label><input class="ss-file-input" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div><div class="ss-actions ss-end"><button class="sup-btn ss-btn primary" type="submit" data-submit-button>Send Reply</button></div></div></form><?php endif; ?>
</section>

<?php if(intval($request['requester_user_id'])===$userId && $request['status']==='CLOSED'): ?><section class="sup-card ss-card"><h3>Rate your support experience</h3><div class="ss-muted">This measures System Support, not your overall ORDESK rating.</div><form method="post" class="ss-mt"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="support_rating"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><div class="ss-grid"><div class="ss-field"><label>Support Rating</label><select class="ss-select" name="rating" required><?php for($i=5;$i>=1;$i--): ?><option value="<?php echo $i; ?>" <?php echo $ratingRow&&intval($ratingRow['rating'])===$i?'selected':''; ?>><?php echo $i; ?> star<?php echo $i>1?'s':''; ?></option><?php endfor; ?></select></div></div><div class="ss-field ss-mt"><label>Additional Feedback <span class="ss-muted">Optional</span></label><textarea class="ss-textarea" name="additional_feedback" placeholder="Anything else you want the Support Team to know?"><?php echo ss_h($ratingRow['additional_feedback']??''); ?></textarea></div><div class="ss-actions ss-mt"><button class="sup-btn ss-btn light" type="submit">Save Rating</button></div></form></section><?php endif; ?>
</div>

<aside class="ss-aside">
<section class="sup-card ss-card"><h3>Support dates</h3><p>Requested: <?php echo ss_h(($request['preferred_start_date']??'')? $request['preferred_start_date'].' to '.$request['preferred_end_date']:'No preferred dates'); ?></p><?php $confirmed=sc_confirmed($conn,(int)$request['id']); ?><p>Confirmed: <?php echo ss_h($confirmed?$confirmed['start_date'].' to '.$confirmed['end_date']:'Not confirmed'); ?></p><?php if(!empty($request['preferred_date_note'])): ?><p><?php echo nl2br(ss_h($request['preferred_date_note'])); ?></p><?php endif; ?></section>
<?php if($request['status']==='CLOSED' && (intval($request['requester_user_id'])===$userId||$isSupportOperator)): ?><section class="sup-card ss-card"><h3>Same issue again?</h3><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="reopen_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><label for="reopen-reason">Reason for reopening</label><textarea class="ss-textarea" id="reopen-reason" name="reason" required maxlength="5000"></textarea><button class="sup-btn ss-btn light">Reopen this request</button></form></section><?php endif; ?>
<?php if($isSupportOperator): ?><section class="sup-card ss-card"><h3>Support Team Actions</h3><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="support_update"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><div class="ss-field"><label for="assigned">Assigned to</label><select class="ss-select" id="assigned" name="assigned_to_user_id"><option value="0">Shared Queue / Unassigned</option><?php foreach($supportOperators as $op): ?><option value="<?php echo intval($op['id']); ?>" <?php echo intval($request['assigned_to_user_id'])===intval($op['id'])?'selected':''; ?>><?php echo ss_h($op['full_name']?:$op['email']); ?></option><?php endforeach; ?></select></div><div class="ss-field"><label for="operator-status">Status</label><select class="ss-select" id="operator-status" name="status"><?php foreach($statuses as $v=>$label): if(!ss_transition_allowed($request['status'],$v))continue; ?><option value="<?php echo ss_h($v); ?>" <?php echo $request['status']===$v?'selected':''; ?>><?php echo ss_h($label); ?></option><?php endforeach; ?></select></div><label for="status-note">Public status note / reason</label><textarea class="ss-textarea" id="status-note" name="status_note" maxlength="5000"></textarea><label for="priority">Internal priority</label><select class="ss-select" id="priority" name="internal_priority"><?php foreach($priorities as $v=>$label): ?><option value="<?php echo ss_h($v); ?>" <?php echo $request['internal_priority']===$v?'selected':''; ?>><?php echo ss_h($label); ?></option><?php endforeach; ?></select><label for="internal-note">Internal note</label><textarea class="ss-textarea" id="internal-note" name="internal_note" maxlength="5000"><?php echo ss_h($request['internal_note']); ?></textarea><button class="sup-btn ss-btn primary" type="submit">Save support update</button></form><p><a href="support_calendar.php?ticket=<?php echo intval($request['id']); ?>">Review calendar allocation</a></p></section><?php endif; ?>
<section class="sup-card ss-card"><h3>Activity History</h3><div class="ss-history ss-mt"><?php foreach($history as $h): ?><div class="ss-history-row"><span class="ss-history-dot"></span><div><b><?php echo ss_h(ss_history_label($h)); ?></b><small><?php echo ss_h($h['actor_name']?:'System'); ?> · <?php echo ss_h(ss_datetime($h['created_at'])); ?></small><?php if(!empty($h['note']) && $h['note'][0]!=='{'): ?><small><?php echo ss_h($h['note']); ?></small><?php endif; ?></div></div><?php endforeach; ?></div></section>
</aside>
</div>
<?php endif; ?>

</div>
</main>
<?php $total=$mode==='feedback'?($feedbackTotal??0):($GLOBALS['ss_list_total']??0);$current=$mode==='feedback'?($feedbackPage??1):($GLOBALS['ss_list_page']??1); if($total>25): ?><nav class="ss-main" aria-label="Support list pages"><span><?php echo intval($total); ?> records</span><?php for($p=max(1,$current-2);$p<=min((int)ceil($total/25),$current+2);$p++): $query=$_GET;$query['list_page']=$p; ?><a class="ss-tab" <?php echo $p===$current?'aria-current="page"':''; ?> href="?<?php echo ss_h(http_build_query($query)); ?>"><?php echo $p; ?></a><?php endfor; ?></nav><?php endif; ?>
<script>
const supportDraft=<?php echo json_encode($savedDraft,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
if(supportDraft){document.querySelectorAll('form[method="post"]').forEach(form=>{if(form.querySelector('[name="action"]')?.value!==supportDraft.action)return;if(supportDraft.fields.request_id&&form.querySelector('[name="request_id"]')?.value!==supportDraft.fields.request_id)return;if(supportDraft.fields.feedback_id&&form.querySelector('[name="feedback_id"]')?.value!==supportDraft.fields.feedback_id)return;for(const [key,value] of Object.entries(supportDraft.fields)){const matches=[...form.querySelectorAll('[name]')].filter(el=>el.name===key);const el=matches.at(-1);if(!el||el.type==='file')continue;if(el.type==='checkbox'){el.checked=value!=='';continue;}if(el.type==='radio'){for(const radio of matches)radio.checked=radio.value===value;}else el.value=value;}});}
window.addEventListener('pageshow',()=>document.querySelectorAll('[data-submit-button]').forEach(b=>{b.disabled=false;if(b.dataset.original)b.textContent=b.dataset.original;}));
/* V2.818 availability mini calendar: click a day to fill Preferred start / end. */
(function(){
  const box=document.getElementById('ss-avail');if(!box)return;
  const s=document.getElementById('preferred-start'),e=document.getElementById('preferred-end'),grid=box.querySelector('[data-grid]'),prev=box.querySelector('[data-prev]'),next=box.querySelector('[data-next]');
  const items=JSON.parse(box.dataset.items),pad=n=>String(n).padStart(2,'0'),iso=d=>d.getFullYear()+'-'+pad(d.getMonth()+1)+'-'+pad(d.getDate());
  const at=v=>new Date(v+'T00:00:00'),first=at(box.dataset.from),today=iso(new Date()),label=x=>x.k==='busy'?x.t:'Requested: '+x.t;
  let offset=0;
  if(s.value){const d=at(s.value),o=(d.getFullYear()-first.getFullYear())*12+d.getMonth()-first.getMonth();if(o>0&&o<6)offset=o;}
  function draw(){
    const m=new Date(first.getFullYear(),first.getMonth()+offset,1),days=new Date(m.getFullYear(),m.getMonth()+1,0).getDate();
    box.querySelector('[data-title]').textContent=m.toLocaleDateString('en-US',{month:'long',year:'numeric'});
    prev.disabled=offset===0;next.disabled=offset===5;grid.textContent='';
    for(let i=(m.getDay()+6)%7;i>0;i--)grid.appendChild(document.createElement('span'));
    for(let n=1;n<=days;n++){
      const day=iso(new Date(m.getFullYear(),m.getMonth(),n)),hits=items.filter(x=>x.s<=day&&x.e>=day),b=document.createElement('button'),on=!!s.value&&day>=s.value&&day<=(e.value||s.value);
      b.type='button';b.className='ss-avail-day'+(on?' sel':'')+(day===today?' today':'');b.dataset.day=day;b.disabled=day<today;b.setAttribute('aria-pressed',on?'true':'false');
      b.setAttribute('aria-label',at(day).toLocaleDateString('en-US',{day:'numeric',month:'long',year:'numeric'})+' - '+(hits.length?hits.map(label).join(', '):'Free'));
      const num=document.createElement('b');num.textContent=n;b.appendChild(num);
      hits.slice(0,2).forEach(x=>{const t=document.createElement('span');t.className='ss-avail-tag '+x.k;t.textContent=x.t;b.appendChild(t);});
      if(hits.length>2){const more=document.createElement('span');more.className='ss-avail-more';more.textContent='+'+(hits.length-2)+' more';b.appendChild(more);}
      grid.appendChild(b);
    }
  }
  prev.addEventListener('click',()=>{offset--;draw();});next.addEventListener('click',()=>{offset++;draw();});
  grid.addEventListener('click',ev=>{
    const b=ev.target.closest('button[data-day]');if(!b)return;const d=b.dataset.day;
    box.querySelector('[data-note]').textContent=b.getAttribute('aria-label');
    if(!s.value||e.value||d<s.value){s.value=d;e.value='';}else e.value=d;
    [s,e].forEach(i=>i.dispatchEvent(new Event('change',{bubbles:true})));
    grid.querySelector('[data-day="'+d+'"]').focus();
  });
  [s,e].forEach(i=>i.addEventListener('change',draw));
  box.hidden=false;draw();
})();

(function(){
  const typeInputs=[...document.querySelectorAll('input[name="request_type"]')];
  function syncExtras(){const selected=(typeInputs.find(i=>i.checked)||{}).value||'';document.querySelectorAll('.ss-extra[data-extra]').forEach(el=>{el.hidden=el.dataset.extra!==selected;});}
  typeInputs.forEach(i=>i.addEventListener('change',syncExtras)); syncExtras();
  document.querySelectorAll('form[data-support-submit]').forEach(form=>{if(form.hasAttribute('data-ss-form'))return;form.addEventListener('submit',()=>{const btn=form.querySelector('[data-submit-button]');if(btn){btn.disabled=true;btn.dataset.original=btn.textContent;btn.textContent='Submitting...';}});});
})();
</script>
<script>
/* ss-form-script:start */
/*ss-form-logic:start*/
const SS_EXT=['jpg','jpeg','png','webp','pdf','doc','docx','xls','xlsx'];
function ssFormErrors(v){
  const e=[];
  if((v.subject||'').trim().length<4)e.push({field:'subject',message:'Enter a short subject (at least 4 characters).'});
  if((v.description||'').trim().length<5)e.push({field:'description',message:'Briefly describe what you need (at least 5 characters).'});
  if(v.start&&v.end&&v.end<v.start)e.push({field:'preferred-end',message:'The preferred end date cannot be before the start date.'});
  if(v.scheduleOn){
    if(!v.sStart)e.push({field:'sched-start',message:'Choose the start date of the schedule.'});
    if(v.sStart&&v.sEnd&&v.sEnd<v.sStart)e.push({field:'sched-end',message:'The schedule cannot end before it starts.'});
    if(!(v.sTitle||'').trim())e.push({field:'sched-title',message:'Enter the calendar title the department will see.'});
  }
  return e;
}
function ssFileSize(bytes){
  if(bytes<1024)return bytes+' B';
  if(bytes<1048576)return Math.round(bytes/1024)+' KB';
  return (bytes/1048576).toFixed(1)+' MB';
}
function ssFileProblem(files){
  if(files.length>5)return 'Attach no more than 5 files.';
  for(const f of files){
    const ext=(String(f.name).split('.').pop()||'').toLowerCase();
    if(!SS_EXT.includes(ext))return '"'+f.name+'" is not an allowed file type. Use images, PDF, Word or Excel files.';
    if(f.size>10*1024*1024)return '"'+f.name+'" is larger than 10 MB.';
  }
  return '';
}
function ssPreviewLine(dept,title,start,end){
  if(!dept||!title||!start)return 'Choose a department, a title and a start date to see what the department will see.';
  return dept+' will see: "'+title+'", '+(end&&end!==start?start+' to '+end:start)+'.';
}
/*ss-form-logic:end*/
(function(){
  const form=document.querySelector('form[data-ss-form]');if(!form)return;
  const $=sel=>form.querySelector(sel);
  const val=id=>{const el=document.getElementById(id);return el&&!el.disabled?el.value:'';};
  form.noValidate=true; // our own inline messages replace the browser bubbles; the server still validates everything
  // Request type: placeholder + "Helpful to include" follow the chosen card.
  const subject=document.getElementById('subject'),helpText=$('[data-help-text]');
  function syncType(){const t=form.querySelector('input[name="request_type"]:checked');if(!t)return;if(subject)subject.placeholder=t.dataset.subjectPh||'';if(helpText)helpText.textContent=t.dataset.help||'';}
  form.querySelectorAll('input[name="request_type"]').forEach(i=>i.addEventListener('change',syncType));syncType();
  // Module request: the subject follows the chosen module until the user writes their own.
  const moduleSelect=document.getElementById('module_area');
  if(subject&&moduleSelect&&'moduleRequest' in subject.dataset)moduleSelect.addEventListener('change',()=>{if(subject.value.startsWith('Module request: '))subject.value='Module request: '+moduleSelect.value;});
  // Operator panel: department box and schedule fields are disabled while hidden so they are never posted.
  const box=$('[data-dept-box]'),toggle=$('[data-sched-toggle]'),fields=$('[data-sched-fields]'),preview=$('[data-sched-preview]');
  function setDisabled(root,off){if(root)root.querySelectorAll('input,select,textarea').forEach(el=>{el.disabled=off;});}
  function syncSchedule(){
    if(!fields)return;const on=!!(toggle&&toggle.checked&&box&&!box.hidden);fields.hidden=!on;setDisabled(fields,!on);
    if(on){const t=document.getElementById('sched-title'),s=document.getElementById('sched-start');if(t&&!t.value&&subject)t.value=subject.value.trim();const ps=document.getElementById('preferred-start');if(s&&!s.value&&ps&&ps.value)s.value=ps.value;}
    if(preview){const d=document.getElementById('for-department');preview.textContent=on?ssPreviewLine(d?d.value:'',val('sched-title').trim(),val('sched-start'),val('sched-end')):'';}
  }
  function syncFiling(){
    if(!box)return;const dept=form.querySelector('input[name="filing_for"]:checked');const on=!!dept&&dept.value==='department';
    box.hidden=!on;if(toggle)toggle.disabled=!on;const d=document.getElementById('for-department');if(d)d.disabled=!on;syncSchedule();
  }
  form.querySelectorAll('input[name="filing_for"]').forEach(i=>i.addEventListener('change',syncFiling));
  if(toggle)toggle.addEventListener('change',syncSchedule);
  ['for-department','sched-title','sched-start','sched-end'].forEach(id=>{const el=document.getElementById(id);if(el)el.addEventListener('input',syncSchedule);});
  syncFiling();
  // Attachments: styled drop area over the real file input; list with Remove; same limits as the server.
  const input=document.getElementById('support-attachments'),list=$('[data-file-list]'),fileErr=$('[data-file-error]'),drop=$('[data-drop]');
  function renderFiles(){
    if(!list||!input)return;list.replaceChildren();
    [...input.files].forEach((f,i)=>{
      const li=document.createElement('li'),name=document.createElement('span'),size=document.createElement('span'),btn=document.createElement('button');
      name.className='ss-file-name';name.textContent=f.name;size.className='ss-file-size';size.textContent=ssFileSize(f.size);
      btn.type='button';btn.className='sup-btn ss-btn light';btn.textContent='Remove';btn.setAttribute('aria-label','Remove '+f.name);
      btn.addEventListener('click',()=>{try{const dt=new DataTransfer();[...input.files].forEach((x,j)=>{if(j!==i)dt.items.add(x);});input.files=dt.files;}catch(e){input.value='';}renderFiles();});
      const left=document.createElement('span');left.className='ss-file-meta';left.append(name,document.createTextNode(' '),size);li.append(left,btn);list.append(li);
    });
  }
  function checkFiles(){
    const problem=input?ssFileProblem([...input.files]):'';
    if(fileErr){fileErr.textContent=problem;fileErr.hidden=problem==='';}
    if(problem&&input)input.value='';
    renderFiles();
  }
  if(input){input.addEventListener('change',checkFiles);}
  if(drop&&input){
    ['dragenter','dragover'].forEach(ev=>drop.addEventListener(ev,e=>{e.preventDefault();drop.classList.add('is-over');}));
    ['dragleave','drop'].forEach(ev=>drop.addEventListener(ev,()=>drop.classList.remove('is-over')));
  }
  // Inline errors: one message per field, tied with aria-describedby, plus a focused summary that links to each field.
  const summary=document.getElementById('ss-client-errors');
  function fieldError(id,message){
    const el=document.getElementById(id);if(!el)return;let err=document.getElementById(id+'-err');
    if(!message){if(err)err.hidden=true;el.removeAttribute('aria-invalid');return;}
    if(!err){err=document.createElement('div');err.id=id+'-err';err.className='ss-ferr';el.insertAdjacentElement('afterend',err);const d=(el.getAttribute('aria-describedby')||'').split(' ').filter(Boolean);d.push(err.id);el.setAttribute('aria-describedby',d.join(' '));}
    err.textContent=message;err.hidden=false;el.setAttribute('aria-invalid','true');
  }
  ['subject','description','preferred-end','sched-start','sched-end','sched-title'].forEach(id=>{const el=document.getElementById(id);if(el)el.addEventListener('input',()=>fieldError(id,''));});
  form.addEventListener('submit',e=>{
    const on=!!(toggle&&toggle.checked&&!toggle.disabled);
    const errors=ssFormErrors({subject:val('subject'),description:val('description'),start:val('preferred-start'),end:val('preferred-end'),scheduleOn:on,sStart:val('sched-start'),sEnd:val('sched-end'),sTitle:val('sched-title')});
    ['subject','description','preferred-end','sched-start','sched-end','sched-title'].forEach(id=>fieldError(id,''));
    if(errors.length){
      e.preventDefault();errors.forEach(x=>fieldError(x.field,x.message));
      if(summary){
        summary.replaceChildren();const h=document.createElement('strong'),ul=document.createElement('ul');h.textContent='Please fix '+(errors.length===1?'this field':'these fields')+' to continue.';
        errors.forEach(x=>{const li=document.createElement('li'),a=document.createElement('a');a.href='#'+x.field;a.textContent=x.message;a.addEventListener('click',ev=>{ev.preventDefault();const t=document.getElementById(x.field);if(t)t.focus();});li.append(a);ul.append(li);});
        summary.append(h,ul);summary.hidden=false;summary.focus();
      }
      return;
    }
    if(summary)summary.hidden=true;
    const btn=$('[data-submit-button]');if(btn){btn.disabled=true;btn.dataset.original=btn.textContent;btn.textContent='Sending...';}
  });
})();
/* ss-form-script:end */
</script>
<!-- patch-v2.810-support-request-form -->
<!-- patch-v2.806-support-calendar-fix -->
<!-- patch-v2.807-support-experience -->
<!-- patch-v2.808-support-ui-upgrade -->
<?php if ($mode === 'dashboard' && $isSupportOperator): ?><script src="assets/dashboard_prefs.js?v=2.675" defer></script><script src="assets/support_dashboard.js?v=2.808" defer></script><?php endif; ?>
</body>
</html>
