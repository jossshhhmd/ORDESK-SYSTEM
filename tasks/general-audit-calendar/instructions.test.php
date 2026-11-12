<?php
/* Three groups; disposable database only. No app config, credentials or application rows loaded. */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require_once __DIR__.'/../../helpers/audit_field_operations.php';
require_once __DIR__.'/../../helpers/audit_branch_catalog.php';
function ordesk_is_admin(){return false;}
function ordesk_can_manage_audit_personnel(){return ($GLOBALS['testRole']??'TC')==='TC';}
function ordesk_current_department(){return 'AUDIT';}
function ordesk_raw_role(){return $GLOBALS['testRole']??'TC';}
function ordesk_can_manage_module($module){return $GLOBALS['testManage']??true;}
function ordesk_admin_actor_id(){return $_SESSION['user_id']??1;}
function check($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);}
function rejects(callable $call,$label,$code=null){try{$call();}catch(Throwable $e){if($code!==null)check($e->getCode()===$code,$label.' status '.$e->getMessage());return;}throw new RuntimeException('FAIL accepted: '.$label);}
function migration($conn,$file){$sql=file_get_contents(__DIR__.'/../../migrations/'.$file);$conn->multi_query($sql);do{if($r=$conn->store_result())$r->free();}while($conn->more_results()&&$conn->next_result());}
$fixture='ordesk_test_instructions_'.bin2hex(random_bytes(6));
check(preg_match('/^ordesk_test_instructions_[a-f0-9]{12}$/D',$fixture)===1,'isolated database name');
$conn=new mysqli('127.0.0.1','root','');
$created=false;
try {
    $conn->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;$conn->select_db($fixture);
    check($conn->query('SELECT DATABASE()')->fetch_row()[0]===$fixture,'refuse application DB');
    // LIKE reads schema metadata only. Never copy application records or connection defaults.
    foreach(['audit_directory','users','audit_personnel_links','audit_personnel_schema','audit_cal_personnel_assignments','audit_cal_inventories','audit_cal_logs','audit_cal_field_events','audit_cal_settings'] as $table)$conn->query("CREATE TABLE `$table` LIKE `monitoring_system`.`$table`");
    $conn->query('INSERT INTO audit_personnel_schema(version) VALUES(2688)');
    migration($conn,'audit_calendar_manual_requests.sql');migration($conn,'audit_calendar_activity_corrections.sql');
    migration($conn,'audit_calendar_daily_activities.sql');
    migration($conn,'V2_856_audit_schedule_history.sql');migration($conn,'V2_856_audit_master_items.sql'); // V2.856: daily saves now write history
    for($i=1;$i<=105;$i++) {
        aper_query($conn,"INSERT INTO audit_directory(id,employee_code,full_name,status) VALUES(?,?,?,'ACTIVE')",[$i,'TEST'.$i,'Tester '.$i]);
        aper_query($conn,"INSERT INTO users(id,full_name,email,role,department,status,employee_code) VALUES(?,?,?,?,'AUDIT','ACTIVE',?)",[$i,'Tester '.$i,'test'.$i.'@example.invalid',$i===1?'TC':'STAFF','TEST'.$i]);
        aper_query($conn,'INSERT INTO audit_personnel_links(employee_id,user_id,linked_by) VALUES(?,?,1)',[$i,$i]);
    }
    $_SESSION=['user_id'=>1];
    $actor=['actor'=>1,'effective'=>1];
    check(!aci_ready($conn),'missing schema keeps legacy reads');
    migration($conn,'audit_calendar_assignment_instructions.sql');migration($conn,'audit_calendar_assignment_instructions.sql');check(aci_ready($conn),'initial and repeat migration');
    $conn->query('ALTER TABLE audit_cal_assignment_instructions DROP INDEX idx_acai_employee');rejects(fn()=>aci_ready($conn),'partial index',503);
    $conn->query('ALTER TABLE audit_cal_assignment_instructions ADD KEY idx_acai_employee(employee_id,source_kind,source_id)');
    $base=['activity_date'=>'2030-04-01','section_codes'=>['FIN_AUD'],'start_time'=>'08:00','end_time'=>'17:00','reason_code'=>'TO','reason_remarks'=>'','staff_ids'=>['2','3'],'instructions'=>[2=>'Count stock\nShelf A',3=>'Prepare documents'],'request_key'=>str_repeat('a',64),'assignment_complete'=>'1'];
    // Group 1: actual H.O. helper, database transactions, replay, corrections and all eligible staff.
    check(acn_create_ho($conn,$base)===2,'H.O. save');check(acn_create_ho($conn,$base)===2,'idempotent retry');
    rejects(fn()=>acn_create_ho($conn,array_replace($base,['instructions'=>[2=>'Changed',3=>'Prepare documents']])),'changed remarks replay',409);
    $native=aper_query($conn,'SELECT * FROM audit_cal_native_daily ORDER BY id');$id=(int)$native[0]['id'];
    check($native[0]['activity_text']==='H.O - Finance · Audit / T.O (Turn Over) / 08:00-17:00','H.O. activity text has department, section, reason and time');
    check(aci_sections()['SM_OFJI']==='SM OFJI'&&!isset(aci_active_sections()['SM_OFJI']),'legacy section keeps label but is not offered');
    $saved=aci_load($conn,'NATIVE',array_column($native,'id'));check($saved[$id][2]['remarks']===$base['instructions'][2],'employee instruction round trip');
    $before=count($native);
    $bad=array_replace($base,['request_key'=>str_repeat('b',64),'staff_ids'=>['4','2'],'instructions'=>[4=>'Valid before conflict',2=>'Conflict']]);
    rejects(fn()=>acn_create_ho($conn,$bad),'atomic later conflict',409);check(count(aper_query($conn,'SELECT id FROM audit_cal_native_daily'))===$before,'conflict rollback');
    foreach(array_keys(aci_active_sections()) as $n=>$section){$post=array_replace($base,['activity_date'=>'2030-04-'.str_pad(3+$n,2,'0',STR_PAD_LEFT),'request_key'=>hash('sha256',$section),'section_codes'=>[$section]]);check(acn_create_ho($conn,$post)===2,'section '.$section);}
    $all=array_map('strval',range(1,105));$map=[];foreach($all as $eid)$map[(int)$eid]='Individual instruction '.$eid;
    check(acn_create_ho($conn,array_replace($base,['activity_date'=>'2030-05-01','request_key'=>hash('sha256','all'),'staff_ids'=>$all,'instructions'=>$map]))===105,'all 105 active personnel, no arbitrary cap');
    $pi=array_replace($base,['activity_date'=>'2030-05-02','request_key'=>hash('sha256','pi'),'reason_code'=>'PI','reason_remarks'=>'Shelf A-C']);
    check(acn_create_ho($conn,$pi)===2&&count(aper_query($conn,"SELECT id FROM audit_cal_native_daily WHERE activity_text='H.O - Finance · Audit / Product Inventory: Shelf A-C / 08:00-17:00'"))===2,'Product Inventory with remarks');
    // V2.834: several sections on one schedule, grouped by department in department order; instruction rows store MULTI.
    $multi=array_replace($base,['activity_date'=>'2030-05-03','request_key'=>hash('sha256','multi'),'section_codes'=>['OM_DIG','FIN_ACC','FIN_AUD','FIN_AUD']]);
    check(acn_create_ho($conn,$multi)===2&&acn_create_ho($conn,$multi)===2,'multi-section save and replay');
    $m=aper_query($conn,"SELECT d.activity_text,x.section_code FROM audit_cal_native_daily d JOIN audit_cal_assignment_instructions x ON x.source_kind='NATIVE' AND x.source_id=d.id WHERE d.operation_key=?",[hash('sha256','multi')]);
    check(count($m)===2&&$m[0]['activity_text']==='H.O - Finance · Audit, Accounting + Online and Marketing Department · Digital Marketing / T.O (Turn Over) / 08:00-17:00'&&$m[0]['section_code']==='MULTI','multi-section text and MULTI code');
    foreach([['section_codes'=>['FORGED']],['section_codes'=>['SM_OFJI']],['section_codes'=>['FIN_AUD','MULTI']],['section_codes'=>[]],['section_codes'=>'FIN_AUD'],['section_codes'=>array_keys(aci_active_sections())],['reason_code'=>''],['reason_code'=>'XX'],['start_time'=>'8-5'],['end_time'=>'08:00'],['end_time'=>'07:30'],['reason_code'=>'PI','reason_remarks'=>' '],['instructions'=>[2=>' ',3=>'Valid']],['instructions'=>[2=>'Valid',3=>'Valid',4=>'Injected']],['assignment_complete'=>'']] as $change)rejects(fn()=>acn_create_ho($conn,array_replace($base,$change)),'malformed H.O.',422);
    $cor=['source_kind'=>'NATIVE','source_id'=>$id,'revision'=>'0','correction_action'=>'EDIT','activity_date'=>'2030-04-02','employee_id'=>'2','activity_text'=>'Corrected Head Office','change_reason'=>'PRIORITY']; // V2.856: date/staff moves need a reason
    acx_save($conn,$cor);$effective=array_values(array_filter(acx_rows($conn,'2030-04-02','2030-04-03'),fn($r)=>(int)$r['id']===$id&&$r['kind_code']==='NATIVE'))[0];check(acx_payload($effective)['instruction']['remarks']===$base['instructions'][2],'date correction preserves instruction');
    $cor['revision']=$effective['correction_id'];$cor['employee_id']='4';rejects(fn()=>acx_save($conn,$cor),'new person requires new instruction',422);
    $cor['instruction_remarks']='Instructions specifically for four';acx_save($conn,$cor);
    $effective=array_values(array_filter(acx_rows($conn,'2030-04-02','2030-04-03'),fn($r)=>(int)$r['id']===$id&&$r['kind_code']==='NATIVE'))[0];check(acx_payload($effective)['instruction']['remarks']==='Instructions specifically for four','reassignment does not transfer old instruction');
    echo "PASS group 1: H.O./schema/replay/rollback/corrections\n";
    // Group 2: real membership validation/save and instruction transaction, all duties and legacy preservation.
    foreach(['TURNOVER INVENTORY','SPECIAL INVENTORY','REGULAR INVENTORY'] as $n=>$type) {
        $ids=array_map('strval',range(10,10+$n));$duties=[];$remarks=[];
        foreach($ids as $k=>$eid){$duties[$eid]=['reporting','physical','both'][$k];$remarks[$eid]='Branch instruction '.$eid;}
        $post=['assignment_flow'=>'1','assignment_complete'=>'1','staff_ids'=>$ids,'instructions'=>$remarks,'duties'=>$duties,'inventory_type'=>$type,'branch_code'=>'TEST','inventory_date'=>'2030-06-03'];
        $inventory=aper_tx($conn,function()use($conn,$post,$actor){acn_lock($conn);$a=aper_calendar_prepare($conn,$post,null);$row=acal_entry_from_post(array_merge($post,['physical_by'=>$a['physical_by'],'reporting_by'=>$a['reporting_by']]),2030);$id=acal_save_entry($conn,0,2030,$row,1,'Tester 1');aper_calendar_save($conn,$id,$a);aci_save($conn,'INVENTORY',$id,$a['instructions'],'',$actor);acn_inventory_guard($conn,$id);return $id;});
        check(count(aci_load($conn,'INVENTORY',[$inventory])[$inventory])===count($ids),'branch per-person persistence');check(acal_type_group($type)===($n===2?'REGULAR':'SPECIAL'),'type aggregate compatibility');
        $legacy=['id'=>$inventory,'physical_by'=>'Legacy team >3','reporting_by'=>'Historical names','inventory_type'=>'T.O/SPECIAL'];
        $unchanged=aper_calendar_prepare($conn,[],$legacy);check($unchanged['physical_ids']===null&&$unchanged['instructions']===null,'date edit preserves legacy memberships');
    }
    foreach([[],['10','11','12','13']] as $ids)rejects(fn()=>aci_branch_input(['staff_ids'=>$ids]),'branch personnel limit',422);
    rejects(fn()=>aci_branch_input(['staff_ids'=>['10'],'instructions'=>[10=>'Valid'],'duties'=>[11=>'both']]),'forged duty',422);
    $o=aci_branch_input(['staff_ids'=>['10'],'instructions'=>[10=>' '],'duties'=>[10=>'reporting']]);if($o['instructions']!==[10=>''])throw new RuntimeException('FAIL blank branch remarks should be optional');
    rejects(fn()=>aper_calendar_prepare($conn,['physical_ids'=>['10']],null),'alternate bypass',422);
    $out=aci_branch_input(['staff_ids'=>['10'],'instructions'=>[10=>'Reports only'],'duties'=>[10=>'reporting']]);check($out['physical_ids']===[]&&$out['reporting_ids']===['10'],'reporting-only remains valid');
    echo "PASS group 2: branch types/duties/1-3 staff/legacy/input validation\n";
    // Group 3: actual identity-scoped schedule access and instruction query restriction.
    $_SESSION=['user_id'=>10];$GLOBALS['testRole']='STAFF';
    $own=aci_load($conn,'INVENTORY',[$inventory],10);check(array_keys($own[$inventory])===[10],'only matching employee leaves own loader');
    $row=af_schedule($conn,$inventory);check((int)$row['id']===$inventory,'assigned employee access');
    $summary=af_summary($conn,$row,10,[],$own);check($summary['instruction']['remarks']==='Branch instruction 10','personal summary instruction');
    $month=af_month($conn,2030,6);check(count($month['rows'])===3,'own month includes all assigned branch activities');
    foreach($month['rows'] as $r)check($r['instruction']['remarks']==='Branch instruction 10'&&!isset($r['instructions']),'own month has only own instruction');
    $list=af_list($conn,[]);check(count($list['groups']['upcoming']['rows'])===3,'own list projection');
    rejects(fn()=>acd_own_rows($conn,4,'2030-04-02','2030-04-03'),'forged daily employee ID',403);
    $_SESSION=['user_id'=>4];$ownDaily=acd_own_rows($conn,4,'2030-04-02','2030-04-03');check(count($ownDaily)===1&&$ownDaily[0]['instruction']['remarks']==='Instructions specifically for four','personal H.O. correction projection');
    $_SESSION=['user_id'=>20];rejects(fn()=>af_schedule($conn,$inventory),'unassigned direct ID',404);
    $GLOBALS['testRole']='TC';$GLOBALS['testManage']=false;rejects(fn()=>acn_create_ho($conn,$base),'manage denied',403);
    $template=file_get_contents(__DIR__.'/../../audit_calendar.php');$start=strpos($template,"<?php if (\$workspace === 'schedule' || \$workspace === 'records'): /* Calendar has no summary");$end=strpos($template,"<?php if (\$workspace === 'calendar'): ?>",$start);
    check($start!==false&&$end!==false,'real summary template boundary');
    $workspace='calendar';$_GET['kpi']='visited';ob_start();eval('?>'.substr($template,$start,$end-$start));$html=ob_get_clean();check(!str_contains($html,'acalCoverage')&&!str_contains($html,'acalKpiDetails')&&!str_contains($html,'tc-branch-kpis'),'Calendar stale-kpi render omits summary/details');
    echo "PASS group 3: own projection/direct ID/manage denial; CSRF and HTML contracts checked by Node\n";
    // Group 4 (V2.840): final daily report, TC read/status, TC-only reopen. Disposable DB only.
    migration($conn,'V2_837_audit_daily_activity_reports.sql');migration($conn,'V2_840_audit_daily_report_reopen.sql');
    $GLOBALS['testManage']=true;$GLOBALS['testRole']='STAFF';$_SESSION=['user_id'=>2];
    $row=acd_own_rows($conn,2,'2030-01-01','2030-12-31')[0];$key=$row['id'];$day=$row['date'];
    $post=['activity'=>$key,'date'=>$day,'remarks'=>'Done'];
    check(afd_submit($conn,$post,[])['saved']===true,'first submit saved');
    rejects(fn()=>afd_submit($conn,$post,[]),'second submit is final',409);
    $own=afd_list($conn,$key,$day);check($own['can_report']===false&&$own['submitted']===true&&count($own['reports'])===1,'staff sees final report, no form');
    $_SESSION=['user_id'=>20];rejects(fn()=>afd_list($conn,$key,$day),'other staff blocked',404);
    rejects(fn()=>afd_status($conn,$day),'status is TC only',403);
    $GLOBALS['testRole']='TC';$_SESSION=['user_id'=>1];
    $tc=afd_list($conn,$key,$day);check(count($tc['reports'])===1&&$tc['reports'][0]['can_reopen']===true&&$tc['viewer']===true,'TC reads another staff report');
    check(afd_status($conn,$day)['submitted']===[$key]&&afd_status($conn,'2031-01-01')['submitted']===[],'day status');
    $rid=(string)$tc['reports'][0]['id'];
    $GLOBALS['testRole']='STAFF';$_SESSION=['user_id'=>2];rejects(fn()=>afd_reopen($conn,['id'=>$rid]),'staff cannot reopen',403);
    $GLOBALS['testRole']='TC';$_SESSION=['user_id'=>1];check(afd_reopen($conn,['id'=>$rid])['reopened']===true,'TC reopen');
    rejects(fn()=>afd_reopen($conn,['id'=>$rid]),'double reopen',409);
    check(afd_status($conn,$day)['submitted']===[],'reopened report is not live');
    $GLOBALS['testRole']='STAFF';$_SESSION=['user_id'=>2];
    check(afd_submit($conn,array_replace($post,['remarks'=>'Second']),[])['saved']===true,'one new report after reopen');
    $all=afd_list($conn,$key,$day);check(count($all['reports'])===2&&$all['reports'][0]['reopened_at']!==null&&$all['can_report']===false,'history kept, locked again');
    echo "PASS group 4: final daily report, TC view/status, TC-only reopen\n";
} finally {
    // Only the random database successfully created by this exact process is eligible for cleanup.
    if($created&&preg_match('/^ordesk_test_instructions_[a-f0-9]{12}$/D',$fixture)){$conn->select_db('information_schema');$conn->query("DROP DATABASE `$fixture`");}
}
