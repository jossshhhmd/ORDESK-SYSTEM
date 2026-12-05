<?php
/* V2.1010: Certificate Requests (Branch -> Stock Control). Non-inventory; rides the request-linked Draft Pouch like Barcode Requests. */
require_once __DIR__.'/barcode_requests.php'; // barcode_table_exists/column_exists, barcode_uploaded_file_present, upload.php
require_once __DIR__.'/barcode_feedback.php'; // bfi_rows/bfi_write/bfi_begin/bfi_storage/bfi_can_view

require_once __DIR__.'/certificate_actions.php'; // certificate_action_where + CERTIFICATE_FEEDBACK_OVERDUE_DAYS
if (!defined('CERTIFICATE_SETUP_MESSAGE')) define('CERTIFICATE_SETUP_MESSAGE','Certificate Requests need administrator setup.');

function certificate_ready($conn) {
    // Not cached: Branch Receive and dispatch must see the real schema state.
    return barcode_table_exists($conn,'certificate_requests') && barcode_table_exists($conn,'certificate_request_logs')
        && barcode_table_exists($conn,'pouch_items') && barcode_column_exists($conn,'pouch_items','certificate_request_id');
}
function certificate_ensure_schema($conn) {
    if (certificate_ready($conn)) return true;
    // Tables come from the shipped migration (CREATE IF NOT EXISTS only, so importing it is always safe).
    $sql=@file_get_contents(dirname(__DIR__).'/migrations/V2_1010_certificate_requests.sql');
    if ($sql===false) throw new RuntimeException(CERTIFICATE_SETUP_MESSAGE);
    foreach (array_filter(array_map('trim',explode(';',preg_replace('/^--.*$/m','',$sql)))) as $q) {
        if (!mysqli_query($conn,$q)) { error_log('Certificate schema setup failed: '.mysqli_error($conn)); throw new RuntimeException(CERTIFICATE_SETUP_MESSAGE); }
    }
    // The pouch link is added here (guarded) because MySQL has no ADD COLUMN IF NOT EXISTS: a plain ALTER in the .sql fails on re-import.
    if (barcode_table_exists($conn,'pouch_items') && !barcode_column_exists($conn,'pouch_items','certificate_request_id')
        && !mysqli_query($conn,"ALTER TABLE pouch_items ADD COLUMN certificate_request_id INT NULL AFTER barcode_request_id, ADD UNIQUE KEY uniq_pouch_certificate_request (certificate_request_id)")) {
        error_log('Certificate pouch link setup failed: '.mysqli_error($conn)); throw new RuntimeException(CERTIFICATE_SETUP_MESSAGE);
    }
    return true;
}
function certificate_status_label($status) {
    $map=['NEW'=>'New','PREPARING'=>'Preparing','READY'=>'Done Printing','IN_POUCH'=>'Ready for Dispatch','IN_TRANSIT'=>'Released','RECEIVED'=>'Received','NEEDS_CORRECTION'=>'Needs Correction','CANCELLED'=>'Cancelled'];
    $status=strtoupper(trim((string)$status)); return $map[$status]??ucwords(strtolower(str_replace('_',' ',$status)));
}
function certificate_len($value) { return function_exists('mb_strlen')?mb_strlen((string)$value):strlen((string)$value); }
function certificate_codes($text) {
    $codes=[]; foreach (preg_split('/\R/',(string)$text) as $code) { $code=strtoupper(trim($code)); if ($code!=='') $codes[]=$code; }
    return $codes;
}
function certificate_validate_fields(array $in) {
    $f=[];
    foreach (['si_no'=>[50,'SI Number'],'client_name'=>[190,'Client Name'],'client_address'=>[190,'Client Address'],'client_mobile'=>[50,'Client Mobile']] as $key=>$rule) {
        $value=trim((string)($in[$key]??''));
        if ($value==='') throw new InvalidArgumentException('Enter the '.$rule[1].'.');
        if (certificate_len($value)>$rule[0]) throw new InvalidArgumentException($rule[1].' is too long.');
        $f[$key]=$value;
    }
    $date=trim((string)($in['purchase_date']??'')); $dt=DateTime::createFromFormat('!Y-m-d',$date);
    if (!$dt || $dt->format('Y-m-d')!==$date) throw new InvalidArgumentException('Enter a valid Purchase Date.');
    if ($date>date('Y-m-d')) throw new InvalidArgumentException('Purchase Date cannot be in the future.');
    $codes=certificate_codes($in['item_codes']??'');
    if (!$codes) throw new InvalidArgumentException('Enter at least one item code.');
    if (count($codes)>1000) throw new InvalidArgumentException('Enter at most 1000 item codes.');
    foreach ($codes as $code) if (certificate_len($code)>60) throw new InvalidArgumentException('An item code is too long (max 60 characters).');
    $note=trim((string)($in['branch_note']??''));
    if (certificate_len($note)>500) throw new InvalidArgumentException('Note to Stock Control is too long.');
    return $f+['purchase_date'=>$date,'item_codes'=>implode("\n",$codes),'code_count'=>count($codes),'branch_note'=>$note];
}
function certificate_generate_no($conn) {
    for ($i=0;$i<50;$i++) {
        $no='CR-'.date('Ymd').'-'.str_pad((string)random_int(1,9999),4,'0',STR_PAD_LEFT);
        if (!bfi_rows($conn,'SELECT id FROM certificate_requests WHERE request_no=? LIMIT 1','s',$no)) return $no;
    }
    throw new RuntimeException('Unable to generate Certificate Request number.');
}
function certificate_log($conn,$id,$action,$from,$to,$details='') {
    [$uid,$email,$name]=certificate_actor();
    if (bfi_write($conn,"INSERT INTO certificate_request_logs (request_id,action,from_status,to_status,details,actor_user_id,actor_email,actor_name) VALUES (?,?,?,?,NULLIF(?,''),?,?,?)",'issssiss',(int)$id,(string)$action,(string)$from,(string)$to,(string)$details,$uid,$email,$name)!==1) throw new RuntimeException('Unable to save Certificate Request history.');
    return true;
}
function certificate_get($conn,$id,$forUpdate=false) {
    return bfi_rows($conn,'SELECT * FROM certificate_requests WHERE id=? LIMIT 1'.($forUpdate?' FOR UPDATE':''),'i',(int)$id)[0]??null;
}
function certificate_logs($conn,$id) {
    return bfi_rows($conn,'SELECT * FROM certificate_request_logs WHERE request_id=? ORDER BY id DESC LIMIT 60','i',(int)$id);
}
function certificate_tx($conn,callable $fn,array $extraTables=[]) {
    if (!certificate_ready($conn)) throw new RuntimeException(CERTIFICATE_SETUP_MESSAGE);
    bfi_begin($conn,array_merge(['certificate_requests','certificate_request_logs'],$extraTables));
    try { $out=$fn(); if (!mysqli_commit($conn)) throw new RuntimeException('Unable to save. Please try again.'); return $out; }
    catch (Throwable $e) { mysqli_rollback($conn); throw $e; }
}
/* One locked status change + log. $branch=null skips the own-branch check (Stock Control/Admin). */
function certificate_move($conn,$id,array $from,$to,$action,$details,$branch=null,$set='',$types='',...$vals) {
    return certificate_tx($conn,function() use($conn,$id,$from,$to,$action,$details,$branch,$set,$types,$vals) {
        $r=certificate_get($conn,$id,true);
        if (!$r) throw new RuntimeException('Certificate Request not found.');
        if ($branch!==null && strtoupper(trim((string)$r['branch']))!==strtoupper(trim((string)$branch))) throw new RuntimeException('You cannot change this Certificate Request.');
        $cur=strtoupper((string)$r['status']);
        if (!in_array($cur,$from,true)) throw new RuntimeException('This Certificate Request is '.certificate_status_label($cur).' and cannot be changed this way. Refresh and try again.');
        $sql='UPDATE certificate_requests SET status=?'.($set!==''?','.$set:'').' WHERE id=? AND status=?';
        if (bfi_write($conn,$sql,'s'.$types.'is',...array_merge([$to],$vals,[(int)$id,$cur]))!==1) throw new RuntimeException('Certificate Request changed. Refresh and try again.');
        certificate_log($conn,$id,$action,$cur,$to,$details);
        return $r;
    });
}
function certificate_actor() { return [(int)($_SESSION['user_id']??0),(string)($_SESSION['email']??''),(string)($_SESSION['full_name']??'')]; }

function certificate_create($conn,$branch,array $in) {
    $branch=strtoupper(trim((string)$branch));
    if ($branch==='') throw new InvalidArgumentException('Branch is missing from your account.');
    $f=certificate_validate_fields($in);
    return certificate_tx($conn,function() use($conn,$branch,$f) {
        $no=certificate_generate_no($conn); [$uid,$email,$name]=certificate_actor();
        bfi_write($conn,"INSERT INTO certificate_requests (request_no,branch,si_no,client_name,client_address,client_mobile,purchase_date,item_codes,branch_note,status,requested_by,requested_by_email,requested_by_name) VALUES (?,?,?,?,?,?,?,?,NULLIF(?,''),'NEW',?,?,?)",'sssssssssiss',$no,$branch,$f['si_no'],$f['client_name'],$f['client_address'],$f['client_mobile'],$f['purchase_date'],$f['item_codes'],$f['branch_note'],$uid,$email,$name);
        $id=(int)mysqli_insert_id($conn);
        certificate_log($conn,$id,'REQUEST_CREATED','','NEW','Certificate Request submitted to Stock Control ('.$f['code_count'].' item code'.($f['code_count']===1?'':'s').').');
        return ['id'=>$id,'request_no'=>$no];
    });
}
function certificate_resubmit($conn,$id,$branch,array $in) {
    $f=certificate_validate_fields($in);
    certificate_move($conn,$id,['NEEDS_CORRECTION'],'NEW','CORRECTED_AND_RESUBMITTED','Certificate Request corrected and resubmitted to Stock Control using the same request number.',$branch,
        "si_no=?,client_name=?,client_address=?,client_mobile=?,purchase_date=?,item_codes=?,branch_note=NULLIF(?,''),stock_action_by=NULL,stock_action_email=NULL,prepared_at=NULL,resubmitted_at=NOW()",
        'sssssss',$f['si_no'],$f['client_name'],$f['client_address'],$f['client_mobile'],$f['purchase_date'],$f['item_codes'],$f['branch_note']);
    return true;
}
function certificate_cancel($conn,$id,$branch) {
    certificate_move($conn,$id,['NEW'],'CANCELLED','REQUEST_CANCELLED','Certificate Request cancelled by Branch.',$branch,'cancelled_at=NOW()');
    return true;
}
function certificate_stock_note($note) {
    $note=trim((string)$note);
    if (certificate_len($note)>500) throw new InvalidArgumentException('Note is too long.');
    return $note;
}
function certificate_start_preparing($conn,$id,$note='') {
    $note=certificate_stock_note($note); [$uid,$email]=certificate_actor();
    certificate_move($conn,$id,['NEW'],'PREPARING','PREPARING_STARTED',$note,null,"stock_action_by=?,stock_action_email=?,stock_note=COALESCE(NULLIF(?,''),stock_note)",'iss',$uid,$email,$note);
    return true;
}
function certificate_return_for_correction($conn,$id,$reason) {
    $reason=certificate_stock_note($reason);
    if ($reason==='') throw new InvalidArgumentException('Enter what the Branch needs to correct.');
    [$uid,,$name]=certificate_actor();
    certificate_move($conn,$id,['NEW','PREPARING'],'NEEDS_CORRECTION','RETURNED_FOR_CORRECTION',$reason,null,
        'correction_reason=?,correction_requested_by=?,correction_requested_name=?,correction_requested_at=NOW(),correction_count=correction_count+1,prepared_at=NULL','sis',$reason,$uid,$name);
    return true;
}
function certificate_mark_ready($conn,$id,$note='') {
    $note=certificate_stock_note($note); [$uid,$email]=certificate_actor();
    certificate_move($conn,$id,['PREPARING'],'READY','MARKED_READY','Done Printing'.($note!==''?' - '.$note:''),null,"stock_action_by=?,stock_action_email=?,stock_note=COALESCE(NULLIF(?,''),stock_note),prepared_at=NOW()",'iss',$uid,$email,$note);
    return true;
}

/* T2: add to the same request-linked Draft Pouch used by Stock/Barcode Requests (copy of barcode_prepare_draft_pouch). */
function certificate_prepare_draft_pouch($conn,$id) {
    if (!barcode_table_exists($conn,'pouches')) throw new RuntimeException('Pouch Delivery tables are unavailable.');
    return certificate_tx($conn,function() use($conn,$id) {
        $r=certificate_get($conn,$id,true);
        if (!$r || !in_array((string)$r['status'],['READY','IN_POUCH'],true)) throw new RuntimeException('Certificate Request is not ready to add to a pouch.');
        $branch=strtoupper(trim((string)$r['branch'])); if ($branch==='') throw new RuntimeException('Certificate Request branch is missing.');
        $qty=count(certificate_codes($r['item_codes'])); if ($qty<=0) throw new RuntimeException('Certificate Request has no item codes.');
        $uid=(int)($_SESSION['user_id']??0); $pouch=null;
        if ((int)($r['pouch_id']??0)>0) {
            $pouch=bfi_rows($conn,"SELECT * FROM pouches WHERE id=? AND source_branch='SM' AND current_branch='SM' AND status='DRAFT' AND request_linked=1 LIMIT 1 FOR UPDATE",'i',(int)$r['pouch_id'])[0]??null;
            if ($pouch && strtoupper(trim((string)$pouch['target_branch']))!==$branch) throw new RuntimeException('Linked Draft Pouch destination does not match the Certificate Request branch.');
        }
        if (!$pouch) $pouch=bfi_rows($conn,"SELECT * FROM pouches WHERE source_branch='SM' AND current_branch='SM' AND target_branch=? AND status='DRAFT' AND request_linked=1 ORDER BY id DESC LIMIT 1 FOR UPDATE",'s',$branch)[0]??null;
        if (!$pouch) {
            if (!function_exists('stockreq_generate_pouch_code')) throw new RuntimeException('Pouch code generator is unavailable.');
            $code=stockreq_generate_pouch_code($conn);
            bfi_write($conn,"INSERT INTO pouches (pouch_code,status,current_branch,source_branch,target_branch,request_linked,created_by,updated_by,notes) VALUES (?,'DRAFT','SM','SM',?,1,?,?,?)",'ssiis',$code,$branch,$uid,$uid,'Request-linked Draft Pouch for '.$branch.'. Includes Certificate Request '.$r['request_no'].'.');
            $pouch=['id'=>(int)mysqli_insert_id($conn),'pouch_code'=>$code];
        }
        $pouchId=(int)$pouch['id']; $pouchCode=(string)$pouch['pouch_code']; $no=(string)$r['request_no']; $category='Certificate Request '.$no;
        $existing=bfi_rows($conn,'SELECT id FROM pouch_items WHERE certificate_request_id=? LIMIT 1 FOR UPDATE','i',(int)$id)[0]??null;
        if ($existing) bfi_write($conn,"UPDATE pouch_items SET pouch_id=?,pouch_code=?,source_branch='SM',item_code=?,category=?,quantity=?,unit_label='PCS',is_pasabay=0,source_type='CERTIFICATE_REQUEST',added_by=? WHERE id=?",'isssiii',$pouchId,$pouchCode,$no,$category,$qty,$uid,(int)$existing['id']);
        else bfi_write($conn,"INSERT INTO pouch_items (pouch_id,certificate_request_id,pouch_code,source_branch,item_code,category,quantity,unit_label,is_pasabay,source_type,added_by) VALUES (?,?,?,'SM',?,?,?,'PCS',0,'CERTIFICATE_REQUEST',?)",'iisssii',$pouchId,(int)$id,$pouchCode,$no,$category,$qty,$uid);
        bfi_write($conn,"UPDATE certificate_requests SET status='IN_POUCH',pouch_id=?,pouch_code=? WHERE id=? AND status IN ('READY','IN_POUCH')",'isi',$pouchId,$pouchCode,(int)$id);
        bfi_write($conn,"UPDATE pouches SET request_linked=1,updated_by=?,updated_at=NOW() WHERE id=? AND status='DRAFT'",'ii',$uid,$pouchId);
        certificate_log($conn,$id,'DRAFT_POUCH_LINKED',$r['status'],'IN_POUCH','Added to Draft Pouch '.$pouchCode.'. Certificates are non-inventory and will not deduct stock.');
        return ['id'=>$pouchId,'pouch_code'=>$pouchCode,'branch'=>$branch];
    },['pouches','pouch_items']);
}
/* Runs INSIDE the caller's dispatch/receive transaction. Selects by the live pouch_items link only. */
function certificate_sync_pouch_status($conn,$pouchId,$toStatus,$details='') {
    if (!certificate_ready($conn)) return 0;
    $pouchId=(int)$pouchId; $target=strtoupper(trim((string)$toStatus));
    if ($target==='COMPLETED') $target='RECEIVED';
    if (!in_array($target,['IN_TRANSIT','RECEIVED'],true)) return 0;
    $rows=bfi_rows($conn,'SELECT cr.id,cr.branch,cr.status,cr.received_at FROM certificate_requests cr JOIN pouch_items pi ON pi.certificate_request_id=cr.id AND pi.pouch_id=? ORDER BY cr.id FOR UPDATE','i',$pouchId);
    if (!$rows) return 0;
    $receivedAt=null;
    if ($target==='RECEIVED') {
        $receipts=bfi_rows($conn,"SELECT pr.received_at,pr.receiver_branch,p.target_branch FROM pouch_receipts pr JOIN pouches p ON p.id=pr.pouch_id WHERE pr.pouch_id=? AND pr.receive_mode='BRANCH' AND (p.status='COMPLETED' OR (p.status='ARCHIVED' AND p.archived_status='COMPLETED')) ORDER BY pr.id",'i',$pouchId);
        if (count($receipts)!==1 || !$receipts[0]['received_at']) throw new RuntimeException('A unique destination Branch receipt is required before certificate synchronization.');
        $receivedAt=$receipts[0]['received_at'];
    }
    $count=0;
    foreach ($rows as $r) {
        $from=(string)$r['status'];
        if ($from===$target) {
            if ($target==='RECEIVED' && $r['received_at']===null) bfi_write($conn,'UPDATE certificate_requests SET received_at=? WHERE id=? AND received_at IS NULL','si',$receivedAt,(int)$r['id']);
            continue;
        }
        if ($from!==($target==='IN_TRANSIT'?'IN_POUCH':'IN_TRANSIT')) throw new RuntimeException('A linked Certificate Request is not ready for pouch synchronization.');
        if ($target==='RECEIVED') $changed=bfi_write($conn,'UPDATE certificate_requests SET status=?,received_at=COALESCE(received_at,?) WHERE id=? AND status=?','ssis',$target,$receivedAt,(int)$r['id'],$from);
        else $changed=bfi_write($conn,'UPDATE certificate_requests SET status=? WHERE id=? AND status=?','sis',$target,(int)$r['id'],$from);
        if ($changed!==1) throw new RuntimeException('Certificate Request changed. Refresh and try again.');
        certificate_log($conn,$r['id'],'POUCH_SYNC',$from,$target,$details); $count++;
    }
    return $count;
}
/* Runs INSIDE the caller's delete_pouch transaction, before pouch_items are deleted. */
function certificate_revert_draft_pouch($conn,$pouchId) {
    if (!certificate_ready($conn)) return 0;
    $rows=bfi_rows($conn,"SELECT id FROM certificate_requests WHERE pouch_id=? AND status='IN_POUCH' FOR UPDATE",'i',(int)$pouchId);
    foreach ($rows as $r) {
        bfi_write($conn,"UPDATE certificate_requests SET status='READY',pouch_id=NULL,pouch_code=NULL WHERE id=? AND status='IN_POUCH'",'i',(int)$r['id']);
        certificate_log($conn,$r['id'],'DRAFT_POUCH_REMOVED','IN_POUCH','READY','Draft Pouch was deleted. Certificate Request is Done Printing again and can be added to a pouch.');
    }
    return count($rows);
}

/* T5: feedback photo, outside the web root (sibling of the barcode feedback folder). */
function certificate_storage_dir() {
    $dir=dirname(bfi_storage()).'/certificate_feedback';
    if (!is_dir($dir) && !@mkdir($dir,0750,true) && !is_dir($dir)) throw new RuntimeException('Photo storage is unavailable. Contact your administrator.');
    if (!is_file($dir.'/.htaccess') && file_put_contents($dir.'/.htaccess',"Require all denied\n")===false) throw new RuntimeException('Photo storage is unavailable. Contact your administrator.');
    return $dir;
}
function certificate_submit_feedback($conn,$id,$branch,$file,$remark='') {
    $remark=trim((string)$remark);
    if (certificate_len($remark)>500) throw new InvalidArgumentException('Remark is too long.');
    if (!is_array($file) || is_array($file['name']??null) || !barcode_uploaded_file_present($file)) throw new InvalidArgumentException('Attach exactly one feedback photo.');
    $info=ordesk_validate_uploaded_file((string)($file['tmp_name']??''),(string)($file['name']??''),(int)($file['size']??0),(int)($file['error']??UPLOAD_ERR_NO_FILE),'Feedback photo');
    $ext=strtolower((string)($info['extension']??''));
    if (!$info || !in_array($ext,['jpg','jpeg','png','webp'],true)) throw new InvalidArgumentException('Feedback photo must be a JPG, PNG, or WEBP file.');
    $r=certificate_ready($conn)?certificate_get($conn,$id):null;
    if (!$r || strtoupper(trim((string)$r['branch']))!==strtoupper(trim((string)$branch))) throw new RuntimeException('Certificate Request not found.');
    if (strtoupper((string)$r['status'])!=='RECEIVED') throw new RuntimeException('Feedback can be submitted only after the certificate is received.');
    if ($r['feedback_at']!==null) throw new RuntimeException('Feedback was already submitted.');
    $stored=bin2hex(random_bytes(24)).'.'.$ext; $path=certificate_storage_dir().'/'.$stored;
    if (!move_uploaded_file((string)$file['tmp_name'],$path)) throw new RuntimeException('Failed to save the feedback photo.');
    try {
        certificate_tx($conn,function() use($conn,$id,$remark,$stored,$info) {
            [$uid,,$name]=certificate_actor();
            if (bfi_write($conn,"UPDATE certificate_requests SET feedback_note=NULLIF(?,''),feedback_file_stored=?,feedback_file_name=?,feedback_file_mime=?,feedback_file_bytes=?,feedback_at=NOW(),feedback_by=?,feedback_by_name=? WHERE id=? AND status='RECEIVED' AND feedback_at IS NULL",'ssssiisi',$remark,$stored,(string)$info['original_name'],(string)$info['mime'],(int)$info['size'],$uid,$name,(int)$id)!==1) throw new RuntimeException('Feedback was already submitted.');
            certificate_log($conn,$id,'FEEDBACK_SUBMITTED','RECEIVED','RECEIVED','Branch submitted certificate feedback photo.'.($remark!==''?' Remark added.':''));
        });
    } catch (Throwable $e) { @unlink($path); throw $e; }
    return true;
}

/* Lists/counts. $branch=null = all branches (Stock Control/Admin); Branch callers pass ordesk_current_branch(). */
function certificate_list($conn,$branch=null,$status='',$search='',$limit=200) {
    if (!certificate_ready($conn)) return [];
    $where=['1=1']; $types=''; $vals=[]; $status=strtoupper(trim((string)$status)); $search=trim((string)$search);
    if ($branch!==null) { $where[]='branch=?'; $types.='s'; $vals[]=strtoupper(trim((string)$branch)); }
    if ($status==='NO_FEEDBACK') $where[]="status='RECEIVED' AND feedback_at IS NULL";
    elseif ($status==='ACTION') $where[]=certificate_action_where($branch===null);
    elseif ($status!=='') { $where[]='status=?'; $types.='s'; $vals[]=$status; }
    if ($search!=='') { $where[]='(request_no LIKE ? OR si_no LIKE ? OR client_name LIKE ? OR item_codes LIKE ?)'; $like='%'.addcslashes($search,'%_\\').'%'; $types.='ssss'; array_push($vals,$like,$like,$like,$like); }
    $order=$status==='NO_FEEDBACK'?'received_at ASC,id ASC':'created_at DESC,id DESC';
    return bfi_rows($conn,"SELECT *,CASE WHEN status='RECEIVED' AND feedback_at IS NULL AND received_at IS NOT NULL THEN DATEDIFF(CURDATE(),received_at) END AS days_without_feedback FROM certificate_requests WHERE ".implode(' AND ',$where)." ORDER BY {$order} LIMIT ".max(1,min(500,(int)$limit)),$types,...$vals);
}
function certificate_counts($conn,$branch=null) {
    $keys=['ALL','NEW','PREPARING','READY','IN_POUCH','IN_TRANSIT','RECEIVED','NEEDS_CORRECTION','CANCELLED','NO_FEEDBACK','OVERDUE','ACTION'];
    $out=array_fill_keys($keys,0);
    if (!certificate_ready($conn)) return $out;
    $sql="SELECT status,COUNT(*) AS n,SUM(status='RECEIVED' AND feedback_at IS NULL) AS nf,SUM(status='RECEIVED' AND feedback_at IS NULL AND received_at IS NOT NULL AND DATEDIFF(CURDATE(),received_at)>=?) AS od FROM certificate_requests".($branch!==null?' WHERE branch=?':'').' GROUP BY status';
    $rows=$branch!==null?bfi_rows($conn,$sql,'is',CERTIFICATE_FEEDBACK_OVERDUE_DAYS,strtoupper(trim((string)$branch))):bfi_rows($conn,$sql,'i',CERTIFICATE_FEEDBACK_OVERDUE_DAYS);
    foreach ($rows as $r) { $out[$r['status']]=(int)$r['n']; $out['ALL']+=(int)$r['n']; $out['NO_FEEDBACK']+=(int)$r['nf']; $out['OVERDUE']+=(int)$r['od']; }
    $out['ACTION']=$branch!==null?$out['NEEDS_CORRECTION']+$out['NO_FEEDBACK']:$out['NEW']+$out['PREPARING']+$out['READY']+$out['OVERDUE'];
    return $out;
}
