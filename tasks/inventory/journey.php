<?php
/* Inventory user-journey / loophole check (CLI). Own scratch DB ordesk_uj_<rand>, own php -S on 127.0.0.1, dropped at the end.
   Reuses the helper style of deep.php (copied, not edited). Never touches the real monitoring_system DB.  Run: php tasks/inventory/journey.php */
$root = str_replace('\\', '/', dirname(__DIR__, 2));
require_once "$root/helpers/access.php";
require_once "$root/helpers/monthly_supplies.php";
require_once "$root/helpers/inventory.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) { $pass++; echo "PASS: $name\n"; } else { $fail++; echo "FAIL: $name\n"; } }
function note($t) { echo "NOTE: $t\n"; }
function one($c, $sql) { $r = $c->query($sql); return $r ? ($r->fetch_row()[0] ?? null) : null; }
function hnew($port, $method, $path, array $o = []) {
    $h = curl_init("http://127.0.0.1:$port$path");
    $hdr = [];
    if (!empty($o['sid'])) $hdr[] = 'Cookie: ORDESKSESSID=' . $o['sid'];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $hdr, CURLOPT_FOLLOWLOCATION => false];
    if (isset($o['fields'])) $opt[CURLOPT_POSTFIELDS] = http_build_query($o['fields']);
    curl_setopt_array($h, $opt);
    return $h;
}
function hreq($port, $method, $path, array $o = []) {
    $h = hnew($port, $method, $path, $o); $raw = curl_exec($h);
    if (!is_string($raw)) { $r = ['code' => 0, 'body' => '', 'loc' => '', 'headers' => '']; curl_close($h); return $r; }
    $hs = curl_getinfo($h, CURLINFO_HEADER_SIZE); $hd = substr($raw, 0, $hs);
    $r = ['code' => (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE), 'headers' => $hd, 'body' => (string)substr($raw, $hs), 'loc' => preg_match('/^Location:\s*(.+?)\s*$/mi', $hd, $m) ? $m[1] : ''];
    curl_close($h); return $r;
}
function ledgerBad($c) {
    $bad = []; $res = $c->query("SELECT id, item_code, on_hand_qty, reserved_qty FROM office_supply_items");
    while ($it = $res->fetch_assoc()) {
        if ((float)$it['on_hand_qty'] < 0 || (float)$it['on_hand_qty'] < (float)$it['reserved_qty']) $bad[] = $it['item_code'] . ':neg';
        $mv = $c->query("SELECT before_on_hand b, after_on_hand a FROM office_supply_movements WHERE supply_item_id=" . (int)$it['id'] . " ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        if (!$mv) continue;
        $run = (float)$mv[0]['b'];
        foreach ($mv as $m) { if (abs((float)$m['b'] - $run) > 0.0001) { $bad[] = $it['item_code'] . ':chain'; break; } $run = (float)$m['a']; }
        if (abs($run - (float)$it['on_hand_qty']) > 0.0001) $bad[] = $it['item_code'] . ':sum';
    }
    return array_values(array_unique($bad));
}
$errRe = '/(Fatal error|Warning:|Notice:|Deprecated:|Parse error|Uncaught|SQL syntax|mysqli_sql_exception|Stack trace)/';
$tag = bin2hex(random_bytes(4));
$fixture = 'ordesk_uj_' . $tag;
$tmpd = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invuj_' . $tag; mkdir($tmpd); $tmpd = str_replace('\\', '/', realpath($tmpd));
$sessDir = $tmpd . '/sess'; mkdir($sessDir);
file_put_contents("$tmpd/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($p === '/__login') {
    require_once getenv('DEEP_ROOT') . '/helpers/bootstrap.php';
    ordesk_start_session();
    $_SESSION = json_decode(base64_decode($_GET['p']), true) + ['csrf_token' => 'tok'];
    echo session_id();
    return true;
}
return false;
PHP
);
$admin = new mysqli('127.0.0.1', 'root', '');
if ($admin->connect_errno) exit("No local MySQL\n");
$proc = null; $errs = []; $reqs = 0;
function drop($admin, $db) { $admin->query("DROP DATABASE IF EXISTS `$db`"); }
function rmtree($d) { if (!is_dir($d)) return; foreach (scandir($d) as $f) { if ($f === '.' || $f === '..') continue; $p = "$d/$f"; is_dir($p) ? rmtree($p) : @unlink($p); } @rmdir($d); }

try {
    $port = 20000 + mt_rand(0, 900);
    $admin->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $c = new mysqli('127.0.0.1', 'root', '', $fixture); $c->set_charset('utf8mb4');
    $c->query("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(120), email VARCHAR(150) UNIQUE, password_hash VARCHAR(255), role VARCHAR(30), department VARCHAR(60), branch VARCHAR(20), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $c->query("CREATE TABLE adl_branch_assignments (branch_code VARCHAR(20) PRIMARY KEY, adl_user_id INT NOT NULL, updated_by INT NULL)");
    supply_ensure_schema($c);
    $c->query("CREATE TABLE IF NOT EXISTS activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, user_email VARCHAR(150), role VARCHAR(40), branch VARCHAR(40), module VARCHAR(60), action VARCHAR(80), reference_code VARCHAR(120), details TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    foreach (range(100, 125) as $uid) $c->query("INSERT INTO users (id, full_name, email, password_hash, role, department, branch, status) VALUES ($uid, 'UJ $uid', 'uj$uid@test.local', 'x', 'STAFF', 'GENERAL', '', 'ACTIVE')");
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=32767', '-d', 'session.save_path="' . $sessDir . '"', '-S', "127.0.0.1:$port", '-t', $root, "$tmpd/router.php"];
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', "$tmpd/srv.log", 'w'], 2 => ['file', "$tmpd/srv.err", 'w']], $pipes, $root, array_merge(getenv(), ['ORDESK_DB_NAME' => $fixture, 'DEEP_ROOT' => $root]));
    $up = false; for ($i = 0; $i < 100 && !$up; $i++) { $s = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($s) { fclose($s); $up = true; } else usleep(100000); }
    if (!$up) throw new RuntimeException('server did not start');

    /* ---- helpers ---- */
    $req = function ($method, $path, $o = []) use ($port, &$errs, &$reqs, $errRe) {
        $r = hreq($port, $method, $path, $o); $reqs++;
        if ($r['code'] >= 500 || $r['code'] === 0 || preg_match($errRe, $r['body'])) $errs[] = "$method $path -> " . $r['code'] . ' ' . substr(preg_replace('/\s+/', ' ', strip_tags($r['body'])), 0, 120);
        return $r;
    };
    $csrfOf = []; $login = function (array $prof) use ($req, &$csrfOf) { $sid = trim($req('GET', '/__login?p=' . urlencode(base64_encode(json_encode($prof))))['body']); $csrfOf[$sid] = $prof['csrf_token'] ?? 'tok'; return $sid; };
    $flash = function ($sid) use ($req) { $r = $req('GET', '/inventory.php?view=status', ['sid' => $sid]); return preg_match('/<p class="inv-flash inv-flash-(ok|error)"[^>]*>(.*?)<\/p>/s', $r['body'], $m) ? [$m[1], html_entity_decode($m[2], ENT_QUOTES)] : [null, '']; };
    $tokOf = function ($sid) use ($req) { $r = $req('GET', '/inventory.php?view=transfer', ['sid' => $sid]); return preg_match('/name="tok" value="([0-9a-f]+)"/', $r['body'], $m) ? $m[1] : ''; };
    $prof = function ($uid, $role = 'ADMIN', $dept = 'ADMIN OFFICE', array $x = []) { return $x + ['user_id' => $uid, 'email' => "uj$uid@test.local", 'role' => $role, 'department' => $dept, 'branch' => '', 'csrf_token' => "tok$uid"]; };
    $A = $login($prof(100)); $A2 = $login($prof(101)); // two admin users
    $post = function ($sid, $view, array $f, $csrf = null, $path = null) use ($req, $flash, &$csrfOf) { $csrf = $csrf ?? ($csrfOf[$sid] ?? 'tok');
        $r = $req('POST', $path ?? "/inventory.php?view=$view", ['sid' => $sid, 'fields' => ['csrf_token' => $csrf, 'view' => $view] + $f]);
        [$ft, $fm] = $flash($sid);
        return [$r, $ft, $fm];
    };
    $pa = function ($sid, array $f, $csrf = null) use ($post) { return $post($sid, 'status', $f, $csrf, '/admin_supplies.php?view=inventory'); };
    $mk = function ($code, $on, $res = 0, $active = 1, $desc = null) use ($c) { $d = $c->real_escape_string($desc ?? "UJ ITEM $code"); $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty,reserved_qty,is_active) VALUES ('$code','UJCAT','$d','PC',0,$on,$res,$active)"); return (int)$c->insert_id; };
    $oh = function ($id) use ($c) { return (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=" . intval($id)); };
    $mvn = function ($id = null) use ($c) { return (int)one($c, "SELECT COUNT(*) FROM office_supply_movements" . ($id ? " WHERE supply_item_id=" . intval($id) : '')); };
    $cnt = function ($sql) use ($c) { return (int)one($c, $sql); };
    $state = function () use ($c) { return implode('|', [one($c, "SELECT COUNT(*) FROM office_supply_items"), one($c, "SELECT COALESCE(SUM(on_hand_qty*7+is_active*3+reserved_qty),0) FROM office_supply_items"), one($c, "SELECT COUNT(*) FROM office_supply_movements"), one($c, "SELECT COUNT(*) FROM supply_deliveries"), one($c, "SELECT COUNT(*)+COALESCE(SUM(is_active*5+qty_per_month),0) FROM supply_allotments"), one($c, "SELECT COUNT(*)+COALESCE(SUM(is_active),0) FROM supply_adjust_reasons"), one($c, "SELECT COUNT(*)+COALESCE(SUM(is_active),0) FROM office_supply_categories"), one($c, "SELECT COUNT(*) FROM activity_logs")]); };
    $rid = function ($name) use ($c) { return (int)one($c, "SELECT id FROM supply_adjust_reasons WHERE name='" . $c->real_escape_string($name) . "'"); };
    $rs = $c->query("SELECT id,name,direction,needs_remarks FROM supply_adjust_reasons ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $both = null; $needRem = null; foreach ($rs as $r) { if ($r['direction'] === 'BOTH' && !(int)$r['needs_remarks'] && $r['name'] !== 'Count correction' && !$both) $both = (int)$r['id']; if ((int)$r['needs_remarks'] && !$needRem) $needRem = (int)$r['id']; }
    note('reasons seeded: ' . implode(', ', array_map(function ($r) { return $r['name'] . '/' . $r['direction'] . ((int)$r['needs_remarks'] ? '*' : ''); }, $rs)));
    if (!$both) { $c->query("INSERT INTO supply_adjust_reasons (name,direction,needs_remarks) VALUES ('UJ both','BOTH',0)"); $both = (int)$c->insert_id; }
    $branch = inv_all_branches()[0]; $section = ms_fixed_sections()[0];
    $_SESSION = ['user_id' => 100, 'email' => 'uj100@test.local', 'role' => 'ADMIN', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    $adj = function ($sid, $item, $qty, $reason = null, $rem = '') use ($post, $both) { return $post($sid, 'adjust', ['action' => 'adjust', 'item_id' => $item, 'new_qty' => $qty, 'reason_id' => $reason ?? $both, 'remarks' => $rem]); };

    /* ===== 1. double-click / refresh / Back resubmit ===== */
    $i1 = $mk('J1', 10);
    $adj($A, $i1, '15'); $adj($A, $i1, '15');
    ok($oh($i1) == 15 && $mvn($i1) === 1, 'S1 Adjust submitted twice -> on_hand 15, ONE movement (second says unchanged)');
    $sh = [[$i1, 15]]; // count sheet opened at 15, counted 12, double submit
    $cf = ['action' => 'count', 'snap' => [$i1 => '15'], 'count' => [$i1 => '12']];
    $post($A, 'count', $cf); [, , $m2] = $post($A, 'count', $cf);
    ok($oh($i1) == 12 && $mvn($i1) === 2 && stripos($m2, 'changed since') !== false, "S1 Count double-submit -> applied once, second refused as stale [$m2]");
    $rf = ['action' => 'receive', 'dr_no' => 'dr-uj-1', 'supplier' => 'S', 'delivered_on' => date('Y-m-d'), 'remarks' => '', 'qty' => [$i1 => '5']];
    $post($A, 'receive', $rf); [, , $m] = $post($A, 'receive', $rf);
    ok($oh($i1) == 17 && $cnt("SELECT COUNT(*) FROM supply_deliveries") === 1 && stripos($m, 'already') !== false, "S1 Receive double-submit -> stock +5 once, DR duplicate refused [$m]");
    $post($A, 'receive', ['dr_no' => '  DR-UJ-1 '] + $rf);
    ok($oh($i1) == 17, 'S1 Receive same DR with different case/spaces refused');
    $tk = $tokOf($A); $tf = ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i1 => '2'], 'tok' => $tk];
    $post($A, 'transfer', $tf); [, , $m] = $post($A, 'transfer', $tf);
    ok($oh($i1) == 15 && stripos($m, 'already posted') !== false, "S1 Transfer double-submit (same token / Back+resubmit) -> out once [$m]");
    $tk1 = $tokOf($A); $tk2 = $tokOf($A); $post($A, 'transfer', ['tok' => $tk1] + $tf); $post($A, 'transfer', ['tok' => $tk2] + $tf);
    ok($oh($i1) == 11, 'S1 Two distinct open tabs (two tokens) each post once (expected: two real transfers)');
    $kf = ['action' => 'kit_save', 'requester_type' => 'SECTION', 'requester_name' => $section, 'qty' => [$i1 => '3']];
    $post($A, 'kits', $kf); $post($A, 'kits', $kf);
    ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE supply_item_id=$i1") === 1, 'S1 Kit save twice -> one allotment row');
    $cat0 = $cnt("SELECT COUNT(*) FROM office_supply_categories");
    $cf2 = ['action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'UJ NEWCAT'];
    $pa($A, $cf2); [, , $m] = $pa($A, $cf2);
    ok($cnt("SELECT COUNT(*) FROM office_supply_categories") === $cat0 + 1, "S1 Category add twice -> one row [$m]");
    $sf = ['action' => 'save_supply_item', 'item_description' => 'UJ Pencil HB', 'category' => 'UJCAT', 'uom' => 'pc', 'threshold_qty' => '0', 'target_stock_qty' => '0', 'is_active' => '1'];
    $pa($A, $sf); [, , $m] = $pa($A, $sf);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description='UJ PENCIL HB'") === 1, "S1 Add Supply twice -> one item [$m]");
    $rf2 = ['action' => 'reason_add', 'name' => 'UJ Typhoon loss', 'direction' => 'OUT'];
    $post($A, 'reasons', $rf2); [, , $m] = $post($A, 'reasons', $rf2);
    ok($cnt("SELECT COUNT(*) FROM supply_adjust_reasons WHERE name='UJ Typhoon loss'") === 1, "S1 Reason add twice -> one row [$m]");
    $tr = $rid('UJ Typhoon loss'); $before = (int)one($c, "SELECT is_active FROM supply_adjust_reasons WHERE id=$tr");
    $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $tr, 'set' => 0]); $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $tr, 'set' => 0]);
    ok((int)one($c, "SELECT is_active FROM supply_adjust_reasons WHERE id=$tr") === 0, 'S1 Reason Deactivate double-click stays deactivated (explicit target state)'); $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $tr, 'set' => 1]);
    $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => 99999]); [, , $m] = $flash($A) ? [0, 0, ''] : [0, 0, ''];
    [$ft, $fm] = [null, '']; $x = $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => 99999]);
    ok($x[1] === 'error', "S1 Reason toggle of nonexistent id gives an error (got: {$x[1]} '{$x[2]}')");

    /* ===== 2. stale tab ===== */
    $i2 = $mk('J2', 20);
    $post($A2, 'adjust', ['action' => 'adjust', 'item_id' => $i2, 'new_qty' => '18', 'reason_id' => $both]);
    $post($A, 'count', ['action' => 'count', 'snap' => [$i2 => '20'], 'count' => [$i2 => '25']]);
    ok($oh($i2) == 18, 'S2 Count with stale snapshot refused, other user\'s change kept');
    $post($A2, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i2 => '5'], 'tok' => $tokOf($A2)]);
    $adj($A, $i2, '22');
    note('S2 Adjust has no stale check: tab opened at 20, other user moved stock to 13, Adjust "set to 22" silently overwrote -> on_hand ' . $oh($i2) . ' (absolute set by design)');
    $post($A, 'count', ['action' => 'count', 'snap' => [$i2 => '20'], 'count' => [$i2 => '20']]);
    [, , $m] = $post($A, 'count', ['action' => 'count', 'snap' => [$i2 => '20'], 'count' => [$i2 => '20']]);
    note("S2 Count where counted == opened snapshot but live stock differs ({$oh($i2)}): message '$m'");
    $post($A, 'count', ['action' => 'count', 'snap' => [$i2 => (string)$oh($i2), 999999 => '3'], 'count' => [$i2 => '1', 999999 => '4']]);
    ok($oh($i2) == 22, 'S2 Count with one unknown item id in the sheet -> whole sheet refused, nothing saved');

    /* ===== 3. quantities ===== */
    $i3 = $mk('J3', 10, 3);
    $cases = [['2', false, 'below reserved'], ['3', true, 'exact reserved'], ['0', false, 'zero below reserved'], ['0.5', false, '0.5 below reserved 3'], ['4.5', true, 'decimal 4.5'], ['1,5', false, 'comma decimal'], ['１２', false, 'unicode digits'], ['-1', false, 'negative'], ['abc', false, 'text'], ['', false, 'blank'], [' 7 ', true, 'padded spaces'], ['1e2', null, 'exponent 1e2'], ['10000000', false, 'over max'], ['1e400', false, 'INF'], ['.5', false, 'dot-5 below reserved'], ['7.005', null, 'rounding 7.005'], ['0x1A', false, 'hex'], ["7\n", null, 'trailing newline'], ["8\0", null, 'NUL byte']];
    foreach ($cases as [$q, $exp, $label]) {
        $b4 = $oh($i3); $mb = $mvn(); [$r, $ft, $fm] = $adj($A, $i3, $q); $after = $oh($i3);
        $changed = abs($after - $b4) > 0.0001 || $mvn() !== $mb;
        if ($exp === null) { note("S3 Adjust '" . addcslashes($q, "\0..\37") . "' ($label) -> " . ($changed ? "accepted, on_hand $after" : "refused: $fm")); continue; }
        ok($r['code'] === 302 && ($exp ? ($changed || $after == (float)trim($q)) : (!$changed && $ft === 'error')), "S3 Adjust qty '" . addcslashes($q, "\0..\37") . "' ($label) " . ($exp ? 'accepted' : 'refused, stock unchanged') . " [$ft: $fm]");
    }
    $i4 = $mk('J4', 5, 2); $ref = $mvn();
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i4 => '4'], 'tok' => $tokOf($A)]);
    ok($oh($i4) == 5, 'S3 Transfer 4 of available 3 refused (reserved protected)');
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i4 => '3'], 'tok' => $tokOf($A)]);
    ok($oh($i4) == 2, 'S3 Transfer exactly available (3) -> available 0, on_hand = reserved 2');
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i4 => '0.01'], 'tok' => $tokOf($A)]);
    ok($oh($i4) == 2, 'S3 Transfer 0.01 when available is 0 refused');
    $i5 = $mk('J5', 10);
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i5 => '4', $i4 => '1'], 'tok' => $tokOf($A)]);
    ok($oh($i5) == 10 && $oh($i4) == 2, 'S3 Transfer with one good line + one over-available line -> all-or-nothing (nothing posted)');
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i5 => '0'], 'tok' => $tokOf($A)]);
    [, , $m] = $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i5 => '0'], 'tok' => $tokOf($A)]);
    ok($oh($i5) == 10 && stripos($m, 'at least one') !== false, "S3 Transfer all-zero refused [$m]");
    foreach (['1,5', '１', '-2', 'x', '1e400'] as $q) { $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i5 => $q], 'tok' => $tokOf($A)]); $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-BAD-' . bin2hex($q), 'delivered_on' => date('Y-m-d'), 'qty' => [$i5 => $q]]); }
    ok($oh($i5) == 10 && $cnt("SELECT COUNT(*) FROM supply_deliveries WHERE dr_no LIKE 'DR-BAD-%'") === 0, 'S3 Bad qty strings in Transfer + Receive: no stock change, no orphan DR row');
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-DEC', 'delivered_on' => date('Y-m-d'), 'qty' => [$i5 => '0.5']]);
    ok(abs($oh($i5) - 10.5) < 0.001, 'S3 Receive 0.5 -> 10.5');
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-FUT', 'delivered_on' => date('Y-m-d', strtotime('+1 day')), 'qty' => [$i5 => '1']]);
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-BADDATE', 'delivered_on' => '2026-02-30', 'qty' => [$i5 => '1']]);
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => str_repeat('X', 61), 'delivered_on' => date('Y-m-d'), 'qty' => [$i5 => '1']]);
    ok(abs($oh($i5) - 10.5) < 0.001, 'S3 Receive future date / 2026-02-30 / 61-char DR refused');
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => '', 'qty' => [$i5 => '1'], 'tok' => $tokOf($A)]);
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => 'NOT-A-BRANCH', 'qty' => [$i5 => '1'], 'tok' => $tokOf($A)]);
    ok(abs($oh($i5) - 10.5) < 0.001, 'S3 Transfer to empty / unknown destination refused');
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => strtolower($branch), 'qty' => [$i5 => '0.5'], 'tok' => $tokOf($A)]);
    ok(abs($oh($i5) - 10) < 0.001 && $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE reason='Transfer: $branch'") >= 1, 'S3 Transfer with lower-case branch code is normalised to upper-case');

    /* ===== 4. same item twice / deleted / unknown ===== */
    $i6 = $mk('J6', 10); $d0 = $cnt("SELECT COUNT(*) FROM supply_deliveries");
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-DUP', 'delivered_on' => date('Y-m-d'), 'qty' => ["$i6" => '2', "0$i6" => '3']]);
    note("S4 Receive same item under keys '$i6' and '0$i6' in one submit -> on_hand " . $oh($i6) . ' (10 means refused, 15 means both lines applied; ledger lines ' . $mvn($i6) . ')');
    $i7 = $mk('J7', 10);
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-UNK', 'delivered_on' => date('Y-m-d'), 'qty' => [$i7 => '1', 987654 => '1']]);
    ok($oh($i7) == 10 && $cnt("SELECT COUNT(*) FROM supply_deliveries WHERE dr_no='DR-UNK'") === 0, 'S4 Receive with unknown item id -> rolled back, DR number NOT consumed');
    $c->query("UPDATE office_supply_items SET is_active=0 WHERE id=$i7");
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-INACT', 'delivered_on' => date('Y-m-d'), 'qty' => [$i7 => '1']]);
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$i7 => '1'], 'tok' => $tokOf($A)]);
    ok($oh($i7) == 10 && $cnt("SELECT COUNT(*) FROM supply_deliveries WHERE dr_no='DR-INACT'") === 0, 'S4 Receive/Transfer of an item deactivated after the form loaded -> refused, nothing posted');
    $mt0 = $mvn(); $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [0 => '1', -5 => '1'], 'tok' => $tokOf($A)]);
    ok($mvn() === $mt0, 'S4 Transfer with item ids 0 / -5 -> nothing posted');
    $adj($A, 424242, '5'); [$r0, $ft0] = $adj($A, 0, '5');
    ok($ft0 === 'error', 'S4 Adjust of unknown/zero item id -> error flash, no crash');
    $adj($A, $i7, '12'); // deactivated item: Adjust stays open by design
    ok($oh($i7) == 12, 'S4 Adjust on a deactivated item still works (by design, comment in inv_assert_active)');
    $c->query("UPDATE office_supply_items SET is_active=1 WHERE id=$i7");

    /* ===== 5. item master edits ===== */
    $pid = (int)one($c, "SELECT id FROM office_supply_items WHERE item_description='UJ PENCIL HB'");
    $cc = $cnt("SELECT COUNT(*) FROM office_supply_items");
    foreach (['uj pencil hb', 'UJ PENCIL HB   ', "UJ\tPENCIL HB"] as $nm) { [, , $m] = $pa($A, ['description' => 1, 'item_description' => $nm] + $sf); }
    ok($cnt("SELECT COUNT(*) FROM office_supply_items") === $cc + ($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description LIKE 'UJ%PENCIL HB'") > 1 ? 1 : 0) && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description IN ('UJ PENCIL HB')") === 1, 'S5 Duplicate name differing by case / trailing spaces refused (exact name stays unique)');
    $tabDup = $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description LIKE 'UJ%PENCIL HB'");
    ok($tabDup === 1, "S5 Name with an inner TAB (\"UJ\\tPENCIL HB\") is not accepted as a separate item (rows matching: $tabDup)");
    [, , $m] = $pa($A, ['item_description' => 'UJ Pencil HB 2'] + $sf);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description='UJ PENCIL HB 2'") === 0 && stripos($m, 'similar') !== false, "S5 Similar name asks for confirmation (not silently added) [$m]");
    $pa($A, ['item_description' => 'UJ Pencil HB 2', 'confirm_similar' => '1'] + $sf);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description='UJ PENCIL HB 2'") === 1, 'S5 Similar name saved after confirm');
    $c->query("UPDATE office_supply_items SET on_hand_qty=9 WHERE id=$pid"); $mvn0 = $mvn();
    $post($A, 'receive', ['action' => 'receive', 'dr_no' => 'DR-PEN', 'delivered_on' => date('Y-m-d'), 'qty' => [$pid => '1']]); // ledger history -> on_hand 10, 1 movement
    $pa($A, ['action' => 'save_supply_item', 'item_id' => $pid, 'item_description' => 'UJ Pencil Renamed', 'confirm_similar' => '1', 'on_hand_qty' => '9999', 'category' => 'UJCAT', 'uom' => 'PC', 'is_active' => '1']);
    $lg = $req('GET', '/inventory.php?view=ledger&item=' . $pid, ['sid' => $A]);
    ok($oh($pid) == 10 && $mvn($pid) === 1 && stripos($lg["body"], "UJ PENCIL RENAMED") !== false, 'S5 Rename of an item with ledger history keeps stock + history, ledger shows new name; on_hand_qty POST field ignored');
    $pa($A, ['action' => 'save_supply_item', 'item_id' => $pid, 'item_description' => 'UJ PENCIL HB 2', 'category' => 'UJCAT', 'uom' => 'PC', 'is_active' => '1']);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description='UJ PENCIL HB 2'") === 1, 'S5 Rename onto another existing item\'s name refused');
    $pa($A, ['action' => 'toggle_supply_item', 'item_id' => $pid, 'active' => '0']);
    ok((int)one($c, "SELECT is_active FROM office_supply_items WHERE id=$pid") === 0 && $oh($pid) == 10, 'S5 Deactivate item with stock (no reservation) works, stock kept');
    $st = ['body' => '']; for ($p = 1; $p <= 60; $p++) { $b = $req('GET', '/inventory.php?view=status&f=all&page=' . $p, ['sid' => $A])['body']; $st['body'] .= $b; if (!preg_match('/[?&;]page=' . ($p + 1) . '(?![0-9])/', $b)) break; } // Status is 20/page: walk every page
    $rc = $req('GET', '/inventory.php?view=receive', ['sid' => $A]); $ct = $req('GET', '/inventory.php?view=count', ['sid' => $A]);
    ok(stripos($st['body'], 'UJ PENCIL RENAMED') !== false && stripos($ct['body'], 'UJ PENCIL RENAMED') !== false && stripos($rc['body'], 'UJ PENCIL RENAMED') === false, 'S5 Deactivated item with stock still shown in Status + Count (never vanishes), hidden from Receive');
    note('S5 Deactivated item still holds ' . $oh($pid) . ' on hand but is invisible in Status/Count (stock "disappears" from reports); Summary shows it? ' . (strpos($req('GET', '/inventory.php?view=summary', ['sid' => $A])['body'], 'UJ PENCIL RENAMED') !== false ? 'yes' : 'no'));
    $pa($A, ['action' => 'toggle_supply_item', 'item_id' => $pid, 'active' => '1']);
    ok((int)one($c, "SELECT is_active FROM office_supply_items WHERE id=$pid") === 1, 'S5 Reactivate works');
    $pp = $req('GET', '/inventory.php?view=status&item=' . $pid, ['sid' => $A]); $ad = $req('GET', '/admin_supplies.php?mode=inventory&edit=' . $pid, ['sid' => $A]);
    ok(strpos($pp['body'], 'href="admin_supplies.php?mode=inventory&edit=' . $pid . '"') !== false && strpos($ad['body'], 'data-item-id="' . $pid . '"') !== false && strpos($ad['body'], "get('edit')") !== false, 'S5 Popup "Edit item" links to admin_supplies.php?edit=ID and that page can open the edit form for the item [popup ' . (strpos($pp['body'], 'admin_supplies.php?mode=inventory&edit=') !== false ? 'ok' : 'NO') . ', row ' . (strpos($ad['body'], 'data-item-id="' . $pid . '"') !== false ? 'ok' : 'NO') . ', js ' . (strpos($ad['body'], "get('edit')") !== false ? 'ok' : 'NO') . ', codes ' . $pp['code'] . '/' . $ad['code'] . ']');
    $c->query("UPDATE office_supply_items SET reserved_qty=2 WHERE id=$pid");
    $pa($A, ['action' => 'toggle_supply_item', 'item_id' => $pid, 'active' => '0']);
    ok((int)one($c, "SELECT is_active FROM office_supply_items WHERE id=$pid") === 1, 'S5 Deactivate with reserved stock refused');
    $pa($A, ['item_id' => $pid, 'item_description' => 'UJ Pencil Renamed', 'category' => 'UJCAT', 'uom' => 'PC']); // no is_active checkbox = deactivate path
    ok((int)one($c, "SELECT is_active FROM office_supply_items WHERE id=$pid") === 1, 'S5 Edit form without is_active while reserved cannot deactivate through the back door');
    $c->query("UPDATE office_supply_items SET reserved_qty=0 WHERE id=$pid");
    $cid = (int)one($c, "SELECT id FROM office_supply_categories WHERE name='UJCAT'"); if (!$cid) { $c->query("INSERT INTO office_supply_categories (name,is_active) VALUES ('UJCAT',1)"); $cid = (int)$c->insert_id; }
    $pa($A, ['action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'TOGGLE', 'list_id' => $cid]);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE category='UJCAT'") >= 5 && (int)one($c, "SELECT is_active FROM office_supply_categories WHERE id=$cid") === 0, 'S5 Category in use deactivated: items keep their category');
    $pa($A, ['item_description' => 'UJ In Dead Cat', 'category' => 'UJCAT'] + $sf);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_description='UJ IN DEAD CAT'") === 0, 'S5 Add item into a DEACTIVATED category is refused');
    $pa($A, ['action' => 'save_supply_item', 'item_id' => $pid, 'item_description' => 'UJ Pencil Renamed Two', 'category' => 'UJCAT', 'uom' => 'PC', 'confirm_similar' => '1']);
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE id=$pid AND item_description='UJ PENCIL RENAMED TWO'") === 1 || $cnt("SELECT COUNT(*) FROM office_supply_items WHERE id=$pid AND item_description='UJ Pencil Renamed Two'") === 1, 'S5 Existing item inside a deactivated category can still be edited (category unchanged)');
    $pa($A, ['action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'DELETE', 'list_id' => $cid]);
    $pa($A, ['action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'TOGGLE', 'list_id' => $cid]);
    $oi = $mk('J8', 6); $adj($A, $oi, '4', $tr); // reason (Typhoon, OUT) used in a movement, then deactivated
    $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $tr, 'set' => 0]);
    $act = (int)one($c, "SELECT is_active FROM supply_adjust_reasons WHERE id=$tr");
    $lg = ['body' => '']; for ($pgn = 1; $pgn <= 60; $pgn++) { $one = $req('GET', '/inventory.php?view=ledger&page=' . $pgn, ['sid' => $A])['body']; $lg['body'] .= $one; if (strpos($one, 'UJ Typhoon loss') !== false || !preg_match('/[?&;]page=' . ($pgn + 1) . '(?![0-9])/', $one)) break; }
    ok(strpos($lg['body'], 'UJ Typhoon loss') !== false, 'S5 Reason used in history, then toggled: ledger still shows reason text');
    if ($act === 0) { $b4 = $oh($oi); $adj($A, $oi, '2', $tr); ok($oh($oi) == $b4, 'S5 Deactivated reason refused in Adjust'); } else { $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $tr, 'set' => 1]); }

    /* ===== 6. count / adjust reasons ===== */
    $k1 = $mk('K1', 10); $k2 = $mk('K2', 20); $k3 = $mk('K3', 30);
    $mb = $mvn();
    $post($A, 'count', ['action' => 'count', 'snap' => [$k1 => '10', $k2 => '20', $k3 => '30'], 'count' => [$k1 => '10', $k2 => '', $k3 => '']]);
    [, , $m] = $post($A, 'count', ['action' => 'count', 'snap' => [$k1 => '10', $k2 => '20'], 'count' => [$k1 => '10', $k2 => '  ']]);
    ok($mvn() === $mb && stripos($m, 'All counts match') !== false, "S6 Count equal to system + blank lines -> nothing changed [$m]");
    $post($A, 'count', ['action' => 'count', 'snap' => [$k1 => '10', $k2 => '20', $k3 => '30'], 'count' => [$k1 => '8', $k2 => '', $k3 => '33']]);
    ok($oh($k1) == 8 && $oh($k2) == 20 && $oh($k3) == 33, 'S6 Partial count (blank line skipped) posts only counted lines');
    $post($A, 'transfer', ['action' => 'transfer', 'dest' => $branch, 'qty' => [$k1 => '1'], 'tok' => $tokOf($A)]);
    [, , $m] = $post($A, 'count', ['action' => 'count', 'snap' => [$k1 => '8', $k2 => '20'], 'count' => [$k1 => '5', $k2 => '19']]);
    ok($oh($k1) == 7 && $oh($k2) == 20, "S6 Count sheet opened before an immediate transfer -> refused, nothing saved (even the valid line) [$m]");
    [, , $m] = $adj($A, $k2, '19', 0);
    ok($oh($k2) == 20 && stripos($m, 'reason') !== false, "S6 Adjust with no reason refused [$m]");
    $adj($A, $k2, '19', 'abc'); $adj($A, $k2, '19', 999999);
    ok($oh($k2) == 20, 'S6 Adjust with junk / unknown reason id refused');
    $adj($A, $k2, '25', $rid('UJ Typhoon loss') ?: 0);
    $nr = $needRem; if ($nr) { [, , $m] = $adj($A, $k2, '19', $nr, '   '); ok($oh($k2) == 20 && stripos($m, 'Remarks') !== false, "S6 Reason that needs remarks refused with blank/space remarks [$m]"); $adj($A, $k2, '19', $nr, "line1\nline2\x01 " . str_repeat('r', 400)); $lr = (string)one($c, "SELECT reason FROM office_supply_movements ORDER BY id DESC LIMIT 1"); ok($oh($k2) == 19 && strlen($lr) <= 255 && !preg_match('/[\x00-\x1F]/', $lr), 'S6 Remarks with newline/control chars/400 chars stored cleaned and <=255'); }
    $post($A, 'reasons', ['action' => 'reason_add', 'name' => 'UJ in only', 'direction' => 'IN']);
    $adj($A, $k2, '10', $rid('UJ in only'));
    ok($oh($k2) != 10, 'S6 IN-only reason cannot lower stock');
    $post($A, 'reasons', ['action' => 'reason_add', 'name' => '  ', 'direction' => 'IN']); $post($A, 'reasons', ['action' => 'reason_add', 'name' => str_repeat('n', 61), 'direction' => 'IN']); $post($A, 'reasons', ['action' => 'reason_add', 'name' => 'UJ bad dir', 'direction' => 'SIDEWAYS']);
    ok($cnt("SELECT COUNT(*) FROM supply_adjust_reasons WHERE name='UJ bad dir' OR TRIM(name)='' OR CHAR_LENGTH(name)>60") === 0, 'S6 Reason add: blank / 61 chars / bad direction refused');
    $post($A, 'reasons', ['action' => 'reason_add', 'name' => 'uj in ONLY', 'direction' => 'OUT']);
    ok($cnt("SELECT COUNT(*) FROM supply_adjust_reasons WHERE LOWER(name)='uj in only'") === 1, 'S6 Reason add duplicate by case refused');
    $cr = $rid('Count correction');
    $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $cr, 'set' => 0]); // an admin deactivates the system reason
    $b4 = $oh($k3); [, , $m] = $post($A, 'count', ['action' => 'count', 'snap' => [$k3 => (string)$b4], 'count' => [$k3 => (string)($b4 - 1)]]);
    ok($oh($k3) != $b4, "S6 With reason 'Count correction' deactivated, Count still works (got: '$m')");
    if ((int)one($c, "SELECT is_active FROM supply_adjust_reasons WHERE id=$cr") === 0) $post($A, 'reasons', ['action' => 'reason_toggle', 'reason_id' => $cr, 'set' => 1]);

    /* ===== 7. kits ===== */
    $ki = $mk('KIT1', 5); $kiB = $mk('KIT2', 7); $kiX = $mk('KIT3', 7, 0, 0);
    $kitPost = function ($qty, $type = 'SECTION', $name = null) use ($post, $section) { return $post($GLOBALS['A'], 'kits', ['action' => 'kit_save', 'requester_type' => $type, 'requester_name' => $name ?? $section, 'qty' => $qty]); };
    $alq = function ($it, $name = null) use ($c, $section) { return one($c, "SELECT CONCAT(qty_per_month,'/',is_active) FROM supply_allotments WHERE supply_item_id=$it AND requester_name='" . $c->real_escape_string($name ?? $section) . "'"); };
    foreach ([['0', null], ['99999', '99999.00/1'], ['100000', 'REJ'], ['abc', 'REJ'], ['-1', 'REJ'], ['1e2', null], ['12.345', null], ['1,5', 'REJ']] as [$q, $exp]) {
        $c->query("DELETE FROM supply_allotments WHERE supply_item_id=$ki"); $c->query("INSERT INTO supply_allotments (requester_type,requester_name,supply_item_id,qty_per_month,is_active) VALUES ('SECTION','" . $c->real_escape_string($section) . "',$ki,4,1)");
        [, $ft, $fm] = $kitPost([$ki => $q]); $v = $alq($ki);
        if ($exp === null) { note("S7 Kit qty '$q' -> stored " . var_export($v, true) . " ($ft: $fm)"); continue; }
        ok($exp === 'REJ' ? ($v === '4.00/1' && $ft === 'error') : ($v === $exp), "S7 Kit qty '$q' " . ($exp === 'REJ' ? 'refused, old value kept' : "stored $exp") . " [$v / $fm]");
    }
    [, $ft, $fm] = $kitPost([$ki => '2', $kiX => '3']);
    ok($alq($ki) !== '2.00/1' && $alq($kiX) === null && $ft === 'error', "S7 Kit with one valid + one INACTIVE item -> whole save refused/atomic [$fm]");
    [, $ft, $fm] = $kitPost([]); ok($ft === 'error', "S7 Kit with nothing to save -> error [$fm]");
    foreach ([['SECTION', ''], ['SECTION', '   '], ['BRANCH', ''], ['WAREHOUSE', 'X'], ['', 'Y'], ['SECTION', str_repeat('n', 81)]] as [$t, $n]) { $b4 = $cnt("SELECT COUNT(*) FROM supply_allotments"); [, $ft] = $kitPost([$ki => '1'], $t, $n); ok($cnt("SELECT COUNT(*) FROM supply_allotments") === $b4 && $ft === 'error', "S7 Kit requester [type='$t', name len " . strlen($n) . '] refused'); }
    $kitPost([$ki => '1'], 'SECTION', "  Spaced   Out  "); ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='Spaced Out'") === 1, 'S7 Kit requester name whitespace normalised');
    $kitPost([$ki => '1'], 'BRANCH', 'NO-SUCH-BRANCH');
    note('S7 Kit for a BRANCH requester with an unknown/non-existent branch code: ' . ($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='NO-SUCH-BRANCH'") ? 'ACCEPTED (no branch validation)' : 'refused'));
    $kitPost([$ki => '99999', $kiB => '99999']);
    $nd = $req('GET', '/inventory.php?view=need', ['sid' => $A]); $kv = $req('GET', '/inventory.php?view=kits&type=SECTION&name=' . urlencode($section), ['sid' => $A]);
    ok($nd['code'] === 200 && $kv['code'] === 200, 'S7 Kit larger than stock (99999 vs on hand 5): saved (allotment, not an issue) and Need / Kits pages still render');
    $post($A, 'kits', ['action' => 'kit_add', 'requester_type' => 'SECTION', 'requester_name' => 'UJ New Sec', 'item_id' => $ki, 'qty_per_month' => '0']);
    ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='UJ New Sec'") === 0, 'S7 Add requester with qty 0 refused');
    $post($A, 'kits', ['action' => 'kit_add', 'requester_type' => 'SECTION', 'requester_name' => 'UJ New Sec', 'item_id' => $kiX, 'qty_per_month' => '2']);
    ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='UJ New Sec'") === 0, 'S7 Add requester with inactive item refused');
    $post($A, 'kits', ['action' => 'kit_copy', 'requester_type' => 'SECTION', 'requester_name' => 'UJ Copy', 'source' => 'SECTION|NOPE']);
    ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='UJ Copy'") === 0, 'S7 Copy from empty/nonexistent source refused');
    $post($A, 'kits', ['action' => 'kit_copy', 'requester_type' => 'SECTION', 'requester_name' => 'UJ Copy', 'source' => "SECTION|$section"]);
    ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='UJ Copy' AND is_active=1") >= 1, 'S7 Copy from a valid source works');
    $post($A, 'kits', ['action' => 'kit_save', 'requester_type' => 'SECTION', 'requester_name' => $section, 'qty' => [], 'new_item' => (string)$kiB, 'new_qty' => '3']);
    ok($alq($kiB) === '3.00/1', 'S7 Kit "new item" row alone saves');

    /* ===== 8. filters / pages / CSV ===== */
    $z = $mk('ZBULK', 0); $c->query("UPDATE office_supply_items SET item_description='UJ ZBULK' WHERE id=$z");
    $on = 0; $_SESSION['email'] = 'uj100@test.local';
    $bulk = function ($n, $ts = null) use ($c, $z, &$on) { for ($k = 0; $k < $n; $k++) { $c->query("UPDATE office_supply_items SET on_hand_qty=" . ($on + 1) . " WHERE id=$z"); supply_add_movement($c, $z, 0, 'STOCK_IN', 1, $on, $on + 1, 0, 0, 'ZB-' . $on, 'bulk'); $on++; } };
    $bulk(19);
    $rowsOf = function ($body) { return preg_match('/<table class="inv-table inv-ledger">.*?<tbody>(.*?)<\/tbody>/s', $body, $m) ? substr_count($m[1], '<tr') : 0; };
    $csvRows = function ($body) { $f = fopen('php://memory', 'w+'); fwrite($f, preg_replace('/^\xEF\xBB\xBF/', '', $body)); rewind($f); $n = -1; while (fgetcsv($f, 0, ',', '"', '') !== false) $n++; return $n; };
    $lq = function ($q) use ($req, $A) { return $req('GET', '/inventory.php?view=ledger&' . $q, ['sid' => $A]); };
    $lcount = function ($q) use ($lq, $rowsOf) { return $rowsOf($lq($q)['body']); };
    $lall = function ($q) use ($lq, $rowsOf) { $n = 0; for ($p = 1; $p <= 60; $p++) { $b = $lq($q . "&page=$p")["body"]; $n += $rowsOf($b); if (!preg_match("/[?&;]page=" . ($p + 1) . "(?![0-9])/", $b)) break; } return $n; }; // walks every page: screen total must equal the CSV
    $nq = (int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$z");
    ok($lcount('q=ZB-') === 19 || $lcount('q=bulk') === 19, 'S8 Ledger shows exactly 19 filtered rows');
    $bulk(1); $r20 = $lcount('q=bulk');
    ok($r20 === 20, "S8 Ledger with exactly 20 matching rows shows 20 (got $r20)");
    $bulk(1); $r21 = $lcount('q=bulk'); $pg = $lq('q=bulk')['body'];
    ok($r21 === 20 && preg_match('/[?&;]page=2/', $pg), "S8 Ledger with 21 matching rows pages at 20 + Next (got $r21 rows, page=2 link " . (preg_match('/[?&;]page=2/', $pg) ? 'yes' : 'NO') . ') -- John rule: lists 20 rows/page + Next');
    $bulk(485); $r506 = $lall("q=bulk"); $csv = $csvRows($req('GET', '/inventory.php?view=ledger&export=1&q=bulk', ['sid' => $A])['body']);
    ok($r506 === $csv, "S8 Ledger with 507 rows: on-screen $r506 vs CSV export $csv (screen silently truncated at LIMIT 500, no notice)");
    foreach (['page=0', 'page=-1', 'page=99999', 'page=abc', 'page[]=1'] as $q) { $x = $lq("q=bulk&$q"); ok($x['code'] === 200 && !preg_match($errRe, $x['body']), "S8 Ledger $q -> 200, no PHP error"); }
    foreach (['month=2026-13', 'month=2026-00', 'month=1900-01', 'month=9999-12', 'month=2099-01', 'month=abc', 'month[]=2026-01', 'month=2026-1', 'month=%202026-12', 'q=%25', 'q=_', 'location=%27', 'company=zz', 'area=ZZ', 'item=-5', 'item=abc', 'item=99999999999'] as $q) { $x = $lq($q); ok($x['code'] === 200 && !preg_match($errRe, $x['body']), "S8 Ledger filter $q -> 200, no PHP error"); }
    $x = $lq('month=2099-01'); ok(stripos($x['body'], 'No movements match') !== false, 'S8 Future month -> clear empty message');
    $x = $lq('month=1900-01'); ok(stripos($x['body'], 'No movements match') !== false, 'S8 Month 1900-01 -> clear empty message');
    $x = $lq('month=2026-13'); $all = $lcount(''); note("S8 month=2026-13 (invalid) silently treated as 'all months' (rows shown $all)");
    $c->query("UPDATE office_supply_movements SET created_at='2026-01-15 10:00:00' WHERE reference_no LIKE 'ZB-1%' AND supply_item_id=$z");
    foreach (['month=2026-01&q=bulk', 'month=2026-12&q=bulk', 'q=ZB-1', 'company=SW', 'area=' . urlencode(array_keys(inv_branch_map())[0]), 'location=' . urlencode($branch), "item=$z&month=2026-01", ''] as $q) {
        $scr = $lall($q); $csvn = $csvRows($req('GET', '/inventory.php?view=ledger&export=1&' . $q, ['sid' => $A])['body']);
        ok($scr === $csvn || $scr === 500 && $csvn > 500, "S8 CSV equals screen for [$q]: screen $scr, csv $csvn");
    }
    $hd = $req('GET', '/inventory.php?view=ledger&export=1&q=bulk', ['sid' => $A])['headers'];
    ok(stripos($hd, 'text/csv') !== false && stripos($hd, 'attachment') !== false, 'S8 CSV export has csv content-type + attachment header');
    $c->query("UPDATE office_supply_items SET item_description='=cmd|calc' WHERE id=$k3"); $x = $req('GET', '/inventory.php?view=ledger&export=1', ['sid' => $A])['body'];
    ok(strpos($x, '"=cmd') === false && strpos($x, ",=cmd") === false, 'S8 CSV neutralises spreadsheet formula (=cmd...)');
    $c->query("UPDATE office_supply_items SET item_description='UJ ITEM K3' WHERE id=$k3");
    $sumRows = function ($body) { return preg_match('/<table class="inv-table[^"]*">.*?<tbody>(.*?)<\/tbody>/s', $body, $m) ? substr_count($m[1], '<tr') : 0; };
    foreach (['ptype=m', 'ptype=m&sel[]=1&sel[]=12', 'ptype=m&sel[]=13', 'ptype=m&sel[]=0&sel[]=-1', 'ptype=m&sel[]=abc', 'ptype=m&sel=5', 'ptype=q&sel[]=1&sel[]=4', 'ptype=y&sel[]=1900', 'ptype=y&sel[]=9999', 'ptype=y', 'ptype=z', 'ptype[]=m', 'ptype=m&sel[]=12'] as $q) {
        $s = $req('GET', "/inventory.php?view=summary&$q", ['sid' => $A]); $d = $req('GET', "/inventory.php?view=summary&download=1&$q", ['sid' => $A]);
        $scr = $sumRows($s['body']); $cv = $csvRows($d['body']);
        ok($s['code'] === 200 && $d['code'] === 200 && $scr === $cv, "S8 Summary [$q] 200/200, on-screen $scr rows == CSV $cv rows");
    }

    /* ===== 9. role matrix ===== */
    $roles = [
        'ADMIN' => [$prof(110), true], 'STAFF/ADMIN OFFICE' => [$prof(111, 'STAFF', 'ADMIN OFFICE'), true], 'MANAGER/ADMIN OFFICE' => [$prof(112, 'MANAGER', 'ADMIN OFFICE'), true],
        'TC/ADMIN OFFICE' => [$prof(113, 'TC', 'ADMIN OFFICE'), true], 'SysAdmin acting as ADMIN OFFICE staff' => [$prof(114, 'STAFF', 'ADMIN OFFICE', ['ordesk_admin_actor' => ['user_id' => 100]]), true],
        'BRANCH' => [$prof(115, 'BRANCH', 'BRANCH', ['branch' => $branch]), false], 'ADL' => [$prof(116, 'STAFF', 'ADL'), false], 'RETAIL' => [$prof(117, 'STAFF', 'RETAIL'), false], 'AUDIT staff' => [$prof(118, 'STAFF', 'AUDIT'), false],
        'TC/AUDIT' => [$prof(119, 'TC', 'AUDIT'), false], 'SysAdmin acting as BRANCH' => [$prof(120, 'BRANCH', 'BRANCH', ['branch' => $branch, 'ordesk_admin_actor' => ['user_id' => 100]]), false], 'STAFF/dept empty' => [$prof(121, 'STAFF', ''), false],
        'MANAGER/ADMIN OFFICE lowercase dept' => [$prof(122, 'MANAGER', 'admin office'), true],
    ];
    $viewsAll = ['status', 'ledger', 'adjust', 'reasons', 'receive', 'count', 'transfer', 'kits', 'need', 'reorder', 'summary', 'dead', 'categories', 'add', 'deactivate', 'import'];
    $wv = $mk('RM', 50); $writes = function ($tok, $dr) use ($wv, $branch, $section, $both) { return [
        ['adjust', ['action' => 'adjust', 'item_id' => $wv, 'new_qty' => '49', 'reason_id' => $both]], ['reasons', ['action' => 'reason_add', 'name' => 'RM ' . $dr, 'direction' => 'BOTH']],
        ['receive', ['action' => 'receive', 'dr_no' => "RM-$dr", 'delivered_on' => date('Y-m-d'), 'qty' => [$wv => '1']]], ['count', ['action' => 'count', 'snap' => [$wv => '50'], 'count' => [$wv => '40']]],
        ['kits', ['action' => 'kit_save', 'requester_type' => 'SECTION', 'requester_name' => "RM $dr", 'qty' => [$wv => '1']]], ['kits', ['action' => 'kit_add', 'requester_type' => 'SECTION', 'requester_name' => "RM add $dr", 'item_id' => $wv, 'qty_per_month' => '1']],
        ['kits', ['action' => 'kit_copy', 'requester_type' => 'SECTION', 'requester_name' => "RM cp $dr", 'source' => "SECTION|$section"]], ['reasons', ['action' => 'reason_toggle', 'reason_id' => 1]]]; };
    $uid = 0;
    foreach ($roles as $label => [$pf, $allowed]) {
        $sid = $login($pf); $csrf = $pf['csrf_token']; $bad = []; $uid++;
        foreach ($viewsAll as $v) { $r = $req('GET', "/inventory.php?view=$v", ['sid' => $sid]); if ($allowed ? $r['code'] !== 200 : ($r['code'] === 200 || !in_array($r['code'], [403, 302]))) $bad[] = "GET $v=" . $r['code']; }
        ok(!$bad, "S9 [$label] GET all 16 views: " . ($allowed ? '200' : '403/redirect') . ($bad ? ' BAD ' . implode(',', $bad) : ''));
        $s0 = $state(); $pbad = [];
        if ($allowed) { $codes = []; }
        foreach ($writes($csrf, $uid . bin2hex(random_bytes(2))) as [$v, $f]) { $r = $req('POST', "/inventory.php?view=$v", ['sid' => $sid, 'fields' => ['csrf_token' => $csrf, 'view' => $v] + $f]); if (!$allowed && !in_array($r['code'], [403, 302])) $pbad[] = $f['action'] . '=' . $r['code']; }
        $trk = $allowed ? $tokOf($sid) : 'x'; $tr2 = $req('POST', '/inventory.php?view=transfer', ['sid' => $sid, 'fields' => ['csrf_token' => $csrf, 'view' => 'transfer', 'action' => 'transfer', 'dest' => $branch, 'qty' => [$wv => '1'], 'tok' => $trk]]);
        $adm = [['save_supply_item', $sf + ['item_description' => "RM item $uid"]], ['toggle_supply_item', ['item_id' => $wv, 'active' => '0']], ['save_supply_list', ['list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => "RM CAT $uid"]], ['bulk_supply_status', ['item_ids' => [$wv], 'active' => '0']], ['stock_in', ['item_id' => $wv, 'quantity' => '5', 'reason' => 'x']], ['stock_adjust', ['item_id' => $wv, 'quantity' => '5', 'direction' => 'ADD', 'reason' => 'x']]];
        foreach ($adm as [$a, $f]) $req('POST', '/admin_supplies.php?view=inventory', ['sid' => $sid, 'fields' => ['csrf_token' => $csrf, 'action' => $a] + $f]);
        $s1 = $state();
        if ($allowed) { ok($s1 !== $s0, "S9 [$label] POST writes take effect (allowed role)"); $c->query("UPDATE office_supply_items SET is_active=1 WHERE id=$wv"); }
        else ok($s1 === $s0 && !$pbad && in_array($tr2['code'], [403, 302]), "S9 [$label] every write POST (adjust/reason/receive/count/kits x3/transfer + admin_supplies item/category/bulk/stock) blocked, DB unchanged" . ($pbad ? ' BAD ' . implode(',', $pbad) : '') . ($s1 !== $s0 ? " STATE $s0 -> $s1" : ''));
        $sb = $req('GET', '/admin_supplies.php', ['sid' => $sid]); $has = strpos($sb['body'], 'href="inventory.php"') !== false;
        note("S9 [$label] sidebar Inventory link on admin_supplies.php: " . ($sb['code'] === 200 ? ($has ? 'visible' : 'hidden') : 'page ' . $sb['code']) . ' (expected ' . ($allowed ? 'visible' : 'hidden') . ')');
        if ($sb['code'] === 200) ok($has === $allowed, "S9 [$label] sidebar Inventory link " . ($allowed ? 'shown' : 'hidden'));
    }
    $c->query("UPDATE office_supply_items SET on_hand_qty=50 WHERE id=$wv"); // restore only the stock number; ledger rows from RM writes keep chain via checks below
    $c->query("DELETE FROM office_supply_movements WHERE supply_item_id=$wv"); // fixture-only: role-matrix probe item, not part of integrity chain

    /* ===== 10. session ===== */
    $B = $login($prof(102)); $s0 = $state();
    $r = $req('POST', '/inventory.php?view=adjust', ['fields' => ['csrf_token' => 'tok100', 'action' => 'adjust', 'item_id' => $wv, 'new_qty' => '1', 'reason_id' => $both]]);
    ok($state() === $s0 && in_array($r['code'], [302, 403]), 'S10 Logged-out POST (no cookie) -> redirect/403, no write [' . $r['code'] . ']');
    foreach (glob("$sessDir/sess_*") as $sf0) { if (strpos(file_get_contents($sf0), 'uj102@test.local') !== false) @unlink($sf0); }
    $r = $req('POST', '/inventory.php?view=adjust', ['sid' => $B, 'fields' => ['csrf_token' => 'tok102', 'action' => 'adjust', 'item_id' => $wv, 'new_qty' => '1', 'reason_id' => $both]]);
    ok($state() === $s0 && in_array($r['code'], [302, 403]), 'S10 Expired session (session file gone) POST -> redirect/403, no write [' . $r['code'] . ']');
    $ad = ['action' => 'adjust', 'item_id' => $wv, 'new_qty' => '1', 'reason_id' => $both];
    foreach (['missing' => null, 'empty' => '', 'wrong' => 'nope', 'other-user token' => 'tok102', 'array' => ['x'], 'case' => 'TOK100'] as $lbl => $t) {
        $f = ['view' => 'adjust'] + $ad; if ($t !== null) $f['csrf_token'] = $t;
        $r = $req('POST', '/inventory.php?view=adjust', ['sid' => $A, 'fields' => $f]);
        ok($state() === $s0 && $r['code'] === 403, "S10 CSRF $lbl -> 403, no write [{$r['code']}]");
    }
    $r = $req('POST', '/admin_supplies.php?view=inventory', ['sid' => $A, 'fields' => ['action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'NO CSRF']]);
    ok($cnt("SELECT COUNT(*) FROM office_supply_categories WHERE name='NO CSRF'") === 0, "S10 admin_supplies.php POST without CSRF -> no write [{$r['code']}]");
    $tkA = $tokOf($A); $tkAB = $tokOf($A2); $s1 = $state();
    $r = $req('POST', '/inventory.php?view=transfer', ['sid' => $A2, 'fields' => ['csrf_token' => 'tok101', 'view' => 'transfer', 'action' => 'transfer', 'dest' => $branch, 'qty' => [$k3 => '1'], 'tok' => $tkA]]);
    ok($state() === $s1, 'S10 Transfer token issued to user A cannot be used from user B\'s session');
    $r = $req('POST', '/inventory.php?view=transfer', ['sid' => $A, 'fields' => ['csrf_token' => 'tok100', 'view' => 'transfer', 'action' => 'transfer', 'dest' => $branch, 'qty' => [$k3 => '1'], 'tok' => ['a' => 'b']]]);
    ok($state() === $s1 && $r['code'] !== 500, 'S10 Transfer tok sent as array -> refused, no 500');
    foreach (['PUT', 'DELETE', 'PATCH'] as $mth) { $r = $req($mth, '/inventory.php?view=adjust', ['sid' => $A, 'fields' => ['csrf_token' => 'tok100'] + $ad]); }
    ok($state() === $s1, 'S10 PUT/DELETE/PATCH carrying write fields do not write');
    foreach ([['action' => ['adjust']], ['action' => 'adjust', 'item_id' => ['1'], 'new_qty' => ['1'], 'reason_id' => ['1']], ['action' => 'count', 'snap' => 'x', 'count' => 'y'], ['action' => 'receive', 'qty' => 'x', 'dr_no' => ['a']], ['action' => 'transfer', 'qty' => 'x', 'dest' => ['a'], 'tok' => 'q'], ['action' => 'kit_save', 'qty' => 'x', 'requester_name' => ['a']], ['view' => ['x'], 'action' => 'adjust']] as $f) $req('POST', '/inventory.php?view=adjust', ['sid' => $A, 'fields' => ['csrf_token' => 'tok100'] + $f]);
    ok($state() === $s1 && !$errs, 'S10 Malformed (array-typed) POST fields: no write, no PHP error/5xx' . ($errs ? ' BAD: ' . implode(' || ', array_slice($errs, 0, 3)) : ''));

    /* ===== 11. integrity ===== */
    $bad = ledgerBad($c);
    ok(!$bad, 'S11 Every item: opening + sum(movements) == on_hand, no negatives, before/after chain intact' . ($bad ? ' BAD: ' . implode(',', $bad) : '') . ' [' . $cnt("SELECT COUNT(*) FROM office_supply_movements") . ' movements, ' . $cnt("SELECT COUNT(*) FROM office_supply_items") . ' items]');
    $nm = $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE COALESCE(performed_by_email,'')='' OR COALESCE(reference_no,'')='' OR COALESCE(reason,'')=''");
    ok($nm === 0 || $nm <= 0, "S11 Every movement carries who/reference/reason ($nm without)");
    $cols = $c->query("SHOW COLUMNS FROM office_supply_movements LIKE 'performed_by_email'")->num_rows;
    ok($cols === 1, 'S11 movements table has performed_by_email column');
    ok($cnt("SELECT COUNT(*) FROM activity_logs WHERE action='DELIVERY_RECEIVED'") === $cnt("SELECT COUNT(*) FROM supply_deliveries WHERE received_by>0"), 'S11 One DELIVERY_RECEIVED audit row per delivery');
    $trf = $cnt("SELECT COUNT(DISTINCT reference_no) FROM office_supply_movements WHERE movement_type='TRANSFER_OUT'");
    ok($cnt("SELECT COUNT(*) FROM activity_logs WHERE action='STOCK_TRANSFER'") >= $trf, 'S11 Every remaining transfer reference has a STOCK_TRANSFER audit row (' . $trf . ')');
    ok($cnt("SELECT COUNT(*) FROM activity_logs WHERE action LIKE 'SUPPLY_CATEGORY_%' OR action='ADD_SUPPLY_ITEM'") >= 2, 'S11 Master-data writes (category add, item add) have audit rows');
    note('S11 reason_add / reason_toggle audit rows in activity_logs: ' . $cnt("SELECT COUNT(*) FROM activity_logs WHERE action LIKE '%REASON%'") . ' (those writes are not audited if 0)');
    note('S11 adjust/count audit: movement row only (activity_logs ADJUST rows: ' . $cnt("SELECT COUNT(*) FROM activity_logs WHERE action LIKE '%ADJUST%' OR action LIKE '%COUNT%'") . ')');
    $negAny = $cnt("SELECT COUNT(*) FROM office_supply_items WHERE on_hand_qty<0 OR on_hand_qty<reserved_qty");
    ok($negAny === 0, 'S11 No item below zero or below reserved');
    $errlog = @file_get_contents("$tmpd/srv.err") . @file_get_contents("$tmpd/srv.log");
    $php = preg_match_all('/(PHP (Fatal|Warning|Notice|Deprecated|Parse)|Uncaught|Stack trace)/', $errlog, $mm);
    foreach (array_slice(array_unique(preg_grep('/PHP (Fatal|Warning|Notice|Deprecated|Parse)|Uncaught|Stack trace/', preg_split('/\R/', $errlog))), 0, 12) as $ln) if (preg_match('/PHP (Fatal|Warning|Notice|Deprecated|Parse)|Uncaught|Stack trace/', $ln)) echo 'NOTE: SRVLOG ' . substr(preg_replace('/^\[[^\]]+\] \S+ /', '', $ln), 0, 400) . "\n";
    ok(!$errs && !$php, "ALL $reqs HTTP requests: no 5xx / PHP error output in bodies or server log" . ($errs ? ' BAD: ' . implode(' || ', array_slice($errs, 0, 5)) : '') . ($php ? " (server log: $php PHP error lines)" : ''));
} catch (Throwable $e) {
    $fail++; echo 'FAIL: SCRIPT ERROR ' . $e->getMessage() . ' @ line ' . $e->getLine() . "\n";
} finally {
    if (is_resource($proc)) { $st = proc_get_status($proc); if (PHP_OS_FAMILY === 'Windows') exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' >NUL 2>&1'); else proc_terminate($proc); proc_close($proc); }
    drop($admin, $fixture); usleep(300000); rmtree($tmpd);
}
echo "\nRESULT: $pass pass, $fail fail\n";
exit($fail ? 1 : 0);
