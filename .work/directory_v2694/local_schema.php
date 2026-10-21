<?php
if(PHP_SAPI!=='cli')exit;putenv('SENTRY_ENABLED=0');$root=dirname(__DIR__,2);require $root.'/helpers/bootstrap.php';require $root.'/helpers/audit_directory.php';mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$db=ordesk_env('ORDESK_DB_NAME','monitoring_system');$conn=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$db,(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($conn,'utf8mb4');
function fingerprint($conn){$out=[];foreach(['audit_directory','users','audit_personnel_links','audit_cal_inventories','audit_cal_personnel_assignments','activity_logs','dashboard_user_prefs']as $t){$columns=array_column(aper_query($conn,"SHOW COLUMNS FROM `$t`"),'Field');$columns=array_values(array_diff($columns,['transfer_date']));$out[$t]=hash('sha256',json_encode(aper_query($conn,'SELECT `'.implode('`,`',$columns).'` FROM `'.$t.'` ORDER BY 1,2')));}return $out;}
$before=fingerprint($conn);if(json_decode(file_get_contents(__DIR__.'/original_before.json'),true)!==$before)throw new Exception('Original records changed during isolated testing');
// Private recovery export stays only in the excluded local backup folder.
$backup=$root.'/_codex_backups/V2.694_20261021/audit_directory_before_schema.sql';
if(file_exists($backup))throw new Exception('Refusing to overwrite a recovery export');
$create=aper_query($conn,'SHOW CREATE TABLE audit_directory')[0]['Create Table'];$rows=aper_query($conn,'SELECT * FROM audit_directory ORDER BY id');
$sql="-- Local recovery export. Contains personnel data; do not publish/package.\n-- Select the original database. Import only into a separately prepared recovery table/database.\n".$create.";\n";
foreach($rows as $row){$values=[];foreach($row as $v)$values[]=$v===null?'NULL':"'".mysqli_real_escape_string($conn,(string)$v)."'";$sql.='INSERT INTO audit_directory (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',$values).");\n";}
if(file_put_contents($backup,$sql)===false)throw new Exception('Recovery export failed');
$sql=file_get_contents($root.'/migrations/V2_694_audit_directory_transfer_date.sql');mysqli_multi_query($conn,$sql);do{if($r=mysqli_store_result($conn))mysqli_free_result($r);}while(mysqli_more_results($conn)&&mysqli_next_result($conn));
adir_ensure_schema($conn);if($before!==fingerprint($conn))throw new Exception('Existing data changed');
$nulls=aper_query($conn,'SELECT COUNT(*) n,COUNT(transfer_date) supplied FROM audit_directory')[0];if((int)$nulls['supplied']!==0)throw new Exception('Unexpected event backfill');
file_put_contents(__DIR__.'/local_schema.json',json_encode(['result'=>'PASS','environment'=>'local database only','column_added'=>'audit_directory.transfer_date DATE NULL','existing_data_fingerprints_unchanged'=>true,'private_recovery_export_created'=>true,'existing_transfer_dates_backfilled'=>0,'production_action'=>false],JSON_PRETTY_PRINT));
echo "Local additive schema applied after recovery export; original data unchanged.\n";
