<?php
// REPLACE ss_ensure_schema
function ss_ensure_schema($conn) {
    try {
        $required = [
            'system_support_sequences'=>['sequence_date','last_number'],
            'system_support_requests'=>['id','submission_token','assigned_to_user_id','workflow_version','preferred_start_date','preferred_end_date','preferred_date_note'],
            'system_support_messages'=>['id','is_internal','submission_token'],
            'system_feedback'=>['id','submission_token','converted_request_id'],
            'system_support_attachments'=>['id','message_id','stored_path'],
            'system_support_history'=>['id','submission_token','payload_hash'],
            'support_ratings'=>['id','rating_mode'], 'system_support_notification_events'=>['id','event_type']
        ];
        foreach ($required as $table=>$columns) {
            $rows=ss_rows($conn, 'SHOW TABLE STATUS WHERE Name=?', [$table]);
            if (!$rows || strtoupper($rows[0]['Engine'])!=='INNODB') return false;
            $present=array_column(ss_rows($conn,"SHOW COLUMNS FROM `$table`"),'Field');
            if (array_diff($columns,$present)) return false;
        }
        $index=ss_rows($conn,"SHOW INDEX FROM system_support_history WHERE Key_name='uq_ss_history_submission'");
        return count($index)===1 && !$index[0]['Non_unique'] && $index[0]['Column_name']==='submission_token';
    } catch (Throwable $e) { error_log('Support readiness: '.$e->getMessage()); return false; }
}
// REPLACE ss_generate_ticket_no
function ss_generate_ticket_no($conn, $date = null) {
    $date=$date ?: date('Y-m-d');
    ss_exec($conn,'INSERT INTO system_support_sequences(sequence_date,last_number) VALUES (?,0) ON DUPLICATE KEY UPDATE sequence_date=VALUES(sequence_date)',[$date]);
    $row=ss_rows($conn,'SELECT last_number FROM system_support_sequences WHERE sequence_date=? FOR UPDATE',[$date])[0];
    $next=(int)$row['last_number']+1;
    ss_exec($conn,'UPDATE system_support_sequences SET last_number=? WHERE sequence_date=?',[$next,$date]);
    return 'SYS-'.str_replace('-','',$date).'-'.str_pad((string)$next,4,'0',STR_PAD_LEFT);
}
// REPLACE ss_history
function ss_history($conn,$requestId,$action,$fromStatus='',$toStatus='',$note='',$internal=false,$actorId=null) {
    ss_exec($conn,'INSERT INTO system_support_history(request_id,action_code,actor_user_id,from_status,to_status,note,is_internal) VALUES (?,?,?,?,?,?,?)',[(int)$requestId,$action,(int)($actorId??$_SESSION['user_id']),$fromStatus,$toStatus,$note,(int)$internal]);
    return true;
}
// REPLACE ss_notify
function ss_notify($conn,$requestId,$targetUserId,$targetAdmin,$eventType,$title,$message,$actionable=false) {
    ss_exec($conn,'INSERT INTO system_support_notification_events(request_id,target_user_id,target_admin,event_type,title,message,actionable) VALUES (?,?,?,?,?,?,?)',[(int)$requestId,$targetUserId,(int)$targetAdmin,$eventType,$title,$message,(int)$actionable]);
    return true;
}
// REPLACE ss_mark_admin_viewed
function ss_mark_admin_viewed($conn,$request) {
    if (!ss_is_support_operator() || !empty($request['first_viewed_at'])) return;
    ss_transaction($conn,function()use($conn,$request){
        $n=ss_exec($conn,'UPDATE system_support_requests SET first_viewed_at=NOW(),updated_at=updated_at WHERE id=? AND first_viewed_at IS NULL',[(int)$request['id']]);
        if ($n) ss_history($conn,$request['id'],'SUPPORT_VIEWED',$request['status'],$request['status'],'Support viewed the request.');
        return true;
    });
}
// REPLACE ss_create_request
function ss_create_request($conn,$fields,$submissionToken,$requesterUserId=null,$convertedFeedbackId=null,$createdAt=null) {
    if ($requesterUserId!==null || $convertedFeedbackId!==null || $createdAt!==null) throw new RuntimeException('Use the reviewed conversion command.');
    return ss_command($conn,'create_request',array_merge($fields,['submission_token'=>$submissionToken]));
}
// REPLACE ss_add_message
function ss_add_message($conn,$request,$messageText,$submissionToken,$internal=false) {
    return ss_command($conn,'reply',array_merge($_POST,['request_id'=>$request['id'],'message_text'=>$messageText,'submission_token'=>$submissionToken,'internal'=>(int)$internal]));
}
// REPLACE ss_update_status
function ss_update_status($conn,$request,$newStatus,$note='') {
    return ss_command($conn,'admin_status',array_merge($_POST,['request_id'=>$request['id'],'status'=>$newStatus,'status_note'=>$note]));
}
// REPLACE ss_update_admin_fields
function ss_update_admin_fields($conn,$request,$priority,$internalNote) {
    return ss_command($conn,'admin_fields',array_merge($_POST,['request_id'=>$request['id'],'internal_priority'=>$priority,'internal_note'=>$internalNote]));
}
// REPLACE ss_assign_request
function ss_assign_request($conn,$request,$assigneeId) {
    return ss_command($conn,'support_assign',array_merge($_POST,['request_id'=>$request['id'],'assigned_to_user_id'=>$assigneeId]));
}
// REPLACE ss_user_resolution_action
function ss_user_resolution_action($conn,$request,$confirmed) {
    return ss_command($conn,'resolution',array_merge($_POST,['request_id'=>$request['id'],'resolution_action'=>$confirmed?'confirm':'reopen']));
}
// REPLACE ss_save_rating
function ss_save_rating($conn,$request,$resolvedYes,$rating,$feedback) {
    return ss_command($conn,'support_rating',array_merge($_POST,['request_id'=>$request['id'],'rating'=>$rating,'additional_feedback'=>$feedback]));
}
// REPLACE ss_create_feedback
function ss_create_feedback($conn,$rating,$category,$moduleArea,$pagePath,$feedbackText,$submissionToken) {
    return ss_command($conn,'submit_feedback',['rating'=>$rating,'category'=>$category,'module_area'=>$moduleArea,'page_path'=>$pagePath,'feedback_text'=>$feedbackText,'submission_token'=>$submissionToken]);
}
// REPLACE ss_convert_feedback
function ss_convert_feedback($conn,$feedback) {
    return ss_command($conn,'convert_feedback',array_merge($_POST,['feedback_id'=>$feedback['id']]));
}
// APPEND
function ss_exec($conn,$sql,$params=[]) {
    $stmt=mysqli_prepare($conn,$sql);
    if (!$stmt) throw new RuntimeException('Support storage operation failed.');
    try {
        if ($params) { $types=''; foreach($params as $v) $types.=is_int($v)?'i':'s'; mysqli_stmt_bind_param($stmt,$types,...$params); }
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Support storage operation failed.');
        $n=mysqli_stmt_affected_rows($stmt);
    } finally { mysqli_stmt_close($stmt); }
    return $n;
}
function ss_rows($conn,$sql,$params=[]) {
    $stmt=mysqli_prepare($conn,$sql);
    if (!$stmt) throw new RuntimeException('Support data is unavailable.');
    try {
        if ($params) { $types='';foreach($params as $v)$types.=is_int($v)?'i':'s';mysqli_stmt_bind_param($stmt,$types,...$params); }
        if (!mysqli_stmt_execute($stmt)) throw new RuntimeException('Support data is unavailable.');
        $res=mysqli_stmt_get_result($stmt); if (!$res) throw new RuntimeException('Support data is unavailable.');
        return mysqli_fetch_all($res,MYSQLI_ASSOC);
    } finally { mysqli_stmt_close($stmt); }
}
function ss_transaction($conn,$write) {
    for($attempt=0;;$attempt++) {
        mysqli_begin_transaction($conn); $committing=false;
        try { $result=$write(); $committing=true; if (!mysqli_commit($conn)) throw new RuntimeException('Commit response unavailable.'); return $result; }
        catch(Throwable $e) {
            try { mysqli_rollback($conn); } catch(Throwable $ignored) {}
            if ($committing) throw new RuntimeException('Save outcome uncertain. Retry the same form to check its saved receipt.');
            if ($attempt<2 && in_array((int)$e->getCode(),[1205,1213],true)) continue;
            throw $e;
        }
    }
}
function ss_date($value) {
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',(string)$value,new DateTimeZone('Asia/Manila'));
    if (!$date || $date->format('Y-m-d')!==$value) throw new InvalidArgumentException('Please enter a valid date.');
    return $value;
}
function ss_preferences($input) {
    $start=trim((string)($input['preferred_start_date']??'')); $end=trim((string)($input['preferred_end_date']??''));
    $note=ss_text($input['preferred_date_note']??'',5000);
    if ($start==='') { if($end!=='')throw new InvalidArgumentException('Choose a preferred start date.');return [null,null,$note?:null]; }
    ss_date($start); $end=$end?:$start;ss_date($end);
    if ($end<$start || $start<(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->format('Y-m-d')) throw new InvalidArgumentException('Preferred dates must be today or later, with end on or after start.');
    return [$start,$end,$note?:null];
}
function ss_text($value,$max=5000) {
    if (!is_scalar($value) && $value!==null) throw new InvalidArgumentException('Invalid form value.');
    $v=trim((string)$value);if(mb_strlen($v)>$max)throw new InvalidArgumentException('Text exceeds '.$max.' characters.');return $v;
}
function ss_command_fields($action,$input) {
    $keys=[
        'create_request'=>['request_type','subject','description','module_area','impact','page_path','extra_when_happened','extra_permission_needed','extra_report_data_needed','preferred_start_date','preferred_end_date','preferred_date_note'],
        'reply'=>['request_id','message_text','internal'], 'support_update'=>['request_id','status','status_note','internal_priority','internal_note','assigned_to_user_id'],
        'admin_status'=>['request_id','status','status_note'], 'admin_fields'=>['request_id','internal_priority','internal_note'], 'support_assign'=>['request_id','assigned_to_user_id'],
        'resolution'=>['request_id','resolution_action','reason'], 'reopen_request'=>['request_id','reason'],
        'support_rating'=>['request_id','rating','additional_feedback'],
        'submit_feedback'=>['rating','category','module_area','page_path','feedback_text'],
        'convert_feedback'=>['feedback_id','request_type','subject','description','module_area','impact']
    ];
    if(!isset($keys[$action]))throw new InvalidArgumentException('Unknown support action.');
    $out=[];foreach($keys[$action] as $key)$out[$key]=ss_text($input[$key]??'',in_array($key,['description','feedback_text'],true)?20000:5000);
    return $out;
}
function ss_stage_files($scope,$token) {
    $files=ss_uploaded_files('attachments');$usable=array_values(array_filter($files,fn($f)=>(int)$f['error']!==UPLOAD_ERR_NO_FILE));
    $root=defined('SS_FIXTURE_STORAGE')?SS_FIXTURE_STORAGE:dirname(__DIR__).'/storage/system_support';
    $relative='storage/system_support/'.hash('sha256',$scope.'|'.(int)$_SESSION['user_id'].'|'.$token);
    $dir=$root.'/'.basename($relative);
    $manifest=$dir.'/manifest.json';
    if (!$usable) return is_file($manifest)?json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR):[];
    if(count($usable)>5)throw new InvalidArgumentException('Please attach no more than 5 files.');
    $metas=[];foreach($usable as $file){$m=ordesk_validate_uploaded_file($file['tmp_name'],$file['name'],(int)$file['size'],(int)$file['error'],'Support attachment');if($m)$metas[]=[$file,$m];}
    if(!is_dir($dir)&&!mkdir($dir,0770,true)&&!is_dir($dir))throw new RuntimeException('Support file storage unavailable.');
    $deny="Options -Indexes\nRequire all denied\n";
    if(file_put_contents($root.'/.htaccess',$deny,LOCK_EX)===false||file_get_contents($root.'/.htaccess')!==$deny)throw new RuntimeException('Cannot protect support storage.');
    $out=[];
    foreach($metas as $i=>[$file,$meta]){
        $digest=hash_file('sha256',$file['tmp_name']);$name=$i.'_'.$digest.'.'.$meta['extension'];$dest=$dir.'/'.$name;
        if(!is_file($dest)&&!move_uploaded_file($file['tmp_name'],$dest))throw new RuntimeException('Unable to stage attachment. Reselect files and retry.');
        if(hash_file('sha256',$dest)!==$digest)throw new RuntimeException('Staged attachment mismatch.');
        $out[]=['path'=>$relative.'/'.$name,'name'=>$meta['original_name'],'mime'=>$meta['mime'],'size'=>(int)$meta['size'],'sha256'=>$digest];
    }
    if(is_file($manifest)&&json_decode(file_get_contents($manifest),true)!==$out)throw new InvalidArgumentException('This submission already has different files. Use a fresh form.');
    if(file_put_contents($manifest,json_encode($out,JSON_THROW_ON_ERROR),LOCK_EX)===false)throw new RuntimeException('Cannot save attachment recovery receipt.');
    // shortcut: an interrupted save can leave private token files, recover via the same token or explicit operator review.
    return $out;
}
function ss_insert_files($conn,$files,$rid=null,$mid=null,$fid=null) {
    foreach($files as $f)ss_exec($conn,'INSERT INTO system_support_attachments(request_id,message_id,feedback_id,uploaded_by,original_name,stored_path,mime_type,file_size) VALUES (?,?,?,?,?,?,?,?)',[$rid,$mid,$fid,(int)$_SESSION['user_id'],$f['name'],$f['path'],$f['mime'],$f['size']]);
}
function ss_pending_count($conn) {
    try { if(!ss_table_exists($conn,'system_support_requests'))return null;
        return (int)ss_rows($conn,ss_is_support_operator()?"SELECT COUNT(*) n FROM system_support_requests WHERE status IN ('NEEDS_REVIEW','PLANNED','IN_PROGRESS','DEFERRED')":"SELECT COUNT(*) n FROM system_support_requests WHERE requester_user_id=? AND status IN ('WAITING_FOR_USER','RESOLVED')",ss_is_support_operator()?[]:[(int)$_SESSION['user_id']])[0]['n'];
    }catch(Throwable $e){return null;}
}
function ss_transition_allowed($old,$new) {
    $map=['NEEDS_REVIEW'=>['PLANNED','IN_PROGRESS','WAITING_FOR_USER','DEFERRED','REJECTED'],'PLANNED'=>['IN_PROGRESS','WAITING_FOR_USER','DEFERRED','REJECTED'],'IN_PROGRESS'=>['WAITING_FOR_USER','RESOLVED','DEFERRED'],'WAITING_FOR_USER'=>['IN_PROGRESS','DEFERRED','REJECTED'],'DEFERRED'=>['NEEDS_REVIEW','PLANNED','IN_PROGRESS','REJECTED'],'RESOLVED'=>['IN_PROGRESS','CLOSED'],'CLOSED'=>['IN_PROGRESS'],'REJECTED'=>['NEEDS_REVIEW']];
    return $old===$new || in_array($new,$map[$old]??[],true);
}
function ss_create_request_row($conn,$fields,$token,$uid,$fid=null) {
    $v=ss_validate_request_fields($fields);[$start,$end,$note]=ss_preferences($fields);$ticket=ss_generate_ticket_no($conn);
    $columns=['ticket_no','request_type','subject','description','module_area','page_path','impact','extra_when_happened','extra_permission_needed','extra_report_data_needed','requester_user_id','converted_from_feedback_id','submission_token','preferred_start_date','preferred_end_date','preferred_date_note'];
    $params=[$ticket,$v['request_type'],$v['subject'],$v['description'],$v['module_area'],$v['page_path'],$v['impact'],$v['extra_when_happened'],$v['extra_permission_needed'],$v['extra_report_data_needed'],$uid,$fid,$token,$start,$end,$note];
    ss_exec($conn,'INSERT INTO system_support_requests('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($params),'?')).')',$params);
    $id=(int)mysqli_insert_id($conn);ss_notify($conn,$id,null,true,'REQUEST_CREATED','New support request',$ticket.' needs review.',true);return [$id,$ticket,false];
}
function ss_command($conn,$action,$input) {
    $fields=ss_command_fields($action,$input);$uid=(int)($_SESSION['user_id']??0);$token=ss_text($input['submission_token']??'',64);
    if($uid<1||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('This form expired. Preserve your text and refresh.');
    $rid=(int)($fields['request_id']??0);$scope=$action==='create_request'?'new_request':($action==='reply'?'reply_'.$rid:($action==='submit_feedback'?'feedback':'command'));
    $files=in_array($action,['create_request','reply','submit_feedback'],true)?ss_stage_files($scope,$token):[];
    $hash=hash('sha256',json_encode([$action,$fields,$files],JSON_THROW_ON_ERROR));
    return ss_transaction($conn,function()use($conn,$action,$fields,$uid,$token,$rid,$scope,$hash,$files,$input){
        $prior=ss_rows($conn,'SELECT * FROM system_support_history WHERE submission_token=? FOR UPDATE',[$token]);
        if($prior){$p=$prior[0];if((int)$p['actor_user_id']!==$uid||!hash_equals($p['payload_hash'],$hash))throw new InvalidArgumentException('Submission identity does not match. Use a fresh form.');$r=ss_get_request($conn,$p['request_id']);if(!ss_can_view_request($r))throw new InvalidArgumentException('Request unavailable.');return $action==='create_request'?[(int)$r['id'],$r['ticket_no'],true]:($action==='convert_feedback'?(int)$r['id']:true);}
        if(!ss_form_token_valid($scope,$token,false))throw new InvalidArgumentException('This form expired. Refresh after saving your text.');
        if($action==='submit_feedback'){
            $rating=(int)$fields['rating'];if($rating<1||$rating>5||!isset(ss_feedback_categories()[$fields['category']])||mb_strlen($fields['feedback_text'])<2)throw new InvalidArgumentException('Choose a rating/category and enter feedback.');
            $old=ss_rows($conn,'SELECT * FROM system_feedback WHERE submission_token=? FOR UPDATE',[$token]);
            if($old){foreach(['rating','category','module_area','page_path','feedback_text']as$k)if((string)$old[0][$k]!==$fields[$k])throw new InvalidArgumentException('Feedback retry differs from saved input.');if((int)$old[0]['user_id']!==$uid)throw new InvalidArgumentException('Feedback unavailable.');return [(int)$old[0]['id'],true];}
            ss_exec($conn,'INSERT INTO system_feedback(user_id,rating,category,module_area,page_path,feedback_text,submission_token) VALUES (?,?,?,?,?,?,?)',[$uid,$rating,$fields['category'],$fields['module_area'],$fields['page_path'],$fields['feedback_text'],$token]);$id=(int)mysqli_insert_id($conn);ss_insert_files($conn,$files,null,null,$id);return [$id,false];
        }
        $new=false;$result=true;$note='';$internal=false;
        if($action==='create_request'){$result=ss_create_request_row($conn,$fields,$token,$uid);$r=ss_get_request($conn,$result[0]);ss_insert_files($conn,$files,(int)$r['id']);$new=true;$note='Request created.';}
        elseif($action==='convert_feedback'){
            if(!ss_is_admin())throw new InvalidArgumentException('Only System Admin may convert feedback.');
            $f=ss_rows($conn,'SELECT * FROM system_feedback WHERE id=? FOR UPDATE',[(int)$fields['feedback_id']])[0]??null;if(!$f)throw new InvalidArgumentException('Feedback unavailable.');if($f['converted_request_id'])return (int)$f['converted_request_id'];
            $v=$fields;$v['page_path']=$f['page_path'];$created=ss_create_request_row($conn,$v,hash('sha256','feedback-conversion|'.$f['id']),(int)$f['user_id'],(int)$f['id']);$r=ss_get_request($conn,$created[0]);$result=(int)$r['id'];$new=true;
            ss_exec($conn,'UPDATE system_feedback SET converted_request_id=? WHERE id=?',[$result,(int)$f['id']]);ss_exec($conn,'UPDATE system_support_attachments SET request_id=? WHERE feedback_id=? AND request_id IS NULL',[$result,(int)$f['id']]);ss_notify($conn,$result,(int)$f['user_id'],false,'FEEDBACK_CONVERTED','Feedback follow-up','Your feedback now has a support request.');$note='Converted from feedback #'.$f['id'].'.';
        }else{
            $r=ss_rows($conn,'SELECT * FROM system_support_requests WHERE id=? FOR UPDATE',[$rid])[0]??null;
            if(!ss_can_view_request($r))throw new InvalidArgumentException('Request unavailable.');
            if(!isset($input['expected_version'])||!ctype_digit((string)$input['expected_version'])||(int)$input['expected_version']!==(int)$r['workflow_version'])throw new InvalidArgumentException('This request changed. Reload and review; your input is preserved.');
        }
        $id=(int)$r['id'];$old=$r['status'];$next=$old;
        if($action==='reply'){
            if(in_array($old,['CLOSED','REJECTED'],true))throw new InvalidArgumentException('This ticket is read-only. Use explicit Reopen when available.');
            $text=ss_text($fields['message_text']);if($text==='')throw new InvalidArgumentException('Enter a reply.');$internal=$fields['internal']==='1';if($internal&&!ss_is_support_operator())throw new InvalidArgumentException('Internal notes require Support access.');
            ss_exec($conn,'INSERT INTO system_support_messages(request_id,sender_user_id,message_text,is_internal,submission_token) VALUES (?,?,?,?,?)',[$id,$uid,$text,(int)$internal,$token]);$mid=(int)mysqli_insert_id($conn);ss_insert_files($conn,$files,$id,$mid);
            if(!$internal){if(!ss_is_support_operator()&&$old==='WAITING_FOR_USER')$next='IN_PROGRESS';ss_notify($conn,$id,ss_is_support_operator()?(int)$r['requester_user_id']:null,!ss_is_support_operator(),ss_is_support_operator()?'SUPPORT_REPLY':'USER_REPLY','Support reply','A new reply is available.',true);}$note=$internal?'Internal note added.':'Reply added.';
        }elseif(in_array($action,['support_update','admin_status','admin_fields','support_assign'],true)){
            if(!ss_is_support_operator())throw new InvalidArgumentException('Support operator access required.');
            $next=$fields['status']??$old;if(!ss_transition_allowed($old,$next))throw new InvalidArgumentException('Choose a permitted status transition.');
            $note=$fields['status_note']??'';
            if($next!==$old&&(in_array($old,['CLOSED','REJECTED','RESOLVED'],true)||$next==='CLOSED')&&$note==='')throw new InvalidArgumentException('A reason is required for closing or reopening.');
            $priority=$fields['internal_priority']??$r['internal_priority'];if(!isset(ss_priorities()[$priority]))throw new InvalidArgumentException('Invalid internal priority.');$private=$fields['internal_note']??$r['internal_note'];$assigned=(int)($fields['assigned_to_user_id']??$r['assigned_to_user_id']);
            if($assigned){$user=ss_get_user($conn,$assigned);if(!$user||$user['status']!=='ACTIVE'||!ss_user_record_is_support_operator($user))throw new InvalidArgumentException('Choose an active support operator.');}
            $changed=$next!==$old||$priority!==$r['internal_priority']||(string)$private!==(string)$r['internal_note']||$assigned!==(int)$r['assigned_to_user_id'];
            if(!$changed)return true;
            ss_history($conn,$id,'SUPPORT_DETAILS_UPDATED',$old,$old,json_encode(['prior_priority'=>$r['internal_priority'],'prior_note'=>$r['internal_note'],'prior_assignee'=>$r['assigned_to_user_id']],JSON_THROW_ON_ERROR),true);
            ss_exec($conn,'UPDATE system_support_requests SET internal_priority=?,internal_note=?,assigned_to_user_id=?,assigned_by_user_id=?,assigned_at=? WHERE id=?',[$priority,$private,$assigned?:null,$assigned?$uid:null,$assigned?date('Y-m-d H:i:s'):null,$id]);
            if($assigned!==(int)$r['assigned_to_user_id']&&$assigned)ss_notify($conn,$id,$assigned,false,'SUPPORT_ASSIGNED','Support assignment','A support request was assigned to you.',true);
            if($next!==$old)ss_notify($conn,$id,(int)$r['requester_user_id'],false,'STATUS_CHANGED','Support update','Your support request status has changed.',in_array($next,['RESOLVED','WAITING_FOR_USER'],true));
        }elseif(in_array($action,['resolution','reopen_request'],true)){
            $choice=$action==='reopen_request'?'reopen':$fields['resolution_action'];
            if((int)$r['requester_user_id']!==$uid&& !($action==='reopen_request'&&ss_is_support_operator()))throw new InvalidArgumentException('Only the requester may confirm resolution.');
            if($action==='resolution'&&$old!=='RESOLVED'||$action==='reopen_request'&&$old!=='CLOSED'||!in_array($choice,['confirm','reopen'],true))throw new InvalidArgumentException('Resolution action is not available.');
            $note=$fields['reason'];if($choice==='reopen'&&$note==='')throw new InvalidArgumentException('Enter the reason for reopening.');$next=$choice==='confirm'?'CLOSED':'IN_PROGRESS';ss_notify($conn,$id,null,true,$choice==='confirm'?'USER_CONFIRMED':'USER_REOPENED','Support follow-up','Requester updated the support resolution.',$choice!=='confirm');
        }elseif($action==='support_rating'){
            $rating=(int)$fields['rating'];if((int)$r['requester_user_id']!==$uid||$old!=='CLOSED'||$rating<1||$rating>5)throw new InvalidArgumentException('Rate your closed request from 1 to 5.');
            $prior=ss_rows($conn,'SELECT * FROM support_ratings WHERE request_id=? FOR UPDATE',[$id]);
            if($prior&&(int)$prior[0]['rating']===$rating&&(string)$prior[0]['additional_feedback']===$fields['additional_feedback']&&$prior[0]['rating_mode']==='SATISFACTION')return true;
            if($prior)ss_history($conn,$id,'PRIOR_RATING',$old,$old,json_encode($prior[0],JSON_THROW_ON_ERROR),true);
            ss_exec($conn,"INSERT INTO support_ratings(request_id,user_id,rating,additional_feedback,rating_mode) VALUES (?,?,?,?,'SATISFACTION') ON DUPLICATE KEY UPDATE rating=VALUES(rating),additional_feedback=VALUES(additional_feedback),rating_mode='SATISFACTION'",[$id,$uid,$rating,$fields['additional_feedback']]);$note='Satisfaction rating saved.';
        }
        if(!$new){$resolved=$next==='RESOLVED'?($r['resolved_at']?:date('Y-m-d H:i:s')):($next==='CLOSED'?$r['resolved_at']:null);$closed=$next==='CLOSED'?($r['closed_at']?:date('Y-m-d H:i:s')):null;
            if($old!==$next&&($r['closed_at']||$r['resolved_at']))ss_history($conn,$id,'PRIOR_RESOLUTION',$old,$next,json_encode(['resolved_at'=>$r['resolved_at'],'closed_at'=>$r['closed_at']],JSON_THROW_ON_ERROR),true);
            ss_exec($conn,'UPDATE system_support_requests SET status=?,resolved_at=?,closed_at=?,workflow_version=workflow_version+1,updated_at=NOW() WHERE id=?',[$next,$resolved,$closed,$id]);
        }
        ss_exec($conn,'INSERT INTO system_support_history(request_id,action_code,actor_user_id,from_status,to_status,note,is_internal,submission_token,payload_hash) VALUES (?,?,?,?,?,?,?,?,?)',[$id,strtoupper($action),$uid,$old,$next,$note,(int)$internal,$token,$hash]);
        return $result;
    });
}
