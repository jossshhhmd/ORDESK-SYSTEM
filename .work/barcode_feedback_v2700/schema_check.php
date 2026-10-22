<?php
mysqli_report(MYSQLI_REPORT_ERROR|MYSQLI_REPORT_STRICT);
$c=mysqli_connect(getenv('ORDESK_DB_HOST')?:'localhost',getenv('ORDESK_DB_USER')?:'root',getenv('ORDESK_DB_PASS')?:'',getenv('ORDESK_DB_NAME')?:'monitoring_system',(int)(getenv('ORDESK_DB_PORT')?:3306)); mysqli_set_charset($c,'utf8mb4');
$_SERVER['DOCUMENT_ROOT']='C:/xampp/htdocs'; require 'helpers/barcode_feedback.php';
$schema=file_get_contents('migrations/V2_697_barcode_installation_feedback.sql');
preg_match_all('/CREATE TABLE IF NOT EXISTS (\w+) \((.*?)\) ENGINE=InnoDB/s',$schema,$blocks,PREG_SET_ORDER);
$out=['tables'=>[]];
foreach($blocks as $block) {
 $t=$block[1]; preg_match_all('/^ (\w+) (?:TINYINT|BIGINT|INT|DATETIME|VARCHAR|TEXT|CHAR)\b/m',$block[2],$m); $expected=$m[1];
 $actual=array_column(bfi_rows($c,'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION','s',$t),'COLUMN_NAME');
 if($actual!==$expected) throw new RuntimeException('Column mismatch '.$t);
 $indexes=bfi_rows($c,'SHOW INDEX FROM '.$t);
 preg_match_all('/(?:UNIQUE )?KEY (\w+) /',$block[2],$keys);
 $expectedKeys=array_merge(['PRIMARY'],$keys[1]); $actualKeys=array_values(array_unique(array_column($indexes,'Key_name'))); sort($expectedKeys); sort($actualKeys);
 if($expectedKeys!==$actualKeys) throw new RuntimeException('Index mismatch '.$t);
 $out['tables'][$t]=['columns'=>$actual,'indexes'=>$actualKeys];
}
if(count($out['tables'])!==5 || !bfi_ready($c) || bfi_upload_problem()!==null) throw new RuntimeException('Setup not ready');
$p=bfi_projection($c); $queries=['list'=>"SELECT br.*,".$p['state'].' AS feedback_status,'.$p['fields'].' FROM barcode_requests br'.$p['join'].' WHERE br.branch=? ORDER BY br.id LIMIT 100','missing'=>'SELECT '.bfi_missing_status_sql($c).' AS state FROM barcode_requests br WHERE br.id=?'];
foreach($queries as $key=>$sql) { $s=mysqli_prepare($c,$sql); $out['prepare'][$key]=['ok'=>(bool)$s,'params'=>mysqli_stmt_param_count($s)]; mysqli_stmt_close($s); }
$out['ready']=bfi_ready($c); $out['limits']=bfi_limits(); $out['upload_prerequisites']='CLI writable/settings check passed; Apache identity and actual upload not tested';
file_put_contents(__DIR__.'/SCHEMA_CHECK.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)); echo 'PASS: 5 exact column/index name sets, InnoDB/activation readiness, writable private/temp paths and 2 SQL PREPAREs (no business EXECUTE).'.PHP_EOL;
