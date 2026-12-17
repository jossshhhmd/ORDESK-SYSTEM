<?php
/* V2.688: explicit Directory -> account workflow; system role remains STAFF/AUDIT. */
require_once __DIR__.'/helpers/bootstrap.php';ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/password_policy.php';
require_once __DIR__.'/helpers/audit_directory.php';
require_once __DIR__.'/helpers/audit_account_linking.php';
require_once __DIR__.'/helpers/org_chart.php';
require_once __DIR__.'/helpers/field_calendar_profile.php';
ordesk_require_login();
function atl_page_denied($message) {
    if(strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest' || strpos($_SERVER['HTTP_ACCEPT']??'','application/json')!==false){
        http_response_code(403);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>false,'message'=>$message]);exit;
    }
    ordesk_forbidden($message);
}
if(!atl_allowed()) atl_page_denied('Staff Account Linking requires System Admin or '.adir_profile()['label'].' Coordinator access.');
try{atl_require($conn);}catch(Throwable $e){atl_page_denied($e->getMessage());}
require_csrf_for_post();cvault_ensure($conn);
try{aper_require_schema($conn);}catch(Throwable $e){http_response_code(503);exit(adir_h($e->getMessage()));}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    try{
        $action=$_POST['action']??'';
        if($action==='review_link') $_SESSION['atl_review']=atl_prepare($conn,$_POST)+['directory'=>adir_profile()['key']];
        elseif($action==='save_link') {$_SESSION['ateam_success']=atl_confirm($conn,$_SESSION['atl_review']??[],$_POST);unset($_SESSION['atl_review']);}
        elseif($action==='directory_from_account'){ // V2.1066: account made in User Control has no Directory row; create it (typed code) and go straight to the identity review.
            $_SESSION['atl_review']=aper_tx($conn,function()use($conn){
                atl_require($conn,true);
                $code=trim((string)($_POST['employee_code']??''));
                if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,39}$/',$code)) throw new RuntimeException('Enter the exact Employee Code (letters, numbers, . _ / -, max 40).');
                $uid=(int)($_POST['user_id']??0);
                $u=aper_query($conn,'SELECT id,full_name,department,role,status FROM users WHERE id=? FOR UPDATE',[$uid])[0]??null;
                if(!$u||$u['status']!=='ACTIVE'||!in_array($u['department'],adir_departments(),true)||(int)$u['id']===(int)$_SESSION['user_id']) throw new RuntimeException('Choose an existing '.adir_profile()['label'].' account.');
                if(aper_query($conn,'SELECT 1 FROM '.adir_t('links').' WHERE user_id=?',[$uid])) throw new RuntimeException('This account is already linked to a Directory employee.');
                $id=adir_insert($conn,['employee_code'=>$code,'full_name'=>$u['full_name'],'birth_date'=>null,'mobile_number'=>'','mobile_original'=>'','permanent_address'=>'','present_address'=>'','date_hired'=>null,'personal_email'=>'','company_email'=>'','status'=>'ACTIVE','status_remarks'=>'Created from existing login account','resignation_date'=>null,'position'=>''],'MANUAL',adir_actor());
                return atl_prepare($conn,['employee_id'=>$id,'user_id'=>$uid,'employee_code'=>$code,'reason'=>''])+['directory'=>adir_profile()['key']];
            });
            $_SESSION['ateam_success']='Directory record created. Review the identity below, then save the link.';
        }
        elseif($action==='cancel_link') unset($_SESSION['atl_review']);
        elseif($action==='auto_create'){$res=orgc_auto_create_account($conn,$_POST['employee_code']??'');$_SESSION['orgc_cred']=$res+['title'=>'Account created','_t'=>time()];$_SESSION['ateam_success']=$res['message'];}
        elseif($action==='link_account') throw new RuntimeException('Use Staff Account Linking to review the identities before saving.');
        else $_SESSION['ateam_success']=aper_account_action($conn,$_POST);
    }
    catch(Throwable $e){adir_log($conn,'ACCOUNT_ACTION_BLOCKED',''.adir_profile()['team_title'].'','Action '.substr((string)($_POST['action']??''),0,40).' rejected.');$_SESSION['ateam_error']=$e instanceof mysqli_sql_exception?'Account action failed. Check duplicate Employee Code or email.':$e->getMessage();}
    header('Location: '.adir_profile()['team_route'].'');exit;
}
$employees=aper_query($conn,'SELECT d.id,d.employee_code,d.full_name,d.status,l.user_id FROM '.adir_t('directory').' d LEFT JOIN '.adir_t('links').' l ON l.employee_id=d.id ORDER BY d.full_name');
$roles=aper_admin_workspace_allowed()?"'STAFF','TC','MANAGER'":"'STAFF'";
$staff=aper_query($conn,"SELECT u.id,u.full_name,u.email,u.role,u.status,u.employee_code,d.id employee_id,d.employee_code directory_code,d.full_name employee_name,d.status employment,d.position FROM users u LEFT JOIN ".adir_t('links')." l ON l.user_id=u.id LEFT JOIN ".adir_t('directory')." d ON d.id=l.employee_id WHERE UPPER(u.role) IN ($roles) AND UPPER(u.department) IN ('".implode("','",adir_departments())."') ORDER BY u.full_name");
$lbl=adir_profile()['label'];$fc=fcal_profiles()[adir_profile()['key']];
$review=$_SESSION['atl_review']??null;
if($review && (($review['directory']??'')!==adir_profile()['key'] || time()-$review['created']>600 || $review['effective']!==(int)$_SESSION['user_id'] || $review['actor']!==(int)(ordesk_admin_actor_id()?:$_SESSION['user_id']))) {unset($_SESSION['atl_review']);$review=null;}
$cred=$_SESSION['orgc_cred']??null;if($cred&&time()-(int)($cred['_t']??0)>120)$cred=null;unset($_SESSION['orgc_cred']);if($cred){header('Cache-Control: no-store, no-cache, must-revalidate, private');header('Pragma: no-cache');}
$success=$_SESSION['ateam_success']??'';$error=$_SESSION['ateam_error']??'';unset($_SESSION['ateam_success'],$_SESSION['ateam_error']);
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=adir_h(adir_profile()['team_title'])?> | ORDESK</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<!-- patch-v2.705 --><!-- patch-v2.706 --><!-- patch-v2.707 --><link rel="stylesheet" href="assets/dorm.css?v=2.626"><link rel="stylesheet" href="assets/audit_personnel.css?v=2.689"><link rel="stylesheet" href="assets/audit_account_linking.css?v=2.1066"><link rel="stylesheet" href="assets/audit_directory.css?v=2.707"></head><body class="atl-page">
<input class="atl-menu-toggle" type="checkbox" id="atlMenu"><label class="atl-menu-button" for="atlMenu">Menu</label>
<?php include __DIR__.'/sidebar.php';?><main class="main">
<div class="hero"><div><h1><?=adir_h(adir_profile()['team_title'])?></h1><p>Staff Account Linking</p><div class="tabs"><?php if(adir_can_manage()):?><a class="tab" href="<?=adir_h(adir_profile()['route'])?>">Dashboard</a><a class="tab" href="<?=adir_h(adir_profile()['route'])?>?view=list">Directory</a><?php endif;?><a class="tab active" href="<?=adir_h(adir_profile()['team_route'])?>">Account links</a><?php if(adir_profile()['calendar_links']):?><a class="tab" href="<?=adir_h($fc['route'])?>"><?=adir_h($fc['label'])?> Calendar</a><?php endif;?></div></div></div>
<?php if($success):?><div class="alert success"><?=adir_h($success)?></div><?php endif;?><?php if($error):?><div class="alert error"><?=adir_h($error)?></div><?php endif;?>
<?php if($cred):?><div class="alert success" role="status"><b><?=adir_h($cred['title'])?> for <?=adir_h($cred['name'])?></b><br>Login email: <code><?=adir_h($cred['email'])?></code><br>Password: <code><?=adir_h($cred['password'])?></code><br><small>Shown once on this screen. Hand it over now; the user can change it in Profile.</small></div><?php endif;?>
<?php $noAccount=array_values(array_filter($employees,function($e){return !$e['user_id']&&$e['status']==='ACTIVE';}));if(adir_can_manage()&&$noAccount):?><section class="panel"><h2>Employees without an account</h2><p class="meta">One click creates the login (generated email and temporary password) and links it to the Directory.</p><div class="atl-cards"><?php foreach($noAccount as $e):?><article class="atl-account adir-profile-card"><span class="adir-avatar" aria-hidden="true"><?=adir_h(adir_initials($e['full_name']))?></span><div><strong><?=adir_h($e['full_name'])?></strong><span class="meta"><?=adir_h($e['employee_code'])?></span></div><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="auto_create"><input type="hidden" name="employee_code" value="<?=adir_h($e['employee_code'])?>"><button class="btn btn-primary">Create account</button></form></article><?php endforeach;?></div></section><?php endif;?>
<?php $noDir=array_values(array_filter($staff,function($u){return !$u['employee_id']&&$u['status']==='ACTIVE'&&(int)$u['id']!==(int)$_SESSION['user_id'];}));if(!$review&&$noDir):?><section class="panel"><h2>Accounts without a Directory record</h2><p class="meta">Type the exact Employee Code. This creates the Directory record from the account name, then opens the identity review so you can save the link.</p><div class="atl-cards"><?php foreach($noDir as $u):?><article class="atl-account adir-profile-card"><span class="adir-avatar" aria-hidden="true"><?=adir_h(adir_initials($u['full_name']))?></span><div><strong><?=adir_h($u['full_name'])?></strong><span class="meta"><?=adir_h($u['email'])?> · User ID <?=(int)$u['id']?></span></div><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="directory_from_account"><input type="hidden" name="user_id" value="<?=(int)$u['id']?>"><input name="employee_code" required maxlength="40" autocomplete="off" placeholder="Employee Code" aria-label="Employee Code for <?=adir_h($u['full_name'])?>"><button class="btn btn-primary">Create record and review</button></form></article><?php endforeach;?></div></section><?php endif;?>
<section class="panel atl-link" id="staff-account-linking"><h2>Staff Account Linking</h2>
<?php if($review): $re=$review['snapshot']['employee'];$ru=$review['snapshot']['account']; ?>
<h3>Review identity before saving</h3><dl><dt>Directory employee</dt><dd><?=adir_h($re['full_name'])?> · <?=adir_h($re['employee_code'])?> · Staff ID <?=(int)$re['id']?></dd><dt>Existing login account</dt><dd><?=adir_h($ru['full_name'])?> · <?=adir_h($ru['email'])?> · User ID <?=(int)$ru['id']?> · <?=adir_h($ru['role'].' / '.$ru['status'])?></dd><dt>Current account code</dt><dd><?=adir_h($ru['employee_code']?:'Unlinked')?></dd></dl>
<?php if($review['correction']):?><div class="alert error">This correction moves the selected account from its current staff identity. Previous assignment history is retained. The account must sign in again.</div><p>Reason: <?=adir_h($review['reason'])?></p><?php endif;?>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="save_link"><input type="hidden" name="review_token" value="<?=adir_h($review['token'])?>"><label class="atl-confirm"><input type="checkbox" name="identity_confirmed" value="1" required><span>I verified the Employee Code, staff identity and existing login account.</span></label><button class="btn btn-primary">Save verified link</button></form>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="cancel_link"><button class="btn btn-light">Cancel review</button></form>
<?php else: ?>
<p class="meta">Select the existing account and verify the exact Employee Code. Do not match by name alone.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="review_link">
<div class="form-group"><label for="atlEmployee"><?=adir_h($lbl)?> staff</label><select id="atlEmployee" name="employee_id" required><option value="">Choose Directory employee</option><?php foreach($employees as $e):if($e['status']!=='ACTIVE')continue;?><option value="<?=(int)$e['id']?>"><?=adir_h($e['employee_code'].' · '.$e['full_name'].' · '.($e['user_id']?'Linked':'Unlinked').' · Staff ID '.$e['id'])?></option><?php endforeach;?></select></div>
<div class="form-group"><label for="atlUser">Existing <?=adir_h($lbl)?> login account</label><select id="atlUser" name="user_id" required><option value="">Choose existing account</option><?php foreach($staff as $u):?><option value="<?=(int)$u['id']?>"><?=adir_h($u['full_name'].' · '.$u['email'].' · '.$u['role'].' / '.$u['status'].' · User ID '.$u['id'].($u['employee_id']?' · Linked: '.$u['directory_code']:' · Unlinked'))?></option><?php endforeach;?></select></div>
<div class="form-group"><label for="atlCode">Confirm exact Employee Code</label><input id="atlCode" name="employee_code" required maxlength="40" autocomplete="off"></div>
<div class="form-group"><label for="atlReason">Correction reason (required when changing an existing link)</label><textarea id="atlReason" name="reason" maxlength="500" rows="2"></textarea></div>
<button class="btn btn-primary">Review account link</button></form>
<?php if(!$employees):?><p class="empty">No Directory staff records. Use "Accounts without a Directory record" above, or have an authorized <?=adir_h($lbl)?> Coordinator add or import verified employees.</p><?php endif;?>
<?php endif; ?></section>
<?php if(adir_can_manage()):?><details class="panel"><summary>Create a new Staff account</summary><div class="personnel-grid">
<section class="panel"><h2>Create Staff account</h2><p class="meta">Select an ACTIVE employee.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="add_staff">
<div class="form-group"><label>Employee Code</label><input name="employee_code" list="employeeCodes" required maxlength="40"></div>
<div class="form-group"><label>Login Email</label><input type="email" name="email" required maxlength="160" autocomplete="off"></div>
<div class="form-group"><label>Password</label><input type="password" name="password" required autocomplete="new-password"></div>
<div class="form-group"><label>Confirm Password</label><input type="password" name="password_confirm" required autocomplete="new-password"></div>
<p class="meta"><?=adir_h(ordesk_password_policy_text())?></p><button class="btn btn-primary">Create Staff / <?=adir_h(adir_profile()['department'])?> account</button></form></section>
<datalist id="employeeCodes"><?php foreach($employees as $e):if($e['user_id'])continue;?><option value="<?=adir_h($e['employee_code'])?>"><?=adir_h($e['full_name'].' · '.$e['status'])?></option><?php endforeach;?></datalist>
</div></details><?php endif;?>
<section class="panel"><h2><?=adir_h($lbl)?> personnel accounts</h2><p class="meta">Account count: <?=count($staff)?>.</p>
<div class="atl-cards"><?php foreach($staff as $u):$linked=$u['employee_id']&&$u['employee_code']===$u['directory_code'];?><article class="atl-account adir-profile-card"><span class="adir-avatar" aria-hidden="true"><?=adir_h(adir_initials($u['full_name']))?></span><span class="atl-state <?=$linked?'is-linked':''?>"><?=$linked?'Linked':($u['employee_id']?'Needs review':'Unlinked')?></span><h3><?=adir_h($u['full_name'])?></h3><p><?=adir_h($u['email'])?></p><p>User ID <?=(int)$u['id']?> · <?=adir_h($u['role'].' / '.$u['status'])?></p><p><?=adir_h($u['employee_id']?$u['employee_name'].' · '.$u['directory_code'].' · Staff ID '.$u['employee_id']:'No linked staff identity')?></p><p><?=adir_h(($u['position']?:'Position not assigned').' · '.($u['employment']?:'Employment not linked'))?></p>
<?php if($u['employee_id'] && adir_can_manage()):?><a class="btn btn-light" href="<?=adir_h(adir_url(['view'=>'details','id'=>(int)$u['employee_id']]))?>">View Profile</a><?php endif;?>
<?php if(adir_can_manage() && $u['role']==='STAFF' && (int)$u['id']!==(int)$_SESSION['user_id']):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="set_status"><input type="hidden" name="user_id" value="<?=(int)$u['id']?>"><input type="hidden" name="status" value="<?=$u['status']==='ACTIVE'?'INACTIVE':'ACTIVE'?>"><button class="btn btn-light" <?=($u['status']!=='ACTIVE'&&$u['employment']!=='ACTIVE')?'disabled':''?>><?=$u['status']==='ACTIVE'?'Deactivate':'Reactivate'?></button></form><?php endif;?></article><?php endforeach;?></div><?php if(!$staff):?><div class="empty">No <?=adir_h($lbl)?> personnel accounts yet.</div><?php endif;?></section>
</main></body></html>
