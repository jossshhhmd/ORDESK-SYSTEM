<?php
/* V2.688: Directory records own employment; accounts and schedule assignments use immutable IDs. */
require_once __DIR__.'/personnel_access.php';
function aper_query($conn,$sql,$values=[]) {
    $s=mysqli_prepare($conn,$sql);if(!$s)throw new RuntimeException('Personnel database query could not be prepared.');
    if($values)mysqli_stmt_bind_param($s,str_repeat('s',count($values)),...$values);
    if(!mysqli_stmt_execute($s)) { $duplicate=mysqli_stmt_errno($s)===1062;mysqli_stmt_close($s);throw new RuntimeException($duplicate?'Duplicate Employee Code, email or account link.':'Personnel database operation failed.'); }
    $r=mysqli_stmt_get_result($s);$rows=$r?mysqli_fetch_all($r,MYSQLI_ASSOC):[];mysqli_stmt_close($s);return $rows;
}
function aper_ready($conn) {
    return pacc_table($conn,'audit_personnel_schema') && (bool)aper_query($conn,'SELECT version FROM audit_personnel_schema WHERE version=2688');
}
function aper_require_schema($conn) { if(!aper_ready($conn))throw new RuntimeException('Kailangan muna ang V2.688 migration. Patakbuhin ang migrations/V2_688_audit_personnel.php --apply sa CLI matapos ang backup.'); }
function aper_jobs() { static $jobs;return $jobs??($jobs=json_decode(file_get_contents(__DIR__.'/../config/audit_job_descriptions.json'),true,512,JSON_THROW_ON_ERROR)['assignments']); }
function aper_positions() {return ['Audit Team Coordinator','Audit Specialist','Audit Staff'];}
function aper_assignment_key($text) {
    $text=trim((string)$text);if($text==='')return '';
    foreach(aper_jobs() as $key=>$j)if(strcasecmp($text,$key)===0 || strcasecmp($text,$j['label'])===0)return $key;
    return $text;
}
function aper_assignment_error($position,$assignment) {
    if($position!==''&&!in_array($position,aper_positions(),true))return 'Choose a valid Position';
    if($assignment!==''&&(!isset(aper_jobs()[$assignment]) || aper_jobs()[$assignment]['position']!==$position))return 'Job Assignment must belong to the selected Position';
    return '';
}
function aper_tx($conn,callable $fn) {
    $nested=(int)aper_query($conn,'SELECT @@in_transaction t')[0]['t'];if(!$nested)mysqli_begin_transaction($conn);
    try{$v=$fn();if(!$nested)mysqli_commit($conn);return $v;}catch(Throwable $e){if(!$nested)mysqli_rollback($conn);throw $e;}
}
function aper_disable($conn,$employeeId,$status) {
    if($status==='ACTIVE')return;
    $links=aper_query($conn,'SELECT l.user_id,u.status FROM audit_personnel_links l JOIN users u ON u.id=l.user_id WHERE l.employee_id=? FOR UPDATE',[$employeeId]);
    foreach($links as $l){
        aper_query($conn,"UPDATE users SET status='INACTIVE' WHERE id=?",[$l['user_id']]);
        aper_query($conn,'UPDATE audit_personnel_links SET access_epoch=access_epoch+1 WHERE employee_id=?',[$employeeId]);
        adir_log($conn,'ACCOUNT_DISABLED',(string)$employeeId,'user_id='.$l['user_id'].'; employment='.$status.'; existing sessions revoked.');
    }
}
function aper_employee_by_code($conn,$code,$lock=false) {
    $rows=aper_query($conn,'SELECT * FROM audit_directory WHERE employee_code=?'.($lock?' FOR UPDATE':''),[adir_code($code)]);return $rows[0]??null;
}
function aper_link($conn,$employee,$userId) {
    // Caller owns a transaction and has locked the employee row. Account selection is explicit, matched by Employee Code.
    $u=aper_query($conn,'SELECT * FROM users WHERE id=? FOR UPDATE',[$userId])[0]??null;
    [$ok,$reason]=ordesk_audit_tc_can_manage_account($u);if(!$ok)throw new RuntimeException($reason);
    if(!empty($u['employee_code'])&&$u['employee_code']!==$employee['employee_code'])throw new RuntimeException('Account Employee Code does not match.');
    if(aper_query($conn,'SELECT employee_id FROM audit_personnel_links WHERE employee_id=? OR user_id=? FOR UPDATE',[$employee['id'],$userId]))throw new RuntimeException('Employee or account is already linked.');
    aper_query($conn,'UPDATE users SET employee_code=? WHERE id=?',[$employee['employee_code'],$userId]);
    aper_query($conn,'INSERT INTO audit_personnel_links(employee_id,user_id,linked_by) VALUES(?,?,?)',[$employee['id'],$userId,$_SESSION['user_id']]);
    aper_disable($conn,$employee['id'],$employee['status']);
    adir_log($conn,'ACCOUNT_LINK',$employee['employee_code'],'Linked employee_id='.$employee['id'].' to user_id='.$userId.' by Employee Code; system role unchanged.');
}
function aper_account_action($conn,array $post) {
    if(!ordesk_can_manage_audit_personnel())throw new RuntimeException('Audit TC / Audit Manager access required.');
    aper_require_schema($conn);
    return aper_tx($conn,function()use($conn,$post){
        $action=$post['action']??'';
        if($action==='set_status'){
            $id=(int)($post['user_id']??0);$u=aper_query($conn,'SELECT * FROM users WHERE id=? FOR UPDATE',[$id])[0]??null;
            [$ok,$reason]=ordesk_audit_tc_can_manage_account($u);if(!$ok)throw new RuntimeException($reason);
            $status=$post['status']??'';if(!in_array($status,['ACTIVE','INACTIVE'],true))throw new RuntimeException('Invalid account status.');
            $l=aper_query($conn,'SELECT l.*,d.status employment FROM audit_personnel_links l JOIN audit_directory d ON d.id=l.employee_id WHERE l.user_id=? FOR UPDATE',[$id])[0]??null;
            if($status==='ACTIVE'&&(!$l || $l['employment']!=='ACTIVE'))throw new RuntimeException('Reactivate requires a linked ACTIVE Directory employee.');
            if($status==='INACTIVE'&&$l)aper_query($conn,'UPDATE audit_personnel_links SET access_epoch=access_epoch+1 WHERE user_id=?',[$id]);
            aper_query($conn,'UPDATE users SET status=? WHERE id=?',[$status,$id]);
            adir_log($conn,'ACCOUNT_STATUS',(string)$id,$u['status'].' -> '.$status.'; explicit action.');return 'Account status saved.';
        }
        $e=aper_employee_by_code($conn,$post['employee_code']??'',true);if(!$e)throw new RuntimeException('Employee Code not found in Audit Directory.');
        if($action==='link_account'){aper_link($conn,$e,(int)($post['user_id']??0));return 'Account linked by Employee Code.';}
        if($action!=='add_staff')throw new RuntimeException('Unknown action.');
        if(($post['role']??'STAFF')!=='STAFF'||($post['department']??'AUDIT')!=='AUDIT')throw new RuntimeException('Only Staff / AUDIT accounts may be created here.');
        if($e['status']!=='ACTIVE')throw new RuntimeException('Create an account only for an ACTIVE employee.');
        if(aper_query($conn,'SELECT user_id FROM audit_personnel_links WHERE employee_id=?',[$e['id']]))throw new RuntimeException('Employee already has an account.');
        $email=strtolower(trim($post['email']??''));$password=(string)($post['password']??'');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>160)throw new RuntimeException('Enter a valid email.');
        if(!hash_equals($password,(string)($post['password_confirm']??'')))throw new RuntimeException('Passwords do not match.');
        [$ok,$reason]=ordesk_validate_password_policy($password,$email,$e['full_name']);if(!$ok)throw new RuntimeException($reason);
        if(aper_query($conn,'SELECT id FROM users WHERE email=? OR employee_code=?',[$email,$e['employee_code']]))throw new RuntimeException('Email or Employee Code already has an account. Link the existing account.');
        aper_query($conn,"INSERT INTO users(full_name,email,password_hash,role,department,branch,sc_tag,status) VALUES(?,?,?,'STAFF','AUDIT','','','ACTIVE')",[$e['full_name'],$email,password_hash($password,PASSWORD_DEFAULT)]);
        $id=mysqli_insert_id($conn);aper_link($conn,$e,$id);adir_log($conn,'CREATE_ACCOUNT',$e['employee_code'],'Created Staff / AUDIT user_id='.$id.'.');return 'Staff account created and linked.';
    });
}
function aper_roster($conn) {
    if(!aper_ready($conn))return [];
    return aper_query($conn,"SELECT id,employee_code,full_name FROM audit_directory WHERE status='ACTIVE' ORDER BY full_name,employee_code");
}
function aper_roster_options($conn) { $out=[];foreach(aper_roster($conn)as $r)$out[(string)$r['id']]=$r['full_name'].' ('.$r['employee_code'].')';return $out; }
function aper_calendar_links($conn) {
    if(!aper_ready($conn))return []; $map=[];
    foreach(aper_query($conn,'SELECT inventory_id,kind,employee_id FROM audit_cal_personnel_assignments')as $r)$map[$r['inventory_id']][$r['kind']][]=(string)$r['employee_id'];return $map;
}
function aper_calendar_prepare($conn,array $post,$existing) {
    aper_require_schema($conn);$roster=[];foreach(aper_roster($conn)as $r)$roster[(string)$r['id']]=$r;
    $out=[];
    foreach(['physical'=>'physical_by','reporting'=>'reporting_by']as $kind=>$field){
        $replace=!$existing || ($post['replace_'.$kind]??'')==='1';
        if(!$replace){$out[$field]=$existing[$field];$out[$kind.'_ids']=null;continue;}
        $raw=$post[$kind.'_ids']??[];$ids=is_array($raw)?$raw:explode(',',(string)$raw);$ids=array_values(array_unique(array_filter(array_map('strval',$ids),'strlen')));
        $names=[];foreach($ids as $id){if(!isset($roster[$id]))throw new RuntimeException('Select ACTIVE Audit Directory personnel only.');$names[]=$roster[$id]['full_name'];}
        $text=implode(' / ',$names);if(mb_strlen($text)>120)throw new RuntimeException('Assigned names exceed the existing 120-character schedule field. Select fewer personnel.');
        $out[$field]=$text;$out[$kind.'_ids']=$ids;
    }return $out;
}
function aper_calendar_save($conn,$id,array $assignment) {
    foreach(['physical','reporting']as $kind){
        if($assignment[$kind.'_ids']===null)continue;
        aper_query($conn,'DELETE FROM audit_cal_personnel_assignments WHERE inventory_id=? AND kind=?',[$id,$kind]);
        foreach($assignment[$kind.'_ids']as $eid){
            // Recheck under a row lock in the same transaction as schedule save.
            $e=aper_query($conn,"SELECT full_name FROM audit_directory WHERE id=? AND status='ACTIVE' FOR UPDATE",[$eid])[0]??null;
            if(!$e)throw new RuntimeException('Employee is no longer ACTIVE. Reload the Calendar.');
            aper_query($conn,'INSERT INTO audit_cal_personnel_assignments(inventory_id,kind,employee_id,name_snapshot) VALUES(?,?,?,?)',[$id,$kind,$eid,$e['full_name']]);
        }
    }
}
function aper_profile_html($conn,$userId) {
    if(!aper_ready($conn))return '';
    $e=aper_query($conn,'SELECT d.* FROM audit_directory d JOIN audit_personnel_links l ON l.employee_id=d.id WHERE l.user_id=?',[$userId])[0]??null;
    if(!$e)return '<section class="card"><h2>Job Description</h2><p>Wala pang linked Audit Directory employee. Ipa-link ang Employee Code sa My Audit Team.</p></section>';
    $h=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$j=aper_jobs()[$e['job_assignment']]??null;
    $html='<section class="card personnel-jd"><h2>Job Description</h2><p><strong>Position:</strong> '.$h($e['position']?:'Hindi pa assigned').'<br><strong>Employee Code:</strong> '.$h($e['employee_code']).'</p>';
    if(!$j)return $html.'<p>Wala pang Job Assignment. Ipa-update sa Audit TC / Audit Manager.</p></section>';
    $html.='<p><strong>Job Assignment:</strong> '.$h($j['label']).'<br><strong>Reports To:</strong> '.$h($j['reports_to']).'<br><strong>Section:</strong> '.$h($j['section']).'</p><h3>Primary Functions</h3><ul>';
    foreach($j['primary_functions']as $f)$html.='<li>'.$h($f).'</li>';
    $html.='</ul><h3>Duties and Responsibilities</h3><div class="personnel-duties">';
    foreach($j['duties']as $d)$html.='<article><div class="personnel-duty">'.$h($d['duty']).'</div>'.($d['sections']!==''?'<p><strong>Sections Involved:</strong> '.$h($d['sections']).'</p>':'').($d['time_frame']!==''?'<p><strong>Time Frame:</strong> '.$h($d['time_frame']).'</p>':'').'</article>';
    return $html.'</div><p class="meta">Reference: #04_DIRECTORY.xlsx · JOB DESCRIPTION. Blank source cells remain blank.</p></section>';
}
