<?php
// V2.761 harness: php -n harness.php  (synthetic data only; no DB, no network, real uploads/ never touched)
$repo = realpath(__DIR__.'/../..'); $tmp = sys_get_temp_dir().'/v2761_'.getmypid(); @mkdir($tmp.'/uploads', 0777, true);
$assertions = 0; $fails = [];
function check($ok, $msg) { $GLOBALS['assertions']++; if (!$ok) { $GLOBALS['fails'][] = $msg; echo "FAIL: $msg\n"; } }
function throws($fn, $needle, $msg) { try { $fn(); check(false, "$msg (no exception)"); } catch (Throwable $e) { check(stripos($e->getMessage(), $needle) !== false, "$msg [got: ".$e->getMessage()."]"); } }

$_SESSION = ['user_id'=>7, 'email'=>'sc@monitoring.local', 'full_name'=>'Stock Control'];
$db = ['requests'=>[], 'items'=>[], 'atts'=>[], 'logs'=>[]]; $snap = null; $failMoveAt = 0; $moves = 0;
function ordesk_env($k, $d = '') { return $d; }
function ordesk_validate_uploaded_file($tmpName, $name, $size, $error, $label = 'Attachment') {
    if ($error === UPLOAD_ERR_NO_FILE || trim($name) === '') return null;
    if ($size > 10*1024*1024) throw new Exception("$label exceeds 10MB.");
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg','jpeg','png','webp','pdf','docx'], true)) throw new Exception("$label file type is not allowed.");
    return ['original_name'=>$name, 'extension'=>$ext, 'mime'=>'application/octet-stream', 'size'=>$size];
}
function ordesk_ensure_upload_dir($d) { @mkdir($d, 0777, true); }
function stockreq_move_upload($src, $dest) { $GLOBALS['moves']++; if ($GLOBALS['failMoveAt'] && $GLOBALS['moves'] >= $GLOBALS['failMoveAt']) return false; return copy($src, $dest); }
function mysqli_query($c, $sql) { return false; }
function mysqli_real_escape_string($c, $s) { return $s; }
function mysqli_begin_transaction($c) { $GLOBALS['snap'] = $GLOBALS['db']; return true; }
function mysqli_commit($c) { return true; }
function mysqli_rollback($c) { if ($GLOBALS['snap'] !== null) $GLOBALS['db'] = $GLOBALS['snap']; return true; }
function mysqli_prepare($c, $sql) { return (object)['sql'=>$sql, 'params'=>[], 'rows'=>[]]; }
function mysqli_stmt_bind_param($s, $t, &...$p) { $s->params = &$p; return true; }
function mysqli_stmt_close($s) {}
function mysqli_stmt_error($s) { return ''; }
function mysqli_stmt_affected_rows($s) { return 1; }
function mysqli_insert_id($c) { return count($GLOBALS['db']['requests']); }
function mysqli_stmt_get_result($s) { return (object)['rows'=>$s->rows]; }
function mysqli_fetch_assoc($r) { return array_shift($r->rows) ?: null; }
function mysqli_stmt_execute($s) {
    global $db; $p = $s->params; $q = $s->sql;
    if (strpos($q, 'INSERT INTO stock_requests (') === 0) { $id = count($db['requests']) + 1; $db['requests'][$id] = ['id'=>$id,'request_no'=>$p[0],'request_type'=>$p[1],'branch'=>$p[2],'requested_by'=>$p[3],'requested_by_name'=>$p[5],'purpose'=>$p[6]===''?null:$p[6],'stock_notes'=>null,'manager_notes'=>null,'status'=>$p[7]]; }
    elseif (strpos($q, 'UPDATE stock_requests SET stock_notes=?') === 0) { $db['requests'][$p[1]]['stock_notes'] = $p[0]; }
    elseif (strpos($q, 'INSERT INTO stock_request_items') === 0) { $db['items'][$p[0]][] = ['id'=>count($db['items'][$p[0]]??[])+1,'request_id'=>$p[0],'item_code'=>$p[1],'item_name'=>$p[2],'unit_type'=>$p[3],'size_ml'=>$p[4],'requested_qty'=>$p[5],'approved_qty'=>null]; }
    elseif (strpos($q, 'INSERT INTO stock_request_attachments') === 0) { $db['atts'][] = ['id'=>count($db['atts'])+1,'request_id'=>$p[0],'file_path'=>$p[1],'file_name'=>$p[2],'mime'=>$p[3],'size'=>$p[4]]; }
    elseif (strpos($q, 'INSERT INTO stock_request_logs') === 0) { $db['logs'][] = $p; }
    elseif (strpos($q, 'SELECT * FROM stock_requests WHERE id=?') === 0) { $s->rows = isset($db['requests'][$p[0]]) ? [$db['requests'][$p[0]]] : []; }
    elseif (strpos($q, 'SELECT * FROM stock_request_items WHERE request_id=?') === 0) { $s->rows = $db['items'][$p[0]] ?? []; }
    elseif (strpos($q, 'SELECT * FROM stock_request_attachments WHERE id=? AND request_id=?') === 0) { $s->rows = array_values(array_filter($db['atts'], fn($a) => $a['id'] == $p[0] && $a['request_id'] == $p[1])); }
    elseif (strpos($q, 'FROM stock_request_attachments WHERE request_id=?') !== false) { $s->rows = array_values(array_filter($db['atts'], fn($a) => $a['request_id'] == $p[0])); }
    elseif (strpos($q, 'UPDATE stock_request_items SET approved_qty') === 0) { foreach ($db['items'][$p[4]] as &$it) if ($it['id'] == $p[3]) $it['approved_qty'] = $p[0]; }
    elseif (strpos($q, 'UPDATE stock_requests SET status=?,manager_action_by') === 0) { $db['requests'][$p[5]]['status'] = $p[0]; $db['requests'][$p[5]]['manager_notes'] = $p[3] === '' ? null : $p[3]; }
    else throw new RuntimeException('Unexpected query (inventory/other SQL must not run): '.$q);
    return true;
}
// Load the helper with its upload dir redirected to a temp folder.
$src = file_get_contents($repo.'/helpers/stock_requests.php');
$src = str_replace("dirname(__DIR__)", var_export($tmp, true), $src);
$src = str_replace("__DIR__", var_export($repo.'/helpers', true), $src);
eval('?>'.$src);

function mkfiles(array $specs) { // [[name,size],...] -> $_FILES-style multi array backed by real temp files
    $f = ['name'=>[], 'tmp_name'=>[], 'size'=>[], 'error'=>[]];
    foreach ($specs as [$n, $sz]) { $t = tempnam(sys_get_temp_dir(), 'v27'); file_put_contents($t, 'x'); $f['name'][] = $n; $f['tmp_name'][] = $t; $f['size'][] = $sz; $f['error'][] = $n === '' ? UPLOAD_ERR_NO_FILE : UPLOAD_ERR_OK; }
    return $f;
}
$items = [['item_code'=>'PAPER','item_name'=>'Paper','unit_type'=>'UNIT','size_ml'=>0,'qty'=>4]];
$ok2 = mkfiles([['a.jpg', 1000], ['b.pdf', 2000]]);
$cnt = fn() => count($GLOBALS['db']['requests']);
$disk = fn() => glob($GLOBALS['tmp'].'/uploads/stock_requests/*') ?: [];
$page = file_get_contents($repo.'/stock_requests.php');

echo "== Scenario 1: submit valid / invalid (replenishment + document) ==\n";
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,null), 'Attach at least one', 'repl: no file');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,mkfiles([['',0]])), 'Attach at least one', 'repl: empty slot only');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','',$items,$ok2), 'Note to Manager', 'repl: empty note');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','ab',$items,$ok2), 'Note to Manager', 'repl: short note');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL',str_repeat('x',501),$items,$ok2), 'Note to Manager', 'repl: long note');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,mkfiles(array_fill(0,6,['a.jpg',10]))), 'up to 5', 'repl: 6 files');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,mkfiles([['a.exe',10]])), 'not allowed', 'repl: bad type');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,mkfiles([['a.docx',10]])), 'must be a JPG', 'repl: type the shared validator accepts but this module does not');
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,mkfiles([['big.pdf',10*1024*1024+1]])), 'exceeds 10MB', 'repl: >10MB');
check($cnt() === 0 && !$db['atts'] && !$disk(), 'invalid replenishment submits created nothing');
$r = stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper',$items,$ok2);
check($r['status'] === 'PENDING_MANAGER_APPROVAL' && $cnt() === 1 && count($db['atts']) === 2 && count($disk()) === 2, 'valid replenishment: request + 2 attachment rows + 2 files');
check(count(stockreq_attachments_for(null, $r['id'])) === 2 && stockreq_attachment_count(null, $r['id']) === 2, 'attachments listed/counted');
// all-or-nothing: second file fails to save -> no request row, no new attachment rows, first file deleted
$before = $cnt(); $moves = 0; $failMoveAt = 2; $filesBefore = count($disk());
throws(fn() => stockreq_create(null,'STOCK_REPLENISHMENT','STOCK CONTROL','Need paper again',$items,mkfiles([['a.jpg',10],['b.jpg',10]])), 'Failed to save', 'repl: save failure');
check($cnt() === $before && count($db['atts']) === 2 && count($disk()) === $filesBefore, 'save failure rolled back: no request row, no attachment row, saved file deleted');
$failMoveAt = 0;
$dok = fn() => mkfiles([['quote.pdf', 5000]]);
throws(fn() => stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','',[],$dok(),'Please approve'), 'what you are sending', 'doc: empty title');
throws(fn() => stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','ab',[],$dok(),'Please approve'), 'what you are sending', 'doc: short title');
throws(fn() => stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL',str_repeat('t',151),[],$dok(),'Please approve'), 'what you are sending', 'doc: long title');
throws(fn() => stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','Q4 supplies quotation',[],$dok(),''), 'Note to Manager', 'doc: empty note');
throws(fn() => stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','Q4 supplies quotation',[],$dok(),str_repeat('n',501)), 'Note to Manager', 'doc: long note');
throws(fn() => stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','Q4 supplies quotation',[],null,'Please approve'), 'Attach at least one', 'doc: no file');
check($cnt() === 1, 'invalid document submits created nothing');
$d = stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','Q4 supplies quotation',[],$dok(),'Please approve');
$dr = $db['requests'][$d['id']];
check($d['status'] === 'PENDING_MANAGER_APPROVAL' && $dr['request_type'] === 'STOCK_DOCUMENT' && preg_match('/^DOC-\d{8}-\d{4}$/', $dr['request_no']) === 1, 'doc: DOC- number, pending status');
check($dr['purpose'] === 'Q4 supplies quotation' && $dr['stock_notes'] === 'Please approve' && empty($db['items'][$d['id']]) && stockreq_attachment_count(null,$d['id']) === 1, 'doc: title in purpose, note in stock_notes, 0 items, 1 attachment');

echo "== Scenario 2: Manager decisions (document without items; replenishment) ==\n";
$to = stockreq_apply_manager_decision(null, $d['id'], 'APPROVE', [], '');
check($to === 'MANAGER_APPROVED' && $db['requests'][$d['id']]['status'] === 'MANAGER_APPROVED', 'doc approve (no items) -> MANAGER_APPROVED');
$d2 = stockreq_create(null,'STOCK_DOCUMENT','STOCK CONTROL','Lease renewal',[],$dok(),'Check terms');
$to = stockreq_apply_manager_decision(null, $d2['id'], 'DECLINE', [], 'Terms unclear');
check($to === 'MANAGER_DECLINED' && $db['requests'][$d2['id']]['manager_notes'] === 'Terms unclear', 'doc decline with note -> MANAGER_DECLINED, note saved');
$db['requests'][$d['id']]['status'] = 'MANAGER_APPROVED';
throws(fn() => stockreq_apply_manager_decision(null, $d['id'], 'DECLINE', [], 'late'), 'Only Stock Control', 'decided doc cannot be decided again');
$to = stockreq_apply_manager_decision(null, $r['id'], 'APPROVE', [], 'ok');
check($to === 'MANAGER_APPROVED' && $db['items'][$r['id']][0]['approved_qty'] == 4, 'replenishment approve still approves items');
check(strpos(json_encode($db['logs']), 'INVENTORY') === false, 'no inventory log/SQL for documents (any inventory query would have thrown)');
check(preg_match("/action === 'manager_decline'\)\s*\{(?:(?!\n        if \(\\\$action).)*?\\\$note===''\)\s*throw new Exception\('Enter a reason before declining/s", $page) === 1, 'page: Decline without a note is refused (source check; page handler is not executable without DB/session)');
check(strpos($page, 'Documents have no quantities') !== false, 'page: manager_review refused for documents');
check(strpos($page, "if (\$action === 'create_document')") !== false && strpos($page, 'Only Stock Control can send documents') !== false, 'page: create_document guarded for Stock Control/System Admin');
check(substr_count($page, "request_type='STOCK_REPLENISHMENT' AND status='RELEASED'") === 1 && strpos($page, "mode==='admin'") !== false, 'page: For Receive / Admin Office lists stay filtered to STOCK_REPLENISHMENT');

echo "== Scenario 3: attachment access ==\n";
$rep = $db['requests'][$r['id']]; $doc = $db['requests'][$d['id']];
$can = fn($req, $adm, $mgr, $ao, $uid) => stockreq_can_view_attachments($req, $adm, $mgr, $ao, $uid);
check($can($rep,false,false,false,7) && $can($doc,false,false,false,7), 'requester can view own');
check(!$can($rep,false,false,false,8) && !$can($doc,false,false,false,8), 'other Stock Control user denied');
check($can($rep,false,true,false,9) && $can($doc,false,true,false,9), 'Manager allowed');
check($can($rep,false,false,true,9) && !$can($doc,false,false,true,9), 'Admin Office allowed for replenishment, denied for documents');
check($can($rep,true,false,false,1) && $can($doc,true,false,false,1), 'System Admin allowed');
check(!$can(['request_type'=>'BRANCH_MATERIAL','requested_by'=>7],true,true,true,7), 'Branch request type denied');
check(!$can(null,true,true,true,7) && !$can($rep,false,false,false,0), 'null request / anonymous denied');
$aid = $db['atts'][0]['id'];
check(stockreq_attachment_get(null, $aid, $r['id']) !== null, 'lookup by correct attachment id + request id');
check(stockreq_attachment_get(null, $aid, $d['id']) === null, 'attachment id with another request id -> not found');
check(stockreq_attachment_get(null, 9999, $r['id']) === null && stockreq_attachment_get(null, 0, 0) === null && stockreq_attachment_get(null, -1, $r['id']) === null, 'tampered/missing ids -> not found');
check(strpos($page, "basename((string)\$att['file_path'])") !== false && strpos($page, 'X-Content-Type-Options: nosniff') !== false && strpos($page, "'Cache-Control: private, no-store'") !== false, 'page: download uses basename + nosniff + no-store');
check(strpos($page, 'stockreq_can_view_attachments($req,$isAdmin,$isManager,$isAdminOffice,$currentUserId)') !== false, 'page: download action calls the role check');

foreach (glob($tmp.'/uploads/stock_requests/*') ?: [] as $f) @unlink($f);
echo "\nassertions=$assertions failures=".count($fails)."\n"; exit($fails ? 1 : 0);
