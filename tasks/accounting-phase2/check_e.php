<?php
/* V2.957 Accounting Contracts check (E). CLI only. Fixture DB ordesk_chk_acce_<random> is cloned (schema only) from monitoring_system, V2_957 imported,
   private php -S server (port 8127) with fake sessions via charges-billing-flow/http_prepend.php. Server killed, fixture dropped, test file removed. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8127;
$db = 'ordesk_chk_acce_' . bin2hex(random_bytes(4));
$pass = 0; $fail = 0; $proc = null; $created = false;
$storeDir = $root . '/private_storage/accounting_contracts';
$fileName = 'chk_e_' . bin2hex(random_bytes(4)) . '.pdf';
$filePath = $storeDir . '/' . $fileName;
$madeDir = false;
function t($name, $cond, $detail = '') {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; } else { $fail++; echo "FAIL  $name" . ($detail !== '' ? "  [$detail]" : '') . "\n"; }
}
function actor(array $u) {
    $_SESSION = ['user_id' => $u[0], 'email' => "u{$u[0]}@test.local", 'full_name' => $u[1], 'role' => $u[2], 'department' => $u[3], 'branch' => ''];
    unset($GLOBALS['ordesk_module_access_cache']);
    return ap_actor();
}
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    mysqli_multi_query($conn, file_get_contents($root . '/migrations/V2_957_accounting_contracts.sql'));
    while (mysqli_more_results($conn) && mysqli_next_result($conn)) { }
    $users = ['acc' => [2, 'Acct Staff', 'STAFF', 'ACCOUNTING'], 'mgr' => [3, 'Acct Manager', 'MANAGER', 'ACCOUNTING'], 'hr' => [6, 'HR Staff', 'STAFF', 'HR'],
              'ceo' => [7, 'The CEO', 'CEO', 'CEO'], 'adm' => [8, 'Sys Admin', 'ADMIN', 'SYSTEM ADMIN'], 'ao' => [9, 'Admin Office Staff', 'STAFF', 'ADMIN OFFICE']];
    $U = [];
    foreach ($users as $k => [$id, $n, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'$n','u$id@test.local','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@test.local", 'full_name' => $n, 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    $ids = $users;
    // Seed: contract 1 shared with HR (ends in 20 days, reminder 30 -> Expiring) + one stored file; contract 2 expired, not shared.
    $in20 = date('Y-m-d', strtotime('+20 days')); $past = date('Y-m-d', strtotime('-5 days'));
    if (!is_dir($storeDir)) { mkdir($storeDir, 0775, true); $madeDir = true; }
    file_put_contents($filePath, "%PDF-1.4\nchk-e\n");
    mysqli_query($conn, "INSERT INTO acc_contracts (title,counterparty,contract_type,start_date,end_date,reminder_days,created_by) VALUES ('Lease HR','Landlord Co','Lease','2026-01-01','$in20',30,3)");
    $c1 = mysqli_insert_id($conn);
    mysqli_query($conn, "INSERT INTO acc_contracts (title,counterparty,contract_type,start_date,end_date,reminder_days,created_by) VALUES ('Old Deal','Vendor','Supply','2025-01-01','$past',30,3)");
    $c2 = mysqli_insert_id($conn);
    mysqli_query($conn, "INSERT INTO acc_contract_access (contract_id,department) VALUES ($c1,'HR')");
    mysqli_query($conn, "INSERT INTO acc_contract_files (contract_id,stored_path,original_name,mime,size,doc_type,uploaded_by) VALUES ($c1,'private_storage/accounting_contracts/$fileName','lease.pdf','application/pdf'," . filesize($filePath) . ",'CONTRACT',3)");
    $f1 = mysqli_insert_id($conn);

    // In-process helpers against the fixture.
    putenv('ORDESK_DB_NAME=' . $db);
    require_once $root . '/helpers/access.php';
    require_once $root . '/helpers/accounting_contracts.php';
    if (!function_exists('ordesk_env')) { function ordesk_env($k, $d = '') { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; } }
    $GLOBALS['conn'] = $conn;
    t('V2.957 migration applied (acon_ready)', acon_ready($conn) === true);

    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . $root . '/tasks/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    $req = function ($who, $path) use (&$U, $port) {
        $o = ['http' => ['method' => 'GET', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        $body = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        return [$code, $body];
    };
    $dl = fn() => (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM acc_contract_logs WHERE contract_id=$c1 AND action='DOWNLOAD'"))[0];
    $conItems = function ($body) { return array_values(array_filter((array)(json_decode($body, true)['snapshot']['items'] ?? []), fn($i) => ($i['module'] ?? '') === 'ACCOUNTING_CON')); };

    echo "== (1) Accounting-only (sharing OFF, John 2026-12-01) ==\n";
    $hr = actor($users['hr']);
    t('1 HR (contract listed for HR in DB) acon_list empty', acon_list($conn, $hr) === []);
    t('1 HR acon_get null', acon_get($conn, $hr, $c1) === null);
    t('1 HR cannot manage', acon_can_manage($hr) === false);
    [$code, $body] = $req('hr', "accounting_contract_file.php?id=$f1");
    t("1 HR file endpoint denied (HTTP $code)", $code === 403 && strpos($body, '%PDF-1.4') !== 0);
    t('1 no DOWNLOAD row for HR', $dl() === 0, (string)$dl());
    $acc = actor($users['acc']);
    t('1 Accounting sees all (2) and can manage', count(acon_list($conn, $acc)) === 2 && acon_can_manage($acc) === true);
    [$code, $body] = $req('acc', "accounting_contract_file.php?id=$f1");
    t("1 Accounting file endpoint 200 with the file (HTTP $code)", $code === 200 && strpos($body, '%PDF-1.4') === 0);
    t('1 DOWNLOAD row logged for Accounting', $dl() === 1, (string)$dl());
    $mg = actor($users['mgr']);
    t('1 Accounting manager can manage', acon_can_manage($mg) === true);
    $ceo = actor($users['ceo']);
    t('1 CEO sees all, view only', count(acon_list($conn, $ceo)) === 2 && acon_can_manage($ceo) === false);
    $adm = actor($users['adm']);
    t('1 Admin sees all, view only', count(acon_list($conn, $adm)) === 2 && acon_can_manage($adm) === false);

    echo "== (2) other departments denied ==\n";
    $ao = actor($users['ao']);
    t('2 Admin Office acon_get null', acon_get($conn, $ao, $c1) === null);
    t('2 Admin Office list empty', acon_list($conn, $ao) === []);
    [$code, $body] = $req('ao', "accounting_contract_file.php?id=$f1");
    t("2 Admin Office file endpoint denied (HTTP $code)", $code === 403 && strpos($body, '%PDF-1.4') !== 0);
    t('2 no extra DOWNLOAD row for denied users', $dl() === 1);

    echo "== (3) status + bell ==\n";
    $mg = actor($users['mgr']);
    $by = array_column(acon_list($conn, $mg), 'status', 'id');
    t("3 end in 20 days (reminder 30) -> Expiring", ($by[$c1] ?? '') === 'Expiring', json_encode($by));
    t("3 past end date -> Expired", ($by[$c2] ?? '') === 'Expired', json_encode($by));
    [$cb, $bb] = $req('acc', 'live_notifications.php?modules=ACCOUNTING_CON');
    $ni = $conItems($bb);
    t('3 Accounting bell has the Expiring contract only (items ' . count($ni) . ")", $cb === 200 && count($ni) === 1 && ($ni[0]['kind'] ?? '') === 'CON_EXPIRING' && strpos(json_encode($ni), 'Lease HR') !== false, substr($bb, 0, 200));
    [, $bh] = $req('hr', 'live_notifications.php?modules=ACCOUNTING_CON');
    t('3 HR user gets no ACCOUNTING_CON item', !$conItems($bh));
    echo "== (4) manage guard + edit + validation ==\n";
    $in = ['title' => 'Lease HR v2', 'counterparty' => 'Landlord Co', 'contract_type' => 'Lease', 'start_date' => '2026-01-01', 'end_date' => $in20, 'reminder_days' => '15'];
    $throws = function (callable $f) { try { $f(); return false; } catch (InvalidArgumentException $e) { return true; } };
    foreach (['ceo' => $ceo, 'adm' => $adm, 'hr' => $hr] as $k => $who) {
        t("4 $k cannot edit (server guard)", $throws(fn() => acon_update($conn, $who, $c1, $in)));
        t("4 $k cannot add files (server guard)", $throws(fn() => acon_add_files($conn, $who, $c1, [])));
    }
    $mg = actor($users['mgr']);
    acon_update($conn, $mg, $c1, $in);
    $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT title,reminder_days FROM acc_contracts WHERE id=$c1"));
    t('4 Accounting edit saves + logs EDIT', $row['title'] === 'Lease HR v2' && (int)$row['reminder_days'] === 15
        && (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM acc_contract_logs WHERE contract_id=$c1 AND action='EDIT'"))[0] === 1);
    t('4 end before start rejected', $throws(fn() => acon_update($conn, $mg, $c1, ['end_date' => '2025-01-01'] + $in)));
    t('4 missing title rejected', $throws(fn() => acon_update($conn, $mg, $c1, ['title' => ''] + $in)));
    t('4 reminder 999 rejected', $throws(fn() => acon_update($conn, $mg, $c1, ['reminder_days' => '999'] + $in)));
    t('4 create without a file rejected', $throws(fn() => acon_create($conn, $mg, $in, ['name' => [], 'tmp_name' => [], 'error' => [], 'size' => [], 'type' => []], [])));
    // shortcut: real multipart upload (is_uploaded_file) is not driven from CLI; check it by hand on localhost.
} catch (Throwable $e) {
    t('check script ran without exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    if (is_file($filePath)) unlink($filePath);
    if ($madeDir && is_dir($storeDir) && count(scandir($storeDir)) === 2) rmdir($storeDir);
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE `$db`\"");
    $left = shell_exec("\"$bin/mysql.exe\" -uroot -N -e \"SHOW DATABASES LIKE '$db'\"");
    echo trim((string)$left) === '' ? "Fixture DB dropped: $db\n" : "WARNING fixture DB still exists: $db\n";
    echo is_file($filePath) ? "WARNING test file still exists\n" : "Test file removed\n";
}
echo "\nRESULT: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
