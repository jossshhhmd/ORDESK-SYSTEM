<?php
/* Monthly Supplies ROLES + acting-as test (CLI). Scratch DB + scratch session dir + php -S, all removed at the end.
   Never touches monitoring_system data (schema copy only). Run: php tasks/monthly_supplies/roles.php */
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
    $combos = [['ADMIN', 'ADMIN', ''], ['CEO', 'EXECUTIVE', ''], ['MANAGER', 'ADL', ''],
        ['RETAIL', 'RETAIL', 'OBIC'], ['RETAIL', 'RETAIL', 'OFAR'], ['RETAIL', 'RETAIL', 'OGAL'], ['RETAIL', 'RETAIL', 'OMEG'], ['RETAIL', 'RETAIL', 'OMOA'], ['RETAIL', 'RETAIL', 'ORMI'], ['RETAIL', 'RETAIL', 'SWASIA'],
        ['STAFF', 'ACCOUNTING', ''], ['STAFF', 'ADMIN OFFICE', ''], ['STAFF', 'AUDIT', ''], ['STAFF', 'BILLING', ''], ['STAFF', 'CASH MANAGEMENT', ''], ['STAFF', 'CREATIVES / MARKETING', ''], ['STAFF', 'HR', ''], ['STAFF', 'PMMD', ''], ['STAFF', 'PRODUCTION', ''],
        ['STOCK_CONTROL', 'STOCK MANAGEMENT', ''], ['TC', 'PMMD', ''], ['STAFF', 'MIS', ''], ['STAFF', 'STOCK MANAGEMENT', '']];
    $users = []; foreach ($combos as $k => $cb) $users[9101 + $k] = $cb;
    foreach ($users as $id => [$role, $dept, $br]) {
        $c->query("INSERT INTO users (id,full_name,email,role,department,branch,status) VALUES ($id,'E2E $id','e2e$id@test.local','$role','$dept','$br','ACTIVE')");
    }
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('E-1','TEST','E2E ITEM ONE','PC',0,10),('E-2','TEST','E2E ITEM TWO','PC',0,10)");
    $i1 = (int)one($c, "SELECT id FROM office_supply_items WHERE item_code='E-1'"); $i2 = $i1 + 1;
    $_SESSION = ['user_id' => 9001, 'role' => 'ADMIN', 'department' => 'ADMIN', 'branch' => ''];
    ms_save_allotment($c, 'SECTION', 'HR', $i1, 2);
    ms_save_allotment($c, 'SECTION', 'Audit', $i2, 1); // belongs to another requester

    // sessions: normal users + "System Admin acting as" users (session holds the target, plus admin_mode + actor snapshot)
    $sid = []; $csrf = 'e2e-csrf-token';
    session_save_path("$tmp/sess");
    $idx = function ($role, $dept, $br) use ($combos) { foreach ($combos as $k => $cb) if ($cb === [$role, $dept, $br]) return 9101 + $k; return 0; };
    $actors = [9301 => ['STAFF', 'HR', ''], 9302 => ['STAFF', 'AUDIT', ''], 9303 => ['STAFF', 'ADMIN OFFICE', ''], 9304 => ['STOCK_CONTROL', 'STOCK MANAGEMENT', ''], 9305 => ['RETAIL', 'RETAIL', 'OFAR'], 9306 => ['RETAIL', 'RETAIL', 'OGAL']];
    $sessions = []; foreach ($users as $id => $cb) $sessions[$id] = [$id, $cb, null];
    foreach ($actors as $id => $cb) $sessions[$id] = [$idx(...$cb), $cb, ['user_id' => 9101, 'role' => 'ADMIN', 'department' => 'ADMIN', 'branch' => '', 'full_name' => 'E2E Admin', 'email' => 'e2e9101@test.local']];
    foreach ($sessions as $sidKey => [$uid, [$role, $dept, $br], $actor]) {
        $sid[$sidKey] = 'e2esess' . $sidKey;
        session_id($sid[$sidKey]);
        session_start(['use_cookies' => 0]);
        $_SESSION = ['user_id' => $uid, 'email' => "e2e$uid@test.local", 'full_name' => "E2E $uid", 'role' => $role, 'department' => $dept, 'branch' => $br, 'csrf_token' => $csrf, 'personnel_epochs' => [$uid => 0]];
        if ($actor) { $_SESSION['ordesk_admin_mode'] = 1; $_SESSION['ordesk_admin_actor'] = $actor; }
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


    // ---------- helpers ----------
    function info($m) { echo "INFO: $m\n"; }
    $q = function ($sql) use ($c) { return (int)one($c, $sql); };
    $bad = '/(Warning|Notice|Fatal error|Deprecated|Parse error)(<\/b>)?: /';
    $P = function ($uid, array $a, $path = 'monthly_supplies.php') use ($http) { return $http($uid, 'POST', $path, $a); };
    $sectionOf = []; foreach ($combos as $k => [$role, $dept, $br]) { $uid = 9101 + $k; $sectionOf[$uid] = ($role === 'STOCK_CONTROL') ? 'Stock Control' : ($br !== '' ? '' : ms_section_for_department($dept)); }
    $A = ['HR', 'Audit', 'Creatives', 'Production', 'Stock Control']; // sections that get item ONE; every other requester gets item TWO

    // ---------- R0 give every real requester an allotment ----------
    $all = [];
    foreach (ms_fixed_sections() as $s) { ms_save_allotment($c, 'SECTION', $s, in_array($s, $A, true) ? $i1 : $i2, 1); }
    foreach (['OBIC', 'OFAR', 'OGAL', 'OMEG', 'OMOA', 'ORMI', 'SWASIA'] as $b) ms_save_allotment($c, 'BRANCH', $b, $b === 'OFAR' ? $i1 : $i2, 1);
    ms_save_allotment($c, 'SECTION', 'Audit', $i1, 1);
    $c->query("DELETE FROM supply_allotments WHERE requester_name='Audit' AND supply_item_id=$i2");

    // ---------- R1 every real role/department/branch combo x every touched page ----------
    $pages = ['dashboard.php?ordesk_ro=1', 'monthly_supplies.php', 'monthly_supplies.php?tab=allot', 'monthly_supplies.php?tab=stock', 'monthly_supplies.php?tab=history', 'admin_supplies.php', 'hr_inventory_request.php', 'live_notifications.php', 'admin_tickets.php'];
    foreach ($combos as $k => [$role, $dept, $br]) {
        $uid = 9101 + $k; $badU = []; $codes = [];
        foreach ($pages as $pg) { [$code, , $b] = $http($uid, 'GET', $pg); $codes[$pg] = $code; if ($code >= 500 || $code === 0 || preg_match($bad, $b)) $badU[] = "$pg=>$code"; }
        ok(!$badU, "R1 $role / $dept / $br: no 500, no PHP warning on any touched page " . implode(', ', $badU));
        info("R1 $role/$dept/$br  dashboard={$codes[$pages[0]]} monthly={$codes['monthly_supplies.php']} allot-tab-editor=" . ($codes['monthly_supplies.php?tab=allot']) . " old-admin_supplies={$codes['admin_supplies.php']} hr_inventory={$codes['hr_inventory_request.php']}");
    }

    // ---------- R2 each requester sees ONLY its own kit ----------
    foreach ($combos as $k => [$role, $dept, $br]) {
        $uid = 9101 + $k; if (in_array($uid, [9101, 9102 + 0], true) && $role === 'ADMIN') continue;
        $isEditor = ($role === 'ADMIN') || $dept === 'ADMIN OFFICE'; if ($isEditor) continue;
        [, , $b] = $http($uid, 'GET', 'monthly_supplies.php');
        if ($br !== '') { $mine = $br === 'OFAR' ? 'E2E ITEM ONE' : 'E2E ITEM TWO'; $other = $br === 'OFAR' ? 'E2E ITEM TWO' : 'E2E ITEM ONE'; $who = "branch $br"; }
        elseif ($sectionOf[$uid] !== '') { $in = in_array($sectionOf[$uid], $A, true); $mine = $in ? 'E2E ITEM ONE' : 'E2E ITEM TWO'; $other = $in ? 'E2E ITEM TWO' : 'E2E ITEM ONE'; $who = "section {$sectionOf[$uid]}"; }
        else { ok(strpos($b, 'E2E ITEM') === false, "R2 unlinked $role/$dept sees no kit at all"); continue; }
        ok(strpos($b, $mine) !== false && strpos($b, $other) === false, "R2 $who ($role/$dept) sees own item and not another requester's");
    }

    // ---------- R3 acting-as: System Admin switched into another user ----------
    $act = ['HR' => 9301, 'Audit' => 9302, 'Admin Office' => 9303, 'Stock Control' => 9304, 'Branch OFAR' => 9305, 'Branch OGAL' => 9306];
    // 9301 acting as HR staff, 9302 Audit, 9303 Admin Office (editor), 9304 Stock Control, 9305 OFAR retail, 9306 OGAL retail
    [$code, , $b] = $http(9301, 'GET', 'monthly_supplies.php'); ok($code === 200 && strpos($b, 'E2E ITEM ONE') !== false && strpos($b, 'E2E ITEM TWO') === false, "R3 acting as HR: sees HR kit only (got $code)");
    info('R3 acting-as banner present on Monthly Supplies: ' . ((stripos($b, 'acting as') !== false || stripos($b, 'admin access') !== false) ? 'yes' : 'no marker found'));
    $s0 = (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues");
    [$code] = $P(9301, ['action' => 'issue', 'requester' => 'SECTION|HR', 'receiver_name' => 'Hax', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); ok($code === 403 && (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues") === $s0, "R3 System Admin acting as HR cannot issue (admin power must not leak) got $code");
    [$code] = $P(9301, ['action' => 'save_allotment', 'requester' => 'SECTION|HR', 'supply_item_id' => $i2, 'qty_per_month' => 9]); ok($code === 403, "R3 acting as HR cannot edit allotments (got $code)");
    [$code] = $P(9301, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'acting flag']); ok($code === 302 && (int)one($c, "SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='HR' AND flagged_by=9301") + (int)one($c, "SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='HR'") >= 1, "R3 acting as HR can flag its own item (got $code)");
    [$code, , $b] = $http(9302, 'GET', 'monthly_supplies.php'); ok($code === 200 && strpos($b, 'E2E ITEM ONE') !== false, "R3 acting as Audit sees the Audit kit (got $code)");
    [$code] = $P(9303, ['action' => 'issue', 'requester' => 'SECTION|HR', 'receiver_name' => 'Ann', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); ok($code === 302 && (int)one($c, "SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='HR'") === 1, "R3 acting as Admin Office CAN issue (got $code)");
    [$code] = $P(9304, ['action' => 'issue', 'requester' => 'SECTION|HR', 'receiver_name' => 'Hax', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); ok($code === 403, "R3 acting as Stock Control cannot issue (got $code)");
    [$code, , $b] = $http(9305, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'E2E ITEM ONE') !== false && strpos($b, 'E2E ITEM TWO') === false, 'R3 acting as OFAR branch sees OFAR kit only');
    [$code, , $b] = $http(9306, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'E2E ITEM TWO') !== false && strpos($b, 'E2E ITEM ONE') === false, 'R3 acting as OGAL branch sees OGAL kit only');
    foreach ([9301, 9302, 9303, 9304, 9305, 9306] as $u) foreach (['dashboard.php?ordesk_ro=1', 'admin_supplies.php', 'monthly_supplies.php?tab=allot', 'live_notifications.php'] as $pg) { [$code, , $b] = $http($u, 'GET', $pg); ok($code < 500 && !preg_match($bad, $b), "R3 acting session $u GET $pg clean (got $code)"); }

    // ---------- R4 PHP error log of the whole run ----------
    $log = (string)@file_get_contents("$tmp/srv.err") . (string)@file_get_contents("$tmp/srv.log");
    preg_match_all('/PHP (Warning|Notice|Fatal error|Deprecated)[^\n]*/', $log, $mm);
    ok(!$mm[0], 'R4 server error log has no PHP warning/notice/fatal: ' . implode(' || ', array_slice(array_unique($mm[0]), 0, 6)));
} catch (Throwable $e) {
    $fail++; echo "ERROR: " . $e->getMessage() . " @ " . $e->getLine() . "\n";
}
if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
usleep(300000);
$admin->query("DROP DATABASE IF EXISTS `$scratch`");
rrmdir("$tmp/sess"); @unlink("$tmp/schema.sql"); @unlink("$tmp/srv.log"); @unlink("$tmp/srv.err"); @rmdir($tmp);
echo ($fail ? "FAILED" : "OK") . " pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
