<?php
$c=new mysqli('127.0.0.1','root','','monitoring_system');
foreach(['users','audit_directory','audit_cal_inventories'] as $t){echo $t.PHP_EOL;foreach($c->query("SHOW COLUMNS FROM `$t`") as $r)if($r['Null']==='NO'&&$r['Default']===null&&!str_contains($r['Extra'],'auto_increment'))echo $r['Field'].' '.$r['Type'].PHP_EOL;}
echo 'Tables: ';foreach($c->query("SHOW TABLES LIKE 'audit_cal_%'") as $r)echo array_values($r)[0].' ';
