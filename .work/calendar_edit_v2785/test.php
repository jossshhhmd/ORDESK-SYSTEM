<?php
/* Three isolated groups only. Never load application database config. */
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
require_once __DIR__.'/../../helpers/audit_field_operations.php';
require_once __DIR__.'/../../helpers/security.php';
function ordesk_raw_role(){return $_SESSION['role']??'';}
function ordesk_current_department(){return $_SESSION['department']??'';}
function ordesk_is_admin(){return ordesk_raw_role()==='ADMIN';}
function ordesk_can_manage_audit_personnel(){return ordesk_current_department()==='AUDIT'&&in_array(ordesk_raw_role(),['TC','MANAGER'],true);}
function ordesk_can_manage_module($module){return $module==='AUDIT_CALENDAR'&&($GLOBALS['manage']??true);}
function ordesk_admin_actor_id(){return $GLOBALS['actor']??0;}
$conn=new mysqli('127.0.0.1','root','','',33318);
$server=aper_query($conn,'SELECT @@port p,@@datadir d')[0];
if((int)$server['p']!==33318 || str_replace('\\','/',rtrim($server['d'],'/\\'))!=='C:/xampp/htdocs/monitoring_system/.work/calendar_ho_requests_v2783/db_fixture')throw new RuntimeException('Wrong fixture server');
$db='codex_edit_v2785c';
function ok($v,$m){$GLOBALS['asserts']=($GLOBALS['asserts']??0)+1;if(!$v)throw new RuntimeException('FAIL '.$m);}
function blocked($fn,$code=null){try{$fn();}catch(Throwable $e){if($code!==null)ok($e->getCode()===$code,'expected '.$code.': '.$e->getMessage());else ok(true,'rejected');return;}throw new RuntimeException('FAIL expected rejection');}
function sql($conn,$path){$conn->multi_query(file_get_contents($path));do{if($r=$conn->store_result())$r->free();}while($conn->more_results()&&$conn->next_result());}
function session_as($id,$role='STAFF',$actor=0){$_SESSION=['user_id'=>$id,'role'=>$role,'department'=>'AUDIT'];$GLOBALS['actor']=$actor;$GLOBALS['manage']=true;}
function date_at($offset){return(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->modify('+'.$offset.' days')->format('Y-m-d');}
function request_post($offset,$type='RD',$length=1){return ['request_key'=>bin2hex(random_bytes(32)),'request_type'=>$type,'date_from'=>date_at($offset),'date_to'=>date_at($offset+$length-1),'reason'=>'Private reason'];}
function ho_post($offset,$ids=['1']){return ['request_key'=>bin2hex(random_bytes(32)),'staff_ids'=>$ids,'activity_date'=>date_at($offset),'time_text'=>'8-5'];}
function decide($id,$status='APPROVED',$reason=''){return ['request_id'=>(string)$id,'decision'=>$status,'decision_reason'=>$reason];}
function imported($conn,$day,$employee=1,$name='Staff One'){
    aper_query($conn,"INSERT INTO audit_cal_daily_activities(activity_date,source_staff_key,source_staff_name,employee_id,employee_name,activity_text,source_sheet,source_cell,workbook_sha256,batch_id) VALUES(?,?,?,?,?,'H.O 8-5','DAILY SCHEDULE','B3',?,1)",[$day,acd_staff_key($name),$name,$employee,$name,str_repeat('a',64)]);
}
if(($argv[1]??'')==='child') {
    $conn->select_db($db);$job=json_decode($argv[2],true,512,JSON_THROW_ON_ERROR);session_as(2,'TC');
    echo "READY\n";flush();fgets(STDIN);
    try {if($job['kind']==='decision')$v=acn_decide($conn,decide($job['id']));else $v=acn_create_ho($conn,$job['post']);echo json_encode(['ok'=>$v])."\n";}
    catch(Throwable $e){echo json_encode(['blocked'=>$e->getMessage(),'code'=>$e->getCode()])."\n";}
    exit;
}
aper_query($conn,'CREATE DATABASE IF NOT EXISTS codex_edit_v2785c CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$conn->select_db($db);
ok(!aper_query($conn,"SHOW TABLES LIKE 'audit_cal_native_daily'"),'fresh fixture only (never reset data)');
aper_query($conn,"CREATE TABLE users(id INT PRIMARY KEY,full_name VARCHAR(160),employee_code VARCHAR(40),status VARCHAR(12),role VARCHAR(12),department VARCHAR(30)) ENGINE=InnoDB");
aper_query($conn,"CREATE TABLE audit_directory(id INT PRIMARY KEY,full_name VARCHAR(160),employee_code VARCHAR(40),status VARCHAR(12)) ENGINE=InnoDB");
aper_query($conn,'CREATE TABLE audit_personnel_links(employee_id INT PRIMARY KEY,user_id INT UNIQUE) ENGINE=InnoDB');
aper_query($conn,'CREATE TABLE audit_cal_personnel_assignments(inventory_id INT,kind VARCHAR(12),employee_id INT,name_snapshot VARCHAR(160),PRIMARY KEY(inventory_id,kind,employee_id)) ENGINE=InnoDB');
aper_query($conn,"INSERT INTO users VALUES(1,'Staff One','E1','ACTIVE','STAFF','AUDIT'),(2,'TC Two','E2','ACTIVE','TC','AUDIT'),(3,'TC Three','E3','ACTIVE','TC','AUDIT'),(4,'Manager Four','E4','ACTIVE','MANAGER','AUDIT'),(5,'Admin Five','E5','ACTIVE','ADMIN','SYSTEM'),(6,'Staff Six','E6','ACTIVE','STAFF','AUDIT')");
aper_query($conn,"INSERT INTO audit_directory VALUES(1,'Staff One','E1','ACTIVE'),(2,'TC Two','E2','ACTIVE'),(3,'TC Three','E3','ACTIVE'),(4,'Manager Four','E4','ACTIVE'),(6,'Staff Six','E6','ACTIVE')");
aper_query($conn,'INSERT INTO audit_personnel_links VALUES(1,1),(2,2),(3,3),(4,4),(6,6)');
acal_ensure_schema($conn);sql($conn,__DIR__.'/../../migrations/audit_calendar_daily_activities.sql');sql($conn,__DIR__.'/../../migrations/audit_calendar_manual_requests.sql');sql($conn,__DIR__.'/../../migrations/audit_calendar_activity_corrections.sql');
ok(acd_ready($conn)&&acn_ready($conn),'complete imported/native setup');
session_as(2,'TC');$ho=ho_post(1);ok(acn_create_ho($conn,$ho)===1,'HO created');ok(acn_create_ho($conn,$ho)===1,'HO retry');
$rows=acd_calendar_rows($conn,(int)substr(date_at(1),0,4));ok(count($rows)===1 && $rows[0]['text']==='H.O 8-5' && str_starts_with($rows[0]['id'],'daily:native:'),'shared native payload');
session_as(1);$p=request_post(3,'LEAVE',3);$id=acn_submit($conn,$p);ok(acn_submit($conn,$p)===$id,'request retry');
ok(count(acd_own_rows($conn,1,date_at(3),date_at(6)))===0,'Pending not in Calendar');
session_as(2,'TC');ok(acn_decide($conn,decide($id))==='APPROVED','approval');ok(acn_decide($conn,decide($id))==='APPROVED','decision replay');
$own=acd_own_rows($conn,1,date_at(3),date_at(6));ok(count($own)===3,'all 3 approved dates');ok(strpos(json_encode($own),'Private reason')===false,'private reason excluded');
ok((int)aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_inventories')[0]['n']===0,'no inventory rows from daily');
session_as(1);$rejectId=acn_submit($conn,request_post(7));session_as(2,'TC');acn_decide($conn,decide($rejectId,'REJECTED','Please choose another date'));
ok(!aper_query($conn,'SELECT id FROM audit_cal_native_daily WHERE request_id=?',[$rejectId]),'reject no daily');session_as(1);ok(acn_submit($conn,request_post(7))>$rejectId,'new request after rejection');
echo "GROUP 1 lifecycle/payload PASS\n";

foreach([['2030-02-30','2030-03-01'],['2030-03-02','2030-03-01'],[date_at(0),date_at(31)],['1999-01-01','1999-01-01']] as [$a,$b])blocked(fn()=>acn_dates($a,$b),422);
ok(count(acn_dates('2028-02-29','2028-03-30',false))===31,'leap and 31-day boundary');
blocked(fn()=>acn_dates('2020-01-01','2020-01-01'),422);blocked(fn()=>acn_text(' ',500),422);blocked(fn()=>acn_text(str_repeat('x',501),500),422);blocked(fn()=>acn_key([]),422);
ok(verify_csrf_token(null)===false,'missing CSRF');$_SESSION['csrf_token']='fixture';ok(!verify_csrf_token('wrong')&&verify_csrf_token('fixture'),'CSRF match');
session_as(1);blocked(fn()=>acn_decide($conn,decide($id)),403);$GLOBALS['manage']=false;blocked(fn()=>acn_submit($conn,request_post(8)),403);
session_as(4,'MANAGER');blocked(fn()=>acn_decide($conn,decide($id)),403);
session_as(2,'TC');$self=acn_submit($conn,request_post(9));blocked(fn()=>acn_decide($conn,decide($self)),403);
session_as(3,'TC',2);blocked(fn()=>acn_decide($conn,decide($self)),403);session_as(3,'TC');ok(acn_decide($conn,decide($self))==='APPROVED','different TC approves');
session_as(1);blocked(fn()=>acd_own_rows($conn,6,date_at(0),date_at(10)),403);
aper_query($conn,"UPDATE audit_directory SET status='RESIGNED' WHERE id=1");blocked(fn()=>acn_submit($conn,request_post(10)),403);
ok(count(aper_query($conn,'SELECT id FROM audit_cal_time_off_requests WHERE requester_user_id=?',[1]))>=1,'immutable history after inactivity');
aper_query($conn,"UPDATE audit_directory SET status='ACTIVE' WHERE id=1");
$p=request_post(11);$inactive=acn_submit($conn,$p);aper_query($conn,"UPDATE users SET status='INACTIVE' WHERE id=1");session_as(2,'TC');blocked(fn()=>acn_decide($conn,decide($inactive)),409);aper_query($conn,"UPDATE users SET status='ACTIVE' WHERE id=1");
echo "GROUP 2 validation/security PASS\n";

session_as(1);imported($conn,date_at(12));blocked(fn()=>acn_submit($conn,request_post(12)),409);
$p=request_post(14,'LEAVE',2);$conflictId=acn_submit($conn,$p);imported($conn,date_at(15));session_as(2,'TC');blocked(fn()=>acn_decide($conn,decide($conflictId)),409);
ok(aper_query($conn,'SELECT status FROM audit_cal_time_off_requests WHERE id=?',[$conflictId])[0]['status']==='PENDING','failed approval remains Pending');ok(!aper_query($conn,'SELECT id FROM audit_cal_native_daily WHERE request_id=?',[$conflictId]),'no partial projection');
blocked(fn()=>acn_create_ho($conn,ho_post(12,['6','1'])),409);ok(!aper_query($conn,'SELECT id FROM audit_cal_native_daily WHERE employee_id=6 AND activity_date=?',[date_at(12)]),'HO batch rollback');
aper_query($conn,"INSERT INTO audit_cal_inventories(schedule_year,month_no,quarter_no,branch_code,inventory_date,inventory_end_date) VALUES(?,?,?,?,?,?)",[(int)substr(date_at(16),0,4),(int)substr(date_at(16),5,2),4,'TEST',date_at(16),date_at(17)]);$inventory=$conn->insert_id;
aper_query($conn,"INSERT INTO audit_cal_personnel_assignments VALUES(?,'reporting',1,'Staff One')",[$inventory]);session_as(1);blocked(fn()=>acn_submit($conn,request_post(17)),409);
session_as(2,'TC');$ho=ho_post(20);acn_create_ho($conn,$ho);
blocked(fn()=>acn_import_guard($conn,[['activity_date'=>date_at(20),'employee_id'=>1,'staff_name'=>'Staff One']]),409);
aper_query($conn,'UPDATE audit_cal_inventories SET inventory_date=?,inventory_end_date=? WHERE id=?',[date_at(20),date_at(20),$inventory]);blocked(fn()=>aper_tx($conn,function()use($conn,$inventory){acn_lock($conn);acn_inventory_guard($conn,$inventory);}),409);
aper_query($conn,"ALTER TABLE audit_cal_native_daily MODIFY activity_text VARCHAR(10) NOT NULL");ok(!acn_ready($conn),'partial schema fails closed');aper_query($conn,"ALTER TABLE audit_cal_native_daily MODIFY activity_text VARCHAR(190) NOT NULL");
// A blocked second connection must see the first writer's commit, even under REPEATABLE READ.
$job=['kind'=>'ho','post'=>ho_post(22)];$pipes=[];$child=proc_open([PHP_BINARY,__FILE__,'child',json_encode($job)], [['pipe','r'],['pipe','w'],['pipe','w']],$pipes);
ok(is_resource($child)&&trim(fgets($pipes[1]))==='READY','concurrent worker ready');
aper_tx($conn,function()use($conn,$job,$pipes){acn_lock($conn,true);fwrite($pipes[0],"GO\n");fflush($pipes[0]);usleep(150000);acn_create_ho($conn,$job['post']);});
fclose($pipes[0]);$response=json_decode(trim(stream_get_contents($pipes[1])),true);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ok(proc_close($child)===0&&$stderr==='','concurrent child completes');ok(isset($response['ok']),'same HO operation replays after wait');
ok((int)aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_native_daily WHERE activity_date=?',[date_at(22)])[0]['n']===1,'one concurrent row');
session_as(1);$race=acn_submit($conn,request_post(24));session_as(2,'TC');
$pipes=[];$child=proc_open([PHP_BINARY,__FILE__,'child',json_encode(['kind'=>'decision','id'=>$race])],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);ok(trim(fgets($pipes[1]))==='READY','decision worker ready');
aper_tx($conn,function()use($conn,$race,$pipes){acn_lock($conn,true);fwrite($pipes[0],"GO\n");fflush($pipes[0]);usleep(150000);acn_decide($conn,decide($race));});fclose($pipes[0]);$response=json_decode(trim(stream_get_contents($pipes[1])),true);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);ok(proc_close($child)===0&&$stderr===''&&isset($response['ok']),'decision serialized/replayed');
ok((int)aper_query($conn,'SELECT COUNT(*) n FROM audit_cal_native_daily WHERE request_id=?',[$race])[0]['n']===1,'one approval daily row');
ok(!aper_query($conn,"SELECT n.id FROM audit_cal_native_daily n JOIN audit_cal_daily_activities a ON a.employee_id=n.employee_id AND a.activity_date=n.activity_date"),'import and native days disjoint');
echo "GROUP 3 persistence/concurrency PASS\n";echo json_encode(['assertions'=>$GLOBALS['asserts'],'database'=>$db,'port'=>33318,'server'=>$server,'result'=>'PASS'],JSON_PRETTY_PRINT)."\n";

// Corrections: imported receipt remains intact, current projections and access remain consistent.
session_as(2,'TC');
$day=date_at(40);$moved=date_at(41);$row=['activity_date'=>$day,'staff_key'=>acd_staff_key('Staff Six'),'staff_name'=>'Staff Six','activity_text'=>'Rest Day','source_sheet'=>'DAILY SCHEDULE','source_cell'=>'D6'];
aper_query($conn,"INSERT INTO audit_cal_daily_batches(id,original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json) VALUES(100,'Fixture.xlsx','fixture.xlsx',?,?,?,?)",[str_repeat('b',64),json_encode([$row]),json_encode(['errors'=>[]]),'[]']);$batch=$conn->insert_id;
$importActor=['id'=>2,'name'=>'TC Two','effective_id'=>2,'effective_name'=>'TC Two'];
ok(acd_commit_batch($conn,$batch,[$row['staff_key']=>'6'],false,$importActor)['inserted']===1,'actual import committed');
$raw=aper_query($conn,'SELECT * FROM audit_cal_daily_activities WHERE batch_id=?',[$batch])[0];
$edit=['source_kind'=>'IMPORTED','source_id'=>(string)$raw['id'],'revision'=>'0','correction_action'=>'EDIT','activity_date'=>$moved,'employee_id'=>'1','activity_text'=>'Head Office'];
session_as(4,'MANAGER');blocked(fn()=>acx_save($conn,$edit),403);session_as(1);blocked(fn()=>acx_save($conn,$edit),403);session_as(1,'STAFF',5);blocked(fn()=>acx_save($conn,$edit),403);session_as(2,'TC');
ok(acx_save($conn,$edit)==='EDIT','TC edits imported row');
ok(aper_query($conn,'SELECT * FROM audit_cal_daily_activities WHERE id=?',[$raw['id']])[0]===$raw,'original imported row remains unchanged');
$revision=aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=? ORDER BY id DESC LIMIT 1",[$raw['id']])[0]['id'];
$visible=acd_calendar_rows($conn,(int)substr($moved,0,4),[(int)substr($moved,5,2)],['1']);
ok(count(array_filter($visible,fn($r)=>$r['id']==='daily:'.$raw['id']&&$r['date']===$moved&&$r['text']==='Head Office'))===1,'corrected calendar projection');
$own=acd_own_rows($conn,1,$day,date_at(42));ok(count(array_filter($own,fn($r)=>$r['id']==='daily:'.$raw['id']&&$r['date']===$moved))===1,'new staff own calendar projection');
ok(count(array_filter(acd_own_rows($conn,6,$day,date_at(42)),fn($r)=>$r['id']==='daily:'.$raw['id']))===0,'previous staff no longer sees reassigned activity');
blocked(fn()=>acx_save($conn,$edit),409);
try{acd_undo_batch($conn,$batch,$importActor,'UNDO DAILY IMPORT');throw new LogicException('Undo unexpectedly succeeded');}catch(RuntimeException $e){ok(str_contains($e->getMessage(),'corrected activities'),'Undo specifically blocked for correction history');}
blocked(fn()=>acn_create_ho($conn,['request_key'=>bin2hex(random_bytes(32)),'activity_date'=>$moved,'staff_ids'=>['1'],'time_text'=>'']),409);
$remove=$edit;$remove['revision']=(string)$revision;$remove['correction_action']='REMOVE';ok(acx_save($conn,$remove)==='REMOVE','TC removes corrected imported activity');
ok(count(array_filter(acd_own_rows($conn,6,$day,date_at(42)),fn($r)=>$r['id']==='daily:'.$raw['id']))===0,'removed activity absent');
ok(count(aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=?",[$raw['id']]))===2,'edit and remove history retained');
ok(acd_classify($conn,[array_merge($row,['employee_id'=>6,'employee_name'=>'Staff Six'])])['skipped']===1,'reimport cannot silently recreate original');
aper_query($conn,"INSERT INTO audit_cal_daily_batches(id,original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json) VALUES(101,'Fixture.xlsx','fixture.xlsx',?,?,?,?)",[str_repeat('b',64),json_encode([$row]),json_encode(['errors'=>[]]),'[]']);
$reimport=acd_commit_batch($conn,101,[$row['staff_key']=>'6'],false,$importActor);ok($reimport['inserted']===0&&$reimport['skipped']===1,'actual reimport does not resurrect removed entry');
ok(count(array_filter(acd_own_rows($conn,6,$day,date_at(42)),fn($r)=>$r['id']==='daily:'.$raw['id']))===0,'reimport preserves removal');
$requestRows=aper_query($conn,'SELECT * FROM audit_cal_native_daily WHERE request_id=? ORDER BY id',[$id]);$native=$requestRows[0];
$nativeEdit=['source_kind'=>'NATIVE','source_id'=>(string)$native['id'],'revision'=>'0','correction_action'=>'EDIT','activity_date'=>date_at(43),'employee_id'=>'1','activity_text'=>'Head Office'];
$before=aper_query($conn,'SELECT * FROM audit_cal_time_off_requests WHERE id=?',[$id])[0];ok(acx_save($conn,$nativeEdit)==='EDIT','approved activity corrected');
ok(aper_query($conn,'SELECT * FROM audit_cal_time_off_requests WHERE id=?',[$id])[0]===$before,'request decision history unchanged');
ok(count(array_filter(acn_daily_rows($conn,date_at(42),date_at(44),[1]),fn($r)=>$r['id']==='daily:native:'.$native['id']))===1,'native reader sees corrected date');
try{acn_create_ho($conn,['request_key'=>bin2hex(random_bytes(32)),'activity_date'=>$native['activity_date'],'staff_ids'=>['1'],'time_text'=>'']);throw new LogicException('Reservation unexpectedly reused');}catch(RuntimeException $e){ok($e->getCode()===409&&str_contains($e->getMessage(),'still reserves'),'original native date reservation reported clearly');}
ok(strpos(json_encode(acd_own_rows($conn,1,date_at(42),date_at(44))),'Private reason')===false,'private reason stays private');
echo 'CORRECTIONS PASS assertions='.$GLOBALS['asserts'].PHP_EOL;

// Complete the isolated personnel fixture contract (never application DB).
$schema=file_get_contents(__DIR__.'/../../helpers/audit_personnel_schema.php');
preg_match('/\$required=json_decode\(\'(.*?)\',true\)/s',$schema,$m);$required=json_decode($m[1],true);
aper_query($conn,'CREATE TABLE audit_personnel_schema(version INT PRIMARY KEY,installed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');aper_query($conn,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
foreach($required as $table=>$cols){$have=array_column(aper_query($conn,'SHOW COLUMNS FROM `'.$table.'`'),'Field');foreach($cols as $col)if(!in_array($col,$have,true))aper_query($conn,'ALTER TABLE `'.$table.'` ADD `'.$col.'` '.($col==='status_remarks'?'TEXT':'VARCHAR(190)').' NULL');}
foreach(['ALTER TABLE audit_directory ADD UNIQUE KEY uq_adir_code(employee_code),ADD KEY idx_adir_status(status,full_name)','ALTER TABLE users ADD UNIQUE KEY uq_personnel_employee_code(employee_code)','ALTER TABLE audit_personnel_links ADD UNIQUE KEY uq_personnel_user(user_id)','ALTER TABLE audit_cal_personnel_assignments ADD KEY idx_roster_employee(employee_id)'] as $ddl)aper_query($conn,$ddl);
$conn=new mysqli('127.0.0.1','root','','codex_edit_v2785c',33318);
// Run the actual shipped save transaction against isolated fixture tables.
function convert_fixture($conn,$post){
    $_POST=$post;$entryId=0;$entryYear=(int)$post['year'];$userId=2;$userName='TC Two';$row=null;
    $source=file_get_contents(__DIR__.'/../../audit_calendar.php');
    $start=strpos($source,'$savedId=aper_tx(');$end=strpos($source,'            acal_flash(',$start);
    if($start===false||$end===false)throw new RuntimeException('Handler not found');
    eval(substr($source,$start,$end-$start));return $savedId;
}
session_as(2,'TC');$day=date_at(70);imported($conn,$day);$sid=$conn->insert_id;
$post=['convert_activity'=>'1','source_kind'=>'IMPORTED','source_id'=>(string)$sid,'revision'=>'0','year'=>substr($day,0,4),'branch_code'=>'TEST','inventory_date'=>$day,'inventory_type'=>'REGULAR','physical_ids'=>'1','reporting_ids'=>'1'];
$bad=$post;$bad['branch_code']='';blocked(fn()=>convert_fixture($conn,$bad));
ok(!aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=?",[$sid]),'failed target validation rolls back source retirement');
$target=convert_fixture($conn,$post);
ok((bool)aper_query($conn,'SELECT id FROM audit_cal_inventories WHERE id=?',[$target]),'target persisted');
ok((bool)aper_query($conn,"SELECT id FROM audit_cal_daily_activities WHERE id=?",[$sid]),'original source kept');
ok((bool)aper_query($conn,"SELECT id FROM audit_cal_activity_corrections WHERE source_kind='IMPORTED' AND source_id=? AND action='REMOVE'",[$sid]),'source retired');
ok((bool)aper_query($conn,"SELECT id FROM audit_cal_logs WHERE action='ACTIVITY_CONVERT' AND record_id=?",[$target]),'source target audit link');
blocked(fn()=>convert_fixture($conn,$post),409);
session_as(1);$other=$post;$other['source_id']='1';blocked(fn()=>convert_fixture($conn,$other),403);
echo 'CONVERSION assertions='.$GLOBALS['asserts'].PHP_EOL;
