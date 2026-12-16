<?php
require_once __DIR__ . '/helpers/field_calendar_profile.php';
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/audit_field_operations.php';
ordesk_require_module_access(fcal_profile()['module']);
if(!af_allowed())ordesk_forbidden(''.fcal_profile()['label'].' staff or coordinator access required.');
require_csrf_for_post();
$tc=af_report_coordinator() && ordesk_can_manage_module(fcal_profile()['module']);
$ho=(ordesk_is_admin() || adir_can_manage()) && ordesk_can_manage_module(fcal_profile()['module']);
$canRequest=in_array(ordesk_current_department(), adir_departments(), true) && ordesk_can_manage_module(fcal_profile()['module']);
$view=is_string($_GET['view']??null)?$_GET['view']:($tc?'review':'mine');
if(!in_array($view,['mine','review','ho'],true))$view='mine';
if(($view==='review'&&!$tc)||($view==='ho'&&!$ho)) { header('Location: '.fcal_profile()['time_off_route'].'?view=mine');exit; }
$error='';$success=(string)($_SESSION['acn_success']??'');unset($_SESSION['acn_success']);
$ready=false;$person=null;$actor=null;$requests=[];$staff=[];$advisories=[];$more=false;
$status=is_string($_GET['status']??null)?$_GET['status']:'PENDING';
if(!in_array($status,['PENDING','APPROVED','REJECTED','RESCHEDULED'],true))$status='PENDING';
$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100000]])?:1;
$post=$_POST;
try {
    aper_require_schema($conn);acd_require_ready($conn);acn_require_ready($conn);
    $ready=true;$actor=acn_actor($conn);$person=acn_person($conn,$actor['effective']);
    if($_SERVER['REQUEST_METHOD']==='POST') {
        foreach($_POST as $field=>$value)if($field!=='staff_ids'&&!is_string($value))throw new RuntimeException('Invalid form input.',422);
        $action=$_POST['action']??'';
        if($action==='create_ho') { $count=acn_create_ho($conn,$_POST);$_SESSION['acn_success']='Head Office saved for '.$count.' staff.';$return='ho'; }
        elseif($action==='submit_request') { $id=acn_submit($conn,$_POST);$_SESSION['acn_success']='Request #'.$id.' submitted to TC.';$return='mine'; }
        elseif($action==='decide_request') { $decision=acn_decide($conn,$_POST);$_SESSION['acn_success']='Request '.strtolower($decision).'.';$return='review'; }
        else throw new RuntimeException('Unknown action.',422);
        header('Location: '.fcal_profile()['time_off_route'].'?view='.$return);exit;
    }
} catch(Throwable $e) {
    $code=in_array($e->getCode(),[403,404,409,422,503],true)?$e->getCode():500;
    if($code===500)error_log('ORDESK time off save: '.$e->getMessage());
    $error=$code===500?'Could not load or save. Please retry or contact your '.fcal_profile()['label'].' Coordinator.':$e->getMessage();
    if($_SERVER['REQUEST_METHOD']==='POST')http_response_code($code);
}
if($ready && $actor)try {
    if($view==='ho')$staff=aper_roster($conn);
    else {
        $where=$view==='review'?'status=?':'requester_user_id=?';$values=[$view==='review'?$status:$actor['effective']];
        array_push($values,($page-1)*20);
        $requests=aper_query($conn,'SELECT * FROM '.fcal_t('time_off_requests').' WHERE '.$where.' ORDER BY id DESC LIMIT 21 OFFSET ?',$values);
        $more=count($requests)>20;$requests=array_slice($requests,0,20);
        foreach($requests as $r) {
            $advisories[$r['id']]=aper_query($conn,"SELECT DISTINCT i.branch_code,i.schedule_year,i.month_no FROM ".fcal_t('inventories')." i JOIN ".fcal_t('personnel_assignments')." a ON a.inventory_id=i.id WHERE a.employee_id=? AND i.inventory_date IS NULL AND (i.schedule_year*100+i.month_no) BETWEEN ? AND ? ORDER BY i.schedule_year,i.month_no,i.branch_code LIMIT 12",[$r['employee_id'],str_replace('-','',substr($r['date_from'],0,7)),str_replace('-','',substr($r['date_to'],0,7))]);
        }
    }
}catch(Throwable $e){error_log('ORDESK time off list: '.$e->getMessage());$error='Requests could not be loaded. Please retry.';}
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->format('Y-m-d');
$formKey=is_string($post['request_key']??null)&&preg_match('/^[a-f0-9]{64}$/D',$post['request_key'])?$post['request_key']:bin2hex(random_bytes(32));
function acn_form_value($name,$default='') { global $post;return acal_h(is_string($post[$name]??null)?$post[$name]:$default); }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Head Office &amp; RD/Leave | ORDESK</title><link rel="icon" href="assets/favicon.ico?v=20260608"><link rel="stylesheet" href="assets/audit_calendar.css?v=2.927"><link rel="stylesheet" href="assets/audit_field_operations.css?v=2.782"><link rel="stylesheet" href="assets/audit_time_off.css?v=2.783"></head>
<body><!-- patch-v2.783-head-office-requests --><?php include __DIR__.'/sidebar.php'; ?><main class="main"><div class="af-app acn-app">
<header class="af-heading"><div><p class="af-eyebrow"><?php echo strtoupper(fcal_profile()['label']); ?> CALENDAR</p><h1><?=$view==='ho'?'Head Office':($view==='review'?'RD/Leave Review':'My RD/Leave Requests')?></h1><p><?=$view==='ho'?'Schedule Head Office work for your team.':'Request a Rest Day or Leave and track the TC decision.'?></p></div><a class="btn" href="<?php echo fcal_profile()['route']; ?>?view=<?=af_coordinator()?'dashboard':'mine'?>">Back to Calendar</a></header>
<nav class="af-nav" aria-label="Daily schedules and requests"><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=mine" <?=$view==='mine'?'aria-current="page"':''?>>My Requests</a><?php if($tc):?><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=review" <?=$view==='review'?'aria-current="page"':''?>>TC Review</a><?php endif;?><?php if($ho):?><a href="<?php echo fcal_profile()['route']; ?>?view=dashboard&amp;workspace=calendar&amp;ho=1" <?=$view==='ho'?'aria-current="page"':''?>>Head Office</a><?php endif;?></nav>
<?php if($success!==''):?><p class="af-success" role="status"><?=acal_h($success)?></p><?php endif;?>
<?php if($error!==''):?><p class="af-error" role="alert"><?=acal_h($error)?></p><?php endif;?>
<?php if($ready && $view==='ho'):?>
<section class="af-card"><h2>Add Head Office activity</h2><form method="post" action="<?php echo fcal_profile()['time_off_route']; ?>?view=ho" class="acn-form"><?=csrf_field()?><input type="hidden" name="action" value="create_ho"><input type="hidden" name="request_key" value="<?=acal_h($formKey)?>">
<div class="acn-fields"><label>Date<input type="date" name="activity_date" min="2000-01-01" max="2100-12-31" required value="<?=acn_form_value('activity_date',$today)?>"></label><label>Time (optional)<input name="time_text" maxlength="40" placeholder="For example, 8-5" value="<?=acn_form_value('time_text')?>"></label></div>
<fieldset><legend>Staff</legend><div class="acn-staff"><?php foreach($staff as $s):?><label><input type="checkbox" name="staff_ids[]" value="<?=(int)$s['id']?>" <?=in_array((string)$s['id'],is_array($post['staff_ids']??null)?$post['staff_ids']:[],true)?'checked':''?>> <span><?=acal_h($s['full_name'].' ('.$s['employee_code'].')')?></span></label><?php endforeach;?></div><?php if(!$staff):?><p class="af-empty">No active staff available.</p><?php endif;?></fieldset>
<p class="af-muted">Existing daily activities or dated branch assignments must be resolved before saving. Check any month-only branch assignments with your team.</p><button class="btn af-primary" <?=$staff?'':'disabled'?>>Save Head Office</button></form></section>
<?php elseif($ready && $view==='mine'):?>
<?php if($person && $canRequest):?><section class="af-card"><h2>New request</h2><form method="post" action="<?php echo fcal_profile()['time_off_route']; ?>?view=mine" class="acn-form"><?=csrf_field()?><input type="hidden" name="action" value="submit_request"><input type="hidden" name="request_key" value="<?=acal_h($formKey)?>">
<p><strong><?=acal_h($person['full_name'])?></strong></p><div class="acn-fields"><label>Request type<select name="request_type" required><option value="RD" <?=($post['request_type']??'')==='RD'?'selected':''?>>RD / Rest Day</option><option value="LWP" <?=($post['request_type']??'')==='LWP'?'selected':''?>>Leave with pay</option><option value="LWOP" <?=($post['request_type']??'')==='LWOP'?'selected':''?>>Leave without pay</option></select></label><span class="af-muted">Full days, up to 31 consecutive calendar days.</span><label>From<input type="date" name="date_from" min="<?=$today?>" max="2100-12-31" required value="<?=acn_form_value('date_from',$today)?>"></label><label>Through (inclusive)<input type="date" name="date_to" min="<?=$today?>" max="2100-12-31" required value="<?=acn_form_value('date_to',$today)?>"></label></div>
<label>Reason<textarea name="reason" maxlength="500" rows="3" required><?=acn_form_value('reason')?></textarea></label><p class="af-muted">Only approved requests appear in your Calendar. Existing daily activities or dated inventory assignments block conflicting requests.</p><button class="btn af-primary">Submit to TC</button></form></section>
<?php else:?><p class="af-notice">New requests require an active linked <?php echo fcal_profile()['label']; ?> employee and Calendar manage access. Contact your <?php echo fcal_profile()['label']; ?> Coordinator. Your existing requests are shown below.</p><?php endif;?>
<?php endif;?>
<?php if($ready && $view!=='ho'):?>
<section><h2><?=$view==='review'?'Team requests':'Request history'?></h2>
<?php if($view==='review'):?><nav class="af-nav" aria-label="Request status"><?php foreach(['PENDING'=>'Pending','APPROVED'=>'Approved','REJECTED'=>'Rejected','RESCHEDULED'=>'Rescheduled by TC'] as $key=>$label):?><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=review&amp;status=<?=$key?>" <?=$status===$key?'aria-current="page"':''?>><?=$label?></a><?php endforeach;?></nav><?php endif;?>
<?php if(!$requests):?><p class="af-empty">No requests found.</p><?php endif;?><div class="acn-requests">
<?php foreach($requests as $r):?><article class="af-card"><header class="acn-request-head"><div><h3>#<?=(int)$r['id']?> Â· <?=acal_h(acn_type_label($r['request_type']))?></h3><p><?=acal_h($r['employee_name'])?></p></div><span class="af-status" data-acn-status="<?=acal_h($r['status'])?>"><?=acal_h($r['status']==='RESCHEDULED'?'Rescheduled by TC':ucfirst(strtolower($r['status'])))?></span></header><p><strong><?=acal_h($r['date_from'])?> â†’ <?=acal_h($r['date_to'])?></strong> (inclusive)</p>
<details><summary>Request and decision details</summary><dl class="acn-details"><dt>Submitted</dt><dd><?=acal_h($r['created_at'])?> Â· <?=acal_h($r['requester_name'])?></dd><dt>Reason</dt><dd class="acn-text"><?=acal_h($r['reason'])?></dd><?php if($r['status']!=='PENDING'):?><dt>Decision</dt><dd><?=acal_h($r['decision_at'])?> Â· <?=acal_h($r['reviewer_name'])?></dd><dt>TC remarks</dt><dd class="acn-text"><?=acal_h($r['decision_reason']?:'None')?></dd><?php endif;?></dl></details>
<?php if($advisories[$r['id']]??[]):?><p class="af-notice">Month-only inventory assignments also need review: <?=acal_h(implode(', ',array_map(fn($a)=>$a['branch_code'].' '.$a['schedule_year'].'-'.str_pad($a['month_no'],2,'0',STR_PAD_LEFT),$advisories[$r['id']])))?>.</p><?php endif;?>
<?php if($tc && $view==='review' && $r['status']==='PENDING'):?>
<?php if(acn_self_request($conn,$r,$actor)):?><p class="af-notice">Another authorized TC must review your request.</p><?php else:?><form method="post" action="<?php echo fcal_profile()['time_off_route']; ?>?view=review&amp;status=<?=acal_h($status)?>" class="acn-form"><?=csrf_field()?><input type="hidden" name="action" value="decide_request"><input type="hidden" name="request_id" value="<?=(int)$r['id']?>"><label>TC remarks (required to reject)<textarea name="decision_reason" rows="2" maxlength="500"></textarea></label><div class="acn-actions"><button class="btn af-primary" name="decision" value="APPROVED">Approve</button><button class="btn" name="decision" value="REJECTED">Reject</button></div></form><?php endif;?>
<?php endif;?></article><?php endforeach;?></div>
<nav class="af-nav" aria-label="Request pages"><?php if($page>1):?><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=<?=acal_h($view)?>&amp;status=<?=acal_h($status)?>&amp;page=<?=$page-1?>">Previous</a><?php endif;?><?php if($more):?><a href="<?php echo fcal_profile()['time_off_route']; ?>?view=<?=acal_h($view)?>&amp;status=<?=acal_h($status)?>&amp;page=<?=$page+1?>">Next</a><?php endif;?></nav></section>
<?php endif;?>
</div></main></body></html>
