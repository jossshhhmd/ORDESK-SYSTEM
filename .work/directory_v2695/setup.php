<?php
if(PHP_SAPI!=='cli')exit;
putenv('SENTRY_ENABLED=0');$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/audit_directory.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$original=ordesk_env('ORDESK_DB_NAME','monitoring_system');
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$original,(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($conn,'utf8mb4');
function fingerprints($conn){$out=[];foreach(['audit_directory','users','audit_personnel_links','audit_cal_inventories','audit_cal_personnel_assignments','activity_logs','dashboard_user_prefs']as $t)$out[$t]=hash('sha256',json_encode(aper_query($conn,"SELECT * FROM `$t` ORDER BY 1,2")));return $out;}
file_put_contents(__DIR__.'/original_before.json',json_encode(fingerprints($conn)));
$db='ordesk_v2695_test_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));if(!preg_match('/^[a-zA-Z0-9_]+$/D',$original)||$db===$original)throw new Exception('Unsafe isolation');
mysqli_query($conn,"CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");file_put_contents(__DIR__.'/test_db.txt',$db);
$tables=['users','audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_personnel_schema','activity_logs','ordesk_session_registry','ordesk_admin_mode_audit','ordesk_user_module_permissions','ordesk_security_events','login_attempts','audit_cal_inventories','audit_cal_import_batches','audit_cal_settings','audit_cal_logs','dashboard_user_prefs'];
foreach($tables as $t)if(aper_query($conn,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?',[$original,$t]))mysqli_query($conn,"CREATE TABLE `$db`.`$t` LIKE `$original`.`$t`");
mysqli_select_db($conn,$db);aper_query($conn,'INSERT INTO audit_personnel_schema(version) VALUES(2688)');
adir_ensure_schema($conn);
foreach([[9001,'TC','AUDIT'],[9002,'MANAGER','AUDIT'],[9003,'ADMIN','ADMIN'],[9004,'STAFF','AUDIT'],[9005,'STAFF','AUDIT']]as [$id,$role,$dept])aper_query($conn,"INSERT INTO users(id,full_name,email,password_hash,role,department,status,branch,sc_tag) VALUES(?,?,?,'unusable-test-hash',?,?,'ACTIVE','','')",[$id,'Synthetic '.$id,'fixture'.$id.'@example.invalid',$role,$dept]);
$_SESSION=['user_id'=>9001,'full_name'=>'Synthetic TC','email'=>'fixture9001@example.invalid','role'=>'TC','department'=>'AUDIT'];
$fixtures=[
['BOUND-A','Boundary Alpha','ACTIVE','Audit Specialist','2020-01-01',null,null],
['BOUND-B','Boundary Beta','ACTIVE','Audit Specialist','2020-01-31',null,null],
['BOUND-C','Boundary Gamma','ACTIVE','Audit Clerk (Internal)','2020-02-01',null,null],
['MISSING','Missing dates','ACTIVE','Audit Specialist',null,null,null],
['RESIGNED','Resigned Synthetic','RESIGN','Audit Specialist','2020-02-29','2024-02-29',null],
['TRANSFERRED','Transferred Synthetic','TRANSFER','Audit Clerk (External)','2020-01-31',null,'2020-02-29'],
['LEGACY-TRANSFER','Missing transfer event','TRANSFER','Audit Specialist','2020-01-01',null,null],
['SAME-DAY','Same day Synthetic','RESIGN','Audit Specialist','2024-02-29','2024-02-29',null],
['AWOL','AWOL Synthetic','AWOL','Audit Specialist','2020-01-01',null,null],
['EDIT','Editable Synthetic Long Name '.str_repeat('Long Name ',12),'ACTIVE','Audit Specialist','2020-01-15',null,null],
['LINK','Linked Synthetic','ACTIVE','Audit Specialist','2020-01-15',null,null],
];
foreach($fixtures as [$code,$name,$status,$position,$hired,$resign,$transfer]){
 $c=adir_clean_record(['employee_code'=>$code,'full_name'=>$name,'status'=>$status,'position'=>$position,'date_hired'=>$hired,'resignation_date'=>$resign,'transfer_date'=>$transfer]);if($c['errors'])throw new Exception(implode(';',$c['errors']));$id=adir_insert($conn,$c['data'],'MANUAL',adir_actor());
 if($code==='LINK'){aper_query($conn,"UPDATE users SET employee_code='LINK' WHERE id=9004");aper_query($conn,'INSERT INTO audit_personnel_links(employee_id,user_id,access_epoch,linked_by) VALUES(?,9004,5,9001)',[$id]);}
}
for($i=0;$i<52;$i++){ $c=adir_clean_record(['employee_code'=>'PAGE-'.$i,'full_name'=>'Pagination Synthetic '.sprintf('%02d',$i),'status'=>'ACTIVE','position'=>'Audit Clerk (External)','date_hired'=>'2021-01-01']);adir_insert($conn,$c['data'],'MANUAL',adir_actor()); }
foreach([['0002','Zeta Code Two'],['2','Alpha Code Two'],['10','Beta Code Ten'],['100','Gamma Code Hundred'],['9999999999999999999999999999999999999999','Largest Code'],['A2','Nonnumeric A Two'],['A10','Nonnumeric A Ten']]as [$code,$name]){
 $c=adir_clean_record(['employee_code'=>$code,'full_name'=>$name,'status'=>'ACTIVE','position'=>'','date_hired'=>'2020-01-01','present_address'=>str_repeat('Long Address ',25),'permanent_address'=>'Permanent Address Complete','personal_email'=>'long.synthetic.personnel.email@example.invalid','company_email'=>'company.synthetic@example.invalid','birth_date'=>'1990-01-01']);adir_insert($conn,$c['data'],'MANUAL',adir_actor());
}
aper_query($conn,"INSERT INTO audit_directory(employee_code,full_name,status,position,date_hired,transfer_date) VALUES('INVALID','Invalid event order','TRANSFER','Audit Specialist','2024-01-01','2023-01-01')");
echo "Scratch schema ready; Current schema cloned; no migration run. No original records copied.\n";
