<?php
/* V2.1019 parent-departments check (CLI only). Same harness as check.php: private php -S on a schema-only fixture DB, fake sessions via
   charges-billing-flow/http_prepend.php, CSRF 'testcsrf'. Everything goes through real HTTP POST/GET; DB is read only to assert.
   Fixture DB is dropped and the server killed at the end. No files, no screenshots. GAP lines = behavior findings, not counted as FAIL. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8133;
$db = 'ordesk_chk_lgtp_' . bin2hex(random_bytes(4));
$pass = 0; $fail = 0; $proc = null; $created = false; $phpErr = []; $gaps = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
function gap($m) { global $gaps; $gaps[] = $m; echo "GAP   $m\n"; }
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_report(MYSQLI_REPORT_OFF); // the fixture is cloned from a local DB that already has some of these columns
    foreach (['V2_949_accounting_payment_tickets', 'V2_954_accounting_supplier_notice', 'V2_970_ceo_approvals', 'V2_979_ceo_budget_amount', 'V2_1005_ceo_request_type', 'V2_1007_accounting_payment_lgt', 'V2_1017_lgt_treasury', 'V2_1018_lgt_direct_treasury'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    $spec = ['req' => [1, 'STAFF', 'STOCK MANAGEMENT'], 'acc' => [2, 'STAFF', 'ACCOUNTING'], 'ceo' => [4, 'CEO', 'CEO'], 'mp' => [50, 'STAFF', 'MANPOWER PLANNING'], 'im' => [51, 'STAFF', 'INVENTORY MANAGEMENT'], 'imsub' => [52, 'STAFF', 'INVENTORY MANAGEMENT'], 'fin' => [53, 'STAFF', 'FINANCE']];
    $U = [];
    foreach ($spec as $k => [$id, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','u$id@chk.test','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@chk.test", 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    /* ---- helpers ---- */
    $http = function ($who, $path, $post = null, $csrf = true) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($csrf ? $post + ['csrf_token' => 'testcsrf'] : $post); }
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        return [$code, $res];
    };
    $q = function ($sql) use ($conn) { $r = mysqli_query($conn, $sql); return $r ? mysqli_fetch_assoc($r) : null; };
    $n = fn($sql) => (int)($q($sql)['n'] ?? 0);
    $has = fn($b, $s) => strpos($b, $s) !== false;
    $view = fn($who, $ca) => $http($who, "ceo_approvals.php?mode=view&id=$ca")[1];
    $vp = fn($ca) => "ceo_approvals.php?mode=view&id=$ca";
    /** POST then GET $view as the same user; returns code, flash type (ok|err), flash text, body. */
    $act = function ($who, $path, $post, $viewPath, $csrf = true) use ($http) {
        $http($who, $viewPath); // consume any stale flash first so the one read below belongs to this POST
        [$c] = $http($who, $path, $post, $csrf);
        [, $b] = $http($who, $viewPath);
        $f = preg_match('#<div class="ap-alert ap-(ok|err)"[^>]*>(.*?)</div>#s', $b, $m) ? [$m[1], html_entity_decode(trim(strip_tags($m[2])), ENT_QUOTES)] : ['', ''];
        return ['c' => $c, 't' => $f[0], 'm' => $f[1], 'b' => $b];
    };
    $refused = fn($r, $s = '') => $r['t'] === 'err' && ($s === '' || stripos($r['m'], $s) !== false);
    $tok = function ($who, $path) use ($http) { [, $b] = $http($who, $path); return preg_match('/name="form_token" value="([0-9a-f]+)"/', $b, $m) ? $m[1] : ''; };
    $create = function ($who, $over = []) use ($http, $tok, $q) {
        $before = (int)$q("SELECT COALESCE(MAX(id),0) m FROM ceo_approvals")['m'];
        $f = ['action' => 'create', 'description' => 'Pay supplier for display cases.', 'request_type' => 'PO_APPROVAL', 'payee' => 'Dell Philippines', 'date_needed' => date('Y-m-d', strtotime('+3 days')),
              'involved_1' => ['MIS'], 'involved_2' => ['ACCOUNTING', 'CASH MANAGEMENT'], 'has_budget' => '1', 'budget_amount' => '80,000', 'form_token' => $tok($who, 'ceo_approvals.php?mode=new')];
        $http($who, 'ceo_approvals.php', $over + $f);
        $after = (int)$q("SELECT COALESCE(MAX(id),0) m FROM ceo_approvals")['m'];
        return $after > $before ? $after : 0;
    };
    $approve = fn($ca, $p = 'NORMAL') => $http('ceo', 'ceo_approvals.php', ['action' => 'decide', 'approval_id' => $ca, 'decision' => 'APPROVE', 'comment' => '', 'priority' => $p]);
    $accSend = fn($ca, $amt, $who = 'acc') => $act($who, 'ceo_approvals.php', ['action' => 'acc_send', 'approval_id' => $ca, 'amount' => $amt], $vp($ca));
    $pay = fn($rid, $ref, $who = 'cash') => $act($who, 'accounting_payments.php', ['action' => 'ca_release_paid', 'release_id' => $rid, 'release_ref' => $ref], 'accounting_payments.php?mode=treasury');
    $relN = fn($ca) => $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE ceo_approval_id=$ca");
    $relIds = function ($ca) use ($conn) { $o = []; $r = mysqli_query($conn, "SELECT id FROM acc_payment_releases WHERE ceo_approval_id=$ca ORDER BY release_no"); while ($x = mysqli_fetch_assoc($r)) $o[] = (int)$x['id']; return $o; };
    $accRow = fn($ca, $dept = 'ACCOUNTING') => $q("SELECT status,done_note FROM ceo_approval_involved WHERE approval_id=$ca AND department='$dept' AND sort_no>=2");
    $lgtNo = fn($ca) => 'LGT-' . str_pad((string)(int)preg_replace('/\D/', '', (string)$q("SELECT approval_no a FROM ceo_approvals WHERE id=$ca")['a']), 3, '0', STR_PAD_LEFT);
    $bell = function ($who) use ($http) {
        [$c, $b] = $http($who, 'live_notifications.php');
        $j = json_decode($b, true);
        $it = is_array($j) ? array_values($j['snapshot']['items'] ?? []) : [];
        return ['c' => $c, 'ok' => is_array($j) && !empty($j['ok']), 'items' => $it, 'k' => array_count_values(array_column($it, 'kind')), 'raw' => $b];
    };
    $badge = fn($b) => preg_match('#Cash Management(?:</span>)?<span class="nav-badge">(\d+)</span>#', $b, $m) ? (int)$m[1] : 0;
    $sent = fn() => $n("SELECT COUNT(*) n FROM acc_payment_releases WHERE status='SENT'");
    $ticketRow = "(ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name,supplier_email) VALUES";

    $sel = fn($b, $id) => preg_match('#<div class="cea-panel" id="' . $id . '".*?data-rcv-done#s', $b, $m) ? $m[0] : '';
    $reqOf = fn($ca) => $q("SELECT requester_id,requester_department,requester_group FROM ceo_approvals WHERE id=$ca");

    echo "== Scenario 1: MP submitter, Requesting = INVENTORY MANAGEMENT, Receiving = ACCOUNTING; pickers + validation ==\n";
    [$c, $b] = $http('mp', 'ceo_approvals.php?mode=new');
    $s1 = $sel($b, 'cea-panel-requesting'); $s2 = $sel($b, 'cea-panel-receiving');
    $heads = ['FINANCE', 'MANPOWER PLANNING', 'CREATIVES AND MARKETING', 'INVENTORY MANAGEMENT', 'HR', 'RETAIL'];
    $miss = array_filter($heads, fn($h) => substr_count($s1, 'value="' . $h . '"') !== 1);
    ok($c === 200 && $s1 !== '' && !$miss, 'Requesting picker has each parent head exactly once' . ($miss ? ' (bad: ' . implode(',', $miss) . ')' : ''));
    ok(!$has($s1, '(whole department)') && $has($s1, 'value="FINANCE"'), 'head options plain, no "(whole department)" suffix');
    ok($has($s1, 'value="STOCK MANAGEMENT"') && !$has($s1, 'value="EXECUTIVE"') && !$has($s1, 'value="ADMIN"'), 'Requesting: Stock Control kept, no EXECUTIVE/ADMIN');
    $bad = array_filter(['FINANCE', 'MANPOWER PLANNING', 'CREATIVES AND MARKETING', 'INVENTORY MANAGEMENT'], fn($h) => $has($s2, 'value="' . $h . '"'));
    ok($s2 !== '' && !$bad && $has($s2, 'value="ACCOUNTING"') && $has($s2, 'value="MIS"'), 'Receiving picker stays sections only' . ($bad ? ' (leaked: ' . implode(',', $bad) . ')' : ''));
    $A = $create('mp', ['involved_1' => ['INVENTORY MANAGEMENT'], 'involved_2' => ['ACCOUNTING']]);
    ok($A > 0, 'create A: Requesting INVENTORY MANAGEMENT accepted');
    $r = $reqOf($A);
    ok((int)$r['requester_id'] === 50 && $r['requester_department'] === 'MANPOWER PLANNING' && $r['requester_group'] === 'MANPOWER PLANNING', "A stored under submitter (id 50, dept MANPOWER PLANNING, group $r[requester_group])");
    ok($n("SELECT COUNT(*) n FROM ceo_approval_involved WHERE approval_id=$A AND sort_no<=1 AND department='INVENTORY MANAGEMENT'") === 1, 'A involved row sort_no<=1 = INVENTORY MANAGEMENT');
    ok($has($http('mp', 'ceo_approvals.php?mode=my')[1], $lgtNo($A)), 'submitter lists A under My Requests');
    ok($create('mp', ['involved_2' => ['FINANCE']]) === 0, 'Receiving = FINANCE is rejected (no row created)');
    ok($create('mp', ['involved_2' => ['MANPOWER PLANNING']]) === 0 && $create('mp', ['involved_1' => ['FINANCE'], 'involved_2' => ['FINANCE']]) === 0, 'parent head as Receiving / same head both sides rejected');
    $F = $create('mp', ['involved_1' => ['FINANCE'], 'involved_2' => ['ACCOUNTING']]);
    ok($F > 0, 'Requesting FINANCE head accepted');
    ok($create('mp', ['involved_1' => ['CREATIVES AND MARKETING'], 'involved_2' => ['ACCOUNTING']]) > 0, 'Requesting CREATIVES AND MARKETING manager head accepted (2026-12-15)');
    ok($create('mp', ['involved_1' => ['FINANCE'], 'involved_2' => ['CREATIVES / MARKETING', 'MARKETING', 'CREATIVE MARKETING / ONLINE']]) > 0, 'Receiving Creatives + Marketing + Online accepted');
    ok($create('mp', ['involved_1' => ['FINANCE'], 'involved_2' => ['ONLINE AND MARKETING']]) === 0 && $create('mp', ['involved_1' => ['ONLINE AND MARKETING'], 'involved_2' => ['ACCOUNTING']]) === 0 && $create('mp', ['involved_1' => ['FINANCE'], 'involved_2' => ['CREATIVES AND MARKETING']]) === 0, 'old ONLINE AND MARKETING head + group head as Receiving rejected');

    echo "== Scenario 2: submitter moved to another department keeps A; Requesting-dept user gets nothing ==\n";
    $approve($A);
    ok($q("SELECT status FROM ceo_approvals WHERE id=$A")['status'] === 'APPROVED', 'CEO approved A');
    $B = $create('mp', ['involved_1' => ['INVENTORY MANAGEMENT'], 'involved_2' => ['ACCOUNTING']]);
    $U['mp']['department'] = 'HR'; // submitter changes department after submitting
    [$c, $b] = $http('mp', $vp($A));
    ok($c === 200 && $has($b, $lgtNo($A)) && $has($b, 'Pay supplier for display cases'), 'moved submitter still views A');
    ok($has($http('mp', 'ceo_approvals.php?mode=my')[1], $lgtNo($A)), 'moved submitter still lists A');
    $r = $act('mp', 'ceo_approvals.php', ['action' => 'cancel', 'approval_id' => $B], $vp($B));
    ok($q("SELECT status FROM ceo_approvals WHERE id=$B")['status'] === 'CANCELLED', 'moved submitter can cancel own pending B (requester_id rule)' . ($r['m'] ? " [$r[m]]" : ''));
    [$c, $b] = $http('im', $vp($A));
    ok(!$has($b, 'Pay supplier for display cases') && !$has($b, $lgtNo($A)), 'IM-dept user (picked Requesting, not submitter) cannot view APPROVED A');
    ok(!$has($http('im', 'ceo_approvals.php?mode=my')[1], $lgtNo($A)), 'IM-dept user does not list A');
    ok($has($http('acc', $vp($A))[1], 'Pay supplier for display cases'), 'receiver ACCOUNTING still views A');
    ok(!$has($http('fin', $vp($A))[1], 'Pay supplier for display cases'), 'FINANCE-dept user (not a receiver) does not see A');
    $U['mp']['department'] = 'MANPOWER PLANNING';

    echo "== Scenario 3: queue group for Stock Control and IM submitters ==\n";
    $S = $create('req', ['involved_1' => ['STOCK MANAGEMENT'], 'involved_2' => ['ACCOUNTING']]);
    $I = $create('imsub', ['involved_1' => ['INVENTORY MANAGEMENT'], 'involved_2' => ['ACCOUNTING']]);
    ok($S > 0 && $reqOf($S)['requester_group'] === 'STOCK MANAGEMENT', 'Stock Control submitter: requester_group STOCK MANAGEMENT');
    ok($I > 0 && $reqOf($I)['requester_group'] === 'STOCK MANAGEMENT' && $reqOf($I)['requester_department'] === 'INVENTORY MANAGEMENT', 'IM-dept submitter: requester_group STOCK MANAGEMENT (no IM tab)');
    $qb = $http('ceo', 'ceo_approvals.php?mode=queue&status=PENDING&group=STOCK+MANAGEMENT')[1];
    ok($has($qb, $lgtNo($S)) && $has($qb, $lgtNo($I)), 'CEO Stock tab lists both Stock Control and IM rows');
    ok($has($http('imsub', 'ceo_approvals.php?mode=my')[1], $lgtNo($I)), 'IM submitter lists own row');
    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response' . ($phpErr ? ': ' . implode(' || ', array_slice($phpErr, 0, 3)) : ''));
    echo "\nRESULT: $pass passed, $fail failed, " . count($gaps) . " behavior gaps\n";
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\"");
    echo trim((string)$left) === '' ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n";
}
