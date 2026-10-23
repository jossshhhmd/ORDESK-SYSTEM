<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';require __DIR__.'/../../helpers/audit_field_operations.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'));
mysqli_set_charset($c,'utf8mb4');
$before=json_decode(file_get_contents(__DIR__.'/before.json'),true);$after=[];
foreach($before as $table=>$expected){$rows=aper_query($c,"SELECT * FROM `$table` ORDER BY 1");$after[$table]=['rows'=>count($rows),'sha256'=>hash('sha256',json_encode($rows))];}
if($before!==$after)throw new RuntimeException('Original data changed.');
af_require_schema($c);
if((int)aper_query($c,'SELECT COUNT(*) n FROM audit_cal_field_events')[0]['n']!==0)throw new RuntimeException('Original database has test field data.');
$test=trim(file_get_contents(__DIR__.'/test-db.txt'));if(!preg_match('/^ordesk_field_v2704_\d{6}$/D',$test))throw new RuntimeException('Unexpected test database.');
mysqli_select_db($c,$test);
$events=aper_query($c,'SELECT * FROM audit_cal_field_events ORDER BY id');
$historyHash=hash('sha256',json_encode($events));
mysqli_multi_query($c,file_get_contents(__DIR__.'/../../migrations/V2_704_audit_field_operations.sql'));do{if($r=mysqli_store_result($c))mysqli_free_result($r);}while(mysqli_more_results($c)&&mysqli_next_result($c));
if($historyHash!==hash('sha256',json_encode(aper_query($c,'SELECT * FROM audit_cal_field_events ORDER BY id'))))throw new RuntimeException('Rerun changed history.');
// The upload belongs to this exact synthetic batch; remove only this test-generated file.
$deleted=0;
foreach(aper_query($c,"SELECT stored_path FROM audit_cal_import_batches WHERE original_name='FIELD-V2704-SYNTHETIC.xlsx'") as $row){
 $relative=$row['stored_path'];if(!preg_match('~^uploads/audit_calendar_imports/ACAL-[A-Za-z0-9-]+\.xlsx$~D',$relative))throw new RuntimeException('Unexpected test upload path.');
 $base=realpath(__DIR__.'/../..');$path=realpath($base.'/'.$relative);$allowed=realpath($base.'/uploads/audit_calendar_imports');
 if($path&&$allowed&&str_starts_with($path,$allowed.DIRECTORY_SEPARATOR)){unlink($path);$deleted++;}
}
file_put_contents(__DIR__.'/preservation.json',json_encode(['result'=>'PASS','original'=>$after,'local_field_events'=>0,'synthetic_history_events'=>count($events),'migration_rerun'=>'PASS','test_uploads_removed'=>$deleted],JSON_PRETTY_PRINT));
echo json_encode(['preservation'=>'PASS','original_tables'=>count($after),'original_schedules'=>$after['audit_cal_inventories']['rows'],'local_field_events'=>0,'synthetic_history_events'=>count($events),'migration_rerun'=>'PASS','test_uploads_removed'=>$deleted]),PHP_EOL;
