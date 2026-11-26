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
            return pacc_admin_office_state($conn,$id,$state);
        }
    }
    $sql=$join?"SELECT u.status,d.status employment,l.employee_id linked_employee_id,l.access_epoch FROM users u LEFT JOIN audit_personnel_links l ON l.user_id=u.id LEFT JOIN audit_directory d ON d.id=l.employee_id WHERE u.id=?":"SELECT status,NULL employment,NULL linked_employee_id,0 access_epoch FROM users WHERE id=?";
    $s=mysqli_prepare($conn,$sql);mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$row=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);return pacc_admin_office_state($conn,$id,$row);
}
/* V2.965: Admin Office employment gate, a separate lookup. Links table absent (code uploaded before the SQL) = skip;
 * present but incomplete = fail closed for ADMIN OFFICE users only; epochs only grow, so the sum still detects changes. */
function pacc_admin_office_state($conn,$id,$state) {
    if(!$state)return $state;
    if(!pacc_table($conn,'admin_office_personnel_links'))return pacc_mis_state($conn,$id,$state);
    static $ready=[];$key='ao:'.spl_object_id($conn);
    if(!array_key_exists($key,$ready)) {
        $r=mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='admin_office_personnel_links' AND COLUMN_NAME IN ('employee_id','user_id','access_epoch')) OR (TABLE_NAME='admin_office_directory' AND COLUMN_NAME IN ('id','status')))");
        $ready[$key]=$r&&mysqli_num_rows($r)===5;
    }
    if(!$ready[$key]) {
        $s=mysqli_prepare($conn,'SELECT department FROM users WHERE id=?');mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$u=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);
        if($u&&strtoupper(trim((string)$u['department']))==='ADMIN OFFICE')$state['status']='INACTIVE';
        return pacc_mis_state($conn,$id,$state);
    }
    $s=mysqli_prepare($conn,'SELECT d.status,l.employee_id,l.access_epoch FROM admin_office_personnel_links l LEFT JOIN admin_office_directory d ON d.id=l.employee_id WHERE l.user_id=?');
    mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$ao=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);
    if($ao){$state['ao_employment']=$ao['status'];$state['ao_linked_employee_id']=$ao['employee_id'];$state['access_epoch']=(int)($state['access_epoch']??0)+(int)$ao['access_epoch'];}
    return pacc_mis_state($conn,$id,$state);
}
/* V2.967: MIS employment gate, same rules as Admin Office (table absent = skip; incomplete = fail closed for MIS users only). */
function pacc_mis_state($conn,$id,$state) {
    if(!$state||!pacc_table($conn,'mis_personnel_links'))return $state;
    static $ready=[];$key='mis:'.spl_object_id($conn);
    if(!array_key_exists($key,$ready)) {
        $r=mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='mis_personnel_links' AND COLUMN_NAME IN ('employee_id','user_id','access_epoch')) OR (TABLE_NAME='mis_directory' AND COLUMN_NAME IN ('id','status')))");
        $ready[$key]=$r&&mysqli_num_rows($r)===5;
    }
    if(!$ready[$key]) {
        $s=mysqli_prepare($conn,'SELECT department FROM users WHERE id=?');mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$u=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);
        if($u&&in_array(strtoupper(trim((string)$u['department'])),['MIS','MANAGEMENT INFORMATION SYSTEM','MANAGEMENT INFORMATION SYSTEMS'],true))$state['status']='INACTIVE';
        return $state;
    }
    $s=mysqli_prepare($conn,'SELECT d.status,l.employee_id,l.access_epoch FROM mis_personnel_links l LEFT JOIN mis_directory d ON d.id=l.employee_id WHERE l.user_id=?');
    mysqli_stmt_bind_param($s,'i',$id);mysqli_stmt_execute($s);$mis=mysqli_fetch_assoc(mysqli_stmt_get_result($s));mysqli_stmt_close($s);
    if($mis){$state['mis_employment']=$mis['status'];$state['mis_linked_employee_id']=$mis['employee_id'];$state['access_epoch']=(int)($state['access_epoch']??0)+(int)$mis['access_epoch'];}
    return $state;
}
function pacc_eligible($state) { return $state && strtoupper(trim($state['status']))==='ACTIVE' && (empty($state['linked_employee_id']) || $state['employment']==='ACTIVE') && (empty($state['ao_linked_employee_id']) || ($state['ao_employment']??null)==='ACTIVE') && (empty($state['mis_linked_employee_id']) || ($state['mis_employment']??null)==='ACTIVE'); }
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
