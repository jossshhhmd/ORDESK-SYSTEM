<?php
/* PATCH 321: Stock Control For Reimbursement workflow. */

if (!function_exists('stockreim_h')) {
    function stockreim_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('stockreim_table_exists')) {
    function stockreim_table_exists($conn,$table) {
        $safe=mysqli_real_escape_string($conn,(string)$table);
        $r=mysqli_query($conn,"SHOW TABLES LIKE '{$safe}'");
        return $r && mysqli_num_rows($r)>0;
    }
}
if (!function_exists('stockreim_is_admin')) {
    function stockreim_is_admin() { return strtoupper(trim((string)($_SESSION['role']??'')))==='ADMIN'; }
}
if (!function_exists('stockreim_is_stock')) {
    function stockreim_is_stock() {
        if (function_exists('ordesk_is_stock_team') && ordesk_is_stock_team()) return true;
        return strtoupper(trim((string)($_SESSION['role']??'')))==='STOCK_CONTROL';
    }
}
if (!function_exists('stockreim_is_manager')) {
    function stockreim_is_manager() {
        if (stockreim_is_admin()) return true;
        if (function_exists('ordesk_is_manager_oversight')) return ordesk_is_manager_oversight();
        return strtoupper(trim((string)($_SESSION['role']??'')))==='MANAGER' && strtoupper(trim((string)($_SESSION['department']??'')))==='ADMIN';
    }
}
if (!function_exists('stockreim_is_admin_office')) {
    function stockreim_is_admin_office() {
        if (stockreim_is_admin()) return true;
        $role=strtoupper(trim((string)($_SESSION['role']??'')));
        $dept=strtoupper(trim((string)($_SESSION['department']??'')));
        return in_array($role,['STAFF','MANAGER'],true) && $dept==='ADMIN OFFICE';
    }
}
if (!function_exists('stockreim_status_label')) {
    function stockreim_status_label($status) {
        $map=[
            'DRAFT'=>'Draft','PENDING_MANAGER_APPROVAL'=>'Pending Manager Approval',
            'PENDING_ADMIN_OFFICE_APPROVAL'=>'Pending Admin Office Approval',
            'RETURNED_FOR_CORRECTION'=>'Returned for Correction','APPROVED'=>'Approved / Completed','DECLINED'=>'Declined'
        ];
        $status=strtoupper(trim((string)$status));
        return $map[$status]??ucwords(strtolower(str_replace('_',' ',$status)));
    }
}
if (!function_exists('stockreim_ensure_schema')) {
    function stockreim_ensure_schema($conn) {
        static $done=false; if($done)return true;
        $queries=[
            "CREATE TABLE IF NOT EXISTS stock_reimbursements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                reimbursement_no VARCHAR(60) NOT NULL,
                purchase_date DATE NOT NULL,
                requested_by INT NULL,
                requested_by_email VARCHAR(190) NULL,
                requested_by_name VARCHAR(190) NULL,
                total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                reason TEXT NOT NULL,
                additional_note TEXT NULL,
                receipt_original_name VARCHAR(255) NOT NULL,
                receipt_storage_path VARCHAR(500) NOT NULL,
                receipt_mime_type VARCHAR(120) NULL,
                receipt_size INT NOT NULL DEFAULT 0,
                status VARCHAR(50) NOT NULL,
                returned_stage VARCHAR(30) NULL,
                manager_action_by INT NULL,
                manager_action_email VARCHAR(190) NULL,
                manager_action_name VARCHAR(190) NULL,
                manager_action_note TEXT NULL,
                manager_action_at DATETIME NULL,
                admin_action_by INT NULL,
                admin_action_email VARCHAR(190) NULL,
                admin_action_name VARCHAR(190) NULL,
                admin_action_note TEXT NULL,
                admin_action_at DATETIME NULL,
                completed_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_stock_reimbursement_no (reimbursement_no),
                INDEX idx_stock_reimbursement_status (status),
                INDEX idx_stock_reimbursement_requested_by (requested_by),
                INDEX idx_stock_reimbursement_purchase_date (purchase_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_reimbursement_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                reimbursement_id INT NOT NULL,
                item_description VARCHAR(255) NOT NULL,
                quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
                unit VARCHAR(40) NOT NULL,
                supplier_store VARCHAR(190) NOT NULL,
                amount DECIMAL(14,2) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_stock_reimbursement_item_request (reimbursement_id),
                CONSTRAINT fk_stock_reimbursement_items_request FOREIGN KEY (reimbursement_id) REFERENCES stock_reimbursements(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS stock_reimbursement_logs (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                reimbursement_id INT NOT NULL,
                action VARCHAR(80) NOT NULL,
                from_status VARCHAR(50) NULL,
                to_status VARCHAR(50) NULL,
                details TEXT NULL,
                actor_user_id INT NULL,
                actor_email VARCHAR(190) NULL,
                actor_name VARCHAR(190) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_stock_reimbursement_log_request (reimbursement_id),
                CONSTRAINT fk_stock_reimbursement_logs_request FOREIGN KEY (reimbursement_id) REFERENCES stock_reimbursements(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        ];
        foreach($queries as$sql){if(!mysqli_query($conn,$sql))throw new Exception('Unable to initialize reimbursements: '.mysqli_error($conn));}
        $done=true;return true;
    }
}
if (!function_exists('stockreim_generate_no')) {
    function stockreim_generate_no($conn) {
        for($i=0;$i<50;$i++){
            $no='RMB-'.date('Ymd').'-'.str_pad((string)random_int(1,9999),4,'0',STR_PAD_LEFT);
            $safe=mysqli_real_escape_string($conn,$no);$r=mysqli_query($conn,"SELECT id FROM stock_reimbursements WHERE reimbursement_no='{$safe}' LIMIT 1");
            if(!$r||mysqli_num_rows($r)===0)return$no;
        }
        throw new Exception('Unable to generate reimbursement number.');
    }
}
if (!function_exists('stockreim_log')) {
    function stockreim_log($conn,$id,$action,$from='',$to='',$details='') {
        $uid=intval($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$name=(string)($_SESSION['full_name']??'');
        $stmt=mysqli_prepare($conn,"INSERT INTO stock_reimbursement_logs (reimbursement_id,action,from_status,to_status,details,actor_user_id,actor_email,actor_name) VALUES (?,?,NULLIF(?,''),NULLIF(?,''),NULLIF(?,''),NULLIF(?,0),NULLIF(?,''),NULLIF(?,''))");
        if(!$stmt)return false;mysqli_stmt_bind_param($stmt,'issssiss',$id,$action,$from,$to,$details,$uid,$email,$name);$ok=mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);return$ok;
    }
}
if (!function_exists('stockreim_get')) {
    function stockreim_get($conn,$id,$forUpdate=false) {
        $id=intval($id);$sql="SELECT * FROM stock_reimbursements WHERE id=? LIMIT 1".($forUpdate?' FOR UPDATE':'');
        $stmt=mysqli_prepare($conn,$sql);if(!$stmt)return null;mysqli_stmt_bind_param($stmt,'i',$id);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$row=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);return$row?:null;
    }
}
if (!function_exists('stockreim_items')) {
    function stockreim_items($conn,$id) {
        $stmt=mysqli_prepare($conn,"SELECT * FROM stock_reimbursement_items WHERE reimbursement_id=? ORDER BY id ASC");if(!$stmt)return[];mysqli_stmt_bind_param($stmt,'i',$id);mysqli_stmt_execute($stmt);$r=mysqli_stmt_get_result($stmt);$rows=[];while($r&&($x=mysqli_fetch_assoc($r)))$rows[]=$x;mysqli_stmt_close($stmt);return$rows;
    }
}
if (!function_exists('stockreim_logs')) {
    function stockreim_logs($conn,$id) {
        $stmt=mysqli_prepare($conn,"SELECT * FROM stock_reimbursement_logs WHERE reimbursement_id=? ORDER BY id DESC");if(!$stmt)return[];mysqli_stmt_bind_param($stmt,'i',$id);mysqli_stmt_execute($stmt);$r=mysqli_stmt_get_result($stmt);$rows=[];while($r&&($x=mysqli_fetch_assoc($r)))$rows[]=$x;mysqli_stmt_close($stmt);return$rows;
    }
}
if (!function_exists('stockreim_visible')) {
    function stockreim_visible($row) {
        if(!$row)return false;
        if(stockreim_is_admin()||stockreim_is_manager()||stockreim_is_admin_office())return true;
        return stockreim_is_stock() && intval($row['requested_by']??0)===intval($_SESSION['user_id']??0);
    }
}
if (!function_exists('stockreim_parse_items')) {
    function stockreim_parse_items($source) {
        $descs=$source['item_description']??[];$qtys=$source['quantity']??[];$units=$source['unit']??[];$suppliers=$source['supplier_store']??[];$amounts=$source['amount']??[];
        if(!is_array($descs))$descs=[];$items=[];$allowedUnits=['PCS','GRAM','LITER','ML','BOX','SET','PACK','OTHER'];
        foreach($descs as$i=>$rawDesc){
            $desc=trim((string)$rawDesc);$qty=(float)($qtys[$i]??0);$unit=strtoupper(trim((string)($units[$i]??'')));$supplier=trim((string)($suppliers[$i]??''));$amount=(float)($amounts[$i]??0);
            if($desc===''&&$qty<=0&&$supplier===''&&$amount<=0)continue;
            if($desc==='')throw new Exception('Item / Purchase Description is required.');
            if($qty<=0)throw new Exception('Reimbursement item quantity must be greater than zero.');
            if(!in_array($unit,$allowedUnits,true))throw new Exception('Select a valid reimbursement unit.');
            if($supplier==='')throw new Exception('Supplier / Store is required for every item.');
            if($amount<=0)throw new Exception('Amount must be greater than zero for every item.');
            $items[]=['description'=>$desc,'quantity'=>$qty,'unit'=>$unit,'supplier'=>$supplier,'amount'=>$amount];
        }
        if(!$items)throw new Exception('Add at least one purchased item.');
        return$items;
    }
}
if (!function_exists('stockreim_store_receipt')) {
    function stockreim_store_receipt($file,$required=true) {
        if(!$file||intval($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE){if($required)throw new Exception('Receipt / Proof of Purchase is required.');return null;}
        if(!function_exists('ordesk_validate_uploaded_file'))throw new Exception('Upload validation is unavailable.');
        $meta=ordesk_validate_uploaded_file($file['tmp_name']??'',$file['name']??'',intval($file['size']??0),intval($file['error']??UPLOAD_ERR_NO_FILE),'Receipt / Proof of Purchase');
        if(!$meta){if($required)throw new Exception('Receipt / Proof of Purchase is required.');return null;}
        if(!in_array($meta['extension'],['jpg','jpeg','png','webp','pdf'],true))throw new Exception('Receipt must be JPG, PNG, WEBP, or PDF.');
        $relative='stock_reimbursements/'.date('Y').'/'.date('m');$dir=__DIR__.'/../private_storage/'.$relative;
        ordesk_ensure_upload_dir($dir);$stored=bin2hex(random_bytes(18)).'.'.$meta['extension'];$target=$dir.'/'.$stored;
        if(!move_uploaded_file($file['tmp_name'],$target))throw new Exception('Unable to save Receipt / Proof of Purchase.');
        return ['original_name'=>$meta['original_name'],'path'=>$relative.'/'.$stored,'mime'=>$meta['mime'],'size'=>$meta['size']];
    }
}
if (!function_exists('stockreim_create')) {
    function stockreim_create($conn,$purchaseDate,$reason,$note,$items,$receipt) {
        if(!stockreim_is_stock()&&!stockreim_is_admin())throw new Exception('Only Stock Control can submit reimbursement requests.');
        $purchaseDate=trim((string)$purchaseDate);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$purchaseDate))throw new Exception('Purchase Date is required.');
        if(strtotime($purchaseDate)===false||strtotime($purchaseDate)>strtotime(date('Y-m-d')))throw new Exception('Purchase Date cannot be in the future.');
        $reason=trim((string)$reason);$note=trim((string)$note);if($reason==='')throw new Exception('Reason / Purpose is required.');
        if(!$receipt)throw new Exception('Receipt / Proof of Purchase is required.');
        $total=0;foreach($items as$it)$total+=(float)$it['amount'];$no=stockreim_generate_no($conn);$uid=intval($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$name=(string)($_SESSION['full_name']??'');$status='PENDING_MANAGER_APPROVAL';
        mysqli_begin_transaction($conn);
        try{
            $stmt=mysqli_prepare($conn,"INSERT INTO stock_reimbursements (reimbursement_no,purchase_date,requested_by,requested_by_email,requested_by_name,total_amount,reason,additional_note,receipt_original_name,receipt_storage_path,receipt_mime_type,receipt_size,status) VALUES (?,?,?,?,?,?,?,NULLIF(?,''),?,?,?,?,?)");
            $receiptName=(string)$receipt['original_name'];$receiptPath=(string)$receipt['path'];$receiptMime=(string)$receipt['mime'];$receiptSize=(int)$receipt['size'];
            mysqli_stmt_bind_param($stmt,'ssissdsssssis',$no,$purchaseDate,$uid,$email,$name,$total,$reason,$note,$receiptName,$receiptPath,$receiptMime,$receiptSize,$status);
            if(!mysqli_stmt_execute($stmt))throw new Exception('Unable to save reimbursement request.');$id=mysqli_insert_id($conn);mysqli_stmt_close($stmt);
            $itStmt=mysqli_prepare($conn,"INSERT INTO stock_reimbursement_items (reimbursement_id,item_description,quantity,unit,supplier_store,amount) VALUES (?,?,?,?,?,?)");
            foreach($items as$it){$d=$it['description'];$q=(float)$it['quantity'];$u=$it['unit'];$sp=$it['supplier'];$a=(float)$it['amount'];mysqli_stmt_bind_param($itStmt,'isdssd',$id,$d,$q,$u,$sp,$a);if(!mysqli_stmt_execute($itStmt))throw new Exception('Unable to save reimbursement item.');}mysqli_stmt_close($itStmt);
            stockreim_log($conn,$id,'REIMBURSEMENT_SUBMITTED','',$status,'Stock Control submitted reimbursement for Manager approval.');mysqli_commit($conn);return['id'=>$id,'reimbursement_no'=>$no];
        }catch(Throwable$e){mysqli_rollback($conn);throw$e;}
    }
}
if (!function_exists('stockreim_resubmit_correction')) {
    function stockreim_resubmit_correction($conn,$id,$purchaseDate,$reason,$note,$items,$receipt=null) {
        if(!stockreim_is_stock()&&!stockreim_is_admin())throw new Exception('Only Stock Control can correct this reimbursement.');
        $purchaseDate=trim((string)$purchaseDate);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$purchaseDate)||strtotime($purchaseDate)>strtotime(date('Y-m-d')))throw new Exception('Enter a valid Purchase Date.');
        $reason=trim((string)$reason);if($reason==='')throw new Exception('Reason / Purpose is required.');$note=trim((string)$note);
        mysqli_begin_transaction($conn);
        try{
            $r=stockreim_get($conn,$id,true);if(!$r||$r['status']!=='RETURNED_FOR_CORRECTION')throw new Exception('This reimbursement is not waiting for correction.');
            if(!stockreim_is_admin() && intval($r['requested_by']??0)!==intval($_SESSION['user_id']??0))throw new Exception('Only the Stock Control requester can resubmit this reimbursement correction.');
            $to=$r['returned_stage']==='ADMIN_OFFICE'?'PENDING_ADMIN_OFFICE_APPROVAL':'PENDING_MANAGER_APPROVAL';$total=0;foreach($items as$it)$total+=(float)$it['amount'];
            if($receipt){
                $sql="UPDATE stock_reimbursements SET purchase_date=?,total_amount=?,reason=?,additional_note=NULLIF(?,''),status=?,returned_stage=NULL,receipt_original_name=?,receipt_storage_path=?,receipt_mime_type=?,receipt_size=? WHERE id=? AND status='RETURNED_FOR_CORRECTION'";
                $stmt=mysqli_prepare($conn,$sql);$orig=$receipt['original_name'];$path=$receipt['path'];$mime=$receipt['mime'];$size=(int)$receipt['size'];
                mysqli_stmt_bind_param($stmt,'sdssssssii',$purchaseDate,$total,$reason,$note,$to,$orig,$path,$mime,$size,$id);
            }else{
                $sql="UPDATE stock_reimbursements SET purchase_date=?,total_amount=?,reason=?,additional_note=NULLIF(?,''),status=?,returned_stage=NULL WHERE id=? AND status='RETURNED_FOR_CORRECTION'";
                $stmt=mysqli_prepare($conn,$sql);mysqli_stmt_bind_param($stmt,'sdsssi',$purchaseDate,$total,$reason,$note,$to,$id);
            }
            if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new Exception('Unable to resubmit reimbursement correction.');mysqli_stmt_close($stmt);
            $del=mysqli_prepare($conn,"DELETE FROM stock_reimbursement_items WHERE reimbursement_id=?");mysqli_stmt_bind_param($del,'i',$id);mysqli_stmt_execute($del);mysqli_stmt_close($del);
            $itStmt=mysqli_prepare($conn,"INSERT INTO stock_reimbursement_items (reimbursement_id,item_description,quantity,unit,supplier_store,amount) VALUES (?,?,?,?,?,?)");foreach($items as$it){$d=$it['description'];$q=(float)$it['quantity'];$u=$it['unit'];$sp=$it['supplier'];$a=(float)$it['amount'];mysqli_stmt_bind_param($itStmt,'isdssd',$id,$d,$q,$u,$sp,$a);if(!mysqli_stmt_execute($itStmt))throw new Exception('Unable to save corrected item.');}mysqli_stmt_close($itStmt);
            stockreim_log($conn,$id,'CORRECTION_RESUBMITTED','RETURNED_FOR_CORRECTION',$to,'Corrected reimbursement resubmitted.');mysqli_commit($conn);return$to;
        }catch(Throwable$e){mysqli_rollback($conn);throw$e;}
    }
}
if (!function_exists('stockreim_decide')) {
    function stockreim_decide($conn,$id,$stage,$decision,$note) {
        $stage=strtoupper(trim((string)$stage));$decision=strtoupper(trim((string)$decision));$note=trim((string)$note);
        if(!in_array($decision,['APPROVE','RETURN','DECLINE'],true))throw new Exception('Invalid reimbursement decision.');
        if(in_array($decision,['RETURN','DECLINE'],true)&&$note==='')throw new Exception('Reason is required when returning or declining.');
        if($stage==='MANAGER'){if(!stockreim_is_manager())throw new Exception('Only Manager can decide this reimbursement.');$from='PENDING_MANAGER_APPROVAL';$to=$decision==='APPROVE'?'PENDING_ADMIN_OFFICE_APPROVAL':($decision==='RETURN'?'RETURNED_FOR_CORRECTION':'DECLINED');$returnStage=$decision==='RETURN'?'MANAGER':'';$field='manager';}
        elseif($stage==='ADMIN_OFFICE'){if(!stockreim_is_admin_office())throw new Exception('Only Admin Office can decide this reimbursement.');$from='PENDING_ADMIN_OFFICE_APPROVAL';$to=$decision==='APPROVE'?'APPROVED':($decision==='RETURN'?'RETURNED_FOR_CORRECTION':'DECLINED');$returnStage=$decision==='RETURN'?'ADMIN_OFFICE':'';$field='admin';}
        else throw new Exception('Invalid approval stage.');
        $uid=intval($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$name=(string)($_SESSION['full_name']??'');
        mysqli_begin_transaction($conn);try{$r=stockreim_get($conn,$id,true);if(!$r||$r['status']!==$from)throw new Exception('Reimbursement status changed. Refresh and try again.');
            if($field==='manager')$sql="UPDATE stock_reimbursements SET status=?,returned_stage=NULLIF(?,''),manager_action_by=?,manager_action_email=?,manager_action_name=?,manager_action_note=NULLIF(?,''),manager_action_at=NOW() WHERE id=? AND status=?";
            else $sql="UPDATE stock_reimbursements SET status=?,returned_stage=NULLIF(?,''),admin_action_by=?,admin_action_email=?,admin_action_name=?,admin_action_note=NULLIF(?,''),admin_action_at=NOW()".($to==='APPROVED'?',completed_at=NOW()':'')." WHERE id=? AND status=?";
            $stmt=mysqli_prepare($conn,$sql);mysqli_stmt_bind_param($stmt,'ssisssis',$to,$returnStage,$uid,$email,$name,$note,$id,$from);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new Exception('Unable to save reimbursement decision.');mysqli_stmt_close($stmt);
            stockreim_log($conn,$id,$stage.'_'.$decision,$from,$to,$note);mysqli_commit($conn);return$to;
        }catch(Throwable$e){mysqli_rollback($conn);throw$e;}
    }
}
