<?php
/* Rest Day change / reschedule: 3 scenarios on a disposable database (dropped at the end). */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__.'/../../helpers/audit_field_operations.php';
require_once __DIR__.'/../../helpers/audit_branch_catalog.php';
function ordesk_is_admin(){return false;}
function ordesk_can_manage_audit_personnel(){return true;}
function ordesk_current_department(){return 'AUDIT';}
function ordesk_raw_role(){return 'TC';}
function ordesk_can_manage_module($module){return true;}
function ordesk_admin_actor_id(){return 1;}
function check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);}
function migration($conn,$file){$sql=file_get_contents(__DIR__.'/../../migrations/'.$file);$conn->multi_query($sql);do{if($r=$conn->store_result())$r->free();}while($conn->more_results()&&$conn->next_result());}
$fixture='ordesk_test_rdchange_'.bin2hex(random_bytes(6));
check(preg_match('/^ordesk_test_rdchange_[a-f0-9]{12}$/D',$fixture)===1,'isolated database name');
$conn=new mysqli('127.0.0.1','root','');
$created=false;
try {
    $conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;$conn->select_db($fixture);
    foreach(['audit_directory','users','audit_personnel_links','audit_personnel_schema','audit_cal_personnel_assignments','audit_cal_inventories','audit_cal_logs','audit_cal_field_events','audit_cal_settings'] as $table)$conn->query("CREATE TABLE `$table` LIKE `monitoring_system`.`$table`");
    $conn->query('INSERT INTO audit_personnel_schema(version) VALUES(2688)');
    foreach(['audit_calendar_manual_requests.sql','audit_calendar_activity_corrections.sql','audit_calendar_daily_activities.sql','V2_856_audit_schedule_history.sql','V2_856_audit_master_items.sql','audit_calendar_assignment_instructions.sql'] as $m)migration($conn,$m);
    for($i=1;$i<=3;$i++) {
        aper_query($conn,"INSERT INTO audit_directory(id,employee_code,full_name,status) VALUES(?,?,?,'ACTIVE')",[$i,'TEST'.$i,'Tester '.$i]);
        aper_query($conn,"INSERT INTO users(id,full_name,email,role,department,status,employee_code) VALUES(?,?,?,?,'AUDIT','ACTIVE',?)",[$i,'Tester '.$i,'test'.$i.'@example.invalid',$i===1?'TC':'STAFF','TEST'.$i]);
        aper_query($conn,'INSERT INTO audit_personnel_links(employee_id,user_id,linked_by) VALUES(?,?,1)',[$i,$i]);
    }
    $_SESSION=['user_id'=>1];
    $actor=['actor'=>1,'effective'=>1,'actor_name'=>'Tester 1','effective_name'=>'Tester 1'];
    $person=['id'=>2,'full_name'=>'Tester 2'];
    // Approved Rest Day request for staff 2 on 2030-11-01, plus one more for staff 3 (guard scenario) and a Leave row.
    aper_query($conn,"INSERT INTO audit_cal_time_off_requests(request_key,employee_id,employee_name,requester_user_id,requester_actor_id,requester_name,requester_actor_name,request_type,date_from,date_to,reason,status) VALUES(?,?,?,?,?,?,?,'RD','2030-11-01','2030-11-01','Rest',  'APPROVED')",[str_repeat('a',64),2,'Tester 2',2,2,'Tester 2','Tester 2']);
    $req=(int)mysqli_insert_id($conn);
    $rows=function($day)use($conn){return acx_rows($conn,$day,(new DateTimeImmutable($day))->modify('+1 day')->format('Y-m-d'));};
    $make=function($p,$day,$text,$origin,$request)use($conn,$actor){return aper_tx($conn,fn()=>acn_insert_daily($conn,$p,$day,$text,$origin,bin2hex(random_bytes(32)),$request,$actor));};
    $rdId=$make($person,'2030-11-01','Rest Day','REQUEST',$req);
    // 1) RD -> H.O (text built from the H.O fields by the shared acn_ho_text) with a new Rest Day date: old RD replaced, new RD created and linked in history, request marked rescheduled.
    $sec=array_key_first(aci_active_sections());check($sec!==null,'an active H.O section exists');
    $hoFields=['section_codes'=>[$sec],'reason_code'=>'TO','reason_remarks'=>'','start_time'=>'08:00','end_time'=>'17:00'];
    acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$rdId,'revision'=>'0','correction_action'=>'EDIT','activity_date'=>'2030-11-01','employee_id'=>'2','activity_text'=>'H.O','rd_change'=>'ho','rd_new_date'=>'2030-11-05']+$hoFields);
    $old=$rows('2030-11-01');check(count($old)===1&&$old[0]['text']===acn_ho_text($hoFields)['text']&&strncmp($old[0]['text'],'H.O - ',6)===0&&substr($old[0]['text'],-14)===' / 08:00-17:00'&&ask_kind($old[0]['text'])==='HO','old day is H.O in the exact creation format, no Rest Day left');
    $new=$rows('2030-11-05');check(count($new)===1&&$new[0]['text']==='Rest Day · moved from Nov 1'&&ask_kind($new[0]['text'])==='RD','new Rest Day on the new date');
    $h=aper_query($conn,"SELECT reason_remarks FROM audit_cal_schedule_history WHERE reason_remarks LIKE 'RD moved%' ORDER BY id");
    check(count($h)===2&&$h[0]['reason_remarks']==='RD moved 2030-11-01 -> 2030-11-05','history links old and new Rest Day');
    check(aper_query($conn,'SELECT status FROM audit_cal_time_off_requests WHERE id=?',[$req])[0]['status']==='RESCHEDULED','request marked rescheduled');
    // 2) Add schedule on a Rest Day never blocks: the Rest Day is replaced so it is not counted next to the branch visit.
    $p3=['id'=>3,'full_name'=>'Tester 3'];$make($p3,'2030-11-10','Rest Day','HO',null);
    $post=['assignment_flow'=>'1','assignment_complete'=>'1','staff_ids'=>['3'],'instructions'=>[3=>'Count stock'],'duties'=>['3'=>'both'],'inventory_type'=>'REGULAR INVENTORY','branch_code'=>'TEST','inventory_date'=>'2030-11-10'];
    aper_tx($conn,function()use($conn,$post,$actor){acn_lock($conn);$a=aper_calendar_prepare($conn,$post,null);$row=acal_entry_from_post(array_merge($post,['physical_by'=>$a['physical_by'],'reporting_by'=>$a['reporting_by']]),2030);$id=acal_save_entry($conn,0,2030,$row,1,'Tester 1');aper_calendar_save($conn,$id,$a);aci_save($conn,'INVENTORY',$id,$a['instructions'],'',$actor);acn_inventory_guard($conn,$id);});
    check(!array_filter($rows('2030-11-10'),fn($r)=>ask_kind($r['text'])==='RD'),'Rest Day superseded by the branch schedule');
    // 3) No replacement keeps the day clean; a non-Rest Day entry refuses a Rest Day change.
    $rd2=$make($person,'2030-12-01','Rest Day','HO',null);$day2=$make($person,'2030-12-02','Absent','HO',null);
    acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$rd2,'revision'=>'0','correction_action'=>'EDIT','activity_date'=>'2030-12-01','employee_id'=>'2','activity_text'=>'Leave','rd_change'=>'leave','rd_new_date'=>'2030-12-08','rd_none'=>'1']);
    check(!$rows('2030-12-08')&&$rows('2030-12-01')[0]['text']==='Leave','no replacement creates no new Rest Day');
    try{acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$day2,'revision'=>'0','correction_action'=>'EDIT','activity_date'=>'2030-12-02','employee_id'=>'2','activity_text'=>'Leave','rd_change'=>'leave']);throw new RuntimeException('FAIL accepted non-RD change');}catch(RuntimeException $e){check($e->getCode()===409,'non-RD refused with 409');}
    // 4) H.O change is validated on the server: no section, PI without remarks, end before start are all refused and the Rest Day stays.
    $rd3=$make($p3,'2030-12-15','Rest Day','HO',null);
    $badHo=[[['section_codes'=>[]]+$hoFields,'no section'],[['reason_code'=>'PI']+$hoFields,'PI needs remarks'],[['end_time'=>'07:00']+$hoFields,'end before start'],[['reason_code'=>'']+$hoFields,'no reason']];
    foreach($badHo as [$fields,$label]){
        try{acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$rd3,'revision'=>'0','correction_action'=>'EDIT','activity_date'=>'2030-12-15','employee_id'=>'3','activity_text'=>'H.O','rd_change'=>'ho']+$fields);throw new RuntimeException('FAIL accepted H.O: '.$label);}catch(RuntimeException $e){check($e->getCode()===422,'H.O refused with 422: '.$label);}
    }
    check(ask_kind($rows('2030-12-15')[0]['text'])==='RD','Rest Day untouched after refused H.O');
    // 5) On-site is saved as a conversion (REMOVE, converted=true; the rd_change radio value is ignored): Rest Day removed, new Rest Day created. Remove with a radio picked just removes.
    $rd4=$make($p3,'2030-12-20','Rest Day','HO',null);
    acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$rd4,'revision'=>'0','correction_action'=>'REMOVE','rd_change'=>'onsite','rd_new_date'=>'2030-12-27','branch_codes'=>['TEST']],true);
    check(!array_filter($rows('2030-12-20'),fn($r)=>ask_kind($r['text'])==='RD')&&count($rows('2030-12-27'))===1,'On-site conversion removes the Rest Day and creates the new one');
    $rd5=$make($p3,'2031-01-03','Rest Day','HO',null);
    acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$rd5,'revision'=>'0','correction_action'=>'REMOVE','change_reason'=>'OTHER','change_remarks'=>'test','rd_change'=>'leave']);
    check(!$rows('2031-01-03'),'Remove with a radio picked removes without a 409');
    echo "PASS: Rest Day change (H.O fields, On-site conversion), supersede and no-replacement\n";
} finally {
    if($created&&preg_match('/^ordesk_test_rdchange_[a-f0-9]{12}$/D',$fixture)){$conn->select_db('information_schema');$conn->query("DROP DATABASE `$fixture`");}
}
