<?php
// Isolated business-flow checks: php -n, no database connection or real recipients.
function check($ok,$message) { if (!$ok) throw new RuntimeException($message); $GLOBALS['assertions']++; }
$assertions=0; $committed=false; $requests=[]; $requestItems=[]; $logs=[]; $readKeys=[];
$_SESSION=['user_id'=>7,'email'=>'jessa@monitoring.local','full_name'=>'Jessa'];
function ordesk_env($key,$default='') { $v=getenv($key); return $v===false||$v===''?$default:$v; }
function stockreq_generate_no($c,$type) { return 'SR-'.(count($GLOBALS['requests'])+1); }
function stockreq_get($c,$id,$lock=false) { return $GLOBALS['requests'][$id]??null; }
function stockreq_items($c,$id) { return $GLOBALS['requestItems'][$id]??[]; }
function stockreq_log($c,$id,$action,$from,$to,$details,$source='ORDESK',$actor=null) {
    $GLOBALS['logs'][]=['id'=>$id,'request_no'=>$GLOBALS['requests'][$id]['request_no'],'event_id'=>count($GLOBALS['logs'])+1,'to_status'=>$to,'created_at'=>'2026-10-30 12:00:00','action'=>$action,'actor_user_id'=>$actor['id']??7];
}
function mysqli_begin_transaction($c) { $GLOBALS['committed']=false; return true; }
function mysqli_commit($c) { $GLOBALS['committed']=true; return true; }
function mysqli_rollback($c) { return true; }
function mysqli_prepare($c,$sql) { return (object)['sql'=>$sql,'params'=>[]]; }
function mysqli_stmt_bind_param($s,$types,&...$params) { $s->params=&$params; return true; }
function mysqli_stmt_close($s) {}
function mysqli_stmt_affected_rows($s) { return 1; }
function mysqli_insert_id($c) { return count($GLOBALS['requests']); }
function mysqli_stmt_execute($s) {
    $p=$s->params;
    if (str_starts_with($s->sql,'INSERT INTO stock_requests ')) {
        $id=count($GLOBALS['requests'])+1;
        $GLOBALS['requests'][$id]=['id'=>$id,'request_no'=>$p[0],'request_type'=>$p[1],'requested_by_name'=>$p[5],'status'=>$p[7]];
    } elseif(str_starts_with($s->sql,'INSERT INTO stock_request_items ')) {
        $GLOBALS['requestItems'][$p[0]][]=['id'=>count($GLOBALS['requestItems'][$p[0]]??[])+1,'item_code'=>$p[1],'item_name'=>$p[2],'unit_type'=>$p[3],'size_ml'=>$p[4],'requested_qty'=>$p[5],'approved_qty'=>null];
    } elseif(str_starts_with($s->sql,'UPDATE stock_request_items ')) {
        foreach($GLOBALS['requestItems'][$p[4]] as &$it) if($it['id']===$p[3]) $it['approved_qty']=$p[0];
    } elseif(str_starts_with($s->sql,'UPDATE stock_requests SET status=')) {
        $GLOBALS['requests'][$p[5]]['status']=$p[0];
    } else throw new RuntimeException('Unexpected query: '.$s->sql);
    return true;
}
function ordesk_live_context() { return ['user_id'=>7,'branch'=>'','is_admin'=>false,'is_manager'=>true,'is_stock'=>false,'is_admin_office'=>false,'is_branch'=>false,'is_sw_asia'=>false,'is_pmmd'=>false,'is_hr'=>false,'is_audit'=>false,'is_creatives'=>false,'is_adl'=>false,'is_billing'=>false,'is_card_special_approver'=>false]; }
function ordesk_live_table_exists($c,$table) { return in_array($table,['stock_requests','stock_request_logs']); }
function ordesk_live_ensure_read_table($c) { return true; }
function ordesk_live_module_revisions($c,$m) { return []; }
function ordesk_live_rows($c,$sql,$types='',...$params) {
    if(str_contains($sql,'FROM stock_request_logs')) {
        check(str_contains($sql,'l.actor_user_id=?')&&$params===[7],'confirmation actor scope');
        return array_values(array_filter($GLOBALS['logs'],fn($r)=>$r['action']==='MANAGER_DECISION'&&in_array($r['to_status'],['MANAGER_APPROVED','MANAGER_PARTIALLY_APPROVED'])));
    }
    if(str_contains($sql,'FROM ordesk_notification_reads')) return array_map(fn($key)=>['event_key'=>$key],$GLOBALS['readKeys']);
    return [];
}
require __DIR__.'/../../helpers/stock_requests.php';
require __DIR__.'/../../helpers/live_notifications.php';
$items=[['item_code'=>'PAPER','item_name'=>'Paper <box>','unit_type'=>'PCS','qty'=>4]];
$scenario=$argv[1];
if($scenario==='new') {
    $r=stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','test',$items);
    check($committed&&$r['status']==='PENDING_MANAGER_APPROVAL','new request committed');
    check($_SESSION['email']==='jessa@monitoring.local','login identity unchanged');
} elseif($scenario==='approval') {
    foreach(['APPROVE','REVIEW'] as $decision) {
        putenv('ORDESK_STOCK_MAIL_ENABLED=0');
        $r=stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','test',$items);
        putenv('ORDESK_STOCK_MAIL_ENABLED=1');
        $expected=$decision==='APPROVE'?'MANAGER_APPROVED':'MANAGER_PARTIALLY_APPROVED';
        $status=stockreq_apply_manager_decision(null,$r['id'],$decision,[1=>['approved_qty'=>2]],'test',$decision==='APPROVE'?'TELEGRAM':'ORDESK',['id'=>7,'email'=>'jessa@monitoring.local']);
        check($committed&&$status===$expected,'full/partial commit');
        try { stockreq_apply_manager_decision(null,$r['id'],'APPROVE'); throw new LogicException('Duplicate accepted'); }
        catch(Exception $e) { check(!($e instanceof LogicException),'duplicate rejected'); }
    }
    $first=ordesk_collect_live_notifications(null);
    check(count($first['items'])===2,'two confirmations');
    foreach($first['items'] as $item) { check(!$item['actionable'],'confirmation informational'); $readKeys[]=$item['event_key']; }
    // Simulate later workflow changes; log-based keys and read state must remain stable.
    foreach($requests as &$r) $r['status']='COMPLETED';
    $second=ordesk_collect_live_notifications(null);
    check($second['unread_count']===0,'read confirmations stay read after later status changes');
    check(array_column($first['items'],'event_key')===array_column($second['items'],'event_key'),'stable confirmation identity');
} elseif($scenario==='failure') {
    $r=stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','test',$items);
    check($committed&&$r['id']===1,'SMTP failure preserves creation');
    $status=stockreq_apply_manager_decision(null,1,'APPROVE');
    check($committed&&$status==='MANAGER_APPROVED','SMTP failure preserves approval');
} else throw new RuntimeException('Unknown scenario');
echo json_encode(['scenario'=>$scenario,'assertions'=>$assertions,'status'=>'PASS']);
