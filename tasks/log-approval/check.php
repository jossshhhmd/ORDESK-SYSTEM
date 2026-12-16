<?php
/* V2.1047 LOG Approval check (PLAN "dume"): S1 access + separation, S2 full flow + isolation, S3 Accounting + text leak. CLI only.
   Own fixture DB ordesk_chk_log_<random> (schema clone of the live DB, read-only dump), dropped in finally. Private php -S on port 8147
   with fake sessions; the real DB is never written. Files uploaded under private_storage/log_approvals are removed at the end. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8147;

/* ---------- worker mode: empty approver list (constant cannot be redefined in the main process) ---------- */
if (getenv('CHK_JOB') !== false) {
    $job = json_decode(getenv('CHK_JOB'), true);
    define('ORDESK_LOG_APPROVER_EMAILS', []);
    $GLOBALS['conn'] = mysqli_connect('localhost', 'root', '', $job['db']);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/log_approvals.php';
    $out = [];
    foreach ($job['sessions'] as $k => $s) { $_SESSION = $s; unset($GLOBALS['ordesk_module_access_cache']); $out[$k] = [ordesk_is_log_approver(), loa_can_decide(loa_actor())]; }
    echo '@@' . json_encode($out) . '@@';
    exit;
}

define('ORDESK_LOG_APPROVER_EMAILS', ['log@check.test']);
$db = 'ordesk_chk_log_' . bin2hex(random_bytes(4));
$tmp = sys_get_temp_dir();
$store = "$root/private_storage/log_approvals";
$pass = 0; $fail = 0; $proc = null; $created = false; $phpErr = []; $U = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function rejected(callable $fn) {
    try { $fn(); return null; }
    catch (InvalidArgumentException $e) { return $e->getMessage(); }
    catch (Throwable $e) { return 'OTHER:' . get_class($e) . ':' . $e->getMessage(); }
}
function files_under($dir) {
    $o = [];
    if (!is_dir($dir)) return $o;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) if ($f->isFile()) $o[] = $f->getPathname();
    return $o;
}
$filesBefore = files_under($store);
$mkdirs = [];
foreach (['private_storage/log_approvals', 'private_storage/log_approvals/' . date('Y'), 'private_storage/log_approvals/' . date('Y') . '/' . date('m')] as $d) if (!is_dir("$root/$d")) $mkdirs[] = "$root/$d";
$mkdirs = array_reverse($mkdirs);

try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    foreach (['V2_949_accounting_payment_tickets', 'V2_954_accounting_supplier_notice', 'V2_970_ceo_approvals', 'V2_979_ceo_budget_amount', 'V2_1005_ceo_request_type', 'V2_1007_accounting_payment_lgt', 'V2_1017_lgt_treasury', 'V2_1018_lgt_direct_treasury', 'V2_1047_log_approvals'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    $spec = ['req' => [40, 'STAFF', 'MIS', 'u40@chk.test'], 'oth' => [42, 'STAFF', 'HR', 'u42@chk.test'], 'bill' => [21, 'STAFF', 'BILLING', 'u21@chk.test'],
        'ceo' => [4, 'CEO', 'CEO', 'u4@chk.test'], 'log' => [60, 'STAFF', 'ADMIN OFFICE', 'log@check.test'], 'adx' => [31, 'ADMIN', 'MIS', 'u31@chk.test'],
        'acc' => [2, 'STAFF', 'ACCOUNTING', 'u2@chk.test'], 'tc' => [3, 'TC', 'ACCOUNTING', 'u3@chk.test'], 'cash' => [10, 'STAFF', 'CASH MANAGEMENT', 'u10@chk.test']];
    foreach ($spec as $k => [$id, $role, $dept, $mail]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','$mail','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => $mail, 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    $GLOBALS['conn'] = $conn;
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/security.php';
    require_once $root . '/helpers/log_approvals.php';
    require_once $root . '/helpers/ceo_approvals.php';
    require_once $root . '/helpers/live_notifications.php';
    $as = function ($k, array $extra = []) use (&$U) { $_SESSION = $U[$k] + $extra; unset($GLOBALS['ordesk_module_access_cache']); return $k; };
    $q = fn($sql) => (int)mysqli_fetch_row(mysqli_query($conn, $sql))[0];
    $esc = fn($v) => mysqli_real_escape_string($conn, (string)$v);

    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/log-approval/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    /** GET, or POST multipart when $fields is given; returns [code, body, Location]. */
    $http = function ($who, $path, ?array $fields = null, $file = null) use (&$U, $port, &$phpErr) {
        $h = "X-Test-User: " . json_encode($U[$who]) . "\r\n"; $body = '';
        $o = ['http' => ['method' => 'GET', 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($fields !== null) {
            $b = 'chk' . bin2hex(random_bytes(8));
            $fields += ['csrf_token' => 'testcsrf'];
            foreach ($fields as $k => $v) foreach ((array)$v as $vv) $body .= "--$b\r\nContent-Disposition: form-data; name=\"" . (is_array($v) ? $k . '[]' : $k) . "\"\r\n\r\n$vv\r\n";
            if ($file) $body .= "--$b\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$file[0]}\"\r\nContent-Type: application/octet-stream\r\n\r\n{$file[1]}\r\n";
            $body .= "--$b--\r\n";
            $h .= "Content-Type: multipart/form-data; boundary=$b\r\n";
            $o['http']['method'] = 'POST'; $o['http']['content'] = $body;
        }
        $o['http']['header'] = $h;
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $loc = ''; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        foreach ($hd as $line) if (stripos($line, 'Location:') === 0) $loc = trim(substr($line, 9));
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        return [$code, $res, $loc];
    };
    $main = function ($b) { $p = strpos($b, '<div class="main'); return $p === false ? $b : substr($b, $p); }; // sidebar sits before the main wrapper
    $form = ['description' => 'Approve the new server purchase.', 'request_type' => 'PO_APPROVAL', 'company' => 'ALMANDITE VENTURES INC', 'request_priority' => 'HIGH', 'payee' => 'Dell Philippines',
        'date_needed' => date('Y-m-d', strtotime('+7 days')), 'involved_1' => 'ADMIN OFFICE', 'involved_2' => ['BILLING']];
    $PDF = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    $lgtSnap = fn() => [$q('SELECT last_no FROM ceo_approval_seq WHERE id=1'), $q('SELECT COUNT(*) FROM ceo_approvals'), $q('SELECT COUNT(*) FROM ceo_approval_involved'), $q('SELECT COUNT(*) FROM ceo_approval_logs')];
    $logSnap = fn() => [$q('SELECT last_no FROM log_approval_seq WHERE id=1'), $q('SELECT COUNT(*) FROM log_approvals'), $q('SELECT COUNT(*) FROM log_approval_involved'), $q('SELECT COUNT(*) FROM log_approval_logs')];
    $feed = function ($k) use ($as, $conn) { $as($k); return ordesk_collect_live_notifications($conn, 500); };

    ok(loa_ready($conn) && ap_log_ready($conn) && ap_releases_log_ready($conn), 'fixture: 4 log tables + log_approval_id on tickets and releases');

    /* ================= Scenario 1: access + separation ================= */
    echo "== Scenario 1: access + separation ==\n";
    $lv = [];
    foreach (['log', 'ceo', 'adx', 'req'] as $k) { $as($k); $lv[$k] = ordesk_module_access_level('LOG_APPROVALS') . '/' . ordesk_module_access_level('CEO_APPROVALS'); }
    ok($lv === ['log' => 'VIEW/NONE', 'ceo' => 'NONE/VIEW', 'adx' => 'VIEW/VIEW', 'req' => 'MANAGE/MANAGE'], 'S1 access matrix LOG/LGT: LOG approver, CEO, Admin, staff', json_encode($lv));
    [$c1] = $http('log', 'ceo_approvals.php'); [$c2] = $http('ceo', 'log_approvals.php');
    ok($c1 === 403 && $c2 === 403, "S1 ceo_approvals.php denied to LOG, log_approvals.php denied to CEO (HTTP $c1 / $c2)");
    [$c1] = $http('log', 'ceo_approval_file.php?id=1'); [$c2] = $http('ceo', 'log_approval_file.php?id=1');
    ok($c1 === 403 && $c2 === 403, "S1 file endpoints cross-denied (HTTP $c1 / $c2)");
    [$c, $bLog] = $http('log', 'log_approvals.php'); [$cc, $bCeo] = $http('ceo', 'ceo_approvals.php');
    ok($c === 200 && $cc === 200 && strpos($bLog, 'href="ceo_approvals.php') === false && strpos($bCeo, 'log_approvals.php') === false, "S1 LOG account has no LGT link; CEO account has no LOG link (HTTP $c/$cc)");
    [$c, $bReq] = $http('req', 'log_approvals.php?mode=my'); $pl = strpos($bReq, 'LOG Approval'); $pg = strpos($bReq, 'LGT Approval');
    ok($c === 200 && $pl !== false && $pg !== false && $pl < $pg, 'S1 requester sidebar: "LOG Approval" above "LGT Approval"');
    [$c] = $http('req', 'ceo_approvals.php?mode=my'); ok($c === 200, "S1 staff opens both desks (HTTP $c)");
    $r = []; // empty approver list: nobody but Admin can decide, no error
    $envJob = json_encode(['db' => $db, 'sessions' => ['log' => $U['log'], 'adx' => $U['adx'], 'req' => $U['req']]]);
    $p = proc_open([PHP_BINARY, __FILE__], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp, null, array_merge(getenv(), ['CHK_JOB' => $envJob]));
    $o = stream_get_contents($pp[1]); stream_get_contents($pp[2]); proc_close($p);
    $r = preg_match('/@@(.*)@@/s', $o, $m) ? json_decode($m[1], true) : [];
    ok($r === ['log' => [false, false], 'adx' => [false, true], 'req' => [false, false]], 'S1 empty approver list: only Admin can decide, no error', $o);
    mysqli_query($conn, "UPDATE users SET role='CEO' WHERE id=60");
    [$c, $b] = $http('adx', 'system_check.php');
    ok($c === 200 && strpos($b, 'has role CEO') !== false, "S1 listed email with role CEO -> System Check warning (HTTP $c)");
    mysqli_query($conn, "UPDATE users SET role='STAFF' WHERE id=60");

    /* ================= Scenario 2: full LOG flow + isolation ================= */
    echo "== Scenario 2: full flow + isolation ==\n";
    $as('req'); $idL = ca_create($conn, ca_actor(), $form, null); // one LGT request that LOG must never touch
    $as('ceo'); ca_decide($conn, ca_actor(), $idL, 'APPROVE', 'ok', 'HIGH');
    $base = $lgtSnap();
    $iso = function ($label) use ($lgtSnap, &$base) { $now = $lgtSnap(); ok($now === $base, "S2 isolation: LGT seq + rows unchanged after $label", json_encode([$base, $now])); };
    [, $b] = $http('req', 'log_approvals.php?mode=new');
    preg_match('/name="form_token" value="([0-9a-f]+)"/', $b, $m); $tok = $m[1] ?? '';
    [$c, , $loc] = $http('req', 'log_approvals.php', ['action' => 'create', 'form_token' => $tok] + $form, ['plan.pdf', $PDF]);
    preg_match('/id=(\d+)/', $loc, $m); $id1 = (int)($m[1] ?? 0); $row = $id1 ? loa_get($conn, $id1) : null;
    ok($c === 302 && $row && $row['approval_no'] === 'LOG-0001' && loa_display_no($row['approval_no']) === 'LOG-001' && $row['status'] === 'PENDING', "S2 staff submits -> LOG-001 PENDING (HTTP $c, $loc)");
    ok($row && strpos((string)$row['file_path'], 'private_storage/log_approvals/') === 0 && is_file("$root/{$row['file_path']}"), 'S2 PDF stored under private_storage/log_approvals/');
    $iso('submit');
    ok($logSnap()[0] === 1 && $q('SELECT COUNT(*) FROM log_approvals') === 1, 'S2 LGT submit left log tables alone and LOG submit moved only log_approval_seq');
    // separate desks in the live feed (S1 module_counts)
    $f = $feed('log'); ok(($f['module_counts']['LOG_APPROVALS'] ?? 0) === 1 && !isset($f['module_counts']['CEO_APPROVALS']), 'S1 LOG module_counts = LOG_APPROVALS only', json_encode($f['module_counts']));
    $f = $feed('ceo'); ok(!isset($f['module_counts']['LOG_APPROVALS']) && !array_filter($f['items'], fn($i) => $i['module'] === 'LOG_APPROVALS'), 'S1 CEO has no LOG count or bell', json_encode($f['module_counts']));
    mysqli_query($conn, "INSERT INTO ceo_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,description,priority,status) VALUES ('CEO-9001',40,'User 40','u40@chk.test','MIS','OTHER','pending lgt','NORMAL','PENDING')");
    $lgtPend = (int)mysqli_insert_id($conn); mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no) VALUES ($lgtPend,'MIS',1)"); $base = $lgtSnap();
    $f = $feed('ceo'); ok(($f['module_counts']['CEO_APPROVALS'] ?? 0) >= 1 && !isset($f['module_counts']['LOG_APPROVALS']), 'S1 CEO module_counts = CEO_APPROVALS only', json_encode($f['module_counts']));
    $f = $feed('log'); ok(!array_filter($f['items'], fn($i) => $i['module'] === 'CEO_APPROVALS') && !isset($f['module_counts']['CEO_APPROVALS']), 'S1 LOG sees no LGT bell or count', json_encode($f['module_counts']));
    // decide + receivers
    $as('log'); $a = loa_actor();
    ok(rejected(fn() => loa_decide($conn, $a, $id1, 'APPROVE', '')) === 'Choose the priority before approving.', 'S2 approve without priority rejected');
    $as('req'); ok(rejected(fn() => loa_decide($conn, loa_actor(), $id1, 'APPROVE', '', 'HIGH')) === 'Only LOG can decide on requests.', 'S2 requester cannot decide');
    $as('log'); $e = rejected(fn() => loa_decide($conn, loa_actor(), $id1, 'APPROVE', 'Go ahead', 'high')); $row = loa_get($conn, $id1);
    ok($e === null && $row['status'] === 'APPROVED' && $row['priority'] === 'HIGH', 'S2 LOG approves with priority HIGH', (string)$e);
    $iso('approve');
    $f = $feed('bill'); ok(count(array_filter($f['items'], fn($i) => $i['module'] === 'LOG_APPROVALS' && $i['kind'] === 'LOG_ACT' && (int)$i['record_id'] === $id1 && $i['actionable'])) === 1, 'S2 receiver (Billing) gets one actionable LOG_ACT bell');
    $as('bill'); $e = rejected(fn() => loa_mark_done($conn, loa_actor(), $id1, 'done')); $row = loa_get($conn, $id1);
    ok($e === null && loa_completed($row), 'S2 receiver marks Done -> Completed', (string)$e);
    $iso('mark done');
    // return / resubmit / decline / cancel / reopen / revise
    $as('req'); $r2 = loa_create($conn, loa_actor(), $form, null); $r3 = loa_create($conn, loa_actor(), $form, null); $r4 = loa_create($conn, loa_actor(), $form, null);
    $as('log');
    ok(rejected(fn() => loa_decide($conn, loa_actor(), $r2, 'RETURN', '')) === 'Add a comment so the requester knows why.', 'S2 return without comment rejected');
    $e1 = rejected(fn() => loa_decide($conn, loa_actor(), $r2, 'RETURN', 'Please add details'));
    ok($e1 === null && loa_get($conn, $r2)['status'] === 'RETURNED', 'S2 LOG returns with comment', (string)$e1); $iso('return');
    $as('req'); $e = rejected(fn() => loa_resubmit($conn, loa_actor(), $r2, $form, null));
    ok($e === null && loa_get($conn, $r2)['status'] === 'PENDING', 'S2 requester resubmits RETURNED -> PENDING', (string)$e); $iso('resubmit');
    $as('log'); $e = rejected(fn() => loa_decide($conn, loa_actor(), $r3, 'DECLINE', 'Not now'));
    ok($e === null && loa_get($conn, $r3)['status'] === 'DECLINED', 'S2 LOG declines with comment', (string)$e); $iso('decline');
    $as('req'); $e = rejected(fn() => loa_cancel($conn, loa_actor(), $r4));
    ok($e === null && loa_get($conn, $r4)['status'] === 'CANCELLED', 'S2 requester cancels', (string)$e); $iso('cancel');
    $e = rejected(fn() => loa_reopen($conn, loa_actor(), $r4));
    ok($e === null && loa_get($conn, $r4)['status'] === 'PENDING', 'S2 requester reopens', (string)$e); $iso('reopen');
    $as('log'); loa_decide($conn, loa_actor(), $r4, 'APPROVE', '', 'NORMAL');
    $as('req'); $e = rejected(fn() => loa_revise($conn, loa_actor(), $r4, 'Change the amount'));
    ok($e === null && loa_get($conn, $r4)['status'] === 'RETURNED', 'S2 requester revises an APPROVED request -> RETURNED', (string)$e); $iso('revise');
    // file endpoint: IDOR + path guard
    [$c, $b] = $http('bill', "log_approval_file.php?id=$id1"); ok($c === 200 && str_starts_with($b, '%PDF'), "S2 receiver reads the attachment (HTTP $c)");
    [$c] = $http('oth', "log_approval_file.php?id=$id1"); ok($c === 403, "S2 unrelated user -> 403 (HTTP $c)");
    [$c] = $http('ceo', "log_approval_file.php?id=$id1"); ok($c === 403, "S2 CEO -> 403 (HTTP $c)");
    [$c] = $http('req', 'log_approval_file.php?id=999999'); ok($c === 404, "S2 missing id -> 404 (HTTP $c)");
    $keep = $row['file_path']; mysqli_query($conn, "UPDATE log_approvals SET file_path='private_storage/ceo_approvals/x.pdf' WHERE id=$id1");
    [$c] = $http('req', "log_approval_file.php?id=$id1"); ok($c === 404, "S2 ceo_approvals/ path never served (HTTP $c)");
    mysqli_query($conn, "UPDATE log_approvals SET file_path='" . $esc($keep) . "' WHERE id=$id1");
    // bulk delete: real Admin only, reset only when empty, files removed
    $as('req'); ok(rejected(fn() => loa_bulk_delete($conn, [$id1], 'DELETE', true)) === 'Only the System Admin can delete requests.', 'S2 staff cannot bulk delete');
    $as('log'); ok(rejected(fn() => loa_bulk_delete($conn, [$id1], 'DELETE', true)) === 'Only the System Admin can delete requests.', 'S2 LOG approver cannot bulk delete');
    $as('adx'); ok(rejected(fn() => loa_bulk_delete($conn, [$id1], 'delete', true)) === 'Type DELETE to confirm.', 'S2 Admin needs the DELETE confirmation');
    $res = loa_bulk_delete($conn, [$id1], 'DELETE', true);
    ok($res['count'] === 1 && $res['reset'] === false && !is_file("$root/$keep") && $q('SELECT last_no FROM log_approval_seq WHERE id=1') > 0 && $q("SELECT COUNT(*) FROM log_approval_logs WHERE approval_id=$id1") === 0, 'S2 Admin deletes one (involved + logs + file), no reset while rows remain');
    $left = array_column(ap_rows($conn, 'SELECT id FROM log_approvals'), 'id');
    $res = loa_bulk_delete($conn, $left, 'DELETE', true);
    ok($res['reset'] === true && $logSnap() === [0, 0, 0, 0], 'S2 deleting the rest resets numbering to LOG-001', json_encode($logSnap())); $iso('bulk delete');

    /* ================= Scenario 3: Accounting + text leak ================= */
    echo "== Scenario 3: Accounting + text leak ==\n";
    $tk = function ($no, $amount) use ($conn) {
        mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name) VALUES ('$no','IN_REVIEW','Acme Supplies','$amount','Display cases',NULL,'CC-1','STOCK MANAGEMENT',40,'u40@chk.test','User 40')");
        return (int)mysqli_insert_id($conn);
    };
    $tickets = [];
    foreach (['1000.00', '250000.00'] as $i => $amt) {
        $t = $tk("ACC-T-100$i", $amt); $as('tc'); $no = null;
        $e = rejected(function () use (&$no, $conn, $t) { $no = ap_send_log($conn, ap_actor(), $t); });
        $T = ap_get($conn, $t); $lr = (int)$T['log_approval_id']; $lrow = $lr ? loa_get($conn, $lr) : null;
        ok($e === null && preg_match('/^LOG-\d{3}$/', (string)$no) && $T['status'] === 'FOR_LOG' && $lrow && $lrow['status'] === 'PENDING' && $lrow['budget_amount'] === $amt && (int)$T['ceo_approval_id'] === 0, "S3 Send to LOG PHP $amt -> FOR_LOG + PENDING LOG row $no", (string)$e);
        $tickets[$t] = $lr;
    }
    $lgtBefore = $lgtSnap();
    foreach ($tickets as $t => $lr) {
        $as('log'); $e = rejected(fn() => loa_decide($conn, loa_actor(), $lr, 'APPROVE', 'ok', 'HIGH'));
        ok($e === null && ap_get($conn, $t)['status'] === 'APPROVED' && $q("SELECT COUNT(*) FROM log_approval_involved WHERE approval_id=$lr AND status='OPEN'") === 0, "S3 LOG approve -> ticket $t APPROVED, involved rows DONE", (string)$e);
    }
    $t50 = $tk('ACC-T-1050', '50000.00'); $as('tc');
    ok(rejected(fn() => ap_transition($conn, ap_actor(), $t50, 'APPROVE')) === 'This request needs LGT approval first.', 'S3 PHP 50,000 still needs LGT approval');
    $logBefore = $logSnap(); $lgtNo = null;
    $e = rejected(function () use (&$lgtNo, $conn, $t50) { $lgtNo = ap_send_lgt($conn, ap_actor(), $t50); }); $T = ap_get($conn, $t50);
    ok($e === null && preg_match('/^LGT-\d{3}$/', (string)$lgtNo) && $T['status'] === 'FOR_LGT' && (int)$T['log_approval_id'] === 0 && $logSnap() === $logBefore, 'S3 PHP 50,000 routes to LGT only: log_approval_id stays NULL, no LOG row', (string)$e);
    // treasury: approved LOG request with budget + Accounting receiver; release shows only under LOG; paid -> Complete
    $as('req'); $idT = loa_create($conn, loa_actor(), ['has_budget' => '1', 'budget_amount' => '1000', 'involved_2' => ['ACCOUNTING']] + $form, null);
    $as('log'); loa_decide($conn, loa_actor(), $idT, 'APPROVE', '', 'NORMAL');
    $as('acc'); $e = rejected(fn() => loa_add_release($conn, loa_actor(), $idT, '1000')); $rel = ap_rows($conn, 'SELECT * FROM acc_payment_releases WHERE log_approval_id=?', 'i', $idT)[0] ?? [];
    ok($e === null && $rel && $rel['ceo_approval_id'] === null, 'S3 Accounting sends a LOG release (log_approval_id set, no LGT id)', (string)$e);
    $ap = ap_actor();
    ok(in_array($idT, array_column(loa_treasury_list($conn, $ap), 'id')) && !in_array($idT, array_column(ca_treasury_list($conn, $ap), 'id')), 'S3 release shows only in LOG requests, not in LGT requests');
    $as('cash'); $e = null; $res = null;
    $e = rejected(function () use (&$res, $conn, $rel) { $res = loa_release_paid($conn, ap_actor(), $rel['id'], 'NS-LOG-1'); });
    ok($e === null && $res === 'DONE' && loa_completed(loa_get($conn, $idT)), 'S3 mark paid -> LOG request Complete', (string)$e);
    [$c, $b] = $http('req', "log_approvals.php?mode=view&id=$idT"); ok($c === 200 && strpos($b, 'Completed') !== false, "S3 requester view shows Completed (HTTP $c)");

    // text leak: LOG pages never say LGT, LGT pages never say LOG (main content only; sidebar and asset/class names excluded)
    $idV = $tickets ? array_values($tickets)[0] : $idT; $leak = [];
    $pages = [['req', 'log_approvals.php?mode=new'], ['req', 'log_approvals.php?mode=my'], ['req', 'log_approvals.php?mode=involved'], ['req', 'log_approvals.php?mode=approved'], ['req', 'log_approvals.php?mode=dashboard'],
        ['req', "log_approvals.php?mode=view&id=$idT"], ['acc', "log_approvals.php?mode=view&id=$idT"], ['log', 'log_approvals.php?mode=queue&status='], ['log', "log_approvals.php?mode=view&id=$idV"],
        ['req', "log_approval_form.php?id=$idT"], ['req', "log_approved_forms.php?ids=$idT&layout=separate"]];
    foreach ($pages as [$w, $path]) {
        [$c, $b] = $http($w, $path); $m = $main($b);
        $hit = preg_match_all('/.{0,40}\bLGT\b.{0,40}/s', $m, $mm) ? trim(preg_replace('/\s+/', ' ', $mm[0][0])) : '';
        ok($c === 200 && $hit === '' && strpos($m, 'LOG') !== false, "S3 leak: $w $path has no \\bLGT\\b (HTTP $c)", $hit);
    }
    $idLg = $idL; $as('ceo');
    $pages = [['req', 'ceo_approvals.php?mode=new'], ['req', 'ceo_approvals.php?mode=my'], ['req', 'ceo_approvals.php?mode=involved'], ['req', 'ceo_approvals.php?mode=approved'], ['req', 'ceo_approvals.php?mode=dashboard'],
        ['ceo', 'ceo_approvals.php?mode=queue&status='], ['ceo', "ceo_approvals.php?mode=view&id=$idLg"], ['req', "ceo_approval_form.php?id=$idLg"], ['req', "ceo_approved_forms.php?ids=$idLg&layout=separate"]];
    foreach ($pages as [$w, $path]) {
        [$c, $b] = $http($w, $path); $m = $main($b);
        $hit = preg_match_all('/.{0,40}\bLOG\b.{0,40}/s', $m, $mm) ? trim(preg_replace('/\s+/', ' ', $mm[0][0])) : '';
        ok($c === 200 && $hit === '', "S3 leak: $w $path has no \\bLOG\\b (HTTP $c)", $hit);
    }
    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response', implode(' || ', array_slice($phpErr, 0, 3)));
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    foreach (array_diff(files_under($store), $filesBefore) as $f) @unlink($f);
    foreach ($mkdirs as $d) @rmdir($d);
    foreach ($U as $u) @unlink("$tmp/sess_chkhttp" . md5(json_encode($u)));
    usleep(500000);
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = trim((string)shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\""));
    echo "\nCLEANUP: fixture DB " . ($left === '' ? 'dropped' : 'STILL EXISTS') . "\n";
    echo "RESULT: $pass passed, $fail failed\n";
}
