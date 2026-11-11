<?php
/* php tasks/stock-transfer/check.php
   Runs the Stock Transfer helper against a THROWAWAY database (created and dropped here). No browser, no files written to uploads/. */
$root = dirname(__DIR__, 2); $fail = 0;
function ok($c, $m) { global $fail; echo ($c ? 'PASS ' : 'FAIL ').$m."\n"; if (!$c) $fail++; }
function throws($fn, $needle, $m) { try { $fn(); ok(false, "$m (no error)"); } catch (Throwable $e) { ok(stripos($e->getMessage(), $needle) !== false, "$m [".$e->getMessage().']'); } }

/* Stubs defined BEFORE the helper loads (the helper's originals are function_exists-guarded): no real upload, nothing hits disk. */
function stockreq_validate_attachments($f) { if (!stockreq_normalize_files($f)) throw new InvalidArgumentException('Attach at least one photo or PDF as proof.'); return [['tmp'=>'x','info'=>['extension'=>'jpg','original_name'=>'proof.jpg','mime'=>'image/jpeg','size'=>10]]]; }
function stockreq_move_upload($tmp, $dest) { return true; }
function ordesk_ensure_upload_dir($d) {}
require_once $root.'/helpers/bootstrap.php';
require_once $root.'/helpers/stock_transfers.php';

$proof = ['name'=>['proof.jpg'], 'tmp_name'=>['x'], 'size'=>[10], 'error'=>[0]];
$none = ['name'=>[''], 'tmp_name'=>[''], 'size'=>[0], 'error'=>[4]];
$db = 'ordesk_sttr_check_'.bin2hex(random_bytes(3));
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect(ordesk_env('ORDESK_DB_HOST', 'localhost'), ordesk_env('ORDESK_DB_USER', 'root'), ordesk_env('ORDESK_DB_PASS', ''), '', (int)ordesk_env('ORDESK_DB_PORT', '3306'));
if (!$conn) { echo "FAIL cannot connect to MySQL\n"; exit(1); }
try {
    mysqli_query($conn, "CREATE DATABASE `$db`"); mysqli_select_db($conn, $db); mysqli_set_charset($conn, 'utf8mb4');
    sttr_ensure_schema($conn); ok(count(sttr_rows($conn, "SHOW TABLES")) === 4, 'schema creates 4 tables');

    $omeg = ['id'=>11,'name'=>'OMEG Staff','kind'=>'BRANCH','loc'=>'OMEG'];
    $ogal = ['id'=>12,'name'=>'OGAL Staff','kind'=>'BRANCH','loc'=>'OGAL'];
    $ofar = ['id'=>13,'name'=>'OFAR Staff','kind'=>'BRANCH','loc'=>'OFAR'];
    $stock = ['id'=>21,'name'=>'Stock Control','kind'=>'STOCK','loc'=>STTR_HO];
    $item = ['name'=>['Ring A','','Chain B'], 'code'=>['RA','','CB'], 'unit'=>['PCS','','PCS'], 'qty'=>['2','','5']];

    echo "-- Scenario 1: Via H.O. with item\n";
    $c = sttr_create_send($conn, $ofar, 'OGAL', 'WITH_ITEM', 'Customer order', '', '', $item, $none);
    $t = sttr_get($conn, $c['id']);
    ok($t['status'] === 'PENDING_VERIFY' && $t['route'] === 'VIA_HO' && count(sttr_items($conn, $c['id'])) === 2, 'branch send lands PENDING_VERIFY with 2 lines (blank row skipped)');
    ok(!sttr_can('receive', $t, $ogal), 'OGAL cannot receive before H.O. verifies');
    ok(sttr_can('verify', $t, $stock) && !sttr_can('verify', $t, $ofar), 'only Stock Control verifies');
    $items = sttr_items($conn, $c['id']);
    ok(sttr_verify_forward($conn, $stock, $c['id'], 'Counted at H.O.', [$items[0]['id'] => '2', $items[1]['id'] => '4'], $proof) === true, 'Stock Control verifies + forwards with count and attachment');
    $t = sttr_get($conn, $c['id']); ok($t['status'] === 'FOR_RECEIVING', 'status FOR_RECEIVING');
    throws(function () use ($conn, $stock, $c, $none) { sttr_verify_forward($conn, $stock, $c['id'], '', [], $none); }, 'cannot verify', 'second verify is blocked (status guard)');
    ok(sttr_can('receive', $t, $ogal) && !sttr_can('receive', $t, $ofar) && !sttr_can('receive', $t, $stock), 'only destination OGAL can receive');
    ok(sttr_action_count($conn, $ogal) === 1 && sttr_action_count($conn, $ofar) === 0, 'bell/count: OGAL has 1 action, OFAR none');
    $items = sttr_items($conn, $c['id']);
    throws(function () use ($conn, $ogal, $c, $items, $none) { sttr_receive($conn, $ogal, $c['id'], '', [$items[0]['id']=>'2', $items[1]['id']=>'4'], '', $none); }, 'proof', 'receive without attachment rejected');
    throws(function () use ($conn, $ogal, $c, $items, $proof) { sttr_receive($conn, $ogal, $c['id'], '', [$items[0]['id']=>'2', $items[1]['id']=>'3'], '', $proof); }, 'different', 'qty difference needs a note');
    ok(sttr_receive($conn, $ogal, $c['id'], '1 chain damaged', [$items[0]['id']=>'2', $items[1]['id']=>'3'], '', $proof) === true, 'OGAL receives with note + attachment');
    ok(sttr_action_count($conn, $stock) === 1, 'Stock Control gets 1 item to check');
    ok(sttr_decide($conn, $stock, $c['id'], 'PENDING', 'Checking damage photo') === true && sttr_get($conn, $c['id'])['on_hold'] == 1 && sttr_get($conn, $c['id'])['status'] === 'RECEIVED', 'Pending keeps RECEIVED and flags on hold');
    throws(function () use ($conn, $stock, $c) { sttr_decide($conn, $stock, $c['id'], 'REJECT', ''); }, 'required', 'Reject needs a note');
    ok(sttr_decide($conn, $stock, $c['id'], 'APPROVE', '') === true && sttr_get($conn, $c['id'])['status'] === 'POSTED', 'Approve = POSTED');
    ok(count(sttr_logs($conn, $c['id'])) === 5 && count(sttr_attachments($conn, $c['id'])) === 2, 'log has 5 steps; 2 attachments (forward + receive)');
    throws(function () use ($conn, $stock, $c) { sttr_decide($conn, $stock, $c['id'], 'APPROVE', ''); }, 'cannot decide', 'posted transfer cannot be decided again');

    echo "-- Scenario 2: Direct request, decline, then send without item\n";
    $r1 = sttr_create_request($conn, $omeg, 'OGAL', 'Customer sale', $item);
    $t = sttr_get($conn, $r1['id']);
    ok($t['route'] === 'DIRECT' && $t['status'] === 'REQUESTED' && $t['from_loc'] === 'OGAL' && $t['to_loc'] === 'OMEG', 'request OMEG -> OGAL starts REQUESTED');
    ok(sttr_can('decline', $t, $ogal) && !sttr_can('send', $t, $omeg) && !sttr_can('send', $t, $ofar), 'only OGAL answers; requester and other branches cannot');
    ok(sttr_can('view', $t, $stock) && !sttr_can('view', $t, $ofar), 'Stock Control sees it, OFAR does not');
    throws(function () use ($conn, $ogal, $r1) { sttr_decline($conn, $ogal, $r1['id'], ''); }, 'required', 'decline needs a reason');
    ok(sttr_decline($conn, $ogal, $r1['id'], 'Out of stock') === true && sttr_get($conn, $r1['id'])['status'] === 'DECLINED', 'OGAL declines');
    $r2 = sttr_create_request($conn, $omeg, 'OGAL', '', $item);
    throws(function () use ($conn, $ogal, $r2, $none) { sttr_send_request($conn, $ogal, $r2['id'], 'WITHOUT_ITEM', '', '', [], '', $none); }, 'description', 'without item needs description');
    ok(sttr_send_request($conn, $ogal, $r2['id'], 'WITHOUT_ITEM', 'Small box of rings', 2, [], '', $none) === true, 'OGAL sends without item (no verify step)');
    $t = sttr_get($conn, $r2['id']);
    ok($t['status'] === 'FOR_RECEIVING' && $t['mode'] === 'WITHOUT_ITEM' && (int)$t['package_count'] === 2, 'FOR_RECEIVING, package_count 2');
    ok(sttr_can('receive', $t, $omeg) && !sttr_can('receive', $t, $ogal), 'OMEG receives, OGAL (sender) cannot');
    throws(function () use ($conn, $omeg, $r2, $proof) { sttr_receive($conn, $omeg, $r2['id'], '', [], '1', $proof); }, 'different', 'package mismatch needs a note');
    ok(sttr_receive($conn, $omeg, $r2['id'], '', [], '2', $proof) === true, 'OMEG receives 2 packages');
    ok(sttr_decide($conn, $stock, $r2['id'], 'REJECT', 'Photo unclear') === true && sttr_get($conn, $r2['id'])['status'] === 'REJECTED', 'Stock Control can reject with note');
    $r3 = sttr_create_request($conn, $omeg, 'OGAL', '', $item);
    ok(sttr_cancel($conn, $omeg, $r3['id'], '') === true && sttr_get($conn, $r3['id'])['status'] === 'CANCELLED', 'requester cancels before send');

    echo "-- Scenario 4: request route chosen by requester (Direct / Via H.O.)\n";
    $d = sttr_create_request($conn, $omeg, 'OGAL', '', $item, 'DIRECT');
    ok(sttr_get($conn, $d['id'])['route'] === 'DIRECT', 'request route DIRECT stored');
    ok(sttr_send_request($conn, $ogal, $d['id'], 'WITHOUT_ITEM', 'Box', 1, [], '', $none) === true && sttr_get($conn, $d['id'])['status'] === 'FOR_RECEIVING', 'Direct request -> FOR_RECEIVING');
    $v = sttr_create_request($conn, $omeg, 'OGAL', '', $item, 'VIA_HO');
    $t = sttr_get($conn, $v['id']);
    ok($t['route'] === 'VIA_HO' && $t['status'] === 'REQUESTED', 'request route VIA_HO stored, still REQUESTED');
    ok(sttr_can('send', $t, $ogal) && sttr_can('decline', $t, $ogal) && !sttr_can('send', $t, $omeg), 'supplier answers a Via H.O. request; requester cannot');
    ok(sttr_action_count($conn, $ogal) === 1, 'supplier action count includes the Via H.O. request');
    $vi = sttr_items($conn, $v['id']);
    ok(sttr_send_request($conn, $ogal, $v['id'], 'WITH_ITEM', '', '', [$vi[0]['id']=>'2', $vi[1]['id']=>'5'], '', $none) === true, 'supplier sends Via H.O. request');
    $t = sttr_get($conn, $v['id']);
    ok($t['status'] === 'PENDING_VERIFY' && $t['route'] === 'VIA_HO', 'Via H.O. request -> PENDING_VERIFY');
    ok(sttr_verify_forward($conn, $stock, $v['id'], '', [$vi[0]['id']=>'2', $vi[1]['id']=>'5'], $proof) === true && sttr_get($conn, $v['id'])['status'] === 'FOR_RECEIVING', 'Stock Control forwards to the requester');
    ok(sttr_can('receive', sttr_get($conn, $v['id']), $omeg), 'requester OMEG receives');
    ok(sttr_receive($conn, $omeg, $v['id'], '', [$vi[0]['id']=>'2', $vi[1]['id']=>'5'], '', $proof) === true && sttr_decide($conn, $stock, $v['id'], 'APPROVE', '') === true && sttr_get($conn, $v['id'])['status'] === 'POSTED', 'receive + approve = POSTED');
    $v2 = sttr_create_request($conn, $omeg, 'OGAL', '', $item, 'VIA_HO');
    ok(sttr_decline($conn, $ogal, $v2['id'], 'No stock') === true && sttr_get($conn, $v2['id'])['status'] === 'DECLINED', 'supplier can decline a Via H.O. request');
    $v3 = sttr_create_request($conn, $omeg, 'OGAL', '', $item, 'BOGUS');
    ok(sttr_get($conn, $v3['id'])['route'] === 'DIRECT', 'invalid route falls back to DIRECT');
    throws(function () use ($conn, $ofar, $v3, $none) { sttr_send_request($conn, $ofar, $v3['id'], 'WITHOUT_ITEM', 'Box', 1, [], '', $none); }, 'cannot send', 'non-supplier cannot send');
    throws(function () use ($conn, $ogal, $d, $none) { sttr_send_request($conn, $ogal, $d['id'], 'WITHOUT_ITEM', 'Box', 1, [], '', $none); }, 'cannot send', 're-sending an answered request is refused');

    echo "-- Scenario 3: guards\n";
    throws(function () use ($conn, $omeg, $item) { sttr_create_request($conn, $omeg, 'OMEG', '', $item); }, 'different', 'same from/to rejected');
    throws(function () use ($conn, $omeg) { sttr_create_request($conn, $omeg, 'OGAL', '', ['name'=>[''], 'qty'=>['']]); }, 'at least one item', 'request with 0 lines rejected');
    throws(function () use ($conn, $omeg) { sttr_create_request($conn, $omeg, 'OGAL', '', ['name'=>['X'], 'qty'=>['0']]); }, 'above 0', 'qty 0 rejected');
    throws(function () use ($conn, $stock, $item) { sttr_create_request($conn, $stock, 'OGAL', '', $item); }, 'only a branch', 'Stock Control cannot create a request');
    throws(function () use ($conn, $ofar, $none) { sttr_create_send($conn, $ofar, 'OGAL', 'WITH_ITEM', '', '', '', ['name'=>[''], 'qty'=>['']], $none); }, 'at least one item', 'with item and 0 lines rejected');
    throws(function () use ($conn, $ofar, $none) { sttr_create_send($conn, $ofar, 'OFAR', 'WITHOUT_ITEM', '', 'Box', 1, [], $none); }, 'different', 'send to self rejected');
    throws(function () use ($conn, $ofar, $none) { sttr_create_send($conn, $ofar, 'OGAL', 'WITHOUT_ITEM', '', 'Box', 0, [], $none); }, 'Package count', 'package count 0 rejected');
    throws(function () use ($conn, $ofar, $none) { sttr_create_send($conn, $ofar, 'NOWHERE', 'WITHOUT_ITEM', '', 'Box', 1, [], $none); }, 'valid location', 'unknown destination rejected');
    $h = sttr_create_send($conn, $stock, 'OMEG', 'WITHOUT_ITEM', '', 'Documents', 1, [], $none);
    ok(sttr_get($conn, $h['id'])['status'] === 'FOR_RECEIVING' && sttr_get($conn, $h['id'])['from_loc'] === STTR_HO, 'H.O. can dispatch straight to a branch (no verify)');
    ok(sttr_can('cancel', sttr_get($conn, $h['id']), $stock) && !sttr_can('cancel', sttr_get($conn, $h['id']), $omeg), 'only the sender cancels an in-transit transfer');
} finally {
    mysqli_query($conn, "DROP DATABASE IF EXISTS `$db`");
    echo (mysqli_query($conn, "SHOW DATABASES LIKE '$db'") && !mysqli_num_rows(mysqli_query($conn, "SHOW DATABASES LIKE '$db'")) ? "fixture DB dropped\n" : "WARNING: fixture DB $db still exists\n");
}
exit($fail ? 1 : 0);
