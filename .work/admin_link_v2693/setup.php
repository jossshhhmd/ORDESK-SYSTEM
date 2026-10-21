<?php
if(PHP_SAPI!=='cli')exit;
putenv('SENTRY_ENABLED=0');
$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/audit_personnel_admin.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$original=ordesk_env('ORDESK_DB_NAME','monitoring_system');
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$original,(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($conn,'utf8mb4');
function fingerprint($conn){$out=[];foreach(['users','audit_directory','audit_personnel_links','activity_logs','audit_cal_inventories']as $t)$out[$t]=hash('sha256',json_encode(aper_query($conn,"SELECT * FROM `$t` ORDER BY 1")));return $out;}
file_put_contents(__DIR__.'/original_before.json',json_encode(fingerprint($conn)));
$identity=['environment'=>'localhost only; user confirms target is live','matching_local_accounts'=>count(aper_query($conn,"SELECT id FROM users WHERE employee_code='14570' OR full_name LIKE '%Glaiza%Francisco%'")),'directory_14570'=>aper_query($conn,"SELECT id,employee_code,position,status FROM audit_directory WHERE employee_code='14570'"),'live_identity_and_position'=>'UNVERIFIED; must verify in Admin review before linking'];
file_put_contents(__DIR__.'/identity.json',json_encode($identity,JSON_PRETTY_PRINT));
if(is_file(__DIR__.'/test_db.txt')){
 $old=trim(file_get_contents(__DIR__.'/test_db.txt'));
 if(preg_match('/^ordesk_v2693_test_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}$/D',$old)&&$old!==$original)mysqli_query($conn,"DROP DATABASE IF EXISTS `$old`");
}
$db='ordesk_v2693_test_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
if(!preg_match('/^[a-zA-Z0-9_]+$/D',$original)||$db===$original)throw new Exception('Unsafe isolation');
mysqli_query($conn,"CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
file_put_contents(__DIR__.'/test_db.txt',$db);
foreach(['users','audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','activity_logs','ordesk_session_registry','ordesk_admin_mode_audit','ordesk_user_module_permissions','ordesk_security_events','login_attempts','audit_cal_inventories','audit_cal_import_batches','audit_cal_settings','audit_cal_logs']as $t){
 if(aper_query($conn,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?',[$original,$t]))mysqli_query($conn,"CREATE TABLE `$db`.`$t` LIKE `$original`.`$t`");
}
mysqli_select_db($conn,$db);aper_query($conn,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
if(!aper_ready($conn))throw new Exception('Installed schema not ready');
foreach(aper_query($conn,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('users','audit_directory','audit_personnel_links','activity_logs')")as $r)if($r['ENGINE']!=='InnoDB')throw new Exception('Transaction engine missing');
foreach([[9001,'ADMIN','ADMIN'],[9002,'ADMIN','ADMIN'],[9010,'TC','AUDIT'],[9011,'MANAGER','AUDIT'],[9012,'STAFF','AUDIT'],[9013,'STAFF','MIS'],[9020,'TC','AUDIT'],[9021,'TC','AUDIT'],[9022,'TC','AUDIT'],[9023,'TC','AUDIT'],[9024,'TC','AUDIT'],[9025,'TC','AUDIT'],[9026,'TC','AUDIT'],[9030,'STAFF','AUDIT'],[9031,'STAFF','AUDIT']]as [$id,$role,$dep])
 aper_query($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,status,branch,sc_tag) VALUES(?,?,?,'unusable-test-hash',?,?,'ACTIVE','','')",[$id,'Synthetic '.$id,'fixture'.$id.'@example.invalid',$role,$dep]);
aper_query($conn,"UPDATE users SET status='INACTIVE' WHERE id=9021");
$_SESSION=['user_id'=>9001,'role'=>'ADMIN','full_name'=>'Synthetic Admin','email'=>'fixture9001@example.invalid'];
foreach([['SYN-TC','Audit Team Coordinator','ACTIVE'],['SYN-MAN','Audit Specialist','ACTIVE'],['SYN-STAFF','Audit Clerk (Internal)','ACTIVE'],['SYN-CREATE','Audit Clerk (External)','ACTIVE'],['SYN-INACTIVE','','ACTIVE'],['SYN-RESIGN','Audit Team Coordinator','RESIGN'],['SYN-CONFLICT','Audit Specialist','ACTIVE'],['SYN-CODE','Audit Specialist','ACTIVE'],['SYN-RACE-A','Audit Specialist','ACTIVE'],['SYN-RACE-B','Audit Specialist','ACTIVE'],['SYN-STALE','Audit Specialist','ACTIVE']]as [$code,$pos,$status]){
 $d=adir_clean_record(['employee_code'=>$code,'full_name'=>'Synthetic employee '.$code,'position'=>$pos,'status'=>$status]);
 if($d['errors'])throw new Exception(implode(';',$d['errors']));adir_insert($conn,$d['data'],'MANUAL',adir_actor());
}
aper_query($conn,"UPDATE users SET employee_code='SYN-CODE' WHERE id=9025");
echo 'Scratch schema and synthetic fixtures ready; no original records copied.'.PHP_EOL;
