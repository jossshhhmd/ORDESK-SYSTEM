<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
require __DIR__.'/../../helpers/access.php';
require __DIR__.'/../../helpers/audit_field_operations.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),trim(file_get_contents(__DIR__.'/test-db.txt')));
$_SESSION=['user_id'=>101,'role'=>'STAFF','department'=>'AUDIT'];
try{af_detail($c,301);echo 'PASS';}catch(Throwable $e){echo $e->getMessage(),PHP_EOL,$e->getTraceAsString();}
