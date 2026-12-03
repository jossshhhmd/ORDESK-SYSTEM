<?php
/* V2.699: compatible shared SQL, explicit unavailable reads and conservative evidence retention. */
/* V2.708: tolerate the pre-V2.698 barcode_requests.php caller so it can no longer block Branch Receive. */
if (!defined('ORDESK_BARCODE_FEEDBACK_BUILD')) define('ORDESK_BARCODE_FEEDBACK_BUILD','V2.708');
require_once __DIR__.'/upload.php';
require_once __DIR__.'/pouch_contents.php';

function bfi_query($conn, $sql, $types='', ...$values) {
    $stmt=null; $phase='prepare'; $read=(bool)preg_match('/^\s*(SELECT|SHOW)\b/i',$sql);
    try {
        $stmt=mysqli_prepare($conn,$sql);
        if (!$stmt) throw new RuntimeException();
        $phase='bind';
        if (strlen($types)!==count($values) || strlen($types)!==mysqli_stmt_param_count($stmt) || ($types!=='' && !preg_match('/^[idsb]+$/D',$types))) throw new RuntimeException('Parameter count/type mismatch');
        if ($types!=='' && !mysqli_stmt_bind_param($stmt,$types,...$values)) throw new RuntimeException();
        $phase='execute';
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException();
        return $stmt;
    } catch (Throwable $e) {
        $code=$stmt?mysqli_stmt_errno($stmt):mysqli_errno($conn);
        bfi_log_db($conn,$stmt,$sql,($read?'read':'write').'/'.$phase,$e);
        if ($stmt) mysqli_stmt_close($stmt);
        throw new RuntimeException($read?'Required information could not be read. Please try again later.':'Unable to save this change. Please try again or contact your administrator.',(int)$code);
    }
}
function bfi_log_db($conn,$stmt,$sql,$phase,$error=null) {
    $code=$stmt?mysqli_stmt_errno($stmt):mysqli_errno($conn);
    $state=$stmt?mysqli_stmt_sqlstate($stmt):mysqli_sqlstate($conn);
    $message=$stmt?mysqli_stmt_error($stmt):mysqli_error($conn);
    if ($message==='' && $error) $message=$error->getMessage();
    // Values, SQL and stack traces never enter the diagnostic record or ordinary UI.
    $message=preg_replace("/'(?:[^'\\\\]|\\\\.)*'/s","'<redacted>'",(string)$message);
    $message=preg_replace('/[\r\n\x00-\x1f]+/',' ',substr($message,0,700));
    $caller=''; foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,8) as $frame) {
        if(isset($frame['function']) && !in_array($frame['function'],['bfi_log_db','bfi_query','bfi_rows','bfi_write'],true)) { $caller=$frame['function']; break; }
    }
    error_log('BarcodeFeedback '.json_encode(['phase'=>$phase,'errno'=>$code,'sqlstate'=>$state,'query'=>substr(hash('sha256',$sql),0,16),'caller'=>$caller,'error'=>$message],JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE));
}
function bfi_rows($conn, $sql, $types='', ...$values) {
    $stmt=bfi_query($conn,$sql,$types,...$values);
    try {
        $result=mysqli_stmt_get_result($stmt);
        if(!$result) throw new RuntimeException('Result unavailable');
        return mysqli_fetch_all($result,MYSQLI_ASSOC);
    } catch(Throwable $e) {
        bfi_log_db($conn,$stmt,$sql,'read/result',$e);
        throw new RuntimeException('Installation feedback could not be read. Please try again later.');
    } finally { mysqli_stmt_close($stmt); }
}
function bfi_write($conn, $sql, $types='', ...$values) {
    $stmt=bfi_query($conn,$sql,$types,...$values); $count=mysqli_stmt_affected_rows($stmt); mysqli_stmt_close($stmt); return $count;
}
function bfi_begin($conn,$tables) {
    // Fail before writes if an older hosting table cannot participate in rollback.
    static $checked=[];
    $needed=array_values(array_diff($tables,array_keys($checked)));
    if($needed) {
        $marks=implode(',',array_fill(0,count($needed),'?'));
        $rows=bfi_rows($conn,'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.$marks.')',str_repeat('s',count($needed)),...$needed);
        $engines=[]; foreach($rows as $r) $engines[$r['TABLE_NAME']]=strtoupper((string)$r['ENGINE']);
        foreach($needed as $table) {
            if(($engines[$table]??'')!=='INNODB') throw new RuntimeException('This workflow needs administrator setup before saving. Please contact your administrator.');
            $checked[$table]=true;
        }
    }
    if(!mysqli_begin_transaction($conn)) throw new RuntimeException('Unable to start save. Please try again.');
}
function bfi_ready($conn) {
    static $ready=null;
    if ($ready!==null) return $ready;
    try {
        $columns=[
            'barcode_feedback_activation'=>'id,receipt_floor,activated_at',
            'barcode_feedback'=>'request_id,pouch_id,receipt_id,branch,sent_qty,verified_qty,status,version,latest_submission_id,created_at,updated_at',
            'barcode_feedback_submissions'=>'id,request_id,installed_qty,remarks,idempotency_key,actor_user_id,actor_name,actor_email,admin_actor_id,admin_actor_email,created_at',
            'barcode_feedback_photos'=>'id,submission_id,stored_name,original_name,mime,bytes,sha256',
            'barcode_feedback_reviews'=>'id,request_id,submission_id,decision,reason,verified_qty,idempotency_key,actor_user_id,actor_name,actor_email,admin_actor_id,admin_actor_email,created_at'
        ];
        foreach ($columns as $table=>$fields) {
            bfi_rows($conn,'SELECT '.$fields.' FROM '.$table.' LIMIT 0');
        }
        $engines=bfi_rows($conn,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews')");
        if(count($engines)!==5) return $ready=false;
        foreach($engines as $table) if(strtoupper((string)$table['ENGINE'])!=='INNODB') return $ready=false;
        $activation=bfi_rows($conn,'SELECT receipt_floor,activated_at FROM barcode_feedback_activation WHERE id=1')[0]??null;
        return $ready=$activation && (int)$activation['receipt_floor']>=0 && !empty($activation['activated_at']) && $activation['activated_at']!=='0000-00-00 00:00:00';
    } catch (Throwable $e) { error_log('Barcode feedback setup unavailable: '.$e->getMessage()); return $ready=false; }
}
function bfi_setup_message() {
    return 'Installation feedback is unavailable. Ask your administrator to complete or repair feedback setup. Your pouch receipt is already recorded.';
}
function bfi_tasks_readable($conn) {
    return bfi_task_state($conn)==='ready';
}
function bfi_tasks_absent($conn) {
    return bfi_task_state($conn)==='absent';
}
function bfi_task_state($conn) {
    static $states=[]; $key=spl_object_id($conn);
    if(isset($states[$key])) return $states[$key];
    try {
        bfi_rows($conn,'SELECT request_id,pouch_id,receipt_id,branch,sent_qty,verified_qty,status,version,latest_submission_id,created_at,updated_at FROM barcode_feedback LIMIT 0');
        return $states[$key]='ready';
    } catch(Throwable $e) {
        // Only the actual table-not-found error proves absence. Denial/partial schema is unknown.
        return $states[$key]=($e->getCode()===1146?'absent':'unavailable');
    }
}
function bfi_receipts_readable($conn) {
    static $readable=null;
    if($readable!==null) return $readable;
    try {
        foreach(['pouch_receipts'=>'id,pouch_id,receive_mode,received_at,receiver_branch,verification_note',
            'pouches'=>'id,target_branch,status,archived_status',
            'pouch_dispatch_items'=>'pouch_id,pouch_item_id,item_source,linked_request_no,quantity',
            'pouch_items'=>'id,pouch_id,barcode_request_id,quantity'] as $table=>$fields) bfi_rows($conn,'SELECT '.$fields.' FROM '.$table.' LIMIT 0');
        return $readable=true;
    } catch(Throwable $e) { return $readable=false; }
}
function bfi_sql_text($expression) {
    // Legacy dispatch snapshots use general_ci; requests use unicode_ci. No schema rewrite.
    return '(CONVERT('.$expression.' USING utf8mb4) COLLATE utf8mb4_unicode_ci)';
}
function bfi_unknown_sql() { return "CASE WHEN br.status='RECEIVED' THEN 'SETUP_PENDING' ELSE NULL END"; }
function bfi_labels() {
    return ['AWAITING_FEEDBACK'=>'Awaiting Feedback','FOR_REVIEW'=>'For Review','NEEDS_UPDATE'=>'Needs Update','PARTIALLY_INSTALLED'=>'Partially Installed','COMPLETED'=>'Completed'];
}
function bfi_label($status) { return (bfi_labels()+['LEGACY'=>'Legacy - Feedback Not Required','SETUP_PENDING'=>'Feedback Unavailable','RECEIPT_REVIEW'=>'Receipt Review Required'])[$status]??'Feedback Unavailable'; }

function bfi_activation_floor($conn) {
    static $loaded=false,$floor=null;
    if (!$loaded) {
        $loaded=true;
        try { $row=bfi_rows($conn,'SELECT receipt_floor FROM barcode_feedback_activation WHERE id=1')[0]??null; $floor=$row?(int)$row['receipt_floor']:null; }
        catch(Throwable $e) { error_log('Barcode feedback activation unavailable: '.$e->getMessage()); }
    }
    return $floor;
}
/* The receipt marker is committed with delivery, using existing transactional audit storage.
   It outranks a later migration's MAX(receipt id), without altering existing activation rows. */
function bfi_due_sql($conn,$receipt='pr') {
    $floor=bfi_activation_floor($conn);
    return '(LOCATE(\'Barcode installation feedback required.\',COALESCE('.$receipt.'.verification_note,\'\'))>0'.
        ($floor===null?'':' OR '.$receipt.'.id>'.(int)$floor).')';
}
function bfi_evidence_sql() {
    return '(EXISTS (SELECT 1 FROM barcode_feedback_submissions saved_submission WHERE saved_submission.request_id=br.id) OR EXISTS (SELECT 1 FROM barcode_feedback_reviews saved_review WHERE saved_review.request_id=br.id))';
}
function bfi_missing_status_sql($conn) {
    if(!bfi_receipts_readable($conn) || (!bfi_tasks_readable($conn) && !bfi_tasks_absent($conn))) {
        return bfi_unknown_sql();
    }
    // Mirror snapshot precedence, including immutable live rows absent from a partial snapshot.
    $snapshot="FROM pouch_dispatch_items ds WHERE ds.pouch_id=br.pouch_id AND ds.pouch_item_id>0 AND ds.item_source='BARCODE_REQUEST' AND ".bfi_sql_text('ds.linked_request_no').'='.bfi_sql_text('br.request_no');
    $live="FROM pouch_items pi WHERE pi.pouch_id=br.pouch_id AND pi.barcode_request_id=br.id AND NOT EXISTS (SELECT 1 FROM pouch_dispatch_items ds_missing WHERE ds_missing.pouch_id=pi.pouch_id AND ds_missing.pouch_item_id=pi.id)";
    // Exactly one valid canonical row, matching recovery's whole-quantity/duplicate checks.
    $canonical="((SELECT COUNT(*) ".$snapshot.")+(SELECT COUNT(*) ".$live.")=1 AND
        (EXISTS (SELECT 1 ".$snapshot." AND ds.quantity>0 AND ds.quantity<=100000 AND ds.quantity=FLOOR(ds.quantity))
        OR EXISTS (SELECT 1 ".$live." AND pi.quantity>0 AND pi.quantity<=100000 AND pi.quantity=FLOOR(pi.quantity))))";
    $verified="SELECT 1 FROM pouch_receipts pr JOIN pouches p ON p.id=pr.pouch_id WHERE pr.pouch_id=br.pouch_id AND pr.receive_mode='BRANCH' AND pr.received_at IS NOT NULL
        AND (SELECT COUNT(*) FROM pouch_receipts duplicate_receipt WHERE duplicate_receipt.pouch_id=pr.pouch_id AND duplicate_receipt.receive_mode='BRANCH')=1
        AND ".bfi_sql_text('UPPER(TRIM(pr.receiver_branch))').'='.bfi_sql_text('UPPER(TRIM(br.branch))').' AND '.bfi_sql_text('UPPER(TRIM(p.target_branch))').'='.bfi_sql_text('UPPER(TRIM(br.branch))')."
        AND (p.status='COMPLETED' OR (p.status='ARCHIVED' AND p.archived_status='COMPLETED')) AND ".$canonical;
    $evidence=bfi_ready($conn)?' WHEN '.bfi_evidence_sql()." THEN 'RECEIPT_REVIEW' ":'';
    return "CASE WHEN br.status<>'RECEIVED' THEN NULL ".$evidence." WHEN EXISTS (".$verified.' AND '.bfi_due_sql($conn).") THEN 'AWAITING_FEEDBACK' WHEN EXISTS (".$verified.") THEN '".
        (bfi_activation_floor($conn)===null?'SETUP_PENDING':'LEGACY')."' ELSE 'RECEIPT_REVIEW' END";
}
function bfi_missing_status($conn,$id) {
    try { return bfi_rows($conn,'SELECT '.bfi_missing_status_sql($conn).' AS state FROM barcode_requests br WHERE br.id=?','i',(int)$id)[0]['state']??null; }
    catch(Throwable $e) { return 'SETUP_PENDING'; }
}
function bfi_can_view($request) {
    return ordesk_can_access_module('STOCK_REQUESTS') && (ordesk_is_admin() || stockreq_is_stock() ||
        (stockreq_is_branch() && strtoupper(trim((string)$request['branch']))===ordesk_current_branch()));
}
function bfi_can_submit($request) {
    return ordesk_can_manage_module('STOCK_REQUESTS') && stockreq_is_branch() &&
        strtoupper(trim((string)$request['branch']))===ordesk_current_branch();
}
function bfi_review_context($conn = null) {
    $conn = $conn ?? ($GLOBALS['conn'] ?? null);
    $uid = (int)($_SESSION['user_id'] ?? 0);
    if (!$conn || session_status() !== PHP_SESSION_ACTIVE || $uid <= 0) return null;

    try {
        $sql = 'SELECT id,full_name,email,role,department,status FROM users WHERE id=?';
        $user = bfi_rows($conn, $sql, 'i', $uid)[0] ?? null;
        $matches = static function ($row, $session) {
            if (!$row || strtoupper(trim((string)$row['status'])) !== 'ACTIVE') return false;
            foreach (['role', 'department', 'email'] as $field) {
                if (strtoupper(trim((string)$row[$field])) !== strtoupper(trim((string)($session[$field] ?? '')))) return false;
            }
            return true;
        };
        if (!$matches($user, $_SESSION)) return null;

        $actor = null;
        $snapshot = $_SESSION['ordesk_admin_actor'] ?? null;
        if ($snapshot !== null) {
            $started = $_SESSION['ordesk_admin_mode_started_at'] ?? '';
            if (!is_array($snapshot) || ($_SESSION['ordesk_admin_mode'] ?? '') !== 'ACCESS'
                || (int)($_SESSION['ordesk_admin_target_user_id'] ?? 0) !== $uid
                || !is_string($started) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/D', $started)) return null;
            $actorId = (int)($snapshot['user_id'] ?? 0);
            if ($actorId <= 0 || $actorId === $uid) return null;
            $actor = bfi_rows($conn, $sql, 'i', $actorId)[0] ?? null;
            if (!$matches($actor, $snapshot) || !ordesk_workspace_access_actor_allowed($actor)) return null;
            // Reuse the server-created workspace transition, not client-supplied role/actor flags.
            if (!bfi_rows($conn, "SELECT id FROM ordesk_admin_mode_audit WHERE admin_user_id=? AND target_user_id=? AND mode='ACCESS' AND action='OPEN_WORKSPACE' AND created_at>=? AND created_at<=DATE_ADD(?, INTERVAL 1 MINUTE) LIMIT 1", 'iiss', $actorId, $uid, $started, $started)) return null;
        } elseif (!empty($_SESSION['ordesk_admin_mode']) || !empty($_SESSION['ordesk_admin_target_user_id']) || !empty($_SESSION['ordesk_admin_mode_started_at'])) {
            return null;
        }

        return ['user' => $user, 'actor' => $actor,
            'is_admin' => strtoupper(trim((string)($actor ?? $user)['role'])) === 'ADMIN'];
    } catch (Throwable $e) {
        return null; // Missing identity/audit information never grants review authority.
    }
}
function bfi_can_review($conn = null) {
    return ordesk_can_manage_module('STOCK_REQUESTS') && !stockreq_is_branch()
        && (ordesk_is_admin() || stockreq_is_stock()) && bfi_review_context($conn) !== null;
}
function bfi_actor() {
    $admin=$_SESSION['ordesk_admin_actor']??[];
    return [(int)($_SESSION['user_id']??0), (string)($_SESSION['full_name']??''), (string)($_SESSION['email']??''),
        (int)($admin['user_id']??0), (string)($admin['email']??'')];
}
/* One rule for progress status, shared by review, repair and the read projection. */
function bfi_status_for($verified,$sent) {
    $verified=(int)$verified; $sent=(int)$sent;
    return $verified===$sent?'COMPLETED':($verified>0?'PARTIALLY_INSTALLED':'AWAITING_FEEDBACK');
}
/* Caller holds the row lock inside its transaction. Raises a task to its approved progress, never lowers it. */
function bfi_reconcile($conn,$id) {
    $task=bfi_rows($conn,'SELECT verified_qty,sent_qty,status FROM barcode_feedback WHERE request_id=? FOR UPDATE','i',(int)$id)[0]??null;
    if (!$task || in_array($task['status'],['FOR_REVIEW','NEEDS_UPDATE'],true)) return false;
    $approved=(int)(bfi_rows($conn,"SELECT COALESCE(MAX(verified_qty),0) AS q FROM barcode_feedback_reviews WHERE request_id=? AND decision='APPROVE'",'i',(int)$id)[0]['q']??0);
    if ($approved<=(int)$task['verified_qty'] || $approved>(int)$task['sent_qty']) return false;
    bfi_write($conn,'UPDATE barcode_feedback SET verified_qty=?,status=?,version=version+1,updated_at=NOW() WHERE request_id=?','isi',$approved,bfi_status_for($approved,$task['sent_qty']),(int)$id);
    return true;
}
function bfi_get($conn,$id,$lock=false) {
    if ($lock && bfi_ready($conn)) bfi_reconcile($conn,$id);
    return bfi_rows($conn,'SELECT * FROM barcode_feedback WHERE request_id=?'.($lock?' FOR UPDATE':''),'i',(int)$id)[0]??null;
}
function bfi_optional_rows($conn,$sql,$types='',...$values) {
    try { return bfi_rows($conn,$sql,$types,...$values); }
    catch(Throwable $e) { return null; }
}
function bfi_token($value) {
    if (!is_string($value) || !preg_match('/\A[a-f0-9]{64}\z/D',$value)) throw new InvalidArgumentException('Refresh this request and try again.');
    return $value;
}
function bfi_integer($value,$label) {
    if (!is_scalar($value) || !preg_match('/\A\d{1,7}\z/D',(string)$value)) throw new InvalidArgumentException($label.' must be a whole number.');
    return (int)$value;
}
function bfi_text($value,$label,$max=2000) {
    if(!is_scalar($value)) throw new InvalidArgumentException($label.' is invalid.');
    $text=trim((string)$value);
    if((function_exists('mb_strlen')?mb_strlen($text,'UTF-8'):strlen($text))>$max) throw new InvalidArgumentException($label.' must be at most '.$max.' characters.');
    return $text;
}
/* Canonical dispatch snapshot wins over locked live contents, exactly as Pouch Delivery. */
function bfi_dispatched($conn,$pouchId) {
    $requests=bfi_rows($conn,'SELECT * FROM barcode_requests WHERE pouch_id=? ORDER BY id FOR UPDATE','i',(int)$pouchId);
    $byNo=[]; foreach($requests as $r) $byNo[$r['request_no']]=$r;
    $included=[];
    foreach(getPouchContents($conn,$pouchId,true) as $item) {
        if (($item['source_type']??'')!=='BARCODE_REQUEST') continue;
        $no=(string)($item['linked_request_no']??'');
        $label=$no!==''?'Barcode Request '.$no:'A Barcode Request';
        if (!isset($byNo[$no])) throw new RuntimeException($label.' is listed in this pouch but is not linked to it. Stock Control must correct the pouch contents before the branch receives it.');
        $r=$byNo[$no]; $qty=(float)$item['quantity'];
        if ($qty<=0 || floor($qty)!=$qty || $qty>100000 || isset($included[$r['id']])) throw new RuntimeException($label.' has an invalid or duplicate dispatch quantity. Stock Control must correct the pouch contents before the branch receives it.');
        $included[$r['id']]=['request'=>$r,'quantity'=>(int)$qty];
    }
    return $included;
}
/* Caller owns the independent recovery transaction and locks the pouch first. */
function bfi_initialize_received($conn,$pouchId,$requestId=null) {
    // V2.708: the V2.697 barcode_sync_pouch_status() passed its $requireFeedback boolean here, inside the
    // receipt transaction; false!==null then failed every Branch Receive. Feedback starts after the commit.
    if (is_bool($requestId)) { error_log('V2.708: outdated helpers/barcode_requests.php called bfi_initialize_received; skipped.'); return 0; }
    $included=bfi_dispatched($conn,$pouchId);
    if ($requestId!==null && !isset($included[$requestId])) {
        $no=bfi_rows($conn,'SELECT request_no FROM barcode_requests WHERE id=?','i',(int)$requestId)[0]['request_no']??'';
        throw new RuntimeException('Barcode Request '.($no!==''?$no.' ':'').'is not in the dispatched contents of its pouch, so installation feedback cannot start. Stock Control must review the pouch receipt.');
    }
    if (!$included) return 0;
    $pouch=bfi_rows($conn,'SELECT * FROM pouches WHERE id=?','i',(int)$pouchId)[0]??null;
    $receipts=bfi_rows($conn,"SELECT pr.*,".bfi_due_sql($conn)." AS feedback_due FROM pouch_receipts pr WHERE pr.pouch_id=? AND pr.receive_mode='BRANCH' ORDER BY pr.id",'i',(int)$pouchId);
    // Ambiguous receipts need explicit reconciliation, never an invented approval or timestamp.
    if (count($receipts)!==1) throw new RuntimeException('This pouch needs receipt review by Stock Control.');
    $receipt=$receipts[0]; $created=0;
    foreach($included as $id=>$entry) {
        $r=$entry['request']; $branch=strtoupper(trim((string)$r['branch']));
        if (!$pouch || !($pouch['status']==='COMPLETED' || ($pouch['status']==='ARCHIVED' && $pouch['archived_status']==='COMPLETED')) || strtoupper(trim((string)$pouch['target_branch']))!==$branch ||
            strtoupper(trim((string)$receipt['receiver_branch']))!==$branch || !$receipt['received_at'] || $r['status']!=='RECEIVED') {
            throw new RuntimeException('Barcode destination receipt could not be verified. Contact Stock Control.');
        }
        $old=bfi_get($conn,$id,true);
        if ($old) {
            if ((int)$old['pouch_id']!==(int)$pouchId || (int)$old['sent_qty']!==$entry['quantity'] || (int)$old['receipt_id']!==(int)$receipt['id'] || strtoupper(trim((string)$old['branch']))!==$branch) throw new RuntimeException('Barcode feedback receipt does not match this pouch. Contact Stock Control.');
            continue;
        }
        if(bfi_rows($conn,'SELECT br.id FROM barcode_requests br WHERE br.id=? AND '.bfi_evidence_sql(),'i',(int)$id)) throw new RuntimeException('Existing installation evidence needs review by Stock Control. No feedback was reset.');
        if (!(int)$receipt['feedback_due']) {
            if ($requestId!==null) throw new RuntimeException('This receipt predates installation feedback. No task was created.');
            continue;
        }
        bfi_write($conn,'INSERT INTO barcode_feedback (request_id,pouch_id,receipt_id,branch,sent_qty) VALUES (?,?,?,?,?)','iiisi',$id,(int)$pouchId,(int)$receipt['id'],$branch,$entry['quantity']);
        $created++;
    }
    return $created;
}
function bfi_recover_pouch($conn,$pouchId,$requestId=null) {
    if (!bfi_ready($conn)) throw new RuntimeException(bfi_setup_message());
    bfi_begin($conn,['pouches','barcode_requests','barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews']);
    try {
        $pouch=bfi_rows($conn,'SELECT id FROM pouches WHERE id=? FOR UPDATE','i',(int)$pouchId)[0]??null;
        if (!$pouch) throw new RuntimeException('Pouch was not found.');
        // Explicit request recovery uses effective rights, never the original admin actor.
        if ($requestId!==null) {
            $r=barcode_get($conn,$requestId,true);
            if (!$r || (int)$r['pouch_id']!==(int)$pouchId || !(bfi_can_submit($r) || (bfi_can_review() && bfi_can_view($r)))) throw new RuntimeException('You cannot retry feedback for this request.');
        }
        $created=bfi_initialize_received($conn,$pouchId,$requestId);
        if (!mysqli_commit($conn)) throw new RuntimeException('Feedback could not be confirmed. Refresh this request and retry.');
        return $created;
    } catch(Throwable $e) { mysqli_rollback($conn); throw $e; }
}
function bfi_retry_request($conn,$id) {
    $r=barcode_get($conn,$id);
    if (!$r || !(bfi_can_submit($r) || (bfi_can_review() && bfi_can_view($r)))) throw new RuntimeException('You cannot retry feedback for this request.');
    return bfi_recover_pouch($conn,(int)$r['pouch_id'],(int)$id);
}
function bfi_receipt_valid($conn,$r,$task) {
    $rows=bfi_rows($conn,"SELECT pr.id FROM pouch_receipts pr JOIN pouches p ON p.id=pr.pouch_id WHERE pr.id=? AND pr.pouch_id=? AND pr.receive_mode='BRANCH' AND pr.received_at IS NOT NULL AND (SELECT COUNT(*) FROM pouch_receipts dup WHERE dup.pouch_id=pr.pouch_id AND dup.receive_mode='BRANCH')=1 AND ".bfi_sql_text('UPPER(TRIM(pr.receiver_branch))').'='.bfi_sql_text('?')." AND (p.status='COMPLETED' OR (p.status='ARCHIVED' AND p.archived_status='COMPLETED')) AND ".bfi_sql_text('UPPER(TRIM(p.target_branch))').'='.bfi_sql_text('?'),'iiss',(int)$task['receipt_id'],(int)$task['pouch_id'],$task['branch'],$task['branch']);
    if (!$rows || $r['status']!=='RECEIVED' || (int)$r['pouch_id']!==(int)$task['pouch_id'] || strtoupper(trim($r['branch']))!==$task['branch']) throw new RuntimeException('A verified destination receipt is required.');
}
function bfi_pouch_has_feedback($conn,$pouchId,$fresh=false) {
    // Also retain receipts awaiting recovery; deleting one would destroy its durable obligation.
    static $retained=null;
    $id=(int)$pouchId;
    // Unknown evidence is retained, including missing/partial tables. This gates deletion only.
    if(!bfi_ready($conn) || !bfi_receipts_readable($conn)) return true;
    $pending="((br.status='RECEIVED' AND ".bfi_missing_status_sql($conn)." IN ('AWAITING_FEEDBACK','SETUP_PENDING','RECEIPT_REVIEW')) OR ".bfi_evidence_sql().')';
    try {
    if ($fresh) {
        if (bfi_tasks_readable($conn) && bfi_rows($conn,'SELECT request_id FROM barcode_feedback WHERE pouch_id=? LIMIT 1','i',$id)) return true;
        return (bool)bfi_rows($conn,'SELECT br.id FROM barcode_requests br WHERE br.pouch_id=? AND '.$pending.' LIMIT 1','i',$id);
    }
    if ($retained===null) {
        $loaded=[];
        foreach(bfi_rows($conn,'SELECT DISTINCT pouch_id FROM barcode_feedback') as $r) $loaded[(int)$r['pouch_id']]=true;
        foreach(bfi_rows($conn,'SELECT DISTINCT br.pouch_id FROM barcode_requests br WHERE '.$pending) as $r) $loaded[(int)$r['pouch_id']]=true;
        $retained=$loaded; // Never cache an incomplete retention scan as authoritative.
    }
    return isset($retained[$id]);
    } catch(Throwable $e) { return true; }
}
function bfi_ini_bytes($value) {
    $value=trim((string)$value); if ($value==='' || (float)$value<=0) return PHP_INT_MAX;
    $unit=strtolower(substr($value,-1)); return (int)((float)$value * (['g'=>1073741824,'m'=>1048576,'k'=>1024][$unit]??1));
}
function bfi_limits() {
    $total=max(0,min(32*1048576,bfi_ini_bytes(ini_get('post_max_size'))-65536));
    return ['file'=>min(2*1048576,bfi_ini_bytes(ini_get('upload_max_filesize')),$total),
        'total'=>$total,'count'=>filter_var(ini_get('file_uploads'),FILTER_VALIDATE_BOOLEAN)?max(0,min(50,(int)ini_get('max_file_uploads'))):0];
}
function bfi_upload_problem() {
    $limits=bfi_limits();
    if(!$limits['count'] || !$limits['file'] || !$limits['total'] || !function_exists('finfo_open') || !function_exists('getimagesize')) {
        return 'Installation photo uploads need administrator setup. Ask your administrator to check PHP image upload settings.';
    }
    $temp=ini_get('upload_tmp_dir')?:sys_get_temp_dir();
    if(!is_dir($temp) || !is_writable($temp)) return 'Installation photo uploads are unavailable. Ask your administrator to make the PHP upload temporary folder writable.';
    try {
        $dir=bfi_storage();
        $parent=$dir;
        while(!is_dir($parent) && dirname($parent)!==$parent) $parent=dirname($parent);
        if((file_exists($dir) && !is_dir($dir)) || !is_writable($parent) || (is_file($dir.'/.htaccess') && !is_writable($dir.'/.htaccess'))) {
            return 'Installation photo uploads are unavailable. Ask your administrator to make private photo storage writable by PHP.';
        }
    } catch(Throwable $e) { return 'Installation photo uploads are unavailable. Ask your administrator to configure private photo storage outside the website folder.'; }
    return null;
}
function bfi_storage() {
    // CloudPanel may use Nginx, which does not enforce .htaccess. Keep evidence outside web roots.
    $app=realpath(dirname(__DIR__));
    $web=realpath((string)($_SERVER['DOCUMENT_ROOT']??''))?:$app;
    $configured=function_exists('ordesk_env')?ordesk_env('ORDESK_BARCODE_FEEDBACK_STORAGE',''):getenv('ORDESK_BARCODE_FEEDBACK_STORAGE');
    $path=$configured?:dirname($web).'/ordesk-private/'.substr(hash('sha256',$app),0,16).'/barcode_feedback';
    $path=str_replace('\\','/',(string)$path);
    if (!preg_match('~^(?:[A-Za-z]:/|/)~',$path) || preg_match('~(?:^|/)\.\.?(/|$)~',$path)) throw new RuntimeException('Photo storage is unavailable. Contact your administrator.');
    $tail=[]; $parent=$path;
    while(!is_dir($parent)) {
        $tail[]=basename($parent); $next=dirname($parent);
        if($next===$parent) throw new RuntimeException('Photo storage is unavailable. Contact your administrator.');
        $parent=$next;
    }
    $resolved=str_replace('\\','/',(string)realpath($parent));
    if($tail) $resolved.='/'.implode('/',array_reverse($tail));
    foreach([$app,$web] as $root) {
        $root=rtrim(str_replace('\\','/',$root),'/'); $candidate=$resolved;
        if (PHP_OS_FAMILY==='Windows') { $root=strtolower($root); $candidate=strtolower($candidate); }
        if($candidate===$root || strpos($candidate,$root.'/')===0) throw new RuntimeException('Photo storage must be outside the website folder. Contact your administrator.');
    }
    return $resolved;
}
function bfi_store_photos($files,&$uncommitted) {
    $limits=bfi_limits(); $photos=[]; $total=0;
    $names=$files['name']??[];
    if (!is_array($names)) throw new InvalidArgumentException('Select valid installation photos.');
    $present=array_filter(array_keys($names),function($i) use($files) { return (int)($files['error'][$i]??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE; });
    if($present && ($problem=bfi_upload_problem())) throw new RuntimeException($problem);
    if (count($present)>$limits['count']) throw new InvalidArgumentException('Select at most '.$limits['count'].' installation photos per submission.');
    foreach($names as $i=>$name) {
        $error=(int)($files['error'][$i]??UPLOAD_ERR_NO_FILE);
        if ($error===UPLOAD_ERR_NO_FILE) continue;
        if(in_array($error,[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)) throw new InvalidArgumentException('An installation photo exceeds the file limit. Resize it to at most '.round($limits['file']/1048576,2).' MiB and select it again.');
        if($error===UPLOAD_ERR_PARTIAL) throw new InvalidArgumentException('An installation photo was only partly uploaded. Check your connection and select the photos again.');
        if(in_array($error,[UPLOAD_ERR_NO_TMP_DIR,UPLOAD_ERR_CANT_WRITE,UPLOAD_ERR_EXTENSION],true)) throw new RuntimeException('Photo upload failed on the server. Ask your administrator to check PHP temporary storage, permissions and upload extensions.');
        $ext=strtolower(pathinfo((string)$name,PATHINFO_EXTENSION));
        if (!in_array($ext,['jpg','jpeg','png','webp'],true)) throw new InvalidArgumentException('Installation photos must be JPG/JPEG, PNG or WEBP. Convert other formats before selecting them.');
        $tmp=(string)($files['tmp_name'][$i]??''); $size=(int)($files['size'][$i]??0);
        if($size>$limits['file']) throw new InvalidArgumentException('Each installation photo must be at most '.round($limits['file']/1048576,2).' MiB. Resize the larger photos and select them again.');
        $meta=ordesk_validate_uploaded_file($tmp,$name,$size,$error,'Installation photo',$limits['file']);
        if (!$meta) throw new InvalidArgumentException('Select a valid installation photo.');
        $actual=filesize($tmp); $total+=$actual;
        if ($actual<=0 || $actual>$limits['file']) throw new InvalidArgumentException('An installation photo is empty or exceeds '.round($limits['file']/1048576,2).' MiB. Select a smaller, valid image.');
        if ($total>$limits['total']) throw new InvalidArgumentException('Installation photos must total at most '.round($limits['total']/1048576,2).' MiB. Resize photos or select fewer files.');
        $mime=ordesk_detect_upload_mime($tmp);
        if (!in_array($mime,['image/jpeg','image/png','image/webp'],true) || !@getimagesize($tmp)) throw new InvalidArgumentException('An installation photo could not be read as JPG/JPEG, PNG or WEBP. Re-save or convert the image, then select it again.');
        $dir=bfi_storage();
        if (!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) throw new RuntimeException('Unable to store installation photos. Please try again.');
        // Defense in depth for Apache; the physical directory is already outside the web root.
        $deny="<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
        if (file_put_contents($dir.'/.htaccess',$deny,LOCK_EX)===false) throw new RuntimeException('Unable to protect installation photos. Contact your administrator.');
        $stored=bin2hex(random_bytes(24)).'.'.$ext; $path=$dir.'/'.$stored;
        $sha=hash_file('sha256',$tmp);
        if (!move_uploaded_file($tmp,$path)) throw new RuntimeException('Unable to store installation photo. Please try again.');
        $uncommitted[]=$path;
        $original=basename((string)$name);
        $original=function_exists('mb_strcut')?mb_strcut($original,0,255,'UTF-8'):substr($original,0,255);
        $photos[]=['stored'=>$stored,'name'=>$original,'mime'=>$mime,'bytes'=>$actual,'sha'=>$sha];
    }
    return $photos;
}
function bfi_submit($conn,$id,$post,$files) {
    if (!bfi_ready($conn)) throw new RuntimeException(bfi_setup_message());
    $token=bfi_token($post['feedback_token']??''); $paths=[]; $committed=false; $commitAttempted=false;
    bfi_begin($conn,['barcode_requests','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos']);
    try {
        $r=barcode_get($conn,$id,true);
        if (!$r || !bfi_can_submit($r)) throw new RuntimeException('You cannot submit feedback for this request.');
        $task=bfi_get($conn,$id,true);
        if (!$task) throw new RuntimeException('Open this request and retry feedback before submitting.');
        bfi_receipt_valid($conn,$r,$task);
        // A committed retry succeeds without moving another set of photos.
        $retry=bfi_rows($conn,'SELECT id FROM barcode_feedback_submissions WHERE request_id=? AND idempotency_key=?','is',$id,$token);
        if ($retry) { mysqli_commit($conn); return; }
        if (!in_array($task['status'],['AWAITING_FEEDBACK','NEEDS_UPDATE','PARTIALLY_INSTALLED'],true)) throw new RuntimeException('Feedback has changed. Refresh this request before submitting.');
        if ((int)$task['version']!==bfi_integer($post['feedback_version']??'','Version')) throw new RuntimeException('Feedback has changed. Refresh this request before submitting.');
        $qty=bfi_integer($post['installed_qty']??'','Installed Quantity');
        // V2.717: installed quantity is locked to the sent quantity (no partial reports).
        if ($qty!==(int)$task['sent_qty']) throw new InvalidArgumentException('Installed Quantity is fixed to the sent quantity ('.(int)$task['sent_qty'].'). Refresh this request and try again.');
        $remarks=bfi_text($post['feedback_remarks']??'','Remarks');
        $uploadErrors=$files['error']??[];
        if(!is_array($uploadErrors)) throw new InvalidArgumentException('Select valid installation photos.');
        $uploadCount=count(array_filter($uploadErrors,function($error){ return (int)$error!==UPLOAD_ERR_NO_FILE; }));
        if(isset($post['feedback_photo_count']) && bfi_integer($post['feedback_photo_count'],'Photo count')!==$uploadCount) throw new InvalidArgumentException('Some photos did not reach the server. Select them again and retry.');
        $photos=bfi_store_photos($files,$paths);
        if ($qty>0 && !$photos) throw new InvalidArgumentException('Add installation photos for this progress report.');
        [$uid,$name,$email,$adminId,$adminEmail]=bfi_actor();
        bfi_write($conn,'INSERT INTO barcode_feedback_submissions (request_id,installed_qty,remarks,idempotency_key,actor_user_id,actor_name,actor_email,admin_actor_id,admin_actor_email) VALUES (?,?,?,?,?,?,?,?,?)','iississis',$id,$qty,$remarks,$token,$uid,$name,$email,$adminId,$adminEmail);
        $submission=(int)mysqli_insert_id($conn);
        foreach($photos as $photo) bfi_write($conn,'INSERT INTO barcode_feedback_photos (submission_id,stored_name,original_name,mime,bytes,sha256) VALUES (?,?,?,?,?,?)','isssis',$submission,$photo['stored'],$photo['name'],$photo['mime'],$photo['bytes'],$photo['sha']);
        bfi_write($conn,"UPDATE barcode_feedback SET status='FOR_REVIEW',latest_submission_id=?,version=version+1,updated_at=NOW() WHERE request_id=?",'ii',$submission,$id);
        $commitAttempted=true;
        if (!mysqli_commit($conn)) throw new RuntimeException('Unable to confirm installation feedback. Retry with this form before refreshing.');
        $committed=true;
    } catch(Throwable $e) { mysqli_rollback($conn); throw $e; }
    // An uncertain commit must never delete potentially committed evidence.
    finally { if (!$committed && !$commitAttempted) foreach($paths as $path) if(is_file($path)) unlink($path); }
}
function bfi_review($conn,$id,$post,$decision) {
    $context = bfi_review_context($conn);
    if (!bfi_ready($conn) || !bfi_can_review($conn) || !$context) throw new RuntimeException('You cannot review installation feedback.');
    if(!in_array($decision,['APPROVE','REQUEST_UPDATE'],true)) throw new InvalidArgumentException('Select a valid feedback action.');
    $token=bfi_token($post['feedback_token']??'');
    bfi_begin($conn,['barcode_requests','barcode_feedback','barcode_feedback_reviews']);
    try {
        $r=barcode_get($conn,$id,true); $task=bfi_get($conn,$id,true);
        if (!$r || !$task || !bfi_can_view($r)) throw new RuntimeException('Installation feedback was not found.');
        bfi_receipt_valid($conn,$r,$task);
        if (bfi_rows($conn,'SELECT id FROM barcode_feedback_reviews WHERE request_id=? AND idempotency_key=?','is',$id,$token)) { mysqli_commit($conn); return; }
        $sid=bfi_integer($post['submission_id']??'','Submission');
        if ($task['status']!=='FOR_REVIEW' || $sid!==(int)$task['latest_submission_id'] || (int)$task['version']!==bfi_integer($post['feedback_version']??'','Version')) throw new RuntimeException('This submission has changed or was already reviewed. Refresh this request.');
        $submission=bfi_rows($conn,'SELECT * FROM barcode_feedback_submissions WHERE id=? AND request_id=?','ii',$sid,$id)[0]??null;
        if (!$submission) throw new RuntimeException('Submission was not found.');
        $uid = (int)$context['user']['id'];
        $name = (string)$context['user']['full_name'];
        $email = (string)$context['user']['email'];
        $adminId = (int)($context['actor']['id'] ?? 0);
        $adminEmail = (string)($context['actor']['email'] ?? '');
        // Only a verified System Admin may override this feedback-specific self-review rule.
        $reviewers=array_filter([$uid,$adminId]); $submitters=array_filter([(int)$submission['actor_user_id'],(int)$submission['admin_actor_id']]);
        if (!$context['is_admin'] && array_intersect($reviewers,$submitters)) throw new RuntimeException('Another authorized reviewer must review this submission.');
        $reason=bfi_text($post['review_reason']??'','Review remarks');
        if ($decision==='REQUEST_UPDATE' && $reason==='') throw new InvalidArgumentException('Enter a reason for the requested update (maximum 2,000 characters).');
        $qty=(int)$submission['installed_qty'];
        if ($qty<(int)$task['verified_qty'] || $qty>(int)$task['sent_qty']) throw new RuntimeException('The reported quantity is outside the allowed range.');
        // Approving a report with no new progress would leave the task at Awaiting Feedback; the reviewer must request an update instead.
        if ($decision==='APPROVE' && $qty<=(int)$task['verified_qty']) throw new RuntimeException('This report has no new installed quantity to approve. Use Request Update.');
        if ($decision==='APPROVE' && $qty>0 && !bfi_rows($conn,'SELECT id FROM barcode_feedback_photos WHERE submission_id=? LIMIT 1','i',$sid)) throw new RuntimeException('Installation photos are required before approval.');
        $verified=$decision==='APPROVE'?$qty:(int)$task['verified_qty'];
        $status=$decision==='REQUEST_UPDATE'?'NEEDS_UPDATE':bfi_status_for($verified,$task['sent_qty']);
        bfi_write($conn,'INSERT INTO barcode_feedback_reviews (request_id,submission_id,decision,reason,verified_qty,idempotency_key,actor_user_id,actor_name,actor_email,admin_actor_id,admin_actor_email) VALUES (?,?,?,?,?,?,?,?,?,?,?)','iissisissis',$id,$sid,$decision,$reason,$verified,$token,$uid,$name,$email,$adminId,$adminEmail);
        bfi_write($conn,'UPDATE barcode_feedback SET status=?,verified_qty=?,version=version+1,updated_at=NOW() WHERE request_id=?','sii',$status,$verified,$id);
        if (!mysqli_commit($conn)) throw new RuntimeException('Unable to save review. Please try again.');
    } catch(Throwable $e) { mysqli_rollback($conn); throw $e; }
}

function bfi_sync_stock_received($conn,$pouchId,$branch,$receiptNo,$receivedAt) {
    $linked=bfi_rows($conn,"SELECT id,branch,status FROM stock_requests WHERE pouch_id=? AND request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') ORDER BY id FOR UPDATE",'i',(int)$pouchId);
    $before=[];
    foreach($linked as $r) {
        if(strtoupper(trim((string)$r['branch']))!==$branch) throw new RuntimeException('Linked Stock Request destination does not match this receipt.');
        if(in_array($r['status'],['IN_POUCH','IN_TRANSIT'],true)) $before[]=$r;
    }
    $details='Branch confirmed pouch receipt: '.$receiptNo;
    stockreq_sync_pouch_status($conn,$pouchId,'COMPLETED',$details);
    if(bfi_rows($conn,"SELECT id FROM stock_requests WHERE pouch_id=? AND request_type IN ('BRANCH_MATERIAL','BRANCH_SOLUTION') AND status IN ('IN_POUCH','IN_TRANSIT') LIMIT 1",'i',(int)$pouchId)) throw new RuntimeException('Linked Stock Request receipt could not be saved. Please try again.');
    foreach($before as $r) {
        if(!bfi_rows($conn,"SELECT id FROM stock_request_logs WHERE request_id=? AND action='POUCH_SYNC' AND from_status=? AND to_status='COMPLETED' AND details=? LIMIT 1",'iss',(int)$r['id'],$r['status'],$details)) throw new RuntimeException('Linked Stock Request receipt history could not be saved. Please try again.');
        bfi_write($conn,"UPDATE stock_requests SET completed_at=? WHERE id=? AND status='COMPLETED'",'si',$receivedAt,(int)$r['id']);
    }
}
/* Only delivery/audit writes belong here. Feedback has its own transaction after commit. */
function bfi_receive_branch($conn,$pouchId,$receiverName,$receiverId) {
    $tables=['pouches','pouch_receipts','stock_requests','stock_request_logs','barcode_requests','barcode_request_logs','activity_logs'];
    // V2.1010: only when installed, so a missing certificate table can never block Receive.
    if (function_exists('certificate_ready') && certificate_ready($conn)) array_push($tables,'certificate_requests','certificate_request_logs');
    bfi_begin($conn,$tables);
    try {
        $pouch=bfi_rows($conn,'SELECT * FROM pouches WHERE id=? FOR UPDATE','i',(int)$pouchId)[0]??null;
        if (!$pouch) throw new RuntimeException('Pouch was not found.');
        $branch=ordesk_current_branch();
        if (!stockreq_is_branch() || strtoupper(trim((string)$pouch['target_branch']))!==$branch) throw new RuntimeException('You cannot receive this pouch.');
        if (trim((string)$receiverName)==='' || trim((string)$receiverId)==='' || strlen((string)$receiverName)>150 || strlen((string)$receiverId)>150) throw new RuntimeException('A receiver name and valid ID Number are required.');
        if ($pouch['status']==='COMPLETED') {
            // Duplicate Receive: never write a second receipt or change original timestamps.
            $receipts=bfi_rows($conn,"SELECT receipt_no,received_at,receiver_branch FROM pouch_receipts WHERE pouch_id=? AND receive_mode='BRANCH' ORDER BY id",'i',(int)$pouchId);
            $receipt=count($receipts)===1?$receipts[0]:null;
            if (!$receipt || !$receipt['received_at'] || strtoupper(trim((string)$receipt['receiver_branch']))!==$branch) throw new RuntimeException('The existing receipt needs administrator review.');
            bfi_sync_stock_received($conn,$pouchId,$branch,$receipt['receipt_no'],$receipt['received_at']);
            barcode_sync_pouch_status($conn,$pouchId,'COMPLETED','Branch receipt synchronization.');
            if (function_exists('certificate_sync_pouch_status')) certificate_sync_pouch_status($conn,$pouchId,'COMPLETED','Branch receipt synchronization.');
            if (!mysqli_commit($conn)) throw new RuntimeException('Unable to confirm the existing receipt.');
            return $receipt['receipt_no'];
        }
        if (!canReceiveToBranch($pouch)) throw new RuntimeException('This pouch is no longer available to receive.');
        $uid=(int)($_SESSION['user_id']??0); $role=(string)($_SESSION['role']??'');
        $no=generateReceiptNo($conn); $date=date('F d, Y'); $time=date('h:i A'); $at=date('Y-m-d H:i:s');
        bfi_write($conn,"INSERT INTO pouch_receipts (receipt_no,receive_mode,pouch_id,pouch_code,receiver_name,received_date,received_time,received_at,receiver_user,receiver_role,receiver_branch,signature_data_url,verification_method,verification_code,verification_note) VALUES (?,'BRANCH',?,?,?,?,?,?,?, ?,?,'','ID NUMBER',?,'Receiver ID number captured at pouch receiving.')",'sisssssisss',$no,(int)$pouchId,$pouch['pouch_code'],$receiverName,$date,$time,$at,$uid,$role,$branch,$receiverId);
        if (bfi_write($conn,"UPDATE pouches SET status='COMPLETED',current_branch=?,target_branch=?,updated_by=? WHERE id=? AND status IN ('HANDED_OVER','FOR_RECEIVE')",'ssii',$branch,$branch,$uid,(int)$pouchId)!==1) throw new RuntimeException('Pouch status changed. Refresh and try again.');
        bfi_sync_stock_received($conn,$pouchId,$branch,$no,$at);
        barcode_sync_pouch_status($conn,$pouchId,'COMPLETED','Branch confirmed Barcode Request receipt through pouch: '.$no);
        if (function_exists('certificate_sync_pouch_status')) certificate_sync_pouch_status($conn,$pouchId,'COMPLETED','Branch confirmed Certificate Request receipt through pouch: '.$no);
        $email=(string)($_SESSION['email']??'');
        if (bfi_dispatched($conn,$pouchId)) {
            // Independent of feedback schema/storage/activation. A late migration cannot exempt it.
            if (bfi_write($conn,"UPDATE pouch_receipts SET verification_note=CONCAT(verification_note,' Barcode installation feedback required.') WHERE receipt_no=? AND pouch_id=? AND receive_mode='BRANCH'",'si',$no,(int)$pouchId)!==1) throw new RuntimeException('Receipt audit information could not be saved. Please try again.');
            bfi_write($conn,"INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,'POUCH_DELIVERY','BARCODE_FEEDBACK_DUE',?,?)",'isssss',$uid,$email,$role,$branch,$no,'V2.698 verified receipt; recover each canonical Barcode Request from this receipt and dispatch.');
        }
        $details='Branch received and completed pouch / Received by '.$receiverName.' / ID Number: '.$receiverId.' / Receipt: '.$no;
        $actorEmail=trim((string)($_SESSION['ordesk_admin_actor']['email']??''));
        if ($actorEmail!=='') $details.=' / Recorded by System Admin '.$actorEmail.' acting as '.$email;
        bfi_write($conn,"INSERT INTO activity_logs (user_id,user_email,role,branch,module,action,reference_code,details) VALUES (?,?,?,?,'POUCH_DELIVERY','RECEIVE_TO_BRANCH',?,?)",'isssss',$uid,$email,$role,$branch,$pouch['pouch_code'],$details);
        if (!mysqli_commit($conn)) throw new RuntimeException('Unable to save receipt. Please try again.');
        return $no;
    } catch(Throwable $e) { mysqli_rollback($conn); throw $e; }
}

/* Allowlisted list context; shared by server filtering, navigation and failed form redirects. */
function bfi_context() {
    $out=[];
    $q=trim((string)($_GET['barcode_q']??'')); if($q!=='') $out['barcode_q']=substr($q,0,190);
    $status=(string)($_GET['barcode_status']??'');
    if(in_array($status,['NEW','NEEDS_CORRECTION','PREPARING','READY','IN_POUCH','IN_TRANSIT','RECEIVED','CANCELLED'],true)) $out['barcode_status']=$status;
    $feedback=(string)($_GET['feedback_status']??'');
    if(isset(bfi_labels()[$feedback]) || in_array($feedback,['LEGACY','SETUP_PENDING','RECEIPT_REVIEW'],true)) $out['feedback_status']=$feedback;
    $page=max(1,(int)($_GET['barcode_page']??1)); if($page>1) $out['barcode_page']=$page;
    return $out;
}
function bfi_context_suffix() { $query=http_build_query(bfi_context()); return $query!==''?'&'.$query:''; }
function bfi_projection($conn,$fallback=false) {
    $ready=!$fallback && bfi_tasks_readable($conn);
    $missing=$fallback?bfi_unknown_sql():bfi_missing_status_sql($conn);
    // Read-only guard: approved review progress outranks a stale stored task, without writing on GET.
    $verified='bf.verified_qty'; $status='bf.status';
    if($ready && bfi_ready($conn)) {
        $verified="LEAST(bf.sent_qty,GREATEST(bf.verified_qty,COALESCE((SELECT MAX(rv.verified_qty) FROM barcode_feedback_reviews rv WHERE rv.request_id=br.id AND rv.decision='APPROVE'),0)))";
        $status="(CASE WHEN bf.status IN ('FOR_REVIEW','NEEDS_UPDATE') THEN bf.status WHEN $verified=bf.sent_qty THEN 'COMPLETED' WHEN $verified>0 THEN 'PARTIALLY_INSTALLED' ELSE bf.status END)";
    }
    return ['join'=>$ready?' LEFT JOIN barcode_feedback bf ON bf.request_id=br.id ':' ',
        'state'=>$ready?'COALESCE('.bfi_sql_text($status).','.bfi_sql_text($missing).')':$missing,
        'fields'=>$ready?'bf.sent_qty,'.$verified.' AS verified_qty,bf.request_id AS feedback_task_id':'NULL AS sent_qty,NULL AS verified_qty,NULL AS feedback_task_id'];
}
/* Shared notification/sidebar attention scope; callers pass only effective user context. */
function bfi_attention($conn,$review,$branch='',$countOnly=false) {
    $p=bfi_projection($conn); $ready=bfi_tasks_readable($conn); $state=$p['state'];
    $known=bfi_receipts_readable($conn) && ($ready || bfi_tasks_absent($conn));
    $missing=$ready?'bf.request_id IS NULL':'1=1';
    $pending="($state IN ('SETUP_PENDING','RECEIPT_REVIEW') OR ($missing AND $state='AWAITING_FEEDBACK'))";
    $where=$review?"($state='FOR_REVIEW' OR $pending)":"br.branch=? AND $state IN ('AWAITING_FEEDBACK','NEEDS_UPDATE','PARTIALLY_INSTALLED','SETUP_PENDING','RECEIPT_REVIEW')";
    $types=$review?'':'s'; $args=$review?[]:[$branch];
    if($countOnly && !$known) return null;
    $fields=$countOnly?'COUNT(*) AS n':'br.id AS request_id,br.request_no,'.$state.' AS status,'.$p['fields'].','.($ready?'COALESCE(bf.version,0) AS version,COALESCE(bf.updated_at,br.received_at,br.updated_at) AS updated_at':'0 AS version,COALESCE(br.received_at,br.updated_at) AS updated_at');
    $rows=bfi_optional_rows($conn,'SELECT '.$fields.' FROM barcode_requests br'.$p['join'].' WHERE '.$where.($countOnly?'':' ORDER BY updated_at DESC,br.id DESC LIMIT 70'),$types,...$args);
    return $rows===null?null:($countOnly?(int)$rows[0]['n']:$rows);
}
function bfi_list($conn,$fallback=false) {
    $ctx=bfi_context(); $where=[]; $types=''; $args=[];
    if (stockreq_is_branch() && !ordesk_is_admin()) { $where[]='br.branch=?'; $types.='s'; $args[]=ordesk_current_branch(); }
    elseif (!stockreq_is_stock() && !ordesk_is_admin()) $where[]='1=0';
    $base=$where?implode(' AND ',$where):'1=1';
    $counts=[];
    foreach(bfi_rows($conn,'SELECT br.status,COUNT(*) AS n FROM barcode_requests br WHERE '.$base.' GROUP BY br.status',$types,...$args) as $r) $counts[$r['status']]=(int)$r['n'];
    if(isset($ctx['barcode_q'])) {
        $search="LOCATE(LOWER(?),LOWER(CONCAT_WS(' ',br.request_no,br.branch,br.barcode_for_label,br.barcode_for_ref,br.status)))>0";
        $types.='s'; $args[]=$ctx['barcode_q'];
        if(preg_match('/\AREF\s*#?\s*(\d+)\z/i',$ctx['barcode_q'],$reference)) {
            $search='('.$search." OR LOCATE(?,COALESCE(br.barcode_for_ref,''))>0)";
            $types.='s'; $args[]=$reference[1];
        }
        $where[]=$search;
    }
    if(isset($ctx['barcode_status'])) { $where[]='br.status=?'; $types.='s'; $args[]=$ctx['barcode_status']; }
    $projection=bfi_projection($conn,$fallback); $join=$projection['join']; $feedbackState=$projection['state'];
    // Unknown feedback cannot yield a trustworthy zero for a requested known-state filter.
    $unavailable=($fallback || (!bfi_tasks_readable($conn) && !bfi_tasks_absent($conn)) || !bfi_receipts_readable($conn));
    if($unavailable && isset($ctx['feedback_status']) && $ctx['feedback_status']!=='SETUP_PENDING') return ['rows'=>[],'counts'=>$counts,'total'=>null,'page'=>1,'pages'=>null,'unavailable'=>true];
    if(isset($ctx['feedback_status'])) {
        $where[]=$feedbackState.'=?'; $types.='s'; $args[]=$ctx['feedback_status'];
    }
    $filter=$where?implode(' AND ',$where):'1=1';
    try {
    $total=(int)bfi_rows($conn,'SELECT COUNT(*) AS n FROM barcode_requests br'.$join.' WHERE '.$filter,$types,...$args)[0]['n'];
    $pages=max(1,(int)ceil($total/100)); $page=min($pages,(int)($ctx['barcode_page']??1)); $offset=($page-1)*100;
    $fields=$feedbackState.' AS feedback_status,'.$projection['fields'];
    $rows=bfi_rows($conn,'SELECT br.*,'.$fields.' FROM barcode_requests br'.$join.' WHERE '.$filter." ORDER BY br.updated_at DESC,br.id DESC LIMIT 100 OFFSET ".$offset,$types,...$args);
    return ['rows'=>$rows,'counts'=>$counts,'total'=>$total,'page'=>$page,'pages'=>$pages,'unavailable'=>$unavailable];
    } catch(Throwable $e) {
        if(!$fallback) return bfi_list($conn,true);
        return ['rows'=>[],'counts'=>$counts,'total'=>null,'page'=>1,'pages'=>null,'unavailable'=>true];
    }
}
