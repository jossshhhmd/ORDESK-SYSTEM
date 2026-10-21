<?php
putenv('SENTRY_ENABLED=0');require dirname(__DIR__,2).'/helpers/bootstrap.php';
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(ordesk_env('ORDESK_DB_HOST','localhost'),ordesk_env('ORDESK_DB_USER','root'),ordesk_env('ORDESK_DB_PASS',''),ordesk_env('ORDESK_DB_NAME','monitoring_system'),(int)ordesk_env('ORDESK_DB_PORT','3306'));
$out=[];foreach(['audit_directory','dashboard_user_prefs']as $t){$r=mysqli_query($c,"SHOW COLUMNS FROM `$t`");$out[$t]=mysqli_fetch_all($r,MYSQLI_ASSOC);}echo json_encode($out,JSON_PRETTY_PRINT);
