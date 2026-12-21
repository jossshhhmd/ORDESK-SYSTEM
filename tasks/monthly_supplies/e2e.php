<?php
/* Monthly Supplies HTTP e2e (CLI). Scratch DB + scratch session dir + php -S, all removed at the end.
   Never touches monitoring_system data (schema copy only). Run: php tasks/monthly_supplies/e2e.php */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
require_once "$root/helpers/access.php";
require_once "$root/helpers/monthly_supplies.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) { $pass++; echo "PASS: $name\n"; } else { $fail++; echo "FAIL: $name\n"; } }
function one($c, $sql) { $r = $c->query($sql); return $r ? ($r->fetch_row()[0] ?? null) : null; }
function rrmdir($d) { foreach (glob("$d/*") ?: [] as $f) is_dir($f) ? rrmdir($f) : @unlink($f); @rmdir($d); }

$scratch = 'ordesk_e2e_ms_' . bin2hex(random_bytes(4));
$tmp = 'C:/xampp/tmp/' . $scratch; // not the user TEMP dir: its 8.3 "~" path breaks -d session.save_path
@mkdir("$tmp/sess", 0777, true);
$admin = new mysqli('127.0.0.1', 'root', '');
if ($admin->connect_errno) exit("No local MySQL\n");
$proc = null; $port = 0;
try {
    $admin->query("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    exec('"C:/xampp/mysql/bin/mysqldump.exe" -uroot --no-data --skip-triggers monitoring_system > "' . "$tmp/schema.sql" . '"', $o, $rc);
    exec('"C:/xampp/mysql/bin/mysql.exe" -uroot ' . $scratch . ' < "' . "$tmp/schema.sql" . '"', $o, $rc2);
    if ($rc || $rc2) throw new RuntimeException("schema copy failed ($rc/$rc2)");
    $c = new mysqli('127.0.0.1', 'root', '', $scratch);
    $c->set_charset('utf8mb4');
    supply_ensure_schema($c);

    // users (id => [role, dept, branch])
    $users = [
        9001 => ['ADMIN', 'ADMIN', ''], 9002 => ['STAFF', 'ADMIN OFFICE', ''], 9003 => ['STAFF', 'HR', ''],
        9004 => ['RETAIL', 'RETAIL', 'OFAR'], 9005 => ['STAFF', 'ADL', ''], 9006 => ['STAFF', 'PRODUCTION', ''],
        9007 => ['STAFF', 'ACCOUNTING', ''], 9008 => ['STOCK_CONTROL', 'STOCK MANAGEMENT', ''],
    ];
    foreach ($users as $id => [$role, $dept, $br]) {
        $c->query("INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'E2E $id','e2e$id@test.local','$role','$dept','$br','ACTIVE')");
    }
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('E-1','TEST','E2E ITEM ONE','PC',0,10),('E-2','TEST','E2E ITEM TWO','PC',0,10)");
    $i1 = (int)one($c, "SELECT id FROM office_supply_items WHERE item_code='E-1'"); $i2 = $i1 + 1;
    $_SESSION = ['user_id' => 9001, 'role' => 'ADMIN', 'department' => 'ADMIN', 'branch' => ''];
    ms_save_allotment($c, 'SECTION', 'HR', $i1, 2);
    ms_save_allotment($c, 'SECTION', 'Audit', $i2, 1); // belongs to another requester

    // sessions: one file per user, known csrf token
    $sid = []; $csrf = 'e2e-csrf-token';
    session_save_path("$tmp/sess");
    foreach ($users as $id => [$role, $dept, $br]) {
        $sid[$id] = 'e2esess' . $id;
        session_id($sid[$id]);
        session_start(['use_cookies' => 0]);
        $_SESSION = ['user_id' => $id, 'email' => "e2e$id@test.local", 'full_name' => "E2E $id", 'role' => $role, 'department' => $dept, 'branch' => $br, 'csrf_token' => $csrf, 'personnel_epochs' => [$id => 0]];
        session_write_close();
    }

    // php -S on a free port, scratch DB + scratch session dir
    $sock = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)explode(':', stream_socket_get_name($sock, false))[1]; fclose($sock);
    $env = array_merge(getenv(), ['ORDESK_DB_NAME' => $scratch, 'ORDESK_DB_HOST' => '127.0.0.1']);
    $cmd = '"' . PHP_BINARY . '" -d session.save_path="' . "$tmp/sess" . '" -S 127.0.0.1:' . $port . ' -t "' . $root . '"';
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', "$tmp/srv.log", 'w'], 2 => ['file', "$tmp/srv.err", 'w']], $pipes, $root, $env);
    for ($i = 0; $i < 50; $i++) { $f = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($f) { fclose($f); break; } usleep(100000); }

    $http = function ($uid, $method, $path, array $post = [], $withCsrf = true) use ($sid, $port, $csrf) {
        if ($method === 'POST' && $withCsrf) $post['csrf_token'] = $csrf;
        $hdr = "Cookie: ORDESKSESSID={$sid[$uid]}\r\n";
        $opt = ['http' => ['method' => $method, 'header' => $hdr, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]];
        if ($method === 'POST') { $opt['http']['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n"; $opt['http']['content'] = http_build_query($post); }
        $body = @file_get_contents("http://127.0.0.1:$port/$path", false, stream_context_create($opt));
        $h = $http_response_header ?? [];
        $code = isset($h[0]) && preg_match('~ (\d{3})~', $h[0], $m) ? (int)$m[1] : 0;
        $loc = ''; foreach ($h as $l) if (stripos($l, 'Location:') === 0) $loc = trim(substr($l, 9));
        return [$code, $loc, (string)$body];
    };
    $names = [9001 => 'ADMIN editor', 9002 => 'Admin Office editor', 9003 => 'HR requester', 9004 => 'RETAIL/OFAR requester', 9005 => 'ADL', 9006 => 'Production'];

    // 1 GET page, live_notifications, dashboard per role
    foreach ($names as $uid => $n) {
        [$code] = $http($uid, 'GET', 'monthly_supplies.php'); ok($code === 200, "GET monthly_supplies.php = 200 as $n (got $code)");
        [$code, , $body] = $http($uid, 'GET', 'live_notifications.php'); ok($code === 200 && json_decode($body, true) !== null, "GET live_notifications.php = 200 JSON as $n (got $code)");
        [$code] = $http($uid, 'GET', 'dashboard.php?ordesk_ro=1'); ok($code === 200, "GET dashboard.php = 200 as $n (got $code)");
    }

    // 2 CSRF
    [$code] = $http(9001, 'POST', 'monthly_supplies.php', ['action' => 'dismiss_flag', 'flag_id' => 1], false); ok($code === 403, "POST without CSRF = 403 (got $code)");

    // 3 requester issue = 403
    $issue = ['action' => 'issue', 'requester' => 'SECTION|HR', 'receiver_name' => 'Ann', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]];
    [$code] = $http(9003, 'POST', 'monthly_supplies.php', $issue); ok($code === 403, "requester POST issue = 403 (got $code)");
    ok((int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues") === 0, 'requester issue wrote nothing');

    // 4 editor issue valid, then second same month rejected
    [$code, $loc] = $http(9001, 'POST', 'monthly_supplies.php', $issue); ok($code === 302, "editor issue = 302 (got $code, $loc)");
    ok((int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE supply_item_id=$i1 AND status<>'SKIPPED'") === 1 && (int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE movement_type='MONTHLY_ISSUE'") === 1, 'issue wrote 1 issue row + 1 movement');
    ok((float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i1") === 9.0, 'on_hand lowered 10 -> 9');
    [$code, $loc] = $http(9001, 'POST', 'monthly_supplies.php', $issue); ok($code === 302, "second issue answers 302 (got $code)");
    ok((int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE supply_item_id=$i1") === 1 && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$i1") === 9.0, 'second issue same month rejected (no new row, stock unchanged)');

    // 4a bell + confirm receipt: release makes HR's bell item (own section only), Admin Office sees pending kits, HR confirms, item clears
    $bell = function ($uid) use ($http) { [, , $b] = $http($uid, 'GET', 'live_notifications.php'); $j = json_decode($b, true); $m = []; foreach ((array)($j['items'] ?? $j['snapshot']['items'] ?? []) as $it) if (($it['module'] ?? '') === 'MONTHLY_SUPPLIES') $m[] = $it; return $m; };
    $hr = $bell(9003); ok(count($hr) === 1 && $hr[0]['kind'] === 'MS_CONFIRM', 'bell: HR gets one "confirm receipt" item after release (got ' . count($hr) . ')');
    ok(count($bell(9004)) === 0 && count($bell(9006)) === 0, 'bell: other requesters/sections get nothing for HR kit');
    $ao = $bell(9002); ok(count($ao) >= 1 && in_array('MS_PENDING', array_column($ao, 'kind'), true), 'bell: Admin Office sees kits waiting to be released');
    [$code] = $http(9001, 'POST', 'monthly_supplies.php', ['action' => 'confirm_receipt', 'receiver_name' => 'Ann']); ok($code === 403, "editor cannot confirm_receipt = 403 (got $code)");
    [$code] = $http(9003, 'POST', 'monthly_supplies.php', ['action' => 'confirm_receipt', 'receiver_name' => 'Ann Receiver']); ok($code === 302 && (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='HR' AND receiver_name='Ann Receiver'") >= 1, "HR confirm_receipt = 302 + receiver saved (got $code)");
    ok(count($bell(9003)) === 0, 'bell: HR item clears after confirming');

    // 4b batch allotments, date issued, month navigation
    $save = ['action' => 'save_allotments', 'requester' => 'SECTION|Audit', 'qty' => [$i1 => 1]];
    [$code] = $http(9003, 'POST', 'monthly_supplies.php', $save); ok($code === 403, "requester save_allotments = 403 (got $code)");
    [$code] = $http(9001, 'POST', 'monthly_supplies.php', $save); ok($code === 302 && (int)one($c, "SELECT COUNT(*) FROM supply_allotments WHERE requester_name='Audit' AND is_active=1") === 2, "editor save_allotments = 302 + new line added to the seeded one (got $code)");
    $future = ['action' => 'issue', 'requester' => 'SECTION|Audit', 'receiver_name' => 'Ann', 'issued_date' => date('Y-m-d', strtotime('+1 day')), 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]];
    [$code] = $http(9001, 'POST', 'monthly_supplies.php', $future); ok($code === 302 && (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Audit' AND DATE(issued_at)=CURDATE()") >= 1, "form issued_date is ignored, release is stamped today (got $code)");
    foreach (['2026-01', '2099-01', 'junk'] as $p) { [$code] = $http(9001, 'GET', 'monthly_supplies.php?p=' . $p); ok($code === 200, "GET ?p=$p = 200 (got $code)"); }

    // 5 flags
    [$code] = $http(9007, 'POST', 'monthly_supplies.php', ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'x']); ok($code === 403, "flag on other requester's item = 403 (got $code)");
    [$code] = $http(9003, 'POST', 'monthly_supplies.php', ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'ran out']); ok($code === 302 && (int)one($c, "SELECT COUNT(*) FROM supply_runout_flags WHERE status='OPEN'") === 1, "flag on own item = 302 + open flag (got $code)");

    // 6 old request mode no longer reachable for requesters
    foreach ([9004 => 'RETAIL/OFAR requester', 9005 => 'ADL', 9008 => 'Stock Control requester'] as $uid => $n) {
        [$code, $loc] = $http($uid, 'GET', 'admin_supplies.php?mode=request');
        ok($code === 302 && strpos($loc, 'monthly_supplies.php') === 0, "admin_supplies.php?mode=request redirects $n to monthly_supplies.php (got $code '$loc')");
    }
    // Production was never a Supply Requests requester: it must not get the old request page (403 expected)
    [$code, , $body] = $http(9006, 'GET', 'admin_supplies.php?mode=request'); ok($code !== 200, "admin_supplies.php?mode=request not served to Production (got $code)");
} catch (Throwable $e) {
    $fail++; echo "ERROR: " . $e->getMessage() . " @ " . $e->getLine() . "\n";
}
if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
usleep(300000);
$admin->query("DROP DATABASE IF EXISTS `$scratch`");
rrmdir("$tmp/sess"); @unlink("$tmp/schema.sql"); @unlink("$tmp/srv.log"); @unlink("$tmp/srv.err"); @rmdir($tmp);
echo ($fail ? "FAILED" : "OK") . " pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
