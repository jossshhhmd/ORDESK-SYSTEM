<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';require __DIR__.'/../../helpers/audit_personnel.php';
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));mysqli_set_charset($c,'utf8mb4');
$before=json_decode(file_get_contents(__DIR__.'/inspection.json'),true)['fingerprints'];$out=[];
foreach($before as $t=>$fp){$rows=aper_query($c,"SELECT * FROM `$t` ORDER BY 1");$after=['rows'=>count($rows),'sha256'=>hash('sha256',json_encode($rows))];if($after!==$fp)throw new RuntimeException('Source changed: '.$t);$out[$t]=['rows'=>$after['rows'],'unchanged'=>true];}
file_put_contents(__DIR__.'/preservation.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode(['result'=>'PASS','unchanged_tables'=>count($out)]);
