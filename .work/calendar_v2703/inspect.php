<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../helpers/audit_calendar.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
mysqli_set_charset($conn,'utf8mb4');
mysqli_begin_transaction($conn,MYSQLI_TRANS_START_READ_ONLY);
$rows=acal_load_rows($conn,2026,'2026-10-23');
$payload=acal_calendar_payload($conn,$rows,$rows,2026,false,2,'2026-10-23');
$payload['monthStart']=10;$payload['csrf']='';$payload['links']=['import'=>'audit_calendar.php?view=import'];
$targets=[];
foreach($payload['rows'] as $r) {
    foreach(['05','06','08','12','13','15','24'] as $day) {
        $date='2026-10-'.$day;
        if($r['ds'] && $r['ds']<=$date && $r['de']>=$date) $targets[$date][]=['id'=>$r['id'],'branch'=>$r['b'],'physical'=>$r['p'],'reporting'=>$r['rp'],'names'=>array_values(array_unique(array_merge($r['pn'],$r['rn'])))];
    }
}
$fingerprints=[];
foreach(['audit_cal_inventories','audit_cal_personnel_assignments','audit_directory','audit_personnel_links','users','audit_cal_logs','audit_cal_settings','audit_cal_import_batches'] as $table){
    $all=acal_rows($conn,"SELECT * FROM `$table` ORDER BY 1");
    $fingerprints[$table]=['rows'=>count($all),'sha256'=>hash('sha256',json_encode($all))];
}
file_put_contents(__DIR__.'/before.json',json_encode($fingerprints,JSON_PRETTY_PRINT));
file_put_contents(__DIR__.'/real-payload.json',json_encode($payload,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
file_put_contents(__DIR__.'/target-dates.json',json_encode($targets,JSON_PRETTY_PRINT));
echo json_encode(['schedules'=>count($rows),'directory_rows'=>$fingerprints['audit_directory']['rows'],'assignment_rows'=>$fingerprints['audit_cal_personnel_assignments']['rows'],'target_dates'=>$targets],JSON_PRETTY_PRINT),PHP_EOL;
mysqli_rollback($conn);
