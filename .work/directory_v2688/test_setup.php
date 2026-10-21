<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../../config/database.php';
$hist=[];foreach(['audit_cal_inventories','audit_cal_import_batches','audit_cal_logs','audit_cal_settings']as $t){$r=mysqli_query($conn,"SELECT * FROM `$t` ORDER BY 1");$hist[$t]=hash('sha256',json_encode(mysqli_fetch_all($r,MYSQLI_ASSOC)));}
file_put_contents(__DIR__.'/history_before.json',json_encode($hist));
$db='ordesk_v2688_test_20261021';mysqli_query($conn,"CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$tables=['users','audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','audit_cal_inventories','audit_cal_import_batches','audit_cal_settings','audit_cal_logs','activity_logs','ordesk_session_registry','ordesk_user_module_permissions','dashboard_user_prefs','ordesk_security_events','login_attempts'];
foreach($tables as $t){$r=mysqli_query($conn,"SHOW TABLES LIKE '$t'");if(!mysqli_num_rows($r))continue;$create=mysqli_fetch_row(mysqli_query($conn,"SHOW CREATE TABLE `$t`"))[1];$create=preg_replace('/CREATE TABLE `'.preg_quote($t,'/').'`/','CREATE TABLE IF NOT EXISTS `'.$db.'`.`'.$t.'`',$create,1);mysqli_query($conn,$create);}
mysqli_select_db($conn,$db);
if((int)mysqli_fetch_row(mysqli_query($conn,'SELECT COUNT(*) FROM users'))[0]>0)throw new RuntimeException('Test database occupied; do not rerun scenarios.');
foreach([[9001,'TC','AUDIT'],[9002,'MANAGER','AUDIT'],[9003,'STAFF','AUDIT'],[9004,'MANAGER','HR'],[9005,'ADMIN',''],[9006,'STAFF','AUDIT']]as [$id,$role,$department]){
 $s=mysqli_prepare($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,status,branch,sc_tag) VALUES(?,?,?,?,?,?,'ACTIVE','','')");$name='Synthetic '.$role.' '.$id;$email='fixture'.$id.'@example.invalid';$hash=password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);mysqli_stmt_bind_param($s,'isssss',$id,$name,$email,$hash,$role,$department);mysqli_stmt_execute($s);
}
mysqli_query($conn,'INSERT IGNORE INTO audit_personnel_schema(version) VALUES(2688)');
mysqli_query($conn,"INSERT INTO audit_cal_inventories(id,schedule_year,month_no,quarter_no,area,branch_code,company,outlet_type,inventory_date,inventory_end_date,inventory_text,inventory_type,physical_by,reporting_by,closed_report_date,closed_text,remarks,branch_status,source,source_sheet) VALUES(7001,2026,1,1,'TEST','SYNTHETIC','TEST','TEST','2026-01-02','2026-01-02','','REGULAR','Legacy Auditor','Legacy Reporter','2026-01-05','','Historical fixture','ACTIVE','MANUAL','TEST')");
echo "$db isolated fixture database ready. No real accounts copied.\n";
