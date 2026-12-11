<?php
/* V2.1020 check: LGT approved forms (form opens at APPROVED, batch page, Approved Requests mode). CLI only.
   Private php -S (port 8135) on a schema-only fixture DB, fake sessions via charges-billing-flow/http_prepend.php. Dropped in finally. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8135;
$db = 'ordesk_chk_appr_' . bin2hex(random_bytes(4));
$tmp = sys_get_temp_dir();
$tag = bin2hex(random_bytes(3));
$store = "$root/private_storage/ceo_approvals"; $attRel = "private_storage/ceo_approvals/chk-$tag.pdf"; $attAbs = "$root/$attRel";
$pass = 0; $fail = 0; $proc = null; $created = false; $madeStore = false; $phpErr = [];
function ok($c, $l, $d = '') { global $fail, $pass; if ($c) { $pass++; echo "PASS  $l\n"; } else { $fail++; echo "FAIL  $l" . ($d !== '' ? "  [$d]" : '') . "\n"; } }
$U = [];
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    mysqli_report(MYSQLI_REPORT_OFF);
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    foreach (['V2_949_accounting_payment_tickets', 'V2_954_accounting_supplier_notice', 'V2_970_ceo_approvals', 'V2_979_ceo_budget_amount', 'V2_1005_ceo_request_type', 'V2_1007_accounting_payment_lgt', 'V2_1017_lgt_treasury', 'V2_1018_lgt_direct_treasury'] as $mig) {
        mysqli_multi_query($conn, file_get_contents($root . "/migrations/$mig.sql"));
        while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    }
    $spec = ['req' => [40, 'STAFF', 'MIS'], 'oth' => [42, 'STAFF', 'MIS'], 'ceo' => [4, 'CEO', 'CEO'], 'hr' => [22, 'STAFF', 'HR'], 'bill' => [21, 'STAFF', 'BILLING'], 'adx' => [31, 'ADMIN', 'MIS']];
    foreach ($spec as $k => [$id, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'User $id','u$id@chk.test','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@chk.test", 'full_name' => "User $id", 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    $http = function ($who, $path) use (&$U, $port, &$phpErr) {
        $o = ['http' => ['method' => 'GET', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        $res = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $res, $m)) $phpErr[] = "$who $path: " . substr($res, strpos($res, $m[0]), 200);
        return [$code, $res];
    };
    $has = fn($b, $s) => strpos($b, $s) !== false;
    $esc = fn($v) => $v === null ? 'NULL' : "'" . mysqli_real_escape_string($conn, (string)$v) . "'";
    $seq = 7000;
    /** Direct fixture insert. rec = [[dept, status]] receivers (sort_no 2..). */
    $mk = function (array $o = []) use ($conn, $esc, &$seq) {
        $seq++;
        $d = $o + ['status' => 'APPROVED', 'rid' => 40, 'rn' => 'User 40', 'rd' => 'MIS', 'rec' => [['HR', 'OPEN']], 'file' => null];
        $ok = mysqli_query($conn, "INSERT INTO ceo_approvals (approval_no,requester_id,requester_name,requester_email,requester_department,requester_group,description,payee,priority,status,decided_by,decided_at,created_at,file_path,file_name,file_mime,file_size)
            VALUES ('CEO-$seq',{$d['rid']}," . $esc($d['rn']) . ",'u{$d['rid']}@chk.test'," . $esc($d['rd']) . ",'OTHER','Request $seq','Payee $seq','NORMAL'," . $esc($d['status']) . ',' . ($d['status'] === 'PENDING' ? 'NULL,NULL' : "4,'2026-12-02 09:30:00'") . ",'2026-12-01 08:00:00'," . $esc($d['file']) . ',' . ($d['file'] ? "'scan.pdf','application/pdf',9" : 'NULL,NULL,NULL') . ')');
        if (!$ok) { echo "FIXTURE ERROR: " . mysqli_error($conn) . "\n"; return 0; }
        $id = (int)mysqli_insert_id($conn);
        mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no,status) VALUES ($id," . $esc($d['rd']) . ",1,'OPEN')");
        foreach ($d['rec'] as $i => [$dep, $st]) mysqli_query($conn, "INSERT INTO ceo_approval_involved (approval_id,department,sort_no,status) VALUES ($id," . $esc($dep) . ',' . ($i + 2) . ',' . $esc($st) . ')');
        return $id;
    };
    if (!is_dir($store)) { mkdir($store, 0777, true); $madeStore = true; }
    file_put_contents($attAbs, '%PDF-1.4 chk');

    echo "== Scenario 1: APPROVED with a receiver still OPEN opens the form ==\n";
    $A = $mk(['file' => $attRel]);
    $P = $mk(['status' => 'PENDING']);
    foreach (['req' => 'requester', 'hr' => 'ca_can_view peer (receiver HR)'] as $w => $label) {
        [$c, $b] = $http($w, "ceo_approval_form.php?id=$A");
        ok($c === 200 && $has($b, 'APPROVED BY LGT') && $has($b, 'User 4') && !$has($b, 'Pending'), "$label: 200, APPROVED BY LGT + approver name, no 'Pending' (HTTP $c)");
        [$c] = $http($w, "ceo_approval_form.php?id=$P");
        // requester gets 404 (status gate); a receiver peer is stopped earlier by ca_can_view (403: PENDING is not visible to receivers yet)
        ok($w === 'req' ? $c === 404 : ($c === 404 || $c === 403), "$label: PENDING request -> not available (HTTP $c)");
    }

    echo "== Scenario 2: ceo_approved_forms.php ==\n";
    $own = [$mk(), $mk(), $mk()];
    $foreign = $mk(['rid' => 42, 'rn' => 'User 42']);
    $ids = implode(',', $own);
    [$c, $b] = $http('req', "ceo_approved_forms.php?ids=$ids&layout=separate");
    ok($c === 200 && substr_count($b, 'data-adt-page') === 3, "requester, 3 own APPROVED, separate: 200 + 3 data-adt-page (HTTP $c, " . substr_count($b, 'data-adt-page') . ')');
    [$c, $b] = $http('req', "ceo_approved_forms.php?ids=$ids&layout=combined");
    ok($c === 200 && substr_count($b, 'data-adt-page') === 1, "combined: 200 + 1 data-adt-page (HTTP $c, " . substr_count($b, 'data-adt-page') . ')');
    [$c] = $http('req', 'ceo_approved_forms.php?ids=' . implode(',', range(1, 21)));
    ok($c === 400, "21 ids -> 400 (HTTP $c)");
    foreach (['another user\'s APPROVED id' => $foreign, 'PENDING id' => $P, 'missing id' => 999999] as $l => $bad) {
        [$c, $b] = $http('req', "ceo_approved_forms.php?ids={$own[0]},$bad&layout=separate");
        ok($c === 404 && !$has($b, 'data-adt-page'), "$l mixed in -> 404, nothing rendered (HTTP $c)");
    }
    foreach (['ceo', 'adx'] as $w) { [$c] = $http($w, "ceo_approved_forms.php?ids=$ids&layout=separate"); ok($c === 404, "$w session -> 404 (HTTP $c)"); }

    echo "== Scenario 3: Approved Requests mode + attachment gate ==\n";
    $mine = []; $r = mysqli_query($conn, "SELECT id FROM ceo_approvals WHERE requester_id=40 AND status='APPROVED' ORDER BY id");
    while ($x = mysqli_fetch_assoc($r)) $mine[] = (int)$x['id'];
    [$c, $b] = $http('req', 'ceo_approvals.php?mode=approved');
    preg_match_all('#value="(\d+)" data-ap-pick#', $b, $m); $got = array_map('intval', $m[1]); sort($got);
    ok($c === 200 && $got === $mine && count($mine) === 4 && !in_array($foreign, $got, true) && !in_array($P, $got, true), 'requester lists only own APPROVED rows', implode(',', $got) . ' vs ' . implode(',', $mine));
    [$c, $b] = $http('ceo', 'ceo_approvals.php?mode=approved');
    ok($c === 200 && !$has($b, 'data-ap-list') && !$has($b, 'Approved Requests</a>'), "CEO lands on the queue (HTTP $c)");
    [$c] = $http('bill', "ceo_approval_file.php?id=$A");
    ok($c === 403, "attachment: non-involved user -> 403 (HTTP $c)");
    [$c, $b] = $http('req', "ceo_approval_file.php?id=$A");
    ok($c === 200 && str_starts_with($b, '%PDF'), "attachment: requester -> 200 (HTTP $c)");

    ok(!$phpErr, 'no PHP warnings/notices/fatals in any response', implode(' || ', array_slice($phpErr, 0, 3)));
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    @unlink($attAbs);
    if ($madeStore) @rmdir($store);
    foreach ($U as $u) @unlink("$tmp/sess_chkhttp" . md5(json_encode($u)));
    usleep(500000);
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    $left = trim((string)shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\""));
    echo "\nCLEANUP: fixture DB " . ($left === '' ? 'dropped' : 'STILL EXISTS') . "\n";
    echo "RESULT: $pass passed, $fail failed\n";
}
