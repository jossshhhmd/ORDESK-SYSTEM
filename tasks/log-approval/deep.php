<?php
/* LOG Approval DEEP test (John 2026-12-16): outside-the-box user abuse. Same fixture approach as check.php, port 8148, own fixture DB dropped in finally. CLI only. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8148;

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
$db = 'ordesk_deep_log_' . bin2hex(random_bytes(4));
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

    function info($l, $d = '') { echo "INFO  $l" . ($d !== '' ? "  -> $d" : '') . "\n"; }
    $post = fn($who, array $f, $file = null) => $http($who, 'log_approvals.php', $f, $file);
    $newTok = function ($who) use ($http) { [, $b] = $http($who, 'log_approvals.php?mode=new'); return preg_match('/name="form_token" value="([0-9a-f]+)"/', $b, $m) ? $m[1] : ''; };
    $st = fn($id) => (string)(loa_get($conn, $id)['status'] ?? 'MISSING');
    $nLogs = fn($id) => $q("SELECT COUNT(*) FROM log_approval_logs WHERE approval_id=" . (int)$id);
    $nReq = fn() => $q('SELECT COUNT(*) FROM log_approvals');
    $mk = function ($who = 'req', array $over = []) use ($post, $newTok, $form) { // create through the real HTTP path, return id
        [, , $loc] = $post($who, ['action' => 'create', 'form_token' => $newTok($who)] + $over + $form);
        return preg_match('/id=(\d+)/', $loc, $m) ? (int)$m[1] : 0;
    };
    $raw = function ($who, $path) use (&$U, $port) { // headers + body, anonymous when $who === null
        $h = $who === null ? '' : "X-Test-User: " . json_encode($U[$who]) . "\r\n";
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'header' => $h, 'timeout' => 30]]));
        return [$http_response_header ?? [], $res];
    };

    /* ===== D1: direct POST permission matrix (hand-crafted requests, not the buttons) ===== */
    echo "== D1: direct POST permission matrix ==\n";
    $decoy = $mk('req'); $R = $mk('req'); ok($R > 1 && $st($R) === 'PENDING', 'D1 fixture request PENDING', "id=$R");
    $before = [$st($R), $nLogs($R)];
    foreach (['oth', 'bill', 'ceo', 'cash', 'acc', 'tc', 'req'] as $w) $post($w, ['action' => 'decide', 'approval_id' => $R, 'decision' => 'APPROVE', 'priority' => 'HIGH', 'comment' => 'x']);
    ok([$st($R), $nLogs($R)] === $before, 'D1 non-LOG users POSTing decide (staff, receiver, CEO, cash, accounting, TC, requester) change nothing');
    foreach (['revise', 'cancel', 'reopen'] as $act) foreach (['log', 'oth', 'ceo'] as $w) $post($w, ['action' => $act, 'approval_id' => $R, 'reason' => 'hack attempt']);
    $post('oth', ['action' => 'resubmit', 'approval_id' => $R, 'form_token' => $newTok('oth')] + $form);
    $post('log', ['action' => 'resubmit', 'approval_id' => $R, 'form_token' => $newTok('req')] + $form);
    ok([$st($R), $nLogs($R)] === $before, 'D1 cancel/revise/reopen/resubmit by LOG, an unrelated user or CEO change nothing');
    $post('oth', ['action' => 'done', 'approval_id' => $R, 'note' => 'x']); $post('bill', ['action' => 'done', 'approval_id' => $R, 'note' => 'x']);
    ok([$st($R), $nLogs($R)] === $before, 'D1 Done on a PENDING request (even by the receiver) changes nothing');
    foreach (['0', '-1', 'abc', "1 OR 1=1", "1'; DROP TABLE log_approvals;--", '99999999999999999999', '1.9', '', '0x1'] as $badId) $post('log', ['action' => 'decide', 'approval_id' => $badId, 'decision' => 'APPROVE', 'priority' => 'HIGH']);
    ok([$st($R), $nLogs($R)] === $before && $nReq() >= 1, 'D1 LOG decide with 9 tampered approval ids (0,-1,text,SQL,huge,float) hits nothing and drops no table');
    foreach ([['EXECUTE', 'HIGH'], ['APPROVE', 'ULTRA'], ['APPROVE', ''], ['APPROVE', 'high; DROP'], ['RETURN', ''], ['DECLINE', 'x'], ['', '']] as [$d, $pr]) $post('log', ['action' => 'decide', 'approval_id' => $R, 'decision' => $d, 'priority' => $pr, 'comment' => '']);
    ok($st($R) === 'PENDING', 'D1 invalid decision / priority / missing comment never decides the request', $st($R));
    $arr = $post('log', ['action' => 'decide', 'approval_id' => $R, 'decision' => ['APPROVE'], 'priority' => ['HIGH'], 'comment' => ['a']]);
    $post('log', ['action' => 'decide', 'approval_id' => [$R, 5], 'decision' => 'APPROVE', 'priority' => 'HIGH']);
    ok($st($R) === 'PENDING' && $arr[0] < 500, 'D1 array-typed decision/priority/comment/approval_id never approves and never crashes', "HTTP {$arr[0]}");
    $post('log', ['action' => 'decide', 'approval_id' => $R, 'decision' => 'approve', 'priority' => ' high ', 'comment' => 'ok']);
    ok($st($R) === 'APPROVED', 'D1 LOG approves through the page (lowercase/space-padded values are normalised)');
    $n = $nLogs($R);
    $post('log', ['action' => 'decide', 'approval_id' => $R, 'decision' => 'DECLINE', 'comment' => 'changed my mind']); $post('log', ['action' => 'decide', 'approval_id' => $R, 'decision' => 'APPROVE', 'priority' => 'URGENT']);
    ok($st($R) === 'APPROVED' && $nLogs($R) === $n, 'D1 a decided request cannot be decided again (decline-after-approve, double approve)');
    $post('req', ['action' => 'cancel', 'approval_id' => $R]); $post('req', ['action' => 'reopen', 'approval_id' => $R]);
    ok($st($R) === 'APPROVED', 'D1 requester cannot cancel/reopen an APPROVED request');
    $post('req', ['action' => 'resubmit', 'approval_id' => $R, 'form_token' => $newTok('req'), 'description' => 'sneaky edit after approval'] + $form);
    ok($st($R) === 'APPROVED' && strpos((string)loa_get($conn, $R)['description'], 'sneaky') === false, 'D1 requester cannot edit/resubmit after approval (needs Revise)');
    $post('oth', ['action' => 'done', 'approval_id' => $R, 'note' => 'x']); $post('req', ['action' => 'done', 'approval_id' => $R, 'note' => 'x']);
    ok($q("SELECT COUNT(*) FROM log_approval_involved WHERE approval_id=$R AND status='DONE'") === 0, 'D1 unrelated user and requester cannot mark the receiver Done');
    $post('bill', ['action' => 'done', 'approval_id' => $R, 'note' => str_repeat('n', 501)]);
    ok($q("SELECT COUNT(*) FROM log_approval_involved WHERE approval_id=$R AND status='DONE'") === 0, 'D1 Done note over 500 chars rejected');
    $post('bill', ['action' => 'done', 'approval_id' => $R, 'note' => 'ok']); $n = $nLogs($R); $post('bill', ['action' => 'done', 'approval_id' => $R, 'note' => 'again']);
    ok($nLogs($R) === $n && loa_completed(loa_get($conn, $R)), 'D1 receiver Done twice = one log entry, request Completed');
    $post('req', ['action' => 'revise', 'approval_id' => $R, 'reason' => 'too late']);
    info('D1 Revise after the only receiver already finished', $st($R));

    /* ===== D2: create-form fuzz (nothing invalid may create a row) ===== */
    echo "== D2: create fuzz ==\n";
    $n0 = $nReq(); $cases = [
        'empty description' => ['description' => ''], 'whitespace description' => ['description' => "   \n\t "], '5001 chars' => ['description' => str_repeat('a', 5001)],
        'bad type' => ['request_type' => 'XX'], 'OTHER no text' => ['request_type' => 'OTHER'], 'OTHER 2 chars' => ['request_type' => 'OTHER', 'request_type_other' => 'ab'], 'payee 1 char' => ['payee' => 'x'], 'payee 181' => ['payee' => str_repeat('p', 181)],
        'past date' => ['date_needed' => date('Y-m-d', strtotime('-1 day'))], 'feb 30' => ['date_needed' => '2027-02-30'], 'text date' => ['date_needed' => 'tomorrow'], 'no date' => ['date_needed' => ''],
        'no requesting dept' => ['involved_1' => ''], '6 requesting' => ['involved_1' => ['MIS', 'HR', 'BILLING', 'AUDIT', 'ACCOUNTING', 'OFAR']], 'fake dept' => ['involved_1' => 'HACKERS'], 'fake receiver' => ['involved_2' => ['HACKERS']],
        'same req+recv' => ['involved_1' => 'BILLING', 'involved_2' => ['BILLING']], 'neg budget' => ['has_budget' => 1, 'budget_amount' => '-5'], 'text budget' => ['has_budget' => 1, 'budget_amount' => 'abc'], 'zero budget' => ['has_budget' => 1, 'budget_amount' => '0'],
        'sci budget' => ['has_budget' => 1, 'budget_amount' => '1e9'], '10-digit budget' => ['has_budget' => 1, 'budget_amount' => '9999999999'], '3 decimals' => ['has_budget' => 1, 'budget_amount' => '1000.555'], 'blank budget' => ['has_budget' => 1, 'budget_amount' => ''],
        'array description' => ['description' => ['a', 'b']], 'array type' => ['request_type' => ['PO_APPROVAL']], 'array payee' => ['payee' => ['x', 'y']], 'array date' => ['date_needed' => ['2030-01-01']],
    ];
    foreach ($cases as $over) $post('req', ['action' => 'create', 'form_token' => $newTok('req')] + $over + $form);
    ok($nReq() === $n0, 'D2 ' . count($cases) . ' invalid create payloads created ZERO rows', ($nReq() - $n0) . ' rows leaked');
    $post('req', ['action' => 'create', 'form_token' => ''] + $form); $post('req', ['action' => 'create'] + $form); $post('req', ['action' => 'create', 'form_token' => 'zzzz'] + $form);
    info('D2 create with empty / missing / forged form_token created rows', (string)($nReq() - $n0));
    $tk1 = $newTok('req'); $post('req', ['action' => 'create', 'form_token' => $tk1] + $form); $n1 = $nReq(); $post('req', ['action' => 'create', 'form_token' => $tk1] + $form); $post('req', ['action' => 'create', 'form_token' => $tk1] + $form);
    ok($nReq() === $n1, 'D2 double/triple click with the same form_token creates one request only');
    $post('adx', ['action' => 'create', 'form_token' => $newTok('adx')] + $form); $post('log', ['action' => 'create', 'form_token' => $newTok('log')] + $form); $post('ceo', ['action' => 'create', 'form_token' => $newTok('ceo')] + $form);
    ok($q("SELECT COUNT(*) FROM log_approvals WHERE requester_id IN (31,60,4)") === 0, 'D2 Admin / LOG approver / CEO cannot file LOG requests by hand-crafted POST');

    /* ===== D3: XSS / SQL payloads stored then rendered everywhere ===== */
    echo "== D3: hostile text stored and rendered ==\n";
    $xs = '<script>alert(1)</script>"><img src=x onerror=alert(2)>\'; DROP TABLE log_approvals;-- {{7*7}} ${7*7} 😀 Ñandú 日本語 \\ %s %d';
    $X = $mk('req', ['description' => $xs, 'payee' => $xs, 'request_type' => 'OTHER', 'request_type_other' => '<b>xss</b>']);
    ok($X > 0 && loa_get($conn, $X)['description'] === $xs, 'D3 hostile text stored verbatim (prepared statements, unicode/emoji intact)', "id=$X");
    $post('log', ['action' => 'decide', 'approval_id' => $X, 'decision' => 'RETURN', 'comment' => $xs]); $post('req', ['action' => 'resubmit', 'approval_id' => $X, 'form_token' => $newTok('req'), 'description' => $xs] + $form);
    $post('log', ['action' => 'decide', 'approval_id' => $X, 'decision' => 'APPROVE', 'priority' => 'HIGH', 'comment' => $xs]); $post('bill', ['action' => 'done', 'approval_id' => $X, 'note' => $xs]);
    $hit = [];
    foreach ([['req', "log_approvals.php?mode=view&id=$X"], ['log', "log_approvals.php?mode=view&id=$X"], ['log', 'log_approvals.php?mode=queue&status='], ['req', 'log_approvals.php?mode=my'], ['bill', 'log_approvals.php?mode=involved'], ['req', 'log_approvals.php?mode=approved'], ['req', 'log_approvals.php?mode=dashboard'],
        ['req', "log_approval_form.php?id=$X"], ['req', "log_approved_forms.php?ids=$X&layout=separate"], ['adx', "log_approvals.php?mode=view&id=$X"], ['req', 'log_approvals.php?mode=new']] as [$w, $p]) {
        [$c, $b] = $http($w, $p);
        if ($c !== 200 || strpos($b, '<script>alert(1)') !== false || strpos($b, '<img src=x') !== false || strpos($b, '<b>xss</b>') !== false) $hit[] = "$w $p ($c)";
    }
    ok(!$hit, 'D3 no raw <script>/<img onerror>/<b> from user text in any of 11 pages (all escaped)', implode(' | ', $hit));
    ok($q("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='log_approvals'") === 1, 'D3 SQL payload did not drop the table');
    $js = file_get_contents("$root/assets/ordesk-live-notifications.js"); info('D3 live-notifications.js builds item text with innerHTML', preg_match('/innerHTML[^;\n]*(title|body|message|text)/i', $js) ? 'YES - review' : 'no match');
    $gets = ['status' => ["' OR 1=1 --", 'APPROVED', '<script>', str_repeat('x', 3000)], 'q' => ["' OR '1'='1", '%', '_', '\\', '<script>x</script>'], 'page' => ['-1', '0', '999999', 'abc'], 'mode' => ['view', '../../etc', 'queue', '%00'], 'id' => ['abc', '-5', '0', '99999999999', '1;2'], 'ids' => ['1,2,3', 'a,b', '-1', ''], 'layout' => ['separate', 'x', '<'], 'dept' => ["'", 'ACCOUNTING'], 'sort' => ['id;DROP', 'desc'], 'from' => ['abc', '2020-13-45']];
    $bad = []; $cnt = 0; foreach (['log', 'req'] as $w) foreach ($gets as $k => $vals) foreach ($vals as $v) {
        foreach (['log_approvals.php', 'log_approval_file.php', 'log_approval_form.php', 'log_approved_forms.php'] as $pg) {
            [$c] = $http($w, "$pg?" . http_build_query([$k => $v] + ($pg === 'log_approvals.php' ? ['mode' => 'queue'] : []))); $cnt++;
            if ($c >= 500 || $c === 0) $bad[] = "$w $pg $k=" . substr($v, 0, 20) . " ($c)";
        }
    }
    ok(!$bad, "D3 GET fuzz ($cnt requests: SQL/XSS/overflow params on all 4 pages x 2 roles): no 500, no crash", implode(' | ', array_slice($bad, 0, 5)));
    [$h, $b] = $raw(null, 'log_approvals.php'); ok(strpos($b, 'LOG-0') === false && strpos($b, 'Dell Philippines') === false, 'D3 anonymous (not logged in) sees no LOG content', $h[0] ?? '');
    [$h] = $raw(null, "log_approval_file.php?id=$X"); ok(strpos($h[0] ?? '', '200') === false, 'D3 anonymous cannot download an attachment', $h[0] ?? '');

    /* ===== D4: uploads ===== */
    echo "== D4: uploads ==\n";
    $upl = function ($name, $content, $over = []) use ($post, $newTok, $form, $nReq) { $n = $nReq(); $post('req', ['action' => 'create', 'form_token' => $newTok('req')] + $over + $form, [$name, $content]); return $nReq() > $n; };
    $bad = [];
    foreach ([['shell.php', '<?php system($_GET[0]);'], ['shell.php.pdf.php', '<?php 1;'], ['a.phtml', 'x'], ['a.exe', 'MZ'], ['a.html', '<script>1</script>'], ['a.svg', '<svg onload=alert(1)>'], ['a.js', 'x'], ['.htaccess', 'php_flag engine on'], ['a.PHP', 'x'], ['noext', 'x'], ['..\\..\\evil.php', 'x']] as [$nm, $ct])
        if ($upl($nm, $ct)) { $last = ap_rows($conn, 'SELECT file_path FROM log_approvals ORDER BY id DESC LIMIT 1')[0]['file_path'] ?? ''; if ($last === '' || preg_match('/\.(php|phtml|exe|html|svg|js|htaccess)$/i', $last)) $bad[] = "$nm -> $last"; }
    ok(!$bad, 'D4 active uploads (.php, .phtml, .exe, .html, .svg, .js, .htaccess, double ext, traversal name) never stored with an active extension', implode(' | ', $bad));
    $okUp = $upl('../../traversal.pdf', $PDF); $last = ap_rows($conn, 'SELECT file_path,file_name FROM log_approvals ORDER BY id DESC LIMIT 1')[0] ?? [];
    ok($okUp && strpos($last['file_path'], 'private_storage/log_approvals/') === 0 && strpos($last['file_path'], '..') === false && is_file("$root/{$last['file_path']}"), 'D4 traversal in the client filename is neutralised (stored under log_approvals/, random name)', json_encode($last));
    info('D4 0-byte pdf accepted', $upl('empty.pdf', '') ? 'YES' : 'no'); info('D4 text renamed .pdf accepted (served with fixed type + nosniff)', $upl('fake.pdf', 'just text, not a pdf') ? 'YES' : 'no');
    info('D4 11 MB pdf accepted', $upl('big.pdf', "%PDF-1.4\n" . str_repeat('A', 11 * 1024 * 1024)) ? 'YES' : 'no (size limit)');
    [, , $loc] = $post('req', ['action' => 'create', 'form_token' => $newTok('req')] + $form, ['plan.pdf', $PDF]); preg_match('/id=(\d+)/', $loc, $m); $F = (int)($m[1] ?? 0);
    [$h] = $raw('req', "log_approval_file.php?id=$F"); $hs = strtolower(implode("\n", $h)); echo '      HDR ' . preg_replace('/set-cookie[^\n]*/', '', str_replace("\r", '', $hs)) . "\n";
    ok(strpos($hs, 'x-content-type-options: nosniff') !== false && strpos($hs, 'content-type: application/pdf') !== false, 'D4 download sends fixed PDF type + nosniff', str_replace("\n", ' / ', $hs));
    $oldFile = loa_get($conn, $F)['file_path']; $post('log', ['action' => 'decide', 'approval_id' => $F, 'decision' => 'RETURN', 'comment' => 'fix the file']);
    $post('req', ['action' => 'resubmit', 'approval_id' => $F, 'form_token' => $newTok('req')] + $form, ['new.pdf', $PDF . 'v2']); $newFile = loa_get($conn, $F)['file_path'];
    ok($newFile !== $oldFile && !is_file("$root/$oldFile") && is_file("$root/$newFile"), 'D4 resubmit with a new file replaces it and deletes the old one (no orphan)');
    $refs = array_column(ap_rows($conn, "SELECT file_path FROM log_approvals WHERE file_path IS NOT NULL"), 'file_path'); $orph = [];
    foreach (array_diff(files_under($store), $filesBefore) as $f2) { $rel = str_replace('\\', '/', substr($f2, strlen($root) + 1)); if (!in_array($rel, $refs, true) && basename($rel) !== '.htaccess') $orph[] = $rel; }
    ok(!$orph, 'D4 every stored file is referenced by a request (no orphans after rejects, resubmits, failed creates)', implode(' | ', $orph));
    $post('log', ['action' => 'decide', 'approval_id' => $F, 'decision' => 'APPROVE', 'priority' => 'HIGH']);

    /* ===== D5: lifecycle matrix (what every status allows) ===== */
    echo "== D5: lifecycle matrix ==\n";
    $mkAt = function ($status) use ($mk, $conn) { $i = $mk('req'); if ($status !== 'PENDING') mysqli_query($conn, "UPDATE log_approvals SET status='$status' WHERE id=$i"); return $i; };
    $acts = ['APPROVE' => ['log', ['action' => 'decide', 'decision' => 'APPROVE', 'priority' => 'HIGH']], 'DECLINE' => ['log', ['action' => 'decide', 'decision' => 'DECLINE', 'comment' => 'nope']], 'RETURN' => ['log', ['action' => 'decide', 'decision' => 'RETURN', 'comment' => 'fix']],
        'cancel' => ['req', ['action' => 'cancel']], 'reopen' => ['req', ['action' => 'reopen']], 'revise' => ['req', ['action' => 'revise', 'reason' => 'change']], 'resubmit' => ['req', ['action' => 'resubmit']], 'done' => ['bill', ['action' => 'done', 'note' => 'n']]];
    $matrix = [];
    foreach (['PENDING', 'APPROVED', 'RETURNED', 'DECLINED', 'CANCELLED'] as $s0) foreach ($acts as $an => [$w, $f]) {
        $i = $mkAt($s0); if ($f['action'] === 'resubmit') $f += ['form_token' => $newTok('req')] + $form; $post($w, ['approval_id' => $i] + $f); $matrix[$s0][$an] = $st($i) === $s0 ? '.' : substr($st($i), 0, 4);
    }
    foreach ($matrix as $s0 => $r) info(sprintf('D5 from %-9s (. = refused)', $s0), json_encode($r));
    ok(count(array_unique($matrix['DECLINED'])) === 1 && $matrix['DECLINED']['APPROVE'] === '.', 'D5 DECLINED is final: no action changes it');
    ok(count(array_unique(array_intersect_key($matrix['CANCELLED'], array_flip(['APPROVE', 'DECLINE', 'RETURN', 'done', 'cancel'])))) === 1 && $matrix['APPROVED']['APPROVE'] === '.' && $matrix['APPROVED']['DECLINE'] === '.' && $matrix['APPROVED']['RETURN'] === '.', 'D5 LOG cannot decide an already-decided or cancelled request');
    ok($matrix['CANCELLED']['done'] === '.' && $matrix['DECLINED']['done'] === '.' && $matrix['PENDING']['done'] === '.', 'D5 Done only works on APPROVED');

    /* ===== D6: Accounting + Treasury abuse ===== */
    echo "== D6: Accounting / Treasury abuse ==\n";
    $accPost = fn($who, $f) => $http($who, 'accounting_payments.php', ['ticket_id' => $f['approval_id']] + $f);
    $tk = function ($no, $amount) use ($conn) { mysqli_query($conn, "INSERT INTO acc_payment_tickets (ticket_no,status,payee,amount,purpose,due_date,cost_ref,department,created_by,created_by_email,requested_by_name) VALUES ('$no','IN_REVIEW','Acme','$amount','Cases',NULL,'CC-1','STOCK MANAGEMENT',40,'u40@chk.test','User 40')"); return (int)mysqli_insert_id($conn); };
    $T1 = $tk('DT-1', '1000.00'); $c0 = $nReq();
    foreach (['req', 'oth', 'log', 'ceo'] as $w) $accPost($w, ['action' => 'SEND_LOG', 'approval_id' => $T1]);
    ok($nReq() === $c0 && ap_get($conn, $T1)['status'] === 'IN_REVIEW', 'D6 requester / unrelated / LOG / CEO cannot Send to LOG');
    $accPost('acc', ['action' => 'SEND_LOG', 'approval_id' => $T1]); $accPost('acc', ['action' => 'SEND_LOG', 'approval_id' => $T1]); $accPost('tc', ['action' => 'SEND_LOG', 'approval_id' => $T1]); $accPost('acc', ['action' => 'SEND_LGT', 'approval_id' => $T1]);
    ok($nReq() === $c0 + 1 && ap_get($conn, $T1)['status'] === 'FOR_LOG' && (int)ap_get($conn, $T1)['ceo_approval_id'] === 0, 'D6 Send to LOG x2 + TC retry + Send to LGT after = exactly one LOG row, ticket stays FOR_LOG (no double routing)');
    $LR = (int)ap_get($conn, $T1)['log_approval_id'];
    $post('req', ['action' => 'cancel', 'approval_id' => $LR]); $post('log', ['action' => 'decide', 'approval_id' => $LR, 'decision' => 'RETURN', 'comment' => 'return it']);
    ok($st($LR) === 'PENDING', 'D6 a LOG request born from a payment ticket cannot be cancelled or Returned (Approve/Decline only)');
    $post('log', ['action' => 'decide', 'approval_id' => $LR, 'decision' => 'DECLINE', 'comment' => 'no budget']); $tt = ap_get($conn, $T1);
    info('D6 LOG declines the linked request -> payment ticket status', $tt['status']);
    ok($tt['status'] !== 'FOR_LOG', 'D6 declined LOG request does not leave the payment ticket stuck in FOR_LOG', $tt['status']);
    $T2 = $tk('DT-2', '2500.00'); $as('acc'); ap_send_log($conn, ap_actor(), $T2); $L2 = (int)ap_get($conn, $T2)['log_approval_id'];
    $as('adx'); $e = rejected(fn() => loa_bulk_delete($conn, [$L2], 'DELETE', false)); $tt = ap_get($conn, $T2);
    info('D6 Admin bulk-deletes a LOG request that a payment ticket still points at', 'err=' . var_export($e, true) . " ticket status={$tt['status']} log_approval_id=" . var_export($tt['log_approval_id'], true));
    ok($tt['status'] !== 'FOR_LOG' || $e !== null, 'D6 deleting a linked LOG request must not strand the ticket in FOR_LOG pointing at a missing row', json_encode([$e, $tt['status'], $tt['log_approval_id']]));
    $as('req'); $B = loa_create($conn, loa_actor(), ['has_budget' => '1', 'budget_amount' => '1000', 'involved_2' => ['ACCOUNTING']] + $form, null);
    $as('acc'); $e0 = rejected(fn() => loa_add_release($conn, loa_actor(), $B, '500')); ok($e0 !== null, 'D6 Accounting cannot send a release on a PENDING (undecided) LOG request', (string)$e0);
    $as('log'); loa_decide($conn, loa_actor(), $B, 'APPROVE', '', 'NORMAL');
    $rel = []; foreach (['req' => '500', 'oth' => '500', 'log' => '500', 'ceo' => '500', 'cash' => '500', 'acc-0' => '0', 'acc-neg' => '-5', 'acc-txt' => 'abc', 'acc-big' => '1000.01', 'acc-sci' => '1e3', 'acc-3dp' => '10.555', 'acc-nan' => 'NaN', 'acc-empty' => ''] as $w => $amt) {
        $who = strtok($w, '-'); $as($who); $rel[$w] = rejected(fn() => loa_add_release($conn, loa_actor(), $B, $amt));
    }
    ok($q("SELECT COUNT(*) FROM acc_payment_releases WHERE log_approval_id=$B") === 0 && !in_array(null, $rel, true), 'D6 13 bad release senders/amounts (requester, unrelated, LOG, CEO, Cash, 0, negative, text, over budget, sci, 3dp, NaN, empty) all rejected', json_encode(array_keys(array_filter($rel, fn($v) => $v === null))));
    $as('acc'); loa_add_release($conn, loa_actor(), $B, '600'); $e = rejected(fn() => loa_add_release($conn, loa_actor(), $B, '500'));
    ok($e === 'Releases cannot exceed the request budget.' && $q("SELECT COUNT(*) FROM acc_payment_releases WHERE log_approval_id=$B") === 1, 'D6 second release that would exceed the budget rejected (600 + 500 > 1000)', (string)$e);
    $rid = (int)$q("SELECT id FROM acc_payment_releases WHERE log_approval_id=$B");
    $e = []; foreach (['req', 'oth', 'log', 'ceo', 'bill'] as $w) { $as($w); $e[$w] = rejected(function () use ($conn, $rid) { loa_release_paid($conn, ap_actor(), $rid, 'X1'); }); }
    ok(!in_array(null, $e, true) && $q("SELECT COUNT(*) FROM acc_payment_releases WHERE id=$rid AND status='RELEASED'") === 0, 'D6 only Cash Management/Admin can mark paid (requester, unrelated, LOG, CEO, receiver all rejected)', json_encode($e));
    $as('cash'); $e1 = rejected(function () use ($conn, $rid) { loa_release_paid($conn, ap_actor(), $rid, ''); }); $e2 = rejected(function () use ($conn, $rid) { loa_release_paid($conn, ap_actor(), $rid, str_repeat('N', 81)); }); $e3 = rejected(function () use ($conn) { loa_release_paid($conn, ap_actor(), 999999, 'X'); });
    ok($e1 && $e2 && $e3, 'D6 empty / 81-char control no. / unknown release id rejected', json_encode([$e1, $e2, $e3]));
    $e = rejected(function () use ($conn, $rid) { ca_release_paid($conn, ap_actor(), $rid, 'CROSS-1'); }); $e4 = rejected(function () use ($conn, $rid) { ap_release_paid($conn, ap_actor(), $rid, 'CROSS-2'); });
    ok($e !== null && $e4 !== null && $q("SELECT COUNT(*) FROM acc_payment_releases WHERE id=$rid AND status='RELEASED'") === 0, 'D6 a LOG release cannot be paid through the LGT (ca_release_paid) or ticket (ap_release_paid) path', json_encode([$e, $e4]));
    $r1 = null; $e = rejected(function () use (&$r1, $conn, $rid) { $r1 = loa_release_paid($conn, ap_actor(), $rid, 'NS-9'); }); $e5 = rejected(function () use ($conn, $rid) { loa_release_paid($conn, ap_actor(), $rid, 'NS-9B'); });
    ok($e === null && $r1 === 'SENT' && $e5 !== null, 'D6 paying a release twice is rejected the second time (partial 600/1000 stays open)', json_encode([$e, $r1, $e5]));
    $as('acc'); loa_add_release($conn, loa_actor(), $B, '400'); $rid2 = (int)$q("SELECT id FROM acc_payment_releases WHERE log_approval_id=$B AND release_no=2");
    $as('cash'); $e = rejected(function () use ($conn, $rid2) { loa_release_paid($conn, ap_actor(), $rid2, 'NS-9'); });
    ok($e !== null, 'D6 re-using a control number inside the same request rejected', (string)$e);
    $r2 = null; rejected(function () use (&$r2, $conn, $rid2) { $r2 = loa_release_paid($conn, ap_actor(), $rid2, 'NS-10'); });
    ok($r2 === 'DONE' && loa_completed(loa_get($conn, $B)), 'D6 last release paid -> request Complete');
    $as('acc'); $e = rejected(fn() => loa_add_release($conn, loa_actor(), $B, '1')); $as('req'); $e2 = rejected(fn() => loa_revise($conn, loa_actor(), $B, 'after paid'));
    ok($e !== null && $e2 !== null, 'D6 completed request: no more releases, no Revise', json_encode([$e, $e2]));
    $as('adx'); $e = rejected(fn() => loa_bulk_delete($conn, [$B], 'DELETE', false));
    info('D6 Admin bulk delete of a PAID (RELEASED) request', 'err=' . var_export($e, true) . ' release rows left=' . $q("SELECT COUNT(*) FROM acc_payment_releases WHERE log_approval_id=$B") . ' (Ultron LOW: paid history erased; sysadmin + typed DELETE only)');

    /* ===== D7: bulk delete over HTTP ===== */
    echo "== D7: bulk delete over HTTP ==\n";
    $V = [$mk('req'), $mk('req')]; $n0 = $nReq();
    foreach (['req', 'log', 'ceo', 'oth', 'acc', 'cash', 'tc'] as $w) $post($w, ['action' => 'bulk_delete', 'ids' => $V, 'confirm_text' => 'DELETE', 'reset_seq' => 1, 'back_mode' => 'queue']);
    ok($nReq() === $n0, 'D7 staff / LOG / CEO / Accounting / Cash / TC POSTing bulk_delete delete nothing');
    $post('adx', ['action' => 'bulk_delete', 'ids' => $V, 'confirm_text' => 'delete']); $post('adx', ['action' => 'bulk_delete', 'ids' => $V, 'confirm_text' => '']); $post('adx', ['action' => 'bulk_delete', 'ids' => [], 'confirm_text' => 'DELETE']);
    foreach (['-1', 'abc', '0', '99999999', str_repeat('9', 30), 'x1'] as $t) $post('adx', ['action' => 'bulk_delete', 'ids' => [$t], 'confirm_text' => 'DELETE']);
    ok($nReq() === $n0, 'D7 Admin without exact "DELETE", with empty list, or with tampered ids (SQL/neg/text/huge) deletes nothing');
    $post('adx', ['action' => 'bulk_delete', 'ids' => range(1, 600), 'confirm_text' => 'DELETE']); ok($nReq() === $n0, 'D7 Admin ids list of 600 (cap 500) refused');
    $post('adx', ['action' => 'bulk_delete', 'ids' => 'notanarray', 'confirm_text' => 'DELETE']); ok($nReq() === $n0, 'D7 ids sent as a string, not an array: nothing deleted');
    $seq0 = $q('SELECT last_no FROM log_approval_seq WHERE id=1'); $post('adx', ['action' => 'bulk_delete', 'ids' => [$V[0]], 'confirm_text' => 'DELETE', 'reset_seq' => 1]);
    ok($nReq() === $n0 - 1 && $q('SELECT last_no FROM log_approval_seq WHERE id=1') === $seq0, 'D7 Admin deletes ONE with reset ticked: numbering is NOT reset while other rows exist');
    $post('adx', ['action' => 'frobnicate']); $post('log', ['action' => '']); $post('log', []); [$c] = $post('req', ['action' => 'create' . str_repeat('x', 5000)]); ok($c < 500, 'D7 unknown / empty / oversized action name = harmless message, no 500', "HTTP $c");

    /* ===== D8: approver-email takeover through Profile (Ultron HIGH, fixed) ===== */
    echo "== D8: profile email takeover ==\n";
    $pp = fn($w, $mail, $name = 'Renamed') => $http($w, 'profile.php', ['action' => 'update_profile', 'full_name' => $name, 'email' => $mail]);
    $em = fn($id) => (string)mysqli_fetch_row(mysqli_query($conn, "SELECT email FROM users WHERE id=$id"))[0];
    mysqli_query($conn, "DELETE FROM users WHERE id=60"); // LOG account not created yet = the dangerous window
    foreach (['log@check.test', 'LOG@CHECK.TEST', '  log@check.test ', 'Log@Check.Test'] as $mail) $pp('oth', $mail);
    ok($em(42) === 'u42@chk.test', 'D8 while the LOG account does not exist yet nobody can claim the approver email (4 case/space variants)', $em(42));
    mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES (60,'User 60','log@check.test','STAFF','ADMIN OFFICE','','ACTIVE')");
    $pp('log', 'someone@else.test'); ok($em(60) === 'log@check.test', 'D8 the LOG approver cannot change their own email away');
    $pp('log', 'log@check.test', 'New Name LOG'); ok($q("SELECT COUNT(*) FROM users WHERE id=60 AND full_name='New Name LOG'") === 1, 'D8 the LOG approver can still change their name (same email)');
    $pp('oth', 'u42-new@chk.test'); ok($em(42) === 'u42-new@chk.test', 'D8 normal users can still change their own email');
    [$c] = $pp('oth', 'not-an-email'); ok($em(42) === 'u42-new@chk.test' && $c < 500, 'D8 invalid email refused');

    /* ===== D9: every role x every LOG page ===== */
    echo "== D9: role x page sweep ==\n";
    $pgs = ['log_approvals.php', 'log_approvals.php?mode=new', 'log_approvals.php?mode=my', 'log_approvals.php?mode=involved', 'log_approvals.php?mode=queue', 'log_approvals.php?mode=dashboard', 'log_approvals.php?mode=approved', "log_approvals.php?mode=view&id=$F", "log_approval_file.php?id=$F", "log_approval_form.php?id=$F", "log_approved_forms.php?ids=$F", 'accounting_payments.php?mode=treasury'];
    $bad = []; $tab = [];
    foreach (['req', 'oth', 'bill', 'acc', 'tc', 'cash', 'ceo', 'log', 'adx'] as $w) { $codes = []; foreach ($pgs as $p) { [$c] = $http($w, $p); $codes[] = $c; if ($c >= 500 || $c === 0) $bad[] = "$w $p ($c)"; } $tab[$w] = implode(',', $codes); }
    foreach ($tab as $w => $line) info(sprintf('D9 %-4s', $w), $line);
    ok(!$bad, 'D9 9 roles x 15 pages: no 500s / crashes', implode(' | ', $bad));
    [$c1] = $http('oth', "log_approval_file.php?id=$F"); [$c2] = $http('cash', "log_approval_file.php?id=$F"); [$c3] = $http('acc', "log_approval_file.php?id=$F");
    info('D9 attachment of a LOG request: unrelated STAFF / Cash / Accounting (not involved)', "$c1 / $c2 / $c3");

    /* ===== D10: notifications ===== */
    echo "== D10: notification isolation ==\n";
    $leak = []; foreach (['oth', 'cash', 'ceo'] as $w) { $f = $feed($w); foreach ($f['items'] as $it) if (($it['module'] ?? '') === 'LOG_APPROVALS') $leak[] = $w . ':' . ($it['kind'] ?? '?'); }
    ok(!$leak, 'D10 users with no part in any LOG request get no LOG bells (unrelated, Cash, CEO)', implode(',', $leak));
    $as('adx'); loa_bulk_delete($conn, array_column(ap_rows($conn, 'SELECT id FROM log_approvals'), 'id'), 'DELETE', true);
    $f = $feed('log'); $f2 = $feed('req'); ok(!array_filter($f['items'], fn($i) => $i['module'] === 'LOG_APPROVALS') && ($f['module_counts']['LOG_APPROVALS'] ?? 0) === 0 && !array_filter($f2['items'], fn($i) => $i['module'] === 'LOG_APPROVALS'), 'D10 after everything is deleted, bells and counts drop to zero (no ghost notifications)', json_encode([$f['module_counts'], count($f2['items'])]));
    ok(!$phpErr, 'D* no PHP warnings/notices/fatals in any response of the whole deep run', implode(' || ', array_slice($phpErr, 0, 4)));
} finally {
    if ($proc) { $stt = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$stt['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    foreach (array_diff(files_under($store), $filesBefore) as $f) @unlink($f);
    foreach ($mkdirs as $d) @rmdir($d);
    foreach ($U as $u) @unlink("$tmp/sess_chkhttp" . md5(json_encode($u)));
    usleep(500000);
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = trim((string)shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\""));
    echo "\nCLEANUP: fixture DB " . ($left === '' ? 'dropped' : 'STILL EXISTS') . "\n";
    echo "RESULT: $pass passed, $fail failed\n";
}
