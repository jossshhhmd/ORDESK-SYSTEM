<?php
/* PATCH V2 406: Dedicated Card Approval details page + ADL fallback approval fix. */
require_once __DIR__ . '/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/access.php';
require_once __DIR__ . '/helpers/security.php';
require_once __DIR__ . '/helpers/card_approvals.php';

cap_ensure_schema($conn);
ordesk_require_module_access('CARD_TICKETING', 'Only authorized Sales Payment Approval users can open this request.');
ordesk_require_module_manage_on_post('CARD_TICKETING');
require_csrf_for_post();

$user_id = intval($_SESSION['user_id'] ?? 0);
$full_name = trim((string)($_SESSION['full_name'] ?? ''));
$email = trim((string)($_SESSION['email'] ?? ''));
$role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
$department = strtoupper(trim((string)($_SESSION['department'] ?? '')));
$branch = strtoupper(trim((string)($_SESSION['branch'] ?? '')));
$is_admin = $role === 'ADMIN';
$is_billing = $is_admin || (in_array($role, ['STAFF','MANAGER'], true) && in_array($department, ['BILLING','BILLING AND COLLECTION'], true));
$is_branch = $role === 'RETAIL' && $branch !== '';
$approval_groups = cap_user_groups($conn, $user_id, $full_name, $department);
$view_groups = cap_user_view_groups($conn, $user_id, $full_name, $department, $role);
$is_adl_department = in_array($role, ['STAFF','MANAGER'], true) && $department === 'ADL';
$context = ['is_admin'=>$is_admin,'is_billing'=>$is_billing,'is_branch'=>$is_branch,'branch'=>$branch,'approval_groups'=>$approval_groups,'view_groups'=>$view_groups];

function cv_flash($type,$message){ $_SESSION['card_'.$type]=$message; }
function cv_pull_flash($type){ $k='card_'.$type; if(!empty($_SESSION[$k])){$v=$_SESSION[$k];unset($_SESSION[$k]);return$v;} return''; }
function cv_safe_mode($mode,$isBranch,$isBilling){
    $mode=(string)$mode;
    $allowed=$isBranch?['my_cards','approved','declined','submit']:($isBilling?['all','pending','partial','approved','declined','reports','history']:['pending','approved','declined','history']);
    return in_array($mode,$allowed,true)?$mode:($isBranch?'my_cards':($isBilling?'all':'pending'));
}

$ticket_id = intval($_GET['id'] ?? $_POST['ticket_id'] ?? 0);
$return_mode = cv_safe_mode($_GET['return_mode'] ?? $_POST['return_mode'] ?? '', $is_branch, $is_billing);
$ticket = $ticket_id > 0 ? cap_get_ticket($conn,$ticket_id) : null;
if (!$ticket || !cap_can_view_ticket($conn,$ticket,$context)) {
    http_response_code(404);
    ordesk_forbidden('Sales Payment Approval request not found or not available to your account.');
}

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=trim((string)($_POST['action']??''));

    if ($action==='payment_decision') {
        if (!cap_is_new_flow($ticket)) {
            cv_flash('error','This request does not use the payment-routing workflow.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
        }
        if (strtoupper((string)$ticket['status'])==='DECLINED') {
            cv_flash('error','This Sales Payment Approval is already declined. No further payment decision is required.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
        }
        $payment_id=intval($_POST['payment_id']??0);
        $decision=strtoupper(trim((string)($_POST['decision']??'')));
        $remarks=trim((string)($_POST['remarks']??''));
        if (!in_array($decision,['APPROVED','DECLINED'],true)) {
            cv_flash('error','Invalid payment approval decision.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
        }
        if ($decision==='DECLINED' && $remarks==='') {
            cv_flash('error','Remarks are required when declining a payment component.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode).'#payment-'.$payment_id); exit;
        }
        $payment=cap_get_payment($conn,$payment_id);
        if (!$payment || intval($payment['ticket_id'])!==$ticket_id || !cap_can_decide_payment($payment,$context)) {
            cv_flash('error','This payment component is not pending for your approval group.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
        }
        $now=date('Y-m-d H:i:s');
        $stmt=mysqli_prepare($conn,"UPDATE billing_card_ticket_payments SET approval_status=?,decision_by=?,decision_by_email=?,decision_at=?,decision_remarks=? WHERE id=? AND ticket_id=? AND approval_status='PENDING'");
        mysqli_stmt_bind_param($stmt,'sisssii',$decision,$user_id,$email,$now,$remarks,$payment_id,$ticket_id);
        if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt)>0) {
            $method=(string)$payment['payment_method'];
            $detail=$method.' payment ₱'.number_format((float)$payment['amount'],2).' '.$decision.'.'.($remarks!==''?' Remarks: '.$remarks:'');
            cap_log($conn,$ticket_id,$ticket['ticket_no'],'PAYMENT_'.$decision,$ticket['status'],$ticket['status'],$detail,$user_id,$email);
            $newOverall=cap_recalculate_ticket_status($conn,$ticket_id,$user_id,$email);
            cv_flash('success',$method.' payment '.strtolower($decision).'. Overall status: '.cap_status_label($newOverall).'.');
        } else cv_flash('error','Unable to save the payment decision. It may already have been updated.');
        header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode).'#payment-'.$payment_id); exit;
    }

    if ($action==='billing_comment' && $is_billing) {
        $comment=trim((string)($_POST['comment']??''));
        if ($comment==='') {
            cv_flash('error','Billing comment cannot be empty.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode).'#billing-comments'); exit;
        }
        if (mb_strlen($comment)>4000) $comment=mb_substr($comment,0,4000);
        $stmt=mysqli_prepare($conn,"INSERT INTO billing_card_ticket_comments (ticket_id,ticket_no,comment,created_by,created_by_email,created_by_name,created_by_role,created_by_department) VALUES (?,?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($stmt,'ississss',$ticket_id,$ticket['ticket_no'],$comment,$user_id,$email,$full_name,$role,$department);
        if (mysqli_stmt_execute($stmt)) {
            cap_log($conn,$ticket_id,$ticket['ticket_no'],'BILLING_COMMENT',$ticket['status'],$ticket['status'],$comment,$user_id,$email);
            cv_flash('success','Billing comment posted. Branch and approvers can see it.');
        } else cv_flash('error','Unable to post Billing comment.');
        header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode).'#billing-comments'); exit;
    }

    if ($action==='adl_legacy_decision' && cap_is_adl_v403_flow($ticket) && ($is_adl_department || in_array('ADL_APPROVER',$approval_groups,true))) {
        $decision=strtoupper(trim((string)($_POST['decision']??'')));
        $remarks=trim((string)($_POST['remarks']??''));
        if (!in_array($decision,['APPROVED','DECLINED'],true) || ($decision==='DECLINED' && $remarks==='')) {
            cv_flash('error','A valid ADL decision is required; remarks are required for decline.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
        }
        if (strtoupper((string)$ticket['status'])!=='PENDING_ADL_APPROVAL') {
            cv_flash('error','This previous-flow request already has an ADL decision.');
            header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
        }
        $now=date('Y-m-d H:i:s');$adl=$decision;
        $stmt=mysqli_prepare($conn,"UPDATE billing_card_tickets SET status=?,adl_status=?,adl_decision_by=?,adl_decision_by_email=?,adl_decision_at=?,adl_remarks=?,updated_by=?,updated_by_email=? WHERE id=? AND status='PENDING_ADL_APPROVAL'");
        mysqli_stmt_bind_param($stmt,'ssisssisi',$decision,$adl,$user_id,$email,$now,$remarks,$user_id,$email,$ticket_id);
        if (mysqli_stmt_execute($stmt)&&mysqli_stmt_affected_rows($stmt)>0){cap_log($conn,$ticket_id,$ticket['ticket_no'],'ADL_'.$decision,'PENDING_ADL_APPROVAL',$decision,$remarks,$user_id,$email);cv_flash('success','Previous-flow Sales Payment Approval '.strtolower($decision).'.');}
        else cv_flash('error','Unable to save ADL decision.');
        header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
    }

    if ($action==='billing_legacy_approval' && $is_billing && !cap_is_new_flow($ticket) && !cap_is_adl_v403_flow($ticket)) {
        $next=strtoupper(trim((string)($_POST['next_status']??'')));$code=trim((string)($_POST['approval_code']??''));$remarks=trim((string)($_POST['remarks']??''));
        if(!in_array($next,['FIRST_APPROVED','APPROVED','REJECTED','CANCELLED'],true)){cv_flash('error','Invalid legacy Sales Payment Approval status.');header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode));exit;}
        $old=strtoupper((string)$ticket['status']);$now=date('Y-m-d H:i:s');
        if($next==='FIRST_APPROVED'){$stmt=mysqli_prepare($conn,"UPDATE billing_card_tickets SET status=?,first_status='APPROVED',first_date=?,first_approval_code=?,first_approved_by=?,first_approved_by_email=?,billing_remarks=CONCAT(COALESCE(billing_remarks,''),'\n',?),updated_by=?,updated_by_email=? WHERE id=?");mysqli_stmt_bind_param($stmt,'sssissisi',$next,$now,$code,$user_id,$email,$remarks,$user_id,$email,$ticket_id);}
        elseif($next==='APPROVED'){$stmt=mysqli_prepare($conn,"UPDATE billing_card_tickets SET status=?,second_status='APPROVED',second_date=?,second_approval_code=?,second_approved_by=?,second_approved_by_email=?,billing_remarks=CONCAT(COALESCE(billing_remarks,''),'\n',?),updated_by=?,updated_by_email=? WHERE id=?");mysqli_stmt_bind_param($stmt,'sssissisi',$next,$now,$code,$user_id,$email,$remarks,$user_id,$email,$ticket_id);}
        else{$stmt=mysqli_prepare($conn,"UPDATE billing_card_tickets SET status=?,billing_remarks=CONCAT(COALESCE(billing_remarks,''),'\n',?),updated_by=?,updated_by_email=? WHERE id=?");mysqli_stmt_bind_param($stmt,'ssisi',$next,$remarks,$user_id,$email,$ticket_id);}
        if(mysqli_stmt_execute($stmt)){cap_log($conn,$ticket_id,$ticket['ticket_no'],'LEGACY_BILLING_APPROVAL',$old,$next,$remarks.($code?' | Code: '.$code:''),$user_id,$email);cv_flash('success','Legacy Sales Payment Approval updated.');}else cv_flash('error','Unable to update legacy Sales Payment Approval.');
        header('Location: card_ticket_view.php?id='.$ticket_id.'&return_mode='.rawurlencode($return_mode)); exit;
    }
}

$ticket=cap_get_ticket($conn,$ticket_id);
$payments=cap_is_new_flow($ticket)?cap_get_payments($conn,$ticket_id):[];
$comments=cap_rows_prepared($conn,"SELECT * FROM billing_card_ticket_comments WHERE ticket_id=? ORDER BY created_at ASC,id ASC",'i',$ticket_id);
$logs=cap_rows_prepared($conn,"SELECT * FROM billing_card_ticket_logs WHERE ticket_id=? ORDER BY created_at DESC,id DESC LIMIT 80",'i',$ticket_id);
$success=cv_pull_flash('success');$error=cv_pull_flash('error');
$status=strtoupper((string)$ticket['status']);
$backUrl='card_ticketing.php?mode='.rawurlencode($return_mode);

function cv_attachment($path,$name){
    if(!$path){echo '<span class="pill gray">No attachment</span>';return;}
    $isImg=preg_match('/\.(jpe?g|png|webp|gif)$/i',(string)$path);
    echo '<div class="attachment-block"><div>'.($isImg?'<a class="thumb" href="'.cap_h($path).'" target="_blank"><img src="'.cap_h($path).'" alt="Attachment"></a>':'').'<div><b>'.cap_h($name?:'Attachment').'</b><small>Supporting document</small></div></div><a class="btn btn-light" href="'.cap_h($path).'" target="_blank">Open Attachment</a></div>';
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo cap_h($ticket['ticket_no']); ?> - Sales Payment Approval</title><link rel="icon" type="image/x-icon" href="assets/favicon.ico?v=20260608"><link rel="icon" type="image/png" sizes="48x48" href="assets/favicon-48x48.png?v=20260608"><link rel="icon" type="image/png" sizes="32x32" href="assets/favicon-32x32.png?v=20260608"><link rel="icon" type="image/png" sizes="16x16" href="assets/favicon-16x16.png?v=20260608"><link rel="apple-touch-icon" sizes="180x180" href="assets/apple-touch-icon.png?v=20260608">
<style>
:root{--blue:#244a95;--blue2:#1268dc;--line:#dce7fa;--muted:#667085;--bg:#f4f7fd}*{box-sizing:border-box}body{margin:0;font-family:Inter,Arial,sans-serif;background:var(--bg);color:#1d2939}.main{margin-left:260px;padding:28px;min-height:100vh}.hero,.panel{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 6px 20px rgba(15,35,80,.05)}.hero{padding:20px 22px;margin-bottom:16px}.hero-top{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap}.hero h1{margin:8px 0 4px;color:var(--blue);font-size:25px}.hero p{margin:0;color:var(--muted);font-size:11px;font-weight:700}.back{display:inline-flex;text-decoration:none;color:#244a95;font-size:10px;font-weight:900;background:#eef3fb;padding:9px 11px;border-radius:10px}.panel{padding:19px;margin-bottom:15px}.panel h2,.panel h3{margin:0;color:var(--blue)}.panel-sub{margin:5px 0 15px;color:var(--muted);font-size:10px;font-weight:700}.pill{display:inline-flex;align-items:center;padding:6px 9px;border-radius:999px;font-size:9px;font-weight:900;border:1px solid transparent}.blue{background:#edf3ff;color:#244a95;border-color:#dce7fa}.green{background:#e8f8ed;color:#147a32;border-color:#bfe8ca}.red{background:#ffe9e9;color:#9b1c1c;border-color:#ffd1d1}.amber{background:#fff3d6;color:#8a5b00;border-color:#f4d487}.gray{background:#eef1f6;color:#475467;border-color:#dbe3ef}.message,.error{padding:12px 14px;border-radius:12px;margin-bottom:14px;font-size:11px;font-weight:800}.message{background:#eaf8ee;color:#147a32;border:1px solid #bfe8ca}.error{background:#fff0f0;color:#a51522;border:1px solid #ffcfd3}.summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.info{border:1px solid #e1e8f7;border-radius:12px;background:#fbfdff;padding:12px}.info span{display:block;color:#667085;font-size:8px;font-weight:900;text-transform:uppercase}.info b{display:block;color:#0b2453;font-size:11px;margin-top:5px;overflow-wrap:anywhere}.money-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.money{border:1px solid #e1e8f7;border-radius:12px;padding:14px;background:#fbfdff}.money span{display:block;color:#667085;font-size:8px;text-transform:uppercase;font-weight:900}.money strong{display:block;margin-top:5px;font-size:18px;color:#344054}.money.final{background:#edf7ff;border-color:#c9defa}.money.final strong{color:#1268dc}.payment-list{display:grid;gap:12px}.payment-card{border:1px solid #dce7fa;border-radius:15px;background:#fff;overflow:hidden}.payment-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;padding:14px;background:#f8fbff;border-bottom:1px solid #e7eef9}.payment-head h3{font-size:15px}.payment-head p{margin:4px 0 0;color:#667085;font-size:9px;font-weight:700}.payment-body{padding:14px}.payment-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:9px;margin-bottom:12px}.approval-box{padding:12px;border:1px solid #e1e8f7;border-radius:12px;background:#fbfdff;margin-top:10px}.approval-box strong{color:#244a95}.approval-box p{margin:5px 0 0;color:#475467;font-size:10px;line-height:1.45}.decision-form{margin-top:12px;padding:13px;border:1px solid #cfe0fb;border-radius:12px;background:#f8fbff}.decision-form textarea,.comment-form textarea,.legacy-form input{width:100%;border:1px solid #d5dce8;border-radius:10px;padding:10px;font:inherit;font-size:11px;min-height:75px}.decision-form label,.comment-form label,.legacy-form label{display:block;font-size:9px;font-weight:900;color:#344054;margin-bottom:6px}.button-row{display:flex;gap:8px;flex-wrap:wrap;margin-top:9px}.btn{border:0;border-radius:9px;padding:9px 12px;text-decoration:none;font-size:9px;font-weight:900;cursor:pointer;display:inline-flex;align-items:center}.btn-primary{background:linear-gradient(135deg,#1268dc,#244a95);color:#fff}.btn-reject{background:#dc2f45;color:#fff}.btn-light{background:#eef3fb;color:#244a95}.attachment-block{display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid #e1e8f7;border-radius:11px;padding:10px;background:#fbfdff;flex-wrap:wrap}.attachment-block>div{display:flex;align-items:center;gap:10px}.attachment-block b{display:block;color:#244a95;font-size:10px}.attachment-block small{display:block;color:#667085;font-size:8px;margin-top:3px}.thumb img{width:70px;height:52px;object-fit:cover;border-radius:8px;border:1px solid #dce7fa}.comments{border:1px solid #dce7fa;border-radius:14px;overflow:hidden}.comment-head{display:flex;justify-content:space-between;padding:12px 14px;background:#f8fbff;border-bottom:1px solid #e7eef9}.comment-thread{padding:13px}.comment-item{padding:10px;border:1px solid #e8edf6;border-radius:10px;background:#fbfdff;margin-bottom:8px}.comment-item .meta{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}.comment-item .meta b{font-size:9px;color:#244a95}.comment-item .meta span{font-size:8px;color:#667085;font-weight:700}.comment-item p{font-size:10px;line-height:1.45;margin:6px 0 0;color:#344054}.comment-form{padding:13px;border-top:1px solid #e7eef9;background:#fbfdff}.empty{text-align:center;color:#98a2b3;font-size:10px;font-weight:800;padding:18px}.activity{display:grid;gap:8px}.activity-item{border:1px solid #e8edf6;border-radius:10px;padding:10px}.activity-item b{font-size:9px;color:#244a95}.activity-item small{display:block;color:#667085;font-size:8px;margin-top:2px}.activity-item p{margin:5px 0 0;font-size:9px;color:#475467;line-height:1.45}.legacy-warning{padding:11px 13px;border:1px solid #f2d391;background:#fff8e6;color:#7a4b00;border-radius:11px;margin-bottom:12px;font-size:10px}.legacy-form{padding:12px;background:#fbfdff;border:1px solid #e1e8f7;border-radius:12px;margin-top:10px}.legacy-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.section-head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap;margin-bottom:14px}
@media(max-width:1100px){.summary-grid,.payment-grid,.money-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:760px){.main{margin-left:0;padding:16px}.summary-grid,.payment-grid,.money-grid,.legacy-grid{grid-template-columns:1fr}.panel{padding:14px}.hero h1{font-size:21px}}
</style></head><body>
<?php include __DIR__.'/sidebar.php'; ?>
<main class="main">
<section class="hero"><div class="hero-top"><div><a class="back" href="<?php echo cap_h($backUrl); ?>">← Back to Monitoring</a><h1><?php echo cap_h($ticket['ticket_no']); ?></h1><p><?php echo cap_h($ticket['request_branch']); ?> • Submitted <?php echo cap_h(cap_date($ticket['created_at'])); ?> • SI <?php echo cap_h($ticket['si_number']?:'-'); ?></p></div><span class="pill <?php echo cap_h(cap_status_class($ticket['status'])); ?>"><?php echo cap_h(cap_status_label($ticket['status'])); ?></span></div></section>
<?php if($success): ?><div class="message"><?php echo cap_h($success); ?></div><?php endif; ?><?php if($error): ?><div class="error"><?php echo cap_h($error); ?></div><?php endif; ?>

<section class="panel"><div class="section-head"><div><h2>Request Information</h2><p class="panel-sub">Submitted by the Branch. Branch and submission time are server-recorded.</p></div></div><div class="summary-grid"><div class="info"><span>Branch</span><b><?php echo cap_h($ticket['request_branch']); ?></b></div><div class="info"><span>Submitted</span><b><?php echo cap_h(cap_date($ticket['created_at'])); ?></b></div><div class="info"><span>SI Number</span><b><?php echo cap_h($ticket['si_number']?:'-'); ?></b></div><div class="info"><span>Item Code</span><b><?php echo cap_h($ticket['item_code']?:'-'); ?></b></div></div></section>

<?php if(cap_is_new_flow($ticket)): ?>
<section class="panel"><div class="section-head"><div><h2>Amount & Discount</h2><p class="panel-sub">Final Amount is calculated from Original Amount less Discount.</p></div></div><div class="money-grid"><div class="money"><span>Original Amount</span><strong>₱<?php echo number_format(cap_original_amount($ticket),2); ?></strong></div><div class="money"><span>Discount</span><strong><?php echo number_format((float)$ticket['discount_percentage'],2); ?>%</strong></div><div class="money"><span>Discount Amount</span><strong>₱<?php echo number_format(cap_discount_amount($ticket),2); ?></strong></div><div class="money final"><span>Final Amount</span><strong>₱<?php echo number_format(cap_final_amount($ticket),2); ?></strong></div></div></section>
<section class="panel"><div class="section-head"><div><h2>Payment Breakdown</h2><p class="panel-sub">Each payment component has its own amount, proof, assigned approver, and decision.</p></div><span class="pill blue"><?php echo count($payments); ?> payment component(s)</span></div><div class="payment-list">
<?php foreach($payments as $index=>$payment): $pid=intval($payment['id']);$method=strtoupper((string)$payment['payment_method']);$pst=strtoupper((string)$payment['approval_status']);$members=cap_group_members($conn,$payment['approval_group']);$memberNames=array_map(function($u){return $u['full_name']?:$u['email'];},$members);$canDecide=cap_can_decide_payment($payment,$context)&&$status!=='DECLINED'; ?>
<article class="payment-card" id="payment-<?php echo $pid; ?>"><div class="payment-head"><div><h3>Payment <?php echo $index+1; ?> • <?php echo cap_h($method==='OTHER'&&$payment['other_method']?$payment['other_method']:$method); ?></h3><p><?php echo cap_h(cap_group_label($payment['approval_group'])); ?><?php if($memberNames): ?> • <?php echo cap_h(implode(' / ',$memberNames)); ?><?php endif; ?></p></div><span class="pill <?php echo cap_h(cap_status_class($pst)); ?>"><?php echo cap_h(cap_payment_status_label($pst)); ?></span></div><div class="payment-body"><div class="payment-grid"><div class="info"><span>Amount</span><b>₱<?php echo number_format((float)$payment['amount'],2); ?></b></div><div class="info"><span>Method</span><b><?php echo cap_h($method); ?></b></div><div class="info"><span>Card Term</span><b><?php echo cap_h($payment['card_term']?:'-'); ?></b></div><div class="info"><span>Assigned Approver</span><b><?php echo cap_h(cap_group_label($payment['approval_group'])); ?></b></div></div><?php cv_attachment($payment['attachment_path'],$payment['attachment_name']); ?>
<div class="approval-box"><strong>Decision</strong><p><?php if($pst==='PENDING'): ?>Waiting for assigned approver.<?php else: ?><?php echo cap_h($pst); ?> by <?php echo cap_h($payment['decision_by_email']?:'-'); ?> on <?php echo cap_h(cap_date($payment['decision_at'])); ?><?php if(trim((string)$payment['decision_remarks'])!==''): ?><br>Remarks: <?php echo nl2br(cap_h($payment['decision_remarks'])); ?><?php endif; ?><?php endif; ?></p></div>
<?php if($canDecide): ?><form method="POST" class="decision-form" data-decision-form><?php echo csrf_field(); ?><input type="hidden" name="action" value="payment_decision"><input type="hidden" name="ticket_id" value="<?php echo $ticket_id; ?>"><input type="hidden" name="payment_id" value="<?php echo $pid; ?>"><input type="hidden" name="return_mode" value="<?php echo cap_h($return_mode); ?>"><label>Decision Remarks <span style="color:#98a2b3">(required for Decline)</span></label><textarea name="remarks" maxlength="4000" placeholder="Add approval remarks or decline reason..."></textarea><div class="button-row"><button class="btn btn-reject" type="submit" name="decision" value="DECLINED">Decline</button><button class="btn btn-primary" type="submit" name="decision" value="APPROVED">Approve</button></div></form><?php elseif($pst==='PENDING'&&$status==='DECLINED'): ?><div class="approval-box"><p>No further approval is required because another payment component was declined.</p></div><?php endif; ?>
</div></article><?php endforeach; ?></div></section>
<?php elseif(cap_is_adl_v403_flow($ticket)): ?>
<section class="panel"><div class="legacy-warning"><b>Previous ADL Sales Payment Approval Flow.</b> This request was created before split-payment routing and is preserved without conversion.</div><div class="summary-grid"><div class="info"><span>Total Amount</span><b>₱<?php echo number_format((float)$ticket['amount'],2); ?></b></div><div class="info"><span>Discount</span><b><?php echo number_format((float)$ticket['discount_percentage'],2); ?>%</b></div><div class="info"><span>Mode of Payment</span><b><?php echo cap_h($ticket['mode_of_payment']?:$ticket['terms_of_payment']?:'-'); ?></b></div><div class="info"><span>ADL Status</span><b><?php echo cap_h(cap_status_label($ticket['status'])); ?></b></div></div><div style="margin-top:12px"><?php cv_attachment($ticket['attachment_path'],$ticket['attachment_name']); ?></div>
<?php if($status==='PENDING_ADL_APPROVAL'&&($is_adl_department||in_array('ADL_APPROVER',$approval_groups,true))): ?><form method="POST" class="legacy-form" data-decision-form><?php echo csrf_field(); ?><input type="hidden" name="action" value="adl_legacy_decision"><input type="hidden" name="ticket_id" value="<?php echo $ticket_id; ?>"><input type="hidden" name="return_mode" value="<?php echo cap_h($return_mode); ?>"><label>ADL Remarks</label><textarea name="remarks" maxlength="4000"></textarea><div class="button-row"><button class="btn btn-reject" type="submit" name="decision" value="DECLINED">Decline</button><button class="btn btn-primary" type="submit" name="decision" value="APPROVED">Approve</button></div></form><?php endif; ?></section>
<?php else: ?>
<section class="panel"><div class="legacy-warning"><b>Legacy Billing Sales Payment Approval Record.</b> This record uses the previous Billing approval workflow and remains supported for historical continuity.</div><div class="summary-grid"><div class="info"><span>Amount</span><b>₱<?php echo number_format((float)$ticket['amount'],2); ?></b></div><div class="info"><span>Terms</span><b><?php echo cap_h($ticket['terms_of_payment']?:'-'); ?></b></div><div class="info"><span>First Status</span><b><?php echo cap_h($ticket['first_status']?:'-'); ?></b></div><div class="info"><span>Final Status</span><b><?php echo cap_h($ticket['second_status']?:'-'); ?></b></div></div><div style="margin-top:12px"><?php cv_attachment($ticket['attachment_path'],$ticket['attachment_name']); ?></div><?php if($is_billing&&in_array($status,['PENDING','FIRST_APPROVED'],true)): ?><form method="POST" class="legacy-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_legacy_approval"><input type="hidden" name="ticket_id" value="<?php echo $ticket_id; ?>"><input type="hidden" name="return_mode" value="<?php echo cap_h($return_mode); ?>"><div class="legacy-grid"><div><label>Approval Code</label><input name="approval_code"></div><div><label>Remarks</label><input name="remarks"></div></div><div class="button-row"><?php if($status==='PENDING'): ?><button class="btn btn-primary" name="next_status" value="FIRST_APPROVED">First Approve</button><?php else: ?><button class="btn btn-primary" name="next_status" value="APPROVED">Final Approve</button><?php endif; ?><button class="btn btn-reject" name="next_status" value="REJECTED">Reject</button><button class="btn btn-light" name="next_status" value="CANCELLED">Cancel</button></div></form><?php endif; ?></section>
<?php endif; ?>

<section class="panel"><div class="section-head"><div><h2>Billing Comments</h2><p class="panel-sub">Visible to Branch, Billing, and the relevant approval users.</p></div><span class="pill gray"><?php echo count($comments); ?></span></div><div class="comments" id="billing-comments"><div class="comment-thread"><?php if($comments): foreach($comments as $c): ?><div class="comment-item"><div class="meta"><b><?php echo cap_h($c['created_by_name']?:$c['created_by_email']?:'Billing'); ?></b><span><?php echo cap_h(($c['created_by_department']?:'BILLING').' • '.cap_date($c['created_at'])); ?></span></div><p><?php echo nl2br(cap_h($c['comment'])); ?></p></div><?php endforeach; else: ?><div class="empty">No Billing comment yet.</div><?php endif; ?></div><?php if($is_billing): ?><form method="POST" class="comment-form"><?php echo csrf_field(); ?><input type="hidden" name="action" value="billing_comment"><input type="hidden" name="ticket_id" value="<?php echo $ticket_id; ?>"><input type="hidden" name="return_mode" value="<?php echo cap_h($return_mode); ?>"><label>Add Billing Comment</label><textarea name="comment" maxlength="4000" required placeholder="Write a comment for Branch and approvers..."></textarea><div class="button-row"><button class="btn btn-primary" type="submit">Post Comment</button></div></form><?php endif; ?></div></section>

<section class="panel"><div class="section-head"><div><h2>Activity History</h2><p class="panel-sub">Audit trail for this Sales Payment Approval.</p></div></div><div class="activity"><?php if($logs): foreach($logs as $log): ?><div class="activity-item"><b><?php echo cap_h(str_replace('_',' ',$log['action'])); ?></b><small><?php echo cap_h(cap_date($log['created_at'])); ?> • <?php echo cap_h($log['user_email']?:'System'); ?></small><?php if(trim((string)$log['details'])!==''): ?><p><?php echo nl2br(cap_h($log['details'])); ?></p><?php endif; ?></div><?php endforeach; else: ?><div class="empty">No activity yet.</div><?php endif; ?></div></section>
</main>
<script>document.querySelectorAll('[data-decision-form]').forEach(f=>f.addEventListener('submit',e=>{const s=e.submitter,r=f.querySelector('[name="remarks"]');if(s&&s.value==='DECLINED'&&r&&!r.value.trim()){e.preventDefault();r.required=true;r.focus();r.reportValidity();}else if(r)r.required=false;}));</script>
</body></html>
