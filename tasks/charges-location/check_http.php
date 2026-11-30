<?php
/* Charges location (V2.984) - HTTP end-to-end check (CLI only). Private php -S server on a fixture DB cloned (schema only) from monitoring_system,
   drives the REAL page: GET New Entry/Bulk render, single save H.O + Retail, tampered/missing location, retail account limits, Bulk H.O + Retail.
   Fixture DB, server and session files are removed. */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2);
$bin = 'C:/xampp/mysql/bin';
$port = 8126;
$db = 'ordesk_chk_loc_' . bin2hex(random_bytes(4));
$fail = 0; $pass = 0;
function ok($c, $l) { global $fail, $pass; if ($c) $pass++; else { $fail++; echo "FAIL: $l\n"; } }
$proc = null;
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\"");
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db);
    mysqli_query($conn, "SET SESSION sql_mode=''");
    foreach ([[2, 'Audit Staff', 'STAFF', 'AUDIT', ''], [8, 'Asia Branch', 'RETAIL', 'RETAIL', 'ASIA'], [3, 'Billing Staff', 'STAFF', 'BILLING', ''],
              [4, 'Adl Staff', 'STAFF', 'ADL', ''], [7, 'Acct Staff', 'STAFF', 'ACCOUNTING', ''], [5, 'Mis Manager', 'MANAGER', 'MIS', '']] as $u) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ({$u[0]},'{$u[1]}','u{$u[0]}@test.local','{$u[2]}','{$u[3]}','{$u[4]}','ACTIVE')");
    }
    putenv('ORDESK_DB_NAME=' . $db);
    $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . dirname(__DIR__) . '/charges-billing-flow/http_prepend.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    usleep(1500000);
    $U = [
        'audit' => ['user_id' => 2, 'email' => 'u2@test.local', 'full_name' => 'Audit Staff', 'role' => 'STAFF', 'department' => 'AUDIT', 'branch' => ''],
        'billing' => ['user_id' => 3, 'email' => 'u3@test.local', 'full_name' => 'Billing Staff', 'role' => 'STAFF', 'department' => 'BILLING', 'branch' => ''],
        'adl' => ['user_id' => 4, 'email' => 'u4@test.local', 'full_name' => 'Adl Staff', 'role' => 'STAFF', 'department' => 'ADL', 'branch' => ''],
        'acct' => ['user_id' => 7, 'email' => 'u7@test.local', 'full_name' => 'Acct Staff', 'role' => 'STAFF', 'department' => 'ACCOUNTING', 'branch' => ''],
        'mgr' => ['user_id' => 5, 'email' => 'u5@test.local', 'full_name' => 'Mis Manager', 'role' => 'MANAGER', 'department' => 'MIS', 'branch' => ''],
        'asia' => ['user_id' => 8, 'email' => 'u8@test.local', 'full_name' => 'Asia Branch', 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'ASIA'],
    ];
    $req = function ($who, $path, $post = null) use ($U, $port) {
        $o = ['http' => ['method' => $post === null ? 'GET' : 'POST', 'header' => "X-Test-User: " . json_encode($U[$who]) . "\r\n", 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($post !== null) { $o['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $o['http']['content'] = http_build_query($post + ['csrf_token' => 'testcsrf']); }
        $body = @file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($o));
        $code = 0; $hd = $http_response_header ?? [];
        if ($hd && preg_match('#HTTP/\S+ (\d+)#', $hd[0], $m)) $code = (int)$m[1];
        return [$code, (string)$body . (($code >= 300 && $code < 400) ? " LOCATION: " . implode(" | ", preg_grep("/^Location:/i", $hd)) : "")];
    };
    $row = function ($name) use ($conn) { return mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM audit_charge_monitoring WHERE category<>'EMPLOYEE' AND employee_name='" . mysqli_real_escape_string($conn, $name) . "' ORDER BY id DESC LIMIT 1")); };
    $cnt = function ($where) use ($conn) { $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) c FROM audit_charge_monitoring WHERE $where")); return (int)$r['c']; };
    $entry = function ($name, array $loc) { return $loc + ['action' => 'save_record', 'charges_details' => 1, 'category' => 'LOST_PRODUCT', 'employee_name' => $name, 'transaction_date' => date('Y-m-d'), 'item_count' => 1, 'items' => [['code' => 'RING-1', 'particular' => 'Ring', 'quantity' => 1, 'unit_price' => 250]]]; };
    $E = 'charges_monitoring.php?view=entry&type=LOST_PRODUCT';
    $BK = 'charges_monitoring.php?view=bulk&type=LOST_PRODUCT';

    /* R: pages render with the new location controls */
    [$c, $b] = $req('audit', $E);
    ok($c === 200 && strpos($b, 'acdLocation') !== false && strpos($b, 'name="ho_department"') !== false && strpos($b, 'name="ho_section"') !== false && strpos($b, 'MANPOWER PLANNING') !== false, "R1 New Entry renders Location + Department/Section (HTTP $c)");
    [$c, $b] = $req('audit', $BK);
    ok($c === 200 && strpos($b, 'bulkLocation') !== false, "R2 Bulk Entry renders Location picker (HTTP $c)");

    /* S: single save */
    $req('audit', $E, $entry('Ho Section', ['location' => 'HO', 'ho_department' => 'MANPOWER PLANNING', 'ho_section' => 'AUDIT', 'area_ho' => 'H.O', 'branch_section' => 'AUDIT']));
    $r = $row('Ho Section'); ok($r && $r['area_ho'] === 'H.O' && $r['branch_section'] === 'AUDIT', 'S1 H.O + Dept + Section saves area H.O / branch AUDIT (' . json_encode($r ? [$r['area_ho'], $r['branch_section']] : null) . ')');
    $req('audit', $E, $entry('Ho Dept Only', ['location' => 'HO', 'ho_department' => 'HR', 'area_ho' => 'H.O', 'branch_section' => 'HR']));
    $r = $row('Ho Dept Only'); ok($r && $r['area_ho'] === 'H.O' && $r['branch_section'] === 'HR', 'S2 H.O department without section saves branch = department');
    $req('audit', $E, $entry('Retail Ok', ['location' => 'RETAIL', 'area_ho' => 'MM1', 'branch_section' => 'ASIA']));
    $r = $row('Retail Ok'); ok($r && $r['area_ho'] === 'MM1' && $r['branch_section'] === 'ASIA', 'S3 Retail Area + Branch saves');
    $req('audit', $E, $entry('Bad Pair', ['location' => 'RETAIL', 'area_ho' => 'MM2', 'branch_section' => 'ASIA']));
    ok($row('Bad Pair') === null, 'S4 Retail branch outside the chosen Area rejected');
    $req('audit', $E, $entry('No Location', ['area_ho' => 'MM1', 'branch_section' => 'ASIA']));
    ok($row('No Location') === null, 'S5 missing Location rejected');
    $req('audit', $E, $entry('Fake Dept', ['location' => 'HO', 'ho_department' => 'NOPE', 'area_ho' => 'H.O', 'branch_section' => 'NOPE']));
    ok($row('Fake Dept') === null, 'S6 unknown H.O department rejected');
    $req('audit', $E, $entry('Hq Area', ['location' => 'RETAIL', 'area_ho' => 'MP', 'branch_section' => 'ADMIN']));
    ok($row('Hq Area') === null, 'S7 HQ area (MP) not accepted as Retail');
    [$c8, $b8] = $req('asia', $E, $entry('Own Branch', ['location' => 'RETAIL', 'area_ho' => 'MM1', 'branch_section' => 'ASIA', 'control_no' => 'S8'])); [, $b8] = $req('asia', $E);
    ok($row('Own Branch') !== null, 'S8 retail account saves its own branch (HTTP ' . $c8 . ': ' . (preg_match('/(Branch accounts[^<]{0,120}|Select [^<]{0,80}|is required[^<]{0,60}|class="[^"]*(?:alert|error|flash)[^"]*"[^>]*>[^<]{0,160})/i', $b8, $mm) ? $mm[0] : 'no message') . ')');
    $req('asia', $E, $entry('Branch As Ho', ['location' => 'HO', 'ho_department' => 'HR', 'area_ho' => 'H.O', 'branch_section' => 'HR']));
    ok($row('Branch As Ho') === null, 'S9 retail account cannot file H.O');

    /* B: bulk */
    $bulk = function ($loc, array $rows) { return ['action' => 'save_bulk_records', 'category' => 'LOST_PRODUCT', 'location' => $loc, 'rows' => $rows]; };
    $base = ['transaction_date' => date('Y-m-d'), 'code' => 'RING-1', 'particular' => 'Ring', 'quantity' => 1, 'charge_amount' => 300];
    $req('audit', $BK, $bulk('HO', [$base + ['ho_department' => 'MANPOWER PLANNING', 'ho_section' => 'MIS', 'control_no' => 'B1'], $base + ['ho_department' => 'HR', 'control_no' => 'B2']]));
    ok($cnt("control_no IN ('B1','B2') AND area_ho='H.O' AND branch_section IN ('MIS','HR')") === 2, 'B1 Bulk H.O saves 2 rows (Dept+Section and Dept only) as area H.O');
    $req('audit', $BK, $bulk('RETAIL', [$base + ['area_ho' => 'MM1', 'branch_section' => 'ASIA', 'control_no' => 'B3']]));
    ok($cnt("control_no='B3' AND area_ho='MM1' AND branch_section='ASIA'") === 1, 'B2 Bulk Retail saves Area + Branch');
    $req('audit', $BK, $bulk('RETAIL', [$base + ['area_ho' => 'MM1', 'branch_section' => 'ASIA', 'control_no' => 'B4'], $base + ['area_ho' => 'MM2', 'branch_section' => 'ASIA', 'control_no' => 'B5']]));
    ok($cnt("control_no IN ('B4','B5')") === 0, 'B3 one bad row -> nothing saved (all-or-nothing)');
    $req('audit', $BK, $bulk('', [$base + ['area_ho' => 'MM1', 'branch_section' => 'ASIA', 'control_no' => 'B6']]));
    ok($cnt("control_no='B6'") === 0, 'B4 Bulk without Location saves nothing');
    /* P: other roles (ADL / Billing cannot enter; section staff + manager can; every role renders without PHP warnings) */
    foreach (['acct' => true, 'mgr' => true, 'billing' => false, 'adl' => false] as $who => $canEnter) {
        [$c, $b] = $req($who, $E);
        ok(($c === 200 && strpos($b, 'acdLocation') !== false) === $canEnter, "P1 $who New Entry " . ($canEnter ? 'opens with Location' : 'is not available') . " (HTTP $c)");
        ok(!preg_match('/Warning: |Fatal error:|Notice: /', $b), "P2 $who New Entry: no PHP warnings");
        [$c, $b] = $req($who, 'charges_monitoring.php?view=records&type=ALL');
        ok(!preg_match('/Warning: |Fatal error:|Notice: /', $b), "P3 $who Records: no PHP warnings (HTTP $c)");
    }
    $req('acct', $E, $entry('Acct Ho', ['location' => 'HO', 'ho_department' => 'MANPOWER PLANNING', 'ho_section' => 'MIS', 'area_ho' => 'H.O', 'branch_section' => 'MIS']));
    $r = $row('Acct Ho'); ok($r && $r['area_ho'] === 'H.O' && $r['branch_section'] === 'MIS' && $r['submitter_section'] === 'ACCOUNTING', 'P4 Accounting staff files H.O (MIS), submitter recorded as ACCOUNTING');
    $req('mgr', $E, $entry('Mgr Retail', ['location' => 'RETAIL', 'area_ho' => 'MM1', 'branch_section' => 'ASIA', 'control_no' => 'P5']));
    ok($row('Mgr Retail') !== null, 'P5 section manager files Retail');
    $req('billing', $E, $entry('Billing Try', ['location' => 'HO', 'ho_department' => 'HR', 'area_ho' => 'H.O', 'branch_section' => 'HR']));
    ok($row('Billing Try') === null, 'P6 Billing account cannot create entries');
    $req('adl', $E, $entry('Adl Try', ['location' => 'RETAIL', 'area_ho' => 'MM1', 'branch_section' => 'ASIA', 'control_no' => 'P7']));
    ok($row('Adl Try') === null, 'P7 ADL account cannot create entries');
} finally {
    if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
    foreach (glob(sys_get_temp_dir() . '/sess_chkhttp*') ?: [] as $f) @unlink($f);
    @mysqli_close($conn ?? null);
    exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
}
echo ($fail ? 'FAILED' : 'PASSED') . " ($pass passed, $fail failed)\n";
exit($fail ? 1 : 0);
