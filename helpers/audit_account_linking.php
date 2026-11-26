<?php
/* V2.705: explicit, reviewed existing-account links; no name matching or account creation. */
require_once __DIR__.'/audit_personnel_admin.php';

function atl_allowed() {
    return aper_admin_workspace_allowed() || adir_can_manage();
}

function atl_require($conn, $lock=false) {
    if (!atl_allowed()) throw new RuntimeException('Return to System Admin or an authorized '.adir_profile()['label'].' Coordinator'.' workspace.',403);
    $engines=aper_query($conn,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".adir_t('directory')."','".adir_t('links')."','users','activity_logs') AND ENGINE='InnoDB'");
    if(count($engines)!==4) throw new RuntimeException('Account linking requires complete InnoDB personnel and audit-log tables.',503);
    if (aper_admin_workspace_allowed()) { aper_admin_require_workspace($conn,$lock); return; }
    $u=aper_query($conn,'SELECT role,department,status FROM users WHERE id=?'.($lock?' FOR UPDATE':''),[(int)$_SESSION['user_id']])[0]??[];
    $parentManager=($u['role']??'')==='MANAGER' && ($u['department']??'')===ordesk_current_department() && ordesk_parent_manager_covers(adir_departments()); // V2.967
    if (($u['status']??'')!=='ACTIVE' || (!in_array($u['department']??'',adir_departments(),true) && !$parentManager) || !in_array($u['role']??'',['TC','MANAGER'],true)
        || $u['role']!==ordesk_raw_role()) throw new RuntimeException('Active '.adir_profile()['label'].' Coordinator'.' access required.',403);
    if (function_exists('ordesk_admin_is_view_mode') && ordesk_admin_is_view_mode()) throw new RuntimeException('This workspace is view-only.',403);
    aper_require_schema($conn);
}

function atl_snapshot($conn,$employeeId,$userId,$lock=false) {
    $suffix=$lock?' FOR UPDATE':'';
    $e=aper_query($conn,'SELECT id,employee_code,full_name,status FROM '.adir_t('directory').' WHERE id=?'.$suffix,[$employeeId])[0]??null;
    $u=aper_query($conn,'SELECT id,full_name,email,employee_code,role,department,status FROM users WHERE id=?'.$suffix,[$userId])[0]??null;
    if (!$e || $e['status']!=='ACTIVE') throw new RuntimeException('Choose an ACTIVE Directory employee.');
    if (!$u || !in_array($u['department'],adir_departments(),true) || !in_array($u['role'],aper_admin_workspace_allowed()?['STAFF','TC','MANAGER']:['STAFF'],true)
        || (int)$u['id']===(int)$_SESSION['user_id']) throw new RuntimeException('Choose an existing '.adir_profile()['label'].' account'.' within your account-management permissions.',403);
    $links=aper_query($conn,'SELECT employee_id,user_id,access_epoch FROM '.adir_t('links').' WHERE employee_id=? OR user_id=? ORDER BY employee_id'.$suffix,[$e['id'],$u['id']]);
    foreach($links as $l) if((int)$l['employee_id']===(int)$e['id'] && (int)$l['user_id']!==(int)$u['id']) throw new RuntimeException('This employee is linked to another account. No existing link was replaced.');
    if(aper_query($conn,'SELECT id FROM users WHERE employee_code=? AND id<>?'.$suffix,[$e['employee_code'],$u['id']])) throw new RuntimeException('This Employee Code belongs to another account. Resolve that conflict first.');
    return ['employee'=>$e,'account'=>$u,'links'=>$links];
}

function atl_prepare($conn,array $post) {
    atl_require($conn);
    foreach(['employee_id','user_id'] as $key) if(filter_var($post[$key]??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) throw new RuntimeException('Select the employee and existing account.');
    $snapshot=atl_snapshot($conn,(int)$post['employee_id'],(int)$post['user_id']);
    if(!is_string($post['employee_code']??null) || trim($post['employee_code'])!==$snapshot['employee']['employee_code']) throw new RuntimeException('Enter the exact Directory Employee Code to verify identity. Names alone are insufficient.');
    $reason=trim((string)($post['reason']??''));
    if(mb_strlen($reason)>500) throw new RuntimeException('Correction reason must be at most 500 characters.');
    $correction=($snapshot['account']['employee_code']??'')!=='' && $snapshot['account']['employee_code']!==$snapshot['employee']['employee_code'];
    foreach($snapshot['links'] as $l) if((int)$l['employee_id']!==(int)$snapshot['employee']['id']) $correction=true;
    if($correction && mb_strlen($reason)<5) throw new RuntimeException('An account-link correction requires a reason of 5 to 500 characters.');
    return ['snapshot'=>$snapshot,'correction'=>$correction,'reason'=>$reason,'effective'=>(int)$_SESSION['user_id'],
        'actor'=>(int)(ordesk_admin_actor_id()?:$_SESSION['user_id']),'created'=>time(),'token'=>bin2hex(random_bytes(32))];
}

function atl_confirm($conn,array $review,array $post) {
    atl_require($conn);
    if(!verify_csrf_token($post['csrf_token']??null) || !is_string($post['review_token']??null)
        || empty($review['token']) || !hash_equals($review['token'],$post['review_token']) || time()-($review['created']??0)>600
        || ($review['effective']??0)!==(int)$_SESSION['user_id'] || ($review['actor']??0)!==(int)(ordesk_admin_actor_id()?:$_SESSION['user_id'])) throw new RuntimeException('Link review expired. Review the identities again.',403);
    if(($post['identity_confirmed']??'')!=='1') throw new RuntimeException('Confirm that you verified the account and employee identity.');
    return aper_tx($conn,function()use($conn,$review){
        atl_require($conn,true);
        $s=$review['snapshot'];
        $fresh=atl_snapshot($conn,$s['employee']['id'],$s['account']['id'],true);
        if($fresh!==$s) throw new RuntimeException('The account or link changed. Review the current identities again.',409);
        $e=$s['employee'];$u=$s['account'];$old=[];$epoch=0;
        foreach($s['links'] as $l){$epoch=max($epoch,(int)$l['access_epoch']);if((int)$l['user_id']===(int)$u['id'])$old[]=(int)$l['employee_id'];}
        $same=in_array((int)$e['id'],$old,true) && $u['employee_code']===$e['employee_code'];
        if(!$same){
            // A correction moves only this explicitly reviewed account. Never displace another account.
            aper_query($conn,'DELETE FROM '.adir_t('links').' WHERE user_id=?',[$u['id']]);
            if($review['correction']){aper_query($conn,'UPDATE users SET employee_code=NULL WHERE id=?',[$u['id']]);$u['employee_code']=null;}
            aper_store_link($conn,$e,$u);
            aper_query($conn,'UPDATE '.adir_t('links').' SET linked_by=?,access_epoch=? WHERE user_id=?',[$review['actor'],$epoch+1,$u['id']]);
        }
        $details=json_encode(['actor_user_id'=>$review['actor'],'effective_user_id'=>$review['effective'],'user_id'=>(int)$u['id'],
            'old_employee_ids'=>$old,'employee_id'=>(int)$e['id'],'old_employee_code'=>$s['account']['employee_code'],
            'employee_code'=>$e['employee_code'],'reason'=>$review['reason']],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        // Required transactional evidence: a failed log rolls the link change back.
        aper_query($conn,"INSERT INTO activity_logs(user_id,user_email,role,branch,module,action,reference_code,details) VALUES(?,'',?,'','".adir_profile()['module']."',?,?,?)",
            [$review['actor'],ordesk_raw_role(),$same?'STAFF_LINK_UNCHANGED':($review['correction']?'STAFF_LINK_CORRECTED':'STAFF_ACCOUNT_LINK'),$e['employee_code'],$details]);
        return $same?'This account and employee are already linked.':'Account linked. The staff member should sign in again to load the verified assignments.';
    });
}
