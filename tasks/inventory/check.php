<?php
/* Inventory v1 check (CLI). Own fixture DB, dropped at the end (also on failure). Never touches the real DB.
   S1 scoping + seed idempotency, S2 ledger parity + beginning balance, S3 stock guards. Run: php tasks/inventory/check.php */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__, 2);
require_once "$root/helpers/access.php";
require_once "$root/helpers/monthly_supplies.php";
require_once "$root/helpers/inventory.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) { $pass++; echo "PASS: $name\n"; } else { $fail++; echo "FAIL: $name\n"; } }
function throws($fn) { try { $fn(); } catch (Throwable $e) { return true; } return false; }
function one($c, $sql) { $r = $c->query($sql); return $r ? ($r->fetch_row()[0] ?? null) : null; }
function note($t) { echo "NOTE: $t\n"; }
function ids($rows) { $a = array_map(function ($r) { return (int)$r['id']; }, $rows); sort($a); return $a; }
$fixture = 'ordesk_chk_inv_' . bin2hex(random_bytes(4));
$admin = new mysqli('127.0.0.1', 'root', '');
if ($admin->connect_errno) exit("No local MySQL\n");
$tmp = null;
try {
    $admin->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $c = new mysqli('127.0.0.1', 'root', '', $fixture);
    $c->set_charset('utf8mb4');
    $c->query("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(120), email VARCHAR(150) UNIQUE, password_hash VARCHAR(255), role VARCHAR(30), department VARCHAR(60), branch VARCHAR(20), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $c->query("CREATE TABLE adl_branch_assignments (branch_code VARCHAR(20) PRIMARY KEY, adl_user_id INT NOT NULL, updated_by INT NULL)");
    supply_ensure_schema($c);

    // S1 scoping + seed
    $_SESSION = ['user_id' => 8, 'email' => 'ofar@test.local', 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OFAR'];
    $_GET['requester'] = 'SECTION|HR'; $_POST['requester'] = 'SECTION|HR'; $_GET['requester_name'] = 'HR';
    ok(!supply_can_manage_inventory(), 'S1 OFAR branch session cannot manage inventory');
    ok(ms_session_requester() === ['type' => 'BRANCH', 'name' => 'OFAR'], 'S1 requester stays BRANCH/OFAR despite forged GET/POST');
    $all = array_merge(inv_all_branches(), ['SWASIA']); // same list users.php uses for the RETAIL branch check
    ok(!in_array('ZZZZ', $all, true) && in_array('OFAR', $all, true) && in_array('BALI', $all, true), 'S1 unknown RETAIL branch ZZZZ not in valid list; OFAR/BALI are');
    ok(strpos(file_get_contents("$root/users.php"), '$role === "RETAIL" && !in_array($branch, $branches, true)') !== false, 'S1 users.php add_user still rejects branch outside list');
    $seed = file_get_contents(__DIR__ . '/seed_local.php');
    $seed = str_replace(["__DIR__ . '/../../helpers/inventory.php'", "'monitoring_system'"], ["'" . str_replace('\\', '/', $root) . "/helpers/inventory.php'", "'$fixture'"], $seed);
    $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fixture . '_seed.php';
    file_put_contents($tmp, $seed);
    $run = function () use ($tmp) { return (string)shell_exec('"' . PHP_BINARY . '" "' . $tmp . '"'); };
    $o1 = $run(); $users1 = (int)one($c, "SELECT COUNT(*) FROM users"); $asg1 = (int)one($c, "SELECT COUNT(*) FROM adl_branch_assignments");
    $o2 = $run();
    $expUsers = 6 + count(inv_all_branches());
    $expAsg = count(inv_all_branches()) - count(inv_branch_map()['OCAMPOS']);
    ok($users1 === $expUsers && $asg1 === $expAsg, "S1 seed run 1 counts users=$users1/$expUsers assignments=$asg1/$expAsg");
    ok((int)one($c, "SELECT COUNT(*) FROM users") === $users1 && (int)one($c, "SELECT COUNT(*) FROM adl_branch_assignments") === $asg1 && strpos($o2, 'Users inserted: 0') !== false && strpos($o2, 'ADL assignments inserted: 0') !== false, 'S1 seed run 2 inserts nothing');

    // S2 ledger
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('L-1','TEST','LEDGER ONE','PC',0,100),('L-2','TEST','LEDGER TWO','PC',0,100)");
    $a = (int)one($c, "SELECT id FROM office_supply_items WHERE item_code='L-1'"); $b = $a + 1;
    $_SESSION = ['user_id' => 7, 'email' => 'adm@test.local', 'role' => 'ADMIN', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    ok(supply_can_manage_inventory(), 'S1 admin can manage inventory');
    inv_transfer($c, 'SMBB', [$a => 10]);   // NORTH, SW
    inv_transfer($c, 'OFAR', [$a => 5]);    // OCAMPOS
    inv_transfer($c, 'BALI', [$a => 3, $b => 2]);
    inv_transfer($c, 'BALI', [$a => 1]);
    $mv = [];
    $r = $c->query("SELECT id, supply_item_id, reason FROM office_supply_movements ORDER BY id");
    while ($row = $r->fetch_assoc()) $mv[] = $row;
    // ids in insert order: 1 SMBB/a, 2 OFAR/a, 3 BALI/a, 4 BALI/b, 5 BALI/a(1). Put #1 in 2026-11, the rest in 2026-12; #5 moves to 2026-11 as well.
    $c->query("UPDATE office_supply_movements SET created_at='2026-11-10 09:00:00' WHERE id IN ({$mv[0]['id']},{$mv[4]['id']})");
    $c->query("UPDATE office_supply_movements SET created_at='2026-12-02 09:00:00' WHERE id={$mv[1]['id']}");
    $c->query("UPDATE office_supply_movements SET created_at='2026-12-03 09:00:00' WHERE id IN ({$mv[2]['id']},{$mv[3]['id']})");
    $f = inv_ledger_filters(['company' => 'SW', 'location' => 'BALI', 'month' => '2026-12']);
    $table = inv_ledger_rows($c, ['item' => 0] + $f);
    $itemSec = inv_ledger_rows($c, ['item' => $a] + $f);
    $csv = inv_ledger_rows($c, $f, 20000);
    $expect = [(int)$mv[2]['id'], (int)$mv[3]['id']]; sort($expect);
    ok(ids($table) === $expect, 'S2 table SW+BALI+2026-12 is exactly the two BALI Dec movements');
    ok(ids($table) === ids($csv), 'S2 table ids == CSV export ids');
    $tableForItem = array_values(array_filter($table, function ($x) use ($a) { return (int)$x['supply_item_id'] === $a; }));
    ok(ids($itemSec) === ids($tableForItem) && count($itemSec) === 1, 'S2 item section ids == table rows for that item');
    // Beginning balance: unfiltered first Dec movement (OFAR, before=90 after SMBB10... item a: 100-10=90 at Dec start), not BALI's own before (85).
    ok(inv_begin_balance($c, $a, '2026-12-01') === 90.0, 'S2 beginning balance kept when filtered (90, not the BALI-only 85)');
    ok((float)$itemSec[0]['before_on_hand'] === 85.0, 'S2 BALI row before_on_hand is 85 (proves the filtered view alone would differ)');

    // S3 guards
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty,reserved_qty) VALUES ('G-1','TEST','GUARD ONE','PC',0,10,4)");
    $g = (int)one($c, "SELECT id FROM office_supply_items WHERE item_code='G-1'");
    $cnt = function () use ($c) { return (int)one($c, "SELECT COUNT(*) FROM office_supply_movements") . '|' . (int)one($c, "SELECT COUNT(*) FROM supply_deliveries"); };
    $before = $cnt();
    ok(throws(function () use ($c, $g) { inv_set_on_hand($c, $g, 3, inv_reason($c, 0, 'Count correction'), ''); }), 'S3 adjust below reserved rejected');
    ok(throws(function () use ($c, $g) { inv_set_on_hand($c, $g, 8, inv_reason($c, 0, 'Damaged'), '   '); }), 'S3 Damaged without remarks rejected');
    ok(throws(function () use ($c, $g) { inv_transfer($c, 'BALI', [$g => 7.5]); }), 'S3 transfer above available (6) rejected');
    ok(throws(function () use ($c, $g) { supply_apply_stock_change($c, $g, 'TRANSFER_OUT', 7, 'X', 'Transfer: BALI'); }), 'S3 supply_apply_stock_change below available rejected');
    ok(throws(function () use ($c, $g) { inv_transfer($c, 'NOPE', [$g => 1]); }), 'S3 transfer to invalid destination rejected');
    ok($cnt() === $before && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$g") === 10.0, 'S3 rejections wrote nothing');
    ok(inv_receive($c, 'DR-1', 'ACME', date('Y-m-d'), '', [$g => 5]) === 1, 'S3 first DR-1 accepted');
    $afterDr = $cnt();
    ok(throws(function () use ($c, $g) { inv_receive($c, 'dr-1', 'ACME', date('Y-m-d'), '', [$g => 5]); }) && $cnt() === $afterDr && (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=$g") === 15.0, 'S3 duplicate DR rejected, stock unchanged (15)');
    ok(inv_set_on_hand($c, $g, 12, inv_reason($c, 0, 'Damaged'), 'wet box') === true, 'S3 Damaged with remarks lowers to 12');
    ok(inv_transfer($c, 'BALI', [$g => 8]) === 1, 'S3 transfer of full available (8) accepted');
    $bad = (int)one($c, "SELECT COUNT(*) FROM office_supply_items WHERE on_hand_qty < 0 OR on_hand_qty < reserved_qty");
    ok($bad === 0, 'S3 no item has on_hand < 0 or below reserved');
    $res = $c->query("SELECT i.id, i.on_hand_qty, COALESCE(SUM(m.after_on_hand - m.before_on_hand),0) AS d, MIN(m.id) AS first_id FROM office_supply_items i LEFT JOIN office_supply_movements m ON m.supply_item_id=i.id GROUP BY i.id");
    $sumOk = true;
    while ($row = $res->fetch_assoc()) {
        $start = $row['first_id'] === null ? (float)$row['on_hand_qty'] : (float)one($c, "SELECT before_on_hand FROM office_supply_movements WHERE id=" . (int)$row['first_id']);
        if (abs($start + (float)$row['d'] - (float)$row['on_hand_qty']) > 0.0001) $sumOk = false;
    }
    ok($sumOk, 'S3 ledger sum (opening + movements) == on_hand for every item');
    $col = one($c, "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$fixture' AND TABLE_NAME='office_supply_movements' AND COLUMN_NAME='movement_type'");
    ok(strpos((string)$col, 'varchar') === 0 && (int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE movement_type='TRANSFER_OUT'") > 0, "S3 TRANSFER_OUT stored; movement_type column is $col");

    // ===== Deep pre-production scenarios (S4-S14). Real page requests run in a child PHP against THIS fixture DB (env ORDESK_DB_NAME); real DB never touched. =====
    date_default_timezone_set('Asia/Manila');
    $today = date('Y-m-d'); $thisMonth = date('Y-m');
    putenv('ORDESK_DB_NAME=' . $fixture);
    $sessDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fixture . '_sess'; mkdir($sessDir);
    $wrap = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fixture . '_req.php';
    file_put_contents($wrap, <<<'PHP'
<?php
$cfg = json_decode(file_get_contents($argv[1]), true);
require_once $cfg['root'] . '/helpers/bootstrap.php';
session_save_path($cfg['sessdir']);
ordesk_start_session();
$kf = $cfg['keep'] ?? null; // optional session file kept between requests (token reuse tests)
$_SESSION = ($kf && is_file($kf)) ? unserialize(file_get_contents($kf)) : $cfg['session'];
$_SERVER['REQUEST_METHOD'] = $cfg['method'];
$_GET = $cfg['get']; $_POST = $cfg['post']; $_FILES = $cfg['files']; $_REQUEST = $_GET + $_POST;
chdir($cfg['root']);
register_shutdown_function(function () use ($kf) {
    if ($kf) file_put_contents($kf, serialize($_SESSION));
    $f = $_SESSION['inv_flash'] ?? null;
    if (!$f && !empty($_SESSION['supply_flash_error'])) $f = ['error', $_SESSION['supply_flash_error']];
    if (!$f && !empty($_SESSION['supply_flash_success'])) $f = ['ok', $_SESSION['supply_flash_success']];
    echo "\n@@RES@@" . json_encode(['code' => http_response_code() ?: 200, 'flash' => $f, 'headers' => headers_list()]);
});
require $cfg['root'] . '/' . $cfg['file'];
PHP
    );
    $req = function ($file, array $sess, array $get = [], $post = null, array $files = [], $csrf = true, $keep = null) use ($root, $wrap, $sessDir) {
        $sess += ['csrf_token' => 'tok'];
        if ($post !== null && $csrf) $post['csrf_token'] = 'tok';
        $cf = tempnam(sys_get_temp_dir(), 'chk');
        file_put_contents($cf, json_encode(['keep' => $keep, 'root' => str_replace('\\', '/', $root), 'sessdir' => $sessDir, 'session' => $sess, 'method' => $post === null ? 'GET' : 'POST', 'get' => $get, 'post' => $post ?? [], 'files' => $files, 'file' => $file]));
        $out = (string)shell_exec('"' . PHP_BINARY . '" -d display_errors=1 -d error_reporting=32767 "' . $wrap . '" "' . $cf . '"');
        unlink($cf);
        $pos = strrpos($out, "\n@@RES@@");
        $meta = $pos === false ? ['code' => 0, 'flash' => null, 'headers' => []] : json_decode(substr($out, $pos + 8), true);
        return $meta + ['body' => $pos === false ? $out : substr($out, 0, $pos)];
    };
    $ADMIN = ['user_id' => 7, 'email' => 'adm@test.local', 'role' => 'ADMIN', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    $AOFF = ['user_id' => 9, 'email' => 'ao@test.local', 'role' => 'STAFF', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    $act = function ($action, array $f = [], $view = 'status', $sess = null) use ($req, $ADMIN) { return $req('inventory.php', $sess ?? $ADMIN, ['view' => $view], ['action' => $action, 'view' => $view] + $f); };
    $isErr = function ($r, $needle = '') { return ($r['flash'][0] ?? '') === 'error' && ($needle === '' || stripos((string)$r['flash'][1], $needle) !== false); };
    $isOk = function ($r, $needle = '') { return ($r['flash'][0] ?? '') === 'ok' && ($needle === '' || stripos((string)$r['flash'][1], $needle) !== false); };
    $mk = function ($code, $on, $res = 0, $active = 1) use ($c) { $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty,reserved_qty,is_active) VALUES ('$code','TEST','ITEM $code','PC',0,$on,$res,$active)"); return (int)$c->insert_id; };
    $oh = function ($id) use ($c) { return (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=" . intval($id)); };
    $mvn = function () use ($c) { return (int)one($c, "SELECT COUNT(*) FROM office_supply_movements"); };
    $drn = function () use ($c) { return (int)one($c, "SELECT COUNT(*) FROM supply_deliveries"); };
    $rid = function ($name) use ($c) { return (int)one($c, "SELECT id FROM supply_adjust_reasons WHERE name='" . $c->real_escape_string($name) . "'"); };
    $bad = '/(Fatal error|Warning:|Notice:|Deprecated:|Parse error)/';

    // S4 role gate + CSRF on every entry point
    $g1 = $mk('GT-1', 50);
    $forbid = [
        'RETAIL-OFAR' => ['user_id' => 8, 'email' => 'r@t.l', 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OFAR'],
        'STAFF-ADL' => ['user_id' => 10, 'email' => 'a@t.l', 'role' => 'STAFF', 'department' => 'ADL', 'branch' => ''],
        'STAFF-HR' => ['user_id' => 11, 'email' => 'h@t.l', 'role' => 'STAFF', 'department' => 'HR', 'branch' => ''],
        'MANAGER-ACCOUNTING' => ['user_id' => 12, 'email' => 'm@t.l', 'role' => 'MANAGER', 'department' => 'ACCOUNTING', 'branch' => ''],
        'CEO' => ['user_id' => 13, 'email' => 'c@t.l', 'role' => 'CEO', 'department' => 'EXECUTIVE', 'branch' => ''],
        'TC-AUDIT' => ['user_id' => 14, 'email' => 't@t.l', 'role' => 'TC', 'department' => 'AUDIT', 'branch' => ''],
        'STOCK_CONTROL' => ['user_id' => 15, 'email' => 's@t.l', 'role' => 'STOCK_CONTROL', 'department' => 'STOCK MANAGEMENT', 'branch' => ''],
    ];
    foreach ($forbid as $label => $sess) {
        $m0 = $mvn();
        $rg = $req('inventory.php', $sess, ['view' => 'status']);
        $rp = $act('receive', ['dr_no' => "GATE-$label", 'delivered_on' => $today, 'qty' => [$g1 => 5]], 'receive', $sess);
        $rt = $act('transfer', ['dest' => 'BALI', 'qty' => [$g1 => 5]], 'transfer', $sess);
        ok($rg['code'] === 403 && $rp['code'] === 403 && $rt['code'] === 403 && $oh($g1) === 50.0 && $mvn() === $m0, "S4 $label gets 403 on GET/receive/transfer, stock unchanged");
    }
    $rg = $req('inventory.php', $AOFF, ['view' => 'status']);
    ok($rg['code'] === 200 && !preg_match($bad, $rg['body']), 'S4 STAFF/ADMIN OFFICE can open Inventory');
    $m0 = $mvn();
    $rn = $req('inventory.php', $ADMIN, [], ['action' => 'receive', 'dr_no' => 'CSRF-1', 'delivered_on' => $today, 'qty' => [$g1 => 5]], [], false);
    $rb = $req('inventory.php', $ADMIN, [], ['action' => 'adjust', 'csrf_token' => 'bad', 'item_id' => $g1, 'new_qty' => 1, 'reason_id' => 1], [], false);
    ok($rn['code'] === 403 && $rb['code'] === 403 && $oh($g1) === 50.0 && $mvn() === $m0, 'S4 POST with missing / wrong CSRF token -> 403, nothing written');
    $ru = $act('nope');
    ok($isErr($ru, 'Unknown action') , 'S4 unknown action rejected');

    // S5 Reasons + Adjust
    $r = $act('reason_add', ['name' => 'Found stock', 'direction' => 'IN'], 'reasons');
    $r2 = $act('reason_add', ['name' => 'Lost stock', 'direction' => 'OUT', 'needs_remarks' => '1'], 'reasons');
    ok($isOk($r, 'Reason added') && $isOk($r2) && $rid('Found stock') > 0, 'S5 reason_add happy (IN, OUT+needs remarks)');
    ok($isErr($act('reason_add', ['name' => 'found STOCK', 'direction' => 'IN'], 'reasons'), 'already exists'), 'S5 duplicate reason (case-insensitive) rejected');
    ok($isErr($act('reason_add', ['name' => '  ', 'direction' => 'IN'], 'reasons')) && $isErr($act('reason_add', ['name' => str_repeat('x', 61), 'direction' => 'IN'], 'reasons')) && $isErr($act('reason_add', ['name' => 'Bad dir', 'direction' => 'SIDE'], 'reasons')), 'S5 reason_add empty / 61 chars / bad direction rejected');
    $found = $rid('Found stock'); $lost = $rid('Lost stock'); $cc = $rid('Count correction');
    $rt = $act('reason_toggle', ['reason_id' => $lost, 'set' => 0], 'reasons');
    ok($isOk($rt) && (int)one($c, "SELECT is_active FROM supply_adjust_reasons WHERE id=$lost") === 0 && $isErr($act('adjust', ['item_id' => $g1, 'new_qty' => 40, 'reason_id' => $lost, 'remarks' => 'x'], 'adjust'), 'active reason'), 'S5 deactivated reason cannot be used');
    $act('reason_toggle', ['reason_id' => $lost, 'set' => 1], 'reasons');
    $a1 = $mk('AD-1', 10, 4); $a2 = $mk('AD-2', 10); $a3 = $mk('AD-3', 5, 0, 0);
    $adj = function ($item, $qty, $reason, $rem = '') use ($act) { return $act('adjust', ['item_id' => $item, 'new_qty' => $qty, 'reason_id' => $reason, 'remarks' => $rem], 'adjust'); };
    $m0 = $mvn();
    $r = $adj($a1, 12, $found);
    ok($isOk($r, 'adjusted') && $oh($a1) === 12.0 && $mvn() === $m0 + 1 && one($c, "SELECT movement_type FROM office_supply_movements ORDER BY id DESC LIMIT 1") === 'ADJUSTMENT_ADD', 'S5 adjust happy: 10->12 writes one ADJUSTMENT_ADD');
    $m0 = $mvn();
    ok($isErr($adj($a1, 15, 0), 'reason') && $isErr($adj($a1, '', $found), 'quantity') && $isErr($adj($a1, 3, $found), 'reserved') && $isErr($adj($a1, 0, $found), 'reserved') && $isErr($adj($a1, -1, $found), 'between') && $isErr($adj($a1, 'abc', $found), 'numbers') && $isErr($adj($a1, 99999999999, $found), 'between') && $oh($a1) === 12.0 && $mvn() === $m0, 'S5 adjust: no reason / blank qty / below reserved / zero<reserved / negative all rejected, nothing written');
    ok($isErr($adj(999999, 5, $found), 'not found'), 'S5 adjust unknown item rejected');
    ok($isErr($adj($a1, 5, $found), 'raise') && $isErr($adj($a1, 20, $lost, 'broke'), 'lower'), 'S5 direction guard: IN reason cannot lower, OUT reason cannot raise');
    ok($isErr($adj($a2, 5, $lost, ''), 'Remarks'), 'S5 reason needing remarks rejected without remarks');
    $r = $adj($a2, 'abc', $lost, 'junk');
    ok($isErr($r) && $oh($a2) === 10.0, 'S5 non-numeric new qty "abc" must be rejected (code casts it to 0 and zeroes the stock)');
    $r = $adj($a2, '99999999999', $found); $r3 = $adj($a2, '1e30', $found);
    ok($oh($a2) === 10.0, 'S5 huge new qty (> DECIMAL(12,2)) rejected, stock unchanged (got ' . $oh($a2) . ')');
    $r = $adj($a3, 8, $found);
    ok($oh($a3) === 8.0 && $isOk($r, 'adjusted') && (int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$a3 AND movement_type='ADJUSTMENT_ADD'") === 1, 'S5 [CHECK] adjust on an INACTIVE item is ALLOWED (decision) and writes one movement');
    $a4 = $mk('AD-4', 10); $m0 = $mvn(); $r = $adj($a4, 10, $found);
    ok($isOk($r, 'unchanged') && $mvn() === $m0, 'S5 same quantity = no-op, no movement');
    $m0 = $mvn(); $adj($a4, 25, $found); $adj($a4, 25, $found);
    ok($mvn() === $m0 + 1 && $oh($a4) === 25.0, 'S5 double-submitted adjust has a single effect');

    // S6 Receive
    $r1 = $mk('RC-1', 0); $r2 = $mk('RC-2', 0); $r3 = $mk('RC-3', 0, 0, 0);
    $rcv = function ($dr, array $qty, $date = null, $sup = 'ACME') use ($act, $today) { return $act('receive', ['dr_no' => $dr, 'supplier' => $sup, 'delivered_on' => $date ?? $today, 'qty' => $qty], 'receive'); };
    $m0 = $mvn(); $d0 = $drn();
    $r = $rcv('dr-h1', [$r1 => '5', $r2 => '2.5']);
    ok($isOk($r, '2 line') && $oh($r1) === 5.0 && $oh($r2) === 2.5 && $mvn() === $m0 + 2 && $drn() === $d0 + 1 && one($c, "SELECT dr_no FROM supply_deliveries ORDER BY id DESC LIMIT 1") === 'DR-H1', 'S6 receive happy: DR upper-cased, 2 STOCK_IN lines');
    ok(strpos((string)one($c, "SELECT reference_no FROM office_supply_movements WHERE supply_item_id=$r1 ORDER BY id DESC LIMIT 1"), 'DR-H1') === 0, 'S6 STOCK_IN movement reference = DR no');
    $m0 = $mvn(); $d0 = $drn();
    ok($isErr($rcv('DR-H1', [$r1 => 3]), 'already received') && $isErr($rcv('DR-H1', [$r2 => 3]), 'already received') && $oh($r1) === 5.0 && $oh($r2) === 2.5 && $mvn() === $m0 && $drn() === $d0, 'S6 duplicate DR rejected (same item AND same DR with a different item), stock unchanged');
    ok($isErr($rcv('', [$r1 => 1]), 'DR number') && $isErr($rcv(str_repeat('D', 61), [$r1 => 1]), 'DR number'), 'S6 missing / 61-char DR rejected');
    ok($isErr($rcv('DR-F', [$r1 => 1], date('Y-m-d', strtotime('+1 day'))), 'date') && $isErr($rcv('DR-F', [$r1 => 1], '2026-02-30'), 'date') && $isErr($rcv('DR-F', [$r1 => 1], ''), 'date') && $isErr($rcv('DR-F', [$r1 => 1], 'tomorrow'), 'date'), 'S6 future / impossible / empty / text delivery date rejected');
    ok($isErr($rcv('DR-Q', [$r1 => 0, $r2 => -4, $c->insert_id => 'abc']), 'between'), 'S6 zero / negative quantities rejected');
    ok($isErr($rcv('DR-L', [$r1 => 1], null, str_repeat('S', 161)), 'too long'), 'S6 supplier over 160 chars rejected');
    $drn0 = $drn(); $r = $rcv('DR-UNK', [$r1 => 4, 999999 => 1]);
    ok($isErr($r, 'not found') && $oh($r1) === 5.0 && $drn() === $drn0, 'S6 one unknown item voids the whole delivery (DR row rolled back too)');
    ok($isOk($rcv('DR-UNK', [$r1 => 4])) && $oh($r1) === 9.0, 'S6 same DR can be used once the failed attempt rolled back');
    $r = $rcv('DR-HUGE', [$r1 => '99999999999']);
    ok($oh($r1) === 9.0, 'S6 huge received qty rejected, stock unchanged (got ' . $oh($r1) . ')');
    $r = $rcv('DR-INACT', [$r3 => 4]);
    ok($oh($r3) === 0.0 && $isErr($r, 'inactive'), 'S6 [CHECK] receive into an INACTIVE item is rejected');
    $m0 = $mvn(); $d0 = $drn(); $r = $rcv('DR-ABC', [$r1 => 'abc']); $r2x = $rcv('DR-ABC2', [$r1 => '1', $r2 => '2x']);
    ok($isErr($r, 'numbers') && $isErr($r2x, 'numbers') && $mvn() === $m0 && $drn() === $d0 && $oh($r1) === 9.0, 'S6 receive "abc" / "2x" quantity rejected, no DR row, nothing written');
    $m0 = $mvn(); $rcv('DR-DBL', [$r2 => 1]); $rcv('DR-DBL', [$r2 => 1]);
    ok($mvn() === $m0 + 1 && $oh($r2) === 3.5, 'S6 double-submitted receive = single effect (DR unique)');

    // S7 Count
    $k1 = $mk('CN-1', 10); $k2 = $mk('CN-2', 10); $k3 = $mk('CN-3', 10, 4);
    $cnt2 = function (array $lines) use ($act) { $s = []; $n = []; foreach ($lines as $id => [$snap, $count]) { $s[$id] = $snap; $n[$id] = $count; } return $act('count', ['snap' => $s, 'count' => $n], 'count'); };
    $m0 = $mvn(); $r = $cnt2([$k1 => [10, 13], $k2 => [10, '']]);
    ok($isOk($r, '1 count') && $oh($k1) === 13.0 && $oh($k2) === 10.0 && $mvn() === $m0 + 1 && one($c, "SELECT reason FROM office_supply_movements ORDER BY id DESC LIMIT 1") === 'Count correction', 'S7 count variance posts one Count correction, blank line skipped');
    $m0 = $mvn(); ok($isOk($cnt2([$k1 => [13, 13], $k2 => [10, 10]]), 'match') && $mvn() === $m0, 'S7 matching counts post nothing');
    $r = $cnt2([$k1 => [13, 20], $k2 => [99, 5]]);
    ok($isErr($r, 'changed since') && $oh($k1) === 13.0 && $oh($k2) === 10.0 && $mvn() === $m0, 'S7 stale snapshot on line 2 rejects the whole sheet (line 1 not applied)');
    $r = $cnt2([$k1 => [10, 15]]);
    ok($isErr($r, 'changed since') && $oh($k1) === 13.0, 'S7 re-posting an old sheet (double submit) is rejected');
    ok($isErr($cnt2([$k3 => [10, 2]]), 'reserved') && $isErr($cnt2([$k2 => [10, -5]]), 'between') && $isErr($cnt2([999999 => [1, 2]]), 'no longer exists') && $mvn() === $m0, 'S7 count below reserved / negative / unknown item rejected');
    $r = $cnt2([$k2 => [10, 'abc']]);
    ok($isErr($r) && $oh($k2) === 10.0, 'S7 non-numeric count "abc" must be rejected (code casts it to 0)');
    $r = $act('count', [], 'count');
    ok($isOk($r, 'match'), 'S7 count POST with no lines is harmless');

    // S8 Transfer
    $t1 = $mk('TR-1', 20); $t2 = $mk('TR-2', 5); $t3 = $mk('TR-3', 9, 0, 0);
    // Transfer needs a one-time form token: the page stores it in $_SESSION['inv_tok'][tok]; the harness seeds a fresh valid one per call.
    $trf = function ($dest, array $qty) use ($act, $ADMIN) { $t = bin2hex(random_bytes(8)); return $act('transfer', ['dest' => $dest, 'qty' => $qty, 'tok' => $t], 'transfer', $ADMIN + ['inv_tok' => [$t => 1]]); };
    $m0 = $mvn(); $r = $trf('bali', [$t1 => '4', $t2 => 1]);
    ok($isOk($r, '2 line') && $oh($t1) === 16.0 && $oh($t2) === 4.0 && $mvn() === $m0 + 2, 'S8 transfer to branch (case-insensitive) posts 2 TRANSFER_OUT lines');
    ok((int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$t1 AND movement_type='TRANSFER_OUT' AND reason='Transfer: BALI'") === 1, 'S8 reason stored as "Transfer: BALI" (upper-cased code)');
    $r = $trf('HR', [$t1 => 1]);
    ok($isOk($r) && $oh($t1) === 15.0 && (int)one($c, "SELECT COUNT(*) FROM office_supply_movements WHERE reason='Transfer: HR'") === 1, 'S8 transfer to a section (HR) accepted');
    $m0 = $mvn();
    ok($isErr($trf('ZZZZ', [$t1 => 1]), 'valid branch') && $isErr($trf('', [$t1 => 1]), 'valid branch') && $isErr($trf('OFJI', [$t1 => 1]), 'valid branch') && $isErr($trf('SWASIA', [$t1 => 1]), 'valid branch') && $mvn() === $m0, 'S8 unknown / blank / OFJI (not a branch) / SWASIA destination rejected');
    ok($isErr($trf('BALI', [$t1 => 0, $t2 => -3, 12345 => 'abc']), 'between') && $mvn() === $m0, 'S8 zero / negative qty rejected');
    $r = $trf('BALI', [$t1 => 2, $t2 => 50]);
    ok($isErr($r, 'negative available') && $oh($t1) === 15.0 && $oh($t2) === 4.0 && $mvn() === $m0, 'S8 insufficient on line 2 rolls back line 1 (all-or-nothing)');
    ok($isErr($trf('BALI', [$t1 => '99999999999'])) && $isErr($trf('BALI', [999999 => 1]), 'not found') && $oh($t1) === 15.0, 'S8 huge qty / unknown item rejected');
    $r = $trf('BALI', [$t3 => 2]);
    ok($oh($t3) === 9.0 && $isErr($r, 'inactive'), 'S8 [CHECK] transfer of an INACTIVE item is rejected');
    $m0 = $mvn(); $r = $trf('BALI', [$t1 => 'abc']); $r2x = $trf('BALI', [$t1 => '1', $t2 => '2x']);
    ok($isErr($r, 'numbers') && $isErr($r2x, 'numbers') && $mvn() === $m0 && $oh($t1) === 15.0, 'S8 transfer "abc" / "2x" quantity rejected, nothing written');
    // one-time token: missing / forged / reused tok rejected; a reused tok posts exactly once
    $m0 = $mvn();
    $rn = $act('transfer', ['dest' => 'BALI', 'qty' => [$t2 => 1]], 'transfer');
    $rf = $act('transfer', ['dest' => 'BALI', 'qty' => [$t2 => 1], 'tok' => 'forged'], 'transfer', $ADMIN + ['inv_tok' => ['other' => 1]]);
    ok($isErr($rn, 'already posted') && $isErr($rf, 'already posted') && $mvn() === $m0, 'S8 transfer without tok / with a tok not issued to this session rejected, nothing written');
    $keep = tempnam(sys_get_temp_dir(), 'tok'); unlink($keep); $tk = bin2hex(random_bytes(8));
    $dbl = function () use ($req, $ADMIN, $t2, $tk, $keep) { return $req('inventory.php', $ADMIN + ['inv_tok' => [$tk => 1]], ['view' => 'transfer'], ['action' => 'transfer', 'view' => 'transfer', 'dest' => 'BALI', 'qty' => [$t2 => 1], 'tok' => $tk], [], true, $keep); };
    $d1 = $dbl(); $d2 = $dbl(); if (is_file($keep)) unlink($keep);
    ok($isOk($d1, 'Transfer posted') && $isErr($d2, 'already posted') && $mvn() === $m0 + 1, 'S8 double submit of one tok = exactly one movement set (second rejected)');

    // S9 Ledger filters, month boundaries, year rollover, CSV
    $dd = $mk('DD-1', 1000);
    foreach ([['BALI', 10, '2026-11-30 23:59:59'], ['BALI', 20, '2026-12-01 00:00:00'], ['OFAR', 5, '2026-12-31 23:59:59'], ['BALI', 7, '2027-01-01 00:00:00'], ['BALI', 1, '2028-02-29 12:00:00']] as [$dest, $q, $at]) {
        inv_transfer($c, $dest, [$dd => $q]);
        $c->query("UPDATE office_supply_movements SET created_at='$at' WHERE id=" . (int)one($c, "SELECT MAX(id) FROM office_supply_movements WHERE supply_item_id=$dd"));
    }
    $idsFor = function ($mo) use ($c, $dd) { return ids(inv_ledger_rows($c, ['item' => $dd] + inv_ledger_filters(['month' => $mo]))); };
    $dm = []; $q = $c->query("SELECT id FROM office_supply_movements WHERE supply_item_id=$dd ORDER BY id"); while ($row = $q->fetch_row()) $dm[] = (int)$row[0];
    ok($idsFor('2026-11') === [$dm[0]] && $idsFor('2026-12') === [$dm[1], $dm[2]] && $idsFor('2027-01') === [$dm[3]] && $idsFor('2028-02') === [$dm[4]], 'S9 month filter: Nov 30 23:59:59 stays Nov, Dec 1 00:00:00 is Dec, Dec 31 23:59:59 is Dec, Jan 1 is next year, leap Feb 29 included');
    ok(inv_begin_balance($c, $dd, '2026-12-01') === 990.0 && inv_begin_balance($c, $dd, '2027-01-01') === 965.0 && inv_begin_balance($c, $dd, '2026-11-01') === 1000.0 && inv_begin_balance($c, $dd, '2030-01-01') === 957.0, 'S9 beginning balance across Nov/Dec/Jan rollover (1000, 990, 965; 957 = current when nothing later)');
    $f13 = inv_ledger_filters(['month' => '2026-13', 'company' => 'XX', 'area' => 'NOPE', 'item' => -5]);
    ok($f13['month'] === '' && $f13['company'] === '' && $f13['area'] === '' && $f13['item'] === 0, 'S9 invalid month / company / area / negative item are dropped by the filter parser');
    $fi = inv_ledger_filters(['month' => '2026-12', 'company' => 'OCAMPOS', 'location' => 'BALI']);
    ok(inv_ledger_rows($c, ['item' => $dd] + $fi) === [], 'S9 company OCAMPOS + location BALI (a SW branch) = no rows');
    $fo = inv_ledger_filters(['month' => '2026-12', 'company' => 'OCAMPOS']);
    ok(ids(inv_ledger_rows($c, ['item' => $dd] + $fo)) === [$dm[2]], 'S9 company OCAMPOS Dec = the OFAR row only');
    $fa = inv_ledger_filters(['area' => 'NORTH', 'month' => '2026-12']);
    ok(ids(inv_ledger_rows($c, ['item' => $dd] + $fa)) === [$dm[1]], 'S9 area NORTH (BALI) Dec = one row, OFAR excluded');
    // CSV export parity through the real page
    $csvRows = function ($body) { $tmpf = tempnam(sys_get_temp_dir(), 'csv'); file_put_contents($tmpf, preg_replace('/^\xEF\xBB\xBF/', '', $body)); $h = fopen($tmpf, 'r'); $rows = []; while (($r = fgetcsv($h, 0, ',', '"', '')) !== false) $rows[] = $r; fclose($h); unlink($tmpf); return $rows; };
    foreach ([['month' => '2026-12', 'company' => 'SW', 'location' => 'BALI'], ['month' => '2026-12', 'company' => 'OCAMPOS'], ['month' => '2026-11', 'area' => 'NORTH'], ['month' => '2028-02'], ['month' => '2027-01', 'company' => 'SW']] as $i => $flt) {
        $rr = $req('inventory.php', $ADMIN, ['view' => 'ledger', 'export' => '1'] + $flt);
        $rows = $csvRows($rr['body']); $head = array_shift($rows);
        $tbl = inv_ledger_rows($c, inv_ledger_filters($flt));
        $a = array_map(function ($r) { return $r[1] . '|' . $r[8]; }, $rows); $b = array_map(function ($r) { return $r['item_code'] . '|' . $r['reference_no']; }, $tbl);
        sort($a); sort($b);
        ok($head[0] === 'Date' && $a === $b && count($b) > 0, 'S9 CSV export #' . ($i + 1) . ' rows == table rows for ' . json_encode($flt) . ' (' . count($b) . ')');
    }
    $rr = $req('inventory.php', $ADMIN, ['view' => 'ledger', 'export' => '1', 'month' => '2031-01']);
    ok(count($csvRows($rr['body'])) === 1, 'S9 CSV export of an empty month = header only');
    foreach (['=CMD()', '+SUM(1)', '-1+1', '@x', "\tx", "\rx"] as $i => $evil) {
        $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('EV-$i','TEST','" . $c->real_escape_string($evil . 'ev') . "','PC',0,50)");
        $eid = (int)$c->insert_id; inv_transfer($c, 'BALI', [$eid => 1]);
    }
    $rr = $req('inventory.php', $ADMIN, ['view' => 'ledger', 'export' => '1', 'month' => $thisMonth, 'location' => 'BALI']);
    $rows = $csvRows($rr['body']); array_shift($rows); $evilSeen = 0; $evilOk = true;
    foreach ($rows as $r) if (preg_match('/^EV-/', $r[1]) || strpos($r[1], 'EV-') !== false) { $evilSeen++; if ($r[2][0] !== "'") $evilOk = false; }
    ok($evilSeen === 6 && $evilOk, "S9 CSV formula injection: = + - @ TAB CR item names all prefixed with ' ($evilSeen/6 rows)");
    $c->query("UPDATE office_supply_items SET item_code='=EVIL' WHERE item_code='EV-0'");
    $rr = $req('inventory.php', $ADMIN, ['view' => 'ledger', 'export' => '1', 'month' => $thisMonth, 'location' => 'BALI']);
    $rows = $csvRows($rr['body']); array_shift($rows); $codeOk = false;
    foreach ($rows as $r) if ($r[1] === "'=EVIL") $codeOk = true;
    ok($codeOk, 'S9 CSV formula injection also covers the Code column');
    $rp = $req('inventory.php', $ADMIN, ['view' => 'ledger', 'item' => $dd, 'month' => '2026-12', 'company' => 'SW', 'location' => 'BALI']);
    ok($rp['code'] === 200 && !preg_match($bad, $rp['body']) && strpos($rp['body'], 'Beginning balance') !== false, 'S9 item popup renders with Beginning balance row under company+location+month filters');

    // S10 Monthly Supplies link
    $ms1 = $mk('MS-1', 100); $ms2 = $mk('MS-2', 2);
    foreach ([['BRANCH', 'OFAR', $ms1, 5], ['BRANCH', 'BALI', $ms1, 5], ['SECTION', 'HR', $ms1, 3], ['BRANCH', 'BALI', $ms2, 5]] as [$t, $n, $i, $q]) ms_save_allotment($c, $t, $n, $i, $q);
    $iss = function ($t, $n, $id, $qty, $per = null, $kind = 'MONTHLY', $flag = 0, $date = '') use ($c, $thisMonth) { return ms_issue($c, $per ?? $thisMonth, $t, $n, [$id => ['issue' => true, 'qty' => $qty]], 'R', $kind, $flag, $date); };
    $m0 = $mvn(); $iss('BRANCH', 'OFAR', $ms1, 5); $iss('SECTION', 'HR', $ms1, 3);
    $mr = $c->query("SELECT movement_type, reference_no, reason FROM office_supply_movements WHERE supply_item_id=$ms1 ORDER BY id DESC LIMIT 2")->fetch_all(MYSQLI_ASSOC);
    ok($mvn() === $m0 + 2 && $oh($ms1) === 92.0 && $mr[0]['movement_type'] === 'MONTHLY_ISSUE' && strpos($mr[0]['reference_no'], 'MS-') === 0 && $mr[1]['reason'] === 'Monthly supplies: OFAR', 'S10 MONTHLY_ISSUE deducts stock, ref MS-..., reason names the requester');
    $inLed = function ($flt, $name) use ($c, $ms1) { foreach (inv_ledger_rows($c, ['item' => $ms1] + inv_ledger_filters($flt)) as $r) if ($r['dest'] === $name) return true; return false; };
    ok($inLed(['month' => $thisMonth, 'company' => 'OCAMPOS'], 'OFAR') && !$inLed(['month' => $thisMonth, 'company' => 'SW'], 'OFAR') && $inLed(['month' => $thisMonth, 'location' => 'HR'], 'HR') && !$inLed(['month' => $thisMonth, 'company' => 'SW'], 'HR') && !$inLed(['month' => $thisMonth, 'company' => 'OCAMPOS'], 'HR'), 'S10 MS issue shows in ledger by company/location (branch under its company; section HR only by location)');
    $m0 = $mvn();
    $ex = function ($fn) { try { $fn(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
    ok(stripos($ex(function () use ($iss, $ms1) { $iss('BRANCH', 'OFAR', $ms1, 1); }), 'Already issued') !== false, 'S10 second monthly kit for the same requester+month rejected');
    ok(stripos($ex(function () use ($iss, $ms1) { $iss('BRANCH', 'BALI', $ms1, 6); }), 'above the monthly allotment') !== false && stripos($ex(function () use ($iss, $ms1) { $iss('BRANCH', 'BALI', $ms1, 0); }), 'above 0') !== false && stripos($ex(function () use ($iss, $ms2) { $iss('BRANCH', 'BALI', $ms2, 5); }), 'available') !== false, 'S10 issue above allotment / zero qty / above stock rejected');
    ok(stripos($ex(function () use ($iss, $ms1) { $iss('BRANCH', 'BALI', $ms1, 1, date('Y-m', strtotime('+1 month'))); }), 'future') !== false && stripos($ex(function () use ($iss, $ms1) { $iss('BRANCH', 'BALI', $ms1, 1, null, 'MONTHLY', 0, '2020-01-01'); }), 'before the start') !== false && stripos($ex(function () use ($c, $ms1, $thisMonth) { ms_issue($c, $thisMonth, 'BRANCH', 'BALI', [$ms1 => ['issue' => false]], 'R'); }), 'Tick at least') !== false && $mvn() === $m0 && $oh($ms2) === 2.0, 'S10 future period / date before month / nothing ticked rejected, stock untouched');
    // Extra issue + ran-out-early
    ms_flag($c, $thisMonth, 'SECTION', 'HR', $ms1, 'ran out');
    ok(stripos($ex(function () use ($c, $thisMonth, $ms1) { ms_flag($c, $thisMonth, 'SECTION', 'HR', $ms1, 'again'); }), 'already reported') !== false && $ex(function () use ($c, $thisMonth, $ms2) { ms_flag($c, $thisMonth, 'SECTION', 'HR', $ms2, 'x'); }) !== '', 'S10 duplicate open flag / item outside the requester list rejected');
    $fid = (int)one($c, "SELECT id FROM supply_runout_flags WHERE requester_name='HR' AND supply_item_id=$ms1 ORDER BY id DESC LIMIT 1");
    $iss('SECTION', 'HR', $ms1, 2, null, 'EXTRA', $fid);
    $mr = $c->query("SELECT movement_type, reference_no FROM office_supply_movements WHERE supply_item_id=$ms1 ORDER BY id DESC LIMIT 1")->fetch_assoc();
    ok($mr['movement_type'] === 'EXTRA_ISSUE' && strpos($mr['reference_no'], 'MS-') === 0 && $oh($ms1) === 90.0 && one($c, "SELECT status FROM supply_runout_flags WHERE id=$fid") === 'RESOLVED' && stripos($ex(function () use ($iss, $ms1, $fid) { $iss('SECTION', 'HR', $ms1, 2, null, 'EXTRA', $fid); }), 'no longer open') !== false, 'S10 EXTRA_ISSUE deducts once, flag RESOLVED, replay rejected');
    $adl = ms_adl_for_branch($c, 'BALI');
    $c->query("INSERT INTO supply_runout_flags (period, requester_type, requester_name, supply_item_id, flagged_by, adl_stage, adl_user_id) VALUES ('$thisMonth','BRANCH','BALI',$ms1,8,'PENDING'," . (int)$adl['id'] . ")");
    $bf = (int)$c->insert_id;
    ok(stripos($ex(function () use ($c, $bf, $adl) { ms_adl_decide($c, $bf, $adl['id'], 'REJECT', '', 0, null); }), 'reason') !== false && $ex(function () use ($c, $bf) { ms_adl_decide($c, $bf, 999999, 'REJECT', 'no', 0, null); }) !== '', 'S10 ADL reject needs a reason; a different ADL cannot decide');
    ms_adl_decide($c, $bf, $adl['id'], 'REJECT', 'photo shows stock', 0, null);
    ok(one($c, "SELECT adl_stage FROM supply_runout_flags WHERE id=$bf") === 'REJECTED' && one($c, "SELECT status FROM supply_runout_flags WHERE id=$bf") === 'DISMISSED' && stripos($ex(function () use ($c, $thisMonth, $ms1) { ms_flag($c, $thisMonth, 'BRANCH', 'BALI', $ms1, 'retry'); }), 'already reported') !== false && $ex(function () use ($iss, $ms1, $bf) { $iss('BRANCH', 'BALI', $ms1, 1, null, 'EXTRA', $bf); }) !== '' && $ex(function () use ($c, $bf, $adl) { ms_adl_decide($c, $bf, $adl['id'], 'APPROVE', '', 0, null); }) !== '', 'S10 ADL Reject is final: no re-report, no extra issue, cannot be re-decided');
    $c->query("DELETE FROM adl_branch_assignments WHERE branch_code='BALI'"); // restore below
    ok(stripos($ex(function () use ($c, $thisMonth, $ms2) { ms_flag($c, $thisMonth, 'BRANCH', 'BALI', $ms2, 'x'); }), 'no ADL') !== false && stripos($ex(function () use ($c, $thisMonth, $ms1) { ms_flag($c, $thisMonth, 'BRANCH', 'OFAR', $ms1, 'x'); }), 'no ADL') !== false, 'S10 branch without an ADL (BALI after unassign, OFAR Ocampos) cannot report');
    $c->query("INSERT INTO adl_branch_assignments (branch_code, adl_user_id) VALUES ('BALI'," . (int)$adl['id'] . ")");
    ok(stripos($ex(function () use ($c, $thisMonth, $ms2) { ms_flag($c, $thisMonth, 'BRANCH', 'BALI', $ms2, 'x'); }), 'photo') !== false, 'S10 branch with ADL but no photo cannot report');

    // S11 Monthly Need + branch map + kits
    $exp = ['OCAMPOS' => 6, 'MM1' => 10, 'MM2' => 8, 'MM3' => 9, 'NORTH' => 8, 'PROVINCE SOUTH' => 10, 'METRO SOUTH' => 8, 'VIS' => 5, 'MIN' => 5];
    $cntMap = array_map('count', inv_branch_map());
    ok($cntMap === $exp && count(inv_all_branches()) === 69 && count(array_unique(inv_all_branches())) === 69 && inv_branch_area('OFJI') === '' && inv_branch_company('OFJI') === '' && inv_branch_company('BALI') === 'SW' && inv_branch_company('OBIC') === 'OCAMPOS', 'S11 69-branch map totals per area (6/10/8/9/8/10/8/5/5), no duplicates, OFJI not a branch');
    $_SESSION = ['user_id' => 20, 'email' => 'sc@t.l', 'role' => 'STOCK_CONTROL', 'department' => 'STOCK MANAGEMENT - SC1', 'branch' => ''];
    ok(ms_session_requester() === ['type' => 'SECTION', 'name' => 'Stock Control'], 'S11 Stock Control account maps to section Stock Control');
    $_SESSION = ['user_id' => 7, 'email' => 'adm@test.local', 'role' => 'ADMIN', 'department' => 'ADMIN OFFICE', 'branch' => ''];
    $n1 = $mk('NEED-1', 100, 10); $n2 = $mk('NEED-2', 5);
    foreach ([['SECTION', 'HR', 3], ['SECTION', 'Admin', 2], ['BRANCH', 'OFAR', 4], ['BRANCH', 'OBIC', 1], ['BRANCH', 'BALI', 6], ['BRANCH', 'SMBB', 2], ['BRANCH', 'OFJI', 7], ['SECTION', 'Stock Control', 7], ['BRANCH', 'FAR3', 0]] as [$t, $n, $q]) ms_save_allotment($c, $t, $n, $n1, $q);
    ms_save_allotment($c, 'SECTION', 'HR', $n2, 10);
    $need = []; foreach (inv_monthly_need($c) as $r) $need[$r['item_code']] = $r;
    ok($need['NEED-1']['sections'] == 12 && $need['NEED-1']['ocampos'] == 5 && $need['NEED-1']['sw'] == 8 && $need['NEED-1']['total'] == 25 && $need['NEED-1']['available'] == 90, 'S11 Monthly Need: sections 12 (HR3+Admin2+OFJI/Stock Control 7 counted once), Ocampos 5, SW 8, total 25, available 90; inactive (0) allotment excluded');
    ok($need['NEED-2']['total'] == 10 && $need['NEED-2']['available'] == 5, 'S11 Monthly Need shortage case: need 10 vs available 5');
    $rn = $req('inventory.php', $ADMIN, ['view' => 'need']);
    ok($rn['code'] === 200 && !preg_match($bad, $rn['body']) && strpos($rn['body'], 'inv-short') !== false, 'S11 Monthly Need page renders and flags the shortage');
    $kb = $mk('KIT-1', 10); $kx = $mk('KIT-X', 10, 0, 0);
    $kit = function ($f) use ($act) { return $act('kit_save', $f, 'kits'); };
    $r = $act('kit_add', ['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'item_id' => $kb, 'qty_per_month' => 2], 'kits');
    ok($isOk($r, 'added') && count(ms_allotments($c, 'SECTION', 'Legal')) === 1, 'S11 kit_add creates a requester with its first item');
    ok($isErr($act('kit_add', ['requester_type' => 'SECTION', 'requester_name' => 'Legal2', 'item_id' => $kb, 'qty_per_month' => 0], 'kits')) && $isErr($act('kit_add', ['requester_type' => 'NOPE', 'requester_name' => 'X', 'item_id' => $kb, 'qty_per_month' => 1], 'kits')) && $isErr($act('kit_add', ['requester_type' => 'SECTION', 'requester_name' => '', 'item_id' => $kb, 'qty_per_month' => 1], 'kits')) && $isErr($act('kit_add', ['requester_type' => 'SECTION', 'requester_name' => 'Legal3', 'item_id' => $kx, 'qty_per_month' => 1], 'kits'), 'active supply item'), 'S11 kit_add zero qty / bad type / blank name / inactive item rejected');
    $r = $kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => [$kb => 3, $n1 => 100000]]);
    ok($isErr($r, '99,999') && (float)ms_allotments($c, 'SECTION', 'Legal')[0]['qty_per_month'] === 2.0, 'S11 kit_save with one bad line (> 99,999) saves nothing (atomic)');
    $r = $kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => [$kb => 4], 'new_item' => $n1, 'new_qty' => 1]);
    ok($isOk($r, 'Kit saved') && count(ms_allotments($c, 'SECTION', 'Legal')) === 2, 'S11 kit_save updates a line and adds a new item');
    $r = $kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => [$kb => -2]]);
    ok($isErr($r) && $isErr($kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => []]), 'Nothing to save'), 'S11 kit_save negative qty / empty form rejected');
    $al0 = (float)ms_allotments($c, 'SECTION', 'Legal')[0]['qty_per_month']; $nl0 = count(ms_allotments($c, 'SECTION', 'Legal'));
    $ka1 = $kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => [$kb => 'abc']]);
    $ka2 = $kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => [$kb => '3x']]);
    $ka3 = $kit(['requester_type' => 'SECTION', 'requester_name' => 'Legal', 'qty' => [$kb => 5], 'new_item' => $n2, 'new_qty' => '1abc']);
    $ka4 = $act('kit_add', ['requester_type' => 'SECTION', 'requester_name' => 'LegalAbc', 'item_id' => $kb, 'qty_per_month' => 'abc'], 'kits');
    ok($isErr($ka1, 'number') && $isErr($ka2, 'number') && $isErr($ka3, 'number') && $isErr($ka4) && (float)ms_allotments($c, 'SECTION', 'Legal')[0]['qty_per_month'] === $al0 && count(ms_allotments($c, 'SECTION', 'Legal')) === $nl0 && !ms_allotments($c, 'SECTION', 'LegalAbc'), 'S11 kit_save / kit_add "abc" / "3x" / new_qty "1abc" rejected, atomic (line 1 of the bad sheet not saved)');
    $r = $act('kit_copy', ['source' => 'SECTION|Legal', 'requester_type' => 'SECTION', 'requester_name' => 'Legal Copy'], 'kits');
    ok($isOk($r, 'copied') && count(ms_allotments($c, 'SECTION', 'Legal Copy')) === 2 && $isErr($act('kit_copy', ['source' => 'SECTION|NobodyHere', 'requester_type' => 'SECTION', 'requester_name' => 'X2'], 'kits'), 'no active items'), 'S11 kit_copy copies active lines; empty source rejected');
    $kits = ms_allotments($c, 'SECTION', 'HR'); $kitsL = ms_allotments($c, 'SECTION', 'Legal');
    ok(count($kits) >= 1 && count($kitsL) === 2 && array_sum(array_column($kitsL, 'qty_per_month')) == 5, 'S11 kits are independent per requester (HR unchanged by Legal edits)');

    // S12 Summary Monthly/Quarterly/Yearly + periods
    $sumFor = function ($get) use ($req, $ADMIN, $csvRows) { $rr = $req('inventory.php', $ADMIN, ['view' => 'summary', 'download' => '1'] + $get); foreach ($csvRows($rr['body']) as $r) if (($r[0] ?? '') === 'DD-1') return array_map('floatval', array_slice($r, 3, 4)); return null; };
    $y26 = substr($today, 0, 4) === '2026';
    if ($y26) {
        $dec = (10 + 20 + ($today >= '2026-12-31' ? 5 : 0));
        ok($sumFor(['ptype' => 'm', 'sel' => [12]]) === [990.0, 0.0, 20.0 + ($today >= '2026-12-31' ? 5 : 0), 970.0 - ($today >= '2026-12-31' ? 5 : 0)], 'S12 Monthly Dec: opening 990, out 20(+5 if Dec 31 passed), closing = opening - out');
        ok($sumFor(['ptype' => 'm', 'sel' => [11]]) === [1000.0, 0.0, 10.0, 990.0], 'S12 Monthly Nov: opening 1000, out 10, closing 990');
        ok($sumFor(['ptype' => 'q', 'sel' => [4]]) === [1000.0, 0.0, (float)$dec, 1000.0 - $dec], 'S12 Quarterly Q4: opening 1000, out Nov+Dec, closing = opening - out');
        ok($sumFor(['ptype' => 'y', 'sel' => [2026]]) === $sumFor(['ptype' => 'q', 'sel' => [1, 2, 3, 4]]) && $sumFor(['ptype' => 'y', 'sel' => [2026]]) === $sumFor(['ptype' => 'm']) , 'S12 Yearly 2026 == all quarters == Monthly default (All periods)');
        ok($sumFor(['ptype' => 'm', 'sel' => [1]]) === [1000.0, 0.0, 0.0, 1000.0] && $sumFor(['ptype' => 'q', 'sel' => [1]]) === [1000.0, 0.0, 0.0, 1000.0], 'S12 empty periods (Jan / Q1) show opening = closing, no movement');
        ok($sumFor(['ptype' => 'm', 'sel' => [1, 12]]) === $sumFor(['ptype' => 'y', 'sel' => [2026]]), 'S12 partial/non-adjacent ticks (Jan+Dec) use one span Jan..Dec (documented shortcut)');
        ok($sumFor(['ptype' => 'y', 'sel' => [2025]]) === $sumFor(['ptype' => 'y']) && $sumFor(['ptype' => 'x', 'sel' => [99]]) !== null, 'S12 invalid period type / out-of-range ticks fall back to All (Clear) instead of erroring');
        $fut = $req('inventory.php', $ADMIN, ['view' => 'summary', 'ptype' => 'm', 'sel' => [12]]);
        ok($fut['code'] === 200 && !preg_match($bad, $fut['body']), 'S12 Summary page renders');
    } else note('S12 page-level summary period checks skipped: the page uses date(Y) and fixtures are dated 2026');
    $sm = []; foreach (inv_summary($c, '2026-12-01', '2026-12-31') as $r) $sm[$r['item_code']] = $r;
    $sm2 = []; foreach (inv_summary($c, '2027-01-01', '2027-01-31') as $r) $sm2[$r['item_code']] = $r;
    ok($sm['DD-1']['opening'] == 990 && $sm['DD-1']['out_qty'] == 25 && $sm['DD-1']['closing'] == 965 && $sm2['DD-1']['opening'] == 965 && $sm2['DD-1']['out_qty'] == 7 && $sm2['DD-1']['closing'] == 958, 'S12 inv_summary year rollover: Dec closing 965 == Jan opening 965, Jan out 7 -> 958');
    $bad2 = 0; foreach (inv_summary($c, '2026-11-01', '2026-12-31') as $r) if (abs($r['opening'] + $r['in_qty'] - $r['out_qty'] - $r['closing']) > 0.0001) $bad2++;
    ok($bad2 === 0, 'S12 opening + in - out == closing for every item');
    $c->query("UPDATE office_supply_items SET is_active=0 WHERE item_code='AD-3'");
    ok(!isset(array_column(inv_summary($c, '2030-01-01', '2030-01-31'), null, 'item_code')['AD-3']), 'S12 inactive item without movement in the period hidden from Summary');

    // S13 every view renders (empty + populated filters) and no PHP notices
    $viewsList = ['status', 'ledger', 'adjust', 'reasons', 'receive', 'count', 'transfer', 'kits', 'need', 'reorder', 'summary', 'dead', 'categories', 'add', 'deactivate', 'import'];
    $badViews = [];
    foreach ($viewsList as $v) foreach ([[], ['cat' => 'NO-SUCH-CAT', 'month' => '2031-01', 'q' => "x'\"<script>"]] as $extra) {
        $mm = []; $rv = $req('inventory.php', $ADMIN, ['view' => $v] + $extra);
        if ($rv['code'] !== 200 || preg_match($bad, $rv['body'], $mm) || strpos($rv['body'], "x'\"<script>") !== false) $badViews[] = $v . (count($extra) ? '(filtered)' : '') . '=' . $rv['code'] . ($mm[0] ?? '');
    }
    ok(!$badViews, 'S13 all 16 views render for populated + empty/hostile filters without notices or reflected <script>' . ($badViews ? ': ' . implode(',', $badViews) : ''));
    $rd = $req('inventory.php', $ADMIN, ['view' => 'dead']);
    ok(strpos($rd['body'], 'ITEM GT-1') !== false || strpos($rd['body'], 'Never') !== false, 'S13 Dead Stock lists never-issued stock (populated)');
    $rd = $req('inventory.php', $ADMIN, ['view' => 'dead', 'cat' => 'NO-SUCH-CAT']);
    ok($rd['code'] === 200 && !preg_match($bad, $rd['body']), 'S13 Dead Stock empty state renders');

    // S14 Categories / UOM / Import via admin_supplies.php (existing handlers)
    $sl = function ($f, $sess = null) use ($req, $ADMIN) { return $req('admin_supplies.php', $sess ?? $ADMIN, ['view' => 'inventory'], ['action' => 'save_supply_list'] + $f); };
    $r = $sl(['list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'newcat']);
    ok($isOk($r, 'added') && (int)one($c, "SELECT COUNT(*) FROM office_supply_categories WHERE name='NEWCAT'") === 1, 'S14 category add (upper-cased)');
    ok($isErr($sl(['list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'NewCat']), 'exist') && (int)one($c, "SELECT COUNT(*) FROM office_supply_categories WHERE name='NEWCAT'") === 1, 'S14 duplicate category rejected (case-insensitive)');
    $r = $sl(['list_type' => 'UOM', 'operation' => 'ADD', 'name' => 'boxx']);
    ok($isOk($r) && $isErr($sl(['list_type' => 'UOM', 'operation' => 'ADD', 'name' => 'BOXX']), 'exist') && $isErr($sl(['list_type' => 'UOM', 'operation' => 'ADD', 'name' => str_repeat('U', 31)]) ) && $isErr($sl(['list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => '  '])) && $isErr($sl(['list_type' => 'BOGUS', 'operation' => 'ADD', 'name' => 'X'])), 'S14 UOM add / dup / 31-char / blank name / bad list type');
    $cid = (int)one($c, "SELECT id FROM office_supply_categories WHERE name='NEWCAT'");
    $sl(['list_type' => 'CATEGORY', 'operation' => 'TOGGLE', 'list_id' => $cid]);
    $off = (int)one($c, "SELECT is_active FROM office_supply_categories WHERE id=$cid");
    $sl(['list_type' => 'CATEGORY', 'operation' => 'TOGGLE', 'list_id' => $cid]);
    ok($off === 0 && (int)one($c, "SELECT is_active FROM office_supply_categories WHERE id=$cid") === 1 && $isErr($sl(['list_type' => 'CATEGORY', 'operation' => 'TOGGLE', 'list_id' => 999999]), 'not found'), 'S14 category toggle inactive/active; unknown id rejected');
    $rr = $sl(['list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'HACK'], $forbid['RETAIL-OFAR']);
    ok((int)one($c, "SELECT COUNT(*) FROM office_supply_categories WHERE name='HACK'") === 0, 'S14 branch (RETAIL) cannot add categories');
    $imp = function ($files, $post = []) use ($req, $ADMIN) { return $req('admin_supplies.php', $ADMIN, ['view' => 'inventory'], ['action' => 'import_supply_master'] + $post, $files); };
    ok($isErr($imp([]), 'valid CSV') && $isErr($imp(['master_file' => ['name' => 'x.xlsx', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 10]]), 'CSV') && $isErr($imp(['master_file' => ['name' => 'x.csv', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 3 * 1024 * 1024]]), 'between') && $isErr($imp(['master_file' => ['name' => 'x.csv', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 0]]), 'between'), 'S14 import: no file / wrong extension / >2MB / empty rejected before parsing');
    note('S14 import parsing needs is_uploaded_file(): covered over real HTTP uploads in tasks/inventory/deep.php (php -S + curl).');

    // S15 Migrations idempotent + seed re-run
    $c->query("INSERT INTO supply_adjust_reasons (name, direction, needs_remarks) VALUES ('Mig custom','BOTH',0)");
    $c->query("INSERT INTO supply_deliveries (dr_no, supplier, delivered_on, received_by) VALUES ('MIG-DR','S','$today',7)");
    $before = [(int)one($c, "SELECT COUNT(*) FROM supply_adjust_reasons"), $drn(), $mvn(), (int)one($c, "SELECT COUNT(*) FROM office_supply_items")];
    $migOk = true;
    foreach (['001_supply_adjust_reasons.sql', '002_supply_deliveries.sql', '001_supply_adjust_reasons.sql', '002_supply_deliveries.sql'] as $mf) {
        if (!$c->multi_query(file_get_contents(__DIR__ . '/migrations/' . $mf))) $migOk = false;
        do { if ($rs = $c->store_result()) $rs->free(); } while ($c->more_results() && $c->next_result());
        if ($c->errno) $migOk = false;
    }
    $after = [(int)one($c, "SELECT COUNT(*) FROM supply_adjust_reasons"), $drn(), $mvn(), (int)one($c, "SELECT COUNT(*) FROM office_supply_items")];
    ok($migOk && $before === $after && (int)one($c, "SELECT COUNT(*) FROM supply_adjust_reasons WHERE name='Mig custom'") === 1, 'S15 migrations 001+002 re-run twice: no error, no data loss, no duplicate seed rows');
    $c->query("DROP TABLE supply_deliveries"); $c->query("DROP TABLE supply_adjust_reasons");
    $freshOk = true;
    foreach (['001_supply_adjust_reasons.sql', '002_supply_deliveries.sql'] as $mf) { $c->multi_query(file_get_contents(__DIR__ . '/migrations/' . $mf)); do { if ($rs = $c->store_result()) $rs->free(); } while ($c->more_results() && $c->next_result()); if ($c->errno) $freshOk = false; }
    ok($freshOk && (int)one($c, "SELECT COUNT(*) FROM supply_adjust_reasons WHERE name='Count correction'") === 1, 'S15 migrations rebuild both tables from scratch (seed reasons present)');
    note('S15 000_backup.ps1 not run: it dumps the real DB (prod/local), outside the fixture.');
    $o3 = $run(); $users3 = (int)one($c, "SELECT COUNT(*) FROM users"); $asg3 = (int)one($c, "SELECT COUNT(*) FROM adl_branch_assignments");
    ok($users3 === $users1 && $asg3 === $asg1 && strpos($o3, 'Users inserted: 0') !== false, "S15 seed_local third run inserts no users (users1=$users1 users3=$users3 asg1=$asg1 asg3=$asg3)");

    // S16 users.php RETAIL branch validation (logic level)
    $uphp = file_get_contents("$root/users.php");
    $valid = array_merge(inv_all_branches(), ['SWASIA']);
    $okAll = true; foreach (inv_all_branches() as $b) if (!in_array($b, $valid, true)) $okAll = false;
    ok(substr_count($uphp, '$role === "RETAIL" && !in_array($branch, $branches, true)') === 2 && substr_count($uphp, '$role === "RETAIL" && $branch === ""') === 2 && strpos($uphp, '$branches = array_merge(inv_all_branches(), ["SWASIA"]);') !== false, 'S16 users.php: add AND edit both reject blank + invalid RETAIL branch, list = 69 codes + SWASIA');
    ok($okAll && count($valid) === 70 && !in_array('ZZZZ', $valid, true) && !in_array('', $valid, true) && !in_array('ofar', $valid, true) && !in_array('OFJI', $valid, true), 'S16 valid branch list: every mapped code accepted; ZZZZ / blank / lowercase / OFJI rejected (strict match)');

    // S18 Round-2 loopholes: ONE role table, GET-only writes, as-if-2027 Summary, CSV encoding, Location exact match, popup edge cases
    $fp = function () use ($c) { return implode('|', [one($c, "SELECT COUNT(*) FROM office_supply_movements"), one($c, "SELECT COUNT(*) FROM supply_deliveries"), one($c, "SELECT COUNT(*) FROM supply_adjust_reasons"), one($c, "SELECT COUNT(*) FROM supply_allotments"), one($c, "SELECT ROUND(SUM(on_hand_qty),2) FROM office_supply_items"), one($c, "SELECT COUNT(*) FROM office_supply_categories"), one($c, "SELECT COUNT(*) FROM office_supply_uoms"), one($c, "SELECT COUNT(*) FROM office_supply_items")]); };
    $gi = $mk('RT-1', 40); $ccId = $rid('Count correction');
    $posts = [
        'adjust' => ['item_id' => $gi, 'new_qty' => 1, 'reason_id' => $ccId],
        'reason_add' => ['name' => 'Role probe', 'direction' => 'IN'],
        'reason_toggle' => ['reason_id' => $found],
        'receive' => ['dr_no' => 'ROLE-DR', 'delivered_on' => $today, 'qty' => [$gi => 3]],
        'count' => ['snap' => [$gi => 40], 'count' => [$gi => 1]],
        'transfer' => ['dest' => 'BALI', 'qty' => [$gi => 3], 'tok' => 'rt'],
        'kit_save' => ['requester_type' => 'SECTION', 'requester_name' => 'HR', 'qty' => [$gi => 9]],
        'kit_add' => ['requester_type' => 'SECTION', 'requester_name' => 'RoleProbe', 'item_id' => $gi, 'qty_per_month' => 1],
        'kit_copy' => ['source' => 'SECTION|HR', 'requester_type' => 'SECTION', 'requester_name' => 'RoleCopy'],
        'nope' => [],
    ];
    $hasLogin = function ($r) { foreach ((array)$r['headers'] as $h) if (stripos($h, 'Location: login.php') === 0) return true; return $r['code'] === 302; };
    $badCells = []; $cells = 0;
    foreach ($forbid + ['ANON' => []] as $label => $sess) {
        $f0 = $fp(); $row = [];
        $isDenied = function ($r) use ($label, $hasLogin) { return $label === 'ANON' ? $hasLogin($r) : $r['code'] === 403; };
        $cellsReq = ['GET status' => $req('inventory.php', $sess, ['view' => 'status']), 'GET ledger csv' => $req('inventory.php', $sess, ['view' => 'ledger', 'export' => '1']), 'GET summary csv' => $req('inventory.php', $sess, ['view' => 'summary', 'download' => '1'])];
        foreach ($posts as $a => $fl) $cellsReq[$a] = $req('inventory.php', $sess + ($a === 'transfer' ? ['inv_tok' => ['rt' => 1]] : []), ['view' => 'status'], ['action' => $a, 'view' => 'status'] + $fl);
        foreach ($cellsReq as $k => $r) { $cells++; $row[] = "$k=" . $r['code']; if (!$isDenied($r)) $badCells[] = "$label/$k=" . $r['code']; }
        $ri = $req('admin_supplies.php', $sess, ['view' => 'inventory'], ['action' => 'import_supply_master'], ['master_file' => ['name' => 'x.csv', 'tmp_name' => __FILE__, 'error' => 0, 'size' => 50]]);
        $rl = $req('admin_supplies.php', $sess, ['view' => 'inventory'], ['action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'ROLEPROBE']);
        $cells += 2; foreach (['import' => $ri, 'save_supply_list' => $rl] as $k => $r) if (($r['flash'][0] ?? '') === 'ok') $badCells[] = "$label/admin_supplies:$k succeeded";
        if ($fp() !== $f0) $badCells[] = "$label changed data";
        note("S18 $label: " . implode(' ', array_map(function ($s) { return str_replace([' csv', 'GET '], ['', 'G:'], $s); }, $row)));
    }
    ok(!$badCells, 'S18 ROLE TABLE: ' . $cells . ' cells (8 identities incl. no-session x 3 GET + 10 POST actions via inventory.php + import/save_supply_list via admin_supplies.php) all denied, zero data change' . ($badCells ? ' BAD: ' . implode(', ', array_slice($badCells, 0, 8)) : ''));
    $okRoles = true; $fa = $fp();
    foreach (['STAFF/ADMIN OFFICE' => $AOFF, 'ADMIN' => $ADMIN] as $label => $sess) {
        $g = $req('inventory.php', $sess, ['view' => 'status']); $p = $req('inventory.php', $sess, ['view' => 'reasons'], ['action' => 'reason_add', 'name' => "Probe $label", 'direction' => 'IN']);
        if ($g['code'] !== 200 || !$isOk($p, 'Reason added')) $okRoles = false;
    }
    ok($okRoles, 'S18 allowed identities (STAFF/ADMIN OFFICE, ADMIN) can GET and POST');
    $f0 = $fp();
    foreach ($posts as $a => $fl) $req('inventory.php', $ADMIN + ['inv_tok' => ['rt' => 1]], ['view' => 'status', 'action' => $a] + $fl);
    $req('admin_supplies.php', $ADMIN, ['view' => 'inventory', 'action' => 'save_supply_list', 'list_type' => 'CATEGORY', 'operation' => 'ADD', 'name' => 'GETCAT']);
    $req('admin_supplies.php', $ADMIN, ['mode' => 'inventory', 'action' => 'import_supply_master']);
    ok($fp() === $f0, 'S18 direct GET of every POST-only action (admin session, valid tok) changes nothing');

    // Summary period math as if today were 2027-06-15 (temp copy of inventory.php with the two date calls pinned; no app file edited)
    $nrep = 0; $asifSrc = str_replace(["intval(date('Y'))", "if (\$to > date('Y-m-d')) \$to = date('Y-m-d');"], ['2027', "if (\$to > '2027-06-15') \$to = '2027-06-15';"], file_get_contents("$root/inventory.php"), $nrep);
    $asif = "$root/_inv_asif2027_tmp.php"; file_put_contents($asif, $asifSrc);
    $s27 = function ($get) use ($req, $ADMIN, $csvRows) { $rr = $req('_inv_asif2027_tmp.php', $ADMIN, ['view' => 'summary', 'download' => '1'] + $get); $hdr = strpos(ltrim($rr['body'], "\xEF\xBB\xBF"), 'Code,Item,UOM') === 0; foreach ($csvRows($rr['body']) as $r) if (($r[0] ?? '') === 'DD-1') return array_map('floatval', array_slice($r, 3, 4)); return $hdr ? 'empty' : 'BROKEN:' . substr($rr['body'], 0, 80); };
    ok($nrep === 2, "S18 as-if-2027 temp copy pinned both date calls ($nrep/2)");
    $closeJan = [965.0, 0.0, 7.0, 958.0];
    ok($s27(['ptype' => 'y', 'sel' => [2027]]) === $closeJan && $s27(['ptype' => 'y', 'sel' => [2026]]) === [1000.0, 0.0, 35.0, 965.0] && $s27(['ptype' => 'y']) === [1000.0, 0.0, 42.0, 958.0] && $s27(['ptype' => 'y', 'sel' => [2026, 2027]]) === [1000.0, 0.0, 42.0, 958.0], 'S18 2027: Yearly 2027 (opening 965, out 7), Yearly 2026 (1000/35/965), All = 2026..2027-06-15 (1000/42/958)');
    ok($s27(['ptype' => 'm', 'sel' => [1]]) === $closeJan && $s27(['ptype' => 'q', 'sel' => [1]]) === $closeJan && $s27(['ptype' => 'q', 'sel' => [2]]) === [958.0, 0.0, 0.0, 958.0], 'S18 2027: Jan and Q1 show the Jan 1 movement; Q2 (no data) shows opening = closing = 958, no movement');
    ok($s27(['ptype' => 'm', 'sel' => [7, 8, 9, 10, 11, 12]]) === 'empty' && $s27(['ptype' => 'q', 'sel' => [3]]) === 'empty' && $s27(['ptype' => 'q', 'sel' => [4]]) === 'empty', 'S18 2027: periods after the pinned today (Jul-Dec, Q3, Q4) give an empty list, not an error');
    ok($s27(['ptype' => 'y', 'sel' => [2025]]) === $s27(['ptype' => 'y']) && $s27(['ptype' => 'y', 'sel' => '']) === $s27(['ptype' => 'y']) && $s27(['ptype' => 'm', 'sel' => []]) === $s27(['ptype' => 'm']), 'S18 2027: out-of-range year / empty selection (Clear) fall back to All');
    $rp = $req('_inv_asif2027_tmp.php', $ADMIN, ['view' => 'summary', 'ptype' => 'y', 'sel' => [2027]]);
    ok($rp['code'] === 200 && !preg_match($bad, $rp['body']) && strpos($rp['body'], '2027') !== false, 'S18 2027: Summary page renders with the 2027 option');
    unlink($asif);

    // CSV encoding: comma, quote, backslash-quote, newline, non-ASCII must round-trip through a strict RFC-4180 parser (escape char disabled)
    $nm = "Ni\u{f1}o, \"quoted\" A\\\"B\nline2";
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty) VALUES ('CSV-Q','TEST','" . $c->real_escape_string($nm) . "','PC',0,5)");
    inv_transfer($c, 'BALI', [(int)$c->insert_id => 1]);
    $rr = $req('inventory.php', $ADMIN, ['view' => 'ledger', 'export' => '1', 'month' => $thisMonth, 'location' => 'BALI']);
    $got = null; foreach ($csvRows($rr['body']) as $r) if (($r[1] ?? '') === 'CSV-Q') $got = $r[2];
    ok($got === $nm, 'S18 CSV round-trip of comma + quotes + backslash-quote + newline + n-tilde item name' . ($got === $nm ? '' : ' (got ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ')'));
    ok(substr($rr['body'], 0, 3) === "\xEF\xBB\xBF", 'S18 [CHECK] CSV starts with a UTF-8 BOM (otherwise Excel shows n-tilde names as garbage)');

    // Ledger Location is an exact match (not LIKE), hostile text is inert, area/location conflicts give nothing
    $locN = function ($loc, $extra = []) use ($c, $dd) { $f = inv_ledger_filters(['location' => $loc, 'month' => '2026-12'] + $extra); $sqlOk = mysqli_query($c, "SELECT 1 FROM " . inv_ledger_from_sql() . " WHERE " . inv_ledger_where($c, $f)) !== false; return $sqlOk ? count(inv_ledger_rows($c, ['item' => $dd] + $f)) : -1; };
    ok($locN('BALI') === 1 && $locN(' BALI ') === 1 && $locN('OFAR') === 1 && $locN('BAL') === 0 && $locN('B_LI') === 0 && $locN('BALI%') === 0 && $locN('%') === 0 && $locN('_') === 0, 'S18 Location is exact: BALI/OFAR 1 row each; BAL, B_LI, BALI%, %, _ match nothing');
    $hostile = [$locN("BALI' OR '1'='1"), $locN('BALI" OR 1=1 -- '), $locN('BALI\\'), $locN("BALI';DROP TABLE office_supply_items;--"), $locN("BA\0LI"), (int)one($c, "SELECT COUNT(*) FROM office_supply_items") > 0 ? 0 : 1];
    ok($hostile === [0, 0, 0, 0, 0, 0], 'S18 Location with quote / backslash / NUL / DROP payload: valid SQL, zero rows, tables intact ' . json_encode($hostile));
    ok($locN('', ['area' => 'NORTH']) === 1 && $locN('OFAR', ['area' => 'NORTH']) === 0 && $locN('BALI', ['company' => 'OCAMPOS']) === 0 && $locN('', ['company' => 'OCAMPOS']) === 1, 'S18 area/company + Location combine with AND (OFAR is not NORTH; BALI is not OCAMPOS)');

    // Item popup edge cases
    $zi = $mk('ZERO-1', 7);
    $pop = function ($q) use ($req, $ADMIN) { return $req('inventory.php', $ADMIN, ['view' => 'ledger'] + $q); };
    $pz = $pop(['item' => $zi]); $pu = $pop(['item' => 999999]); $pa = $pop(['item' => 'abc']); $pn = $pop(['item' => -5]); $pm = $pop(['item' => $zi, 'month' => '2031-01']);
    $okPop = true; foreach ([$pz, $pu, $pa, $pn, $pm] as $r) if ($r['code'] !== 200 || preg_match($bad, $r['body'])) $okPop = false;
    ok($okPop && strpos($pz['body'], 'Beginning balance (Admin): <strong>7 ') !== false && strpos($pm['body'], 'Beginning balance (Admin): <strong>7 ') !== false && strpos($pa['body'], 'inv-popup') === false && strpos($pn['body'], 'inv-popup') === false, 'S18 popup: item with zero movements shows Beginning 7 and no rows; unknown / abc / negative item = no crash; abc and negative open no popup');

    // S17 final ledger invariants over EVERY item after all scenarios
    $res = $c->query("SELECT i.id, i.item_code, i.on_hand_qty FROM office_supply_items i");
    $badSum = []; $badChain = [];
    while ($it = $res->fetch_assoc()) {
        $mvs = $c->query("SELECT before_on_hand b, after_on_hand a FROM office_supply_movements WHERE supply_item_id=" . (int)$it['id'] . " ORDER BY id")->fetch_all(MYSQLI_ASSOC);
        if (!$mvs) continue;
        $run_ = (float)$mvs[0]['b'];
        foreach ($mvs as $k => $mv) { if (abs((float)$mv['b'] - $run_) > 0.0001) $badChain[] = $it['item_code']; $run_ = (float)$mv['a']; }
        if (abs($run_ - (float)$it['on_hand_qty']) > 0.0001) $badSum[] = $it['item_code'];
    }
    ok(!$badChain && !$badSum, 'S17 for ALL items: movements chain (before == previous after) and opening + movements == on_hand' . ($badChain || $badSum ? ' BAD: ' . implode(',', array_unique(array_merge($badChain, $badSum))) : ''));
    ok((int)one($c, "SELECT COUNT(*) FROM office_supply_items WHERE on_hand_qty<0 OR on_hand_qty<reserved_qty") === 0, 'S17 no item negative or below reserved after all scenarios');
} catch (Throwable $e) {
    $fail++; echo 'FAIL: exception ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    $admin->query("DROP DATABASE IF EXISTS `$fixture`");
    if ($tmp && is_file($tmp)) unlink($tmp);
    if (!empty($asif) && is_file($asif)) unlink($asif);
    if (!empty($wrap) && is_file($wrap)) unlink($wrap);
    if (!empty($sessDir) && is_dir($sessDir)) { array_map('unlink', glob($sessDir . DIRECTORY_SEPARATOR . '*') ?: []); rmdir($sessDir); }
}
echo "Passed: $pass, Failed: $fail\n";
exit($fail ? 1 : 0);
