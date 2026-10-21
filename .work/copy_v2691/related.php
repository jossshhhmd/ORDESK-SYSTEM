<?php
require __DIR__.'/../../helpers/audit_personnel.php';
function adir_h($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrf_field(){return '<input type="hidden" name="csrf_token" value="isolated-render-only">';}
function ordesk_password_policy_text(){return 'Use at least 12 characters, including uppercase, lowercase, a number, and a symbol.';}
$_SESSION=['user_id'=>0];
$editRow=($argv[1]??'')==='edit'?['id'=>2691,'employee_code'=>'TEST-2691','full_name'=>'Sample Audit Employee','position'=>'Audit Clerk (Internal)','mobile_original'=>'','mobile_number'=>'09123456789','status'=>'ACTIVE']:null;
$fieldValue=fn($key)=>$editRow[$key]??'';
?>
<?php $employees=[['employee_code'=>'TEST-2691','full_name'=>'Sample Audit Employee','status'=>'ACTIVE']];$staff=[];$success='';$error='';?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>My Audit Team | ORDESK</title>
<!-- patch-v2.691 --><link rel="stylesheet" href="assets/dorm.css?v=2.626"><link rel="stylesheet" href="assets/audit_personnel.css?v=2.689"></head><body>
<main class="main">
<div class="hero"><div><h1>My Audit Team</h1><p>Create or link staff accounts using Employee Code.</p><div class="tabs"><a class="tab" href="audit_directory.php">Dashboard</a><a class="tab" href="audit_directory.php?view=list">Directory</a><a class="tab active" href="audit_team.php">My Audit Team</a></div></div></div>
<?php if($success):?><div class="alert success"><?=adir_h($success)?></div><?php endif;?><?php if($error):?><div class="alert error"><?=adir_h($error)?></div><?php endif;?>
<div class="personnel-grid">
<section class="panel"><h2>Create Staff account</h2><p class="meta">Select an ACTIVE employee.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="add_staff">
<div class="form-group"><label>Employee Code</label><input name="employee_code" list="employeeCodes" required maxlength="40"></div>
<div class="form-group"><label>Login Email</label><input type="email" name="email" required maxlength="160" autocomplete="off"></div>
<div class="form-group"><label>Password</label><input type="password" name="password" required autocomplete="new-password"></div>
<div class="form-group"><label>Confirm Password</label><input type="password" name="password_confirm" required autocomplete="new-password"></div>
<p class="meta"><?=adir_h(ordesk_password_policy_text())?></p><button class="btn btn-primary">Create Staff / AUDIT account</button></form></section>
<section class="panel"><h2>Link an existing account</h2><p class="meta">Confirm the employee's exact code and the existing Staff / AUDIT account. A non-ACTIVE employee disables the linked account.</p>
<form method="post"><?=csrf_field()?><input type="hidden" name="action" value="link_account">
<div class="form-group"><label>Employee Code</label><input name="employee_code" list="employeeCodes" required maxlength="40"></div>
<div class="form-group"><label>Existing Audit Staff account</label><select name="user_id" required><option value="">Choose account</option><?php foreach($staff as $u):if($u['employee_id'])continue;?><option value="<?=(int)$u['id']?>"><?=adir_h($u['email'].' · '.$u['full_name'])?></option><?php endforeach;?></select></div><button class="btn btn-primary">Confirm Employee Code and Link</button></form>
<datalist id="employeeCodes"><?php foreach($employees as $e):?><option value="<?=adir_h($e['employee_code'])?>"><?=adir_h($e['full_name'].' · '.$e['status'])?></option><?php endforeach;?></datalist>
<?php if(!$employees):?><div class="empty">No unlinked employees. Add or import employees in Audit Directory.</div><?php endif;?></section></div>
<section class="panel"><h2>Audit personnel accounts</h2><p class="meta">Account count: <?=count($staff)?>.</p>
<div class="table-wrap"><table><thead><tr><th>Employee Code</th><th>Account</th><th>Position</th><th>Employment</th><th>Account access</th><th>Action</th></tr></thead><tbody>
<?php foreach($staff as $u):?><tr><td><?=adir_h($u['employee_code']?:'Unlinked')?></td><td><?=adir_h($u['full_name'])?><div class="sub"><?=adir_h($u['email'])?></div></td><td><?=adir_h($u['position']?:'Not assigned')?></td><td><?=adir_h($u['employment']?:'Unlinked')?></td><td><?=adir_h($u['status'])?></td><td>
<?php if((int)$u['id']!==(int)$_SESSION['user_id']):?><form method="post"><?=csrf_field()?><input type="hidden" name="action" value="set_status"><input type="hidden" name="user_id" value="<?=(int)$u['id']?>"><input type="hidden" name="status" value="<?=$u['status']==='ACTIVE'?'INACTIVE':'ACTIVE'?>"><button class="btn btn-light" <?=($u['status']!=='ACTIVE'&&$u['employment']!=='ACTIVE')?'disabled':''?>><?=$u['status']==='ACTIVE'?'Deactivate':'Reactivate'?></button></form><?php endif;?></td></tr><?php endforeach;?>
</tbody></table></div><?php if(!$staff):?><div class="empty">No audit personnel accounts yet.</div><?php endif;?></section>
</main></body></html>
