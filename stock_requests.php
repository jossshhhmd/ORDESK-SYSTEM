<?php
/* PATCH 354: Restore Stock Requests page controller/UI. The root route had been replaced by a helper-only file. */
require_once __DIR__.'/helpers/bootstrap.php';
ordesk_start_session();
date_default_timezone_set('Asia/Manila');
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/helpers/access.php';
require_once __DIR__.'/helpers/security.php';
require_once __DIR__.'/helpers/stock_requests.php';

ordesk_require_login();
ordesk_require_module_access('STOCK_REQUESTS', 'You are not allowed to access Stock Requests.');
require_csrf_for_post();

try {
    stockreq_ensure_schema($conn);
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
function srp_date($value) {
    if (!$value) return '—';
    $ts = strtotime((string)$value);
    return $ts ? date('M d, Y h:i A',$ts) : (string)$value;
}
function srp_request_visible($r, $isAdmin, $isBranch, $isStock, $isManager, $isAdminOffice, $currentBranch, $currentUserId) {
    if (!$r) return false;
    if ($isAdmin) return true;
    $type = strtoupper((string)($r['request_type'] ?? ''));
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
            srp_redirect('my',(int)$created['id']);
        }
        if ($action === 'create_replenishment') {
            if (!$isStock && !$isAdmin) throw new Exception('Only Stock Control can create replenishment requests.');
            $items = srp_build_items_from_post('STOCK_REPLENISHMENT','STOCK CONTROL');
            $created = stockreq_create($conn,'STOCK_REPLENISHMENT','STOCK CONTROL',$_POST['purpose'] ?? '',$items);
            srp_flash('success',$created['request_no'].' submitted for Manager approval.');
            srp_redirect('replenishment',(int)$created['id']);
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
            srp_flash('success','Manager decision saved: '.stockreq_status_label($to).'.');
            srp_redirect('manager',$requestId);
        }
        if ($action === 'manager_decline') {
            if (!$isManager && !$isAdmin) throw new Exception('Only the Manager approver can decline replenishment requests.');
            $note=trim((string)($_POST['decision_note'] ?? ''));
            if ($note==='') throw new Exception('Enter a reason before declining.');
            $to=stockreq_apply_manager_decision($conn,$requestId,'DECLINE',[],$note);
            srp_flash('success','Request declined.');
            srp_redirect('manager',$requestId);
        }
        if ($action === 'manager_review') {
            if (!$isManager && !$isAdmin) throw new Exception('Only the Manager approver can review quantities.');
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
            if ($isStock && $r['request_type']==='STOCK_REPLENISHMENT' && $r['status']==='PENDING_MANAGER_APPROVAL' && ((int)$r['requested_by']===$currentUserId || $isAdmin)) $canCancel=true;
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
            srp_flash('success','Request cancelled.');
            srp_redirect($isBranch?'my':'replenishment',$requestId);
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
        $allowedReturn=['new','my','branch','replenishment','receive','inventory','manager','admin','history'];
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
if ($isBranch) $allowed=array_merge($allowed,['new','my']);
if ($isStock) $allowed=array_merge($allowed,['branch','replenishment','receive','inventory','history']);
if ($isManager) $allowed=array_merge($allowed,['manager','history']);
if ($isAdminOffice) $allowed=array_merge($allowed,['admin','history']);
if ($isAdmin) $allowed=['new','my','branch','replenishment','receive','inventory','manager','admin','history'];
$allowed=array_values(array_unique($allowed));
if (!in_array($mode,$allowed,true)) $mode=$allowed[0]??'history';

$selectedId=(int)($_GET['request_id']??0);
$selected=$selectedId?stockreq_get($conn,$selectedId):null;
if ($selected && !srp_request_visible($selected,$isAdmin,$isBranch,$isStock,$isManager,$isAdminOffice,$currentBranch,$currentUserId)) $selected=null;
$selectedItems=$selected?stockreq_items($conn,$selectedId):[];
$selectedLogs=$selected?stockreq_logs($conn,$selectedId):[];
$flash=srp_take_flash();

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
} elseif ($mode==='receive') {
    $where="request_type='STOCK_REPLENISHMENT' AND status='RELEASED'";
} elseif ($mode==='manager') {
    $where="request_type='STOCK_REPLENISHMENT' AND status='PENDING_MANAGER_APPROVAL'";
} elseif ($mode==='admin') {
    $where="request_type='STOCK_REPLENISHMENT' AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','ADMIN_PROCESSING','READY_FOR_RELEASE','RELEASED')";
} elseif ($mode==='history') {
    if ($isManager || $isAdminOffice) $where="request_type='STOCK_REPLENISHMENT' AND status IN ('MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','MANAGER_DECLINED','READY_FOR_RELEASE','RELEASED','COMPLETED','CANCELLED')";
    elseif ($isStock || $isAdmin) $where="status IN ('COMPLETED','CANCELLED','MANAGER_DECLINED','IN_TRANSIT','IN_POUCH')";
    else $where='1=0';
}
$rows=[];
if ($mode!=='new' && $mode!=='inventory') {
    $res=mysqli_query($conn,"SELECT * FROM stock_requests WHERE {$where} ORDER BY updated_at DESC,id DESC LIMIT 250");
    while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row;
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
    'new'=>'New Stock Request','my'=>'My Stock Requests','branch'=>'Branch Requests','replenishment'=>'My Replenishment','receive'=>'For Receive','inventory'=>'Stock Control Inventory','manager'=>'Manager Approval','admin'=>'Admin Office Release','history'=>'Stock Request History'
][$mode]??'Stock Requests';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo stockreq_h($modeTitle); ?> | ORDESK</title>
<link rel="icon" href="assets/favicon.ico?v=20260608">
<style>
*{box-sizing:border-box}html,body,button,input,select,textarea{font-family:Inter,"Segoe UI",Roboto,Arial,sans-serif}body{margin:0;background:#f4f7fc;color:#172b4d}.main{margin-left:260px;padding:28px 30px 64px;min-height:100vh;max-width:calc(100vw - 260px);overflow-x:hidden}.hero,.card{background:#fff;border:1px solid #dfe7f4;border-radius:20px;box-shadow:0 8px 24px rgba(20,54,105,.06)}.hero{padding:24px 26px;margin-bottom:18px}.hero h1{margin:0;color:#17478f;font-size:30px}.hero p{margin:7px 0 0;color:#6b7890;font-weight:650;line-height:1.45}.flow{margin-top:13px;padding:11px 13px;border-radius:12px;background:#eef6ff;border:1px solid #d5e5fb;color:#245491;font-size:12px;font-weight:850}.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-top:16px}.tab{padding:10px 13px;border-radius:10px;text-decoration:none;background:#edf3fb;color:#31527d;font-size:12px;font-weight:850}.tab.active{background:#1767d4;color:#fff}.notice{padding:12px 14px;border-radius:12px;margin-bottom:15px;font-weight:800}.notice.success{background:#e8f8ed;color:#137536;border:1px solid #bae5c5}.notice.error{background:#ffe8e8;color:#a72121;border:1px solid #ffc8c8}.card{padding:21px;margin-bottom:18px;min-width:0}.card h2{margin:0;color:#17478f;font-size:20px}.muted{color:#6f7f96;font-size:12px;font-weight:650;line-height:1.45}.summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:18px}.stat{background:#fff;border:1px solid #dfe7f4;border-radius:16px;padding:15px 16px}.stat span{font-size:10px;color:#75839a;text-transform:uppercase;font-weight:900}.stat b{display:block;margin-top:5px;font-size:24px;color:#17478f}.btn{border:0;border-radius:10px;padding:10px 14px;font-weight:850;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;justify-content:center}.btn-primary{background:#245ec5;color:#fff}.btn-light{background:#eef3fb;color:#2a4d7c}.btn-success{background:#159653;color:#fff}.btn-danger{background:#ca3a3a;color:#fff}.btn-warn{background:#f2a21b;color:#fff}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin-top:15px}.field{min-width:0}.field.full{grid-column:1/-1}.field label,.label{display:block;margin-bottom:6px;font-size:10px;text-transform:uppercase;font-weight:900;color:#6f7d93;letter-spacing:.04em}.control{width:100%;min-width:0;border:1px solid #ccd8e9;border-radius:10px;padding:10px 11px;background:#fff;color:#243f69;font-size:13px}.textarea{min-height:82px;resize:vertical}.catalog{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px}.catalog-item{border:1px solid #dfe7f4;border-radius:14px;padding:13px;background:#fbfdff;min-width:0}.catalog-item h3{margin:0;color:#1f4d8f;font-size:14px}.catalog-item small{display:block;margin:4px 0 10px;color:#78869a;font-weight:700}.row-controls{display:grid;grid-template-columns:minmax(0,1fr) minmax(90px,.8fr);gap:8px}.table-wrap{overflow-x:auto;margin-top:14px}.table{width:100%;border-collapse:collapse;min-width:820px}.table th{background:#edf4ff;color:#31527d;text-transform:uppercase;font-size:9px;letter-spacing:.04em;text-align:left;padding:11px}.table td{padding:12px 11px;border-bottom:1px solid #edf1f7;font-size:12px;color:#334d73;vertical-align:top}.req{font-weight:900;color:#17478f}.badge{display:inline-flex;padding:6px 9px;border-radius:999px;font-size:10px;font-weight:900}.badge.green{background:#daf5e4;color:#157342}.badge.orange{background:#fff0cf;color:#966200}.badge.red{background:#ffe0e0;color:#a92424}.badge.blue{background:#e3efff;color:#2459a8}.empty{padding:24px;border:1px dashed #ccd7e7;border-radius:14px;text-align:center;color:#77869b;font-weight:750}.detail{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(280px,.7fr);gap:18px}.detail-box{padding:13px;border:1px solid #e0e7f2;border-radius:13px;background:#fbfdff;margin-top:10px}.item-line{display:grid;grid-template-columns:minmax(180px,1.5fr) repeat(3,minmax(90px,.7fr));gap:10px;padding:11px 0;border-bottom:1px solid #edf1f7;align-items:center}.item-line:last-child{border-bottom:0}.timeline{display:grid;gap:10px}.timeline-row{border-left:3px solid #bdd2ee;padding:3px 0 3px 11px}.timeline-row b{display:block;color:#244c86;font-size:12px}.timeline-row small{color:#8290a4}.warning{padding:12px;border-radius:12px;background:#fff6df;border:1px solid #f0d79a;color:#7f6018;font-size:12px;font-weight:750}.inventory-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin-top:14px}.inv-card{border:1px solid #dfe7f4;border-radius:14px;padding:13px;background:#fbfdff}.inv-card h3{margin:0;color:#17478f;font-size:14px}.inv-numbers{display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-top:10px}.inv-numbers div{background:#fff;border:1px solid #e5ebf5;border-radius:9px;padding:8px}.inv-numbers span{display:block;font-size:8px;text-transform:uppercase;color:#8190a6;font-weight:900}.inv-numbers b{font-size:13px;color:#254a7f}.split{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.sticky-actions{position:sticky;bottom:12px;background:rgba(255,255,255,.96);padding:10px;border:1px solid #dfe7f4;border-radius:14px;box-shadow:0 10px 24px rgba(30,60,110,.12);margin-top:15px}.mini{font-size:10px;color:#7d8a9e}.pouch-link{font-weight:850;color:#1767d4;text-decoration:none}.section-title{margin:18px 0 6px;color:#17478f}.readonly{background:#f0f4f8}.danger-zone{border-color:#f3caca;background:#fffafa}
@media(max-width:1050px){.main{margin-left:0;max-width:100%;padding:84px 16px 50px}.summary,.catalog,.inventory-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.detail,.split{grid-template-columns:1fr}.item-line{grid-template-columns:1fr 1fr}}
@media(max-width:640px){.hero h1{font-size:24px}.summary,.catalog,.inventory-grid,.form-grid{grid-template-columns:1fr}.field.full{grid-column:auto}.row-controls{grid-template-columns:1fr}.item-line{grid-template-columns:1fr}.card,.hero{padding:16px}.btn{min-height:42px}.table{min-width:720px}}
</style>
</head>
<body>
<?php include __DIR__.'/sidebar.php'; ?>
<main class="main">
<section class="hero">
    <h1><?php echo stockreq_h($modeTitle); ?></h1>
    <p>Branch requests, Stock Control replenishment, Manager approval, Admin Office release, receiving, and inventory are handled in one controlled workflow.</p>
    <div class="flow">Branch → Stock Control fulfillment → Draft Pouch → Dispatch &nbsp; | &nbsp; Stock Control Replenishment → Manager → Admin Office → Stock Control Receive</div>
    <nav class="tabs">
        <?php if($isBranch||$isAdmin): ?><a class="tab <?php echo $mode==='new'?'active':''; ?>" href="stock_requests.php?mode=new">New Request</a><a class="tab <?php echo $mode==='my'?'active':''; ?>" href="stock_requests.php?mode=my">My Requests</a><?php endif; ?>
        <?php if($isStock||$isAdmin): ?><a class="tab <?php echo $mode==='branch'?'active':''; ?>" href="stock_requests.php?mode=branch">Branch Requests</a><a class="tab <?php echo $mode==='replenishment'?'active':''; ?>" href="stock_requests.php?mode=replenishment">My Replenishment</a><a class="tab <?php echo $mode==='receive'?'active':''; ?>" href="stock_requests.php?mode=receive">For Receive</a><a class="tab <?php echo $mode==='inventory'?'active':''; ?>" href="stock_requests.php?mode=inventory">Inventory</a><?php endif; ?>
        <?php if($isManager||$isAdmin): ?><a class="tab <?php echo $mode==='manager'?'active':''; ?>" href="stock_requests.php?mode=manager">Manager Approval</a><?php endif; ?>
        <?php if($isAdminOffice||$isAdmin): ?><a class="tab <?php echo $mode==='admin'?'active':''; ?>" href="stock_requests.php?mode=admin">Admin Office</a><?php endif; ?>
        <?php if($isStock||$isManager||$isAdminOffice||$isAdmin): ?><a class="tab <?php echo $mode==='history'?'active':''; ?>" href="stock_requests.php?mode=history">History</a><?php endif; ?>
    </nav>
</section>
<?php if($flash): ?><div class="notice <?php echo stockreq_h($flash['type']); ?>"><?php echo stockreq_h($flash['message']); ?></div><?php endif; ?>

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
<form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="replenishment"><div class="form-grid"><div class="field full"><label>Purpose / Note</label><textarea class="control textarea" name="purpose" placeholder="Reason for replenishment"></textarea></div></div>
<div class="catalog"><?php foreach($replenishCatalog as$code=>$cfg):$unit=strtoupper((string)($cfg['unit']??'UNIT'));$isLiquid=$unit==='ML'; ?>
<div class="catalog-item"><h3><?php echo stockreq_h($cfg['name']); ?></h3><small><?php echo $isLiquid?'1 Liter unit':($unit==='UNIT'?'Piece(s)':ucfirst(strtolower($unit)).'(s)'); ?></small><div class="row-controls"><div><span class="label">Quantity</span><input class="control" type="number" min="0" step="<?php echo $unit==='UNIT'?'1':'0.01'; ?>" name="qty[<?php echo stockreq_h($code); ?>]" value="0"></div><div><span class="label">Unit</span><input class="control readonly" value="<?php echo $isLiquid?'Liter':stockreq_h($unit==='UNIT'?'PCS':$unit); ?>" readonly></div></div></div>
<?php endforeach; ?></div><div class="sticky-actions"><button class="btn btn-primary" name="action" value="create_replenishment">Submit for Manager Approval</button></div></form></section>
<?php endif; ?>

<?php if($mode!=='new' && $mode!=='inventory'): ?>
<?php $activeCount=0;$doneCount=0;$pendingCount=0;foreach($rows as$x){if(in_array($x['status'],['COMPLETED','CANCELLED','MANAGER_DECLINED'],true))$doneCount++;else$activeCount++;if(in_array($x['status'],['SUBMITTED','PENDING_MANAGER_APPROVAL','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','RELEASED'],true))$pendingCount++;} ?>
<div class="summary"><div class="stat"><span>Records</span><b><?php echo count($rows); ?></b></div><div class="stat"><span>Needs Action</span><b><?php echo $pendingCount; ?></b></div><div class="stat"><span>Active</span><b><?php echo $activeCount; ?></b></div><div class="stat"><span>History / Done</span><b><?php echo $doneCount; ?></b></div></div>
<section class="card"><h2><?php echo stockreq_h($modeTitle); ?></h2><p class="muted">Open a request to review items, status, notes, and available actions.</p><div class="table-wrap">
<?php if(!$rows): ?><div class="empty">No Stock Requests in this view.</div><?php else: ?><table class="table"><thead><tr><th>Request</th><th>Type</th><th>Branch</th><th>Requested By</th><th>Status</th><th>Updated</th><th>Action</th></tr></thead><tbody><?php foreach($rows as$r): ?><tr><td><span class="req"><?php echo stockreq_h($r['request_no']); ?></span><br><span class="mini"><?php echo stockreq_h(srp_date($r['created_at'])); ?></span></td><td><?php echo stockreq_h(srp_type_label($r['request_type'])); ?></td><td><?php echo stockreq_h($r['branch']?:'—'); ?></td><td><?php echo stockreq_h($r['requested_by_name']?:$r['requested_by_email']?:'—'); ?></td><td><span class="badge <?php echo srp_status_class($r['status']); ?>"><?php echo stockreq_h(stockreq_status_label($r['status'])); ?></span></td><td><?php echo stockreq_h(srp_date($r['updated_at'])); ?></td><td><a class="btn btn-light" href="stock_requests.php?mode=<?php echo stockreq_h($mode); ?>&request_id=<?php echo (int)$r['id']; ?>">View</a></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section>
<?php endif; ?>

<?php if($selected): ?>
<section class="card"><div class="detail"><div><h2><?php echo stockreq_h($selected['request_no']); ?></h2><p class="muted"><?php echo stockreq_h(srp_type_label($selected['request_type'])); ?> • <?php echo stockreq_h($selected['branch']?:'No branch'); ?> • <span class="badge <?php echo srp_status_class($selected['status']); ?>"><?php echo stockreq_h(stockreq_status_label($selected['status'])); ?></span></p>
<div class="detail-box"><b>Requested By</b><br><?php echo stockreq_h($selected['requested_by_name']?:$selected['requested_by_email']?:'—'); ?><br><span class="mini"><?php echo stockreq_h(srp_date($selected['created_at'])); ?></span></div>
<?php if(trim((string)$selected['purpose'])!==''): ?><div class="detail-box"><b>Purpose</b><br><?php echo nl2br(stockreq_h($selected['purpose'])); ?></div><?php endif; ?>
<h3 class="section-title">Requested Items</h3><div class="detail-box">
<?php foreach($selectedItems as$it): ?><div class="item-line"><div><b><?php echo stockreq_h($it['item_name']); ?></b><br><span class="mini"><?php echo stockreq_h($it['item_code']); ?></span></div><div><span class="label">Requested</span><?php echo stockreq_h(stockreq_format_item($it,false)); ?></div><div><span class="label">Approved</span><?php echo $it['approved_qty']===null?'—':stockreq_h(srp_qty($it['approved_qty'])); ?></div><div><span class="label">Released</span><?php echo $it['released_qty']===null?'—':stockreq_h(srp_qty($it['released_qty'])); ?></div></div><?php endforeach; ?>
</div>
<?php if(!empty($selected['pouch_code'])): ?><div class="detail-box"><b>Linked Draft Pouch</b><br><a class="pouch-link" href="pouch_delivery.php?view=tracking"><?php echo stockreq_h($selected['pouch_code']); ?></a><br><span class="mini">Physical stock is deducted only on confirmed pouch dispatch.</span></div><?php endif; ?>

<?php if(($isStock||$isAdmin)&&in_array($selected['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)&&in_array($selected['status'],['SUBMITTED','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED'],true)): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="branch"><b>Stock Control Action</b><p class="muted">Start processing to enter confirmed release quantities.</p><button class="btn btn-primary" name="action" value="start_branch_processing">Start Processing</button></form><?php endif; ?>

<?php if(($isStock||$isAdmin)&&in_array($selected['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)&&$selected['status']==='STOCK_PREPARING'): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="branch"><b>Confirm Fulfillment</b><p class="muted">Enter the actual quantity that will be sent. This creates/updates the request-linked Draft Pouch atomically.</p><?php foreach($selectedItems as$it):$av=stockreq_inventory_availability_for_request($conn,(int)$selected['id'],$it,false);$max=$av?(float)$av['available_for_this']:0;$requested=stockreq_branch_requested_base_qty($it);$default=min($requested,$max); ?><div class="form-grid"><div class="field"><label><?php echo stockreq_h($it['item_name']); ?> — Release (<?php echo stockreq_h(stockreq_branch_base_unit($it)); ?>)</label><input class="control" type="number" min="0.01" step="0.01" max="<?php echo stockreq_h(srp_qty(min($requested,$max),2)); ?>" name="release_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo stockreq_h(srp_qty($default,2)); ?>" required><span class="mini">Requested: <?php echo stockreq_h(stockreq_branch_requested_text($it)); ?> • Available for this request: <?php echo stockreq_h(stockreq_branch_release_text($it,$max)); ?></span></div><div class="field"><label>Item Note — Optional</label><input class="control" name="item_note[<?php echo (int)$it['id']; ?>]" maxlength="500"></div></div><?php endforeach; ?><div class="field" style="margin-top:10px"><label>Overall Note — Optional</label><textarea class="control textarea" name="overall_note"></textarea></div><div class="actions"><button class="btn btn-success" name="action" value="confirm_branch_fulfillment">Confirm & Create Draft Pouch</button></div></form><?php endif; ?>

<?php if(($isManager||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&$selected['status']==='PENDING_MANAGER_APPROVAL'): ?><div class="detail-box"><b>Manager Approval</b><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="manager"><p class="muted">Approve all as requested, or adjust individual quantities.</p><?php foreach($selectedItems as$it): ?><div class="form-grid"><div class="field"><label><?php echo stockreq_h($it['item_name']); ?> — Approved Qty</label><input class="control" type="number" min="0" max="<?php echo stockreq_h(srp_qty($it['requested_qty'])); ?>" step="0.01" name="approved_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo stockreq_h(srp_qty($it['requested_qty'])); ?>"></div><div class="field"><label>Reason — Optional</label><input class="control" name="manager_reason[<?php echo (int)$it['id']; ?>]" maxlength="500"></div></div><?php endforeach; ?><div class="field" style="margin-top:10px"><label>Manager Note</label><textarea class="control textarea" name="decision_note"></textarea></div><div class="actions"><button class="btn btn-success" name="action" value="manager_approve_all">Approve All</button><button class="btn btn-primary" name="action" value="manager_review">Save Quantity Review</button><button class="btn btn-danger" name="action" value="manager_decline">Decline</button></div></form></div><?php endif; ?>

<?php if(($isAdminOffice||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&in_array($selected['status'],['MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','ADMIN_PROCESSING'],true)): ?><div class="detail-box"><b>Admin Office Processing</b><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="admin"><p class="muted">Enter actual quantities that Admin Office will release.</p><?php foreach($selectedItems as$it):$max=$it['approved_qty']!==null?(float)$it['approved_qty']:(float)$it['requested_qty']; ?><div class="field" style="margin-top:9px"><label><?php echo stockreq_h($it['item_name']); ?> — Release Qty (max <?php echo stockreq_h(srp_qty($max)); ?>)</label><input class="control" type="number" min="0" max="<?php echo stockreq_h(srp_qty($max)); ?>" step="0.01" name="released_qty[<?php echo (int)$it['id']; ?>]" value="<?php echo stockreq_h(srp_qty($max)); ?>"></div><?php endforeach; ?><div class="field" style="margin-top:10px"><label>Admin Office Note</label><textarea class="control textarea" name="admin_note"></textarea></div><div class="actions"><button class="btn btn-primary" name="action" value="admin_prepare_release">Mark Ready for Release</button></div></form></div><?php endif; ?>

<?php if(($isAdminOffice||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&$selected['status']==='READY_FOR_RELEASE'): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="admin"><b>Release to Stock Control</b><div class="field" style="margin-top:10px"><label>Release Note — Optional</label><textarea class="control textarea" name="admin_note"></textarea></div><div class="actions"><button class="btn btn-success" name="action" value="admin_release">Confirm Release</button></div></form><?php endif; ?>

<?php if(($isStock||$isAdmin)&&$selected['request_type']==='STOCK_REPLENISHMENT'&&$selected['status']==='RELEASED'): ?><form method="post" class="detail-box"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="receive"><b>Stock Control Receive</b><p class="muted">Confirm only after the physical items are actually received. This adds the released quantities to inventory.</p><button class="btn btn-success" name="action" value="stock_receive">Confirm Received & Add to Inventory</button></form><?php endif; ?>

<?php $canCancelBranch=$isBranch&&$selected['status']==='SUBMITTED'&&in_array($selected['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true);$canCancelRep=$isStock&&$selected['request_type']==='STOCK_REPLENISHMENT'&&$selected['status']==='PENDING_MANAGER_APPROVAL'&&(int)$selected['requested_by']===$currentUserId;if($isAdmin&&in_array($selected['status'],['SUBMITTED','PENDING_MANAGER_APPROVAL'],true)){$canCancelBranch=true;} ?>
<?php if($canCancelBranch||$canCancelRep): ?><form method="post" class="detail-box danger-zone"><?php echo csrf_field(); ?><input type="hidden" name="request_id" value="<?php echo (int)$selected['id']; ?>"><input type="hidden" name="return_mode" value="<?php echo stockreq_h($mode); ?>"><b>Cancel Request</b><div class="field" style="margin-top:8px"><label>Reason — Optional</label><input class="control" name="cancel_note"></div><div class="actions"><button class="btn btn-danger" name="action" value="cancel_request" onclick="return confirm('Cancel this Stock Request?');">Cancel Request</button></div></form><?php endif; ?>
</div><aside><h3 style="color:#17478f;margin-top:0">Activity Timeline</h3><div class="timeline"><?php if(!$selectedLogs): ?><div class="empty">No activity yet.</div><?php else:foreach($selectedLogs as$l): ?><div class="timeline-row"><b><?php echo stockreq_h(ucwords(strtolower(str_replace('_',' ',$l['action'])))); ?></b><span class="muted"><?php echo stockreq_h($l['details']?:stockreq_status_label($l['to_status'])); ?></span><small><?php echo stockreq_h(($l['actor_name']?:$l['actor_email']?:'System').' • '.srp_date($l['created_at'])); ?></small></div><?php endforeach;endif; ?></div></aside></div></section>
<?php endif; ?>

<?php if($mode==='inventory' && ($isStock||$isAdmin)): ?>
<section class="card"><h2>Current Inventory</h2><p class="muted">On Hand is physical stock. Reserved is committed to open Branch requests. Available = On Hand − Reserved.</p><div class="inventory-grid"><?php foreach($inventoryRows as$inv):$on=stockreq_inventory_display_qty($inv,$inv['on_hand']);$resq=stockreq_inventory_display_qty($inv,$inv['reserved']);$avail=stockreq_inventory_display_qty($inv,$inv['available']);$unit=stockreq_inventory_display_unit($inv); ?><div class="inv-card"><h3><?php echo stockreq_h($inv['item_name']); ?></h3><span class="mini"><?php echo stockreq_h($inv['item_code'].' • '.$unit); ?></span><div class="inv-numbers"><div><span>On Hand</span><b><?php echo stockreq_h(srp_qty($on)); ?></b></div><div><span>Reserved</span><b><?php echo stockreq_h(srp_qty($resq)); ?></b></div><div><span>Available</span><b><?php echo stockreq_h(srp_qty($avail)); ?></b></div></div></div><?php endforeach; ?></div></section>
<div class="split"><section class="card"><h2>Manual Stock-In</h2><p class="muted">Use for physical stock that is already on hand but was not received through a replenishment request.</p><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="inventory"><div class="field"><label>Item</label><select class="control" name="item_code" required><option value="">Select item</option><?php foreach($inventoryRows as$inv): ?><option value="<?php echo stockreq_h($inv['item_code']); ?>"><?php echo stockreq_h($inv['item_name'].' ('.stockreq_inventory_display_unit($inv).')'); ?></option><?php endforeach; ?></select></div><div class="field" style="margin-top:10px"><label>Quantity</label><input class="control" type="number" min="0.01" step="0.01" name="display_qty" required></div><div class="field" style="margin-top:10px"><label>Reason / Note</label><input class="control" name="reason" value="Existing / manual physical stock added by Stock Control."></div><div class="actions"><button class="btn btn-primary" name="action" value="inventory_manual_add">Add Stock</button></div></form></section>
<section class="card"><h2>Opening Stock Setup</h2><p class="muted">Each item can receive one Opening Stock record only. Later corrections must use the controlled adjustment.</p><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="inventory"><div class="field"><label>Item</label><select class="control" name="item_code" required><option value="">Select item</option><?php foreach($inventoryRows as$inv):if(isset($openingCodes[strtoupper($inv['item_code'])]))continue; ?><option value="<?php echo stockreq_h($inv['item_code']); ?>"><?php echo stockreq_h($inv['item_name'].' ('.stockreq_inventory_display_unit($inv).')'); ?></option><?php endforeach; ?></select></div><div class="field" style="margin-top:10px"><label>Actual Opening Quantity</label><input class="control" type="number" min="0" step="0.01" name="display_qty" required></div><div class="field" style="margin-top:10px"><label>Note</label><input class="control" name="reason" value="Initial physical stock encoded in ORDESK."></div><div class="actions"><button class="btn btn-light" name="action" value="inventory_opening">Save Opening Stock</button></div></form></section></div>
<?php if($adminAdjustAllowed): ?><section class="card danger-zone"><h2>System Admin Inventory Adjustment</h2><p class="muted">Permanent audited correction. Available only while System Admin is acting as Stock Control.</p><form method="post"><?php echo csrf_field(); ?><input type="hidden" name="return_mode" value="inventory"><div class="form-grid"><div class="field"><label>Item</label><select class="control" name="item_code" required><option value="">Select item</option><?php foreach($inventoryRows as$inv): ?><option value="<?php echo stockreq_h($inv['item_code']); ?>"><?php echo stockreq_h($inv['item_name'].' ('.stockreq_inventory_display_unit($inv).')'); ?></option><?php endforeach; ?></select></div><div class="field"><label>Adjustment</label><select class="control" name="adjustment_type"><option value="ADD">Add</option><option value="DEDUCT">Deduct</option><option value="SET">Set Actual Quantity</option></select></div><div class="field"><label>Quantity</label><input class="control" type="number" min="0" step="0.01" name="display_qty" required></div><div class="field"><label>Reference Replenishment — Optional</label><input class="control" name="reference_request_no" placeholder="REP-YYYYMMDD-0000"></div><div class="field full"><label>Reason — Required</label><textarea class="control textarea" name="reason" required></textarea></div></div><div class="actions"><button class="btn btn-danger" name="action" value="inventory_admin_adjust" onclick="return confirm('Save this permanent inventory adjustment?');">Save Audited Adjustment</button></div></form></section><?php endif; ?>
<section class="card"><h2>Recent Inventory Movements</h2><div class="table-wrap"><?php if(!$inventoryMoves): ?><div class="empty">No inventory movements yet.</div><?php else: ?><table class="table"><thead><tr><th>Date</th><th>Item</th><th>Movement</th><th>On Hand Change</th><th>Reserved Change</th><th>Request</th><th>Note</th></tr></thead><tbody><?php foreach($inventoryMoves as$m): ?><tr><td><?php echo stockreq_h(srp_date($m['created_at'])); ?></td><td><b><?php echo stockreq_h($m['item_name']?:$m['item_code']); ?></b></td><td><?php echo stockreq_h(ucwords(strtolower(str_replace('_',' ',$m['movement_type'])))); ?></td><td><?php echo stockreq_h(($m['on_hand_change']>0?'+':'').srp_qty($m['on_hand_change'])); ?></td><td><?php echo stockreq_h(($m['reserved_change']>0?'+':'').srp_qty($m['reserved_change'])); ?></td><td><?php echo stockreq_h($m['request_no']?:'—'); ?></td><td><?php echo stockreq_h($m['note']?:'—'); ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section>
<?php endif; ?>
</main>
</body></html>
