<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.688: Directory records own employment; accounts and schedule assignments use immutable IDs. */
require_once __DIR__.'/personnel_access.php';
require_once __DIR__.'/audit_personnel_schema.php';
require_once __DIR__.'/credential_vault.php';
function aper_query($conn,$sql,$values=[]) {
    $s=mysqli_prepare($conn,$sql);if(!$s){error_log('aper_query errno '.mysqli_errno($conn));throw new RuntimeException('Personnel database query could not be prepared.');}
    if($values)mysqli_stmt_bind_param($s,str_repeat('s',count($values)),...$values);
    if(!mysqli_stmt_execute($s)) { error_log('aper_query errno '.mysqli_stmt_errno($s));$duplicate=mysqli_stmt_errno($s)===1062;mysqli_stmt_close($s);throw new RuntimeException($duplicate?'Duplicate Employee Code, email or account link.':'Personnel database operation failed.'); }
    $r=mysqli_stmt_get_result($s);$rows=$r?mysqli_fetch_all($r,MYSQLI_ASSOC):[];mysqli_stmt_close($s);return $rows;
}
function aper_ready($conn) {
    return aper_schema_ready($conn);
}
function aper_require_schema($conn) { if(!aper_ready($conn))throw new RuntimeException(adir_profile()['label'].' personnel setup is incomplete. Ask the system administrator to back up the selected database and import '.adir_profile()['migration'].' in phpMyAdmin.'); }
/* V2.690: this workbook mapping is the sole source for Position options and profile duties. */
function aper_jobs() { static $jobs=[];$file=adir_profile()['jobs_file'];if($file===null)return [];return $jobs[$file]??($jobs[$file]=json_decode(file_get_contents(__DIR__.'/../'.$file),true,512,JSON_THROW_ON_ERROR)['positions']); }
function aper_positions() {return array_keys(aper_jobs());}
function aper_position($text) {
    $text=trim((string)$text);
    foreach(aper_positions() as $position)if(strcasecmp($text,$position)===0)return $position;
    return $text;
}
function aper_position_error($position,$existing='') { if(!aper_jobs())return mb_strlen((string)$position)>80?'Position must be 80 characters or less.':''; // free-text Position when the profile has no job list
    if($position!==''&&!isset(aper_jobs()[$position])&&$position!==$existing)return 'Choose a valid Position. Legacy Positions may only be kept on their existing employee; Audit Staff requires an authorized Internal / External Clerk decision.';
    return '';
}
function aper_position_review($position) {return $position!==''&&aper_jobs()&&!isset(aper_jobs()[$position]);}
function aper_tx($conn,callable $fn) {
    $nested=(int)aper_query($conn,'SELECT @@in_transaction t')[0]['t'];if(!$nested)mysqli_begin_transaction($conn);
    try{$v=$fn();if(!$nested)mysqli_commit($conn);return $v;}catch(Throwable $e){if(!$nested)mysqli_rollback($conn);throw $e;}
}
function aper_disable($conn,$employeeId,$status) {
    if($status==='ACTIVE')return;
    $links=aper_query($conn,'SELECT l.user_id,u.status FROM '.adir_t('links').' l JOIN users u ON u.id=l.user_id WHERE l.employee_id=? FOR UPDATE',[$employeeId]);
    foreach($links as $l){
        aper_query($conn,"UPDATE users SET status='INACTIVE' WHERE id=?",[$l['user_id']]);
        aper_query($conn,'UPDATE '.adir_t('links').' SET access_epoch=access_epoch+1 WHERE employee_id=?',[$employeeId]);
        adir_log($conn,'ACCOUNT_DISABLED',(string)$employeeId,'user_id='.$l['user_id'].'; employment='.$status.'; existing sessions revoked.');
    }
}
function aper_employee_by_code($conn,$code,$lock=false) {
    $rows=aper_query($conn,'SELECT * FROM '.adir_t('directory').' WHERE employee_code=?'.($lock?' FOR UPDATE':''),[adir_code($code)]);return $rows[0]??null;
}
function aper_link($conn,$employee,$userId) {
    // Caller owns a transaction and has locked the employee row. Account selection is explicit, matched by Employee Code.
    $u=aper_query($conn,'SELECT * FROM users WHERE id=? FOR UPDATE',[$userId])[0]??null;
    [$ok,$reason]=(adir_profile()['can_manage_account'])($u);if(!$ok)throw new RuntimeException($reason);
    return aper_store_link($conn,$employee,$u);
}
/* V2.693: shared constraints only. Callers authorize separately and lock employee, then account in a transaction. */
function aper_link_exists($conn,array $employee,array $u,$lock=false) {
    if((string)($u['employee_code']??'')!==''&&$u['employee_code']!==$employee['employee_code'])throw new RuntimeException('Account Employee Code does not match.');
    $links=aper_query($conn,'SELECT employee_id,user_id FROM '.adir_t('links').' WHERE employee_id=? OR user_id=?'.($lock?' FOR UPDATE':''),[$employee['id'],$u['id']]);
    foreach($links as $link) {
        if((int)$link['employee_id']!==(int)$employee['id']||(int)$link['user_id']!==(int)$u['id'])throw new RuntimeException('Employee or account is already linked to a different record.');
    }
    if(aper_query($conn,'SELECT id FROM users WHERE employee_code=? AND id<>?'.($lock?' FOR UPDATE':''),[$employee['employee_code'],$u['id']]))throw new RuntimeException('Employee Code belongs to a different account.');
    return (bool)$links;
}
function aper_store_link($conn,array $employee,array $u) {
    $userId=(int)$u['id'];
    if(aper_link_exists($conn,$employee,$u,true)) {
        if($employee['status']!=='ACTIVE'&&$u['status']!=='INACTIVE')aper_disable($conn,$employee['id'],$employee['status']);
        return false;
    }
    aper_query($conn,'UPDATE users SET employee_code=? WHERE id=?',[$employee['employee_code'],$userId]);
    aper_query($conn,'INSERT INTO '.adir_t('links').'(employee_id,user_id,linked_by) VALUES(?,?,?)',[$employee['id'],$userId,$_SESSION['user_id']]);
    aper_disable($conn,$employee['id'],$employee['status']);
    adir_log($conn,'ACCOUNT_LINK',$employee['employee_code'],'Linked employee_id='.$employee['id'].' to user_id='.$userId.' by Employee Code; system role unchanged.');
    return true;
}
function aper_account_action($conn,array $post) {
    if(!adir_can_manage())throw new RuntimeException(adir_profile()['label'].' TC / '.adir_profile()['label'].' Manager access required.');
    aper_require_schema($conn);
    return aper_tx($conn,function()use($conn,$post){
        $action=$post['action']??'';
        if($action==='set_status'){
            $id=(int)($post['user_id']??0);$u=aper_query($conn,'SELECT * FROM users WHERE id=? FOR UPDATE',[$id])[0]??null;
            [$ok,$reason]=(adir_profile()['can_manage_account'])($u);if(!$ok)throw new RuntimeException($reason);
            $status=$post['status']??'';if(!in_array($status,['ACTIVE','INACTIVE'],true))throw new RuntimeException('Invalid account status.');
            $l=aper_query($conn,'SELECT l.*,d.status employment FROM '.adir_t('links').' l JOIN '.adir_t('directory').' d ON d.id=l.employee_id WHERE l.user_id=? FOR UPDATE',[$id])[0]??null;
            if($status==='ACTIVE'&&(!$l || $l['employment']!=='ACTIVE'))throw new RuntimeException('Reactivate requires a linked ACTIVE Directory employee.');
            if($status==='INACTIVE'&&$l)aper_query($conn,'UPDATE '.adir_t('links').' SET access_epoch=access_epoch+1 WHERE user_id=?',[$id]);
            aper_query($conn,'UPDATE users SET status=? WHERE id=?',[$status,$id]);
            adir_log($conn,'ACCOUNT_STATUS',(string)$id,$u['status'].' -> '.$status.'; explicit action.');return 'Account status saved.';
        }
        $e=aper_employee_by_code($conn,$post['employee_code']??'',true);if(!$e)throw new RuntimeException('Employee Code not found in '.adir_profile()['label'].' Directory.');
        if($action==='link_account'){aper_link($conn,$e,(int)($post['user_id']??0));return 'Account linked by Employee Code.';}
        if($action!=='add_staff')throw new RuntimeException('Unknown action.');
        $dept=adir_profile()['department'];if(($post['role']??'STAFF')!=='STAFF'||!in_array($post['department']??$dept,adir_departments(),true))throw new RuntimeException('Only Staff / '.$dept.' accounts may be created here.');
        if($e['status']!=='ACTIVE')throw new RuntimeException('Create an account only for an ACTIVE employee.');
        if(aper_query($conn,'SELECT user_id FROM '.adir_t('links').' WHERE employee_id=?',[$e['id']]))throw new RuntimeException('Employee already has an account.');
        $email=strtolower(trim($post['email']??''));$password=(string)($post['password']??'');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>160)throw new RuntimeException('Enter a valid email.');
        if(!hash_equals($password,(string)($post['password_confirm']??'')))throw new RuntimeException('Passwords do not match.');
        [$ok,$reason]=ordesk_validate_password_policy($password,$email,$e['full_name']);if(!$ok)throw new RuntimeException($reason);
        if(aper_query($conn,'SELECT id FROM users WHERE email=? OR employee_code=?',[$email,$e['employee_code']]))throw new RuntimeException('Email or Employee Code already has an account. Link the existing account.');
        aper_query($conn,"INSERT INTO users(full_name,email,password_hash,role,department,branch,sc_tag,status) VALUES(?,?,?,'STAFF',?,'','','ACTIVE')",[$e['full_name'],$email,password_hash($password,PASSWORD_DEFAULT),$dept]);
        $id=mysqli_insert_id($conn);cvault_store($conn,$id,$password);aper_link($conn,$e,$id);aper_apply_access_template($conn,$id,adir_profile()['key']);adir_log($conn,'CREATE_ACCOUNT',$e['employee_code'],'Created Staff / '.$dept.' user_id='.$id.'.');return 'Staff account created and linked.';
    });
}
/* V2.1014: new MIS / Admin Section accounts get the same module access as their teammates. MIS = User Control only (what Jermaine has),
 * Admin Section = exact copy of the "Admin Office User" account rows. Never overwrites an account that already has rows. */
function aper_apply_access_template($conn,$userId,$profileKey) {
    $userId=(int)$userId;
    if($userId<1||!in_array($profileKey,['mis','admin_office'],true))return false;
    if(count(ordesk_user_module_access_rows($userId,$conn))>0)return false;
    $by=(int)(function_exists('ordesk_admin_actor_id')&&ordesk_admin_actor_id()?ordesk_admin_actor_id():($_SESSION['user_id']??0));
    if($profileKey==='mis')return ordesk_save_user_module_access($conn,$userId,['USER_CONTROL'=>'MANAGE'],$by);
    $src=aper_query($conn,"SELECT u.id FROM users u WHERE u.full_name='Admin Office User' AND UPPER(u.department)='ADMIN OFFICE' AND u.id<>? AND EXISTS(SELECT 1 FROM ordesk_user_module_permissions p WHERE p.user_id=u.id) ORDER BY u.id LIMIT 1",[$userId]);
    if(!$src)return false;
    aper_query($conn,'INSERT IGNORE INTO ordesk_user_module_permissions(user_id,module_key,access_level,granted_by) SELECT ?,module_key,access_level,? FROM ordesk_user_module_permissions WHERE user_id=?',[$userId,$by,(int)$src[0]['id']]);
    ordesk_access_invalidate_cache($userId);return true;
}
function aper_roster($conn) {
    if(!aper_ready($conn))return [];
    return aper_query($conn,"SELECT id,employee_code,full_name FROM ".adir_t('directory')." WHERE status='ACTIVE' ORDER BY full_name,employee_code");
}
/* every directory status: dashboard labels for staff who left still show their employee code */
function aper_staff_labels($conn) { $out=[];if(aper_ready($conn))foreach(aper_query($conn,'SELECT id,employee_code,full_name FROM '.adir_t('directory').'')as $r)$out[(string)$r['id']]=$r['full_name'].' ('.$r['employee_code'].')';return $out; }
function aper_roster_options($conn) { $out=[];foreach(aper_roster($conn)as $r)$out[(string)$r['id']]=$r['full_name'].' ('.$r['employee_code'].')';return $out; }
function aper_calendar_links($conn) {
    if(!aper_ready($conn))return []; $map=[];
    foreach(aper_query($conn,'SELECT inventory_id,kind,employee_id FROM '.fcal_t('personnel_assignments').'')as $r)$map[$r['inventory_id']][$r['kind']][]=(string)$r['employee_id'];return $map;
}
function aper_calendar_prepare($conn,array $post,$existing) {
    aper_require_schema($conn);$roster=[];foreach(aper_roster($conn)as $r)$roster[(string)$r['id']]=$r;
    $structured=($post['assignment_flow']??'')==='1';
    $replace=$structured||!$existing||($post['replace_physical']??'')==='1'||($post['replace_reporting']??'')==='1';
    $instructions=null;
    if($replace) {
        if(!$structured)throw new RuntimeException('Use the personnel/duty/instruction assignment form to create or replace a team.',422);
        aci_require_ready($conn);
        if(($post['assignment_complete']??'')!=='1')throw new RuntimeException('Incomplete assignment input. Check PHP input limits and retry.',422);
        $team=aci_branch_input($post);$instructions=$team['instructions'];
        $post=array_merge($post,$team,['replace_physical'=>'1','replace_reporting'=>'1']);
        $allowed=['REGULAR','REGULAR INVENTORY','SPECIAL INVENTORY','TURNOVER INVENTORY'];
        if(empty($post['onsite_v2'])&&!in_array($post['inventory_type']??null,$allowed,true)&&(!$existing||($post['inventory_type']??null)!==$existing['inventory_type']))throw new RuntimeException('Choose Regular, Special or Turnover Inventory.',422);
    }
    $out=['instructions'=>$instructions];
    foreach(['physical'=>'physical_by','reporting'=>'reporting_by']as $kind=>$field){
        $replace=!$existing || ($post['replace_'.$kind]??'')==='1';
        if(!$replace){$out[$field]=$existing[$field];$out[$kind.'_ids']=null;continue;}
        $raw=$post[$kind.'_ids']??[];$ids=is_array($raw)?$raw:explode(',',(string)$raw);$ids=array_values(array_unique(array_filter(array_map('strval',$ids),'strlen')));
        $names=[];foreach($ids as $id){if(!isset($roster[$id]))throw new RuntimeException('Select ACTIVE '.fcal_profile()['label'].' Directory personnel only.');$names[]=$roster[$id]['full_name'];}
        $text=implode(' / ',$names);if(mb_strlen($text)>120)throw new RuntimeException('Assigned names exceed the existing 120-character schedule field. Select fewer personnel.');
        $out[$field]=$text;$out[$kind.'_ids']=$ids;
    }return $out;
}
function aper_calendar_save($conn,$id,array $assignment) {
    foreach(['physical','reporting']as $kind){
        if($assignment[$kind.'_ids']===null)continue;
        aper_query($conn,'DELETE FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=? AND kind=?',[$id,$kind]);
        foreach($assignment[$kind.'_ids']as $eid){
            // Recheck under a row lock in the same transaction as schedule save.
            $e=aper_query($conn,"SELECT full_name FROM ".adir_t('directory')." WHERE id=? AND status='ACTIVE' FOR UPDATE",[$eid])[0]??null;
            if(!$e)throw new RuntimeException('Employee is no longer ACTIVE. Reload the Calendar.');
            aper_query($conn,'INSERT INTO '.fcal_t('personnel_assignments').'(inventory_id,kind,employee_id,name_snapshot) VALUES(?,?,?,?)',[$id,$kind,$eid,$e['full_name']]);
        }
    }
}
function aper_profile_html($conn,$userId) {
    if(!aper_ready($conn))return '';
    $e=aper_query($conn,'SELECT d.* FROM '.adir_t('directory').' d JOIN '.adir_t('links').' l ON l.employee_id=d.id WHERE l.user_id=?',[$userId])[0]??null;
    if(!$e){
        $privileged=in_array(strtoupper(trim((string)($_SESSION['department']??''))),adir_departments(),true)&&in_array(strtoupper(trim((string)($_SESSION['role']??''))),['TC','MANAGER'],true);
        $help=$privileged?'Ask a System Admin to link your Employee Code in User Control.':'Ask your '.adir_profile()['label'].' Team Coordinator or '.adir_profile()['label'].' Manager to link your Employee Code in '.adir_profile()['team_title'].'.';
        return '<section class="card jd-card"><h2>Job Description</h2><p class="jd-note">No linked '.adir_profile()['label'].' Directory employee. '.$help.'</p></section>';
    }
    return aper_employee_profile_html($e);
}
function aper_employee_profile_html(array $e) {
    $h=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');$j=aper_jobs()[$e['position']]??null;
    $clean=fn($v)=>trim((string)preg_replace('/\s+/u',' ',(string)$v));
    $tile=fn($k,$v,$cls='')=>'<div class="jd-tile'.$cls.'"><dt>'.$k.'</dt><dd>'.$h($clean($v)).'</dd></div>';
    $html='<!-- patch-v2.693 --><!-- patch-profile-photo-sidebar-jd --><section class="card personnel-jd jd-card"><h2>Job Description</h2><dl class="jd-tiles">'.$tile('Position',$e['position']?:'Not assigned',' jd-tile-main').$tile('Employee Code',$e['employee_code']);
    if(!$j)return $html.'</dl><p class="jd-note">No Job Description is available for this Position. Ask your '.adir_profile()['label'].' Team Coordinator or '.adir_profile()['label'].' Manager to review your Directory Position.</p></section>';
    $html.=$tile('Reports To',$j['reports_to']).$tile('Section',$j['section']).'</dl><h3 class="jd-h">Primary Functions</h3><ol class="jd-functions">';
    foreach(array_values($j['primary_functions'])as $i=>$f)$html.='<li><span class="jd-num" aria-hidden="true">'.($i+1).'</span><p>'.$h(preg_replace('/^\d+\.\s*/','',$clean($f))).'</p></li>';
    $n=count($j['duties']);
    $html.='</ol><div class="jd-duties" data-jd><div class="jd-duties-head"><h3 class="jd-h">Duties and Responsibilities <span class="jd-badge">'.$n.($n===1?' duty':' duties').'</span></h3>'
        .'<div class="jd-tools" data-jd-tools hidden><label class="jd-search"><span>Search duties</span><input type="search" data-jd-search placeholder="Search duties or sections" autocomplete="off"></label>'
        .'<button type="button" class="btn btn-light" data-jd-toggle aria-pressed="false">Expand all</button></div></div>'
        .'<p class="jd-count" role="status" aria-live="polite" data-jd-count></p><div class="jd-list">';
    foreach($j['duties']as $d){
        $lines=preg_split('/\R/u',trim((string)$d['duty']))?:[''];$title=$clean(array_shift($lines));$rest=trim(implode("\n",$lines));
        $meta=($d['sections']!==''?'<span class="jd-chip"><b>Sections Involved</b>'.$h($clean($d['sections'])).'</span>':'').($d['time_frame']!==''?'<span class="jd-chip"><b>Time Frame</b>'.$h($clean($d['time_frame'])).'</span>':'');
        if($rest===''&&$meta==='')$html.='<div class="jd-duty jd-duty-plain" data-jd-item><span class="jd-duty-title">'.$h($title).'</span></div>';
        else $html.='<details class="jd-duty" data-jd-item><summary><span class="jd-duty-title">'.$h($title).'</span></summary><div class="jd-duty-body">'.($rest!==''?'<p class="personnel-duty">'.$h($rest).'</p>':'').($meta!==''?'<div class="jd-meta">'.$meta.'</div>':'').'</div></details>';
    }
    return $html.'<p class="jd-empty" data-jd-empty hidden>No duties match your search.</p></div></div></section>';
}
