<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';
$db=trim(file_get_contents(__DIR__.'/test-db.txt'));if(!preg_match('/^ordesk_link_v2705_\d{6}$/D',$db))exit(1);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''));
if(!mysqli_query($c,"DROP DATABASE `$db`"))exit(1);
file_put_contents(__DIR__.'/cleanup.json',json_encode(['scratch_removed'=>true,'database'=>$db]));echo 'Scratch database removed.';
