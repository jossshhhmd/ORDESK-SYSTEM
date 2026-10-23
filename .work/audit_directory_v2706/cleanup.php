<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../helpers/bootstrap.php';require __DIR__.'/../../config/database.php';
$database=trim(file_get_contents(__DIR__.'/test-db.txt'));
$source=mysqli_fetch_row(mysqli_query($conn,'SELECT DATABASE()'))[0];
if(!preg_match('/^ordesk_directory_v2706_\d{6}$/D',$database)||$database===$source)throw new RuntimeException('Unsafe cleanup target.');
$check=mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM `$database`.users WHERE email NOT LIKE '%@example.invalid' OR password_hash<>'TEST-NOT-A-LOGIN'"))[0];
if((int)$check!==0)throw new RuntimeException('Unexpected non-fixture account; cleanup stopped.');
mysqli_query($conn,"DROP DATABASE `$database`");
$out=['status'=>'PASS','scratch_database_removed'=>$database,'source_database_unchanged'=>true];
file_put_contents(__DIR__.'/cleanup.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out),PHP_EOL;
