<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../../helpers/bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($conn,'utf8mb4');
mysqli_begin_transaction($conn, MYSQLI_TRANS_START_READ_ONLY);
$out=[];
$out['branch_columns']=mysqli_fetch_all(mysqli_query($conn,"SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND (COLUMN_NAME IN ('branch_name','branch_full_name','branch_description') OR TABLE_NAME LIKE '%branch%') ORDER BY TABLE_NAME,ORDINAL_POSITION"),MYSQLI_ASSOC);
foreach(['branch_masterlist','branch_master','branches','master_branches','branch_locations','audit_branch_masterlist'] as $t) {
    if(!mysqli_num_rows(mysqli_query($conn,"SHOW TABLES LIKE '$t'")))continue;
    $out['branch_sources'][$t]=array_column(mysqli_fetch_all(mysqli_query($conn,"SHOW COLUMNS FROM `$t`"),MYSQLI_ASSOC),'Field');
}
$out['calendar']=mysqli_fetch_all(mysqli_query($conn,"SELECT schedule_year,COUNT(*) rows_count,SUM(TRIM(physical_by)<>'') physical_named,SUM(TRIM(reporting_by)<>'') reporting_named FROM audit_cal_inventories GROUP BY schedule_year"),MYSQLI_ASSOC);
$out['assignment_links']=(int)mysqli_fetch_row(mysqli_query($conn,'SELECT COUNT(*) FROM audit_cal_personnel_assignments'))[0];
$out['target_account_matches']=(int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM users WHERE department='AUDIT' AND UPPER(TRIM(full_name))='GLAIZA FRANCISCO'"))[0];
$tables=['audit_cal_inventories','audit_cal_personnel_assignments','audit_directory','audit_personnel_links','users','audit_cal_logs','audit_cal_settings','audit_cal_import_batches'];
foreach($tables as $t) {
    if(!mysqli_num_rows(mysqli_query($conn,"SHOW TABLES LIKE '$t'")))continue;
    $rows=mysqli_fetch_all(mysqli_query($conn,"SELECT * FROM `$t` ORDER BY 1"),MYSQLI_ASSOC);
    $out['preservation'][$t]=['rows'=>count($rows),'sha256'=>hash('sha256',json_encode($rows))];
}
file_put_contents(__DIR__.'/before.json',json_encode($out,JSON_PRETTY_PRINT));
unset($out['preservation']);
echo json_encode($out,JSON_PRETTY_PRINT),PHP_EOL;
mysqli_rollback($conn);
