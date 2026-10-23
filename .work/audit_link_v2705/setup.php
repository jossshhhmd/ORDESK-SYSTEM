<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../helpers/audit_field_operations.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($c,'utf8mb4');mysqli_query($c,"SET time_zone='+08:00'");
$source=mysqli_fetch_row(mysqli_query($c,'SELECT DATABASE()'))[0];
$tables=['audit_cal_inventories','audit_cal_personnel_assignments','audit_directory','audit_personnel_links','users','audit_cal_logs','audit_cal_settings','audit_cal_import_batches'];
$fp=[];foreach($tables as $t){$r=aper_query($c,"SELECT * FROM `$t` ORDER BY 1");$fp[$t]=['rows'=>count($r),'sha256'=>hash('sha256',json_encode($r))];}
file_put_contents(__DIR__.'/before.json',json_encode($fp,JSON_PRETTY_PRINT));
af_require_schema($c);
$test='ordesk_link_v2705_'.date('His');
mysqli_query($c,"CREATE DATABASE `$test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
// Schema only, no production users, passwords, schedules or other business data copied.
$all=aper_query($c,'SHOW TABLES');foreach($all as $r){$t=array_values($r)[0];mysqli_query($c,"CREATE TABLE `$test`.`$t` LIKE `$source`.`$t`");}
mysqli_select_db($c,$test);
mysqli_query($c,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
foreach([[101,'Test Field Auditor One With A Long Full Name','STAFF','AUDIT','T101'],[102,'Test Field Auditor Two','STAFF','AUDIT','T102'],[103,'Test Audit Coordinator','TC','AUDIT','T103'],[104,'Test System Administrator','ADMIN','','T104'],[105,'Test Unlinked Auditor','STAFF','AUDIT',null],[106,'Test Other Department','STAFF','HR',null]] as $u){
 aper_query($c,"INSERT INTO users(id,full_name,email,password_hash,role,department,branch,sc_tag,status,employee_code) VALUES(?,?,?,'TEST-NOT-A-LOGIN',?,?, '','','ACTIVE',?)",[$u[0],$u[1],'field'.$u[0].'@example.invalid',$u[2],$u[3],$u[4]]);
}
foreach([[201,'T101','Test Field Auditor One With A Long Full Name'],[202,'T102','Test Field Auditor Two'],[203,'T103','Test Audit Coordinator']] as $e){aper_query($c,"INSERT INTO audit_directory(id,employee_code,full_name,status,position) VALUES(?,?,?,'ACTIVE','Audit Specialist')",$e);aper_query($c,'INSERT INTO audit_personnel_links(employee_id,user_id,linked_by) VALUES(?,?,104)',[$e[0],$e[0]-100]);}
$today=date('Y-m-d');$yesterday=date('Y-m-d',strtotime('-1 day'));$tomorrow=date('Y-m-d',strtotime('+1 day'));
foreach([[301,'TEST-A',$today,'ACTIVE',null],[302,'TEST-B',$today,'ACTIVE',null],[303,'TEST-FUTURE',$tomorrow,'ACTIVE',null],[304,'TEST-PAST',$yesterday,'ACTIVE',null],[305,'TEST-OTHER',$today,'ACTIVE',null],[306,'TEST-CANCELLED',$today,'CANCELLED',null],[307,'TEST-CLOSED',$today,'ACTIVE',$today],[308,'TEST-NODATE',null,'ACTIVE',null]] as $r){
 aper_query($c,"INSERT INTO audit_cal_inventories(id,schedule_year,month_no,quarter_no,branch_code,company,area,inventory_date,inventory_end_date,branch_status,closed_report_date,physical_by,reporting_by,remarks) VALUES(?,2026,10,4,?,'Test Company','TEST',?,?,?,?, 'Legacy Snapshot','Reporting Snapshot','Test field remarks')",[$r[0],$r[1],$r[2],$r[2],$r[3],$r[4]]);
 foreach(($r[0]===305?[202]:[201,202]) as $eid)aper_query($c,"INSERT INTO audit_cal_personnel_assignments(inventory_id,kind,employee_id,name_snapshot) VALUES(?,'physical',?,'Snapshot')",[$r[0],$eid]);
}
aper_query($c,"INSERT INTO audit_cal_personnel_assignments(inventory_id,kind,employee_id,name_snapshot) VALUES(301,'reporting',201,'Snapshot')");
aper_query($c,"DELETE FROM audit_personnel_links WHERE user_id=102");
aper_query($c,"UPDATE users SET employee_code=NULL WHERE id=102");
aper_query($c,"INSERT INTO audit_directory(id,employee_code,full_name,status,position) VALUES(204,'T204','Test Correction Identity','ACTIVE','Audit Specialist')");
file_put_contents(__DIR__.'/test-db.txt',$test);
file_put_contents(__DIR__.'/fixture.json',json_encode(['database'=>$test,'today'=>$today]));
echo json_encode(['migration'=>'PASS','original_counts'=>array_map(fn($x)=>$x['rows'],$fp),'scratch'=>$test,'schema_tables'=>count($all)]),PHP_EOL;
