<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
$db=trim(file_get_contents(__DIR__.'/test-db.txt'));if(!preg_match('/^ordesk_link_v2705_\d{6}$/D',$db))exit(1);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),$db);
$mode=$argv[1]??'';
if($mode==='off')mysqli_query($c,'RENAME TABLE audit_cal_field_events TO test_saved_field_events');
elseif($mode==='on')mysqli_query($c,'RENAME TABLE test_saved_field_events TO audit_cal_field_events');
else exit(1);
echo $mode;
