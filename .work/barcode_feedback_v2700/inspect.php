<?php
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(getenv('ORDESK_DB_HOST')?:'localhost',getenv('ORDESK_DB_USER')?:'root',getenv('ORDESK_DB_PASS')?:'',getenv('ORDESK_DB_NAME')?:'monitoring_system',(int)(getenv('ORDESK_DB_PORT')?:3306));
mysqli_set_charset($c,'utf8mb4');
function rows($c,$sql){return mysqli_fetch_all(mysqli_query($c,$sql),MYSQLI_ASSOC);}
$out=['database'=>rows($c,'SELECT DATABASE() AS db,VERSION() AS version')[0]];
$names="'barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews','barcode_requests','pouch_receipts','pouches','pouch_dispatch_items','pouch_items'";
$out['tables']=rows($c,"SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names)");
$out['columns']=rows($c,"SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ($names) ORDER BY TABLE_NAME,ORDINAL_POSITION");
$out['target']=rows($c,"SELECT id,request_no,pouch_id,branch,status,received_at,attachment_path FROM barcode_requests WHERE id=1");
$out['receipts']=rows($c,"SELECT pr.id,pr.pouch_id,pr.receive_mode,pr.receiver_branch,pr.received_at,pr.verification_note,p.target_branch,p.status,p.archived_status FROM pouch_receipts pr JOIN pouches p ON p.id=pr.pouch_id JOIN barcode_requests br ON br.pouch_id=pr.pouch_id WHERE br.id=1");
$out['receipt_max']=rows($c,'SELECT COALESCE(MAX(id),0) AS floor FROM pouch_receipts')[0];
foreach(['barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews'] as $t) if(array_filter($out['tables'],fn($r)=>$r['TABLE_NAME']===$t)) $out['feedback'][$t]=rows($c,"SELECT * FROM $t");
$_SERVER['DOCUMENT_ROOT']='C:/xampp/htdocs';
require 'helpers/barcode_feedback.php';
$out['storage']=['path'=>bfi_storage(),'exists'=>is_dir(bfi_storage()),'parent_writable'=>is_writable(dirname(dirname(dirname(bfi_storage()))))];
$out['php']=['ini'=>php_ini_loaded_file(),'limits'=>bfi_limits(),'file_uploads'=>ini_get('file_uploads'),'upload_tmp_dir'=>ini_get('upload_tmp_dir'),'temp'=>sys_get_temp_dir(),'temp_writable'=>is_writable(ini_get('upload_tmp_dir')?:sys_get_temp_dir()),'finfo'=>function_exists('finfo_open'),'getimagesize'=>function_exists('getimagesize')];
file_put_contents('.work/barcode_feedback_v2700/SETUP_BEFORE.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo json_encode(array_diff_key($out,['columns'=>1,'feedback'=>1]),JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
