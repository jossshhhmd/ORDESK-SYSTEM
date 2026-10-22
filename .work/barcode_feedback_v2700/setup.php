<?php
// Authorized LOCAL setup only. No HTTP/session, receive, upload, submission or review.
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(getenv('ORDESK_DB_HOST')?:'localhost',getenv('ORDESK_DB_USER')?:'root',getenv('ORDESK_DB_PASS')?:'',getenv('ORDESK_DB_NAME')?:'monitoring_system',(int)(getenv('ORDESK_DB_PORT')?:3306));
mysqli_set_charset($c,'utf8mb4'); mysqli_query($c,"SET time_zone='+08:00'");
function rows($c,$sql){return mysqli_fetch_all(mysqli_query($c,$sql),MYSQLI_ASSOC);}
$backup=json_decode(file_get_contents(__DIR__.'/DB_BACKUP.json'),true);
if(hash_file('sha256',$backup['path'])!==$backup['sha256'] || $backup['source_database']!==rows($c,'SELECT DATABASE() AS db')[0]['db']) throw new RuntimeException('Backup mismatch');
$sqlPath='migrations/V2_697_barcode_installation_feedback.sql';
if(hash_file('sha256',$sqlPath)!=='dbf2e596442138836cfe7e2d6243559d0c9b96aabb0c480f35ed20bb84e8fe4d') throw new RuntimeException('Existing migration changed');
$present=rows($c,"SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('barcode_feedback_activation','barcode_feedback','barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews')");
if($present) throw new RuntimeException('Setup state changed; inspect rather than overwrite');
$target=rows($c,'SELECT * FROM barcode_requests WHERE id=1')[0];
if($target['request_no']!=='BAR-20261022-1078' || $target['status']!=='RECEIVED' || (int)$target['pouch_id']!==12 || count(rows($c,'SELECT id FROM barcode_requests WHERE pouch_id=12'))!==1) throw new RuntimeException('Recovery target changed');
$before=['request'=>$target,'pouch'=>rows($c,'SELECT * FROM pouches WHERE id=12'),'receipt'=>rows($c,'SELECT * FROM pouch_receipts WHERE pouch_id=12')];
if(count($before['receipt'])!==1 || strpos($before['receipt'][0]['verification_note'],'Barcode installation feedback required.')===false) throw new RuntimeException('Missing unique authorized receipt');
$sql=file_get_contents($sqlPath); mysqli_multi_query($c,$sql);
do { if($result=mysqli_store_result($c)) mysqli_free_result($result); if(!mysqli_more_results($c))break; mysqli_next_result($c); } while(true);
$_SERVER['DOCUMENT_ROOT']='C:/xampp/htdocs'; require 'helpers/barcode_feedback.php';
if(!bfi_ready($c)) throw new RuntimeException('Setup incomplete');
$dir=bfi_storage(); if(!is_dir($dir) && !mkdir($dir,0750,true) && !is_dir($dir)) throw new RuntimeException('Storage creation failed');
$deny="<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
if(file_put_contents($dir.'/.htaccess',$deny,LOCK_EX)!==strlen($deny) || !is_writable($dir)) throw new RuntimeException('Storage not protected/writable');
// Existing internal post-receipt recovery service; explicit single-pouch scope above,
// no forged user session and no HTTP permission/CSRF bypass exposed to application users.
$created=bfi_recover_pouch($c,12);
$task=bfi_get($c,1);
$repeated=bfi_recover_pouch($c,12);
$after=['request'=>rows($c,'SELECT * FROM barcode_requests WHERE id=1')[0],'pouch'=>rows($c,'SELECT * FROM pouches WHERE id=12'),'receipt'=>rows($c,'SELECT * FROM pouch_receipts WHERE pouch_id=12')];
if($before!==$after || $created!==1 || $repeated!==0 || $task!==bfi_get($c,1)) throw new RuntimeException('Recovery preservation mismatch');
$out=['migration'=>'existing V2.697 unchanged','database'=>rows($c,'SELECT DATABASE() AS db')[0]['db'],'activation'=>rows($c,'SELECT * FROM barcode_feedback_activation'),'created'=>$created,'repeated_created'=>$repeated,'task'=>$task,'original_request_pouch_receipt_unchanged'=>$before===$after,'storage'=>['path'=>$dir,'writable'=>is_writable($dir),'deny_file'=>is_file($dir.'/.htaccess')],'evidence_counts'=>[]];
foreach(['barcode_feedback_submissions','barcode_feedback_photos','barcode_feedback_reviews'] as $t) $out['evidence_counts'][$t]=rows($c,"SELECT COUNT(*) AS n FROM $t")[0]['n'];
$out['schema']=rows($c,"SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'barcode\\_feedback%'");
file_put_contents(__DIR__.'/SETUP_AFTER.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)); echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
