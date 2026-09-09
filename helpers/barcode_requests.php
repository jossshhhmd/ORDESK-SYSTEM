<?php
/* PATCH V2 370: Required Branch attachment for Barcode Requests. */
/* PATCH V2 369: Barcode Requests inside Stock Requests; non-inventory workflow with request-linked Pouch Delivery reuse. */
require_once __DIR__ . '/upload.php';

if (!function_exists('barcode_h')) {
    function barcode_h($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
}
if (!function_exists('barcode_table_exists')) {
    function barcode_table_exists($conn,$table) {
        $safe=mysqli_real_escape_string($conn,(string)$table);
        $r=mysqli_query($conn,"SHOW TABLES LIKE '{$safe}'");
        return $r && mysqli_num_rows($r)>0;
    }
}
if (!function_exists('barcode_column_exists')) {
    function barcode_column_exists($conn,$table,$column) {
        $t=str_replace('`','',(string)$table);$c=mysqli_real_escape_string($conn,(string)$column);
        $r=mysqli_query($conn,"SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
        return $r && mysqli_num_rows($r)>0;
    }
}
if (!function_exists('barcode_ensure_schema')) {
    function barcode_ensure_schema($conn) {
        static $done=false;if($done)return true;
        $sql="CREATE TABLE IF NOT EXISTS barcode_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_no VARCHAR(50) NOT NULL,
            branch VARCHAR(30) NOT NULL,
            barcode_for_type VARCHAR(20) NOT NULL DEFAULT 'OTHER',
            barcode_for_ref VARCHAR(120) NULL,
            barcode_for_label VARCHAR(190) NOT NULL,
            requested_qty INT NOT NULL DEFAULT 0,
            prepared_qty INT NULL,
            date_needed DATE NULL,
            branch_note VARCHAR(500) NULL,
            attachment_path VARCHAR(500) NULL,
            attachment_name VARCHAR(255) NULL,
            attachment_type VARCHAR(120) NULL,
            attachment_size BIGINT NULL,
            stock_note VARCHAR(500) NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'NEW',
            requested_by INT NULL,
            requested_by_email VARCHAR(190) NULL,
            requested_by_name VARCHAR(190) NULL,
            stock_action_by INT NULL,
            stock_action_email VARCHAR(190) NULL,
            prepared_at DATETIME NULL,
            pouch_id INT NULL,
            pouch_code VARCHAR(80) NULL,
            received_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_barcode_request_no (request_no),
            KEY idx_barcode_branch_status (branch,status),
            KEY idx_barcode_status (status),
            KEY idx_barcode_pouch (pouch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if(!mysqli_query($conn,$sql))throw new RuntimeException('Unable to initialize Barcode Requests: '.mysqli_error($conn));
        $logSql="CREATE TABLE IF NOT EXISTS barcode_request_logs (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            action VARCHAR(80) NOT NULL,
            from_status VARCHAR(30) NULL,
            to_status VARCHAR(30) NULL,
            details TEXT NULL,
            actor_user_id INT NULL,
            actor_email VARCHAR(190) NULL,
            actor_name VARCHAR(190) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_barcode_log_request (request_id),
            CONSTRAINT fk_barcode_log_request FOREIGN KEY (request_id) REFERENCES barcode_requests(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        if(!mysqli_query($conn,$logSql))throw new RuntimeException('Unable to initialize Barcode Request history: '.mysqli_error($conn));
        if(barcode_table_exists($conn,'barcode_requests')){
            $barcodeColumns=[
                'attachment_path'=>"VARCHAR(500) NULL AFTER branch_note",
                'attachment_name'=>"VARCHAR(255) NULL AFTER attachment_path",
                'attachment_type'=>"VARCHAR(120) NULL AFTER attachment_name",
                'attachment_size'=>"BIGINT NULL AFTER attachment_type",
            ];
            foreach($barcodeColumns as $column=>$definition){
                if(!barcode_column_exists($conn,'barcode_requests',$column)){
                    if(!mysqli_query($conn,"ALTER TABLE barcode_requests ADD `{$column}` {$definition}"))throw new RuntimeException('Unable to add Barcode Request attachment support.');
                }
            }
        }
        if(barcode_table_exists($conn,'pouch_items')){
            if(!barcode_column_exists($conn,'pouch_items','barcode_request_id')){
                if(!mysqli_query($conn,"ALTER TABLE pouch_items ADD barcode_request_id INT NULL AFTER stock_request_item_id"))throw new RuntimeException('Unable to add Barcode Request pouch linkage.');
            }
            if(barcode_column_exists($conn,'pouch_items','source_type')){
                @mysqli_query($conn,"UPDATE pouch_items SET source_type='BARCODE_REQUEST' WHERE COALESCE(barcode_request_id,0)>0");
            }
            @mysqli_query($conn,"ALTER TABLE pouch_items ADD UNIQUE KEY uniq_pouch_barcode_request (barcode_request_id)");
        }
        $done=true;return true;
    }
}
if (!function_exists('barcode_status_label')) {
    function barcode_status_label($status){
        $map=['NEW'=>'New','PREPARING'=>'Preparing','READY'=>'Ready','IN_POUCH'=>'Ready for Dispatch','IN_TRANSIT'=>'Released','RECEIVED'=>'Received','CANCELLED'=>'Cancelled'];
        $status=strtoupper(trim((string)$status));return $map[$status]??ucwords(strtolower(str_replace('_',' ',$status)));
    }
}
if (!function_exists('barcode_status_class')) {
    function barcode_status_class($status){
        $status=strtoupper(trim((string)$status));
        if(in_array($status,['RECEIVED'],true))return 'green';
        if(in_array($status,['CANCELLED'],true))return 'red';
        if(in_array($status,['PREPARING','READY','IN_POUCH'],true))return 'orange';
        return 'blue';
    }
}
if (!function_exists('barcode_generate_no')) {
    function barcode_generate_no($conn){
        for($i=0;$i<50;$i++){
            $no='BAR-'.date('Ymd').'-'.str_pad((string)random_int(1,9999),4,'0',STR_PAD_LEFT);
            $stmt=mysqli_prepare($conn,"SELECT id FROM barcode_requests WHERE request_no=? LIMIT 1");
            if(!$stmt)break;mysqli_stmt_bind_param($stmt,'s',$no);mysqli_stmt_execute($stmt);$r=mysqli_stmt_get_result($stmt);$exists=$r&&mysqli_fetch_assoc($r);mysqli_stmt_close($stmt);if(!$exists)return $no;
        }
        throw new RuntimeException('Unable to generate Barcode Request number.');
    }
}
if (!function_exists('barcode_log')) {
    function barcode_log($conn,$requestId,$action,$from,$to,$details=''){
        $uid=(int)($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$name=(string)($_SESSION['full_name']??'');
        $stmt=mysqli_prepare($conn,"INSERT INTO barcode_request_logs (request_id,action,from_status,to_status,details,actor_user_id,actor_email,actor_name) VALUES (?,?,?,?,NULLIF(?,''),?,?,?)");
        if(!$stmt)return false;mysqli_stmt_bind_param($stmt,'issssiss',$requestId,$action,$from,$to,$details,$uid,$email,$name);$ok=mysqli_stmt_execute($stmt);mysqli_stmt_close($stmt);return $ok;
    }
}
if (!function_exists('barcode_get')) {
    function barcode_get($conn,$id,$forUpdate=false){
        $sql="SELECT * FROM barcode_requests WHERE id=? LIMIT 1".($forUpdate?' FOR UPDATE':'');$stmt=mysqli_prepare($conn,$sql);if(!$stmt)return null;$id=(int)$id;mysqli_stmt_bind_param($stmt,'i',$id);mysqli_stmt_execute($stmt);$r=mysqli_stmt_get_result($stmt);$row=$r?mysqli_fetch_assoc($r):null;mysqli_stmt_close($stmt);return $row?:null;
    }
}
if (!function_exists('barcode_logs')) {
    function barcode_logs($conn,$id){$stmt=mysqli_prepare($conn,"SELECT * FROM barcode_request_logs WHERE request_id=? ORDER BY id DESC LIMIT 60");if(!$stmt)return[];$id=(int)$id;mysqli_stmt_bind_param($stmt,'i',$id);mysqli_stmt_execute($stmt);$r=mysqli_stmt_get_result($stmt);$rows=[];while($r&&($row=mysqli_fetch_assoc($r)))$rows[]=$row;mysqli_stmt_close($stmt);return $rows;}
}
if (!function_exists('barcode_save_attachment')) {
    function barcode_save_attachment($file,$requestNo){
        if(!is_array($file)||trim((string)($file['name']??''))===''||intval($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE){
            throw new InvalidArgumentException('Attachment is required for a Barcode Request.');
        }
        $info=ordesk_validate_uploaded_file(
            (string)($file['tmp_name']??''),
            (string)($file['name']??''),
            (int)($file['size']??0),
            (int)($file['error']??UPLOAD_ERR_NO_FILE),
            'Barcode Request attachment'
        );
        if(!$info)throw new InvalidArgumentException('Attachment is required for a Barcode Request.');
        if(!in_array(strtolower((string)$info['extension']),['jpg','jpeg','png','webp','pdf'],true)){
            throw new InvalidArgumentException('Barcode Request attachment must be a JPG, PNG, WEBP, or PDF file.');
        }
        $uploadDir=dirname(__DIR__).DIRECTORY_SEPARATOR.'uploads'.DIRECTORY_SEPARATOR.'barcode_requests';
        ordesk_ensure_upload_dir($uploadDir);
        $safeRequest=preg_replace('/[^A-Za-z0-9_-]/','_',trim((string)$requestNo));
        if($safeRequest==='')$safeRequest='BARCODE';
        $storedName=$safeRequest.'_'.date('Ymd_His').'_'.bin2hex(random_bytes(5)).'.'.strtolower((string)$info['extension']);
        $targetPath=$uploadDir.DIRECTORY_SEPARATOR.$storedName;
        if(!move_uploaded_file((string)$file['tmp_name'],$targetPath))throw new RuntimeException('Failed to save Barcode Request attachment.');
        return [
            'path'=>'uploads/barcode_requests/'.$storedName,
            'name'=>(string)$info['original_name'],
            'type'=>(string)$info['mime'],
            'size'=>(int)$info['size'],
            'disk_path'=>$targetPath,
        ];
    }
}
if (!function_exists('barcode_format_file_size')) {
    function barcode_format_file_size($bytes){
        $bytes=(int)$bytes;if($bytes<=0)return '';
        if($bytes>=1048576)return rtrim(rtrim(number_format($bytes/1048576,1,'.',''),'0'),'.').' MB';
        if($bytes>=1024)return rtrim(rtrim(number_format($bytes/1024,1,'.',''),'0'),'.').' KB';
        return $bytes.' B';
    }
}
if (!function_exists('barcode_create')) {
    function barcode_create($conn,$branch,$type,$ref,$label,$qty,$dateNeeded,$note='',$attachmentFile=null){
        $branch=strtoupper(trim((string)$branch));$type=strtoupper(trim((string)$type));$ref=trim((string)$ref);$label=trim((string)$label);$note=trim((string)$note);$dateNeeded=trim((string)$dateNeeded);
        if($branch==='')throw new InvalidArgumentException('Branch is missing from your account.');
        if(!in_array($type,['ITEM','JOB','OTHER'],true))throw new InvalidArgumentException('Select what the barcode is for.');
        if($label==='')throw new InvalidArgumentException('Enter the item, job, or purpose for this Barcode Request.');
        if((function_exists('mb_strlen')?mb_strlen($label):strlen($label))>190)throw new InvalidArgumentException('Barcode description is too long.');
        if(!is_numeric((string)$qty)||intval($qty)<=0||intval($qty)!=(float)$qty)throw new InvalidArgumentException('Quantity must be a whole number greater than zero.');
        $qty=(int)$qty;if($qty>100000)throw new InvalidArgumentException('Quantity is too large.');
        if($dateNeeded!==''){$dt=DateTime::createFromFormat('Y-m-d',$dateNeeded);if(!$dt||$dt->format('Y-m-d')!==$dateNeeded)throw new InvalidArgumentException('Enter a valid Date Needed.');}
        if((function_exists('mb_strlen')?mb_strlen($note):strlen($note))>500)throw new InvalidArgumentException('Note is too long.');
        $no=barcode_generate_no($conn);$uid=(int)($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$name=(string)($_SESSION['full_name']??'');
        $attachment=barcode_save_attachment($attachmentFile,$no);
        mysqli_begin_transaction($conn);
        try{
            $stmt=mysqli_prepare($conn,"INSERT INTO barcode_requests (request_no,branch,barcode_for_type,barcode_for_ref,barcode_for_label,requested_qty,date_needed,branch_note,attachment_path,attachment_name,attachment_type,attachment_size,status,requested_by,requested_by_email,requested_by_name) VALUES (?,?,?,NULLIF(?,''),?,?,NULLIF(?,''),NULLIF(?,''),?,?,?,?,'NEW',?,?,?)");
            if(!$stmt)throw new RuntimeException('Unable to prepare Barcode Request.');
            $attachmentPath=(string)$attachment['path'];$attachmentName=(string)$attachment['name'];$attachmentType=(string)$attachment['type'];$attachmentSize=(int)$attachment['size'];
            mysqli_stmt_bind_param($stmt,'sssssisssssiiss', $no,$branch,$type,$ref,$label,$qty,$dateNeeded,$note,$attachmentPath,$attachmentName,$attachmentType,$attachmentSize,$uid,$email,$name);
            if(!mysqli_stmt_execute($stmt))throw new RuntimeException('Unable to save Barcode Request: '.mysqli_stmt_error($stmt));$id=mysqli_insert_id($conn);mysqli_stmt_close($stmt);
            barcode_log($conn,$id,'REQUEST_CREATED','','NEW','Barcode Request submitted to Stock Control. Attachment: '.$attachmentName);mysqli_commit($conn);return ['id'=>$id,'request_no'=>$no];
        }catch(Throwable $e){
            mysqli_rollback($conn);
            if(!empty($attachment['disk_path'])&&is_file($attachment['disk_path']))@unlink($attachment['disk_path']);
            throw $e;
        }
    }
}
if (!function_exists('barcode_start_preparing')) {
    function barcode_start_preparing($conn,$id,$note=''){
        $id=(int)$id;$note=trim((string)$note);$r=barcode_get($conn,$id,true);if(!$r||$r['status']!=='NEW')throw new RuntimeException('This Barcode Request is no longer new.');
        $uid=(int)($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$stmt=mysqli_prepare($conn,"UPDATE barcode_requests SET status='PREPARING',stock_action_by=?,stock_action_email=?,stock_note=COALESCE(NULLIF(?,''),stock_note) WHERE id=? AND status='NEW'");mysqli_stmt_bind_param($stmt,'issi',$uid,$email,$note,$id);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new RuntimeException('Unable to start preparing this Barcode Request.');mysqli_stmt_close($stmt);barcode_log($conn,$id,'PREPARING_STARTED','NEW','PREPARING',$note);return true;
    }
}
if (!function_exists('barcode_mark_ready')) {
    function barcode_mark_ready($conn,$id,$preparedQty,$note=''){
        $id=(int)$id;$note=trim((string)$note);$r=barcode_get($conn,$id,true);if(!$r||$r['status']!=='PREPARING')throw new RuntimeException('This Barcode Request is not in Preparing status.');
        if(!is_numeric((string)$preparedQty)||intval($preparedQty)<=0||intval($preparedQty)!=(float)$preparedQty)throw new InvalidArgumentException('Prepared Quantity must be a whole number greater than zero.');
        $preparedQty=(int)$preparedQty;if($preparedQty>(int)$r['requested_qty'])throw new InvalidArgumentException('Prepared Quantity cannot exceed Requested Quantity.');
        $uid=(int)($_SESSION['user_id']??0);$email=(string)($_SESSION['email']??'');$stmt=mysqli_prepare($conn,"UPDATE barcode_requests SET status='READY',prepared_qty=?,stock_action_by=?,stock_action_email=?,stock_note=NULLIF(?,''),prepared_at=NOW() WHERE id=? AND status='PREPARING'");mysqli_stmt_bind_param($stmt,'iissi',$preparedQty,$uid,$email,$note,$id);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new RuntimeException('Unable to mark this Barcode Request ready.');mysqli_stmt_close($stmt);barcode_log($conn,$id,'MARKED_READY','PREPARING','READY','Prepared '.$preparedQty.' barcode'.($preparedQty===1?'':'s').($note!==''?' • '.$note:''));return true;
    }
}
if (!function_exists('barcode_prepare_draft_pouch')) {
    function barcode_prepare_draft_pouch($conn,$requestId){
        barcode_ensure_schema($conn);
        if(!barcode_table_exists($conn,'pouches')||!barcode_table_exists($conn,'pouch_items'))throw new RuntimeException('Pouch Delivery tables are unavailable.');
        $r=barcode_get($conn,$requestId,true);if(!$r||!in_array((string)$r['status'],['READY','IN_POUCH'],true))throw new RuntimeException('Barcode Request is not ready to add to a pouch.');
        $branch=strtoupper(trim((string)$r['branch']));if($branch==='')throw new RuntimeException('Barcode Request branch is missing.');$prepared=(int)($r['prepared_qty']??0);if($prepared<=0)throw new RuntimeException('Prepared Quantity is missing.');
        $uid=(int)($_SESSION['user_id']??0);$pouch=null;
        if((int)($r['pouch_id']??0)>0){$stmt=mysqli_prepare($conn,"SELECT * FROM pouches WHERE id=? AND source_branch='SM' AND current_branch='SM' AND status='DRAFT' AND request_linked=1 LIMIT 1 FOR UPDATE");mysqli_stmt_bind_param($stmt,'i',$r['pouch_id']);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$pouch=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);if($pouch&&strtoupper(trim((string)$pouch['target_branch']))!==$branch)throw new RuntimeException('Linked Draft Pouch destination does not match the Barcode Request branch.');}
        if(!$pouch){$stmt=mysqli_prepare($conn,"SELECT * FROM pouches WHERE source_branch='SM' AND current_branch='SM' AND target_branch=? AND status='DRAFT' AND request_linked=1 ORDER BY id DESC LIMIT 1 FOR UPDATE");if($stmt){mysqli_stmt_bind_param($stmt,'s',$branch);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$pouch=$res?mysqli_fetch_assoc($res):null;mysqli_stmt_close($stmt);}}
        if(!$pouch){if(!function_exists('stockreq_generate_pouch_code'))throw new RuntimeException('Pouch code generator is unavailable.');$code=stockreq_generate_pouch_code($conn);$notes='Request-linked Draft Pouch for '.$branch.'. Includes Barcode Request '.$r['request_no'].'.';$stmt=mysqli_prepare($conn,"INSERT INTO pouches (pouch_code,status,current_branch,source_branch,target_branch,request_linked,created_by,updated_by,notes) VALUES (?,'DRAFT','SM','SM',?,1,?,?,?)");if(!$stmt)throw new RuntimeException('Unable to prepare Draft Pouch.');mysqli_stmt_bind_param($stmt,'ssiis',$code,$branch,$uid,$uid,$notes);if(!mysqli_stmt_execute($stmt))throw new RuntimeException('Unable to create Draft Pouch: '.mysqli_stmt_error($stmt));$pid=mysqli_insert_id($conn);mysqli_stmt_close($stmt);$pouch=['id'=>$pid,'pouch_code'=>$code,'target_branch'=>$branch];}
        $pouchId=(int)$pouch['id'];$pouchCode=(string)$pouch['pouch_code'];
        $category='Barcode Request '.$r['request_no'].' • '.ucfirst(strtolower((string)$r['barcode_for_type']));$itemName=(string)$r['barcode_for_label'];
        $find=mysqli_prepare($conn,"SELECT id FROM pouch_items WHERE barcode_request_id=? LIMIT 1 FOR UPDATE");mysqli_stmt_bind_param($find,'i',$requestId);mysqli_stmt_execute($find);$fr=mysqli_stmt_get_result($find);$existing=$fr?mysqli_fetch_assoc($fr):null;mysqli_stmt_close($find);
        if($existing){$itemId=(int)$existing['id'];$stmt=mysqli_prepare($conn,"UPDATE pouch_items SET pouch_id=?,pouch_code=?,source_branch='SM',item_code=?,category=?,quantity=?,unit_label='PCS',is_pasabay=0,source_type='BARCODE_REQUEST',added_by=? WHERE id=?");mysqli_stmt_bind_param($stmt,'isssiii',$pouchId,$pouchCode,$itemName,$category,$prepared,$uid,$itemId);}
        else{$stmt=mysqli_prepare($conn,"INSERT INTO pouch_items (pouch_id,barcode_request_id,pouch_code,source_branch,item_code,category,quantity,unit_label,is_pasabay,source_type,added_by) VALUES (?,? ,?,'SM',?,?,?,'PCS',0,'BARCODE_REQUEST',?)");mysqli_stmt_bind_param($stmt,'iisssii',$pouchId,$requestId,$pouchCode,$itemName,$category,$prepared,$uid);}
        if(!$stmt||!mysqli_stmt_execute($stmt))throw new RuntimeException('Unable to add Barcode Request to Draft Pouch: '.($stmt?mysqli_stmt_error($stmt):mysqli_error($conn)));mysqli_stmt_close($stmt);
        $update=mysqli_prepare($conn,"UPDATE barcode_requests SET status='IN_POUCH',pouch_id=?,pouch_code=?,updated_at=NOW() WHERE id=? AND status IN ('READY','IN_POUCH')");mysqli_stmt_bind_param($update,'isi',$pouchId,$pouchCode,$requestId);if(!mysqli_stmt_execute($update))throw new RuntimeException('Unable to link Barcode Request to Draft Pouch.');mysqli_stmt_close($update);
        $touch=mysqli_prepare($conn,"UPDATE pouches SET request_linked=1,updated_by=?,updated_at=NOW() WHERE id=? AND status='DRAFT'");if($touch){mysqli_stmt_bind_param($touch,'ii',$uid,$pouchId);mysqli_stmt_execute($touch);mysqli_stmt_close($touch);}
        barcode_log($conn,$requestId,'DRAFT_POUCH_LINKED',$r['status'],'IN_POUCH','Added to Draft Pouch '.$pouchCode.'. Barcode is non-inventory and will not deduct stock.');
        return ['id'=>$pouchId,'pouch_code'=>$pouchCode,'branch'=>$branch,'reused'=>!empty($pouch['created_at'])];
    }
}
if (!function_exists('barcode_sync_pouch_status')) {
    function barcode_sync_pouch_status($conn,$pouchId,$toStatus,$details=''){
        if(!barcode_table_exists($conn,'barcode_requests'))return 0;$pouchId=(int)$pouchId;$toStatus=strtoupper(trim((string)$toStatus));$target=$toStatus==='COMPLETED'?'RECEIVED':$toStatus;if(!in_array($target,['IN_TRANSIT','RECEIVED'],true))return 0;
        $stmt=mysqli_prepare($conn,"SELECT id,status FROM barcode_requests WHERE pouch_id=?");if(!$stmt)return 0;mysqli_stmt_bind_param($stmt,'i',$pouchId);mysqli_stmt_execute($stmt);$res=mysqli_stmt_get_result($stmt);$rows=[];while($res&&($r=mysqli_fetch_assoc($res)))$rows[]=$r;mysqli_stmt_close($stmt);$count=0;
        foreach($rows as$r){$from=(string)$r['status'];if($target==='IN_TRANSIT'&&!in_array($from,['IN_POUCH','IN_TRANSIT'],true))continue;if($target==='RECEIVED'&&!in_array($from,['IN_POUCH','IN_TRANSIT','RECEIVED'],true))continue;$id=(int)$r['id'];$extra=$target==='RECEIVED'?',received_at=NOW()':'';$st=mysqli_prepare($conn,"UPDATE barcode_requests SET status=?{$extra} WHERE id=?");mysqli_stmt_bind_param($st,'si',$target,$id);if(mysqli_stmt_execute($st)){barcode_log($conn,$id,'POUCH_SYNC',$from,$target,$details);$count++;}mysqli_stmt_close($st);}return $count;
    }
}
if (!function_exists('barcode_cancel')) {
    function barcode_cancel($conn,$id,$branch,$isAdmin=false){$r=barcode_get($conn,$id,true);if(!$r)throw new RuntimeException('Barcode Request not found.');if(!$isAdmin&&(strtoupper((string)$r['branch'])!==strtoupper((string)$branch)))throw new RuntimeException('You cannot cancel this Barcode Request.');if($r['status']!=='NEW')throw new RuntimeException('Only a new Barcode Request can be cancelled.');$stmt=mysqli_prepare($conn,"UPDATE barcode_requests SET status='CANCELLED',cancelled_at=NOW() WHERE id=? AND status='NEW'");mysqli_stmt_bind_param($stmt,'i',$id);if(!mysqli_stmt_execute($stmt)||mysqli_stmt_affected_rows($stmt)!==1)throw new RuntimeException('Unable to cancel this Barcode Request.');mysqli_stmt_close($stmt);barcode_log($conn,$id,'REQUEST_CANCELLED','NEW','CANCELLED','Barcode Request cancelled by Branch.');return true;}
}
