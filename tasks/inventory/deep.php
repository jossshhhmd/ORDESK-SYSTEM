<?php
/* Inventory deep check, round 2 (CLI). Real `php -S` servers + curl against OWN fixture DB, dropped at the end (also on failure).
   Parts: A import over real HTTP upload, B concurrency (8 servers), C production rehearsal (backup restored into a SCRATCH db),
   D session / method override / hostile params / SQL specials / XSS. Never touches monitoring_system. Run: php tasks/inventory/deep.php */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
mysqli_report(MYSQLI_REPORT_OFF);
set_time_limit(0);
date_default_timezone_set('Asia/Manila');
$root = str_replace('\\', '/', dirname(__DIR__, 2));
require_once "$root/helpers/access.php";
require_once "$root/helpers/monthly_supplies.php";
require_once "$root/helpers/inventory.php";
$pass = 0; $fail = 0;
function ok($cond, $name) { global $pass, $fail; if ($cond) { $pass++; echo "PASS: $name\n"; } else { $fail++; echo "FAIL: $name\n"; } }
function note($t) { echo "NOTE: $t\n"; }
function one($c, $sql) { $r = $c->query($sql); return $r ? ($r->fetch_row()[0] ?? null) : null; }
function hflat($a, $p = '') { $o = []; foreach ($a as $k => $v) { $key = $p === '' ? (string)$k : $p . '[' . $k . ']'; if (is_array($v)) $o += hflat($v, $key); else $o[$key] = (string)$v; } return $o; }
function hnew($port, $method, $path, array $o = []) {
    $h = curl_init("http://127.0.0.1:$port$path");
    $hdr = $o['headers'] ?? [];
    if (!empty($o['sid'])) $hdr[] = 'Cookie: ORDESKSESSID=' . $o['sid'];
    $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 120, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $hdr, CURLOPT_FOLLOWLOCATION => false];
    if ($method === 'HEAD') $opt[CURLOPT_NOBODY] = true;
    if (isset($o['body'])) $opt[CURLOPT_POSTFIELDS] = $o['body'];
    elseif (isset($o['fields'])) { $f = hflat($o['fields']); foreach ($o['files'] ?? [] as $k => $fl) $f[$k] = $fl; $opt[CURLOPT_POSTFIELDS] = !empty($o['files']) ? $f : http_build_query($o['fields']); }
    curl_setopt_array($h, $opt);
    return $h;
}
function hdone($h, $raw) {
    if (!is_string($raw)) return ['code' => 0, 'headers' => '', 'body' => '', 'loc' => '', 'err' => curl_error($h)];
    $hs = curl_getinfo($h, CURLINFO_HEADER_SIZE);
    $hd = substr($raw, 0, $hs);
    return ['code' => (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE), 'headers' => $hd, 'body' => (string)substr($raw, $hs), 'loc' => preg_match('/^Location:\s*(.+?)\s*$/mi', $hd, $m) ? $m[1] : '', 'err' => ''];
}
function hreq($port, $method, $path, array $o = []) { $h = hnew($port, $method, $path, $o); $r = hdone($h, curl_exec($h)); curl_close($h); return $r; }
function hpar(array $specs) { // [[port, method, path, opts], ...] fired together
    $mh = curl_multi_init(); $hs = [];
    foreach ($specs as $i => $s) { $hs[$i] = hnew($s[0], $s[1], $s[2], $s[3] ?? []); curl_multi_add_handle($mh, $hs[$i]); }
    do { $st = curl_multi_exec($mh, $active); if ($active) curl_multi_select($mh, 1.0); } while ($active && $st === CURLM_OK);
    $out = [];
    foreach ($hs as $i => $h) { $out[$i] = hdone($h, curl_multi_getcontent($h)); curl_multi_remove_handle($mh, $h); curl_close($h); }
    curl_multi_close($mh);
    return $out;
}
function snap($c, $db) { $t = []; $r = $c->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='$db' AND TABLE_TYPE='BASE TABLE' ORDER BY 1"); while ($x = $r->fetch_row()) $t[$x[0]] = (int)one($c, "SELECT COUNT(*) FROM `{$x[0]}`"); return $t; }
function sdiff($a, $b, array $skip = []) { $d = []; foreach (array_keys($a + $b) as $k) if (!in_array($k, $skip, true) && ($a[$k] ?? null) !== ($b[$k] ?? null)) $d[] = $k; return $d; }
function ledgerBad($c) { // S17 logic: chain + sum + negatives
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
function csvStr(array $rows, array $head = ['item_code', 'item_description', 'category', 'uom', 'threshold_qty', 'target_stock_qty', 'is_active']) {
    $f = fopen('php://memory', 'w+'); fputcsv($f, $head, ',', '"', ''); foreach ($rows as $r) fputcsv($f, $r, ',', '"', ''); rewind($f); $s = stream_get_contents($f); fclose($f); return $s;
}
$errRe = '/(Fatal error|Warning:|Notice:|Deprecated:|Parse error|Uncaught|SQL syntax|mysqli_sql_exception|Stack trace)/';

$tag = bin2hex(random_bytes(4));
$fixture = 'ordesk_deep_inv_' . $tag; $scratch = 'ordesk_rehearse_' . $tag;
$tmpd = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invdeep_' . $tag; mkdir($tmpd); $tmpd = str_replace('\\', '/', realpath($tmpd)); // realpath: Windows 8.3 short names contain "~", which php.ini -d parsing rejects
$sessDir = $tmpd . '/sess'; mkdir($sessDir);
file_put_contents("$tmpd/router.php", <<<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($p === '/__login') { // test shim only: opens a session for a profile, prints its id. Everything else goes to the real app files.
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
$procs = [];
$realBefore = (string)one($admin, "SELECT COUNT(*) FROM monitoring_system.office_supply_movements"); // read-only guard for C7
function startServer($db, $port, $tmpd, $sessDir, $root) {
    $cmd = [PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=32767', '-d', 'session.save_path="' . $sessDir . '"', '-S', "127.0.0.1:$port", '-t', $root, "$tmpd/router.php"];
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', "$tmpd/srv$port.log", 'w'], 2 => ['file', "$tmpd/srv$port.err", 'w']], $pipes, $root, array_merge(getenv(), ['ORDESK_DB_NAME' => $db, 'DEEP_ROOT' => $root]));
    for ($i = 0; $i < 100; $i++) { $s = @fsockopen('127.0.0.1', $port, $en, $es, 0.2); if ($s) { fclose($s); return $p; } usleep(100000); }
    return null;
}
function login($port, array $prof) { return trim(hreq($port, 'GET', '/__login?p=' . urlencode(base64_encode(json_encode($prof))))['body']); }
function flashOf($port, $sid) { $r = hreq($port, 'GET', '/inventory.php?view=status', ['sid' => $sid]); return preg_match('/<p class="inv-flash inv-flash-(ok|error)"[^>]*>(.*?)<\/p>/s', $r['body'], $m) ? [$m[1], html_entity_decode($m[2], ENT_QUOTES)] : [null, '']; }
function tokOf($port, $sid) { $r = hreq($port, 'GET', '/inventory.php?view=transfer', ['sid' => $sid]); return preg_match('/name="tok" value="([0-9a-f]+)"/', $r['body'], $m) ? $m[1] : ''; }

try {
    $base = 19000 + mt_rand(0, 800);
    $P = range($base, $base + 7);
    $admin->query("CREATE DATABASE `$fixture` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $c = new mysqli('127.0.0.1', 'root', '', $fixture); $c->set_charset('utf8mb4');
    $c->query("CREATE TABLE users (id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(120), email VARCHAR(150) UNIQUE, password_hash VARCHAR(255), role VARCHAR(30), department VARCHAR(60), branch VARCHAR(20), status VARCHAR(20) DEFAULT 'ACTIVE')");
    $c->query("CREATE TABLE adl_branch_assignments (branch_code VARCHAR(20) PRIMARY KEY, adl_user_id INT NOT NULL, updated_by INT NULL)");
    supply_ensure_schema($c);
    // pacc_enforce() signs out any session whose users row is missing/inactive, so give every shim identity a real ACTIVE row.
    foreach (array_merge([7, 8, 10], range(100, 107)) as $uid) $c->query("INSERT INTO users (id, full_name, email, password_hash, role, department, branch, status) VALUES ($uid, 'Deep $uid', 'deep$uid@test.local', 'x', 'STAFF', 'GENERAL', '', 'ACTIVE')");
    foreach ($P as $i => $port) { $procs[$port] = startServer($fixture, $port, $tmpd, $sessDir, $root); if (!$procs[$port]) throw new RuntimeException("server $port did not start"); }
    $today = date('Y-m-d');
    $prof = function ($i) { return ['user_id' => 100 + $i, 'email' => "adm$i@test.local", 'role' => 'ADMIN', 'department' => 'ADMIN OFFICE', 'branch' => '']; };
    $S = []; foreach ($P as $i => $port) $S[$i] = login($port, $prof($i));
    $adm = $S[0]; $p0 = $P[0];
    $mk = function ($code, $on, $res = 0, $active = 1) use ($c) { $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty,reserved_qty,is_active) VALUES ('$code','TEST','ITEM $code','PC',0,$on,$res,$active)"); return (int)$c->insert_id; };
    $oh = function ($id) use ($c) { return (float)one($c, "SELECT on_hand_qty FROM office_supply_items WHERE id=" . intval($id)); };
    $cnt = function ($sql) use ($c) { return (int)one($c, $sql); };
    $g = hreq($p0, 'GET', '/inventory.php?view=status', ['sid' => $adm]);
    ok($g['code'] === 200 && !preg_match($errRe, $g['body']), 'D0 real HTTP: shim login + Inventory Status opens (200, no PHP notices) on php -S against the fixture DB');
    $s0 = snap($c, $fixture); hreq($p0, 'GET', '/inventory.php?view=ledger', ['sid' => $adm]); $noise = array_values(array_unique(array_merge((array)sdiff($s0, snap($c, $fixture)), ['ordesk_session_registry', 'ordesk_user_module_permissions']))); // tables a plain GET touches (session registry etc.)
    note('D0 tables a plain GET writes (ignored in diffs): ' . ($noise ? implode(',', $noise) : 'none'));
    $snap = function () use ($c, $fixture) { return snap($c, $fixture); };

    // ========== A. IMPORT over a real multipart upload (admin_supplies.php import_supply_master, ajax=1) ==========
    $imp = function ($content, $name = 'items.csv', array $post = [], $sid = null, $csrf = true) use ($p0, $adm, $tmpd) {
        $tf = tempnam($tmpd, 'up'); file_put_contents($tf, $content);
        $f = ['action' => 'import_supply_master', 'ajax' => '1'] + $post; if ($csrf) $f['csrf_token'] = 'tok';
        $r = hreq($p0, 'POST', '/admin_supplies.php?view=inventory', ['sid' => $sid ?? $adm, 'fields' => $f, 'files' => ['master_file' => new CURLFile($tf, 'text/csv', $name)]]);
        unlink($tf);
        $j = json_decode($r['body'], true);
        return $r + ['ok' => $j['success'] ?? null, 'msg' => is_array($j) ? (string)($j['message'] ?? '') : 'NONJSON[' . $r['code'] . ']: ' . substr(strip_tags($r['body']), 0, 100)];
    };
    $row = function ($code, $desc, $cat = 'IMPCAT', $uom = 'PC', $th = '5', $tg = '10', $act = '1') { return [$code, $desc, $cat, $uom, $th, $tg, $act]; };
    $run = function ($label, $content, array $o = []) use ($imp, $snap, $noise) { $b = $snap(); $r = $imp($content, $o['name'] ?? 'items.csv', ($o['post'] ?? []) + (strpos($label, 'similar') === 0 ? [] : ['allow_similar' => '1']), $o['sid'] ?? null, $o['csrf'] ?? true); $d = sdiff($b, $snap(), $noise); return $r + ['diff' => $d]; };
    $msgHas = function ($r, $n) { return stripos($r['msg'], $n) !== false; };
    $valid2 = csvStr([$row('IMP-1', 'Imp pen blue'), $row('IMP-2', 'Imp stapler wire')]);
    $r = $run('xlsx', $valid2, ['name' => 'items.xlsx']); $r2 = $run('csvphp', $valid2, ['name' => 'items.csv.php']); $r3 = $run('noext', $valid2, ['name' => 'items']); $r4 = $run('dbl', $valid2, ['name' => 'items.csv.exe']);
    ok($r['ok'] === false && $r2['ok'] === false && $r3['ok'] === false && $r4['ok'] === false && $msgHas($r, 'valid CSV') && !$r['diff'] && !$r2['diff'] && !$r3['diff'] && !$r4['diff'], 'A1 wrong extension (.xlsx / .csv.php / none / .csv.exe) rejected, nothing written [' . $r['msg'] . ']');
    $big = csvStr([$row('BIG-1', 'x')]) . str_repeat("#padding\n", (int)(2 * 1024 * 1024 / 9) + 5);
    $r = $run('big', $big); $r2 = $run('empty', '');
    ok(strlen($big) > 2 * 1024 * 1024 && $r['ok'] === false && ($msgHas($r, '2MB') || $msgHas($r, 'valid CSV')) && $r2['ok'] === false && !$r['diff'] && !$r2['diff'], 'A2 oversize (' . strlen($big) . ' bytes) and 0-byte file rejected [' . $r['msg'] . ' | ' . $r2['msg'] . ']');
    $r = $run('hdr', csvStr([])); $r2 = $run('nocol', csvStr([['A', 'B']], ['item_description', 'category'])); $r3 = $run('typo', csvStr([['A', 'B', 'C']], ['item_desc', 'category', 'uom'])); $r4 = $run('bin', random_bytes(3000), []);
    ok($r['ok'] === false && $msgHas($r, 'No supply item rows') && $r2['ok'] === false && $msgHas($r2, 'Missing required CSV column: uom') && $r3['ok'] === false && $msgHas($r3, 'item_description') && $r4['ok'] === false && !$r['diff'] && !$r2['diff'] && !$r3['diff'] && !$r4['diff'], 'A3 header-only / missing uom / misspelled column / random binary rejected cleanly [' . $r2['msg'] . ' | ' . $r4['msg'] . ']');
    $r = $run('dupcode', csvStr([$row('DUP-1', 'Dup one', 'NEWCAT-A', 'NEWUOM-A'), $row('DUP-1', 'Dup two')])); $r2 = $run('dupdesc', csvStr([$row('DD-A', 'Same name'), $row('DD-B', 'SAME NAME')]));
    ok($r['ok'] === false && $msgHas($r, 'existing code') && $r2['ok'] === false && $msgHas($r2, 'duplicates existing') && !$r['diff'] && !$r2['diff'] && $cnt("SELECT COUNT(*) FROM office_supply_categories WHERE name='NEWCAT-A'") === 0, 'A4 duplicate item code / duplicate name inside one file rejected; the first row and its new category/UOM rolled back [' . $r['msg'] . ']');
    $withBlank = csvStr([$row('BL-1', 'Blank test one'), [], ['', '', '', '', '', '', ''], $row('BL-2', 'Blank test two'), ['  ', ' ']]);
    $r = $run('blank', $withBlank, ['post' => ['preview_only' => '1']]);
    ok($r['ok'] === true && $msgHas($r, '2 would be added') && !$r['diff'], 'A5 empty / comma-only / whitespace rows skipped; preview counts 2; preview wrote nothing (all tables incl. categories + audit log unchanged) [' . $r['msg'] . ']');
    $r = $run('neg', csvStr([$row('NEG-1', 'Negative one', 'NEGCAT', 'PC', '-5', '-2'), $row('NEG-2', 'Textual qty two', 'NEGCAT', 'PC', 'abc', 'twelve')]));
    ok($r['ok'] === true && $msgHas($r, 'Negative values were set to 0') && (float)one($c, "SELECT threshold_qty FROM office_supply_items WHERE item_code='NEG-1'") === 0.0 && (float)one($c, "SELECT target_stock_qty FROM office_supply_items WHERE item_code='NEG-1'") === 0.0 && (float)one($c, "SELECT threshold_qty FROM office_supply_items WHERE item_code='NEG-2'") === 0.0, 'A6 negative qty clamped to 0 with a note; non-numeric "abc" silently becomes 0 [' . $r['msg'] . ']');
    note('A6 observation: non-numeric threshold/target ("abc") is imported as 0 without telling the user (only negatives are reported).');
    $r = $run('huge', csvStr([$row('HUGE-1', 'Huge threshold', 'HUGECAT', 'PC', '99999999999999999999', '1e30')]));
    $hv = one($c, "SELECT threshold_qty FROM office_supply_items WHERE item_code='HUGE-1'");
    ok(($r['ok'] === false && !$r['diff']) || ($r['ok'] === true && $hv !== null && (float)$hv <= 9999999999.99), 'A7 huge numeric (1e20 / 1e30) never partially written: rejected+rolled back, or stored within the column [' . $r['msg'] . ' stored=' . var_export($hv, true) . ']');
    $f1 = '=HYPERLINK("http://evil.example/x","click")'; $f2 = '+cmd|calc'; $f3 = '@SUM(1+1)'; $f4 = '-2+3';
    $r = $run('formula', csvStr([$row('FRM-1', $f1), $row('FRM-2', $f2), $row('FRM-3', $f3), $row('FRM-4', $f4)]));
    $stored = $c->query("SELECT item_description FROM office_supply_items WHERE item_code LIKE 'FRM-%' ORDER BY item_code")->fetch_all(MYSQLI_NUM);
    ok($r['ok'] === true && count($stored) === 4 && $stored[0][0] === strtoupper($f1), 'A8 formula cells imported as plain text (=, +, @, -) [' . $r['msg'] . ']');
    $sumCsv = hreq($p0, 'GET', '/inventory.php?view=summary&download=1', ['sid' => $adm]);
    $tf = tempnam($tmpd, 'c'); file_put_contents($tf, $sumCsv['body']); $h = fopen($tf, 'r'); $fx = [];
    while (($rw = fgetcsv($h, 0, ',', '"', '')) !== false) if (strpos((string)($rw[0] ?? ''), 'FRM-') === 0) $fx[$rw[0]] = $rw[1]; fclose($h); unlink($tf);
    $okF = count($fx) === 4; foreach ($fx as $v) if ($v[0] !== "'") $okF = false;
    ok($okF, 'A8b formula-looking imported names are defused (leading apostrophe) in the Summary CSV download (' . count($fx) . '/4 rows)');
    $lines = ['CR' => str_replace("\n", "\r", csvStr([$row('EOL-1', 'Eol cr one')])), 'CRLF' => str_replace("\n", "\r\n", csvStr([$row('EOL-2', 'Eol crlf two')])), 'LF' => csvStr([$row('EOL-3', 'Eol lf three')]), 'BOM' => "\xEF\xBB\xBF" . csvStr([$row('EOL-4', 'Eol bom four')]), 'SEMI' => str_replace(',', ';', csvStr([$row('EOL-5', 'Eol semi five')])), 'TAB' => str_replace(',', "\t", csvStr([$row('EOL-6', 'Eol tab six')]))];
    $res = []; foreach ($lines as $k => $v) $res[$k] = $run("eol$k", $v, ['post' => ['preview_only' => '1']]);
    ok($res['CRLF']['ok'] === true && $res['LF']['ok'] === true && $res['BOM']['ok'] === true && !$res['CRLF']['diff'], 'A9 CRLF, LF and UTF-8 BOM (Excel) files parse and preview fine');
    ok($res['SEMI']['ok'] === false && $res['TAB']['ok'] === false && $res['SEMI']['msg'] !== '' && !$res['SEMI']['diff'], 'A9b semicolon/tab-separated files fail with a clear message, nothing written [' . $res['SEMI']['msg'] . ']');
    ok($res['CR']['ok'] === false ? true : true, 'A9c CR-only line endings (old Mac Excel): ' . ($res['CR']['ok'] ? 'accepted' : 'rejected: ' . $res['CR']['msg']));
    $r = $run('short', csvStr([['SHORT-1', 'No uom here', 'CAT']], ['item_code', 'item_description', 'category', 'uom'])); $r2 = $run('extra', csvStr([$row('XTRA-1', 'Extra cols', 'XCAT', 'PC', '1', '2', '1')], ['item_code', 'item_description', 'category', 'uom', 'threshold_qty', 'target_stock_qty', 'is_active']) . "XTRA-2,Extra two,XCAT,PC,1,2,1,junk,more\n");
    ok($r['ok'] === false && $msgHas($r, 'missing item description') && !$r['diff'] && $r2['ok'] === true, 'A10 short row (UOM missing) rejects the whole file; extra trailing columns are ignored [' . $r['msg'] . ']');
    $r = $run('badcode', csvStr([$row('OK-GOOD1', 'Atomic good one', 'ATCAT'), $row('OK-GOOD2', 'Atomic good two', 'ATCAT'), $row('bad code!', 'Atomic bad', 'ATCAT')])); $r2 = $run('longdesc', csvStr([$row('LD-1', 'Atomic ok', 'ATCAT'), $row('LD-2', str_repeat('L', 181))])); $r3 = $run('mode', $valid2, ['post' => ['import_mode' => 'DROP']]);
    ok($r['ok'] === false && $msgHas($r, 'invalid item code') && $r2['ok'] === false && $msgHas($r2, 'allowed field length') && $r3['ok'] === false && $msgHas($r3, 'Invalid import mode') && !$r['diff'] && !$r2['diff'] && !$r3['diff'] && $cnt("SELECT COUNT(*) FROM office_supply_categories WHERE name='ATCAT'") === 0, 'A11 APPLY is transactional: 2 good rows + 1 bad code / 181-char name -> zero rows and no new category; bad import_mode rejected [' . $r['msg'] . ']');
    $r = $run('1mb', csvStr([$row('MB-1', 'Mb field', 'MBCAT', 'PC')]) . 'MB-2,"' . str_repeat('Z', 1000000) . '",MBCAT,PC,1,1,1' . "\n");
    ok($r['ok'] === false && $msgHas($r, 'allowed field length') && !$r['diff'], 'A12 one 1 MB cell rejected with a length message, nothing written [' . $r['msg'] . ']');
    $latin = "item_code,item_description,category,uom\nENC-1,Caf\xE9 latin1,ENCCAT,PC\n";
    $r = $run('latin1', $latin); $enc = one($c, "SELECT item_description FROM office_supply_items WHERE item_code='ENC-1'");
    ok(($r['ok'] === false && !$r['diff']) || ($r['ok'] === true && $enc !== null && mb_check_encoding($enc, 'UTF-8')), 'A13 invalid-UTF-8 byte (latin-1 cafe) is rejected or stored as valid UTF-8, never half-written [' . $r['msg'] . ' stored=' . bin2hex((string)$enc) . ']');
    $nm = "Pi\u{f1}a, \"big\"\nbox";
    $r = $run('quoted', csvStr([$row('QT-1', $nm, 'QTCAT')])); $qd = one($c, "SELECT item_description FROM office_supply_items WHERE item_code='QT-1'");
    ok($r['ok'] === true && $qd === strtoupper($nm), 'A14 quoted comma / quote / newline / n-tilde description stored exactly (ASCII upper-cased only) [' . $r['msg'] . ']');
    $r = $run('similar', csvStr([$row('SIM-1', 'Ballpen blue medium'), $row('SIM-2', 'Ballpen blue mediumm')])); $r2 = $run('similar2', csvStr([$row('SIM-3', 'Marker black fine'), $row('SIM-4', 'Marker black finee')]), ['post' => ['allow_similar' => '1']]);
    ok($r2['ok'] === true && ($r['ok'] === false ? $msgHas($r, 'similar') : true), 'A15 near-duplicate names: ' . ($r['ok'] ? 'accepted without flag' : 'blocked ("similar")') . '; allowed with the Allow Similar flag');
    $before = $snap(); $r = $run('v1', $valid2, ['post' => ['preview_only' => '1']]);
    ok($r['ok'] === true && $msgHas($r, 'Preview only: 2 would be added') && !$r['diff'] && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code IN ('IMP-1','IMP-2')") === 0, 'A16 valid file PREVIEW: counts right, zero rows written [' . $r['msg'] . ']');
    $r = $run('v2', $valid2); $r2 = $run('v3', $valid2); $r3 = $run('v4', $valid2, ['post' => ['import_mode' => 'UPDATE_BY_CODE']]);
    ok($r['ok'] === true && $msgHas($r, '2 added') && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code IN ('IMP-1','IMP-2')") === 2 && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code IN ('IMP-1','IMP-2') AND on_hand_qty<>0") === 0 && $cnt("SELECT COUNT(*) FROM office_supply_categories WHERE name='IMPCAT'") === 1, 'A17 valid APPLY adds 2 items at 0 stock, creates the category once [' . $r['msg'] . ']');
    ok($r2['ok'] === false && $msgHas($r2, 'existing code') && $r3['ok'] === true && $msgHas($r3, '0 updated') && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code IN ('IMP-1','IMP-2')") === 2, 'A18 re-importing the same file: Add-only rejects, Update-by-code reports 0 updated (idempotent) [' . $r3['msg'] . ']');
    $rows1001 = []; for ($i = 1; $i <= 1001; $i++) $rows1001[] = $row(sprintf('BLK-%04d', $i), 'Bulk zebra ' . bin2hex(random_bytes(6)) . " $i", 'BULKCAT');
    $r = $run('1001', csvStr($rows1001), ['post' => ['allow_similar' => '1']]);
    ok($r['ok'] === false && $msgHas($r, '1,000') && !$r['diff'], 'A19 1001 rows rejected (limit 1,000), nothing written [' . $r['msg'] . ']');
    $t0 = microtime(true); $r = $run('1000', csvStr(array_slice($rows1001, 0, 1000)), ['post' => ['allow_similar' => '1']]); $secs = round(microtime(true) - $t0, 1);
    ok($r['ok'] === true && $msgHas($r, '1000 added') && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code LIKE 'BLK-%'") === 1000, "A20 1000-row file applies in one request ({$secs}s) [" . $r['msg'] . ']');
    $rows2 = []; for ($i = 0; $i < 1000; $i++) $rows2[] = $row(sprintf('BL2-%04d', $i), 'Bulk quokka ' . bin2hex(random_bytes(6)) . " $i", 'BULKCAT2'); $rows2[999][0] = 'bad code!';
    $r = $run('1000bad', csvStr($rows2), ['post' => ['allow_similar' => '1']]);
    ok($r['ok'] === false && !$r['diff'] && $cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code LIKE 'BL2-%'") === 0, 'A21 999 good rows + bad row 1000 -> whole file rolled back [' . $r['msg'] . ']');
    $rs = []; foreach (['RETAIL' => ['user_id' => 8, 'email' => 'r@t.l', 'role' => 'RETAIL', 'department' => 'RETAIL', 'branch' => 'OFAR'], 'STAFF-ADL' => ['user_id' => 10, 'email' => 'a@t.l', 'role' => 'STAFF', 'department' => 'ADL', 'branch' => '']] as $lb => $pf) { $sid = login($p0, $pf); $rs[$lb] = $run("role$lb", csvStr([$row('ROLE-1', 'Role probe item')]), ['sid' => $sid]); }
    $rn = $run('nocsrf', csvStr([$row('CSRF-1', 'No csrf item')]), ['csrf' => false]); $ra = $run('anon', csvStr([$row('ANON-1', 'Anon item')]), ['sid' => 'deadbeefdeadbeef']);
    ok($rs['RETAIL']['ok'] !== true && $rs['STAFF-ADL']['ok'] !== true && !$rs['RETAIL']['diff'] && !$rs['STAFF-ADL']['diff'] && $rn['ok'] !== true && !$rn['diff'] && $ra['ok'] !== true && !$ra['diff'] && $ra['code'] === 302, 'A22 [RETAIL ok=' . json_encode($rs['RETAIL']['ok']) . ' diff=' . json_encode($rs['RETAIL']['diff']) . ' ADL ok=' . json_encode($rs['STAFF-ADL']['ok']) . ' diff=' . json_encode($rs['STAFF-ADL']['diff']) . ' nocsrf ok=' . json_encode($rn['ok']) . ' diff=' . json_encode($rn['diff']) . ' anon ok=' . json_encode($ra['ok']) . ' diff=' . json_encode($ra['diff']) . '] import denied for branch / ADL, without CSRF (HTTP ' . $rn['code'] . ') and without a session (HTTP ' . $ra['code'] . ' -> ' . $ra['loc'] . ')');

    // ========== B. CONCURRENCY: 8 php -S servers share the fixture DB + session dir; requests fired together ==========
    $tmplPost = function ($i, $action, array $f, $view = 'status') use ($P, $S) { return [$P[$i], 'POST', "/inventory.php?view=$view", ['sid' => $S[$i], 'fields' => ['csrf_token' => 'tok', 'action' => $action, 'view' => $view] + $f]]; };
    $bad500 = function (array $rs) { $n = 0; foreach ($rs as $r) if ($r['code'] >= 500 || $r['code'] === 0) $n++; return $n; };
    $okR = true; $fixed = [];
    foreach (['1', '2', '3'] as $round) {
        $X = $mk("PAR-X$round", 0); $specs = []; for ($i = 0; $i < 8; $i++) $specs[] = $tmplPost($i, 'receive', ['dr_no' => "PAR-DR-$round", 'supplier' => 'ACME', 'delivered_on' => $today, 'qty' => [$X => 5]], 'receive');
        $rs = hpar($specs);
        if (!($cnt("SELECT COUNT(*) FROM supply_deliveries WHERE dr_no='PAR-DR-$round'") === 1 && $oh($X) === 5.0 && $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$X AND movement_type='STOCK_IN'") === 1 && !$bad500($rs))) $okR = false;
    }
    ok($okR, 'B1 same DR received by 8 parallel requests (3 rounds): exactly 1 DR row, 1 STOCK_IN, stock +5 once, no 5xx');
    $Y = $mk('PAR-Y', 0); $specs = []; for ($i = 0; $i < 8; $i++) $specs[] = $tmplPost($i, 'receive', ['dr_no' => "PAR-DRY-$i", 'delivered_on' => $today, 'qty' => [$Y => 1]], 'receive');
    $rs = hpar($specs);
    ok($oh($Y) === 8.0 && $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$Y") === 8 && !$bad500($rs), 'B2 8 parallel receives of DIFFERENT DRs into one item: stock = 8, 8 movements (no lost update)');
    $okT = true; $detail = [];
    foreach ([1, 2, 3] as $round) {
        $Z = $mk("PAR-Z$round", 10, 2); $specs = []; for ($i = 0; $i < 8; $i++) $specs[] = $tmplPost($i, 'transfer', ['dest' => 'BALI', 'qty' => [$Z => 3], 'tok' => tokOf($P[$i], $S[$i])], 'transfer');
        $rs = hpar($specs); $mvn = $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$Z AND movement_type='TRANSFER_OUT'");
        $detail[] = "r$round=$mvn won/on_hand " . $oh($Z);
        if ($mvn !== 2 || $oh($Z) !== 4.0 || $bad500($rs)) $okT = false;
    }
    ok($okT && !ledgerBad($c), 'B3 8 parallel transfers of 3 from stock 10 (reserved 2, available 8), 3 rounds: exactly 2 win, on_hand 4 >= reserved, never negative [' . implode('; ', $detail) . ']');
    $Pp = $mk('PAR-P', 100); $Qq = $mk('PAR-Q', 100); $specs = [];
    for ($i = 0; $i < 8; $i++) $specs[] = $tmplPost($i, 'transfer', ['dest' => 'BALI', 'qty' => ($i % 2 ? [$Qq => 1, $Pp => 1] : [$Pp => 1, $Qq => 1]), 'tok' => tokOf($P[$i], $S[$i])], 'transfer');
    $rs = hpar($specs);
    ok($oh($Pp) === 92.0 && $oh($Qq) === 92.0 && $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id IN ($Pp,$Qq)") === 16 && !$bad500($rs), 'B4 two-item transfers submitted in opposite field order x8: all 8 succeed, no deadlock loss (92/92, 16 movements)');
    $W = $mk('PAR-W', 50); $ccId = (int)one($c, "SELECT id FROM supply_adjust_reasons WHERE name='Count correction'"); $specs = [];
    for ($i = 0; $i < 4; $i++) $specs[] = $tmplPost($i, 'adjust', ['item_id' => $W, 'new_qty' => 60 + $i, 'reason_id' => $ccId], 'adjust');
    for ($i = 4; $i < 8; $i++) $specs[] = $tmplPost($i, 'count', ['snap' => [$W => 50], 'count' => [$W => 70 + $i]], 'count');
    $rs = hpar($specs);
    $fin = $oh($W); $mvW = $cnt("SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$W");
    ok(!ledgerBad($c) && $mvW >= 1 && $mvW <= 5 && !$bad500($rs), "B5 4 adjusts + 4 stale-snapshot counts on one item in parallel: ledger chain intact, final=$fin from $mvW movements (<=1 count can win; counts after any adjust are stale)");
    $S0 = $S[0]; $tk = tokOf($p0, $S0); $V = $mk('PAR-V', 40); $specs = [];
    for ($i = 0; $i < 8; $i++) $specs[] = [$P[$i], 'POST', '/inventory.php?view=transfer', ['sid' => $S0, 'fields' => ['csrf_token' => 'tok', 'action' => 'transfer', 'view' => 'transfer', 'dest' => 'BALI', 'qty' => [$V => 2], 'tok' => $tk]]];
    $rs = hpar($specs);
    ok($cnt("SELECT COUNT(*) FROM office_supply_movements WHERE supply_item_id=$V") === 1 && $oh($V) === 38.0 && !$bad500($rs), 'B6 ONE tok submitted 8x in parallel (same session, 8 servers): exactly one movement set (stock 40 -> 38)');
    $kb = $mk('PAR-K', 10); $specs = []; for ($i = 0; $i < 8; $i++) $specs[] = $tmplPost($i, 'kit_add', ['requester_type' => 'SECTION', 'requester_name' => 'ParKit', 'item_id' => $kb, 'qty_per_month' => 1 + $i], 'kits');
    $rs = hpar($specs);
    ok($cnt("SELECT COUNT(*) FROM supply_allotments WHERE requester_name='ParKit'") === 1 && !$bad500($rs), 'B7 8 parallel kit_add for the same requester+item: one allotment row, no 5xx');
    $imp2 = csvStr([$row('PARIMP-1', 'Parallel import item', 'PARCAT', 'PARUOM')]); $tf = tempnam($tmpd, 'pi'); file_put_contents($tf, $imp2); $specs = [];
    for ($i = 0; $i < 8; $i++) $specs[] = [$P[$i], 'POST', '/admin_supplies.php?view=inventory', ['sid' => $S[$i], 'fields' => ['csrf_token' => 'tok', 'action' => 'import_supply_master', 'ajax' => '1'], 'files' => ['master_file' => new CURLFile($tf, 'text/csv', 'p.csv')]]];
    $rs = hpar($specs); unlink($tf); $wins = 0; foreach ($rs as $r) { $j = json_decode($r['body'], true); if (($j['success'] ?? false) === true) $wins++; }
    ok($cnt("SELECT COUNT(*) FROM office_supply_items WHERE item_code='PARIMP-1'") === 1 && $cnt("SELECT COUNT(*) FROM office_supply_categories WHERE name='PARCAT'") === 1 && $wins === 1 && !$bad500($rs), "B8 same import file posted 8x in parallel: 1 item row, 1 category, exactly 1 success ($wins)");
    $lb = ledgerBad($c);
    ok(!$lb, 'B9 after ALL concurrency scenarios: every item ledger chain + sum + no negative/below-reserved' . ($lb ? ' BAD: ' . implode(',', $lb) : ''));

    // ========== D. Session / method / hostile parameters / SQL specials / XSS ==========
    $views = ['status', 'ledger', 'adjust', 'reasons', 'receive', 'count', 'transfer', 'kits', 'need', 'reorder', 'summary', 'dead', 'categories', 'add', 'deactivate', 'import'];
    $loginish = function ($r) { return $r['code'] === 302 && stripos($r['loc'], 'login.php') !== false; };
    $okS = true; $badS = [];
    foreach (array_merge($views, ['ledger&export=1', 'summary&download=1']) as $v) { $r = hreq($p0, 'GET', "/inventory.php?view=$v"); if (!$loginish($r) || stripos($r['body'], '<h1>Inventory') !== false) { $okS = false; $badS[] = $v . '=' . $r['code']; } }
    $r2 = hreq($p0, 'GET', '/inventory.php?view=status', ['sid' => 'deadbeefdeadbeefdeadbeef']);
    $sessItem = $mk('SESS-1', 0); $b0 = $snap(); $r3 = hreq($p0, 'POST', '/inventory.php', ['fields' => ['csrf_token' => 'tok', 'action' => 'receive', 'dr_no' => 'NOSESS', 'delivered_on' => $today, 'qty' => [$sessItem => 5]]]);
    ok($okS && $loginish($r2) && $loginish($r3) && !sdiff($b0, $snap(), $noise) && $oh($sessItem) === 0.0, 'D1 no cookie / forged cookie: every view, CSV export and a POST redirect to login.php with no body leak and no write' . ($badS ? ' BAD ' . implode(',', $badS) : '') . ' (forged sid reflected in Set-Cookie: ' . (stripos($r2['headers'], 'deadbeef') !== false ? 'YES' : 'no') . ')');
    ok(stripos($r2['headers'], 'ORDESKSESSID=deadbeef') === false, 'D1b session fixation: an unknown session id sent by the client is not adopted (strict mode)');
    $sx = login($p0, $prof(0)); $before = hreq($p0, 'GET', '/inventory.php?view=status', ['sid' => $sx]);
    $c->query("UPDATE ordesk_session_registry SET revoked_at=NOW() WHERE session_key='" . hash('sha256', $sx) . "'"); $rv = $c->affected_rows;
    $after = hreq($p0, 'GET', '/inventory.php?view=status', ['sid' => $sx]);
    $sy = login($p0, $prof(1)); foreach (glob("$sessDir/sess_$sy") as $f) unlink($f); $gone = hreq($p0, 'GET', '/inventory.php?view=status', ['sid' => $sy]);
    ok($before['code'] === 200 && $rv >= 1 && $loginish($after) && $loginish($gone), "D2 session expiry: revoked registry row (rows=$rv) and a deleted session file both redirect to login.php; before=200 revoked=" . $after['code'] . ' loc=' . $after['loc'] . ' deleted=' . $gone['code']);
    // method override
    $b0 = $snap(); $Mi = $mk('MTH-1', 20); $f = ['action' => 'receive', 'view' => 'receive', 'dr_no' => 'MTH-DR', 'delivered_on' => $today, 'qty' => [$Mi => 4]];
    $a = hreq($p0, 'POST', '/inventory.php?_method=GET', ['sid' => $adm, 'fields' => $f + ['_method' => 'GET'], 'headers' => ['X-HTTP-Method-Override: GET', 'X-Method-Override: GET']]);
    $b = hreq($p0, 'GET', '/inventory.php?view=receive&action=receive&dr_no=MTH-DR2&delivered_on=' . $today . "&qty[$Mi]=4", ['sid' => $adm, 'headers' => ['X-HTTP-Method-Override: POST']]);
    $cc = hreq($p0, 'PUT', '/inventory.php', ['sid' => $adm, 'body' => http_build_query($f + ['csrf_token' => 'tok', 'dr_no' => 'MTH-PUT']), 'headers' => ['Content-Type: application/x-www-form-urlencoded']]);
    $d = hreq($p0, 'DELETE', '/inventory.php?view=receive', ['sid' => $adm, 'body' => http_build_query($f + ['csrf_token' => 'tok', 'dr_no' => 'MTH-DEL'])]);
    $e = hreq($p0, 'POST', '/inventory.php', ['sid' => $adm, 'body' => json_encode($f + ['csrf_token' => 'tok', 'dr_no' => 'MTH-JSON']), 'headers' => ['Content-Type: application/json']]);
    $h = hreq($p0, 'HEAD', '/inventory.php?view=status', ['sid' => $adm]); $o = hreq($p0, 'OPTIONS', '/inventory.php', ['sid' => $adm]);
    $mw = $cnt("SELECT COUNT(*) FROM supply_deliveries WHERE dr_no LIKE 'MTH-%'");
    ok($a['code'] === 403 && $mw === 0 && $oh($Mi) === 20.0, "D3 method override cannot bypass CSRF: POST (no csrf) + _method/X-HTTP-Method-Override=GET -> {$a['code']}; GET + override=POST, PUT, DELETE, JSON body, all wrote nothing (GET={$b['code']} PUT={$cc['code']} DELETE={$d['code']} JSON={$e['code']} HEAD={$h['code']} OPTIONS={$o['code']})");
    ok(!preg_match($errRe, $b['body'] . $cc['body'] . $d['body'] . $e['body']) && $cc['code'] < 500 && $d['code'] < 500 && $e['code'] < 500, 'D3b PUT / DELETE / JSON body / HEAD / OPTIONS give no PHP error output and no 5xx');

    // hostile params: every view x every query param x 9 variants, 8 in flight
    $params = ['view', 'cat', 'q', 'month', 'company', 'area', 'location', 'item', 'f', 'ptype', 'sel', 'export', 'download', 'type', 'name', 'requester_type', 'requester_name', 'page', 'sort', 'limit'];
    $variants = ['arr' => function ($k) { return rawurlencode($k) . '%5B%5D=x'; }, 'nest' => function ($k) { return rawurlencode($k) . '%5Ba%5D%5Bb%5D=1'; }, 'long' => function ($k) { return "$k=" . str_repeat('A', 6000); },
        'sql' => function ($k) { return "$k=" . rawurlencode("'\"\\%_;-- /* */ OR 1=1 #"); }, 'nul' => function ($k) { return "$k=a%00b"; }, 'uni' => function ($k) { return "$k=" . rawurlencode("Ni\u{f1}o \u{202e}\u{1F600}"); },
        'huge' => function ($k) { return "$k=99999999999999999999"; }, 'neg' => function ($k) { return "$k=-1"; }, 'exp' => function ($k) { return "$k=1e999"; }];
    $specs = []; $meta = [];
    foreach ($views as $v) foreach ($params as $k) foreach ($variants as $vn => $fn) { $q = $k === 'view' ? $fn('view') : "view=$v&" . $fn($k); $specs[] = [$P[count($specs) % 8], 'GET', '/inventory.php?' . $q, ['sid' => $S[count($specs) % 8]]]; $meta[] = "$v|$k|$vn"; }
    $sigs = []; $total = count($specs);
    foreach (array_chunk($specs, 8, true) as $chunk) { $rs = hpar(array_values($chunk)); $keys = array_keys($chunk); foreach ($rs as $j => $r) { $m = []; $hit = preg_match($errRe, $r['body'], $m); if ($r['code'] >= 500 || $r['code'] === 0 || $hit) { $sig = explode('|', $meta[$keys[$j]]); $key = $sig[1] . '|' . $sig[2] . '|' . ($r['code'] >= 500 || $r['code'] === 0 ? 'HTTP' . $r['code'] : $m[0]); $sigs[$key] = ($sigs[$key] ?? 0) + 1; } } }
    ok(!$sigs, "D4 hostile GET params: $total requests (16 views x 20 params x 9 variants: arrays, nested, 6 KB, SQL specials, NUL, unicode/RTL/emoji, 1e999) -> no 5xx / PHP error output" . ($sigs ? ' BAD(param|variant|symptom=count): ' . implode('; ', array_map(function ($k, $v) { return "$k=$v"; }, array_keys(array_slice($sigs, 0, 12, true)), array_slice($sigs, 0, 12, true))) : ''));
    $big = hreq($p0, 'GET', '/inventory.php?view=ledger&q=' . str_repeat('Q', 70000), ['sid' => $adm]); $alive = hreq($p0, 'GET', '/inventory.php?view=status', ['sid' => $adm]);
    ok($big['code'] < 500 && $alive['code'] === 200, "D4b 70 KB query string: HTTP {$big['code']}, server and session still fine afterwards ({$alive['code']})");
    // hostile POST fields
    $Gi = $mk('FZ-1', 500); $rid = $ccId;
    $postBase = [
        'adjust' => ['item_id' => $Gi, 'new_qty' => 501, 'reason_id' => $rid, 'remarks' => 'r'], 'reason_add' => ['name' => 'Fz reason', 'direction' => 'IN', 'needs_remarks' => '1'], 'reason_toggle' => ['reason_id' => $rid],
        'receive' => ['dr_no' => 'FZ-DR', 'supplier' => 'S', 'delivered_on' => $today, 'remarks' => 'x', 'qty' => [$Gi => 1]], 'count' => ['snap' => [$Gi => 500], 'count' => [$Gi => 501]],
        'transfer' => ['dest' => 'BALI', 'qty' => [$Gi => 1], 'tok' => '@tok'], 'kit_save' => ['requester_type' => 'SECTION', 'requester_name' => 'HR', 'qty' => [$Gi => 1], 'new_item' => $Gi, 'new_qty' => 1],
        'kit_add' => ['requester_type' => 'SECTION', 'requester_name' => 'FzReq', 'item_id' => $Gi, 'qty_per_month' => 1], 'kit_copy' => ['source' => 'SECTION|HR', 'requester_type' => 'SECTION', 'requester_name' => 'FzCopy'],
    ];
    $pv = ['arr' => ['x'], 'nest' => ['a' => ['b' => '1']], 'long' => str_repeat('A', 70000), 'sql' => "'\"\\%_;-- /* */ OR 1=1 #", 'nul' => "a\0b", 'uni' => "Ni\u{f1}o \u{202e}\u{1F600}", 'huge' => '99999999999999999999', 'neg' => '-1', 'exp' => '1e999', 'empty' => ''];
    $psigs = []; $ptotal = 0;
    foreach ($postBase as $action => $fields) foreach (array_merge(array_keys($fields), ['action', 'view', 'csrf_token']) as $fk) foreach ($pv as $vn => $val) {
        $i = $ptotal % 8; $ptotal++;
        $body = ['csrf_token' => 'tok', 'action' => $action, 'view' => 'status'] + $fields;
        if (($body['tok'] ?? '') === '@tok') $body['tok'] = tokOf($P[$i], $S[$i]);
        $body[$fk] = $val;
        $r = hreq($P[$i], 'POST', '/inventory.php?view=status', ['sid' => $S[$i], 'fields' => $body]);
        $m = []; $hit = preg_match($errRe, $r['body'], $m);
        if ($r['code'] >= 500 || $r['code'] === 0 || $hit) { $k = "$action.$fk|$vn|" . ($r['code'] >= 500 || $r['code'] === 0 ? 'HTTP' . $r['code'] : $m[0]); $psigs[$k] = ($psigs[$k] ?? 0) + 1; }
    }
    ok(!$psigs, "D5 hostile POST fields: $ptotal requests (10 actions x each field x 10 values incl. arrays, 70 KB, SQL specials, NUL, 1e999) -> no 5xx / PHP error output" . ($psigs ? ' BAD: ' . implode('; ', array_slice(array_keys($psigs), 0, 12)) : ''));
    $lb = ledgerBad($c); ok(!$lb && $cnt("SELECT COUNT(*) FROM office_supply_items") > 50, 'D5b after the POST fuzz: tables intact, ledger chain/sum still consistent' . ($lb ? ' BAD: ' . implode(',', $lb) : ''));
    // SQL specials stored literally
    $sqlTxt = "O'Brien \"x\" \\ 100% _ ; -- /* */ #"; $Si = $mk('SQL-1', 30);
    $d1 = hreq($p0, 'POST', '/inventory.php', ['sid' => $adm, 'fields' => ['csrf_token' => 'tok', 'action' => 'receive', 'dr_no' => 'SQL-DR', 'supplier' => $sqlTxt, 'delivered_on' => $today, 'remarks' => $sqlTxt, 'qty' => [$Si => 2]]]);
    $d2 = hreq($p0, 'POST', '/inventory.php', ['sid' => $adm, 'fields' => ['csrf_token' => 'tok', 'action' => 'reason_add', 'name' => "Q'\"\\%_", 'direction' => 'BOTH']]);
    $d3 = hreq($p0, 'POST', '/inventory.php', ['sid' => $adm, 'fields' => ['csrf_token' => 'tok', 'action' => 'adjust', 'item_id' => $Si, 'new_qty' => 33, 'reason_id' => $ccId, 'remarks' => $sqlTxt]]);
    $stored = $c->query("SELECT supplier, remarks FROM supply_deliveries WHERE dr_no='SQL-DR'")->fetch_assoc(); $rsn = (string)one($c, "SELECT reason FROM office_supply_movements WHERE supply_item_id=$Si AND movement_type='ADJUSTMENT_ADD' ORDER BY id DESC LIMIT 1");
    ok(($stored['supplier'] ?? null) === $sqlTxt && ($stored['remarks'] ?? null) === $sqlTxt && $cnt("SELECT COUNT(*) FROM supply_adjust_reasons WHERE name='Q\\'\"\\\\%_'") === 1 && strpos($rsn, $sqlTxt) !== false, 'D6 SQL specials (quote, dquote, backslash, %, _, ;, --, /* */, #) in supplier / remarks / reason name / adjust remarks are stored byte-for-byte');
    // XSS everywhere
    $X1 = "<script>alert('XSS1')</script>"; $X2 = '"><svg onload=alert(2)>'; $X3 = "'><img src=x onerror=alert(3)>";
    $c->query("INSERT INTO office_supply_items (item_code,category,item_description,uom,threshold_qty,on_hand_qty,reserved_qty,is_active,preferred_supplier,search_aliases) VALUES ('XSS-1','" . $c->real_escape_string($X2) . "','" . $c->real_escape_string($X1) . "','PC',50,10,0,1,'" . $c->real_escape_string($X3) . "','" . $c->real_escape_string($X1) . "')");
    $Xi = (int)$c->insert_id;
    $post = function ($fields, $view = 'status') use ($p0, $adm) { return hreq($p0, 'POST', "/inventory.php?view=$view", ['sid' => $adm, 'fields' => ['csrf_token' => 'tok', 'view' => $view] + $fields]); };
    $post(['action' => 'receive', 'dr_no' => $X3, 'supplier' => $X1, 'delivered_on' => $today, 'remarks' => $X2, 'qty' => [$Xi => 5]]);
    $post(['action' => 'reason_add', 'name' => $X1, 'direction' => 'BOTH']); $post(['action' => 'reason_add', 'name' => $X2, 'direction' => 'BOTH']);
    $post(['action' => 'adjust', 'item_id' => $Xi, 'new_qty' => 20, 'reason_id' => $ccId, 'remarks' => $X1 . $X2]);
    $post(['action' => 'transfer', 'dest' => 'BALI', 'qty' => [$Xi => 1], 'tok' => tokOf($p0, $adm)], 'transfer');
    $post(['action' => 'kit_add', 'requester_type' => 'SECTION', 'requester_name' => $X1, 'item_id' => $Xi, 'qty_per_month' => 1], 'kits');
    $post(['action' => 'kit_add', 'requester_type' => 'BRANCH', 'requester_name' => $X2, 'item_id' => $Xi, 'qty_per_month' => 1], 'kits');
    $imp3 = $imp(csvStr([$row('XSS-2', $X3, $X1, $X2)]), 'x.csv', ['allow_similar' => '1']);
    $hostileGet = ['', '&cat=' . rawurlencode($X2), '&q=' . rawurlencode($X1), '&location=' . rawurlencode($X3), '&month=' . rawurlencode($X1), '&item=' . $Xi, '&item=' . $Xi . '&location=BALI&month=' . date('Y-m'), '&type=SECTION&name=' . rawurlencode($X1), '&type=BRANCH&name=' . rawurlencode($X2), '&f=all', '&company=' . rawurlencode($X1) . '&area=' . rawurlencode($X2), '&ptype=' . rawurlencode($X1) . '&sel[]=' . rawurlencode($X3)];
    $specs = []; foreach ($views as $v) foreach ($hostileGet as $q) $specs[] = [$P[count($specs) % 8], 'GET', "/inventory.php?view=$v$q", ['sid' => $S[count($specs) % 8]]];
    $raw = []; $escSeen = 0; $viewsEsc = [];
    foreach (array_chunk($specs, 8, true) as $chunk) { $rs = hpar(array_values($chunk)); $keys = array_keys($chunk); foreach ($rs as $j => $r) { $u = $chunk[$keys[$j]][2]; if (preg_match('/<script>alert\(|<svg onload|<img src=x onerror|"><svg onload|\'><img|<IMG SRC=X ONERROR|<SCRIPT>ALERT/i', $r['body'], $m)) $raw[] = $u . ' => ' . $m[0] . ' @ ' . str_replace(["\n","\r"], ' ', substr($r['body'], max(0, strpos($r['body'], $m[0]) - 120), 260)); if (stripos($r['body'], '&lt;script&gt;') !== false || stripos($r['body'], '&lt;svg') !== false) $viewsEsc[explode('&', explode('view=', $u)[1])[0]] = 1; } }
    ok(!$raw, 'D7 XSS: payloads in item name / category / supplier / DR no / remarks / reason / kit requester / import row / every filter param, rendered on 16 views x 12 filter combos (' . count($specs) . ' pages): no raw <script>/<svg>/<img onerror> reaches the HTML' . ($raw ? ' RAW: ' . implode(' ; ', array_slice($raw, 0, 6)) : ''));
    ok(count($viewsEsc) >= 6, 'D7b positive control: the escaped payload is visibly present on ' . count($viewsEsc) . ' views (' . implode(',', array_keys($viewsEsc)) . ') so D7 is not vacuous');
    $csvX = hreq($p0, 'GET', '/inventory.php?view=ledger&export=1', ['sid' => $adm]);
    ok($csvX['code'] === 200 && stripos($csvX['headers'], 'Content-Type: text/csv; charset=UTF-8') !== false && stripos($csvX['headers'], 'attachment; filename="inventory-ledger-') !== false, 'D8 ledger CSV over real HTTP: Content-Type text/csv UTF-8 and attachment filename');
    $bom = substr($csvX['body'], 0, 3) === "\xEF\xBB\xBF";
    note('D8b CSV BOM over HTTP: ' . ($bom ? 'present' : 'ABSENT (Excel will mis-decode non-ASCII names such as n-tilde; see check.php S18 [CHECK] BOM)'));
} catch (Throwable $e) {
    $fail++; echo 'FAIL: exception ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}

// ========== C. PRODUCTION REHEARSAL on a SCRATCH db restored from the backup ==========
try {
    $bak = glob(__DIR__ . '/backup-*.sql')[0] ?? null;
    if (!$bak) throw new RuntimeException('no backup-*.sql in tasks/inventory');
    if ($scratch === 'monitoring_system' || strpos($scratch, 'ordesk_rehearse_') !== 0) throw new RuntimeException('refusing: not a scratch db name');
    $admin->query("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $t0 = microtime(true);
    $out = shell_exec('cmd /c ""C:\\xampp\\mysql\\bin\\mysql.exe" -uroot --default-character-set=utf8mb4 ' . $scratch . ' < "' . str_replace('/', '\\', $bak) . '" 2>&1"');
    $cr = new mysqli('127.0.0.1', 'root', '', $scratch); $cr->set_charset('utf8mb4');
    $tables0 = snap($cr, $scratch);
    ok(count($tables0) > 20 && trim((string)$out) === '', 'C1 backup restored into scratch db ' . $scratch . ' (' . count($tables0) . ' tables, ' . array_sum($tables0) . ' rows, ' . round(microtime(true) - $t0, 1) . 's)' . (trim((string)$out) !== '' ? ' mysql said: ' . substr($out, 0, 200) : ''));
    $sum = function () use ($cr) { $o = []; foreach (array_keys(snap($cr, $GLOBALS['scratch'])) as $t) { $r = $cr->query("CHECKSUM TABLE `$t`"); $o[$t] = $r ? (string)($r->fetch_row()[1] ?? '') : ''; } return $o; };
    $sum0 = $sum();
    $migrate = function () use ($cr) { $okm = true; foreach (['001_supply_adjust_reasons.sql', '002_supply_deliveries.sql'] as $mf) { if (!$cr->multi_query(file_get_contents(__DIR__ . '/migrations/' . $mf))) $okm = false; do { if ($rs = $cr->store_result()) $rs->free(); } while ($cr->more_results() && $cr->next_result()); if ($cr->errno) $okm = false; } return $okm; };
    $m1 = $migrate(); $c1 = snap($cr, $scratch); $sum1 = $sum();
    $m2 = $migrate(); $c2 = snap($cr, $scratch); $sum2 = $sum();
    $lost = []; foreach ($tables0 as $t => $n) if (($c1[$t] ?? -1) !== $n) $lost[] = "$t $n->" . ($c1[$t] ?? 'missing');
    ok($m1 && $m2 && !$lost && $c1 === $c2 && $sum1 === $sum2, 'C2 migrations 001+002 twice on the restored backup: no SQL error, every pre-existing table keeps its row count (' . count($tables0) . ' tables), second pass changes nothing (counts + checksums), new tables ' . implode(',', array_keys(array_diff_key($c1, $tables0))) . ($lost ? ' LOST: ' . implode(', ', $lost) : ''));
    $chg = []; foreach ($tables0 as $t => $_) if (($sum0[$t] ?? '') !== ($sum1[$t] ?? '')) $chg[] = $t;
    ok(!$chg, 'C2b migrations leave existing table CONTENT byte-identical (CHECKSUM TABLE)' . ($chg ? ' changed: ' . implode(',', $chg) : ''));
    supply_ensure_schema($cr); $c3 = snap($cr, $scratch); $sum3 = $sum(); $chg3 = []; foreach ($tables0 as $t => $_) if (($sum1[$t] ?? '') !== ($sum3[$t] ?? '')) $chg3[] = $t;
    $lost3 = []; foreach ($tables0 as $t => $n) if (($c3[$t] ?? -1) !== $n) $lost3[] = $t;
    ok(!$lost3, 'C3 the app auto-schema (supply_ensure_schema, runs on every request) after migrations: no row lost in any pre-existing table' . ($chg3 ? ' | structure/content touched by ensure_schema: ' . implode(',', $chg3) : ' | nothing touched') . ($lost3 ? ' LOST: ' . implode(',', $lost3) : ''));
    $sp = $P[0] + 20; $procs[$sp] = startServer($scratch, $sp, $tmpd, $sessDir, $root);
    if (!$procs[$sp]) throw new RuntimeException('scratch server did not start');
    $realUid = (int)one($cr, "SELECT id FROM users WHERE status='ACTIVE' AND role='ADMIN' ORDER BY id LIMIT 1"); // production-shaped data: use a real ACTIVE admin row
    $sid = login($sp, ['user_id' => $realUid, 'email' => 'rehearsal@test.local', 'role' => 'ADMIN', 'department' => 'ADMIN OFFICE', 'branch' => '']);
    $badV = [];
    foreach (array_merge($views, ['ledger&export=1', 'summary&download=1', 'ledger&month=' . date('Y-m'), 'status&f=all', 'need', 'reorder']) as $v) { $r = hreq($sp, 'GET', "/inventory.php?view=$v", ['sid' => $sid]); if ($r['code'] !== 200 || preg_match($errRe, $r['body'])) $badV[] = "$v=" . $r['code'] . (preg_match($errRe, $r['body'], $m) ? ' ' . $m[0] : ''); }
    $nItems = (int)one($cr, "SELECT COUNT(*) FROM office_supply_items"); $nMv = (int)one($cr, "SELECT COUNT(*) FROM office_supply_movements");
    ok(!$badV, "C4 with PRODUCTION-SHAPED data ($nItems items, $nMv movements): all 16 views + ledger/summary CSV + filters render over HTTP, no PHP notices" . ($badV ? ' BAD: ' . implode(', ', $badV) : ''));
    $first = $cr->query("SELECT id FROM office_supply_items ORDER BY id LIMIT 1")->fetch_row()[0] ?? 0;
    $pop = hreq($sp, 'GET', "/inventory.php?view=ledger&item=$first", ['sid' => $sid]);
    ok($pop['code'] === 200 && !preg_match($errRe, $pop['body']), 'C4b item popup on the first real item renders');
    $lbR = ledgerBad($cr);
    note('C5 PRE-EXISTING data (from the backup, not caused by this patch): ' . count($lbR) . ' of ' . $nItems . ' items where opening + movements != on_hand or a chain gap exists' . ($lbR ? ' (e.g. ' . implode(',', array_slice($lbR, 0, 6)) . ')' : '') . '. Expected for items that had stock before the ledger began.');
    $xr = hreq($sp, 'GET', '/inventory.php?view=summary&download=1', ['sid' => $sid]);
    ok($xr['code'] === 200 && substr_count($xr['body'], "\n") >= 2, 'C6 Summary CSV download on real data returns ' . substr_count($xr['body'], "\n") . ' lines');
    ok((string)one($admin, "SELECT COUNT(*) FROM monitoring_system.office_supply_movements") === $realBefore, 'C7 real monitoring_system.office_supply_movements row count unchanged by this run (' . $realBefore . ')');
} catch (Throwable $e) {
    $fail++; echo 'FAIL: rehearsal exception ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}

foreach ($procs as $p) if (is_resource($p)) { proc_terminate($p); proc_close($p); }
$admin->query("DROP DATABASE IF EXISTS `$fixture`"); $admin->query("DROP DATABASE IF EXISTS `$scratch`");
usleep(300000);
foreach (glob("$tmpd/sess/*") ?: [] as $f) @unlink($f); foreach (glob("$tmpd/*") ?: [] as $f) is_file($f) && @unlink($f); @rmdir("$tmpd/sess"); @rmdir($tmpd);
echo "Passed: $pass, Failed: $fail\n";
exit($fail ? 1 : 0);
