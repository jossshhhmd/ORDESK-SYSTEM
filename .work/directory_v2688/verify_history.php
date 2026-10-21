<?php
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../../config/database.php';
$before=json_decode(file_get_contents(__DIR__.'/history_before.json'),true);$result=[];
foreach($before as $table=>$hash){$r=mysqli_query($conn,"SELECT * FROM `$table` ORDER BY 1");$rows=mysqli_fetch_all($r,MYSQLI_ASSOC);$result[$table]=['unchanged'=>hash('sha256',json_encode($rows))===$hash,'rows'=>count($rows)];if(!$result[$table]['unchanged'])throw new RuntimeException('History changed: '.$table);}
$r=mysqli_query($conn,'SELECT COUNT(*) n FROM audit_directory');$result['actual_local_directory_rows']=(int)mysqli_fetch_assoc($r)['n'];
file_put_contents(__DIR__.'/history_verified.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
