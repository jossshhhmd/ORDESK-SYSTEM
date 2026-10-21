<?php
/* V2.688: explicit Directory -> account workflow; system role remains STAFF/AUDIT. */
require_once __DIR__.'/helpers/bootstrap.php';ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/password_policy.php';
require_once __DIR__.'/helpers/audit_directory.php';
ordesk_require_audit_personnel();require_csrf_for_post();
try{aper_require_schema($conn);}catch(Throwable $e){http_response_code(503);exit(adir_h($e->getMessage()));}
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    try{$_SESSION['ateam_success']=aper_account_action($conn,$_POST);}
    catch(Throwable $e){adir_log($conn,'ACCOUNT_ACTION_BLOCKED','My Audit Team','Action '.substr((string)($_POST['action']??''),0,40).' rejected.');$_SESSION['ateam_error']=$e instanceof mysqli_sql_exception?'Account action failed. Check duplicate Employee Code or email.':$e->getMessage();}
    header('Location: audit_team.php');exit;
}
$employees=aper_query($conn,'SELECT d.* FROM audit_directory d LEFT JOIN audit_personnel_links l ON l.employee_id=d.id WHERE l.user_id IS NULL ORDER BY full_name');
$staff=aper_query($conn,"SELECT u.id,u.full_name,u.email,u.status,u.employee_code,d.id employee_id,d.status employment,d.position,d.job_assignment FROM users u LEFT JOIN audit_personnel_links l ON l.user_id=u.id LEFT JOIN audit_directory d ON d.id=l.employee_id WHERE UPPER(u.role)='STAFF' AND UPPER(u.department)='AUDIT' ORDER BY u.full_name");
$success=$_SESSION['ateam_success']??'';$error=$_SESSION['ateam_error']??'';unset($_SESSION['ateam_success'],$_SESSION['ateam_error']);
?>
<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My Audit Team | ORDESK</title>
<!-- patch-v2.688 --><link rel="stylesheet" href="assets/dorm.css?v=2.626"><link rel="stylesheet" href="assets/audit_personnel.css?v=2.688"></head><body>
<?php include __DIR__.'/sidebar.php';?><main class="main">
<div class="hero"><div><h1>My Audit Team</h1><p>Explicitly create or link accounts using Employee Code. Position does not grant system permissions.</p><div class="tabs"><a class="tab" href="audit_directory.php">Dashboard</a><a class="tab" href="audit_directory.php?view=list">Directory</a><a class="tab active" href="audit_team.php">My Audit Team</a></div></div></div>
<?php if($success):?><div class="alert success"><?=adir_h($success)?></div><?php endif;?><?php if($error):?><div class="alert error"><?=adir_h($error)?></div><?php endif;?>
<div class="personnel-grid">
<section class="panel"><h2>Create Staff account</h2><p class="meta">ACTIVE employee required. No account is created by Excel import. TC / Manager / Admin roles remain under existing User Control policy.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="add_staff">
<div class="form-group"><label>Employee Code</label><input name="employee_code" list="employeeCodes" required maxlength="40"></div>
<div class="form-group"><label>Login Email</label><input type="email" name="email" required maxlength="160" autocomplete="off"></div>
<div class="form-group"><label>Password</label><input type="password" name="password" required autocomplete="new-password"></div>
<div class="form-group"><label>Confirm Password</label><input type="password" name="password_confirm" required autocomplete="new-password"></div>
<p class="meta"><?=adir_h(ordesk_password_policy_text())?></p><button class="btn btn-primary">Create Staff / AUDIT account</button></form></section>
<section class="panel"><h2>Link an existing account</h2><p class="meta">Confirm the employee's exact code and the existing Staff / AUDIT account. Name is not a matching key. A non-ACTIVE employee disables the linked account.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="link_account">
<div class="form-group"><label>Employee Code</label><input name="employee_code" list="employeeCodes" required maxlength="40"></div>
<div class="form-group"><label>Existing Audit Staff account</label><select name="user_id" required><option value="">Choose account</option><?php foreach($staff as $u):if($u['employee_id'])continue;?><option value="<?=(int)$u['id']?>"><?=adir_h($u['email'].' · '.$u['full_name'])?></option><?php endforeach;?></select></div><button class="btn btn-primary">Confirm Employee Code and Link</button></form>
<datalist id="employeeCodes"><?php foreach($employees as $e):?><option value="<?=adir_h($e['employee_code'])?>"><?=adir_h($e['full_name'].' · '.$e['status'])?></option><?php endforeach;?></datalist>
<?php if(!$employees):?><div class="empty">Walang unlinked employee. Mag-add o mag-import sa Audit Directory.</div><?php endif;?></section></div>
<section class="panel"><h2>Audit personnel accounts</h2><p class="meta">Account count: <?=count($staff)?>. Manpower is counted separately from Directory employees.</p>
<div class="table-wrap"><table><thead><tr><th>Employee Code</th><th>Account</th><th>Position / Assignment</th><th>Employment</th><th>Account access</th><th>Action</th></tr></thead><tbody>
<?php foreach($staff as $u):?><tr><td><?=adir_h($u['employee_code']?:'Unlinked')?></td><td><?=adir_h($u['full_name'])?><div class="sub"><?=adir_h($u['email'])?></div></td><td><?=adir_h($u['position']?:'Not assigned')?><div class="sub"><?=adir_h(aper_jobs()[$u['job_assignment']]['label']??'Not assigned')?></div></td><td><?=adir_h($u['employment']?:'Unlinked')?></td><td><?=adir_h($u['status'])?></td><td>
<?php if((int)$u['id']!==(int)$_SESSION['user_id']):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="set_status"><input type="hidden" name="user_id" value="<?=(int)$u['id']?>"><input type="hidden" name="status" value="<?=$u['status']==='ACTIVE'?'INACTIVE':'ACTIVE'?>"><button class="btn btn-light" <?=($u['status']!=='ACTIVE'&&$u['employment']!=='ACTIVE')?'disabled':''?>><?=$u['status']==='ACTIVE'?'Deactivate':'Reactivate'?></button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div><?php if(!$staff):?><div class="empty">Wala pang Audit personnel accounts.</div><?php endif;?></section>
</main></body></html>
