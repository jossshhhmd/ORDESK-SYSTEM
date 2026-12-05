<?php
/* PATCH V2.761: Replenishment requires Note to Manager + attachments; guarded attachment download. */
/* PATCH V2 371: Barcode Request correction + same-ticket Branch resubmission. */
/* PATCH V2 370: Required attachment for Branch Barcode Requests. */
/* PATCH V2 369: Barcode Requests inside Stock Requests with non-inventory Pouch Delivery integration. */
/* PATCH 360: Stock Control Inventory UI/UX aligned with the Admin Office inventory workspace. */
/* PATCH 357: Custom module View/Manage guard. */
/* PATCH 354: Restore Stock Requests page controller/UI. The root route had been replaced by a helper-only file. */
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/stock_requests.php';
require_once __DIR__.'/helpers/barcode_requests.php';
require_once __DIR__.'/helpers/barcode_feedback.php';
require_once __DIR__.'/helpers/certificate_requests.php';

ordesk_require_login();
ordesk_require_module_access('STOCK_REQUESTS', 'You are not allowed to access Stock Requests.');
ordesk_require_module_manage_on_post("STOCK_REQUESTS");
// PHP discards both POST fields and files above post_max_size; reject without a save/CSRF bypass.
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && !$_POST && (in_array($_GET['mode']??'',['barcode','certificate','replenishment','docs'],true) || ($_SERVER['HTTP_X_ORDESK_FEEDBACK']??'')==='1') && (int)($_SERVER['CONTENT_LENGTH']??0)>bfi_ini_bytes(ini_get('post_max_size'))) {
    $message='The upload exceeds the server request limit. Resize photos or select fewer files, then submit again.';
    http_response_code(413);
    if(($_SERVER['HTTP_X_ORDESK_FEEDBACK']??'')==='1') {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        echo json_encode(['ok'=>false,'message'=>$message]);
    } else { header('Content-Type: text/plain; charset=utf-8'); echo $message; }
    exit;
}
require_csrf_for_post();

try {
    stockreq_ensure_schema($conn);
    barcode_ensure_schema($conn);
    certificate_ensure_schema($conn);
} catch (Throwable $e) {
    http_response_code(500);
    exit(function_exists('ordesk_is_production') && ordesk_is_production()
        ? 'Unable to initialize Stock Requests.'
        : stockreq_h($e->getMessage()));
}

$isAdmin = function_exists('ordesk_is_admin') && ordesk_is_admin();
$isBranch = stockreq_is_branch();
$isStock = stockreq_is_stock();
$isManager = stockreq_is_manager();
$isAdminOffice = stockreq_is_admin_office();
$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$currentBranch = function_exists('ordesk_current_branch') ? ordesk_current_branch() : strtoupper(trim((string)($_SESSION['branch'] ?? '')));

function srp_flash($type, $message) {
    $_SESSION['stock_request_flash'] = ['type'=>$type, 'message'=>$message];
}
function srp_take_flash() {
    $f = $_SESSION['stock_request_flash'] ?? null;
    unset($_SESSION['stock_request_flash']);
    return $f;
}
function srp_redirect($mode, $requestId=0) {
    $url = 'stock_requests.php?mode='.rawurlencode((string)$mode);
    if ((int)$requestId > 0) $url .= '&request_id='.(int)$requestId;
    header('Location: '.$url);
    exit;
}
function srp_type_label($type) {
    $map = [
        'BRANCH_MATERIAL'=>'Branch Materials',
        'BRANCH_SOLUTION'=>'Branch Goldsmith / Solution',
        'STOCK_REPLENISHMENT'=>'Stock Control Replenishment',
        'STOCK_DOCUMENT'=>'Document for Approval',
    ];
    return $map[strtoupper((string)$type)] ?? ucwords(strtolower(str_replace('_',' ',(string)$type)));
}
function srp_status_class($status) {
    $status = strtoupper((string)$status);
    if (in_array($status,['COMPLETED','MANAGER_APPROVED','READY_FOR_POUCH','IN_POUCH','RELEASED'],true)) return 'green';
    if (in_array($status,['MANAGER_DECLINED','CANCELLED'],true)) return 'red';
    if (in_array($status,['PENDING_MANAGER_APPROVAL','SUBMITTED','STOCK_PREPARING','ADMIN_PROCESSING','READY_FOR_RELEASE','MANAGER_PARTIALLY_APPROVED','IN_TRANSIT'],true)) return 'orange';
    return 'blue';
}
function srp_qty($n, $decimals=2) {
    return rtrim(rtrim(number_format((float)$n,$decimals,'.',''),'0'),'.');
}
function srp_note($r) { return (string)(($r['request_type']??'')==='STOCK_DOCUMENT' ? ($r['stock_notes']??'') : ($r['purpose']??'')); }
function srp_excerpt($t,$n=80) { $t=trim(preg_replace('/\s+/',' ',(string)$t)); if($t==='')return '—'; return (function_exists('mb_strlen')&&mb_strlen($t)>$n)?mb_substr($t,0,$n).'…':((!function_exists('mb_strlen')&&strlen($t)>$n)?substr($t,0,$n).'...':$t); }
function srp_doc_suffix($r) { return ($r['request_type']??'')==='STOCK_DOCUMENT' ? ' for "'.$r['purpose'].'"' : ''; }
function srp_date($value) {
    if (!$value) return '—';
    $ts = strtotime((string)$value);
    return $ts ? date('M d, Y h:i A',$ts) : (string)$value;
}
// Calendar days from ticket date to decision date (date parts only).
function srp_days_lapsed($from, $to) {
    $a = $from ? strtotime(substr((string)$from,0,10)) : false;
    $b = $to ? strtotime(substr((string)$to,0,10)) : false;
    if (!$a || !$b || $b < $a) return '—';
    $d = (int)round(($b - $a) / 86400);
    return $d === 0 ? 'Same day' : $d.' day'.($d === 1 ? '' : 's');
}
function srp_request_visible($r, $isAdmin, $isBranch, $isStock, $isManager, $isAdminOffice, $currentBranch, $currentUserId) {
    if (!$r) return false;
    if ($isAdmin) return true;
    $type = strtoupper((string)($r['request_type'] ?? ''));
    if ($type === 'STOCK_DOCUMENT') return $isManager || ($isStock && (int)($r['requested_by'] ?? 0) === (int)$currentUserId);
    if ($isBranch) {
        return in_array($type,['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)
            && strtoupper((string)($r['branch'] ?? '')) === strtoupper((string)$currentBranch);
    }
    if ($isStock) {
        return in_array($type,['BRANCH_MATERIAL','BRANCH_SOLUTION','STOCK_REPLENISHMENT'],true);
    }
    if ($isManager || $isAdminOffice) return $type === 'STOCK_REPLENISHMENT';
    return (int)($r['requested_by'] ?? 0) === (int)$currentUserId;
}
function srp_catalog_item($code, $cfg, $size=0) {
    $unit = strtoupper((string)($cfg['unit'] ?? 'UNIT'));
    return [
        'item_code'=>$code,
        'item_name'=>(string)($cfg['name'] ?? $code),
        'unit_type'=>$unit,
        'size_ml'=>(int)$size,
    ];
}
function srp_build_items_from_post($kind, $branch) {
    $qty = isset($_POST['qty']) && is_array($_POST['qty']) ? $_POST['qty'] : [];
    $sizes = isset($_POST['size_ml']) && is_array($_POST['size_ml']) ? $_POST['size_ml'] : [];
    $catalog = [];
    if ($kind === 'BRANCH_MATERIAL') {
        foreach (stockreq_material_catalog() as $code=>$cfg) $catalog[$code] = srp_catalog_item($code,$cfg,0);
        foreach (stockreq_gas_catalog() as $code=>$cfg) $catalog[$code] = srp_catalog_item($code,$cfg,0);
    } elseif ($kind === 'BRANCH_SOLUTION') {
        foreach (stockreq_solution_catalog() as $code=>$cfg) {
            $unit = strtoupper((string)($cfg['unit'] ?? 'UNIT'));
            $size = $unit === 'ML' ? (int)($sizes[$code] ?? 80) : 0;
            if ($unit === 'ML' && !in_array($size,[80,100],true)) $size = 80;
            $catalog[$code] = srp_catalog_item($code,$cfg,$size);
        }
    } elseif ($kind === 'STOCK_REPLENISHMENT') {
        foreach (stockreq_material_catalog() as $code=>$cfg) $catalog[$code] = srp_catalog_item($code,$cfg,0);
        foreach (stockreq_solution_catalog() as $code=>$cfg) {
            $unit = strtoupper((string)($cfg['unit'] ?? 'UNIT'));
            $catalog[$code] = srp_catalog_item($code,$cfg,$unit === 'ML' ? 1000 : 0);
        }
        foreach (stockreq_gas_catalog() as $code=>$cfg) $catalog[$code] = srp_catalog_item($code,$cfg,0);
    }
    $items=[];
    foreach ($catalog as $code=>$base) {
        $q = isset($qty[$code]) && is_numeric((string)$qty[$code]) ? (float)$qty[$code] : 0;
        if ($q <= 0) continue;
        if ($base['unit_type'] === 'UNIT' && abs($q-round($q))>0.00001) throw new Exception($base['item_name'].' quantity must be a whole number.');
        $base['qty']=$q;
        $items[]=$base;
    }
    return $items;
}
function srp_update_replenishment_release($conn, $requestId, $releasedByItem, $note='') {
    $requestId=(int)$requestId;
    $r=stockreq_get($conn,$requestId,true);
    if (!$r || $r['request_type']!=='STOCK_REPLENISHMENT') throw new Exception('Invalid replenishment request.');
    if (!in_array($r['status'],['MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','ADMIN_PROCESSING'],true)) throw new Exception('This request is not ready for Admin Office processing.');
    $items=stockreq_items($conn,$requestId);
    if (!$items) throw new Exception('This request has no items.');
    $positive=0;
    foreach ($items as $it) {
        $id=(int)$it['id'];
        $max = $it['approved_qty'] !== null ? (float)$it['approved_qty'] : (float)$it['requested_qty'];
        $raw = $releasedByItem[$id] ?? 0;
        if ($raw === '' || $raw === null) $raw=0;
        if (!is_numeric((string)$raw)) throw new Exception('Enter a valid release quantity for '.$it['item_name'].'.');
        $release=max(0,(float)$raw);
        if ($release-$max>0.0001) throw new Exception('Release quantity for '.$it['item_name'].' cannot exceed approved quantity ('.srp_qty($max).').');
        if ($release>0) $positive++;
        $stmt=mysqli_prepare($conn,"UPDATE stock_request_items SET released_qty=? WHERE id=? AND request_id=?");
        if (!$stmt) throw new Exception('Unable to prepare release quantity update.');
        mysqli_stmt_bind_param($stmt,'dii',$release,$id,$requestId);
        if (!mysqli_stmt_execute($stmt)) { $err=mysqli_stmt_error($stmt);mysqli_stmt_close($stmt);throw new Exception('Unable to save release quantity: '.$err); }
        mysqli_stmt_close($stmt);
    }
    if ($positive===0) throw new Exception('Enter at least one release quantity greater than zero.');
    $uid=(int)($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$note=trim((string)$note);
    $from=(string)$r['status'];
    $stmt=mysqli_prepare($conn,"UPDATE stock_requests SET status='READY_FOR_RELEASE',admin_action_by=?,admin_action_email=?,admin_notes=NULLIF(?,''),admin_action_at=NOW() WHERE id=? AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','ADMIN_PROCESSING')");
    if (!$stmt) throw new Exception('Unable to prepare Admin Office processing.');
    mysqli_stmt_bind_param($stmt,'issi',$uid,$email,$note,$requestId);
    if (!mysqli_stmt_execute($stmt) || mysqli_stmt_affected_rows($stmt)!==1) { mysqli_stmt_close($stmt);throw new Exception('Request status changed. Refresh and try again.'); }
    mysqli_stmt_close($stmt);
    stockreq_log($conn,$requestId,'ADMIN_PREPARED_RELEASE',$from,'READY_FOR_RELEASE',$note);
    return true;
}

// POST actions
// V2.697: dedicated feedback actions retain inputs and uploads on AJAX validation failure.
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && in_array($_POST['action']??'', ['barcode_feedback_submit','barcode_feedback_approve','barcode_feedback_update','barcode_feedback_retry'],true)) {
    $id=(int)($_POST['barcode_id']??0); $ok=false;
    try {
        if ($_POST['action']==='barcode_feedback_retry') bfi_retry_request($conn,$id);
        elseif ($_POST['action']==='barcode_feedback_submit') bfi_submit($conn,$id,$_POST,$_FILES['installation_photos']??[]);
        else bfi_review($conn,$id,$_POST,$_POST['action']==='barcode_feedback_approve'?'APPROVE':'REQUEST_UPDATE');
        $ok=true; $message=$_POST['action']==='barcode_feedback_retry'?'Installation feedback is ready.':'Installation feedback saved.';
        unset($_SESSION['barcode_feedback_draft'][$id]);
    } catch(Throwable $e) {
        error_log('Barcode installation feedback: '.$e->getMessage());
        $message=in_array(get_class($e),['InvalidArgumentException','RuntimeException','Exception'],true)?$e->getMessage():'Unable to save installation feedback. Please try again.';
        $_SESSION['barcode_feedback_draft'][$id]=array_filter(array_intersect_key($_POST,array_flip(['feedback_remarks','review_reason'])),'is_scalar');
    }
    if (($_SERVER['HTTP_X_ORDESK_FEEDBACK']??'')==='1') {
        header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
        http_response_code($ok?200:422); echo json_encode(['ok'=>$ok,'message'=>$message]); exit;
    }
    srp_flash($ok?'success':'error',$message.(!$ok && $_POST['action']==='barcode_feedback_submit'?' Please select photos again before retrying.':''));
    header('Location: stock_requests.php?mode=barcode&barcode_id='.$id.bfi_context_suffix().'#installation-feedback'); exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    $returnMode = strtolower(trim((string)($_POST['return_mode'] ?? '')));
    $requestId = (int)($_POST['request_id'] ?? 0);
    try {
        if ($action === 'create_branch_material' || $action === 'create_branch_solution') {
            if (!$isBranch && !$isAdmin) throw new Exception('Only Branch users can create Branch Stock Requests.');
            $type = $action === 'create_branch_solution' ? 'BRANCH_SOLUTION' : 'BRANCH_MATERIAL';
            $branch = $currentBranch;
            if ($branch==='') throw new Exception('Branch code is missing from your account.');
            $items = srp_build_items_from_post($type,$branch);
            $created = stockreq_create($conn,$type,$branch,$_POST['purpose'] ?? '',$items);
            srp_flash('success',$created['request_no'].' submitted to Stock Control.');
            srp_redirect('my');
        }
        if ($action === 'create_replenishment') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can create replenishment requests.');
            $_SESSION['stockreq_repl_draft']=['purpose'=>(string)($_POST['purpose'] ?? ''),'qty'=>array_map('strval',array_filter(is_array($_POST['qty'] ?? null)?$_POST['qty']:[],'is_scalar'))]; // keeps typed values after a validation error
            $items = srp_build_items_from_post('STOCK_REPLENISHMENT','STOCK CONTROL');
            $created = stockreq_create($conn,'STOCK_REPLENISHMENT','STOCK CONTROL',$_POST['purpose'] ?? '',$items,$_FILES['attachments'] ?? null);
            unset($_SESSION['stockreq_repl_draft']);
            srp_flash('success',$created['request_no'].' submitted for Manager approval.');
            srp_redirect('replenishment');
        }
        if ($action === 'create_document') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can send documents for Manager approval.');
            $_SESSION['stockreq_doc_draft']=['title'=>(string)($_POST['doc_title'] ?? ''),'note'=>(string)($_POST['doc_note'] ?? '')]; // keeps typed values after a validation error
            $created = stockreq_create($conn,'STOCK_DOCUMENT','STOCK CONTROL',$_POST['doc_title'] ?? '',[],$_FILES['attachments'] ?? null,$_POST['doc_note'] ?? '');
            unset($_SESSION['stockreq_doc_draft']);
            srp_flash('success','"'.trim((string)$_POST['doc_title']).'" ('.$created['request_no'].') sent to the Manager.');
            srp_redirect('docs');
        }
        if ($action === 'barcode_create') {
            if (!$isBranch && !$isAdmin) throw new Exception('Only Branch users can create Barcode Requests.');
            $created = barcode_create($conn,$currentBranch,$_POST['barcode_for_type'] ?? '',$_POST['barcode_for_ref'] ?? '',$_POST['barcode_for_label'] ?? '',$_POST['requested_qty'] ?? '',$_POST['date_needed'] ?? '',$_POST['branch_note'] ?? '',$_FILES['barcode_attachment'] ?? null);
            srp_flash('success',$created['request_no'].' submitted to Stock Control.');
            header('Location: stock_requests.php?mode=barcode&barcode_id='.(int)$created['id']);exit;
        }
        if (strpos($action,'certificate_') === 0) {
            $certIn=array_intersect_key($_POST,array_flip(['si_no','client_name','client_address','client_mobile','purchase_date','item_codes','branch_note']));
            $certId=(int)($_POST['certificate_id'] ?? 0); $cert=null;
            if (!certificate_ready($conn)) throw new Exception(CERTIFICATE_SETUP_MESSAGE);
            if ($action==='certificate_create') {
                if(!$isBranch&&!$isAdmin) throw new Exception('Only Branch users can create Certificate Requests.');
                $_SESSION['certificate_draft'][0]=$certIn;
                $created=certificate_create($conn,$currentBranch,$certIn);
                unset($_SESSION['certificate_draft'][0]);
                srp_flash('success',$created['request_no'].' submitted to Stock Control.');
                header('Location: stock_requests.php?mode=certificate&certificate_id='.(int)$created['id']);exit;
            }
            $cert=$certId>0?certificate_get($conn,$certId):null;
            if(!$cert) throw new Exception('Certificate Request not found.');
            $ownBranch=$isBranch&&strtoupper((string)$cert['branch'])===strtoupper($currentBranch);
            $stockOk=$isStock||$isAdmin;
            if($action==='certificate_resubmit'){
                if(!$ownBranch&&!$isAdmin) throw new Exception('You cannot resubmit this Certificate Request.');
                $_SESSION['certificate_draft'][$certId]=$certIn;
                certificate_resubmit($conn,$certId,$isAdmin?null:$currentBranch,$certIn);
                unset($_SESSION['certificate_draft'][$certId]);
                srp_flash('success',$cert['request_no'].' corrected and resubmitted to Stock Control.');
            } elseif($action==='certificate_cancel'){
                if(!$ownBranch&&!$isAdmin) throw new Exception('You cannot cancel this Certificate Request.');
                certificate_cancel($conn,$certId,$isAdmin?null:$currentBranch);
                srp_flash('success',$cert['request_no'].' cancelled.');
            } elseif($action==='certificate_feedback'){
                if(!$ownBranch) throw new Exception('Only the receiving Branch can submit certificate feedback.');
                certificate_submit_feedback($conn,$certId,$currentBranch,$_FILES['photo']??null,$_POST['remark']??'');
                srp_flash('success','Feedback saved for '.$cert['request_no'].'.');
            } elseif(!$stockOk) {
                throw new Exception('Only Stock Control can process Certificate Requests.');
            } elseif($action==='certificate_start'){
                certificate_start_preparing($conn,$certId,$_POST['stock_note']??'');
                srp_flash('success',$cert['request_no'].' is now being prepared.');
            } elseif($action==='certificate_return'){
                certificate_return_for_correction($conn,$certId,$_POST['stock_note']??'');
                srp_flash('success',$cert['request_no'].' returned to the Branch for correction.');
            } elseif($action==='certificate_ready'){
                certificate_mark_ready($conn,$certId,$_POST['stock_note']??'');
                srp_flash('success',$cert['request_no'].' is Done Printing and can be added to a Draft Pouch.');
            } elseif($action==='certificate_add_to_pouch'){
                $pouch=certificate_prepare_draft_pouch($conn,$certId);
                srp_flash('success',$cert['request_no'].' added to Draft Pouch '.$pouch['pouch_code'].'.');
            } else throw new Exception('Unsupported Certificate Request action.');
            header('Location: stock_requests.php?mode=certificate&certificate_id='.$certId);exit;
        }
        if (strpos($action,'barcode_') === 0) {
            $barcodeId=(int)($_POST['barcode_id'] ?? 0);
            if($barcodeId<=0) throw new Exception('Barcode Request ID is missing.');
            $barcode=barcode_get($conn,$barcodeId);
            if(!$barcode) throw new Exception('Barcode Request not found.');
            $sameBranch=strtoupper((string)($barcode['branch']??''))===strtoupper($currentBranch);
            if($action==='barcode_start'){
                if(!$isStock&&!$isAdmin)throw new Exception('Only Stock Control can start preparing Barcode Requests.');
                barcode_start_preparing($conn,$barcodeId,$_POST['stock_note']??'');
                srp_flash('success',$barcode['request_no'].' is now being prepared.');
            } elseif($action==='barcode_return_correction'){
                if(!$isStock&&!$isAdmin)throw new Exception('Only Stock Control can return Barcode Requests for correction.');
                barcode_return_for_correction($conn,$barcodeId,$_POST['correction_reason']??'');
                srp_flash('success',$barcode['request_no'].' returned to the Branch for correction.');
            } elseif($action==='barcode_resubmit'){
                if((!$isBranch||!$sameBranch)&&!$isAdmin)throw new Exception('You cannot resubmit this Barcode Request.');
                barcode_resubmit($conn,$barcodeId,$currentBranch,$_POST['barcode_for_type']??'',$_POST['barcode_for_ref']??'',$_POST['barcode_for_label']??'',$_POST['requested_qty']??'',$_POST['date_needed']??'',$_POST['branch_note']??'',$_FILES['barcode_attachment']??null,$isAdmin);
                srp_flash('success',$barcode['request_no'].' corrected and resubmitted to Stock Control.');
            } elseif($action==='barcode_mark_ready'){
                if(!$isStock&&!$isAdmin)throw new Exception('Only Stock Control can mark Barcode Requests ready.');
                barcode_mark_ready($conn,$barcodeId,$_POST['prepared_qty']??'',$_POST['stock_note']??'');
                srp_flash('success',$barcode['request_no'].' is ready to add to a Draft Pouch.');
            } elseif($action==='barcode_add_to_pouch'){
                if(!$isStock&&!$isAdmin)throw new Exception('Only Stock Control can add Barcode Requests to a Draft Pouch.');
                mysqli_begin_transaction($conn);
                try{$pouch=barcode_prepare_draft_pouch($conn,$barcodeId);mysqli_commit($conn);}catch(Throwable $e){mysqli_rollback($conn);throw $e;}
                srp_flash('success',$barcode['request_no'].' added to Draft Pouch '.$pouch['pouch_code'].'.');
            } elseif($action==='barcode_cancel'){
                if((!$isBranch||!$sameBranch)&&!$isAdmin)throw new Exception('You cannot cancel this Barcode Request.');
                barcode_cancel($conn,$barcodeId,$currentBranch,$isAdmin);
                srp_flash('success',$barcode['request_no'].' cancelled.');
            } else throw new Exception('Unsupported Barcode Request action.');
            header('Location: stock_requests.php?mode=barcode&barcode_id='.$barcodeId.bfi_context_suffix());exit;
        }
        if ($requestId <= 0 && !in_array($action,['inventory_manual_add','inventory_opening','inventory_admin_adjust'],true)) throw new Exception('Request ID is missing.');
        $r = $requestId>0 ? stockreq_get($conn,$requestId) : null;
        if ($r && !srp_request_visible($r,$isAdmin,$isBranch,$isStock,$isManager,$isAdminOffice,$currentBranch,$currentUserId)) throw new Exception('You are not allowed to open this Stock Request.');

        if ($action === 'start_branch_processing') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can process Branch requests.');
            if (!$r || !in_array($r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)) throw new Exception('Invalid Branch request.');
            stockreq_transition($conn,$requestId,['SUBMITTED','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED'],'STOCK_PREPARING','STOCK_PROCESSING_STARTED','Stock Control opened fulfillment.','stock');
            srp_flash('success',$r['request_no'].' is now ready for fulfillment quantities.');
            srp_redirect('branch',$requestId);
        }
        if ($action === 'confirm_branch_fulfillment') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can confirm fulfillment.');
            $release = isset($_POST['release_qty']) && is_array($_POST['release_qty']) ? $_POST['release_qty'] : [];
            $notes = isset($_POST['item_note']) && is_array($_POST['item_note']) ? $_POST['item_note'] : [];
            $result=stockreq_save_branch_fulfillment($conn,$requestId,$release,$notes,$_POST['overall_note'] ?? '');
            $pouch=$result['pouch'] ?? [];
            srp_flash('success','Fulfillment confirmed. Draft Pouch '.($pouch['pouch_code'] ?? '').' is ready for dispatch.');
            srp_redirect('branch',$requestId);
        }
        if ($action === 'manager_approve_all') {
            if (!$isManager && !$isAdmin) throw new Exception('Only the Manager approver can approve replenishment requests.');
            $to=stockreq_apply_manager_decision($conn,$requestId,'APPROVE',[],$_POST['decision_note'] ?? '');
            srp_flash('success','Manager decision saved'.srp_doc_suffix($r).': '.stockreq_status_label($to).'.');
            srp_redirect('manager',$requestId);
        }
        if ($action === 'manager_decline') {
            if (!$isManager && !$isAdmin) throw new Exception('Only the Manager approver can decline replenishment requests.');
            $note=trim((string)($_POST['decision_note'] ?? ''));
            if ($note==='') throw new Exception('Enter a reason before declining.');
            $to=stockreq_apply_manager_decision($conn,$requestId,'DECLINE',[],$note);
            srp_flash('success','Request declined'.srp_doc_suffix($r).'.');
            srp_redirect('manager',$requestId);
        }
        if ($action === 'manager_review') {
            if (!$isManager && !$isAdmin) throw new Exception('Only the Manager approver can review quantities.');
            if ($r && $r['request_type']==='STOCK_DOCUMENT') throw new Exception('Documents have no quantities. Use Approve or Decline.');
            $items=stockreq_items($conn,$requestId);$cfg=[];$posted=$_POST['approved_qty'] ?? [];$reasons=$_POST['manager_reason'] ?? [];
            foreach($items as$it){$iid=(int)$it['id'];$req=(float)$it['requested_qty'];$raw=is_array($posted)?($posted[$iid]??$req):$req;if(!is_numeric((string)$raw))throw new Exception('Invalid approved quantity for '.$it['item_name'].'.');$ap=max(0,min($req,(float)$raw));$cfg[$iid]=['decision'=>$ap>0?'APPROVED':'DECLINED','approved_qty'=>$ap,'reason'=>is_array($reasons)?trim((string)($reasons[$iid]??'')):'' ];}
            $to=stockreq_apply_manager_decision($conn,$requestId,'REVIEW',$cfg,$_POST['decision_note'] ?? '');
            srp_flash('success','Manager quantity review saved: '.stockreq_status_label($to).'.');
            srp_redirect('manager',$requestId);
        }
        if ($action === 'admin_prepare_release') {
            if (!$isAdminOffice && !$isAdmin) throw new Exception('Only Admin Office can prepare replenishment releases.');
            mysqli_begin_transaction($conn);
            try { srp_update_replenishment_release($conn,$requestId,is_array($_POST['released_qty']??null)?$_POST['released_qty']:[],$_POST['admin_note']??''); mysqli_commit($conn); }
            catch(Throwable $e){mysqli_rollback($conn);throw $e;}
            srp_flash('success',$r['request_no'].' is ready for release.');
            srp_redirect('admin',$requestId);
        }
        if ($action === 'admin_release') {
            if (!$isAdminOffice && !$isAdmin) throw new Exception('Only Admin Office can release replenishment requests.');
            stockreq_transition($conn,$requestId,['READY_FOR_RELEASE'],'RELEASED','ADMIN_RELEASED',trim((string)($_POST['admin_note'] ?? '')),'admin');
            srp_flash('success',$r['request_no'].' released to Stock Control.');
            srp_redirect('admin',$requestId);
        }
        if ($action === 'stock_receive') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can confirm receipt.');
            mysqli_begin_transaction($conn);
            try {
                $locked=stockreq_get($conn,$requestId,true);
                if(!$locked || $locked['request_type']!=='STOCK_REPLENISHMENT' || $locked['status']!=='RELEASED') throw new Exception('This replenishment is not waiting for Stock Control receipt.');
                stockreq_inventory_receive_replenishment($conn,$requestId);
                stockreq_transition($conn,$requestId,['RELEASED'],'COMPLETED','STOCK_RECEIVED','Physical replenishment received and added to Stock Control inventory.','stock');
                mysqli_commit($conn);
            } catch(Throwable $e){mysqli_rollback($conn);throw $e;}
            srp_flash('success',$r['request_no'].' received. Inventory updated.');
            srp_redirect('receive',$requestId);
        }
        if ($action === 'cancel_request') {
            if (!$r) throw new Exception('Request not found.');
            $canCancel = false;
            if ($isBranch && in_array($r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true) && strtoupper((string)$r['branch'])===strtoupper($currentBranch) && $r['status']==='SUBMITTED') $canCancel=true;
            if ($isStock && in_array($r['request_type'],['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true) && $r['status']==='PENDING_MANAGER_APPROVAL' && ((int)$r['requested_by']===$currentUserId || $isAdmin)) $canCancel=true;
            if (!$canCancel && !$isAdmin) throw new Exception('This request can no longer be cancelled.');
            mysqli_begin_transaction($conn);
            try {
                if (in_array($r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)) stockreq_inventory_cancel_reservation($conn,$requestId,'Request cancelled before fulfillment.');
                $uid=(int)($_SESSION['user_id']??0);$from=(string)$r['status'];
                $stmt=mysqli_prepare($conn,"UPDATE stock_requests SET status='CANCELLED',cancelled_by=?,cancelled_at=NOW() WHERE id=? AND status=?");
                mysqli_stmt_bind_param($stmt,'iis',$uid,$requestId,$from);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1){mysqli_stmt_close($stmt);throw new Exception('Request status changed. Refresh and try again.');}mysqli_stmt_close($stmt);
                stockreq_log($conn,$requestId,'REQUEST_CANCELLED',$from,'CANCELLED',trim((string)($_POST['cancel_note']??'')));
                mysqli_commit($conn);
            } catch(Throwable $e){mysqli_rollback($conn);throw $e;}
            srp_flash('success','Request cancelled'.srp_doc_suffix($r).'.');
            srp_redirect($isBranch?'my':($r['request_type']==='STOCK_DOCUMENT'?'docs':'replenishment'),$requestId);
        }
        if ($action === 'inventory_manual_add') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can add physical stock.');
            $code=strtoupper(trim((string)($_POST['item_code']??'')));$rows=stockreq_inventory_rows($conn);$row=null;foreach($rows as$x){if($x['item_code']===$code){$row=$x;break;}}if(!$row)throw new Exception('Inventory item not found.');
            $displayQty=(float)($_POST['display_qty']??0);if($displayQty<=0)throw new Exception('Enter a quantity greater than zero.');$base=stockreq_inventory_display_to_base_qty($row,$displayQty);
            stockreq_inventory_add_manual_stock($conn,$code,$base,$_POST['reason']??'Manual physical stock-in.');
            srp_flash('success',$row['item_name'].' stock added.');srp_redirect('inventory');
        }
        if ($action === 'inventory_opening') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can set opening stock.');
            $code=strtoupper(trim((string)($_POST['item_code']??'')));$rows=stockreq_inventory_rows($conn);$row=null;foreach($rows as$x){if($x['item_code']===$code){$row=$x;break;}}if(!$row)throw new Exception('Inventory item not found.');
            $displayQty=(float)($_POST['display_qty']??0);if($displayQty<0)throw new Exception('Opening stock cannot be negative.');$base=stockreq_inventory_display_to_base_qty($row,$displayQty);
            stockreq_inventory_set_opening_stock($conn,$code,$base,$_POST['reason']??'Initial physical stock encoded in ORDESK.');
            srp_flash('success',$row['item_name'].' opening stock saved.');srp_redirect('inventory');
        }
        if ($action === 'inventory_admin_adjust') {
            if (!stockreq_inventory_admin_adjustment_allowed($conn)) throw new Exception('Inventory Adjustment is restricted to System Admin acting as Stock Control.');
            mysqli_begin_transaction($conn);
            try { $adj=stockreq_inventory_admin_adjust($conn,$_POST['item_code']??'',$_POST['adjustment_type']??'',$_POST['display_qty']??0,$_POST['reason']??'',$_POST['reference_request_no']??''); mysqli_commit($conn); }
            catch(Throwable $e){mysqli_rollback($conn);throw $e;}
            srp_flash('success','Inventory Adjustment '.$adj['adjustment_no'].' saved.');srp_redirect('inventory');
        }
        throw new Exception('Invalid Stock Request action.');
    } catch (Throwable $e) {
        srp_flash('error',$e->getMessage());
        if(strpos($action,'certificate_')===0) { $cid=(int)($_POST['certificate_id']??0); header('Location: stock_requests.php?mode=certificate&'.($cid>0?'certificate_id='.$cid:'certificate_new=1')); exit; }
        if(strpos($action,'barcode_')===0) { header('Location: stock_requests.php?mode=barcode&barcode_id='.(int)($_POST['barcode_id']??0).bfi_context_suffix()); exit; }
        $allowedReturn=['new','my','branch','replenishment','docs','receive','inventory','manager','admin','history'];
        if (!in_array($returnMode,$allowedReturn,true)) {
            $returnMode = $isBranch ? 'my' : ($isStock ? 'branch' : ($isManager ? 'manager' : ($isAdminOffice ? 'admin' : 'history')));
        }
        srp_redirect($returnMode,$requestId);
    }
}

// Resolve mode access.
$mode = strtolower(trim((string)($_GET['mode'] ?? '')));
if ($mode==='') $mode = $isBranch ? 'new' : ($isStock ? 'branch' : ($isManager ? 'manager' : ($isAdminOffice ? 'admin' : 'history')));
$allowed=[];
if ($isBranch) $allowed=array_merge($allowed,['new','my','barcode','certificate']);
if ($isStock) $allowed=array_merge($allowed,['branch','barcode','certificate','replenishment','docs','receive','inventory','history']);
if ($isManager) $allowed=array_merge($allowed,['manager','history']);
if ($isAdminOffice) $allowed=array_merge($allowed,['admin','history']);
if ($isAdmin) $allowed=['new','my','branch','barcode','certificate','replenishment','docs','receive','inventory','manager','admin','history'];
$allowed=array_values(array_unique($allowed));
if (!in_array($mode,$allowed,true)) $mode=$allowed[0]??'history';

$selectedId=(int)($_GET['request_id']??0);
$selected=$selectedId?stockreq_get($conn,$selectedId):null;
if ($selected && !srp_request_visible($selected,$isAdmin,$isBranch,$isStock,$isManager,$isAdminOffice,$currentBranch,$currentUserId)) $selected=null;
// V2.761: guarded attachment download (GET). Lookup by attachment id + request id; role check on the effective role.
if (($_SERVER['REQUEST_METHOD']??'GET')==='GET' && ($_GET['action']??'')==='download_attachment') {
    $att=stockreq_attachment_get($conn,(int)($_GET['id']??0),(int)($_GET['request_id']??0));
    $req=$att?stockreq_get($conn,(int)$att['request_id']):null;
    $file=$att?__DIR__.'/uploads/stock_requests/'.basename((string)$att['file_path']):'';
    if(!$att||!stockreq_can_view_attachments($req,$isAdmin,$isManager,$isAdminOffice,$currentUserId)||!is_file($file)){ http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); exit('Attachment not found.'); }
    $types=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','pdf'=>'application/pdf'];
    $ext=strtolower(pathinfo($file,PATHINFO_EXTENSION));
    while(ob_get_level())ob_end_clean();
    header('Content-Type: '.($types[$ext]??'application/octet-stream'));
    header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self'"); header('Cache-Control: private, no-store'); header('Content-Length: '.filesize($file));
    header("Content-Disposition: ".(isset($types[$ext])?'inline':'attachment')."; filename*=UTF-8''".rawurlencode((string)$att['file_name']));
    readfile($file); exit;
}
$selectedItems=$selected?stockreq_items($conn,$selectedId):[];
$selectedLogs=$selected?stockreq_logs($conn,$selectedId):[];
$flash=srp_take_flash();

// PATCH V2 369: Barcode Request workspace uses its own non-inventory records inside Stock Requests.
$barcodeId=(int)($_GET['barcode_id']??0);
$selectedBarcode=$barcodeId>0?barcode_get($conn,$barcodeId):null;
if($selectedBarcode){
    $visible=$isAdmin||$isStock||($isBranch&&strtoupper((string)$selectedBarcode['branch'])===strtoupper($currentBranch));
    if(!$visible)$selectedBarcode=null;
}
$barcodeLogs=$selectedBarcode?barcode_logs($conn,$barcodeId):[];
$barcodeRows=[];
$barcodeCounts=['NEW'=>0,'NEEDS_CORRECTION'=>0,'PREPARING'=>0,'READY'=>0,'IN_POUCH'=>0,'IN_TRANSIT'=>0,'RECEIVED'=>0];
$barcodeList=['total'=>0,'page'=>1,'pages'=>1];
if($mode==='barcode' && !$selectedBarcode) {
    $barcodeList=bfi_list($conn); $barcodeRows=$barcodeList['rows'];
    $barcodeCounts=array_replace($barcodeCounts,$barcodeList['counts']);
}

// V2.1010: Certificate Requests (Branch own branch; Stock Control/Admin all branches).
$certReady=$mode==='certificate'&&certificate_ready($conn);
$certScope=($isStock||$isAdmin)?null:$currentBranch;
$certSelected=null;$certLogs=[];$certRows=[];$certCounts=[];
$certStatus=strtoupper(trim((string)($_GET['cert_status']??'')));
$certQ=trim((string)($_GET['cert_q']??''));
if($certReady){
    $certSelected=($cid=(int)($_GET['certificate_id']??0))>0?certificate_get($conn,$cid):null;
    if($certSelected&&!bfi_can_view($certSelected))$certSelected=null;
    if($certSelected)$certLogs=certificate_logs($conn,$cid);
    else{
        $certCounts=certificate_counts($conn,$certScope);
        // Land on the work that needs action (same rule as sidebar badge + bell); the All chip sends cert_status=ALL.
        if(!isset($_GET['cert_status'])&&$certQ===''&&$certCounts['ACTION']>0)$certStatus='ACTION';
        if($certStatus==='ALL')$certStatus='';
        $certRows=certificate_list($conn,$certScope,$certStatus,$certQ);
    }
}
// Tab badge: same count as the sidebar sub-link (needs action), on every Stock Requests tab row.
$certTabAction=0;
if(($isBranch||$isStock||$isAdmin)&&function_exists('certificate_ready')&&certificate_ready($conn))$certTabAction=(int)($certReady&&$certCounts?$certCounts['ACTION']:certificate_counts($conn,$certScope)['ACTION']);
$certDraft=$_SESSION['certificate_draft'][(int)($certSelected['id']??0)]??null;
unset($_SESSION['certificate_draft']);

// Lists by mode.
$where='1=0';
if ($mode==='my') {
    if ($isBranch) {
        $b=mysqli_real_escape_string($conn,$currentBranch);
        $where="request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND branch='{$b}'";
    } elseif ($isAdmin) $where="request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION')";
} elseif ($mode==='branch') {
    $where="request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND status NOT IN ('COMPLETED','CANCELLED','MANAGER_DECLINED')";
} elseif ($mode==='replenishment') {
    if ($isAdmin) $where="request_type='STOCK_REPLENISHMENT'";
    else $where="request_type='STOCK_REPLENISHMENT' AND requested_by=".(int)$currentUserId;
} elseif ($mode==='docs') {
    $where=$isAdmin?"request_type='STOCK_DOCUMENT'":"request_type='STOCK_DOCUMENT' AND requested_by=".(int)$currentUserId;
} elseif ($mode==='receive') {
    $where="request_type='STOCK_REPLENISHMENT' AND status='RELEASED'";
} elseif ($mode==='manager') {
    $mgrTab=in_array($_GET['tab']??'',['replenishment','documents'],true)?$_GET['tab']:'all';
    $mgrTypes=$mgrTab==='replenishment'?"='STOCK_REPLENISHMENT'":($mgrTab==='documents'?"='STOCK_DOCUMENT'":"IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT')");
    $where="request_type {$mgrTypes} AND status='PENDING_MANAGER_APPROVAL'";
} elseif ($mode==='admin') {
    $where="request_type='STOCK_REPLENISHMENT' AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','ADMIN_PROCESSING','READY_FOR_RELEASE','RELEASED')";
} elseif ($mode==='history') {
    if ($isManager || $isAdminOffice) $where="request_type ".($isManager?"IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT')":"='STOCK_REPLENISHMENT'")." AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','MANAGER_DECLINED','READY_FOR_RELEASE','RELEASED','COMPLETED','CANCELLED')";
    elseif ($isStock || $isAdmin) $where="status IN ('COMPLETED','CANCELLED','MANAGER_DECLINED','IN_TRANSIT','IN_POUCH') AND (request_type<>'STOCK_DOCUMENT' OR requested_by=".(int)$currentUserId.")";
    else $where='1=0';
}
$rows=[];$decidedRows=[];$attCounts=[];
if ($mode!=='new' && $mode!=='inventory' && $mode!=='barcode' && $mode!=='certificate') {
    $order=$mode==='manager'?'created_at ASC,id ASC':'updated_at DESC,id DESC'; // Manager: oldest pending first
    $res=mysqli_query($conn,"SELECT * FROM stock_requests WHERE {$where} ORDER BY {$order} LIMIT 250");
    while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row;
    if($mode==='manager'){
        $mgrCnt=['all'=>0,'replenishment'=>0,'documents'=>0];
        $cr=mysqli_query($conn,"SELECT request_type,COUNT(*) c FROM stock_requests WHERE status='PENDING_MANAGER_APPROVAL' AND request_type IN ('STOCK_REPLENISHMENT','STOCK_DOCUMENT') GROUP BY request_type");
        while($cr&&($c=mysqli_fetch_assoc($cr))){$mgrCnt[$c['request_type']==='STOCK_DOCUMENT'?'documents':'replenishment']=(int)$c['c'];$mgrCnt['all']+=(int)$c['c'];}
        $dr=mysqli_query($conn,"SELECT * FROM stock_requests WHERE request_type {$mgrTypes} AND manager_action_at IS NOT NULL AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','MANAGER_DECLINED','READY_FOR_RELEASE','RELEASED','COMPLETED') ORDER BY manager_action_at DESC LIMIT 15");
        while($dr&&($row=mysqli_fetch_assoc($dr)))$decidedRows[]=$row;
    }
    $attCounts=[]; $aIds=array_map('intval',array_column(array_merge($rows,$decidedRows),'id'));
    if($aIds){$ar=mysqli_query($conn,"SELECT request_id,COUNT(*) c FROM stock_request_attachments WHERE request_id IN (".implode(',',$aIds).") GROUP BY request_id");while($ar&&($a=mysqli_fetch_assoc($ar)))$attCounts[(int)$a['request_id']]=(int)$a['c'];}
}

$inventoryRows=$mode==='inventory'?stockreq_inventory_rows($conn):[];
$inventoryMoves=$mode==='inventory'?stockreq_inventory_movements($conn,80):[];
$openingCodes=$mode==='inventory'?stockreq_inventory_opening_codes($conn):[];
$adminAdjustAllowed=$mode==='inventory'?stockreq_inventory_admin_adjustment_allowed($conn):false;
$inventoryAdjustments=($mode==='inventory'&&$adminAdjustAllowed)?stockreq_inventory_adjustments($conn,40):[];

$branchMaterialCatalog=stockreq_material_catalog()+stockreq_gas_catalog();
$branchSolutionCatalog=stockreq_solution_catalog();
$replenishCatalog=stockreq_material_catalog()+stockreq_solution_catalog()+stockreq_gas_catalog();
$newKind=strtolower(trim((string)($_GET['kind']??'material')));if(!in_array($newKind,['material','solution'],true))$newKind='material';if($newKind==='solution'&&!stockreq_allowed_solution_branch($currentBranch))$newKind='material';

$modeTitle=[
    'new'=>'New Stock Request','my'=>'My Stock Requests','branch'=>'Branch Requests','barcode'=>'Barcode Requests','certificate'=>'Certificate Requests','replenishment'=>'My Replenishment','docs'=>'My Documents for Approval','receive'=>'For Receive','inventory'=>'Stock Control Inventory','manager'=>'Manager Approval','admin'=>'Admin Office Release','history'=>'Stock Request History'
][$mode]??'Stock Requests';
?>
<!DOCTYPE html>
<!-- patch-v2.761 -->
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo stockreq_h($modeTitle); ?> | ORDESK</title>
<link rel="icon" href="assets/favicon.ico?v=20260608">
<style>
*{box-sizing:border-box}html,body,button,input,select,textarea{font-family:Inter,"Segoe UI",Roboto,Arial,sans-serif}body{margin:0;background:#f4f7fc;color:#172b4d}.main{margin-left:260px;padding:28px 30px 64px;min-height:100vh;max-width:none;overflow-x:hidden}.hero,.card{background:#fff;border:1px solid #dfe7f4;border-radius:20px;box-shadow:0 8px 24px rgba(20,54,105,.06)}.hero{padding:24px 26px;margin-bottom:18px}.hero h1{margin:0;color:#17478f;font-size:30px}.hero p{margin:7px 0 0;color:#6b7890;font-weight:650;line-height:1.45}.flow{margin-top:13px;padding:11px 13px;border-radius:12px;background:#eef6ff;border:1px solid #d5e5fb;color:#245491;font-size:12px;font-weight:850}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.tab{padding:10px 13px;border-radius:10px;text-decoration:none;background:#edf3fb;color:#31527d;font-size:12px;font-weight:850}.tab.active{background:#1767d4;color:#fff}
.tabs .tab .tab-count{display:inline-block;min-width:18px;margin-left:4px;padding:1px 6px;border-radius:999px;background:#c62828;color:#fff;font-size:11px;line-height:16px;text-align:center}.notice{padding:12px 14px;border-radius:12px;margin-bottom:15px;font-weight:800}.notice.success{background:#e8f8ed;color:#137536;border:1px solid #bae5c5}.notice.error{background:#ffe8e8;color:#a72121;border:1px solid #ffc8c8}.card{padding:21px;margin-bottom:18px;min-width:0}.card h2{margin:0;color:#17478f;font-size:20px}.muted{color:#6f7f96;font-size:12px;font-weight:650;line-height:1.45}.summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}.stat{background:#fff;border:1px solid #dfe7f4;border-radius:16px;padding:15px 16px}.stat span{font-size:10px;color:#75839a;text-transform:uppercase;font-weight:900}.stat b{display:block;margin-top:5px;font-size:24px;color:#17478f}.btn{border:0;border-radius:10px;padding:10px 14px;font-weight:850;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}.btn-primary{background:#245ec5;color:#fff}.btn-light{background:#eef3fb;color:#2a4d7c}.btn-success{background:#159653;color:#fff}.btn-danger{background:#ca3a3a;color:#fff}.btn-warn{background:#f2a21b;color:#fff}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:15px}.field{min-width:0}.field.full{grid-column:1/-1}.field label,.label{display:block;margin-bottom:6px;font-size:10px;text-transform:uppercase;font-weight:900;color:#6f7d93;letter-spacing:.04em}.control{width:100%;min-width:0;border:1px solid #ccd8e9;border-radius:10px;padding:10px 11px;background:#fff;color:#243f69;font-size:13px}.textarea{min-height:82px;resize:vertical}.catalog{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px}.catalog-item{border:1px solid #dfe7f4;border-radius:14px;padding:13px;background:#fbfdff;min-width:0}.catalog-item h3{margin:0;color:#1f4d8f;font-size:14px}.catalog-item small{display:block;margin:4px 0 10px;color:#78869a;font-weight:700}.row-controls{display:grid;grid-template-columns:minmax(0,1fr) minmax(90px,.8fr);gap:8px}.table-wrap{overflow-x:auto;margin-top:14px}.table{width:100%;border-collapse:collapse;min-width:820px}.table th{background:#edf4ff;color:#31527d;text-transform:uppercase;font-size:9px;letter-spacing:.04em;text-align:left;padding:11px}.table td{padding:12px 11px;border-bottom:1px solid #edf1f7;font-size:12px;color:#334d73;vertical-align:top}.req{font-weight:900;color:#17478f}.badge{display:inline-flex;padding:6px 9px;border-radius:999px;font-size:10px;font-weight:900}.badge.green{background:#daf5e4;color:#157342}.badge.orange{background:#fff0cf;color:#966200}.badge.red{background:#ffe0e0;color:#a92424}.badge.blue{background:#e3efff;color:#2459a8}.empty{padding:24px;border:1px dashed #ccd7e7;border-radius:14px;text-align:center;color:#77869b;font-weight:750}.detail{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(280px,.7fr);gap:18px}.detail-box{padding:13px;border:1px solid #e0e7f2;border-radius:13px;background:#fbfdff;margin-top:10px}.item-line{display:grid;grid-template-columns:minmax(180px,1.5fr) repeat(3,minmax(90px,.7fr));gap:10px;padding:11px 0;border-bottom:1px solid #edf1f7;align-items:center}.item-line:last-child{border-bottom:0}.timeline{display:grid;gap:10px}.timeline-row{border-left:3px solid #bdd2ee;padding:3px 0 3px 11px}.timeline-row b{display:block;color:#244c86;font-size:12px}.timeline-row small{color:#8290a4}.warning{padding:12px;border-radius:12px;background:#fff6df;border:1px solid #f0d79a;color:#7f6018;font-size:12px;font-weight:750}.inventory-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}.inv-card{border:1px solid #dfe7f4;border-radius:14px;padding:13px;background:#fbfdff}.inv-card h3{margin:0;color:#17478f;font-size:14px}.inv-numbers{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-top:10px}.inv-numbers div{background:#fff;border:1px solid #e5ebf5;border-radius:9px;padding:8px}.inv-numbers span{display:block;font-size:8px;text-transform:uppercase;color:#8190a6;font-weight:900}.inv-numbers b{font-size:13px;color:#254a7f}.split{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.sticky-actions{position:sticky;bottom:12px;background:rgba(255,255,255,.96);padding:10px;border:1px solid #dfe7f4;border-radius:14px;box-shadow:0 10px 24px rgba(30,60,110,.12);margin-top:15px}.mini{font-size:10px;color:#7d8a9e}.pouch-link{font-weight:850;color:#1767d4;text-decoration:none}.section-title{margin:18px 0 6px;color:#17478f}.readonly{background:#f0f4f8}.danger-zone{border-color:#f3caca;background:#fffafa}

/* PATCH 360: compact Stock Control inventory workspace */
.inventory-workspace{padding:0;overflow:hidden}.inventory-workspace-head{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;padding:21px 21px 16px;border-bottom:1px solid #e7edf6}.inventory-workspace-head h2{margin:0}.inventory-workspace-actions{display:flex;gap:8px;flex-wrap:wrap}.inventory-toolbar{display:grid;grid-template-columns:minmax(260px,1.6fr) minmax(180px,.6fr) auto;gap:10px;align-items:end;padding:16px 21px 8px}.inventory-toolbar .field label{margin-bottom:6px}.inventory-summary-chips{display:flex;gap:8px;flex-wrap:wrap;padding:6px 21px 14px}.inventory-summary-chip{display:inline-flex;align-items:center;gap:7px;padding:7px 10px;border:1px solid #dfe7f4;border-radius:999px;background:#f7faff;color:#60718c;font-size:10px;font-weight:850}.inventory-summary-chip b{color:#17478f;font-size:12px}.inventory-result-line{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:0 21px 10px;color:#7a879b;font-size:11px;font-weight:700}.stock-inventory-table{padding:0 21px 21px}.stock-inventory-table .table-wrap{margin-top:0;border:1px solid #e1e8f3;border-radius:14px;overflow:auto}.stock-inventory-table .table{min-width:920px}.stock-inventory-table .table th{position:sticky;top:0;z-index:1;background:#f2f6fc}.inventory-item-cell b{display:block;color:#17478f;font-size:13px}.inventory-item-cell span{display:block;margin-top:3px;color:#8491a5;font-size:10px;font-weight:750}.qty-main{font-size:13px;font-weight:900;color:#294f84}.stock-status{display:inline-flex;align-items:center;padding:6px 9px;border-radius:999px;font-size:9px;font-weight:900;white-space:nowrap}.stock-status.available{background:#ddf6e7;color:#14743f}.stock-status.reserved{background:#fff1d2;color:#8c6209}.stock-status.out{background:#ffe2e2;color:#a72c2c}.inventory-row-hidden{display:none}.inventory-empty-filter{padding:22px;text-align:center;color:#7c899c;font-size:12px;font-weight:750;display:none}.inventory-empty-filter.show{display:block}.inventory-drawer-backdrop{position:fixed;inset:0;background:rgba(16,35,65,.32);z-index:1200;opacity:0;pointer-events:none;transition:.2s}.inventory-drawer-backdrop.open{opacity:1;pointer-events:auto}.inventory-drawer{position:fixed;top:0;right:0;width:min(480px,96vw);height:100vh;background:#fff;z-index:1201;box-shadow:-18px 0 45px rgba(19,45,84,.18);transform:translateX(105%);transition:.24s ease;display:flex;flex-direction:column}.inventory-drawer.open{transform:translateX(0)}.inventory-drawer-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;padding:20px 22px;border-bottom:1px solid #e4eaf3}.inventory-drawer-head h2{margin:0;color:#17478f;font-size:21px}.inventory-drawer-head p{margin:4px 0 0;color:#7b889b;font-size:11px;font-weight:650}.inventory-drawer-close{width:36px;height:36px;border:0;border-radius:10px;background:#eef3fb;color:#34537e;font-size:22px;cursor:pointer}.inventory-drawer-body{padding:18px 22px 28px;overflow:auto}.inventory-drawer-tabs{display:flex;gap:7px;flex-wrap:wrap;margin-bottom:16px}.inventory-drawer-tab{border:0;border-radius:9px;padding:9px 11px;background:#eef3fb;color:#31527d;font-size:11px;font-weight:850;cursor:pointer}.inventory-drawer-tab.active{background:#245ec5;color:#fff}.inventory-drawer-view[hidden]{display:none!important}.inventory-selected-card{padding:12px 13px;border:1px solid #dfe7f4;border-radius:12px;background:#f8fbff;margin-bottom:13px}.inventory-selected-card b{display:block;color:#17478f}.inventory-selected-card span{font-size:10px;color:#7e8ba0;font-weight:700}.inventory-help{padding:10px 12px;border-radius:11px;background:#f2f7ff;border:1px solid #dce9fa;color:#5d7190;font-size:11px;line-height:1.45;font-weight:650;margin-bottom:13px}.inventory-drawer .actions{margin-top:16px}.inventory-movements{background:#fff;border:1px solid #dfe7f4;border-radius:18px;margin-bottom:18px;box-shadow:0 8px 24px rgba(20,54,105,.05);overflow:hidden}.inventory-movements summary{list-style:none;cursor:pointer;padding:18px 21px;font-weight:900;color:#17478f;display:flex;justify-content:space-between;align-items:center}.inventory-movements summary::-webkit-details-marker{display:none}.inventory-movements summary span{color:#7c899b;font-size:11px;font-weight:700}.inventory-movements .movement-body{padding:0 21px 21px;border-top:1px solid #edf1f7}.inventory-movements .table-wrap{margin-top:14px}.opening-done-note{display:none;padding:10px 12px;border-radius:10px;background:#fff5dc;border:1px solid #efd69b;color:#7f6019;font-size:11px;font-weight:750;margin-bottom:12px}.opening-done-note.show{display:block}


/* PATCH V2 369: Barcode Request workspace */
.barcode-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px}.barcode-head h2{margin:0}.barcode-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 18px}.barcode-kpi{background:#fff;border:1px solid #dfe7f4;border-radius:16px;padding:15px 16px;display:flex;align-items:center;gap:12px}.barcode-kpi-icon{width:38px;height:38px;border-radius:12px;display:grid;place-items:center;background:#eef5ff;color:#1767d4;font-weight:950}.barcode-kpi b{display:block;color:#17478f;font-size:22px;line-height:1}.barcode-kpi span{display:block;margin-top:5px;color:#6e7d92;font-size:11px;font-weight:800}.barcode-toolbar{display:grid;grid-template-columns:minmax(220px,1.3fr) minmax(150px,.55fr) auto;gap:10px;align-items:end;margin-top:16px}.barcode-table .table{min-width:860px}.barcode-table tr.barcode-row-hidden{display:none}.barcode-detail-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:0;border:1px solid #e1e8f3;border-radius:13px;overflow:hidden;margin-top:14px}.barcode-detail-cell{padding:13px 14px;background:#fbfdff;border-right:1px solid #e5ebf4}.barcode-detail-cell:last-child{border-right:0}.barcode-detail-cell span{display:block;font-size:9px;text-transform:uppercase;color:#7c899c;font-weight:900;letter-spacing:.04em}.barcode-detail-cell b{display:block;margin-top:5px;color:#204b84;font-size:13px}.barcode-purpose{margin-top:14px;padding:14px;border:1px solid #e1e8f3;border-radius:13px;background:#fbfdff}.barcode-process{margin-top:16px;padding:16px;border:1px solid #d9e5f5;border-radius:14px;background:#f7faff}.barcode-correction-alert{margin-top:16px;padding:15px 16px;border:1px solid #f1c7c2;border-radius:14px;background:#fff7f6;color:#8d342c}.barcode-correction-alert b{display:block;color:#a53228;margin-bottom:5px}.barcode-correction-alert .mini{color:#8c625e}.barcode-correction-form{margin-top:16px;padding:16px;border:1px solid #e2e9f3;border-radius:14px;background:#fff}.btn-correction{border-color:#efb8b2!important;color:#a63a31!important;background:#fff8f7!important}.barcode-modal[hidden]{display:none!important}.barcode-modal{position:fixed;inset:0;z-index:9999;display:grid;place-items:center;padding:20px;background:rgba(18,35,60,.42)}.barcode-modal-card{width:min(520px,100%);background:#fff;border-radius:16px;border:1px solid #dfe6f0;box-shadow:0 24px 70px rgba(15,36,68,.22);padding:20px}.barcode-modal-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:14px}.barcode-modal-head h3{margin:0;color:#173e78}.barcode-modal-close{border:0;background:#eef3f8;color:#425b7c;border-radius:9px;width:34px;height:34px;font-weight:900;cursor:pointer}.barcode-modal-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:14px}.barcode-pouch-note{padding:12px 13px;margin-top:12px;border-radius:12px;background:#eef7ff;border:1px solid #d5e8fb;color:#2b5c92;font-size:12px;font-weight:750}.barcode-noninventory{display:inline-flex;align-items:center;gap:6px;padding:6px 9px;border-radius:999px;background:#eef3f9;color:#58708f;font-size:10px;font-weight:900}.barcode-log-list{display:grid;gap:8px;margin-top:12px}.barcode-log{border-left:3px solid #bfd3ee;padding:5px 0 5px 11px}.barcode-log b{display:block;color:#244c86;font-size:12px}.barcode-log small{color:#7e8b9f}.barcode-empty{padding:24px;text-align:center;border:1px dashed #ccd8e8;border-radius:14px;color:#78869b;font-weight:750}.barcode-create-card{border-color:#cfe0f5}.barcode-create-title{display:flex;align-items:center;justify-content:space-between;gap:12px}.barcode-create-title small{color:#738199;font-weight:700}
@media(max-width:1050px){.barcode-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.barcode-detail-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.barcode-detail-cell:nth-child(2){border-right:0}.barcode-detail-cell:nth-child(-n+2){border-bottom:1px solid #e5ebf4}.barcode-toolbar{grid-template-columns:1fr 180px}.barcode-toolbar .btn{grid-column:1/-1;justify-self:start}}
@media(max-width:640px){.barcode-head{flex-direction:column}.barcode-head .btn{width:100%}.barcode-kpis,.barcode-detail-grid{grid-template-columns:1fr}.barcode-detail-cell{border-right:0;border-bottom:1px solid #e5ebf4}.barcode-detail-cell:last-child{border-bottom:0}.barcode-toolbar{grid-template-columns:1fr}.barcode-toolbar .btn{width:100%}.barcode-table{overflow:visible}.barcode-table .table{min-width:0;display:block}.barcode-table thead{display:none}.barcode-table tbody,.barcode-table tr,.barcode-table td{display:block;width:100%}.barcode-table tr{border:1px solid #e1e8f3;border-radius:13px;margin-bottom:10px;padding:10px;background:#fff}.barcode-table td{border:0;padding:6px 5px}.barcode-table td:before{content:attr(data-label);display:block;font-size:9px;text-transform:uppercase;color:#8793a5;font-weight:900;margin-bottom:3px}}

@media(max-width:1050px){.main{margin-left:0;max-width:100%;padding:84px 16px 50px}.summary,.catalog,.inventory-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.detail,.split{grid-template-columns:1fr}.item-line{grid-template-columns:1fr 1fr}.inventory-workspace-head{flex-direction:column}.inventory-toolbar{grid-template-columns:minmax(0,1fr) minmax(180px,.6fr)}.inventory-toolbar #clearInventoryFilters{grid-column:1/-1;justify-self:start}}
@media(max-width:640px){.hero h1{font-size:24px}.summary,.catalog,.inventory-grid,.form-grid{grid-template-columns:1fr}.field.full{grid-column:auto}.row-controls{grid-template-columns:1fr}.item-line{grid-template-columns:1fr}.card,.hero{padding:16px}.btn{min-height:42px}.table{min-width:720px}.inventory-workspace{padding:0}.inventory-workspace-head,.inventory-toolbar,.inventory-summary-chips,.stock-inventory-table{padding-left:14px;padding-right:14px}.inventory-toolbar{grid-template-columns:1fr}.inventory-workspace-actions{width:100%}.inventory-workspace-actions .btn{flex:1}.inventory-result-line{padding-left:14px;padding-right:14px;align-items:flex-start;flex-direction:column}.inventory-drawer{width:100vw}.inventory-drawer-head,.inventory-drawer-body{padding-left:16px;padding-right:16px}}
/* V2.1010: Certificate Requests (page-prefixed; see vault rules/ui-global-overrides.md) */
.cert-page a.btn{box-sizing:border-box}.cert-page .cert-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}.cert-page .cert-head h2{margin:0}.cert-page .cert-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:16px}.cert-page .cert-chip{display:inline-flex;align-items:center;gap:6px;padding:7px 11px;border:1px solid #dfe7f4;border-radius:999px;background:#f7faff;color:#31527d;font-size:11px;font-weight:850;text-decoration:none}.cert-page .cert-chip b{color:#17478f}.cert-page .cert-chip-warn{border-color:#f1c7c2;background:#fff7f6;color:#a53228}.cert-page .cert-chip[aria-current]{background:#1767d4;border-color:#1767d4;color:#fff}.cert-page .cert-chip[aria-current] b{color:#fff}.cert-page .cert-chip:focus-visible{outline:2px solid #1767d4;outline-offset:2px}
.cert-page .cert-search{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-top:14px}.cert-page .cert-search .field{flex:1 1 260px}.cert-page .cert-search button,.cert-page .cert-search .btn{width:auto !important;min-width:0 !important}.cert-page .cert-search input[type=search]{font-size:13px !important;font-weight:600 !important}
.cert-page .cert-list{margin-top:12px}.cert-page .cert-list .table{min-width:0;table-layout:fixed}.cert-page .cert-list td{overflow-wrap:anywhere}.cert-page .cert-list th.cert-w-sm{width:12%}.cert-page .cert-days.is-overdue{color:#a92424;font-weight:900}
.cert-page .cert-codes{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 0;padding:0;list-style:none}.cert-page .cert-codes li{max-width:100%;padding:4px 8px;border-radius:7px;background:#eef3fb;color:#244c86;font:700 11px/1.3 ui-monospace,Consolas,monospace;overflow-wrap:anywhere}.cert-page .cert-photo-link{font-weight:850;color:#1767d4}
@media(max-width:640px){.cert-page .cert-head .btn{width:100%}.cert-page .cert-search .field,.cert-page .cert-search .btn,.cert-page .cert-search button{flex:1 1 100%;width:100% !important}.cert-page .cert-list .table{display:block}.cert-page .cert-list thead{display:none}.cert-page .cert-list tbody,.cert-page .cert-list tr,.cert-page .cert-list td{display:block;width:100%}.cert-page .cert-list tr{border:1px solid #e1e8f3;border-radius:13px;margin-bottom:10px;padding:10px;background:#fff}.cert-page .cert-list td{border:0;padding:6px 5px !important}.cert-page .cert-list td:before{content:attr(data-label);display:block;font-size:9px;text-transform:uppercase;color:#8793a5;font-weight:900;margin-bottom:3px}}
.sr-modal{position:fixed;inset:0;z-index:1500;background:rgba(15,30,60,.55);display:flex;align-items:flex-start;justify-content:center;padding:40px 16px;overflow-y:auto}.sr-modal-box{position:relative;width:min(1100px,100%);margin:0}.sr-modal-x{position:absolute;top:10px;right:16px;font-size:28px;line-height:1;color:#17478f;text-decoration:none}@media(max-width:800px){.detail{grid-template-columns:1fr}}
</style>
<link rel="stylesheet" href="assets/barcode_feedback.css?v=2.700">
<script src="assets/barcode_feedback.js?v=2.717" defer></script>
</head>
<body>
<?php include __DIR__.'/sidebar.php'; ?>
<main class="main">
<section class="hero">
    <h1><?php echo stockreq_h($modeTitle); ?></h1>
    <?php if($mode==='barcode'): ?>
    <p>Request printed barcodes, prepare them in Stock Control, and send them through the existing Pouch Delivery workflow.</p>
    <div class="flow">Branch Barcode Request → Stock Control Prepare → Same-Branch Draft Pouch → Existing Pouch Delivery → Branch Receive &nbsp; • &nbsp; Barcode quantity is non-inventory.</div>
    <?php elseif($mode==='certificate'): ?>
    <p>Request printed item certificates for a client purchase, track printing in Stock Control, and confirm receipt with one feedback photo.</p>
    <div class="flow">Branch Certificate Request → Stock Control Printing → Same-Branch Draft Pouch → Pouch Delivery → Branch Receive → Branch Feedback Photo &nbsp; • &nbsp; Certificates are non-inventory.</div>
    <?php else: ?>
    <p>Branch requests, Stock Control replenishment, Manager approval, Admin Office release, receiving, and inventory are handled in one controlled workflow.</p>
    <div class="flow">Branch → Stock Control fulfillment → Draft Pouch → Dispatch &nbsp; | &nbsp; Stock Control Replenishment → Manager → Admin Office → Stock Control Receive</div>
    <?php endif; ?>
    <nav class="tabs">
        <?php if($isBranch||$isAdmin): ?><a class="tab <?php echo $mode==='new'?'active':''; ?>" href="stock_requests.php?mode=new">New Request</a><a class="tab <?php echo $mode==='my'?'active':''; ?>" href="stock_requests.php?mode=my">My Requests</a><?php endif; ?>
        <?php if($isStock||$isAdmin): ?><a class="tab <?php echo $mode==='docs'?'active':''; ?>" href="stock_requests.php?mode=docs">Documents for Approval</a><a class="tab <?php echo $mode==='branch'?'active':''; ?>" href="stock_requests.php?mode=branch">Branch Requests</a><?php endif; ?>
        <?php /* One Barcode + Certificate tab for every role, in sidebar order (Admin used to get Barcode twice). */ if($isBranch||$isStock||$isAdmin): ?><a class="tab <?php echo $mode==='barcode'?'active':''; ?>" href="stock_requests.php?mode=barcode">Barcode Requests</a><a class="tab <?php echo $mode==='certificate'?'active':''; ?>" href="stock_requests.php?mode=certificate">Certificate Requests<?php if($certTabAction>0): ?> <b class="tab-count" aria-label="<?php echo (int)$certTabAction; ?> need action"><?php echo (int)$certTabAction; ?></b><?php endif; ?></a><?php endif; ?>
        <?php if($isStock||$isAdmin): ?><a class="tab <?php echo $mode==='replenishment'?'active':''; ?>" href="stock_requests.php?mode=replenishment">My Replenishment</a><a class="tab <?php echo $mode==='receive'?'active':''; ?>" href="stock_requests.php?mode=receive">For Receive</a><a class="tab <?php echo $mode==='inventory'?'active':''; ?>" href="stock_requests.php?mode=inventory">Inventory</a><?php endif; ?>
        <?php if($isManager||$isAdmin): ?><a class="tab <?php echo $mode==='manager'?'active':''; ?>" href="stock_requests.php?mode=manager">Manager Approval</a><?php endif; ?>
        <?php if($isAdminOffice||$isAdmin): ?><a class="tab <?php echo $mode==='admin'?'active':''; ?>" href="stock_requests.php?mode=admin">Admin Office</a><?php endif; ?>
        <?php if($isStock||$isManager||$isAdminOffice||$isAdmin): ?><a class="tab <?php echo $mode==='history'?'active':''; ?>" href="stock_requests.php?mode=history">History</a><?php endif; ?>
    </nav>
</section>
<?php if($flash): ?><div class="notice <?php echo stockreq_h($flash['type']); ?>"><?php echo stockreq_h($flash['message']); ?></div><?php endif; ?>

<?php if($mode==='certificate'): ?>
<div class="cert-page">
<?php
$certFields=function(array $v) use($currentBranch){ $f=function($k) use($v){return stockreq_h($v[$k]??'');}; ?>
  <div class="form-grid">
    <div class="field"><label>Branch</label><input class="control readonly" value="<?php echo stockreq_h($v['branch']??$currentBranch); ?>" readonly></div>
    <div class="field"><label for="certSi">SI Number</label><input class="control" id="certSi" name="si_no" maxlength="50" value="<?php echo $f('si_no'); ?>" required></div>
    <div class="field"><label for="certClient">Client Name</label><input class="control" id="certClient" name="client_name" maxlength="190" value="<?php echo $f('client_name'); ?>" required></div>
    <div class="field"><label for="certMobile">Client Mobile</label><input class="control" id="certMobile" name="client_mobile" maxlength="50" inputmode="tel" value="<?php echo $f('client_mobile'); ?>" required></div>
    <div class="field"><label for="certAddress">Client Address (City / Area)</label><input class="control" id="certAddress" name="client_address" maxlength="190" value="<?php echo $f('client_address'); ?>" required></div>
    <div class="field"><label for="certDate">Purchase Date</label><input class="control" id="certDate" type="date" name="purchase_date" max="<?php echo date('Y-m-d'); ?>" value="<?php echo $f('purchase_date'); ?>" required></div>
    <div class="field full"><label for="certCodes">Item Codes</label><textarea class="control textarea" id="certCodes" name="item_codes" rows="5" placeholder="One item code per line" aria-describedby="certCodesHelp" required><?php echo $f('item_codes'); ?></textarea><span class="mini" id="certCodesHelp" style="display:block;margin-top:6px">One code per line, up to 1000 codes. Codes are saved in uppercase.</span></div>
    <div class="field full"><label for="certNote">Note to Stock Control — Optional</label><textarea class="control textarea" id="certNote" name="branch_note" maxlength="500"><?php echo $f('branch_note'); ?></textarea></div>
  </div>
<?php };
$certCodesList=function($text,$max=0){ $codes=certificate_codes($text); $show=$max>0?array_slice($codes,0,$max):$codes;
  echo '<ul class="cert-codes">'; foreach($show as $code) echo '<li>'.stockreq_h($code).'</li>'; if(count($codes)>count($show)) echo '<li>+'.(count($codes)-count($show)).' more</li>'; echo '</ul>'; };
?>
<?php if(!$certReady): ?>
<section class="card"><div class="warning" role="status"><?php echo stockreq_h(CERTIFICATE_SETUP_MESSAGE); ?></div></section>
<?php elseif(!$certSelected): ?>
<?php $certCanCreate=$isBranch||$isAdmin; ?>
<?php if($certCanCreate&&isset($_GET['certificate_new'])): ?>
<section class="card">
  <div class="cert-head"><div><h2>New Certificate Request</h2><p class="muted">One request covers all item codes from one client purchase. Stock Control prints the certificates and sends them in your Draft Pouch.</p></div><a class="btn btn-light" href="stock_requests.php?mode=certificate">Cancel</a></div>
  <form method="post"><?php echo csrf_field(); $certFields($certDraft?:[]); ?>
    <div class="actions"><button class="btn btn-primary" name="action" value="certificate_create">Submit Certificate Request</button></div>
  </form>
</section>
<?php endif; ?>
<section class="card">
  <div class="cert-head"><div><h2><?php echo $certScope===null?'Request queue':'My Certificate Requests'; ?></h2><p class="muted"><?php echo $certScope===null?'Print requested certificates, then add them to the same-Branch Draft Pouch.':'Track your requests and send one feedback photo after you receive the certificates.'; ?></p></div><?php if($certCanCreate): ?><a class="btn btn-primary" href="stock_requests.php?mode=certificate&certificate_new=1">+ New Certificate Request</a><?php endif; ?></div>
  <nav class="cert-chips" aria-label="Certificate Request status">
    <?php foreach(['ACTION'=>'Needs action',''=>'All','NEW'=>'','PREPARING'=>'','READY'=>'','IN_POUCH'=>'','IN_TRANSIT'=>'','RECEIVED'=>'','NEEDS_CORRECTION'=>'','NO_FEEDBACK'=>'No feedback'] as $st=>$lab): ?>
    <a class="cert-chip<?php echo $st==='NO_FEEDBACK'&&$certCounts['OVERDUE']>0?' cert-chip-warn':''; ?>" href="stock_requests.php?<?php echo stockreq_h(http_build_query(array_filter(['mode'=>'certificate','cert_status'=>$st===''?'ALL':$st,'cert_q'=>$certQ]))); ?>"<?php echo $certStatus===$st?' aria-current="page"':''; ?>><?php echo stockreq_h($lab!==''?$lab:certificate_status_label($st)); ?> <b><?php echo (int)$certCounts[$st===''?'ALL':$st]; ?></b></a>
    <?php endforeach; ?>
  </nav>
  <?php if($certCounts['OVERDUE']>0): ?><p class="mini" style="color:#a92424;font-weight:850"><?php echo (int)$certCounts['OVERDUE']; ?> received request<?php echo $certCounts['OVERDUE']===1?' has':'s have'; ?> had no feedback for <?php echo CERTIFICATE_FEEDBACK_OVERDUE_DAYS; ?> days or more.</p><?php endif; ?>
  <form method="get" class="cert-search" role="search">
    <input type="hidden" name="mode" value="certificate"><?php if($certStatus!==''): ?><input type="hidden" name="cert_status" value="<?php echo stockreq_h($certStatus); ?>"><?php endif; ?>
    <div class="field"><label for="certSearch">Search</label><input class="control" id="certSearch" type="search" name="cert_q" value="<?php echo stockreq_h($certQ); ?>" placeholder="Request no., SI no., client or item code"></div>
    <button class="btn btn-primary" type="submit">Search</button><?php if($certQ!==''||$certStatus!==''): ?><a class="btn btn-light" href="stock_requests.php?mode=certificate">Clear</a><?php endif; ?>
  </form>
  <p class="mini" role="status"><?php echo count($certRows); ?> matching request<?php echo count($certRows)===1?'':'s'; ?><?php echo $certStatus==='NO_FEEDBACK'?' • oldest received first':''; ?></p>
  <div class="cert-list">
  <?php if(!$certRows): ?><div class="empty"><?php echo $certQ!==''||$certStatus!==''?'No Certificate Requests match this search.':'No Certificate Requests yet.'; ?></div><?php else: ?>
  <table class="table"><thead><tr><th>Request No.</th><?php if($certScope===null): ?><th class="cert-w-sm">Branch</th><?php endif; ?><th>Client / SI No.</th><th>Item Codes</th><th class="cert-w-sm">Status</th><th class="cert-w-sm">Days without feedback</th><th class="cert-w-sm">Action</th></tr></thead><tbody>
  <?php foreach($certRows as $cr): $days=$cr['days_without_feedback']; ?>
  <tr>
    <td data-label="Request"><span class="req"><?php echo stockreq_h($cr['request_no']); ?></span><br><span class="mini"><?php echo stockreq_h(srp_date($cr['created_at'])); ?></span></td>
    <?php if($certScope===null): ?><td data-label="Branch"><b><?php echo stockreq_h($cr['branch']); ?></b></td><?php endif; ?>
    <td data-label="Client / SI No."><b><?php echo stockreq_h($cr['client_name']); ?></b><br><span class="mini">SI <?php echo stockreq_h($cr['si_no']); ?></span></td>
    <td data-label="Item Codes"><?php $certCodesList($cr['item_codes'],3); ?></td>
    <td data-label="Status"><span class="badge <?php echo barcode_status_class($cr['status']); ?>"><?php echo stockreq_h(certificate_status_label($cr['status'])); ?></span></td>
    <td data-label="Days without feedback"><?php if($days===null): ?>—<?php else: ?><span class="cert-days<?php echo (int)$days>=CERTIFICATE_FEEDBACK_OVERDUE_DAYS?' is-overdue':''; ?>"><?php echo (int)$days; ?> day<?php echo (int)$days===1?'':'s'; ?><?php echo (int)$days>=CERTIFICATE_FEEDBACK_OVERDUE_DAYS?' • Overdue':''; ?></span><?php endif; ?></td>
    <td data-label="Action"><a class="btn btn-light" href="stock_requests.php?mode=certificate&certificate_id=<?php echo (int)$cr['id']; ?>" aria-label="Open <?php echo stockreq_h($cr['request_no']); ?>"><?php echo in_array($cr['status'],['RECEIVED','CANCELLED'],true)&&$days===null?'View':'Open'; ?></a></td>
  </tr><?php endforeach; ?></tbody></table>
  <?php endif; ?>
  </div>
</section>
<?php else: $c=$certSelected; $cSt=strtoupper((string)$c['status']); $cOwn=$isBranch&&strtoupper((string)$c['branch'])===strtoupper($currentBranch); $cStock=$isStock||$isAdmin; $cCodes=certificate_codes($c['item_codes']); ?>
<section class="card">
  <div class="cert-head"><div><a class="pouch-link" href="stock_requests.php?mode=certificate">← Back to Certificate Requests</a><h2 style="margin-top:9px"><?php echo stockreq_h($c['request_no']); ?> <span class="badge <?php echo barcode_status_class($cSt); ?>"><?php echo stockreq_h(certificate_status_label($cSt)); ?></span></h2><p class="muted"><?php echo stockreq_h($c['branch']); ?> Branch → Stock Control • Requested <?php echo stockreq_h(srp_date($c['created_at'])); ?><?php if(!empty($c['requested_by_name'])): ?> by <?php echo stockreq_h($c['requested_by_name']); ?><?php endif; ?></p></div><span class="barcode-noninventory">Non-inventory certificate</span></div>
  <div class="barcode-detail-grid"><div class="barcode-detail-cell"><span>SI Number</span><b><?php echo stockreq_h($c['si_no']); ?></b></div><div class="barcode-detail-cell"><span>Purchase Date</span><b><?php echo stockreq_h(date('M d, Y',strtotime($c['purchase_date']))); ?></b></div><div class="barcode-detail-cell"><span>Client Name</span><b><?php echo stockreq_h($c['client_name']); ?></b></div><div class="barcode-detail-cell"><span>Client Mobile</span><b><?php echo stockreq_h($c['client_mobile']); ?></b></div></div>
  <div class="barcode-purpose"><span class="label">Client Address</span><b><?php echo stockreq_h($c['client_address']); ?></b></div>
  <div class="barcode-purpose"><span class="label">Item Codes (<?php echo count($cCodes); ?>)</span><?php $certCodesList($c['item_codes']); ?><?php if(trim((string)$c['branch_note'])!==''): ?><p class="muted" style="margin-bottom:0">Note to Stock Control: <?php echo nl2br(stockreq_h($c['branch_note'])); ?></p><?php endif; ?><?php if(trim((string)($c['stock_note']??''))!==''): ?><p class="muted" style="margin-bottom:0">Stock Control Note: <?php echo nl2br(stockreq_h($c['stock_note'])); ?></p><?php endif; ?></div>
  <?php if($cSt==='NEEDS_CORRECTION'): ?><div class="barcode-correction-alert"><b>Correction Required</b><div><?php echo nl2br(stockreq_h($c['correction_reason']?:'Stock Control returned this request for correction.')); ?></div><?php if(!empty($c['correction_requested_at'])): ?><div class="mini" style="margin-top:7px">Returned <?php echo stockreq_h(srp_date($c['correction_requested_at'])); ?><?php if(!empty($c['correction_requested_name'])): ?> • <?php echo stockreq_h($c['correction_requested_name']); ?><?php endif; ?></div><?php endif; ?></div><?php endif; ?>
  <?php if($cSt==='NEEDS_CORRECTION'&&($cOwn||$isAdmin)): ?>
  <form method="post" class="barcode-correction-form"><?php echo csrf_field(); ?><input type="hidden" name="certificate_id" value="<?php echo (int)$c['id']; ?>">
    <b>Correct &amp; Resubmit</b><p class="muted">Update the same Certificate Request. The request number and history are kept.</p>
    <?php $certFields(($certDraft?:[])+$c); ?>
    <div class="actions"><button class="btn btn-primary" name="action" value="certificate_resubmit">Resubmit to Stock Control</button></div>
  </form>
  <?php endif; ?>
  <?php if(!empty($c['pouch_code'])): ?><div class="barcode-pouch-note"><b>Draft / Delivery Pouch:</b> <?php echo stockreq_h($c['pouch_code']); ?> &nbsp; <a class="pouch-link" href="pouch_delivery.php?view=tracking">Open Pouch Delivery</a><br><span class="mini">Certificates are a non-inventory pouch item (quantity = number of item codes).</span></div><?php endif; ?>
  <?php if($cStock&&in_array($cSt,['NEW','PREPARING'],true)): ?>
  <form method="post" class="barcode-process"><?php echo csrf_field(); ?><input type="hidden" name="certificate_id" value="<?php echo (int)$c['id']; ?>">
    <b><?php echo $cSt==='NEW'?'Stock Control Action':'Printing in Progress'; ?></b><p class="muted"><?php echo $cSt==='NEW'?'Start printing these certificates, or return the request to the Branch if details are wrong.':'Mark Done Printing when all '.count($cCodes).' certificates are printed.'; ?></p>
    <div class="field"><label for="certStockNote">Note — required when returning for correction</label><textarea class="control textarea" id="certStockNote" name="stock_note" maxlength="500" placeholder="Optional note, or what the Branch needs to correct"></textarea></div>
    <div class="actions"><?php if($cSt==='NEW'): ?><button class="btn btn-primary" name="action" value="certificate_start">Start Preparing</button><?php else: ?><button class="btn btn-success" name="action" value="certificate_ready">Done Printing</button><?php endif; ?><button class="btn btn-light btn-correction" name="action" value="certificate_return">Return for Correction</button></div>
  </form>
  <?php endif; ?>
  <?php if($cStock&&$cSt==='READY'): ?><form method="post" class="barcode-process"><?php echo csrf_field(); ?><input type="hidden" name="certificate_id" value="<?php echo (int)$c['id']; ?>"><b>Done Printing</b><p class="muted">Add these certificates to the <?php echo stockreq_h($c['branch']); ?> Draft Pouch. A new Draft Pouch is created if none is open.</p><div class="actions"><button class="btn btn-primary" name="action" value="certificate_add_to_pouch">Add to Draft Pouch</button></div></form><?php endif; ?>
  <?php if($cSt==='IN_POUCH'): ?><div class="barcode-process"><b>Ready for Dispatch</b><p class="muted">The certificates are inside the Draft Pouch and move with it through Pouch Delivery.</p><?php if($cStock): ?><a class="btn btn-primary" href="pouch_delivery.php?view=tracking">Open Pouch Delivery</a><?php endif; ?></div><?php endif; ?>
  <?php if($cSt==='IN_TRANSIT'): ?><div class="barcode-process"><b>Released through Pouch Delivery</b><p class="muted">The pouch has been dispatched. The Branch confirms receipt in Pouch Delivery For Receive.</p></div><?php endif; ?>
  <?php if($cSt==='NEW'&&($cOwn||$isAdmin)): ?><form method="post" class="barcode-process danger-zone" onsubmit="return confirm('Cancel this Certificate Request?');"><?php echo csrf_field(); ?><input type="hidden" name="certificate_id" value="<?php echo (int)$c['id']; ?>"><b>Cancel Request</b><p class="muted">Available only before Stock Control starts preparing.</p><button class="btn btn-danger" name="action" value="certificate_cancel">Cancel Certificate Request</button></form><?php endif; ?>
  <?php if($cSt==='RECEIVED'): $cDays=$c['received_at']?(int)floor((strtotime('today')-strtotime(substr((string)$c['received_at'],0,10)))/86400):null; ?>
  <div class="barcode-process"><b>Received</b><p class="muted">The Branch confirmed receipt through Pouch Delivery<?php echo $c['received_at']?' on '.stockreq_h(srp_date($c['received_at'])):''; ?>.</p>
    <?php if($c['feedback_at']!==null): ?>
    <span class="label">Branch Feedback</span><p style="margin:4px 0"><a class="cert-photo-link" href="certificate_feedback_file.php?id=<?php echo (int)$c['id']; ?>" target="_blank" rel="noopener">Open feedback photo<?php echo !empty($c['feedback_file_name'])?' ('.stockreq_h($c['feedback_file_name']).')':''; ?></a></p><?php if(trim((string)$c['feedback_note'])!==''): ?><p class="muted" style="margin:4px 0">Remark: <?php echo nl2br(stockreq_h($c['feedback_note'])); ?></p><?php endif; ?><span class="mini">Submitted <?php echo stockreq_h(srp_date($c['feedback_at'])); ?><?php echo !empty($c['feedback_by_name'])?' by '.stockreq_h($c['feedback_by_name']):''; ?></span>
    <?php elseif($cOwn): ?>
    <form method="post" enctype="multipart/form-data"><?php echo csrf_field(); ?><input type="hidden" name="certificate_id" value="<?php echo (int)$c['id']; ?>">
      <p class="muted"><b>Send feedback:</b> attach one photo of the received certificates. Feedback can be submitted once.</p>
      <div class="form-grid"><div class="field"><label for="certPhoto">Feedback Photo</label><input class="control" id="certPhoto" type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" aria-describedby="certPhotoHelp" required><span class="mini" id="certPhotoHelp" style="display:block;margin-top:6px">One JPG, PNG or WEBP photo.</span></div><div class="field"><label for="certRemark">Remark — Optional</label><textarea class="control textarea" id="certRemark" name="remark" maxlength="500"></textarea></div></div>
      <div class="actions"><button class="btn btn-primary" name="action" value="certificate_feedback">Submit Feedback</button></div>
    </form>
    <?php else: ?>
    <p class="<?php echo $cDays!==null&&$cDays>=CERTIFICATE_FEEDBACK_OVERDUE_DAYS?'cert-days is-overdue':'muted'; ?>" style="margin:4px 0">Waiting for Branch feedback<?php echo $cDays!==null?' • '.$cDays.' day'.($cDays===1?'':'s').' since receipt'.($cDays>=CERTIFICATE_FEEDBACK_OVERDUE_DAYS?' • Overdue':''):''; ?></p>
    <?php endif; ?>
  </div>
  <?php endif; ?>
  <h3 class="section-title">Request History</h3><div class="barcode-log-list"><?php if(!$certLogs): ?><div class="empty">No history yet.</div><?php else: foreach($certLogs as $log): ?><div class="barcode-log"><b><?php echo stockreq_h(ucwords(strtolower(str_replace('_',' ',$log['action'])))); ?></b><small><?php echo stockreq_h(srp_date($log['created_at'])); ?> • <?php echo stockreq_h($log['actor_name']?:$log['actor_email']?:'System'); ?></small><?php if(trim((string)$log['details'])!==''): ?><div class="muted"><?php echo nl2br(stockreq_h($log['details'])); ?></div><?php endif; ?></div><?php endforeach; endif; ?></div>
</section>
<?php endif; ?>
</div>
<?php endif; ?>

<?php if($mode==='barcode' && ($isBranch||$isStock||$isAdmin)): ?>
<?php $showBarcodeCreate=($isBranch||$isAdmin)&&isset($_GET['barcode_new']); ?>
<?php if($showBarcodeCreate): ?>
<section class="card barcode-create-card">
    <div class="barcode-create-title"><div><h2>New Barcode Request</h2><small>Barcode labels are printed only when needed and do not affect Stock Control inventory.</small></div><a class="btn btn-light" href="stock_requests.php?mode=barcode">Cancel</a></div>
    <form method="post" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="form-grid">
            <div class="field"><label>Branch</label><input class="control readonly" value="<?php echo stockreq_h($currentBranch); ?>" readonly></div>
            <div class="field"><label>Barcode For</label><select class="control" name="barcode_for_type" required><option value="ITEM">Item</option><option value="JOB">Job</option><option value="OTHER">Other</option></select></div>
            <div class="field full"><label>Item / Job / Purpose</label><input class="control" name="barcode_for_label" maxlength="190" placeholder="e.g. Jewelry Tags, JOB-000145, Price Tags" required></div>
            <div class="field"><label>Reference — Optional</label><input class="control" name="barcode_for_ref" maxlength="120" placeholder="Item code or job number"></div>
            <div class="field"><label>Quantity</label><input class="control" type="number" name="requested_qty" min="1" max="100000" step="1" required></div>
            <div class="field"><label>Date Needed</label><input class="control" type="date" name="date_needed"></div>
            <div class="field"><label>Attachment <span style="color:#b42318">*</span></label><input class="control" type="file" name="barcode_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" required><span class="mini" style="display:block;margin-top:6px">Required • Photo or PDF • Maximum 10 MB</span></div>
            <div class="field full"><label>Note — Optional</label><textarea class="control textarea" name="branch_note" maxlength="500" placeholder="Additional details for Stock Control"></textarea></div>
        </div>
        <div class="actions"><button class="btn btn-primary" name="action" value="barcode_create">Submit Barcode Request</button></div>
    </form>
</section>
<?php endif; ?>

<?php if(!$selectedBarcode): ?>
<div class="barcode-kpis">
    <?php if($isStock||$isAdmin): ?>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">N</div><div><b><?php echo (int)$barcodeCounts['NEW']; ?></b><span>New Requests</span></div></div>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">P</div><div><b><?php echo (int)$barcodeCounts['PREPARING']; ?></b><span>Preparing</span></div></div>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">R</div><div><b><?php echo (int)($barcodeCounts['READY']+$barcodeCounts['IN_POUCH']); ?></b><span>Ready / In Pouch</span></div></div>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">✓</div><div><b><?php echo (int)$barcodeCounts['RECEIVED']; ?></b><span>Received</span></div></div>
    <?php else: ?>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">#</div><div><b><?php echo array_sum($barcodeCounts); ?></b><span>My Requests</span></div></div>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">P</div><div><b><?php echo (int)($barcodeCounts['PREPARING']+$barcodeCounts['READY']+$barcodeCounts['IN_POUCH']); ?></b><span>Being Prepared</span></div></div>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">→</div><div><b><?php echo (int)$barcodeCounts['IN_TRANSIT']; ?></b><span>Released</span></div></div>
    <div class="barcode-kpi"><div class="barcode-kpi-icon">✓</div><div><b><?php echo (int)$barcodeCounts['RECEIVED']; ?></b><span>Received</span></div></div>
    <?php endif; ?>
</div>
<section class="card">
    <div class="barcode-head"><div><h2><?php echo $isStock||$isAdmin?'Barcode Requests':'My Barcode Requests'; ?></h2><p class="muted"><?php echo $isStock||$isAdmin?'Process Branch barcode requests, then add ready barcodes to the same-Branch Draft Pouch.':'Create barcode requests and track them through Pouch Delivery.'; ?></p></div><?php if($isBranch||$isAdmin): ?><a class="btn btn-primary" href="stock_requests.php?mode=barcode&barcode_new=1">+ New Barcode Request</a><?php endif; ?></div>
    <form method="get" class="barcode-toolbar bfi-toolbar" id="barcodeFilters" data-live-preserve>
      <input type="hidden" name="mode" value="barcode">
      <div class="field"><label for="barcodeSearch">Search</label><input class="control" name="barcode_q" id="barcodeSearch" type="search" value="<?php echo barcode_h(bfi_context()['barcode_q']??''); ?>" placeholder="Search request, branch, item or job"></div>
      <div class="field"><label for="barcodeStatus">Delivery Status</label><select class="control" name="barcode_status" id="barcodeStatus"><option value="">All Delivery Statuses</option><?php foreach(['NEW','NEEDS_CORRECTION','PREPARING','READY','IN_POUCH','IN_TRANSIT','RECEIVED','CANCELLED'] as $st): ?><option value="<?php echo $st; ?>" <?php echo (bfi_context()['barcode_status']??'')===$st?'selected':''; ?>><?php echo barcode_h(barcode_status_label($st)); ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="barcodeFeedback">Installation Feedback</label><select class="control" name="feedback_status" id="barcodeFeedback"><option value="">All Feedback</option><?php foreach(bfi_labels()+['SETUP_PENDING'=>'Feedback Unavailable','RECEIPT_REVIEW'=>'Receipt Review Required','LEGACY'=>'Legacy - Feedback Not Required'] as $st=>$label): ?><option value="<?php echo $st; ?>" <?php echo (bfi_context()['feedback_status']??'')===$st?'selected':''; ?>><?php echo barcode_h($label); ?></option><?php endforeach; ?></select></div>
      <button class="btn btn-light" type="button" id="barcodeClear">Clear Search</button>
      <noscript><button class="btn btn-primary" type="submit">Search</button></noscript>
    </form>
    <div id="barcodeResults" data-live-preserve>
    <p class="mini" role="status" id="barcodeResultStatus" aria-live="polite"><?php echo $barcodeList['total']===null?'Matching requests are temporarily unavailable. Please retry later.':(int)$barcodeList['total'].' matching requests'; ?></p>
    <?php if($barcodeList['unavailable']): ?><p class="muted" role="status">Installation feedback is temporarily unavailable. Delivery records remain available; feedback totals cannot be confirmed.</p><?php endif; ?>
    <div class="table-wrap barcode-table">
    <?php if(!$barcodeRows): ?><div class="barcode-empty"><?php echo $barcodeList['total']===null?'Unable to confirm these results. Retry later or clear the Installation Feedback filter.':'No Barcode Requests match these filters.'; ?></div><?php else: ?>
    <table class="table"><thead><tr><th>Request No.</th><?php if($isStock||$isAdmin): ?><th>Branch</th><?php endif; ?><th>Barcode For</th><th>Qty</th><th>Date Needed</th><th>Status</th><th>Action</th></tr></thead><tbody id="barcodeTableBody">
    <?php foreach($barcodeRows as $br): $search=strtolower(implode(' ',[$br['request_no'],$br['branch'],$br['barcode_for_label'],$br['barcode_for_ref'],$br['status']])); ?>
    <tr class="barcode-data-row" data-search="<?php echo stockreq_h($search); ?>" data-status="<?php echo stockreq_h($br['status']); ?>">
      <td data-label="Request"><span class="req"><?php echo stockreq_h($br['request_no']); ?></span><br><span class="mini"><?php echo stockreq_h(srp_date($br['created_at'])); ?></span></td>
      <?php if($isStock||$isAdmin): ?><td data-label="Branch"><b><?php echo stockreq_h($br['branch']); ?></b></td><?php endif; ?>
      <td data-label="Barcode For"><b><?php echo stockreq_h($br['barcode_for_label']); ?></b><?php if(trim((string)$br['barcode_for_ref'])!==''): ?><br><span class="mini"><?php echo stockreq_h($br['barcode_for_ref']); ?></span><?php endif; ?></td>
      <td data-label="Qty"><?php echo (int)$br['requested_qty']; ?></td>
      <td data-label="Date Needed"><?php echo stockreq_h($br['date_needed']?date('M d, Y',strtotime($br['date_needed'])):'—'); ?></td>
      <td data-label="Status"><div class="bfi-list-status"><span class="badge <?php echo barcode_status_class($br['status']); ?>"><?php echo stockreq_h(barcode_status_label($br['status'])); ?></span><?php if($br['feedback_status']): ?><span class="badge <?php echo $br['feedback_status']==='COMPLETED'?'green':($br['feedback_status']==='NEEDS_UPDATE'?'red':'orange'); ?>"><?php echo barcode_h(bfi_label($br['feedback_status'])); ?></span><?php if($br['feedback_task_id']): ?><span class="mini"><?php echo (int)$br['verified_qty']; ?> / <?php echo (int)$br['sent_qty']; ?> verified</span><?php elseif($br['feedback_status']==='AWAITING_FEEDBACK'): ?><span class="mini"><?php echo bfi_ready($conn)?'Open request to initialize feedback.':'Administrator setup required.'; ?></span><?php endif; ?><?php endif; ?></div></td>
      <td data-label="Action"><a class="btn btn-light" href="stock_requests.php?mode=barcode&barcode_id=<?php echo (int)$br['id']; echo barcode_h(bfi_context_suffix()); ?>"><?php echo in_array($br['status'],['RECEIVED','CANCELLED'],true)?'View':'Open'; ?></a></td>
    </tr><?php endforeach; ?></tbody></table>
    <?php endif; ?>
    </div>
    <?php if($barcodeList['pages']!==null): ?><nav class="bfi-pagination" aria-label="Barcode Request pages"><?php if($barcodeList['page']>1): ?><a class="btn btn-light" href="stock_requests.php?<?php echo barcode_h(http_build_query(array_merge(['mode'=>'barcode'],bfi_context(),['barcode_page'=>$barcodeList['page']-1]))); ?>">Previous</a><?php endif; ?><span class="mini">Page <?php echo $barcodeList['page']; ?> of <?php echo $barcodeList['pages']; ?></span><?php if($barcodeList['page']<$barcodeList['pages']): ?><a class="btn btn-light" href="stock_requests.php?<?php echo barcode_h(http_build_query(array_merge(['mode'=>'barcode'],bfi_context(),['barcode_page'=>$barcodeList['page']+1]))); ?>">Next</a><?php endif; ?></nav><?php endif; ?>
    </div>
</section>
<?php else: ?>
<section class="card">
  <div class="barcode-head"><div><a class="pouch-link" href="stock_requests.php?mode=barcode<?php echo barcode_h(bfi_context_suffix()); ?>">← Back to Barcode Requests</a><h2 style="margin-top:9px"><?php echo stockreq_h($selectedBarcode['request_no']); ?> <span class="badge <?php echo barcode_status_class($selectedBarcode['status']); ?>"><?php echo stockreq_h(barcode_status_label($selectedBarcode['status'])); ?></span></h2><p class="muted"><?php echo stockreq_h($selectedBarcode['branch']); ?> Branch → Stock Control • Requested <?php echo stockreq_h(srp_date($selectedBarcode['created_at'])); ?></p></div><span class="barcode-noninventory">Non-inventory barcode</span></div>
  <div class="barcode-detail-grid"><div class="barcode-detail-cell"><span>Branch</span><b><?php echo stockreq_h($selectedBarcode['branch']); ?></b></div><div class="barcode-detail-cell"><span>Requested Qty</span><b><?php echo (int)$selectedBarcode['requested_qty']; ?> pcs</b></div><div class="barcode-detail-cell"><span>Prepared Qty</span><b><?php echo $selectedBarcode['prepared_qty']!==null?(int)$selectedBarcode['prepared_qty'].' pcs':'—'; ?></b></div><div class="barcode-detail-cell"><span>Date Needed</span><b><?php echo stockreq_h($selectedBarcode['date_needed']?date('M d, Y',strtotime($selectedBarcode['date_needed'])):'—'); ?></b></div></div>
  <div class="barcode-purpose"><span class="label">Barcode For</span><b><?php echo stockreq_h($selectedBarcode['barcode_for_label']); ?></b><div class="mini" style="margin-top:5px"><?php echo stockreq_h(ucfirst(strtolower($selectedBarcode['barcode_for_type']))); ?><?php if(trim((string)$selectedBarcode['barcode_for_ref'])!==''): ?> • <?php echo stockreq_h($selectedBarcode['barcode_for_ref']); ?><?php endif; ?></div><?php if(trim((string)$selectedBarcode['branch_note'])!==''): ?><p class="muted" style="margin-bottom:0">Branch Note: <?php echo nl2br(stockreq_h($selectedBarcode['branch_note'])); ?></p><?php endif; ?></div>
  <div class="barcode-purpose"><span class="label">Branch Attachment</span><?php if(!empty($selectedBarcode['attachment_path'])): ?><div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:8px"><div><b><?php echo stockreq_h($selectedBarcode['attachment_name']?:'Barcode Request Attachment'); ?></b><?php $barcodeFileSize=barcode_format_file_size($selectedBarcode['attachment_size']??0); if($barcodeFileSize!==''): ?><div class="mini" style="margin-top:4px"><?php echo stockreq_h($barcodeFileSize); ?><?php if(!empty($selectedBarcode['attachment_type'])): ?> • <?php echo stockreq_h($selectedBarcode['attachment_type']); ?><?php endif; ?></div><?php endif; ?></div><a class="btn btn-light" href="<?php echo stockreq_h($selectedBarcode['attachment_path']); ?>" target="_blank" rel="noopener">Open Attachment</a></div><?php else: ?><p class="muted" style="margin:8px 0 0">No attachment is stored for this legacy request.</p><?php endif; ?></div>
  <?php if($selectedBarcode['status']==='NEEDS_CORRECTION'): ?>
  <div class="barcode-correction-alert"><b>Correction Required</b><div><?php echo nl2br(stockreq_h($selectedBarcode['correction_reason']?:'Stock Control returned this request for correction.')); ?></div><?php if(!empty($selectedBarcode['correction_requested_at'])): ?><div class="mini" style="margin-top:7px">Returned <?php echo stockreq_h(srp_date($selectedBarcode['correction_requested_at'])); ?><?php if(!empty($selectedBarcode['correction_requested_name'])||!empty($selectedBarcode['correction_requested_email'])): ?> • <?php echo stockreq_h($selectedBarcode['correction_requested_name']?:$selectedBarcode['correction_requested_email']); ?><?php endif; ?></div><?php endif; ?></div>
  <?php endif; ?>
  <?php if(($isBranch||$isAdmin)&&$selectedBarcode['status']==='NEEDS_CORRECTION'&&($isAdmin||strtoupper((string)$selectedBarcode['branch'])===strtoupper($currentBranch))): ?>
  <form method="post" enctype="multipart/form-data" class="barcode-correction-form">
    <?php echo csrf_field(); ?><input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>">
    <b>Correct & Resubmit</b><p class="muted">Update the same Barcode Request. The request number and history will be retained.</p>
    <div class="form-grid">
      <div class="field"><label>Barcode For</label><select class="control" name="barcode_for_type" required><?php foreach(['ITEM'=>'Item','JOB'=>'Job','OTHER'=>'Other'] as $v=>$lab): ?><option value="<?php echo $v; ?>" <?php echo strtoupper((string)$selectedBarcode['barcode_for_type'])===$v?'selected':''; ?>><?php echo $lab; ?></option><?php endforeach; ?></select></div>
      <div class="field"><label>Quantity</label><input class="control" type="number" name="requested_qty" min="1" max="100000" step="1" value="<?php echo (int)$selectedBarcode['requested_qty']; ?>" required></div>
      <div class="field full"><label>Item / Job / Purpose</label><input class="control" name="barcode_for_label" maxlength="190" value="<?php echo stockreq_h($selectedBarcode['barcode_for_label']); ?>" required></div>
      <div class="field"><label>Reference — Optional</label><input class="control" name="barcode_for_ref" maxlength="120" value="<?php echo stockreq_h($selectedBarcode['barcode_for_ref']); ?>"></div>
      <div class="field"><label>Date Needed</label><input class="control" type="date" name="date_needed" value="<?php echo stockreq_h($selectedBarcode['date_needed']); ?>"></div>
      <div class="field full"><label>Replacement Attachment <?php echo empty($selectedBarcode['attachment_path'])?'<span style="color:#b42318">*</span>':'— Optional'; ?></label><input class="control" type="file" name="barcode_attachment" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" <?php echo empty($selectedBarcode['attachment_path'])?'required':''; ?>><span class="mini" style="display:block;margin-top:6px"><?php echo empty($selectedBarcode['attachment_path'])?'Required because this request has no stored attachment.':'Leave empty to keep the current attachment, or choose a new photo/PDF to replace it.'; ?> Maximum 10 MB.</span></div>
      <div class="field full"><label>Note — Optional</label><textarea class="control textarea" name="branch_note" maxlength="500"><?php echo stockreq_h($selectedBarcode['branch_note']); ?></textarea></div>
    </div>
    <div class="actions"><button class="btn btn-primary" name="action" value="barcode_resubmit">Resubmit to Stock Control</button></div>
  </form>
  <?php endif; ?>
  <?php if(!empty($selectedBarcode['pouch_code'])): ?><div class="barcode-pouch-note"><b>Draft / Delivery Pouch:</b> <?php echo stockreq_h($selectedBarcode['pouch_code']); ?> &nbsp; <a class="pouch-link" href="pouch_delivery.php?view=tracking">Open Pouch Delivery</a><br><span class="mini">Barcode is included as a non-inventory pouch item. Any linked Stock Request in the same pouch keeps its normal inventory deduction.</span></div><?php endif; ?>
  <?php if(($isStock||$isAdmin)&&$selectedBarcode['status']==='NEW'): ?><form method="post" class="barcode-process"><?php echo csrf_field(); ?><input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>"><b>Stock Control Action</b><p class="muted">Start preparing the requested barcode labels, or return the same ticket to the Branch if details are incomplete.</p><div class="field"><label>Stock Control Note — Optional</label><textarea class="control textarea" name="stock_note" maxlength="500"></textarea></div><div class="actions"><button class="btn btn-primary" name="action" value="barcode_start">Start Preparing</button><button class="btn btn-light btn-correction" type="button" data-barcode-correction-open>Return for Correction</button></div></form><?php endif; ?>
  <?php if(($isStock||$isAdmin)&&$selectedBarcode['status']==='PREPARING'): ?><form method="post" class="barcode-process"><?php echo csrf_field(); ?><input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>"><b>Prepare Barcode</b><p class="muted">Enter the actual printed quantity. This does not deduct inventory.</p><div class="form-grid"><div class="field"><label>Prepared Quantity</label><input class="control" type="number" name="prepared_qty" min="1" max="<?php echo (int)$selectedBarcode['requested_qty']; ?>" step="1" value="<?php echo (int)$selectedBarcode['requested_qty']; ?>" required></div><div class="field"><label>Stock Control Note — Optional</label><input class="control" name="stock_note" maxlength="500" value="<?php echo stockreq_h($selectedBarcode['stock_note']??''); ?>"></div></div><div class="actions"><button class="btn btn-success" name="action" value="barcode_mark_ready">Mark Ready</button><button class="btn btn-light btn-correction" type="button" data-barcode-correction-open>Return for Correction</button></div></form><?php endif; ?>
  <?php if(($isStock||$isAdmin)&&$selectedBarcode['status']==='READY'): ?><?php
    $existingDraft=null;$bq=mysqli_prepare($conn,"SELECT id,pouch_code FROM pouches WHERE source_branch='SM' AND current_branch='SM' AND target_branch=? AND status='DRAFT' AND request_linked=1 ORDER BY id DESC LIMIT 1");if($bq){mysqli_stmt_bind_param($bq,'s',$selectedBarcode['branch']);mysqli_stmt_execute($bq);$brs=mysqli_stmt_get_result($bq);$existingDraft=$brs?mysqli_fetch_assoc($brs):null;mysqli_stmt_close($bq);} ?>
    <form method="post" class="barcode-process"><?php echo csrf_field(); ?><input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>"><b>Add to Draft Pouch</b><p class="muted"><?php echo $existingDraft?'A same-Branch Draft Pouch is available and will be reused.':'No same-Branch Draft Pouch is open. ORDESK will create one automatically.'; ?></p><?php if($existingDraft): ?><div class="barcode-pouch-note">Use existing Draft Pouch <b><?php echo stockreq_h($existingDraft['pouch_code']); ?></b> for <?php echo stockreq_h($selectedBarcode['branch']); ?>.</div><?php endif; ?><div class="actions"><button class="btn btn-primary" name="action" value="barcode_add_to_pouch">Add to <?php echo $existingDraft?'Existing':'New'; ?> Draft Pouch</button></div></form>
  <?php endif; ?>
  <?php if($selectedBarcode['status']==='IN_POUCH'): ?><div class="barcode-process"><b>Ready for Dispatch</b><p class="muted">This Barcode Request is already inside the Draft Pouch. Stock Control can add normal Additional Items in Pouch Delivery or wait for same-Branch Stock Requests before dispatch.</p><?php if($isStock||$isAdmin): ?><a class="btn btn-primary" href="pouch_delivery.php?view=tracking">Open Pouch Delivery</a><?php endif; ?></div><?php endif; ?>
  <?php if($selectedBarcode['status']==='IN_TRANSIT'): ?><div class="barcode-process"><b>Released through Pouch Delivery</b><p class="muted">The pouch has been dispatched. The Branch will confirm receipt in the normal Pouch Delivery For Receive flow.</p></div><?php endif; ?>
  <?php if($selectedBarcode['status']==='RECEIVED'): ?><div class="barcode-process"><b>Received</b><p class="muted">The Branch confirmed receipt through Pouch Delivery<?php echo $selectedBarcode['received_at']?' on '.stockreq_h(srp_date($selectedBarcode['received_at'])):''; ?>.</p></div><?php endif; ?>
  <?php if(($isBranch||$isAdmin)&&$selectedBarcode['status']==='NEW'&&($isAdmin||strtoupper((string)$selectedBarcode['branch'])===strtoupper($currentBranch))): ?><form method="post" class="barcode-process danger-zone" onsubmit="return confirm('Cancel this Barcode Request?');"><?php echo csrf_field(); ?><input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>"><b>Cancel Request</b><p class="muted">Available only before Stock Control starts preparing.</p><button class="btn btn-danger" name="action" value="barcode_cancel">Cancel Barcode Request</button></form><?php endif; ?>
  <?php if(($isStock||$isAdmin)&&in_array($selectedBarcode['status'],['NEW','PREPARING'],true)): ?>
  <div class="barcode-modal" id="barcodeCorrectionModal" hidden>
    <div class="barcode-modal-card" role="dialog" aria-modal="true" aria-labelledby="barcodeCorrectionTitle">
      <div class="barcode-modal-head"><div><h3 id="barcodeCorrectionTitle">Return Barcode Request</h3><p class="muted" style="margin:5px 0 0">The same ticket will be sent back to the Branch for correction.</p></div><button type="button" class="barcode-modal-close" data-barcode-correction-close aria-label="Close">×</button></div>
      <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="barcode_id" value="<?php echo (int)$selectedBarcode['id']; ?>"><div class="field"><label>Reason for Correction <span style="color:#b42318">*</span></label><textarea class="control textarea" name="correction_reason" maxlength="500" placeholder="Tell the Branch exactly what needs to be corrected." required></textarea></div><div class="barcode-modal-actions"><button class="btn btn-light" type="button" data-barcode-correction-close>Cancel</button><button class="btn btn-danger" name="action" value="barcode_return_correction">Return to Branch</button></div></form>
    </div>
  </div>
  <?php endif; ?>
  <?php require __DIR__.'/helpers/barcode_feedback_view.php'; ?>
  <h3 class="section-title">Request History</h3><div class="barcode-log-list"><?php if(!$barcodeLogs): ?><div class="empty">No history yet.</div><?php else: foreach($barcodeLogs as $log): ?><div class="barcode-log"><b><?php echo stockreq_h(str_replace('_',' ',$log['action'])); ?></b><small><?php echo stockreq_h(srp_date($log['created_at'])); ?> • <?php echo stockreq_h($log['actor_name']?:$log['actor_email']?:'System'); ?></small><?php if(trim((string)$log['details'])!==''): ?><div class="muted"><?php echo nl2br(stockreq_h($log['details'])); ?></div><?php endif; ?></div><?php endforeach; endif; ?></div>
</section>
<?php endif; ?>
<script>
(function(){const modal=document.getElementById('barcodeCorrectionModal');if(!modal)return;const openers=[...document.querySelectorAll('[data-barcode-correction-open]')],closers=[...document.querySelectorAll('[data-barcode-correction-close]')];const open=()=>{modal.hidden=false;const ta=modal.querySelector('textarea[name=\"correction_reason\"]');setTimeout(()=>ta?.focus(),0);};const close=()=>{modal.hidden=true;};openers.forEach(b=>b.addEventListener('click',open));closers.forEach(b=>b.addEventListener('click',close));modal.addEventListener('click',e=>{if(e.target===modal)close();});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!modal.hidden)close();});})();
</script>
<?php endif; ?>

<?php if($mode==='new' && ($isBranch||$isAdmin)): ?>
<section class="card">
    <h2>Request from Stock Control</h2>
    <p class="muted">Choose only the items you need. Quantity left at zero will not be included.</p>
    <div class="tabs">
        <a class="tab <?php echo $newKind==='material'?'active':''; ?>" href="stock_requests.php?mode=new&kind=material">Materials / Gas</a>
        <?php if(stockreq_allowed_solution_branch($currentBranch)||$isAdmin): ?><a class="tab <?php echo $newKind==='solution'?'active':''; ?>" href="stock_requests.php?mode=new&kind=solution">Goldsmith / Solution</a><?php endif; ?>
    </div>
    <form method="post">
        <?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="new">
        <div class="form-grid"><div class="field full"><label>Purpose / Note</label><textarea class="control textarea" name="purpose" placeholder="Why do you need these items?"></textarea></div></div>
        <div class="catalog">
        <?php $cat=$newKind==='solution'?$branchSolutionCatalog:$branchMaterialCatalog;foreach($cat as$code=>$cfg):$unit=strtoupper((string)($cfg['unit']??'UNIT')); ?>
            <div class="catalog-item"><h3><?php echo stockreq_h($cfg['name']); ?></h3><small><?php echo $unit==='GRAM'?'Gram(s)':($unit==='LITER'?'Liter(s)':($unit==='ML'?'80ML / 100ML container':'Piece(s)')); ?></small>
                <div class="row-controls">
                    <div><span class="label">Quantity</span><input class="control" type="number" min="0" step="<?php echo $unit==='UNIT'?'1':'0.01'; ?>" name="qty[<?php echo stockreq_h($code); ?>]" value="0"></div>
                    <?php if($newKind==='solution'&&$unit==='ML'): ?><div><span class="label">Size</span><select class="control" name="size_ml[<?php echo stockreq_h($code); ?>]"><option value="80">80 ML</option><option value="100">100 ML</option></select></div><?php else: ?><div><span class="label">Unit</span><input class="control readonly" value="<?php echo stockreq_h($unit==='UNIT'?'PCS':$unit); ?>" readonly></div><?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <div class="sticky-actions"><button class="btn btn-primary" name="action" value="<?php echo $newKind==='solution'?'create_branch_solution':'create_branch_material'; ?>">Submit Stock Request</button></div>
    </form>
</section>
<?php endif; ?>

<?php if($mode==='replenishment' && ($isStock||$isAdmin)): ?>
<section class="card"><h2>Request Replenishment</h2><p class="muted">Stock Control replenishment follows Manager approval before Admin Office processing.</p>
<form method="post" enctype="multipart/form-data"><?php echo csrf_field(); $dr=$_SESSION['stockreq_repl_draft']??[]; unset($_SESSION['stockreq_repl_draft']); $drq=is_array($dr['qty']??null)?$dr['qty']:[]; ?><input type="hidden" name="return_mode" value="replenishment"><div class="form-grid"><div class="field full"><label>Note to Manager *</label><textarea class="control textarea" name="purpose" placeholder="Reason for replenishment" required minlength="3" maxlength="500"><?php echo stockreq_h($dr['purpose']??''); ?></textarea></div><div class="field full"><label>Attachments *</label><input class="control" type="file" name="attachments[]" multiple required accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"><span class="mini">Photo or PDF, up to 5 files, 10 MB each</span></div></div>
<div class="catalog"><?php foreach($replenishCatalog as$code=>$cfg):$unit=strtoupper((string)($cfg['unit']??'UNIT'));$isLiquid=$unit==='ML'; ?>
<div class="catalog-item"><h3><?php echo stockreq_h($cfg['name']); ?></h3><small><?php echo $isLiquid?'1 Liter unit':($unit==='UNIT'?'Piece(s)':ucfirst(strtolower($unit)).'(s)'); ?></small><div class="row-controls"><div><span class="label">Quantity</span><input class="control" type="number" min="0" step="<?php echo $unit==='UNIT'?'1':'0.01'; ?>" name="qty[<?php echo stockreq_h($code); ?>]" value="<?php echo stockreq_h($drq[$code]??0); ?>"></div><div><span class="label">Unit</span><input class="control readonly" value="<?php echo $isLiquid?'Liter':stockreq_h($unit==='UNIT'?'PCS':$unit); ?>" readonly></div></div></div>
<?php endforeach; ?></div><div class="sticky-actions"><button class="btn btn-primary" name="action" value="create_replenishment">Submit for Manager Approval</button></div></form></section>
<?php endif; ?>

<?php if($mode==='docs' && ($isStock||$isAdmin)): ?>
<section class="card"><h2>Send Document to Manager</h2><p class="muted">Attach the document and a short note. The Manager will approve or reject it.</p>
<form method="post" enctype="multipart/form-data"><?php echo csrf_field(); $dd=$_SESSION['stockreq_doc_draft']??[]; unset($_SESSION['stockreq_doc_draft']); ?><input type="hidden" name="return_mode" value="docs"><div class="form-grid">
<div class="field full"><label>What are you sending? *</label><input class="control" name="doc_title" required minlength="3" maxlength="150" placeholder="e.g. Q4 supplies quotation" value="<?php echo stockreq_h($dd['title']??''); ?>"></div>
<div class="field full"><label>Attachments *</label><input class="control" type="file" name="attachments[]" multiple required accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"><span class="mini">Photo or PDF, up to 5 files, 10 MB each</span></div>
<div class="field full"><label>Note to Manager *</label><textarea class="control textarea" name="doc_note" required minlength="3" maxlength="500"><?php echo stockreq_h($dd['note']??''); ?></textarea></div></div>
<div class="sticky-actions"><button class="btn btn-primary" name="action" value="create_document">Send to Manager</button></div></form></section>
<?php endif; ?>

<?php if($mode!=='new' && $mode!=='inventory' && $mode!=='barcode' && $mode!=='certificate'): ?>
<?php $activeCount=0;$doneCount=0;$pendingCount=0;foreach($rows as$x){if(in_array($x['status'],['COMPLETED','CANCELLED','MANAGER_DECLINED'],true))$doneCount++;else$activeCount++;if(in_array($x['status'],['SUBMITTED','PENDING_MANAGER_APPROVAL','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','RELEASED'],true))$pendingCount++;} ?>
<div class="summary"><div class="stat"><span>Records</span><b><?php echo count($rows); ?></b></div><div class="stat"><span>Needs Action</span><b><?php echo $pendingCount; ?></b></div><div class="stat"><span>Active</span><b><?php echo $activeCount; ?></b></div><div class="stat"><span>History / Done</span><b><?php echo $doneCount; ?></b></div></div>
<?php if($mode==='manager'): ?><nav class="tabs" style="margin-bottom:12px"><?php foreach(['all'=>'All','replenishment'=>'Replenishment','documents'=>'Documents'] as $tk=>$tl): ?><a class="tab <?php echo $mgrTab===$tk?'active':''; ?>" href="stock_requests.php?mode=manager&tab=<?php echo $tk; ?>"><?php echo $tl; ?> <span class="badge orange"><?php echo (int)$mgrCnt[$tk]; ?></span></a><?php endforeach; ?></nav><?php endif; ?>
<section class="card"><h2><?php echo stockreq_h($modeTitle); ?></h2><p class="muted">Open a request to review items, status, notes, and available actions.</p><div class="table-wrap">
<?php if(!$rows): ?><div class="empty">No Stock Requests in this view.</div><?php else: $xc=in_array($mode,['manager','docs'],true); ?><table class="table"><thead><tr><th>Request</th><th>Type</th><?php if(!$xc): ?><th>Branch</th><?php endif; ?><th>Requested By</th><?php if($xc): ?><th>Note</th><th>Files</th><?php endif; ?><th>Status</th><?php if($mode==='docs'): ?><th>Manager Note</th><?php endif; ?><th>Updated</th><?php if($mode==='history'): ?><th>Decided</th><th>Days Lapsed</th><?php endif; ?><th>Action</th></tr></thead><tbody><?php foreach($rows as$r): ?><tr><td><?php if($r['request_type']==='STOCK_DOCUMENT'): ?><b><?php echo stockreq_h($r['purpose']); ?></b><br><?php endif; ?><span class="req"><?php echo stockreq_h($r['request_no']); ?></span><br><span class="mini"><?php echo stockreq_h(srp_date($r['created_at'])); ?></span></td><td><?php echo stockreq_h(srp_type_label($r['request_type'])); ?></td><?php if(!$xc): ?><td><?php echo stockreq_h($r['branch']?:'—'); ?></td><?php endif; ?><td><?php echo stockreq_h($r['requested_by_name']?:$r['requested_by_email']?:'—'); ?></td><?php if($xc): ?><td><?php echo stockreq_h(srp_excerpt(srp_note($r))); ?></td><td><?php echo (int)($attCounts[(int)$r['id']]??0); ?></td><?php endif; ?><td><span class="badge <?php echo srp_status_class($r['status']); ?>"><?php echo stockreq_h(stockreq_status_label($r['status'])); ?></span></td><?php if($mode==='docs'): ?><td><?php echo stockreq_h(srp_excerpt($r['manager_notes']??'')); ?></td><?php endif; ?><td><?php echo stockreq_h(srp_date($r['updated_at'])); ?></td><?php if($mode==='history'): ?><td><?php echo stockreq_h(srp_date($r['manager_action_at'])); ?></td><td><?php echo stockreq_h(srp_days_lapsed($r['created_at'],$r['manager_action_at'])); ?></td><?php endif; ?><td><a class="btn btn-light" href="stock_requests.php?mode=<?php echo stockreq_h($mode); ?>&request_id=<?php echo (int)$r['id']; ?>">View</a></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section>
<?php if($mode==='manager'): ?><section class="card"><h2>Recently Decided</h2><p class="muted">Last 15 decisions. <a href="stock_requests.php?mode=history">Open Approval History</a></p><div class="table-wrap"><?php if(!$decidedRows): ?><div class="empty">No decisions yet.</div><?php else: ?><table class="table"><thead><tr><th>Request</th><th>Type</th><th>Requested By</th><th>Note</th><th>Files</th><th>Status</th><th>Decided</th><th>Days Lapsed</th><th>Action</th></tr></thead><tbody><?php foreach($decidedRows as$r): ?><tr><td><?php if($r['request_type']==='STOCK_DOCUMENT'): ?><b><?php echo stockreq_h($r['purpose']); ?></b><br><?php endif; ?><span class="req"><?php echo stockreq_h($r['request_no']); ?></span><br><span class="mini"><?php echo stockreq_h(srp_date($r['created_at'])); ?></span></td><td><?php echo stockreq_h(srp_type_label($r['request_type'])); ?></td><td><?php echo stockreq_h($r['requested_by_name']?:$r['requested_by_email']?:'—'); ?></td><td><?php echo stockreq_h(srp_excerpt(srp_note($r))); ?></td><td><?php echo (int)($attCounts[(int)$r['id']]??0); ?></td><td><span class="badge <?php echo srp_status_class($r['status']); ?>"><?php echo stockreq_h(stockreq_status_label($r['status'])); ?></span></td><td><?php echo stockreq_h(srp_date($r['manager_action_at'])); ?></td><td><?php echo stockreq_h(srp_days_lapsed($r['created_at'],$r['manager_action_at'])); ?></td><td><a class="btn btn-light" href="stock_requests.php?mode=manager&request_id=<?php echo (int)$r['id']; ?>">View</a></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section><?php endif; ?>
<?php endif; ?>

<?php if($selected): ?>
<div class="sr-modal" id="srDetailModal"><section class="card sr-modal-box"><a class="sr-modal-x" href="stock_requests.php?mode=<?php echo stockreq_h($mode); ?>" aria-label="Close">&times;</a><div class="detail"><div><h2><?php echo stockreq_h($selected['request_type']==='STOCK_DOCUMENT'?$selected['purpose']:$selected['request_no']); ?></h2><?php if($selected['request_type']==='STOCK_DOCUMENT'): ?><p class="muted"><span class="req"><?php echo stockreq_h($selected['request_no']); ?></span></p><?php endif; ?><p class="muted"><?php echo stockreq_h(srp_type_label($selected['request_type'])); ?> • <?php echo stockreq_h($selected['branch']?:'No branch'); ?> • <span class="badge <?php echo srp_status_class($selected['status']); ?>"><?php echo stockreq_h(stockreq_status_label($selected['status'])); ?></span></p>
<div class="detail-box"><b>Requested By</b><br><?php echo stockreq_h($selected['requested_by_name']?:$selected['requested_by_email']?:'—'); ?><br><span class="mini"><?php echo stockreq_h(srp_date($selected['created_at'])); ?></span></div>
<?php $selNote=srp_note($selected); if(trim($selNote)!==''): ?><div class="detail-box"><b><?php echo in_array($selected['request_type'],['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)?'Note to Manager':'Purpose'; ?></b><br><?php echo nl2br(stockreq_h($selNote)); ?></div><?php endif; ?>
<?php if(stockreq_can_view_attachments($selected,$isAdmin,$isManager,$isAdminOffice,$currentUserId)): $selAtt=stockreq_attachments_for($conn,(int)$selected['id']); ?><div class="detail-box"><b>Attachments</b><br><?php if(!$selAtt): ?><span class="mini">No attachments (request created before attachments were required).</span><?php endif; foreach($selAtt as$at): $aUrl='stock_requests.php?action=download_attachment&request_id='.(int)$selected['id'].'&id='.(int)$at['id']; $isImg=strpos((string)$at['mime'],'image/')===0; ?><div style="margin-top:8px"><?php if($isImg): ?><a href="<?php echo stockreq_h($aUrl); ?>" target="_blank" rel="noopener"><img src="<?php echo stockreq_h($aUrl); ?>" alt="<?php echo stockreq_h($at['file_name']); ?>" style="max-width:100%;max-height:260px;border-radius:6px;display:block"></a><?php endif; ?><a href="<?php echo stockreq_h($aUrl); ?>" target="_blank" rel="noopener"><?php echo stockreq_h($at['file_name']); ?></a> <span class="mini">(<?php echo stockreq_h(barcode_format_file_size($at['size'])); ?>)</span></div><?php endforeach; ?></div><?php endif; ?>
<?php if(in_array($selected['request_type'],['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)&&trim((string)($selected['manager_notes']??''))!==''): ?><div class="detail-box"><b>Manager Note</b><br><?php echo nl2br(stockreq_h($selected['manager_notes'])); ?></div><?php endif; ?>
<?php if($selected['request_type']!=='STOCK_DOCUMENT'): ?><h3 class="section-title">Requested Items</h3><div class="detail-box">
<?php foreach($selectedItems as$it): ?><div class="item-line"><div><b><?php echo stockreq_h($it['item_name']); ?></b><br><span class="mini"><?php echo stockreq_h($it['item_code']); ?></span></div><div><span class="label">Requested</span><?php echo stockreq_h(stockreq_format_item($it,false)); ?></div><div><span class="label">Approved</span><?php echo $it['approved_qty']===null?'—':stockreq_h(srp_qty($it['approved_qty'])); ?></div><div><span class="label">Released</span><?php echo $it['released_qty']===null?'—':stockreq_h(srp_qty($it['released_qty'])); ?></div></div><?php endforeach; ?>
</div><?php endif; ?>
<?php if(!empty($selected['pouch_code'])): ?><div class="detail-box"><b>Linked Draft Pouch</b><br><a class="pouch-link" href="pouch_delivery.php?view=tracking"><?php echo stockreq_h($selected['pouch_code']); ?></a><br><span class="mini">Physical stock is deducted only on confirmed pouch dispatch.</span></div><?php endif; ?>

<?php if(($isStock||$isAdmin)&&in_array($selected['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)&&in_array($selected['status'],['SUBMITTED','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED'],true)): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="branch"><b>Stock Control Action</b><p class="muted">Start processing to enter confirmed release quantities.</p><button class="btn btn-primary" name="action" value="start_branch_processing">Start Processing</button></form><?php endif; ?>

<?php if(($isStock||$isAdmin)&&in_array($selected['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)&&$selected['status']==='STOCK_PREPARING'): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="branch"><b>Confirm Fulfillment</b><p class="muted">Enter the actual quantity that will be sent. This creates/updates the request-linked Draft Pouch atomically.</p><?php foreach($selectedItems as$it):$av=stockreq_inventory_availability_for_request($conn,(int)$selected['id'],$it,false);$max=$av?(float)$av['available_for_this']:0;$requested=stockreq_branch_requested_base_qty($it);$default=min($requested,$max); ?><div class="form-grid"><div class="field"><label><?php echo stockreq_h($it['item_name']); ?> — Release (<?php echo stockreq_h(stockreq_branch_base_unit($it)); ?>)</label><input class="control" type="number" min="0.01" step="0.01" max="<?php echo stockreq_h(srp_qty(min($requested,$max),2)); ?>" name="release_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo stockreq_h(srp_qty($default,2)); ?>" required><span class="mini">Requested: <?php echo stockreq_h(stockreq_branch_requested_text($it)); ?> • Available for this request: <?php echo stockreq_h(stockreq_branch_release_text($it,$max)); ?></span></div><div class="field"><label>Item Note — Optional</label><input class="control" name="item_note[<?php echo (int)$it['id']; ?>]" maxlength="500"></div></div><?php endforeach; ?><div class="field" style="margin-top:10px"><label>Overall Note — Optional</label><textarea class="control textarea" name="overall_note"></textarea></div><div class="actions"><button class="btn btn-success" name="action" value="confirm_branch_fulfillment">Confirm & Create Draft Pouch</button></div></form><?php endif; ?>

<?php if(($isManager||$isAdmin)&&in_array($selected['request_type'],['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)&&$selected['status']==='PENDING_MANAGER_APPROVAL'): ?><div class="detail-box"><b>Manager Approval</b><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="manager"><p class="muted"><?php echo $selected['request_type']==='STOCK_DOCUMENT'?'Approve or decline this document. A note is required to decline.':'Approve all as requested, or adjust individual quantities.'; ?></p><?php foreach($selectedItems as$it): ?><div class="form-grid"><div class="field"><label><?php echo stockreq_h($it['item_name']); ?> — Approved Qty</label><input class="control" type="number" min="0" max="<?php echo stockreq_h(srp_qty($it['requested_qty'])); ?>" step="0.01" name="approved_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo stockreq_h(srp_qty($it['requested_qty'])); ?>"></div><div class="field"><label>Reason — Optional</label><input class="control" name="manager_reason[<?php echo (int)$it['id']; ?>]" maxlength="500"></div></div><?php endforeach; ?><div class="field" style="margin-top:10px"><label>Manager Note (required to decline)</label><textarea class="control textarea" name="decision_note"></textarea></div><div class="actions"><button class="btn btn-success" name="action" value="manager_approve_all"><?php echo $selected['request_type']==='STOCK_DOCUMENT'?'Approve':'Approve All'; ?></button><?php if($selected['request_type']!=='STOCK_DOCUMENT'): ?><button class="btn btn-primary" name="action" value="manager_review">Save Quantity Review</button><?php endif; ?><button class="btn btn-danger" name="action" value="manager_decline">Decline</button></div></form></div><?php endif; ?>

<?php if(($isAdminOffice||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&in_array($selected['status'],['MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','ADMIN_PROCESSING'],true)): ?><div class="detail-box"><b>Admin Office Processing</b><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="admin"><p class="muted">Enter actual quantities that Admin Office will release.</p><?php foreach($selectedItems as$it):$max=$it['approved_qty']!==null?(float)$it['approved_qty']:(float)$it['requested_qty']; ?><div class="field" style="margin-top:9px"><label><?php echo stockreq_h($it['item_name']); ?> — Release Qty (max <?php echo stockreq_h(srp_qty($max)); ?>)</label><input class="control" type="number" min="0" max="<?php echo stockreq_h(srp_qty($max)); ?>" step="0.01" name="released_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo stockreq_h(srp_qty($max)); ?>"></div><?php endforeach; ?><div class="field" style="margin-top:10px"><label>Admin Office Note</label><textarea class="control textarea" name="admin_note"></textarea></div><div class="actions"><button class="btn btn-primary" name="action" value="admin_prepare_release">Mark Ready for Release</button></div></form></div><?php endif; ?>

<?php if(($isAdminOffice||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&$selected['status']==='READY_FOR_RELEASE'): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="admin"><b>Release to Stock Control</b><div class="field" style="margin-top:10px"><label>Release Note — Optional</label><textarea class="control textarea" name="admin_note"></textarea></div><div class="actions"><button class="btn btn-success" name="action" value="admin_release">Confirm Release</button></div></form><?php endif; ?>

<?php if(($isStock||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&$selected['status']==='RELEASED'): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="receive"><b>Stock Control Receive</b><p class="muted">Confirm only after the physical items are actually received. This adds the released quantities to inventory.</p><button class="btn btn-success" name="action" value="stock_receive">Confirm Received & Add to Inventory</button></form><?php endif; ?>

<?php $canCancelBranch=$isBranch&&$selected['status']==='SUBMITTED'&&in_array($selected['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true);$canCancelRep=$isStock&&in_array($selected['request_type'],['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)&&$selected['status']==='PENDING_MANAGER_APPROVAL'&&(int)$selected['requested_by']===$currentUserId;if($isAdmin&&in_array($selected['status'],['SUBMITTED','PENDING_MANAGER_APPROVAL'],true)){$canCancelBranch=true;} ?>
<?php if($canCancelBranch||$canCancelRep): ?><form method="post" class="detail-box danger-zone"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="<?php echo stockreq_h($mode); ?>"><b>Cancel Request</b><div class="field" style="margin-top:8px"><label>Reason — Optional</label><input class="control" name="cancel_note"></div><div class="actions"><button class="btn btn-danger" name="action" value="cancel_request" onclick="return confirm('Cancel this Stock Request?');">Cancel Request</button></div></form><?php endif; ?>
</div><aside><h3 style="color:#17478f;margin-top:0">Activity Timeline</h3><div class="timeline"><?php if(!$selectedLogs): ?><div class="empty">No activity yet.</div><?php else:foreach($selectedLogs as$l): ?><div class="timeline-row"><b><?php echo stockreq_h(ucwords(strtolower(str_replace('_',' ',$l['action'])))); ?></b><span class="muted"><?php echo stockreq_h($l['details']?:stockreq_status_label($l['to_status'])); ?></span><small><?php echo stockreq_h(($l['actor_name']?:$l['actor_email']?:'System').' • '.srp_date($l['created_at'])); ?></small></div><?php endforeach;endif; ?></div></aside></div></section></div><script>(function(){var m=document.getElementById("srDetailModal");if(!m)return;var c=m.querySelector(".sr-modal-x");document.body.style.overflow="hidden";m.addEventListener("click",function(e){if(e.target===m)location.href=c.href});document.addEventListener("keydown",function(e){if(e.key==="Escape")location.href=c.href})})();</script>
<?php endif; ?>

<?php if($mode==='inventory' && ($isStock||$isAdmin)): ?>
<?php
$inventoryTotalCount=count($inventoryRows);$inventoryAvailableCount=0;$inventoryReservedCount=0;$inventoryOutCount=0;
foreach($inventoryRows as $invSummary){$a=(float)($invSummary['available']??0);$r=(float)($invSummary['reserved']??0);if($a>0)$inventoryAvailableCount++;else$inventoryOutCount++;if($r>0)$inventoryReservedCount++;}
?>
<section class="card inventory-workspace">
    <div class="inventory-workspace-head">
        <div><h2>Stock Control Inventory</h2><p class="muted">A cleaner inventory view based on the Admin Office workspace. Search stock quickly, then open Manage Stock only when an action is needed.</p></div>
        <div class="inventory-workspace-actions"><button type="button" class="btn btn-primary" data-open-inventory-drawer="stockin">+ Stock In</button><button type="button" class="btn btn-light" data-open-inventory-drawer="opening">Opening Stock</button><button type="button" class="btn btn-light" id="showMovementHistoryBtn">Movement History</button><?php if($adminAdjustAllowed): ?><button type="button" class="btn btn-danger" data-open-inventory-drawer="adjust">Admin Adjustment</button><?php endif; ?></div>
    </div>
    <div class="inventory-toolbar">
        <div class="field"><label>Search Inventory</label><input class="control" type="search" id="stockInventorySearch" placeholder="Search item name, code, or unit"></div>
        <div class="field"><label>Stock Status</label><select class="control" id="stockInventoryStatus"><option value="all">All Stock</option><option value="available">Available</option><option value="reserved">With Reserved Stock</option><option value="out">Out of Stock</option></select></div>
        <button type="button" class="btn btn-light" id="clearInventoryFilters">Clear</button>
    </div>
    <div class="inventory-summary-chips"><span class="inventory-summary-chip">Total Items <b><?php echo $inventoryTotalCount; ?></b></span><span class="inventory-summary-chip">Available <b><?php echo $inventoryAvailableCount; ?></b></span><span class="inventory-summary-chip">Reserved <b><?php echo $inventoryReservedCount; ?></b></span><span class="inventory-summary-chip">Out of Stock <b><?php echo $inventoryOutCount; ?></b></span></div>
    <div class="inventory-result-line"><span id="inventoryResultText">Showing <?php echo $inventoryTotalCount; ?> of <?php echo $inventoryTotalCount; ?> item(s)</span><span>On Hand − Reserved = Available</span></div>
    <div class="stock-inventory-table"><div class="table-wrap"><table class="table"><thead><tr><th>Item</th><th>Unit</th><th>On Hand</th><th>Reserved</th><th>Available</th><th>Status</th><th>Last Movement</th><th>Action</th></tr></thead><tbody id="stockInventoryTableBody">
    <?php foreach($inventoryRows as$inv):$on=stockreq_inventory_display_qty($inv,$inv['on_hand']);$resq=stockreq_inventory_display_qty($inv,$inv['reserved']);$avail=stockreq_inventory_display_qty($inv,$inv['available']);$unit=stockreq_inventory_display_unit($inv);$availableBase=(float)$inv['available'];$reservedBase=(float)$inv['reserved'];$statusKey=$availableBase<=0?'out':($reservedBase>0?'reserved':'available');$statusLabel=$availableBase<=0?'Out of Stock':($reservedBase>0?'Reserved Stock':'Available');$searchText=strtolower($inv['item_name'].' '.$inv['item_code'].' '.$unit); ?>
        <tr class="inventory-data-row" data-search="<?php echo stockreq_h($searchText); ?>" data-status="<?php echo stockreq_h($statusKey); ?>" data-item-code="<?php echo stockreq_h($inv['item_code']); ?>" data-item-name="<?php echo stockreq_h($inv['item_name']); ?>" data-item-unit="<?php echo stockreq_h($unit); ?>">
            <td class="inventory-item-cell"><b><?php echo stockreq_h($inv['item_name']); ?></b><span><?php echo stockreq_h($inv['item_code']); ?></span></td><td><?php echo stockreq_h($unit); ?></td><td><span class="qty-main"><?php echo stockreq_h(srp_qty($on)); ?></span></td><td><span class="qty-main"><?php echo stockreq_h(srp_qty($resq)); ?></span></td><td><span class="qty-main"><?php echo stockreq_h(srp_qty($avail)); ?></span></td><td><span class="stock-status <?php echo stockreq_h($statusKey); ?>"><?php echo stockreq_h($statusLabel); ?></span></td><td><?php echo stockreq_h(!empty($inv['last_movement_at'])?srp_date($inv['last_movement_at']):'—'); ?></td><td><button type="button" class="btn btn-light inventory-manage-btn">Manage Stock</button></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table><div class="inventory-empty-filter" id="inventoryEmptyFilter">No inventory items match your search or filter.</div></div></div>
</section>

<details class="inventory-movements" id="inventoryMovementHistory">
    <summary><strong>Recent Inventory Movements</strong><span>Open only when you need the audit trail</span></summary>
    <div class="movement-body"><div class="table-wrap"><?php if(!$inventoryMoves): ?><div class="empty">No inventory movements yet.</div><?php else: ?><table class="table"><thead><tr><th>Date</th><th>Item</th><th>Movement</th><th>On Hand Change</th><th>Reserved Change</th><th>Request</th><th>Note</th></tr></thead><tbody><?php foreach($inventoryMoves as$m): ?><tr><td><?php echo stockreq_h(srp_date($m['created_at'])); ?></td><td><b><?php echo stockreq_h($m['item_name']?:$m['item_code']); ?></b></td><td><?php echo stockreq_h(ucwords(strtolower(str_replace('_',' ',$m['movement_type'])))); ?></td><td><?php echo stockreq_h(($m['on_hand_change']>0?'+':'').srp_qty($m['on_hand_change'])); ?></td><td><?php echo stockreq_h(($m['reserved_change']>0?'+':'').srp_qty($m['reserved_change'])); ?></td><td><?php echo stockreq_h($m['request_no']?:'—'); ?></td><td><?php echo stockreq_h($m['note']?:'—'); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></div>
</details>

<div class="inventory-drawer-backdrop" id="inventoryDrawerBackdrop"></div>
<aside class="inventory-drawer" id="inventoryDrawer" aria-hidden="true">
    <div class="inventory-drawer-head"><div><h2>Manage Stock</h2><p>Stock Control inventory actions are kept here so the main inventory stays clean.</p></div><button type="button" class="inventory-drawer-close" id="inventoryDrawerClose" aria-label="Close">×</button></div>
    <div class="inventory-drawer-body">
        <div class="inventory-selected-card"><b id="inventorySelectedName">Choose an inventory item</b><span id="inventorySelectedMeta">Select an item below or open Manage Stock from the inventory table.</span></div>
        <div class="inventory-drawer-tabs"><button type="button" class="inventory-drawer-tab active" data-inventory-view="stockin">Stock In</button><button type="button" class="inventory-drawer-tab" data-inventory-view="opening">Opening Stock</button><?php if($adminAdjustAllowed): ?><button type="button" class="inventory-drawer-tab" data-inventory-view="adjust">Admin Adjustment</button><?php endif; ?></div>

        <section class="inventory-drawer-view" data-inventory-panel="stockin">
            <div class="inventory-help">Use this only for physical stock already on hand that was not received through a replenishment request.</div>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="inventory"><div class="field"><label>Item</label><select class="control inventory-item-select" name="item_code" required><option value="">Select item</option><?php foreach($inventoryRows as$inv): ?><option value="<?php echo stockreq_h($inv['item_code']); ?>" data-name="<?php echo stockreq_h($inv['item_name']); ?>" data-unit="<?php echo stockreq_h(stockreq_inventory_display_unit($inv)); ?>"><?php echo stockreq_h($inv['item_name'].' ('.stockreq_inventory_display_unit($inv).')'); ?></option><?php endforeach; ?></select></div><div class="field" style="margin-top:11px"><label>Quantity</label><input class="control" type="number" min="0.01" step="0.01" name="display_qty" required></div><div class="field" style="margin-top:11px"><label>Reason / Note</label><input class="control" name="reason" value="Existing / manual physical stock added by Stock Control."></div><div class="actions"><button class="btn btn-primary" name="action" value="inventory_manual_add">Add Stock</button></div></form>
        </section>

        <section class="inventory-drawer-view" data-inventory-panel="opening" hidden>
            <div class="inventory-help">Opening Stock can be recorded once per item. Later corrections must use the controlled adjustment process.</div><div class="opening-done-note" id="openingDoneNote">Opening Stock is already recorded for this item. Choose another item.</div>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="inventory"><div class="field"><label>Item</label><select class="control inventory-item-select opening-item-select" name="item_code" required><option value="">Select item</option><?php foreach($inventoryRows as$inv):$hasOpening=isset($openingCodes[strtoupper($inv['item_code'])]); ?><option value="<?php echo stockreq_h($inv['item_code']); ?>" data-name="<?php echo stockreq_h($inv['item_name']); ?>" data-unit="<?php echo stockreq_h(stockreq_inventory_display_unit($inv)); ?>" data-opening="<?php echo $hasOpening?'1':'0'; ?>" <?php echo $hasOpening?'disabled':''; ?>><?php echo stockreq_h($inv['item_name'].' ('.stockreq_inventory_display_unit($inv).')'.($hasOpening?' — Already Set':'')); ?></option><?php endforeach; ?></select></div><div class="field" style="margin-top:11px"><label>Actual Opening Quantity</label><input class="control" type="number" min="0" step="0.01" name="display_qty" required></div><div class="field" style="margin-top:11px"><label>Note</label><input class="control" name="reason" value="Initial physical stock encoded in ORDESK."></div><div class="actions"><button class="btn btn-primary" name="action" value="inventory_opening">Save Opening Stock</button></div></form>
        </section>

        <?php if($adminAdjustAllowed): ?><section class="inventory-drawer-view" data-inventory-panel="adjust" hidden>
            <div class="inventory-help" style="background:#fff3f3;border-color:#f1cece;color:#8d3a3a">Permanent audited correction. Available only while System Admin is acting as Stock Control.</div>
            <form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="inventory"><div class="field"><label>Item</label><select class="control inventory-item-select" name="item_code" required><option value="">Select item</option><?php foreach($inventoryRows as$inv): ?><option value="<?php echo stockreq_h($inv['item_code']); ?>" data-name="<?php echo stockreq_h($inv['item_name']); ?>" data-unit="<?php echo stockreq_h(stockreq_inventory_display_unit($inv)); ?>"><?php echo stockreq_h($inv['item_name'].' ('.stockreq_inventory_display_unit($inv).')'); ?></option><?php endforeach; ?></select></div><div class="form-grid"><div class="field"><label>Adjustment</label><select class="control" name="adjustment_type"><option value="ADD">Add</option><option value="DEDUCT">Deduct</option><option value="SET">Set Actual Quantity</option></select></div><div class="field"><label>Quantity</label><input class="control" type="number" min="0" step="0.01" name="display_qty" required></div><div class="field full"><label>Reference Replenishment — Optional</label><input class="control" name="reference_request_no" placeholder="REP-YYYYMMDD-0000"></div><div class="field full"><label>Reason — Required</label><textarea class="control textarea" name="reason" required></textarea></div></div><div class="actions"><button class="btn btn-danger" name="action" value="inventory_admin_adjust" onclick="return confirm('Save this permanent inventory adjustment?');">Save Audited Adjustment</button></div></form>
        </section><?php endif; ?>
    </div>
</aside>
<script>
(function(){
    const search=document.getElementById('stockInventorySearch'),status=document.getElementById('stockInventoryStatus'),rows=[...document.querySelectorAll('.inventory-data-row')],result=document.getElementById('inventoryResultText'),empty=document.getElementById('inventoryEmptyFilter');
    function filterInventory(){const q=(search?.value||'').trim().toLowerCase(),s=status?.value||'all';let visible=0;rows.forEach(row=>{const matchQ=!q||(row.dataset.search||'').includes(q);const rowStatus=row.dataset.status||'';const matchS=s==='all'||rowStatus===s||(s==='reserved'&&rowStatus==='reserved');const show=matchQ&&matchS;row.classList.toggle('inventory-row-hidden',!show);if(show)visible++;});if(result)result.textContent='Showing '+visible+' of '+rows.length+' item(s)';if(empty)empty.classList.toggle('show',visible===0);}
    search?.addEventListener('input',filterInventory);status?.addEventListener('change',filterInventory);document.getElementById('clearInventoryFilters')?.addEventListener('click',()=>{if(search)search.value='';if(status)status.value='all';filterInventory();search?.focus();});
    const drawer=document.getElementById('inventoryDrawer'),backdrop=document.getElementById('inventoryDrawerBackdrop'),closeBtn=document.getElementById('inventoryDrawerClose'),tabs=[...document.querySelectorAll('.inventory-drawer-tab')],panels=[...document.querySelectorAll('.inventory-drawer-view')],selects=[...document.querySelectorAll('.inventory-item-select')],selectedName=document.getElementById('inventorySelectedName'),selectedMeta=document.getElementById('inventorySelectedMeta'),openingNote=document.getElementById('openingDoneNote');
    function setView(view){tabs.forEach(t=>t.classList.toggle('active',t.dataset.inventoryView===view));panels.forEach(p=>p.hidden=p.dataset.inventoryPanel!==view);}
    function syncItem(code,name,unit){selects.forEach(sel=>{const opt=[...sel.options].find(o=>o.value===code);if(opt&&!opt.disabled)sel.value=code;else if(sel.classList.contains('opening-item-select'))sel.value='';});if(selectedName)selectedName.textContent=name||'Choose an inventory item';if(selectedMeta)selectedMeta.textContent=code?code+' • '+unit:'Select an item below or open Manage Stock from the inventory table.';const openingSelect=document.querySelector('.opening-item-select');const openingOpt=openingSelect?[...openingSelect.options].find(o=>o.value===code):null;if(openingNote)openingNote.classList.toggle('show',!!code&&(!openingOpt||openingOpt.disabled));}
    function openDrawer(view='stockin',row=null){setView(view);if(row)syncItem(row.dataset.itemCode,row.dataset.itemName,row.dataset.itemUnit);drawer?.classList.add('open');backdrop?.classList.add('open');drawer?.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';}
    function closeDrawer(){drawer?.classList.remove('open');backdrop?.classList.remove('open');drawer?.setAttribute('aria-hidden','true');document.body.style.overflow='';}
    document.querySelectorAll('[data-open-inventory-drawer]').forEach(btn=>btn.addEventListener('click',()=>openDrawer(btn.dataset.openInventoryDrawer||'stockin')));document.querySelectorAll('.inventory-manage-btn').forEach(btn=>btn.addEventListener('click',()=>openDrawer('stockin',btn.closest('.inventory-data-row'))));tabs.forEach(tab=>tab.addEventListener('click',()=>setView(tab.dataset.inventoryView)));closeBtn?.addEventListener('click',closeDrawer);backdrop?.addEventListener('click',closeDrawer);document.addEventListener('keydown',e=>{if(e.key==='Escape')closeDrawer();});
    selects.forEach(sel=>sel.addEventListener('change',()=>{const opt=sel.options[sel.selectedIndex];if(!opt||!opt.value)return;syncItem(opt.value,opt.dataset.name||opt.textContent,opt.dataset.unit||'');}));
    document.getElementById('showMovementHistoryBtn')?.addEventListener('click',()=>{const d=document.getElementById('inventoryMovementHistory');if(d){d.open=true;d.scrollIntoView({behavior:'smooth',block:'start'});}});
})();
</script>
<?php endif; ?>
</main>
<!-- patch-v2.699 -->
</body></html>
