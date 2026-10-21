<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../config/database.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$original=mysqli_fetch_row(mysqli_query($conn,'SELECT DATABASE()'))[0];
$stamp=date('Ymd_His');$db='ordesk_v2689_test_'.$stamp;
$history=[];
foreach(['users','audit_directory','audit_cal_inventories','audit_cal_import_batches','audit_cal_logs','audit_cal_settings','activity_logs']as $t){
 $r=mysqli_query($conn,"SELECT * FROM `$t` ORDER BY 1");$rows=mysqli_fetch_all($r,MYSQLI_ASSOC);$history[$t]=['sha256'=>hash('sha256',json_encode($rows)),'rows'=>count($rows)];
}
file_put_contents(__DIR__.'/local_before.json',json_encode($history,JSON_PRETTY_PRINT));
function create_db($conn,$db){mysqli_query($conn,"CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");mysqli_select_db($conn,$db);}
function run_update($conn){
 $sql=file_get_contents(__DIR__.'/../../migrations/V2_688_audit_personnel_update.sql');mysqli_multi_query($conn,$sql);$messages=[];
 do{if($r=mysqli_store_result($conn)){while($row=mysqli_fetch_assoc($r))if(isset($row['installation_result'])||isset($row['preflight_result']))$messages[]=$row;mysqli_free_result($r);}if(!mysqli_more_results($conn))break;mysqli_next_result($conn);}while(true);return $messages;
}
// Initial installation over the real base schema shape, without copying real user records.
$templates=[];foreach(['users','activity_logs','ordesk_session_registry','ordesk_user_module_permissions','dashboard_user_prefs','ordesk_security_events','login_attempts','audit_cal_inventories','audit_cal_import_batches','audit_cal_settings','audit_cal_logs']as $t){
 $r=mysqli_query($conn,"SHOW TABLES LIKE '$t'");if(mysqli_num_rows($r))$templates[$t]=mysqli_fetch_row(mysqli_query($conn,"SHOW CREATE TABLE `$t`"))[1];
}
$templates['users']=preg_replace('/^\s*`employee_code`[^\n]+\n/m','',$templates['users']);
$templates['users']=preg_replace('/^\s*UNIQUE KEY `uq_personnel_employee_code`[^\n]+\n/m','',$templates['users']);
$templates['users']=preg_replace('/,\s*\)/',"\n)",$templates['users']);
create_db($conn,$db);foreach($templates as $sql)mysqli_query($conn,$sql);
mysqli_query($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,status,branch,sc_tag) VALUES(9001,'Synthetic TC','fixture9001@example.invalid','unusable','TC','AUDIT','ACTIVE','','')");
$beforeUser=mysqli_fetch_assoc(mysqli_query($conn,'SELECT * FROM users WHERE id=9001'));
$initial=run_update($conn);$afterUser=mysqli_fetch_assoc(mysqli_query($conn,'SELECT * FROM users WHERE id=9001'));unset($afterUser['employee_code']);
if($beforeUser!==$afterUser)throw new RuntimeException('Initial migration changed a base user record.');
$installed=mysqli_fetch_row(mysqli_query($conn,'SELECT COUNT(*) FROM audit_personnel_schema WHERE version=2688'))[0];if(!$installed)throw new RuntimeException('Initial schema marker missing.');
$installedAt=mysqli_fetch_row(mysqli_query($conn,'SELECT installed_at FROM audit_personnel_schema WHERE version=2688'))[0];
$rerun=run_update($conn);if(mysqli_fetch_row(mysqli_query($conn,'SELECT installed_at FROM audit_personnel_schema WHERE version=2688'))[0]!==$installedAt)throw new RuntimeException('Rerun rewrote marker.');
// Partial installation: empty link table missing columns/indexes, existing Directory remarks retained.
$partial=$db.'_partial';create_db($conn,$partial);
mysqli_query($conn,'CREATE TABLE users(id INT PRIMARY KEY,employee_code VARCHAR(40) NULL)');
mysqli_query($conn,"INSERT INTO users VALUES(1,'KEEP-001')");
mysqli_query($conn,'CREATE TABLE audit_personnel_links(employee_id INT NOT NULL PRIMARY KEY)');
$partialResult=run_update($conn);
if(mysqli_fetch_row(mysqli_query($conn,'SELECT employee_code FROM users WHERE id=1'))[0]!=='KEEP-001')throw new RuntimeException('Partial recovery changed account data.');
if(!mysqli_fetch_row(mysqli_query($conn,'SELECT version FROM audit_personnel_schema WHERE version=2688')))throw new RuntimeException('Partial recovery incomplete.');
// Duplicate preflight must leave data and schema untouched, even if SQL clients continue execution.
$duplicate=$db.'_duplicate';create_db($conn,$duplicate);
mysqli_query($conn,'CREATE TABLE users(id INT PRIMARY KEY,employee_code VARCHAR(40) NULL)');mysqli_query($conn,"INSERT INTO users VALUES(1,'DUP-1'),(2,'DUP-1')");
$dupeResult=run_update($conn);
if(mysqli_num_rows(mysqli_query($conn,"SHOW TABLES LIKE 'audit_directory'"))||mysqli_fetch_row(mysqli_query($conn,'SELECT COUNT(*) FROM users'))[0]!=2)throw new RuntimeException('Duplicate preflight did not stop schema changes.');
mysqli_select_db($conn,$db);
foreach([[9002,'MANAGER','AUDIT'],[9003,'STAFF','AUDIT'],[9004,'MANAGER','HR'],[9005,'ADMIN',''],[9006,'STAFF','AUDIT']]as [$id,$role,$department]){
 $s=mysqli_prepare($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,status,branch,sc_tag) VALUES(?,?,?,?,?,?,'ACTIVE','','')");$name='Synthetic '.$role.' '.$id;$email='fixture'.$id.'@example.invalid';$hash=password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);mysqli_stmt_bind_param($s,'isssss',$id,$name,$email,$hash,$role,$department);mysqli_stmt_execute($s);
}
mysqli_query($conn,"INSERT INTO audit_cal_inventories(id,schedule_year,month_no,quarter_no,area,branch_code,company,outlet_type,inventory_date,inventory_end_date,inventory_text,inventory_type,physical_by,reporting_by,closed_report_date,closed_text,remarks,branch_status,source,source_sheet) VALUES(7001,2026,1,1,'TEST','SYNTHETIC','TEST','TEST','2026-01-02','2026-01-02','','REGULAR','Legacy Auditor','Legacy Reporter','2026-01-05','','Historical fixture','ACTIVE','MANUAL','TEST')");
file_put_contents(__DIR__.'/test_db.txt',$db);
file_put_contents(__DIR__.'/schema_verification.json',json_encode(['initial'=>$initial,'rerun'=>$rerun,'partial'=>$partialResult,'duplicate_stop'=>$dupeResult,'base_user_preserved'=>true,'db'=>$db],JSON_PRETTY_PRINT));
echo "Isolated setup and SQL initial/rerun/partial/duplicate-preservation checks passed. Database: $db\n";
