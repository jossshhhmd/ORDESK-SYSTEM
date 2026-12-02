<?php
/* Employment Duration card render test (CLI). Scratch DB + private php -S per profile + headless Edge via CDP (cdp.js).
   Fake login = prepend_env.php (env ORDESK_TEST_USER). Everything (DB, servers, edge, profile dir) is removed at the end.
   Run: php tasks/directory-duration-ui/check_render.php */
if (PHP_SAPI !== 'cli') exit('CLI only');
$root = dirname(__DIR__, 2); $bin = 'C:/xampp/mysql/bin'; $db = 'ordesk_chk_dur_' . bin2hex(random_bytes(4));
$created = false; $procs = []; $edge = null; $prof = sys_get_temp_dir() . '/ordesk_edge_' . bin2hex(random_bytes(3));
function run_sql($c, $sql) { mysqli_multi_query($c, $sql); do { if ($r = mysqli_store_result($c)) mysqli_free_result($r); } while (mysqli_more_results($c) && mysqli_next_result($c)); }
$phpErr = [];
try {
    exec("\"$bin/mysql.exe\" -uroot -e \"CREATE DATABASE `$db` CHARACTER SET utf8mb4\""); $created = true;
    exec("\"$bin/mysqldump.exe\" -uroot --no-data --skip-comments monitoring_system | \"$bin/mysql.exe\" -uroot $db");
    $conn = mysqli_connect('localhost', 'root', '', $db); mysqli_query($conn, "SET SESSION sql_mode=''");
    $mis = file_get_contents("$root/migrations/V2_967_mis_directory.sql");
    $ao = str_replace(['mis_directory_status_ledger', 'mis_directory', 'mis_personnel_links', 'mis_personnel_schema', '2967'], ['admin_office_directory_status_ledger', 'admin_office_directory', 'admin_office_personnel_links', 'admin_office_personnel_schema', '2965'], $mis);
    run_sql($conn, $mis); run_sql($conn, $ao); mysqli_query($conn, "INSERT IGNORE INTO audit_personnel_schema (version) VALUES (2688)");
    foreach (['mis_directory', 'admin_office_directory'] as $t) if (!mysqli_fetch_assoc(mysqli_query($conn, "SHOW COLUMNS FROM $t LIKE 'educational_attainment'"))) run_sql($conn, "ALTER TABLE $t ADD COLUMN educational_attainment VARCHAR(160) NOT NULL DEFAULT '' AFTER position;");
    $users = ['aud' => [11, 'Audit TC', 'TC', 'AUDIT'], 'mis' => [12, 'MIS TC', 'TC', 'MIS'], 'ao' => [13, 'AO TC', 'TC', 'ADMIN OFFICE']];
    $U = [];
    foreach ($users as $k => [$id, $n, $role, $dept]) {
        mysqli_query($conn, "INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'$n','u$id@test.local','$role','$dept','','ACTIVE')");
        $U[$k] = ['user_id' => $id, 'email' => "u$id@test.local", 'full_name' => $n, 'role' => $role, 'department' => $dept, 'branch' => ''];
    }
    $U['act'] = $U['aud'] + ['acting_admin_id' => 1, 'admin_actor_id' => 1, 'acting_as_user_id' => 11]; $U['act']['user_id'] = 11;
    $pos = ['Audit Clerk (Internal)', 'Audit Clerk (External)', 'Audit Team Coordinator', 'Auditor (Internal)'];
    $seed = function ($t) use ($conn, $pos) {
        for ($i = 1; $i <= 14; $i++) {
            $hire = sprintf('%d-%02d-%02d', 2019 + $i % 6, 1 + $i % 12, 1 + $i % 27); $st = 'ACTIVE'; $res = 'NULL'; $awol = 'NULL'; $term = 'NULL';
            if ($i % 5 === 0) { $st = 'RESIGN'; $res = "'2026-02-10'"; } elseif ($i === 7) { $st = 'AWOL'; $awol = "'2025-09-01'"; } elseif ($i === 9) { $st = 'TERMINATED'; $term = "'2025-11-03'"; }
            $name = $i === 1 ? 'Zed Longname Averylongsurnamewithoutspaces Montenegro-Villanueva' : "Person $i Tester"; $p = $pos[$i % 4];
            mysqli_query($conn, "INSERT INTO $t (employee_code,full_name,date_hired,status,resignation_date,awol_date,termination_date,position,source) VALUES ('E" . (1000 + $i) . "','$name','$hire','$st',$res,$awol,$term,'$p','MANUAL')");
        }
    };
    foreach (['audit_directory', 'mis_directory', 'admin_office_directory'] as $t) $seed($t);
    $ports = ['aud' => 8141, 'mis' => 8142, 'ao' => 8143, 'act' => 8144];
    foreach ($ports as $who => $port) {
        putenv('ORDESK_DB_NAME=' . $db); putenv('ORDESK_TEST_USER=' . json_encode($U[$who]));
        $cmd = '"' . PHP_BINARY . '" -d "auto_prepend_file=' . __DIR__ . '/prepend_env.php" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
        $procs[] = proc_open($cmd, [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
    }
    usleep(2000000);
    $get = function ($port, $path) use (&$phpErr) {
        $b = (string)@file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 60]]));
        $c = 0; if (!empty($http_response_header) && preg_match('#HTTP/\S+ (\d+)#', $http_response_header[0], $m)) $c = (int)$m[1];
        if (preg_match('#(Warning|Notice|Deprecated|Fatal error|Parse error)</b>:|^(Warning|Notice|Deprecated|Fatal error): #m', $b, $m)) $phpErr[] = "$port $path: " . substr($b, strpos($b, $m[0]), 200);
        return [$c, $b];
    };
    echo "== HTTP ==\n";
    foreach (['aud' => 'audit_directory.php', 'mis' => 'mis_directory.php', 'ao' => 'admin_office_directory.php', 'act' => 'audit_directory.php'] as $who => $page) {
        [$c, $b] = $get($ports[$who], $page);
        echo ($c === 200 && strpos($b, 'data-directory-tenure') !== false ? 'PASS' : 'FAIL') . "  $who $page HTTP $c, tenure card present\n";
        [$c, $b] = $get($ports[$who], $page . '?view=export');
        echo ($c === 200 ? 'PASS' : 'FAIL') . "  $who export view HTTP $c\n";
    }
    echo ($phpErr ? 'FAIL  ' . implode(' | ', $phpErr) : 'PASS  no PHP warnings in HTTP responses') . "\n";
    $edgeExe = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
    $edge = proc_open('"' . $edgeExe . '" --headless=new --disable-gpu --no-first-run --remote-debugging-port=9333 --user-data-dir="' . $prof . '" about:blank', [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $p2);
    usleep(3000000);
    $o = []; exec('node "' . __DIR__ . '/cdp.js" ' . $ports['aud'] . ' ' . $ports['mis'] . ' ' . $ports['ao'] . ' ' . $ports['act'] . ' "' . __DIR__ . '" 2>&1', $o);
    echo implode("\n", $o) . "\n";
} catch (Throwable $e) { echo "FAIL  exception: " . $e->getMessage() . "\n"; }
finally {
    foreach ($procs as $p) if ($p) { $st = proc_get_status($p); exec('taskkill /F /T /PID ' . $st['pid'] . ' 2>NUL'); proc_close($p); }
    if ($edge) { $st = proc_get_status($edge); exec('taskkill /F /T /PID ' . $st['pid'] . ' 2>NUL'); proc_close($edge); }
    if ($created) exec("\"$bin/mysql.exe\" -uroot -e \"DROP DATABASE IF EXISTS `$db`\"");
    usleep(800000); exec('cmd /c rmdir /s /q "' . str_replace('/', '\\', $prof) . '" 2>NUL');
}

