<?php
require_once __DIR__ . '/field_calendar_profile.php';
/* V2.783: native Head Office and TC-reviewed time off; workbook receipts stay independent. */
require_once __DIR__.'/audit_personnel.php';
require_once __DIR__.'/audit_calendar_instructions.php';
require_once __DIR__.'/audit_schedule_history.php';

function acn_notice() { return 'Head Office and RD/Leave requests are unavailable. Ask the administrator to back up the selected database and apply migrations/audit_calendar_manual_requests.sql after the existing daily/personnel setup.'; }
function acn_ready($conn,$lock=false) {
    try {
        $required = [
            fcal_t('write_guard')=>['id'],
            fcal_t('time_off_requests')=>['id','request_key','employee_id','employee_name','requester_user_id','requester_actor_id','requester_name','requester_actor_name','request_type','date_from','date_to','reason','status','created_at','decision_at','reviewer_user_id','reviewer_actor_id','reviewer_name','reviewer_actor_name','decision_reason'],
            fcal_t('native_daily')=>['id','employee_id','employee_name','activity_date','activity_text','origin','operation_key','request_id','actor_user_id','effective_user_id','actor_name','effective_name','created_at']
        ];
        foreach ($required as $table=>$columns) {
            $found=aper_query($conn,'SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,CHARACTER_MAXIMUM_LENGTH,EXTRA,COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table]);
            if (array_diff($columns,array_column($found,'COLUMN_NAME'))) return false;
            $found=array_column($found,null,'COLUMN_NAME');
            foreach($columns as $column) {
                $c=$found[$column];
                $nullable=in_array($column,['decision_at','reviewer_user_id','reviewer_actor_id','reviewer_name','reviewer_actor_name','decision_reason','request_id'],true);
                $type=$column==='created_at'?'timestamp':($column==='decision_at'?'datetime':(in_array($column,['activity_date','date_from','date_to'],true)?'date':(($column==='id'||str_ends_with($column,'_id'))?'int':(in_array($column,['request_key','operation_key'],true)?'char':'varchar'))));
                if($c['DATA_TYPE']!==$type || $c['IS_NULLABLE']!==($nullable?'YES':'NO'))return false;
                $length=match($column) {'request_key','operation_key'=>64,'reason','decision_reason'=>500,'activity_text'=>190,'status','origin'=>12,'request_type'=>8,default=>160};
                if(in_array($type,['char','varchar'],true)&&(int)$c['CHARACTER_MAXIMUM_LENGTH']<$length)return false;
            }
            if($table!==fcal_t('write_guard') && (strpos($found['id']['EXTRA'],'auto_increment')===false || stripos((string)$found['created_at']['COLUMN_DEFAULT'],'current_timestamp')===false))return false;
            if($table===fcal_t('time_off_requests') && trim((string)$found['status']['COLUMN_DEFAULT'],"'")!=='PENDING')return false;
            if ((aper_query($conn,'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?',[$table])[0]['ENGINE']??'')!=='InnoDB') return false;
        }
        foreach ([fcal_t('write_guard')=>['PRIMARY'=>'id'], fcal_t('time_off_requests')=>['PRIMARY'=>'id','uq_actr_key'=>'request_key'], fcal_t('native_daily')=>['PRIMARY'=>'id','uq_acnd_staff_date'=>'employee_id,activity_date','uq_acnd_operation_staff'=>'operation_key,employee_id,activity_date','uq_acnd_request_date'=>'request_id,activity_date']] as $table=>$indexes) {
            $found=aper_query($conn,'SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols,SUM(SUB_PART IS NOT NULL) partials FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE',[$table]);
            $found=array_column($found,null,'INDEX_NAME');
            foreach($indexes as $name=>$cols) if(($found[$name]['cols']??'')!==$cols || (int)($found[$name]['NON_UNIQUE']??1)!==0 || (int)($found[$name]['partials']??1)!==0) return false;
        }
        return count(aper_query($conn,'SELECT id FROM '.fcal_t('write_guard').' WHERE id=1'.($lock?' FOR UPDATE':'')))===1;
    } catch(Throwable $e) { return false; }
}
function acn_require_ready($conn) { if(!acn_ready($conn))throw new RuntimeException(acn_notice(),503); }
function acn_lock($conn,$required=false) {
    $tables=aper_query($conn,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".fcal_t('write_guard')."','".fcal_t('native_daily')."','".fcal_t('time_off_requests')."')");
    if(!$tables && !$required)return;
    if(!(int)(aper_query($conn,'SELECT @@in_transaction t')[0]['t']??0))throw new RuntimeException('Calendar write requires a transaction.',503);
    // Lock before any snapshot read so a waiter sees the preceding writer's commit.
    if(!acn_ready($conn,true))throw new RuntimeException(acn_notice(),503);
}
function acn_dates($from,$to,$future=true,$today=null) {
    foreach([$from,$to] as $value) {
        if(!is_string($value)||!preg_match('/^(20\d\d|2100)-(\d{2})-(\d{2})$/D',$value,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))throw new RuntimeException('Select valid dates.',422);
    }
    $zone=new DateTimeZone('Asia/Manila');
    $start=new DateTimeImmutable($from,$zone);$end=new DateTimeImmutable($to,$zone);
    $today=$today??(new DateTimeImmutable('today',$zone))->format('Y-m-d');
    if($to<$from || ($future && $from<$today) || $start->diff($end)->days>30)throw new RuntimeException('Use today or future dates, up to 31 consecutive days.',422);
    $days=[];for($d=$start;$d<=$end;$d=$d->modify('+1 day'))$days[]=$d->format('Y-m-d');
    return $days;
}
function acn_text($value,$max,$required=true) {
    if(!is_string($value))throw new RuntimeException('Invalid text input.',422);
    $value=trim($value);
    if(($required && $value==='') || mb_strlen($value)>$max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$value))throw new RuntimeException('Enter valid text within the displayed limit.',422);
    return $value;
}
function acn_key($key) {
    if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key))throw new RuntimeException('Reload the form before saving.',422);
    return $key;
}
function acn_actor($conn) {
    $effective=(int)($_SESSION['user_id']??0);$actor=(int)(ordesk_admin_actor_id()?:$effective);
    $users=array_column(aper_query($conn,"SELECT id,full_name,role,department FROM users WHERE id IN (?,?) AND status='ACTIVE'",[$actor,$effective]),null,'id');
    if(!isset($users[$actor],$users[$effective]) || strtoupper($users[$effective]['role'])!==ordesk_raw_role() || strtoupper($users[$effective]['department'])!==ordesk_current_department())throw new RuntimeException('Account access changed. Sign in again.',403);
    return ['actor'=>$actor,'effective'=>$effective,'actor_name'=>mb_substr($users[$actor]['full_name'],0,160),'effective_name'=>mb_substr($users[$effective]['full_name'],0,160)];
}
function acn_person($conn,$user,$lock=false) {
    $rows=aper_query($conn,"SELECT d.id,d.full_name,d.employee_code FROM ".adir_t('links')." l JOIN ".adir_t('directory')." d ON d.id=l.employee_id JOIN users u ON u.id=l.user_id WHERE l.user_id=? AND d.status='ACTIVE' AND u.status='ACTIVE' AND BINARY u.employee_code=BINARY d.employee_code".($lock?' FOR UPDATE':''),[$user]);
    return count($rows)===1?$rows[0]:null;
}
function acn_require_tc() {
    if(!af_report_coordinator() || !ordesk_can_manage_module(fcal_profile()['module']))throw new RuntimeException(''.fcal_profile()['label'].' TC approval access required.',403);
}
function acn_self_request($conn,array $request,array $actor) {
    if(in_array($actor['effective'],[(int)$request['requester_user_id'],(int)$request['requester_actor_id']],true) || in_array($actor['actor'],[(int)$request['requester_user_id'],(int)$request['requester_actor_id']],true))return true;
    return (bool)aper_query($conn,'SELECT employee_id FROM '.adir_t('links').' WHERE employee_id=? AND user_id IN (?,?)',[$request['employee_id'],$actor['actor'],$actor['effective']]);
}
function acn_conflicts($conn,array $person,array $days,$nativeOnly=false) {
    $out=[];$from=min($days);$to=max($days);$id=(int)$person['id'];
    $end=(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
    foreach(acx_rows($conn,$from,$end) as $row) {
        if($nativeOnly && $row['kind_code']!=='NATIVE')continue;
        if((int)$row['employee_id']===$id || ($row['kind_code']==='IMPORTED' && acd_staff_key($row['correction_id']!==null?$row['employee_name']:$row['source_staff_name'])===acd_staff_key($person['full_name'])))$out[$row['date']]='daily activity';
    }
    if(!$nativeOnly)foreach(aper_query($conn,'SELECT DISTINCT i.inventory_date,i.inventory_end_date FROM '.fcal_t('inventories').' i JOIN '.fcal_t('personnel_assignments').' a ON a.inventory_id=i.id WHERE a.employee_id=? AND i.inventory_date<=? AND COALESCE(i.inventory_end_date,i.inventory_date)>=?',[$id,$to,$from]) as $r)foreach($days as $day)if($day>=$r['inventory_date'] && $day<=($r['inventory_end_date']?:$r['inventory_date']))$out[$day]='branch inventory assignment';
    return $out;
}
function acn_assert_free($conn,array $person,array $days) {
    $conflicts=acn_conflicts($conn,$person,$days);
    if($conflicts)throw new RuntimeException('Schedule conflict for '.$person['full_name'].': '.implode(', ',array_keys($conflicts)).'. Existing schedules were kept.',409);
    $from=min($days);$to=max($days);
    // shortcut: corrected native source dates remain reserved, upgrade with an archival-safe rebooking design.
    $reserved=aper_query($conn,'SELECT activity_date FROM '.fcal_t('native_daily').' WHERE employee_id=? AND activity_date BETWEEN ? AND ?',[(int)$person['id'],$from,$to]);
    foreach($reserved as $row)if(in_array($row['activity_date'],$days,true))throw new RuntimeException('The original Head Office or approved request still reserves '.$row['activity_date'].'. Its correction history is preserved; contact the administrator before reusing that date.',409);
}
function acn_insert_daily($conn,array $person,$day,$text,$origin,$key,$request,array $actor,$note='') {
    aper_query($conn,'INSERT INTO '.fcal_t('native_daily').'(employee_id,employee_name,activity_date,activity_text,origin,operation_key,request_id,actor_user_id,effective_user_id,actor_name,effective_name) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$person['id'],$person['full_name'],$day,$text,$origin,$key,$request,$actor['actor'],$actor['effective'],$actor['actor_name'],$actor['effective_name']]);
    $id=mysqli_insert_id($conn); // read before ash_record inserts its own row
    ash_record($conn,['source_kind'=>'NATIVE','source_id'=>$id,'event'=>'CREATE','date_new'=>$day,'employee_new'=>$person['full_name'],'place_new'=>mb_substr($text,0,190),'reason_remarks'=>$note],$actor);
    return $id;
}
/* V2.857: leave has a pay type; requests made before V2.857 stay LEAVE. request_type is VARCHAR(8). */
function acn_type_label($type) { return ['RD'=>'Rest Day','LWP'=>'Leave with pay','LWOP'=>'Leave without pay'][$type]??'Leave (type not set)'; }
/* The one place that validates the H.O fields (sections, reason, remarks, times) and builds the activity text.
 * Used by acn_create_ho and by the Rest Day -> H.O correction (acx_save). Format is read back by dayKind / ask_ho_parse / live notifications. */
function acn_ho_text(array $post) {
    // V2.834: one H.O. visit can cover several sections; instruction rows keep one code (MULTI when more than one).
    $codes=is_array($post['section_codes']??null)?$post['section_codes']:[];
    foreach($codes as $c)if(!is_string($c)||!isset(aci_active_sections()[$c]))throw new RuntimeException('Choose a department and section.',422);
    $codes=array_values(array_unique($codes));
    $groups=[];foreach(aci_departments() as $dept=>$list)foreach($list as $code=>$label)if(in_array($code,$codes,true))$groups[$dept][]=$label;
    if(!$groups)throw new RuntimeException('Choose at least one department and section.',422);
    $places=[];foreach($groups as $dept=>$labels)$places[]=$dept.' · '.implode(', ',$labels);
    $section=count($codes)===1?$codes[0]:'MULTI';
    $reason=$post['reason_code']??null;
    if(!is_string($reason)||!isset(aci_reasons()[$reason]))throw new RuntimeException('Choose a reason of visit.',422);
    $remarks=acn_text($post['reason_remarks']??'',60,false);
    if($reason==='PI'&&$remarks==='')throw new RuntimeException('Remarks are required for Product Inventory.',422);
    $start=$post['start_time']??null;$end=$post['end_time']??null;
    foreach([$start,$end] as $t)if(!is_string($t)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/',$t))throw new RuntimeException('Enter a valid start and end time.',422);
    if(strcmp($end,$start)<=0)throw new RuntimeException('End time must be after start time.',422);
    $text='H.O - '.implode(' + ',$places).' / '.aci_reasons()[$reason].($remarks!==''?': '.$remarks:'').' / '.$start.'-'.$end;
    // audit_cal_native_daily.activity_text is VARCHAR(190).
    if(mb_strlen($text)>190)throw new RuntimeException('Too many sections for one schedule. Remove some sections or shorten the remarks, or split it into two schedules.',422);
    return ['text'=>$text,'section'=>$section];
}
function acn_create_ho($conn,array $post) {
    acd_require_manage();acd_require_ready($conn);acn_require_ready($conn);ash_require_ready($conn);
    $key=acn_key($post['request_key']??null);$date=$post['activity_date']??null;$days=acn_dates($date,$date,false);
    aci_require_ready($conn);
    ['text'=>$text,'section'=>$section]=acn_ho_text($post);
    $ids=aci_ids($post['staff_ids']??null);
    $instructions=aci_instructions($post['instructions']??null,$ids);
    if(($post['assignment_complete']??'')!=='1')throw new RuntimeException('Incomplete assignment input. Check PHP input limits and retry.',422);
    return aper_tx($conn,function()use($conn,$post,$key,$days,$text,$ids,$section,$instructions) {
        acn_lock($conn,true);$actor=acn_actor($conn);
        $old=aper_query($conn,'SELECT * FROM '.fcal_t('native_daily').' WHERE operation_key=? ORDER BY employee_id',[$key]);
        if($old) {
            if(array_map('intval',array_column($old,'employee_id'))!==$ids)throw new RuntimeException('Form already saved with different staff. Reload it.',409);
            foreach($old as $r)if($r['origin']!=='HO'||$r['activity_date']!==$days[0]||$r['activity_text']!==$text||(int)$r['actor_user_id']!==$actor['actor']||(int)$r['effective_user_id']!==$actor['effective'])throw new RuntimeException('Form already saved with different details. Reload it.',409);
            $saved=aci_load($conn,'NATIVE',array_column($old,'id'));
            foreach($old as $r)if(($saved[$r['id']][$r['employee_id']]??null)!==['section_code'=>$section,'section'=>aci_sections()[$section],'remarks'=>$instructions[(int)$r['employee_id']]])throw new RuntimeException('Form already saved with different instructions. Reload it.',409);
            return count($old);
        }
        foreach($ids as $id) {
            $person=aper_query($conn,"SELECT id,full_name FROM ".adir_t('directory')." WHERE id=? AND status='ACTIVE' FOR UPDATE",[$id])[0]??null;
            if(!$person)throw new RuntimeException('Staff is no longer active. Reload the form.',409);
            acn_assert_free($conn,$person,$days);$dailyId=acn_insert_daily($conn,$person,$days[0],$text,'HO',$key,null,$actor);
            aci_save($conn,'NATIVE',$dailyId,[$id=>$instructions[$id]],$section,$actor);
        }
        return count($ids);
    });
}
function acn_submit($conn,array $post) {
    if(!in_array(ordesk_current_department(), adir_departments(), true)||!af_allowed()||!ordesk_can_manage_module(fcal_profile()['module']))throw new RuntimeException(fcal_profile()['label'].' request access required.',403);
    acd_require_ready($conn);acn_require_ready($conn);
    $type=$post['request_type']??null;if(!in_array($type,['RD','LWP','LWOP'],true))throw new RuntimeException('Select Rest Day, Leave with pay or Leave without pay.',422);
    $key=acn_key($post['request_key']??null);$reason=acn_text($post['reason']??null,500);
    $from=$post['date_from']??null;$to=$post['date_to']??null;
    // Validate literal dates before the transaction; a saved retry can cross midnight.
    $days=acn_dates($from,$to,false);
    return aper_tx($conn,function()use($conn,$type,$key,$reason,$from,$to,$days) {
        acn_lock($conn,true);$actor=acn_actor($conn);
        $old=aper_query($conn,'SELECT * FROM '.fcal_t('time_off_requests').' WHERE request_key=?',[$key])[0]??null;
        if($old) {
            if((int)$old['requester_user_id']!==$actor['effective']||(int)$old['requester_actor_id']!==$actor['actor']||$old['request_type']!==$type||$old['date_from']!==$from||$old['date_to']!==$to||$old['reason']!==$reason)throw new RuntimeException('Request key already used. Reload the form.',409);
            return (int)$old['id'];
        }
        acn_dates($from,$to);
        $person=acn_person($conn,$actor['effective'],true);
        if(!$person)throw new RuntimeException('Your account must be linked to an active '.fcal_profile()['label'].' employee.',403);
        $overlap=aper_query($conn,"SELECT id FROM ".fcal_t('time_off_requests')." WHERE employee_id=? AND status IN ('PENDING','APPROVED') AND date_from<=? AND date_to>=? LIMIT 1",[$person['id'],$to,$from]);
        if($overlap)throw new RuntimeException('A Pending or Approved request already covers these dates.',409);
        acn_assert_free($conn,$person,$days);
        aper_query($conn,'INSERT INTO '.fcal_t('time_off_requests').'(request_key,employee_id,employee_name,requester_user_id,requester_actor_id,requester_name,requester_actor_name,request_type,date_from,date_to,reason) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$key,$person['id'],$person['full_name'],$actor['effective'],$actor['actor'],$actor['effective_name'],$actor['actor_name'],$type,$from,$to,$reason]);
        return (int)mysqli_insert_id($conn);
    });
}
function acn_decide($conn,array $post) {
    acn_require_tc();acd_require_ready($conn);acn_require_ready($conn);ash_require_ready($conn);
    $id=filter_var($post['request_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $status=$post['decision']??null;
    if(!$id||!in_array($status,['APPROVED','REJECTED'],true))throw new RuntimeException('Select a valid request and decision.',422);
    $reason=acn_text($post['decision_reason']??'',500,$status==='REJECTED');
    return aper_tx($conn,function()use($conn,$id,$status,$reason) {
        acn_lock($conn,true);$actor=acn_actor($conn);acn_require_tc();
        $request=aper_query($conn,'SELECT * FROM '.fcal_t('time_off_requests').' WHERE id=? FOR UPDATE',[$id])[0]??null;
        if(!$request)throw new RuntimeException('Request not found.',404);
        if(acn_self_request($conn,$request,$actor))throw new RuntimeException('Another authorized TC must review your request.',403);
        if($request['status']!=='PENDING') {
            if($request['status']===$status && $request['decision_reason']===$reason && (int)$request['reviewer_user_id']===$actor['effective'] && (int)$request['reviewer_actor_id']===$actor['actor'])return $status;
            throw new RuntimeException('This request already has a decision. Reload the queue.',409);
        }
        if($status==='APPROVED') {
            $person=acn_person($conn,$request['requester_user_id'],true);
            if(!$person||(int)$person['id']!==(int)$request['employee_id'])throw new RuntimeException('Requester identity is no longer active or has changed.',409);
            $days=acn_dates($request['date_from'],$request['date_to']);acn_assert_free($conn,$person,$days);
            foreach($days as $day)acn_insert_daily($conn,$person,$day,acn_type_label($request['request_type']),'REQUEST',$request['request_key'],$id,$actor);
        }
        aper_query($conn,'UPDATE '.fcal_t('time_off_requests').' SET status=?,decision_at=NOW(),reviewer_user_id=?,reviewer_actor_id=?,reviewer_name=?,reviewer_actor_name=?,decision_reason=? WHERE id=? AND status=\'PENDING\'',[$status,$actor['effective'],$actor['actor'],$actor['effective_name'],$actor['actor_name'],$reason,$id]);
        return $status;
    });
}
function acn_import_guard($conn,array $rows) {
    if(!acn_ready($conn))return;
    if(!$rows)return;
    $dates=array_column($rows,'activity_date');$end=(new DateTimeImmutable(max($dates)))->modify('+1 day')->format('Y-m-d');
    $existing=acx_rows($conn,min($dates),$end);
    $found=[];
    foreach($rows as $row)foreach($existing as $current) {
        if($row['activity_date']!==$current['date'])continue;
        $samePerson=($row['employee_id']!==null && (int)$row['employee_id']===(int)$current['employee_id']) || ($current['employee_id']===null && ($row['staff_key']??acd_staff_key($row['staff_name']))===acd_staff_key($current['source_staff_name'])) || ($current['kind_code']==='NATIVE' && acd_staff_key($row['staff_name'])===acd_staff_key($current['employee_name']));
        if(!$samePerson)continue;
        if($current['kind_code']==='IMPORTED' && $current['original_date']===$row['activity_date'] && $current['source_staff_key']===$row['staff_key'])continue;
        $why=$current['kind_code']==='NATIVE'?'a manually created or approved entry':($current['correction_id']!==null?'a corrected or moved activity':'an imported activity under the label "'.($current['source_staff_name']??'?').'"');
        $k=$row['staff_name'].'|'.$why;
        $found[$k]=($found[$k]??['n'=>0,'first'=>$row['activity_date'],'name'=>$row['staff_name'],'why'=>$why]);$found[$k]['n']++;
    }
    if($found) {
        $lines=array_map(fn($f)=>$f['name'].' has '.$f['why'].' on '.$f['n'].' day(s), first '.$f['first'],array_slice(array_values($found),0,15));
        throw new RuntimeException('Daily import conflicts with existing schedules (nothing was saved). Make the file label match the system label, then import again. '.implode('; ',$lines).(count($found)>15?'; and '.(count($found)-15).' more.':'.'),409);
    }
}
function acn_inventory_guard($conn,$id) {
    if(!acn_ready($conn))return;
    $inventory=aper_query($conn,'SELECT inventory_date,inventory_end_date,branch_code FROM '.fcal_t('inventories').' WHERE id=?',[$id])[0]??null;
    if(!$inventory||!$inventory['inventory_date'])return;
    $from=$inventory['inventory_date'];$to=$inventory['inventory_end_date']?:$from;
    $staff=array_map('intval',array_column(aper_query($conn,'SELECT employee_id FROM '.fcal_t('personnel_assignments').' WHERE inventory_id=?',[$id]),'employee_id'));
    $tc=af_report_coordinator()&&ordesk_can_manage_module(fcal_profile()['module']);
    // V2.929: an imported RD not linked to a staff id (workbook spelling "ANNIE"/"ANNE") still belongs to the assigned staff; match alias -> first name, as the calendar does.
    $aliases=acal_auditor_aliases();
    $canon=fn($w)=>mb_strtoupper($aliases[$w=mb_strtoupper(trim((string)$w),'UTF-8')]??$w,'UTF-8');
    $names=[];if($staff)foreach(aper_query($conn,'SELECT full_name FROM '.adir_t('directory').' WHERE id IN ('.implode(',',$staff).')') as $n)$names[]=$canon(explode(' ',trim($n['full_name']))[0]);
    foreach(acx_rows($conn,$from,(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d')) as $row) {
        if($row['employee_id']===null) {
            if(!$tc||ask_kind($row['text'])!=='RD'||!in_array($canon($row['source_staff_name']),$names,true))continue;
        } elseif(!in_array((int)$row['employee_id'],$staff,true))continue;
        // A Rest Day never blocks a branch schedule: the TC replaces it (imported or approved), so KPIs do not count RD plus branch.
        if($tc&&ask_kind($row['text'])==='RD') {
            acx_save($conn,['source_kind'=>$row['kind_code'],'source_id'=>$row['id'],'revision'=>(int)$row['correction_id'],'correction_action'=>'REMOVE','branch_codes'=>[$inventory['branch_code']],'change_remarks'=>'Replaced by branch inventory #'.$id],true);
            continue;
        }
        if($row['kind_code']==='NATIVE'||$row['correction_id']!==null)throw new RuntimeException('Inventory assignment conflicts with a daily activity on '.$row['date'].'. Existing schedules were kept.',409);
    }
}
function acn_daily_rows($conn,$from,$to,array $employees=[],$q='') {
    if(!acn_ready($conn)) {
        if(aper_query($conn,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('".fcal_t('native_daily')."','".fcal_t('time_off_requests')."','".fcal_t('write_guard')."') LIMIT 1"))throw new RuntimeException(acn_notice(),503);
        return [];
    }
    $out=[];foreach(acx_rows($conn,$from,$to) as $row) {
        if($row['kind_code']!=='NATIVE')continue;
        if($employees&&!in_array((string)$row['employee_id'],array_map('strval',$employees),true))continue;
        $item=acx_payload($row);
        if($q!==''&&mb_stripos($item['text'].' '.$item['staff_name'],$q)===false)continue;
        $out[]=$item;
    }
    usort($out,fn($a,$b)=>[$a['date'],$a['staff_name'],$a['id']]<=>[$b['date'],$b['staff_name'],$b['id']]);return $out;
}
