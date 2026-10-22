<?php
mysqli_report(MYSQLI_REPORT_OFF);
$c=mysqli_connect(getenv('ORDESK_DB_HOST')?:'localhost',getenv('ORDESK_DB_USER')?:'root',getenv('ORDESK_DB_PASS')?:'',getenv('ORDESK_DB_NAME')?:'monitoring_system',(int)(getenv('ORDESK_DB_PORT')?:3306));
$r=mysqli_query($c,"SELECT TABLE_NAME,COLUMN_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('barcode_requests','pouches','pouch_receipts','pouch_dispatch_items','barcode_feedback') AND COLUMN_NAME IN ('branch','target_branch','receiver_branch','request_no','linked_request_no','status')");
echo json_encode(mysqli_fetch_all($r,MYSQLI_ASSOC),JSON_PRETTY_PRINT);
