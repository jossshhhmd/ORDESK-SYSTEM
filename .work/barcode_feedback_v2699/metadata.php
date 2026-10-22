<?php
// Read-only diagnosis only: independent connection, no application bootstrap/session/DDL.
mysqli_report(MYSQLI_REPORT_OFF);
$c=mysqli_connect(getenv('ORDESK_DB_HOST')?:'localhost',getenv('ORDESK_DB_USER')?:'root',getenv('ORDESK_DB_PASS')?:'',getenv('ORDESK_DB_NAME')?:'monitoring_system',(int)(getenv('ORDESK_DB_PORT')?:3306));
if(!$c) { echo "Connection unavailable\n"; exit(1); }
$out=['mode'=>'metadata and PREPARE only; no business SELECT execution, application request, DDL or DML'];
$out['server']=mysqli_fetch_assoc(mysqli_query($c,'SELECT VERSION() AS version,@@sql_mode AS sql_mode'));
$tables=['barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews','barcode_requests','pouch_receipts','pouches','pouch_dispatch_items','pouch_items'];
foreach($tables as $t) {
 $r=mysqli_query($c,"SELECT COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='$t' ORDER BY ORDINAL_POSITION");
 $out['columns'][$t]=mysqli_fetch_all($r,MYSQLI_ASSOC);
}
// Evaluate only pure SQL builder functions, with the observed unavailable activation result.
function bfi_activation_floor($conn){return null;}
$src=file_get_contents('helpers/barcode_feedback.php');
foreach(['bfi_due_sql','bfi_missing_status_sql'] as $f) { preg_match('/function '.$f.'\([^\n]*\{.*?^\}/ms',$src,$m); eval($m[0]); }
$state=bfi_missing_status_sql($c);
$queries=['pouch_retention'=>"SELECT DISTINCT br.pouch_id FROM barcode_requests br WHERE br.status='RECEIVED' AND $state IN ('AWAITING_FEEDBACK','SETUP_PENDING','RECEIPT_REVIEW')",'barcode_list'=>"SELECT br.*,$state AS feedback_status,NULL AS sent_qty,NULL AS verified_qty,NULL AS feedback_task_id FROM barcode_requests br WHERE br.branch=? ORDER BY br.updated_at DESC,br.id DESC LIMIT 100 OFFSET 0"];
foreach($queries as $name=>$sql) { $s=mysqli_prepare($c,$sql); $out['prepare'][$name]=['sql'=>$sql,'ok'=>(bool)$s,'errno'=>mysqli_errno($c),'sqlstate'=>mysqli_sqlstate($c),'error'=>mysqli_error($c)]; if($s)mysqli_stmt_close($s); }
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
