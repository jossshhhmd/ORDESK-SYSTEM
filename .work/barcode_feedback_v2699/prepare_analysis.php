<?php
// SQL analysis only. PREPARE / parameter metadata; no EXECUTE of business queries.
mysqli_report(MYSQLI_REPORT_OFF);
$c=mysqli_connect(getenv('ORDESK_DB_HOST')?:'localhost',getenv('ORDESK_DB_USER')?:'root',getenv('ORDESK_DB_PASS')?:'',getenv('ORDESK_DB_NAME')?:'monitoring_system',(int)(getenv('ORDESK_DB_PORT')?:3306));
$src=file_get_contents('helpers/barcode_feedback.php');
function bfi_activation_floor($c){return $GLOBALS['floor'];}
function bfi_receipts_readable($c){return $GLOBALS['receipt'];}
function bfi_tasks_readable($c){return $GLOBALS['tasks'];}
function bfi_tasks_absent($c){return $GLOBALS['absent'];}
function bfi_ready($c){return $GLOBALS['tasks'];}
function bfi_optional_rows($c,$sql,$types='',...$values) { $GLOBALS['captured']=[$sql,strlen($types)]; return [['n'=>0]]; }
foreach(['bfi_attention','bfi_sql_text','bfi_unknown_sql','bfi_due_sql','bfi_evidence_sql','bfi_missing_status_sql','bfi_projection'] as $f) { preg_match('/function '.$f.'\([^\n]*\{.*?^\}/ms',$src,$m); if(!$m) { preg_match('/function '.$f.'\([^\n]*\{[^\n]*\}/',$src,$m); } eval($m[0]); }
$out=['mode'=>'SQL PREPARE and parameter-count analysis only; not functional/runtime verification'];
foreach(['absent','task-shape','unknown'] as $mode) {
 $GLOBALS['floor']=$mode==='task-shape'?42:null; $GLOBALS['receipt']=$mode!=='unknown'; $GLOBALS['tasks']=$mode==='task-shape'; $GLOBALS['absent']=$mode==='absent';
 $p=bfi_projection($c); $join=$p['join'];
 // Feedback tables are absent locally. Use a typed derived projection to analyze the new-table join, no creation/migration.
 if($GLOBALS['tasks']) $join=" LEFT JOIN (SELECT 0 AS request_id,0 AS sent_qty,0 AS verified_qty,0 AS version,NOW() AS updated_at,CONVERT('AWAITING_FEEDBACK' USING utf8mb4) COLLATE utf8mb4_general_ci AS status) bf ON bf.request_id=br.id ";
 $state=$p['state']; $where="br.branch=? AND LOCATE(LOWER(?),LOWER(CONCAT_WS(' ',br.request_no,br.branch,br.barcode_for_label,br.barcode_for_ref,br.status)))>0 AND br.status=? AND $state=?";
 $sqls=['list'=>['SELECT br.*,'.$state.' AS feedback_status,'.$p['fields'].' FROM barcode_requests br'.$join.' WHERE '.$where.' ORDER BY br.updated_at DESC,br.id DESC LIMIT 100 OFFSET 100',4],
 'filtered_count'=>['SELECT COUNT(*) AS n FROM barcode_requests br'.$join.' WHERE '.$where,4],
 'retention'=>["SELECT DISTINCT br.pouch_id FROM barcode_requests br WHERE br.status='RECEIVED' AND ".bfi_missing_status_sql($c)." IN ('AWAITING_FEEDBACK','SETUP_PENDING','RECEIPT_REVIEW')",0],
 'receipt_due'=>["SELECT pr.*,".bfi_due_sql($c)." AS feedback_due FROM pouch_receipts pr WHERE pr.pouch_id=? AND pr.receive_mode='BRANCH' ORDER BY pr.id",1]];
 foreach([false,true] as $review) foreach([false,true] as $countOnly) {
  $GLOBALS['captured']=null; bfi_attention($c,$review,'',$countOnly);
  if($GLOBALS['captured']) $sqls[($review?'review':'branch').($countOnly?'_attention_count':'_attention_rows')]=$GLOBALS['captured'];
 }
 foreach($sqls as $name=>[$sql,$expected]) {
  if($GLOBALS['tasks']) {
   $sql=str_replace('LEFT JOIN barcode_feedback bf ON bf.request_id=br.id',trim($join),$sql);
   $sql=str_replace('FROM barcode_feedback_submissions saved_submission','FROM (SELECT 0 AS request_id) saved_submission',$sql);
   $sql=str_replace('FROM barcode_feedback_reviews saved_review','FROM (SELECT 0 AS request_id) saved_review',$sql);
  }
  $s=mysqli_prepare($c,$sql); $out[$mode][$name]=['prepared'=>(bool)$s,'errno'=>mysqli_errno($c),'error'=>mysqli_error($c),'parameters'=>$s?mysqli_stmt_param_count($s):null,'expected_parameters'=>$expected,'sha256'=>hash('sha256',$sql)];
  if($s) mysqli_stmt_close($s);
 }
}
echo json_encode($out,JSON_PRETTY_PRINT);
