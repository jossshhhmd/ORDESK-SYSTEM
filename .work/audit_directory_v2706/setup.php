<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../config/database.php';
require __DIR__.'/../../helpers/audit_directory.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$source=mysqli_fetch_row(mysqli_query($conn,'SELECT DATABASE()'))[0];
$tables=['audit_directory','audit_personnel_links','users','audit_cal_inventories','audit_cal_personnel_assignments','audit_cal_field_events','activity_logs','dashboard_user_prefs'];
$before=[];
foreach($tables as $table) {
 $rows=aper_query($conn,"SELECT * FROM `$table` ORDER BY 1");
 $before[$table]=['columns'=>array_column(aper_query($conn,"SHOW COLUMNS FROM `$table`"),'Field'),'rows'=>count($rows),'sha256'=>hash('sha256',json_encode($rows))];
}
file_put_contents(__DIR__.'/before.json',json_encode($before,JSON_PRETTY_PRINT));
// Backup affected local table structure/data only, never packaged.
$backup=__DIR__.'/../../_codex_backups/V2.706_20261023/audit_directory_backup.json';
file_put_contents($backup,json_encode(['schema'=>aper_query($conn,'SHOW CREATE TABLE audit_directory'),'records'=>aper_query($conn,'SELECT * FROM audit_directory ORDER BY id')],JSON_PRETTY_PRINT));
$sql=file_get_contents(__DIR__.'/../../migrations/V2_706_audit_directory_end_dates.sql');
mysqli_multi_query($conn,$sql);do {if($res=mysqli_store_result($conn))mysqli_free_result($res);}while(mysqli_more_results($conn)&&mysqli_next_result($conn));
adir_ensure_schema($conn);
$model=adir_status_model(aper_query($conn,'SELECT * FROM audit_directory'));
file_put_contents(__DIR__.'/local.json',json_encode(['rows'=>$model['total'],'counts'=>$model['counts'],'years'=>$model['years'],'migration'=>'PASS']));
$test='ordesk_directory_v2706_'.date('His');
mysqli_query($conn,"CREATE DATABASE `$test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
foreach(aper_query($conn,'SHOW TABLES') as $r){$t=array_values($r)[0];mysqli_query($conn,"CREATE TABLE `$test`.`$t` LIKE `$source`.`$t`");}
mysqli_select_db($conn,$test);
aper_query($conn,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
foreach([[101,'Test Audit Coordinator','TC','AUDIT'],[102,'Test Field Auditor','STAFF','AUDIT'],[103,'Test System Administrator','ADMIN',''],[104,'Test Other Coordinator','TC','HR'],[105,'Test Audit Manager','MANAGER','AUDIT']]as $u)
 aper_query($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,branch,sc_tag,status) VALUES(?,?,?,'TEST-NOT-A-LOGIN',?,?,'','','ACTIVE')",[$u[0],$u[1],'test'.$u[0].'@example.invalid',$u[2],$u[3]]);
$today=adir_today();
$fixture=[
 [201,'0002','Test Alpha Auditor','ACTIVE','Audit Specialist','2020-01-31',null,null,null,null],
 [202,'10','Test Bravo Employee With A Very Long Full Name','RESIGN','Internal Clerk','2024-02-29','2025-02-28',null,null,null],
 [203,'003','Test Charlie Auditor','AWOL','External Clerk','2025-04-01',null,null,'2026-02-28',null],
 [204,'25','Test Delta Auditor','TERMINATED','Audit Specialist','2025-07-15',null,null,null,'2026-10-01'],
 [205,'5','Test Echo Auditor','TRANSFER','External Clerk','2024-01-01',null,'2026-05-01',null,null],
 [206,'99','Test Foxtrot Missing Dates','ACTIVE','',null,null,null,null,null],
 [207,'07','Test Golf Auditor','ACTIVE','Audit Specialist','2026-08-31',null,null,null,null],
 [208,'A100','Test Hotel <img src=x onerror=alert(1)>','ACTIVE','Internal Clerk','2013-12-31',null,null,null,null],
 [209,'010','Test India Missing AWOL Date','AWOL','External Clerk','2023-01-01',null,null,null,null],
 [210,'200','Test Juliet Recently Hired','ACTIVE','External Clerk',$today,null,null,null,null]
];
foreach($fixture as $row)aper_query($conn,'INSERT INTO audit_directory(id,employee_code,full_name,status,position,date_hired,resignation_date,transfer_date,awol_date,termination_date) VALUES(?,?,?,?,?,?,?,?,?,?)',$row);
aper_query($conn,"INSERT INTO audit_personnel_links(employee_id,user_id,linked_by) VALUES(201,102,101)");
aper_query($conn,"UPDATE users SET employee_code='0002' WHERE id=102");
file_put_contents(__DIR__.'/test-db.txt',$test);
echo json_encode(['local_migration'=>'PASS','source_rows'=>$model['total'],'scratch'=>$test,'synthetic_employees'=>count($fixture)]),PHP_EOL;
