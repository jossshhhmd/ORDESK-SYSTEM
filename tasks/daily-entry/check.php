<?php
/* V2.1065 Rest Day / Leave / Absent entry (acn_manual_daily) on a disposable database (dropped at the end). */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__.'/../../helpers/audit_field_operations.php';
require_once __DIR__.'/../../helpers/audit_branch_catalog.php';
function ordesk_is_admin(){return false;}
function ordesk_can_manage_audit_personnel(){return true;}
function ordesk_parent_manager_covers($s){return false;}
function ordesk_can_manage_mis_personnel(){return $GLOBALS['misMgr']??true;}
function ordesk_current_department(){return 'AUDIT';}
function ordesk_raw_role(){return 'TC';}
function ordesk_can_manage_module($module){return true;}
function ordesk_admin_actor_id(){return 1;}
function check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo "ok  $label\n";}
function migration($conn,$file){$sql=file_get_contents(__DIR__.'/../../migrations/'.$file);$conn->multi_query($sql);do{if($r=$conn->store_result())$r->free();}while($conn->more_results()&&$conn->next_result());}
function refused($fn,$code,$label){try{$fn();}catch(RuntimeException $e){check($e->getCode()===$code,$label.' ('.$e->getMessage().')');return;}throw new RuntimeException('FAIL: not refused: '.$label);}
$fixture='ordesk_test_dailyentry_'.bin2hex(random_bytes(6));
$conn=new mysqli('127.0.0.1','root','');
$created=false;
try {
    $conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;$conn->select_db($fixture);
    foreach(['audit_directory','users','audit_personnel_links','audit_personnel_schema','audit_cal_personnel_assignments','audit_cal_inventories','audit_cal_logs','audit_cal_field_events','audit_cal_settings'] as $table)$conn->query("CREATE TABLE `$table` LIKE `monitoring_system`.`$table`");
    $conn->query('INSERT INTO audit_personnel_schema(version) VALUES(2688)');
    foreach(['audit_calendar_manual_requests.sql','audit_calendar_activity_corrections.sql','audit_calendar_daily_activities.sql','V2_856_audit_schedule_history.sql','V2_856_audit_master_items.sql','audit_calendar_assignment_instructions.sql'] as $m)migration($conn,$m);
    for($i=1;$i<=7;$i++) {
        aper_query($conn,"INSERT INTO audit_directory(id,employee_code,full_name,status) VALUES(?,?,?,?)",[$i,'TEST'.$i,['','Boss','Juan','Maria','Pedro','Ana','Leo','Gone'][$i],$i===7?'INACTIVE':'ACTIVE']);
        aper_query($conn,"INSERT INTO users(id,full_name,email,role,department,status,employee_code) VALUES(?,?,?,?,'AUDIT','ACTIVE',?)",[$i,'Tester '.$i,'t'.$i.'@example.invalid',$i===1?'TC':'STAFF','TEST'.$i]);
        aper_query($conn,'INSERT INTO audit_personnel_links(employee_id,user_id,linked_by) VALUES(?,?,1)',[$i,$i]);
    }
    $_SESSION=['user_id'=>1];
    $actor=['actor'=>1,'effective'=>1,'actor_name'=>'Boss','effective_name'=>'Boss'];
    $P=fn($id)=>['id'=>$id,'full_name'=>['','Boss','Juan','Maria','Pedro','Ana','Leo'][$id]];
    $rows=fn($d)=>acx_rows($conn,$d,(new DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d'));
    $mine=fn($d,$id)=>array_values(array_filter($rows($d),fn($r)=>(int)$r['employee_id']===$id));
    $hist=fn($kind,$id)=>aper_query($conn,'SELECT * FROM audit_cal_schedule_history WHERE source_kind=? AND source_id=? ORDER BY id',[$kind,$id]);
    $make=fn($p,$day,$text,$origin,$request=null)=>aper_tx($conn,fn()=>acn_insert_daily($conn,$p,$day,$text,$origin,bin2hex(random_bytes(32)),$request,$actor));
    $inv=function(array $ids,$day,$end=null,$branch='TEST')use($conn,$actor){
        $post=['assignment_flow'=>'1','assignment_complete'=>'1','staff_ids'=>array_map('strval',$ids),'instructions'=>array_fill_keys($ids,'Count'),'duties'=>array_fill_keys($ids,'both'),'inventory_type'=>'REGULAR INVENTORY','branch_code'=>$branch,'inventory_date'=>$day]+($end?['inventory_end_date'=>$end]:[]);
        return aper_tx($conn,function()use($conn,$post,$actor){acn_lock($conn);$a=aper_calendar_prepare($conn,$post,null);$row=acal_entry_from_post(array_merge($post,['physical_by'=>$a['physical_by'],'reporting_by'=>$a['reporting_by']]),2030);$id=acal_save_entry($conn,0,2030,$row,1,'Boss');aper_calendar_save($conn,$id,$a);aci_save($conn,'INVENTORY',$id,$a['instructions'],'',$actor);acn_inventory_guard($conn,$id);return $id;});
    };
    $go=function(array $ids,$day,$kind='absent',array $extra=[])use($conn){static $n=0;return acn_manual_daily($conn,array_merge(['activity_date'=>$day,'daily_kind'=>$kind,'staff_ids'=>array_map('strval',$ids),'change_reason'=>'OTHER','change_remarks'=>'Emergency','request_key'=>bin2hex(random_bytes(32))],$extra));};
    $assigned=fn($invId)=>array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT employee_id FROM audit_cal_personnel_assignments WHERE inventory_id=? ORDER BY employee_id',[$invId]),'employee_id'));
    check(ask_kind('Absent')==='ABS'&&ask_kind('Rest Day')==='RD'&&ask_kind('Leave with pay')==='LWP'&&ask_kind('Leave without pay')==='LWOP','the four texts map to the KPI kinds');

    // 1) Juan On-site with Maria on 12/17 -> Absent: Juan leaves only that schedule, Maria stays, History keeps both sides.
    $i1=$inv([2,3],'2030-12-17');
    $r=$go([2],'2030-12-17');
    check($r==['changed'=>1,'same'=>0],'1 changed');
    check($assigned($i1)===[3],'Juan left the schedule, Maria kept it');
    $j=$mine('2030-12-17',2);check(count($j)===1&&$j[0]['text']==='Absent'&&$j[0]['origin']==='MANUAL','Juan now has one Absent row (origin MANUAL)');
    check(!aper_query($conn,'SELECT 1 FROM audit_cal_personnel_assignments WHERE inventory_id=? AND employee_id=2',[$i1]),'no assignment left for Juan');
    $hi=$hist('INVENTORY',$i1);$last=end($hi);
    check($last['event']==='EDIT'&&$last['reason_code']==='OTHER'&&str_contains($last['reason_remarks'],'Juan changed to Absent')&&str_contains($last['reason_remarks'],'Emergency')&&$last['place_old']==='TEST','inventory History: who/why/what (old schedule kept)');
    $hn=$hist('NATIVE',(int)$j[0]['id']);
    check(count($hn)===1&&$hn[0]['event']==='CREATE'&&str_contains($hn[0]['reason_remarks'],'Replaced On-site TEST')&&$hn[0]['reason_code']==='OTHER'&&$hn[0]['actor_name']==='Tester 1','Juan row History says "Replaced On-site TEST", reason, actor');
    check(aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_inventories WHERE id=?',[$i1])[0]['n']==1,'inventory itself not deleted');

    // 2) Same request again (double click / retry): nothing doubled.
    $r=$go([2],'2030-12-17');check($r==['changed'=>0,'same'=>1],'repeat = already had it');
    check(count($mine('2030-12-17',2))===1&&count($hist('NATIVE',(int)$j[0]['id']))===1,'no duplicate row or history');

    // 3) Absent -> Leave with pay -> Rest Day: every change stays in History, one visible row.
    $go([2],'2030-12-17','lwp');$go([2],'2030-12-17','rd');
    $j=$mine('2030-12-17',2);check(count($j)===1&&$j[0]['text']==='Rest Day','Rest Day now (one row)');
    $hn=$hist('NATIVE',(int)$j[0]['id']);check(count($hn)===3&&$hn[1]['place_old']==='Absent'&&$hn[1]['place_new']==='Leave with pay'&&$hn[2]['place_new']==='Rest Day','History: Absent -> Leave with pay -> Rest Day');

    // 4) Sole person on the schedule: schedule is cancelled (History + snapshot kept), person gets the entry.
    $i2=$inv([4],'2030-12-18','null'===''?null:null,'SOLO');
    $go([4],'2030-12-18','lwop');
    check(aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_inventories WHERE id=?',[$i2])[0]['n']==0,'sole schedule cancelled');
    $hi=$hist('INVENTORY',$i2);check(end($hi)['event']==='CANCEL'&&end($hi)['reason_code']==='OTHER'&&$hi&&end($hi)['snapshot']!==null,'CANCEL kept in History with snapshot');
    check($mine('2030-12-18',4)[0]['text']==='Leave without pay','Pedro has Leave without pay');

    // 5) Existing native H.O row (with instructions) -> Absent: corrected, not duplicated.
    $sec=array_key_first(aci_active_sections());
    $ho=$make($P(5),'2030-12-19','H.O - Test / x / 08:00-17:00','HO');
    $go([5],'2030-12-19');
    $a=$mine('2030-12-19',5);check(count($a)===1&&$a[0]['text']==='Absent'&&$a[0]['correction_id']!==null,'H.O row replaced by correction');
    $hh=$hist('NATIVE',$ho);check(end($hh)['event']==='EDIT'&&str_starts_with(end($hh)['place_old'],'H.O')&&end($hh)['place_new']==='Absent'&&end($hh)['reason_code']==='OTHER','History: H.O -> Absent, with reason');

    // 6) Approved Rest Day request -> Absent: request shows as rescheduled.
    aper_query($conn,"INSERT INTO audit_cal_time_off_requests(request_key,employee_id,employee_name,requester_user_id,requester_actor_id,requester_name,requester_actor_name,request_type,date_from,date_to,reason,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)",[bin2hex(random_bytes(32)),6,'Ana',6,6,'Ana','Ana','RD','2030-12-20','2030-12-20','rest','APPROVED']);
    $req=(int)mysqli_insert_id($conn);$make($P(6),'2030-12-20','Rest Day','REQUEST',$req);
    $go([6],'2030-12-20');
    check(aper_query($conn,'SELECT status FROM audit_cal_time_off_requests WHERE id=?',[$req])[0]['status']==='RESCHEDULED','approved Rest Day request marked RESCHEDULED');

    // 7) Removed native row is brought back (one native row per staff/day), a moved one is refused.
    $n1=$make($P(5),'2030-12-21','Rest Day','HO');
    acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$n1,'revision'=>'0','correction_action'=>'REMOVE','change_reason'=>'OTHER','change_remarks'=>'x']);
    check(!$mine('2030-12-21',5),'row removed');
    $go([5],'2030-12-21');
    $b=$mine('2030-12-21',5);check(count($b)===1&&$b[0]['text']==='Absent'&&(int)$b[0]['id']===$n1,'removed row brought back as Absent (same record, History kept)');
    $n2=$make($P(5),'2030-12-22','Rest Day','HO');
    acx_save($conn,['source_kind'=>'NATIVE','source_id'=>$n2,'revision'=>'0','correction_action'=>'EDIT','activity_date'=>'2030-12-23','employee_id'=>'5','activity_text'=>'Rest Day','change_reason'=>'OTHER','change_remarks'=>'x']);
    refused(fn()=>$go([5],'2030-12-22'),409,'date still reserved by a moved row');

    // 8) Imported Excel rows: unlinked name match gets linked; duplicates collapse to one.
    $conn->query("INSERT INTO audit_cal_daily_batches(original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json,status) VALUES('t.xlsx','x','".str_repeat('a',64)."','{}','{}','[]','COMMITTED')");$bid=(int)$conn->insert_id;
    $imp=function($name,$day,$text,$cell,$eid=null)use($conn,$bid){aper_query($conn,'INSERT INTO audit_cal_daily_activities(activity_date,source_staff_key,source_staff_name,employee_id,employee_name,activity_text,source_sheet,source_cell,workbook_sha256,batch_id) VALUES(?,?,?,?,\'\',?,?,?,?,?)',[$day,acd_staff_key($name),$name,$eid,$text,'DAILY SCHEDULE',$cell,str_repeat('a',64),$bid]);return (int)mysqli_insert_id($conn);};
    $x1=$imp('Leo','2030-12-24','Branch visit','A1');$imp('Leonardo','2030-12-24','Rest Day','A2',6);
    check(count($rows('2030-12-24'))===2,'two imported rows for Leo (unlinked)');
    $go([6],'2030-12-24');check(count($mine('2030-12-24',6))===1&&$mine('2030-12-24',6)[0]['text']==='Absent','two imported rows (name + id) collapse to one Absent');
    $go([6],'2030-12-25');
    $imp('Leo','2030-12-26','On-site','B1');$go([6],'2030-12-26');
    $z=array_values(array_filter($rows('2030-12-26'),fn($r)=>(int)$r['employee_id']===6));check(count($z)===1&&$z[0]['text']==='Absent'&&$z[0]['kind_code']==='IMPORTED'&&$z[0]['original_text']==='On-site','imported row corrected in place (original text kept in source)');

    // 9) Several staff at once, mixed states, one transaction.
    $i3=$inv([2,3],'2030-12-27','','MIX');$make($P(4),'2030-12-27','H.O - T / x / 08:00-17:00','HO');
    $r=$go([2,3,4,5],'2030-12-27','absent');check($r==['changed'=>4,'same'=>0],'4 staff (On-site x2, H.O, nobody) all changed');
    check(!$assigned($i3)&&aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_inventories WHERE id=?',[$i3])[0]['n']==0,'last two people leaving cancels the schedule');
    foreach([2,3,4,5] as $id)check(count($mine('2030-12-27',$id))===1&&$mine('2030-12-27',$id)[0]['text']==='Absent',"staff $id has exactly one Absent");

    // 10) Refusals leave nothing half-done: multi-day schedule, closed schedule, inactive staff, bad input.
    $i4=$inv([2],'2030-12-28','2030-12-30','MULTI');$i5=$inv([3],'2030-11-20',null,'CLOSED');$conn->query("UPDATE audit_cal_inventories SET closed_report_date='2030-11-21' WHERE id=$i5");
    $before=aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_schedule_history')[0]['n'];
    refused(fn()=>$go([4,2],'2030-12-29'),409,'multi-day schedule refused');
    refused(fn()=>$go([4,3],'2030-11-20'),409,'closed schedule refused');
    check(!$mine('2030-12-29',4)&&!$mine('2030-11-20',4)&&aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_schedule_history')[0]['n']===$before&&$assigned($i4)===[2],'refused batch rolled back (no partial changes, no History noise)');
    refused(fn()=>$go([7],'2031-02-01'),409,'inactive staff refused');
    refused(fn()=>$go([2],'2031-02-01','absent',['change_reason'=>'']),422,'reason required');
    refused(fn()=>$go([2],'2031-02-01','absent',['change_reason'=>'OTHER','change_remarks'=>'']),422,'Other needs remarks');
    refused(fn()=>$go([2],'2031-02-01','absent',['change_reason'=>'NOPE']),422,'unknown reason refused');
    refused(fn()=>$go([2],'2031-02-01','sick'),422,'unknown kind refused');
    refused(fn()=>$go([],'2031-02-01'),422,'no staff refused');
    refused(fn()=>$go(['x'],'2031-02-01'),422,'bad staff id refused');
    refused(fn()=>$go([2],'2031-02-30'),422,'bad date refused');
    refused(fn()=>$go([2],'2031-02-01','absent',['request_key'=>'short']),422,'bad request key refused');
    refused(fn()=>acn_manual_daily($conn,['activity_date'=>'2031-02-01','daily_kind'=>'absent','staff_ids'=>'2','change_reason'=>'OTHER','change_remarks'=>'x','request_key'=>bin2hex(random_bytes(32))]),422,'staff_ids must be a list');
    refused(fn()=>acn_manual_daily($conn,['activity_date'=>['x'],'daily_kind'=>'absent','staff_ids'=>['2'],'change_reason'=>'OTHER','change_remarks'=>'x','request_key'=>bin2hex(random_bytes(32))]),422,'array date refused');

    // 11) Staff with a reporting-only duty that day counts as scheduled (same as the conflict rule).
    $i6=$inv([2,3],'2030-11-22','','REPORT');aper_query($conn,"DELETE FROM audit_cal_personnel_assignments WHERE inventory_id=? AND employee_id=3 AND kind='physical'",[$i6]);
    $go([3],'2030-11-22');check($assigned($i6)===[2]&&count($mine('2030-11-22',3))===1,'reporting-only person replaced too');

    // 12) After all this the calendar sees one activity per staff per day and no leftover conflict for another On-site.
    foreach([['2030-12-17',2],['2030-12-18',4],['2030-12-27',2]] as [$d,$id])check(count($mine($d,$id))===1,"one daily row for staff $id on $d");
    echo "PASS: Rest Day / Leave / Absent entry (replace, History, rollback, retries, imported rows)\n";

    // 13) John 2026-12-17 visit_change_person (MIS/Admin only): one person of a multi-day On-site visit -> Rest Day/H.O/Leave/Absent for the whole visit.
    $vc=fn($inv,$emp,$pick='absent')=>acn_visit_change($conn,['entry_id'=>(string)$inv,'employee_id'=>(string)$emp,'rd_change'=>$pick,'change_reason'=>'OTHER','change_remarks'=>'Sick']);
    refused(fn()=>$vc($i1,3),403,'Audit profile refused');
    fcal_profile('mis');adir_profile('mis');
    foreach(array_merge(array_values(fcal_profile()['tables']),array_values(adir_profile()['tables'])) as $t)if(aper_query($conn,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA='monitoring_system' AND TABLE_NAME=?",[$t])&&!aper_query($conn,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]))$conn->query("CREATE TABLE `$t` LIKE `monitoring_system`.`$t`");
    foreach(['master_items','write_guard','settings'] as $k)if(aper_query($conn,"SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",['audit_cal_'.$k]))$conn->query('INSERT IGNORE INTO '.fcal_t($k).' SELECT * FROM audit_cal_'.$k);
    aper_query($conn,'INSERT INTO mis_personnel_schema(version) VALUES(2967)');
    for($i=1;$i<=6;$i++){aper_query($conn,"INSERT INTO mis_directory(id,employee_code,full_name,status) VALUES(?,?,?,'ACTIVE')",[$i,'TEST'.$i,$P($i)['full_name']]);aper_query($conn,'INSERT INTO mis_personnel_links(employee_id,user_id,linked_by) VALUES(?,?,1)',[$i,$i]);}
    $team=fn($id)=>array_map('intval',array_column(aper_query($conn,'SELECT DISTINCT employee_id FROM mis_cal_personnel_assignments WHERE inventory_id=? ORDER BY employee_id',[$id]),'employee_id'));
    $nat=fn($id)=>aper_query($conn,'SELECT activity_date,activity_text FROM mis_cal_native_daily WHERE employee_id=? ORDER BY activity_date',[$id]);
    $v1=$inv([2,3],'2030-12-20','2030-12-21');
    check($vc($v1,2)==='2030-12-20'&&$team($v1)===[3],'2-day visit: Juan left, Maria kept');
    check($nat(2)==[['activity_date'=>'2030-12-20','activity_text'=>'Absent'],['activity_date'=>'2030-12-21','activity_text'=>'Absent']],'Juan has Absent on both visit days');
    $vc($v1,3,'rd');check(!aper_query($conn,'SELECT 1 FROM mis_cal_inventories WHERE id=?',[$v1])&&count($nat(3))===2&&$nat(3)[0]['activity_text']==='Rest Day','last person cancels the visit, Maria has 2 Rest Day rows');
    $v2=$inv([4],'2030-12-23');
    refused(fn()=>$vc($v2,5),409,'person not on the visit refused');
    $GLOBALS['misMgr']=false;refused(fn()=>$vc($v2,4),403,'plain staff refused');$GLOBALS['misMgr']=true;
    $make($P(4),'2030-12-23','H.O','HO');
    refused(fn()=>$vc($v2,4),409,'duplicate date refused');check($team($v2)===[4],'nothing changed after the 409');
    echo "PASS: visit_change_person (whole visit, last person, permission, Audit refused, duplicate date)\n";
} finally {
    if($created&&preg_match('/^ordesk_test_dailyentry_[a-f0-9]{12}$/D',$fixture)){$conn->select_db('information_schema');$conn->query("DROP DATABASE `$fixture`");}
}
