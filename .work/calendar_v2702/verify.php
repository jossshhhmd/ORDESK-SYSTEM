<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../helpers/audit_calendar.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($conn,'utf8mb4');
$checks=0;
function check($ok,$msg){global $checks;$checks++;if(!$ok)throw new RuntimeException($msg);}
$before=json_decode(file_get_contents(__DIR__.'/before.json'),true);
$results=[];
mysqli_begin_transaction($conn,MYSQLI_TRANS_START_READ_ONLY);
check(aper_ready($conn),'Installed personnel schema not ready');
$rows=acal_load_rows($conn,2026,'2026-10-23');
$payload=acal_calendar_payload($conn,$rows,$rows,2026,false,2,'2026-10-23');
check(count($payload['rows'])===723,'Local record count');
$named=0;
foreach($payload['rows'] as $i=>$r){
    check($r['pn']===acal_auditor_names($rows[$i]['physical_by']) && $r['rn']===acal_auditor_names($rows[$i]['reporting_by']),'Legacy names changed');
    check($r['b']===$rows[$i]['branch_code']&&$r['p']===$rows[$i]['physical_by']&&$r['rp']===$rows[$i]['reporting_by'],'Stored fields changed');
    check($r['bn']==='','Absent branch name must not be fabricated');
    if($r['pn']||$r['rn'])$named++;
}
foreach($before['preservation'] as $table=>$expected){
    $actual=acal_rows($conn,"SELECT * FROM `$table` ORDER BY 1");
    check(count($actual)===$expected['rows']&&hash('sha256',json_encode($actual))===$expected['sha256'],'Real data changed: '.$table);
}
mysqli_rollback($conn);
$results[]=['scenario'=>1,'result'=>'PASS','local_schedules'=>count($rows),'named_schedules'=>$named,'preserved_tables'=>count($before['preservation']),'scope'=>'Real localhost read-only payload; legacy names and missing full branch names'];

$base=mysqli_fetch_row(mysqli_query($conn,'SELECT DATABASE()'))[0];
$scratch='ordesk_calendar_v2702_'.bin2hex(random_bytes(5));
check((bool)preg_match('/^ordesk_calendar_v2702_[a-f0-9]{10}$/',$scratch),'Unsafe scratch name');
check((bool)preg_match('/^[a-zA-Z0-9_]+$/',$base),'Unsafe source DB identifier');
mysqli_query($conn,"CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$test=null;
try {
    $test=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$scratch,(int)ordesk_env('ORDESK_DB_PORT','3306'));
    mysqli_set_charset($test,'utf8mb4');
    foreach(['audit_directory','users','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','audit_cal_inventories','audit_cal_settings']as $t)mysqli_query($test,"CREATE TABLE `$t` LIKE `$base`.`$t`");
    mysqli_query($test,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
    mysqli_query($test,"INSERT INTO audit_directory(id,employee_code,full_name,status) VALUES(101,'FIX101','Renamed Current Person','ACTIVE'),(102,'FIX102','Former Current Person','RESIGN'),(103,'FIX103','Fixture CHARLIE','ACTIVE')");
    mysqli_query($test,"INSERT INTO audit_cal_inventories(id,schedule_year,month_no,quarter_no,area,branch_code,company,inventory_date,inventory_end_date,inventory_type,physical_by,reporting_by) VALUES(10,2026,10,4,'TEST','VENI','Fixture Co','2026-10-23','2026-10-24','REGULAR','Legacy Physical','Legacy Reporting'),(11,2026,10,4,'TEST','MKT','Fixture Co','2026-10-23',NULL,'T.O/SPECIAL','BEA/JANELLE','BEA'),(12,2026,10,4,'TEST','NOMA','Fixture Co','2026-10-23',NULL,'REGULAR','',''),(13,2026,10,4,'TEST','ORMI','Fixture Co','2026-10-23',NULL,'REGULAR','','')");
    mysqli_query($test,"INSERT INTO audit_cal_personnel_assignments(inventory_id,kind,employee_id,name_snapshot) VALUES(10,'physical',101,'Assigned <A> & One'),(10,'physical',102,'Former Staff'),(10,'reporting',103,'')");
    mysqli_query($test,'CREATE TABLE branches(branch_code VARCHAR(30),branch_name VARCHAR(160))');
    mysqli_query($test,"INSERT INTO branches VALUES('VENI','Fixture Venice Branch'),('VENI','Fixture Venice Branch'),('ORMI','Conflicting Branch One'),('ORMI','Conflicting Branch Two')");
    check(aper_ready($test),'Fixture schema ready');
    $fixtureRows=acal_load_rows($test,2026,'2026-10-23');
    $p=acal_calendar_payload($test,$fixtureRows,$fixtureRows,2026,false,2,'2026-10-23');
    $byId=array_column($p['rows'],null,'id');
    check($byId[10]['pn']===['Assigned <A> & One','Former Staff'],'Explicit snapshots and former staff');
    check($byId[10]['rn']===['Fixture CHARLIE'],'Exact ACTIVE ID fallback');
    check($byId[10]['bn']==='Fixture Venice Branch','Real branch-name resolution and duplicate same-name record');
    check($byId[11]['pn']===['Beatrice','Janelle']&&$byId[11]['rn']===['Beatrice'],'Legacy alias compatibility');
    check($byId[12]['pn']===[]&&$byId[12]['rn']===[],'Unassigned data');
    check($byId[13]['bn']==='','Ambiguous branch-name refusal');
    check(!in_array('102',array_map('strval',array_column($p['roster'],'id')),true),'Former staff excluded from current roster');
    check($byId[10]['p']==='Legacy Physical'&&$byId[10]['rp']==='Legacy Reporting','Edit snapshots preserved');
    $f=['months'=>[],'quarters'=>[],'areas'=>[],'companies'=>[],'types'=>[],'statuses'=>[],'auditors'=>['103'],'q'=>''];
    check(array_column(acal_apply_filters($fixtureRows,$f),'id')===['10'],'Stable assignment-ID filters');
    $p['monthStart']=10;$p['links']=['import'=>'audit_calendar.php?view=import'];$p['csrf']='';
    file_put_contents(__DIR__.'/fixture.json',json_encode($p,JSON_PRETTY_PRINT));
    $results[]=['scenario'=>2,'result'=>'PASS','scope'=>'Isolated synthetic DB: explicit snapshots, former staff, exact ID fallback, aliases, unassigned, master/ambiguous branch names, filters'];
}finally{
    if($test)mysqli_close($test);
    mysqli_query($conn,"DROP DATABASE `$scratch`");
}
$results[1]['scratch_removed']=true;
file_put_contents(__DIR__.'/php_results.json',json_encode(['checks'=>$checks,'scenarios'=>$results],JSON_PRETTY_PRINT));
echo json_encode(['checks'=>$checks,'scenarios'=>$results],JSON_PRETTY_PRINT),PHP_EOL;
