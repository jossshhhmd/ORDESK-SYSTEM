<?php
/* V2.688: request-time account + employment gate, including AJAX and acting workspaces. No DDL. */
function pacc_table($conn,$table) {
    static $exists=[]; $key=spl_object_id($conn).':'.$table;
    if(!array_key_exists($key,$exists)){ $r=mysqli_query($conn,"SHOW TABLES LIKE '".mysqli_real_escape_string($conn,$table)."'");$exists[$key]=mysqli_num_rows($r)>0; }
    return $exists[$key];
}
function pacc_state($conn,$id) {
    $join=pacc_table($conn,'audit_personnel_links');
    if($join) {
        // A partial upload/migration must not crash authentication or bypass Audit employment checks.
        static $joinReady=[];$key=spl_object_id($conn);
        if(!array_key_exists($key,$joinReady)) {
            $r=mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='audit_personnel_links' AND COLUMN_NAME IN ('employee_id','user_id','access_epoch')) OR (TABLE_NAME='audit_directory' AND COLUMN_NAME IN ('id','status')))");
            $joinReady[$key]=$r&&mysqli_num_rows($r)===5;
        }
        if(!$joinReady[$key]) {
            $s=mysqli_prepare($conn,'SELECT status,department,NULL employment,NULL linked_employee_id,0 access_epoch FROM users WHERE id=?');
            mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$state=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);
            if($state&&strtoupper(trim($state['department']))==='AUDIT')$state['status']='INACTIVE';
            return $state;
        }
    }
    $sql=$join?"SELECT u.status,d.status employment,l.employee_id linked_employee_id,l.access_epoch FROM users u LEFT JOIN audit_personnel_links l ON l.user_id=u.id LEFT JOIN audit_directory d ON d.id=l.employee_id WHERE u.id=?":"SELECT status,NULL employment,NULL linked_employee_id,0 access_epoch FROM users WHERE id=?";
    $s=mysqli_prepare($conn,$sql);mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$row=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);return $row;
}
function pacc_eligible($state) { return $state && strtoupper(trim($state['status']))==='ACTIVE' && (empty($state['linked_employee_id']) || $state['employment']==='ACTIVE'); }
function pacc_capture($conn,$id) { $s=pacc_state($conn,(int)$id);$_SESSION['personnel_epochs'][(int)$id]=(int)($s['access_epoch']??0); }
function pacc_enforce($conn) {
    if(session_status()!==PHP_SESSION_ACTIVE || empty($_SESSION['user_id']))return;
    static $checked=[];
    $cacheKey=spl_object_id($conn).':'.(int)$_SESSION['user_id'].':'.session_id();
    if(isset($checked[$cacheKey]))return;
    $id=(int)$_SESSION['user_id'];$state=pacc_state($conn,$id);
    $valid=pacc_eligible($state) && (int)($_SESSION['personnel_epochs'][$id]??0)===(int)($state['access_epoch']??0);
    $actor=(int)($_SESSION['ordesk_admin_actor']['user_id']??0);
    if($actor>0)$valid=$valid && pacc_eligible(pacc_state($conn,$actor));
    if($valid){$checked[$cacheKey]=true;return;}
    $_SESSION=[];session_destroy();
    if(PHP_SAPI==='cli')throw new RuntimeException('PERSONNEL_ACCESS_REVOKED');
    header('Cache-Control: no-store');
    $ajax=strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false || strpos(implode(' ',headers_list()),'application/json')!==false;
    if($ajax){http_response_code(401);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>false,'message'=>'Your account access has ended. Please sign in again.']);}
    else {header('Location: login.php?session=ended');}
    exit;
}
