<?php
/* V2.1017 lgt-treasury integration check (CLI only). Private php -S server on a fixture DB cloned (schema only) from monitoring_system,
   fake sessions via charges-billing-flow/http_prepend.php. Fixture DB is dropped and the server killed at the end. No files, no screenshots.
   S1 page loads as the right users (no fatal, right controls) | S2 LGT approve w/ priority -> 50k+30k releases -> CM pays x2 -> PAID + notice | S3 3 receivers. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8131;
$db = 'ordesk_chk_lgtt_' . bin2hex(random_bytes(4));
$pass = 0; $fail = 0; $proc = null; $created = false; $phpErr = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function rejected(callable $fn) { try { $fn(); return null; } catch (InvalidArgumentException $e) { return $e->getMessage(); } catch (Throwable $e) { return 'OTHER:' . get_class($e) . ':' . $e->getMessage(); } }
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_report(MYSQLI_REPORT_OFF); // the fixture is cloned from a local DB that already has some of these columns
    foreach (['V2_949_accounting_payment_tickets', 'V2_954_accounting_supplier_notice', 'V2_970_ceo_approvals', 'V2_979_ceo_budget_amount', 'V2_1005_ceo_request_type', 'V2_1007_accounting_payment_lgt', 'V2_1017_lgt_treasury'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    $spec = ['req' => [1, 'STAFF', 'STOCK MANAGEMENT'], 'acc' => [2, 'STAFF', 'ACCOUNTING'], 'ceo' => [4, 'CEO', 'CEO'], 'cash' => [10, 'STAFF', 'CASH MANAGEMENT'],
             'r3req' => [20, 'STAFF', 'ADMIN OFFICE'], 'rBill' => [21, 'STAFF', 'BILLING'], 'rHr' => [22, 'STAFF', 'HR'], 'rMis' => [23, 'STAFF', 'MIS']];
    $U = [];
    foreach ($spec as $k => [$id, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','u$id@chk.test','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@chk.test", 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    $req = function ($who, $path, $post = null) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        return [$code, $res];
    };
    $q = function ($sql) use ($conn) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; };
    $has = fn($b, $s) => strpos($b, $s) !== false;

    echo "== Scenario 1: page loads ==\n";
    [$c, $b] = $req('req', 'ceo_approvals.php?mode=new');
    ok($c === 200 && $has($b, 'name="payee"') && $has($b, 'name="involved_2[]"') && $has($b, 'name="date_needed"') && !$has($b, 'name="priority"'), "requester form: payee + chip picker + date, no priority (HTTP $c)");
    [$c, $b] = $req('req', 'ceo_approvals.php?mode=involved');
    ok($c === 200 && !preg_match('/>\s*Involved\s*</', $b) && !$has($b, 'Back to Involved'), "Received tab loads, no 'Involved' text (HTTP $c)");

    // ticket 80,000 IN_REVIEW with supplier email
    mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name,supplier_email) VALUES ('ACC-T-0001','IN_REVIEW','Acme Supplies','80000.00','Display cases',NULL,'CC-1','STOCK MANAGEMENT',1,'u1@chk.test','User 1','sup@chk.test')");
    $tid = (int)mysqli_insert_id($conn);
    $req('acc', 'accounting_payments.php', ['action' => 'SEND_LGT', 'ticket_id' => $tid]);
    $T = $q("SELECT * FROM acc_payment_tickets WHERE id=$tid"); $ca = (int)$T['ceo_approval_id'];
    ok($T['status'] === 'FOR_LGT' && $ca > 0, "SEND_LGT -> FOR_LGT with LGT row ($T[status])");
    [$c, $b] = $req('ceo', "ceo_approvals.php?mode=view&id=$ca");
    ok($c === 200 && $has($b, 'name="priority"') && $has($b, 'value="APPROVE"') && !preg_match('/>\s*Involved\s*</', $b), "CEO view: priority radios + Approve, no 'Involved' (HTTP $c)");

    echo "== Scenario 2: approve -> releases -> Cash Management pays ==\n";
    $req('ceo', 'ceo_approvals.php', ['action' => 'decide', 'approval_id' => $ca, 'decision' => 'APPROVE', 'comment' => '']);
    ok($q("SELECT status FROM ceo_approvals WHERE id=$ca")['status'] === 'PENDING', 'APPROVE without priority rejected (still PENDING)');
    $req('ceo', 'ceo_approvals.php', ['action' => 'decide', 'approval_id' => $ca, 'decision' => 'APPROVE', 'comment' => '', 'priority' => 'HIGH']);
    $r = $q("SELECT status,priority FROM ceo_approvals WHERE id=$ca");
    ok($r['status'] === 'APPROVED' && $r['priority'] === 'HIGH', "APPROVE with priority HIGH stored ($r[status]/$r[priority])");
    ok($q("SELECT status FROM acc_payment_tickets WHERE id=$tid")['status'] === 'APPROVED', 'ticket APPROVED after LGT approval');
    [$c, $b] = $req('acc', "accounting_payments.php?mode=view&id=$tid");
    ok($c === 200 && $has($b, 'value="add_release"') && $has($b, 'Send to Cash Management') && !$has($b, 'Mark paid'), "Accounting view: release form, no Mark paid (HTTP $c)");
    $req('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $tid, 'amount' => '50,000']);
    $req('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $tid, 'amount' => '30,000']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid AND status='SENT'")['n'] === 2 && $q("SELECT status FROM acc_payment_tickets WHERE id=$tid")['status'] === 'FOR_TREASURY', 'two SENT releases (50k + 30k), ticket FOR_TREASURY');
    $req('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $tid, 'amount' => '1']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid")['n'] === 2, 'over-amount release (total > 80k) rejected');
    $rel = []; $rs = mysqli_query($conn, "SELECT id FROM acc_payment_releases WHERE ticket_id=$tid ORDER BY release_no"); while ($x = mysqli_fetch_assoc($rs)) $rel[] = (int)$x['id'];
    [$c, $b] = $req('cash', "accounting_payments.php?mode=view&id=$tid");
    ok($c === 200 && $has($b, 'Mark paid') && $has($b, 'name="release_ref"') && !$has($b, 'value="add_release"') && !$has($b, 'value="APPROVE"') && !$has($b, 'value="SEND_LGT"') && !$has($b, 'value="START_REVIEW"') && !$has($b, 'value="RETURN"'), "Cash Management view: Mark paid form, no Accounting-only buttons (HTTP $c)");
    [$c, $b] = $req('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $has($b, 'ACC-T-0001'), "Cash Management treasury tab lists the ticket (HTTP $c)");
    [$c, $b] = $req('acc', "accounting_payments.php?mode=view&id=$tid");
    ok(!$has($b, 'Mark paid'), 'Accounting cannot see Mark paid');
    $req('acc', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $rel[0], 'release_ref' => 'NS-X']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid AND status='RELEASED'")['n'] === 0, 'Accounting release_paid rejected');
    $req('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $rel[0], 'release_ref' => '']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid AND status='RELEASED'")['n'] === 0, 'release_paid without control no. rejected');
    $req('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $rel[0], 'release_ref' => 'NS-0001']);
    ok($q("SELECT status FROM acc_payment_tickets WHERE id=$tid")['status'] === 'FOR_TREASURY', 'first release paid -> ticket still For Cash Management');
    $req('cash', 'accounting_payments.php', ['action' => 'release_paid', 'ticket_id' => $tid, 'release_id' => $rel[1], 'release_ref' => 'NS-0002']);
    $T = $q("SELECT status,netsuite_ref,paid_at FROM acc_payment_tickets WHERE id=$tid");
    ok($T['status'] === 'PAID' && $T['netsuite_ref'] === 'NS-0002' && $T['paid_at'] === date('Y-m-d'), "second release paid -> PAID/Complete ($T[status]/$T[netsuite_ref])");
    [$c, $b] = $req('cash', "accounting_payments.php?mode=view&id=$tid");
    ok($c === 200 && $has($b, 'Supplier email is turned off'), 'supplier notice call fired on auto-Complete (flash shows notice result)');
    ok($has($b, 'NS-0001') && $has($b, 'NS-0002') && $has($b, 'Complete'), 'view shows both control numbers + Complete label');
    $req('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $tid, 'amount' => '1']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$tid")['n'] === 2, 'release added to PAID ticket rejected');
    // 6th release cap: fresh APPROVED ticket
    mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,cost_ref,department,created_by,created_by_email,requested_by_name) VALUES ('ACC-T-0002','APPROVED','Acme','10000.00','x','CC-1','STOCK MANAGEMENT',1,'u1@chk.test','User 1')");
    $t2 = (int)mysqli_insert_id($conn);
    for ($i = 0; $i < 6; $i++) $req('acc', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $t2, 'amount' => '100']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$t2")['n'] === 5, '6th release rejected (max 5)');
    $req('cash', 'accounting_payments.php', ['action' => 'add_release', 'ticket_id' => $t2, 'amount' => '100']);
    ok((int)$q("SELECT COUNT(*) n FROM acc_payment_releases WHERE ticket_id=$t2")['n'] === 5, 'Cash Management add_release rejected');

    echo "== Scenario 3: 3 receivers, only the Primary acts ==\n";
    require_once $root . '/helpers/access.php'; require_once $root . '/helpers/security.php';
    require_once $root . '/helpers/accounting_payments.php'; require_once $root . '/helpers/ceo_approvals.php';
    $GLOBALS['conn'] = $conn;
    $as = function ($k) use ($U) { $u = $U[$k]; $_SESSION = ['user_id' => $u['user_id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'role' => $u['role'], 'department' => $u['department'], 'branch' => '']; unset($GLOBALS['ordesk_module_access_cache']); return ca_actor(); };
    $form = ['description' => 'Approve the new server purchase.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')), 'involved_1' => 'ADMIN OFFICE', 'involved_2' => ['BILLING', 'HR', 'MIS']];
    $cid = 0; $m = rejected(function () use (&$cid, $conn, $as, $form) { $cid = ca_create($conn, $as('r3req'), $form, null); });
    ok($m === null && $cid > 0, 'create with 3 receivers', (string)$m);
    ok((int)$q("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$cid AND sort_no>=2")['n'] === 3, '3 receiver rows stored');
    $as('ceo'); $m = rejected(fn() => ca_decide($conn, ca_actor(), $cid, 'APPROVE', '', 'NORMAL'));
    ok($m === null, 'CEO approves with priority', (string)$m);
    // V2.1048: the first receiver is Primary (acts); the others are Secondary (view only) and never block completion
    ok(array_column(ca_receivers(ca_get($conn, $cid)), 'status') === ['OPEN', 'VIEW', 'VIEW'], 'first receiver OPEN, the others VIEW');
    $m = rejected(fn() => ca_mark_done($conn, $as('rHr'), $cid, ''));
    ok($m !== null, 'Secondary receiver cannot mark Done');
    ok(!ca_completed(ca_get($conn, $cid)), 'not complete while the Primary is open');
    $m = rejected(fn() => ca_mark_done($conn, $as('rBill'), $cid, ''));
    ok($m === null, 'Primary receiver marks Done', (string)$m);
    ok(ca_completed(ca_get($conn, $cid)), 'completed once the Primary is done (Secondary only views)');
    $src = file($root . '/ceo_approvals.php'); $hits = 0;
    foreach ($src as $ln) if (stripos($ln, 'Involved') !== false && !preg_match('#^\s*(/\*|\*|//)#', $ln) && preg_match('/(>|")\s*[^<"]*Involved/', $ln)) $hits++;
    ok($hits === 0, "ceo_approvals.php visible 'Involved' strings = $hits");
    echo "== Scenario 4: legacy PAID ticket (no releases) stays closed to Cash Management ==\n";
    mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,cost_ref,department,created_by,created_by_email,requested_by_name) VALUES ('ACC-T-0900','PAID','Legacy','1000.00','old','CC-1','STOCK MANAGEMENT',1,'u1@chk.test','User 1')");
    $legacy = (int)mysqli_insert_id($conn);
    [$c, $b] = $req('cash', "accounting_payments.php?mode=view&id=$legacy");
    ok($c === 200 && $has($b, 'Payment request not found') && !$has($b, 'ACC-T-0900'), "Cash Management cannot open a PAID ticket without releases (HTTP $c)");
    [$c, $b] = $req('acc', "accounting_payments.php?mode=view&id=$legacy");
    ok($c === 200 && $has($b, 'ACC-T-0900'), "Accounting still opens the legacy PAID ticket (HTTP $c)");
    echo "== Scenario 5: Cash Management files nothing ==\n";
    [$c, $b] = $req('cash', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && !$has($b, 'accounting_payments.php?mode=new') && !$has($b, 'accounting_payments.php?mode=my') && !$has($b, 'href="?mode=new"') && !$has($b, 'href="?mode=my"'), "Cash Management list has no New Request / My Requests tabs or sidebar links (HTTP $c)");
    [$c, $b] = $req('cash', 'accounting_payments.php?mode=new');
    ok($c === 200 && !$has($b, 'name="payee"') && $has($b, 'mode=treasury'), "Cash Management cannot open the new-request form (HTTP $c)");
    [$c, $b] = $req('cash', 'accounting_payments.php?mode=my');
    ok($c === 200 && $has($b, 'Pay the releases'), "Cash Management 'my' URL falls back to the Cash Management list (HTTP $c)");
    [$c, $b] = $req('acc', 'accounting_payments.php?mode=treasury');
    ok($c === 200 && $has($b, 'href="?mode=my"'), "Accounting keeps My Requests (HTTP $c)");
    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response' . ($phpErr ? ': ' . $phpErr[0] : ''));
    echo "\nRESULT: $pass passed, $fail failed\n";
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\"");
    echo trim((string)$left) === '' ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n";
}
