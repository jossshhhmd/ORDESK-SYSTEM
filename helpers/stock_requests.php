<?php
require_once __DIR__.'/stock_request_mail.php';
require_once __DIR__.'/upload.php';
/* PATCH V2.761: Replenishment requires a Note to Manager and 1-5 attachments (stock_request_attachments). */
/* PATCH V2 369: Barcode Requests may share request-linked pouches without inventory deduction. */
/* PATCH 323: Root-cause fix for Branch fulfillment validation, atomic Draft Pouch creation, reservation reconciliation, and clear errors. */
/* PATCH 322: Controlled Branch fulfillment, request-linked Draft Pouch, dispatch-time inventory deduction. */
/* PATCH 321: GAS stock handling for Branch + Stock Control, Liter-based inventory. */
/* PATCH 318: System Admin-only Stock Control Inventory Adjustment with permanent audit history. */
/* PATCH 316: Stock Control solution replenishment uses fixed 1 Liter units; Branch remains 80/100 ML. */
/* PATCH 312: BOROX uses grams; ROHO added as Goldsmith item; repeatable per-item manual stock-in. */
/* PATCH 311: Opening Stock setup + responsive no-horizontal-scroll inventory UI. */
/* PATCH 310: Stock Control Inventory — receive-to-stock, branch reservations, pouch deduction, movement audit, no partial receive. */
/* PATCH 307: Manager approval identity follows dedicated Manager Oversight access. */
/* PATCH 304: Direct Branch Solution → Stock Control flow; Manager approval only for replenishment. */

if (!function_exists('stockreq_h')) {
    function stockreq_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!class_exists('StockRequestUserException')) {
    class StockRequestUserException extends RuntimeException {}
}
if (!class_exists('StockRequestValidationException')) {
    class StockRequestValidationException extends StockRequestUserException {}
}
if (!function_exists('stockreq_error_reference')) {
    function stockreq_error_reference($prefix='SR') {
        try { $rand = strtoupper(substr(bin2hex(random_bytes(4)),0,8)); }
        catch (Throwable $e) { $rand = strtoupper(substr(md5(uniqid('',true)),0,8)); }
        return strtoupper(preg_replace('/[^A-Z0-9]/','',(string)$prefix)).'-'.date('YmdHis').'-'.$rand;
    }
}
if (!function_exists('stockreq_log_exception')) {
    function stockreq_log_exception($context, Throwable $e, array $meta=[]) {
        $ref = stockreq_error_reference('SR');
        $safeMeta = [];
        foreach ($meta as $k=>$v) {
            if (is_scalar($v) || $v === null) $safeMeta[(string)$k] = $v;
        }
        $safeMeta['user_id'] = (int)($_SESSION['user_id'] ?? 0);
        $safeMeta['email'] = (string)($_SESSION['email'] ?? '');
        error_log('[ORDESK]['.$ref.']['.$context.'] '.get_class($e).': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine().' meta='.json_encode($safeMeta,JSON_UNESCAPED_SLASHES));
        return $ref;
    }
}
if (!function_exists('stockreq_validate_release_qty')) {
    function stockreq_validate_release_qty($itemName,$rawQty,$requestedQty,$availableQty,$unitLabel='') {
        $itemName = trim((string)$itemName) !== '' ? trim((string)$itemName) : 'Item';
        $requestedQty = max(0.0,(float)$requestedQty);
        $availableQty = max(0.0,(float)$availableQty);
        $unitLabel = trim((string)$unitLabel);
        if ($rawQty === null || $rawQty === '' || !is_numeric((string)$rawQty)) {
            throw new StockRequestValidationException('Enter a valid release quantity for '.$itemName.'.');
        }
        $releaseQty = (float)$rawQty;
        if ($releaseQty <= 0) {
            throw new StockRequestValidationException('Release quantity for '.$itemName.' must be greater than 0.');
        }
        if ($releaseQty - $requestedQty > 0.0001) {
            throw new StockRequestValidationException('Release quantity for '.$itemName.' cannot exceed the requested quantity.');
        }
        if ($releaseQty - $availableQty > 0.0001) {
            $qty = stockreq_qty_num($availableQty);
            $displayUnit = $unitLabel;
            if (abs($availableQty-1.0) < 0.00001) {
                if (strtolower($displayUnit) === 'pcs') $displayUnit = 'pc';
                if (strtolower($displayUnit) === 'liters') $displayUnit = 'Liter';
            } elseif (strtolower($displayUnit) === 'liter') {
                $displayUnit = 'Liters';
            }
            $suffix = $displayUnit !== '' ? ' '.$displayUnit : '';
            throw new StockRequestValidationException('Only '.$qty.$suffix.' is available.');
        }
        return $releaseQty;
    }
}
if (!function_exists('stockreq_table_exists')) {
    function stockreq_table_exists($conn, $table) {
        $safe = mysqli_real_escape_string($conn, (string)$table);
        $r = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        return $r && mysqli_num_rows($r) > 0;
    }
}
if (!function_exists('stockreq_column_exists')) {
    function stockreq_column_exists($conn, $table, $column) {
        $t = str_replace('`','',(string)$table); $c = mysqli_real_escape_string($conn,(string)$column);
        $r = mysqli_query($conn, "SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
        return $r && mysqli_num_rows($r)>0;
    }
}
if (!function_exists('stockreq_is_branch')) {
    function stockreq_is_branch() { return function_exists('ordesk_is_branch_user') && ordesk_is_branch_user(); }
}
if (!function_exists('stockreq_is_stock')) {
    function stockreq_is_stock() { return (function_exists('ordesk_is_admin') && ordesk_is_admin()) || (function_exists('ordesk_is_stock_team') && ordesk_is_stock_team()); }
}
if (!function_exists('stockreq_is_admin_office')) {
    function stockreq_is_admin_office() { return (function_exists('ordesk_is_admin') && ordesk_is_admin()) || (function_exists('ordesk_is_admin_office_team') && ordesk_is_admin_office_team()); }
}
if (!function_exists('stockreq_is_manager')) {
    function stockreq_is_manager() {
        if (function_exists('ordesk_is_admin') && ordesk_is_admin()) return true;
        if (function_exists('ordesk_is_manager_oversight')) return ordesk_is_manager_oversight();
        $role = strtoupper(trim((string)($_SESSION['role'] ?? '')));
        return $role === 'MANAGER' && strtoupper(trim((string)($_SESSION['department'] ?? ''))) === 'ADMIN';
    }
}
if (!function_exists('stockreq_allowed_solution_branch')) {
    function stockreq_allowed_solution_branch($branch = null) {
        $branch = strtoupper(trim((string)($branch ?? ($_SESSION['branch'] ?? ''))));
        return in_array($branch, ['OGAL','OMOA','OFAR'], true);
    }
}
if (!function_exists('stockreq_material_catalog')) {
    function stockreq_material_catalog() {
        return [
            'LWF_FORM' => ['name'=>'LWF FORM','unit'=>'UNIT'],
            'SAND_PAPER' => ['name'=>'SAND PAPER','unit'=>'UNIT'],
            'BOROX' => ['name'=>'BOROX','unit'=>'GRAM'],
            'CENURO' => ['name'=>'CENURO','unit'=>'UNIT'],
            'EARPIERCING_BOOKLET' => ['name'=>'EARPIERCING BOOKLET','unit'=>'UNIT'],
        ];
    }
}
if (!function_exists('stockreq_solution_catalog')) {
    function stockreq_solution_catalog() {
        return [
            'CGSW14' => ['name'=>'CGSW14','kind'=>'GRAM','unit'=>'GRAM'],
            'CGSW18' => ['name'=>'CGSW18','kind'=>'GRAM','unit'=>'GRAM'],
            'CGSY14' => ['name'=>'CGSY14','kind'=>'GRAM','unit'=>'GRAM'],
            'CGSY18' => ['name'=>'CGSY18','kind'=>'GRAM','unit'=>'GRAM'],
            'SOLUTION_WHITE' => ['name'=>'SOLUTION WHITE','kind'=>'LIQUID','unit'=>'ML'],
            'SOLUTION_YELLOW' => ['name'=>'SOLUTION YELLOW','kind'=>'LIQUID','unit'=>'ML'],
            'SOLUTION_ROSE' => ['name'=>'SOLUTION ROSE','kind'=>'LIQUID','unit'=>'ML'],
            'ROHO' => ['name'=>'ROHO','kind'=>'UNIT','unit'=>'UNIT'],
        ];
    }
}
if (!function_exists('stockreq_gas_catalog')) {
    function stockreq_gas_catalog() {
        return ['GAS' => ['name'=>'GAS','kind'=>'LITER','unit'=>'LITER']];
    }
}
if (!function_exists('stockreq_is_goldsmith_item_code')) {
    function stockreq_is_goldsmith_item_code($code) {
        $code = strtoupper(trim((string)$code));
        return array_key_exists($code, stockreq_solution_catalog()) || $code === 'GAS';
    }
}
if (!function_exists('stockreq_is_material_item_code')) {
    function stockreq_is_material_item_code($code) {
        $code = strtoupper(trim((string)$code));
        return array_key_exists($code, stockreq_material_catalog());
    }
}
if (!function_exists('stockreq_status_label')) {
    function stockreq_status_label($status) {
        $map = [
            'SUBMITTED'=>'Pending Review','PENDING_MANAGER_APPROVAL'=>'Pending Manager Approval',
            'MANAGER_APPROVED'=>'Manager Approved','MANAGER_PARTIALLY_APPROVED'=>'Partially Approved',
            'MANAGER_DECLINED'=>'Declined','STOCK_PREPARING'=>'Preparing',
            'READY_FOR_POUCH'=>'Ready for Dispatch','IN_POUCH'=>'Ready for Dispatch','IN_TRANSIT'=>'In Transit',
            'ADMIN_PROCESSING'=>'Admin Office Processing','READY_FOR_RELEASE'=>'Ready for Release',
            'RELEASED'=>'Waiting for Stock Control Receive','COMPLETED'=>'Completed','CANCELLED'=>'Cancelled'
        ];
        $status = strtoupper(trim((string)$status)); return $map[$status] ?? ucwords(strtolower(str_replace('_',' ',$status)));
    }
}

if (!function_exists('stockreq_inventory_unit_label')) {
    function stockreq_inventory_unit_label($unit) {
        $unit = strtoupper(trim((string)$unit));
        if ($unit === 'ML') return 'ML';
        if ($unit === 'GRAM') return 'g';
        if ($unit === 'LITER') return 'Liter';
        return 'pcs';
    }
}
if (!function_exists('stockreq_inventory_is_liquid_solution')) {
    function stockreq_inventory_is_liquid_solution($itemOrCode) {
        $code = is_array($itemOrCode) ? (string)($itemOrCode['item_code'] ?? '') : (string)$itemOrCode;
        return in_array(strtoupper(trim($code)), ['SOLUTION_WHITE','SOLUTION_YELLOW','SOLUTION_ROSE'], true);
    }
}
if (!function_exists('stockreq_inventory_display_unit')) {
    function stockreq_inventory_display_unit($item) {
        if (stockreq_inventory_is_liquid_solution($item)) return 'Liter';
        $unit = strtoupper(trim((string)($item['unit_type'] ?? 'UNIT')));
        if ($unit === 'GRAM') return 'g';
        if ($unit === 'LITER') return 'Liter';
        return $unit === 'ML' ? 'ML' : 'pcs';
    }
}
if (!function_exists('stockreq_inventory_display_qty')) {
    function stockreq_inventory_display_qty($item, $baseQty) {
        $qty = (float)$baseQty;
        return stockreq_inventory_is_liquid_solution($item) ? ($qty / 1000.0) : $qty;
    }
}
if (!function_exists('stockreq_inventory_display_to_base_qty')) {
    function stockreq_inventory_display_to_base_qty($item, $displayQty) {
        $qty = (float)$displayQty;
        return stockreq_inventory_is_liquid_solution($item) ? ($qty * 1000.0) : $qty;
    }
}
if (!function_exists('stockreq_inventory_admin_adjustment_allowed')) {
    function stockreq_inventory_admin_adjustment_allowed($conn = null) {
        if (!function_exists('ordesk_admin_mode_active') || !ordesk_admin_mode_active()) return false;
        if (!function_exists('ordesk_admin_actor_snapshot')) return false;
        $actor = ordesk_admin_actor_snapshot();
        if (!is_array($actor) || strtoupper(trim((string)($actor['role'] ?? ''))) !== 'ADMIN') return false;
        $targetId = intval($_SESSION['user_id'] ?? 0);
        $modeTargetId = intval($_SESSION['ordesk_admin_target_user_id'] ?? 0);
        if ($targetId <= 0 || ($modeTargetId > 0 && $targetId !== $modeTargetId)) return false;
        if (!(function_exists('ordesk_is_stock_team') && ordesk_is_stock_team())) return false;
        if (!$conn) return true;

        $actorId = intval($actor['user_id'] ?? 0);
        if ($actorId <= 0) return false;
        $stmt = @mysqli_prepare($conn, "SELECT role,status FROM users WHERE id=? LIMIT 1");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt,'i',$actorId); mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt); $adminRow = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
        if (!$adminRow || strtoupper(trim((string)$adminRow['role'])) !== 'ADMIN' || strtoupper(trim((string)$adminRow['status'])) !== 'ACTIVE') return false;

        $stmt = @mysqli_prepare($conn, "SELECT role,department,status FROM users WHERE id=? LIMIT 1");
        if (!$stmt) return false;
        mysqli_stmt_bind_param($stmt,'i',$targetId); mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt); $targetRow = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
        if (!$targetRow || strtoupper(trim((string)$targetRow['status'])) !== 'ACTIVE') return false;
        $role = strtoupper(trim((string)$targetRow['role']));
        $dept = strtoupper(trim((string)$targetRow['department']));
        $isStock = $role === 'STOCK_CONTROL' || (in_array($role,['STAFF','MANAGER'],true) && in_array($dept,['STOCK MANAGEMENT','STOCK CONTROL','STOCK MANAGEMENT / STOCK CONTROL'],true));
        return $isStock;
    }
}
if (!function_exists('stockreq_inventory_admin_actor')) {
    function stockreq_inventory_admin_actor() {
        $actor = function_exists('ordesk_admin_actor_snapshot') ? ordesk_admin_actor_snapshot() : null;
        return is_array($actor) ? $actor : [];
    }
}
if (!function_exists('stockreq_inventory_adjustment_no')) {
    function stockreq_inventory_adjustment_no($conn) {
        for ($i=0; $i<50; $i++) {
            $no = 'IADJ-' . date('Ymd') . '-' . str_pad((string)random_int(1,9999),4,'0',STR_PAD_LEFT);
            $safe = mysqli_real_escape_string($conn,$no);
            $r = mysqli_query($conn,"SELECT id FROM stock_inventory_adjustments WHERE adjustment_no='{$safe}' LIMIT 1");
            if (!$r || mysqli_num_rows($r) === 0) return $no;
        }
        throw new Exception('Unable to generate Inventory Adjustment ID.');
    }
}
if (!function_exists('stockreq_inventory_admin_adjust')) {
    function stockreq_inventory_admin_adjust($conn,$itemCode,$adjustmentType,$displayQty,$reason,$referenceRequestNo='') {
        if (!stockreq_inventory_admin_adjustment_allowed($conn)) throw new Exception('Inventory Adjustment is restricted to an active System Admin acting as a Stock Control user.');
        $itemCode = strtoupper(trim((string)$itemCode));
        $type = strtoupper(trim((string)$adjustmentType));
        $displayQty = (float)$displayQty;
        $reason = trim((string)$reason);
        $referenceRequestNo = strtoupper(trim((string)$referenceRequestNo));
        if ($itemCode === '') throw new Exception('Select an inventory item.');
        if (!in_array($type,['ADD','DEDUCT','SET'],true)) throw new Exception('Select a valid adjustment type.');
        if ($reason === '') throw new Exception('Reason / Note is required for every inventory adjustment.');
        if (strlen($reason) > 500) $reason = substr($reason,0,500);
        if (($type === 'ADD' || $type === 'DEDUCT') && $displayQty <= 0) throw new Exception('Adjustment quantity must be greater than zero.');
        if ($type === 'SET' && $displayQty < 0) throw new Exception('Set Quantity cannot be below zero.');

        stockreq_inventory_seed_catalog($conn);
        $stmt = mysqli_prepare($conn,"SELECT id,item_code,item_name,unit_type,on_hand,reserved FROM stock_inventory WHERE item_code=? LIMIT 1 FOR UPDATE");
        if (!$stmt) throw new Exception('Unable to lock inventory item.');
        mysqli_stmt_bind_param($stmt,'s',$itemCode); mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt); $item = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
        if (!$item) throw new Exception('Inventory item not found.');

        $beforeBase = (float)$item['on_hand'];
        $beforeDisplay = stockreq_inventory_display_qty($item,$beforeBase);
        if ($type === 'ADD') $afterDisplay = $beforeDisplay + $displayQty;
        elseif ($type === 'DEDUCT') $afterDisplay = $beforeDisplay - $displayQty;
        else $afterDisplay = $displayQty;
        if ($afterDisplay < -0.000001) throw new Exception('Insufficient inventory. The adjustment cannot reduce stock below zero.');
        if ($afterDisplay < 0) $afterDisplay = 0;
        $afterBase = stockreq_inventory_display_to_base_qty($item,$afterDisplay);
        $reservedBase = (float)$item['reserved'];
        if ($afterBase + 0.0001 < $reservedBase) {
            $reservedDisplay = stockreq_inventory_display_qty($item,$reservedBase);
            throw new Exception('The adjustment cannot reduce On Hand below currently Reserved stock (' . rtrim(rtrim(number_format($reservedDisplay,2,'.',''),'0'),'.') . ' ' . stockreq_inventory_display_unit($item) . ').');
        }
        $deltaBase = $afterBase - $beforeBase;
        $deltaDisplay = $afterDisplay - $beforeDisplay;
        if (abs($deltaBase) < 0.0001) throw new Exception('No inventory change detected.');

        $referenceRequestId = 0; $referenceStatus = '';
        if ($referenceRequestNo !== '') {
            $stmt = mysqli_prepare($conn,"SELECT id,request_type,status FROM stock_requests WHERE request_no=? LIMIT 1");
            if (!$stmt) throw new Exception('Unable to validate reference request.');
            mysqli_stmt_bind_param($stmt,'s',$referenceRequestNo); mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt); $ref = $res ? mysqli_fetch_assoc($res) : null; mysqli_stmt_close($stmt);
            if (!$ref) throw new Exception('Reference Request Number was not found.');
            if ((string)$ref['request_type'] !== 'STOCK_REPLENISHMENT') throw new Exception('Reference Request Number must be a Stock Control replenishment request.');
            $referenceRequestId = intval($ref['id']); $referenceStatus = (string)$ref['status'];
        }

        $actor = stockreq_inventory_admin_actor();
        $actorForMovement = ['id'=>intval($actor['user_id'] ?? 0),'email'=>(string)($actor['email'] ?? '')];
        $targetId = intval($_SESSION['user_id'] ?? 0);
        $targetEmail = (string)($_SESSION['email'] ?? '');
        $targetName = (string)($_SESSION['full_name'] ?? 'Stock Control');
        $unit = stockreq_inventory_display_unit($item);
        $signedDisplay = ($deltaDisplay > 0 ? '+' : '') . rtrim(rtrim(number_format($deltaDisplay,2,'.',''),'0'),'.') . ' ' . $unit;
        $adjustmentNo = stockreq_inventory_adjustment_no($conn);
        $dedupe = 'admin_adjust:' . $adjustmentNo;
        $movementNote = $adjustmentNo . ' | ' . $type . ' ' . $signedDisplay . ' | ' . $reason . ($referenceRequestNo !== '' ? ' | Ref ' . $referenceRequestNo : '');
        stockreq_inventory_apply($conn,$item,$deltaBase,0,'ADMIN_ADJUSTMENT',$referenceRequestId,0,0,$movementNote,$dedupe,$actorForMovement);
        $safeDedupe = mysqli_real_escape_string($conn,$dedupe);
        $movementRes = mysqli_query($conn,"SELECT id FROM stock_inventory_movements WHERE dedupe_key='{$safeDedupe}' LIMIT 1");
        $movementRow = $movementRes ? mysqli_fetch_assoc($movementRes) : null;
        $movementId = intval($movementRow['id'] ?? 0);
        $ip = function_exists('auth_login_client_ip') ? (string)auth_login_client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $ip = substr($ip,0,64); $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''),0,255);
        $adminId = intval($actor['user_id'] ?? 0); $adminEmail = (string)($actor['email'] ?? ''); $adminName = (string)($actor['full_name'] ?? 'System Admin');
        $inventoryId = intval($item['id']);
        $stmt = mysqli_prepare($conn,"INSERT INTO stock_inventory_adjustments
            (adjustment_no,movement_id,inventory_id,item_code,previous_qty,adjustment_type,adjustment_qty,new_qty,display_unit,reason,reference_request_id,reference_request_no,admin_user_id,admin_email,admin_name,target_user_id,target_email,target_name,ip_address,user_agent)
            VALUES (?,NULLIF(?,0),?,?,?,?,?,?,?,?,NULLIF(?,0),NULLIF(?,''),?,?,?,?,?,?,NULLIF(?,''),NULLIF(?,''))");
        if (!$stmt) throw new Exception('Unable to prepare Inventory Adjustment audit record.');
        mysqli_stmt_bind_param($stmt,'siisdsddssisississss',
            $adjustmentNo,$movementId,$inventoryId,$itemCode,$beforeDisplay,$type,$deltaDisplay,$afterDisplay,$unit,$reason,
            $referenceRequestId,$referenceRequestNo,$adminId,$adminEmail,$adminName,$targetId,$targetEmail,$targetName,$ip,$ua
        );
        if (!mysqli_stmt_execute($stmt)) { $err=mysqli_error($conn); mysqli_stmt_close($stmt); throw new Exception('Unable to save Inventory Adjustment audit record: '.$err); }
        $adjustmentId = mysqli_insert_id($conn); mysqli_stmt_close($stmt);

        if ($referenceRequestId > 0) {
            $detail = 'Inventory Adjustment ' . $adjustmentNo . ': ' . $signedDisplay . ' ' . $item['item_name'] . '. Reason: ' . $reason;
            stockreq_log($conn,$referenceRequestId,'INVENTORY_ADJUSTMENT',$referenceStatus,$referenceStatus,$detail,'ORDESK',['id'=>$adminId,'email'=>$adminEmail,'name'=>$adminName]);
        }
        if (function_exists('ordesk_admin_mode_audit')) {
            ordesk_admin_mode_audit($conn,'INVENTORY_ADJUST','ACCESS',$targetId,$targetEmail,$adjustmentNo.' | '.$item['item_name'].' | '.$signedDisplay.' | '.$reason);
        }
        return [
            'id'=>$adjustmentId,'adjustment_no'=>$adjustmentNo,'item_name'=>$item['item_name'],'unit'=>$unit,
            'previous_qty'=>$beforeDisplay,'adjustment_qty'=>$deltaDisplay,'new_qty'=>$afterDisplay,'type'=>$type,'reference_request_no'=>$referenceRequestNo
        ];
    }
}
if (!function_exists('stockreq_inventory_adjustments')) {
    function stockreq_inventory_adjustments($conn,$limit=100) {
        $limit=max(1,min(250,(int)$limit));
        $sql="SELECT a.*,i.item_name,r.status reference_status FROM stock_inventory_adjustments a LEFT JOIN stock_inventory i ON i.id=a.inventory_id LEFT JOIN stock_requests r ON r.id=a.reference_request_id ORDER BY a.id DESC LIMIT {$limit}";
        $res=mysqli_query($conn,$sql); $rows=[]; while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row; return $rows;
    }
}

if (!function_exists('stockreq_inventory_base_qty')) {
    function stockreq_inventory_base_qty($item, $qty = null) {
        $unit = strtoupper(trim((string)($item['unit_type'] ?? 'UNIT')));
        if ($qty === null) $qty = (float)($item['requested_qty'] ?? 0);
        $qty = max(0, (float)$qty);
        if ($unit === 'ML') {
            $size = max(0, (int)($item['size_ml'] ?? 0));
            return $qty * $size;
        }
        return $qty;
    }
}
if (!function_exists('stockreq_branch_requested_base_qty')) {
    function stockreq_branch_requested_base_qty($item) {
        return stockreq_inventory_base_qty($item,(float)($item['requested_qty'] ?? 0));
    }
}
if (!function_exists('stockreq_branch_release_base_qty')) {
    function stockreq_branch_release_base_qty($item) {
        if (array_key_exists('stock_release_qty',$item) && $item['stock_release_qty'] !== null && $item['stock_release_qty'] !== '') return max(0,(float)$item['stock_release_qty']);
        return stockreq_branch_requested_base_qty($item);
    }
}
if (!function_exists('stockreq_branch_base_unit')) {
    function stockreq_branch_base_unit($item) {
        $unit=strtoupper(trim((string)($item['unit_type'] ?? 'UNIT')));
        if ($unit==='ML') return 'ML';
        if ($unit==='GRAM') return 'g';
        if ($unit==='LITER') return 'Liter';
        return 'pcs';
    }
}
if (!function_exists('stockreq_qty_num')) {
    function stockreq_qty_num($qty,$decimals=2) {
        return rtrim(rtrim(number_format((float)$qty,$decimals,'.',''),'0'),'.');
    }
}
if (!function_exists('stockreq_branch_requested_text')) {
    function stockreq_branch_requested_text($item) {
        $unit=strtoupper(trim((string)($item['unit_type'] ?? 'UNIT')));
        $requested=(float)($item['requested_qty'] ?? 0);
        if ($unit==='ML') {
            $size=max(0,(int)($item['size_ml'] ?? 0));
            $total=$size*$requested;
            if ($size>0 && abs($requested-1.0)>0.00001) return stockreq_qty_num($total).' ML ('.$size.'ML × '.stockreq_qty_num($requested).')';
            return stockreq_qty_num($total).' ML';
        }
        $base=stockreq_branch_requested_base_qty($item);$label=stockreq_branch_base_unit($item);
        if ($label==='Liter') return stockreq_qty_num($base).' Liter'.(abs($base-1.0)<0.00001?'':'s');
        if ($label==='pcs') return stockreq_qty_num($base).' '.(abs($base-1.0)<0.00001?'pc':'pcs');
        return stockreq_qty_num($base).' '.$label;
    }
}
if (!function_exists('stockreq_branch_release_text')) {
    function stockreq_branch_release_text($item,$baseQty=null) {
        if ($baseQty===null) $baseQty=stockreq_branch_release_base_qty($item);
        $label=stockreq_branch_base_unit($item);$qty=stockreq_qty_num($baseQty);
        if ($label==='Liter') return $qty.' Liter'.(abs((float)$baseQty-1.0)<0.00001?'':'s');
        if ($label==='pcs') return $qty.' '.(abs((float)$baseQty-1.0)<0.00001?'pc':'pcs');
        return $qty.' '.$label;
    }
}
if (!function_exists('stockreq_branch_remaining_base_qty')) {
    function stockreq_branch_remaining_base_qty($item) {
        return max(0,stockreq_branch_requested_base_qty($item)-stockreq_branch_release_base_qty($item));
    }
}
if (!function_exists('stockreq_fulfillment_label')) {
    function stockreq_fulfillment_label($value) {
        $value=strtoupper(trim((string)$value));
        if ($value==='FULLY_FULFILLED') return 'Fully Fulfilled';
        if ($value==='PARTIALLY_FULFILLED') return 'Partially Fulfilled';
        return 'Pending Fulfillment';
    }
}
if (!function_exists('stockreq_inventory_reconcile_reservations')) {
    function stockreq_inventory_reconcile_reservations($conn,$itemCode='') {
        $itemCode = strtoupper(trim((string)$itemCode));
        $active = "'SUBMITTED','MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','STOCK_PREPARING','READY_FOR_POUCH','IN_POUCH'";
        $where='';
        if ($itemCode !== '') $where=' AND i.item_code=?';
        $sql="SELECT i.id,i.item_code,i.reserved,COALESCE(x.expected_reserved,0) expected_reserved
              FROM stock_inventory i
              LEFT JOIN (
                SELECT m.item_code,SUM(m.reserved_change) expected_reserved
                FROM stock_inventory_movements m
                INNER JOIN stock_requests r ON r.id=m.request_id
                WHERE r.request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION')
                  AND r.status IN ({$active})
                GROUP BY m.item_code
              ) x ON x.item_code=i.item_code
              WHERE 1=1{$where}";
        $stmt=mysqli_prepare($conn,$sql);if(!$stmt)return false;
        if($itemCode!=='')mysqli_stmt_bind_param($stmt,'s',$itemCode);
        if(!mysqli_stmt_execute($stmt)){mysqli_stmt_close($stmt);return false;}
        $res=mysqli_stmt_get_result($stmt);$fixes=[];
        while($res&&($row=mysqli_fetch_assoc($res))){$expected=max(0.0,(float)$row['expected_reserved']);$current=max(0.0,(float)$row['reserved']);if(abs($expected-$current)>0.0001)$fixes[]=[(int)$row['id'],$expected,$current,(string)$row['item_code']];}
        mysqli_stmt_close($stmt);
        foreach($fixes as[$id,$expected,$before,$code]){$up=mysqli_prepare($conn,"UPDATE stock_inventory SET reserved=? WHERE id=?");if(!$up)continue;mysqli_stmt_bind_param($up,'di',$expected,$id);if(mysqli_stmt_execute($up))error_log('[ORDESK][STOCKREQ] Reconciled reservation cache '.$code.' from '.$before.' to '.$expected);mysqli_stmt_close($up);}
        return true;
    }
}
if (!function_exists('stockreq_inventory_row_for_item')) {
    function stockreq_inventory_row_for_item($conn,$itemCode,$forUpdate=false) {
        stockreq_inventory_seed_catalog($conn);
        stockreq_inventory_reconcile_reservations($conn,$itemCode);
        $sql="SELECT *,(on_hand-reserved) available FROM stock_inventory WHERE item_code=? LIMIT 1".($forUpdate?' FOR UPDATE':'');
        $stmt=mysqli_prepare($conn,$sql);if(!$stmt)return null;mysqli_stmt_bind_param($stmt,'s',$itemCode);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$row=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);return $row?:null;
    }
}
if (!function_exists('stockreq_inventory_availability_for_request')) {
    function stockreq_inventory_availability_for_request($conn,$requestId,$item,$forUpdate=false) {
        $requestId=(int)$requestId;$itemId=(int)($item['id']??0);$code=(string)($item['item_code']??'');
        $inv=stockreq_inventory_row_for_item($conn,$code,$forUpdate);
        if(!$inv)return null;
        $onHand=max(0.0,(float)$inv['on_hand']);$reservedTotal=max(0.0,(float)$inv['reserved']);
        $reservedForThis=stockreq_inventory_request_reserved_qty($conn,$requestId,$itemId);
        $reservedForThis=min($reservedTotal,max(0.0,$reservedForThis));
        $reservedOther=max(0.0,$reservedTotal-$reservedForThis);
        $availableForThis=max(0.0,$onHand-$reservedOther);
        return ['inventory'=>$inv,'on_hand'=>$onHand,'reserved_total'=>$reservedTotal,'reserved_this'=>$reservedForThis,'reserved_other'=>$reservedOther,'available_for_this'=>$availableForThis];
    }
}

if (!function_exists('stockreq_inventory_seed_catalog')) {
    function stockreq_inventory_seed_catalog($conn) {
        $catalog = [];
        foreach (stockreq_material_catalog() as $code => $cfg) {
            $catalog[$code] = ['name'=>$cfg['name'], 'unit'=>strtoupper((string)($cfg['unit'] ?? 'UNIT'))];
        }
        foreach (stockreq_solution_catalog() as $code => $cfg) {
            $catalog[$code] = ['name'=>$cfg['name'], 'unit'=>$cfg['unit']];
        }
        foreach (stockreq_gas_catalog() as $code => $cfg) {
            $catalog[$code] = ['name'=>$cfg['name'], 'unit'=>'LITER'];
        }
        $stmt = mysqli_prepare($conn, "INSERT INTO stock_inventory (item_code,item_name,unit_type) VALUES (?,?,?) ON DUPLICATE KEY UPDATE item_name=VALUES(item_name),unit_type=VALUES(unit_type)");
        if (!$stmt) throw new Exception('Unable to prepare inventory catalog.');
        foreach ($catalog as $code => $cfg) {
            $name = (string)$cfg['name']; $unit = (string)$cfg['unit'];
            mysqli_stmt_bind_param($stmt,'sss',$code,$name,$unit);
            if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to initialize inventory item.'); }
        }
        mysqli_stmt_close($stmt);
        return true;
    }
}
if (!function_exists('stockreq_inventory_ensure_item')) {
    function stockreq_inventory_ensure_item($conn, $item) {
        $code = trim((string)($item['item_code'] ?? ''));
        if ($code === '') throw new Exception('Inventory item code is missing.');
        $name = trim((string)($item['item_name'] ?? $code));
        $unit = strtoupper(trim((string)($item['unit_type'] ?? 'UNIT')));
        if (!in_array($unit,['UNIT','GRAM','ML','LITER'],true)) $unit = 'UNIT';
        $stmt = mysqli_prepare($conn, "INSERT INTO stock_inventory (item_code,item_name,unit_type) VALUES (?,?,?) ON DUPLICATE KEY UPDATE item_name=VALUES(item_name),unit_type=VALUES(unit_type)");
        if (!$stmt) throw new Exception('Unable to prepare inventory item.');
        mysqli_stmt_bind_param($stmt,'sss',$code,$name,$unit);
        if (!mysqli_stmt_execute($stmt)) { mysqli_stmt_close($stmt); throw new Exception('Unable to initialize inventory item.'); }
        mysqli_stmt_close($stmt);
        return true;
    }
}
if (!function_exists('stockreq_inventory_apply')) {
    function stockreq_inventory_apply($conn,$item,$onHandDelta,$reservedDelta,$movementType,$requestId=0,$requestItemId=0,$pouchId=0,$note='',$dedupeKey='',$actor=null) {
        stockreq_inventory_ensure_item($conn,$item);
        $code = trim((string)$item['item_code']);
        $stmt = mysqli_prepare($conn, "SELECT id,on_hand,reserved FROM stock_inventory WHERE item_code=? LIMIT 1 FOR UPDATE");
        if (!$stmt) throw new Exception('Unable to lock inventory item.');
        mysqli_stmt_bind_param($stmt,'s',$code);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$row) throw new Exception('Inventory item not found.');

        if ($dedupeKey !== '') {
            $ds = mysqli_prepare($conn, "SELECT id FROM stock_inventory_movements WHERE dedupe_key=? LIMIT 1");
            mysqli_stmt_bind_param($ds,'s',$dedupeKey); mysqli_stmt_execute($ds);
            $dr = mysqli_stmt_get_result($ds); $exists = $dr && mysqli_fetch_assoc($dr);
            mysqli_stmt_close($ds);
            if ($exists) return false;
        }

        $beforeOn = (float)$row['on_hand'];
        $beforeReserved = (float)$row['reserved'];
        $afterOn = $beforeOn + (float)$onHandDelta;
        $afterReserved = $beforeReserved + (float)$reservedDelta;
        if ($afterOn < -0.0001) {
            throw new Exception((string)($item['item_name'] ?? $code).' has insufficient physical stock. On hand: '.rtrim(rtrim(number_format($beforeOn,2,'.',''),'0'),'.').' '.stockreq_inventory_unit_label($item['unit_type'] ?? 'UNIT').'.');
        }
        if ($afterReserved < -0.0001) throw new Exception('Inventory reservation is already cleared for '.(string)($item['item_name'] ?? $code).'.');
        if ($afterOn < 0) $afterOn = 0;
        if ($afterReserved < 0) $afterReserved = 0;

        $invId = (int)$row['id'];
        $up = mysqli_prepare($conn, "UPDATE stock_inventory SET on_hand=?,reserved=?,last_movement_at=NOW() WHERE id=?");
        mysqli_stmt_bind_param($up,'ddi',$afterOn,$afterReserved,$invId);
        if (!mysqli_stmt_execute($up)) { mysqli_stmt_close($up); throw new Exception('Unable to update inventory.'); }
        mysqli_stmt_close($up);

        $actor = is_array($actor) ? $actor : [];
        $uid = intval($actor['id'] ?? ($_SESSION['user_id'] ?? 0));
        $email = (string)($actor['email'] ?? ($_SESSION['email'] ?? ''));
        $m = mysqli_prepare($conn, "INSERT INTO stock_inventory_movements
            (inventory_id,item_code,request_id,request_item_id,pouch_id,movement_type,on_hand_change,reserved_change,on_hand_before,on_hand_after,reserved_before,reserved_after,note,actor_user_id,actor_email,dedupe_key)
            VALUES (?, ?, NULLIF(?,0), NULLIF(?,0), NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, NULLIF(?,''), NULLIF(?,0), NULLIF(?,''), NULLIF(?,''))");
        if (!$m) throw new Exception('Unable to prepare inventory movement.');
        $onDelta = (float)$onHandDelta; $resDelta = (float)$reservedDelta;
        mysqli_stmt_bind_param($m,'isiiisddddddsiss',
            $invId,$code,$requestId,$requestItemId,$pouchId,$movementType,
            $onDelta,$resDelta,$beforeOn,$afterOn,$beforeReserved,$afterReserved,$note,$uid,$email,$dedupeKey
        );
        if (!mysqli_stmt_execute($m)) { $err=mysqli_error($conn); mysqli_stmt_close($m); throw new Exception('Unable to record inventory movement: '.$err); }
        mysqli_stmt_close($m);
        return true;
    }
}
if (!function_exists('stockreq_inventory_request_reserved_qty')) {
    function stockreq_inventory_request_reserved_qty($conn,$requestId,$requestItemId) {
        $requestId=(int)$requestId;$requestItemId=(int)$requestItemId;
        if($requestId<=0||$requestItemId<=0||!stockreq_table_exists($conn,'stock_inventory_movements'))return 0.0;
        $stmt=mysqli_prepare($conn,"SELECT COALESCE(SUM(reserved_change),0) qty FROM stock_inventory_movements WHERE request_id=? AND request_item_id=?");
        if(!$stmt)return 0.0;mysqli_stmt_bind_param($stmt,'ii',$requestId,$requestItemId);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$row=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);
        return max(0.0,(float)($row['qty']??0));
    }
}
if (!function_exists('stockreq_inventory_reserve_request')) {
    function stockreq_inventory_reserve_request($conn,$requestId) {
        $r = stockreq_get($conn,$requestId);
        if (!$r || !in_array((string)$r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)) return false;
        foreach (stockreq_items($conn,$requestId) as $it) {
            $requested = stockreq_inventory_base_qty($it,(float)$it['requested_qty']);
            if ($requested <= 0) continue;
            $existing=stockreq_inventory_request_reserved_qty($conn,$requestId,(int)$it['id']);
            if($existing>0)continue;
            $inv=stockreq_inventory_row_for_item($conn,(string)$it['item_code'],true);
            if(!$inv)continue;
            $available=max(0.0,(float)$inv['on_hand']-(float)$inv['reserved']);
            $reserve=min($requested,$available);
            if($reserve<=0)continue;
            stockreq_inventory_apply($conn,$it,0,$reserve,'RESERVE',$requestId,(int)$it['id'],0,'Available stock reserved for Branch request '.$r['request_no'],'reserve:req:'.$requestId.':item:'.(int)$it['id']);
        }
        return true;
    }
}
if (!function_exists('stockreq_inventory_cancel_reservation')) {
    function stockreq_inventory_cancel_reservation($conn,$requestId,$note='Branch request cancelled.') {
        $r = stockreq_get($conn,$requestId);
        if (!$r || !in_array((string)$r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)) return false;
        foreach (stockreq_items($conn,$requestId) as $it) {
            $iid=(int)$it['id'];
            $qty=stockreq_inventory_request_reserved_qty($conn,$requestId,$iid);
            if ($qty <= 0) continue;
            $outKey='branch_out:req:'.$requestId.':item:'.$iid;
            $q=mysqli_prepare($conn,"SELECT id FROM stock_inventory_movements WHERE dedupe_key=? LIMIT 1");mysqli_stmt_bind_param($q,'s',$outKey);mysqli_stmt_execute($q);$rr=mysqli_stmt_get_result($q);$alreadyOut=$rr&&mysqli_fetch_assoc($rr);mysqli_stmt_close($q);
            if ($alreadyOut) continue;
            stockreq_inventory_apply($conn,$it,0,-$qty,'UNRESERVE',$requestId,$iid,0,$note,'unreserve:req:'.$requestId.':item:'.$iid);
        }
        return true;
    }
}
if (!function_exists('stockreq_inventory_release_to_pouch')) {
    /* Compatibility wrapper. PATCH 322 moves physical deduction to confirmed dispatch. */
    function stockreq_inventory_release_to_pouch($conn,$requestId,$pouchId,$pouchCode='') {
        return stockreq_inventory_dispatch_request($conn,$requestId,$pouchId,$pouchCode);
    }
}
if (!function_exists('stockreq_inventory_dispatch_request')) {
    function stockreq_inventory_dispatch_request($conn,$requestId,$pouchId,$pouchCode='') {
        $r=stockreq_get($conn,$requestId,true);
        if(!$r||!in_array((string)$r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true))throw new Exception('Invalid Branch stock request.');
        if(!in_array((string)$r['status'],['IN_POUCH','IN_TRANSIT'],true))throw new Exception('Branch request is not in a dispatchable pouch state.');
        foreach(stockreq_items($conn,$requestId) as $it){
            $releaseBase=stockreq_branch_release_base_qty($it);if($releaseBase<=0)continue;
            stockreq_inventory_reconcile_reservations($conn,(string)$it['item_code']);
            /* Same dedupe key used by the old create-pouch deduction prevents double stock-out for legacy linked pouches. */
            stockreq_inventory_apply($conn,$it,-$releaseBase,-$releaseBase,'OUT_TO_POUCH',$requestId,(int)$it['id'],$pouchId,'Dispatched to '.$r['branch'].' via pouch '.$pouchCode,'branch_out:req:'.$requestId.':item:'.(int)$it['id']);
        }
        return true;
    }
}
if (!function_exists('stockreq_inventory_dispatch_pouch')) {
    function stockreq_inventory_dispatch_pouch($conn,$pouchId,$pouchCode='') {
        $pouchId=(int)$pouchId;
        $ps=mysqli_prepare($conn,"SELECT id,pouch_code,status,source_branch,current_branch,target_branch,request_linked FROM pouches WHERE id=? LIMIT 1 FOR UPDATE");
        if(!$ps)throw new Exception('Unable to lock request-linked pouch.');mysqli_stmt_bind_param($ps,'i',$pouchId);mysqli_stmt_execute($ps);$pr=mysqli_stmt_get_result($ps);$p=$pr?mysqli_fetch_assoc($pr):null;mysqli_stmt_close($ps);
        if(!$p||strtoupper((string)$p['status'])!=='DRAFT'||intval($p['request_linked']??0)!==1||strtoupper((string)$p['source_branch'])!=='SM'||strtoupper((string)$p['current_branch'])!=='SM')throw new Exception('Request-linked pouch is no longer dispatchable.');
        $target=strtoupper(trim((string)$p['target_branch']));if($target==='')throw new Exception('Request-linked pouch destination is missing.');
        if($pouchCode==='')$pouchCode=(string)$p['pouch_code'];

        /* Existing Stock Request path remains unchanged: only confirmed Stock Request release quantities touch inventory. */
        $stmt=mysqli_prepare($conn,"SELECT id,branch,status FROM stock_requests WHERE pouch_id=? AND request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') ORDER BY id ASC FOR UPDATE");
        if(!$stmt)throw new Exception('Unable to lock linked Stock Requests.');mysqli_stmt_bind_param($stmt,'i',$pouchId);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$rows=[];while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row;mysqli_stmt_close($stmt);
        $branch='';
        foreach($rows as$row){
            $rowBranch=strtoupper(trim((string)$row['branch']));if($branch==='')$branch=$rowBranch;
            if($rowBranch!==$branch)throw new Exception('A request-linked pouch cannot mix different Branches.');
            if($rowBranch!==$target)throw new Exception('Pouch destination does not match its linked Branch Stock Request.');
            if((string)$row['status']!=='IN_POUCH')throw new Exception('A linked Stock Request is no longer ready for dispatch.');
            stockreq_inventory_dispatch_request($conn,(int)$row['id'],$pouchId,$pouchCode);
        }

        /* PATCH V2 369: Barcode Requests may share the same Draft Pouch but are printed on demand and never deduct inventory. */
        $barcodeRows=[];
        if(stockreq_table_exists($conn,'barcode_requests')){
            $bs=mysqli_prepare($conn,"SELECT id,branch,status FROM barcode_requests WHERE pouch_id=? ORDER BY id ASC FOR UPDATE");
            if($bs){mysqli_stmt_bind_param($bs,'i',$pouchId);mysqli_stmt_execute($bs);$br=mysqli_stmt_get_result($bs);while($br&&($row=mysqli_fetch_assoc($br)))$barcodeRows[]=$row;mysqli_stmt_close($bs);}
        }
        foreach($barcodeRows as$row){
            $rowBranch=strtoupper(trim((string)$row['branch']));
            if($branch==='')$branch=$rowBranch;
            if($rowBranch!==$branch)throw new Exception('A request-linked pouch cannot mix different Branches.');
            if($rowBranch!==$target)throw new Exception('Pouch destination does not match its linked Barcode Request.');
            if((string)$row['status']!=='IN_POUCH')throw new Exception('A linked Barcode Request is no longer ready for dispatch.');
            /* Intentionally no stock inventory movement here. */
        }
        /* V2.1010: Certificate Requests ride the same pouch; non-inventory like Barcode. */
        $certRows=[];
        if(stockreq_table_exists($conn,'certificate_requests')){
            $cs=mysqli_prepare($conn,"SELECT id,branch,status FROM certificate_requests WHERE pouch_id=? ORDER BY id ASC FOR UPDATE");
            if($cs){mysqli_stmt_bind_param($cs,'i',$pouchId);mysqli_stmt_execute($cs);$cr=mysqli_stmt_get_result($cs);while($cr&&($row=mysqli_fetch_assoc($cr)))$certRows[]=$row;mysqli_stmt_close($cs);}
        }
        foreach($certRows as$row){
            $rowBranch=strtoupper(trim((string)$row['branch']));
            if($branch==='')$branch=$rowBranch;
            if($rowBranch!==$branch)throw new Exception('A request-linked pouch cannot mix different Branches.');
            if($rowBranch!==$target)throw new Exception('Pouch destination does not match its linked Certificate Request.');
            if((string)$row['status']!=='IN_POUCH')throw new Exception('A linked Certificate Request is no longer ready for dispatch.');
        }
        if(!$rows&&!$barcodeRows&&!$certRows)throw new Exception('This request-linked pouch has no linked Branch Stock Request, Barcode Request or Certificate Request.');
        return ['branch'=>$branch,'requests'=>count($rows),'stock_requests'=>count($rows),'barcode_requests'=>count($barcodeRows),'certificate_requests'=>count($certRows)];
    }
}
if (!function_exists('stockreq_inventory_receive_replenishment')) {
    function stockreq_inventory_receive_replenishment($conn,$requestId) {
        $r = stockreq_get($conn,$requestId);
        if (!$r || (string)$r['request_type'] !== 'STOCK_REPLENISHMENT') throw new Exception('Invalid replenishment request.');
        foreach (stockreq_items($conn,$requestId) as $it) {
            $released = (float)($it['released_qty'] ?? 0);
            if ($released <= 0) continue;
            $qty = stockreq_inventory_base_qty($it,$released);
            if ($qty <= 0) continue;
            stockreq_inventory_apply($conn,$it,$qty,0,'REPLENISHMENT_RECEIVED',$requestId,(int)$it['id'],0,'Physical replenishment received from Admin Office.','replenishment_in:req:'.$requestId.':item:'.(int)$it['id']);
        }
        return true;
    }
}
if (!function_exists('stockreq_inventory_add_manual_stock')) {
    function stockreq_inventory_add_manual_stock($conn,$itemCode,$qty,$reason='Existing / manual physical stock added by Stock Control.') {
        $itemCode=strtoupper(trim((string)$itemCode));
        $qty=max(0,(float)$qty);
        $reason=trim((string)$reason);
        if($itemCode==='')throw new Exception('Select an inventory item.');
        if($qty<=0)throw new Exception('Enter a stock quantity greater than zero.');
        if($reason==='')$reason='Existing / manual physical stock added by Stock Control.';
        stockreq_inventory_seed_catalog($conn);
        $stmt=mysqli_prepare($conn,"SELECT item_code,item_name,unit_type,on_hand,reserved FROM stock_inventory WHERE item_code=? LIMIT 1 FOR UPDATE");
        if(!$stmt)throw new Exception('Unable to prepare manual stock-in.');
        mysqli_stmt_bind_param($stmt,'s',$itemCode);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$row=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);
        if(!$row)throw new Exception('Inventory item not found.');
        $key='manual_stock_in:'.$itemCode.':'.date('YmdHis').':'.bin2hex(random_bytes(5));
        stockreq_inventory_apply($conn,$row,$qty,0,'MANUAL_STOCK_IN',0,0,0,$reason,$key);
        return true;
    }
}
if (!function_exists('stockreq_inventory_opening_codes')) {
    function stockreq_inventory_opening_codes($conn) {
        $codes=[];
        $res=mysqli_query($conn,"SELECT DISTINCT item_code FROM stock_inventory_movements WHERE movement_type='OPENING_STOCK'");
        while($res&&($row=mysqli_fetch_assoc($res)))$codes[strtoupper((string)$row['item_code'])]=true;
        return $codes;
    }
}
if (!function_exists('stockreq_inventory_set_opening_stock')) {
    function stockreq_inventory_set_opening_stock($conn,$itemCode,$actualOnHand,$note='Initial physical stock encoded in ORDESK.') {
        $itemCode=strtoupper(trim((string)$itemCode));
        $actualOnHand=max(0,(float)$actualOnHand);
        if($itemCode==='')throw new Exception('Select an inventory item.');
        stockreq_inventory_seed_catalog($conn);
        $stmt=mysqli_prepare($conn,"SELECT item_code,item_name,unit_type,on_hand,reserved FROM stock_inventory WHERE item_code=? LIMIT 1 FOR UPDATE");
        if(!$stmt)throw new Exception('Unable to prepare opening stock.');
        mysqli_stmt_bind_param($stmt,'s',$itemCode);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$row=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);
        if(!$row)throw new Exception('Inventory item not found.');
        $check=mysqli_prepare($conn,"SELECT id FROM stock_inventory_movements WHERE item_code=? AND movement_type='OPENING_STOCK' LIMIT 1");
        mysqli_stmt_bind_param($check,'s',$itemCode);mysqli_stmt_execute($check);$cr=mysqli_stmt_get_result($check);$exists=$cr&&mysqli_fetch_assoc($cr);mysqli_stmt_close($check);
        if($exists)throw new Exception($row['item_name'].' already has an Opening Stock record. Use Physical Count / Stock Adjustment for later corrections.');
        $delta=$actualOnHand-(float)$row['on_hand'];
        if(abs($delta)<0.0001){
            /* Record a zero opening balance too, so setup cannot be accidentally repeated. */
            $key='opening:'.$itemCode.':'.bin2hex(random_bytes(6));
            stockreq_inventory_apply($conn,$row,0,0,'OPENING_STOCK',0,0,0,$note,$key);
            return true;
        }
        $key='opening:'.$itemCode.':'.bin2hex(random_bytes(6));
        stockreq_inventory_apply($conn,$row,$delta,0,'OPENING_STOCK',0,0,0,$note,$key);
        return true;
    }
}
if (!function_exists('stockreq_inventory_adjust_physical_count')) {
    function stockreq_inventory_adjust_physical_count($conn,$itemCode,$actualOnHand,$reason) {
        $itemCode = trim((string)$itemCode); $actualOnHand = max(0,(float)$actualOnHand); $reason = trim((string)$reason);
        if ($itemCode === '' || $reason === '') throw new Exception('Select an item and enter an adjustment reason.');
        stockreq_inventory_seed_catalog($conn);
        $stmt=mysqli_prepare($conn,"SELECT item_code,item_name,unit_type,on_hand,reserved FROM stock_inventory WHERE item_code=? LIMIT 1 FOR UPDATE");
        mysqli_stmt_bind_param($stmt,'s',$itemCode);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$row=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);
        if(!$row)throw new Exception('Inventory item not found.');
        $delta=$actualOnHand-(float)$row['on_hand'];
        if(abs($delta)<0.0001)return false;
        $key='adjust:'.date('YmdHis').':'.bin2hex(random_bytes(6));
        stockreq_inventory_apply($conn,$row,$delta,0,'PHYSICAL_COUNT',0,0,0,$reason,$key);
        return true;
    }
}
if (!function_exists('stockreq_inventory_rows')) {
    function stockreq_inventory_rows($conn) {
        stockreq_inventory_seed_catalog($conn);
        stockreq_inventory_reconcile_reservations($conn);
        $order = ['LWF_FORM','SAND_PAPER','BOROX','CENURO','EARPIERCING_BOOKLET','CGSW14','CGSW18','CGSY14','CGSY18','SOLUTION_WHITE','SOLUTION_YELLOW','SOLUTION_ROSE','ROHO','GAS'];
        $rank = array_flip($order);
        $rows=[];$r=mysqli_query($conn,"SELECT *, (on_hand-reserved) AS available FROM stock_inventory");
        while($r&&($row=mysqli_fetch_assoc($r)))$rows[]=$row;
        usort($rows,function($a,$b)use($rank){return ($rank[$a['item_code']]??999)<=>($rank[$b['item_code']]??999);});
        return $rows;
    }
}
if (!function_exists('stockreq_inventory_movements')) {
    function stockreq_inventory_movements($conn,$limit=80) {
        $limit=max(1,min(250,(int)$limit));
        $sql="SELECT m.*,i.item_name,i.unit_type,r.request_no,r.branch FROM stock_inventory_movements m LEFT JOIN stock_inventory i ON i.id=m.inventory_id LEFT JOIN stock_requests r ON r.id=m.request_id ORDER BY m.id DESC LIMIT ".$limit;
        $res=mysqli_query($conn,$sql);$rows=[];while($res&&($row=mysqli_fetch_assoc($res)))$rows[]=$row;return$rows;
    }
}

if (!function_exists('stockreq_ensure_schema')) {
    function stockreq_ensure_schema($conn) {
        static $done = false; if ($done) return true;
        $queries = [
            "CREATE TABLE IF NOT EXISTS stock_requests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_no VARCHAR(50) NOT NULL,
                request_type VARCHAR(40) NOT NULL,
                branch VARCHAR(30) NULL,
                requested_by INT NULL,
                requested_by_email VARCHAR(190) NULL,
                requested_by_name VARCHAR(190) NULL,
                purpose VARCHAR(500) NULL,
                status VARCHAR(50) NOT NULL,
                manager_action_by INT NULL,
                manager_action_email VARCHAR(190) NULL,
                manager_notes TEXT NULL,
                manager_action_at DATETIME NULL,
                manager_action_source VARCHAR(30) NULL,
                stock_action_by INT NULL,
                stock_action_email VARCHAR(190) NULL,
                stock_notes TEXT NULL,
                stock_action_at DATETIME NULL,
                admin_action_by INT NULL,
                admin_action_email VARCHAR(190) NULL,
                admin_notes TEXT NULL,
                admin_action_at DATETIME NULL,
                pouch_id INT NULL,
                pouch_code VARCHAR(80) NULL,
                cancelled_by INT NULL,
                cancelled_at DATETIME NULL,
                completed_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_stock_request_no (request_no),
                INDEX idx_stock_request_status (status),
                INDEX idx_stock_request_type (request_type),
                INDEX idx_stock_request_branch (branch),
                INDEX idx_stock_request_pouch (pouch_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_request_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                item_code VARCHAR(80) NOT NULL,
                item_name VARCHAR(190) NOT NULL,
                unit_type VARCHAR(30) NOT NULL DEFAULT 'UNIT',
                size_ml INT NULL,
                requested_qty DECIMAL(12,2) NOT NULL DEFAULT 0,
                approved_qty DECIMAL(12,2) NULL,
                released_qty DECIMAL(12,2) NULL,
                received_qty DECIMAL(12,2) NULL,
                manager_decision VARCHAR(20) NULL,
                manager_reason VARCHAR(500) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_stock_request_item_request (request_id),
                CONSTRAINT fk_stock_request_items_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_request_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                action VARCHAR(80) NOT NULL,
                from_status VARCHAR(50) NULL,
                to_status VARCHAR(50) NULL,
                details TEXT NULL,
                actor_user_id INT NULL,
                actor_email VARCHAR(190) NULL,
                actor_name VARCHAR(190) NULL,
                source VARCHAR(30) NOT NULL DEFAULT 'ORDESK',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_stock_request_log_request (request_id),
                CONSTRAINT fk_stock_request_logs_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_inventory (
                id INT AUTO_INCREMENT PRIMARY KEY,
                item_code VARCHAR(80) NOT NULL,
                item_name VARCHAR(190) NOT NULL,
                unit_type VARCHAR(30) NOT NULL DEFAULT 'UNIT',
                on_hand DECIMAL(14,2) NOT NULL DEFAULT 0,
                reserved DECIMAL(14,2) NOT NULL DEFAULT 0,
                last_movement_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_stock_inventory_code (item_code),
                INDEX idx_stock_inventory_unit (unit_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_inventory_movements (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                inventory_id INT NOT NULL,
                item_code VARCHAR(80) NOT NULL,
                request_id INT NULL,
                request_item_id INT NULL,
                pouch_id INT NULL,
                movement_type VARCHAR(50) NOT NULL,
                on_hand_change DECIMAL(14,2) NOT NULL DEFAULT 0,
                reserved_change DECIMAL(14,2) NOT NULL DEFAULT 0,
                on_hand_before DECIMAL(14,2) NOT NULL DEFAULT 0,
                on_hand_after DECIMAL(14,2) NOT NULL DEFAULT 0,
                reserved_before DECIMAL(14,2) NOT NULL DEFAULT 0,
                reserved_after DECIMAL(14,2) NOT NULL DEFAULT 0,
                note VARCHAR(500) NULL,
                actor_user_id INT NULL,
                actor_email VARCHAR(190) NULL,
                dedupe_key VARCHAR(190) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_stock_inventory_dedupe (dedupe_key),
                INDEX idx_stock_inventory_move_item (item_code),
                INDEX idx_stock_inventory_move_request (request_id),
                INDEX idx_stock_inventory_move_pouch (pouch_id),
                INDEX idx_stock_inventory_move_created (created_at),
                CONSTRAINT fk_stock_inventory_movement_inventory FOREIGN KEY (inventory_id) REFERENCES stock_inventory(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_inventory_adjustments (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                adjustment_no VARCHAR(50) NOT NULL,
                movement_id BIGINT NULL,
                inventory_id INT NOT NULL,
                item_code VARCHAR(80) NOT NULL,
                previous_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
                adjustment_type VARCHAR(20) NOT NULL,
                adjustment_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
                new_qty DECIMAL(14,4) NOT NULL DEFAULT 0,
                display_unit VARCHAR(30) NOT NULL,
                reason VARCHAR(500) NOT NULL,
                reference_request_id INT NULL,
                reference_request_no VARCHAR(50) NULL,
                admin_user_id INT NOT NULL,
                admin_email VARCHAR(190) NOT NULL,
                admin_name VARCHAR(190) NULL,
                target_user_id INT NOT NULL,
                target_email VARCHAR(190) NULL,
                target_name VARCHAR(190) NULL,
                ip_address VARCHAR(64) NULL,
                user_agent VARCHAR(255) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_stock_inventory_adjustment_no (adjustment_no),
                KEY idx_stock_inventory_adjust_item (item_code, created_at),
                KEY idx_stock_inventory_adjust_request (reference_request_id, created_at),
                KEY idx_stock_inventory_adjust_admin (admin_user_id, created_at),
                KEY idx_stock_inventory_adjust_target (target_user_id, created_at),
                CONSTRAINT fk_stock_inventory_adjust_inventory FOREIGN KEY (inventory_id) REFERENCES stock_inventory(id) ON DELETE RESTRICT,
                CONSTRAINT fk_stock_inventory_adjust_movement FOREIGN KEY (movement_id) REFERENCES stock_inventory_movements(id) ON DELETE SET NULL,
                CONSTRAINT fk_stock_inventory_adjust_request FOREIGN KEY (reference_request_id) REFERENCES stock_requests(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_request_attachments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                file_path VARCHAR(255) NOT NULL,
                file_name VARCHAR(255) NOT NULL,
                mime VARCHAR(100) NULL,
                size INT NOT NULL DEFAULT 0,
                uploaded_by INT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_stock_request_attachment_request (request_id),
                CONSTRAINT fk_stock_request_attachments_request FOREIGN KEY (request_id) REFERENCES stock_requests(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
        foreach ($queries as $sql) {
            if (!mysqli_query($conn,$sql)) throw new Exception('Unable to initialize Stock Requests: '.mysqli_error($conn));
        }
        /* PATCH 304 migration: Branch Solution requests no longer wait for Manager approval. */
        mysqli_query($conn, "UPDATE stock_requests SET status='SUBMITTED' WHERE request_type='BRANCH_SOLUTION' AND status='PENDING_MANAGER_APPROVAL'");
        stockreq_inventory_seed_catalog($conn);
        /* PATCH 312 catalog correction: BOROX is tracked/requested in grams. */
        mysqli_query($conn, "UPDATE stock_request_items SET unit_type='GRAM' WHERE item_code='BOROX' AND unit_type<>'GRAM'");

        /* PATCH 322 fulfillment fields keep original requested quantity immutable. */
        if (!stockreq_column_exists($conn,'stock_request_items','stock_release_qty')) mysqli_query($conn,"ALTER TABLE stock_request_items ADD stock_release_qty DECIMAL(14,2) NULL AFTER requested_qty");
        if (!stockreq_column_exists($conn,'stock_request_items','stock_control_note')) mysqli_query($conn,"ALTER TABLE stock_request_items ADD stock_control_note VARCHAR(500) NULL AFTER stock_release_qty");
        if (!stockreq_column_exists($conn,'stock_requests','fulfillment_status')) mysqli_query($conn,"ALTER TABLE stock_requests ADD fulfillment_status VARCHAR(30) NULL AFTER status");
        if (!stockreq_column_exists($conn,'stock_requests','stock_fulfilled_at')) mysqli_query($conn,"ALTER TABLE stock_requests ADD stock_fulfilled_at DATETIME NULL AFTER stock_action_at");
        /* Request-linked pouch metadata. These are additive and leave manual/ad-hoc pouches unchanged. */
        if (stockreq_table_exists($conn,'pouches')) {
            if (!stockreq_column_exists($conn,'pouches','request_linked')) mysqli_query($conn,"ALTER TABLE pouches ADD request_linked TINYINT(1) NOT NULL DEFAULT 0 AFTER target_branch");
        }
        if (stockreq_table_exists($conn,'pouch_items')) {
            if (!stockreq_column_exists($conn,'pouch_items','stock_request_id')) mysqli_query($conn,"ALTER TABLE pouch_items ADD stock_request_id INT NULL AFTER pouch_id");
            if (!stockreq_column_exists($conn,'pouch_items','stock_request_item_id')) mysqli_query($conn,"ALTER TABLE pouch_items ADD stock_request_item_id INT NULL AFTER stock_request_id");
            if (!stockreq_column_exists($conn,'pouch_items','stock_item_code')) mysqli_query($conn,"ALTER TABLE pouch_items ADD stock_item_code VARCHAR(80) NULL AFTER item_code");
            if (!stockreq_column_exists($conn,'pouch_items','unit_label')) mysqli_query($conn,"ALTER TABLE pouch_items ADD unit_label VARCHAR(30) NULL AFTER quantity");
            if (!stockreq_column_exists($conn,'pouch_items','is_pasabay')) mysqli_query($conn,"ALTER TABLE pouch_items ADD is_pasabay TINYINT(1) NOT NULL DEFAULT 1 AFTER unit_label");
            if (!stockreq_column_exists($conn,'pouch_items','source_type')) mysqli_query($conn,"ALTER TABLE pouch_items ADD source_type VARCHAR(30) NULL AFTER is_pasabay");
            @mysqli_query($conn,"UPDATE pouch_items SET stock_request_id=NULL WHERE stock_request_id IS NOT NULL AND stock_request_id<=0");
            @mysqli_query($conn,"UPDATE pouch_items SET stock_request_item_id=NULL WHERE stock_request_item_id IS NOT NULL AND stock_request_item_id<=0");
            if (stockreq_column_exists($conn,'pouch_items','certificate_request_id') && stockreq_column_exists($conn,'pouch_items','barcode_request_id')) {
                @mysqli_query($conn,"UPDATE pouch_items SET source_type=CASE WHEN COALESCE(certificate_request_id,0)>0 THEN 'CERTIFICATE_REQUEST' WHEN COALESCE(barcode_request_id,0)>0 THEN 'BARCODE_REQUEST' WHEN COALESCE(is_pasabay,0)=1 THEN 'ADDITIONAL_ITEM' WHEN COALESCE(stock_request_id,0)>0 OR COALESCE(stock_request_item_id,0)>0 THEN 'STOCK_REQUEST' ELSE 'ADDITIONAL_ITEM' END WHERE source_type IS NULL OR source_type='' OR source_type NOT IN ('STOCK_REQUEST','BARCODE_REQUEST','CERTIFICATE_REQUEST','ADDITIONAL_ITEM')");
            } elseif (stockreq_column_exists($conn,'pouch_items','barcode_request_id')) {
                @mysqli_query($conn,"UPDATE pouch_items SET source_type=CASE WHEN COALESCE(barcode_request_id,0)>0 THEN 'BARCODE_REQUEST' WHEN COALESCE(is_pasabay,0)=1 THEN 'ADDITIONAL_ITEM' WHEN COALESCE(stock_request_id,0)>0 OR COALESCE(stock_request_item_id,0)>0 THEN 'STOCK_REQUEST' ELSE 'ADDITIONAL_ITEM' END WHERE source_type IS NULL OR source_type='' OR source_type NOT IN ('STOCK_REQUEST','BARCODE_REQUEST','ADDITIONAL_ITEM')");
            } else {
                @mysqli_query($conn,"UPDATE pouch_items SET source_type=CASE WHEN COALESCE(is_pasabay,0)=1 THEN 'ADDITIONAL_ITEM' WHEN COALESCE(stock_request_id,0)>0 OR COALESCE(stock_request_item_id,0)>0 THEN 'STOCK_REQUEST' ELSE 'ADDITIONAL_ITEM' END WHERE source_type IS NULL OR source_type='' OR source_type NOT IN ('STOCK_REQUEST','ADDITIONAL_ITEM')");
            }
            $qtyInfo=mysqli_query($conn,"SHOW COLUMNS FROM pouch_items LIKE 'quantity'");$qtyRow=$qtyInfo?mysqli_fetch_assoc($qtyInfo):null;$qtyType=strtolower((string)($qtyRow['Type']??''));if($qtyType!==''&&strpos($qtyType,'decimal')===false)mysqli_query($conn,"ALTER TABLE pouch_items MODIFY quantity DECIMAL(14,2) NOT NULL DEFAULT 0");
            @mysqli_query($conn,"ALTER TABLE pouch_items ADD UNIQUE KEY uniq_pouch_stock_request_item (stock_request_item_id)");
        }
        /* PATCH 323: required fulfillment columns must exist; do not silently continue with a half-installed workflow. */
        foreach ([
            ['stock_request_items','stock_release_qty'],['stock_request_items','stock_control_note'],
            ['stock_requests','fulfillment_status'],['stock_requests','stock_fulfilled_at']
        ] as $requiredColumn) {
            if (!stockreq_column_exists($conn,$requiredColumn[0],$requiredColumn[1])) {
                throw new RuntimeException('Required Stock Request column is missing: '.$requiredColumn[0].'.'.$requiredColumn[1]);
            }
        }
        if (stockreq_table_exists($conn,'pouches') && !stockreq_column_exists($conn,'pouches','request_linked')) throw new RuntimeException('Required Pouch column is missing: pouches.request_linked');
        if (stockreq_table_exists($conn,'pouch_items')) {
            foreach (['stock_request_id','stock_request_item_id','stock_item_code','unit_label','is_pasabay','source_type'] as $requiredPouchColumn) {
                if (!stockreq_column_exists($conn,'pouch_items',$requiredPouchColumn)) throw new RuntimeException('Required Pouch Item column is missing: pouch_items.'.$requiredPouchColumn);
            }
        }

        /* PATCH 310 compatibility: reserve any Branch requests that were already open before Inventory was installed. */
        $open = mysqli_query($conn, "SELECT id FROM stock_requests WHERE request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND status IN ('SUBMITTED','STOCK_PREPARING','READY_FOR_POUCH','IN_POUCH')");
        while ($open && ($orow = mysqli_fetch_assoc($open))) {
            try { stockreq_inventory_reserve_request($conn,(int)$orow['id']); } catch (Throwable $e) { error_log('ORDESK inventory reservation migration: '.$e->getMessage()); }
        }
        $done = true; return true;
    }
}
if (!function_exists('stockreq_generate_no')) {
    function stockreq_generate_no($conn, $type) {
        $prefix = ['BRANCH_MATERIAL'=>'BRQ','BRANCH_SOLUTION'=>'SOL','STOCK_REPLENISHMENT'=>'REP','STOCK_DOCUMENT'=>'DOC'][$type] ?? 'SRQ';
        for ($i=0;$i<50;$i++) {
            $candidate = $prefix.'-'.date('Ymd').'-'.str_pad((string)random_int(1,9999),4,'0',STR_PAD_LEFT);
            $safe=mysqli_real_escape_string($conn,$candidate); $r=mysqli_query($conn,"SELECT id FROM stock_requests WHERE request_no='{$safe}' LIMIT 1");
            if (!$r || mysqli_num_rows($r)===0) return $candidate;
        }
        throw new Exception('Unable to generate request number.');
    }
}
if (!function_exists('stockreq_log')) {
    function stockreq_log($conn,$requestId,$action,$from,$to,$details='',$source='ORDESK',$actor=null) {
        $actor = is_array($actor) ? $actor : [];
        $uid = intval($actor['id'] ?? ($_SESSION['user_id'] ?? 0));
        $email = (string)($actor['email'] ?? ($_SESSION['email'] ?? ''));
        $name = (string)($actor['name'] ?? ($_SESSION['full_name'] ?? ''));
        $stmt=mysqli_prepare($conn,"INSERT INTO stock_request_logs (request_id,action,from_status,to_status,details,actor_user_id,actor_email,actor_name,source) VALUES (?,?,?,?,?,?,?,?,?)");
        if ($stmt) { mysqli_stmt_bind_param($stmt,'issssisss',$requestId,$action,$from,$to,$details,$uid,$email,$name,$source); mysqli_stmt_execute($stmt); mysqli_stmt_close($stmt); }
    }
}
if (!function_exists('stockreq_get')) {
    function stockreq_get($conn,$id,$forUpdate=false) {
        $id=intval($id); $sql="SELECT * FROM stock_requests WHERE id=? LIMIT 1".($forUpdate?' FOR UPDATE':'');
        $stmt=mysqli_prepare($conn,$sql); if(!$stmt)return null; mysqli_stmt_bind_param($stmt,'i',$id); mysqli_stmt_execute($stmt); $r=mysqli_stmt_get_result($stmt); $row=$r?mysqli_fetch_assoc($r):null; mysqli_stmt_close($stmt); return $row?:null;
    }
}
if (!function_exists('stockreq_items')) {
    function stockreq_items($conn,$id) {
        $stmt=mysqli_prepare($conn,"SELECT * FROM stock_request_items WHERE request_id=? ORDER BY id ASC"); if(!$stmt)return[]; mysqli_stmt_bind_param($stmt,'i',$id); mysqli_stmt_execute($stmt); $r=mysqli_stmt_get_result($stmt); $rows=[]; while($r&&($row=mysqli_fetch_assoc($r)))$rows[]=$row; mysqli_stmt_close($stmt); return $rows;
    }
}
if (!function_exists('stockreq_logs')) {
    function stockreq_logs($conn,$id) {
        $stmt=mysqli_prepare($conn,"SELECT * FROM stock_request_logs WHERE request_id=? ORDER BY id DESC LIMIT 60"); if(!$stmt)return[]; mysqli_stmt_bind_param($stmt,'i',$id); mysqli_stmt_execute($stmt); $r=mysqli_stmt_get_result($stmt); $rows=[]; while($r&&($row=mysqli_fetch_assoc($r)))$rows[]=$row; mysqli_stmt_close($stmt); return $rows;
    }
}
if (!function_exists('stockreq_move_upload')) {
    function stockreq_move_upload($tmp,$dest) { return move_uploaded_file($tmp,$dest); }
}
if (!function_exists('stockreq_normalize_files')) {
    /* V2.761: turn $_FILES['x'] (multiple) into a list of single-file arrays, skipping empty slots. */
    function stockreq_normalize_files($f) {
        $out=[]; if(!is_array($f)||!isset($f['name']))return $out;
        foreach((array)$f['name'] as $i=>$n){
            $err=intval(((array)$f['error'])[$i]??UPLOAD_ERR_NO_FILE);
            if($err===UPLOAD_ERR_NO_FILE||trim((string)$n)==='')continue;
            $out[]=['name'=>(string)$n,'tmp_name'=>(string)(((array)$f['tmp_name'])[$i]??''),'size'=>(int)(((array)$f['size'])[$i]??0),'error'=>$err];
        }
        return $out;
    }
}
if (!function_exists('stockreq_validate_attachments')) {
    function stockreq_validate_attachments($files) {
        $list=stockreq_normalize_files($files);
        if (!$list) throw new InvalidArgumentException('Attach at least one photo or PDF as proof.');
        if (count($list)>5) throw new InvalidArgumentException('You can attach up to 5 files.');
        $checked=[];
        foreach ($list as $i=>$f) {
            $label='Attachment '.($i+1);
            $info=ordesk_validate_uploaded_file($f['tmp_name'],$f['name'],$f['size'],$f['error'],$label);
            if (!$info || !in_array($info['extension'],['jpg','jpeg','png','webp','pdf'],true)) throw new InvalidArgumentException($label.' must be a JPG, PNG, WEBP, or PDF file.');
            $checked[]=['tmp'=>$f['tmp_name'],'info'=>$info];
        }
        return $checked;
    }
}
if (!function_exists('stockreq_save_attachments')) {
    /* Moves files and inserts rows inside the caller's transaction; every moved path goes to $disk so the caller can unlink on failure. */
    function stockreq_save_attachments($conn,$requestId,$requestNo,$checked,&$disk) {
        $dir=dirname(__DIR__).DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'stock_requests';
        ordesk_ensure_upload_dir($dir);
        $safe=preg_replace('/[^A-Za-z0-9_-]/','_',(string)$requestNo); $uid=intval($_SESSION['user_id']??0);
        $stmt=mysqli_prepare($conn,"INSERT INTO stock_request_attachments (request_id,file_path,file_name,mime,size,uploaded_by) VALUES (?,?,?,?,?,?)");
        if(!$stmt)throw new RuntimeException('Unable to prepare attachments.');
        foreach($checked as $c){
            $info=$c['info']; $stored=$safe.'_'.date('Ymd_His').'_'.bin2hex(random_bytes(5)).'.'.$info['extension'];
            $target=$dir.DIRECTORY_SEPARATOR.$stored;
            if(!stockreq_move_upload($c['tmp'],$target))throw new RuntimeException('Failed to save attachment.');
            $disk[]=$target;
            $path='uploads/stock_requests/'.$stored; $name=substr((string)$info['original_name'],0,255); $mime=(string)$info['mime']; $size=(int)$info['size'];
            mysqli_stmt_bind_param($stmt,'isssii',$requestId,$path,$name,$mime,$size,$uid);
            if(!mysqli_stmt_execute($stmt))throw new RuntimeException('Unable to save attachment record.');
        }
        mysqli_stmt_close($stmt);
    }
}
if (!function_exists('stockreq_attachments_for')) {
    function stockreq_attachments_for($conn,$requestId) {
        $stmt=mysqli_prepare($conn,"SELECT id,request_id,file_name,mime,size FROM stock_request_attachments WHERE request_id=? ORDER BY id ASC"); if(!$stmt)return[];
        $requestId=intval($requestId); mysqli_stmt_bind_param($stmt,'i',$requestId); mysqli_stmt_execute($stmt); $r=mysqli_stmt_get_result($stmt); $rows=[]; while($r&&($row=mysqli_fetch_assoc($r)))$rows[]=$row; mysqli_stmt_close($stmt); return $rows;
    }
}
if (!function_exists('stockreq_attachment_count')) {
    function stockreq_attachment_count($conn,$requestId) { return count(stockreq_attachments_for($conn,$requestId)); }
}
if (!function_exists('stockreq_attachment_get')) {
    /* Lookup by attachment id AND request id; the stored path never comes from user input. */
    function stockreq_attachment_get($conn,$id,$requestId) {
        $stmt=mysqli_prepare($conn,"SELECT * FROM stock_request_attachments WHERE id=? AND request_id=? LIMIT 1"); if(!$stmt)return null;
        $id=intval($id); $requestId=intval($requestId); mysqli_stmt_bind_param($stmt,'ii',$id,$requestId); mysqli_stmt_execute($stmt); $r=mysqli_stmt_get_result($stmt); $row=$r?mysqli_fetch_assoc($r):null; mysqli_stmt_close($stmt); return $row?:null;
    }
}
if (!function_exists('stockreq_can_view_attachments')) {
    function stockreq_can_view_attachments($r,$isAdmin,$isManager,$isAdminOffice,$userId) {
        $t=(string)($r['request_type']??''); if (!$r || !in_array($t,['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)) return false;
        return $isAdmin||$isManager||($isAdminOffice&&$t==='STOCK_REPLENISHMENT')||((int)($r['requested_by']??0)>0&&(int)$r['requested_by']===(int)$userId);
    }
}
if (!function_exists('stockreq_create')) {
    function stockreq_create($conn,$type,$branch,$purpose,$items,$files=null,$note='') {
        $type=strtoupper(trim((string)$type)); $branch=strtoupper(trim((string)$branch)); $purpose=trim((string)$purpose);
        if (!in_array($type,['BRANCH_MATERIAL','BRANCH_SOLUTION','STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)) throw new Exception('Invalid request type.');
        if ($type==='BRANCH_SOLUTION' && !stockreq_allowed_solution_branch($branch)) throw new Exception('Solution requests are limited to OGAL, OMOA, and OFAR.');
        if (!$items && $type!=='STOCK_DOCUMENT') throw new Exception('Add at least one item.');
        $checked=[]; $disk=[];
        if (in_array($type,['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)) {
            $L=function_exists('mb_strlen')?'mb_strlen':'strlen'; $note=trim((string)$note);
            /* Document: purpose = title (3-150), stock_notes = note (3-500). Replenishment: purpose = note (3-500). */
            if ($type==='STOCK_DOCUMENT') {
                if ($L($purpose)<3||$L($purpose)>150) throw new InvalidArgumentException('Enter what you are sending (3 to 150 characters).');
                if ($L($note)<3||$L($note)>500) throw new InvalidArgumentException('Enter a Note to Manager of 3 to 500 characters.');
            } elseif ($L($purpose)<3||$L($purpose)>500) throw new InvalidArgumentException('Enter a Note to Manager of 3 to 500 characters.');
            $checked=stockreq_validate_attachments($files);
        }
        foreach ($items as &$validateItem) {
            $code = strtoupper(trim((string)($validateItem['item_code'] ?? '')));
            if ($code !== 'GAS') continue;
            $qty = (float)($validateItem['qty'] ?? 0);
            $unit = strtoupper(trim((string)($validateItem['unit_type'] ?? '')));
            if ($unit !== 'LITER') throw new Exception('GAS must use Liter(s) as its unit.');
            if ($type === 'BRANCH_MATERIAL') {
                if ($qty < 1 || $qty > 3 || abs($qty - round($qty)) > 0.00001) throw new Exception('Branch GAS requests must be 1, 2, or 3 Liters only.');
                $validateItem['qty'] = (float)round($qty);
            } elseif ($type === 'STOCK_REPLENISHMENT') {
                if ($qty <= 0) throw new Exception('Stock Control GAS quantity must be greater than zero.');
            } else {
                throw new Exception('GAS is not valid for this request type.');
            }
        }
        unset($validateItem);
        $requestNo=stockreq_generate_no($conn,$type);
        $status=in_array($type,['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)?'PENDING_MANAGER_APPROVAL':'SUBMITTED';
        $uid=intval($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$name=(string)($_SESSION['full_name']??'');
        mysqli_begin_transaction($conn);
        try {
            $stmt=mysqli_prepare($conn,"INSERT INTO stock_requests (request_no,request_type,branch,requested_by,requested_by_email,requested_by_name,purpose,status) VALUES (?,?,?,?,?,?,NULLIF(?,''),?)");
            if(!$stmt)throw new Exception('Unable to prepare request.'); mysqli_stmt_bind_param($stmt,'sssissss',$requestNo,$type,$branch,$uid,$email,$name,$purpose,$status); if(!mysqli_stmt_execute($stmt))throw new Exception('Unable to save request.'); $requestId=mysqli_insert_id($conn); mysqli_stmt_close($stmt);
            if ($type==='STOCK_DOCUMENT') { $ns=mysqli_prepare($conn,"UPDATE stock_requests SET stock_notes=? WHERE id=?"); if(!$ns)throw new Exception('Unable to prepare note.'); mysqli_stmt_bind_param($ns,'si',$note,$requestId); if(!mysqli_stmt_execute($ns))throw new Exception('Unable to save note.'); mysqli_stmt_close($ns); }
            $itemStmt=mysqli_prepare($conn,"INSERT INTO stock_request_items (request_id,item_code,item_name,unit_type,size_ml,requested_qty) VALUES (?,?,?,?,NULLIF(?,0),?)");
            if(!$itemStmt)throw new Exception('Unable to prepare request items.');
            foreach($items as $it){$code=(string)$it['item_code'];$iname=(string)$it['item_name'];$unit=(string)$it['unit_type'];$size=intval($it['size_ml']??0);$qty=(float)$it['qty'];if($qty<=0)continue;mysqli_stmt_bind_param($itemStmt,'isssid',$requestId,$code,$iname,$unit,$size,$qty);if(!mysqli_stmt_execute($itemStmt))throw new Exception('Unable to save request item.');}
            mysqli_stmt_close($itemStmt);
            if ($checked) stockreq_save_attachments($conn,$requestId,$requestNo,$checked,$disk);
            stockreq_log($conn,$requestId,'REQUEST_CREATED','',$status,'Request submitted.');
            if (in_array($type,['BRANCH_MATERIAL','BRANCH_SOLUTION'],true)) {
                stockreq_inventory_reserve_request($conn,$requestId);
                stockreq_log($conn,$requestId,'INVENTORY_RESERVED','',$status,'Available Stock Control inventory reserved for this request. Short quantities remain visible for fulfillment.');
            }
            if (!mysqli_commit($conn)) throw new Exception('Unable to commit request.');
        } catch(Throwable $e){mysqli_rollback($conn);foreach($disk as $p)@unlink($p);throw $e;}
        if (in_array($type,['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true)) stockreq_notify_manager_email($conn,$requestId,$status);
        return ['id'=>$requestId,'request_no'=>$requestNo,'status'=>$status];
    }
}
if (!function_exists('stockreq_generate_pouch_code')) {
    function stockreq_generate_pouch_code($conn) {
        $chars='ABCDEFGHJKLMNPQRSTUVWXYZ23456789';for($try=0;$try<50;$try++){$rand='';for($i=0;$i<4;$i++)$rand.=$chars[random_int(0,strlen($chars)-1)];$code='SM-PCH-'.$rand;$stmt=mysqli_prepare($conn,"SELECT id FROM pouches WHERE pouch_code=? LIMIT 1");if(!$stmt)break;mysqli_stmt_bind_param($stmt,'s',$code);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$exists=$res&&mysqli_fetch_assoc($res);mysqli_stmt_close($stmt);if(!$exists)return $code;}return 'SM-PCH-'.date('His').random_int(10,99);
    }
}
if (!function_exists('stockreq_prepare_draft_pouch')) {
    function stockreq_prepare_draft_pouch($conn,$requestId) {
        if(!stockreq_table_exists($conn,'pouches')||!stockreq_table_exists($conn,'pouch_items'))throw new Exception('Pouch Delivery tables are unavailable.');
        $r=stockreq_get($conn,$requestId,true);if(!$r||!in_array((string)$r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true))throw new Exception('Invalid Branch Stock Request.');
        $branch=strtoupper(trim((string)$r['branch']));if($branch==='')throw new Exception('Branch destination is missing from the Stock Request.');
        $uid=(int)($_SESSION['user_id']??0);$pouch=null;
        if((int)($r['pouch_id']??0)>0){$stmt=mysqli_prepare($conn,"SELECT * FROM pouches WHERE id=? AND source_branch='SM' AND status='DRAFT' LIMIT 1 FOR UPDATE");mysqli_stmt_bind_param($stmt,'i',$r['pouch_id']);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$pouch=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);if($pouch&&strtoupper(trim((string)$pouch['target_branch']))!==$branch)throw new Exception('Linked Draft Pouch destination does not match the request Branch.');}
        if(!$pouch){$stmt=mysqli_prepare($conn,"SELECT * FROM pouches WHERE source_branch='SM' AND current_branch='SM' AND target_branch=? AND status='DRAFT' AND request_linked=1 ORDER BY id DESC LIMIT 1 FOR UPDATE");if($stmt){mysqli_stmt_bind_param($stmt,'s',$branch);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$pouch=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);}}
        if(!$pouch){$code=stockreq_generate_pouch_code($conn);$notes='Request-linked Draft Pouch for '.$branch.'. Destination inherited from Branch Stock Request.';$stmt=mysqli_prepare($conn,"INSERT INTO pouches (pouch_code,status,current_branch,source_branch,target_branch,request_linked,created_by,updated_by,notes) VALUES (?,'DRAFT','SM','SM',?,1,?,?,?)");if(!$stmt)throw new Exception('Unable to prepare Draft Pouch.');mysqli_stmt_bind_param($stmt,'ssiis',$code,$branch,$uid,$uid,$notes);if(!mysqli_stmt_execute($stmt))throw new Exception('Unable to create Draft Pouch: '.mysqli_error($conn));$pid=mysqli_insert_id($conn);mysqli_stmt_close($stmt);$pouch=['id'=>$pid,'pouch_code'=>$code,'target_branch'=>$branch,'status'=>'DRAFT'];}
        $pouchId=(int)$pouch['id'];$pouchCode=(string)$pouch['pouch_code'];
        /* Re-sync only this request's locked request rows; pasabay and other same-branch linked requests stay intact. */
        $del=mysqli_prepare($conn,"DELETE FROM pouch_items WHERE pouch_id=? AND stock_request_id=?");if($del){mysqli_stmt_bind_param($del,'ii',$pouchId,$requestId);mysqli_stmt_execute($del);mysqli_stmt_close($del);}
        $ins=mysqli_prepare($conn,"INSERT INTO pouch_items (pouch_id,stock_request_id,stock_request_item_id,pouch_code,source_branch,item_code,stock_item_code,category,quantity,unit_label,is_pasabay,source_type,added_by) VALUES (?,?,?,?,'SM',?,?,?,?,?,0,'STOCK_REQUEST',?)");if(!$ins)throw new Exception('Unable to prepare request-linked pouch items.');
        foreach(stockreq_items($conn,$requestId) as$it){$release=stockreq_branch_release_base_qty($it);if($release<=0)continue;$iid=(int)$it['id'];$itemName=(string)$it['item_name'];$stockCode=(string)$it['item_code'];$unit=stockreq_branch_base_unit($it);$category='Stock Request '.$r['request_no'].' • Requested '.stockreq_branch_requested_text($it).' • Release '.stockreq_branch_release_text($it,$release);mysqli_stmt_bind_param($ins,'iiissssdsi',$pouchId,$requestId,$iid,$pouchCode,$itemName,$stockCode,$category,$release,$unit,$uid);if(!mysqli_stmt_execute($ins))throw new Exception('Unable to add fulfillment item to Draft Pouch: '.mysqli_error($conn));}
        mysqli_stmt_close($ins);
        $touch=mysqli_prepare($conn,"UPDATE pouches SET updated_by=?,updated_at=NOW() WHERE id=? AND status='DRAFT' AND request_linked=1");if($touch){mysqli_stmt_bind_param($touch,'ii',$uid,$pouchId);mysqli_stmt_execute($touch);mysqli_stmt_close($touch);}
        if(!stockreq_link_pouch($conn,$requestId,$pouchId,$pouchCode))throw new Exception('Unable to link Branch request to Draft Pouch.');
        return ['id'=>$pouchId,'pouch_code'=>$pouchCode,'branch'=>$branch];
    }
}
if (!function_exists('stockreq_save_branch_fulfillment')) {
    function stockreq_save_branch_fulfillment($conn,$requestId,$releaseByItem,$noteByItem=[],$overallNote='') {
        $requestId=(int)$requestId;$releaseByItem=(array)$releaseByItem;$noteByItem=(array)$noteByItem;$overallNote=trim((string)$overallNote);
        mysqli_begin_transaction($conn);
        try{
            $r=stockreq_get($conn,$requestId,true);
            if(!$r||!in_array((string)$r['request_type'],['BRANCH_MATERIAL','BRANCH_SOLUTION'],true))throw new StockRequestValidationException('This is not a Branch Stock Request.');
            if((string)$r['status']!=='STOCK_PREPARING')throw new StockRequestValidationException('This request has already changed. Reopen it before confirming fulfillment.');

            /* Heal cached reservation totals before calculating availability, then reserve any newly available stock for this open request. */
            stockreq_inventory_reconcile_reservations($conn);
            stockreq_inventory_reserve_request($conn,$requestId);
            $items=stockreq_items($conn,$requestId);
            if(!$items)throw new StockRequestValidationException('This request has no items to fulfill.');
            $partial=false;

            foreach($items as$it){
                $iid=(int)$it['id'];
                $requestedBase=stockreq_branch_requested_base_qty($it);
                $availability=stockreq_inventory_availability_for_request($conn,$requestId,$it,true);
                if(!$availability)throw new StockRequestValidationException('Inventory record not found for '.$it['item_name'].'.');
                $availableForThis=(float)$availability['available_for_this'];
                $unit=stockreq_branch_base_unit($it);
                $releaseBase=stockreq_validate_release_qty($it['item_name'],$releaseByItem[$iid]??null,$requestedBase,$availableForThis,$unit);

                $note=trim((string)($noteByItem[$iid]??''));
                if(function_exists('mb_strlen')?mb_strlen($note)>500:strlen($note)>500)throw new StockRequestValidationException('Note for '.$it['item_name'].' is too long.');
                $stmt=mysqli_prepare($conn,"UPDATE stock_request_items SET stock_release_qty=?,stock_control_note=NULLIF(?, '') WHERE id=? AND request_id=?");
                if(!$stmt)throw new RuntimeException('Unable to prepare fulfillment item update: '.mysqli_error($conn));
                mysqli_stmt_bind_param($stmt,'dsii',$releaseBase,$note,$iid,$requestId);
                if(!mysqli_stmt_execute($stmt)){ $dbErr=mysqli_stmt_error($stmt); mysqli_stmt_close($stmt); throw new RuntimeException('Unable to save fulfillment item: '.$dbErr); }
                mysqli_stmt_close($stmt);

                $reservedForThis=(float)$availability['reserved_this'];
                $reserveDelta=$releaseBase-$reservedForThis;
                if(abs($reserveDelta)>0.0001){
                    stockreq_inventory_apply($conn,$it,0,$reserveDelta,'FULFILLMENT_RESERVATION_ADJUSTMENT',$requestId,$iid,0,'Reservation adjusted to confirmed Release Qty.','fulfillment_reserve:req:'.$requestId.':item:'.$iid);
                }
                if($releaseBase+0.0001<$requestedBase)$partial=true;
            }

            $fulfillment=$partial?'PARTIALLY_FULFILLED':'FULLY_FULFILLED';
            $uid=(int)($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');
            $stmt=mysqli_prepare($conn,"UPDATE stock_requests SET status='READY_FOR_POUCH',fulfillment_status=?,stock_notes=NULLIF(?,''),stock_action_by=?,stock_action_email=?,stock_action_at=NOW(),stock_fulfilled_at=NOW() WHERE id=? AND status='STOCK_PREPARING'");
            if(!$stmt)throw new RuntimeException('Unable to prepare request fulfillment update: '.mysqli_error($conn));
            mysqli_stmt_bind_param($stmt,'ssisi',$fulfillment,$overallNote,$uid,$email,$requestId);
            if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1){$dbErr=mysqli_stmt_error($stmt);mysqli_stmt_close($stmt);throw new RuntimeException('Unable to finalize fulfillment: '.$dbErr);}
            mysqli_stmt_close($stmt);

            $parts=[];
            foreach(stockreq_items($conn,$requestId) as$it){
                $release=stockreq_branch_release_base_qty($it);$remaining=max(0,stockreq_branch_requested_base_qty($it)-$release);
                $parts[]=$it['item_name'].': requested '.stockreq_branch_requested_text($it).', release '.stockreq_branch_release_text($it,$release).($remaining>0?', remaining '.stockreq_branch_release_text($it,$remaining):'');
            }
            stockreq_log($conn,$requestId,'FULFILLMENT_CONFIRMED','STOCK_PREPARING','READY_FOR_POUCH',stockreq_fulfillment_label($fulfillment).'. '.implode(' | ',$parts).($overallNote!==''?' | Note: '.$overallNote:''));

            try{
                $pouch=stockreq_prepare_draft_pouch($conn,$requestId);
            }catch(Throwable $pouchError){
                $ref=stockreq_log_exception('draft_pouch_create',$pouchError,['request_id'=>$requestId,'request_no'=>$r['request_no']??'']);
                throw new StockRequestUserException('Unable to create Draft Pouch. No changes were saved. Reference: '.$ref);
            }
            stockreq_log($conn,$requestId,'DRAFT_POUCH_READY','READY_FOR_POUCH','IN_POUCH','Draft pouch '.$pouch['pouch_code'].' is ready for '.$pouch['branch'].'.');
            mysqli_commit($conn);
            return ['fulfillment_status'=>$fulfillment,'pouch'=>$pouch];
        }catch(StockRequestUserException $e){
            mysqli_rollback($conn);
            throw $e;
        }catch(Throwable$e){
            mysqli_rollback($conn);
            $ref=stockreq_log_exception('confirm_fulfillment',$e,['request_id'=>$requestId]);
            throw new StockRequestUserException('Unable to confirm fulfillment. No changes were saved. Reference: '.$ref);
        }
    }
}

if (!function_exists('stockreq_apply_manager_decision')) {
    function stockreq_apply_manager_decision($conn,$requestId,$decision,$itemApprovals=[],$notes='',$source='ORDESK',$actor=null) {
        $decision=strtoupper(trim((string)$decision)); if(!in_array($decision,['APPROVE','REVIEW','DECLINE'],true))throw new Exception('Invalid manager decision.');
        mysqli_begin_transaction($conn);
        try{
            $r=stockreq_get($conn,$requestId,true); if(!$r||$r['status']!=='PENDING_MANAGER_APPROVAL'||!in_array((string)$r['request_type'],['STOCK_REPLENISHMENT','STOCK_DOCUMENT'],true))throw new Exception('Only Stock Control replenishment or document requests can receive Manager approval.');
            $items=stockreq_items($conn,$requestId); $approvedCount=0;$declinedCount=0;$partialCount=0;
            foreach($items as $it){$iid=intval($it['id']);$requested=(float)$it['requested_qty'];$approved=$decision==='DECLINE'?0:$requested;$itemDecision=$decision==='DECLINE'?'DECLINED':'APPROVED';$reason=$decision==='DECLINE'?$notes:'';
                if($decision==='REVIEW' && isset($itemApprovals[$iid])){$cfg=$itemApprovals[$iid];$itemDecision=strtoupper((string)($cfg['decision']??'APPROVED'));$approved=max(0,min($requested,(float)($cfg['approved_qty']??$requested)));$reason=trim((string)($cfg['reason']??''));if($itemDecision==='DECLINED')$approved=0;if($approved<=0)$itemDecision='DECLINED';}
                if($approved>0){$approvedCount++;if($approved<$requested)$partialCount++;}else$declinedCount++;
                $stmt=mysqli_prepare($conn,"UPDATE stock_request_items SET approved_qty=?,manager_decision=?,manager_reason=NULLIF(?, '') WHERE id=? AND request_id=?");mysqli_stmt_bind_param($stmt,'dssii',$approved,$itemDecision,$reason,$iid,$requestId);mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);
            }
            if($decision==='DECLINE'||($items&&$approvedCount===0))$new='MANAGER_DECLINED'; elseif($declinedCount>0||$partialCount>0)$new='MANAGER_PARTIALLY_APPROVED'; else $new='MANAGER_APPROVED';
            $uid=intval($actor['id']??($_SESSION['user_id']??0));$email=(string)($actor['email']??($_SESSION['email']??''));
            $stmt=mysqli_prepare($conn,"UPDATE stock_requests SET status=?,manager_action_by=?,manager_action_email=?,manager_notes=NULLIF(?,''),manager_action_at=NOW(),manager_action_source=? WHERE id=? AND status='PENDING_MANAGER_APPROVAL'");mysqli_stmt_bind_param($stmt,'sisssi',$new,$uid,$email,$notes,$source,$requestId);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new Exception('Unable to save manager decision.');mysqli_stmt_close($stmt);
            stockreq_log($conn,$requestId,'MANAGER_DECISION',$r['status'],$new,$notes,$source,$actor);
            if (!mysqli_commit($conn)) throw new Exception('Unable to commit manager decision.');
        }catch(Throwable $e){mysqli_rollback($conn);throw $e;}
        if (in_array($new,['MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED','MANAGER_DECLINED'],true)) stockreq_notify_manager_email($conn,$requestId,$new);
        return $new;
    }
}
if (!function_exists('stockreq_transition')) {
    function stockreq_transition($conn,$requestId,$allowedFrom,$to,$action,$details='',$roleField='stock') {
        $allowedFrom=(array)$allowedFrom;$r=stockreq_get($conn,$requestId);if(!$r||!in_array($r['status'],$allowedFrom,true))throw new Exception('Request status changed. Refresh and try again.');
        $uid=intval($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');
        $set="status=?"; if($roleField==='stock')$set.=',stock_action_by=?,stock_action_email=?,stock_notes=NULLIF(?,\'\'),stock_action_at=NOW()';else if($roleField==='admin')$set.=',admin_action_by=?,admin_action_email=?,admin_notes=NULLIF(?,\'\'),admin_action_at=NOW()';
        if($to==='COMPLETED')$set.=',completed_at=NOW()';
        $stmt=mysqli_prepare($conn,"UPDATE stock_requests SET {$set} WHERE id=? AND status=?"); if(!$stmt)throw new Exception('Unable to prepare status update.'); mysqli_stmt_bind_param($stmt,'sissis',$to,$uid,$email,$details,$requestId,$r['status']); if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new Exception('Unable to update request.'); mysqli_stmt_close($stmt); stockreq_log($conn,$requestId,$action,$r['status'],$to,$details); return true;
    }
}
if (!function_exists('stockreq_link_pouch')) {
    function stockreq_link_pouch($conn,$requestId,$pouchId,$pouchCode) {
        $r=stockreq_get($conn,$requestId,true); if(!$r||!in_array((string)$r['status'],['READY_FOR_POUCH','IN_POUCH'],true))return false;
        $stmt=mysqli_prepare($conn,"UPDATE stock_requests SET status='IN_POUCH',pouch_id=?,pouch_code=?,stock_action_at=NOW() WHERE id=? AND status IN ('READY_FOR_POUCH','IN_POUCH')");
        mysqli_stmt_bind_param($stmt,'isi',$pouchId,$pouchCode,$requestId);$ok=mysqli_stmt_execute($stmt)&&mysqli_stmt_affected_rows($stmt)>=0;mysqli_stmt_close($stmt);
        if($ok)stockreq_log($conn,$requestId,'DRAFT_POUCH_LINKED',$r['status'],'IN_POUCH','Linked to Draft pouch '.$pouchCode.'. Inventory will be deducted only when the pouch is dispatched.');
        return $ok;
    }
}
if (!function_exists('stockreq_sync_pouch_status')) {
    function stockreq_sync_pouch_status($conn,$pouchId,$toStatus,$details='') {
        if(!stockreq_table_exists($conn,'stock_requests'))return 0;$pouchId=intval($pouchId);$rows=[];$stmt=mysqli_prepare($conn,"SELECT id,status FROM stock_requests WHERE pouch_id=? AND request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION')");if(!$stmt)return 0;mysqli_stmt_bind_param($stmt,'i',$pouchId);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);while($res&&($r=mysqli_fetch_assoc($res)))$rows[]=$r;mysqli_stmt_close($stmt);$count=0;
        foreach($rows as $r){$from=$r['status']; if($toStatus==='IN_TRANSIT'&&!in_array($from,['IN_POUCH','IN_TRANSIT'],true))continue;if($toStatus==='COMPLETED'&&!in_array($from,['IN_POUCH','IN_TRANSIT'],true))continue;$id=intval($r['id']);$extra=$toStatus==='COMPLETED'?',completed_at=NOW()':'';$st=mysqli_prepare($conn,"UPDATE stock_requests SET status=?{$extra} WHERE id=?");mysqli_stmt_bind_param($st,'si',$toStatus,$id);if(mysqli_stmt_execute($st)){stockreq_log($conn,$id,'POUCH_SYNC',$from,$toStatus,$details);$count++;}mysqli_stmt_close($st);}return $count;
    }
}
if (!function_exists('stockreq_format_item')) {
    function stockreq_format_item($item,$useApproved=true) {
        $qty=(float)(($useApproved && $item['approved_qty']!==null)?$item['approved_qty']:$item['requested_qty']);$name=(string)$item['item_name'];$unit=strtoupper((string)$item['unit_type']);$size=intval($item['size_ml']??0);
        if($unit==='GRAM')return $name.' — '.rtrim(rtrim(number_format($qty,2,'.',''),'0'),'.').' gram'.($qty==1?'':'s');
        if($unit==='LITER'){$q=rtrim(rtrim(number_format($qty,2,'.',''),'0'),'.');return $name.' — '.$q.' Liter'.(abs($qty-1.0)<0.00001?'':'s');}
        if($unit==='ML'&&$size===1000){$q=rtrim(rtrim(number_format($qty,2,'.',''),'0'),'.');return $name.' — 1 Liter × '.$q.' ('.$q.' Liter'.($qty==1?'':'s').' total)';}
        if($unit==='ML'&&$size>0)return $name.' — '.$size.'ML × '.rtrim(rtrim(number_format($qty,2,'.',''),'0'),'.').' ('.($size*$qty).'ML total)';
        return $name.' — '.rtrim(rtrim(number_format($qty,2,'.',''),'0'),'.').' pc'.($qty==1?'':'s');
    }
}
