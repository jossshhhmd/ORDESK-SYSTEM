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
<title><?php echo ss_h($pageTitle); ?> | ORDESK</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#17365f;font-family:Inter,Arial,sans-serif}.ss-main{margin-left:260px;min-height:100vh;padding:28px}.ss-wrap{max-width:1240px;margin:0 auto}.ss-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}.ss-head h1{margin:0;color:#174c96;font-size:28px;line-height:1.15}.ss-head p{margin:7px 0 0;color:#667b96;font-size:13px}.ss-tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}.ss-tab{display:inline-flex;align-items:center;text-decoration:none;border:1px solid #d9e4f1;background:#fff;color:#416181;border-radius:10px;padding:9px 12px;font-size:12px;font-weight:800}.ss-tab.active{background:#1766cf;border-color:#1766cf;color:#fff}.ss-alert{border-radius:12px;padding:12px 14px;margin:0 0 14px;font-size:13px;font-weight:700}.ss-alert.success{background:#eaf9f0;border:1px solid #bde6cb;color:#24744a}.ss-alert.error{background:#fff0f0;border:1px solid #f1c1c1;color:#a13737}.ss-card{background:#fff;border:1px solid #dce6f2;border-radius:18px;box-shadow:0 8px 24px rgba(25,57,92,.06);padding:18px;margin-bottom:16px}.ss-card h2,.ss-card h3{margin:0 0 5px;color:#174c96}.ss-muted{color:#73859a;font-size:12px;line-height:1.45}.ss-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.ss-grid-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.ss-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}.ss-stat{background:#fff;border:1px solid #dce6f2;border-radius:15px;padding:15px}.ss-stat span{display:block;color:#71839b;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.04em}.ss-stat strong{display:block;margin-top:5px;font-size:25px;color:#17365f}.ss-field{display:grid;gap:6px}.ss-field label,.ss-label{color:#405a78;font-size:11px;font-weight:900;text-transform:uppercase;letter-spacing:.04em}.ss-input,.ss-select,.ss-textarea{width:100%;border:1px solid #cfdceb;border-radius:10px;background:#fff;color:#17365f;padding:11px 12px;font:inherit;font-size:13px;outline:none}.ss-input:focus,.ss-select:focus,.ss-textarea:focus{border-color:#4a8ee6;box-shadow:0 0 0 3px rgba(74,142,230,.12)}.ss-textarea{min-height:120px;resize:vertical}.ss-type-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px}.ss-type{position:relative}.ss-type input{position:absolute;opacity:0;pointer-events:none}.ss-type label{display:flex;min-height:72px;align-items:center;justify-content:center;text-align:center;border:1px solid #d7e2ef;border-radius:12px;padding:10px;color:#46627f;font-size:12px;font-weight:850;cursor:pointer;background:#fff}.ss-type input:checked+label{border-color:#1766cf;background:#eef5ff;color:#1456ae;box-shadow:inset 0 0 0 1px #1766cf}.ss-impact-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.ss-impact{position:relative}.ss-impact input{position:absolute;opacity:0}.ss-impact label{display:block;text-align:center;border:1px solid #d7e2ef;border-radius:10px;padding:11px 8px;font-size:12px;font-weight:800;cursor:pointer}.ss-impact input:checked+label{border-color:#1766cf;background:#eef5ff;color:#1456ae}.ss-btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;border:0;border-radius:10px;padding:10px 14px;font-size:12px;font-weight:900;cursor:pointer;text-decoration:none}.ss-btn.primary{background:#1766cf;color:#fff}.ss-btn.green{background:#168b50;color:#fff}.ss-btn.light{background:#eef4fb;color:#24558c}.ss-btn.danger{background:#fff0f0;color:#a53636}.ss-btn:disabled{opacity:.65;cursor:not-allowed}.ss-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.ss-table-wrap{overflow:auto}.ss-table{width:100%;border-collapse:collapse;min-width:760px}.ss-table th{padding:10px 9px;text-align:left;color:#708198;font-size:10px;text-transform:uppercase;letter-spacing:.05em;border-bottom:1px solid #dce6f2}.ss-table td{padding:12px 9px;border-bottom:1px solid #edf2f7;font-size:12px;vertical-align:top}.ss-table a{color:#1766cf;font-weight:850;text-decoration:none}.ss-pill{display:inline-flex;border-radius:999px;padding:5px 8px;font-size:10px;font-weight:900}.ss-pill.neutral{background:#edf2f7;color:#52677e}.ss-pill.info{background:#eaf3ff;color:#225da5}.ss-pill.success{background:#e7f7ee;color:#24744a}.ss-pill.warning{background:#fff5df;color:#97650c}.ss-pill.danger{background:#fff0f0;color:#a13737}.ss-empty{text-align:center;padding:34px 14px;color:#7a8da4}.ss-empty strong{display:block;color:#49637e;margin-bottom:5px}.ss-request-top{display:flex;justify-content:space-between;align-items:flex-start;gap:12px}.ss-meta{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}.ss-info-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}.ss-info{background:#f7f9fc;border:1px solid #e3eaf2;border-radius:10px;padding:10px}.ss-info span{display:block;color:#7b8ba0;font-size:10px;font-weight:800;text-transform:uppercase}.ss-info b{display:block;margin-top:4px;font-size:12px}.ss-desc{white-space:pre-wrap;line-height:1.55;font-size:13px;color:#40566f;margin-top:14px}.ss-thread{display:grid;gap:10px}.ss-message{border:1px solid #e0e8f1;background:#fff;border-radius:14px;padding:13px}.ss-message.admin{border-left:4px solid #1766cf}.ss-message.internal{border-left:4px solid #9c6d16;background:#fffaf0}.ss-message-head{display:flex;justify-content:space-between;gap:10px;margin-bottom:7px;font-size:11px;color:#73859a}.ss-message-head b{color:#2b4c70}.ss-message-body{white-space:pre-wrap;font-size:13px;line-height:1.5}.ss-attachment-list{display:flex;gap:7px;flex-wrap:wrap;margin-top:9px}.ss-file{display:inline-flex;text-decoration:none;background:#edf4fc;color:#245a94;border-radius:8px;padding:7px 9px;font-size:11px;font-weight:800}.ss-history{display:grid;gap:0}.ss-history-row{display:grid;grid-template-columns:16px 1fr;gap:9px;padding:9px 0;border-bottom:1px solid #edf2f7}.ss-history-dot{width:9px;height:9px;border-radius:50%;background:#6e9bd3;margin-top:4px}.ss-history-row b{font-size:12px}.ss-history-row small{display:block;color:#7c8ea4;margin-top:3px}.ss-admin-layout{display:grid;grid-template-columns:minmax(0,1fr) 330px;gap:16px}.ss-filter-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.ss-choice{display:grid;grid-template-columns:1fr 1fr;gap:8px}.ss-choice button{width:100%}.ss-rating{display:flex;flex-direction:row-reverse;justify-content:flex-end;gap:2px}.ss-rating input{position:absolute;opacity:0}.ss-rating label{font-size:30px;color:#cbd5e1;cursor:pointer;line-height:1}.ss-rating input:checked~label,.ss-rating label:hover,.ss-rating label:hover~label{color:#f0ad20}.ss-distinction{display:grid;grid-template-columns:1fr 1fr;gap:12px}.ss-distinction>div{border:1px solid #dce6f2;border-radius:13px;padding:13px;background:#f9fbfd}.ss-distinction b{display:block;color:#24558c;margin-bottom:4px}.ss-extra[hidden]{display:none!important}.ss-sticky-submit{display:flex;justify-content:flex-end;margin-top:14px}.ss-feedback-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.ss-feedback-card{border:1px solid #e0e8f1;border-radius:13px;padding:13px;background:#fff}.ss-feedback-card p{white-space:pre-wrap;color:#425b75;font-size:12px;line-height:1.45}.ss-feedback-card .top{display:flex;justify-content:space-between;gap:8px}.ss-stars{color:#e2a421;font-weight:900}.ss-section-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:12px}.ss-help{font-size:11px;color:#7f91a7;margin-top:4px}.ss-file-input{padding:10px;border:1px dashed #b8c9dc;border-radius:10px;background:#f9fbfd}.ss-note{background:#f7f9fc;border:1px solid #e2e9f1;border-radius:10px;padding:10px;font-size:11px;color:#657b95}.ss-summary-row{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.ss-feedback-stat{font-size:24px;font-weight:900;color:#174c96}.ss-inline-form{margin:0}.ss-danger-text{color:#a13737}.ss-userline{color:#60748b;font-size:11px}.ss-page-note{margin-top:5px;color:#8595a8;font-size:10px;word-break:break-all}@media(max-width:1100px){.ss-type-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-admin-layout{grid-template-columns:1fr}.ss-info-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.ss-feedback-grid{grid-template-columns:1fr 1fr}}@media(max-width:760px){.ss-main{margin-left:0;padding:72px 12px 90px}.ss-head{display:block}.ss-tabs{margin-top:12px}.ss-grid,.ss-grid-3,.ss-filter-grid,.ss-info-grid,.ss-stats,.ss-feedback-grid,.ss-distinction{grid-template-columns:1fr}.ss-type-grid{grid-template-columns:1fr 1fr}.ss-impact-grid{grid-template-columns:1fr}.ss-card{padding:14px;border-radius:14px}.ss-sticky-submit{position:sticky;bottom:8px;background:rgba(244,247,251,.94);padding:8px 0}.ss-sticky-submit .ss-btn{width:100%;min-height:46px}.ss-request-top{display:block}.ss-request-top .ss-actions{margin-top:10px}}
</style>
<link rel="stylesheet" href="assets/support_ui.css?v=2.807">
<link rel="stylesheet" href="assets/support_calendar.css?v=2.807">
<script defer src="assets/calendar_kpi_alpine.min.js?v=3.17.5"></script>
<script defer src="assets/support_calendar.js?v=2.807"></script>
</head>
<body>
<!-- patch-v2.805-support-calendar -->
<?php include __DIR__ . '/sidebar.php'; ?>
<main class="ss-main" data-support-workspace>
<div class="ss-wrap">
<header class="ss-head">
  <div><h1><?php echo ss_h($pageTitle); ?></h1><p>Get help, request an improvement, or share feedback without needing technical details.</p></div>
  <?php if ($mode !== 'new'): ?><a class="sup-btn ss-btn primary" href="system_support.php?mode=new">New Request</a><?php endif; ?>
</header>
<nav class="ss-tabs" aria-label="System Support navigation"><a class="ss-tab" href="support_calendar.php">Support Calendar</a><?php if($isSupportOperator): ?><a class="ss-tab" href="system_support.php?mode=new">New Request</a><a class="ss-tab" href="system_support.php?mode=my">My Requests</a><?php endif; ?>
<?php if ($isSupportOperator): ?>
  <a class="ss-tab <?php echo $mode==='dashboard'?'active':''; ?>" href="system_support.php?mode=dashboard">Support Dashboard</a>
  <a class="ss-tab <?php echo $mode==='all'?'active':''; ?>" href="system_support.php?mode=all">All Requests</a>
  <a class="ss-tab <?php echo $mode==='feedback'?'active':''; ?>" href="system_support.php?mode=feedback">Feedback & Suggestions</a>
<?php else: ?>
  <a class="ss-tab <?php echo $mode==='new'?'active':''; ?>" href="system_support.php?mode=new">New Request</a>
  <a class="ss-tab <?php echo $mode==='my'?'active':''; ?>" href="system_support.php?mode=my">My Requests</a>
  <a class="ss-tab <?php echo $mode==='feedback'?'active':''; ?>" href="system_support.php?mode=feedback">Feedback & Suggestions</a>
<?php endif; ?>
</nav>
<?php if($calendarContext): ?><p class="ss-context"><a class="sup-btn ss-btn" href="<?php echo ss_h(ss_calendar_return($calendarContext)); ?>">&#8592; Back to selected calendar day</a> <span class="ss-muted">Requested dates stay tentative until confirmed.</span></p><?php endif; ?>
<?php if ($success!==''): ?><div class="ss-alert success"><?php echo ss_h($success); ?></div><?php endif; ?>
<?php if ($error!==''): ?><div class="ss-alert error" id="support-errors" role="alert" tabindex="-1"><strong>Please review your request.</strong> <?php echo ss_h($error); ?></div><?php endif; ?>

<?php if ($mode === 'new'): ?>
<section class="sup-card ss-card">
  <div class="ss-section-head"><div><h2>Tell us what you need</h2><div class="ss-muted">Most requests take less than a minute to submit.</div></div></div>
  <form method="post" enctype="multipart/form-data" data-support-submit data-support-request>
    <?php foreach($calendarContext as$key=>$value): ?><input type="hidden" name="calendar[<?php echo ss_h($key); ?>]" value="<?php echo ss_h($value); ?>"><?php endforeach; ?>
    <?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="create_request"><input type="hidden" name="submission_token" value="<?php echo ss_h($newRequestToken); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=new"><input type="hidden" name="page_path" value="<?php echo ss_h($requestDraft['page_path']??$currentPagePath); ?>">
    <div class="ss-label" style="margin-bottom:8px">What do you need help with?</div>
    <div class="ss-type-grid">
      <?php foreach ($types as $value=>$label): ?><div class="ss-type"><input type="radio" id="type-<?php echo ss_h($value); ?>" name="request_type" value="<?php echo ss_h($value); ?>" <?php echo $value===($requestDraft['request_type']??'SYSTEM_PROBLEM')?'checked':''; ?>><label for="type-<?php echo ss_h($value); ?>"><?php echo ss_h($label); ?></label></div><?php endforeach; ?>
    </div>
    <div class="ss-grid" style="margin-top:16px">
      <div class="ss-field"><label for="subject">Subject</label><input class="ss-input" id="subject" name="subject" value="<?php echo ss_h($requestDraft['subject']??''); ?>" maxlength="180" required placeholder="Approve button is not working"></div>
      <div class="ss-field"><label for="module_area">Module / Area</label><input class="ss-input" id="module_area" name="module_area" list="support-modules" value="<?php echo ss_h($requestDraft['module_area']??$currentModule); ?>" autocomplete="off" required><datalist id="support-modules"><?php foreach($moduleOptions as $m): ?><option value="<?php echo ss_h($m); ?>"><?php endforeach; ?></datalist></div>
    </div>
    <div class="ss-field" style="margin-top:14px"><label for="description">Tell us what you need</label><textarea class="ss-textarea" id="description" name="description" required placeholder="Briefly describe the problem or improvement you need."><?php echo ss_h($requestDraft['description']??''); ?></textarea></div>
    <div class="ss-extra" data-extra="SYSTEM_PROBLEM" style="margin-top:12px"><div class="ss-field"><label for="extra_when_happened">When did this happen? <span class="ss-muted">Optional</span></label><input class="ss-input" id="extra_when_happened" name="extra_when_happened" value="<?php echo ss_h($requestDraft['extra_when_happened']??''); ?>" maxlength="160" placeholder="Example: This morning after opening the Audit Dashboard"></div></div>
    <div class="ss-extra" data-extra="ACCESS_PERMISSION" <?php echo ($requestDraft['request_type']??'SYSTEM_PROBLEM')!=='ACCESS_PERMISSION'?'hidden':''; ?> style="margin-top:12px"><div class="ss-field"><label for="extra_permission_needed">What access do you need? <span class="ss-muted">Optional</span></label><textarea class="ss-textarea" id="extra_permission_needed" name="extra_permission_needed" placeholder="Tell us which page or action you need access to."><?php echo ss_h($requestDraft['extra_permission_needed']??''); ?></textarea></div></div>
    <div class="ss-extra" data-extra="REPORT_DATA" <?php echo ($requestDraft['request_type']??'SYSTEM_PROBLEM')!=='REPORT_DATA'?'hidden':''; ?> style="margin-top:12px"><div class="ss-field"><label for="extra_report_data_needed">What report or data do you need? <span class="ss-muted">Optional</span></label><textarea class="ss-textarea" id="extra_report_data_needed" name="extra_report_data_needed" placeholder="Briefly describe the report or data you need."><?php echo ss_h($requestDraft['extra_report_data_needed']??''); ?></textarea></div></div>
    <div class="ss-label" style="margin:16px 0 8px">How is this affecting your work?</div>
    <div class="ss-impact-grid"><?php foreach($impacts as $value=>$label): ?><div class="ss-impact"><input type="radio" name="impact" id="impact-<?php echo ss_h($value); ?>" value="<?php echo ss_h($value); ?>" <?php echo $value===($requestDraft['impact']??'NORMAL')?'checked':''; ?>><label for="impact-<?php echo ss_h($value); ?>"><?php echo ss_h($label); ?></label></div><?php endforeach; ?></div>
    <div class="ss-field" style="margin-top:14px"><label for="support-attachments">Attachment <span class="ss-muted">Optional</span></label><input class="ss-file-input" id="support-attachments" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"><div class="ss-help">You can attach up to 5 screenshots, images, PDFs, or supporting documents.</div></div>
    <?php if ($currentPagePath!==''): ?><div class="ss-page-note">Current page captured automatically: <?php echo ss_h($requestDraft['page_path']??$currentPagePath); ?></div><?php endif; ?>
    <details class="sup-card ss-card" <?php echo $preferencesOpen?'open':''; ?>><summary>Preferred support dates (optional, tentative)</summary><p class="ss-muted">A preference is a request. Only the calendar owner confirms a schedule.</p><div class="ss-grid"><div class="ss-field"><label for="preferred-start">Preferred start</label><input class="ss-input" type="date" id="preferred-start" name="preferred_start_date" value="<?php echo ss_h($preferredStart); ?>"></div><div class="ss-field"><label for="preferred-end">Preferred end</label><input class="ss-input" type="date" id="preferred-end" name="preferred_end_date" value="<?php echo ss_h($preferredEnd); ?>"></div></div><label for="preferred-note">Scheduling note (private)</label><textarea class="ss-textarea" id="preferred-note" name="preferred_date_note" maxlength="5000"><?php echo ss_h($preferredNote); ?></textarea></details>
    <p class="ss-help">On a failed submission, your safe text and dates are retained. If attachments are not recovered, please select them again before retrying.</p><div class="ss-sticky-submit"><button class="sup-btn ss-btn primary" type="submit" data-submit-button>Submit Request</button></div>
  </form>
</section>
<?php endif; ?>

<?php if ($mode === 'my'): ?>
<div class="ss-stats"><div class="ss-stat"><span>Open</span><strong><?php echo intval($userCounts['OPEN']??0); ?></strong></div><div class="ss-stat"><span>Waiting for Me</span><strong><?php echo intval($userCounts['WAITING']??0); ?></strong></div><div class="ss-stat"><span>Resolved</span><strong><?php echo intval($userCounts['RESOLVED']??0); ?></strong></div></div>
<section class="sup-card ss-card"><div class="ss-section-head"><div><h2>My Requests</h2><div class="ss-muted">Track your requests and reply when more information is needed.</div></div></div>
<div class="ss-table-wrap"><table class="ss-table"><thead><tr><th>Ticket</th><th>Type</th><th>Subject</th><th>Status</th><th>Submitted</th><th>Action</th></tr></thead><tbody>
<?php if(!$requestRows): ?><tr><td colspan="6"><div class="ss-empty"><strong>No support requests yet</strong>Need help or want something improved? <a href="system_support.php?mode=new">Submit a request.</a></div></td></tr><?php else: foreach($requestRows as $r): ?>
<tr><td><b><?php echo ss_h($r['ticket_no']); ?></b></td><td><?php echo ss_h(ss_label($types,$r['request_type'])); ?></td><td><?php echo ss_h($r['subject']); ?></td><td><span class="ss-pill <?php echo ss_h(ss_status_class($r['status'])); ?>"><?php echo ss_h(ss_status_action_label($r['status'])); ?></span></td><td><?php echo ss_h(ss_datetime($r['created_at'])); ?></td><td><a href="system_support.php?mode=detail&request_id=<?php echo intval($r['id']); ?>">Open</a></td></tr>
<?php endforeach; endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($mode === 'dashboard' && $isSupportOperator): ?>
<div class="ss-stats"><div class="ss-stat"><span>Needs Review</span><strong><?php echo intval($adminCounts['NEEDS_REVIEW']??0); ?></strong></div><div class="ss-stat"><span>In Progress</span><strong><?php echo intval($adminCounts['IN_PROGRESS']??0); ?></strong></div><div class="ss-stat"><span>Waiting for User</span><strong><?php echo intval($adminCounts['WAITING_FOR_USER']??0); ?></strong></div><div class="ss-stat"><span>Resolved</span><strong><?php echo intval($adminCounts['RESOLVED']??0); ?></strong></div></div>
<div class="ss-grid"><section class="sup-card ss-card"><h2>Support Queue</h2><div class="ss-muted">Shared queue for System Admin and MIS Support.</div><div class="ss-table-wrap" style="margin-top:10px"><table class="ss-table"><thead><tr><th>Ticket</th><th>Requester</th><th>Subject</th><th>Status</th><th>Assigned To</th><th>Impact</th></tr></thead><tbody><?php foreach($requestRows as $r): ?><tr><td><a href="system_support.php?mode=detail&request_id=<?php echo intval($r['id']); ?>"><?php echo ss_h($r['ticket_no']); ?></a></td><td><?php echo ss_h($r['requester_name']?:$r['requester_email']); ?><div class="ss-userline"><?php echo ss_h($r['requester_department']?:$r['requester_branch']); ?></div></td><td><?php echo ss_h($r['subject']); ?></td><td><span class="ss-pill <?php echo ss_h(ss_status_class($r['status'])); ?>"><?php echo ss_h(ss_status_action_label($r['status'])); ?></span></td><td><?php echo ss_h($r['assigned_name']??'Unassigned'); ?></td><td><?php echo ss_h(ss_label($impacts,$r['impact'])); ?></td></tr><?php endforeach; ?></tbody></table></div><div style="margin-top:12px"><a class="sup-btn ss-btn light" href="system_support.php?mode=all">View All Requests</a></div></section>
<section class="sup-card ss-card"><h2>Feedback Snapshot</h2><div class="ss-muted">Simple ORDESK experience feedback.</div><div class="ss-grid" style="margin-top:14px"><div><div class="ss-label">Average System Rating</div><div class="ss-feedback-stat"><?php echo number_format((float)($feedbackStats['avg_rating']??0),1); ?> / 5</div></div><div><div class="ss-label">Total Feedback</div><div class="ss-feedback-stat"><?php echo intval($feedbackStats['total']??0); ?></div></div><div><div class="ss-label">Low Ratings</div><div class="ss-feedback-stat"><?php echo intval($feedbackStats['low_ratings']??0); ?></div></div><div><div class="ss-label">Converted to Requests</div><div class="ss-feedback-stat"><?php echo intval($feedbackStats['converted']??0); ?></div></div></div><div style="margin-top:12px"><a class="sup-btn ss-btn light" href="system_support.php?mode=feedback">Open Feedback</a></div></section></div>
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
</div><div class="ss-actions" style="margin-top:12px"><button class="sup-btn ss-btn primary" type="submit">Apply Filters</button><a class="sup-btn ss-btn light" href="system_support.php?mode=all">Reset</a></div></form></section>
<section class="sup-card ss-card"><div class="ss-section-head"><div><h2>All Requests</h2><div class="ss-muted"><?php echo count($requestRows); ?> request(s) shown.</div></div></div><div class="ss-table-wrap"><table class="ss-table"><thead><tr><th>Ticket</th><th>Requester</th><th>Type / Module</th><th>Subject</th><th>Status</th><th>Assigned To</th><th>Impact</th><th>Updated</th></tr></thead><tbody><?php if(!$requestRows): ?><tr><td colspan="8"><div class="ss-empty">No requests match the current filters.</div></td></tr><?php else: foreach($requestRows as $r): ?><tr><td><a href="system_support.php?mode=detail&request_id=<?php echo intval($r['id']); ?>"><?php echo ss_h($r['ticket_no']); ?></a></td><td><?php echo ss_h($r['requester_name']?:$r['requester_email']); ?><div class="ss-userline"><?php echo ss_h(trim(($r['requester_department']?:'') . ' ' . ($r['requester_branch']?:''))); ?></div></td><td><?php echo ss_h(ss_label($types,$r['request_type'])); ?><div class="ss-userline"><?php echo ss_h($r['module_area']); ?></div></td><td><?php echo ss_h($r['subject']); ?></td><td><span class="ss-pill <?php echo ss_h(ss_status_class($r['status'])); ?>"><?php echo ss_h(ss_status_action_label($r['status'])); ?></span></td><td><?php echo ss_h($r['assigned_name']??'Unassigned'); ?></td><td><?php echo ss_h(ss_label($impacts,$r['impact'])); ?></td><td><?php echo ss_h(ss_datetime($r['updated_at'])); ?></td></tr><?php endforeach; endif; ?></tbody></table></div></section>
<?php endif; ?>

<?php if ($mode === 'feedback'): ?>
<?php if (!$isSupportOperator): ?>
<section class="sup-card ss-card"><div class="ss-distinction"><div><b>Something is broken or needs action</b><span class="ss-muted">Use a New System Support Request so the Support Team can follow up and track the work.</span><div style="margin-top:8px"><a class="sup-btn ss-btn light" href="system_support.php?mode=new">New Request</a></div></div><div><b>Want to share an idea or opinion?</b><span class="ss-muted">Use Feedback & Suggestions. It does not automatically become a development ticket.</span></div></div></section>
<section class="sup-card ss-card"><h2>Feedback & Suggestions</h2><div class="ss-muted">Share what would make ORDESK better. This usually takes less than one minute.</div><form method="post" enctype="multipart/form-data" data-support-submit style="margin-top:14px"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="submit_feedback"><input type="hidden" name="submission_token" value="<?php echo ss_h($feedbackToken); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=feedback"><input type="hidden" name="page_path" value="<?php echo ss_h($currentPagePath); ?>">
<div class="ss-field"><label>How would you rate your ORDESK experience?</label><div class="ss-rating"><?php for($i=5;$i>=1;$i--): ?><input id="sys-rating-<?php echo $i; ?>" type="radio" name="rating" value="<?php echo $i; ?>" <?php echo $i===5?'checked':''; ?>><label for="sys-rating-<?php echo $i; ?>" title="<?php echo $i; ?> stars">★</label><?php endfor; ?></div></div>
<div class="ss-grid" style="margin-top:12px"><div class="ss-field"><label>What would you like to share?</label><select class="ss-select" name="category" required><?php foreach($feedbackCategories as $v=>$l): ?><option value="<?php echo ss_h($v); ?>"><?php echo ss_h($l); ?></option><?php endforeach; ?></select></div><div class="ss-field"><label>Module <span class="ss-muted">Optional</span></label><input class="ss-input" name="module_area" list="support-modules-feedback" value="<?php echo ss_h($currentModule==='Other'?'':$currentModule); ?>"><datalist id="support-modules-feedback"><?php foreach($moduleOptions as $m): ?><option value="<?php echo ss_h($m); ?>"><?php endforeach; ?></datalist></div></div>
<div class="ss-field" style="margin-top:12px"><label>Feedback</label><textarea class="ss-textarea" name="feedback_text" required placeholder="Tell us what would make ORDESK better."></textarea></div><div class="ss-field" style="margin-top:12px"><label>Attachment <span class="ss-muted">Optional</span></label><input class="ss-file-input" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div><div class="ss-sticky-submit"><button class="sup-btn ss-btn primary" type="submit" data-submit-button>Submit Feedback</button></div></form></section>
<section class="sup-card ss-card"><h3>Your Recent Feedback</h3><?php if(!$feedbackRows): ?><div class="ss-empty"><strong>No feedback submitted yet</strong>Your ideas are always welcome.</div><?php else: ?><div class="ss-feedback-grid" style="margin-top:12px"><?php foreach($feedbackRows as $f): ?><article class="ss-feedback-card"><div class="top"><span class="ss-stars"><?php echo str_repeat('★',intval($f['rating'])); ?></span><small><?php echo ss_h(ss_datetime($f['created_at'])); ?></small></div><b><?php echo ss_h(ss_label($feedbackCategories,$f['category'])); ?></b><p><?php echo ss_h($f['feedback_text']); ?></p><?php if(!empty($f['converted_ticket_no'])): ?><span class="ss-pill info">Converted: <?php echo ss_h($f['converted_ticket_no']); ?></span><?php endif; ?></article><?php endforeach; ?></div><?php endif; ?></section>
<?php else: ?>
<div class="ss-stats"><div class="ss-stat"><span>Average System Rating</span><strong><?php echo number_format((float)($feedbackStats['avg_rating']??0),1); ?></strong></div><div class="ss-stat"><span>Total Feedback</span><strong><?php echo intval($feedbackStats['total']??0); ?></strong></div><div class="ss-stat"><span>UI / UX Feedback</span><strong><?php echo intval($feedbackStats['ui_ux']??0); ?></strong></div><div class="ss-stat"><span>Feature Ideas</span><strong><?php echo intval($feedbackStats['feature_ideas']??0); ?></strong></div><div class="ss-stat"><span>Workflow Suggestions</span><strong><?php echo intval($feedbackStats['workflow']??0); ?></strong></div><div class="ss-stat"><span>Low Ratings</span><strong><?php echo intval($feedbackStats['low_ratings']??0); ?></strong></div><div class="ss-stat"><span>Converted to Requests</span><strong><?php echo intval($feedbackStats['converted']??0); ?></strong></div></div>
<section class="sup-card ss-card"><h2>Feedback & Suggestions</h2><div class="ss-muted">Review user experience feedback. System Admin can convert useful items into tracked support requests.</div><?php if(!$feedbackRows): ?><div class="ss-empty">No feedback submitted yet.</div><?php else: ?><div class="ss-feedback-grid" style="margin-top:14px"><?php foreach($feedbackRows as $f): $fa=($feedbackAttachments[intval($f['id'])]??[]); ?><article class="ss-feedback-card"><div class="top"><span class="ss-stars"><?php echo str_repeat('★',intval($f['rating'])); ?></span><small><?php echo ss_h(ss_datetime($f['created_at'])); ?></small></div><b><?php echo ss_h(ss_label($feedbackCategories,$f['category'])); ?></b><div class="ss-userline"><?php echo ss_h($f['full_name']?:$f['email']); ?><?php echo !empty($f['module_area'])?' · '.ss_h($f['module_area']):''; ?></div><p><?php echo ss_h($f['feedback_text']); ?></p><?php if($fa): ?><div class="ss-attachment-list"><?php foreach($fa as $a): ?><a class="ss-file" href="system_support_file.php?id=<?php echo intval($a['id']); ?>" target="_blank"><?php echo ss_h($a['original_name']); ?></a><?php endforeach; ?></div><?php endif; ?><div style="margin-top:10px"><?php if(intval($f['converted_request_id'])>0): ?><a class="sup-btn ss-btn light" href="system_support.php?mode=detail&request_id=<?php echo intval($f['converted_request_id']); ?>">Open <?php echo ss_h($f['converted_ticket_no']); ?></a><?php elseif($isAdmin): ?><form method="post" class="ss-inline-form"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="convert_feedback"><input type="hidden" name="submission_token" value="<?php echo ss_h(ss_new_form_token('convert_'.intval($f['id']))); ?>"><details><summary>Review conversion fields</summary><label>Subject<input class="ss-input" name="subject" minlength="4" maxlength="180" required value="<?php echo ss_h(mb_substr($f['feedback_text']??$r['feedback_text']??'',0,180)); ?>"></label><label>Description<textarea class="ss-textarea" name="description" minlength="5" required><?php echo ss_h($f['feedback_text']??$r['feedback_text']??''); ?></textarea></label><label>Request type<select name="request_type"><?php foreach($types as $type=>$label): ?><option value="<?php echo ss_h($type); ?>"><?php echo ss_h($label); ?></option><?php endforeach; ?></select></label><input type="hidden" name="impact" value="NORMAL"><input type="hidden" name="module_area" value="Other"></details><input type="hidden" name="feedback_id" value="<?php echo intval($f['id']); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=feedback"><button class="sup-btn ss-btn primary" type="submit">Convert to Support Request</button></form><?php else: ?><span class="ss-muted">System Admin can convert this feedback into a tracked request.</span><?php endif; ?></div></article><?php endforeach; ?></div><?php endif; ?></section>
<?php endif; ?>
<?php endif; ?>

<?php if ($mode === 'detail' && $request): ?>
<div class="ss-admin-layout">
<div>
<section class="sup-card ss-card"><div class="ss-request-top"><div><div class="ss-summary-row"><span class="ss-pill <?php echo ss_h(ss_status_class($request['status'])); ?>"><?php echo ss_h(ss_status_action_label($request['status'])); ?></span><span class="ss-pill neutral"><?php echo ss_h(ss_label($types,$request['request_type'])); ?></span><span class="ss-pill neutral"><?php echo ss_h(ss_label($impacts,$request['impact'])); ?></span></div><h2 style="margin-top:10px"><?php echo ss_h($request['subject']); ?></h2></div><?php if(!$isSupportOperator): ?><a class="sup-btn ss-btn light" href="system_support.php?mode=my">Back to My Requests</a><?php else: ?><a class="sup-btn ss-btn light" href="system_support.php?mode=all">Back to All Requests</a><?php endif; ?></div>
<div class="ss-info-grid"><div class="ss-info"><span>Requested By</span><b><?php echo ss_h($request['requester_name']?:$request['requester_email']); ?></b></div><div class="ss-info"><span>Department / Branch</span><b><?php echo ss_h($request['requester_department']?:($request['requester_branch']?:'-')); ?></b></div><div class="ss-info"><span>Module</span><b><?php echo ss_h($request['module_area']); ?></b></div><div class="ss-info"><span>Submitted</span><b><?php echo ss_h(ss_datetime($request['created_at'])); ?></b></div><?php if($isSupportOperator): ?><div class="ss-info"><span>Assigned To</span><b><?php echo ss_h($request['assigned_name']??'Shared Queue / Unassigned'); ?></b></div><?php endif; ?></div>
<div class="ss-desc"><?php echo ss_h($request['description']); ?></div>
<?php if(!empty($request['extra_when_happened'])): ?><div class="ss-note" style="margin-top:10px"><b>When this happened:</b> <?php echo ss_h($request['extra_when_happened']); ?></div><?php endif; ?>
<?php if(!empty($request['extra_permission_needed'])): ?><div class="ss-note" style="margin-top:10px"><b>Access needed:</b><br><?php echo nl2br(ss_h($request['extra_permission_needed'])); ?></div><?php endif; ?>
<?php if(!empty($request['extra_report_data_needed'])): ?><div class="ss-note" style="margin-top:10px"><b>Report / data needed:</b><br><?php echo nl2br(ss_h($request['extra_report_data_needed'])); ?></div><?php endif; ?>
<?php if(!empty($request['page_path'])): ?><div class="ss-page-note">Captured page: <?php echo ss_h($request['page_path']); ?></div><?php endif; ?>
<?php if($requestAttachments): ?><div class="ss-attachment-list"><?php foreach($requestAttachments as $a): ?><a class="ss-file" href="system_support_file.php?id=<?php echo intval($a['id']); ?>" target="_blank"><?php echo ss_h($a['original_name']); ?></a><?php endforeach; ?></div><?php endif; ?>
</section>

<?php if(!$isSupportOperator && strtoupper($request['status'])==='RESOLVED'): ?><section class="sup-card ss-card"><h3>Was your request resolved?</h3><div class="ss-muted">Please confirm before the request is permanently closed.</div><div class="ss-choice" style="margin-top:12px"><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="resolution"><label for="resolution-reason">Reason if still an issue</label><textarea class="ss-textarea" id="resolution-reason" name="reason" maxlength="5000"></textarea><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="resolution_action" value="confirm"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><button class="sup-btn ss-btn green" type="submit">Confirm Resolved</button></form><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="resolution"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="resolution_action" value="reopen"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><button class="sup-btn ss-btn danger" type="submit">Still Having an Issue</button></form></div></section><?php endif; ?>

<section class="sup-card ss-card" id="conversation"><div class="ss-section-head"><div><h3>Conversation</h3><div class="ss-muted">Reply here instead of creating another request.</div></div></div><div class="ss-thread"><p class="ss-muted">Request submitted; original description is above.</p><?php foreach($messages as $m): ?><div class="ss-message <?php echo ss_user_record_is_support_operator(['role'=>$m['sender_role']??'','department'=>$m['sender_department']??''])?'admin':''; ?> <?php echo intval($m['is_internal'])===1?'internal':''; ?>"><div class="ss-message-head"><b><?php echo ss_h($m['sender_name']?:'User'); ?><?php echo intval($m['is_internal'])===1?' · Internal':''; ?></b><span><?php echo ss_h(ss_datetime($m['created_at'])); ?></span></div><div class="ss-message-body"><?php echo ss_h($m['message_text']); ?></div><?php if(!empty($messageAttachments[intval($m['id'])])): ?><div class="ss-attachment-list"><?php foreach($messageAttachments[intval($m['id'])] as $a): ?><a class="ss-file" href="system_support_file.php?id=<?php echo intval($a['id']); ?>" target="_blank"><?php echo ss_h($a['original_name']); ?></a><?php endforeach; ?></div><?php endif; ?></div><?php endforeach; ?></div>
<?php if(!in_array(strtoupper((string)$request['status']),['CLOSED','REJECTED'],true)): ?><form method="post" enctype="multipart/form-data" data-support-submit style="margin-top:14px"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="reply"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="submission_token" value="<?php echo ss_h($replyToken); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><div class="ss-field"><label>Reply</label><textarea class="ss-textarea" name="message_text" required placeholder="Write a short reply..."></textarea></div><div class="ss-grid" style="margin-top:10px"><div class="ss-field"><label>Attachment <span class="ss-muted">Optional</span></label><input class="ss-file-input" type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx"></div><div class="ss-actions" style="align-self:end;justify-content:flex-end"><button class="sup-btn ss-btn primary" type="submit" data-submit-button>Send Reply</button></div></div></form><?php endif; ?>
</section>

<?php if(intval($request['requester_user_id'])===$userId && $request['status']==='CLOSED'): ?><section class="sup-card ss-card"><h3>Rate your support experience</h3><div class="ss-muted">This measures System Support, not your overall ORDESK rating.</div><form method="post" style="margin-top:12px"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="support_rating"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><input type="hidden" name="return_to" value="system_support.php?mode=detail&request_id=<?php echo intval($request['id']); ?>"><div class="ss-grid"><div class="ss-field"><label>Support Rating</label><select class="ss-select" name="rating" required><?php for($i=5;$i>=1;$i--): ?><option value="<?php echo $i; ?>" <?php echo $ratingRow&&intval($ratingRow['rating'])===$i?'selected':''; ?>><?php echo $i; ?> star<?php echo $i>1?'s':''; ?></option><?php endfor; ?></select></div></div><div class="ss-field" style="margin-top:10px"><label>Additional Feedback <span class="ss-muted">Optional</span></label><textarea class="ss-textarea" name="additional_feedback" placeholder="Anything else you want the Support Team to know?"><?php echo ss_h($ratingRow['additional_feedback']??''); ?></textarea></div><div class="ss-actions" style="margin-top:10px"><button class="sup-btn ss-btn light" type="submit">Save Rating</button></div></form></section><?php endif; ?>
</div>

<aside>
<section class="sup-card ss-card"><h3>Support dates</h3><p>Requested: <?php echo ss_h(($request['preferred_start_date']??'')? $request['preferred_start_date'].' to '.$request['preferred_end_date']:'No preferred dates'); ?></p><?php $confirmed=sc_confirmed($conn,(int)$request['id']); ?><p>Confirmed: <?php echo ss_h($confirmed?$confirmed['start_date'].' to '.$confirmed['end_date']:'Not confirmed'); ?></p><?php if(!empty($request['preferred_date_note'])): ?><p><?php echo nl2br(ss_h($request['preferred_date_note'])); ?></p><?php endif; ?></section>
<?php if($request['status']==='CLOSED' && (intval($request['requester_user_id'])===$userId||$isSupportOperator)): ?><section class="sup-card ss-card"><h3>Same issue again?</h3><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="reopen_request"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><label for="reopen-reason">Reason for reopening</label><textarea class="ss-textarea" id="reopen-reason" name="reason" required maxlength="5000"></textarea><button class="sup-btn ss-btn light">Reopen this request</button></form></section><?php endif; ?>
<?php if($isSupportOperator): ?><section class="sup-card ss-card"><h3>Support Team Actions</h3><form method="post"><?php echo csrf_field(); echo ss_form_identity($request); ?><input type="hidden" name="action" value="support_update"><input type="hidden" name="request_id" value="<?php echo intval($request['id']); ?>"><div class="ss-field"><label for="assigned">Assigned to</label><select class="ss-select" id="assigned" name="assigned_to_user_id"><option value="0">Shared Queue / Unassigned</option><?php foreach($supportOperators as $op): ?><option value="<?php echo intval($op['id']); ?>" <?php echo intval($request['assigned_to_user_id'])===intval($op['id'])?'selected':''; ?>><?php echo ss_h($op['full_name']?:$op['email']); ?></option><?php endforeach; ?></select></div><div class="ss-field"><label for="operator-status">Status</label><select class="ss-select" id="operator-status" name="status"><?php foreach($statuses as $v=>$label): if(!ss_transition_allowed($request['status'],$v))continue; ?><option value="<?php echo ss_h($v); ?>" <?php echo $request['status']===$v?'selected':''; ?>><?php echo ss_h($label); ?></option><?php endforeach; ?></select></div><label for="status-note">Public status note / reason</label><textarea class="ss-textarea" id="status-note" name="status_note" maxlength="5000"></textarea><label for="priority">Internal priority</label><select class="ss-select" id="priority" name="internal_priority"><?php foreach($priorities as $v=>$label): ?><option value="<?php echo ss_h($v); ?>" <?php echo $request['internal_priority']===$v?'selected':''; ?>><?php echo ss_h($label); ?></option><?php endforeach; ?></select><label for="internal-note">Internal note</label><textarea class="ss-textarea" id="internal-note" name="internal_note" maxlength="5000"><?php echo ss_h($request['internal_note']); ?></textarea><button class="sup-btn ss-btn primary" type="submit">Save support update</button></form><p><a href="support_calendar.php?ticket=<?php echo intval($request['id']); ?>">Review calendar allocation</a></p></section><?php endif; ?>
<section class="sup-card ss-card"><h3>Activity History</h3><div class="ss-history" style="margin-top:8px"><?php foreach($history as $h): ?><div class="ss-history-row"><span class="ss-history-dot"></span><div><b><?php echo ss_h(ss_history_label($h)); ?></b><small><?php echo ss_h($h['actor_name']?:'System'); ?> · <?php echo ss_h(ss_datetime($h['created_at'])); ?></small><?php if(!empty($h['note'])): ?><small><?php echo ss_h($h['note']); ?></small><?php endif; ?></div></div><?php endforeach; ?></div></section>
</aside>
</div>
<?php endif; ?>

</div>
</main>
<?php $total=$mode==='feedback'?($feedbackTotal??0):($GLOBALS['ss_list_total']??0);$current=$mode==='feedback'?($feedbackPage??1):($GLOBALS['ss_list_page']??1); if($total>25): ?><nav class="ss-main" aria-label="Support list pages"><span><?php echo intval($total); ?> records</span><?php for($p=max(1,$current-2);$p<=min((int)ceil($total/25),$current+2);$p++): $query=$_GET;$query['list_page']=$p; ?><a class="ss-tab" <?php echo $p===$current?'aria-current="page"':''; ?> href="?<?php echo ss_h(http_build_query($query)); ?>"><?php echo $p; ?></a><?php endfor; ?></nav><?php endif; ?>
<script>
const supportDraft=<?php echo json_encode($savedDraft,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
if(supportDraft){document.querySelectorAll('form[method="post"]').forEach(form=>{if(form.querySelector('[name="action"]')?.value!==supportDraft.action)return;if(supportDraft.fields.request_id&&form.querySelector('[name="request_id"]')?.value!==supportDraft.fields.request_id)return;if(supportDraft.fields.feedback_id&&form.querySelector('[name="feedback_id"]')?.value!==supportDraft.fields.feedback_id)return;for(const [key,value] of Object.entries(supportDraft.fields)){const matches=[...form.querySelectorAll('[name]')].filter(el=>el.name===key);const el=matches.at(-1);if(!el||el.type==='file')continue;if(el.type==='radio'){for(const radio of matches)radio.checked=radio.value===value;}else el.value=value;}});}
window.addEventListener('pageshow',()=>document.querySelectorAll('[data-submit-button]').forEach(b=>{b.disabled=false;if(b.dataset.original)b.textContent=b.dataset.original;}));

(function(){
  const typeInputs=[...document.querySelectorAll('input[name="request_type"]')];
  function syncExtras(){const selected=(typeInputs.find(i=>i.checked)||{}).value||'';document.querySelectorAll('.ss-extra[data-extra]').forEach(el=>{el.hidden=el.dataset.extra!==selected;});}
  typeInputs.forEach(i=>i.addEventListener('change',syncExtras)); syncExtras();
  document.querySelectorAll('form[data-support-submit]').forEach(form=>{form.addEventListener('submit',()=>{const btn=form.querySelector('[data-submit-button]');if(btn){btn.disabled=true;btn.dataset.original=btn.textContent;btn.textContent='Submitting...';}});});
})();
</script>
<!-- patch-v2.806-support-calendar-fix -->
<!-- patch-v2.807-support-experience -->
</body>
</html>
