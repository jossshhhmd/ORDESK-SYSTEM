<?php
/* Monthly Supplies DEEP test (CLI). Scratch DB + scratch session dir + php -S, all removed at the end.
   Never touches monitoring_system data (schema copy only). Run: php tasks/monthly_supplies/deep.php */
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
        9007 => ['STAFF', 'ACCOUNTING', ''], 9008 => ['STOCK_CONTROL', 'STOCK MANAGEMENT', ''], 9009 => ['STAFF', 'EXECUTIVE', ''], 9010 => ['MANAGER', 'MIS', ''], 9011 => ['STAFF', 'CASH MANAGEMENT', ''], 9012 => ['STAFF', 'STOCK MANAGEMENT', ''], 9013 => ['TC', 'PMMD', ''],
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

    // ---------- helpers ----------
    function info($m) { echo "INFO: $m\n"; }
    $q = function ($sql) use ($c) { return (int)one($c, $sql); };
    $snap = function () use ($c) {
        $o = []; foreach (['supply_allotments', 'supply_monthly_issues', 'supply_runout_flags', 'office_supply_movements', 'office_supply_requests'] as $t) $o[] = one($c, "SELECT COUNT(*) FROM $t");
        $o[] = one($c, "SELECT ROUND(SUM(on_hand_qty),2) FROM office_supply_items"); return implode('|', $o);
    };
    $bad = '/(Warning|Notice|Fatal error|Deprecated|Parse error)(<\/b>)?: /';
    $P = function ($uid, array $a, $path = 'monthly_supplies.php') use ($http) { return $http($uid, 'POST', $path, $a); };
    $stock = function ($id) use ($c) { return (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$id"); };
    $cur = date('Y-m'); $today = date('Y-m-d');
    $editors = [9001, 9002]; $nonEditors = [9003, 9004, 9005, 9006, 9007, 9008, 9009, 9010, 9011, 9012, 9013]; $allUids = array_merge($editors, $nonEditors);
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('E-3','TEST','E2E ITEM THREE','PC',0,1)");
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty,is_active) VALUES ('E-4','TEST','E2E ITEM INACTIVE','PC',0,5,0)");
    $i3 = $q("SELECT id FROM office_supply_items WHERE item_code='E-3'"); $i4 = $q("SELECT id FROM office_supply_items WHERE item_code='E-4'");
    $codes = [];

    // ---------- S1 setup: Admin Office creates every section/branch via add_requester ----------
    $setup = ['SECTION|Treasury' => $i1, 'BRANCH|OFAR' => $i1, 'SECTION|Production' => $i1, 'SECTION|Stock Control' => $i1, 'SECTION|MIS' => $i2, 'SECTION|Stock Management' => $i2, 'SECTION|PMMD' => $i2];
    foreach ($setup as $rq => $it) { [$t, $n] = explode('|', $rq); [$code] = $P(9002, ['action' => 'add_requester', 'requester_type' => $t, 'requester_name' => $n, 'supply_item_id' => $it, 'qty_per_month' => 2]); ok($code === 302 && $q("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='" . $c->real_escape_string($n) . "' AND is_active=1") === 1, "S1 Admin Office add_requester $rq (got $code)"); }

    // ---------- S2 every role x every URL: no 500, no PHP warnings ----------
    $urls = ['monthly_supplies.php', 'monthly_supplies.php?tab=allot', 'monthly_supplies.php?tab=stock', 'monthly_supplies.php?tab=history', 'monthly_supplies.php?tab=issue&r=SECTION%7CHR', 'monthly_supplies.php?tab=issue&r=SECTION%7CHR&f=pending',
        'monthly_supplies.php?tab=issue&r=garbage', 'monthly_supplies.php?tab=allot&r=BRANCH%7CNOPE', 'monthly_supplies.php?f=none', 'monthly_supplies.php?f=zzz', 'monthly_supplies.php?p=2026-01', 'monthly_supplies.php?p[]=x', 'monthly_supplies.php?r[]=x', 'monthly_supplies.php?report=999999', 'monthly_supplies.php?tab=zzz', 'monthly_supplies.php?add=1&tab=allot'];
    foreach ($allUids as $u) {
        $badU = [];
        foreach ($urls as $url) { [$code, , $body] = $http($u, 'GET', $url); if ($code !== 200 || preg_match($bad, $body)) $badU[] = "$url=>$code"; }
        ok(!$badU, "S2 GET matrix clean for user $u: " . implode(', ', $badU));
    }

    // ---------- S3 who sees what ----------
    [, , $b] = $http(9001, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'Monthly Supplies') !== false, 'S3 editor page renders');
    [, , $b] = $http(9003, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'E2E ITEM ONE') !== false, 'S3 HR requester sees own item'); ok(strpos($b, 'E2E ITEM TWO') === false, 'S3 HR requester does NOT see another section item');
    [, , $b] = $http(9003, 'GET', 'monthly_supplies.php?tab=issue&r=SECTION%7CAudit'); ok(strpos($b, 'E2E ITEM TWO') === false, 'S3 requester ?r=Audit shows nothing of Audit (IDOR)');
    [, , $b] = $http(9003, 'GET', 'monthly_supplies.php?tab=history'); ok(strpos($b, 'Issue kit') === false, 'S3 requester ?tab=history shows no editor history');
    [, , $b] = $http(9004, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'E2E ITEM ONE') !== false, 'S3 Branch OFAR requester sees own kit');
    [, , $b] = $http(9009, 'GET', 'monthly_supplies.php'); $m = strpos($b, '<main'); info('S3 unlinked EXECUTIVE page text: ' . substr(trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('~<(script|style)[^>]*>.*?</\1>~s', '', substr($b, $m ?: 0))))), 0, 200));
    foreach ($allUids as $u) { [, , $b] = $http($u, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'Telegram ADL Setup') === false && strpos($b, 'admin_supplies.php?mode=request') === false, "S3 sidebar of user $u has no retired Supply Requests / Telegram ADL links"); }
    foreach ([9001, 9002, 9003, 9004, 9006, 9007, 9008, 9010, 9011, 9012, 9013] as $u) { [, , $b] = $http($u, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'Monthly Supplies') !== false, "S3 user $u sees the Monthly Supplies menu/page title"); }
    foreach ([9005, 9009] as $u) { [, , $b] = $http($u, 'GET', 'dashboard.php?ordesk_ro=1'); info("S3 user $u (ADL/EXECUTIVE) dashboard has Monthly Supplies link: " . (strpos($b, 'monthly_supplies.php') !== false ? 'yes' : 'no')); }

    // ---------- S4 flags ----------
    [$code] = $P(9002, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'x']); ok($code === 403, "S4 editor cannot flag (got $code)");
    [$code] = $P(9009, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'x']); ok($code === 403, "S4 unlinked user cannot flag (got $code)");
    [$code] = $P(9003, ['action' => 'flag', 'supply_item_id' => $i2, 'note' => 'x']); ok($code === 403, "S4 HR cannot flag Audit's item (got $code)");
    [$code] = $P(9003, ['action' => 'flag', 'supply_item_id' => 999999, 'note' => 'x']); ok($code === 403, "S4 flag nonexistent item = 403 (got $code)");
    [$code] = $P(9003, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => '<i>ran out</i>']); ok($code === 302 && $q("SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='HR' AND status='OPEN'") === 1, "S4 HR flag ok (got $code)");
    $P(9003, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'again']); ok($q("SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='HR'") === 1, 'S4 duplicate open flag rejected');
    $P(9011, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => str_repeat('N', 1000)]); ok($q("SELECT MAX(CHAR_LENGTH(note)) FROM supply_runout_flags WHERE requester_name='Treasury'") === 255, 'S4 long note truncated to 255');
    [$code] = $P(9003, ['action' => 'flag', 'supply_item_id' => [1, 2], 'note' => 'x']); ok($code !== 500 && $q("SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='HR'") === 1, "S4 array item id does not create a flag (got $code)");
    [, , $b] = $http(9002, 'GET', 'monthly_supplies.php'); ok(strpos($b, '<i>ran out</i>') === false, 'S4 flag note is escaped in the editor view');
    $f1 = $q("SELECT id FROM supply_runout_flags WHERE requester_name='HR'"); $f2 = $q("SELECT id FROM supply_runout_flags WHERE requester_name='Treasury'");
    info('S4 a flag before any kit is issued this month is accepted (server does not require an issued kit)');

    // ---------- S5 unauthorized POSTs: every editor action by every non-editor ----------
    $acts = [['action' => 'save_allotment', 'requester' => 'SECTION|HR', 'supply_item_id' => $i2, 'qty_per_month' => 5], ['action' => 'save_allotments', 'requester' => 'SECTION|HR', 'qty' => [$i2 => 5]],
        ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Hack', 'supply_item_id' => $i1, 'qty_per_month' => 3],
        ['action' => 'issue', 'requester' => 'SECTION|HR', 'receiver_name' => 'Hax', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]],
        ['action' => 'issue_extra', 'flag_id' => $f1, 'qty' => 1, 'receiver_name' => 'Hax'], ['action' => 'dismiss_flag', 'flag_id' => $f1]];
    $s0 = $snap(); $leak = [];
    foreach ($nonEditors as $u) foreach ($acts as $a) { [$code] = $P($u, $a); if ($code !== 403) $leak[] = "$u:{$a['action']}=$code"; }
    ok(!$leak && $snap() === $s0, 'S5 all editor actions are 403 for all non-editors, DB unchanged ' . implode(',', $leak));

    // ---------- S6 allotment validation (editor) ----------
    $P(9001, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Temp', 'supply_item_id' => $i1, 'qty_per_month' => 1]);
    $tq = function () use ($c, $i1) { $r = $c->query("SELECT qty_per_month, is_active FROM supply_allotments WHERE requester_name='Temp' AND supply_item_id=$i1")->fetch_row(); return $r ? ((float)$r[0]) . '/' . $r[1] : ''; };
    ok($tq() === '1/1', 'S6 Temp starts at 1/active (' . $tq() . ')');
    foreach (['negative' => -1, 'too big' => 100000, 'inf' => '1e999'] as $lbl => $v) { $P(9001, ['action' => 'save_allotment', 'requester' => 'SECTION|Temp', 'supply_item_id' => $i1, 'qty_per_month' => $v]); ok($tq() === '1/1', "S6 save_allotment $lbl rejected (" . $tq() . ')'); }
    [$code] = $P(9001, ['action' => 'save_allotment', 'requester' => 'SECTION|Temp', 'supply_item_id' => $i1, 'qty_per_month' => [5]]); ok($code === 302, "S6 array qty does not crash (got $code)");
    info('S6 array qty_per_month stored as: ' . $tq());
    $P(9001, ['action' => 'save_allotment', 'requester' => 'SECTION|Temp', 'supply_item_id' => $i1, 'qty_per_month' => 1]);
    $cnt = $q("SELECT COUNT(*) FROM supply_allotments");
    foreach ([$i4, 999999, 0, -5] as $id) $P(9001, ['action' => 'save_allotment', 'requester' => 'SECTION|Temp', 'supply_item_id' => $id, 'qty_per_month' => 1]);
    ok($q("SELECT COUNT(*) FROM supply_allotments") === $cnt, 'S6 inactive / missing / zero / negative item ids rejected');
    foreach ([['FOO', 'X'], ['SECTION', ''], ['SECTION', '   '], ['SECTION', str_repeat('A', 81)], ['', 'X']] as [$t, $n]) $P(9001, ['action' => 'add_requester', 'requester_type' => $t, 'requester_name' => $n, 'supply_item_id' => $i1, 'qty_per_month' => 1]);
    ok($q("SELECT COUNT(*) FROM supply_allotments") === $cnt, 'S6 bad type / empty / blank / 81-char names rejected');
    $P(9001, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Zero', 'supply_item_id' => $i1, 'qty_per_month' => 0]); ok($q("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='Zero'") === 0, 'S6 add_requester with qty 0 rejected');
    $P(9001, ['action' => 'save_allotments', 'requester' => 'SECTION|Temp', 'qty' => [$i1 => 3, 999999 => 2]]); ok($tq() === '1/1', 'S6 save_allotments is atomic: one bad line rolls back all (' . $tq() . ')');
    [$code] = $P(9001, ['action' => 'save_allotments', 'requester' => 'SECTION|Temp', 'qty' => []]); ok($code === 302 && $tq() === '1/1', 'S6 save_allotments with nothing = no change');
    $P(9001, ['action' => 'save_allotments', 'requester' => 'SECTION|Temp', 'qty' => [$i1 => 0]]); ok($tq() === '0/0', 'S6 qty 0 switches the line off (' . $tq() . ')');
    $P(9001, ['action' => 'save_allotments', 'requester' => 'SECTION|Temp', 'qty' => [$i1 => 2.5]]); ok($tq() === '2.5/1', 'S6 re-activating with 2.5 works (' . $tq() . ')');
    $P(9001, ['action' => 'save_allotment', 'requester' => 'SECTION|Temp', 'supply_item_id' => $i1, 'qty_per_month' => 'abc']); info('S6 typing letters as qty is stored as ' . $tq() . ' (text turns the line off)');
    $P(9001, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => '<script>alert(1)</script>', 'supply_item_id' => $i1, 'qty_per_month' => 1]);
    foreach (['monthly_supplies.php', 'monthly_supplies.php?tab=allot&r=SECTION%7C%3Cscript%3Ealert%281%29%3C%2Fscript%3E', 'monthly_supplies.php?tab=issue&r=SECTION%7C%3Cscript%3Ealert%281%29%3C%2Fscript%3E'] as $u) { [, , $b] = $http(9001, 'GET', $u); ok(strpos($b, '<script>alert(1)</script>') === false, "S6 XSS requester name escaped on $u"); }

    // ---------- S7 issue validation (HR: allot item1 qty 2, stock 10) ----------
    $hr = ['action' => 'issue', 'requester' => 'SECTION|HR', 'receiver_name' => 'Ann', 'lines' => [$i1 => ['issue' => 1, 'qty' => 2]]];
    $mut = function ($m) use ($hr, $i1) { $a = $hr; foreach ($m as $k => $v) { if ($k === 'qty') $a['lines'][$i1]['qty'] = $v; elseif ($k === 'untick') $a['lines'][$i1]['issue'] = 0; else $a[$k] = $v; } return $a; };
    $cases = ['over allotment' => ['qty' => 3], 'zero qty' => ['qty' => 0], 'negative qty' => ['qty' => -1], 'text qty' => ['qty' => 'abc'], 'inf qty' => ['qty' => '1e999'], 'nothing ticked' => ['untick' => 1], 'empty receiver' => ['receiver_name' => ''], 'blank receiver' => ['receiver_name' => "  \t "], 'receiver 121 chars' => ['receiver_name' => str_repeat('R', 121)],
        'date 2026-02-30' => ['issued_date' => '2026-02-30'], 'date text' => ['issued_date' => 'abc'], 'date future' => ['issued_date' => date('Y-m-d', strtotime('+1 day'))], 'date before month' => ['issued_date' => date('Y-m-d', strtotime(date('Y-m-01') . ' -1 day'))],
        'unknown requester' => ['requester' => 'SECTION|Nobody'], 'bad type' => ['requester' => 'FOO|HR'], 'array requester' => ['requester' => ['SECTION', 'HR']], 'lines not array' => ['lines' => 'x'], 'no lines' => ['lines' => []]];
    foreach ($cases as $lbl => $m) { $s = $snap(); [$code] = $P(9002, $mut($m)); ok($code !== 500 && $snap() === $s, "S7 issue rejected cleanly: $lbl (code $code, DB " . ($snap() === $s ? 'unchanged' : 'CHANGED') . ')'); }
    $a = $hr; $a['lines'][$i2] = ['issue' => 1, 'qty' => 1]; $P(9002, $a); // item not in HR kit must be ignored
    ok($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='HR' AND supply_item_id=$i2") === 0 && $stock($i2) === 10.0 && $stock($i1) === 8.0, 'S7 foreign item id in lines ignored; HR kit issued 2 of item 1 (stock 10 -> 8)');
    $P(9002, $hr); ok($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='HR'") === 1 && $stock($i1) === 8.0, 'S7 same-month re-issue blocked');
    $P(9001, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Multi', 'supply_item_id' => $i1, 'qty_per_month' => 2]); $P(9001, ['action' => 'save_allotment', 'requester' => 'SECTION|Multi', 'supply_item_id' => $i3, 'qty_per_month' => 5]);
    $s = $snap(); $P(9001, ['action' => 'issue', 'requester' => 'SECTION|Multi', 'receiver_name' => 'Zed', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1], $i3 => ['issue' => 1, 'qty' => 2]]]); ok($snap() === $s, 'S7 multi-line issue is all-or-nothing (2nd line over stock rolls back 1st)');
    $P(9001, ['action' => 'issue', 'requester' => 'SECTION|Multi', 'receiver_name' => '<b>Zed</b>', 'lines' => [$i1 => ['issue' => 0, 'qty' => 1, 'reason' => 'Not needed'], $i3 => ['issue' => 1, 'qty' => 1]]]);
    ok($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Multi' AND status='SKIPPED'") === 1 && $q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Multi' AND status='ISSUED'") === 1 && $stock($i3) === 0.0, 'S7 skip-with-reason + issue writes SKIPPED + ISSUED, stock 1 -> 0');
    $P(9001, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Multi2', 'supply_item_id' => $i3, 'qty_per_month' => 1]); $s = $snap();
    $P(9001, ['action' => 'issue', 'requester' => 'SECTION|Multi2', 'receiver_name' => 'Y', 'lines' => [$i3 => ['issue' => 1, 'qty' => 1]]]); ok($snap() === $s, 'S7 issuing from an empty shelf is rejected');
    ok($q("SELECT COUNT(*) FROM office_supply_items WHERE on_hand_qty < 0") === 0, 'S7 stock never negative');
    foreach (['monthly_supplies.php?tab=history', 'monthly_supplies.php?tab=issue&r=SECTION%7CMulti'] as $u) { [, , $b] = $http(9001, 'GET', $u); ok(strpos($b, '<b>Zed</b>') === false, "S7 receiver name escaped on $u"); }
    [, , $b] = $http(9003, 'GET', 'monthly_supplies.php'); ok(strpos($b, 'Ann') !== false, 'S7 requester sees the receiver of their own issued kit');

    // ---------- S8 extras & flags ----------
    $x = ['action' => 'issue_extra', 'flag_id' => $f1, 'qty' => 1, 'receiver_name' => 'Ann'];
    foreach (['missing flag' => ['flag_id' => 999999], 'zero qty' => ['qty' => 0], 'negative' => ['qty' => -2], 'over stock' => ['qty' => 999], 'no receiver' => ['receiver_name' => ''], 'future date' => ['issued_date' => date('Y-m-d', strtotime('+2 day'))], 'array flag id' => ['flag_id' => []]] as $lbl => $m) { $s = $snap(); [$code] = $P(9002, array_merge($x, $m)); ok($code !== 500 && $snap() === $s, "S8 issue_extra rejected cleanly: $lbl (code $code)"); }
    [$code] = $P(9002, $x); ok($code === 302 && one($c, "SELECT status FROM supply_runout_flags WHERE id=$f1") === 'RESOLVED' && $stock($i1) === 7.0 && $q("SELECT COUNT(*) FROM office_supply_movements WHERE movement_type='EXTRA_ISSUE'") === 1, 'S8 issue_extra resolves the flag, stock 8 -> 7, EXTRA_ISSUE movement');
    $s = $snap(); $P(9002, $x); ok($snap() === $s, 'S8 second issue_extra on the resolved flag rejected');
    $P(9002, ['action' => 'dismiss_flag', 'flag_id' => $f2]); ok(one($c, "SELECT status FROM supply_runout_flags WHERE id=$f2") === 'DISMISSED', 'S8 dismiss_flag');
    $s = $snap(); $P(9002, ['action' => 'dismiss_flag', 'flag_id' => $f2]); $P(9002, array_merge($x, ['flag_id' => $f2])); ok($snap() === $s, 'S8 dismiss twice / extra on a dismissed flag rejected');
    $P(9011, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'again']); ok($q("SELECT COUNT(*) FROM supply_runout_flags WHERE requester_name='Treasury' AND status='OPEN'") === 1, 'S8 requester can flag again after a dismissal');
    $P(9003, ['action' => 'flag', 'supply_item_id' => $i1, 'note' => 'old month', 'p' => '2026-01']); $f3 = $q("SELECT id FROM supply_runout_flags WHERE requester_name='HR' AND status='OPEN'");
    info('S8 requester flag with p=2026-01 stored with period: ' . one($c, "SELECT period FROM supply_runout_flags WHERE id=$f3"));
    $P(9002, ['action' => 'issue_extra', 'flag_id' => $f3, 'qty' => 1, 'receiver_name' => 'Ann', 'issued_date' => $today]); ok(one($c, "SELECT period FROM supply_monthly_issues WHERE kind='EXTRA' ORDER BY id DESC LIMIT 1") === one($c, "SELECT period FROM supply_runout_flags WHERE id=$f3"), 'S8 extra is booked to the FLAG period, not the viewed month');

    // ---------- S9 periods ----------
    $P(9002, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Past', 'supply_item_id' => $i1, 'qty_per_month' => 1]);
    $P(9002, ['action' => 'issue', 'requester' => 'SECTION|Past', 'receiver_name' => 'Q', 'p' => '2099-01', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); ok(one($c, "SELECT period FROM supply_monthly_issues WHERE requester_name='Past'") === $cur, 'S9 POST p=2099-01 falls back to the current month, never a future period');
    $P(9002, ['action' => 'issue', 'requester' => 'SECTION|Past', 'receiver_name' => 'Q', 'p' => '2026-01', 'issued_date' => '2026-01-15', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); ok($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Past' AND period='2026-01' AND status='ISSUED'") === 1, 'S9 past month (2026-01) issue with a date in that month works');
    $P(9002, ['action' => 'issue', 'requester' => 'SECTION|Past', 'receiver_name' => 'Q', 'p' => '2025-12', 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); ok($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Past'") === 2, 'S9 p=2025-12 (before 2026-01) falls back to the current month = already issued, rejected');
    $P(9002, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Late', 'supply_item_id' => $i1, 'qty_per_month' => 1]);
    $P(9002, ['action' => 'issue', 'requester' => 'SECTION|Late', 'receiver_name' => 'Q', 'p' => '2026-01', 'issued_date' => $today, 'lines' => [$i1 => ['issue' => 1, 'qty' => 1]]]); info('S9 kit for 2026-01 with Date issued = today (a later month): ' . ($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Late'") ? 'ACCEPTED (backfill allowed)' : 'rejected'));

    // ---------- S10 old Supply Requests flow is dead, neighbours still load ----------
    $s = $snap();
    foreach ([9003, 9004, 9005, 9008, 9010] as $u) foreach ([['action' => 'create_request', 'purpose' => 'x', 'qty' => [$i1 => 1]], ['action' => 'adl_decision', 'request_id' => 1, 'decision' => 'APPROVED']] as $a) { [$code] = $P($u, $a, 'admin_supplies.php'); $codes[] = $code; }
    ok($snap() === $s && $q("SELECT COUNT(*) FROM office_supply_requests") === 0, 'S10 create_request / adl_decision from requester + ADL accounts write nothing (codes ' . implode(',', array_unique($codes)) . ')');
    foreach ($editors as $u) foreach (['admin_supplies.php', 'admin_supplies.php?mode=request', 'admin_supplies.php?mode=stock', 'admin_supplies.php?view=requests'] as $url) { [$code, , $b] = $http($u, 'GET', $url); ok($code !== 500 && !preg_match($bad, $b), "S10 editor $u GET $url no error (got $code)"); }
    foreach ([9003, 9001] as $u) { [$code, , $b] = $http($u, 'GET', 'hr_inventory_request.php'); ok($code !== 500 && !preg_match($bad, $b), "S10 hr_inventory_request.php user $u no error (got $code)"); }
    foreach ($allUids as $u) { [$code, , $b] = $http($u, 'GET', 'live_notifications.php'); $j = json_decode($b, true); ok($code === 200 && is_array($j) && !preg_match($bad, $b), "S10 live_notifications.php JSON clean for user $u"); }
    foreach ($allUids as $u) { [$code, , $b] = $http($u, 'GET', 'dashboard.php?ordesk_ro=1'); ok($code !== 500 && !preg_match($bad, $b), "S10 dashboard.php user $u no error (got $code)"); }

    // ---------- S11 real race: four PHP processes issue the same kit at the same instant ----------
    $P(9001, ['action' => 'add_requester', 'requester_type' => 'SECTION', 'requester_name' => 'Race', 'supply_item_id' => $i2, 'qty_per_month' => 1]);
    file_put_contents("$tmp/race.php", '<?php mysqli_report(MYSQLI_REPORT_OFF); require_once $argv[1]."/helpers/access.php"; require_once $argv[1]."/helpers/monthly_supplies.php"; $c=new mysqli("127.0.0.1","root","",$argv[2]); $c->set_charset("utf8mb4"); $_SESSION=["user_id"=>9001,"role"=>"ADMIN"]; while(microtime(true)<(float)$argv[3]) usleep(500); try{ ms_issue($c,date("Y-m"),"SECTION","Race",[(int)$argv[4]=>["issue"=>true,"qty"=>1]],"Rcv"); echo "OK\n";}catch(Throwable $e){echo "ERR ".$e->getMessage()."\n";}');
    $stockBefore = $stock($i2); $go = microtime(true) + 2.5; $ps = []; $pp = [];
    for ($k = 0; $k < 4; $k++) $ps[] = proc_open('"' . PHP_BINARY . '" "' . "$tmp/race.php" . '" "' . $root . '" ' . $scratch . ' ' . $go . ' ' . $i2, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp[$k]);
    $outs = []; foreach ($ps as $k => $p) { $outs[] = trim(stream_get_contents($pp[$k][1])); proc_close($p); }
    ok($q("SELECT COUNT(*) FROM supply_monthly_issues WHERE requester_name='Race' AND status='ISSUED'") === 1 && $stock($i2) === $stockBefore - 1, 'S11 4 simultaneous identical issues: exactly 1 row, stock lowered once (results: ' . implode(' / ', array_map(function ($o) { return substr($o, 0, 40); }, $outs)) . ')');
} catch (Throwable $e) {
    $fail++; echo "ERROR: " . $e->getMessage() . " @ " . $e->getLine() . "\n";
}
if ($proc) { $st = proc_get_status($proc); exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); proc_close($proc); }
usleep(300000);
$admin->query("DROP DATABASE IF EXISTS `$scratch`");
rrmdir("$tmp/sess"); @unlink("$tmp/schema.sql"); @unlink("$tmp/race.php"); @unlink("$tmp/srv.log"); @unlink("$tmp/srv.err"); @rmdir($tmp);
echo ($fail ? "FAILED" : "OK") . " pass=$pass fail=$fail\n";
exit($fail ? 1 : 0);
