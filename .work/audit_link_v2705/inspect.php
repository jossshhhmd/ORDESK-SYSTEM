<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../helpers/access.php';
require __DIR__.'/../../helpers/audit_field_operations.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($c,'utf8mb4');
$out=[];
foreach(['users','audit_directory','audit_personnel_links','audit_cal_personnel_assignments','audit_cal_inventories','audit_cal_field_events','activity_logs'] as $t){$rows=aper_query($c,"SELECT * FROM `$t` ORDER BY 1");$out['fingerprints'][$t]=['rows'=>count($rows),'sha256'=>hash('sha256',json_encode($rows))];}
try{af_require_schema($c);$out['field_schema']='ready';}catch(Throwable $e){$out['field_schema']=$e->getMessage();}
$out['possible_users']=aper_query($c,"SELECT id,full_name,employee_code,role,department,status FROM users WHERE full_name LIKE '%Rosella%' OR full_name LIKE '%Campo%'");
$out['possible_directory']=aper_query($c,"SELECT id,full_name,employee_code,status FROM audit_directory WHERE full_name LIKE '%Rosella%' OR full_name LIKE '%Campo%'");
$out['legacy_schedules']=aper_query($c,"SELECT id,branch_code,inventory_date,physical_by,reporting_by FROM audit_cal_inventories WHERE physical_by LIKE '%Rosella%' OR physical_by LIKE '%Campo%' OR reporting_by LIKE '%Rosella%' OR reporting_by LIKE '%Campo%'");
file_put_contents(__DIR__.'/inspection.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out,JSON_PRETTY_PRINT);
