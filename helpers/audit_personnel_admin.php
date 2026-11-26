<?php
/* V2.693: privileged Audit links in User Control. No installation-time or page-load linking. */
require_once __DIR__.'/audit_directory.php';

function aper_admin_workspace_allowed() {
    return !empty($_SESSION['user_id']) && strtoupper(trim((string)($_SESSION['role']??'')))==='ADMIN'
        && empty($_SESSION['ordesk_admin_actor']) && empty($_SESSION['ordesk_admin_mode']);
}
function aper_admin_require_workspace($conn,$lock=false) {
    if(!aper_admin_workspace_allowed())throw new RuntimeException('Return to the System Admin workspace to link an '.adir_profile()['label'].' account'.'.');
    $admin=aper_query($conn,'SELECT role,status FROM users WHERE id=?'.($lock?' FOR UPDATE':''),[(int)$_SESSION['user_id']])[0]??null;
    if(!$admin||strtoupper(trim($admin['role']))!=='ADMIN'||strtoupper(trim($admin['status']))!=='ACTIVE')throw new RuntimeException('An active System Admin account is required.');
    aper_require_schema($conn);
}
function aper_admin_target_allowed(array $u,$department=null) {
    return in_array(strtoupper(trim((string)($u['department']??''))),(array)($department??adir_departments()),true)
        && in_array(strtoupper(trim((string)($u['role']??''))),['TC','MANAGER'],true);
}
function aper_admin_target($conn,$userId,$lock=false) {
    $u=aper_query($conn,'SELECT id,full_name,email,role,department,status,employee_code FROM users WHERE id=?'.($lock?' FOR UPDATE':''),[(int)$userId])[0]??null;
    if(!$u||!aper_admin_target_allowed($u))throw new RuntimeException('Choose an existing '.adir_profile()['label'].' Team Coordinator'.' or Manager account.');
    return $u;
}
function aper_admin_employee($conn,$code,$lock=false) {
    $e=aper_query($conn,'SELECT id,employee_code,full_name,position,status FROM '.adir_t('directory').' WHERE employee_code=?'.($lock?' FOR UPDATE':''),[adir_code($code)])[0]??null;
    if(!$e)throw new RuntimeException('Employee Code not found in '.adir_profile()['label'].' Directory'.'.');
    return $e;
}
function aper_admin_link_log($conn,$action,$userId,$employeeId,$code) {
    // IDs/code only: no employee email, contact details, credentials or duties in the log.
    $adminId=(int)($_SESSION['user_id']??0);
    $details='admin_user_id='.$adminId.'; user_id='.(int)$userId.'; employee_id='.(int)$employeeId.'; employee_code='.$code;
    aper_query($conn,"INSERT INTO activity_logs(user_id,user_email,role,branch,module,action,reference_code,details) VALUES(?,'','ADMIN','','".adir_profile()['module']."',?,?,?)",[$adminId,$action,$code,$details]);
}
function aper_admin_prepare_link($conn,$userId,$code) {
    aper_admin_require_workspace($conn);
    $u=aper_admin_target($conn,$userId);
    $e=aper_admin_employee($conn,$code);
    aper_link_exists($conn,$e,$u);
    return ['directory'=>adir_profile()['key'],'account'=>$u,'employee'=>$e,'admin_id'=>(int)$_SESSION['user_id'],'created'=>time(),'token'=>bin2hex(random_bytes(32))];
}
function aper_admin_confirm_link($conn,array $review,array $post) {
    aper_admin_require_workspace($conn);
    if(!verify_csrf_token($post['csrf_token']??''))throw new RuntimeException('Invalid security token. Refresh the page and try again.');
    if(($review['directory']??'audit')!==adir_profile()['key']||(int)($review['admin_id']??0)!==(int)$_SESSION['user_id']||time()-(int)($review['created']??0)>600
        ||empty($review['token'])||!is_string($post['review_token']??null)||!hash_equals($review['token'],$post['review_token']))throw new RuntimeException('The link review expired. Review the account and employee again.');
    if(($post['identity_confirmed']??'')!=='1')throw new RuntimeException('Confirm the account and employee identity.');
    $position=(string)($post['directory_position']??'');
    if(aper_jobs()?!in_array($position,aper_positions(),true):aper_position_error($position)!=='')throw new RuntimeException('Choose the Directory Position before linking.');
    return aper_tx($conn,function()use($conn,$review,$post,$position){
        aper_admin_require_workspace($conn,true);
        $e=aper_admin_employee($conn,$review['employee']['employee_code'],true);
        $u=aper_admin_target($conn,$review['account']['id'],true);
        if($e!==$review['employee']||$u!==$review['account'])throw new RuntimeException('Account or employee details changed. Review them again.');
        if($e['status']!=='ACTIVE'&&($post['disable_confirmed']??'')!=='1')throw new RuntimeException('Confirm that linking this employee will disable the account.');
        // Check all conflicts before applying an explicitly selected Position correction.
        aper_link_exists($conn,$e,$u,true);
        if($position!==$e['position']) {
            adir_update($conn,$e['id'],['position'=>$position],adir_actor());
            $e['position']=$position;
            aper_admin_link_log($conn,'ADMIN_LINK_POSITION',(int)$u['id'],(int)$e['id'],$e['employee_code']);
        }
        $created=aper_store_link($conn,$e,$u);
        aper_admin_link_log($conn,$created?'ADMIN_ACCOUNT_LINK':'ADMIN_LINK_UNCHANGED',(int)$u['id'],(int)$e['id'],$e['employee_code']);
        return $created?''.adir_profile()['label'].' account linked.'.'':'This account and employee are already linked.';
    });
}
function aper_admin_link_form(array $account,?array $review) {
    $h=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    ob_start(); ?>
    <section class="card" id="audit-directory-link">
        <h2>Link <?=$h(adir_profile()['label'])?> Directory</h2>
        <div class="form-grid">
            <div class="form-group"><label>Account ID</label><strong><?=$h($account['id'])?></strong></div>
            <div class="form-group"><label>Account name</label><strong><?=$h($account['full_name'])?></strong></div>
            <div class="form-group"><label>Login email</label><strong><?=$h($account['email'])?></strong></div>
            <div class="form-group"><label>Role / Department / Access</label><strong><?=$h($account['role'].' / '.$account['department'].' / '.$account['status'])?></strong></div>
        </div>
        <?php if(!$review): ?>
        <form method="post" action="users.php" class="user-form">
            <?=csrf_field()?>
            <input type="hidden" name="action" value="preview_audit_link"><input type="hidden" name="user_id" value="<?=(int)$account['id']?>"><input type="hidden" name="directory" value="<?=$h(adir_profile()['key'])?>">
            <div class="actions-row"><div class="form-group"><label for="auditEmployeeCode">Directory Employee Code</label><input id="auditEmployeeCode" name="employee_code" maxlength="40" required></div></div>
            <div class="actions-row"><button class="btn btn-primary" type="submit">Review Employee</button><a class="btn btn-light" href="users.php#user-list">Cancel</a></div>
        </form>
        <?php else: $e=$review['employee']; ?>
        <hr>
        <div class="form-grid">
            <div class="form-group"><label>Employee Code</label><strong><?=$h($e['employee_code'])?></strong></div>
            <div class="form-group"><label>Employee name</label><strong><?=$h($e['full_name'])?></strong></div>
            <div class="form-group"><label>Current Position</label><strong><?=$h($e['position']?:'Not assigned')?></strong></div>
            <div class="form-group"><label>Employment status</label><strong><?=$h($e['status'])?></strong></div>
        </div>
        <form method="post" action="users.php" class="user-form">
            <?=csrf_field()?>
            <input type="hidden" name="action" value="confirm_audit_link"><input type="hidden" name="user_id" value="<?=(int)$account['id']?>"><input type="hidden" name="directory" value="<?=$h(adir_profile()['key'])?>"><input type="hidden" name="review_token" value="<?=$h($review['token'])?>">
            <div class="actions-row"><div class="form-group"><label for="auditDirectoryPosition">Directory Position</label><?php if(!aper_jobs()):?><input id="auditDirectoryPosition" name="directory_position" maxlength="80" value="<?=$h($e['position'])?>"><?php else:?><select id="auditDirectoryPosition" name="directory_position" required><option value="">Choose Position</option><?php foreach(aper_positions()as $position):?><option value="<?=$h($position)?>" <?=$position===$e['position']?'selected':''?>><?=$h($position)?></option><?php endforeach;?></select><?php endif;?></div></div>
            <div class="actions-row"><label class="module-access-toggle"><input type="checkbox" name="identity_confirmed" value="1" required>I verified this account and employee.</label></div>
            <?php if($e['status']!=='ACTIVE'): ?><div class="actions-row"><div class="error">This employee is <?=$h($e['status'])?>. Confirming will disable this account.</div></div><div class="actions-row"><label class="module-access-toggle"><input type="checkbox" name="disable_confirmed" value="1" required>I confirm the account will be disabled.</label></div><?php endif;?>
            <div class="actions-row"><button class="btn btn-primary" type="submit">Confirm Position and Link</button><a class="btn btn-light" href="users.php?<?=adir_profile()['key']==='admin_office'?'ao_link_user':'audit_link_user'?>=<?=(int)$account['id']?>#audit-directory-link">Review Another Employee</a><a class="btn btn-light" href="users.php#user-list">Cancel</a></div>
        </form>
        <?php endif; ?>
    </section>
    <?php return ob_get_clean();
}
