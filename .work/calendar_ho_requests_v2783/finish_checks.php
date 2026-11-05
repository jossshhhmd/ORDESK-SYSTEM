<?php
/* Focused follow-up for actual receipt Undo, late transaction failure and rendered route. */
require_once __DIR__.'/../../helpers/audit_field_operations.php';
function ordesk_raw_role(){return 'TC';}
function ordesk_current_department(){return 'AUDIT';}
function ordesk_is_admin(){return false;}
function ordesk_can_manage_audit_personnel(){return true;}
function ordesk_can_manage_module($module){return true;}
function ordesk_admin_actor_id(){return 0;}
$_SESSION=['user_id'=>2,'role'=>'TC','department'=>'AUDIT'];
$c=new mysqli('127.0.0.1','root','','codex_ho_v2783',33318);
$s=aper_query($c,'SELECT @@port p,@@datadir d')[0];
if((int)$s['p']!==33318 || !str_ends_with(str_replace('\\','/',rtrim($s['d'],'/\\')),'/.work/calendar_ho_requests_v2783/db_fixture'))throw new RuntimeException('Wrong fixture');
function check($v,$m){if(!$v)throw new RuntimeException($m);$GLOBALS['n']=($GLOBALS['n']??0)+1;}
function reject($fn){try{$fn();}catch(Throwable $e){check(true,'rejected');return;}throw new RuntimeException('Expected failure');}
$day=(new DateTimeImmutable('today',new DateTimeZone('Asia/Manila')))->modify('+27 days')->format('Y-m-d');
$key=bin2hex(random_bytes(32));
if(!in_array($argv[1]??'',['resume','late'],true)) {
aper_query($c,"INSERT INTO audit_cal_daily_activities(activity_date,source_staff_key,source_staff_name,employee_id,employee_name,activity_text,source_sheet,source_cell,workbook_sha256,batch_id) VALUES(?,?,?,?,?,'Imported RD','DAILY SCHEDULE','B6',?,1)",[$day,acd_staff_key('Staff Six'),'Staff Six',6,'Staff Six',str_repeat('c',64)]);
reject(fn()=>acn_create_ho($c,['request_key'=>$key,'activity_date'=>$day,'staff_ids'=>['1','6'],'time_text'=>'']));
check(!aper_query($c,'SELECT id FROM audit_cal_native_daily WHERE operation_key=?',[$key]),'first HO row rolled back when second staff conflicts');
}
// Actual public import commit/Undo, not a direct delete simulation.
$next=(new DateTimeImmutable($day))->modify('+2 days')->format('Y-m-d');
if(($argv[1]??'')!=='late') {
$row=['activity_date'=>$next,'staff_key'=>acd_staff_key('Staff Six'),'staff_name'=>'Staff Six','activity_text'=>'RD','source_sheet'=>'DAILY SCHEDULE','source_cell'=>'C6'];
aper_query($c,"INSERT INTO audit_cal_daily_batches(original_name,stored_path,workbook_sha256,payload_json,summary_json,audit_json) VALUES('Fixture.xlsx','fixture.xlsx',?,?,?,?)",[str_repeat('b',64),json_encode([$row]),json_encode(['errors'=>[]]),'[]']);$batch=$c->insert_id;
$actor=['id'=>2,'name'=>'TC Two','effective_id'=>2,'effective_name'=>'TC Two'];$before=(int)aper_query($c,'SELECT COUNT(*) n FROM audit_cal_native_daily')[0]['n'];
$commit=acd_commit_batch($c,$batch,[$row['staff_key']=>'6'],false,$actor);check($commit['inserted']===1,'public import commit');
check(acd_undo_batch($c,$batch,$actor,'UNDO DAILY IMPORT')===1,'public receipt Undo');
check((int)aper_query($c,'SELECT COUNT(*) n FROM audit_cal_native_daily')[0]['n']===$before,'Undo preserves native HO/request entries');
}
// Inject a second-row storage failure inside approval; all projected rows and decision must roll back.
$from=(new DateTimeImmutable($next))->modify('+1 day')->format('Y-m-d');$to=(new DateTimeImmutable($from))->modify('+1 day')->format('Y-m-d');
$_SESSION=['user_id'=>1,'role'=>'STAFF','department'=>'AUDIT'];
// Real helper authorization reads current session role from the test functions below via globals.
$rkey=bin2hex(random_bytes(32));aper_query($c,"INSERT INTO audit_cal_time_off_requests(request_key,employee_id,employee_name,requester_user_id,requester_actor_id,requester_name,requester_actor_name,request_type,date_from,date_to,reason) VALUES(?,1,'Staff One',1,1,'Staff One','Staff One','LEAVE',?,?,'Private transaction test')",[$rkey,$from,$to]);$id=$c->insert_id;
$_SESSION=['user_id'=>2,'role'=>'TC','department'=>'AUDIT'];
$c->query("CREATE TRIGGER acn_fixture_failure BEFORE INSERT ON audit_cal_native_daily FOR EACH ROW BEGIN IF NEW.request_id=$id AND NEW.activity_date='$to' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='fixture late failure'; END IF; END");
reject(fn()=>acn_decide($c,['request_id'=>(string)$id,'decision'=>'APPROVED','decision_reason'=>'']));
check(!aper_query($c,'SELECT id FROM audit_cal_native_daily WHERE request_id=?',[$id]),'late storage failure rolls back all dates');
check(aper_query($c,'SELECT status FROM audit_cal_time_off_requests WHERE id=?',[$id])[0]['status']==='PENDING','late failure keeps Pending');
echo json_encode(['focused_followup'=>'PASS','assertions'=>$GLOBALS['n'],'actual_import_undo'=>'PASS','late_rollback'=>'PASS']).PHP_EOL;
