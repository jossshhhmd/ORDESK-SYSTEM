<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
$test=trim(file_get_contents(__DIR__.'/test-db.txt'));
if(!preg_match('/^ordesk_field_v2704_\d{6}$/D',$test)||$test===ordesk_env('ORDESK_DB_NAME','monitoring_system'))throw new RuntimeException('Unexpected cleanup target.');
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''));
$r=mysqli_query($c,"SELECT COUNT(*) n FROM `$test`.users WHERE email NOT LIKE 'field%@example.invalid'");
if((int)mysqli_fetch_assoc($r)['n']!==0)throw new RuntimeException('Non-fixture users present; do not remove.');
mysqli_query($c,"DROP DATABASE `$test`");
file_put_contents(__DIR__.'/cleanup.json',json_encode(['scratch_database_removed'=>$test,'local_business_database_retained'=>true]));
echo 'Only generated synthetic database removed.',PHP_EOL;
