<?php
/* V2.745: optional per-file expiry, preserving existing record dates and notification reads. */
function br_document_metadata_ready($db){try{return (bool)mysqli_query($db,'SELECT stored_name FROM permit_document_metadata LIMIT 0');}catch(Throwable $e){return false;}}
function br_ensure_document_metadata($db){br_query($db,'CREATE TABLE IF NOT EXISTS permit_document_metadata (stored_name VARCHAR(80) PRIMARY KEY, expiry_override TINYINT(1) NOT NULL DEFAULT 0, expires_on DATE NULL, superseded_by VARCHAR(80) NULL, version INT UNSIGNED NOT NULL DEFAULT 0, updated_by INT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');}
function br_expiry_date($value){
    $value=trim((string)$value);if($value==='')return null;
    if(preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);return $date&&$date->format('Y-m-d')===$value?$value:null;}
    if(preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/D',$value,$m)){if((int)$m[1]<=(int)12&&(int)$m[2]<=12&&(int)$m[1]!==(int)$m[2])return null;$day=(int)$m[1]>12?(int)$m[1]:(int)$m[2];$month=(int)$m[1]>12?(int)$m[2]:(int)$m[1];return checkdate($month,$day,(int)$m[3])?sprintf('%04d-%02d-%02d',$m[3],$month,$day):null;}
    if(preg_match('/[a-z]/i',$value)&&preg_match('/\b\d{4}\b/',$value)){$p=date_parse($value);if(!$p['error_count']&&!$p['warning_count']&&$p['year']&&$p['month']&&$p['day']&&checkdate($p['month'],$p['day'],$p['year']))return sprintf('%04d-%02d-%02d',$p['year'],$p['month'],$p['day']);}
    return null;
}
function br_record_expiry(array $record){$dates=[];foreach($record['template']??[] as $field)if(preg_match('/EXPIR|VALID\s*(UNTIL|TO)|VALIDITY.*(END|TO)/i',$field['label'])){$date=br_expiry_date($record['fields'][$field['key']]??'');if($date)$dates[]=$date;}sort($dates);return $dates[0]??null;}
function br_expiry_state($expiry,$today=null){
    $expiry=br_expiry_date($expiry);if(!$expiry)return ['status'=>'Unknown validity','expiry'=>null,'remindOn'=>null,'days'=>null];
    $zone=new DateTimeZone('Asia/Manila');$now=new DateTimeImmutable($today?:'today',$zone);$date=new DateTimeImmutable($expiry,$zone);
    $year=(int)$date->format('Y');$month=(int)$date->format('n')-3;if($month<1){$year--;$month+=12;}$first=new DateTimeImmutable(sprintf('%04d-%02d-01',$year,$month),$zone);$day=min((int)$date->format('j'),(int)$first->format('t'));$start=sprintf('%04d-%02d-%02d',$year,$month,$day);$days=(int)$now->diff($date)->format('%r%a');
    return ['status'=>$days<0?'Expired':($now->format('Y-m-d')>=$start?'Expiring soon':'Valid'),'expiry'=>$expiry,'remindOn'=>$start,'days'=>$days];
}
function br_apply_document_metadata($db,array &$records){
    $metadata=[];if(br_document_metadata_ready($db))foreach(br_query($db,'SELECT * FROM permit_document_metadata') as $row)$metadata[$row['stored_name']]=$row;
    $visible=[];foreach($records as $r)foreach($r['attachments'] as $a)$visible[$a['storedName']??'']=true;
    foreach($records as &$record)foreach($record['attachments'] as &$a){$m=$metadata[$a['storedName']]??null;$a['expiryExplicit']=$m&&(bool)$m['expiry_override'];$a['expiresOn']=$a['expiryExplicit']?$m['expires_on']:br_record_expiry($record);$a['documentVersion']=$m?(int)$m['version']:0;$a['supersededBy']=$m['superseded_by']??null;$a['superseded']=!empty($a['supersededBy'])&&isset($visible[$a['supersededBy']]);$a['expiryState']=br_expiry_state($a['expiresOn']);}unset($record,$a);
}
function br_find_owned_document($db,$key,$id){foreach(br_data($db)['records'] as $record)if($record['key']===$key)foreach($record['attachments'] as $a)if($a['id']===$id)return [$record,$a];throw new InvalidArgumentException('This document does not belong to the selected record.');}
function br_save_document_expiry($db,array $input,$actor){
    $key=br_text($input,'record_key',180,true);$id=br_text($input,'attachment_id',80,true);$raw=br_text($input,'expires_on',10);$date=br_expiry_date($raw);if($raw!==''&&(!$date||$date!==$raw))throw new InvalidArgumentException('Use a valid YYYY-MM-DD expiration date, or leave it blank.');
    [$record,$a]=br_find_owned_document($db,$key,$id);br_ensure_document_metadata($db);mysqli_begin_transaction($db);
    try{br_query($db,'INSERT IGNORE INTO permit_document_metadata (stored_name,updated_by) VALUES (?,?)',[$a['storedName'],$actor]);$row=br_query($db,'SELECT * FROM permit_document_metadata WHERE stored_name=? FOR UPDATE',[$a['storedName']])[0];if((int)($input['document_version']??-1)!==(int)$row['version'])throw new BranchRecordConflict('This document date changed. Refresh before saving.');if(br_document_deleted($db,$a['storedName']))throw new BranchRecordConflict('The document was removed.');
        br_query($db,'UPDATE permit_document_metadata SET expiry_override=1,expires_on=?,version=version+1,updated_by=? WHERE stored_name=?',[$date,$actor,$a['storedName']]);br_log($db,$record['branchKey'],preg_match('/^[a-f0-9]{64}$/D',$key)?$key:null,'Document expiry updated',json_encode(['file'=>$a['storedName'],'from'=>$a['expiresOn'],'to'=>$date],JSON_THROW_ON_ERROR),$actor);if(!mysqli_commit($db))throw new RuntimeException('Unable to save expiration date.');return $key;
    }catch(Throwable $e){mysqli_rollback($db);throw $e;}
}
function ordesk_add_permit_expiry_notifications($db,array &$items,$today=null){
    if(!function_exists('ordesk_can_access_module')||!ordesk_can_access_module('PERMIT_FILES'))return;
    require_once __DIR__.'/upload.php';require_once __DIR__.'/security.php';if(!function_exists('permit_files_dataset'))require_once __DIR__.'/permit_files.php';require_once __DIR__.'/branch_records.php';
    $data=br_data($db);$branches=[];$types=[];foreach($data['branches'] as $b)$branches[$b['key']]=$b;foreach($data['templates'] as $t)$types[$t['key']]=$t;$seen=[];
    foreach($data['records'] as $r)foreach($r['attachments'] as $a){if($a['superseded']||isset($seen[$a['storedName']]))continue;$state=br_expiry_state($a['expiresOn'],$today);if(!in_array($state['status'],['Expired','Expiring soon'],true))continue;$seen[$a['storedName']]=true;if(!isset($branches[$r['branchKey']],$types[$r['typeKey']]))continue;$b=$branches[$r['branchKey']];$type=$types[$r['typeKey']]['name'];
        $params=['mode'=>'history','branch'=>$b['key'],'area'=>$b['area'],'company'=>$b['companyName'],'type'=>$r['typeKey'],'record'=>$r['key'],'view_document'=>$a['id']];if($r['year'])$params['year']=$r['year'];
        $message='Branch: '.$b['code'].' — '.$b['name'].' · Document: '.$type.' · File: '.$a['originalFilename'].' · Expiration: '.$state['expiry'].' · Days Remaining: '.max(0,$state['days']).($state['days']<0?' ('.abs($state['days']).' days overdue)':'').' · Status: '.($state['status']==='Expiring soon'?'Expiring Soon':'Expired');
        $id=(int)preg_replace('/[^0-9]/','',$a['id']);ordesk_live_add($items,'PERMIT_FILES',$id,$b['code'].' · '.$a['originalFilename'],'DOCUMENT_EXPIRY',$state['status'],$state['status']==='Expired'?'Document Expired':'Document Expiration Reminder',$message,'permit_files.php?'.http_build_query($params),'View Document',85,$state['remindOn'].' 00:00:00',true,$a['storedName'].'|'.$state['expiry']);
        $event=ordesk_live_event_key('PERMIT_FILES',$id,'DOCUMENT_EXPIRY',$state['status'],$a['storedName'].'|'.$state['expiry']);$items[$event]['expiry_date']=$state['expiry'];$items[$event]['days_remaining']=$state['days'];
    }
}
