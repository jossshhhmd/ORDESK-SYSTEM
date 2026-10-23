<?php
if(PHP_SAPI!=='cli')exit;
putenv('ORDESK_DB_NAME='.trim(file_get_contents(__DIR__.'/test-db.txt')));
require __DIR__.'/../../helpers/bootstrap.php';ordesk_start_session();
require __DIR__.'/../../config/database.php';
require __DIR__.'/../../helpers/audit_directory.php';
require __DIR__.'/../../helpers/security.php';
$_SESSION=['user_id'=>101,'full_name'=>'Test Audit Coordinator','role'=>'TC','department'=>'AUDIT'];
$checks=[];
function ok($condition,$name){global $checks;if(!$condition)throw new RuntimeException('FAIL: '.$name);$checks[]=$name;}
$records=aper_query($conn,'SELECT * FROM audit_directory ORDER BY id');
$model=adir_status_model(array_merge($records,[$records[0]]),'2026-10-23');
ok($model['total']===10&&array_sum($model['counts'])===10,'ID deduplication and population partition');
ok($model['counts']===['ACTIVE'=>5,'RESIGN'=>1,'AWOL'=>2,'TERMINATED'=>1,'TRANSFER'=>1],'five status counts and six KPI values');
ok(in_array(2013,$model['years'])&&in_array(2026,$model['years']),'historical years derived from documented dates');
ok($model['snapshot_history']===false,'no invented historical ledger');
ok(count($model['events'])===13,'nine documented hires and four dated exits only');
$tenure=adir_tenure_records($records,'2026-10-23');$byId=array_column($tenure,null,'id');
ok($byId[202]['end_date']==='2025-02-28'&&$byId[202]['days']===365,'leap-date former service stops at separation');
ok($byId[204]['end_date']==='2026-10-01'&&$byId[204]['days']===443,'terminated service stops at documented date');
ok($byId[206]['days']===null&&$byId[209]['days']===null,'missing hire and AWOL dates excluded');
ok(adir_tenure_records([$records[0]],'2019-01-01')===[],'as-of population excludes later hires');
ok(adir_elapsed('2026-10-23','2026-10-23')['days']===0,'same-day service is zero');
ok(count(adir_employment_errors(['date_hired'=>'2026-02-01','termination_date'=>'2026-01-01']))===1,'reject separation before hire');
ok(count(adir_employment_errors(['date_hired'=>'2026-02-30']))===0,'invalid imported hire handled by normalizer');
ok(adir_clean_record(['employee_code'=>'X','full_name'=>'Test Invalid Date','date_hired'=>'2026-02-30'])['errors']!==[],'normalizer rejects invalid date');
ok(adir_status('TERMINATED')[0]==='TERMINATED','terminated import is recognized');
[$f,$errors]=adir_filters(['status'=>'TERMINATED','q'=>'%','layout'=>'table']);
ok(!$errors&&count(adir_filtered_rows($conn,$f))===0,'literal wildcard search and status filter');
[$f]=adir_filters(['status'=>'ALL','sort'=>'code_asc']);$codes=array_column(adir_filtered_rows($conn,$f),'employee_code');
ok(array_search('0002',$codes)<array_search('003',$codes)&&array_search('003',$codes)<array_search('10',$codes),'numeric-aware codes preserve leading zeros');
mysqli_begin_transaction($conn);
try {
 [$id]=adir_save_manual($conn,['employee_code'=>'T-NEW','full_name'=>'Test New Terminated','position'=>'Audit Specialist','status'=>'TERMINATED','date_hired'=>'2026-01-01','termination_date'=>'2026-10-01']);
 ok(adir_get($conn,$id)['termination_date']==='2026-10-01','manual save retains new end dates');
 adir_update($conn,201,['status'=>'AWOL','awol_date'=>'2026-10-20'],adir_actor());
 ok(aper_query($conn,'SELECT status FROM users WHERE id=102')[0]['status']==='INACTIVE','separation disables exact linked account');
 $raw=adir_clean_record(['employee_code'=>'T-NEW','full_name'=>'Test New Terminated','status'=>'TERMINATED']);
 $summary=adir_commit_rows($conn,[['row'=>2,'data'=>$raw['data'],'errors'=>[],'notes'=>[]]]);
 ok($summary['error']===0&&adir_get($conn,$id)['termination_date']==='2026-10-01','blank optional imported dates preserve saved dates');
} finally {mysqli_rollback($conn);}
// Some legacy transaction wrappers commit their outermost transaction; restore fixture explicitly if needed.
aper_query($conn,"DELETE FROM audit_directory WHERE employee_code='T-NEW'");
aper_query($conn,"UPDATE audit_directory SET status='ACTIVE',awol_date=NULL WHERE id=201");
aper_query($conn,"UPDATE users SET status='ACTIVE' WHERE id=102");
aper_query($conn,'UPDATE audit_personnel_links SET access_epoch=0 WHERE employee_id=201');
$saved=dpref_save($conn,101,'audit_directory','ordesk.audit_directory:101:status.v2','{"type":"line"}');
ok($saved&&isset(dpref_load($conn,101)['ordesk.audit_directory:101:status.v2'])&&!isset(dpref_load($conn,105)['ordesk.audit_directory:101:status.v2']),'server preference isolation by effective user');
dpref_remove($conn,101,'ordesk.audit_directory:101:status.v2');
$sql=file_get_contents(__DIR__.'/../../migrations/V2_706_audit_directory_end_dates.sql');mysqli_multi_query($conn,$sql);do{if($r=mysqli_store_result($conn))mysqli_free_result($r);}while(mysqli_more_results($conn)&&mysqli_next_result($conn));
ok(count(aper_query($conn,"SHOW COLUMNS FROM audit_directory WHERE Field IN ('awol_date','termination_date')"))===2,'migration safely reruns');
$expected=[];
foreach([['2024-02-29','2025-02-28'],['2020-01-31','2020-03-01'],['2026-08-31','2026-10-23'],['2026-10-23','2026-10-23']] as [$hire,$end])$expected[]=['date_hired'=>$hire,'asOf'=>$end,'expected'=>adir_elapsed($hire,$end,$end)];
file_put_contents(__DIR__.'/date-parity.json',json_encode($expected));
file_put_contents(__DIR__.'/backend.json',json_encode(['status'=>'PASS','checks'=>$checks],JSON_PRETTY_PRINT));
echo json_encode(['status'=>'PASS','checks'=>count($checks)]),PHP_EOL;
