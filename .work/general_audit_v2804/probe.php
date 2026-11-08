<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $c=new mysqli('127.0.0.1','root','');
    echo 'Local disposable DB connection available; server '.$c->server_info.PHP_EOL;
    // Read metadata only; no application table/data mutation.
    $r=$c->query("SELECT TABLE_SCHEMA,TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_NAME IN ('audit_cal_inventories','audit_directory','audit_cal_native_daily') AND COLUMN_NAME IN ('id','employee_id') AND TABLE_SCHEMA NOT LIKE 'ordesk_test_%'");
    foreach($r as $row)echo implode(' | ',$row).PHP_EOL;
} catch(Throwable $e) { echo 'Fixture unavailable: '.$e->getMessage().PHP_EOL; exit(1); }
