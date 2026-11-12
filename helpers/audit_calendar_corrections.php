<?php
/* TC corrections preserve source rows, import receipts and request decisions. */
function acx_ready($conn) {
    try {
        $table=aper_query($conn,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_cal_activity_corrections'");
        if (($table[0]['ENGINE']??'')!=='InnoDB') return false;
        $cols=array_column(aper_query($conn,"SELECT COLUMN_NAME,DATA_TYPE,IS_NULLABLE,CHARACTER_MAXIMUM_LENGTH,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_cal_activity_corrections'"),null,'COLUMN_NAME');
        $required=['id'=>['int','NO',0],'source_kind'=>['varchar','NO',8],'source_id'=>['int','NO',0],'action'=>['varchar','NO',8],'activity_date'=>['date','NO',0],'employee_id'=>['int','YES',0],'employee_name'=>['varchar','NO',160],'activity_text'=>['text','NO',65535],'actor_user_id'=>['int','NO',0],'effective_user_id'=>['int','NO',0],'actor_name'=>['varchar','NO',160],'effective_name'=>['varchar','NO',160],'created_at'=>['timestamp','NO',0]];
        foreach($required as $column=>[$type,$nullable,$length])if(!isset($cols[$column])||$cols[$column]['DATA_TYPE']!==$type||$cols[$column]['IS_NULLABLE']!==$nullable||(int)$cols[$column]['CHARACTER_MAXIMUM_LENGTH']<$length)return false;
        if(strpos($cols['id']['EXTRA'],'auto_increment')===false)return false;
        $indexes=array_column(aper_query($conn,"SELECT INDEX_NAME,NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) cols,SUM(SUB_PART IS NOT NULL) partials FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='audit_cal_activity_corrections' GROUP BY INDEX_NAME,NON_UNIQUE"),null,'INDEX_NAME');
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
    foreach(['IMPORTED'=>'audit_cal_daily_activities','NATIVE'=>'audit_cal_native_daily'] as $kind=>$table) {
        $join=" LEFT JOIN audit_cal_activity_corrections c ON c.id=(SELECT MAX(x.id) FROM audit_cal_activity_corrections x WHERE x.source_kind='".$kind."' AND x.source_id=a.id) ";
        $columns=$kind==='IMPORTED'?'a.source_staff_name,a.source_staff_key,a.source_sheet,a.source_cell,a.batch_id,NULL AS origin,NULL AS request_id':'a.employee_name AS source_staff_name,NULL AS source_staff_key,NULL AS source_sheet,NULL AS source_cell,NULL AS batch_id,a.origin,a.request_id';
        $sql="SELECT a.id, a.activity_date AS original_date,a.employee_id AS original_employee_id,a.activity_text AS original_text,".$columns.",c.id AS correction_id,c.action,c.activity_date AS correction_date,c.employee_id AS correction_employee_id,c.employee_name AS correction_employee_name,c.activity_text AS correction_text,a.employee_name AS original_employee_name,d.full_name AS directory_name FROM ".$table." a ".$join." LEFT JOIN audit_directory d ON d.id=COALESCE(c.employee_id,a.employee_id) WHERE (c.id IS NULL OR c.action<>'REMOVE') AND COALESCE(c.activity_date,a.activity_date)>=? AND COALESCE(c.activity_date,a.activity_date)<?";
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
    $source=$native?($row['origin']==='HO'?'Head Office':'Approved request #'.$row['request_id']):trim(($row['source_sheet']??'').' · '.($row['source_cell']??''),' ·');
    return ['id'=>'daily:'.($native?'native:':'').$row['id'],'kind'=>'daily','date'=>$row['date'],'text'=>$row['text'],
        'staff_name'=>$row['employee_name']?:$row['source_staff_name'],'source_staff_name'=>$row['source_staff_name'],
        'source_sheet'=>$source,'source_cell'=>'','source_label'=>$source.($row['correction_id']!==null?' (corrected)':''),
        'native'=>$native,'employee_id'=>$row['employee_id']===null?null:(string)$row['employee_id'],
        'revision'=>(string)($row['correction_id']??'0'),'instruction'=>$row['instruction']??null];
}
/* $converted: only save_entry passes true, when a daily activity is replaced by a branch inventory (not a cancel). */
function acx_save($conn,array $post,$converted=false) {
    acn_require_tc(); acd_require_ready($conn); acn_require_ready($conn); acx_require_ready($conn); ash_require_ready($conn);
    $kind=$post['source_kind']??'';$id=filter_var($post['source_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $revision=filter_var($post['revision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);
    $action=$post['correction_action']??'';
    if(!in_array($kind,['IMPORTED','NATIVE'],true)||!$id||$revision===false||!in_array($action,['EDIT','REMOVE'],true))throw new RuntimeException('Invalid activity action.',422);
    return aper_tx($conn,function()use($conn,$post,$kind,$id,$revision,$action,$converted) {
        acn_lock($conn,true); acn_require_tc(); $actor=acn_actor($conn);
        $table=$kind==='IMPORTED'?'audit_cal_daily_activities':'audit_cal_native_daily';
        $original=aper_query($conn,'SELECT * FROM '.$table.' WHERE id=? FOR UPDATE',[$id])[0]??null;
        if(!$original)throw new RuntimeException('Activity no longer exists.',404);
        $last=aper_query($conn,'SELECT * FROM audit_cal_activity_corrections WHERE source_kind=? AND source_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE',[$kind,$id])[0]??null;
        if((int)($last['id']??0)!==$revision||($last['action']??'')==='REMOVE')throw new RuntimeException('Activity changed. Reload the Calendar.',409);
        $date=$last['activity_date']??$original['activity_date'];
        $employee=$last['employee_id']??$original['employee_id'];
        $name=$last['employee_name']??($original['employee_name']?:($original['source_staff_name']??''));
        $text=$last['activity_text']??$original['activity_text'];
        $before=['date'=>$date,'name'=>$name,'text'=>$text];
        if($action==='EDIT') {
            $date=$post['activity_date']??null;if(!acd_valid_date($date))throw new RuntimeException('Select a valid date.',422);
            $employee=filter_var($post['employee_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if(!$employee)throw new RuntimeException('Select an active staff member.',422);
            $person=aper_query($conn,"SELECT id,full_name,status FROM audit_directory WHERE id=? FOR UPDATE",[$employee])[0]??null;
            if(!$person||($person['status']!=='ACTIVE'&&(int)$employee!==(int)($last['employee_id']??$original['employee_id'])))throw new RuntimeException('Choose an active staff member.',409);
            $name=$person['full_name'];$text=acn_text($post['activity_text']??null,65535);
            if(strlen($text)>65535)throw new RuntimeException('Activity text is too long.',422);
            $previousDate=$last['activity_date']??$original['activity_date'];
            $previousEmployee=$last['employee_id']??$original['employee_id'];
            if($date!==$previousDate || (int)$employee!==(int)$previousEmployee) {
                foreach(acx_rows($conn,$date,(new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d')) as $other) {
                    if($other['kind_code']===$kind&&(int)$other['id']===$id)continue;
                    if((int)$other['employee_id']===$employee || ($other['employee_id']===null && acd_staff_key($other['source_staff_name'])===acd_staff_key($name)))throw new RuntimeException('Staff already has a daily activity on that date.',409);
                }
                $inventory=aper_query($conn,'SELECT i.id FROM audit_cal_inventories i JOIN audit_cal_personnel_assignments a ON a.inventory_id=i.id WHERE a.employee_id=? AND i.inventory_date<=? AND COALESCE(i.inventory_end_date,i.inventory_date)>=? LIMIT 1',[$employee,$date,$date]);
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
        aper_query($conn,'INSERT INTO audit_cal_activity_corrections(source_kind,source_id,action,activity_date,employee_id,employee_name,activity_text,actor_user_id,effective_user_id,actor_name,effective_name) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$kind,$id,$action,$date,$employee,$name,$text,$actor['actor'],$actor['effective'],$actor['actor_name'],$actor['effective_name']]);
        $removed=$action==='REMOVE';
        ash_record($conn,['source_kind'=>$kind,'source_id'=>$id,'event'=>$removed&&!$converted?'CANCEL':'EDIT',
            'date_old'=>$before['date'],'date_new'=>$removed?($converted?$before['date']:null):$date,
            'employee_old'=>$before['name'],'employee_new'=>$removed?($converted?$before['name']:''):$name,
            'place_old'=>mb_substr($before['text'],0,190),'place_new'=>$converted?'Replaced by branch inventory':($removed?'':mb_substr($text,0,190)),
            'reason_code'=>$post['change_reason']??'','reason_remarks'=>$post['change_remarks']??''],$actor);
        return $action;
    });
}
