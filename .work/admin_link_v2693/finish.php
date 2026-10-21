<?php
if(PHP_SAPI!=='cli')exit;putenv('SENTRY_ENABLED=0');$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/audit_personnel.php';
$original=ordesk_env('ORDESK_DB_NAME','monitoring_system');$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$original,(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($conn,'utf8mb4');
$after=[];foreach(['users','audit_directory','audit_personnel_links','activity_logs','audit_cal_inventories']as $t)$after[$t]=hash('sha256',json_encode(aper_query($conn,"SELECT * FROM `$t` ORDER BY 1")));
$same=json_decode(file_get_contents(__DIR__.'/original_before.json'),true)===$after;if(!$same)throw new Exception('Original DB changed; investigate');
$db=trim(file_get_contents(__DIR__.'/test_db.txt'));if(!preg_match('/^ordesk_v2693_test_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}$/D',$db)||$db===$original)throw new Exception('Unsafe cleanup');
mysqli_query($conn,"DROP DATABASE `$db`");file_put_contents(__DIR__.'/preservation.json',json_encode(['original_tables_unchanged'=>$same,'tables_checked'=>array_keys($after),'scratch_database_removed'=>true,'migrations_run'=>false],JSON_PRETTY_PRINT));echo 'Original database fingerprints unchanged; scratch database removed.'.PHP_EOL;
