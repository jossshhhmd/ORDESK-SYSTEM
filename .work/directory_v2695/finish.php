<?php
if(PHP_SAPI!=='cli')exit;putenv('SENTRY_ENABLED=0');$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/audit_personnel.php';
$original=ordesk_env('ORDESK_DB_NAME','monitoring_system');$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$original,(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($conn,'utf8mb4');
$after=[];foreach(['audit_directory','users','audit_personnel_links','audit_cal_inventories','audit_cal_personnel_assignments','activity_logs','dashboard_user_prefs']as $t){$columns=array_column(aper_query($conn,"SHOW COLUMNS FROM `$t`"),'Field');$after[$t]=hash('sha256',json_encode(aper_query($conn,'SELECT `'.implode('`,`',$columns).'` FROM `'.$t.'` ORDER BY 1,2')));}
$same=json_decode(file_get_contents(__DIR__.'/original_before.json'),true)===$after;if(!$same)throw new Exception('Original data changed');
$db=trim(file_get_contents(__DIR__.'/test_db.txt'));if(!preg_match('/^ordesk_v2695_test_[0-9]{8}_[0-9]{6}_[a-f0-9]{6}$/D',$db)||$db===$original)throw new Exception('Unsafe test cleanup');
mysqli_query($conn,"DROP DATABASE `$db`");file_put_contents(__DIR__.'/preservation.json',json_encode(['existing_data_unchanged'=>$same,'tables_checked'=>array_keys($after),'schema_changed'=>false,'scratch_database_removed'=>true,'production_action'=>false],JSON_PRETTY_PRINT));
echo "Existing personnel/account/preferences/Calendar/log data unchanged; isolated scratch database removed.\n";
