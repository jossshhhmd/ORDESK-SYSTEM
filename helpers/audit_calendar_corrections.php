<?php
require_once __DIR__ . '/field_output.php';
require_once __DIR__ . '/field_calendar_profile.php';
/* TC corrections preserve source rows, import receipts and request decisions. */
require_once __DIR__ . '/audit_schedule_kpi.php'; // ask_kind(): the one Rest Day test shared with the KPIs
function acx_ready($conn) {
    try {
        $table=aper_query($conn,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('activity_corrections')."'");
        if (($table[0]['ENGINE']??'')!=='InnoDB') return false;
        $cols=array_column(aper_query($conn,"SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,CHARACTER_MAXIMUM_LENGTH,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('activity_corrections')."'"),null,'COLUMN_NAME');
        $required=['id'=>['int','NO',0],'source_kind'=>['varchar','NO',8],'source_id'=>['int','NO',0],'action'=>['varchar','NO',8],'activity_date'=>['date','NO',0],'employee_id'=>['int','YES',0],'employee_name'=>['varchar','NO',160],'activity_text'=>['text','NO',65535],'actor_user_id'=>['int','NO',0],'effective_user_id'=>['int','NO',0],'actor_name'=>['varchar','NO',160],'effective_name'=>['varchar','NO',160],'created_at'=>['timestamp','NO',0]];
        foreach($required as $column=>[$type,$nullable,$length])if(!isset($cols[$column])||$cols[$column]['DATA_TYPE']!==$type||$cols[$column]['IS_NULLABLE']!==$nullable||(int)$cols[$column]['CHARACTER_MAXIMUM_LENGTH']<$length)return false;
        if(strpos($cols['id']['EXTRA'],'auto_increment')===false)return false;
        $indexes=array_column(aper_query($conn,"SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols,SUM(SUB_PART IS NOT NULL) partials FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('activity_corrections')."' GROUP BY INDEX_NAME,NON_UNIQUE"),null,'INDEX_NAME');
        foreach(['PRIMARY'=>['id',0],'idx_acac_source'=>['source_kind,source_id,id',1],'idx_acac_staff_date'=>['employee_id,activity_date',1]] as $index=>[$columns,$unique])if(($indexes[$index]['cols']??'')!==$columns||(int)($indexes[$index]['NON_UNIQUE']??-1)!==$unique||(int)($indexes[$index]['partials']??1)!==0)return false;
        return true;
    } catch(Throwable $e) { return false; }
}
function acx_require_ready($conn) {
    if(!acx_ready($conn))throw new RuntimeException('Activity corrections are unavailable. Back up the selected database and apply migrations/audit_calendar_activity_corrections.sql.',503);
}
function acx_rows($conn,$from,$to) {
    acx_require_ready($conn);
    $out=[];
    foreach(['IMPORTED'=>fcal_t('daily_activities'),'NATIVE'=>fcal_t('native_daily')] as $kind=>$table) {
        $join=" LEFT JOIN ".fcal_t('activity_corrections')." c ON c.id=(SELECT MAX(x.id) FROM ".fcal_t('activity_corrections')." x WHERE x.source_kind='".$kind."' AND x.source_id=a.id) ";
        $columns=$kind==='IMPORTED'?'a.source_staff_name,a.source_staff_key,a.source_sheet,a.source_cell,a.batch_id,NULL AS origin,NULL AS request_id':'a.employee_name AS source_staff_name,NULL AS source_staff_key,NULL AS source_sheet,NULL AS source_cell,NULL AS batch_id,a.origin,a.request_id';
        $sql="SELECT a.id, a.activity_date AS original_date,a.employee_id AS original_employee_id,a.activity_text AS original_text,".$columns.",c.id AS correction_id,c.action,c.activity_date AS correction_date,c.employee_id AS correction_employee_id,c.employee_name AS correction_employee_name,c.activity_text AS correction_text,a.employee_name AS original_employee_name,d.full_name AS directory_name FROM ".$table." a ".$join." LEFT JOIN ".adir_t('directory')." d ON d.id=COALESCE(c.employee_id,a.employee_id) WHERE (c.id IS NULL OR c.action<>'REMOVE') AND COALESCE(c.activity_date,a.activity_date)>=? AND COALESCE(c.activity_date,a.activity_date)<?";
        foreach(aper_query($conn,$sql,[$from,$to]) as $row) {
            $changed=$row['correction_id']!==null;
            $row['kind_code']=$kind;
            $row['date']=$changed?$row['correction_date']:$row['original_date'];
            $row['employee_id']=$changed?$row['correction_employee_id']:$row['original_employee_id'];
            $row['employee_name']=$row['directory_name']?:($changed?$row['correction_employee_name']:$row['original_employee_name']);
            $row['text']=$changed?$row['correction_text']:$row['original_text'];
            $out[]=$row;
        }
    }
    $nativeIds=array_column(array_filter($out,fn($r)=>$r['kind_code']==='NATIVE'),'id');
    $instructions=aci_load($conn,'NATIVE',$nativeIds);
    foreach($out as &$row)$row['instruction']=$row['kind_code']==='NATIVE'?($instructions[$row['id']][(int)$row['employee_id']]??null):null;
    unset($row);
    return $out;
}
function acx_payload(array $row) {
    $native=$row['kind_code']==='NATIVE';
    $source=$native?($row['origin']==='HO'?'Head Office':($row['origin']==='MOVE'?'Moved Rest Day':($row['origin']==='MANUAL'?'Entered by Team Coordinator':'Approved request #'.$row['request_id']))):trim(($row['source_sheet']??'').' · '.($row['source_cell']??''),' ·');
    return ['id'=>'daily:'.($native?'native:':'').$row['id'],'kind'=>'daily','date'=>$row['date'],'text'=>$row['text'],
        'staff_name'=>$row['employee_name']?:$row['source_staff_name'],'source_staff_name'=>$row['source_staff_name'],
        'source_sheet'=>$source,'source_cell'=>'','source_label'=>$source.($row['correction_id']!==null?' (corrected)':''),
        'native'=>$native,'employee_id'=>$row['employee_id']===null?null:(string)$row['employee_id'],
        'revision'=>(string)($row['correction_id']??'0'),'instruction'=>$row['instruction']??null];
}
/* $converted: only save_entry passes true, when a daily activity is replaced by a branch inventory (not a cancel).
 * $reverting: only revert_conversion passes true (it already checked the last REMOVE was this inventory's conversion): the EDIT may follow that REMOVE and never takes the Rest Day replace/move rules. */
function acx_save($conn,array $post,$converted=false,$reverting=false) {
    acn_require_tc(); acd_require_ready($conn); acn_require_ready($conn); acx_require_ready($conn); ash_require_ready($conn);
    $kind=$post['source_kind']??'';$id=filter_var($post['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $revision=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $action=$post['correction_action']??'';
    if(!in_array($kind,['IMPORTED','NATIVE'],true)||!$id||$revision===false||!in_array($action,['EDIT','REMOVE'],true))throw new RuntimeException('Invalid activity action.',422);
    return aper_tx($conn,function()use($conn,$post,$kind,$id,$revision,$action,$converted,$reverting) {
        acn_lock($conn,true); acn_require_tc(); $actor=acn_actor($conn);
        $table=$kind==='IMPORTED'?fcal_t('daily_activities'):fcal_t('native_daily');
        $original=aper_query($conn,'SELECT * FROM '.$table.' WHERE id=? FOR UPDATE',[$id])[0]??null;
        if(!$original)throw new RuntimeException('Activity no longer exists.',404);
        $last=aper_query($conn,'SELECT * FROM '.fcal_t('activity_corrections').' WHERE source_kind=? AND source_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE',[$kind,$id])[0]??null;
        if((int)($last['id']??0)!==$revision||(($last['action']??'')==='REMOVE'&&!$reverting))throw new RuntimeException('Activity changed. Reload the Calendar.',409);
        $date=$last['activity_date']??$original['activity_date'];
        $employee=$last['employee_id']??$original['employee_id'];
        $name=$last['employee_name']??($original['employee_name']?:($original['source_staff_name']??''));
        $text=$last['activity_text']??$original['activity_text'];
        $before=['date'=>$date,'name'=>$name,'text'=>$text];
        // Rest Day change: the Rest Day is replaced (not counted again); an optional new Rest Day is created. TC decides; nothing here blocks on other schedules.
        $wasRd=ask_kind($text)==='RD';
        // rd_change only applies to an EDIT: On-site is saved as a conversion (REMOVE + new inventory) and Remove just removes, so the radio value is ignored there.
        $rdPick=$action==='EDIT'&&is_string($post['rd_change']??null)&&!in_array($post['rd_change'],['','keep'],true);
        $rd=!$reverting&&$wasRd&&($converted||$rdPick);
        $newRd=$rd&&is_string($post['rd_new_date']??null)&&trim($post['rd_new_date'])!==''&&empty($post['rd_none'])?trim($post['rd_new_date']):'';
        if($newRd!==''&&(!acd_valid_date($newRd)||$newRd===$before['date']))throw new RuntimeException('Select a different valid date for the new Rest Day.',422);
        if($action==='EDIT') {
            $date=$post['activity_date']??null;if(!acd_valid_date($date))throw new RuntimeException('Select a valid date.',422);
            $employee=filter_var($post['employee_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$employee)throw new RuntimeException('Select an active staff member.',422);
            $person=aper_query($conn,"SELECT id,full_name,status FROM ".adir_t('directory')." WHERE id=? FOR UPDATE",[$employee])[0]??null;
            if(!$person||($person['status']!=='ACTIVE'&&(int)$employee!==(int)($last['employee_id']??$original['employee_id'])))throw new RuntimeException('Choose an active staff member.',409);
            $name=$person['full_name'];
            // Rest Day -> H.O: the text is built server-side from the H.O fields, same function as Add schedule > Head Office.
            if($rdPick&&($post['rd_change']??'')==='ho'){aci_require_ready($conn);$text=acn_ho_text($post)['text'];}
            else $text=acn_text($post['activity_text']??null,65535);
            if(strlen($text)>65535)throw new RuntimeException('Activity text is too long.',422);
            if($rd&&($date!==$before['date']||ask_kind($text)==='RD'))throw new RuntimeException('Choose what replaces the Rest Day. Use "Reschedule Rest Day to" to move it.',422);
            $previousDate=$last['activity_date']??$original['activity_date'];
            $previousEmployee=$last['employee_id']??$original['employee_id'];
            if($reverting || $date!==$previousDate || (int)$employee!==(int)$previousEmployee) { // reverting: the person is back on that day, so recheck other dailies/inventories
                foreach(acx_rows($conn,$date,(new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')) as $other) {
                    if($other['kind_code']===$kind&&(int)$other['id']===$id)continue;
                    if((int)$other['employee_id']===$employee || ($other['employee_id']===null && acd_staff_key($other['source_staff_name'])===acd_staff_key($name)))throw new RuntimeException('Staff already has a daily activity on that date.',409);
                }
                $inventory=aper_query($conn,'SELECT i.id FROM '.fcal_t('inventories').' i JOIN '.fcal_t('personnel_assignments').' a ON a.inventory_id=i.id WHERE a.employee_id=? AND i.inventory_date<=? AND COALESCE(i.inventory_end_date,i.inventory_date)>=? LIMIT 1',[$employee,$date,$date]);
                if($inventory)throw new RuntimeException('Staff has a branch inventory on that date.',409);
            }
        }
        if($kind==='NATIVE'&&$action==='EDIT') {
            $saved=aci_load($conn,'NATIVE',[$id]);
            $previous=(int)($last['employee_id']??$original['employee_id']);
            if($saved) {
                $current=$saved[$id][$previous]??null;
                if(!$current)throw new RuntimeException('The current assignment instruction is unavailable. Contact your administrator.',503);
                if((int)$employee!==$previous||array_key_exists('instruction_remarks',$post)) {
                    $remarks=aci_instructions([(int)$employee=>$post['instruction_remarks']??null],[(int)$employee],true);
                    aci_save($conn,'NATIVE',$id,$remarks,$current['section_code'],$actor);
                }
            }
        }
        aper_query($conn,'INSERT INTO '.fcal_t('activity_corrections').'(source_kind,source_id,action,activity_date,employee_id,employee_name,activity_text,actor_user_id,effective_user_id,actor_name,effective_name) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$kind,$id,$action,$date,$employee,$name,$text,$actor['actor'],$actor['effective'],$actor['actor_name'],$actor['effective_name']]);
        $removed=$action==='REMOVE';
        // History note "RD moved <old> -> <new>" / "RD removed <old>": read back by the staff notice in live_notifications.php.
        $note=!$rd?'':($newRd!==''?'RD moved '.$before['date'].' -> '.$newRd:'RD removed '.$before['date']);
        $remarks=is_string($post['change_remarks']??null)?trim($post['change_remarks']):'';
        $code=$converted&&is_array($post['branch_codes']??null)&&is_string(reset($post['branch_codes']))?strtoupper(mb_substr(trim(reset($post['branch_codes'])),0,30)):'';
        ash_record($conn,['source_kind'=>$kind,'source_id'=>$id,'event'=>$removed&&!$converted?'CANCEL':'EDIT',
            'date_old'=>$before['date'],'date_new'=>$removed?($converted?$before['date']:null):$date,
            'employee_old'=>$before['name'],'employee_new'=>$removed?($converted?$before['name']:''):$name,
            'place_old'=>mb_substr($before['text'],0,190),'place_new'=>$converted?'Replaced by branch inventory'.($code!==''?': '.$code:''):($removed?'':mb_substr($text,0,190)),
            'reason_code'=>$post['change_reason']??'','reason_remarks'=>$note!==''&&$remarks!==''?$note.'; '.$remarks:$note.$remarks],$actor);
        if($newRd!=='') {
            if($employee===null)throw new RuntimeException('Link this activity to a staff member before moving the Rest Day.',422);
            // shortcut: uq_acnd_staff_date allows one Head Office/request row per staff and day, so a native row on the new date cannot be doubled; upgrade needs a schema change.
            if(aper_query($conn,'SELECT 1 FROM '.fcal_t('native_daily').' WHERE employee_id=? AND activity_date=? LIMIT 1',[$employee,$newRd]))throw new RuntimeException('A Head Office or approved-request record is already tied to that date for this staff. Pick another date, or tick "No replacement Rest Day".',409);
            acn_insert_daily($conn,['id'=>$employee,'full_name'=>$name],$newRd,'Rest Day · moved from '.date('M j',strtotime($before['date'])),'MOVE',bin2hex(random_bytes(32)),null,$actor,$note);
        }
        // Approved request: show it as rescheduled in My RD/Leave Requests and RD/Leave Review. status is VARCHAR(12).
        if($wasRd&&$kind==='NATIVE'&&$original['origin']==='REQUEST'&&(int)$original['request_id']>0) {
            if($reverting&&$date===$before['date']&&ask_kind($text)==='RD')aper_query($conn,"UPDATE ".fcal_t('time_off_requests')." SET status='APPROVED' WHERE id=? AND status='RESCHEDULED'",[(int)$original['request_id']]); // back to the approved Rest Day
            elseif($removed||$date!==$before['date']||ask_kind($text)!=='RD')aper_query($conn,"UPDATE ".fcal_t('time_off_requests')." SET status='RESCHEDULED' WHERE id=? AND status='APPROVED'",[(int)$original['request_id']]);
        }
        return $action;
    });
}

/* V2.867 Delete data: TC/System Admin permanently delete daily activities with their reports, instructions and corrections.
 * Schedule history rows and uploaded workbook files are kept. Request-backed rows are cancelled from TC Review instead. */
function acx_require_delete_access() {
    if(!(ordesk_is_admin()||af_report_coordinator())||!ordesk_can_manage_module(fcal_profile()['module']))throw new RuntimeException('Only the '.fcal_profile()['label'].' Team Coordinator or System Admin can delete data.',403);
}
function acx_delete_candidates($conn,array $staffIds,$from,$to,$kind) {
    if(!acd_valid_date($from)||!acd_valid_date($to)||$to<$from)throw new RuntimeException('Select a valid From and To date.',422);
    $end=(new DateTimeImmutable($to))->modify('+1 day');
    if((new DateTimeImmutable($from))->diff($end)->days>366)throw new RuntimeException('Use a date range of up to 366 days.',422);
    if(!in_array($kind,['NATIVE','IMPORTED','BOTH'],true))throw new RuntimeException('Choose which activities to match.',422);
    $staff=array_flip(array_map('intval',$staffIds));
    $rows=array_values(array_filter(acx_rows($conn,$from,$end->format('Y-m-d')),fn($r)=>($kind==='BOTH'||$r['kind_code']===$kind)&&(!$staff||isset($staff[(int)$r['employee_id']]))));
    usort($rows,fn($a,$b)=>[$a['date'],$a['employee_name']?:$a['source_staff_name'],$a['kind_code'],(int)$a['id']]<=>[$b['date'],$b['employee_name']?:$b['source_staff_name'],$b['kind_code'],(int)$b['id']]);
    $total=count($rows);$rows=array_slice($rows,0,500);
    $reportKeys=array_map(fn($r)=>acx_payload($r)['id'],$rows);
    $reported=[];
    if($reportKeys&&aper_query($conn,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('daily_reports')."'"))
        $reported=array_flip(array_column(aper_query($conn,'SELECT DISTINCT activity_key FROM '.fcal_t('daily_reports').' WHERE activity_key IN ('.implode(',',array_fill(0,count($reportKeys),'?')).')',$reportKeys),'activity_key'));
    if($reportKeys&&fo_ready($conn))$reported+=array_flip(array_column(aper_query($conn,'SELECT DISTINCT activity_key FROM '.fo_t('outputs').' WHERE activity_key IN ('.implode(',',array_fill(0,count($reportKeys),'?')).')',$reportKeys),'activity_key'));
    $instructions=aci_load($conn,'NATIVE',array_column(array_filter($rows,fn($r)=>$r['kind_code']==='NATIVE'),'id'));
    $out=[];
    foreach($rows as $i=>$r) {
        $native=$r['kind_code']==='NATIVE';
        $out[]=['key'=>$r['kind_code'].':'.$r['id'],'date'=>$r['date'],'staff_name'=>$r['employee_name']?:(string)$r['source_staff_name'],'text'=>$r['text'],
            'has_report'=>isset($reported[$reportKeys[$i]]),'has_instruction'=>$native&&!empty($instructions[$r['id']]),
            'blocked'=>$native&&$r['request_id']!==null?'This came from a request. Cancel it from TC Review instead.':''];
    }
    return ['rows'=>$out,'total'=>$total];
}
/* $filter (staff, from, to, kind) is the bulk tool's filter: every key must still match it. Per-record delete passes null. */
function acx_delete_permanent($conn,array $keys,?array $filter=null) {
    acx_require_delete_access(); acx_require_ready($conn); ash_require_ready($conn);
    $keys=array_values(array_unique(array_filter($keys,'is_string')));
    if(!$keys||count($keys)>500)throw new RuntimeException('Select from 1 to 500 records.',422);
    $parsed=[];
    foreach($keys as $key) {
        if(!preg_match('/^(NATIVE|IMPORTED):([1-9]\d{0,9})$/D',$key,$m))throw new RuntimeException('Invalid record. Reload and try again.',422);
        $parsed[]=[$m[1],(int)$m[2]];
    }
    return aper_tx($conn,function()use($conn,$keys,$parsed,$filter) {
        acn_lock($conn,true); acx_require_delete_access(); $actor=acn_actor($conn);
        if($filter!==null) {
            $allowed=[];
            foreach(acx_delete_candidates($conn,(array)($filter['staff']??[]),(string)($filter['from']??''),(string)($filter['to']??''),(string)($filter['kind']??''))['rows'] as $r)if($r['blocked']==='')$allowed[$r['key']]=true;
            foreach($keys as $key)if(!isset($allowed[$key]))throw new RuntimeException('Some records are outside the filter. Press Show matches again.',422);
        }
        $hasReports=(bool)aper_query($conn,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='".fcal_t('daily_reports')."'");
        $hasInstructions=aci_ready($conn);
        $purge=function($table,$where,array $values)use($conn) {
            $n=(int)aper_query($conn,'SELECT COUNT(*) n FROM '.$table.' WHERE '.$where,$values)[0]['n'];
            if($n)aper_query($conn,'DELETE FROM '.$table.' WHERE '.$where,$values);
            return $n;
        };
        $total=['activities'=>0,'reports'=>0,'instructions'=>0,'corrections'=>0];
        foreach($parsed as [$kind,$id]) {
            $table=$kind==='IMPORTED'?fcal_t('daily_activities'):fcal_t('native_daily');
            $row=aper_query($conn,'SELECT * FROM '.$table.' WHERE id=? FOR UPDATE',[$id])[0]??null;
            if(!$row)throw new RuntimeException('An activity no longer exists. Reload and try again.',404);
            if($kind==='NATIVE'&&$row['request_id']!==null)throw new RuntimeException('This came from a request. Cancel it from TC Review instead.',409);
            $last=aper_query($conn,'SELECT activity_date,employee_name,activity_text FROM '.fcal_t('activity_corrections').' WHERE source_kind=? AND source_id=? ORDER BY id DESC LIMIT 1',[$kind,$id])[0]??null;
            $n=['reports'=>($hasReports?$purge(fcal_t('daily_reports'),'activity_key=?',['daily:'.($kind==='NATIVE'?'native:':'').$id]):0)+fo_purge($conn,['daily:'.($kind==='NATIVE'?'native:':'').$id]),
                'instructions'=>$kind==='NATIVE'&&$hasInstructions?$purge(fcal_t('assignment_instructions'),"source_kind='NATIVE' AND source_id=?",[$id]):0,
                'corrections'=>$purge(fcal_t('activity_corrections'),'source_kind=? AND source_id=?',[$kind,$id])];
            aper_query($conn,'DELETE FROM '.$table.' WHERE id=?',[$id]);
            ash_record($conn,['source_kind'=>$kind,'source_id'=>$id,'event'=>'DATA_DELETE','date_old'=>$last['activity_date']??$row['activity_date'],
                'employee_old'=>$last['employee_name']??($row['employee_name']?:($row['source_staff_name']??'')),
                'place_old'=>mb_substr((string)($last['activity_text']??$row['activity_text']),0,190),'snapshot'=>['row'=>$row,'deleted'=>$n]],$actor);
            $total['activities']++;
            foreach($n as $k=>$v)$total[$k]+=$v;
        }
        return $total;
    });
}
