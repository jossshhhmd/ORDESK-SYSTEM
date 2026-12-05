<?php
/* Certificate Requests check (scenarios A/B/C). CLI only. Fixture DB ordesk_chk_cert_<random> is created and dropped here;
   the real DB is never opened. Page-level functions (canReceiveToBranch, generateReceiptNo) are re-stated below because
   they live in pouch_delivery.php. Feedback upload uses move_uploaded_file and cannot run in CLI: only its refusal paths and
   the DB-level once/aging logic are tested. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$H = getenv('ORDESK_DB_HOST') ?: 'localhost';
$U = getenv('ORDESK_DB_USER') ?: 'root';
$P = getenv('ORDESK_DB_PASS') ?: '';
$PORT = (int)(getenv('ORDESK_DB_PORT') ?: 3306);
mysqli_report(MYSQLI_REPORT_OFF);

$db = 'ordesk_chk_cert_' . bin2hex(random_bytes(4));
$server = mysqli_connect($H, $U, $P, '', $PORT) or exit("No DB server\n");
mysqli_query($server, "CREATE DATABASE `$db`");
$conn = mysqli_connect($H, $U, $P, $db, $PORT);
$GLOBALS['conn'] = $conn;
mysqli_query($conn, "SET SESSION sql_mode=''");
$fail = 0; $pass = 0;
function ok($cond, $label) { global $fail, $pass; if ($cond) { $pass++; echo "PASS: $label\n"; } else { $fail++; echo "FAIL: $label\n"; } }
function q($sql) { global $conn; $r = mysqli_query($conn, $sql); if ($r === false) throw new RuntimeException('SQL: ' . mysqli_error($conn) . ' :: ' . substr($sql, 0, 120)); return $r; }
function one($sql) { $r = q($sql); return $r ? mysqli_fetch_assoc($r) : null; }
function refused(callable $fn, $needle = '') { try { $fn(); return false; } catch (Throwable $e) { return $needle === '' || stripos($e->getMessage(), $needle) !== false; } }
function stock_user() { $_SESSION = ['user_id' => 10, 'role' => 'STAFF', 'department' => 'STOCK CONTROL', 'branch' => '', 'email' => 'stock@test.local', 'full_name' => 'Stock']; }
function branch_user($b = 'OGAL') { $_SESSION = ['user_id' => 20, 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => $b, 'email' => "$b@test.local", 'full_name' => "Branch $b"]; }
function cr($id) { return one("SELECT * FROM certificate_requests WHERE id=" . (int)$id); }
function fields($si = 'SI-1') { return ['si_no' => $si, 'client_name' => 'Juan', 'client_address' => 'Manila', 'client_mobile' => '0917', 'purchase_date' => date('Y-m-d', strtotime('-1 day')), 'item_codes' => "ABC1\nABC2", 'branch_note' => '']; }
function dispatch($pid) { global $conn; $r = stockreq_inventory_dispatch_pouch($conn, $pid); q("UPDATE pouches SET status='HANDED_OVER',current_branch='SM' WHERE id=" . (int)$pid); certificate_sync_pouch_status($conn, $pid, 'IN_TRANSIT', 'check dispatch'); return $r; }
/* Same rule as pouch_delivery.php canReceiveToBranch (page cannot be included in CLI). */
function canReceiveToBranch($pouch) { return ($_SESSION['role'] ?? '') === 'RETAIL' && strtoupper((string)$pouch['target_branch']) === strtoupper((string)($_SESSION['branch'] ?? '')) && in_array(strtoupper((string)$pouch['status']), ['HANDED_OVER', 'FOR_RECEIVE'], true); }
function generateReceiptNo($conn) { return 'RCPT-CHK-' . random_int(100000, 999999); }
function ready_cert($branch = 'OGAL', $si = 'SI-R') { global $conn; stock_user(); $c = certificate_create($conn, $branch, fields($si)); certificate_start_preparing($conn, $c['id']); certificate_mark_ready($conn, $c['id']); return $c['id']; }

try {
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/stock_requests.php';
    require_once $root . '/helpers/barcode_requests.php';
    require_once $root . '/helpers/pouch_contents.php';
    require_once $root . '/helpers/barcode_feedback.php';
    require_once $root . '/helpers/certificate_requests.php';

    /* Base tables copied from the production export (pouches / items / receipts / activity logs). */
    q("CREATE TABLE pouches (id INT AUTO_INCREMENT PRIMARY KEY, pouch_code VARCHAR(80) NOT NULL, status VARCHAR(40) NOT NULL DEFAULT 'DRAFT', archived_status VARCHAR(30) NULL, current_branch VARCHAR(50) NULL, source_branch VARCHAR(50) NOT NULL, target_branch VARCHAR(50) NULL, notes TEXT NULL, created_by INT NULL, updated_by INT NULL, sent_by INT NULL, sent_at DATETIME NULL, cancelled_by INT NULL, cancelled_at DATETIME NULL, archived_at TIMESTAMP NULL, archived_by INT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY pouch_code (pouch_code)) ENGINE=InnoDB");
    q("CREATE TABLE pouch_items (id INT AUTO_INCREMENT PRIMARY KEY, pouch_id INT NOT NULL, pouch_code VARCHAR(80) NOT NULL, source_branch VARCHAR(50) NULL, item_code VARCHAR(160) NULL, category TEXT NULL, attachment_path VARCHAR(255) NULL, attachment_name VARCHAR(255) NULL, quantity INT NOT NULL DEFAULT 0, added_by INT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_pouch_id (pouch_id), CONSTRAINT fk_pouch_items_pouch FOREIGN KEY (pouch_id) REFERENCES pouches (id) ON DELETE CASCADE) ENGINE=InnoDB");
    q("CREATE TABLE pouch_receipts (id INT AUTO_INCREMENT PRIMARY KEY, receipt_no VARCHAR(80) NOT NULL, receive_mode VARCHAR(30) NULL, pouch_id INT NOT NULL, pouch_code VARCHAR(80) NULL, receiver_name VARCHAR(160) NOT NULL, received_date VARCHAR(80) NULL, received_time VARCHAR(80) NULL, received_at DATETIME NULL, receiver_user INT NULL, receiver_role VARCHAR(50) NULL, receiver_branch VARCHAR(50) NULL, signature_data_url LONGTEXT NULL, verification_method VARCHAR(80) NULL, verification_code VARCHAR(150) NULL, verification_note TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY receipt_no (receipt_no), CONSTRAINT fk_pouch_receipts_pouch FOREIGN KEY (pouch_id) REFERENCES pouches (id) ON DELETE CASCADE) ENGINE=InnoDB");
    q("CREATE TABLE activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, user_email VARCHAR(150) NULL, role VARCHAR(50) NULL, branch VARCHAR(50) NULL, module VARCHAR(100) NULL, action VARCHAR(100) NULL, reference_code VARCHAR(100) NULL, details TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
    q("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(150) NULL) ENGINE=InnoDB"); // getPouchContents joins users
    stockreq_ensure_schema($conn);
    barcode_ensure_schema($conn);
    pouch_contents_ensure_schema($conn);
    certificate_ensure_schema($conn);
    certificate_ensure_schema($conn);
    ok(certificate_ready($conn), 'setup: certificate schema installed (ensure ran twice)');

    /* ---------- A: lifecycle ---------- */
    stock_user(); branch_user('OGAL');
    $c = certificate_create($conn, 'OGAL', fields('SI-A'));
    $id = $c['id'];
    ok(cr($id)['status'] === 'NEW' && preg_match('/^CR-\d{8}-\d{4}$/', $c['request_no']), 'A: create -> NEW with request no');
    ok(refused(fn() => certificate_create($conn, 'OGAL', ['client_name' => ''] + fields()), 'Client Name'), 'A: create validation refuses empty client name');
    stock_user();
    certificate_start_preparing($conn, $id, 'on it');
    ok(cr($id)['status'] === 'PREPARING', 'A: NEW -> PREPARING');
    ok(refused(fn() => certificate_return_for_correction($conn, $id, '')), 'A: return without reason refused');
    certificate_return_for_correction($conn, $id, 'Wrong SI');
    $r = cr($id);
    ok($r['status'] === 'NEEDS_CORRECTION' && (int)$r['correction_count'] === 1, 'A: PREPARING -> NEEDS_CORRECTION, count 1');
    branch_user('OTHR');
    ok(refused(fn() => certificate_resubmit($conn, $id, 'OTHR', fields('SI-X')), 'cannot change') && refused(fn() => certificate_cancel($conn, $id, 'OTHR')), 'A: other branch cannot resubmit/cancel');
    ok(certificate_list($conn, 'OTHR') === [] && certificate_counts($conn, 'OTHR')['ALL'] === 0, 'A: other branch list/counts empty');
    branch_user('OGAL');
    certificate_resubmit($conn, $id, 'OGAL', fields('SI-A2'));
    $r = cr($id);
    ok($r['status'] === 'NEW' && $r['si_no'] === 'SI-A2' && $r['request_no'] === $c['request_no'], 'A: resubmit -> NEW, same request no, SI updated');
    stock_user();
    certificate_start_preparing($conn, $id); certificate_mark_ready($conn, $id);
    ok(cr($id)['status'] === 'READY' && cr($id)['prepared_at'] !== null, 'A: -> READY');
    ok(refused(fn() => certificate_prepare_draft_pouch($conn, 999999)), 'A: pouch for unknown request refused');
    $p = certificate_prepare_draft_pouch($conn, $id);
    $r = cr($id); $pi = one("SELECT * FROM pouch_items WHERE certificate_request_id=$id");
    ok($r['status'] === 'IN_POUCH' && (int)$r['pouch_id'] === $p['id'] && $pi && $pi['source_type'] === 'CERTIFICATE_REQUEST' && (int)$pi['quantity'] === 2 && (int)$pi['is_pasabay'] === 0, 'A: READY -> IN_POUCH, pouch item CERTIFICATE_REQUEST qty 2');
    $d = dispatch($p['id']);
    ok($d['certificate_requests'] === 1 && cr($id)['status'] === 'IN_TRANSIT', 'A: dispatch -> IN_TRANSIT');
    branch_user('OTHR');
    ok(refused(fn() => bfi_receive_branch($conn, $p['id'], 'Eve', 'X1'), 'cannot receive'), 'A: other branch cannot receive pouch');
    branch_user('OGAL');
    bfi_receive_branch($conn, $p['id'], 'Juan', 'ID123');
    $r = cr($id);
    ok($r['status'] === 'RECEIVED' && $r['received_at'] !== null && one("SELECT status FROM pouches WHERE id={$p['id']}")['status'] === 'COMPLETED', 'A: receive -> RECEIVED, received_at set');
    ok(refused(fn() => bfi_receive_branch($conn, $p['id'], 'Juan', 'ID123')) === false && cr($id)['received_at'] === $r['received_at'], 'A: duplicate receive is idempotent (no new timestamp)');
    // Feedback: real upload impossible in CLI -> refusal paths + DB-level once/aging only.
    ok(refused(fn() => certificate_submit_feedback($conn, $id, 'OGAL', null), 'Attach'), 'A: feedback without photo refused');
    ok(refused(fn() => certificate_submit_feedback($conn, $id, 'OGAL', ['name' => 'a.jpg', 'tmp_name' => __FILE__, 'size' => 10, 'error' => UPLOAD_ERR_OK])), 'A: feedback with non-uploaded file refused');
    q("UPDATE certificate_requests SET received_at=NOW() - INTERVAL 8 DAY WHERE id=$id");
    $cnt = certificate_counts($conn, 'OGAL');
    $row = certificate_list($conn, 'OGAL', 'NO_FEEDBACK')[0] ?? null;
    ok($cnt['NO_FEEDBACK'] === 1 && $cnt['OVERDUE'] === 1 && $row && (int)$row['days_without_feedback'] >= 8, 'A: received 8 days ago -> NO_FEEDBACK 1, OVERDUE 1, days>=8');
    ok(certificate_counts($conn, 'OTHR')['OVERDUE'] === 0 && certificate_list($conn, 'OTHR', 'NO_FEEDBACK') === [], 'A: other branch overdue/list empty');
    $once = "UPDATE certificate_requests SET feedback_file_stored='f.jpg',feedback_at=NOW() WHERE id=$id AND status='RECEIVED' AND feedback_at IS NULL";
    q($once); $first = mysqli_affected_rows($conn); q($once); $second = mysqli_affected_rows($conn);
    $cnt = certificate_counts($conn, 'OGAL');
    ok($first === 1 && $second === 0 && $cnt['NO_FEEDBACK'] === 0 && $cnt['OVERDUE'] === 0, 'A: feedback once (DB guard, simulated): second write 0 rows, overdue cleared');
    ok(refused(fn() => certificate_submit_feedback($conn, $id, 'OGAL', ['name' => 'a.jpg', 'tmp_name' => __FILE__, 'size' => 10, 'error' => UPLOAD_ERR_OK])), 'A: second feedback attempt refused (upload-path refusal only)');

    /* ---------- B: pouch variants ---------- */
    // B1 certificate-only pouch dispatch + receive
    $id1 = ready_cert('OGAL', 'SI-B1'); $p1 = certificate_prepare_draft_pouch($conn, $id1);
    dispatch($p1['id']); branch_user('OGAL'); bfi_receive_branch($conn, $p1['id'], 'Juan', 'ID1');
    $logs = one("SELECT COUNT(*) n FROM certificate_request_logs WHERE request_id=$id1 AND action='POUCH_SYNC'")['n'];
    ok(cr($id1)['status'] === 'RECEIVED' && (int)$logs === 2, 'B: certificate-only pouch dispatch + receive (2 POUCH_SYNC logs)');
    // B2 mixed barcode + certificate pouch
    $id2 = ready_cert('OGAL', 'SI-B2'); $p2 = certificate_prepare_draft_pouch($conn, $id2);
    q("INSERT INTO barcode_requests (request_no,branch,status,pouch_id) VALUES ('BR-CHK-1','OGAL','IN_POUCH',{$p2['id']})");
    $bid = mysqli_insert_id($conn);
    q("INSERT INTO pouch_items (pouch_id,barcode_request_id,pouch_code,source_branch,item_code,category,quantity,unit_label,is_pasabay,source_type) VALUES ({$p2['id']},$bid,'{$p2['pouch_code']}','SM','BR-CHK-1','Barcode Request',5,'PCS',0,'BARCODE_REQUEST')");
    // B3 normalizers (run after both rows exist; stockreq_ensure_schema is once-per-process so only pouch_contents is re-run)
    pouch_contents_ensure_schema($conn);
    $types = array_column(q("SELECT source_type,is_pasabay,certificate_request_id,barcode_request_id FROM pouch_items WHERE pouch_id={$p2['id']}")->fetch_all(MYSQLI_ASSOC), null, 'source_type');
    ok(isset($types['CERTIFICATE_REQUEST'], $types['BARCODE_REQUEST']) && (int)$types['CERTIFICATE_REQUEST']['is_pasabay'] === 0 && (int)$types['BARCODE_REQUEST']['is_pasabay'] === 0, 'B: pouch_contents normalizer keeps CERTIFICATE_REQUEST / BARCODE_REQUEST, is_pasabay stays 0');
    $contents = getPouchContents($conn, $p2['id'], true);
    $src = array_column($contents, 'source_type');
    ok(in_array('CERTIFICATE_REQUEST', $src, true) && in_array('BARCODE_REQUEST', $src, true), 'B: getPouchContents reports both sources (' . implode(',', $src) . ')');
    $d = stockreq_inventory_dispatch_pouch($conn, $p2['id']);
    ok($d['certificate_requests'] === 1 && $d['barcode_requests'] === 1, 'B: mixed pouch dispatch validation counts 1 barcode + 1 certificate');
    q("UPDATE pouches SET status='HANDED_OVER' WHERE id={$p2['id']}"); certificate_sync_pouch_status($conn, $p2['id'], 'IN_TRANSIT');
    ok(cr($id2)['status'] === 'IN_TRANSIT' && one("SELECT status FROM barcode_requests WHERE id=$bid")['status'] === 'IN_POUCH', 'B: mixed dispatch moves certificate only (barcode sync is its own helper)');
    // B4 delete draft pouch reverts IN_POUCH -> READY
    $id4 = ready_cert('OGAL', 'SI-B4'); $p4 = certificate_prepare_draft_pouch($conn, $id4);
    ok(cr($id4)['status'] === 'IN_POUCH', 'B: certificate IN_POUCH before delete');
    certificate_revert_draft_pouch($conn, $p4['id']);
    $r = cr($id4);
    ok($r['status'] === 'READY' && $r['pouch_id'] === null && $r['pouch_code'] === null, 'B: delete draft pouch -> READY, pouch link cleared');
    q("DELETE FROM pouch_items WHERE pouch_id={$p4['id']}"); q("DELETE FROM pouches WHERE id={$p4['id']}");
    $p4b = certificate_prepare_draft_pouch($conn, $id4);
    ok(cr($id4)['status'] === 'IN_POUCH' && $p4b['id'] !== $p4['id'], 'B: reverted certificate can be added to a new pouch');

    /* ---------- D: one "needs action" rule for sidebar badge, bell and list chip ---------- */
    q("DELETE FROM certificate_requests");
    $n = 0;
    $row = function ($st, $br = 'OGAL', $recv = 'NULL', $fb = 'NULL') use (&$n) { $n++; q("INSERT INTO certificate_requests (request_no,branch,si_no,client_name,client_address,client_mobile,purchase_date,item_codes,status,received_at,feedback_at) VALUES ('CR-D-$n','$br','S$n','C','A','1',CURDATE(),'X','$st',$recv,$fb)"); };
    foreach (['NEW', 'PREPARING', 'READY', 'IN_POUCH', 'IN_TRANSIT', 'NEEDS_CORRECTION', 'CANCELLED'] as $st) $row($st);
    $row('RECEIVED', 'OGAL', 'NOW()');                                  // fresh, no feedback
    $row('RECEIVED', 'OGAL', 'DATE_SUB(NOW(),INTERVAL 10 DAY)');        // overdue, no feedback
    $row('RECEIVED', 'OGAL', 'NOW()', 'NOW()');                         // feedback done
    $row('NEW', 'MAIN');
    // Staff: NEW,PREPARING,READY (OGAL) + overdue RECEIVED + MAIN NEW = 5. Branch OGAL: NEEDS_CORRECTION + 2 RECEIVED w/o feedback = 3.
    $sidebarStaff = (int)one("SELECT COUNT(*) n FROM certificate_requests WHERE " . certificate_action_where(true))['n'];
    $sidebarBranch = (int)one("SELECT COUNT(*) n FROM certificate_requests WHERE branch='OGAL' AND " . certificate_action_where(false))['n'];
    ok($sidebarStaff === 5 && $sidebarBranch === 3, "D: sidebar rule counts staff=$sidebarStaff (5) branch=$sidebarBranch (3)");
    ok(certificate_counts($conn, null)['ACTION'] === 5 && certificate_counts($conn, 'OGAL')['ACTION'] === 3, 'D: page chip count equals sidebar count (staff + branch)');
    ok(count(certificate_list($conn, null, 'ACTION')) === 5 && count(certificate_list($conn, 'OGAL', 'ACTION')) === 3, 'D: Needs action list rows equal the badge');
    ok(strpos(file_get_contents($root . '/helpers/live_notifications.php'), 'certificate_action_where(true)') !== false, 'D: bell query uses the same rule');
    /* ---------- C: certificate tables absent ---------- */
    q("INSERT INTO pouches (pouch_code,status,current_branch,source_branch,target_branch,request_linked) VALUES ('SM-PCH-CHKC','DRAFT','SM','SM','OGAL',1)");
    $pc = mysqli_insert_id($conn);
    q("INSERT INTO stock_requests (request_no,request_type,branch,status,pouch_id) VALUES ('SR-CHK-1','BRANCH_MATERIAL','OGAL','IN_POUCH',$pc)");
    $sr = mysqli_insert_id($conn);
    q("DROP TABLE certificate_request_logs"); q("DROP TABLE certificate_requests");
    ok(certificate_ready($conn) === false, 'C: certificate_ready() false when tables absent');
    ok(certificate_list($conn, 'OGAL') === [] && certificate_counts($conn, 'OGAL')['ALL'] === 0 && certificate_sync_pouch_status($conn, $pc, 'IN_TRANSIT') === 0 && certificate_revert_draft_pouch($conn, $pc) === 0, 'C: list/counts/sync/revert are no-ops without throwing');
    ok(refused(fn() => certificate_create($conn, 'OGAL', fields()), 'administrator setup'), 'C: create gives the setup message');
    stockreq_inventory_dispatch_pouch($conn, $pc);
    q("UPDATE pouches SET status='HANDED_OVER' WHERE id=$pc"); stockreq_sync_pouch_status($conn, $pc, 'IN_TRANSIT', 'check');
    branch_user('OGAL');
    bfi_receive_branch($conn, $pc, 'Juan', 'ID9');
    ok(one("SELECT status FROM pouches WHERE id=$pc")['status'] === 'COMPLETED' && one("SELECT status FROM stock_requests WHERE id=$sr")['status'] === 'COMPLETED', 'C: stock pouch receive still works (pouch + stock request COMPLETED)');
    pouch_contents_ensure_schema($conn); getPouchContents($conn, $pc, true);
    ok(true, 'C: pouch_contents normalizer + getPouchContents run without certificate table');
} catch (Throwable $e) {
    $fail++; echo 'FAIL: exception ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
mysqli_close($conn);
mysqli_query($server, "DROP DATABASE `$db`");
echo "Done: $pass pass, $fail fail\n";
exit($fail ? 1 : 0);
